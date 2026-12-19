<?php
// Run from a configured MyOpenSTEM install: php tests/stemstudio_tablegrid.php
// A response table stays one visual question with a graded box in each cell.
if (PHP_SAPI !== 'cli') exit;
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';
$myrights = 40;
$_SESSION['graphdisp'] = 1;
$_SESSION['mathdisp'] = 9;
$_SESSION['userprefs'] = ['graphdisp' => 1, 'drawentry' => 1];

set_exception_handler(function($e){fwrite(STDERR,get_class($e).": ".$e->getMessage()." @".$e->getFile().":".$e->getLine()."\n");exit(1);});
function gridAssert(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('Table grid check failed: ' . $label);
}
function gridScore(array $question, array $inputs): array {
    // Each test question is separate; never reuse another question's choice map.
    unset($_SESSION['choicemap']);
    $_POST = [];
    foreach ($inputs as $i => $v) $_POST['qn' . (1000 + $i)] = $v;
    $raw = stemStudioStandalone($GLOBALS['DBH'], $question, 7, true)->scoreQuestion(0)['raw'];
    $_POST = [];
    return array_map('floatval', $raw);
}

$kind = fn($a) => ['answer' => $a, 'options' => ['metallic ion', 'non-metallic ion']];
$item = ['type' => 'table', 'points' => 6, 'prompt' => 'Names and charges of monatomic ions.', 'table' => ['rows' => [
    ['Name of ion', 'Metallic ion or non-metallic ion', 'Formula'],
    ['magnesium ion', $kind('metallic ion'), ['answer' => 'Mg2+']],
    ['iodide', $kind('non-metallic ion'), ['answer' => 'I-']],
    [['answer' => 'bromide'], $kind('non-metallic ion'), 'Br⁻'],
]]];
$q = stemStudioCompileQuestion($item, true);
gridAssert($q['type'] === 'multipart' && $q['points'] === 6, 'compiles to one multipart question');
$render = stemStudioRender($DBH, $q, 7, true);
gridAssert(empty($render['errors']), 'renders without errors');
gridAssert(substr_count($render['html'], '<table') === 1 && preg_match_all('/(?:name|id)="qn10\d\d"/', $render['html']) === 6,
    'one table with six answer boxes');
gridAssert(str_contains($render['html'], 'magnesium ion') && str_contains($render['html'], 'Br⁻'), 'given cells stay visible');
gridAssert(stemStudioCheckScoring($DBH, $item, $q) === 6, 'key scores full and blanks score zero for every cell');

// Parts in reading order: 0 Mg kind, 1 Mg formula, 2 I kind, 3 I formula, 4 bromide name, 5 Br kind.
$correct = [0 => '0', 1 => 'Mg2+', 2 => '1', 3 => 'I-', 4 => 'bromide', 5 => '1'];
gridAssert(gridScore($q, $correct) === array_fill(0, 6, 1.0), 'all correct cells score');
gridAssert(gridScore($q, [0 => '1', 1 => 'Mg', 2 => '0', 3 => 'I+', 4 => 'bromine', 5 => '0']) === array_fill(0, 6, 0.0),
    'all wrong cells score zero');
foreach (['Mg2+', 'Mg^2+', 'Mg+2', 'Mg²⁺', 'Mg^(2+)', 'Mg 2+'] as $variant) {
    gridAssert(gridScore($q, [1 => $variant])[1] === 1.0, "accepts charge notation $variant");
}
foreach (['mg2+', 'Mg2-', 'Mg2', 'MG2+'] as $wrong) {
    gridAssert(gridScore($q, [1 => $wrong])[1] === 0.0, "rejects $wrong");
}
foreach (['I-', 'I^-', 'I⁻', 'I1-', 'I-1'] as $variant) {
    gridAssert(gridScore($q, [3 => $variant])[3] === 1.0, "accepts single charge $variant");
}
foreach (['bromide', 'Bromide', ' bromide ', 'BROMIDE'] as $variant) {
    gridAssert(gridScore($q, [4 => $variant])[4] === 1.0, "accepts name spelling '$variant'");
}
gridAssert(stemStudioChargeVariants('Ca2+') === ['Ca2+', 'Ca^2+', 'Ca^(2+)', 'Ca²⁺', 'Ca+2', 'Ca^+2'], 'charge variants are generated');
gridAssert(stemStudioChargeVariants('NaCl') === ['NaCl'], 'neutral formulas are unchanged');

