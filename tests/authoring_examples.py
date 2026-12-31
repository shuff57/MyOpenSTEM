"""Check the public authoring examples. Optionally grade them or open local browser previews."""
import argparse
import re
import subprocess
from html import escape
from math import isclose, sqrt
from pathlib import Path
from statistics import NormalDist
from tempfile import TemporaryDirectory
from xml.etree import ElementTree

ROOT = Path(__file__).resolve().parents[1]
MANUAL = ROOT / 'docs' / 'intro-statistics.html'
GUIDES = ROOT / 'authoring' / 'guides'
FORMATS = {'number': 'Number', 'multans': 'Select all that apply', 'multipart': 'Multipart'}

# Only fill in the context the writer supplies. Keep the named guide blocks intact.
SETUP = {
    'response-tools': '', 'balance': '', 'geometry': '', 'piston': '',
    'ion-exchange': '', 'proton-transfer': '', 'chosen-product': '', 'oxidation': '', 'electrons': '', 'reaction-match': '',
    'ion-ratio': '', 'ion-charge': '', 'shared-pairs': '', 'bond-gap': '',
    'sample-sort': '', 'paired-label': '', 'matter-measure': '',
    'evidence-sort': '', 'mass-change': '', 'density-reading': '',
    'thermal-compare': '', 'thermal-flow': '', 'thermal-measure': '',
    'heating-plot': '', 'heating-interval': '', 'heating-rates': '',
    'formula-builder': '', 'ion-symbol': '', 'formula-sort': '', 'name-builder': '',
    'particle-counts': '', 'isotope-symbol': '', 'isotope-mass': '', 'periodic-table': '',
    'formula-count': '', 'formula-mass': '', 'element-mass': '', 'mole-conversion': '',
    'mole-ratio': '', 'reactant-comparison': '', 'reactant-roles': '', 'particle-pairs': '', 'yield': '',
    'gas-volumes': '', 'amounts': '', 'scientific': '', 'gas-formula': '', 'gas-collection': '',
    'solubility': '', 'dilution': '', 'reagent': '', 'buret': '', 'indicator': '',
    'statistic': '$tailIndex = 1\n$mean = 103\n$mu0 = 100\n$n = 25\n$sigma = 10',
    'df': '$anstypes = array("number","number")\n$answer = array(15,1.753)\n$abstolerance = array(0.5,0.0005)',
    'planning': '$anstypes = array("number")\n$level = 95\n$sigma = 10\n$goal = 2',
    'cdf': '$anstypes = array("number","number","number")\n$answer = array(0.1,0.65,1)\n$abstolerance = 0.005',
    'counts': '$anstypes = array("multans")\n$k = 2\n$countIndexes = "2,3,4"',
    'trials': '$anstypes = array("number")\n$answer[0] = 30*2/6\n$abstolerance[0] = 0.5',
    'sampling': '$anstypes = array("number")\n$mu = 50\n$sigma = 10\n$n = 30',
    'grouped': '$anstypes = array("number")\n$first = 6\n$second = 4\n$third = 10',
    'markers': ('loadlibrary("stats")\n$anstypes = array("number","number")\n$lengths = array(2,3,3,8)\n'
                '$data = arraytolist($lengths,true)\n$answer = array(mean($lengths),median($lengths))\n$abstolerance = 0.05'),
    'width': ('$anstypes = array("number")\n$old = 4\n$new = 3\n'
              '$answer[0] = 100*($old-$new)/$old\n$abstolerance[0] = 0.05'),
    'residual': '$anstypes = array("number")\n$fit = 19\n$actual = 16\n$answer[0] = $actual-$fit\n$abstolerance[0] = 0.05',
    'interval': '$anstypes = array("number","number")\n$answer = array(1.6,4.32)\n$abstolerance = 0.005',
    'estimate': ('$anstypes = array("number","number")\n$lo = 6.5\n$hi = 12.9\n'
                 '$answer[0] = ($lo+$hi)/2\n$answer[1] = ($hi-$lo)/2\n$abstolerance = 0.005'),
    'distance': '$anstypes = array("number")\n$answer[0] = 1.96\n$abstolerance[0] = 0.0005',
    'link': ('$anstypes = array("number","number","choices")\n$event = "below the lower limit"\n'
             '$answer = array(-1.2,2.5,0)\n$abstolerance = 0.05'),
    'coverage': '$anstypes = array("number")\n$trials = 100\n$level = 95',
}


