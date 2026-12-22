"""Sealed ledger reconciliation used by the paired run's headroom check."""
import hashlib
import json
from pathlib import Path
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parent))
from stemstudio_paired import adjustment_digest, ledger_total


def write(path, rows):
    path.parent.mkdir(parents=True, exist_ok=True)
    text = [json.dumps(r) for r in rows]
    path.write_text('\n'.join(text) + '\n')
    return text


def rec(run, sub, name, i, line):
    return dict(file=f'{run}/{sub}/{name}', line=i, sha256=hashlib.sha256(line.encode()).hexdigest(),
                reserved_pico=json.loads(line)['reserved_pico'])


class LedgerAdjust(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        self.a, self.b = base/'run-a', base/'run-b'
        self.la = write(self.a/'1-primary'/'usage.jsonl', [dict(reserved_pico=100, settled_pico=100), dict(reserved_pico=5000)])
        self.lb = write(self.b/'2-primary'/'pending.json', [dict(reserved_pico=3000)])
        self.adj = base/'ledger-adjustments.json'
        self.manifest = base/'manifest.sha256'

    def total(self, dirs, path=None):
        return ledger_total(dirs, path, expected_digest=hashlib.sha256(path.read_bytes()).hexdigest() if path else None)

    def seal(self):
        digest = hashlib.sha256(self.adj.read_bytes()).hexdigest()
        self.manifest.write_text(f'{digest}  ledger-adjustments.json\n')
        return digest

    def tearDown(self):
        self.tmp.cleanup()

    def spec(self, groups):
        self.adj.write_text(json.dumps(dict(version=1, groups=groups)))
        return self.adj

    def test_unsealed_adjustment_refuses(self):
        self.assertIsNone(adjustment_digest(self.adj))
        self.spec([])
        with self.assertRaises(ValueError):
            adjustment_digest(self.adj)
        with self.assertRaises(ValueError):
            ledger_total([self.a, self.b], self.adj)

    def test_ambiguous_seal_refuses(self):
        self.spec([])
        digest = self.seal()
        self.manifest.write_text(self.manifest.read_text() + f'{digest} *./ledger-adjustments.json\n')
        with self.assertRaises(ValueError):
            adjustment_digest(self.adj)

    def test_removed_sealed_adjustment_refuses(self):
        self.spec([dict(bound_pico=42, records=[])])
        digest = self.seal()
        self.adj.unlink()
        with self.assertRaises(ValueError):
            adjustment_digest(self.adj)
        with self.assertRaises(ValueError):
            ledger_total([self.a, self.b], self.adj, expected_digest=digest)

    def test_altered_bound_and_removed_allowance_refuse(self):
        r = rec('run-a','1-primary','usage.jsonl',1,self.la[1])
        g = dict(bound_pico=12, records=[r])
        charge = dict(bound_pico=42, records=[])
        self.spec([g, charge])
        self.seal()
        digest = adjustment_digest(self.adj)
        self.assertEqual(ledger_total([self.a,self.b], self.adj, expected_digest=digest), 3154)
        for changed in ([dict(g,bound_pico=0), charge], [g]):
            self.spec(changed)
            self.seal()
            with self.assertRaisesRegex(ValueError, 'changed'):
                ledger_total([self.a,self.b], self.adj, expected_digest=digest)

    def test_settled_record_and_aliased_runs_refuse(self):
        r = rec('run-a','1-primary','usage.jsonl',0,self.la[0])
        with self.assertRaisesRegex(ValueError, 'settled'):
            self.total([self.a,self.b], self.spec([dict(bound_pico=0, records=[r])]))
        with self.assertRaisesRegex(ValueError, 'Duplicate'):
            self.total([self.a,self.b,self.a])

    def test_worker_refuses_replaced_allowance_between_pages(self):
        from types import SimpleNamespace
        from unittest.mock import patch
        import io
        import stemstudio_paired as paired
        rows = []
        root = self.adj.parent
        for i in range(2):
            pdf = root/f'{i}.pdf'
            pdf.write_bytes(str(i).encode())
            rows.append(dict(id=i,student=hashlib.sha256(pdf.read_bytes()).hexdigest()))
        (root/'manifest.json').write_text(json.dumps(rows))
        self.spec([dict(bound_pico=42, records=[])])
        self.seal()
        args = SimpleNamespace(directory=root,pages=2,budget=5,runtime='unused',primary_terra=True)

        def worker(runtime,dest,pdf,**kwargs):
            self.assertEqual(int(paired.os.environ['STUDIO_PREVIOUS_PICO']),42)
            dest.mkdir()
            write(dest/'usage.jsonl', [dict(reserved_pico=100,status=200)])
            self.spec([])
            self.seal()

        with patch.dict(paired.os.environ), patch.object(paired,'preflight'), \
             patch.object(paired,'benchmark',side_effect=worker) as bench, \
             patch.object(paired.sys,'stdin',io.StringIO('one\ntwo\n')), patch('builtins.print'):
            with self.assertRaisesRegex(ValueError,'adjustments changed'):
                paired.run(args)
            bench.assert_called_once()

    def test_raw_total_matches_reservations(self):
        self.assertEqual(self.total([self.a, self.b]), 8100)

    def test_group_bound_replaces_covered_reservations(self):
        g = dict(bound_pico=700, records=[rec('run-a','1-primary','usage.jsonl',1,self.la[1]),
                                          rec('run-b','2-primary','pending.json',0,self.lb[0])])
        self.assertEqual(self.total([self.a, self.b], self.spec([g])), 100 + 700)

    def test_charge_only_group_adds(self):
        self.assertEqual(self.total([self.a, self.b], self.spec([dict(bound_pico=42, records=[])])), 8142)

    def test_changed_line_refuses(self):
        g = dict(bound_pico=10, records=[rec('run-a','1-primary','usage.jsonl',1,self.la[1])])
        spec = self.spec([g])
        write(self.a/'1-primary'/'usage.jsonl', [dict(reserved_pico=100, settled_pico=100), dict(reserved_pico=5000, status=502)])
        with self.assertRaises(ValueError):
            self.total([self.a, self.b], spec)

    def test_missing_run_refuses(self):
        g = dict(bound_pico=10, records=[rec('run-b','2-primary','pending.json',0,self.lb[0])])
        with self.assertRaises(ValueError):
            self.total([self.a], self.spec([g]))

    def test_duplicate_record_refuses(self):
        r = rec('run-a','1-primary','usage.jsonl',1,self.la[1])
        with self.assertRaises(ValueError):
            self.total([self.a, self.b], self.spec([dict(bound_pico=1, records=[r]), dict(bound_pico=1, records=[r])]))

    def test_bound_above_reservation_refuses(self):
        g = dict(bound_pico=5001, records=[rec('run-a','1-primary','usage.jsonl',1,self.la[1])])
        with self.assertRaises(ValueError):
            self.total([self.a, self.b], self.spec([g]))

    def test_negative_or_float_bound_refuses(self):
        for bound in (-1, 1.5, None):
            with self.assertRaises(ValueError):
                self.total([self.a, self.b], self.spec([dict(bound_pico=bound, records=[])]))

    def test_unknown_version_refuses(self):
        self.adj.write_text(json.dumps(dict(version=2, groups=[])))
        with self.assertRaises(ValueError):
            self.total([self.a, self.b], self.adj)


if __name__ == '__main__':
    unittest.main()
