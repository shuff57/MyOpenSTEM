import io
import json
import sys
import unittest
from pathlib import Path
from urllib.error import HTTPError
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
from deploy.nas.worksheet import gateway as g


class Router(unittest.TestCase):
    def run_case(self, model, failure=None, other=None):
        self.calls=[]
        def send(url, body, key):
            self.calls.append((url,body,key))
            if url==g.direct.URL:
                if failure:
                    raise failure
                return dict(id='test',model=model,status='completed',output=[],usage=dict(
                    input_tokens=12,output_tokens=2,total_tokens=14,input_tokens_details={'cached_tokens':2}))
            return dict(model=other or model,usage={'cost':.001})
        return g.route(dict(model=model,messages=[dict(role='user',content='test')]),'one','two',send)

    def failure(self, status, code):
        data=json.dumps({'error':{'code':code}}).encode()
        return HTTPError('test',status,'failed',{},io.BytesIO(data))

    def test_direct(self):
        for model in [g.direct.MODEL,g.direct.SOL]:
            result=self.run_case(model)
            self.assertIn('studio_estimate_pico',result['usage'])
            self.assertEqual(len(self.calls),1)
            self.assertEqual(self.calls[0][1]['reasoning'],{'effort':'high'})
            self.assertFalse(self.calls[0][1]['store'])

    def test_quota_only(self):
        for model in [g.direct.MODEL,g.direct.SOL]:
            self.run_case(model,self.failure(429,'insufficient_quota'))
            self.assertEqual([c[2] for c in self.calls],['one','two'])
            url,body,_=self.calls[1]
            self.assertEqual(url,g.CHEAPER)
            self.assertEqual(body['model'],model)
            self.assertEqual(body['reasoning_effort'],'high')
            self.assertFalse(body['zdr'])
        for failure in [self.failure(429,'rate_limit_exceeded'),self.failure(401,'invalid_api_key'),
                        self.failure(500,'server_error'),TimeoutError()]:
            with self.assertRaises(OSError):
                self.run_case(g.direct.MODEL,failure)
            self.assertEqual(len(self.calls),1)

    def test_no_substitution(self):
        self.run_case(g.DEEP)
        self.assertEqual([c[2] for c in self.calls],['two'])
        with self.assertRaises(ValueError):
            self.run_case(g.DEEP,other=g.direct.MODEL)
        with self.assertRaises(ValueError):
            self.run_case('unknown')
        self.assertEqual(self.calls,[])


class LookupRetry(unittest.TestCase):
    def test_only_dns_is_retried(self):
        from socket import gaierror
        from urllib.error import URLError
        from unittest.mock import Mock, patch
        opener = Mock()
        with patch('time.sleep'):
            opener.open.side_effect = [URLError(gaierror()), 'response']
            self.assertEqual(g.direct.open_with_dns_retry(opener, 'request', 30), 'response')
            self.assertEqual(opener.open.call_count, 2)
            for failure in (TimeoutError(), URLError(ConnectionResetError()),
                            HTTPError('url', 429, 'slow down', {}, None)):
                opener.open.reset_mock()
                opener.open.side_effect = failure
                with self.assertRaises(OSError):
                    g.direct.open_with_dns_retry(opener, 'request', 30)
                self.assertEqual(opener.open.call_count, 1)