def teacher_examples():
    text = MANUAL.read_text(encoding='utf-8')
    main = ElementTree.fromstring(text[text.index('<main>'):text.index('</main>') + len('</main>')])
    targets = {element.get('id') for element in main.iter() if element.get('id')}
    links = {a.get('href')[1:] for a in main.findall('.//a[@href]') if a.get('href').startswith('#')}
    assert links <= targets, links - targets
    for path, href in [('help.html', 'docs/intro-statistics.html'), ('docs/docs.php', 'intro-statistics.html')]:
        assert f'href="{href}"' in (ROOT / path).read_text(encoding='utf-8'), path

    sections = main.findall('section[@data-qtype]')
    names = [section.get('id') for section in sections]
    assert sorted(names) == [
        'cdf', 'coins', 'coverage', 'distance', 'estimate', 'events', 'expected', 'grouped', 'histogram',
        'interval', 'markers', 'observations', 'percentile', 'quartiles', 'refit', 'residual', 'response-tools',
        'sample-size', 'sampling', 'standard-score', 'statistic', 'trials', 'width',
    ]
    assert set(names) <= links, set(names) - links
    for section in sections:
        assert section.findtext('p/strong') == FORMATS[section.get('data-qtype')], section.get('id')
        fields = section.findall('pre/code')
        assert [block.get('class') for block in fields] == ['qtext', 'control'], section.get('id')
        yield 'teacher-' + section.get('id'), section.get('data-qtype'), fields[1].text, fields[0].text


def writer_examples():
    blocks = {'control': {}, 'qtext': {}}
    for filename in ('simulations.md', 'distributions.md', 'answer-controls.md', 'chemistry.md'):
        guide = (GUIDES / filename).read_text(encoding='utf-8')
        for field, name, code in re.findall(r'^```(control|qtext) ([a-z-]+)\n(.*?)\n```$', guide, re.M | re.S):
            assert name not in blocks[field], (filename, name, field)
            blocks[field][name] = code
    assert blocks['qtext'].keys() == SETUP.keys()
    assert blocks['control'].keys() == {'statistic', 'planning', 'counts', 'sampling', 'grouped', 'link', 'coverage', 'response-tools',
                                         'balance', 'geometry', 'piston', 'solubility', 'dilution',
                                         'reagent', 'buret', 'indicator', 'gas-volumes', 'amounts',
                                         'ion-exchange', 'proton-transfer', 'chosen-product', 'oxidation', 'electrons', 'reaction-match',
                                         'ion-ratio', 'ion-charge', 'shared-pairs', 'bond-gap',
                                         'sample-sort', 'paired-label', 'matter-measure',
                                         'evidence-sort', 'mass-change', 'density-reading',
                                         'thermal-compare', 'thermal-flow', 'thermal-measure',
                                         'heating-plot', 'heating-interval', 'heating-rates',
                                         'formula-builder', 'ion-symbol', 'formula-sort', 'name-builder',
                                         'particle-counts', 'isotope-symbol', 'isotope-mass', 'periodic-table',
                                         'formula-count', 'formula-mass', 'element-mass', 'mole-conversion',
                                         'scientific', 'gas-formula', 'gas-collection', 'mole-ratio',
                                         'reactant-comparison', 'reactant-roles', 'particle-pairs', 'yield'}
    for name, setup in SETUP.items():
        control = setup + '\n' + blocks['control'].get(name, '')
        yield 'writer-' + name, 'multipart', control, blocks['qtext'][name]


