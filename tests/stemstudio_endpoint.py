"""Budgeted Cheaper Inference smoke test. Use public student PDFs only.

python3 tests/stemstudio_endpoint.py RUNTIME NEW_OUTPUT PDF... < PRIVATE_KEY_FILE
Include any pending.json reservation in STUDIO_PREVIOUS_PICO after interruption.
The disposable worker sees only a random relay token.
"""
import stemstudio_direct as direct
import hashlib
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import re
import secrets
import socket
import select
import subprocess
import sys
import threading
import time
from urllib import request, error

MODEL = 'deepseek-v4.1-flash-1214'
VISION = 'qwen3.5-flash'
OMNI = 'qwen3.8-omni-flash'
SONNET = 'claude-sonnet-5.5'
TERRA = 'gpt-6.1-terra'
TERRA_RESERVE = 1050000 * 1250000 + 16384 * 5000000
SONNET_RESERVE = 1048576 * 2000000 + 16384 * 10000000
URL = 'https://api.cheaperinference.com/v1/chat/completions'
# Picodollars, using the higher published list prices for the budget.
# https://www.cheaperinference.com/models/deepseek-v4.1-flash-1214
LIMIT = 10**12
RESERVE = 1048576 * 300000 + 16384 * 1200000


def fallback_reserve(model, body):
    # Retain the full input, cache-write and long-context allowance. For
    # single-completion chat requests use the explicit output ceiling sent
    # upstream, including reasoning. Never recompute an existing ledger.
    ceiling = body.get('max_tokens')
    if (type(ceiling) is not int or not 1 <= ceiling <= 16384 or
            body.get('n', 1) != 1 or 'max_completion_tokens' in body or 'max_output_tokens' in body):
        ceiling = 16384
    return direct.multiplier(model) * (1050000 * 2500000 + ceiling * 7500000)


def charge(usage, model=MODEL):
    if model == direct.SOL:
        amounts = charge(usage, TERRA)
        for field in ('estimate_pico','reserved_pico'):
            amounts[field] *= direct.multiplier(model)
        return amounts
    prompt, output = usage['prompt_tokens'], usage['completion_tokens']
    cached = (usage.get('prompt_tokens_details') or {}).get('cached_tokens', 0)
    if (any(type(x) is not int for x in (prompt, output, cached))
            or not 0 <= cached <= prompt <= (1050000 if model==TERRA else 1048576) or not 0 <= output <= 16384
            or usage.get('total_tokens', prompt + output) != prompt + output):
        raise ValueError('Unreliable usage')
    rates = {MODEL:(49500,990,198000), VISION:(65000,6500,260000), OMNI:(97500,10400,305500), SONNET:(2000000,100000,10000000), TERRA:(650000,32500,3250000)}[model]
    maximum = {SONNET:(2000000,10000000), TERRA:(1250000,5000000)}.get(model,(300000,1200000))
    estimate = (prompt-cached)*rates[0] + cached*rates[1] + output*rates[2]
    if model == TERRA:
        writes = (usage.get('prompt_tokens_details') or {}).get('cache_write_tokens', 0)
        if type(writes) is not int or not 0 <= writes <= prompt-cached:
            raise ValueError('Unreliable cache writes')
        estimate += writes * (812500-rates[0])
    return dict(prompt=prompt, output=output, cached=cached,
                estimate_pico=estimate,
                reserved_pico=prompt*maximum[0] + output*maximum[1])


