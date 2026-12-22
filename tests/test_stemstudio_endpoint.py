import unittest
from stemstudio_endpoint import charge, LIMIT, RESERVE


class EndpointTest(unittest.TestCase):
    def test_accounting(self):
        priced = charge(dict(prompt_tokens=1000, completion_tokens=100,
                             prompt_tokens_details=dict(cached_tokens=200)))
        self.assertEqual(priced["estimate_pico"], 59598000)
        self.assertEqual(priced["reserved_pico"], 420000000)
        self.assertEqual(RESERVE, charge(dict(prompt_tokens=1048576, completion_tokens=16384))["reserved_pico"])
        self.assertLess(RESERVE, LIMIT)

    def test_terra_unsettled_receipt(self):
        from stemstudio_endpoint import TERRA
        details=dict(cached_tokens=5160,cache_write_tokens=2861)
        usage=dict(prompt_tokens=8147,completion_tokens=348,prompt_tokens_details=details)
        row=charge(usage,TERRA)
        self.assertEqual(row['reserved_pico'],8147*1250000+348*5000000)
        self.assertEqual(row['estimate_pico'],126*650000+5160*32500+2861*812500+348*3250000)
        self.assertNotIn('settled_pico',row)
        details['cache_write_tokens']=3000
        with self.assertRaises(ValueError):
            charge(usage,TERRA)

    def test_omni(self):
        from stemstudio_endpoint import OMNI
        priced = charge(dict(prompt_tokens=1000, completion_tokens=100,
                             prompt_tokens_details=dict(cached_tokens=200)), OMNI)
        self.assertEqual(priced['estimate_pico'], 110630000)
        self.assertGreaterEqual(priced['reserved_pico'], priced['estimate_pico'])

    def test_inconsistent_usage(self):
        for fields in [dict(completion_tokens=True), dict(prompt_tokens=-1), dict(total_tokens=14),
                       dict(prompt_tokens_details=dict(cached_tokens=11)), dict(completion_tokens=16385)]:
            with self.subTest(fields=fields), self.assertRaises(ValueError):
                charge(dict({"prompt_tokens": 10, "completion_tokens": 2}, **fields))

    def test_relay_rejects_unapproved_calls(self):
        import io
        import json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, MODEL
        relay = object.__new__(Relay)
        relay.path = '/v1/chat/completions'
        relay.server = SimpleNamespace(token='private', spent=0)
        relay.send_error = Mock()
        for token, model, spent in [('other', MODEL, 0), ('private', 'other', 0),
                                    ('private', MODEL, LIMIT-RESERVE+1)]:
            data = json.dumps(dict(model=model)).encode()
            relay.headers = {'Authorization':'Bearer '+token,'Content-Length':str(len(data))}
            relay.rfile = io.BytesIO(data)
            relay.server.spent = spent
            with patch('stemstudio_endpoint.request.build_opener') as upstream:
                relay.do_POST()
                upstream.assert_not_called()
                relay.send_error.assert_called_with(403)
                relay.send_error.reset_mock()

    def test_request_policy_and_unmetered_failure(self):
        import io
        import json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, MODEL, URL
        relay = object.__new__(Relay)
        relay.path = '/v1/chat/completions'
        relay.server = SimpleNamespace(token='private', key='test', spent=0,
                                       worksheet='synthetic', ledger=io.StringIO())
        relay.send_error = Mock()
        body = json.dumps(dict(model=MODEL, max_tokens=50000, zdr=True)).encode()
        relay.headers = {'Authorization':'Bearer private','Content-Length':str(len(body))}
        relay.rfile = io.BytesIO(body)
        with patch('stemstudio_endpoint.request.build_opener') as upstream:
            send = upstream.return_value.open
            send.side_effect = TimeoutError()
            relay.do_POST()
            req = send.call_args.args[0]
            self.assertEqual(req.full_url, URL)
            self.assertIs(json.loads(req.data)['zdr'], False)
            self.assertEqual(json.loads(req.data)['max_tokens'], 16384)
            self.assertEqual(relay.server.spent, RESERVE)
            self.assertNotIn('estimate_pico', json.loads(relay.server.ledger.getvalue()))

    def test_specialist_budget_and_opt_in(self):
        import io
        import json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, SONNET, SONNET_RESERVE
        self.assertEqual(SONNET_RESERVE,charge(dict(prompt_tokens=1048576, completion_tokens=16384),SONNET)['reserved_pico'])
        for enabled, available, allowed in [(False,5*LIMIT,False),(True,SONNET_RESERVE-1,False),(True,SONNET_RESERVE,True)]:
            relay=object.__new__(Relay)
            relay.path='/v1/chat/completions'
            relay.server=SimpleNamespace(hybrid=enabled,token='test',key='test',spent=0,limit=available,
                                         worksheet='test',ledger=io.StringIO())
            relay.send_error=Mock()
            body=json.dumps(dict(model=SONNET)).encode()
            relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body))}
            relay.rfile=io.BytesIO(body)
            with patch('stemstudio_endpoint.request.build_opener') as upstream:
                upstream.return_value.open.side_effect=TimeoutError()
                relay.do_POST()
                self.assertEqual(upstream.called,allowed)
                self.assertEqual(relay.server.spent,SONNET_RESERVE if allowed else 0)

    def test_terra_requires_explicit_routing(self):
        import io
        import json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, TERRA, TERRA_RESERVE
        self.assertEqual(TERRA_RESERVE,charge(dict(prompt_tokens=1050000, completion_tokens=16384),TERRA)['reserved_pico'])
        relay=object.__new__(Relay)
        relay.path='/v1/chat/completions'
        relay.server=SimpleNamespace(hybrid=True,token='test',key='test',spent=0,limit=5*LIMIT,
                                     worksheet='test',ledger=io.StringIO())
        relay.send_error=Mock()
        body=json.dumps(dict(model=TERRA,reasoning_effort='high')).encode()
        relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body))}
        with patch('stemstudio_endpoint.request.build_opener') as upstream:
            relay.rfile=io.BytesIO(body)
            relay.do_POST()
            upstream.assert_not_called()
            relay.server.vision=TERRA
            relay.rfile=io.BytesIO(body.replace(b'high',b'low '))
            relay.do_POST()
            upstream.assert_not_called()
            relay.send_error.assert_called_with(400)
            relay.rfile=io.BytesIO(body)
            from tempfile import TemporaryDirectory
            from pathlib import Path
            with TemporaryDirectory() as directory:
                relay.server.pending=Path(directory)/'pending.json'
                def check_reservation(*args, **kwargs):
                    self.assertEqual(json.loads(relay.server.pending.read_text()), dict(
                        model=TERRA, worksheet='test', step=None, reserved_pico=TERRA_RESERVE))
                    raise TimeoutError()
                upstream.return_value.open.side_effect=check_reservation
                relay.do_POST()
                self.assertFalse(relay.server.pending.exists())
                self.assertEqual(json.loads(relay.server.ledger.getvalue())['reserved_pico'],TERRA_RESERVE)
            self.assertEqual(relay.server.spent,TERRA_RESERVE)

    def test_dns_outage_stops_queued_requests_and_holds_first_reserve(self):
        import io, json, socket
        from urllib.error import URLError
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, MODEL, RESERVE
        relay=object.__new__(Relay)
        relay.path='/v1/chat/completions'
        relay.server=SimpleNamespace(token='test',key='test',spent=0,limit=5*LIMIT,
                                     worksheet='test',ledger=io.StringIO())
        relay.send_error=Mock()
        body=json.dumps(dict(model=MODEL)).encode()
        relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body))}
        with patch('stemstudio_endpoint.request.build_opener') as upstream, patch('time.sleep') as delay:
            upstream.return_value.open.side_effect=URLError(socket.gaierror('unreachable'))
            for _ in range(3):
                relay.rfile=io.BytesIO(body)
                relay.do_POST()
            self.assertEqual(upstream.return_value.open.call_count,5)
            self.assertEqual([c.args[0] for c in delay.call_args_list], [1,2,4,8])
        self.assertTrue(json.loads(relay.server.ledger.getvalue())['network_stop'])
        self.assertEqual(relay.server.spent, RESERVE)
        relay.send_error.assert_called_with(503)

    def test_settlement_releases_unused_reservation(self):
        import io
        import json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, TERRA
        relay=object.__new__(Relay)
        relay.path='/v1/chat/completions'
        relay.server=SimpleNamespace(token='test',key='test',vision=TERRA,spent=10,limit=5*LIMIT,
                                     worksheet='test',ledger=io.StringIO())
        relay.send_response=relay.send_header=relay.end_headers=Mock()
        relay.wfile=io.BytesIO()
        body=json.dumps(dict(model=TERRA,reasoning_effort='high')).encode()
        relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body))}
        with patch('stemstudio_endpoint.request.build_opener') as upstream:
            usage=dict(prompt_tokens=100,completion_tokens=50,cost=0.00015)
            for _ in range(2):
                relay.rfile=io.BytesIO(body)
                upstream.return_value.open.return_value.__enter__.return_value.read.return_value=json.dumps({'usage':usage}).encode()
                relay.do_POST()
                usage.pop('cost',None)
        paid,uncertain=map(json.loads,relay.server.ledger.getvalue().splitlines())
        self.assertEqual(paid['reserved_pico'],150000000)
        self.assertEqual(uncertain['reserved_pico'],375000000)
        self.assertNotIn('settled_pico',uncertain)
        self.assertEqual(relay.server.spent,525000010)

    def test_late_delivery_is_charged_once_and_attributed(self):
        import io, json
        from contextlib import redirect_stderr
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, TERRA
        for failure in [BrokenPipeError, ConnectionResetError]:
            relay=object.__new__(Relay)
            relay.path='/v1/chat/completions'
            relay.server=SimpleNamespace(token='test',key='test',vision=TERRA,spent=0,limit=5*LIMIT,
                                         worksheet='sample',ledger=io.StringIO())
            relay.send_response=relay.send_header=relay.end_headers=Mock()
            relay.wfile=Mock()
            relay.wfile.write.side_effect=failure()
            body=json.dumps(dict(model=TERRA,reasoning_effort='high')).encode()
            relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body)),'X-vershion-step':'drawing'}
            relay.rfile=io.BytesIO(body)
            diagnostic=io.StringIO()
            with patch('stemstudio_endpoint.request.build_opener') as upstream, redirect_stderr(diagnostic):
                usage=dict(prompt_tokens=100,completion_tokens=50,cost=.00015)
                reply=dict(usage=usage,choices=['sensitive response'])
                upstream.return_value.open.return_value.__enter__.return_value.read.return_value=json.dumps(reply).encode()
                relay.do_POST()
                self.assertEqual(upstream.return_value.open.call_count,1)
            charge=json.loads(relay.server.ledger.getvalue())
            self.assertEqual(relay.server.spent,150000000)
            self.assertEqual(json.loads(diagnostic.getvalue()),dict(event='late_response',worksheet='sample',
                step='drawing',model=TERRA,elapsed_ms=charge['elapsed_ms'],reserved_pico=150000000,settled_pico=150000000))

