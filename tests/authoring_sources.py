"""Synthetic reader layouts, repeat runs, loss accounting and writer boundaries."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory
import unittest

TOOLS = Path(__file__).resolve().parents[1] / 'authoring' / 'tools'
sys.path.insert(0, str(TOOLS))
import brief
import split
from sources import discover


class SourceTest(unittest.TestCase):
    def setUp(self):
        self.tmp = TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.book = Path(self.tmp.name) / 'Test Book'
        self.work = self.book.parent / 'work space'
        (self.book / 'html').mkdir(parents=True)

    def page(self, name, markup):
        path = self.book / 'html' / (name + '.html')
        path.write_text('<main>' + markup + '</main>', encoding='utf-8')
        return path

    def extract(self):
        return split.extract(self.book, [r for r in discover(self.book) if r.get('chapter') == '0'])

    def run_split(self, status=0):
        result = subprocess.run([sys.executable, TOOLS / 'split.py', self.book, '0', '--work', self.work],
                                capture_output=True, text=True)
        self.assertEqual(result.returncode, status, result.stdout + result.stderr)
        return result

    def test_legacy_spaced_filename_and_chapter_specific_ambiguity(self):
        self.page('0.1 Overview', '<div class="problem-set"><div class="problem">Problem 1. Sample</div></div>')
        self.page('0.2', '<div class="problem-set"><div class="problem">Problem 2. Sample</div></div>')
        self.page('0.3a', 'unrecognized')
        self.page('Chapter_0_assembled', 'byproduct')
        self.run_split(status=1)
        self.assertEqual(list(brief.manifest(self.work)), ['0.1-p01', '0.2-p02'])
        ledger = json.loads((self.work / 'inventory.json').read_text())
        self.assertEqual({r['path']: r['status'] for r in ledger['sources']}, {
            'html/0.1 Overview.html': 'reader', 'html/0.2.html': 'reader', 'html/0.3a.html': 'ambiguous',
            'html/Chapter_0_assembled.html': 'skipped'})

    def test_solution_content_collected_exactly_once(self):
        self.page('0.1', """<div class="problem-set"><div class="problem">Problem 1. Sample
          <div class="solution-content">PRIVATE1</div></div><div class="problem">Problem 2. Sample
          <details class="solution"><div class="solution-content">PRIVATE2</div></details></div></div>""")
        ledger, files = self.extract()
        for item in ledger['items']:
            self.assertEqual(item['solutions'], 1)
            body = files['items/' + item['id'] + '.md']
            self.assertEqual(body.count('PRIVATE'), 1)
            self.assertNotIn('PRIVATE', body.split('## Book answer')[0])

    def test_flat_problems_code_and_multiple_scenarios(self):
        self.page('0.10_sample', """
        <div class="example"><p class="example-title">Concepts in Practice: Tasks</p>
          <p>First prompt.</p><details class="solution">Teacher A</details>
          <p>Second prompt.</p><details class="solution">Teacher B</details></div>
        <div class="problem-set"><p><strong>0.10.1</strong> Predict the result.</p>
          <div class="cs-run"><div class="cs-run-label">Editor</div>
          <pre class="cs-hl">duplicate</pre><textarea class="cs-input">if (n &lt; 2) {
    record("a  b");
}</textarea><div class="cs-bar">Run JS</div><pre class="cs-out">Old output</pre></div>
          <p>Give a reason.</p><details class="solution"><p>PRIVATE</p></details>
          <p><strong>0.10.2</strong> What changed?</p>
          <details class="solution">PRIVATE2</details></div>
        <h2>0.10.4 Challenge: Extend the loop</h2><p>Show two versions.</p>
        <details class="solution">Teacher C</details>""")
        self.page('0.2_sample', '<div class="problem-set"><div class="problem">Problem 3. Earlier?</div></div>')
        self.run_split()
        ids = list(brief.manifest(self.work))
        self.assertEqual(ids, ['0.2-p03', '0.10-cp01', '0.10-cp02', '0.10-p01', '0.10-p02', '0.10-challenge01'])
        body = (self.work / 'items/0.10-p01.md').read_text()
        self.assertIn('if (n < 2) {\n    record("a  b");\n}', body)
        self.assertIn('Give a reason.', body)
        self.assertIn('PRIVATE', body)
        for unwanted in ('Editor', 'duplicate', 'Run JS', 'Old output', 'PRIVATE2'):
            self.assertNotIn(unwanted, body)
        self.assertNotIn('Teacher B', (self.work / 'items/0.10-cp01.md').read_text())
        plan = '\n'.join(brief.plan_brief(self.work, '0.10')[1])
        self.assertNotIn('PRIVATE', plan)
        self.assertNotIn('Teacher', plan.split('# Items')[-1])

    def test_clusters_and_shared_material(self):
        self.page('0.1_tables', """
        <table><caption>Table 0.1.1 Data</caption><tr><td>Data marker</td></tr></table>
        <details class="solution"><table><caption>Table 0.1.2</caption><tr><td>HIDDEN</td></tr></table></details>""")
        self.page('0.2_body', '<div class="problem-set"><div class="problem">No number</div></div>')
        self.page('0.2', r"""
        <div class="problem-set"><p>Use Table 0.1.1.</p>
          <div class="problem">Problem 1. \(a^2\)</div><div class="problem">Problem 2. b<sub>0</sub></div>
          <details class="cluster-solution"><div class="solution-content">
            <h4 class="cluster-solution-heading">Problem 2</h4>
            <p>Second private solution.</p><p>
            <h4 class="cluster-solution-heading">Problem 1</h4>
            </p><p>First private solution.</p></div></details>
          <p>A new setup</p>
          <div class="problem"><p>Problem 3. Use Table 0.1.2.</p>
            <p>For Problems 4 through 5</p><table><tr><td>Embedded data</td></tr></table></div>
          <div class="problem">Problem 4. Read the table</div>
        </div>""")
        ledger, files = self.extract()
        self.assertEqual(len([r for r in ledger['items'] if r['status'] == 'extracted']), 4)
        self.assertIn('body fragment', ledger['sources'][-1]['reason'])
        one = files['items/0.2-p01.md']
        self.assertIn('First private solution.', one)
        self.assertIn(r'\(a^2\)', one)
        self.assertIn('Data marker', one)
        self.assertNotIn('Second private solution.', one)
        self.assertIn('b_0', files['items/0.2-p02.md'])
        self.assertIn('Second private solution.', files['items/0.2-p02.md'])
        three = files['items/0.2-p03.md']
        self.assertNotIn('private solution', three)
        self.assertIn('A new setup', three)
        self.assertIn('UNRESOLVED: Table 0.1.2', three)
        self.assertNotIn('HIDDEN', three)
        self.assertIn('Embedded data', files['items/0.2-p04.md'])

    def test_activities_figures_and_key_boundaries(self):
        self.page('0.1', """
        <section class="inv-panel"><h3>Explore</h3>
        <img src="plot.svg" alt="A plotted curve"><ol><li>Predict</li><li>Compare</li></ol>
        <details class="solution"><img src="key.svg" alt="Teacher figure"></details>
        <details class="solution">Second note</details></section>
        <div class="collaborative-exercise"><svg aria-label="Two dots"></svg>Discuss the diagram.</div>
        <h2>0.1.5 What to Record</h2><table class="fill-in"><tr><td>Height</td><td></td></tr></table>
        <h2>References</h2><div class="sim-inline">External tool</div>""")
        ledger, files = self.extract()
        inv, co, lab, sim = ledger['items']
        self.assertEqual([inv['id'], co['id'], lab['id']], ['0.1-inv01', '0.1-co01', '0.1-lab01'])
        self.assertEqual(inv['solutions'], 2)
        self.assertEqual([f['role'] for f in inv['figures']], ['prompt', 'answer'])
        self.assertIn('[FIGURE: Two dots]', files['items/0.1-co01.md'])
        self.assertIn('Height', files['items/0.1-lab01.md'])
        self.assertEqual(sim['status'], 'skipped')
        self.assertNotIn('Teacher figure', json.dumps(ledger))
        self.assertNotIn('Second note', json.dumps(ledger))

    def test_review_preamble_numbered_subparts_and_duplicates(self):
        (self.book / 'Chapter_0_Review.md').write_text(
            '# Practice\n## One run\nUse these records.\n**1.** First\n1. explain\n2. show work\n'
            '**2.** Second\n**3.** Third\n# Answer key\n**1.** PRIVATE\n**2.** A\n**2.** B\n**4.** Orphan\n')
        ledger, files = self.extract()
        self.assertIn('Use these records.', files['items/R-03.md'])
        self.assertIn('2. show work', files['items/R-01.md'])
        self.assertNotIn('items/R-02.md', files)
        self.assertIn('UNRESOLVED', files['items/R-03.md'])
        self.assertEqual([r['reason'] for r in ledger['items'] if r.get('reason')],
                         ['duplicate review answer 2', 'answer for missing review problem 4'])

    def test_duplicate_ids_and_sections_are_never_overwritten(self):
        self.page('0.1', """
        <div class="problem-set">
        <div class="problem">Problem 1. Alpha</div><div class="problem">Problem 1. Beta</div>
        <div class="problem">Unnumbered</div></div>
        <div class="example"><div class="example-title">Example 0.2.1</div>Mismatch</div>""")
        self.page('0.2_a', 'Page A')
        self.page('0.2_b', 'Page B')
        self.run_split(1)
        ledger = json.loads((self.work / 'inventory.json').read_text())
        self.assertEqual(len([r for r in ledger['sources'] if r['status'] == 'ambiguous']), 2)
        self.assertEqual(len([r for r in ledger['items'] if r['status'] == 'ambiguous']), 4)
        self.assertEqual((self.work / 'manifest.tsv').read_text(), '')
        self.assertFalse((self.work / 'items/0.1-p01.md').exists())

    def test_preserve_edits_and_validate_writer_runs(self):
        self.page('0.1', '<div class="problem-set"><div class="problem">Problem 1. Sample</div></div>')
        self.run_split()
        self.run_split()
        item = self.work / 'items/0.1-p01.md'
        item.write_text('Edited')
        self.assertIn('differs', self.run_split(1).stderr)
        self.assertEqual(item.read_text(), 'Edited')
        (self.work / 'groups.tsv').write_text('0.1-p01\t0.1-p01,0.1-p01\n')
        with self.assertRaisesRegex(SystemExit, 'bad run'):
            brief.groups(self.work)
        (self.work / 'groups.tsv').unlink()
        (self.work / 'plan.tsv').write_text('0.1-p01\tnumber\n' * 2)
        with self.assertRaisesRegex(SystemExit, 'duplicate ID'):
            brief.write_brief(self.work, 'trial', ['0.1-p01'])


if __name__ == '__main__':
    unittest.main()
