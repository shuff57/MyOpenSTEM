"""Fast offline drift and compatibility checks. Run with python3 -B."""
from contextlib import redirect_stdout
from copy import deepcopy
import io
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[1]
sys.dont_write_bytecode = True
sys.path.insert(0, str(ROOT / 'util'))
from studio_catalog import compatible, encode, field, project, read
from studio_figure_build import TARGET, cargo, executable, provenance
from studio_figures import LOCK, STUDIO, image_ids, snapshot, update, verify


def registry():
    return dict(version=2, id='new-example', title='Example', blurb='Synthetic', subject='Physics',
                labels={'level': 'Level (cm)'}, student=[['reveal', [], False]], params=[
                    dict(key='level', label='Level', hint='Use centimetres', default=0.5,
                         kind=dict(type='float', min=0, max=10, step=0.25)),
                    dict(key='style', label='', hint='', default='10',
                         kind=dict(type='choice', options=['10', '1', 'A | B'])),
                    dict(key='reveal', label='Reveal', hint='', default=True, kind=dict(type='bool')),
                    dict(key='points', label='Samples', hint='', default='', kind=dict(type='data', columns=2)),
                ])


class FigureProjection(unittest.TestCase):
    def test_new_registration_preserves_schema_and_order(self):
        example = registry()
        first = project([example])
        self.assertEqual(first, project([example]))
        title, subject, _, params = first['new-example']
        self.assertEqual((title, subject), ('Example', 'Physics'))
        self.assertEqual(list(params), [p['key'] for p in example['params']])
        self.assertEqual(params['style'][4]['options'], ['10', '1', 'A | B'])
        self.assertEqual(params['level'], ['Level', 'number', '0..10', 0.5,
                         dict(type='float', min=0, max=10, step=0.25, display='Level (cm)', hint='Use centimetres')])
        self.assertEqual(params['reveal'][4]['student'], [[], False])
        self.assertEqual(params['points'][1:3], ['multiline', 'one x, y per line'])
        compatible(first, project([example, dict(example, id='another-new-id')]))

    def test_reject_bad_metadata(self):
        row = registry()
        for rows in ([], [row, row], [dict(row, version=3)], [dict(row, id='shelf-a')], [dict(row, id='vs-a')],
                     [dict(row, id='../x')], [dict(row, params=[])],
                     [dict(row, params=row['params'] * 2)], [dict(row, student=[['style', [], 'not-a-choice']])],
                     [dict(row, labels={'missing': 'Absent'})]):
            with self.subTest(rows=rows), self.assertRaises((ValueError, KeyError)):
                project(rows)
        for kind, default in ((dict(type='unknown'), 'x'), (dict(type='int', min=1, max=2), True),
                              (dict(type='choice', options=['a', 'a']), 'a'),
                              (dict(type='choice', options=['a']), 'b'),
                              (dict(type='float', min=1, max=3, step=1), float('nan')),
                              (dict(type='data', columns=0), ''), (dict(type='color', palette=['x']), '#aaaaaa')):
            with self.subTest(kind=kind), self.assertRaises(ValueError):
                field(dict(key='setting', label='Label', hint='', kind=kind, default=default))

    def test_breaking_changes_are_not_silently_accepted(self):
        old = project([registry()])
        new = deepcopy(old)
        with self.assertRaisesRegex(ValueError, 'previously installed'):
            compatible(old, {})
        del new['new-example'][3]['points']
        with self.assertRaisesRegex(ValueError, 'incompatible setting'):
            compatible(old, new)
        changed_default = registry()
        changed_default['params'][2]['default'] = False
        with self.assertRaisesRegex(ValueError, 'sparse'):
            compatible(old, project([changed_default]))
        for index, changes in ((0, dict(max=3)), (0, dict(min=0.25)), (1, dict(options=['10', '1'])),
                               (3, dict(columns=3)), (3, dict(type='long'))):
            row = registry()
            row['params'][index]['kind'].update(changes)
            with self.subTest(changes=changes), self.assertRaises(ValueError):
                compatible(old, project([row]))

    def test_staging_keeps_independent_catalog_content(self):
        with tempfile.TemporaryDirectory() as directory, redirect_stdout(io.StringIO()):
            studio = Path(directory)
            source = studio / 'generated'
            source.mkdir()
            other = {'shelf-test': ['X', 'Synthetic', 'Y', {}], 'native-test': ['Z', 'Test', 'T', {}]}
            initial = dict(figures=other, sections=[['existing']], unrelated={'value': 'test'})
            (studio / 'catalog.json').write_bytes(encode(initial))
            figures = project([registry()])
            (source / 'new-example.png').write_bytes((STUDIO / 'spring.png').read_bytes())
            lock = snapshot(figures, source)
            update(studio, source, figures, lock)
            result = read(studio / 'catalog.json')
            self.assertEqual(result, dict(initial, figures={**figures, **other}, vershion=provenance(),
                                          figureImages=image_ids(lock)))
            before = {p.name: p.stat().st_mtime_ns for p in studio.iterdir() if p.is_file()}
            update(studio, source, figures, lock)
            self.assertEqual(before, {p.name: p.stat().st_mtime_ns for p in studio.iterdir() if p.is_file()})
            verify(studio)
            with self.assertRaisesRegex(ValueError, 'previously installed'):
                update(studio, source, {}, lock)
            self.assertEqual(read(studio / 'catalog.json'), result)

    def test_updated_picker_preserves_prior_published_pixels(self):
        with tempfile.TemporaryDirectory() as directory, redirect_stdout(io.StringIO()):
            studio = Path(directory)
            source = studio / 'generated'
            source.mkdir()
            (studio / 'catalog.json').write_bytes(encode(dict(figures={}, sections=[])))
            figures = project([registry()])
            history = {}
            for slug in ['spring', 'bar-chart', 'triangle', 'bar-chart']:
                data = (STUDIO / f'{slug}.png').read_bytes()
                (source / 'new-example.png').write_bytes(data)
                lock = snapshot(figures, source)
                update(studio, source, figures, lock)
                current = read(studio / 'catalog.json')['figureImages']['new-example']
                self.assertEqual(current, 'vs-' + lock['ids']['new-example']['png'])
                history[current] = data
                history.setdefault('new-example', data)
                for name, expected in history.items():
                    self.assertEqual((studio / f'{name}.png').read_bytes(), expected)
                verify(studio, lock)
            (studio / f'{next(iter(history))}.png').unlink()
            with self.assertRaises(FileNotFoundError):
                verify(studio)

    def test_private_cache_cannot_redirect_rustc(self):
        with tempfile.TemporaryDirectory() as tmp:
            cache = Path(tmp)
            (cache / 'cargo').mkdir()
            for name in ['config', 'config.toml']:
                config = cache / 'cargo' / name
                config.write_text('[build]\nrustc = "/bin/false"\n')
                with self.assertRaisesRegex(ValueError, 'Cargo configuration overrides'):
                    cargo(cache, cache, None, 'build')
                config.unlink()

    def test_cargo_rejects_inherited_rustup_overrides_before_invocation(self):
        with tempfile.TemporaryDirectory() as tmp, patch('subprocess.check_output') as run:
            root = Path(tmp)
            cache = root / 'cache'
            stage = cache / 'stage'
            workspace = stage / 'crates/figures-wasm'
            workspace.mkdir(parents=True)
            for directory in (root, cache, stage, stage / 'crates', workspace):
                (directory / '.cargo').mkdir()
                for name in ('config', 'config.toml'):
                    override = directory / '.cargo' / name
                    override.write_text('[env]\nRUSTUP_TOOLCHAIN = { value = "stable", force = true }\n')
                    for image in ([None, 'local'] if directory.is_relative_to(stage) else [None]):
                        with self.subTest(override=override, image=image), self.assertRaisesRegex(
                                ValueError, 'Cargo configuration overrides'):
                            cargo(stage, cache, image, 'build')
                    override.unlink()
            run.assert_not_called()

    def test_cargo_reports_the_target_executable(self):
        root = Path('/cache')
        def report(path):
            return encode(dict(reason='compiler-artifact', target=dict(name='studio-figures'), executable=path))
        artifact = f'{TARGET}/debug/studio-figures'
        self.assertEqual(executable(report('/target/' + artifact), root, True), root / 'target' / artifact)
        self.assertEqual(executable(report('/cache/target/' + artifact), root, False), root / 'target' / artifact)
        for bad in ('/target/debug/studio-figures', '/target/arm-unknown-linux-gnu/debug/studio-figures',
                    '/target/' + TARGET + '/../../stale', '/other/' + artifact):
            with self.assertRaises(ValueError):
                executable(report(bad), root, True)