foreach ([
    'header only' => [['A', 'B']],
    'ragged row' => [['A', 'B'], ['x']],
    'answer in header' => [[['answer' => 'x'], 'B'], ['x', 'y']],
    'empty answer' => [['A', 'B'], ['x', ['answer' => '']]],
    'no answer cells' => [['A', 'B'], ['x', 'y']],
    'dropdown without its answer' => [['A', 'B'], ['x', ['answer' => 'z', 'options' => ['a', 'b']]]],
] as $label => $rows) {
    try {
        stemStudioCompileQuestion(['type' => 'table', 'points' => 1, 'table' => ['rows' => $rows]], true);
        gridAssert(false, "rejects $label");
    } catch (InvalidArgumentException $e) {
    }
}
$many = [['A']];
for ($i = 0; $i < 40; $i++) $many[] = [['answer' => 'x' . $i]];
stemStudioCompileQuestion(['type' => 'table', 'points' => 40, 'table' => ['rows' => $many]], true);
// Charge-only cells accept every common spelling and nothing else.
$charges = ['type' => 'table', 'points' => 3, 'table' => ['rows' => [['Ion', 'Charge'], ['S²⁻', ['answer' => '2-']], ['K⁺', ['answer' => '1+']], ['Al³⁺', ['answer' => '3+']]]]];
$cq = stemStudioCompileQuestion($charges, true);
foreach (['2-', '-2', '2−', '−2', ' 2 - '] as $v) gridAssert(gridScore($cq, [0 => $v])[0] === 1.0, "accepts charge $v");
foreach (['2+', '-1', '2', '-'] as $v) gridAssert(gridScore($cq, [0 => $v])[0] === 0.0, "rejects charge $v for 2-");
foreach (['1+', '+1', '+', '1', '+ 1'] as $v) gridAssert(gridScore($cq, [1 => $v])[1] === 1.0, "accepts charge $v for 1+");
foreach (['3+', '+3', '3'] as $v) gridAssert(gridScore($cq, [2 => $v])[2] === 1.0, "accepts charge $v for 3+");
gridAssert(gridScore($cq, [2 => '-3'])[2] === 0.0, 'rejects the opposite charge');
// Compound names and polyatomic formulas: equivalent spellings only.
$chem = ['type' => 'table', 'points' => 5, 'table' => ['rows' => [['Row', 'Name', 'Anion', 'Compound', 'Cation name'],
    ['2', ['answer' => 'iron(III) phosphide'], ['answer' => 'CO3^2-'], ['answer' => 'Ca(NO3)2'], ['answer' => 'sodium ion']],
    ['3', 'x', ['answer' => 'C2H3O2-', 'accept' => ['CH3COO-']], 'y', 'z']]]];
$ch = stemStudioCompileQuestion($chem, true);
foreach (['iron(III) phosphide', 'Iron (III) phosphide', 'iron III phosphide', 'IRON(III) PHOSPHIDE'] as $v)
    gridAssert(gridScore($ch, [0 => $v])[0] === 1.0, "accepts name $v");
