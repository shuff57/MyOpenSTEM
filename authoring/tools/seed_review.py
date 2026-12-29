"""Seed a revision-bound private review stack. The caller supplies a disposable app, never a production URL."""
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


def target(engine, app, identity):
    """Select an explicitly labeled, revision-specific container on a private internal network."""
    preflight.require(app and re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.-]*', app), 'set REVIEW_APP to an isolated local app')
    preflight.require(not os.getenv('CONTAINER_HOST') and not os.getenv('CONTAINER_CONNECTION')
                      and not os.getenv('DOCKER_CONTEXT') and
                      (not os.getenv('DOCKER_HOST') or os.environ['DOCKER_HOST'].startswith('unix://')),
                      'remote review hosts are not supported')
    # Never request the container environment or its credentials.
    def inspect(fmt):
        return subprocess.check_output([engine, 'inspect', '--type', 'container', '--format', fmt, app],
                                       text=True, stderr=subprocess.DEVNULL).strip()
    label = inspect('{{index .Config.Labels "' + LABEL + '"}}')
    preflight.require(label == identity, f'need an isolated review app labeled {LABEL}={identity}')
    ports = json.loads(inspect('{{json .NetworkSettings.Ports}}')) or {}
    require_local = all(p.get('HostIp') in ('127.0.0.1', '::1') for values in ports.values() for p in values or [])
    preflight.require(require_local, 'review ports must bind to loopback only')
    networks = json.loads(inspect('{{json .NetworkSettings.Networks}}')) or {}
    preflight.require(len(networks) == 1, 'use one isolated internal review network')
    name = next(iter(networks))
    preflight.require(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9_.-]*', name), 'invalid review network')
    internal = subprocess.check_output([engine, 'network', 'inspect', '--format', '{{.Internal}}', name],
                                       text=True, stderr=subprocess.DEVNULL).strip()
    preflight.require(internal == 'true', 'review network must be internal')


def stage_inputs(work):
    """Stream only the files required by the local seeder, not the review directory or the evidence."""
    files = [work / 'book.json', work / 'manifest.tsv', *sorted(work.glob('q/*.q')), *sorted(work.glob('probes/*.json'))]
    if (work / 'groups.tsv').exists():
        files.append(work / 'groups.tsv')
    data = io.BytesIO()
    with tarfile.open(fileobj=data, mode='w') as archive:
        for path in files:
            preflight.require(not path.is_symlink() and path.is_file(), 'unsafe review input')
            archive.add(path, arcname='work/' + path.relative_to(work).as_posix(), recursive=False)
        for name in ('seed.php', 'parse.php'):
            archive.add(TOOLS / name, arcname='tools/' + name)
    return data.getvalue()


def seed(work):
    identity = preflight.workspace(work, 'seed')
    preflight.require(identity, 'use seed.sh for an ordinary unmanaged workspace')
    engine = os.environ.get('ENGINE', 'podman')
    app = os.environ.get('REVIEW_APP', '')
    target(engine, app, identity)
    receipt = preflight.receipt(work, 'seed')
    review = batch.private_directory(work / 'review')
    # This is still the six-stage local sample. These validations never signify an independent review.
    for name, args in [('check', ['--blind', '--report']), ('pack', ['--draft'])]:
        result = subprocess.run(['sh', TOOLS / (name + '.sh'), work, *args], stdout=subprocess.DEVNULL)
        preflight.require(result.returncode == 0, f'offline {name} failed, inspect the private review directory')
    with batch.exclusive(review):
        preflight.require(preflight.receipt(work, 'seed') == receipt, 'inputs changed before local review')
        pw = review / 'reviewer-password'
        if not pw.exists():
            with pw.open('x', encoding='utf-8') as stream:
                stream.write(secrets.token_urlsafe(32))
        preflight.require(not pw.is_symlink() and pw.is_file() and not pw.stat().st_mode & 0o077,
                          'review password must be a private local file')
        directory = '/tmp/review-' + secrets.token_hex(12)
        command = [engine, 'exec', '-i', '--user', 'www-data']
        try:
            subprocess.run([*command, app, 'sh', '-ec',
                            'umask 077; mkdir "$1"; tar --no-same-owner -xf - -C "$1"', 'review', directory],
                           input=stage_inputs(work), check=True)
            with subprocess.Popen([*command, '-e', 'STEM_PREFLIGHT_INPUT=' + receipt,
                                   '-e', 'STEM_REVIEW_BINDING=' + identity,
                                   app, 'php', directory + '/tools/seed.php', directory + '/work'],
                                  stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as server:
                try:
                    server.stdin.write(pw.read_text(encoding='utf-8').strip() + '\n')
                    server.stdin.flush()
                    preflight.require(server.stdout.readline().strip() == 'RECHECK', 'seed failed before transaction check')
                    fresh = preflight.receipt(work, 'seed')
                    preflight.require(fresh == receipt, 'inputs changed during local review')
                    server.stdin.write(fresh + '\n')
                finally:
                    server.stdin.close()  # EOF causes rollback on any exception
                response = server.stdout.read()
                preflight.require(server.wait() == 0, 'review transaction failed')
                return json.loads(response)
        finally:
            subprocess.run([*command, app, 'rm', '-rf', '--', directory], check=True)


if __name__ == '__main__':
    os.umask(0o077)
    try:
        print(json.dumps(seed(Path(sys.argv[1]).resolve(strict=True))))
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        sys.exit(f'HOLD: {error}')
