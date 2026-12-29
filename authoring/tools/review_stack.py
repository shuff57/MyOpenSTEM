#!/usr/bin/env python3
"""Seed a disposable, isolated review stack for one exact set of signed chapter samples."""
import argparse
from contextlib import contextmanager, ExitStack
import json
import os
from pathlib import Path
import re
import secrets
import select
import signal
import subprocess
import sys
import time

if __package__:
    from . import preflight, seed_review
else:
    import preflight
    import seed_review


def engine(*args, env=None, data=None, check=True):
    # Suppress raw bootstrap and database logs. No secret is passed in the command line.
    return subprocess.run(['podman', '--remote=false', *args], capture_output=True, text=True, check=check,
                          input=data, env=env, timeout=180)


@contextmanager
def disposable(identity, port=None):
    seed_review.local_only()
    preflight.require(os.getenv('ENGINE', 'podman') == 'podman', 'this launcher uses local Podman')
    preflight.require(preflight.HASH.fullmatch(identity), 'expected an exact review binding')
    preflight.require(port is None or 1024 <= port <= 65535, 'choose an unprivileged local port')
    net = 'stem-review-' + secrets.token_hex(12)
    image = os.getenv('CHECK_IMAGE', 'localhost/studio-release-app:latest')
    db_image = os.getenv('CHECK_DB_IMAGE', 'docker.io/library/mysql:8.4')
    for candidate in (image, db_image):
        preflight.require(re.fullmatch(r'[a-zA-Z0-9][a-zA-Z0-9:._/@-]*', candidate), 'invalid image name')
        preflight.require(engine('image', 'exists', candidate, check=False).returncode == 0,
                          f'missing local image {candidate}')
    with ExitStack() as remove:
        engine('network', 'create', '--internal', net)
        remove.callback(engine, 'network', 'rm', net)

        def start(kind, image, settings, *extra):
            # Register cleanup by ID before attempting to bind a port or start a process.
            created = engine('create', '--pull=never', '--log-driver=none', '--name', net + '-' + kind,
                             '--network', net, '--label', seed_review.LABEL + '=' + identity,
                             *extra, *(x for key in settings for x in ['-e', key]), image,
                             env={**os.environ, **settings})
            ident = created.stdout.strip()
            preflight.require(re.fullmatch('[a-f0-9]{64}', ident), 'container creation failed')
            remove.callback(engine, 'rm', '-fv', ident)
            engine('start', ident)
            return ident

        password = secrets.token_hex(24)
        db = start('db', db_image, dict(MYSQL_DATABASE='imathas', MYSQL_USER='imathas', MYSQL_PASSWORD=password,
                                        MYSQL_ROOT_PASSWORD=secrets.token_hex(24)), '--network-alias', 'db',
                   '--hostname', net + '-db')
        base = 'http://127.0.0.1' + (f':{port}' if port else '')
        publish = ['-p', f'127.0.0.1:{port}:80'] if port else []
        app = start('app', image, dict(IMATHAS_URL=base, IMATHAS_DB_PASSWORD=password,
                                       IMATHAS_FILE_PRESECRET=secrets.token_hex(24),
                                       IMATHAS_FILE_SIGSECRET=secrets.token_hex(24)),
                    '--label', seed_review.DATABASE_LABEL + '=' + db, *publish)
        seed_review.target('podman', app, identity)
        stable = 0
        # MySQL starts a temporary instance before its initialization completes.
        until = time.monotonic() + 150
        while time.monotonic() < until:
            result = engine('exec', db, 'sh', '-c', 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=tcp '
                            '-h 127.0.0.1 -u imathas -D imathas -Nse "SELECT 1"', check=False)
            stable = stable + 1 if result.returncode == 0 and result.stdout.strip() == '1' else 0
            if stable == 3:
                break
            time.sleep(1)
        else:
            raise preflight.Hold('isolated MySQL did not finish initialization')
        init = engine('exec', '-i', '--user', 'www-data', app, 'php', '/opt/imathas/bootstrap.php',
                      data='Pv1!' + secrets.token_hex(18), check=False)
        preflight.require('Database setup complete' in init.stdout + init.stderr, 'isolated bootstrap failed')
        yield app, db


def interactive_review(works):
    """Only keep the local app available while its original reader evidence still matches."""
    print('Press Enter to discard this review. A change of clearance also closes it.', flush=True)
    while not select.select([sys.stdin], [], [], 3)[0]:
        for work in works:
            preflight.require(preflight.workspace(work, 'plan'), 'missing active review binding')
    sys.stdin.readline()


def main():
    os.umask(0o077)
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path, nargs='+')
    parser.add_argument('--port', type=int, help='open a local interactive review until Enter, default is headless')
    args = parser.parse_args()
    if args.port is not None and not sys.stdin.isatty():
        parser.error('interactive review requires a terminal')
    works, identity, _ = seed_review.selection(args.work)
    with disposable(identity, args.port) as (app, _):
        result = seed_review.seed(*works, app=app)
        print(json.dumps(result), flush=True)
        if args.port:
            print(f'Private teacher review at http://127.0.0.1:{args.port}/')
            print('Log in as reviewer. The private password file is', seed_review.password_path(works, identity))
            print('Use the same complete workspace list to reseed. REVIEW_APP=' + app)
            interactive_review(works)


if __name__ == '__main__':
    for sig in (signal.SIGTERM, signal.SIGHUP):
        signal.signal(sig, lambda *_: sys.exit(1))
    try:
        main()
    except (KeyboardInterrupt, EOFError):
        sys.exit(1)
    except (ValueError, KeyError, TypeError, OSError, subprocess.SubprocessError) as error:
        sys.exit(f'HOLD: {error}')
