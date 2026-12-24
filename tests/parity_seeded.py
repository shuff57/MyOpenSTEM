"""Seeded-error evaluation of "Check against page" on used test pages.

Live (uses the Claude subscription through relay.py; run it only when asked):
  python3 -I tests/parity_seeded.py --relay ~/.cache/myopenstem-structure-work/subscription/relay.py \
      --out FOLDER TESTSET/*.pdf
Dry run, no model (scripted replies; checks the plumbing and the counting):
  python3 -I tests/parity_seeded.py --fake --out FOLDER TESTSET/*.pdf
Count again after judging by hand, without any call:
  python3 -I tests/parity_seeded.py --report --out FOLDER

Each PDF needs its earlier import beside it: TESTSET/<name>-primary/0/draft.json.
Pages are copied into the output folder. Every card is compared three times:
twice as imported and, where one can be planted, once with one error a student
would see. A batch of six holds two planted errors. Run the same command again to
resume: finished batches are kept and failed requests are asked again.

A planted error counts as caught only when a reported difference names it. The
script decides the clear cases and lists the rest in FOLDER/to_judge.json. Put
your decisions in FOLDER/judged.json as {"page/card/pass": "caught" | "other" |
"missed"} for planted errors and {"page/card/pass": "mistake" | "false"} for
untouched cards which were flagged, then run --report.
"""
import argparse
import collections
import contextlib
import difflib
import importlib.util
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from http.server import ThreadingHTTPServer

TREE = Path(__file__).resolve().parents[1]
IMAGE = 'localhost/stem-test-webp'
NOT_CHECKABLE = ('does not pass Check', 'too long', 'figure could not be read')


@contextlib.contextmanager
def fake_router():
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    name = f'parity-fake-{os.getpid()}'
    subprocess.run(['podman', 'run', '-d', '--rm', '--name', name, '--pull=never', '--network', 'host',
                    '--security-opt', 'label=disable', '-v', f'{TREE}/tests/review_router.php:/router.php:ro',
                    '-e', 'FAKE_DIFFERS=odd', '--entrypoint', 'php', IMAGE, '-S', f'127.0.0.1:{port}', '/router.php'],
                   check=True, capture_output=True)
    try:
        time.sleep(1)
        yield lambda page, ledger, folder: contextlib.nullcontext((port, 'fake', None))
    finally:
        subprocess.run(['podman', 'rm', '-f', name], capture_output=True)


@contextlib.contextmanager
def live_relay(path):
    """One relay per page, so pages can run side by side with their own ledgers."""
    spec = importlib.util.spec_from_file_location('relay', path)
    relay = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(relay)

    @contextlib.contextmanager
    def serve(page, ledger, folder):
        with ThreadingHTTPServer(('127.0.0.1', 0), relay.Relay) as server, tempfile.TemporaryDirectory() as workdir:
            server.daemon_threads = True
            server.token, server.stopped, server.workdir = secrets.token_hex(32), False, workdir
            # Continue the call numbering, so a resumed run keeps every record.
            server.calls = len(list(folder.glob('call-*.json')))
            server.slots, server.lock = threading.BoundedSemaphore(1), threading.Lock()
            server.worksheet, server.ledger = page, ledger
            threading.Thread(target=server.serve_forever, daemon=True).start()
            try:
                yield server.server_port, server.token, server
            finally:
                server.shutdown()
    yield serve


def podman(args, env=None, log=None, timeout=1800):
    return subprocess.run(['podman', 'run', '--rm', '--pull=never', '--security-opt', 'label=disable',
                           '--tmpfs', '/work/assessment/qimages', '-v', f'{TREE}:/work:ro', '-w', '/work', *args],
                          env=env, stdout=log, stderr=subprocess.STDOUT if log else None, timeout=timeout).returncode


