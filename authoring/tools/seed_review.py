"""Seed a revision-bound private review stack. The caller supplies a disposable app, never a production URL."""
from contextlib import ExitStack
import hashlib
import io
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import tarfile

if __package__:
    from . import batch, preflight
else:
    import batch
    import preflight

TOOLS = Path(__file__).resolve().parent
LABEL = 'org.myopenstem.review'


def local_only():
    preflight.require(not os.getenv('CONTAINER_HOST') and not os.getenv('CONTAINER_CONNECTION')
                      and not os.getenv('DOCKER_CONTEXT') and
                      (not os.getenv('DOCKER_HOST') or os.environ['DOCKER_HOST'].startswith('unix://')),
                      'remote review hosts are not supported')


def target(engine, app, identity):
    """Select an explicitly labeled, revision-specific container on a private internal network."""
    preflight.require(app and re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.-]*', app), 'set REVIEW_APP to an isolated local app')
    local_only()
    preflight.require(engine == 'podman', 'managed seeds require local Podman')
    # Never request the container environment or its credentials.
    def inspect(fmt):
        return subprocess.check_output([engine, '--remote=false', 'inspect', '--type', 'container', '--format', fmt, app],
                                       text=True, stderr=subprocess.DEVNULL).strip()
    # Resolve names once. Retargeting a name cannot redirect staged files.
    app = inspect('{{.ID}}')
    preflight.require(preflight.HASH.fullmatch(app), 'need an immutable local container ID')
    label = inspect('{{index .Config.Labels "' + LABEL + '"}}')
    preflight.require(label == identity, f'need an isolated review app labeled {LABEL}={identity}')
    ports = json.loads(inspect('{{json .NetworkSettings.Ports}}')) or {}
    require_local = all(p.get('HostIp') in ('127.0.0.1', '::1') for values in ports.values() for p in values or [])
    preflight.require(require_local, 'review ports must bind to loopback only')
    networks = json.loads(inspect('{{json .NetworkSettings.Networks}}')) or {}
    preflight.require(len(networks) == 1, 'use one isolated internal review network')
    name = next(iter(networks))
    preflight.require(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.-]*', name), 'invalid review network')
    internal = subprocess.check_output([engine, '--remote=false', 'network', 'inspect', '--format', '{{.Internal}}', name],
                                       text=True, stderr=subprocess.DEVNULL).strip()
    preflight.require(internal == 'true', 'review network must be internal')
    return app


def selection(works):
    """An app belongs to one immutable set of signed revisions, independent of argument order."""
    works = sorted(Path(w).resolve(strict=True) for w in works)
    preflight.require(works and len(set(works)) == len(works), 'provide distinct managed workspaces')
    identities, seen, chapters, settings = [], set(), {}, None
    for work in works:
        identity = preflight.workspace(work, 'seed')
        preflight.require(identity, 'use seed.sh for an ordinary unmanaged workspace')
        config = preflight.read_json(work / 'book.json')
        gate = config.pop('text_gate')
        preflight.require(settings is None or all(settings[k] == config[k] for k in ('slug', 'book', 'chapter')),
                          'review together only one chapter with matching book title and slug')
        settings = config
        for section, evidence in gate['sections'].items():
            source = {k: v for k, v in evidence.items() if k != 'components'}
            preflight.require(chapters.setdefault(section, source) == source, f'{section}: mixed revisions')
            for component in evidence['components']:
                preflight.require((section, component) not in seen, f'{section}: overlapping {component} workspaces')
                seen.add((section, component))
        identities.append(identity)
    preflight.require(sum(c == 'chapter_review' for _, c in seen) <= 1, 'conflicting chapter reviews')
    identity = identities[0] if len(works) == 1 else preflight.signature({'members': sorted(identities)})
    return works, identity, settings


def document_order(works):
    """Get original document ordinals for fields sharing a section and a source line."""
    requests = {}
    for work in works:
        gate = preflight.read_json(work / 'book.json')['text_gate']
        for section, pin in gate['sections'].items():
            requests.setdefault(section, []).extend(pin['components'])
    pages = preflight.verify_sections(gate['root'], gate['book'], requests)
    ledger, _ = batch.split.extract_signed(gate['book'], {s: data[0] for s, data in pages.items()},
                                           {s: data[1] for s, data in pages.items()})
    return {item['id']: i for i, item in enumerate(ledger['items'])}


