"""Check statistics planning and writer briefs with synthetic topic labels only."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from authoring.tools.brief import guides_for, interaction_guides, plan_brief, write_brief

for topic in ('probability scale', 'percentile slider', 'modernize statistics answer controls', 'stem-responses', 'stem-entry'):
    assert 'answer-controls' in interaction_guides(topic), topic
for topic in ('stem-chem', 'Lewis structures', 'ideal gas law', 'balance the chemical equation',
              'VSEPR', 'spectator ions', 'manometers', 'electron-pair geometry', 'solubility',
              'diluting a stock solution', 'buret readings', 'titration end point', 'reagent volume',
              'gas stoichiometry', 'gas-volume ratios', 'gas collected over water', 'dry gas pressure',
              'oxidation states', 'redox', 'oxidizing agent', 'electron transfer', 'precipitates', 'proton transfer',
              'ionic bonding', 'ionic formulas', 'covalent bonds', 'polar bonds', 'bond polarity', 'electronegativity',
              'shared electron pairs', 'valence electrons', 'ion charges', 'charge of each ion', 'cations',
              'classification of matter', 'phases of matter', 'classify matter', 'heterogeneous mixtures',
              'phase and composition', 'liquid density', 'mass fractions', 'particles per mL', 'sample-sort', 'matter-measure',
              'physical and chemical properties', 'physical change', 'chemical property', 'chemical changes',
              'heat, temperature, and energy', 'thermal energy', 'heat flow', 'specific heat capacity', 'heating curves', 'calorimetry',
              'thermal-contact', 'thermal-measure', 'heating-curve', 'kelvin scale',
              'law of conservation of mass', 'mass conservation', 'measured density', 'density-reading',
              'molecular formulas', 'empirical formula', 'monatomic ions', 'chemical nomenclature',
              'naming acids', 'naming hydrates', 'polyatomic ion', 'waters of hydration', 'oxyacids',
              'isotope symbols', 'isotopic abundance', 'mass number', 'atomic numbers', 'periodic table',
              'subatomic particles', 'count the neutrons', 'alkaline earth metals', 'metalloids',
              'weak acids', 'acid–base neutralization', 'single displacement reactions', 'classifying chemical reactions',
              'formula mass', 'molar masses', 'counting atoms', 'Avogadro’s number', 'grams to moles',
              'moles to grams', 'mole conversions', 'atomic mass', 'molecular mass', 'count formula units',
              'mole ratios', 'limiting reagent', 'reaction stoichiometry', 'percent yield', 'pair molecules',
              'partial pressures', 'molecular formula from gas volumes'):
    assert 'chemistry' in interaction_guides(topic), topic
for other in ('balance a budget', 'pressure to perform', 'mass of a sample', 'endpoint of a segment',
              'precipitation in April', 'classify a triangle', 'exchange rates', 'neutral colors',
              'polar coordinates', 'savings bonds', 'bond yields', 'Ionic columns', 'shared pairs of socks', 'charges on a bill',
              'phases of the moon', 'population density', 'probability density', 'sample variance', 'mass of a sphere',
              'heat maps', 'weather temperature', 'slope of a line', 'transfer of funds', 'energy prices',
              'conservation of momentum', 'physical education', 'measured distance', 'properties of triangles',
              'formula for a circle', 'empirical probability', 'binary numbers', 'naming variables',
              'periodic functions', 'periodic payments', 'sample average', 'atomic operations', 'table of contents',
              'stock price', 'dilution of shares', 'volume of a cylinder', 'scientific notation', 'bond yield'):
    assert 'chemistry' not in interaction_guides(other), other
chemistry = guides_for(['chemistry'])[0]
assert all(word in chemistry for word in ('stem-chem', 'data-centers', 'data-equation', 'data-volumes',
                                        'data-conditions', 'gas-formula', 'data-vapor', 'data-format="scientific"',
                                        'ion-ratio', 'ion-charge', 'shared-pairs', 'bond-gap', 'data-bonds',
                                        'sample-sort', 'matter-measure', 'data-pairs', 'data-pieces', 'data-readings',
                                        'data-display="evidence"', 'density-reading', 'mass-change',
                                        'thermal-contact', 'thermal-measure', 'heating-curve',
                                        'formula-builder', 'ion-symbol', 'formula-sort', 'name-builder', 'data-copies',
                                        'particle-counts', 'isotope-symbol', 'isotope-mass', 'periodic-table', 'data-shares',
                                        'ion-exchange', 'data-ions', 'proton-transfer', 'data-acid', 'data-species', 'data-kind="electrons"',
                                        'formula-count', 'formula-mass', 'data-masses', 'mole-conversion', 'data-samples',
                                        'mole-ratio', 'reactant-comparison', 'data-counts', 'reactant-roles', 'percent yield',
                                        'data-temperatures', 'data-mark', 'data-reagent', 'data-final', 'data-observations'))
assert '### App fields' not in chemistry
entries = guides_for(['answer-controls'])[0]
assert 'class="stem-entry"' in entries and 'class="stem-responses"' in entries

for topic in ('guided practice for introductory statistics', 'progressive hints for sample means',
              'stem-curve-pair', 'stem-walkthrough', 'stem-coach'):
    assert 'guided-practice' in interaction_guides(topic), topic

for topic in ('minimum sample size', 'interval width', 'sampling distributions', 'discrete events',
              'PMF', 'probability bars', 'cumulative probabilities', 'grouped data', 'quartiles', 'sample spaces',
              'coin tosses', 'percentiles', 'standard scores', 'test statistics', 'ANOVA', 'stem-series',
              'stem-events', 'expected counts', 'regression predictions',
              'z-test', 't statistic', 'chi-square statistic', 'F test', 'critical value', 'upper cutoff',
              'stem-bins', 'stem-observations', 'dot strip', 'count observations', 'select outcomes',
              'selecting outcomes', 'sampling predictions', 'predict the number of successes',
              'sample size for a proportion', 'sample size is needed', 'cumulative distribution',
              'stem-marks', 'stem-sampling', 'predict center and spread', 'simulate sample means', 'sampling simulations',
              'mark the mean and median', 'place the median and the mean', 'frequency strip',
              'predict the standard error', 'standard error of the sample mean', 'sampling variability',
              'sampling from a normal population', 'simulate 100 sample means', 'sample size calculator',
              'interactive Intro to Stats', 'Intro to Statistics interactives', 'pick all outcomes',
              'explore sample means', 'sample size do we need', 'move the mean and median',
              'predict the count', 'predict a fitted response'):
    assert 'simulations' in interaction_guides(topic), topic
for topic in ('refit a regression line', 'manual line refitting', 'data-refit', 'mark a residual',
              'residual band', 'calculate the residual'):
    assert interaction_guides(topic) == ['scatter', 'simulations'], topic
for topic in ('construct a box plot', 'build a histogram', 'draggable histogram', 'stem-graph'):
    assert interaction_guides(topic) == ['build'], topic
for topic in ('confidence intervals', 'margin of error', 'interval coverage', 'coverage simulation',
              'stem-coverage', 'choose the tail', 'long-run coverage', 'drag both interval endpoints'):
    assert 'distributions' in interaction_guides(topic), topic
for topic in ('insurance coverage', 'interval notation', 'pendulum simulation', 'sample sentences',
              'weather predictions', 'model refitting', 'marks on a page', 'standard error messages',
              'read a histogram', 'interactive Intro to Physics'):
    assert not interaction_guides(topic), topic

with TemporaryDirectory() as directory:
    work = Path(directory)
    (work / 'items').mkdir()
    (work / 'manifest.tsv').write_text('a\tx\nb\tx\nc\tx\n')
    (work / 'items/a.md').write_text('#\nunits\n')
    (work / 'items/b.md').write_text('#\ninterval coverage and a sampling\ndistribution\n')
    (work / 'items/c.md').write_text('#\nrounding\n')
    (work / 'groups.tsv').write_text('a\ta,b\n')
    (work / 'plan.tsv').write_text('a\tnumber\t-\t\nc\tnumber\ttable, simulations\t\n')
    plan = '\n'.join(plan_brief(work, 'x')[1])
    assert 'simulations.md' in plan and 'scatter,simulations' in plan
    assert 'b (mentions: distributions,simulations)' in plan
    assert 'c (mentions: -)' in plan
    guide = guides_for(['simulations'])[0]
    assert '### Rules' in guide and '### Question code' in guide
    for control in ('stem-axis', 'stem-bins', 'stem-observations', 'stem-series', 'stem-events',
                    'stem-marks', 'stem-sampling', 'data-refit'):
        assert control in guide, control
    for ids in (['a'], ['c'], ['a', 'c']):
        writer = '\n'.join(write_brief(work, 'test', ids)[1])
        assert writer.count(guide) == 1 and '### App fields' not in writer
        assert ('class="stem-coverage"' in writer) == ('a' in ids)
        assert ('class="stem-interval"' in writer) == ('a' in ids)
    (work / 'items/c.md').write_text('#\nbuild a histogram\n')
    (work / 'plan.tsv').write_text('c\tnumber\t-\t\n')
    assert 'c (mentions: histogram,build)' in '\n'.join(plan_brief(work, 'x')[1])
    writer = '\n'.join(write_brief(work, 'test', ['c'])[1])
    assert 'class="stem-graph"' in writer and guide not in writer
    (work / 'plan.tsv').write_text('c\tnumber\tguided-practice\t\n')
    writer = '\n'.join(write_brief(work, 'test', ['c'])[1])
    assert '$hints[2]' in writer and 'class="stem-curve-pair"' in writer
print('Statistics planning and writer guide routing passed')
