"""OpenAI Responses adapter shared by Studio and the public benchmark."""
import json

URL = 'https://api.openai.com/v1/responses'
MODEL = 'gpt-6.1-terra'
SOL = 'gpt-6.2-sol'


def multiplier(model):
    # Standard 30 minute writes. Sol's input, read, write and output
    # rates are twice Terra's, including long-context multipliers.
    # https://developers.openai.com/api/docs/models/gpt-6.2-sol
    if model not in (MODEL, SOL):
        raise ValueError('Unsupported direct model')
    return 2 if model == SOL else 1


# Default 30-minute cache policy. Include the long context uplift and all
# output tokens (including reasoning). All amounts are in picodollars.
RESERVE = 1050000 * 2500000 + 16384 * 7500000


def direction_schema(schema):
    # Keep strict object structure. verSHion validates all original bounds
    # locally after decoding, including the nullable direction index.
    if isinstance(schema, list):
        return [direction_schema(item) for item in schema]
    if not isinstance(schema, dict):
        return schema
    bounds = {'minimum', 'maxLength', 'minLength', 'maxItems'}
    result = {k:direction_schema(v) for k,v in schema.items() if k not in bounds}
    limits = [f'{k}={v}' for k,v in schema.items() if k in bounds]
    if limits:
        result['description'] = ' '.join([result.get('description',''), *limits]).strip()
    return result


def message_text(inputs):
    texts = []
    for item in inputs:
        content = item.get('content')
        if isinstance(content, str):
            texts.append(content)
        elif isinstance(content, list):
            texts += [p['text'] for p in content if p.get('type') == 'input_text']
        if isinstance(item.get('output'), str):
            texts.append(item['output'])
    return '\n'.join(texts)


def payload(body):
    inputs = []
    for msg in body['messages']:
        role, content = msg['role'], msg.get('content')
        if role == 'tool':
            inputs.append(dict(type='function_call_output', call_id=msg['tool_call_id'], output=content))
            continue
        if role not in ('system', 'user', 'assistant', 'developer'):
            raise ValueError('Unknown message role')
        if isinstance(content, list):
            parts = []
            for p in content:
                if p['type'] == 'text':
                    parts.append(dict(type='input_text', text=p['text']))
                elif p['type'] == 'image_url' and p['image_url']['url'].startswith('data:image/'):
                    parts.append(dict(type='input_image', image_url=p['image_url']['url'],
                                      detail=p['image_url'].get('detail', 'auto')))
                else:
                    raise ValueError('Expected inline worksheet data')
            content = parts
        if content:
            inputs.append(dict(role=role, content=content))
        for c in msg.get('tool_calls') or []:
            fn = c['function']
            inputs.append(dict(type='function_call', call_id=c['id'], name=fn['name'], arguments=fn['arguments']))
    result = dict(model=SOL if body.get('model')==SOL else MODEL, input=inputs, reasoning={'effort':'high'}, store=False,
                  max_output_tokens=min(16384, body.get('max_tokens',8192)))
    if body.get('tools'):
        result['tools'] = [dict(t['function'], type='function', strict=False) for t in body['tools']]
        choice = body.get('tool_choice','auto')
        if isinstance(choice,dict):
            choice = dict(type='function',name=choice['function']['name'])
        result.update(tool_choice=choice, parallel_tool_calls=False)
    fmt = body.get('response_format')
    if fmt and fmt['type'] != 'text':
        if fmt['type'] == 'json_schema':
            fmt = dict(fmt['json_schema'], type='json_schema')
            if fmt.get('name') == 'current_page_directions_v1':
                fmt['schema'] = direction_schema(fmt['schema'])
        result['text'] = {'format':fmt}
        # OpenAI requires the word "json" in the input for json_object output.
        # Cheaper Inference does not, so some engine prompts omit it.
        # Only message text counts: image data can contain "json" by chance.
        if fmt['type'] == 'json_object' and 'json' not in message_text(inputs).lower():
            result['input'] = [dict(role='developer', content='Return one valid JSON object.'), *inputs]
    return result


def completion(raw):
    u = raw['usage']
    usage = dict(prompt_tokens=u['input_tokens'], completion_tokens=u['output_tokens'],
                 total_tokens=u['total_tokens'], prompt_tokens_details=u.get('input_tokens_details') or {})
    parts, calls = [], []
    for output in raw.get('output',[]):
        if output['type'] == 'function_call':
            calls.append(dict(type='function',id=output['call_id'],
                              function=dict(name=output['name'],arguments=output['arguments'])))
        if output['type'] == 'message':
            parts.extend(p['text'] for p in output['content'] if p['type']=='output_text')
    message = dict(role='assistant',content=''.join(parts))
    if calls:
        message['tool_calls'] = calls
    reason = 'tool_calls' if calls else 'stop'
    if raw['status'] != 'completed':
        reason = 'length'
    return dict(id=raw['id'],model=raw['model'],usage=usage,
                choices=[dict(index=0,message=message,finish_reason=reason)])


def price(usage, model=MODEL):
    n, out = usage['prompt_tokens'], usage['completion_tokens']
    details = usage['prompt_tokens_details']
    cached, writes = details.get('cached_tokens',0), details.get('cache_write_tokens',0)
    if (any(type(x) is not int or x<0 for x in [n,out,cached,writes]) or cached+writes>n
            or n>1050000 or out>16384 or n+out!=usage['total_tokens']):
        raise ValueError('Invalid token receipt')
    scale = 2 if n>272000 else 1
    cost = scale*((n-cached-writes)*1000000+cached*50000+writes*1250000) + out*(7500000 if scale==2 else 5000000)
    rate = multiplier(model)
    return dict(prompt=n,output=out,cached=cached,writes=writes,estimate_pico=rate*cost,
                reserved_pico=rate*(cost if 'cache_write_tokens' in details else cost+scale*(n-cached)*250000))


def open_with_dns_retry(opener, req, timeout):
    """Retry name lookup only. Read errors and HTTP failures may already be billed."""
    import socket
    import time
    from urllib.error import URLError
    for attempt in range(5):
        try:
            return opener.open(req, timeout=timeout)
        except (URLError, socket.gaierror) as exc:
            if attempt == 4 or not isinstance(getattr(exc, 'reason', exc), socket.gaierror):
                raise
            time.sleep(2 ** attempt)