def guided_example():
    """The manual uses the first version of the writer's four-version example."""
    guide = (GUIDES / 'guided-practice.md').read_text(encoding='utf-8')
    body = guide.split('```text\n', 1)[1].split('\n```', 1)[0]
    text = MANUAL.read_text(encoding='utf-8')
    section = text.split('<section id="guided-practice">', 1)[1].split('</section>', 1)[0]
    fields = {block.get('class'): block.text for block in ElementTree.fromstring(
        '<section>' + section + '</section>').findall('pre/code')}
    assert set(fields) == {'control', 'qtext', 'solution'}
    control = body.split('=== CONTROL\n')[1].split('\n=== QTEXT')[0]
    assert fields['control'] == '$n = 9\n' + control.split('\n', 3)[3]
    assert fields['qtext'] == body.split('=== QTEXT\n')[1].split('\n=== SOLUTION')[0]
    assert fields['solution'] == body.split('=== SOLUTION\n')[1].split('\n=== RESOURCES')[0]
    return body


def check_markup(name, qtype, control, prompt):
    # Parse these well-formed fragments without interpreting AsciiMath inequalities as tags.
    markup = re.sub(r'`[^`\n]*`', lambda match: escape(match[0]), prompt)
    root = ElementTree.fromstring('<root>' + markup + '</root>')
    assert qtype in FORMATS and control.strip(), name
    assert not re.search(r'\$answers?\b', prompt), name
    parts = re.search(r'^\$anstypes\s*=\s*array\((.+)\)$', control, re.M)
    assert bool(parts) == (qtype == 'multipart'), name
    count = len(parts[1].split(',')) if parts else 1
    expected = [f'$answerbox[{i}]' for i in range(count)] if parts else ['$answerbox']
    assert re.findall(r'\$answerbox(?:\[\d+\])?', prompt) == expected, name
    # Missing attributes can turn a graph back into plain fields while scoring still works.
    selectors = {
        'balance': "div[@class='stem-chem'][@data-kind='balance'][@data-equation]",
        'geometry': "div[@class='stem-chem'][@data-kind='geometry'][@data-model='build']",
        'solubility': "div[@class='stem-chem'][@data-kind='solubility'][@data-temperatures]",
        'dilution': "div[@class='stem-chem'][@data-kind='dilution'][@data-mark]",
        'reagent': "div[@class='stem-chem'][@data-kind='reagent'][@data-reagent]",
        'buret': "div[@class='stem-chem'][@data-kind='buret'][@data-initial]",
        'indicator': "div[@class='stem-chem'][@data-kind='indicator'][@data-observations]",
        'piston': "div[@class='stem-chem'][@data-kind='piston']/div[@class='stem-axis'][@data-step]",
        'ion-exchange': "div[@class='stem-chem'][@data-kind='ion-exchange'][@data-ions]",
        'proton-transfer': "div[@class='stem-chem'][@data-kind='proton-transfer'][@data-acid]",
        'chosen-product': "div[@class='stem-chem'][@data-kind='balance'][@data-equation]",
        'oxidation': "div[@class='stem-chem'][@data-kind='oxidation'][@data-species][@data-elements][@data-display]",
        'electrons': "div[@class='stem-chem'][@data-kind='electrons'][@data-labels]",
        'reaction-match': "div[@class='stem-chem'][@data-kind='trace'][@data-equation]",
        'ion-ratio': "div[@class='stem-chem'][@data-kind='ion-ratio'][@data-ions][@data-display]",
        'ion-charge': "div[@class='stem-chem'][@data-kind='ion-charge'][@data-labels][@data-display]",
        'shared-pairs': "div[@class='stem-chem'][@data-kind='shared-pairs'][@data-labels][@data-atoms][@data-count]",
        'bond-gap': "div[@class='stem-chem'][@data-kind='bond-gap'][@data-bonds][@data-values][@data-display]",
        'sample-sort': "div[@class='stem-chem'][@data-kind='sample-sort'][@data-display='sort'][@data-observations]",
        'paired-label': "div[@class='stem-chem'][@data-kind='sample-sort'][@data-display='paired'][@data-pieces]",
        'matter-measure': "div[@class='stem-chem'][@data-kind='matter-measure'][@data-display='syringe'][@data-readings]",
        'evidence-sort': "div[@class='stem-chem'][@data-kind='sample-sort'][@data-display='evidence'][@data-observations]",
        'mass-change': "div[@class='stem-chem'][@data-kind='matter-measure'][@data-display='mass-change']",
        'thermal-compare': "div[@class='stem-chem'][@data-kind='thermal-contact'][@data-display='compare']",
        'thermal-flow': "div[@class='stem-chem'][@data-kind='thermal-contact'][@data-display='flow']",
        'thermal-measure': "div[@class='stem-chem'][@data-kind='thermal-measure'][@data-units][@data-min]",
        'heating-plot': "div[@class='stem-chem'][@data-kind='heating-curve'][@data-display='plot']",
        'heating-interval': "div[@class='stem-chem'][@data-kind='heating-curve'][@data-display='interval']",
        'heating-rates': "div[@class='stem-chem'][@data-kind='heating-curve'][@data-display='rates']",
        'density-reading': "div[@class='stem-chem'][@data-kind='density-reading'][@data-readings]",
        'formula-builder': "div[@class='stem-chem'][@data-kind='formula-builder'][@data-elements][@data-copies]",
        'ion-symbol': "div[@class='stem-chem'][@data-kind='ion-symbol']",
        'formula-sort': "div[@class='stem-chem'][@data-kind='formula-sort'][@data-display='types']",
        'name-builder': "div[@class='stem-chem'][@data-kind='name-builder'][@data-display='prefix'][@data-labels]",
        'particle-counts': "div[@class='stem-chem'][@data-kind='particle-counts'][@data-labels][@data-count]",
        'isotope-symbol': "div[@class='stem-chem'][@data-kind='isotope-symbol'][@data-labels]",
        'isotope-mass': "div[@class='stem-chem'][@data-kind='isotope-mass'][@data-masses][@data-shares][@data-precision]",
        'periodic-table': "div[@class='stem-chem'][@data-kind='periodic-table'][@data-labels][@data-display]",
        'formula-count': "div[@class='stem-chem'][@data-kind='formula-count'][@data-formula][@data-group]",
        'formula-mass': "div[@class='stem-chem'][@data-kind='formula-mass'][@data-formula][@data-masses]",
        'element-mass': "div[@class='stem-chem'][@data-kind='formula-mass'][@data-element][@data-labels]",
        'mole-conversion': "div[@class='stem-chem'][@data-kind='mole-conversion'][@data-samples][@data-units]",
        'mole-ratio': "div[@class='stem-chem'][@data-kind='mole-ratio'][@data-labels]",
        'reactant-comparison': "div[@class='stem-chem'][@data-kind='reactant-comparison'][@data-max][@data-precision]",
        'reactant-roles': "div[@class='stem-chem'][@data-kind='reactant-roles'][@data-labels][@data-amounts]",
        'particle-pairs': "div[@class='stem-chem'][@data-kind='particle-pairs'][@data-labels][@data-counts]",
        'yield': "div[@class='stem-chem'][@data-kind='yield'][@data-labels]",
        'gas-volumes': "div[@class='stem-chem'][@data-kind='gas-volumes'][@data-initial][@data-conditions]",
        'amounts': "div[@class='stem-chem'][@data-kind='quantities'][@data-max][@data-units]",
        'scientific': "div[@class='stem-chem'][@data-kind='quantities'][@data-format='scientific'][@data-precision='3|2']",
        'gas-formula': "div[@class='stem-chem'][@data-kind='gas-formula'][@data-volumes][@data-elements]",
        'gas-collection': "div[@class='stem-chem'][@data-kind='gas-collection'][@data-mixture][@data-vapor]",
        'response-tools': "div[@class='stem-responses']/p/span[@class='stem-entry'][@data-mode='probability']",
        'interval': "div[@class='stem-interval'][@data-step]",
        'estimate': "div[@class='stem-interval'][@data-mode='estimate']",
        'width': "div[@class='stem-axis'][@data-widths]",
        'coverage': "div[@class='stem-coverage'][@data-level]",
        'sample-size': "div[@class='stem-axis'][@data-goal][@data-sigma]",
        'planning': "div[@class='stem-axis'][@data-goal][@data-sigma]",
        'statistic': "div[@class='stem-axis'][@data-shade='choice']",
        'df': "div[@class='stem-axis'][@data-df-from='df']",
        'events': "div[@class='stem-series'][@data-type='bars']",
        'expected': "div[@class='stem-series'][@data-type='bars'][@data-observed]",
        'coins': "div[@class='stem-events'][@data-view='coins']",
        'observations': "div[@class='stem-observations'][@data-points]",
        'grouped': "div[@class='stem-bins'][@data-edges][@data-frequencies]",
        'refit': "div[@class='stem-scatter'][@data-refit='1'][@data-intercept][@data-slope]",
        'percentile': "div[@class='stem-axis'][@data-kind='normal'][@data-shade='left'][@data-mean][@data-sd]",
        'standard-score': "div[@class='stem-axis'][@data-kind='normal'][@data-marker='0']",
        'residual': "div[@class='stem-axis'][@data-orientation='vertical'][@data-marker='0']",
        'markers': "div[@class='stem-marks'][@data-labels][@data-points]",
        'quartiles': "div[@class='stem-graph'][@data-type='box']",
        'counts': "div[@class='stem-events'][@data-view='counts']",
        'trials': "div[@class='stem-axis'][@data-trials][@data-above]",
        'sampling': "div[@class='stem-sampling'][@data-mean][@data-sd][@data-n][@data-step]",
        'cdf': "div[@class='stem-series'][@data-type='steps']",
        'histogram': "div[@class='stem-graph'][@data-edges]",
        'distance': "div[@class='stem-axis'][@data-mode='distance']",
        'link': "div[@class='stem-density'][@data-bounds]",
    }
    slug = name.split('-', 1)[1]
    assert root.find(selectors[slug]) is not None, name
    if slug == 'events':
        assert root.find(selectors['counts']) is not None, name
    if slug == 'grouped':
        assert len(root.find(selectors[slug])) == 0, name
        assert root.find("div[@class='stem-axis'][@data-precision]") is not None, name
    if slug == 'statistic':
        assert len(root.findall("div[@class='stem-tail']")) == 1, name


