<?php
// Exercise real draft prompt assembly offline, without a provider, budget or database.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/stemstudioauthor.php';

function stemStudioUseModelBudget(string $use, int $limit): void {}
function stemStudioModel(string $instruction, array $content, ?array $attachment = null): array {
    return ['questions' => [[]], 'instruction' => $instruction];
}
function checkGuide(bool $ok, string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}

$app = stemStudioGuideSections(stemStudioGuide('simulations'), ['App fields']);
checkGuide($app !== '' && !preg_match('/\$answerbox|<div|data-|loadlibrary/', $app), 'Need plain-text Studio advice');
$editor = file_get_contents(__DIR__ . '/../course/moddataset.php');
checkGuide(is_file(__DIR__ . '/../docs/intro-statistics.html')
    && str_contains($editor, 'href="<?= $imasroot ?>/docs/intro-statistics.html"')
    && str_contains($editor, 'Interactive statistics examples')
    && str_contains($app, 'Interactive statistics examples'), 'Studio must point to the guide in the question editor');
$plain = stemStudioGenerateDraft('', 1)['instruction'];
checkGuide(!str_contains($plain, $app), 'Unrelated drafts received statistics rules');
foreach (['insurance coverage', 'interval notation', 'projectile simulation', 'sample sentences', 'weather predictions',
    'interactive Intro to Physics', 'read a histogram', 'standard error messages'] as $other) {
    checkGuide(stemStudioGenerateDraft($other, 1)['instruction'] === $plain, "Unexpected match for $other");
}
foreach (['confidence intervals', 'interval coverage', "sampling\ndistributions", 'PMF', 'ANOVA', 'stem-events',
    'stem-bins', 'stem-observations', 'stem-sampling', 'select outcomes', 'cumulative distributions',
    'sampling simulation', 'sampling predictions', 'predict center and spread', 'refit a regression line', 'residual bands',
    'guided practice in Intro to Stats', 'progressive hints for sample means', 'stem-curve-pair',
    'stem-entry', 'stem-responses', 'percentile slider', 'refresh stats answer controls',
    'interactive Intro to Stats', 'simulate 100 sample means', 'sample size calculator', 'move the mean and median',
    'build a histogram', 'interactive probability tree', 'interactive scatter plot', 'long-run coverage'] as $topic) {
    $draft = stemStudioGenerateDraft($topic, 1);
    checkGuide($draft['instruction'] === $plain . "\n\nStatistics rules:\n" . $app, "Wrong guide sections for $topic");
}

$chemistry = stemStudioGuideSections(stemStudioGuide('chemistry'), ['App fields']);
checkGuide($chemistry !== '' && !str_contains($chemistry, '$answerbox'), 'Expected plain chemistry drafting rules');
foreach (['solubility', 'reagent', 'buret', 'indicator', 'stock', 'gas stoichiometry',
          'oxidation state', 'electronegativity difference', 'shared pairs', 'spectator ions', 'equilibrium arrow', 'electron counts',
          'phase and composition', 'phase count', 'mass fraction', 'unrounded values',
          'heat transfer', 'signed heat', 'heating curve', 'elapsed minutes',
          'physical and chemical properties', 'conservation of mass', 'preserve final zeros', 'signed mass change',
          'empirical formula', 'whole ions', 'monatomic ion', 'waters of hydration', 'aqueous state',
          'isotope notation', 'mass number', 'atomic number', 'isotope abundance', 'periodic table',
          'molar mass', 'atom count', 'mass contribution', 'amount in mol', 'Avogadro constant',
          'significant figures', 'water vapor', 'atom counts per molecule', 'mole ratio', 'limiting reactant', 'percent yield'] as $term) {
    checkGuide(str_contains($chemistry, $term), "Missing chemistry guidance for $term");
}
foreach (['Lewis structures', 'VSEPR', 'ideal gas law', 'net ionic equation', 'manometer', 'bonded lone pairs',
          'solubility', 'stock solution', 'burette', 'indicator endpoint', 'reagent volume',
          'gas stoichiometry', 'gas collected over water', 'dry gas pressure', 'gas volume ratios',
          'oxidation numbers', 'ionic formulas', 'polar bonds', 'redox', 'precipitate', 'proton donor', 'classify reactions',
          'states of matter', 'classifying matter', 'homogeneous mixture', 'gas density', 'mass fractions',
          'Heat, Temperature, and Energy', 'thermal equilibrium', 'heating curves', 'specific heat', 'calorimetry', 'heat capacity',
          'physical changes', 'chemical properties', 'conservation of mass', 'measured densities',
          'chemical formulas', 'naming ionic compounds', 'empirical formulas', 'acid naming', 'monatomic ion',
          'periodic groups', 'isotope notation', 'isotopic abundances', 'number of protons', 'atomic number',
          'molar masses', 'count atoms', 'Avogadro’s constant', 'moles to grams', 'formula mass',
          'limiting reactants', 'reaction stoichiometry', 'mole ratio', 'theoretical yield'] as $topic) {
    $draft = stemStudioGenerateDraft($topic, 1);
    checkGuide($draft['instruction'] === $plain . "\n\nChemistry rules:\n" . $chemistry, "Wrong guide for $topic");
}
$source = ['mode' => 'book-reference', 'sections' => [['text' => 'source-marker spectator ions']]];
$draft = stemStudioGenerateDraft('Practice', 1, source: $source);
checkGuide(str_contains($draft['instruction'], $chemistry) && !str_contains($draft['instruction'], 'source-marker'),
    'Only trusted chemistry rules belong in the instructions');

$composer = ['history' => [], 'setup' => ['type' => 'number', 'figure' => 'box']];
$draft = stemStudioGenerateDraft('sample size planning and quartiles', 1, composer: $composer);
checkGuide(substr_count($draft['instruction'], $app) === 1 && str_contains($draft['instruction'], 'Box chart rules:')
    && str_contains($draft['instruction'], 'Number rules:'), 'Composer must keep chart and type rules');
$revision = ['questions' => [['parts' => [['prompt' => 'Cumulative probability']]]]];
checkGuide(str_contains(stemStudioGenerateDraft('Revise', 1, $revision)['instruction'], $app), 'Lost multipart topic');
foreach ([
    ['mode' => 'chapter', 'sections' => [['title' => 'sampling distributions']]],
    ['mode' => 'book-reference', 'sections' => [['text' => 'quartiles']]],
    ['mode' => 'pdf-reference', 'pages' => [['text' => 'expected counts']]],
] as $source) {
    $draft = stemStudioGenerateDraft('Practice', 1, source: $source + ['title' => 'source-marker']);
    checkGuide(str_contains($draft['instruction'], $app) && !str_contains($draft['instruction'], 'source-marker'),
        'Source topics must select trusted rules without copying source content');
}
$worksheet = stemStudioGenerateDraft('sampling distributions', 1, source: ['mode' => 'worksheet']);
checkGuide(!str_contains($worksheet['instruction'], $app), 'Worksheet conversion must stay literal');
echo "Studio statistics guide routing passed\n";
