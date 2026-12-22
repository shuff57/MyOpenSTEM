<?php
// Synthetic paired values through the interpreter, teacher trial and learner.
use IMathAS\assessment\DecimalComparison;

if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function variantCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}

// A lookup key must be independent of the binary float and written form.
foreach ([
    ['+0', '0'], ['-0.000E+17', '0'], ['.0e-23', '0'],
    ['+000.0012300E+2', '+123e-3'], ['.123', '+123e-3'], ['-1.230e+2', '-123e0'],
    ['1000.', '+1e3'], ['+10e002', '+1e3'], ['-10e002', '-1e3'],
    ['1e-999', '+1e-999'], ['1e-1025', null], ['1e1025', null],
    ['1e', null], ['1.2.3', null], ['1 m', null], ['1'.str_repeat('2', 256), null]
] as [$text, $expected]) {
    variantCheck(DecimalComparison::canonicalKey($text) === $expected, 'Unexpected decimal key for '.$text);
}

function variantNumbers(array $rows, array $options = []): void {
    global $DBH;
    $pairs = array_map(static fn($row) => $row[0].','.$row[1], $rows);
    $item = $options + ['type'=>'number', 'points'=>2, 'prompt'=>'Read {{value}}.',
        'variants'=>implode("\n", $pairs), 'tolerance'=>'0'];
    $check = stemStudioCheckDraft($DBH, ['questions'=>[$item]], true)[0];
    variantCheck(($check['scoredParts'] ?? null) === 1, $check['error'] ?? 'Expected one numeric field');
    $question = stemStudioCompileQuestion($item, true);
    $seen = [];
    $prompts = array_map(static fn($row) => 'Read '.str_replace('−', '-', $row[0]).'.', $rows);
    foreach (range(7, 38) as $seed) {
        $view = stemStudioRender($DBH, $question, $seed, true, false);
        $prompt = stemStudioPlain($view['html']);
        $row = array_search($prompt, $prompts, true);
        variantCheck($row !== false && empty($view['errors']) && !isset($view['jsparams']['ans']),
            'Unexpected student prompt or exposed key for '.$prompt);
        if (isset($seen[$row])) continue;
        $seen[$row] = true;
        [, , $right, $wrong] = $rows[$row];
        $shown = stemStudioRender($DBH, $question, $seed, true)['jsparams']['ans'][0] ?? '';
        foreach ([[$right,1], [$shown,1], [$wrong,0], ['',0]] as [$response,$expected]) {
            $post = ['qn0'=>(string)$response];
            $_POST = $post;
            try {
                $result = stemStudioStandalone($DBH, $question, $seed, true)->scoreQuestion(0);
            } finally {
                $_POST = [];
            }
            variantCheck(!$result['errors'] && $result['raw'] == [$expected],
                'Learner grade for '.json_encode([$prompt, $response, $result]));
            if ($seed === 7) {
                $trial = stemStudioTrial($DBH, $item, $post, true);
                variantCheck($trial['parts'][0]['credit'] === (float)$expected, 'Trial grade for '.$response);
            }
        }
        if (count($seen) === count($rows)) break;
    }
    variantCheck(count($seen) === count($rows), 'A randomized value never appeared');
}

// Prompt value, authored key, correct response and close but incorrect response.
variantNumbers([
    ['1', '2', '2', '2.0000000000000001'],
    ['2', '0.3333333333333333', '0.3333333333333333', '0.33333333333333']
]);
variantNumbers([
    ['9007199254740992', '9007199254740993', '9007199254740993', '9007199254740992'],
    ['9007199254740993', '9007199254740994', '9007199254740994', '9007199254740993']
]);
variantNumbers([
    ['1.00000000000000001', '1.00000000000000001', '1.00000000000000001', '1.00000000000000002'],
    ['1.00000000000000002', '1.00000000000000002', '1.00000000000000002', '1.00000000000000001']
]);
variantNumbers([
    ['+2.00e-15', '1e-300', '10e-301', '-1e-300'],
    ['-2.00e-15', '-1e-300', '-10e-301', '1e-300']
]);
variantNumbers([
    ['−4', '0e-2', '0', '1e-20'],
    ['4', '−1.23456789123456789e-4', '-0.000123456789123456789', '-0.00012345678912346']
]);
variantNumbers([
    ['1.20', '1.23456789123456789e-4', '0.0123456789123456789 cm', '0.012345678912345679 cm'],
    ['2.30', '0.3333333333333333', '33.33333333333333 cm', '33.333333333333 cm']
], ['units'=>'m']);
variantNumbers([
    ['1', '1.2345', '1.23 m', '1.2345 m'],
    ['2', '+1.200e+3', '1.20e3 m', '1.2e3 m']
], ['units'=>'m', 'sigfigs'=>'3', 'tolerance'=>'']);

$base = ['type'=>'number', 'points'=>1, 'prompt'=>'Value {{value}}', 'tolerance'=>'0'];
foreach (['1e-999', '-1e-999', '1e999', 'NaN', '1e2x', '1.'.str_repeat('0', 256).'1'] as $bad) {
    foreach (["$bad,8\n3,9", "1,$bad\n3,9", "1,8\n$bad,9", "1,8\n3,$bad"] as $pairs) {
        $check = stemStudioCheckDraft($DBH, ['questions'=>[['variants'=>$pairs] + $base]], true)[0];
        variantCheck(isset($check['error']), 'Invalid decimal accepted in '.$pairs);
    }
}
foreach (["1,2\n1.00,3", "−1,2\n-10e-1,3", "0,2\n-0.0,3", "-0.000e-5,2\n+0e21,3",
    "+000.0012300E+2,2\n.123,3", "9007199254740993,2\n90071992547409930e-1,3"] as $pairs) {
    $check = stemStudioCheckDraft($DBH, ['questions'=>[['variants'=>$pairs] + $base]], true)[0];
    variantCheck(isset($check['error']), 'Equivalent values selected different answers');
}
variantCheck(stemStudioVariantPairs("1,2.00\n2,2.00") === [['1','2'],['2.00','2.00']],
    'Distinct prompts may share the same exact answer');

// A bad key outside the three preview seeds must still block assignment.
$item = ['variants'=>implode("\n", array_map(static fn($i) => "$i,".($i + 100), range(1, 40)))] + $base;
$compiled = stemStudioCompileQuestion($item, true);
$sampled = [];
foreach ([7,99,4242] as $seed) {
    $sampled[] = (int)stemStudioRender($DBH, $compiled, $seed, true)['jsparams']['ans'][0];
}
$missing = min(array_diff(range(101,140), $sampled));
$compiled['control'] = str_replace('"'.$missing.'"', '"999"', $compiled['control'], $count);
variantCheck($count === 1, 'Test must change one unsampled key');
try {
    stemStudioCheckScoring($DBH, $item, $compiled);
    throw new RuntimeException('A changed key passed its row check');
} catch (InvalidArgumentException $error) {
    variantCheck($error->getMessage() !== '', 'The teacher needs a reason for the failed row');
}
variantCheck(trim($engineNoise) === '', 'Engine output '.substr($engineNoise, 0, 300));
echo "$checks paired-number grading and preview checks passed\n";
