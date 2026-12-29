"""Exercise the managed book boundary with the existing synthetic reader and question fixtures only."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

from authoring_pack import BOOK, PRIVATE, question
from authoring_tools import TOOLS, split as synthetic_reader

sys.path.insert(0, str(TOOLS))
import batch
import brief
import preflight

ENGINE = '--engine' in sys.argv
if ENGINE:
    sys.argv.remove('--engine')


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def save(path, data):
    path.write_text(json.dumps(data), encoding='utf-8')


class GateFixture(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.demo = tempfile.TemporaryDirectory()
        cls.addClassCleanup(cls.demo.cleanup)
        sample = Path(cls.demo.name) / 'Sample'
        synthetic_reader(sample, 10)
        cls.pages = {p.stem: p.read_text() for p in (sample / 'html').glob('*.html')}
        cls.pages['10.2'] = cls.pages['10.2'].replace('</main>', cls.pages['10.1'].split('<main>')[1].replace('10.1', '10.2'))
        cls.review = (sample / 'Chapter_10_Review.md').read_text()

    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.gate = self.root / 'checks/text-gate'
        self.gate.mkdir(parents=True)
        self.listing = self.gate / 'eligible.json'
        self.proof = self.gate / 'demo.json'
        self.rows = []
        self.cleared = []
        for section, data in self.pages.items():
            row = dict(section=section, built=True, passed=True, verified=True, unresolved=[], scope='synthetic test')
            for field in preflight.FIELDS:
                if field == 'page':
                    path = self.root / f'{section}_built.html'
                    path.write_text(data.replace('<main>', f'<main><h1>{section} Synthetic</h1>'))
                else:
                    path = self.root / f'{section}_{field}.txt'
                    path.write_text(f'Synthetic fixture {field} {section}')
                row[field] = str(path)
            self.rows.append(row)
        self.rows.sort(key=lambda r: r['section'])
        for row in self.rows:
            row['components'] = {name: self.decision(row, count) for name, count in
                                 [('examples', 1), ('problems', 2), ('tins', 1)]}
        self.pin()

    def decision(self, row, count):
        return dict(worker='book-demo', signed_at='2025-02-01T00:00:00Z', count=count, signed_off=True,
                    proof=row['verification_proof'])

    def add_review(self, section='review-10'):
        row = dict(self.rows[0], section=section, chapter=10)
        title = 'Chapter 10 Review' if section.startswith('review-') else f'{section} Chapter Review'
        page = self.root / f'{section}_review.html'
        source = self.root / 'Chapter_10_Review.md'
        source.write_text(self.review)
        page.write_text(f'<main><h1>{title}</h1><p><strong>1.</strong> Review</p>'
                        '<h2>Answer key</h2><p><strong>1.</strong> Matched</p></main>')
        row.update(page=str(page), source=str(source), components={'chapter_review': self.decision(row, 1)})
        self.rows.append(row)
        self.pin()
        return row

    def pin(self):
        self.cleared = []
        for row in self.rows:
            hashes = {f + '_sha256': sha(Path(row[f])) for f in preflight.FIELDS}
            for f in ('source_sha256', 'page_sha256'):
                row[f] = hashes[f]
            decisions = {name: dict(worker=entry['worker'], signed_at=entry['signed_at'], count=entry['count'],
                                    proof_sha256=sha(Path(entry['proof']))) for name, entry in row['components'].items()}
            self.cleared.append(dict(book='demo', chapter=row.get('chapter', '10'), section=row['section'],
                                     components=decisions, **hashes))
        self.publish_fixture()

    def publish_fixture(self):
        save(self.proof, {'sections': self.rows})
        save(self.listing, {'status': 'cleared', 'sections': self.cleared})

    def prepare(self, *sections):
        request = preflight.selections(list(sections) or ['10.1'], ['examples', 'problems', 'tins'])
        return batch.prepare(self.root, 'demo', request, BOOK['book'], BOOK['attribution'])[0]

    def selected(self, *specs):
        return batch.prepare(self.root, 'demo', preflight.selections(specs, []), BOOK['book'], BOOK['attribution'])[0]

    def check_hold(self, fragment=None):
        with self.assertRaisesRegex(preflight.Hold, fragment or '.+'):
            preflight.verify_section(self.root, 'demo', '10.1', ['problems'])

    def invoke(self, *cmd, ok=False):
        run = subprocess.run(cmd, capture_output=True, text=True)
        self.assertEqual(run.returncode == 0, ok, f'{cmd[1]}: {run.stdout} {run.stderr}')
        return run

    def bind_fixture(self, work):
        stamp = preflight.workspace(work, 'write')
        path = work / 'q/10.1-p01.q'
        path.write_text(question(path.stem, guided=True).replace('=== CONTROL', f'SOURCE: {stamp}\n=== CONTROL'))
        return path


class TextGateTest(GateFixture):
    def test_algebra_and_interval_guides_reach_planners_and_writers(self):
        work = self.selected('10.1:problems')
        plan = '\n'.join(brief.plan_brief(work, '10.1')[1])
        for kind in ('numfunc', 'interval', 'calcinterval'):
            self.assertIn(f'types/{kind}.md', plan)
            (work / 'plan.tsv').write_text(f'10.1-p01\t{kind}\t-\t\n')
            output = '\n'.join(brief.write_brief(work, 'single', ['10.1-p01'])[1])
            self.assertIn(brief.guides_for([f'types/{kind}'])[0], output)
            self.assertIn('$readerlabel', output)
        (work / 'plan.tsv').write_text('10.1-p01\tmultipart:numfunc,interval,calcinterval\t-\t\n')
        output = '\n'.join(brief.write_brief(work, 'combined', ['10.1-p01'])[1])
        for guide in brief.guides_for(['types/numfunc', 'types/calcinterval']):
            self.assertEqual(output.count(guide), 1)

    def test_qualified_problem_numbers_use_the_complete_section_and_item(self):
        row = self.rows[0]
        path = Path(row['page'])
        first = '<div class="problem" id="problem-98-10-1-7"><p><strong>Problem 10.1.7.</strong> Alpha</p></div>'
        second = '<p><b>10.1.24)</b> Beta</p>'
        last = '<div class="problem">Problem 3. Gamma</div>'
        answer = ('<details class="cluster-solution"><h4 class="cluster-solution-heading">'
                  'Problem 10.1.24</h4><p>PRIVATE</p></details>')
        page = ('<main><h1>10.1 Synthetic</h1><div class="problem-set">' +
                first + second + last + answer + '</div></main>')
        row['components'] = {'problems': self.decision(row, 3)}
        for label in ('Problem 10.1.7.', 'Problem 7.', '10.1.7:', 'Problem 10.1.7'):
            with self.subTest(label=label):
                path.write_text(page.replace('Problem 10.1.7.', label))
                self.pin()
                work = self.selected('10.1:problems')
                self.assertEqual(list(brief.manifest(work)), ['10.1-p07', '10.1-p24', '10.1-p03'])
                self.assertIn('PRIVATE', (work / 'items/10.1-p24.md').read_text().split('## Book answer')[1])
                self.assertNotIn('PRIVATE', '\n'.join(brief.plan_brief(work, '10.1')[1]))
        for before, after, why in [
                ('Problem 10.1.7.', 'Problem 10.10.7.', 'disagrees with section'),
                ('Problem 10.1.7.', 'Problem 10.1.', 'disagrees with section'),
                ('Problem 10.1.7.', 'Problem 10.1.7.8.', 'disagrees with section'),
                ('Problem 10.1.7.', 'Problem 7..1.', 'ambiguous problem'),
                ('Problem 10.1.7.', 'Problem 7a.', 'ambiguous problem'),
                ('10.1.24)', '11.1.24)', 'disagrees with section'),
                ('Problem 10.1.24', 'Problem 10.2.24', 'disagrees with section'),
                ('problem-98-10-1-7', 'problem-98-10-1-2', 'item ID'),
                ('Problem 3.', 'Problem 10.1.7.', 'duplicate item ID')]:
            with self.subTest(before=before, after=after):
                path.write_text(page.replace(before, after))
                self.pin()
                with self.assertRaisesRegex(ValueError, why):
                    self.selected('10.1:problems')

    def test_review_heading_disambiguation_and_mixed_categories(self):
        path = self.root / '10.3_review.html'
        for title in ['10.3 Chapter 99 Review', '10.3 Quiz Review', '10.3 Chapter 10 Review of Chapter 2']:
            for review in [False, True]:
                with self.subTest(title=title, review=review), self.assertRaises(preflight.Hold):
                    preflight.page_identity(path, f'<h1>{title}</h1>'.encode(), '10.3', review)
        for title in ['10.3 Chapter Review', '10.3 Chapter 10 Review', '10.3 Review']:
            preflight.page_identity(path, f'<h1>{title}</h1>'.encode(), '10.3', True)
        preflight.page_identity(path, b'<h1>10.3 Review of Functions</h1>', '10.3', False)
        with self.assertRaises(preflight.Hold):
            preflight.page_identity(path, b'<h1>10.3 Review of Functions</h1>', '10.3', True)
        with self.assertRaisesRegex(preflight.Hold, 'filename'):
            preflight.page_identity(self.root / '11.2 Synthetic.html', b'<h1>10.3 Topic</h1>', '10.3', False)
        self.rows[0]['components']['chapter_review'] = self.decision(self.rows[0], 1)
        self.pin()
        self.check_hold('mixed review')
        self.rows[0]['components'].pop('chapter_review')
        self.publish_fixture()
        self.check_hold('mixed review')

    def test_nested_review_key_and_list_cannot_become_prompt_material(self):
        row = self.add_review()
        page = Path(row['page'])
        for tail in ['<div><h2>Answer key</h2><p><b>1.</b> PRIVATE</p><table></table></div>',
                     '<div><ol start="2"><li>Separate item</li></ol></div>',
                     '<ol start="2"><li>Separate item</li></ol>']:
            page.write_text('<main><h1>Chapter 10 Review</h1><p><b>1.</b> Prompt</p>' + tail + '</main>')
            self.pin()
            with self.assertRaisesRegex(ValueError, 'nested review|numbered list'):
                self.selected('review-10:chapter_review')

    def test_signed_labels_without_visible_tasks_are_not_questions(self):
        row = self.rows[0]
        for component, body, why in [
                ('problems', '<div class="problem-set"><div class="problem">Problem 1.'
                 '<details class="solution">PRIVATE</details></div></div>', 'only a problem number'),
                ('problems', '<div class="problem-set"><p>10.1.1. <span style="opacity:0">PRIVATE</span></p>'
                 '<details class="solution">PRIVATE</details></div>', 'only a problem number'),
                ('tins', '<div class="example"><div class="example-title">Try It Now 10.1.2</div>'
                 '<details class="solution">PRIVATE</details></div>', 'missing prompt'),
                ('examples', '<div class="example"><h3 class="example-title">Example 10.1.1</h3>'
                 '<p style="opacity:/* blank */.00% !important">PRIVATE</p></div>', 'missing prompt')]:
            with self.subTest(component=component, body=body):
                row['components'] = {component: self.decision(row, 1)}
                Path(row['page']).write_text('<main><h1>10.1 Synthetic</h1>' + body + '</main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, why):
                    self.selected('10.1:' + component)
        self.assertFalse((self.root / 'banks').exists())

    def test_review_choices_navigation_and_answer_steps_have_separate_roles(self):
        page = Path(self.add_review()['page'])
        start = ('<main><h1>Chapter 10 Review</h1><nav><h2>Solutions</h2><ol><li>Navigation</li></ol></nav>'
                 '<div hidden><h2>Answer key</h2></div>')
        options = ('<div class="problem-set"><p>Problem 1. Pick one.</p>'
                   '<ol type="a"><li>Blue</li><li>Orange</li></ol>'
                   '<details class="solution">PRIVATE</details></div>')
        steps = ('<p><strong>1.</strong> Prompt</p><h2>Answer key</h2>'
                 '<p><strong>1.</strong> Explanation</p><div><ol><li>PRIVATE</li></ol></div>')
        for body, expected in [(options, 'Blue'), (steps, 'Prompt')]:
            page.write_text(start + body + '</main>')
            self.pin()
            work = self.selected('review-10:chapter_review')
            prompt, solution = (work / 'items/R-01.md').read_text().split('## Book answer')
            self.assertIn(expected, prompt)
            self.assertNotIn('Navigation', prompt)
            self.assertNotIn('PRIVATE', prompt)
            self.assertIn('PRIVATE', solution)
        page.write_text(start + options.replace('type="a"', 'start="2"') + '</main>')
        self.pin()
        with self.assertRaisesRegex(ValueError, 'numbered list'):
            self.selected('review-10:chapter_review')

    def test_lettered_review_list_must_not_absorb_another_prompt_or_key(self):
        page = Path(self.add_review()['page'])
        for item in ['Problem 2. Separate task', '<p><strong>2.</strong> Another prompt</p>',
                     'Orange<br>Problem 2. Separate task', 'Orange<br>2) Separate task',
                     '<span>Choice</span><details class="solution">PRIVATE</details>',
                     '<p>Problem 2. Separate task</p><details class="solution">PRIVATE</details>']:
            with self.subTest(item=item):
                page.write_text('<main><h1>Chapter 10 Review</h1><div class="problem-set">'
                                '<p>Problem 1. Pick one.</p><ol type="A"><li>Blue</li><li>' + item + '</li></ol>'
                                '<details class="solution">First response</details></div></main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review list'):
                    self.selected('review-10:chapter_review')
        self.assertFalse((self.root / 'banks').exists())

    def test_review_choices_distinguish_formulas_from_qualified_tasks(self):
        page = Path(self.add_review('10.3')['page'])
        start = ('<main><h1>10.3 Chapter Review</h1><div class="problem-set">'
                 '<p>Problem 1. Pick one.</p>')
        end = '<details class="solution">PRIVATE</details></div></main>'
        for body in ['<ol type="a"><li>10.3.2. Separate task</li></ol>',
                     '<ul><li>Orange<br>Problem 2. Separate task</li></ul>',
                     '<div><p><strong>2.</strong> Another task</p></div>',
                     '<div><p>10.3.2. Another task</p></div>']:
            with self.subTest(body=body):
                page.write_text(start + body + end)
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review list|review block'):
                    self.selected('10.3:chapter_review')
        self.assertFalse((self.root / 'banks').exists())
        formula = ('<span class="katex"><math><semantics><annotation encoding="application/x-tex">'
                   '(x+2)</annotation></semantics></math><span aria-hidden="true">'
                   '<span>(x+</span><span>2)</span></span></span>')
        page.write_text(start + '<ol type="a"><li>' + formula + '</li><li>12.</li>'
                        '<li>Exercise 30 minutes daily</li><li><span hidden>Problem 2.</span>Orange</li>'
                        '<li><pre>1. Label\n2. Label</pre></li></ol>' + end)
        self.pin()
        work = self.selected('10.3:chapter_review')
        prompt = (work / 'items/R-01.md').read_text().split('## Book answer')[0]
        self.assertEqual(prompt.count(r'\((x+2)\)'), 1)
        self.assertIn('12.', prompt)
        self.assertIn('Exercise 30 minutes daily', prompt)
        self.assertIn('1. Label\n2. Label', prompt)
        self.assertNotIn('Problem 2.', prompt)

    def test_skipped_headings_do_not_stop_review_validation(self):
        page = Path(self.add_review()['page'])
        for container in ['nav', 'div hidden', 'div style="display:none"']:
            with self.subTest(container=container):
                page.write_text(f'<main><h1>Chapter 10 Review</h1><{container}><h2>Solutions</h2>'
                                f'</{container.split()[0]}><p><strong>1.</strong> First prompt</p>'
                                '<div><p><strong>2.</strong> Separate prompt</p></div></main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, 'mixed or nested'):
                    self.selected('review-10:chapter_review')
        self.assertFalse((self.root / 'banks').exists())

    def test_review_labels_after_html_boundaries_cannot_join_an_earlier_task(self):
        page = Path(self.add_review()['page'])
        start = '<main><h1>Chapter 10 Review</h1>'
        group = '<div class="problem-set"><p>Problem 1. Choose.</p>'
        for tag in ('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'aside', 'section', 'blockquote', 'header', 'dt'):
            with self.subTest(tag=tag):
                page.write_text(start + group + '<ol type="a"><li>Orange'
                                f'<{tag}>Pro<em>blem</em> 2. Separate task</{tag}></li></ol></div></main>')
                self.pin()
                expected = 'unambiguous section heading' if tag == 'h1' else 'review list'
                with self.assertRaisesRegex(ValueError, expected):
                    self.selected('review-10:chapter_review')
        for body in ['<p><strong>1.</strong> Prompt<br>Problem 2. Separate task</p>',
                     '<p><strong>1.</strong> Prompt</p><p>More<hr>Problem 2. Separate task</p>',
                     '<p><strong>1.</strong> Prompt</p><h5>Problem 2. Separate task</h5>',
                     group.replace('Choose.', 'Choose.<br>Problem 2. Separate task') + '</div>',
                     group + '<details class="solution">PRIVATE</details><h5>Problem 2. Separate task</h5></div>',
                     '<div class="problem-set"><div class="problem"><h3>Problem 1.</h3>'
                     '<p>Prompt<br>Problem 2. Separate task</p></div></div>']:
            with self.subTest(body=body):
                page.write_text(start + body + '</main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review block'):
                    self.selected('review-10:chapter_review')
        self.assertFalse((self.root / 'banks').exists())
        page.write_text(start + '<div class="problem-set"><div class="problem"><h3>Problem 1.</h3>'
                        '<p>Prompt<br>1) First step<br>2) Next step</p>'
                        '<details class="solution"><h5>Problem 1. PRIVATE</h5></details></div></div></main>')
        self.pin()
        work = self.selected('review-10:chapter_review')
        prompt, answer = (work / 'items/R-01.md').read_text().split('## Book answer')
        self.assertIn('2) Next step', prompt)
        self.assertNotIn('PRIVATE', prompt)
        self.assertIn('PRIVATE', answer)

    def test_review_cannot_ignore_unowned_tasks_in_containers(self):
        page = Path(self.add_review()['page'])
        start = '<main><h1>Chapter 10 Review</h1>'
        group = '<div class="problem-set"><p>Problem 1. First task</p>'
        answer = '<details class="solution">PRIVATE</details>'
        for orphan in ('<div><p>2. Separate task</p></div>', '<section>2) Another task</section>',
                       '<article><p>2. Another task</p></article>', '<br>Problem 2. Separate task'):
            for middle in ('', answer):
                with self.subTest(orphan=orphan, after_solution=bool(middle)):
                    page.write_text(start + group + middle + orphan + '</div></main>')
                    self.pin()
                    with self.assertRaisesRegex(ValueError, 'review block'):
                        self.selected('review-10:chapter_review')
        for body in ['<article>' + group + answer + '</div><h5>Problem 2. Separate task</h5></article>',
                     '<div><section>' + group + '</div></section>Problem 2. Another task</div>',
                     group + 'Lead' + answer + 'Pro<em>blem</em> 2. Another task</div>',
                     '<p><strong>1.</strong> Prompt</p><br>Problem 2. Another task']:
            with self.subTest(body=body):
                page.write_text(start + body + '</main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review block'):
                    self.selected('review-10:chapter_review')
        self.assertFalse((self.root / 'banks').exists())

    def test_review_subsection_titles_and_table_headers_are_context(self):
        page = Path(self.add_review('10.3')['page'])
        page.write_text('<main><h1>10.3 Chapter Review</h1><h2>10.3.1 Vocabulary</h2>'
                        '<p><strong>1.</strong> Compare the entries.</p><table><tr><th>Problem 1</th>'
                        '<th>Problem 2</th></tr><tr><td>Amber</td><td>Blue</td></tr></table>'
                        '<h2>Answer key</h2><p><strong>1.</strong> PRIVATE</p></main>')
        self.pin()
        work = self.selected('10.3:chapter_review')
        prompt, answer = (work / 'items/R-01.md').read_text().split('## Book answer')
        self.assertIn('| Problem 1 | Problem 2 |', prompt)
        self.assertIn('| Amber | Blue |', prompt)
        self.assertNotIn('PRIVATE', prompt)
        self.assertIn('PRIVATE', answer)

    def test_review_row_labels_are_not_column_titles(self):
        page = Path(self.add_review('10.3')['page'])
        start = '<main><h1>10.3 Chapter Review</h1><div class="problem-set"><p>Problem 1. First task</p>'
        for cells in ['<th scope="row">Problem 2</th><td>Separate task</td>',
                      '<th scope="row">Problem 2</th><th>Separate task</th>',
                      '<th role="rowheader">Problem 2</th><th>Separate task</th>',
                      '<th>Problem 2</th><td>Separate task</td>', '<td>Problem 2</td><td>Separate task</td>']:
            with self.subTest(cells=cells):
                page.write_text(start + '<table><tr>' + cells + '</tr></table></div></main>')
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review block'):
                    self.selected('10.3:chapter_review')
        self.assertFalse((self.root / 'banks').exists())
        page.write_text(start + '<table><thead><tr><td></td><th scope="col">Problem 1</th><th scope="col">Problem 2</th>'
                        '</tr></thead><tbody><tr><th>Label</th><td>Amber</td><td>Blue</td></tr></tbody></table></div></main>')
        self.pin()
        work = self.selected('10.3:chapter_review')
        self.assertIn('| Problem 1 | Problem 2 |', (work / 'items/R-01.md').read_text())

    def test_review_titles_beside_wrapped_sets_keep_their_section_role(self):
        page = Path(self.add_review('10.3')['page'])
        start = '<main><h1>10.3 Chapter Review</h1><article><section><h2>10.3.1 Vocabulary</h2>'
        group = '<div class="problem-set"><p>Problem 1. First task</p>'
        end = '</section></article></main>'
        for body in [group + '</div><h5>Problem 2. Separate task</h5>',
                     group + '<ol type="a"><li>Blue<h5>10.3.2 Separate task</h5></li></ol></div>']:
            with self.subTest(body=body):
                page.write_text(start + body + end)
                self.pin()
                with self.assertRaisesRegex(ValueError, 'review block|review list'):
                    self.selected('10.3:chapter_review')
        page.write_text(start + group + '</div>' + end)
        self.pin()
        work = self.selected('10.3:chapter_review')
        self.assertIn('First task', (work / 'items/R-01.md').read_text())

    def semantic_fixture(self):
        """Anonymous renderer layout. Numbered rubrics exercise isolated selection and ordering."""
        math = (r'<span class="equation"><span class="katex"><span class="katex-mathml"><math><semantics>'
                r'<mi>duplicateMath</mi><annotation encoding="application/x-tex">\sqrt{u^2+r}</annotation>'
                r'</semantics></math></span><span class="katex-html" aria-hidden="true">duplicateHTML</span></span></span>')
        graph = ('<figure class="graph"><svg role="img" aria-labelledby="title info"><title id="title">Synthetic</title>'
                 '<desc id="info">Point labels in table</desc></svg><figcaption>Diagram</figcaption>'
                 '<div class="visually-hidden"><table><tr><th>Label</th><td>Datum</td></tr></table></div></figure>')
        solution = '<details class="solution"><summary>Explanation</summary><p>PRIVATE</p>' + graph + '</details>'
        page = ['<main><h1>10.1 Review of Functions</h1><article class="reading">'
                '<section class="inv-panel">EXCLUDED</section><section class="definition">Definition'
                '<details class="solution values">PRIVATE</details></section>']
        for i in range(5):
            page.append(f'<section class="example"><h3 class="example-title">Example 10.1.{2*i+1}: Synthetic</h3>'
                        '<p>Example task <span hidden>PRIVATE</span><span style="display:/*comment*/none">PRIVATE</span>'
                        + math + '</p>' + solution + '</section>')
            page.append(f'<section class="try-it-now"><h3 class="try-it-now-title">Try It Now 10.1.{2*i+2}</h3>'
                        '<p>Trial</p>' + graph + solution + '</section>')
        page.append('<section class="problems"><h2>Problem Set 10.1</h2>')
        for i in range(1, 9):
            page.append(f'<article class="problem" id="problem-{i}"><h3 class="eyebrow">Practice 10.1.{i}</h3>'
                        '<p>Practice task</p>' + solution + '</article>')
        page.append('</section></article></main>')
        row = self.rows[0]
        row['components'] = {name: self.decision(row, count)
                             for name, count in [('examples', 5), ('tins', 5), ('problems', 8)]}
        path = Path(row['page'])
        path.write_text(''.join(page))
        self.pin()
        return path

    def test_semantic_reader_preserves_numbering_math_and_figure_roles(self):
        self.semantic_fixture()
        work = self.prepare()
        expected = [f'10.1-{("ex" if i % 2 else "tin")}{i:02d}' for i in range(1, 11)]
        expected.extend(f'10.1-p{i:02d}' for i in range(1, 9))
        self.assertEqual(list(brief.manifest(work)), expected)
        ledger = json.loads((work / 'inventory.json').read_text())
        self.assertEqual([a['role'] for a in ledger['items'][1]['figures']], ['prompt', 'answer'])
        self.assertTrue(all(row['solutions'] == 1 for row in ledger['items']))
        self.assertNotIn('PRIVATE', '\n'.join(brief.plan_brief(work, '10.1')[1]))
        self.assertNotIn('PRIVATE', (work / 'concepts/10.1.md').read_text())
        trial = (work / 'items/10.1-tin02.md').read_text().split('## Book answer')[0]
        self.assertIn('Point labels in table', trial)
        self.assertIn('| Label | Datum |', trial)
        item = (work / 'items/10.1-ex01.md').read_text()
        self.assertEqual(item.count(r'\sqrt{u^2+r}'), 1)
        self.assertNotIn('duplicate', item)
        self.assertNotIn('PRIVATE', item.split('## Book answer')[0])
        self.assertNotIn('Point labels', item.split('## Book answer')[0])
        for component, prefix, count in [('examples', 'ex', 5), ('tins', 'tin', 5), ('problems', 'p', 8)]:
            selected = self.selected('10.1:' + component)
            ids = list(brief.manifest(selected))
            self.assertEqual(len(ids), count)
            self.assertTrue(all(name.startswith('10.1-' + prefix) for name in ids))
            self.assertNotIn('EXCLUDED', '\n'.join(brief.plan_brief(selected, '10.1')[1]))

    def test_semantic_reader_rejects_foreign_or_malformed_components(self):
        path = self.semantic_fixture()
        source = path.read_text()
        for old, new in [('Problem Set 10.1', 'Problem Set 10.2'), ('Practice 10.1.1', 'Practice 10.10.1'),
                         ('problem-2', 'problem-20'), ('<h3 class="eyebrow">', '<h3>'),
                         ('Try It Now 10.1.2', 'Example 10.1.2'), ('Try It Now 10.1.2', 'Try It Now 10.2.2'),
                         ('<h3 class="try-it-now-title">', '<h3 class="example-title">'),
                         ('<article class="problem"', '<article class="try-it-now"')]:
            with self.subTest(old=old, new=new):
                path.write_text(source.replace(old, new, 1))
                self.pin()
                with self.assertRaises(ValueError):
                    self.prepare()
        self.assertFalse((self.root / 'banks').exists())

    def test_old_dual_and_separate_try_it_now_layouts_are_byte_compatible(self):
        path = self.semantic_fixture()
        source = path.read_text()
        native = self.selected('10.1:tins')
        dual = source.replace('<section class="try-it-now">', '<section class="example try-it-now" id="work-2">', 1)
        dual = dual.replace('class="try-it-now-title"', 'class="example-title try-it-now-title"', 1)
        legacy = dual.replace('class="example try-it-now"', 'class="example"', 1).replace(
            'class="example-title try-it-now-title"', 'class="example-title"', 1)
        for markup in (dual, legacy):
            path.write_text(markup)
            self.pin()
            actual = self.selected('10.1:tins')
            for name in ['manifest.tsv', 'concepts/10.1.md', *('items/' + ident + '.md' for ident in brief.manifest(native))]:
                self.assertEqual((native / name).read_bytes(), (actual / name).read_bytes())
        for markup in (dual.replace('Try It Now 10.1.2', 'Example 10.1.2'),
                       dual.replace('class="example-title try-it-now-title"', 'class="example-title"')):
            path.write_text(markup)
            self.pin()
            with self.assertRaisesRegex(ValueError, 'inconsistent Try It Now'):
                self.selected('10.1:tins')

    def test_review_answer_table_cannot_supply_a_prompt_or_a_concept(self):
        row = self.add_review()
        path = Path(row['page'])
        path.write_text(path.read_text().replace('</main>',
            '<table><caption>Table 10.2.1</caption><tr><td>PRIVATE</td></tr></table>'
            '<img src="answer.svg" alt="PRIVATE"></main>'))
        self.pin()
        work = self.selected('10.1:examples', 'review-10:chapter_review')
        item = (work / 'items/10.1-ex01.md').read_text()
        self.assertIn('UNRESOLVED: Table 10.2.1', item)
        self.assertNotIn('PRIVATE', item)
        self.assertIn('PRIVATE', (work / 'items/R-01.md').read_text())
        self.assertNotIn('PRIVATE', '\n'.join(brief.plan_brief(work, 'Review')[1]))
        ledger = json.loads((work / 'inventory.json').read_text())
        self.assertEqual(ledger['items'][-1]['figures'][0]['role'], 'answer')

    def test_mixed_layout_and_embedded_unsigned_exercise_stop_before_writing(self):
        row = self.add_review()
        path = Path(row['page'])
        group = '<div class="problem-set"><div class="problem">Problem 2. Sample</div></div>'
        path.write_text(path.read_text().replace('</h1>', '</h1>' + group))
        self.pin()
        with self.assertRaisesRegex(ValueError, 'mixed or nested'):
            self.selected('review-10:chapter_review')
        path = Path(self.rows[0]['page'])
        path.write_text(path.read_text().replace('Table 10.2.1', group))
        self.pin()
        with self.assertRaisesRegex(ValueError, 'nested exercise'):
            self.selected('10.1:examples')
        self.assertFalse((self.root / 'banks').exists())

    def test_private_settings_and_assignment_paths_are_bound(self):
        work = self.prepare()
        settings = json.loads((work / 'book.json').read_text())
        for field in ('attribution', 'book', 'slug', 'license'):
            save(work / 'book.json', dict(settings, **{field: 'different'}))
            with self.assertRaises(preflight.Hold):
                preflight.workspace(work, 'seed')
        save(work / 'book.json', settings)
        for name in ('groups.tsv', 'plan.tsv', 'probes'):
            (work / name).symlink_to(self.proof)
            with self.assertRaises(preflight.Hold):
                preflight.workspace(work, 'seed')
            (work / name).unlink()

    def test_default_hold_and_forged_boolean(self):
        self.listing.unlink()
        self.check_hold('eligible.json')
        save(self.listing, {'status': 'hold', 'sections': self.cleared})
        self.check_hold('on hold')
        self.listing.write_text('{"status":"hold","status":"cleared","sections":[]}')
        self.check_hold('duplicate JSON')
        self.publish_fixture()
        for flag in ('built', 'passed', 'verified'):
            for value in (False, None, 1, 'true'):
                with self.subTest(flag=flag, value=value):
                    self.rows[0][flag] = value
                    self.publish_fixture()
                    self.check_hold(flag)
            self.rows[0][flag] = True
        for field, value in [('scope', None), ('unresolved', None), ('unresolved', ['pending'])]:
            before = self.rows[0][field]
            self.rows[0][field] = value
            self.publish_fixture()
            self.check_hold()
            self.rows[0][field] = before

    def test_component_exclusion_and_nonpositive_or_unverified_counts(self):
        self.cleared[0]['components'].pop('tins')
        self.publish_fixture()
        with self.assertRaisesRegex(preflight.Hold, 'missing component'):
            self.prepare()
        self.assertFalse((self.root / 'banks').exists())
        work = self.selected('10.1:examples')
        self.assertEqual(list(brief.manifest(work)), ['10.1-ex01'])
        self.assertEqual([p.name for p in (work / 'items').iterdir()], ['10.1-ex01.md'])
        self.assertNotIn('How many tosses', '\n'.join(brief.plan_brief(work, '10.1')[1]))
        for invalid in [[], ['10.1'], ['10.1:'], ['10.1:tins,tins'], ['10.1:*'], ['review-10:examples'],
                        ['10.1:examples,chapter_review'], ['10.1:problems', '10.1:examples']]:
            with self.assertRaises(preflight.Hold):
                preflight.selections(invalid, None)
        for count in (None, False, 0, '1', 1, 3, 2.0):
            self.rows[0]['components']['problems']['count'] = count
            self.pin()
            with self.assertRaisesRegex(preflight.Hold, 'count'):
                self.selected('10.1:problems')

    def test_expired_or_malformed_signoff(self):
        signed = self.rows[0]['components']['problems']
        for key, value in [('worker', 'book-elsewhere'), ('count', 4), ('signed_off', 1), ('signed_off', False),
                           ('signed_at', 'yesterday'), ('proof', '/missing')]:
            old = signed[key]
            signed[key] = value
            self.publish_fixture()
            self.check_hold()
            signed[key] = old
        proof = self.root / 'decisions.txt'
        proof.write_text('fixture')
        signed['proof'] = str(proof)
        self.pin()
        work = self.selected('10.1:problems')
        proof.write_text('replaced')
        for stage in ('plan', 'write', 'check', 'compare', 'pack', 'seed'):
            with self.assertRaisesRegex(preflight.Hold, 'worker proof'):
                preflight.workspace(work, stage)

    def test_chapter_review_has_its_own_page_section_and_worker_decision(self):
        with self.assertRaises(preflight.Hold):
            self.selected('10.1:chapter_review')
        self.add_review()
        work = self.selected('review-10:chapter_review', '10.1:tins')
        self.assertEqual(brief.manifest(work), {'10.1-tin02': '10.1', 'R-01': 'Review'})
        self.assertNotIn('Matched', '\n'.join(brief.plan_brief(work, 'Review')[1]))
        self.assertIn('Matched', (work / 'items/R-01.md').read_text())
        self.rows[-1].pop('chapter')
        self.publish_fixture()
        with self.assertRaisesRegex(preflight.Hold, 'chapter'):
            self.selected('review-10:chapter_review')
        self.rows[-1]['chapter'] = 11
        self.pin()
        with self.assertRaisesRegex(preflight.Hold, 'chapter'):
            self.selected('review-10:chapter_review')
        self.rows.pop()
        row = self.add_review('10.3')
        review = self.selected('10.3:chapter_review')
        self.assertEqual(brief.manifest(review), {'R-01': 'Review'})
        Path(row['page']).write_text('<main><h1>10.3 Chapter Review</h1><a href="sample.pdf">Open</a></main>')
        self.pin()
        with self.assertRaisesRegex(preflight.Hold, 'no recognized exercise'):
            self.selected('10.3:chapter_review')

    def test_no_swapped_manifest_or_imported_held_question(self):
        work = self.selected('10.1:examples')
        self.bind_fixture(work)
        # A valid-looking stamp on a problem does not make it an example.
        with self.assertRaisesRegex(preflight.Hold, 'unexpected question'):
            preflight.workspace(work, 'seed')
        ledger = json.loads((work / 'inventory.json').read_text())
        settings = json.loads((work / 'book.json').read_text())
        manifest = work / 'manifest.tsv'
        manifest.write_text('R-01\tReview\tUnbound\n')
        ledger['generated']['manifest.tsv'] = sha(manifest)
        save(work / 'inventory.json', ledger)
        settings['text_gate']['inventory_sha256'] = sha(work / 'inventory.json')
        save(work / 'book.json', settings)
        with self.assertRaisesRegex(preflight.Hold, 'differs'):
            preflight.workspace(work, 'plan')

    def test_wrong_book_section_duplicate_and_mismatched_report(self):
        for field, value in [('book', 'other'), ('section', '10.10'), ('section', 10.1), ('section', '*'),
                             ('source_sha256', 'a' * 64), ('page_sha256', 'b' * 64), ('check_proof_sha256', '')]:
            self.pin()
            self.cleared[0][field] = value
            self.publish_fixture()
            self.check_hold()
        self.pin()
        self.cleared.append(self.cleared[0])
        self.publish_fixture()
        self.check_hold('duplicate coordinator')
        self.pin()
        self.rows.append(self.rows[0])
        self.publish_fixture()
        self.check_hold('duplicate evidence')
        self.rows.pop()
        self.rows[0]['source_sha256'] = 'c' * 64
        self.publish_fixture()
        self.check_hold('evidence')

    def test_revalidate_every_artifact_and_check_the_page_identity(self):
        for field in preflight.FIELDS:
            with self.subTest(field=field):
                path = Path(self.rows[0][field])
                raw = path.read_bytes()
                path.write_bytes(raw + b' ')
                self.check_hold(field)
                path.unlink()
                self.check_hold(field)
                path.write_bytes(raw)
        page = Path(self.rows[0]['page'])
        raw = page.read_bytes()
        page.write_bytes(raw.replace(b'<h1>10.1 ', b'<h1>10.10 '))
        self.pin()
        self.check_hold('heading')
        page.write_bytes(raw)
        self.rows[0]['page'] = self.rows[1]['page']
        self.pin()
        self.check_hold('filename')
        self.rows[0]['page'] = str(page)
        self.rows[0]['verification_proof'] = str(page)
        self.pin()
        self.check_hold('own proof')

    def test_mixed_request_gets_nothing_single_page_never_reads_siblings(self):
        self.cleared.pop()
        self.publish_fixture()
        with self.assertRaisesRegex(preflight.Hold, '10.2'):
            self.prepare('10.1', '10.2')
        self.assertFalse((self.root / 'banks').exists())
        Path(self.rows[1]['page']).unlink()
        # Neither an unverified sibling nor a matching pre-publication file can supply a table.
        (self.root / 'html').mkdir()
        (self.root / 'html/10.1.html').write_text(self.pages['10.2'])
        with patch.object(batch.split, 'discover', side_effect=AssertionError('sibling scan')):
            work = self.prepare()
        item = (work / 'items/10.1-ex01.md').read_text()
        self.assertIn('UNRESOLVED: Table 10.2.1', item)
        self.assertNotIn('Cross reference', item)
        self.assertEqual(len(json.loads((work / 'inventory.json').read_text())['sources']), 1)

    def test_revision_isolation_reuse_and_context(self):
        work = self.prepare('10.2', '10.1')
        self.assertIn('Cross reference', (work / 'items/10.1-ex01.md').read_text())
        before = self.bind_fixture(work)
        mtime = before.stat().st_mtime_ns
        self.assertEqual(work, self.prepare('10.1', '10.2'))
        self.assertEqual(before.stat().st_mtime_ns, mtime)
        path = Path(self.rows[1]['source'])
        path.write_bytes(path.read_bytes() + b' changed')
        with self.assertRaisesRegex(preflight.Hold, 'source SHA-256'):
            brief.plan_brief(work, '10.1')
        self.pin()
        with self.assertRaisesRegex(preflight.Hold, 'changed clearance'):
            preflight.workspace(work, 'pack')
        new = self.prepare('10.1', '10.2')
        self.assertNotEqual(work, new)
        self.assertEqual(list((new / 'q').iterdir()), [])
        (new / 'q' / before.name).write_bytes(before.read_bytes())
        with self.assertRaisesRegex(preflight.Hold, 'stale SOURCE'):
            preflight.workspace(new, 'check')

    def test_workflow_stops_before_reading_content_or_invoking_engine(self):
        work = self.prepare()
        self.bind_fixture(work)
        args = [sys.executable, TOOLS / 'brief.py']
        (work / 'plan.tsv').write_text('10.1-p01\tnumber\t-\t\n')
        self.invoke(*args, 'plan', '--work', work, '10.1', ok=True)
        self.invoke(*args, 'write', '--work', work, 'trial', '10.1-p01', ok=True)
        w = work / 'briefs/trial.md'
        self.assertIn('SOURCE: ' + preflight.workspace(work), w.read_text())
        w.unlink()
        save(self.listing, {'status': 'hold', 'sections': []})
        with patch.dict(os.environ, {'ENGINE': '/nonexistent-no-container'}):
            for cmd in [
                [*args, 'plan', '--work', work, '10.1'],
                [*args, 'write', '--work', work, 'trial', '10.1-p01'],
                ['sh', TOOLS / 'pack.sh', work, '--draft'],
                ['sh', TOOLS / 'pack.sh', work],
                ['sh', TOOLS / 'check.sh', work, '--blind'],
                [sys.executable, TOOLS / 'compare.py', work, 'missing-answers.txt'],
            ]:
                self.assertIn('HOLD:', self.invoke(*cmd).stderr)
        self.assertFalse(w.exists())
        self.assertEqual(list((work / 'review').iterdir()), [])

    def test_unbound_legacy_and_altered_extraction(self):
        legacy = self.root / 'banks/demo/legacy'
        legacy.mkdir(parents=True)
        save(legacy / 'book.json', BOOK)
        self.assertIn('unbound', self.invoke(sys.executable, TOOLS / 'preflight.py', '--work', legacy).stderr)
        self.assertIn('HOLD:', self.invoke(sys.executable, TOOLS / 'split.py', self.root, '10', '--work', legacy).stderr)
        work = self.prepare()
        for rel in ('items/10.1-ex01.md', 'concepts/10.1.md', 'manifest.tsv', 'inventory.json'):
            path = work / rel
            initial = path.read_bytes()
            path.write_bytes(initial + b'\n')
            with self.assertRaises(preflight.Hold):
                brief.plan_brief(work, '10.1')
            path.write_bytes(initial)

    @unittest.skipUnless(ENGINE, 'pass --engine to exercise the isolated PHP image')
    def test_bound_blind_replay_and_stale_question(self):
        work = self.prepare()
        q = self.bind_fixture(work)
        self.invoke('sh', TOOLS / 'check.sh', work, '--blind', ok=True)
        review = work / 'review'
        tag = (review / 'blind.txt').read_text().splitlines()[0]
        rows = (review / 'keys.txt').read_text().replace('|choices|', '|')
        replies = review / 'synthetic-replay.txt'
        replies.write_text(tag + '\n' + rows)
        result = self.invoke(sys.executable, TOOLS / 'compare.py', work, replies, ok=True)
        self.assertIn('4 of 4 agree', result.stdout)
        q.write_text(q.read_text().replace('Synthetic title', 'Changed title'))
        self.assertIn('stale packet', self.invoke(sys.executable, TOOLS / 'compare.py', work, replies).stderr)
        self.listing.unlink()
        self.assertIn('eligible.json', self.invoke(sys.executable, TOOLS / 'compare.py', work, replies).stderr)

    @unittest.skipUnless(ENGINE, 'pass --engine to exercise the isolated PHP image')
    def test_wrapper_receipt_stale_key_and_no_implicit_license(self):
        work = self.prepare()
        path = self.bind_fixture(work)
        self.invoke('sh', TOOLS / 'check.sh', work, '--blind', '--report', ok=True)
        review = work / 'review'
        self.assertNotIn(PRIVATE, (review / 'blind.txt').read_text())
        self.assertIn('HOLD', self.invoke('sh', TOOLS / 'seed.sh', work).stderr)
        self.invoke('sh', TOOLS / 'pack.sh', work)
        self.invoke('sh', TOOLS / 'pack.sh', work, '--draft', ok=True)
        pack = review / 'draft.imas'
        self.assertIn('\nLICENSE\n0\n', pack.read_text())
        self.assertNotIn('SOURCE:', pack.read_text())
        old = pack.read_bytes()
        path.write_text(question(path.stem))
        self.assertIn('SOURCE', self.invoke('sh', TOOLS / 'pack.sh', work, '--draft').stderr)
        self.assertEqual(pack.read_bytes(), old)


if __name__ == '__main__':
    unittest.main()
