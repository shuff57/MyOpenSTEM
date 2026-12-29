"""Compare the pinned registry and its own SVG census before/after Studio overlays.

Offline after util/studio_figures.py fetch. Pass the same --source, --cache
and optional --image flags. Only the build cache is written. No desktop app.
"""
import argparse
from collections import Counter
import json
from pathlib import Path
import shutil
import sys
import tempfile

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'util'))
from studio_figure_build import archive, cargo, prepare, sha
from studio_catalog import editable, field, read
from studio_figures import STUDIO, verify

EXTRA = {
    'spring': {'unloaded_length', 'loaded_length', 'no_load_label'},
    'coordinate-grid': {'polygons', 'shape_shade', 'shape_fill'},
    'scatterplot': {'circle_point', 'clock_hours', 'connect_points', 'break_x', 'break_y'},
}

# A count alone can hide a new mismatch when a different case starts
# matching. Name the exact reviewed exceptions for the current pin.
DIFFERENCES = {
    'lab-apparatus__instrument_2', 'lewis-vsepr__molecule_1',
    *('periodic-table__' + suffix for suffix in (
        'block_0', 'block_1', 'block_2', 'defaults', 'ex0', 'ex1', 'ex2', 'ex4', 'ex6',
        'key_flip', 'label_size_0', 'label_size_1', 'label_size_2', 'labels_0', 'labels_1',
        'labels_2', 'show_answers_flip', 'show_mass_flip', 'start', 'student', 'style_0',
        'style_1', 'trends_0', 'trends_1', 'trends_2',
    )),
}

# The regular upstream census cannot exercise Studio's extra settings.
# Keep the regression separate from the upstream case counts.
BREAKS = r'''
    let def = registry().into_iter().find(|d| d.id == "scatterplot").unwrap();
    let mut p = start_params(&def);
    p.set_s("axes_mode", "Manual");
    p.set_s("pts", "6,18\n8,20\n10,21");
    p.set_b("fit", false);
    for (axis, low) in [("x", 6.), ("y", 18.)] {
        p.set_f(&format!("{axis}min"), low);
        p.set_f(&format!("{axis}max"), low + 5.);
        p.set_f(&format!("{axis}step"), 1.);
        p.set_s(&format!("{axis}_numbers"), "Every line");
        p.set_b(&format!("break_{axis}"), true);
    }
    let rendered = (def.render)(&p);
    assert!(rendered.contains(">6</text>") && rendered.contains(">18</text>"),
            "A break replaced a positive minimum tick");
    assert!(rendered.matches("<circle").count() >= 3, "Missing first point");
'''


def probe(dest, cache, image, adapted=False):
    # Reuse the upstream census, including the example and setup lists,
    # choice options, boolean flips, numerical nudges and composite presets.
    # Only adapt the ignored test's entry point to the small native workspace.
    crate = dest / 'crates/figures'
    source = (crate / 'src/figures/census.rs').read_text()
    dump = source[source.index('fn put('):source.index('// ---- baseline gate')]
    dump = dump[:dump.index('#[test]')] + '''fn main() {
    let dir = std::path::PathBuf::from("census");
    for def in registry() {
        let mut row = schema::param_schema(&def);
        row["paired"] = has_answer_pair(&def).into();
        println!("{}", row);
        if let Some((student, _)) = answer_pair(&def, &start_params(&def)) {
            put(&dir, format!("{}__student", def.id), &student);
        }
    }
''' + (BREAKS if adapted else '') + dump[dump.index('    let mut n = 0;'):]
    workspace = dest / 'crates/figures-wasm'
    bins = workspace / 'src/bin'
    bins.mkdir(exist_ok=True)
    (bins / 'census.rs').write_text('use vershion_figures::figures::*;\n' + dump)
    out = workspace / 'census'
    out.mkdir()
    (crate / 'src/lib.rs').touch()
    rows = cargo(dest, cache, image, 'run', '--frozen', '--quiet', '--bin', 'census')
    cases = {path.stem: sha(path.read_bytes()) for path in out.glob('*.svg')}
    shutil.rmtree(out)
    return [json.loads(line) for line in rows.splitlines()], cases


def check_schema(pristine, adapted, studio):
    library = editable(read(studio / 'catalog.json'))
    assert list(library) == [r['id'] for r in pristine] == [r['id'] for r in adapted], 'Changed registry'
    total = paired = 0
    for native, row in zip(pristine, adapted):
        slug = native['id']
        extra = EXTRA.get(slug, set())
        offered = {p['key'] for p in row['params']}
        assert offered - {p['key'] for p in native['params']} == extra, slug
        assert dict(row, params=[p for p in row['params'] if p['key'] not in extra]) == native, slug
        title, _, blurb, settings = library[slug]
        assert (title, blurb) == (native['title'], native['blurb']), slug
        assert list(settings) == [p['key'] for p in row['params']], slug
        for p in row['params']:
            control = settings[p['key']]
            meta = {k: v for k, v in control[4].items() if k not in ('display', 'student')}
            assert field(p) == [*control[:4], meta], (slug, p['key'])
        assert native['paired'] == any('student' in p[4] for p in settings.values()), slug
        total += len(native['params'])
        paired += int(native['paired'])
    print(f'{len(pristine)} IDs, {total} upstream parameters, {sum(map(len, EXTRA.values()))} Studio additions, '
          f'{paired} student pairs verified')


def check_census(native, studio):
    added, missing = studio.keys() - native.keys(), native.keys() - studio.keys()
    changed = sorted(k for k in native.keys() & studio.keys() if native[k] != studio[k])
    for case in ('start', 'student'):
        cases = [k for k in native if k.endswith('__' + case)]
        diff = [k.split('__')[0] for k in cases if native[k] != studio.get(k)]
        print(f'{case} SVG matches {len(cases)-len(diff)}/{len(cases)}. Differences {sorted(diff)}')
    count = Counter(k.split('__')[0] for k in changed)
    upstream = [k for k in native if not k.endswith('__student')]
    print(f'{sum(native[k] == studio.get(k) for k in upstream)}/{len(upstream)} upstream census SVGs identical')
    print(f'{len(native) - len(changed) - len(missing)}/{len(native)} shared SVGs identical. '
          f'{len(added)} added, {len(missing)} missing. Differences {dict(count)}')
    print('Extra cases', sorted(added))
    assert native and not missing, sorted(missing)
    print('Changed cases', changed)
    assert set(changed) == DIFFERENCES, sorted(set(changed) ^ DIFFERENCES)
    assert added == {'coordinate-grid__shape_fill_flip', 'coordinate-grid__shape_shade_flip',
                     'scatterplot__break_x_flip', 'scatterplot__break_y_flip',
                     'scatterplot__circle_point_third', 'scatterplot__clock_hours_flip',
                     'scatterplot__connect_points_flip'}, sorted(added)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source', required=True, type=Path)
    parser.add_argument('--image')
    parser.add_argument('--cache', type=Path, default=Path.home() / '.cache/studio-figures')
    parser.add_argument('--studio-dir', type=Path, default=STUDIO)
    args = parser.parse_args()
    verify(args.studio_dir)
    cache = args.cache.resolve()
    with tempfile.TemporaryDirectory(dir=cache) as tmp:
        tree = Path(tmp)
        archive(args.source, tree)
        upstream, native = probe(tree, cache, args.image)
        prepare(tree)
        overlay, studio = probe(tree, cache, args.image, adapted=True)
        check_schema(upstream, overlay, args.studio_dir)
        check_census(native, studio)