class InstalledCatalog(unittest.TestCase):
    def setUp(self):
        work = tempfile.TemporaryDirectory()
        self.addCleanup(work.cleanup)
        self.studio = Path(work.name)
        self.catalog = read(STUDIO / 'catalog.json')
        self.lock = read(STUDIO / LOCK)
        # Share only read-only fixtures. Replace a symlink before damaging the
        # private test copy. No credential, Rust toolchain or network required.
        for key in set(self.catalog['figureImages'].values()) | self.lock['retained'].keys():
            name = key + '.png'
            (self.studio / name).symlink_to(STUDIO / name)
        self.write_input()

    def write_input(self):
        (self.studio / 'catalog.json').write_bytes(encode(self.catalog))
        (self.studio / LOCK).write_bytes(encode(self.lock))

    def check(self, *args):
        def files():
            return {p.name: (p.lstat().st_mtime_ns, p.lstat().st_size) for p in self.studio.iterdir()}
        before = files()
        result = subprocess.run([sys.executable, '-B', ROOT / 'util/studio_figures.py', 'check',
                                 '--studio-dir', self.studio, *args], text=True, capture_output=True)
        self.assertEqual(before, files(), 'check rewrote its inputs')
        return result

    def test_check_does_not_write_and_detects_control_drift(self):
        result = self.check()
        self.assertEqual(result.returncode, 0, result.stderr)
        params = self.catalog['figures']['spring'][3]
        params['invented_setting'] = params['extension']
        self.write_input()
        result = self.check()
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('changed spring', result.stdout)
        del params['invented_setting']
        params['extension'][4]['max'] += 1
        self.write_input()
        self.assertNotEqual(self.check().returncode, 0)
        del self.catalog['figures']['spring']
        self.write_input()
        self.assertIn('missing spring', self.check().stdout)

    def test_control_order_is_significant(self):
        params = self.catalog['figures']['bar-chart'][3]
        params['data'] = params.pop('data')
        self.write_input()
        self.assertNotEqual(self.check().returncode, 0)

    def test_png_drift_and_missing_image(self):
        path = self.studio / (self.catalog['figureImages']['spring'] + '.png')
        path.unlink()
        self.assertNotEqual(self.check().returncode, 0)
        path.write_bytes((STUDIO / 'bar-chart.png').read_bytes())
        self.assertIn('changed spring', self.check().stdout)
        path.write_bytes(b'broken')
        self.assertIn('Invalid PNG', self.check().stderr)

    def test_published_image_and_picker_id_drift(self):
        path = self.studio / 'spring.png'
        path.unlink()
        path.write_bytes((STUDIO / 'bar-chart.png').read_bytes())
        self.assertIn('Changed retained image spring', self.check().stderr)
        self.catalog['figureImages']['spring'] = self.catalog['figureImages']['triangle']
        self.write_input()
        self.assertIn('image IDs', self.check().stderr)

    def test_lock_and_revision_mismatch(self):
        for key in ('generator', 'cargoLock'):
            original = self.lock[key]
            self.lock[key] = '0' * 64
            self.write_input()
            self.assertNotEqual(self.check().returncode, 0)
            self.lock[key] = original
        self.catalog['vershion']['contract'] = '0' * 64
        self.write_input()
        self.assertIn('Stale', self.check().stderr)

    def test_wrong_local_commit_cannot_build(self):
        if not (ROOT / '.git').exists():
            self.skipTest('Needs a local checkout')
        with tempfile.TemporaryDirectory() as cache:
            result = self.check('--source', ROOT, '--cache', cache)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn('Wrong verSHion HEAD', result.stderr)
            self.assertFalse(list(Path(cache).iterdir()))


if __name__ == '__main__':
    unittest.main()