def prepare(root, pdfs):
    """Copy the pages in and plant the errors, once per output folder."""
    if (root / 'plan.json').is_file():
        return json.loads((root / 'pages.json').read_text())
    pages = []
    for original in map(lambda p: Path(p).resolve(), pdfs):
        imported = original.parent / f'{original.stem}-primary' / '0'
        if not (imported / 'draft.json').is_file():
            print('Skipping', original.name, 'has no earlier import')
            continue
        dest = root / f'{original.stem}-primary'
        dest.mkdir(mode=0o700, exist_ok=True)
        shutil.copyfile(original, dest / 'page.pdf')
        shutil.copytree(imported, dest / '0', ignore=shutil.ignore_patterns('usage', 'checkpoint.json', 'native.json'),
                        dirs_exist_ok=True)
        pages.append(original.stem)
    (root / 'pages.json').write_text(json.dumps(pages))
    (root / 'list.json').write_text(json.dumps([{'page': p, 'in': f'/out/{p}-primary/0'} for p in pages]))
    code = podman(['--network=none', '-v', f'{root}:/out', '--entrypoint', 'php', IMAGE,
                   'tests/parity_seeded.php', 'plan', '/out/list.json', '/out'])
    if code:
        raise SystemExit('Planning failed')
    # Figures of the whole set, for the swaps which cross pages.
    (root / 'all-figures').mkdir(exist_ok=True)
    for figure in root.glob('*-primary/0/studio-*.png'):
        shutil.copyfile(figure, root / 'all-figures' / figure.name)
    return pages


def check_page(root, router, stop, page):
    dest = root / f'{page}-primary'
    with (dest / 'usage.jsonl').open('a') as ledger, (dest / 'worker.log').open('a') as log:
        if stop.is_set():
            return page, 'not run'
        with router(page, ledger, dest) as (port, token, server):
            env = dict(os.environ, STUDIO_RELAY_TOKEN=token, STUDIO_RELAY_PORT=str(port))
            code = podman(['--network', 'host', '-e', 'STUDIO_RELAY_TOKEN', '-e', 'STUDIO_RELAY_PORT',
                           '-v', f'{dest}/page.pdf:/student.pdf:ro', '-v', f'{dest}/0:/in:ro',
                           '-v', f'{root}/all-figures:/figures-in:ro', '-v', f'{root}:/plan:ro', '-v', f'{dest}:/out',
                           '--entrypoint', 'php', IMAGE, 'tests/parity_seeded.php', 'check', '/plan/plan.json', page,
                           '/out'], env=env, log=log, timeout=3600)
            if server and server.stopped:
                stop.set()
    print('Finished', page, 'exit', code, flush=True)
    return page, code


def text(value):
    return re.sub(r'\s+', ' ', str(value).replace('−', '-')).strip().lower()


def changed_tokens(was, now):
    split = lambda s: re.findall(r'-?\d+(?:\.\d+)?|[^\W\d_]+(?:/[^\W\d_]+)?(?:\^\d|[²³])?|[+\-−]', s.replace('−', '-'))
    a, b = split(was), split(now)
    old, new = [], []
    for tag, i1, i2, j1, j2 in difflib.SequenceMatcher(a=a, b=b, autojunk=False).get_opcodes():
        if tag != 'equal':
            old += a[i1:i2]
            new += b[j1:j2]
    return old, new


def has(token, quote):
    return bool(re.search(r'(?<![\w.])' + re.escape(token.lower()) + r'(?![\w])', text(quote)))