def check_teacher_results(keys):
    # Compare the worked examples with independently calculated results.
    # Option letters can shuffle, so the engine checks choice labels separately.
    expected = {
        'response-tools': [40 - 18 - 14, 14 / 40, 100 * 18 / 40],
        'interval': [31.25, 33.55], 'estimate': [10.5, 2.2], 'width': [25], 'coverage': [20],
        'sampling': [6 / sqrt(20)], 'sample-size': [97], 'statistic': [1.5],
        'percentile': [NormalDist(50, 6).inv_cdf(.90)], 'standard-score': [-1.5],
        'distance': [NormalDist().inv_cdf(.975)],
        'cdf': [.2, .7, 1], 'events': [.36, .48, .16], 'expected': [40, 24, 16],
        'coins': [], 'trials': [10], 'observations': [6], 'grouped': [6],
        'histogram': [2, 4, 5, 2], 'markers': [4, 3], 'quartiles': [2, 5, 8, 11, 16],
        'residual': [-3], 'refit': [4.5, 1.4],
    }
    actual = {}
    for line in keys.splitlines():
        name, version, _, kind, value = line.split('|', 4)
        if name.startswith('teacher-') and version == '0':
            answers = actual.setdefault(name.removeprefix('teacher-'), [])
            if kind == 'number':
                answers.append(float(value))
    assert actual.keys() == expected.keys(), actual.keys() ^ expected.keys()
    for name, correct in expected.items():
        got = actual[name]
        assert len(got) == len(correct) and all(
            isclose(a, b, abs_tol=1e-6) for a, b in zip(got, correct)
        ), (name, got, correct)


