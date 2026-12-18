import io
import json
import unittest
from types import SimpleNamespace
from unittest.mock import Mock, patch
import stemstudio_direct as direct
import stemstudio_endpoint as endpoint


def result():
    return dict(id='test', model=direct.MODEL, status='completed', output=[
        dict(type='message',content=[dict(type='output_text',text='{}')])],
        usage=dict(input_tokens=100,output_tokens=5,total_tokens=105,
                   input_tokens_details=dict(cached_tokens=20,cache_write_tokens=10)))


class DirectTest(unittest.TestCase):
    def test_directions_keep_strict_shape_and_local_bounds(self):
        index = dict(type=['integer','null'],minimum=0)
        schema = dict(type='object',properties=dict(direction=index),required=['direction'],additionalProperties=False)
        fmt = dict(type='json_schema',json_schema=dict(name='current_page_directions_v1',strict=True,schema=schema))
        sent = direct.payload(dict(messages=[],response_format=fmt))['text']['format']
        self.assertTrue(sent['strict'])
        self.assertEqual(sent['schema']['properties']['direction'],
                         dict(type=['integer','null'],description='minimum=0'))
        self.assertEqual(index['minimum'],0)
        fmt['json_schema']['name']='other'
        self.assertEqual(direct.payload(dict(messages=[],response_format=fmt))['text']['format']['schema'],schema)

    def test_json_object_requests_mention_json(self):
        body = dict(model='gpt-6.1-terra', messages=[dict(role='user', content='Read the page directions.')],
                    response_format=dict(type='json_object'))
        out = direct.payload(body)
        self.assertEqual(out['input'][0], dict(role='developer', content='Return one valid JSON object.'))
        body['messages'][0]['content'] = 'Return JSON for the page directions.'
        self.assertEqual(direct.payload(body)['input'][0]['role'], 'user')
        # confirm-20: base64 image data happened to contain "JSoN"; only text counts.
        body['messages'][0]['content'] = [dict(type='image_url', image_url=dict(url='data:image/png;base64,9JSoNx')),
                                          dict(type='text', text='Read the page directions.')]
        self.assertEqual(direct.payload(body)['input'][0], dict(role='developer', content='Return one valid JSON object.'))

    def test_tools(self):
        call=dict(name='draw',arguments='{}')
        body=direct.payload(dict(messages=[
            dict(role='user',content=[dict(type='image_url',image_url=dict(url='data:image/png;base64,AA'))]),
            dict(role='assistant',tool_calls=[dict(id='a',function=call)]),
            dict(role='tool',tool_call_id='a',content='ok')],
            tools=[dict(type='function',function=dict(name='draw',parameters={}))],
            tool_choice=dict(type='function',function=dict(name='draw'))))
        self.assertEqual(body['input'][0]['content'][0]['type'],'input_image')
        self.assertEqual(body['input'][1]['call_id'],body['input'][2]['call_id'])
        self.assertEqual(body['tool_choice']['name'],'draw')
        self.assertFalse(body['store'])
        raw=result()
        raw['output']=[dict(type='function_call',call_id='a',**call)]
        choice=direct.completion(raw)['choices'][0]
        self.assertEqual(choice['message']['tool_calls'][0]['function'],call)
        self.assertEqual(choice['finish_reason'],'tool_calls')
        raw['status']='incomplete'
        self.assertEqual(direct.completion(raw)['choices'][0]['finish_reason'],'length')

    def test_usage(self):
        u=direct.completion(result())['usage']
        self.assertEqual(direct.price(u)['estimate_pico'],108500000)
        u['prompt_tokens_details']={}
        self.assertEqual(direct.price(u)['reserved_pico'],150000000)
        u.update(prompt_tokens=300000,total_tokens=300005)
        self.assertEqual(direct.price(u)['estimate_pico'],600037500000)
        u['prompt_tokens_details']={'cached_tokens':-1}
        with self.assertRaises(ValueError):
            direct.price(u)

    def test_isolation(self):
        for model in [endpoint.MODEL,endpoint.TERRA,endpoint.SONNET]:
            for all_terra,sol_review in [(False,False),(True,False),(False,True)]:
                sol=sol_review and model==endpoint.SONNET
                relay=object.__new__(endpoint.Relay)
                relay.server=SimpleNamespace(vision=endpoint.TERRA, hybrid=True, all_terra=all_terra,sol_review=sol_review,
                    openai_key='direct',key='other',token='relay',spent=0,limit=8*endpoint.LIMIT,
                    worksheet='test',ledger=io.StringIO())
                relay.path='/v1/chat/completions'
                body=json.dumps(dict(model=model,reasoning_effort='high',messages=[])).encode()
                relay.headers={'Authorization':'Bearer relay','Content-Length':str(len(body))}
                relay.rfile=io.BytesIO(body)
                relay.wfile=io.BytesIO()
                relay.send_response=relay.send_header=relay.end_headers=Mock()
                use_direct=all_terra or model==direct.MODEL or sol
                with patch('stemstudio_endpoint.request.build_opener') as upstream:
                    response=result() if use_direct else dict(usage=dict(prompt_tokens=1,completion_tokens=1,cost=.001))
                    if sol: response['model']=direct.SOL
                    upstream.return_value.open.return_value.__enter__.return_value.read.return_value=json.dumps(response).encode()
                    relay.do_POST()
                    req=upstream.return_value.open.call_args.args[0]
                    self.assertEqual(req.full_url,direct.URL if use_direct else endpoint.URL)
                    self.assertEqual(req.get_header('Authorization'),'Bearer direct' if use_direct else 'Bearer other')
                    sent=json.loads(req.data)
                    if use_direct:
                        self.assertEqual(sent['reasoning']['effort'],'high')
                        self.assertEqual(sent['model'],direct.SOL if sol else direct.MODEL)
                        receipt=json.loads(relay.server.ledger.getvalue())
                        self.assertEqual(receipt['requested_model'],model)
                        self.assertEqual(receipt['estimate_pico'],217000000 if sol else 108500000)
                        self.assertNotIn('zdr',sent)
                    else:
                        self.assertFalse(sent['zdr'])
                    self.assertNotIn('Bearer',relay.server.ledger.getvalue())
                    relay.rfile=io.BytesIO(body)
                    relay.server.limit=relay.server.spent
                    relay.send_error=Mock()
                    relay.do_POST()
                    self.assertEqual(upstream.return_value.open.call_count,1)


