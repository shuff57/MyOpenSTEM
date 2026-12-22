"""Run the same frozen public PDF pages through both routes, alternating order.

From repo root: python3 tests/stemstudio_paired.py RUNTIME DIRECTORY --pages 8 --budget 10
Read the direct OpenAI and Cheaper Inference keys on two lines of stdin.
This is a disposable diagnostic. All-Terra approval flags represent self-checks.
"""
import argparse
import fcntl
import hashlib
import json
import os
import re
from pathlib import Path
import subprocess
import sys

from stemstudio_endpoint import LIMIT, TERRA, benchmark, preflight
from stemstudio_direct import RESERVE


def usage(root):
    return [json.loads(line) for path in sorted(root.glob('*/usage.jsonl'))+sorted(root.glob('*/pending.json'))
            for line in path.read_text().splitlines()]


def adjustment_digest(path):
    """Pin the adjustment entry from the launcher's reviewed checksum list."""
    seal = path.parent/'manifest.sha256'
    entries = []
    if seal.exists():
        for line in seal.read_text().splitlines():
            match = re.fullmatch(r'([0-9a-fA-F]{64}) [ *](.+)', line)
            if match and Path(match[2]) in (Path(path.name), path.resolve()):
                entries.append(match[1].lower())
    if not entries and not path.exists() and not path.is_symlink():
        return None
    if len(entries) != 1 or not path.is_file() or path.is_symlink():
        raise ValueError('Missing or ambiguous adjustment seal')
    return entries[0]


def ledger_total(dirs, adjustments=None, *, expected_digest=None):
    """Sum every reservation, applying only sealed, line-exact reconciliations.

    Original ledgers are never edited. Each adjustment group names ledger lines
    by run/dir/file, line index and the sha256 of the exact line, and replaces
    their combined reservation with a proven upper bound. A group without lines
    adds a charge. Any mismatch refuses the whole run."""
    if len({d.name for d in dirs}) != len(dirs):
        raise ValueError('Duplicate ledger run name')
    lines = {}
    settled = set()
    total = 0
    for d in dirs:
        for path in sorted(d.glob('*/usage.jsonl'))+sorted(d.glob('*/pending.json')):
            for i, line in enumerate(path.read_text().splitlines()):
                receipt = json.loads(line)
                reserved = receipt['reserved_pico']
                if type(reserved) is not int or reserved < 0:
                    raise ValueError('Invalid reservation')
                key = (f'{d.name}/{path.parent.name}/{path.name}', i)
                if receipt.get('settled_pico') is not None:
                    settled.add(key)
                lines[key] = (hashlib.sha256(line.encode()).hexdigest(), reserved)
                total += reserved
    if adjustments is None and expected_digest is None:
        return total
    if adjustments is None or expected_digest is None or adjustments.is_symlink() or not adjustments.is_file():
        raise ValueError('Missing sealed ledger adjustments')
    # Parse precisely the bytes checked. The digest is pinned before page one.
    payload = adjustments.read_bytes()
    if hashlib.sha256(payload).hexdigest() != expected_digest:
        raise ValueError('Ledger adjustments changed')
    spec = json.loads(payload)
    if not isinstance(spec, dict) or type(spec.get('version')) is not int or spec['version'] != 1 or not isinstance(spec.get('groups'), list):
        raise ValueError('Unsupported ledger adjustments')
    seen = set()
    for group in spec['groups']:
        bound, records = group.get('bound_pico'), group.get('records', [])
        if type(bound) is not int or bound < 0 or not isinstance(records, list):
            raise ValueError('Invalid ledger adjustment')
        covered = 0
        for rec in records:
            if type(rec.get('line')) is not int or type(rec.get('reserved_pico')) is not int:
                raise ValueError('Invalid ledger reference')
            key = (rec['file'], rec['line'])
            if key in settled:
                raise ValueError('Cannot replace a settled receipt')
            if key in seen or lines.get(key) != (rec['sha256'], rec['reserved_pico']):
                raise ValueError('Stale or duplicate ledger adjustment')
            seen.add(key)
            covered += rec['reserved_pico']
        if records and bound > covered:
            raise ValueError('Adjustment exceeds the original reservation')
        total += bound - covered
    return total


