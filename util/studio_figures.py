#!/usr/bin/env python3
"""Refresh or verify only Studio's verSHion figures. See docs/studio-figures.md."""

import argparse
import json
import math
from pathlib import Path
import re
import shutil
import struct
import subprocess
import sys
import tempfile

sys.dont_write_bytecode = True
from studio_catalog import compatible, editable, encode, project, read
from studio_figure_build import ROOT, SCHEMA, archive, build, cargo, locked_hash, provenance, sha

STUDIO = ROOT / 'img/studio'
LOCK = 'vershion.lock.json'


def png_hash(data, slug):
    if (data[:8] != b'\x89PNG\r\n\x1a\n' or data[12:16] != b'IHDR' or data[-8:-4] != b'IEND'
            or not 0 < math.prod(struct.unpack('>II', data[16:24])) <= 16_000_000):
        raise ValueError(f'Invalid PNG for {slug}')
    return sha(data)


def snapshot(figures, images):
    ids = {}
    for key, row in figures.items():
        if not re.fullmatch('[a-z0-9-]{1,90}', key):
            raise ValueError(f'Invalid ID {key}')
        ids[key] = dict(row=sha(encode(row)), png=png_hash((images / f'{key}.png').read_bytes(), key))
    generator = sha(Path(__file__).read_bytes() + Path(__file__).with_name('studio_catalog.py').read_bytes())
    return dict(source=provenance(), generator=generator, cargoLock=locked_hash(), ids=ids)


def changes(before, after):
    added = sorted(after.keys() - before.keys())
    changed = sorted(key for key in before.keys() & after.keys() if before[key] != after[key])
    missing = sorted(before.keys() - after.keys())
    for task, keys in [('added', added), ('changed', changed), ('missing', missing)]:
        print(f'{len(keys)} {task}' + (' ' + ', '.join(keys) if keys else ''))
    return added or changed or missing


def verify(studio, expected=None):
    catalog, lock = read(studio / 'catalog.json'), read(studio / LOCK)
    if catalog.get('vershion') != provenance() or lock['source'] != provenance():
        raise ValueError('Stale verSHion revision, schema or renderer contract')
    figures = editable(catalog)
    actual = snapshot(figures, studio)
    if changes(lock['ids'], actual['ids']) or encode(lock) != encode(actual):
        raise ValueError('Catalog, parameter order, generator or PNG drift')
    if expected is not None and encode(expected) != encode(actual):
        changes(actual['ids'], expected['ids'])
        raise ValueError('Installed catalog and renderer disagree')
    summary(figures)


def summary(figures):
    params = [row[3] for row in figures.values()]
    paired = sum(any('student' in p[4] for p in fields.values()) for fields in params)
    print(f'{len(figures)} figures, {sum(map(len, params))} parameters, {paired} student pairs '
          f'· schema v{SCHEMA} · {provenance()["revision"]}')


def generate(package, dest):
    source = provenance()
    if read(package / 'source.json') != source:
        raise ValueError('Runtime is from a different source or renderer')
    if (package / 'LICENSE').read_bytes() != (ROOT / 'includes/vendor/vershion/LICENSE').read_bytes():
        raise ValueError('Invalid package license')
    if sha((package / 'Cargo.lock').read_bytes()) != locked_hash():
        raise ValueError('Runtime Cargo.lock does not match the reviewed lockfile')
    binary = package / 'figures'
    env = {'CHEAPIMPORT_CLIP_CHECK': '1'}
    exported = json.loads(subprocess.check_output([binary, 'catalog'], env=env, timeout=30))
    if exported['contract'] != source['contract']:
        raise ValueError('Unexpected renderer contract')
    figures = project(exported['figures'])
    for key in figures:
        png = subprocess.check_output([binary, 'render', key, source['contract']], input=b'{}', env=env, timeout=15)
        (dest / f'{key}.png').write_bytes(png)
    return figures, snapshot(figures, dest)