foreach (['iron(II) phosphide', 'iron phosphide', 'iron(III) phosphate'] as $v) gridAssert(gridScore($ch, [0 => $v])[0] === 0.0, "rejects name $v");
foreach (['CO3^2-', 'CO32-', 'CO3 2-', 'CO3²⁻', 'CO3-2'] as $v) gridAssert(gridScore($ch, [1 => $v])[1] === 1.0, "accepts carbonate $v");
foreach (['CO3-', 'CO2^2-', 'co32-'] as $v) gridAssert(gridScore($ch, [1 => $v])[1] === 0.0, "rejects carbonate $v");
foreach (['Ca(NO3)2', 'Ca(NO₃)₂'] as $v) gridAssert(gridScore($ch, [2 => $v])[2] === 1.0, "accepts compound $v");
gridAssert(gridScore($ch, [2 => 'CaNO3'])[2] === 0.0, 'rejects a wrong compound');
foreach (['sodium ion', 'Sodium', 'sodium'] as $v) gridAssert(gridScore($ch, [3 => $v])[3] === 1.0, "accepts cation name $v");
foreach (['C2H3O2-', 'CH3COO-', 'C2H3O2^-', 'CH3CO2-'] as $v) gridAssert(gridScore($ch, [4 => $v])[4] === 1.0, "accepts acetate $v");
$sub = stemStudioCompileQuestion(['type' => 'table', 'points' => 1, 'table' => ['rows' => [['Cation', 'Acetate'], ['lead', ['answer' => 'Pb(C2H3O2)4']]]]], true);
foreach (['Pb(C₂H₃O₂)₄', 'Pb(CH₃COO)₄'] as $v) gridAssert(gridScore($sub, [0 => $v])[0] === 1.0, "accepts subscript acetate $v");
$acet = stemStudioCompileQuestion(['type' => 'table', 'points' => 1, 'table' => ['rows' => [['Cation', 'Acetate'], ['zinc', ['answer' => 'Zn(C2H3O2)2']]]]], true);
foreach (['Zn(C2H3O2)2', 'Zn(CH3COO)2', 'Zn(CH3CO2)2', 'Zn(C₂H₃O₂)₂'] as $v) gridAssert(gridScore($acet, [0 => $v])[0] === 1.0, "accepts zinc acetate $v");
gridAssert(gridScore($acet, [0 => 'Zn(CH3COO)'])[0] === 0.0, 'rejects a wrong acetate count');
gridAssert(stemStudioFormulaComposition('CH3COO-') === stemStudioFormulaComposition('C2H3O2^-') &&
    stemStudioFormulaComposition('CO32-') === stemStudioFormulaComposition('CO3^2-') &&
    stemStudioFormulaComposition('CO3-') !== stemStudioFormulaComposition('CO3^2-'), 'formula composition');
// Exact-equivalent names, regular plurals and British spellings; never guesses.
$bio = ['type' => 'table', 'points' => 5, 'table' => ['rows' => [['Function', 'Cell part'],
    ['packages proteins', ['answer' => 'Golgi apparatus']], ['transport', ['answer' => 'endoplasmic reticulum']],
    ['protein synthesis', ['answer' => 'ribosomes']], ['energy', ['answer' => 'mitochondria']], ['compound', ['answer' => 'aluminum sulfate']]]]];
$bq = stemStudioCompileQuestion($bio, true);
foreach (['Golgi apparatus', 'Golgi body', 'golgi complex', 'Golgi'] as $v) gridAssert(gridScore($bq, [0 => $v])[0] === 1.0, "accepts $v");
foreach (['endoplasmic reticulum', 'ER', 'Endoplasmic Reticulum'] as $v) gridAssert(gridScore($bq, [1 => $v])[1] === 1.0, "accepts $v");
foreach (['ribosomes', 'ribosome', 'Ribosome'] as $v) gridAssert(gridScore($bq, [2 => $v])[2] === 1.0, "accepts $v");
foreach (['mitochondria', 'mitochondrion'] as $v) gridAssert(gridScore($bq, [3 => $v])[3] === 1.0, "accepts $v");
foreach (['aluminum sulfate', 'aluminium sulphate', 'Aluminium sulfate'] as $v) gridAssert(gridScore($bq, [4 => $v])[4] === 1.0, "accepts $v");
foreach ([[0, 'Golgi vesicle'], [1, 'rough ER'], [2, 'ribosomal RNA'], [3, 'chloroplast'], [4, 'aluminum sulfide'], [4, 'alumina sulfate']] as [$i, $v])
    gridAssert(gridScore($bq, [$i => $v])[$i] === 0.0, "rejects $v");
