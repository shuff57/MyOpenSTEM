"""Synthetic fixtures for the book splitter, brief builder and, with --engine, the PHP checker."""
import argparse
import json
import os
import shutil
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor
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
    assert 'class="stem-interval" data-min=' in brief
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
    assert 'Introduction to Chemistry, Appendix A questions' in pack
    assert '\nNAME\nIntroduction to Chemistry\n' in pack
    assert '\nNAME\nSection A.1\n' in pack and '\nNAME\nAppendix A\n' in pack
    guided_practice(work, single, ids[1], blind)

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

    # A fine interval must be reachable in both directions: placing the limits,
    # or reconstructing a given interval from a center and a margin.
    normal = f"""ID: {ids[2]}
TITLE: Ruler with decimal stops
TYPE: multipart
=== CONTROL
$v = rand(0,3)
$anstypes = array("number","number")
$answer[0] = 2.01+$v
$answer[1] = 2.01675+$v
$abstolerance = 0.000005
=== QTEXT
<div class="stem-interval" data-min="2" data-max="6" data-step="0.00001">
<div>Lower limit, to 5 decimal places. $answerbox[0]</div>
<div>Upper limit, to 5 decimal places. $answerbox[1]</div>
</div>
=== BOOK
Synthetic fixture
"""
    sketch = '<div class="stem-density" data-bounds="limits" data-kind="normal" data-shade="middle"><span class="stem-plot-alt">Inside the limits.</span></div>'
    linked = normal.replace('data-min=', 'data-bounds="limits" data-kind="normal" data-mean="4" data-n="5" data-min=')
    linked = linked.replace('=== BOOK', sketch + '\n<div class="stem-coverage" data-level="95"></div>\n=== BOOK')
    scatter.write_text(linked)
    run('sh', TOOLS / 'check.sh', work, ids[2])
    estimate = normal.replace('2.01+$v', '4+$v').replace('2.01675+$v', '2\n$lo = 2+$v\n$hi = 6+$v')
    estimate = estimate.replace('data-min="2" data-max="6"', 'data-mode="estimate" data-min="$lo" data-max="$hi"')
    estimate = estimate.replace('Lower limit', 'Center').replace('Upper limit', 'Margin')
    scatter.write_text(estimate)
    run('sh', TOOLS / 'check.sh', work, ids[2])
    for invalid, error in [
        (normal.replace('2.01675', '2.001'), 'lower, upper order'),
        (normal.replace('2.01675', '3.01675'), 'off the graph'),
        (normal.replace('0.00001', '0.03'), 'whole steps'),
        (normal.replace('0.00001', '1'), 'cannot be dragged to'),
        (normal.replace('data-min=', 'data-marker="7" data-min='), 'reference marker'),
        (normal.replace('data-min=', 'data-mode="distance" data-min='), 'invalid interval mode'),
        (linked.replace('data-n="5"', 'data-n="2.5"'), 'invalid curve'),
        (linked.replace('data-n="5"', 'data-sd="0"'), 'invalid curve'),
        (linked.replace('data-kind="normal"', 'data-kind="t"', 1), 'invalid curve'),
        (linked.replace('data-level="95"', 'data-level="0.95"'), 'coverage needs'),
        (linked.replace('data-bounds="limits"', 'data-bounds="different"', 1), 'linked sketch'),
        (linked.replace('data-shade=', 'data-cuts="-1|1" data-shade='), 'linked sketch'),
    ]:
        scatter.write_text(invalid)
        bad = subprocess.run(['sh', TOOLS / 'check.sh', work, ids[2]], capture_output=True, text=True)
        assert bad.returncode == 1 and error in bad.stdout, bad.stdout
    matching_report(work, ids[1])
    # Each check starts its own container on its own copy, so they can overlap.
    with ThreadPoolExecutor(max_workers=min(8, os.cpu_count() or 1)) as pool:
        simulation_checks(work, ids[0], pool)


def matching_report(work, question_id):
    """Each matching part starts its own list at 'a', even when displayed out of order."""
    path = work / 'q' / (question_id + '.q')
    path.write_text(f"""ID: {question_id}
TITLE: Repeated matching rows
TYPE: multipart
=== CONTROL
$v = rand(0,3)
$anstypes = array("matching","matching")
$questions[0] = array("A","B")
$answers[0] = array("Circle","Square")
$questions[1] = array("A","B")
$answers[1] = array("Light","Dark")
$matchlist[1] = "1,0"
=== QTEXT
<p>Trial $v</p>
<p>Shade</p>$answerbox[1]
<p>Shape</p>$answerbox[0]
=== BOOK
Synthetic fixture
""")
    report = run('sh', TOOLS / 'check.sh', work, '--dump', question_id)
    assert report.count('KEY part 1: A -> Circle; B -> Square') == 4, report
    assert report.count('KEY part 2: A -> Dark; B -> Light') == 4, report


def guided_practice(work, path, question_id, blind):
    """Hints can use the last response. Solutions stay out of the blind copy."""
    original = path.read_text()
    hints = """$start = "<details><summary>Consider the units</summary><p>What varies?</p></details>"
$hints[0] = "<div class='stem-coach'>$start</div>"
$hints[1] = "<div class='stem-coach'>$start<p>Choose a method.</p></div>"
$hints[2] = "<div class='stem-coach'>$start<p>Start from $v.</p></div>"
"""
    solution = """=== SOLUTION
<div class="stem-walkthrough"><details open><summary>Check the shift</summary>
<p>Add a quarter to $v to get $answer.</p>
<div class="stem-curve-pair">
<div class="stem-density" data-kind="normal" data-label="Before" data-mean="$v" data-sd="1">
<p class="stem-plot-alt">Centered at $v.</p></div>
<div class="stem-density" data-kind="normal" data-label="After" data-mean="$answer" data-sd="1"
     data-cuts="$answer" data-shade="left"><p class="stem-plot-alt">Half the area lies below $answer.</p></div>
</div></details></div>
=== RESOURCES
Read the lesson | https://example.org/notes#shift
Try a model | https://example.org/model
"""
    guided = original.replace('=== QTEXT\n', hints + '=== QTEXT\n$hintloc\n').replace('=== BOOK', solution + '=== BOOK')
    try:
        path.write_text(guided)
        run('sh', TOOLS / 'check.sh', work, '--blind')
        # The receipt changes with the question source, even for invisible help edits.
        # All student content after that opaque header must remain byte-identical.
        before, _, body = blind.partition('\n')
        after, _, guided_body = (work / 'review/blind.txt').read_text().partition('\n')
        assert before.startswith('Packet: ') and after.startswith('Packet: ') and before != after
        assert guided_body == body
        run('sh', TOOLS / 'pack.sh', work)
        pack = (work / 'review/pack.imas').read_text()
        assert '\nSOLUTION\n<div class="stem-walkthrough">' in pack
        assert ('\nSOLUTIONOPTS\n5\n\nEXTREF\nRead the lesson!!https://example.org/notes#shift!!0!!'
                '~~Try a model!!https://example.org/model!!0!!\n') in pack
        assert '\nSOLUTION\n\n\nSOLUTIONOPTS\n0\n\nEXTREF\n\n' in pack
        for before, after, error in [
            ('=== SOLUTION', '=== SOLUTIONS', 'malformed block'),
            ('=== SOLUTION', '=== SOLUTION\n=== SOLUTION', 'each block'),
            ('Check the shift', '$answerbox', 'response or hint'),
            ('Check the shift', '$undefined', 'defined in CONTROL'),
            ('Check the shift', '<button>Fake answer</button>', 'read-only'),
            ('Start from $v.', 'Start from &#36;missing.', 'unresolved variable on try 3'),
            ('https://example.org/notes', 'javascript:alert(1)', 'RESOURCES needs'),
            ('Read the lesson', 'Bad!!label', 'RESOURCES needs'),
            ('notes#shift', 'notes~~shift', 'RESOURCES needs'),
            ('data-label="After"', 'data-label="Before"', 'two labeled normal curves'),
            ('data-sd="1"', 'data-sd="0"', 'two labeled normal curves'),
            ('data-shade="left"', 'data-shade="middle"', 'two labeled normal curves'),
            ('Centered at $v.', '', 'two labeled normal curves'),
        ]:
            path.write_text(guided.replace(before, after))
            bad = subprocess.run(['sh', TOOLS / 'check.sh', work, question_id], capture_output=True, text=True)
            assert bad.returncode == 1 and error in bad.stdout, (before, bad.stdout, bad.stderr)
    finally:
        path.write_text(original)


