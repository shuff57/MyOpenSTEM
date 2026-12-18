"""Private, authenticated worksheet-only model router. Never log prompts or keys."""
import hmac
import json
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib import request, error

if __package__:
    from . import direct
else:
    import direct

DEEP = 'deepseek-v4.1-flash-1214'
CHEAPER = 'https://api.cheaperinference.com/v1/chat/completions'


class NoRedirect(request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def send(url, body, key):
    req = request.Request(url, json.dumps(body).encode(),
                          {'Authorization': 'Bearer '+key, 'Content-Type': 'application/json'})
    with direct.open_with_dns_retry(request.build_opener(NoRedirect), req, timeout=180) as response:
        return json.loads(response.read(4_000_000))


def route(body, primary, secondary, post=send):
    model = body['model']
    if model not in (direct.MODEL, direct.SOL, DEEP) or body.get('stream') or not body.get('messages'):
        raise ValueError('Unsupported request')
    body = dict(body, max_tokens=min(16384, int(body.get('max_tokens',8192))))
    if model != DEEP:
        body['reasoning_effort'] = 'high'
        try:
            reply = direct.completion(post(direct.URL, direct.payload(body), primary))
        except error.HTTPError as exc:
            with exc:
                if exc.code not in (402,429):
                    raise
                reason = json.loads(exc.read(65536)).get('error', {})
            if reason.get('code') not in ('insufficient_quota','billing_hard_limit_reached') and reason.get('type') != 'insufficient_quota':
                raise
            print(json.dumps({'event':'quota_fallback','model':model}), file=sys.stderr, flush=True)
        else:
            if reply['model'] != model:
                raise ValueError('Unexpected direct model')
            usage = reply['usage']
            usage['studio_estimate_pico'] = direct.price(usage,model)['estimate_pico']
            return reply
    reply = post(CHEAPER, dict(body,zdr=False,min_discount_percent=0), secondary)
    if reply.get('model') != model:
        raise ValueError('Unexpected secondary model')
    reply['usage'].pop('studio_estimate_pico',None)
    return reply


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def do_POST(self):
        if self.path != '/v1/chat/completions':
            return self.send_error(404)
        if not hmac.compare_digest(self.headers.get('Authorization','').encode(),self.server.bearer):
            return self.send_error(403)
        self.connection.settimeout(190)
        try:
            size = int(self.headers.get('Content-Length','0'))
            if not 0 < size <= 32_000_000:
                return self.send_error(413)
            body = json.loads(self.rfile.read(size))
            result = route(body, self.server.primary, self.server.secondary)
            data = json.dumps(result).encode()
        except error.HTTPError as exc:
            exc.close()
            return self.send_error(exc.code if 400<=exc.code<=599 else 502)
        except (OSError, KeyError, TypeError, ValueError, AttributeError):
            return self.send_error(502)
        self.send_response(200)
        self.send_header('Content-Type','application/json')
        self.send_header('Content-Length',str(len(data)))
        self.end_headers()
        self.wfile.write(data)


def secret(name):
    value = (Path('/run/secrets')/name).read_text().strip()
    if len(value)<32 or not value.isascii() or any(c.isspace() for c in value):
        raise ValueError('Invalid secret file')
    return value


if __name__ == '__main__':
    server = ThreadingHTTPServer(('0.0.0.0',8080), Handler)
    server.primary = secret('worksheet_openai')
    server.secondary = secret('worksheet_cheaper')
    token = secret('worksheet_inference_key')
    if len({token,server.primary,server.secondary})!=3:
        raise ValueError('Separate credentials required')
    server.bearer = ('Bearer '+token).encode()
    server.serve_forever()