class BudgetStopTest(unittest.TestCase):
    def setUp(self):
        import io
        from contextlib import ExitStack, redirect_stderr
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, TERRA
        self.relay = object.__new__(Relay)
        self.relay.path = '/v1/chat/completions'
        self.relay.send_error = Mock()
        self.server = self.relay.server = SimpleNamespace(
            token='test', key='test', spent=10, limit=LIMIT, vision=TERRA,
            worksheet='sample', ledger=io.StringIO(), pending=Mock())
        self.log = io.StringIO()
        contexts = ExitStack()
        self.addCleanup(contexts.close)
        contexts.enter_context(redirect_stderr(self.log))
        self.upstream = contexts.enter_context(patch('stemstudio_endpoint.request.build_opener'))

    def post(self, model, **kwargs):
        import io, json
        data = json.dumps(dict(model=model, **kwargs)).encode()
        self.relay.headers = {'Authorization':'Bearer test','Content-Length':str(len(data))}
        self.relay.rfile = io.BytesIO(data)
        self.relay.do_POST()

    def test_timeout_retains_only_the_first_reservation(self):
        import json
        from stemstudio_endpoint import MODEL, TERRA, direct
        self.server.openai_key, self.server.all_terra = 'test', False
        self.server.pending = None
        self.server.limit = self.server.spent + direct.RESERVE + RESERVE
        send = self.upstream.return_value.open
        send.side_effect = TimeoutError()
        self.post(TERRA, messages=[])
        self.post(TERRA, messages=[])
        self.post(MODEL)  # Would still fit by itself.
        send.assert_called_once()
        receipt = json.loads(self.server.ledger.getvalue())
        self.assertEqual((receipt['status'], receipt['reserved_pico']), (502, direct.RESERVE))
        self.assertEqual(self.server.spent, 10 + direct.RESERVE)
        self.assertEqual(json.loads(self.log.getvalue())['available_pico'], RESERVE)

    def test_refusal_latches_before_smaller_calls_or_further_counts(self):
        import json
        from unittest.mock import patch
        from stemstudio_endpoint import MODEL, TERRA
        self.server.openai_key, self.server.all_terra, self.server.count_inputs = 'test', False, True
        with patch('stemstudio_endpoint.counted_reserve', return_value=LIMIT) as count:
            self.post(TERRA, messages=[])
            self.post(MODEL)
            self.post(TERRA, messages=[])
            count.assert_called_once()
        self.assertEqual([c.args for c in self.relay.send_error.call_args_list], [(403,)]*3)
        self.assertEqual(json.loads(self.log.getvalue()), dict(event='local_budget_stop', worksheet='sample',
                         model=TERRA, required_pico=LIMIT, available_pico=LIMIT-10))
        self.upstream.assert_not_called()
        self.server.pending.open.assert_not_called()
        self.assertEqual((self.server.spent, self.server.ledger.getvalue()), (10, ''))

    def test_policy_and_disconnected_client_do_not_latch(self):
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import TERRA
        self.post(TERRA, stream=True)
        self.post(TERRA, reasoning_effort='low')
        self.relay.connection = Mock()
        self.relay.connection.recv.return_value = b''
        with patch('stemstudio_endpoint.select.select', return_value=([self.relay.connection], [], [])):
            self.post(TERRA, reasoning_effort='high')
        self.assertFalse(getattr(self.server, 'budget_stop', False))
        self.assertEqual(self.log.getvalue(), '')
        self.upstream.assert_not_called()

    def test_provider_denial_keeps_one_real_reservation(self):
        import io, json
        from urllib.error import HTTPError
        from stemstudio_endpoint import MODEL, URL
        self.server.pending = None
        send = self.upstream.return_value.open
        send.side_effect = HTTPError(URL, 403, 'Forbidden', {}, io.BytesIO(b'{}'))
        self.post(MODEL)
        self.post(MODEL)
        send.assert_called_once()
        receipt = json.loads(self.server.ledger.getvalue())
        self.assertEqual((receipt['status'], receipt['reserved_pico']), (403, RESERVE))
        self.assertEqual(self.log.getvalue(), '')

    def test_local_stop_ends_batch_even_if_worker_fails(self):
        import os, subprocess
        from pathlib import Path
        from tempfile import TemporaryDirectory
        from unittest.mock import patch
        from stemstudio_endpoint import benchmark
        for failed, stopped in [(False, True), (True, True), (True, False)]:
            with self.subTest(failed=failed, stopped=stopped), TemporaryDirectory() as tmp, \
                    patch.dict(os.environ, {}, clear=True), patch('stemstudio_endpoint.preflight'), \
                    patch('stemstudio_endpoint.HTTPServer') as http, patch('stemstudio_endpoint.threading.Thread'), \
                    patch('stemstudio_endpoint.subprocess.run') as worker:
                server = http.return_value.__enter__.return_value
                server.budget_stop = False
                def run(*args, **kwargs):
                    server.budget_stop = stopped
                    if failed:
                        raise subprocess.CalledProcessError(1, 'mock')
                worker.side_effect = run
                with self.assertRaises(RuntimeError if stopped else subprocess.CalledProcessError) as exc:
                    benchmark(tmp, Path(tmp)/'out', __file__, __file__, cheaper_key='test')
                if stopped:
                    self.assertIn('Local budget stop', str(exc.exception))
                worker.assert_called_once()
                server.shutdown.assert_called_once()