def run(args):
    root = args.directory.resolve()
    adjust = root/'ledger-adjustments.json'
    seal = adjustment_digest(adjust)
    prior = getattr(args,'prior',[])
    if any(not list(d.glob('*/usage.jsonl')) for d in prior):
        raise ValueError('Missing prior ledger')
    counted = getattr(args,'count_inputs',False)
    os.environ['STUDIO_COUNT_INPUTS']='1' if counted else '0'
    rows = json.loads((root/'manifest.json').read_text())[:args.pages]
    if len(rows) != args.pages or len({r['student'] for r in rows}) != args.pages:
        raise ValueError('Expected distinct pages')
    pdfs = [root/f"{int(row['id'])}.pdf" for row in rows]
    preflight(pdfs)
    for pdf, row in zip(pdfs, rows):
        if hashlib.sha256(pdf.read_bytes()).hexdigest() != row['student']:
            raise ValueError('Changed student worksheet')
    terra_only = getattr(args, 'terra_only', False)
    primary = getattr(args,'primary_terra',False)
    sol = getattr(args,'sol_review',False)
    if sol and (not primary or terra_only):
        raise ValueError('Sol review requires Terra primary')
    os.environ['STUDIO_SOL_REVIEW']='1' if sol else '0'
    os.environ['STUDIO_PRIMARY_TERRA']='1' if primary else '0'
    fallback = getattr(args,'fallback',False)
    if fallback and (not primary or not sol or counted or args.budget>16 or
                     any(row.get('vision_route')!='cheaper' for row in rows)):
        raise ValueError('Require a frozen fallback set and Terra primary with Sol')
    direct = None if fallback else sys.stdin.readline().strip()
    cheaper = 'disabled' if terra_only else sys.stdin.readline().strip()
    if (not fallback and not direct) or not cheaper or direct == cheaper:
        raise ValueError('Need two distinct provider credentials')
    os.environ.update(STUDIO_VISION=TERRA,STUDIO_CAP_USD=str(args.budget),STUDIO_HYBRID='1')
    with (root/'benchmark.lock').open('a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX|fcntl.LOCK_NB)
        for index,pdf in enumerate(pdfs):
            arms = ['hybrid','terra'] if index%2==0 else ['terra','hybrid']
            for arm in (['terra'] if terra_only else ['primary'] if primary else arms):
                dest = root/f'{pdf.stem}-{arm}'
                if dest.exists():
                    continue
                if seal is None and (adjust.exists() or adjust.is_symlink()):
                    raise ValueError('Unexpected ledger adjustments after launch')
                spent = ledger_total([root,*prior], adjust if seal else None, expected_digest=seal)
                if spent+(143360000000 if counted else RESERVE) > args.budget*LIMIT:
                    raise RuntimeError('Insufficient headroom for the next request')
                os.environ['STUDIO_PREVIOUS_PICO'] = str(spent)
                print('Starting',dest.name,flush=True)
                try:
                    benchmark(args.runtime,dest,pdf,openai_key=direct,cheaper_key=cheaper,all_terra=arm=='terra',fallback=fallback)
                except subprocess.CalledProcessError:
                    print('Worker failed',dest.name,flush=True)
                receipts = [json.loads(line) for line in (dest/'usage.jsonl').read_text().splitlines()]
                if any(r.get('network_stop') for r in receipts):
                    raise RuntimeError('DNS failure. Stop before the next worksheet.')
                if not receipts or any(r.get('status') in (401,402,403,429) for r in receipts):
                    raise RuntimeError('Provider or budget stop')
                if not any(r.get('status')==200 for r in receipts):
                    raise RuntimeError('No successful response')


if __name__=='__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('runtime',type=Path)
    parser.add_argument('directory',type=Path)
    parser.add_argument('--budget',type=int,required=True,choices=range(3,41))
    parser.add_argument('--pages',type=int,required=True,choices=range(1,65))
    parser.add_argument('--count-inputs',action='store_true')
    parser.add_argument('--prior',type=Path,action='append',default=[])
    parser.add_argument('--fallback',action='store_true',help='Use Cheaper Inference for all three models')
    parser.add_argument('--sol-review',action='store_true',help='Route exception reviews to direct GPT-6.2 Sol High')
    modes = parser.add_mutually_exclusive_group()
    modes.add_argument('--primary-terra',action='store_true',help='Terra writer with independent DeepSeek verification')
    modes.add_argument('--terra-only',action='store_true',help='Only run OpenAI, reading one key on stdin')
    run(parser.parse_args())
