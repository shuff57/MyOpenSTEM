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
from studio_figure_build import ROOT, SCHEMA, archive, build, cargo, locked_hash, manifest, provenance, sha

STUDIO = ROOT / 'img/studio'
LOCK = 'vershion.lock.json'


def png_hash(data, slug):
    if (data[:8] != b'\x89PNG\r\n\x1a\n' or data[12:16] != b'IHDR' or data[-8:-4] != b'IEND'
            or not 0 < math.prod(struct.unpack('>II', data[16:24])) <= 16_000_000):
        raise ValueError(f'Invalid PNG for {slug}')
    return sha(data)


def snapshot(figures, images, names=None):
    ids = {}
    for key, row in figures.items():
        if not re.fullmatch('[a-z0-9-]{1,90}', key):
            raise ValueError(f'Invalid ID {key}')
        name = names[key] if names is not None else key
        if names is not None and not re.fullmatch('vs-[a-f0-9]{64}', name):
            raise ValueError(f'Invalid current image for {key}')
        ids[key] = dict(row=sha(encode(row)), png=png_hash((images / f'{name}.png').read_bytes(), key))
    generator = sha(Path(__file__).read_bytes() + Path(__file__).with_name('studio_catalog.py').read_bytes())
    return dict(source=provenance(), generator=generator, cargoLock=locked_hash(), ids=ids)


def changes(before, after):
    added = sorted(after.keys() - before.keys())
    changed = sorted(key for key in before.keys() & after.keys() if before[key] != after[key])
    missing = sorted(before.keys() - after.keys())
    for task, keys in [('added', added), ('changed', changed), ('missing', missing)]:
        print(f'{len(keys)} {task}' + (' ' + ', '.join(keys) if keys else ''))
    return added or changed or missing


def image_ids(snapshot):
    ids = {}
    for slug, item in snapshot['ids'].items():
        if not re.fullmatch('[a-f0-9]{64}', item['png']):
            raise ValueError(f'Invalid image hash for {slug}')
        ids[slug] = 'vs-' + item['png']
    return ids


def check_retained(studio, figures, retained):
    # Existing assessment HTML and location grades must keep the original
    # pixels. Keep the first bare path and every earlier published hash.
    if set(figures) - retained.keys():
        raise ValueError('Missing original figure references')
    for name, digest in retained.items():
        if not re.fullmatch('[a-z0-9-]{1,90}', name) or (name not in figures and name != 'vs-' + digest):
            raise ValueError(f'Invalid retained image {name}')
        if png_hash((studio / f'{name}.png').read_bytes(), name) != digest:
            raise ValueError(f'Changed retained image {name}')


def verify(studio, expected=None):
    catalog, lock = read(studio / 'catalog.json'), read(studio / LOCK)
    if catalog.get('vershion') != provenance() or lock['source'] != provenance():
        raise ValueError('Stale verSHion revision, schema or renderer contract')
    figures = editable(catalog)
    names = catalog['figureImages']
    if names != image_ids(lock):
        raise ValueError('Catalog image IDs and renderer snapshot disagree')
    actual = snapshot(figures, studio, names)
    retained = lock.pop('retained')
    if changes(lock['ids'], actual['ids']) or encode(lock) != encode(actual):
        raise ValueError('Catalog, parameter order, generator or PNG drift')
    if expected is not None and encode(expected) != encode(actual):
        changes(actual['ids'], expected['ids'])
        raise ValueError('Installed catalog and renderer disagree')
    check_retained(studio, figures, retained)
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
    if read(package / 'build.json') != manifest(package):
        raise ValueError('Runtime executable, build environment or licensing notices changed')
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
    names = image_ids(lock)
    if 'figureImages' in catalog:
        previous = read(studio / LOCK)
        retained = previous['retained']
        check_retained(studio, old, retained)
        if image_ids(previous) != catalog['figureImages']:
            raise ValueError('Restore the prior image mapping before refreshing')
        images = {key: item['png'] for key, item in previous['ids'].items()}
        for name in set(catalog['figureImages'].values()) - set(names.values()):
            retained[name] = name[3:]
    else:
        images = {key: png_hash((studio / f'{key}.png').read_bytes(), key) for key in old}
        retained = images.copy()
    print('Comparing default PNGs')
    changes(images, {key: data['png'] for key, data in lock['ids'].items()})
    others = {k: v for k, v in catalog['figures'].items() if k not in old}
    catalog.update(figures={**figures, **others}, vershion=lock['source'], figureImages=names)
    with tempfile.TemporaryDirectory(dir=studio) as folder:
        stage = Path(folder)
        for name in retained:
            shutil.copyfile(studio / f'{name}.png', stage / f'{name}.png')
        for slug, name in names.items():
            source = dest / f'{slug}.png'
            if slug not in retained:
                retained[slug] = lock['ids'][slug]['png']
                shutil.copyfile(source, stage / f'{slug}.png')
            retained.pop(name, None)
            shutil.copyfile(source, stage / f'{name}.png')
        (stage / 'catalog.json').write_bytes(encode(catalog))
        history = dict(sorted(retained.items()))
        (stage / LOCK).write_text(json.dumps(dict(lock, retained=history), ensure_ascii=False, indent=2) + '\n')
        verify(stage, lock)
        files = sorted(stage.glob('*.png')) + [stage / LOCK, stage / 'catalog.json']
        for path in files:
            path.chmod(0o644)
            target = studio / path.name
            if path.suffix == '.png' and target.exists() and target.read_bytes() != path.read_bytes():
                raise ValueError(f'Refusing to overwrite published image {path.name}')
        # A missing or unwritable package destination must not change the site.
        if runtime is not None:
            publish(dest / 'runtime', runtime)
        for path in files:
            target = studio / path.name
            if not target.exists() or target.read_bytes() != path.read_bytes():
                path.replace(target)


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