gridAssert(!in_array('alumina', stemStudioNameVariants('aluminum'), true) && !in_array('sodia', stemStudioNameVariants('sodium'), true), 'no guessed irregular plurals');
// Reaction types: the word "reaction" is optional and exact synonyms count (confirm-18).
$rx = stemStudioCompileQuestion(['type' => 'table', 'points' => 3, 'table' => ['rows' => [['Reaction', 'Type'],
    ['Pb + FeSO4', ['answer' => 'Single Replacement Reaction']], ['P4 + 3 O2', ['answer' => 'Synthesis Reaction']], ['CaCO3', ['answer' => 'decomposition']]]]], true);
foreach (['Single Replacement Reaction', 'single replacement', 'single displacement', 'Single Displacement Reaction'] as $v)
    gridAssert(gridScore($rx, [0 => $v])[0] === 1.0, "accepts $v");
foreach (['synthesis', 'combination', 'Combination reaction'] as $v) gridAssert(gridScore($rx, [1 => $v])[1] === 1.0, "accepts $v");
foreach (['decomposition', 'Decomposition Reaction'] as $v) gridAssert(gridScore($rx, [2 => $v])[2] === 1.0, "accepts $v");
foreach ([[0, 'double replacement'], [1, 'decomposition'], [2, 'synthesis']] as [$i, $v]) gridAssert(gridScore($rx, [$i => $v])[$i] === 0.0, "rejects $v");
// Decimal cells use the printed precision; units sit beside the box; prose is a written response.
$mixed = ['type' => 'table', 'points' => 4, 'table' => ['rows' => [['Object', 'Density', 'Mass', 'Function'],
    ['block', ['answer' => '1.59 g/cm³'], ['answer' => '24'], ['answer' => 'Protects and supports the cell']],
    ['cube', ['answer' => '0.037'], 'x', 'y']]]];
$mq = stemStudioCompileQuestion($mixed, true);
gridAssert(str_contains($mq['text'], 'g/cm³') && str_contains($mq['control'], 'essay'), 'unit beside box and prose essay part');
gridAssert(stemStudioCheckScoring($DBH, $mixed, $mq) === 3, 'three auto-scored cells; prose is not exact-matched');
foreach (['1.59', '1.587', '1.6', '1.595'] as $v) gridAssert(gridScore($mq, [0 => $v])[0] === 1.0, "accepts density $v");
foreach (['1.5', '1.7', '15.9'] as $v) gridAssert(gridScore($mq, [0 => $v])[0] === 0.0, "rejects density $v");
gridAssert(gridScore($mq, [1 => '24'])[1] === 1.0 && gridScore($mq, [1 => '24.0'])[1] === 1.0 && gridScore($mq, [1 => '25'])[1] === 0.0, 'integer cell');
gridAssert(gridScore($mq, [3 => '0.037'])[3] === 1.0 && gridScore($mq, [3 => '.037'])[3] === 1.0 && gridScore($mq, [3 => '0.04'])[3] === 0.0, 'small decimal cell');
gridAssert(stemStudioTableCellKind(['answer' => 'Protects and supports the cell'])['kind'] === 'prose' &&
    stemStudioTableCellKind(['answer' => 'iron(III) phosphide'])['kind'] === 'text' &&
    stemStudioTableCellKind(['answer' => 'Mg2+'])['kind'] === 'formula', 'cell kinds');