def grade(examples):
    with TemporaryDirectory() as tmp:
        work = Path(tmp)
        (work / 'q').mkdir()
        (work / 'review').mkdir()
        (work / 'manifest.tsv').write_text(''.join(f'{name}\tdemo\t{name}\n' for name, *_ in examples)
                                           + 'guided\tdemo\tGuided practice\n')
        (work / 'q/guided.q').write_text('ID: guided\nTITLE: Guided practice\nTYPE: number\n' + guided_example())
        for name, qtype, control, prompt in examples:
            # The file checker requires a version line even for a fixed example in the editor.
            (work / 'q' / f'{name}.q').write_text(
                f'ID: {name}\nTITLE: {name}\nTYPE: {qtype}\nFIXED: Synthetic example\n'
                f'=== CONTROL\n$v = rand(0,0)\n{control}\n=== QTEXT\n{prompt}\n=== BOOK\nSynthetic\n',
                encoding='utf-8')
        subprocess.run(['sh', ROOT / 'authoring/tools/check.sh', work, '--blind'], check=True)
        keys = (work / 'review/keys.txt').read_text(encoding='utf-8')
        check_teacher_results(keys)
        for name, expected in [('balance', [2, 1, 2]), ('geometry', [3, 1, 4]), ('piston', [3]),
                               ('gas-volumes', [5.60, 5.60 / 2]), ('gas-formula', [1, 3]),
                               ('amounts', [0.175, 0.175 / 2]), ('scientific', [2.4, -2, 6, -1]),
                               ('oxidation', [0, 1, 0, -1]), ('electrons', [2, 2]),
                               ('ion-ratio', [2, -3, 3, 2]), ('ion-charge', [2, 2, 6, -2]),
                               ('shared-pairs', [3, 6, 1, 2]), ('bond-gap', [2, 3, 1.1, 2, .5, 1]),
                               ('thermal-measure', [-10, -180]), ('heating-plot', [-6, 3, 3, 7]),
                               ('heating-interval', [26, 4, 12]), ('heating-rates', [25, 6, 5, 4]),
                               ('mass-change', [-0.43]), ('matter-measure', [2.25]), ('formula-builder', [2, 1, 8, 6, 3, 24]),
                               ('particle-counts', [34, 30, 36, 30]), ('isotope-symbol', [45, 21, 3]),
                               ('isotope-mass', [63.42]), ('periodic-table', [13, 15, 18]),
                               ('formula-count', [3, 9]), ('element-mass', [3, 36.03, 2, 24.02]),
                               ('formula-mass', [1, 40.08, 2, 32, 2, 2.016, 74.10]),
                               ('mole-conversion', [32, 16, 20.18, 0.250]),
                               ('gas-collection', [97.4]), ('mole-ratio', [2, 1, 1.5]),
                               ('reactant-comparison', [0.375, 0.420]), ('yield', [94.5, 103]),
                               ('solubility', [24, 10, 14]), ('dilution', [50, 200]),
                               ('reagent', [15]), ('buret', [12.54, 12.52])]:
            assert [float(row.split('|')[-1]) for row in keys.splitlines()
                    if row.startswith('writer-' + name + '|')] == expected
        assert [row.split('|')[-2:] for row in keys.splitlines()
                if row.startswith('writer-density-reading|')] == [['string', '4.20']]
        assert [float(line.split('|')[-1]) for line in keys.splitlines()
                if line.startswith('guided|')] == [4, 3, 2, 1]


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--engine', action='store_true', help='use ENGINE and CHECK_IMAGE as in check.sh')
    parser.add_argument('--browser', action='store_true', help='open PHP-rendered examples with Playwright')
    args = parser.parse_args()
    examples = [*teacher_examples(), *writer_examples()]
    guided_example()
    for example in examples:
        check_markup(*example)
    print(f'Checked {len(examples)} authoring guide examples', flush=True)
    if args.engine:
        grade(examples)
    if args.browser:
        from authoring_examples_browser import check_browser
        check_browser(ROOT, examples)
