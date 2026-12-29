"""Build the native Studio bin in verSHion's small, locked figures workspace."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tarfile

ROOT = Path(__file__).resolve().parents[1]
NAS = ROOT / 'deploy/nas'
ADAPTER = NAS / 'figures'
REPO = 'https://github.com/LeftHandDev57/verSHion'
SCHEMA = 2
# Reuse only the rendering hunks that support saved Studio settings. Science
# is already upstream. Keep our neutral periodic-table caption for students.
PATCHES = {
    'vershion-figures.patch': ['mod.rs', 'math.rs', 'physics/mechanics_figures/spring.rs', 'stats/scatter.rs'],
    'vershion-holdout.patch': ['math.rs', 'stats/scatter.rs'],
    'vershion-science.patch': ['chemistry/periodic.rs'],
    'figures/worksheet.patch': ['stats/scatter.rs', 'math.rs', 'science/chemistry.rs', 'mod.rs'],
}


def sha(data):
    return hashlib.sha256(data).hexdigest()


def locked_hash():
    digest = (ADAPTER / 'cargo-lock.sha256').read_text().strip()
    if not re.fullmatch('[0-9a-f]{64}', digest):
        raise ValueError('Expected a SHA-256 digest for figures-wasm/Cargo.lock')
    return digest


def provenance():
    revision = (ADAPTER / 'revision').read_text().strip()
    if not re.fullmatch('[0-9a-f]{40}', revision):
        raise ValueError('Expected a full verSHion revision')
    inputs = [ADAPTER / 'renderer.rs', Path(__file__), *(NAS / p for p in PATCHES)]
    hashes = {f.name: sha(f.read_bytes()) for f in inputs}
    contract = sha(json.dumps([revision, SCHEMA, locked_hash(), hashes], sort_keys=True).encode())
    return dict(repository=REPO, revision=revision, schema=SCHEMA, contract=contract)


def archive(source, dest):
    # Read the verified commit even when the caller has uncommitted edits.
    git = ['git', '--no-replace-objects', '-C', source, '-c', 'protocol.allow=never']
    env = dict(os.environ, GIT_NO_LAZY_FETCH='1')
    head = subprocess.check_output([*git, 'rev-parse', '--verify', 'HEAD'], env=env, text=True).strip()
    revision = provenance()['revision']
    if head != revision:
        raise ValueError(f'Wrong verSHion HEAD {head}, expected {revision}')
    bundle = dest / 'source.tar'
    with bundle.open('wb') as output:
        subprocess.run([*git, 'archive', revision, 'crates/figures', 'crates/figures-wasm',
                        'assets/fonts', 'LICENSE'], stdout=output, env=env, check=True)
    with tarfile.open(bundle) as tar:
        tar.extractall(dest, filter='data')
    bundle.unlink()
    if (dest / 'LICENSE').read_bytes() != (ROOT / 'includes/vendor/vershion/LICENSE').read_bytes():
        raise ValueError('Review the changed verSHion license before updating the package')
    if sha((dest / 'crates/figures-wasm/Cargo.lock').read_bytes()) != locked_hash():
        raise ValueError('Review the changed figures-wasm/Cargo.lock before updating the pin')


def prepare(dest):
    crate = dest / 'crates/figures'
    for patch, files in PATCHES.items():
        data = (NAS / patch).read_bytes()
        if patch == 'vershion-holdout.patch':
            # The function in this hunk's context is now public in the crate.
            data = data.replace(b'pub(crate) fn grid_render_with_diagnostics', b'pub fn grid_render_with_diagnostics')
        subprocess.run(['git', 'apply', '--no-index', *(f'--include=src/figures/{f}' for f in files)],
                       input=data, cwd=crate, check=True,
                       env=dict(os.environ, GIT_CEILING_DIRECTORIES=str(crate.parent)))
    # Keep text measurements independent of the build and web hosts.
    registry = crate / 'src/figures/mod.rs'
    text = registry.read_text()
    if text.count('db.load_system_fonts();') != 1:
        raise ValueError('Review upstream font discovery before refreshing the previews')
    registry.write_text(text.replace('db.load_system_fonts();', '// Use only bundled faces in Studio.'))
    # Archive mtimes can be older than a reused Cargo target directory.
    (crate / 'src/lib.rs').touch()
    bins = dest / 'crates/figures-wasm/src/bin'
    bins.mkdir(exist_ok=True)
    shutil.copyfile(ADAPTER / 'renderer.rs', bins / 'studio-figures.rs')


def cargo(dest, cache, image, *args, network=False):
    """The optional rootless build mounts just a staging tree and private Cargo caches."""
    home, target = cache / 'cargo', cache / 'target'
    for folder in (home, target):
        folder.mkdir(exist_ok=True)
    env = dict(CARGO_HOME=str(home), CARGO_TARGET_DIR=str(target), CARGO_BUILD_JOBS='1',
               CARGO_PROFILE_DEV_DEBUG='0', CARGO_PROFILE_DEV_OPT_LEVEL='1',
               CARGO_PROFILE_DEV_INCREMENTAL='false', CARGO_PROFILE_DEV_STRIP='symbols',
               STUDIO_FIGURE_CONTRACT=provenance()['contract'])
    workspace = 'crates/figures-wasm'
    prefix = []
    if image:
        env.update(CARGO_HOME='/cargo', CARGO_TARGET_DIR='/target')
        prefix = ['podman', 'run', '--rm', '--pull=never', '--cpus=1', '--memory=3500m',
                  '-v', f'{dest}:/build:Z', '-v', f'{home}:/cargo:Z', '-v', f'{target}:/target:Z',
                  '-w', f'/build/{workspace}']
        if not network:
            prefix.append('--network=none')
        for k, v in env.items():
            prefix += ['-e', f'{k}={v}']
        prefix.append(image)
    return subprocess.check_output([*prefix, 'cargo', *args], cwd=dest / workspace,
                                   env=dict(os.environ, **env) if not image else None)


def licenses(dest, package, cache, image):
    shutil.copyfile(dest / 'LICENSE', package / 'LICENSE')
    shutil.copyfile(dest / 'crates/figures-wasm/Cargo.lock', package / 'Cargo.lock')
    notices = package / 'licenses'
    notices.mkdir()
    for path in (dest / 'assets/fonts').glob('*'):
        if path.suffix in ('.txt', '.md'):
            shutil.copyfile(path, notices / path.name)
    metadata = json.loads(cargo(dest, cache, image, 'metadata', '--frozen', '--format-version=1'))
    home = Path('/cargo') if image else cache / 'cargo'
    deps = {}
    for entry in metadata['packages']:
        if not entry['source']:
            continue
        name = entry['name'] + '-' + entry['version']
        deps[name] = {k: entry[k] for k in ('license', 'repository', 'source')}
        folder = cache / 'cargo' / Path(entry['manifest_path']).parent.relative_to(home)
        if entry['name'] == 'equashion-font':
            folder = folder.parents[1]
        for path in folder.iterdir():
            if path.is_file() and path.name.upper().startswith(('LICENSE', 'COPYING', 'NOTICE', 'ATTRIBUTION')):
                (notices / name).mkdir(exist_ok=True)
                shutil.copyfile(path, notices / name / path.name)
        if entry['name'] == 'equashion-font':
            for path in (folder / 'assets/fonts').glob('OFL-*.txt'):
                shutil.copyfile(path, notices / name / path.name)
    (notices / 'dependencies.json').write_text(json.dumps(deps, sort_keys=True, indent=2) + '\n')


def build(dest, cache, image):
    prepare(dest)
    cargo(dest, cache, image, 'build', '--frozen', '--bin', 'studio-figures')
    package = dest / 'runtime'
    package.mkdir()
    shutil.copyfile(cache / 'target/debug/studio-figures', package / 'figures')
    (package / 'figures').chmod(0o755)
    licenses(dest, package, cache, image)
    (package / 'source.json').write_text(json.dumps(provenance(), indent=2) + '\n')
    return package