def publish(package, runtime):
    # Install a new directory. Never replace a mounted or previously built binary.
    with tempfile.TemporaryDirectory(dir=runtime.parent) as folder:
        target = Path(folder) / 'package'
        shutil.copytree(package, target)
        for path in [target, *target.rglob('*')]:
            path.chmod(0o755 if path.is_dir() or path == target / 'figures' else 0o644)
        if runtime.exists():
            raise FileExistsError(runtime)
        target.rename(runtime)


def update(studio, dest, figures, lock, runtime=None):
    catalog = read(studio / 'catalog.json')
    old = editable(catalog)
    print('Comparing editable catalog entries')
    changes(old, figures)
    compatible(old, figures)
    images = {key: sha(path.read_bytes()) for key in old if (path := studio / f'{key}.png').is_file()}
    print('Comparing default PNGs')
    changes(images, {key: data['png'] for key, data in lock['ids'].items()})
    others = {k: v for k, v in catalog['figures'].items() if k not in old}
    catalog.update(figures={**figures, **others}, vershion=lock['source'])
    (dest / 'catalog.json').write_bytes(encode(catalog))
    (dest / LOCK).write_text(json.dumps(lock, ensure_ascii=False, indent=2) + '\n')
    # Validate the complete generation before replacing any public file.
    verify(dest, lock)
    with tempfile.TemporaryDirectory(dir=studio) as folder:
        stage = Path(folder)
        names = [f'{key}.png' for key in figures] + ['catalog.json', LOCK]
        for name in names:
            shutil.copyfile(dest / name, stage / name)
            (stage / name).chmod(0o644)
        # A missing or unwritable package destination must not change the site.
        if runtime is not None:
            publish(dest / 'runtime', runtime)
        for name in names:
            target = studio / name
            if not target.exists() or target.read_bytes() != (stage / name).read_bytes():
                (stage / name).replace(target)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=['check', 'fetch', 'build', 'update'])
    parser.add_argument('--source', type=Path, help='Trusted local verSHion checkout at the pin')
    parser.add_argument('--runtime', type=Path, help='New package directory, or an existing package for check')
    parser.add_argument('--studio-dir', type=Path, default=STUDIO, help='Existing img/studio, including catalog.json')
    parser.add_argument('--image', help='Optional local rootless Podman Rust image (never pulled)')
    parser.add_argument('--cache', type=Path, default=Path.home() / '.cache/studio-figures')
    args = parser.parse_args()
    if args.action == 'check':
        if args.source and args.runtime:
            parser.error('Check either a checkout or a package')
        if not args.source and not args.runtime:
            return verify(args.studio_dir)
    elif not args.source:
        parser.error('Pass --source')
    elif args.action == 'fetch':
        if args.runtime:
            parser.error('fetch only populates the Cargo cache')
    elif not args.runtime or args.runtime.exists() or args.runtime.is_symlink() or not args.runtime.parent.is_dir():
        parser.error('Pass --runtime with a new directory under an existing parent')

    cache = args.cache.resolve()
    cache.mkdir(parents=True, exist_ok=True, mode=0o700)
    with tempfile.TemporaryDirectory(dir=cache) as tmp:
        dest = Path(tmp)
        if args.source:
            archive(args.source, dest)
            if args.action == 'fetch':
                cargo(dest, cache, args.image, 'fetch', '--locked', network=True)
                return
            package = build(dest, cache, args.image)
        else:
            package = args.runtime.resolve()
        figures, lock = generate(package, dest)
        if args.action == 'update':
            update(args.studio_dir, dest, figures, lock, args.runtime)
        else:
            verify(args.studio_dir, lock)
        if args.action == 'build':
            publish(package, args.runtime)
        if args.action in ('update', 'build'):
            print(f'Packaged {args.runtime.resolve()}')


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, TypeError, KeyError, IndexError, subprocess.SubprocessError) as error:
        sys.exit(f'Figure {sys.argv[1]} failed: {error}')
