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
# Release environment for the Debian Bookworm PHP container. Review these
# alongside the patch stack when changing the Rust compiler or the app base.
TARGET = 'x86_64-unknown-linux-gnu'
GLIBC = (2, 36)
RUSTC = 'rustc 1.101.0 (4fe83d837 2026-12-22)'
CARGO = 'cargo 1.101.0 (6b5fa4792 2026-12-16)'
# Reuse only the rendering hunks that support saved Studio settings. Science
# is already upstream. Keep our neutral periodic-table caption for students.
PATCHES = {
    'vershion-figures.patch': ['mod.rs', 'math.rs', 'physics/mechanics_figures/spring.rs', 'stats/scatter.rs'],
    'vershion-holdout.patch': ['math.rs', 'stats/scatter.rs'],
    'vershion-science.patch': ['chemistry/periodic.rs'],
    'figures/worksheet.patch': ['stats.rs', 'stats/scatter.rs', 'math.rs', 'science/chemistry.rs', 'mod.rs'],
    'figures/diagnostics.patch': [
        'chart.rs', 'stats/bar.rs', 'biology/actionpotential.rs', 'biology/energypyramid.rs',
        'biology/soiltexture.rs', 'biology/cellcycle.rs', 'computing/tree_diagram.rs',
        'computing/graph_diagram.rs', 'computing/logic_circuit.rs',
    ],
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


def cargo(dest, cache, image, *args, network=False, program='cargo'):
    """The optional rootless build mounts just a staging tree and private Cargo caches."""
    home, target = cache / 'cargo', cache / 'target'
    for folder in (home, target):
        folder.mkdir(exist_ok=True)
    workspace = 'crates/figures-wasm'
    # Cargo merges configuration from CARGO_HOME and every ancestor of
    # its working directory. Even [env] can redirect a rustup proxy after
    # the version probe. The container sees only the staged subtree.
    cwd = (dest / workspace).resolve()
    configs = [home]
    for directory in (cwd, *cwd.parents):
        configs.append(directory / '.cargo')
        if image and directory == dest.resolve():
            break
    for directory in configs:
        if any((directory / name).exists() for name in ('config', 'config.toml')):
            raise ValueError(f'Use a dedicated figure cache without Cargo configuration overrides in {directory}')
    # Bind Cargo to the same rustc on PATH as the explicit version probe.
    # Empty wrapper settings disable inherited build.rustc-*-wrapper entries.
    env = dict(CARGO_HOME=str(home), CARGO_TARGET_DIR=str(target), CARGO_BUILD_TARGET=TARGET, CARGO_BUILD_JOBS='1',
               RUSTC='rustc', RUSTC_WRAPPER='', RUSTC_WORKSPACE_WRAPPER='', CARGO_ENCODED_RUSTFLAGS='',
               CARGO_PROFILE_DEV_DEBUG='0', CARGO_PROFILE_DEV_OPT_LEVEL='1',
               CARGO_PROFILE_DEV_INCREMENTAL='false', CARGO_PROFILE_DEV_STRIP='symbols',
               STUDIO_FIGURE_CONTRACT=provenance()['contract'])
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
    # Do not inherit build flags, wrappers, Cargo profile overrides or linker
    # settings. A private, reused cache must never pick up a stray executable.
    host = {k: os.environ[k] for k in ('PATH', 'HOME', 'RUSTUP_HOME', 'RUSTUP_TOOLCHAIN') if k in os.environ}
    return subprocess.check_output([*prefix, program, *args], cwd=cwd,
                                   env=dict(host, **env) if not image else None)


def executable(messages, cache, image):
    candidates = []
    for line in messages.splitlines():
        item = json.loads(line)
        if (item.get('reason') == 'compiler-artifact' and item['target']['name'] == 'studio-figures'
                and item.get('executable')):
            candidates.append(Path(item['executable']))
    if len(candidates) != 1:
        raise ValueError('Expected one Studio binary from Cargo')
    root = cache / 'target'
    path = candidates[0].relative_to('/target' if image else root)
    if path.parts[0] != TARGET or '..' in path.parts or not (root / path).resolve().is_relative_to(root):
        raise ValueError('Unexpected Cargo artifact path')
    return root / path


def manifest(package):
    binary = package / 'figures'
    with binary.open('rb') as stream:
        header = stream.read(20)
    if header[:6] != b'\x7fELF\x02\x01' or header[18:20] != b'\x3e\x00':
        raise ValueError('Expected an x86-64 Linux renderer')
    versions = subprocess.check_output(['readelf', '--version-info', binary], env={'LC_ALL': 'C'}, text=True)
    libc = max((int(a), int(b)) for a, b in re.findall(r'GLIBC_(\d+)\.(\d+)', versions))
    if libc > GLIBC:
        raise ValueError(f'Renderer requires a newer glibc than {GLIBC}')
    notices = {str(p.relative_to(package)): sha(p.read_bytes())
               for p in sorted((package / 'licenses').rglob('*')) if p.is_file()}
    return dict(target=TARGET, rustc=RUSTC, cargo=CARGO, glibc='.'.join(map(str, libc)),
                executable=sha(binary.read_bytes()), notices=notices)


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
    for program, expected in [('cargo', CARGO), ('rustc', RUSTC)]:
        actual = cargo(dest, cache, image, '-V', program=program).decode().strip()
        if actual != expected:
            raise ValueError(f'Expected {expected}, got {actual}')
    prepare(dest)
    messages = cargo(dest, cache, image, 'build', '--frozen', '--target', TARGET, '--bin', 'studio-figures',
                     '--message-format=json-render-diagnostics')
    package = dest / 'runtime'
    package.mkdir()
    shutil.copyfile(executable(messages, cache, image), package / 'figures')
    (package / 'figures').chmod(0o755)
    licenses(dest, package, cache, image)
    (package / 'build.json').write_text(json.dumps(manifest(package), indent=2) + '\n')
    (package / 'source.json').write_text(json.dumps(provenance(), indent=2) + '\n')
    return package