def matter_checks(check):
    sort = ('<div class="stem-chem" data-kind="sample-sort" data-display="sort" data-labels="Texture|Color" '
            'data-samples="Film R|Film T" data-observations="Fine ridges|No ridges">'
            '<div class="stem-work">$answerbox[0]</div><div class="stem-work">$answerbox[1]</div></div>')
    groups = ('$anstypes = array("matching","matching")\n'
              '$questions[0] = array("Film R","Film T")\n$answers[0] = array("Ribbed","Even")\n$matchlist[0] = "0,1"\n'
              '$questions[1] = array("Film T","Film R")\n$answers[1] = array("Pearl","Moss")\n$matchlist[1] = "1,0"')
    check(sort, groups, 'multipart')
    for old, new in [('Film R|Film T', 'Film T|Film T'), ('Texture|Color', 'Texture'), ('|No ridges', ''),
                     ('Fine ridges', 'x' * 201), ('stem-work', 'stem-case'), ('data-labels', 'data-pieces="Dotted|Plain|Peach|Lime" data-labels')]:
        check(sort.replace(old, new), groups, 'multipart', error='invalid stem-chem sample-sort')
    check(sort, groups.replace('"Film T","Film R"', '"Film T","Film V"'), 'multipart',
          error='invalid stem-chem sample-sort')
    pair = ('<div class="stem-chem" data-kind="sample-sort" data-display="paired" data-samples="Chip L|Chip J" '
            'data-labels="Color|Finish" data-pieces="Red|Blue|matte|shiny">'
            '<div class="stem-work">$answerbox</div></div>')
    labels = ('$questions = array("Chip J","Chip L")\n'
              '$answers = array("Blue · shiny","Red · matte","Red · shiny","Blue · matte")\n$matchlist = "3,2"')
    check(pair, labels, 'matching')
    explicit = pair.replace('data-labels', 'data-pairs="Red matte|Red shiny|Blue matte|Blue shiny" data-labels')
    check(explicit, labels.replace(' · ', ' '), 'matching')
    for old, new in [('Red|Blue', 'Blue|Blue'), ('shiny', 'polished'), ('Color|Finish', 'Color|Color')]:
        check(pair.replace(old, new), labels, 'matching', error='invalid stem-chem sample-sort')
    check(explicit, labels, 'matching', error='invalid stem-chem sample-sort')
    check(pair, labels.replace(',"Blue · matte"', '').replace('3,2', '1,2'), 'matching',
          error='invalid stem-chem sample-sort')

    trial = ('<div class="stem-chem" data-kind="matter-measure" data-display="syringe" data-labels="Multiplier" '
             'data-readings="8.5|34.0" data-unit="mL" data-max="8" data-precision="2">$answerbox</div>')
    check(trial)
    check(trial.replace('syringe', 'tank').replace('mL', 'L'))
    for old, new in [('8.5|34.0', '8.5|8.50'), ('8.5', '0'), ('8.5', '-1'), ('8.5', 'NaN'),
                     ('8.5', 'eight'), ('mL', 'kg'), ('syringe', 'liquid'), ('precision="2', 'precision="9')]:
        check(trial.replace(old, new), error='invalid stem-chem matter-measure')
    check(trial.replace('syringe', 'tank').replace('8.5|34.0', '34|8.5'), error='invalid stem-chem matter-measure')
    check(trial.replace('max="8', 'max="4'), error='reachable scale')
    count = '<div class="stem-chem" data-kind="matter-measure" data-display="phases" data-labels="Observed">$answerbox</div>'
    check(count)
    check(count, '$answer = 21', error='reachable scale')
    check(count.replace('Observed', 'Observed|Next'), error='invalid stem-chem matter-measure')
    fraction = ('<div class="stem-chem" data-kind="matter-measure" data-display="fractions" '
                'data-labels="Share J|Mass J|Share K|Mass K" data-max="1|80|1|80" data-precision="3|1|3|1">'
                '$answerbox[0] $answerbox[1] $answerbox[2] $answerbox[3]</div>')
    four = '$anstypes = array("number","number","number","number")\n$answer = array(0.271,28.5,0.61,10)'
    check(fraction, four, 'multipart')
    check(fraction.replace('1|80', '2|80'), four, 'multipart', error='invalid stem-chem matter-measure')
    check(fraction.replace('3|1|3|1', '2|1|3|1'), four, 'multipart', error='reachable scale')
    density = ('<div class="stem-chem" data-kind="matter-measure" data-display="density" data-labels="D|F|Ratio" '
               'data-readings="9|18|3" data-max="10|10|10" data-precision="3|2|1">$answerbox[0] $answerbox[1] $answerbox[2]</div>')
    three = '$anstypes = array("number","number","number")\n$answer = array(3,6,2)'
    check(density, three, 'multipart')
    check(density.replace('9|18|3', '9|18'), three, 'multipart', error='invalid stem-chem matter-measure')


