"""Copy Studio's small, pinned bookSHelf figure catalog from an existing local Git repository.

python3 util/studio_book_recipes.py /path/to/bookSHelf [--check] [--render]

The normal build and --check need only Python and Git. --render also regenerates or
compares the public PNGs using Python Playwright with Chromium. PNG output
depends on Chromium and the host fonts. The published SVG digests are portable.
"""
import argparse
import base64
import hashlib
import json
from pathlib import Path
import re
import subprocess
import sys


ROOT = Path(__file__).resolve().parents[1]
REVISION = 'c4f4890232a8e7edb40eda2216151428d6b1316f'
DIAGRAM_REVISION = 'aa7d3563c8f84d1204f0d3d4d90fa053b5c998c8'
EDITOR = 'docs/_figure-editor/'
ASSETS = ('controls.js', 'drafts.js', 'etree.js', 'palettes.js', 'recipes.js',
          'wasm/vershion_figures_wasm.js', 'wasm/vershion_figures_wasm_bg.wasm')
SLUGS = ('density-by-displacement', 'definition-measurement', 'meniscus-at-eye-level',
         'meteorite-neon-spectrum', 'solubility-observations')
DIAGRAMS = ('molecular-prefixes', 'acid-name-patterns', 'thermal-equilibrium',
            'mass-moles-entities', 'limiting-particle-counts', 'valence-transfer',
            'dilution-comparison', 'boyle-comparison')


def render(figures):
    from playwright.sync_api import sync_playwright

    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        try:
            page = browser.new_page(offline=True)
            for slug, svg in figures.items():
                # Decode the textbook's static print state. SVG image decoders
                # can ignore the embedding page's reduced motion preference.
                svg = re.sub(rb'^@media screen and \(prefers-reduced-motion:no-preference\)\{[^\n]*\}\n',
                             b'', svg, flags=re.MULTILINE)
                if b'animation:' in svg:
                    raise ValueError('Review the print state of ' + slug)
                data = page.evaluate("""async svg => {
                    const img = new Image();
                    img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
                    await img.decode();
                    const c = document.createElement('canvas');
                    c.width = img.naturalWidth * 2;
                    c.height = img.naturalHeight * 2;
                    const ctx = c.getContext('2d');
                    ctx.fillStyle = '#fff';
                    ctx.fillRect(0, 0, c.width, c.height);
                    ctx.drawImage(img, 0, 0, c.width, c.height);
                    return c.toDataURL().split(',')[1];
                }""", svg.decode())
                yield ROOT / 'img/studio' / f'book-chem-11-{slug}.png', base64.b64decode(data, validate=True)
        finally:
            browser.close()


def public_runtime(asset):
    # Only remap the reviewed build's Rust diagnostic paths. Preserve byte
    # offsets and string lengths in the WASM data segments.
    if hashlib.sha256(asset).hexdigest() != 'c885b79a26c69cf758584311d8a5bb067a2a89671da035ec978d734a0190a103':
        raise ValueError('Review the new figure runtime before publishing it.')
    clean, count = re.subn(rb'/home/[^/\x00-\x20]+/(?=Documents/GitHub/|\.cargo/)', b'/build/worker/', asset)
    if count != 353 or len(clean) != len(asset) or b'/home/' in clean:
        raise ValueError('Unexpected figure runtime build paths.')
    return clean


def snapshot(book, revision, slugs, raster):
    def read(path, rev=revision):
        return subprocess.check_output(['git', '--no-replace-objects', '-C', str(book), 'show', f'{rev}:{path}'])

    dest = ROOT / 'javascript' / 'bookshelf' / revision[:10]
    geometry = revision == DIAGRAM_REVISION
    manifest = json.loads(read(EDITOR + 'manifest.json'))
    expected = SLUGS + DIAGRAMS if geometry else SLUGS
    if manifest['book_slug'] != 'chem-11' or tuple(e['slug'] for e in manifest['figures']) != expected:
        raise ValueError('Review the published figure list before updating this snapshot.')
    public, figures = [], {}
    for entry in manifest['figures']:
        if entry['slug'] not in slugs:
            continue
        # Section ties, worked examples and editorial notes belong to the book.
        clean = {k: entry[k] for k in ('slug', 'figure_number', 'title', 'alt', 'cls', 'generator', 'recipe', 'params')}
        slug = clean['slug']
        svg = read(EDITOR + f'published/{slug}.svg')
        figures[slug] = svg
        public.append(dict(clean, svgHash=hashlib.sha256(svg).hexdigest()))
    yield dest / 'LICENSE', read('docs/tools/vershion/LICENSE')
    for name in ASSETS:
        asset = read(EDITOR + name)
        if geometry and name not in ('etree.js', 'palettes.js', 'recipes.js'):
            # Both snapshots share the local controls, draft format and
            # WASM runtime. Refuse to silently pair a different runtime.
            if asset != read(EDITOR + name, REVISION):
                raise ValueError('Review changed bookSHelf dependency ' + name)
            continue
        yield dest / name, public_runtime(asset) if name.endswith('.wasm') else asset
    js = ('// Generated by util/studio_book_recipes.py from the published bookSHelf figures.\n'
          f"export const revision = '{revision}';\n"
          f"export const book = '{manifest['book_slug']}';\n"
          'export const entries = ' + json.dumps(public, ensure_ascii=False, indent=4) + ';\n')
    yield dest / 'figures.js', js.encode()
    if raster:
        yield from render(figures)


def bundle(book, raster):
    yield from snapshot(book, REVISION, SLUGS, raster)
    yield from snapshot(book, DIAGRAM_REVISION, DIAGRAMS, raster)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('book', type=Path, help='Local bookSHelf Git directory containing the pinned revision')
    parser.add_argument('--check', action='store_true', help='Check without writing files')
    parser.add_argument('--render', action='store_true', help='Include the pre-rendered student PNGs')
    args = parser.parse_args()
    files = dict(bundle(args.book, args.render))
    mismatch = False
    for path, data in files.items():
        if args.check:
            if not path.is_file() or path.read_bytes() != data:
                print('Missing or stale', path.relative_to(ROOT), file=sys.stderr)
                mismatch = True
        elif not path.is_file() or path.read_bytes() != data:
            path.parent.mkdir(exist_ok=True, parents=True)
            path.write_bytes(data)
    if mismatch:
        return 1
    print('Verified' if args.check else 'Prepared', len(files), 'files for', len(SLUGS + DIAGRAMS),
          'CHEM 11 figures at', REVISION[:10], 'and', DIAGRAM_REVISION[:10])
    return 0


if __name__ == '__main__':
    sys.exit(main())
