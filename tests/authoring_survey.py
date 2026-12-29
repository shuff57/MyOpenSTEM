"""Synthetic Git trees only. The survey must never extract content, use a dirty page or write a bank."""
import json
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

from authoring_preflight import GateFixture, TOOLS, save
import survey
import split


class InventoryTest(GateFixture):
    def setUp(self):
        super().setUp()
        self.repo = self.root / 'synthetic'
        self.repo.mkdir()
        self.output = self.root / 'private'
        self.catalog = self.root / 'catalog.json'
        self.entries = [dict(id='demo', title='Demo', slug='demo'),
                        dict(id='other', title='No Source', slug='empty')]
        save(self.catalog, self.entries)
        self.git('init', '-q')
        self.add_review()
        for row in self.rows:
            sn = row['section']
            filename = 'review.html' if sn.startswith('review-') else f'{sn}_topic.html'
            self.create('docs/demo/chapter-10-demo/' + filename, Path(row['page']).read_text())
        self.create('docs/demo/chapter-10-demo/index.html', 'Landing')
        self.create('docs/demo/chapter-10-demo/10.10_other.html', '<h1>10.10 Topic</h1>')
        self.create('docs/demo/chapter-10-demo/10.4_other.html', '<h1>11.4 Topic</h1>')
        self.create('docs/demo/chapter-10-demo/10.8_a.html', '<h1>10.8 Topic</h1>')
        self.create('docs/demo/chapter-10-demo/10.8_b.html', '<h1>10.8 Other</h1>')
        self.create('projects/Demo/book_manifest.yaml',
                    'chapters: [{n: 10, sections: [{sn: "10.1"}, {sn: "10.2"}, {sn: "10.3"}]}]')
        self.create('projects/Demo/remastered/Chapter_10_Numbered/10.3_A.md', 'UNBUILT')
        self.create('projects/Demo/remastered/Chapter_10_Numbered/10.3_A_Solutions.md', 'PRIVATE')
        self.create('projects/No Source/book_manifest.yaml', 'chapters: [{n: 0, sections: [{src: old}, {src: old}]}]')
        self.git('add', '--', 'docs', 'projects')
        self.git('-c', 'user.name=Synthetic', '-c', 'user.email=example@example.invalid',
                 '-c', 'commit.gpgsign=false', 'commit', '-qm', 'Synthetic fixture')

    def create(self, name, data):
        path = self.repo / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(data)

    def git(self, *cmd):
        return self.invoke('git', '-C', self.repo, *cmd, ok=True).stdout.strip()

    def survey(self):
        with patch.object(split, 'extract', side_effect=AssertionError('extraction forbidden')):
            return survey.run(self.root, self.catalog, self.repo, 'HEAD', self.output)

    def test_audit_cannot_overwrite_evidence_work_or_previous_reports(self):
        cmd = [sys.executable, TOOLS / 'batch.py', 'audit', '--root', self.root, '--book', 'demo',
               '--section', '10.1:tins', '--output']
        before = self.proof.read_bytes()
        for reserved in (self.gate, self.root / 'banks/demo/review'):
            self.assertIn('separate private', self.invoke(*cmd, reserved).stderr)
        self.assertEqual(self.proof.read_bytes(), before)
        self.assertFalse((self.root / 'banks').exists())
        self.invoke(*cmd, self.output, ok=True)
        report = self.output / 'demo.json'
        modified = report.stat().st_mtime_ns
        self.invoke(*cmd, self.output, ok=True)
        self.assertEqual(report.stat().st_mtime_ns, modified)
        report.write_text('private prior report')
        self.assertIn('existing report differs', self.invoke(*cmd, self.output).stderr)
        self.assertEqual(report.read_text(), 'private prior report')

    def test_pinned_snapshot_and_loss_accounting(self):
        sha = self.git('rev-parse', 'HEAD')
        self.create('docs/demo/chapter-10-demo/10.1_topic.html', 'A dirty reader must be ignored')
        folder, report = self.survey()
        self.assertEqual(report['commit'], sha)
        self.assertEqual(report['mode'], 'metadata_only')
        self.assertEqual([book['book'] for book in report['books']], ['demo', 'other'])
        book = json.loads((folder / 'demo.json').read_text())
        self.assertEqual([r['section'] for r in book['sections']],
                         ['10.1', '10.2', '10.3', '10.4', '10.8', '10.10', 'review-10'])
        self.assertEqual(book['counts']['matched_components'], 7)
        self.assertEqual(book['counts']['signed_items'], 9)
        self.assertEqual(book['counts']['ambiguous'], 2)
        self.assertEqual(book['counts']['skipped'], 1)
        self.assertEqual(book['counts']['chapter_reviews'], 1)
        self.assertEqual(book['counts']['unbuilt'], 1)
        self.assertEqual(book['sections'][0]['components'][0]['compared_with_commit'], 'same')
        self.assertEqual(len(book['sections'][2]['committed']['numbered']), 1)
        missing = json.loads((folder / 'other.json').read_text())
        self.assertIn('no committed', missing['baseline_issue'])
        self.assertEqual(missing['counts']['unmapped'], 2)
        self.assertTrue(all('reason' in row for row in missing['omissions']))
        for path in folder.iterdir():
            data = path.read_text()
            self.assertNotIn('PRIVATE', data)
            self.assertNotIn('How many tosses', data)
            self.assertNotIn('UNBUILT', data)
        self.assertFalse((self.root / 'banks').exists())
        old = (folder / 'summary.json').stat().st_mtime_ns
        self.assertEqual(self.survey(), (folder, report))
        self.assertEqual((folder / 'summary.json').stat().st_mtime_ns, old)
        Path(self.rows[0]['page']).write_text('changed')
        updated, result = self.survey()
        self.assertNotEqual(folder, updated)
        self.assertEqual(result['books'][0]['matched_components'], 4)
        self.assertIn('SHA-256 differs', (updated / 'demo.json').read_text())
        self.assertEqual((folder / 'summary.json').stat().st_mtime_ns, old)

    def test_default_hold_and_no_unsafe_overwrite(self):
        self.listing.unlink()
        folder, report = self.survey()
        self.assertIn('eligible.json', report['list_error'])
        self.assertEqual(report['books'][0]['matched_components'], 0)
        (folder / 'demo.json').write_text('edited')
        with self.assertRaisesRegex(ValueError, 'changed'):
            self.survey()
        self.output = self.gate
        with self.assertRaisesRegex(ValueError, 'separate private'):
            self.survey()
        self.assertFalse(self.listing.exists())
        self.output = self.root / 'elsewhere'
        save(self.catalog, self.entries + self.entries)
        with self.assertRaisesRegex(ValueError, 'duplicate catalog'):
            self.survey()


if __name__ == '__main__':
    unittest.main()