def property_checks(check):
    reports = ('<div class="stem-chem" data-kind="sample-sort" data-display="evidence" data-labels="Change|Support" '
               'data-samples="Foil|Disk" data-observations="Curled|Fused">'
               '<div class="stem-work">$answerbox[0]</div><div class="stem-work">$answerbox[1]</div></div>')
    support = 'A new shape with no detectable difference in the composition of the specimen.'
    parts = ('$anstypes = array("matching","matching")\n'
             '$questions[0] = array("Disk","Foil")\n$answers[0] = array("First","Second")\n$matchlist[0] = "1,0"\n'
             f'$questions[1] = array("Foil","Disk")\n$answers[1] = array("{support}","Other")\n$matchlist[1] = "0,1"')
    check(reports, parts, 'multipart')
    for old, new in [('"First"', '"First","Third"'), ('First', support), (support, 'x' * 201),
                     ('"Foil","Disk"', '"Foil","Tile"')]:
        check(reports, parts.replace(old, new), 'multipart', error='invalid stem-chem sample-sort')
    check(reports.replace('evidence', 'sort'), parts, 'multipart', error='invalid stem-chem sample-sort')

    reading = '<div class="stem-chem" data-kind="density-reading" data-readings="14.0|5.00">$answerbox</div>'
    check(reading, '$answer = "2.80"', 'string')
    check(reading, '$answer = 2.8\n$reqsigfigs = "=3"')
    check(reading, '$answer = "2.80 g"', 'string', error='density-reading needs a decimal answer')
    for invalid in ['14.0', '0|9', '7|-2', 'a|5', '9|1|6', '2|5.1234567', '1000001|1']:
        check(reading.replace('14.0|5.00', invalid), error='invalid stem-chem density-reading')
    for key in ['max', 'precision', 'unit']:
        check(reading.replace('data-readings', f'data-{key}="1" data-readings'), error='invalid stem-chem density-reading')

    signed = ('<div class="stem-chem" data-kind="matter-measure" data-display="mass-change" data-labels="Difference" '
              'data-max="5" data-precision="2">$answerbox</div>')
    check(signed, '$answer = -4.20')
    check(signed, '$answer = -5.01', error='reachable scale')
    check(signed.replace('mass-change', 'mass'), '$answer = -1', error='reachable scale')
    balances = ('<div class="stem-chem" data-kind="matter-measure" data-display="mass" data-labels="Left|Right" '
                'data-max="75|20" data-precision="2|1">$answerbox[0] $answerbox[1]</div>')
    pair = ('$anstypes = array("number","number")\n$answer = array(42.83,8.5)\n'
            '$abstolerance = array(0.005,0.05)')
    check(balances, pair, 'multipart')
    check(balances.replace('75|20', '75|8'), pair, 'multipart', error='reachable scale')
    check(balances.replace('mass"', 'mass-change"'), pair, 'multipart', error='invalid stem-chem matter-measure')


def heat_checks(check):
    contact = ('<div class="stem-chem" data-kind="thermal-contact" data-display="compare" '
               'data-samples="Disc|Pan" data-readings="-1.0|6.9" data-labels="Mass|Reading" '
               'data-options="Tie">$answerbox</div>')
    sort = ('$questions = array("Reading","Mass")\n$answers = array("Pan","Tie","Disc")\n'
            '$matchlist = "0,1"')
    check(contact, sort, 'matching')
    for old, new in [('Tie', 'Pan'), ('Disc|Pan', 'Disc|Cup'), ('Mass|Reading', 'Mass|Mass'),
                     ('-1.0|6.9', '-274|2'), ('-1.0|6.9', '2')]:
        check(contact.replace(old, new), sort, 'matching', error='invalid stem-chem thermal-contact')
    flow = contact.replace('compare', 'flow').replace('data-labels="Mass|Reading" ', '').replace('Tie', 'Out|In|None')
    options = '$questions = array("None","In","Out")\n$answer = 1'
    check(flow, options, 'choices')
    check(flow.replace('Out|In', 'Out|Out'), options, 'choices', error='invalid stem-chem thermal-contact')
    check(flow, options.replace('None', 'Both'), 'choices', error='invalid stem-chem thermal-contact')

    scale = ('<div class="stem-chem" data-kind="thermal-measure" data-labels="Rise|Energy" '
             'data-min="-15|-5" data-max="15|5" data-units="°C|kJ" data-precision="1|2">'
             '<div class="stem-axis" data-min="-15" data-max="15" data-step="0.1" data-precision="1">'
             '$answerbox[0]</div><span class="stem-entry" data-places="2">$answerbox[1]</span></div>')
    pair = '$anstypes = array("number","number")\n$answer = array(-7.5,-4.91)\n$abstolerance = 0.0001'
    check(scale, pair, 'multipart')
    for old, new in [('Rise|Energy', 'Rise|Rise'), ('-15|-5', '-15|0'), ('-15|-5', '-15|-4'),
                     ('°C|kJ', '°C|kg'), ('1|2', '1'), ('15|5', '15|5|5'), ('-15|-5', '-15|-5e0')]:
        check(scale.replace(old, new), pair, 'multipart', error='invalid stem-chem thermal-measure')
    check(scale, pair.replace('-4.91', '-5.01'), 'multipart', error='reachable scale')
    check(scale.replace('data-places="2"', 'data-places="1"'), pair, 'multipart', error='matching entry mode')
    check(scale.replace('data-min="-15"', 'data-min="0"'), pair, 'multipart', error='matching drawing and axis')

    three = '$anstypes = array("number","number","number")\n$answer = array(7,3,5)'
    plot = ('<div class="stem-chem" data-kind="heating-curve" data-display="plot">'
            '<div class="stem-scatter" data-x="0|3|5" data-ymin="-8" data-ymax="8" data-step="1">'
            '$answerbox[0] $answerbox[1] $answerbox[2]</div></div>')
    check(plot, three, 'multipart')
    for old, new in [('-8', '-7'), ('0|3|5', '0|5|3'), ('data-step="1"', 'data-step="0.5"')]:
        check(plot.replace(old, new), three, 'multipart', error='invalid stem-chem heating-curve')
    given = '<div class="stem-scatter" data-x="0|3|5|6" data-y="4|7|7|10"></div>'
    interval = ('<div class="stem-chem" data-kind="heating-curve" data-display="interval" data-max="12">'
                '$answerbox[0] $answerbox[1] $answerbox[2]</div>')
    check(given + interval, three, 'multipart')
    check(given + interval.replace('"12"', '"12e0"'), three, 'multipart', error='invalid stem-chem heating-curve')
    check(given + interval, three.replace('7,3,5', '7,3,8'), 'multipart', error='reachable scale')
    for source in ['', given + given, given.replace('0|3|5', '0|3'), given.replace('|10', '|13')]:
        check(source + interval, three, 'multipart', error='invalid stem-chem heating-curve')
    rates = interval.replace('interval', 'rates').replace('"12"', '"12|4"').replace('</div>', '$answerbox[3]</div>')
    four = '$anstypes = array("number","number","number","number")\n$answer = array(7,2,1,3)'
    check(given + rates, four, 'multipart')
    check(given + rates.replace('12|4', '12|2'), four, 'multipart', error='reachable scale')


