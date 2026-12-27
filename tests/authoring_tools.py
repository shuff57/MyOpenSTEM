"""Synthetic fixtures for the book splitter, brief builder and, with --engine, the PHP checker."""
import argparse
import json
import subprocess
import sys
import tempfile
from pathlib import Path

TOOLS = Path(__file__).resolve().parents[1] / 'authoring' / 'tools'


def run(*cmd):
    result = subprocess.run(cmd, text=True, stdout=subprocess.PIPE)
    if result.returncode:
        print(result.stdout, file=sys.stderr)
        result.check_returncode()
    return result.stdout


def split(book, chapter, appendix=False):
    source = book / 'appendix' if appendix else book
    pages = source / 'html'
    pages.mkdir(parents=True, exist_ok=True)
    section = f'{chapter}.1'
    other = f'{chapter}.2'
    (pages / f'{section}.html').write_text(f"""
    <main><div class="example"><div class="example-title">Example {section}.1</div>
    <p>Table {other}.1 and Figure {section}.3</p></div>
    <div class="example"><div class="example-title">Try It Now {section}.2</div>
      <p>How many tosses landed tails?</p></div>
    <div class="problem-set"><p>Shared context</p>
      <div class="problem">Problem 1. State both hypotheses.</div>
      <div class="problem">Problem 2. Choose the right-tailed test. Plot residuals.</div>
    </div></main>""")
    (pages / f'{other}.html').write_text(f"""
    <main><table><caption>Table {other}.1</caption><tr><td>Cross reference</td></tr></table></main>""")
    label = 'Appendix' if isinstance(chapter, str) else 'Chapter'
    (source / f'{label}_{chapter}_Review.md').write_text('**1.** Review\n# Answer key\n**1.** Matched\n')
    work = book.parent / f'work-{chapter}-{appendix}'
    run(sys.executable, TOOLS / 'split.py', book, str(chapter).lower(), '--work', work)
    config = json.loads((work / 'book.json').read_text())
    assert config['chapter'] == chapter
    assert config['slug'] == ('sample-appendix-a' if chapter == 'A' else 'sample-ch10')
    ids = [row.split('\t')[0] for row in (work / 'manifest.tsv').read_text().splitlines()]
    assert ids == [f'{section}-ex01', f'{section}-tin02', f'{section}-p01', f'{section}-p02', 'R-01']
    example = (work / 'items' / (ids[0] + '.md')).read_text()
    assert 'Cross reference' in example and f'NOTE: Figure {section}.3' in example
    assert 'Shared context' in (work / 'items' / (ids[3] + '.md')).read_text()
    review = (work / 'items/R-01.md').read_text()
    assert f'{label} {chapter} Review' in review and 'Matched' in review
    run(sys.executable, TOOLS / 'brief.py', 'plan', '--work', work, section)
    plan = (work / 'briefs' / f'plan-{section}.md').read_text()
    assert f'{ids[1]} (mentions: -)' in plan
    assert f'{ids[2]} (mentions: distributions)' in plan
    assert f'{ids[3]} (mentions: distributions,scatter)' in plan
    (work / 'groups.tsv').write_text(f'{ids[2]}\t{ids[2]},{ids[3]}\n')
    (work / 'plan.tsv').write_text(f'{ids[2]}\tmultipart:number,number\tdistributions\n')
    run(sys.executable, TOOLS / 'brief.py', 'write', '--work', work, 'trial', ids[2])
    brief = (work / 'briefs/trial.md').read_text()
    assert brief.count('## Areas, tails and intervals') == 1
    assert 'class="stem-hypotheses"' in brief
    assert 'class="stem-scatter"' in brief
    return work, config, ids


def engine(work, config, ids):
    config['attribution'] = 'Synthetic test data'
    (work / 'book.json').write_text(json.dumps(config))
    # The reader must see both sides of each inequality, in display order.
    (work / 'q' / (ids[0] + '.q')).write_text(f"""ID: {ids[0]}
TITLE: Test rendering
TYPE: multipart
=== CONTROL
$v = rand(0,3)
$anstypes = array("calculated","number")
$answer[0] = $v+1
$answer[1] = $v+2
=== QTEXT
<h3>Heading</h3><p>`0<X<2` and `X <= 4`</p>
<p>Second $answerbox[1]</p><p>First $answerbox[0]</p>
=== BOOK
Synthetic fixture
""")
    single = work / 'q' / (ids[1] + '.q')
    single.write_text(f"""ID: {ids[1]}
TITLE: Single box
TYPE: number
=== CONTROL
$v = rand(0,3)
$answer = $v+0.25
=== QTEXT
<div class="stem-axis" data-min="0.25" data-max="4.25"><p>Single $answerbox</p></div>
=== BOOK
Synthetic fixture
""")
    scatter = work / 'q' / (ids[2] + '.q')
    scatter.write_text(f"""ID: {ids[2]}
TITLE: Two heights
TYPE: multipart
=== CONTROL
$v = rand(0,3)
$anstypes = array("number","number")
$answer[0] = $v-0.5
$answer[1] = 3.5-$v
=== QTEXT
<div class="stem-scatter" data-x="1|3" data-ymin="-0.5" data-ymax="3.5" data-step="1">
<div>First height $answerbox[0]</div><div>Second height $answerbox[1]</div>
</div>
=== BOOK
Synthetic fixture
""")
    run('sh', TOOLS / 'check.sh', work, '--blind')
    blind = (work / 'review/blind.txt').read_text()
    assert 'Preview Question' not in blind
    assert 'Heading\n`0<X<2` and `X <= 4`' in blind
    assert 'Second [part 2] ____' in blind and 'First [part 1] ____' in blind
    assert 'Single ____' in blind
    run('sh', TOOLS / 'pack.sh', work)
    pack = (work / 'review/pack.imas').read_text()
    assert 'Sample, Appendix A questions' in pack
    assert '\nNAME\nSection A.1\n' in pack and '\nNAME\nAppendix A\n' in pack

    # A full-precision key may sit between stops if the requested rounding earns credit.
    original = single.read_text()
    rounded = original.replace('$v+0.25', '$v+0.251\n$abstolerance = 0.005')
    single.write_text(rounded.replace('Single $answerbox', 'Round to 2 decimal places. $answerbox'))
    run('sh', TOOLS / 'check.sh', work, ids[1])

    # A typed number can score correctly while every possible drag scores zero.
    single.write_text(original.replace('$v+0.25', '$v+0.5'))
    scatter.write_text(scatter.read_text().replace('1|3', '1|1.0'))
    bad = subprocess.run(['sh', TOOLS / 'check.sh', work], capture_output=True, text=True)
    assert bad.returncode == 1
    assert 'cannot be dragged to' in bad.stdout
    assert 'distinct numeric x values' in bad.stdout


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--engine', action='store_true', help='use ENGINE and CHECK_IMAGE as in check.sh')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        folder = Path(tmp) / 'Sample'
        invalid = subprocess.run([sys.executable, TOOLS / 'split.py', folder, 'A.1', '--work', tmp],
                                 capture_output=True, text=True)
        assert invalid.returncode == 2 and 'appendix letter' in invalid.stderr
        split(folder, 10)
        split(folder, 'A')
        fixture = split(folder, 'A', appendix=True)
        if args.engine:
            engine(*fixture)
    print('Authoring checks passed')