def stage_inputs(works, settings, identity, prior=None):
    """Join disjoint samples in memory. Keep each SOURCE header. No keys, proofs or passwords outside the app."""
    files, credits = {}, {}
    rows = []
    seen = set()
    positions = document_order(works) if len(works) > 1 else None
    for work in works:
        config = preflight.read_json(work / 'book.json')
        for line in (work / 'manifest.tsv').read_text(encoding='utf-8').splitlines():
            ident = line.split('\t', 1)[0]
            preflight.require(ident not in seen, f'duplicate review ID {ident}')
            seen.add(ident)
            rows.append((positions[ident] if positions is not None else len(rows), line))
            path = work / 'q' / (ident + '.q')
            if path.exists():
                files['q/' + path.name] = preflight.current_bytes(path, 'native question')
                credits[ident] = dict(attribution=config['attribution'], license=config['license'])
    preflight.require(files, 'no native questions to seed')
    preflight.require(positions is None or set(positions) == seen, 'inconsistent combined manifest coverage')
    files['book.json'] = batch.as_json(dict(settings, text_gate=dict(binding=identity, previous=prior or {},
                                                                     credits=credits)))
    files['manifest.tsv'] = ''.join(row[-1] + '\n' for row in sorted(rows)).encode()
    payload = hashlib.sha256()
    data = io.BytesIO()
    with tarfile.open(fileobj=data, mode='w') as archive:
        for name, contents in sorted(files.items()):
            payload.update(f'{name}\0{preflight.digest(contents)}\n'.encode())
            info = tarfile.TarInfo('work/' + name)
            info.size = len(contents)
            info.mode = 0o600
            archive.addfile(info, io.BytesIO(contents))
        for name in ('seed.php', 'parse.php'):
            archive.add(TOOLS / name, arcname='tools/' + name)
    return data.getvalue(), payload.hexdigest()


def password_path(works, identity):
    name = 'reviewer-password' + ('' if len(works) == 1 else '-' + identity[:16])
    return sorted(works)[0] / 'review' / name


def seed(*workspaces, app=None):
    works, identity, settings = selection(workspaces)
    engine = os.environ.get('ENGINE', 'podman')
    app = app or os.environ.get('REVIEW_APP', '')
    app = target(engine, app, identity)

    def receipts():
        return [preflight.receipt(w, 'seed') for w in works]

    before = receipts()
    for work in works:
        # This is still the six-stage local sample. These checks never signify an independent review.
        for name, args in [('check', ['--blind', '--report']), ('pack', ['--draft'])]:
            result = subprocess.run(['sh', TOOLS / (name + '.sh'), work, *args], stdout=subprocess.DEVNULL)
            preflight.require(result.returncode == 0, f'offline {name} failed, inspect the private review directory')
    with ExitStack() as locks:
        for work in works:
            locks.enter_context(batch.exclusive(batch.private_directory(work / 'review')))
        history = works[0] / 'review' / ('.seed-' + app + '.json')
        previous = {}
        if history.exists() or history.is_symlink():
            state = preflight.read_json(history)
            preflight.require(isinstance(state, dict) and state.get('binding') == identity and
                              isinstance(state.get('rows'), dict) and
                              all(preflight.HASH.fullmatch(str(h)) for h in state['rows'].values()),
                              'invalid local seed history, use a fresh stack')
            previous = state['rows']
        payload, receipt = stage_inputs(works, settings, identity, previous)
        preflight.require(receipts() == before, 'inputs changed before local review')
        pw = password_path(works, identity)
        if not pw.exists():
            with pw.open('x', encoding='utf-8') as stream:
                stream.write(secrets.token_urlsafe(32))
        preflight.require(not pw.is_symlink() and pw.is_file() and not pw.stat().st_mode & 0o077,
                          'review password must be a private local file')
        directory = '/tmp/review-' + secrets.token_hex(12)
        command = [engine, '--remote=false', 'exec', '-i', '--user', 'www-data']
        try:
            subprocess.run([*command, app, 'sh', '-ec',
                            'umask 077; mkdir "$1"; tar --no-same-owner -xf - -C "$1"', 'review', directory],
                           input=payload, check=True)
            with subprocess.Popen([*command, '-e', 'STEM_PREFLIGHT_INPUT=' + receipt,
                                   '-e', 'STEM_REVIEW_BINDING=' + identity,
                                   app, 'php', directory + '/tools/seed.php', directory + '/work'],
                                  stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as server:
                try:
                    server.stdin.write(pw.read_text(encoding='utf-8').strip() + '\n')
                    server.stdin.flush()
                    preflight.require(server.stdout.readline().strip() == 'RECHECK', 'seed failed before transaction check')
                    preflight.require(receipts() == before, 'inputs changed during local review')
                    server.stdin.write(receipt + '\n')
                finally:
                    server.stdin.close()  # EOF causes rollback on any exception
                response = server.stdout.read()
                preflight.require(server.wait() == 0, 'review transaction failed')
                result = json.loads(response)
                rows = result.pop('rowDigests')
                batch.write_json(history, dict(binding=identity, rows=rows))
                return result
        finally:
            subprocess.run([*command, app, 'rm', '-rf', '--', directory], check=True)


if __name__ == '__main__':
    os.umask(0o077)
    try:
        print(json.dumps(seed(*sys.argv[1:])))
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        sys.exit(f'HOLD: {error}')