def formula_checks(check):
    pair = '$anstypes = array("number","number")\n$answer = array(3,2)\n$abstolerance = 0.000001'
    counts = ('<div class="stem-chem" data-kind="formula-builder" data-display="inventory" '
              'data-elements="Sr|P">$answerbox[0] $answerbox[1]</div>')
    check(counts, pair, 'multipart')
    for invalid in ['Sr|Sr', 'Sr', 'Sr|PO₄', 'sr|P']:
        check(counts.replace('Sr|P', invalid), pair, 'multipart', error='invalid stem-chem formula-builder')
    check(counts, pair.replace('3,2', '201,2'), 'multipart', error='reachable scale')
    check(counts, pair.replace('3,2', '1.5,2'), 'multipart', error='reachable scale')
    binary = counts.replace('inventory"', 'binary" data-labels="Diboron trisulfide"').replace('Sr|P', 'B|S')
    check(binary, pair.replace('3,2', '2,3'), 'multipart')
    check(binary.replace('B|S', 'S|S'), pair, 'multipart', error='invalid stem-chem formula-builder')
    units = counts.replace('inventory"', 'units" data-copies="3"').replace('Sr|P', 'Sr')
    check(units, pair.replace('3,2', '1,3'), 'multipart')
    for before, after in [('units', 'compare'), ('"3"', '"1"'), ('"3"', '"100"'), ('copies', 'copy')]:
        check(units.replace(before, after), pair, 'multipart', error='invalid stem-chem formula-builder')
    trays = ('<div class="stem-chem" data-kind="ion-ratio" data-display="counts" data-ions="Zn²⁺|AsO₄³⁻">'
             '$answerbox[0] $answerbox[1]</div>')
    check(trays, pair, 'multipart')
    check(trays.replace('counts', 'hint'), pair, 'multipart', error='invalid stem-chem ion-ratio')

    symbol = '<div class="stem-chem" data-kind="ion-symbol">$answerbox[0] $answerbox[1]</div>'
    ion = '$anstypes = array("choices","number")\n$questions[0] = array("Y","Zr","Nb")\n$answer = array(0,3)'
    check(symbol, ion, 'multipart')
    for invalid in ['zr', 'Y', 'Zr²⁺']:
        check(symbol, ion.replace('Zr', invalid), 'multipart', error='invalid stem-chem ion-symbol')
    check(symbol, ion.replace('0,3', '0,-9'), 'multipart', error='reachable scale')

    sort = '<div class="stem-chem" data-kind="formula-sort" data-display="types">$answerbox</div>'
    categories = '$questions = array("Rb₂O","XeF₄")\n$answers = array("Molecules","Ions")\n$matchlist = "1,0"'
    check(sort, categories, 'matching')
    for before, after in [('Rb₂O', 'Rb2O'), ('Rb₂O', 'XeF₄'), ('"Ions"', '"Ions","Atoms"')]:
        check(sort, categories.replace(before, after), 'matching', error='invalid stem-chem formula-sort')
    reduce = sort.replace('types', 'reduce')
    check(reduce, categories, 'matching', error='invalid stem-chem formula-sort')
    check(reduce, categories.replace('Molecules', 'XeF₄').replace('Ions', 'Rb₂O'), 'matching')
    diagrams = ('<div class="stem-chem" data-kind="formula-sort" data-display="models" data-labels="F|2 F|F₂" '
                'data-models="Single|Bonded|Apart">$answerbox[0] $answerbox[1] $answerbox[2] $answerbox[3]</div>')
    model = ('$anstypes = array("matching","number","number","number")\n$questions[0] = array("2 F","F₂","F")\n'
             '$answers[0] = array("Bonded","Apart","Single")\n$matchlist[0] = "1,0,2"\n'
             '$answer[1] = 1\n$answer[2] = 2\n$answer[3] = 2')
    check(diagrams, model, 'multipart')
    for before, after in [('Single', 'Apart'), ('2 F', 'F'), ('Bonded', 'Paired')]:
        check(diagrams.replace(before, after), model, 'multipart', error='invalid stem-chem formula-sort')

    choice = '<div class="stem-chem" data-kind="name-builder" data-display="prefix" data-labels="XeF₄">$answerbox</div>'
    names = ('$questions = array("xenon difluoride","dixenon tetrafluoride","xenon tetrafluoride","dixenon difluoride")'
             '\n$answer = 2')
    check(choice, names, 'choices')
    for invalid in ['xenon difluoride', 'dixenon trifluoride', 'trixenon difluoride', 'XeF₂']:
        check(choice, names.replace('dixenon difluoride', invalid), 'choices', error='invalid stem-chem name-builder')
    for mode, terms, join in [('hydrate-name', (['zinc sulfate', 'zinc sulfide'], ['dihydrate', 'trihydrate']), ' '),
                              ('hydrate-formula', (['ZnSO₄', 'ZnS'], ['2H₂O', '3H₂O']), '·'),
                              ('acid-formula', (['H', 'H₂'], ['IO₃(aq)', 'IO₄(aq)']), '')]:
        options = ','.join(f'"{left}{join}{right}"' for left in terms[0] for right in terms[1])
        control = f'$questions = array({options})\n$answer = 0'
        check(choice.replace('prefix', mode), control, 'choices')
        check(choice.replace('prefix', mode), control.replace(terms[1][0], 'invalid', 1), 'choices',
              error='invalid stem-chem name-builder')


def atom_checks(check):
    particle = ('<div class="stem-chem" data-kind="particle-counts" data-labels="Zn-64" '
                'data-count="neutrons|electrons">$answerbox[0] $answerbox[1]</div>')
    pair = '$anstypes = array("number","number")\n$answer = array(34,30)\n$abstolerance = 0.000001'
    check(particle, pair, 'multipart')
    for invalid in ['electrons|neutrons', 'protons', 'neutrons|neutrons', 'difference']:
        check(particle.replace('neutrons|electrons', invalid), pair, 'multipart', error='invalid stem-chem particle-counts')
    difference = '<div class="stem-chem" data-kind="particle-counts" data-labels="Change" data-count="difference">$answerbox</div>'
    check(difference, '$answer = 0')
    check(difference, '$answer = 21', error='reachable scale')
    check(particle, pair.replace('34,30', '34.5,30'), 'multipart', error='reachable scale')

    symbol = ('<div class="stem-chem" data-kind="isotope-symbol" data-labels="Sc">'
              '$answerbox[0] $answerbox[1] $answerbox[2]</div>')
    isotope = '$anstypes = array("number","number","number")\n$answer = array(45,21,3)'
    check(symbol, isotope, 'multipart')
    check(symbol.replace('Sc', 'Sc³⁺'), isotope, 'multipart', error='invalid stem-chem isotope-symbol')
    check(symbol, isotope.replace('21,3', '21,-9'), 'multipart', error='reachable scale')
    match_symbol = ('<div class="stem-chem" data-kind="isotope-symbol" data-display="match-atomic" data-labels="X|Y">'
                    '$answerbox[0] $answerbox[1] $answerbox[2] $answerbox[3] $answerbox[4]</div>')
    symbols = ('$anstypes = array("number","number","number","number","matching")\n'
               '$answer = array(45,3,89,0)\n$questions[4] = array("Y","X")\n'
               '$answers[4] = array("₂₁Sc","₃₉Y")\n$matchlist[4] = "1,0"')
    check(match_symbol, symbols, 'multipart')
    for before, after in [('₂₁Sc', 'Sc'), ('₂₁Sc', '₃₉Y'), ('"Y","X"', '"X","Z"')]:
        check(match_symbol, symbols.replace(before, after), 'multipart', error='invalid stem-chem isotope-symbol')
    check(match_symbol.replace('match-atomic', 'match'), symbols, 'multipart', error='invalid stem-chem isotope-symbol')

    mean = ('<div class="stem-chem" data-kind="isotope-mass" data-labels="Low|High" '
            'data-masses="61.92|63.92" data-shares="25|75" data-precision="2">$answerbox</div>')
    check(mean, '$answer = 63.42\n$abstolerance = 0.000001')
    for before, after in [('61.92', '63.92'), ('61.92', '-4'), ('25|75', '25|70'), ('25|75', '101|-1'),
                          ('Low|High', 'Low|Low'), ('precision="2"', 'precision="6"')]:
        check(mean.replace(before, after), '$answer = 63.42', error='invalid stem-chem isotope-mass')
    check(mean, '$answer = 94', error='reachable scale')
    compare = mean.replace('data-shares="25|75"', 'data-display="compare" data-shares="40|80"').replace(
        '$answerbox', '$answerbox[0] $answerbox[1]')
    check(compare, pair.replace('34,30', '63.12,63.52'), 'multipart')
    share_axis = '<div class="stem-axis" data-min="0" data-max="100" data-step="0.01" data-precision="2">$answerbox[0]</div>'
    inverse = compare.replace('compare', 'shares').replace('data-shares="40|80"', 'data-mean="63.42"')
    inverse = inverse.replace('$answerbox[0]', share_axis)
    check(inverse, pair.replace('34,30', '25,75'), 'multipart')
    check(inverse.replace('63.42', '50'), pair, 'multipart', error='invalid stem-chem isotope-mass')
    check(inverse.replace('0.01', '0.1'), pair, 'multipart', error='matching drawing')
    check(inverse, pair.replace('34,30', '25,101'), 'multipart', error='reachable scale')

    place = ('<div class="stem-chem" data-kind="periodic-table" data-labels="In|Xe" data-display="place">'
             '$answerbox[0] $answerbox[1]</div>')
    check(place, pair.replace('34,30', '13,18'), 'multipart')
    check(place, pair.replace('34,30', '13,19'), 'multipart', error='reachable scale')
    check(place.replace('data-display', 'data-groups="13|18" data-display'), pair, 'multipart',
          error='invalid stem-chem periodic-table')
    table = '<div class="stem-chem" data-kind="periodic-table" data-labels="In|Xe" data-groups="13|18">$answerbox</div>'
    categories = '$questions = array("Xe","In")\n$answers = array("Block one","Block two")\n$matchlist = "1,0"'
    check(table, categories, 'matching')
    for before, after in [('13|18', '13|20'), ('13|18', '13'), ('In|Xe', 'In|Y'), ('In|Xe', 'Xe|Xe')]:
        check(table.replace(before, after), categories, 'matching', error='invalid stem-chem periodic-table')
    locate = ('<div class="stem-chem" data-kind="periodic-table" data-display="locate" data-groups="13|18" '
              'data-periods="4|5" data-symbols="Ga|Kr|In|Xe">$answerbox</div>')
    check(locate, categories, 'matching')
    for before, after in [('13|18', '18|13'), ('4|5', '4|8'), ('Ga|Kr', 'Ga'), ('Ga|Kr', 'Ga|Ga'), ('Ga', 'ga')]:
        check(locate.replace(before, after), categories, 'matching', error='invalid stem-chem periodic-table')