class PairTest(unittest.TestCase):
    def test_frozen_pages_order_and_budget(self):
        import hashlib
        import tempfile
        from pathlib import Path
        import stemstudio_paired as paired
        with tempfile.TemporaryDirectory() as directory, patch.dict(paired.os.environ), patch.object(paired,'preflight'):
            root=Path(directory)
            args=SimpleNamespace(directory=root,pages=2,budget=5,runtime='unused')
            rows=[]
            for i in range(2):
                data=str(i).encode()
                (root/f'{i}.pdf').write_bytes(data)
                rows.append(dict(id=i,student=hashlib.sha256(data).hexdigest()))
            (root/'manifest.json').write_text(json.dumps(rows))
            calls=[]
            def worker(runtime,dest,pdf,**kwargs):
                self.assertEqual(kwargs['all_terra'],dest.name.endswith('terra'))
                self.assertEqual(kwargs['cheaper_key'],'disabled' if getattr(args,'terra_only',False) else 'two')
                self.assertEqual(paired.os.environ['STUDIO_PRIMARY_TERRA'],'1' if dest.name.endswith('primary') else '0')
                self.assertEqual(int(paired.os.environ['STUDIO_PREVIOUS_PICO']),len(calls)*100)
                calls.append(dest.name)
                dest.mkdir()
                (dest/'usage.jsonl').write_text(json.dumps(dict(reserved_pico=100,status=200)))
            def invoke():
                with patch.object(paired,'benchmark',worker),patch.object(paired.sys,'stdin',io.StringIO('one\ntwo\n')),patch('builtins.print'):
                    paired.run(args)
            invoke()
            invoke()
            self.assertEqual(calls,['0-hybrid','0-terra','1-terra','1-hybrid'])
            args.primary_terra=True
            invoke()
            self.assertEqual(calls[4:],['0-primary','1-primary'])
            args.primary_terra=False
            args.terra_only=True
            (root/'0-terra').rename(root/'old-terra')
            invoke()
            self.assertEqual(calls[6:],['0-terra'])
            args.terra_only=False
            (root/'1.pdf').write_bytes(b'changed')
            with self.assertRaises(ValueError):
                invoke()
            (root/'1.pdf').write_bytes(b'1')
            (root/'1-hybrid').rename(root/'incomplete')
            (root/'incomplete/pending.json').write_text(json.dumps(dict(reserved_pico=direct.RESERVE)))
            with self.assertRaises(RuntimeError):
                invoke()

class InputBudgetTest(unittest.TestCase):
    def test_counted_request_bound(self):
        body = dict(messages=[dict(role='user',content='hello')],max_tokens=8192)
        with patch.object(endpoint.request,'build_opener') as opener:
            for count in (1200, 1050000, -1, False, 1050001):
                opener.return_value.open.return_value = io.BytesIO(json.dumps({'input_tokens':count}).encode())
                if count in (1200,1050000):
                    amount=endpoint.counted_reserve(body,'dummy')
                    self.assertEqual(amount,min(direct.RESERVE,(8192+count)*2500000+16384*7500000))
                    sent=opener.return_value.open.call_args.args[0]
                    self.assertEqual(sent.full_url,direct.URL+'/input_tokens')
                    self.assertEqual(json.loads(sent.data)['input'],direct.payload(body)['input'])
                else:
                    with self.assertRaises(ValueError):
                        endpoint.counted_reserve(body,'dummy')
