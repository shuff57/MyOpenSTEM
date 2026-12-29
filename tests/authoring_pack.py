"""Synthetic-only offline pack tests. Use ENGINE and CHECK_IMAGE as for pack.sh."""
import fcntl
import hashlib
import json
import os
import re
import shutil
import stat
import subprocess
import tempfile
import unittest
import zlib
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
TOOLS = ROOT / 'authoring' / 'tools'
BOOK = {'book': 'Synthetic Matter & Models', 'slug': 'synthetic-fixture', 'chapter': 'A',
        'attribution': 'Synthetic attribution — Example Authors (CC BY 4.0)'}
MANIFEST = """not-yet\tA.9\tPending
R-01\tReview\tFirst singleton
A.2-p02\tA.2\tGrouped problem
A.2-p03\tA.2\tGrouped companion
A.1-p01\tA.1\tAnother section
A.2-ex01\tA.2\tReturn to previous section
23\tA.9\tPending
"""
INCLUDED = ['R-01', 'A.2-p02', 'A.1-p01', 'A.2-ex01']
MISSING = ['not-yet', 'A.2-p03', '23']
PRIVATE = 'SYNTHETIC_KEY_CANARY'
CONTROL = f'''$v = rand(0,3)
$questions = array("A","B","C","D")
$answer = $v
$hints[0] = "Try the first step."
$private = "{PRIVATE}"'''
PROMPT = '<p>Which option matches `0<X<2`?</p>\n\n$hintloc\n$answerbox'
HELP = """=== SOLUTION
<p>The index for this version is $v.</p>
=== RESOURCES
Read it | https://example.org/notes#model
Explore | https://example.org/examples?x=1&y=2
"""


def question(ident, guided=False):
    return f"""ID: {ident}
TITLE: Synthetic title {ident}
TYPE: choices
NOTES: author-only synthetic note
=== CONTROL
{CONTROL}
=== QTEXT
{PROMPT}
{HELP if guided else ''}=== BOOK
author-only synthetic source
"""


def uid(key):
    return '91' + str(zlib.crc32(f"{BOOK['slug']}/{key}".encode())).zfill(10)


class PackTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory(prefix='pack test ')
        self.addCleanup(tmp.cleanup)
        self.work = Path(tmp.name)
        self.book = self.work / 'book.json'
        self.manifest = self.work / 'manifest.tsv'
        self.questions = self.work / 'q'
        self.review = self.work / 'review'
        self.draft = self.review / 'draft.imas'
        self.report = self.review / 'draft-report.json'
        self.legacy = self.review / 'pack.imas'
        self.questions.mkdir()
        self.review.mkdir(mode=0o700)
        self.book.write_text(json.dumps(BOOK))
        self.manifest.write_text(MANIFEST)
        (self.work / 'groups.tsv').write_text('A.2-p02\tA.2-p02,A.2-p03\n')
        for ident in reversed(INCLUDED):
            (self.questions / f'{ident}.q').write_text(question(ident, ident == INCLUDED[0]))

    def invoke(self, cmd, success=True, **env):
        result = subprocess.run(cmd, text=True, capture_output=True, env={**os.environ, **env})
        for token in (PRIVATE, BOOK['attribution'], 'author-only', '$answer', 'Synthetic title'):
            self.assertNotIn(token, result.stdout + result.stderr)
        if success:
            self.assertEqual(result.returncode, 0, result.stderr)
        else:
            self.assertNotEqual(result.returncode, 0)
            self.assertEqual(result.stdout, '')
        return result

    def pack(self, success=True, args=('--draft',), **env):
        result = self.invoke(['sh', TOOLS / 'pack.sh', self.work, *args], success, **env)
        self.assertFalse(list(self.review.glob('.pack.*')))
        return result

    def recheck(self, path, success=True):
        return self.invoke([os.environ.get('ENGINE', 'podman'), 'run', '--rm', '--pull=never', '--network', 'none',
                            '--read-only', '--security-opt', 'label=disable', '-v', f'{ROOT}:/app:ro',
                            '-v', f'{self.work}:/work:ro', '--entrypoint', 'php',
                            os.environ.get('CHECK_IMAGE', 'localhost/studio-release-app:latest'),
                            '/app/authoring/tools/roundtrip.php', '/work', f'/work/review/{path.name}', '--draft'],
                           success)

    def outputs(self):
        return {p.name: p.read_bytes() for p in (self.draft, self.report, self.legacy) if p.is_file()}

    def test_subset_in_manifest_order_and_legacy_pack(self):
        self.review.rmdir()
        self.pack()
        self.assertEqual(stat.S_IMODE(self.review.stat().st_mode), 0o700)
        for path in (self.draft, self.report):
            self.assertEqual(stat.S_IMODE(path.stat().st_mode), 0o600)
        self.assertFalse(self.legacy.exists())
        report = json.loads(self.report.read_text())
        self.assertEqual(report, {
            'mode': 'draft', 'roundtrip': True, 'included_ids': INCLUDED, 'missing_ids': MISSING,
            'counts': {'manifest': 7, 'included': 4, 'missing': 3, 'sections': 3, 'libraries': 5},
            'pack_sha256': hashlib.sha256(self.draft.read_bytes()).hexdigest(),
        })
        self.assertEqual(json.loads(self.recheck(self.draft).stdout), report)
        pack = self.draft.read_text()
        self.assertNotIn('author-only', pack)
        self.assertEqual(re.findall(r'\nQID\n(\d+)\n', pack), ['1', '2', '3', '4'])
        self.assertEqual(re.findall(r'\nUQID\n(\d+)\n', pack), list(map(uid, INCLUDED)))
        self.assertEqual(re.findall(r'\nNAME\n(.+)\n', pack),
                         [BOOK['book'], 'Appendix A', 'Review', 'Section A.2', 'Section A.1'])
        self.assertEqual(re.findall(r'\nUID\n(\d+)\n', pack),
                         [uid('lib/' + name) for name in (BOOK['book'], 'Appendix A', 'Review', 'A.2', 'A.1')])
        self.assertEqual(re.findall(r'\nPARENT\n(\d+)\n', pack), ['0', '1', '2', '2', '2'])
        self.assertEqual(re.findall(r'\nLIBID\n(\d+)\nQSETIDS\n(.+)\n', pack),
                         [('3', '1'), ('4', '2,4'), ('5', '3')])
        self.assertEqual(pack.count('\nCONTROL\n' + CONTROL + '\n'), 4)
        self.assertEqual(pack.count('\nQTEXT\n' + PROMPT + '\n'), 4)
        self.assertEqual(pack.count('\nOTHERATTRIBUTION\n' + BOOK['attribution'] + '\n'), 4)
        self.assertIn('\nSOLUTION\n<p>The index for this version is $v.</p>\n\nSOLUTIONOPTS\n5\n\nEXTREF\n'
                      'Read it!!https://example.org/notes#model!!0!!~~Explore!!https://example.org/examples?x=1&y=2!!0!!\n', pack)
        self.assertEqual(pack.count('\nSOLUTION\n\n\nSOLUTIONOPTS\n0\n\nEXTREF\n\n'), 3)
        self.pack(args=())
        self.assertEqual(self.legacy.read_bytes(), self.draft.read_bytes())
        self.assertEqual(stat.S_IMODE(self.legacy.stat().st_mode), 0o600)
        outputs = self.outputs()
        self.pack()
        self.assertEqual(outputs, self.outputs())

    def test_complete_one_question_and_byte_limit(self):
        self.book.write_text(json.dumps({**BOOK, 'chapter': 0}))
        self.manifest.write_bytes(b'0\t0.1\tOnly question\r\n')
        (self.work / 'groups.tsv').unlink()
        for path in self.questions.iterdir():
            path.unlink()
        text = question('0').replace(PROMPT, 'é' * 2047 + '\n$answerbox').replace('\n', '\r\n')
        (self.questions / '0.q').write_bytes(text.encode())
        self.pack()
        report = json.loads(self.report.read_text())
        self.assertEqual(report['included_ids'], ['0'])
        self.assertEqual(report['missing_ids'], [])
        self.assertIn('\nNAME\nChapter 0\n', self.draft.read_text())
        self.assertIn('\nQSETIDS\n1\n', self.draft.read_text())
        self.assertIn('é' * 2047 + '\n$answerbox', self.draft.read_text())

    def test_bad_attribution_and_book_metadata(self):
        for credit in (None, [], 123, '', '   ', 'FILL IN: source and licence', 'fill in later', 'TBD', 'N/A',
                       'START QUESTION', 'QIMGS', 'Owner\nANSWER', 'Owner\rData', 'X\x00Y', '<a>Credit</a>',
                       '&lt;script&gt;', '&nbsp;', 'Source TBD', 'javascript:alert(1)', 'Synthetic '):
            with self.subTest(credit=credit):
                self.book.write_text(json.dumps({**BOOK, 'attribution': credit}))
                self.pack(False)
        for raw in ('{', json.dumps({k: v for k, v in BOOK.items() if k != 'attribution'}),
                    '{"\\u0061ttribution":"X",' + json.dumps(BOOK)[1:],
                    json.dumps({**BOOK, 'book': 'Appendix A'}), json.dumps({**BOOK, 'book': 'x\nSTART QUESTION'}),
                    json.dumps({**BOOK, 'chapter': 'A\nCONTROL'})):
            with self.subTest(raw=raw):
                self.book.write_text(raw)
                self.pack(False)
        self.assertEqual(self.outputs(), {})

    def test_inventory_and_manifest(self):
        misplaced = self.work / 'not-yet.q'
        misplaced.write_text(question('not-yet'))
        self.pack(False)
        misplaced.unlink()
        for name in ('unlisted.q', '.hidden.q', 'R-01.Q'):
            with self.subTest(name=name):
                path = self.questions / name
                path.write_text(question(name[:-2]))
                self.pack(False)
                path.unlink()
        path = self.questions / 'not-yet.q'
        path.symlink_to('R-01.q')
        self.pack(False)
        path.unlink()
        path.mkdir()
        self.pack(False)
        path.rmdir()
        for row in ('R-01\tReview\tRepeat', '../new\tA.1\tEscape', 'extra\tA.1', 'extra\t\tBlank',
                    'extra\tA.1\t', 'extra\tA.1\tTitle\tSurplus', 'extra\tSection A.1\tAlias',
                    'extra\tAppendix A\tRepeated chapter', 'extra\tQID\tReserved',
                    # These two strings have the same CRC32 under any common prefix.
                    'plumless\tReview\tOne\nbuckeroo\tReview\tTwo',
                    'x\tplumless\tOne\ny\tbuckeroo\tTwo'):
            with self.subTest(row=row):
                self.manifest.write_text(MANIFEST + row + '\n')
                self.pack(False)
        self.manifest.write_text(MANIFEST)
        for path in self.questions.iterdir():
            path.unlink()
        self.pack(False)
        self.assertEqual(self.outputs(), {})

    def test_malformed_questions_keep_last_good_outputs(self):
        self.pack()
        self.pack(args=())
        previous = self.outputs()
        path = self.questions / 'R-01.q'
        text = path.read_text()
        for before, after in (
            ('ID: R-01', 'ID: A.1-p01'), ('TITLE:', 'TITLE: Duplicate\nTITLE:'),
            ('TYPE:', 'EXTRA: ' + PRIVATE + '\nTYPE:'), ('TYPE: choices', 'TYPE: ' + PRIVATE),
            ('Synthetic title R-01', 'QTEXT'), ('Synthetic title R-01', 'x' * 255),
            ('$answer = $v', 'START QUESTION'), ('<p>Which', 'QIMGS  \n<p>Which'),
            ('<p>The index', 'LIBID\n<p>The index'), ('=== SOLUTION', '=== SOLUTIONS'),
            ('=== QTEXT', '=== QTEXT\n=== QTEXT'), ('=== BOOK', '=== CONTROL\n=== BOOK'),
            ('https://example.org/notes', 'javascript:other'), ('</p>\n\n$hintloc', '</p> \n\n$hintloc'),
            (PROMPT, 'a' * 4095 + '\n$answerbox'), (PROMPT, 'é' * 2048 + '\n$answerbox'),
            (PROMPT, ('x' * 1024 + '\n') * 64 + '$answerbox'), (PROMPT, 'x\x00y'),
            (PROMPT, 'includeqtextfrom(UID1234)'), (PROMPT, 'x\ry'),
        ):
            with self.subTest(before=before, after=after[:30]):
                self.assertIn(before, text)
                path.write_text(text.replace(before, after))
                self.pack(False)
                self.assertEqual(previous, self.outputs())
        self.pack(False, args=())
        self.assertEqual(previous, self.outputs())

    def test_importer_rejects_changed_fields_and_ignored_records(self):
        self.pack()
        text = self.draft.read_text()
        target = self.review / 'changed.imas'
        for before, after in (
            ('\nUID\n91', '\nUID\n92'), ('\nPARENT\n2', '\nPARENT\n1'),
            ('\nQSETIDS\n2,4', '\nQSETIDS\n4,2'), ('\nQSETIDS\n1\n', '\nQSETIDS\n0\n'),
            ('\nQID\n1', '\nQID\n3'), ('\nUQID\n91', '\nUQID\n92'), ('\nLASTMOD\n', '\nLASTMOD\n1'),
            ('\nAUTHOR\nMyOpenSTEM', '\nAUTHOR\nOther'), ('Synthetic title', 'Changed title'),
            ('\nQTYPE\nchoices', '\nQTYPE\nnumber'), ('"A","B"', '"B","A"'), ('$answer = $v', '$answer = 0'),
            ('Which option', 'Which result'), ('The index', 'Another index'), ('SOLUTIONOPTS\n5', 'SOLUTIONOPTS\n1'),
            ('notes#model', 'notes#other'), ('LICENSE\n3', 'LICENSE\n1'), (BOOK['attribution'], 'Other credit'),
        ):
            with self.subTest(field=before):
                self.assertIn(before, text)
                target.write_text(text.replace(before, after, 1))
                failure = self.recheck(target, False)
                self.assertIn('did not round-trip', failure.stderr)
        target.write_text(text + '\n')
        self.assertIn('unexpected bytes', self.recheck(target, False).stderr)

    def test_failed_validation_does_not_publish(self):
        self.pack()
        previous = self.outputs()
        (self.questions / 'not-yet.q').write_text(question('not-yet'))
        wrapper = self.work / 'engine'
        wrapper.write_text("""#!/bin/sh
case "$*" in
    *roundtrip.php*)
        case "$FAULT" in
            partial) printf '{'; exit 0 ;;
            interrupted) exit 77 ;;
            corrupt) sed -i 's/The index/Bad index/' "$WORK"/review/.pack.*/candidate.imas ;;
        esac
esac
exec "$REAL_ENGINE" "$@"
""")
        wrapper.chmod(0o700)
        for fault in ('partial', 'interrupted', 'corrupt'):
            with self.subTest(fault=fault):
                result = self.pack(False, ENGINE=str(wrapper), REAL_ENGINE=os.environ.get('ENGINE', 'podman'),
                                   WORK=str(self.work), FAULT=fault)
                if fault == 'corrupt':
                    self.assertIn('fields did not round-trip', result.stderr)
                self.assertEqual(self.outputs(), previous)

    def test_private_outputs_and_publish_failure(self):
        self.review.chmod(0o755)
        self.pack(False)
        self.review.chmod(0o700)
        self.pack(False, args=('--unknown',))
        elsewhere = self.work / 'untouched'
        elsewhere.write_text('unrelated synthetic material')
        for path in (self.draft, self.report):
            path.symlink_to(elsewhere)
            self.pack(False)
            path.unlink()
        self.assertEqual(elsewhere.read_text(), 'unrelated synthetic material')
        self.review.rmdir()
        self.review.symlink_to(self.work)
        self.pack(False)
        self.review.unlink()
        self.review.mkdir(mode=0o700)
        lock = os.open(self.review, os.O_RDONLY)
        try:
            fcntl.flock(lock, fcntl.LOCK_EX)
            self.pack(False)
        finally:
            os.close(lock)
        self.assertEqual(self.outputs(), {})
        # Fail the last rename after the new report has been written.
        wrapper = self.work / 'mv'
        wrapper.write_text('#!/bin/sh\ncase "$*" in *candidate.imas*) exit 77 ;; esac\n'
                           f'exec {shutil.which("mv")} "$@"\n')
        wrapper.chmod(0o700)
        path = f"{self.work}:{os.environ['PATH']}"
        self.pack(False, PATH=path)
        self.assertEqual(self.outputs(), {})
        self.pack()
        previous = self.outputs()
        (self.questions / 'not-yet.q').write_text(question('not-yet'))
        self.pack(False, PATH=path)
        self.assertEqual(previous, self.outputs())
        self.pack()
        self.assertNotEqual(previous, self.outputs())
        self.assertEqual(json.loads(self.report.read_text())['included_ids'], ['not-yet', *INCLUDED])


if __name__ == '__main__':
    os.umask(0o077)
    os.environ.pop('SSLKEYLOGFILE', None)
    unittest.main()