// Detailed reference values also accept periodic-table rounding (confirm-17).
$mass = stemStudioCompileQuestion(['type' => 'table', 'points' => 2, 'table' => ['rows' => [['Element', 'Avg atomic mass'],
    ['beryllium', ['answer' => '9.0122']], ['gold', ['answer' => '196.96657']]]]], true);
foreach (['9.0122', '9.01', '9.012'] as $v) gridAssert(gridScore($mass, [0 => $v])[0] === 1.0, "accepts beryllium $v");
foreach (['9.0', '9', '9.1'] as $v) gridAssert(gridScore($mass, [0 => $v])[0] === 0.0, "rejects beryllium $v");
foreach (['196.97', '197.0', '196.966'] as $v) gridAssert(gridScore($mass, [1 => $v])[1] === 1.0, "accepts gold $v");
gridAssert(gridScore($mass, [1 => '195.1'])[1] === 0.0, 'rejects a wrong mass');
// Numeric cells accept the number with surrounding spaces.
$nums = ['type' => 'table', 'points' => 1, 'table' => ['rows' => [['Ion', 'Protons'], ['S²⁻', ['answer' => '16']]]]];
$nq = stemStudioCompileQuestion($nums, true);
foreach (['16', ' 16 ', '16.0'] as $v) gridAssert(gridScore($nq, [0 => $v])[0] === 1.0, "accepts number '$v'");
gridAssert(gridScore($nq, [0 => '18'])[0] === 0.0, 'rejects the wrong number');
// Select-all questions hold up to six correct options and grade all-or-nothing.
$sel = ['type' => 'multans', 'points' => 1, 'prompt' => 'Circle the homozygous dominant genotypes.',
    'correct' => 'AA', 'correct2' => 'KK', 'correct3' => 'TT', 'correct4' => 'RR', 'wrong1' => 'Gg', 'wrong2' => 'mm', 'wrong3' => 'uu', 'wrong4' => 'Rr'];
$sq = stemStudioCompileQuestion($sel, true);
gridAssert(substr_count($sq['control'], '"AA"') + substr_count($sq['control'], 'AA') > 0 && str_contains($sq['control'], 'allornothing'), 'select-all compiles with eight options');
gridAssert(stemStudioCheckScoring($DBH, ['type' => 'essay', 'prompt' => 'x'], $sq) === 0, 'select-all is not a typed-answer part');
// An expression answer in x needs the variable named when the prompt does not.
$expr = ['type' => 'numfunc', 'points' => 1, 'prompt' => 'Write an algebraic expression. a number decreased by 8', 'expression' => 'x-8', 'variables' => 'x'];
$compiledExpr = stemStudioCompileQuestion($expr, true);
gridAssert(str_contains($compiledExpr['text'], 'Write your answer using x.'), 'unnamed variable is stated beside the box');
$_POST = ['qn0' => 'x-8'];
gridAssert((float)stemStudioStandalone($DBH, $compiledExpr, 7, true)->scoreQuestion(0)['raw'][0] === 1.0, 'stated variable scores');
$_POST = [];
$named = stemStudioCompileQuestion(['prompt' => 'Expand (x+1)^2.', 'expression' => 'x^2+2*x+1'] + $expr, true);
gridAssert(!str_contains($named['text'], 'Write your answer using'), 'named variable needs no hint');
// A reference chart in the directions renders as its own table (confirm-19 page 1203).
$dens = ['type' => 'table', 'points' => 4, 'prompt' => "Use the density chart.\nSubstance | Density (g/cm³)\nGold | 19.3\nLead | 11.4\nIron | 7.87\nUse the data below to calculate the density of each unknown substance.",
    'table' => ['rows' => [['Mass (g)', 'Volume (cm³)', 'D = m/v Variable Substitutions', 'Density (g/cm³)', 'Substance'],
        ['171', '15', ['answer' => '171/15'], ['answer' => '11.4 g/cm³'], ['answer' => 'lead']]]]];