class NoRedirect(request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def counted_reserve(body,key):
    # The full context reservation may exceed the balance even for a small page.
    # Count the actual request before generation, retaining room for framing.
    outgoing = direct.payload(body)
    count_body = {k:v for k,v in outgoing.items() if k in ('model','input','tools','tool_choice','text')}
    req = request.Request(direct.URL+'/input_tokens', json.dumps(count_body).encode(),
                          {'Authorization':'Bearer '+key,'Content-Type':'application/json'})
    with direct.open_with_dns_retry(request.build_opener(NoRedirect), req, timeout=40) as response:
        tokens = json.loads(response.read(65536))['input_tokens']
    if type(tokens) is not int or not 0 < tokens <= 1050000:
        raise ValueError('Invalid input count')
    # Use the long-context rate even for short prompts.
    return direct.multiplier(outgoing["model"])*min(direct.RESERVE,(tokens+8192)*2500000 + 16384*7500000)


class Relay(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        run = self.server
        if (self.path != '/v1/chat/completions' or self.headers.get('Authorization') != 'Bearer '+run.token):
            return self.send_error(403)
        if getattr(run, 'network_stop', False):
            return self.send_error(503)
        if getattr(run, 'budget_stop', False) or getattr(run, 'provider_stop', False):
            return self.send_error(403)
        size = int(self.headers.get('Content-Length', 0))
        if not 0 < size <= 24000000:
            return self.send_error(413)
        body = json.loads(self.rfile.read(size))
        allowed = (MODEL, getattr(run, 'vision', VISION))
        if getattr(run, 'hybrid', False):
            allowed += (SONNET,)
        if getattr(run, 'comparison', False):
            allowed = (OMNI, TERRA, SONNET)
        reserve = {SONNET:SONNET_RESERVE, TERRA:TERRA_RESERVE}.get(body.get('model'), RESERVE)
        role = body.get('model')
        # An isolated benchmark may substitute Sol for the exception slot.
        # Preserve the requested role as well as the actual billed model.
        sol = role == SONNET and getattr(run,'sol_review',False)
        fallback = getattr(run,'fallback',False)
        if sol and ((not fallback and not getattr(run,'openai_key',None)) or run.all_terra or role not in allowed):
            return self.send_error(403)
        via_openai = bool(getattr(run,'openai_key',None)) and (role == TERRA or run.all_terra or sol)
        target_model = direct.SOL if sol else TERRA
        if via_openai or (fallback and (sol or role == TERRA)):
            reserve = (fallback_reserve(target_model, body) if fallback and not via_openai
                       else direct.RESERVE * direct.multiplier(target_model))
        limit = getattr(run, 'limit', LIMIT)
        if role not in allowed or body.get('stream'):
            return self.send_error(403)
        if via_openai and getattr(run,'count_inputs',False) and run.spent + 143360000000 < limit:
            try:
                reserve = counted_reserve(dict(body,model=target_model),run.openai_key)
            except (OSError,ValueError,KeyError,TypeError):
                return self.send_error(503)
        if via_openai or (fallback and (sol or role == TERRA)):
            body['model'] = target_model
            body['reasoning_effort'] = 'high'
        # A page deadline can expire while an earlier call occupies the relay.
        if hasattr(self, 'connection') and select.select([self.connection], [], [], 0)[0]:
            if not self.connection.recv(1, socket.MSG_PEEK):
                return
        if body["model"] == TERRA and body.get("reasoning_effort") != "high":
            return self.send_error(400)
        if run.spent + reserve > limit:
            # Stop even smaller queued requests. No generation was dispatched,
            # so keep this diagnostic separate from usage and pending charges.
            run.budget_stop = True
            print(json.dumps(dict(event='local_budget_stop', worksheet=getattr(run,'worksheet',None),
                                  model=body['model'], required_pico=reserve, available_pico=limit-run.spent)),
                  file=sys.stderr, flush=True)
            return self.send_error(403)
        body['min_discount_percent'] = 0
        body['zdr'] = False  # Public benchmark only. Do not opt into ZDR routing.
        body['max_tokens'] = min(body.get('max_tokens', 8192), 16384)
        run.spent += reserve
        start = time.monotonic()
        record = dict(worksheet=run.worksheet, model=body['model'], step=self.headers.get('X-vershion-step'), reserved_pico=reserve)
        if fallback:
            record.update(route='cheaper',requested_model=role,zdr=False)
        if via_openai:
            record.update(route='openai',requested_model=role)
        # The single-threaded relay has at most one upstream request in flight.
        # Leave its full reservation recoverable if the process is terminated.
        pending = getattr(run, 'pending', None)
        if pending:
            with pending.open('x') as out:
                json.dump(record, out)
        record['images'] = sum(
            part.get('type') == 'image_url'
            for message in body.get('messages', [])
            if isinstance(message.get('content'), list)
            for part in message['content'] if isinstance(part, dict))
        if body['model'] in (TERRA,direct.SOL):
            record['reasoning_effort'] = body['reasoning_effort']
        try:
            target, key, outgoing = (direct.URL, run.openai_key, direct.payload(body)) if via_openai else (URL, run.key, body)
            req = request.Request(target, json.dumps(outgoing).encode(), {
                'Authorization': 'Bearer '+key, 'Content-Type': 'application/json'})
            with direct.open_with_dns_retry(request.build_opener(NoRedirect), req, timeout=200) as r:
                data = r.read(4000000)
            record['status'] = 200
            reply = json.loads(data)
            if via_openai:
                reply = direct.completion(reply)
                if sol and reply['model'] != direct.SOL:
                    raise ValueError('Unexpected Sol response model')
                record.update(direct.price(reply['usage'],target_model))
                data = json.dumps(reply).encode()
            else:
                if fallback and reply.get('model') != body['model']:
                    raise ValueError('Unexpected fallback model')
                record.update(charge(reply['usage'], body['model']))
                if fallback and body['model'] in (TERRA,direct.SOL):
                    if record['prompt'] > 272000:
                        record['reserved_pico'] = direct.multiplier(body['model']) * (
                            record['prompt']*2500000 + record['output']*7500000)
            cost = reply['usage'].get('cost')
            if type(cost) in (float, int) and 0 <= cost <= 1000:
                record['settled_pico'] = round(cost * 10**12)
                record['reserved_pico'] = record['settled_pico']
            elif not via_openai and not fallback and body['model'] != TERRA:
                record['reserved_pico'] = reserve
            # For a complete Terra token receipt without cost, charge() reserves
            # every input at the undiscounted cache-write rate. Never synthesize
            # a settlement. Missing or malformed usage keeps the full reserve.
            run.spent += record['reserved_pico'] - reserve
        except (OSError, ValueError, KeyError, TypeError, error.HTTPError) as exc:
            if isinstance(exc, error.HTTPError):
                # Keep the provider's error text (never the key) so a rejected
                # request can be diagnosed, and save a rejected direct request.
                try:
                    detail = json.loads(exc.read(20000) or b'{}').get('error') or {}
                    record['error'] = {k: str(detail.get(k))[:500] for k in ('type','code','param','message') if detail.get(k)}
                except (ValueError, OSError, AttributeError):
                    pass
                if via_openai and exc.code == 400 and 'outgoing' in locals():
                    dump = Path(run.ledger.name).parent / f"openai-400-{record.get('step') or 'call'}-{int(time.time()*1000)}.json"
                    old_mask = os.umask(0o077)
                    try:
                        dump.write_text(json.dumps(outgoing))
                    finally:
                        os.umask(old_mask)
                exc.close()
            record['status'] = getattr(exc, 'code', 502)
            # A DNS outage affects the whole upload. Avoid reserving the
            # entire remaining budget on queued checks during that outage.
            # Keep the first failed reservation until reconciled.
            if isinstance(getattr(exc, 'reason', exc), socket.gaierror):
                record['network_stop'] = True
                run.network_stop = True
            # Unpriced responses keep the full reservation. Stop on authentication errors.
            if record['status'] in (401, 403, 402, 429):
                run.provider_stop = True
                run.spent = limit
            try:
                return self.send_error(record['status'])
            except (BrokenPipeError, ConnectionResetError):
                # The PHP caller can time out before the upstream request.
                # Keep the failed request and its reservation in the ledger.
                return
        finally:
            record['elapsed_ms'] = round((time.monotonic() - start)*1000)
            print(json.dumps(record), file=run.ledger, flush=True)
            if pending:
                pending.unlink()
        try:
            self.send_response(200)
            self.send_header('Content-Type','application/json')
            self.send_header('Content-Length',str(len(data)))
            self.end_headers()
            self.wfile.write(data)
        except (BrokenPipeError, ConnectionResetError):
            # A closed client can also be a per-request timeout. Do not
            # infer which deadline fired, retry, or append a second charge.
            fields = ('worksheet', 'model', 'step', 'elapsed_ms', 'reserved_pico', 'settled_pico')
            summary = {key:record[key] for key in fields if key in record}
            print(json.dumps(dict(event='late_response', **summary)), file=sys.stderr, flush=True)


def preflight(pdfs):
    """Reject an unsupported batch before any paid calls, without dropping rows."""
    for pdf in pdfs:
        path = Path(pdf).resolve()
        if not 0 < path.stat().st_size <= 20 * 1024 * 1024:
            raise ValueError(f"Invalid worksheet size: {path.name}")
        result = subprocess.run(["pdfinfo", str(path)], capture_output=True, timeout=10,
                                env=dict(os.environ, LC_ALL="C"))
        if (result.returncode or not re.search(rb"^Encrypted:[ \t]+no[ \t]*$", result.stdout, re.M)
                or not re.search(rb"^Pages:[ \t]+[1-8][ \t]*$", result.stdout, re.M)):
            raise ValueError(f"Expected a readable, unencrypted PDF of 1–8 student pages: {path.name}")


def benchmark(runtime, output, *pdfs, openai_key=None, all_terra=False, cheaper_key=None, fallback=False):
    key = cheaper_key if cheaper_key is not None else sys.stdin.readline().strip()
    if all_terra and not openai_key:
        raise ValueError('Missing direct key')
    if not key or not pdfs or not all(Path(p).is_file() for p in pdfs):
        raise ValueError('Need private key on stdin and public test PDFs')
    preflight(pdfs)
    root = Path(output).resolve()
    root.mkdir(mode=0o700)
    with HTTPServer(('127.0.0.1', 0), Relay) as server, (root/'usage.jsonl').open('x') as ledger:
        if fallback and (openai_key or all_terra):
            raise ValueError('Fallback must use only Cheaper Inference')
        server.fallback = fallback
        server.openai_key, server.all_terra = openai_key, all_terra
        server.sol_review = os.environ.get('STUDIO_SOL_REVIEW')=='1'
        server.count_inputs = os.environ.get('STUDIO_COUNT_INPUTS')=='1'
        server.hybrid = os.environ.get('STUDIO_HYBRID') == '1'
        server.limit = int(os.environ.get('STUDIO_CAP_USD', '1')) * LIMIT
        if not LIMIT <= server.limit <= (40 if openai_key else 16 if fallback else 5) * LIMIT:
            raise ValueError('Budget outside supported range')
        server.vision = os.environ.get('STUDIO_VISION', VISION)
        if server.vision not in (VISION, OMNI, TERRA):
            raise ValueError('Unsupported vision model')
        server.token, server.key = secrets.token_hex(32), key
        server.ledger, server.spent = ledger, int(os.environ.get('STUDIO_PREVIOUS_PICO', '0'))
        server.pending = root/'pending.json'
        if not 0 <= server.spent < server.limit:
            raise ValueError('Invalid prior spending')
        env = dict(os.environ, STUDIO_VISION=server.vision, STUDIO_RELAY_TOKEN=server.token, STUDIO_RELAY_PORT=str(server.server_port))
        threading.Thread(target=server.serve_forever, daemon=True).start()
        worker_error = None
        try:
            for n, pdf in enumerate(pdfs):
                if getattr(server, 'budget_stop', False):
                    break
                if server.spent + RESERVE > server.limit:
                    raise RuntimeError('Budget or provider stop')
                server.worksheet = hashlib.sha256(Path(pdf).read_bytes()).hexdigest()
                started = time.monotonic()
                subprocess.run(['podman','run','--rm','--network','host','--security-opt','label=disable',
                    '-e','STUDIO_RASTER_INPUT','-e','STUDIO_PRIMARY_TERRA','-e','STUDIO_HYBRID','-e','STUDIO_VISION','-e','STUDIO_RELAY_TOKEN','-e','STUDIO_RELAY_PORT','--tmpfs','/work/assessment/qimages',
                    '-v',f'{Path.cwd()}:/work:ro','-v',f'{Path(runtime).resolve()}:/opt/vershion:ro',
                    '-v',f'{Path(pdf).resolve()}:/student.pdf:ro','-v',f'{root}:/out',
                    '-w','/work','--entrypoint','php','localhost/stem-test-webp',
                    'tests/stemstudio_endpoint.php','/student.pdf',f'/out/{n}'], env=env,check=True)
                with (root/"timings.jsonl").open("a") as result:
                    print(json.dumps(dict(worksheet=server.worksheet, model=server.vision,
                                          elapsed_ms=round(1000*(time.monotonic()-started)))), file=result)
        except subprocess.CalledProcessError as exc:
            worker_error = exc
        finally:
            server.shutdown()
        # The paired runner can recover from worker errors and start a new
        # relay. A refused reservation must stop the entire batch instead.
        if getattr(server, 'budget_stop', False):
            raise RuntimeError('Local budget stop. No more worksheets will be sent.') from worker_error
        if worker_error:
            raise worker_error


if __name__ == '__main__':
    benchmark(*sys.argv[1:])