class PreflightTest(unittest.TestCase):
    def test_page_limits_and_encryption(self):
        from stemstudio_endpoint import preflight
        from unittest.mock import patch
        with patch("stemstudio_endpoint.subprocess.run") as call:
            call.return_value.returncode = 0
            for n in (1, 8):
                call.return_value.stdout = f"Pages:  {n}\nEncrypted:  no\n".encode()
                preflight([__file__])
            for info in (b"Pages: 9\nEncrypted: no", b"Pages: 1\nEncrypted: yes (copy:no)",
                         b"Pages: 1", b"Encrypted: no\nPages: 0"):
                call.return_value.stdout = info
                with self.assertRaises(ValueError):
                    preflight([__file__])

class FallbackRelayTest(unittest.TestCase):
    def test_sol_charge_and_model_identity(self):
        import io, json
        from types import SimpleNamespace
        from unittest.mock import Mock, patch
        from stemstudio_endpoint import Relay, TERRA, SONNET, direct
        usage=dict(prompt_tokens=1780,completion_tokens=120,cost=.004)
        self.assertEqual(charge(usage,direct.SOL)['reserved_pico'],2*charge(usage,TERRA)['reserved_pico'])
        body=json.dumps(dict(model=SONNET,messages=[])).encode()
        for model in (direct.SOL,TERRA):
            relay=object.__new__(Relay)
            relay.path='/v1/chat/completions'
            relay.server=SimpleNamespace(hybrid=True,vision=TERRA,token='test',key='test',spent=0,
                limit=10*LIMIT,worksheet='test',ledger=io.StringIO(),sol_review=True,all_terra=False,fallback=True)
            relay.send_error=relay.send_response=relay.send_header=relay.end_headers=Mock()
            relay.headers={'Authorization':'Bearer test','Content-Length':str(len(body))}
            relay.wfile=io.BytesIO()
            relay.rfile=io.BytesIO(body)
            with patch('stemstudio_endpoint.request.build_opener') as upstream:
                op=upstream.return_value.open
                op.return_value.__enter__.return_value.read.return_value=json.dumps(dict(model=model,usage=usage)).encode()
                relay.do_POST()
                sent=json.loads(op.call_args.args[0].data)
                self.assertEqual((sent['model'],sent['reasoning_effort'],sent['zdr']),(direct.SOL,'high',False))
            receipt=json.loads(relay.server.ledger.getvalue())
            self.assertEqual(receipt['route'],'cheaper')
            self.assertEqual(receipt['status'],200 if model==direct.SOL else 502)
            self.assertEqual(receipt['reserved_pico'],4000000000 if model==direct.SOL else 2*direct.RESERVE)

class FallbackBudgetTest(unittest.TestCase):
    def test_explicit_output_ceiling_only(self):
        from stemstudio_endpoint import fallback_reserve, direct
        for model in (direct.MODEL, direct.SOL):
            factor = direct.multiplier(model)
            self.assertEqual(fallback_reserve(model, dict(max_tokens=8192)),
                             factor * (1050000*2500000 + 8192*7500000))
            for fields in ({}, dict(max_tokens=0), dict(max_tokens=True), dict(max_tokens='8192'),
                           dict(max_tokens=8192, n=2), dict(max_tokens=8192, max_completion_tokens=16384)):
                self.assertEqual(fallback_reserve(model, fields), factor * direct.RESERVE)