def simulation_checks(work, question_id, pool):
    """Check both successful submissions and author errors that leave a plain form."""
    pending = []

    def check(*args, **kwargs):
        pending.append(pool.submit(check_one, len(pending), *args, **kwargs))
        return pending[-1]

    def check_one(index, text, control='$answer = 2+$v', kind='number', error=None):
        copy = work.parent / f'{work.name}-check-{index}'
        shutil.copytree(work, copy)
        source = f"""ID: {question_id}
TITLE: Synthetic response
TYPE: {kind}
=== CONTROL
$v = rand(0,3)
{control}
=== QTEXT
<p>Data set $v</p>
{text}
=== BOOK
Synthetic fixture
"""
        (copy / 'q' / f'{question_id}.q').write_text(source)
        result = subprocess.run(['sh', TOOLS / 'check.sh', copy, question_id], capture_output=True, text=True)
        assert result.returncode == (1 if error else 0), source + result.stdout + result.stderr
        if error:
            assert error in result.stdout, source + result.stdout
        shutil.rmtree(copy)
        return result.stdout

    entry = '<span class="stem-entry" {}>$answerbox</span>'
    check(entry.format(''))
    check(entry.format('data-mode="count"'))
    check(entry.format('data-mode="term"'), '$answer = "median"', 'string')
    fraction = '$answer = "1/3"\n$abstolerance = 0.00005'
    check(entry.format('data-mode="probability"'), fraction, 'calculated')
    check(entry.format('data-mode="probability" data-places="2"'), fraction, 'calculated',
          'precision cannot reach')
    check(entry.format('data-mode="probability"'), error='probability range')
    check(entry.format('data-mode="correlation"'), '$answer = -1.1', error='correlation range')
    check(entry.format('data-mode="count" data-places="1"'), error='zero for counts')
    check(entry.format('data-mode="term"'), error='needs a string')
    check(entry.format('data-mode="percentages"'), error='unknown stem-entry mode')
    check(entry.format('data-places="10"'), error='0 to 9 decimal places')
    check(entry.format('').replace('$answerbox', entry.format('')), error='one text answer box')

    model = '<div class="stem-chem" data-kind="geometry" data-species="CO₂" data-centers="C">$answerbox</div>'
    check(model, '$answer = 2')
    check(model.replace('data-centers="C"', 'data-centers="C|O"'), error='invalid stem-chem geometry')
    check(model.replace('geometry', 'unknown'), error='unknown stem-chem model')
    check(model.replace('$answerbox', model), error='separate div.stem-chem')
    reaction = '<div class="stem-chem" data-kind="balance" data-equation="H₂ + O₂ → H₂O">$answerbox</div>'
    check(reaction, error='invalid stem-chem balance')
    check('<div class="stem-chem" data-kind="pressure" data-units="km">$answerbox</div>',
          error='invalid stem-chem pressure')
    check('<div class="stem-chem" data-kind="piston" data-unit="L">$answerbox</div>',
          error='invalid stem-chem piston')

    buret = '<div class="stem-chem" data-kind="buret" data-initial="1.34" data-final="20.22">$answerbox</div>'
    check(buret, '$answer = 18.88\n$abstolerance = 0.005')
    for bad in ['0.71', '50.01', '2.00|3.00']:
        check(buret.replace('20.22', bad), error='invalid stem-chem buret')
    reagent = ('<div class="stem-chem" data-kind="reagent" data-reagent="HCl" data-sample="19.0" '
               'data-max="10" data-precision="2">$answerbox</div>')
    check(reagent, '$answer = 7.34\n$abstolerance = 0.005')
    check(reagent.replace('19.0', '-2'), error='invalid stem-chem reagent')
    check(reagent, '$answer = 11', error='reachable scale')
    check(reagent, '$answer = 1.234\n$abstolerance = 0.001', error='reachable scale')
    mix = ('<div class="stem-chem" data-kind="dilution" data-mode="mix" data-unit="mL" '
           'data-mark="90 mL" data-max="100" data-precision="1">$answerbox[0] $answerbox[1]</div>')
    pair = '$anstypes = array("number","number")\n$answer = array(20,70)'
    check(mix, pair, 'multipart')
    check(mix.replace('90 mL', '90 g'), pair, 'multipart', error='invalid stem-chem dilution')
    check(mix.replace('mix', 'stock'), pair, 'multipart', error='invalid stem-chem dilution')
    cooling = ('<div class="stem-chem" data-kind="solubility" data-mode="cooling" data-temperatures="60|10" '
               'data-water="100" data-max="40">$answerbox[0] $answerbox[1] $answerbox[2]</div>')
    masses = '$anstypes = array("number","number","number")\n$answer = array(22,18,4)'
    check(cooling, masses, 'multipart')
    check(cooling.replace('60|10', '10|60'), masses, 'multipart', error='invalid stem-chem solubility')
    indicator = ('<div class="stem-chem" data-kind="indicator" data-labels="First|Next|Last" '
                 'data-observations="Clear|Blue fades|Blue stays" data-colors="clear|blue-flash|blue">'
                 '$answerbox</div>')
    moments = '$questions = array("Next","Last","First")\n$answer = 1'
    check(indicator, moments, 'choices')
    for old, new in [('Next', 'First'), ('Last', 'Unknown'), ('blue-flash', 'red'), ('Blue fades', '')]:
        check(indicator.replace(old, new), moments, 'choices', error='invalid stem-chem indicator')

    gases = ('<div class="stem-chem" data-kind="gas-volumes" data-labels="A|B|C" '
             'data-initial="40" data-conditions="1 atm|2 atm|3 atm" data-unit="L" '
             'data-max="100" data-precision="2">$answerbox[0] $answerbox[1]</div>')
    check(gases, pair, 'multipart')
    for old, new in [('A|B|C', 'A|B'), ('1 atm|2 atm|3 atm', 'A|B'), ('"40"', '"101"')]:
        check(gases.replace(old, new), pair, 'multipart', error='invalid stem-chem gas-volumes')
    check(gases.replace('"100"', '"50"'), pair, 'multipart', error='reachable scale')
    axis = '<div class="stem-axis" data-min="0" data-max="100" data-precision="2" data-step="0.01">$answerbox[0]</div>'
    check(gases.replace('$answerbox[0]', axis.replace('0.01', '0.02')), pair, 'multipart', error='matching drawing')
    amounts = ('<div class="stem-chem" data-kind="quantities" data-labels="A" data-units="mol" '
               'data-format="scientific" data-precision="3">$answerbox[0] $answerbox[1]</div>')
    sci = pair.replace('20,70', '9.999,-2') + '\n$abstolerance = 0'
    check(amounts, sci, 'multipart')
    check(amounts.replace('"3"', '"2"'), sci, 'multipart', error='reachable scale')
    check(amounts, sci.replace('-2', '-1.5'), 'multipart', error='reachable scale')
    check(amounts.replace('mol', 'mol|L'), sci, 'multipart', error='invalid stem-chem quantities')
    formula = ('<div class="stem-chem" data-kind="gas-formula" data-labels="A|B|C" data-unit="L" '
               'data-elements="H|Cl" data-volumes="3|6|1.5">$answerbox[0] $answerbox[1]</div>')
    for old, new in [('H|Cl', 'H|H'), ('3|6|1.5', '3|6|0')]:
        check(formula.replace(old, new), pair, 'multipart', error='invalid stem-chem gas-formula')
    wet = ('<div class="stem-chem" data-kind="gas-collection" data-mixture="95" data-vapor="3" data-unit="kPa">'
           '<div class="stem-axis" data-min="80" data-max="120" data-step="1" data-precision="0">$answerbox</div></div>')
    check(wet, '$answer = 92')
    check(wet.replace('"3"', '"95"'), '$answer = 92', error='invalid stem-chem gas-collection')

    states = ('<div class="stem-chem" data-kind="oxidation" data-species="MoO₄²⁻|PH₄⁺" data-elements="Mo|P">'
              '$answerbox[0] $answerbox[1]</div>')
    signed = '$anstypes = array("number","number")\n$answer = array(6,-3)'
    check(states, signed, 'multipart')
    change = states.replace('data-species', 'data-display="change" data-species')
    check(change.replace('MoO₄²⁻|PH₄⁺', 'CO₃²⁻|H₂O + CO₂').replace('Mo|P', 'O|O'), signed, 'multipart')
    for invalid in [change, states.replace('Mo|P', 'Mo|O'), states.replace('Mo|P', 'Mo'), states.replace('MoO₄²⁻|PH₄⁺', 'N₂|N₂'),
                    states.replace('data-species', 'data-display="sum" data-species')]:
        check(invalid, signed, 'multipart', error='invalid stem-chem oxidation')
    check(states, signed.replace('6,', '9,'), 'multipart', error='reachable scale')
    check(states, signed.replace('6,', '2.5,') + '\n$abstolerance = 0', 'multipart', error='reachable scale')
    moved = '<div class="stem-chem" data-kind="electrons" data-labels="Lost|Gained">$answerbox[0] $answerbox[1]</div>'
    check(moved, pair.replace('70', '12'), 'multipart')
    check(moved, pair, 'multipart', error='reachable scale')
    check(moved.replace('Lost|Gained', 'Lost|Lost'), pair, 'multipart', error='invalid stem-chem electrons')
    four = '$anstypes = array("number","number","number","number")\n$answer = array(1,-2,2,1)'
    ratio = '<div class="stem-chem" data-kind="ion-ratio" data-ions="Cs|Se" data-display="charges">{}</div>'
    boxes = ' '.join(f'$answerbox[{i}]' for i in range(4))
    ratio = ratio.format(boxes)
    counts = '$anstypes = array("number","number")\n$answer = array(2,3)'
    printed = '<div class="stem-chem" data-kind="ion-ratio" data-ions="Ga³⁺|S²⁻">$answerbox[0] $answerbox[1]</div>'
    check(ratio, four, 'multipart')
    check(ratio.replace(boxes, boxes + ' $answerbox[4]'), four.replace('"number")', '"number","number")')
          .replace('(1,-2,2,1)', '(1,-2,-1,2,1)'), 'multipart')
    check(printed, counts, 'multipart')
    check(printed.replace('Ga³⁺|S²⁻', 'Ga|S'), counts, 'multipart')
    for old, new in [('Ga³⁺', 'Ga'), ('S²⁻', 'S²⁺'), ('|S²⁻', ''), ('S²⁻', 'Ga³⁺'), ('data-ions', 'data-display="sum" data-ions'),
                     ('data-ions', 'data-display="charges" data-ions')]:
        check(printed.replace(old, new), counts, 'multipart', error='invalid stem-chem ion-ratio')
    check(ratio.replace('Cs|Se', 'Cs⁺|Se²⁻'), four, 'multipart', error='invalid stem-chem ion-ratio')
    check(printed, counts.replace('2,3', '2,13'), 'multipart', error='reachable scale')
    check(ratio, four.replace('-2', '-9'), 'multipart', error='reachable scale')
    charges = '<div class="stem-chem" data-kind="ion-charge" data-labels="Ge|Te">$answerbox[0] $answerbox[1]</div>'
    outer = charges.replace('data-labels', 'data-display="valence" data-labels').replace('$answerbox[0] $answerbox[1]', boxes)
    check(charges, signed, 'multipart')
    check(charges.replace('data-labels', 'data-display="transfer" data-labels'), signed, 'multipart')
    check(outer, four, 'multipart')
    for invalid in [charges.replace('Ge|Te', 'Ge|Ge'), charges.replace('Ge|Te', 'Ge'), outer.replace('Ge|Te', 'Ge|Te|Sb'),
                    charges.replace('data-labels', 'data-display="sum" data-labels')]:
        check(invalid, signed if invalid.count('$') == 2 else four, 'multipart', error='invalid stem-chem ion-charge')
    check(charges, signed.replace('6,', '9,'), 'multipart', error='reachable scale')
    check(outer, four.replace('2,1)', '9,1)'), 'multipart', error='reachable scale')
    bonds = ('<div class="stem-chem" data-kind="shared-pairs" data-labels="S₂" data-atoms="S–S" data-count="pairs|electrons">'
             '$answerbox[0] $answerbox[1]</div>')
    check(bonds, counts.replace('2,3', '2,4'), 'multipart')
    check(bonds.replace(' data-atoms="S–S"', ''), counts.replace('2,3', '2,4'), 'multipart')
    check(bonds.replace('S₂', 'AsH₃|H₂Te').replace('S–S', 'As|Te').replace('pairs|electrons', 'pairs'), counts, 'multipart')
    for old, new in [('S–S', 'S-S'), ('S–S', 'S–S|O–O'), ('pairs|electrons', 'electrons|pairs'), ('pairs|electrons', 'pairs')]:
        check(bonds.replace(old, new), counts, 'multipart', error='invalid stem-chem shared-pairs')
    check(bonds, counts.replace('2,3', '9,3'), 'multipart', error='reachable scale')
    gap = ('<div class="stem-chem" data-kind="bond-gap" data-display="rank" data-bonds="Ge–Te" data-values="Ge 1.8|Te 2.1">'
           '$answerbox[0] $answerbox[1]</div>')
    level = '$anstypes = array("number","number")\n$answer = array(0.3,1)'
    axis = ('<div class="stem-axis" data-min="0" data-max="4" data-step="0.1" data-precision="1">$answerbox[0]</div>')
    alone = gap.replace(' data-display="rank"', '').replace('$answerbox[0] $answerbox[1]', axis)
    single = '$anstypes = array("number")\n$answer = array(0.3)'
    check(gap, level, 'multipart')
    check(alone, single, 'multipart')
    check(alone.replace('Ge–Te"', 'Ge–Te|Te–Te"'), single, 'multipart')
    for old, new in [('Ge–Te', 'Ge-Te'), ('Ge–Te', 'Ge–Sb'), ('2.1', '4.1'), ('Te 2.1', 'Ge 2.1'), ('rank', 'order'),
                     ('Ge–Te"', 'Ge–Te|Te–Te"')]:
        check(gap.replace(old, new), level, 'multipart', error='invalid stem-chem bond-gap')
    check(gap, level.replace('0.3', '0.25') + '\n$abstolerance = 0', 'multipart', error='reachable scale')
    check(gap, level.replace(',1)', ',10)'), 'multipart', error='reachable scale')
    check(alone.replace('data-max="4"', 'data-max="5"'), single, 'multipart', error='matching drawing')
    atom_checks(check)
    matter_checks(check)
    property_checks(check)
    heat_checks(check)
    formula_checks(check)
    swap = '<div class="stem-chem" data-kind="ion-exchange" data-ions="Cs⁺|CrO₄²⁻|Ba²⁺|F⁻">$answerbox</div>'
    solids = '$questions = array("BaCrO₄","CsF","No solid")\n$answer = 0'
    check(swap, solids, 'choices')
    check(swap, '$questions = array("Cs₂CrO₄","CsF","BaCrO₄","BaF₂")\n$answers = "1,2"', 'multans')
    check(swap, '$questions = array("CsCrO₄","CsF","BaCrO₄","BaF₂")\n$answers = "1,2"', 'multans',
          error='invalid stem-chem ion-exchange')
    for old, new in [('F⁻', 'F⁺'), ('|F⁻', ''), ('Ba²⁺', 'Cs⁺'), ('Ba²⁺', 'Ba')]:
        check(swap.replace(old, new), solids, 'choices', error='invalid stem-chem ion-exchange')
    proton = '<div class="stem-chem" data-kind="proton-transfer" data-acid="HClO₂">$answerbox</div>'
    moves = ('$questions = array("HClO₂(aq) + H₂O(l) ⇌ ClO₂⁻(aq) + H₃O⁺(aq)","HClO₂(aq) + H₂O(l) → ClO₂⁻(aq) + H₃O⁺(aq)",'
             '"HClO₂(aq) + H₂O(l) ⇌ HClO₂(aq) + OH⁻(aq)","HClO₂(aq) + H₂O(l) → HClO₂(aq) + OH⁻(aq)")\n$answer = 0')
    check(proton, moves, 'choices')
    check(proton.replace('"HClO₂"', '"HCl"'), moves, 'choices', error='invalid stem-chem proton-transfer')
    check(proton, moves.replace('→ HClO₂', '⇌ HClO₂'), 'choices', error='invalid stem-chem proton-transfer')
    product = ('<div class="stem-chem" data-kind="balance" data-equation="Pb²⁺ + I⁻ → □">'
               '$answerbox[0] $answerbox[1] $answerbox[2] $answerbox[3]</div>')
    picked = ('$anstypes = array("choices","number","number","number")\n$questions[0] = array("PbI₂","PbI")\n'
              '$answer = array(0,1,2,1)')
    check(product, picked, 'multipart')
    check(product, picked.replace('"PbI"', '"nothing"'), 'multipart', error='invalid stem-chem balance')
    check(product.replace('□', 'PbI₂'), picked, 'multipart', error='invalid stem-chem balance')
    rows = '$questions = array("A","B")\n$answers = array("Yes","No")\n$matchlist = "0,1"'
    follow = '<div class="stem-chem" data-kind="trace" data-equation="H₂ + F₂ → 2HF">$answerbox</div>'
    check(follow, rows, 'matching')
    check(follow.replace('data-equation="H₂ + F₂ → 2HF"', ''), rows, 'matching', error='invalid stem-chem trace')

    tally = '<div class="stem-chem" data-kind="formula-count" data-formula="Fe(NO₃)₃" data-group="NO₃">$answerbox</div>'
    check(tally, '$answer = 3')
    check(tally.replace('data-group="NO₃"', 'data-element="O"'), '$answer = 9')
    for invalid in [tally.replace('NO₃"', 'NO"'), tally.replace('Fe(', 'Fe(('), tally.replace('₃)', '₀)'),
                    tally.replace('Fe(', 'Fe1000('), tally.replace('data-group', 'data-element="O" data-group')]:
        check(invalid, error='invalid stem-chem formula-count')
    check(tally, '$answer = 1.5' + '\n$abstolerance = 0', error='reachable scale')
    mass = ('<div class="stem-chem" data-kind="formula-mass" data-formula="O₂" data-labels="O" '
            'data-masses="16.00" data-max="100" data-precision="2">$answerbox[0] $answerbox[1]</div>')
    check(mass, pair, 'multipart')
    chains = mass.replace('data-formula="O₂" data-labels="O"', 'data-element="O" data-labels="H₂O"')
    check(chains, pair, 'multipart')
    for invalid in [mass.replace('O₂', 'H₂O'), mass.replace('O₂', '(O₂)₀'), mass.replace('O₂', 'O₂⁻'),
                    mass.replace('16.00', '0'), mass.replace('16.00', '16|12'), chains.replace('H₂O', 'H₂')]:
        check(invalid, pair, 'multipart', error='invalid stem-chem formula-mass')
    check(mass.replace('"100"', '"50"'), pair, 'multipart', error='reachable scale')
    convert = ('<div class="stem-chem" data-kind="mole-conversion" data-samples="O₂" data-labels="Molar mass|Mass" '
               'data-units="g/mol|g" data-max="50|100" data-precision="2|3">$answerbox[0] $answerbox[1]</div>')
    check(convert, pair, 'multipart')
    for old, new in [('2|3', '2'), ('g/mol|g', 'g/mol|mL'), ('50|100', '50'), ('O₂', 'O₂|Ne'),
                     ('data-samples', 'data-order="other" data-samples'), ('Molar mass|Mass', 'Mass|Mass')]:
        check(convert.replace(old, new), pair, 'multipart', error='invalid stem-chem mole-conversion')
    check(convert.replace('50|100', '10|100'), pair, 'multipart', error='reachable scale')
    check(convert, pair.replace('20,70', '20,0.0001') + '\n$abstolerance = 0', 'multipart', error='reachable scale')

    fraction = '<div class="stem-chem" data-kind="mole-ratio" data-labels="A|B">$answerbox[0] $answerbox[1]</div>'
    check(fraction, pair, 'multipart')
    check(fraction.replace('A|B', 'A|A'), pair, 'multipart', error='invalid stem-chem mole-ratio')
    check(fraction, pair.replace('20,70', '0,1'), 'multipart', error='reachable scale')
    bars = fraction.replace('mole-ratio"', 'reactant-comparison" data-max="80" data-precision="3"')
    check(bars, pair, 'multipart')
    check(bars.replace('"80"', '"65"'), pair, 'multipart', error='reachable scale')
    recovery = ('<div class="stem-chem" data-kind="yield" data-labels="Recovery">'
                '<div class="stem-axis" data-min="0" data-max="125" data-step="1" data-precision="0">$answerbox</div></div>')
    check(recovery, '$answer = 105')
    check(recovery.replace('125', '100'), error='invalid stem-chem yield')
    check(recovery.replace('Recovery', 'X' * 65), error='invalid stem-chem yield')
    roles = ('<div class="stem-chem" data-kind="reactant-roles" data-labels="A|B" '
             'data-amounts="0.4|0.6">$answerbox[0]</div>')
    match = ('$anstypes = array("matching")\n$questions[0] = array("A","B")\n'
             '$answers[0] = array("Limiting","Excess")\n$matchlist[0] = "1,0"')
    check(roles, match, 'multipart')
    check(roles.replace('A|B', 'B|C'), match, 'multipart', error='invalid stem-chem reactant-roles')
    check(roles, match.replace('Excess', 'Limiting'), 'multipart', error='invalid stem-chem reactant-roles')
    whole = '<div class="stem-axis" data-min="0" data-max="6" data-step="1" data-precision="0">$answerbox[{}]</div>'
    trays = ('<div class="stem-chem" data-kind="particle-pairs" data-labels="A|B|AB" data-counts="6|4">'
             + whole.format(0) + '$answerbox[1]' + whole.format(2) + '</div>')
    particles = ('$anstypes = array("number","choices","number")\n$questions[1] = array("B","A","Neither")\n'
                 '$answer = array(4,1,2)\n$abstolerance = 0.5')
    check(trays, particles, 'multipart')
    for invalid in [trays.replace('6|4', '4|4'), trays.replace('6|4', '6|2.5'), trays.replace('A|B|AB', 'A|C|AC')]:
        check(invalid, particles, 'multipart', error='invalid stem-chem particle-pairs')

    # A label containing the literal zero must survive filtering. Here it is
    # the entire correct selection, distinguishable from an unanswered part.
    events = '<div class="stem-events" data-view="counts">$answerbox</div>'
    options = '$questions = array("0","1","2")\n$answer = "0"'
    check(events, options, 'multans')
    check(events.replace('counts', 'die'), options, 'multans', 'invalid event')
    check(events.replace('counts"', 'counts" data-lambda-from="missing"'), options, 'multans', 'invalid event')

    axis = '<div class="stem-axis" data-precision="1" data-min="1" data-max="20" data-step="1" {}>$answerbox</div>'
    plan = 'data-critical="2" data-sigma="3" data-goal="1"'
    check(axis.format(plan))
    plain = axis.replace('data-precision="1" ', '')
    check(plain.format(''))
    check(plain.format(plan), error='add data-precision')
    check(plain.format('data-kind="normal"'), error='add data-precision')
    check(axis.format(plan + ' data-proportion="0.5"'), error='invalid planning')
    check(axis.format('data-kind="chi" data-df-from="absent"'), error='invalid curve')
    check(axis.format('data-kind="t" data-df="9" data-shade="choice"'), error='invalid curve')
    check(axis.format('data-trials="20" data-faces="6" data-above="2"'), error='invalid trial')
    check(axis.format('data-inside="5" data-total="4"'), error='invalid comparison')
    check(axis.format('data-residuals-from="missing"'), error='matching scatter plot')

    bins = '<div class="stem-bins" data-edges="0|2|4" data-frequencies="2|4"></div>'
    count = '<div class="stem-observations" data-points="2,3,3,4,5">$answerbox</div>'
    check(bins + count)
    check(bins.replace('</div>', axis.format('') + '</div>'), error='no answer fields')
    check(bins.replace('0|2|4', '0|2|5') + count, error='equal-width bins')
    check(count.replace('2,3,3,4,5', '2,3,4'), error='off the graph')

    two = '$anstypes = array("number","number")\n$answer[0] = 4+$v\n$answer[1] = 0.125'
    fields = '<div>$answerbox[0]</div><div>$answerbox[1]</div></div>'
    sampling = '<div class="stem-sampling" data-mean="5" data-sd="2" data-n="4" data-center="1" data-step="0.001">'
    check(sampling + fields, two, 'multipart')
    check(sampling.replace('0.001', '0.1') + fields, two, 'multipart', 'cannot be dragged')
    check(sampling.replace('data-n="4"', 'data-n="0"') + fields, two, 'multipart', 'invalid sampling')
    fit = ('<div class="stem-scatter" data-x="0|1|2" data-y="3|1|7" data-refit="1" '
           'data-intercept="1" data-slope="2" data-step="0.001">')
    check(fit + fields, two, 'multipart')
    check(fit.replace('3|1|7', '3|1') + fields, two, 'multipart', 'refitting needs')
    check(fit.replace('0.001', '0.1') + fields, two, 'multipart', 'cannot be dragged')
    cdf = '<div class="stem-series" data-type="steps" data-labels="a|b" data-max="1" data-step="0.01">'
    cumulative = two.replace('4+$v', '0.1+$v/10').replace('0.125', '1')
    assert 'axis ends exactly' not in check(cdf + fields, cumulative, 'multipart').result()
    check(cdf.replace('a|b', 'a|b|c') + fields, cumulative, 'multipart', 'graph needs')
    check(cdf.replace('a|b', 'a') + fields, cumulative, 'multipart', '2 to 12 labels')
    for done in pending:
        done.result()


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--engine', action='store_true', help='use ENGINE and CHECK_IMAGE as in check.sh')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        folder = Path(tmp) / 'Sample'
        invalid = subprocess.run([sys.executable, TOOLS / 'split.py', folder, 'A.1', '--work', tmp],
                                 capture_output=True, text=True)
        assert invalid.returncode == 2 and 'appendix letter' in invalid.stderr
        work, config, _ = split(folder, 10)
        assert config['book'] == 'Sample'
        manifest = folder / 'book_manifest.yaml'
        manifest.write_text('course: SCI 101\ntitle: "Chemistry: Foundations"\n')
        assert split(folder, 'A')[1]['book'] == 'Chemistry: Foundations'
        manifest.write_text('course: SCI 101\ntitle: Foundations\nreader_title: |\n  Introduction to\n  Chemistry\n')
        fixture = split(folder, 'A', appendix=True)
        assert fixture[1]['book'] == 'Introduction to Chemistry'
        # A change to the source title cannot rename an existing teacher's bank.
        run(sys.executable, TOOLS / 'split.py', folder, '10', '--work', work)
        assert json.loads((work / 'book.json').read_text()) == config
        if args.engine:
            engine(*fixture)
    print('Authoring checks passed')