def names(seed, differences):
    """True when a difference clearly names the planted change."""
    kind = seed['kind']
    if 'figure' in kind:
        return any(d.get('field', '').lower() == 'figure' for d in differences)
    if kind == 'missing part':
        words = [w for w in re.findall(r'\w{4,}', seed['was'].lower())]
        for d in differences:
            seen = text(d.get('page', ''))
            if words and sum(w in seen for w in words) >= max(1, len(words) // 2):
                return True
        return False
    old, new = changed_tokens(seed['was'], seed['now'])
    return bool(old and new) and any(
        all(has(t, d.get('question', '')) for t in new) and all(has(t, d.get('page', '')) for t in old)
        for d in differences)


def collect(root):
    rows, errors = [], 0
    for batch in sorted(root.glob('*-primary/batch-*.json')):
        data = json.loads(batch.read_text())
        rows += data['rows']
        errors += bool(data['error'])
    return rows, errors


def report(root, fake=False):
    plan = json.loads((root / 'plan.json').read_text())
    judged = json.loads((root / 'judged.json').read_text()) if (root / 'judged.json').is_file() else {}
    rows, unusable = collect(root)
    expected = sum(len(cards) for cards in plan.values()) * 3
    info = {(page, c['n'] + 1): c for page, cards in plan.items() for c in cards}
    kinds = collections.defaultdict(collections.Counter)
    plain = collections.Counter()
    subsets = collections.defaultdict(collections.Counter)
    reasons = collections.Counter()
    todo = []
    for row in rows:
        card = info[(row['page'], row['card'])]
        ident = f"{row['page']}/{row['card']}/{row['pass']}"
        status = row['status']
        if status == 'unchecked':
            stage = 'no student view' if any(s in row['reason'] for s in NOT_CHECKABLE) else 'model could not tell'
            reasons[row['reason']] += 1
        if row['seed']:
            if status == 'unchecked':
                outcome = stage
            elif ident in judged:
                outcome = judged[ident]
            elif status == 'match':
                outcome = 'missed'
            elif names(row['seed'], row['differences']):
                outcome = 'caught'
            else:
                outcome = 'to judge'
                todo.append(dict(id=ident, title=card['title'], seed=row['seed'], differences=row['differences']))
            kinds[row['seed']['kind']][outcome] += 1
        else:
            if status == 'unchecked':
                outcome = stage
            elif status == 'match':
                outcome = 'match'
            elif ident in judged:
                outcome = 'flagged, ' + ('real mistake' if judged[ident] == 'mistake' else 'false alarm')
            else:
                outcome = 'flagged, not judged'
                todo.append(dict(id=ident, title=card['title'], seed=None, differences=row['differences']))
            plain[outcome] += 1
            for name, yes in (('with a figure', card['figure']), ('table', card['type'] == 'table')):
                if yes:
                    subsets[name][outcome.split(',')[0]] += 1
    calls, bad_calls = 0, 0
    for ledger in root.glob('*-primary/usage.jsonl'):
        for line in ledger.read_text().splitlines():
            row = json.loads(line)
            if 'status' in row:
                calls += 1
                bad_calls += row['status'] != 200
    total = sum(plain.values())
    lines = [f'Rows: {len(rows)} of {expected} expected. Model calls: {calls}, of which {bad_calls} failed '
             f'(infrastructure, asked again on the next run). Unusable replies: {unusable}.',
             f'Untouched comparisons: {total}. ' + ', '.join(f'{k} {v}' for k, v in sorted(plain.items()))]
    lines += [f'  {name}: ' + ', '.join(f'{k} {v}' for k, v in sorted(count.items()))
              for name, count in sorted(subsets.items())]
    everything = collections.Counter()
    for kind, count in sorted(kinds.items()):
        everything.update(count)
        judgeable = count['caught'] + count['missed'] + count['other']
        lines.append(f"{kind}: caught {count['caught']} of {judgeable} checked; missed {count['missed']}, "
                     f"flagged for another reason {count['other']}, to judge {count['to judge']}, no student view "
                     f"{count['no student view']}, model could not tell {count['model could not tell']}")
    judgeable = everything['caught'] + everything['missed'] + everything['other']
    lines.append(f"All planted errors: caught {everything['caught']} of {judgeable} checked; "
                 f"to judge {everything['to judge']}; not checked "
                 f"{everything['no student view'] + everything['model could not tell']}.")
    lines += [f'Not checked because: {reason} ({n})' for reason, n in reasons.most_common()]
    out = '\n'.join(lines)
    if fake:
        out = 'DRY RUN with scripted replies: these numbers say nothing about the check.\n' + out
    (root / 'report.txt').write_text(out + '\n')
    (root / 'to_judge.json').write_text(json.dumps(todo, indent=1, ensure_ascii=False))
    print(out)


def main():
    args = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    mode = args.add_mutually_exclusive_group(required=True)
    mode.add_argument('--relay', help='path to relay.py: makes live model calls')
    mode.add_argument('--fake', action='store_true', help='scripted replies, no model')
    mode.add_argument('--report', action='store_true', help='count the saved results again')
    args.add_argument('--out', required=True)
    args.add_argument('--jobs', type=int, default=2, help='pages compared side by side')
    args.add_argument('pdfs', nargs='*')
    options = args.parse_args()
    root = Path(options.out).resolve()
    if root.is_relative_to(TREE):
        raise SystemExit('Keep the output out of the repository.')
    if options.report:
        return report(root)
    root.mkdir(mode=0o700, exist_ok=True)
    pages = prepare(root, options.pdfs)
    stop = threading.Event()
    router = fake_router() if options.fake else live_relay(Path(options.relay).expanduser())
    with router as serve, ThreadPoolExecutor(options.jobs) as pool:
        done = list(pool.map(lambda page: check_page(root, serve, stop, page), pages))
    if stop.is_set():
        (root / 'INCOMPLETE').write_text('Subscription limit, login error or wrong model. Run again to resume.\n')
        raise SystemExit('Stopped: limit, login or wrong model. Do not use these numbers yet.')
    (root / 'INCOMPLETE').unlink(missing_ok=True)
    report(root, options.fake)
    failed = [page for page, code in done if code]
    if failed:
        raise SystemExit('Run again to finish: ' + ' '.join(failed))


if __name__ == '__main__':
    main()