$dq = stemStudioCompileQuestion($dens, true);
$dr = stemStudioRender($DBH, $dq, 7, true);
gridAssert(empty($dr['errors']) && substr_count($dr['html'], '<table') === 2 && str_contains($dr['html'], 'Gold') && !str_contains($dr['html'], 'Gold |'),
    'directions chart renders as a table');
gridAssert(str_contains($dq['control'], '$anstypes = "essay,number,string"'), 'shown arithmetic is a written part');
$ds = gridScore($dq, [1 => '11.4', 2 => 'Lead']);
gridAssert($ds[1] === 1.0 && $ds[2] === 1.0 && gridScore($dq, [1 => '11.0', 2 => 'iron'])[2] === 0.0, 'density and substance cells score');
// Negative controls for number and charge cells (PC2 grading review).
$neg = ['type' => 'table', 'points' => 6, 'prompt' => 'Fill in.', 'table' => ['rows' => [['Quantity', 'Value'],
    ['a', ['answer' => '10000']], ['b', ['answer' => '0.01']], ['c', ['answer' => '-1']], ['d', ['answer' => '1.59']], ['e', ['answer' => '4.003']], ['f', ['answer' => '0.33 m/s²']]]]];
$nq = stemStudioCompileQuestion($neg, true);
gridAssert(stemStudioCheckScoring($DBH, $neg, $nq) === 6, 'negative-control keys score full');
foreach ([[0, '10000', 1.0], [0, '10001', 0.0], [0, '9990', 0.0], [1, '0.01', 1.0], [1, '0.010', 1.0], [1, '0', 0.0], [1, '0.02', 0.0],
    [2, '-1', 1.0], [2, '−1', 1.0], [2, '-', 0.0], [2, '1', 0.0], [3, '1.59', 1.0], [3, '1.587', 1.0], [3, '1.6', 1.0], [3, '1.58', 0.0], [3, '1.5', 0.0],
    [4, '4.003', 1.0], [4, '4.00', 1.0], [4, '4.1', 0.0], [5, '0.33', 1.0], [5, '0.3', 0.0], [5, '0.34', 0.0]] as [$p, $v, $want]) {
    gridAssert(gridScore($nq, [$p => $v])[$p] === $want, "number cell $p scores $v as $want");
}
$chg = ['type' => 'table', 'points' => 2, 'prompt' => 'Charges.', 'table' => ['rows' => [['Ion', 'Charge'], ['Cl', ['answer' => '-1']], ['Mg', ['answer' => '2+']]]]];
$cq = stemStudioCompileQuestion($chg, true);
gridAssert(gridScore($cq, [0 => '1-'])[0] === 1.0 && gridScore($cq, [0 => '-'])[0] === 1.0 && gridScore($cq, [1 => '+2'])[1] === 1.0 && gridScore($cq, [1 => '2-'])[1] === 0.0,
    'charge columns keep charge notation');
$dna = ['type' => 'table', 'points' => 3, 'prompt' => 'Fill in the complementary bases.', 'table' => ['rows' => [['C', 'T', 'A', 'G', 'C', 'A', 'T', 'G', 'C', 'A'],
    [['answer' => 'G'], ['answer' => 'A'], ['answer' => 'T'], 'C', 'G', 'T', 'A', 'C', 'G', 'T']]]];
$dq = stemStudioCompileQuestion($dna, true);
gridAssert(gridScore($dq, [0 => 'G', 1 => 'a', 2 => 'C'])[0] === 1.0 && gridScore($dq, [1 => 'a'])[1] === 1.0 && gridScore($dq, [2 => 'C'])[2] === 0.0 && gridScore($dq, [0 => 'Gg'])[0] === 0.0,
    'ten-column base table accepts either case and rejects wrong bases');
echo "Table grid compile, render, per-cell acceptance and validation passed\n";
