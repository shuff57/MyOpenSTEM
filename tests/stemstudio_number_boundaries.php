<?php
// Synthetic Studio questions through the native learner engine and teacher trial.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function boundaryCheck(array $actual, array $expected, string $description): void {
    global $checks;
    if (count($actual) !== count($expected) || in_array(null, $actual, true) || $actual != $expected) {
        throw new RuntimeException($description.' expected '.json_encode($expected).' got '.json_encode($actual));
    }
    ++$checks;
}

function boundaryItem(string $number, string $units, string $tolerance = '0'): array {
    return ['type' => 'number', 'points' => 4, 'worksheetImport' => true,
        'prompt' => 'Enter the result.', 'number' => $number, 'units' => $units, 'tolerance' => $tolerance];
}

function boundaryPair(array $item, array $compiled, array $responses, array $expected): void {
    global $DBH;
    $_POST = $responses;
    $native = stemStudioStandalone($DBH, $compiled, 7, true)->scoreQuestion(0);
    $_POST = [];
    $trial = stemStudioTrial($DBH, $item, $responses, true);
    boundaryCheck($native['raw'], $expected, 'Native grade for '.json_encode($responses));
    boundaryCheck(array_column($trial['parts'], 'credit'), $expected, 'Teacher trial for '.json_encode($responses));
}

function boundaryScores(array $item, array $examples): void {
    $compiled = stemStudioCompileQuestion(['approved' => true] + $item, true);
    foreach ($examples as $input => $expected) {
        boundaryPair($item, $compiled, ['qn0' => (string)$input], [$expected]);
    }
}

// A supplied number and its tolerance each have to survive the round
// trip. The neighbor of a large integer can share its floating-point value.
boundaryScores(boundaryItem('9007199254740993',''), [
    '9007199254740993'=>1, '9007199254740992'=>0, '9007199254740994'=>0
]);
boundaryScores(boundaryItem('0.3333333333333333',''), [
    '.3333333333333333'=>1, '0.33333333333333'=>0, '0.33333333333333331'=>0
]);
boundaryScores(boundaryItem('+3.333333333333333e-1','m'), [
    '.3333333333333333 m'=>1, '33.33333333333333 cm'=>1, '33.333333333333 cm'=>0
]);
boundaryScores(boundaryItem('0','','0.09999999999999998'), [
    '0.09999999999999998'=>1, '0.09999999999999999'=>0, '0.1'=>0
]);
boundaryScores(boundaryItem('1','m','0.10000000000000002'), [
    '1.10000000000000002 m'=>1, '1.10000000000000003 m'=>0, '89.999999999999998 cm'=>1
]);
foreach (['0.3333333333333333','9007199254740993','3.3333333333333333e-6','0.0001133333333333333333E0'] as $decimal) {
    foreach (['','m'] as $units) {
        $item=['approved'=>true]+boundaryItem($decimal,$units);
        $compiled=stemStudioCompileQuestion($item,true);
        $preview=stemStudioRender($DBH,$compiled,7,true,false);
        $key=stemStudioRender($DBH,$compiled,7,true);
        if (!empty($preview['errors']) || !empty($key['errors']) || isset($preview['jsparams']['ans']) ||
            str_contains($preview['html'],$decimal)) throw new RuntimeException('Invalid number preview');
        boundaryPair($item,$compiled,['qn0'=>$key['jsparams']['ans'][0]??''],[1]);
    }
}
foreach (['1e-999','-1e-999','1e999',str_repeat('9',260)] as $invalid) {
    foreach (['number','tolerance'] as $field) {
        try {
            stemStudioCompileQuestion(['approved'=>true,$field=>$invalid]+boundaryItem('0',''),true);
            throw new RuntimeException('Unsupported '.$field.' enabled numeric grading');
        } catch (InvalidArgumentException $expected) { ++$checks; }
    }
}
// Values copied from a worksheet or entered with a science keyboard.
// Preserve case, significant digits and dimensions through normalization.
boundaryScores(boundaryItem('20','m'), [
    "20\u{00a0}m"=>1, "\u{00a0}20\u{202f}m\u{00a0}"=>1, "20\u{2009}m"=>1,
    '+20 m'=>1, '+2.0E+1 m'=>1, '+0.02 km'=>1, '+.02 km'=>1, "20\tm"=>1,
    '++20 m'=>0, '+-20 m'=>0, '2+0 m'=>0, "2\t0 m"=>0, "2\n0 m"=>0,
    '20 m badunit^0'=>0, '20 m/badunit^0'=>0, '20 m s^0'=>1, '20 m^1.0'=>1,
    '2e1 m'=>1, '2e-2 km'=>1, '2.00e+1m'=>1, '2E1 m'=>1,
    "2e-2\u{202f}km"=>1, '2.000000000000001e1 m'=>0,
    '2e1 s'=>0, "20\u{202f}mm"=>0, "2\u{202f}0 m"=>0, '2e m'=>0, '2e1'=>0
]);
boundaryScores(boundaryItem('10','mL'), [
    '10 cm³'=>1, '10 cubic cm'=>1, '10000 mm^3'=>1, '1e-5 m^3'=>1,
    '10.000000000001 cm³'=>0, '9.999999999999 cm^3'=>0, '10000.000000000001 mm^3'=>0,
    '10000 uL'=>1, '10000 µL'=>1, '10000 μL'=>1, "1e4\u{2009}µL"=>1, '1e4μL'=>1,
    '10000.000000000001 µL'=>0, '9999.999999999999 μL'=>0,
    '10000 mL'=>0, '10000 µm'=>0, '10000 µ'=>0, '10000 μ'=>0, '10000 μ L'=>0
]);
boundaryScores(boundaryItem('1','eV'), ['1 eV'=>1,'1eV'=>1,'1 V'=>0,'1e1 V'=>0]);
boundaryScores(boundaryItem('0.00','m')+['sigfigs'=>'3'], [
    '1.00e-13 m'=>0, '-1.00E-12 m'=>0, '1.00 pm'=>0, '1.00e-320 km'=>0,
    '0.00 m'=>1, '0 m'=>1, '-0.000 km'=>1, '0e0 m'=>1, '0.00 s'=>0, '0.0001 m'=>0, '1e-999 m'=>0
]);
boundaryScores(boundaryItem('20.0','m')+['sigfigs'=>'3'], [
    '20.0 m'=>1, '2.00e1 m'=>1, '0.200e2 m'=>1, '.200e2 m'=>1, '2.0e1 m'=>0, '0.2000e2 m'=>0,
    '20 m'=>0, '0e2 m'=>0, '1e-999 m'=>0, '020 m'=>0, '020.0 m'=>1, '+2.00e1 m'=>1
]);
boundaryScores(boundaryItem('3.00','m')+['sigfigs'=>'3'], [
    '003 m'=>0, '003.00 m'=>1, '003e0 m'=>0, '+3.00 m'=>1, '300e-2 m'=>1
]);
boundaryScores(boundaryItem('0','m'), [
    '+0 pm'=>1, '0.1 pm'=>0, '-0.1 pm'=>0, '1e-999 pm'=>0, '1E-999 pm'=>0, '0 ym'=>1, '1 ym'=>0
]);
boundaryScores(boundaryItem('20','m','0.5'), [
    '20500000000000 pm'=>1, '19499999999999.99 pm'=>0, '20500000000000.001 pm'=>0
]);
boundaryScores(boundaryItem('0.0001','m','0.0001'), [
    '1e-999 pm'=>1, '-1e-999 pm'=>0, '2e8 pm'=>1, '200000000.0000001 pm'=>0
]);
boundaryScores(boundaryItem('1','kg'), [
    '1e9 µg'=>1, '1e12 ng'=>1, '1.00000000000001e12 ng'=>0, '1e-3 mg'=>0, '1e-3 Mg'=>1
]);

// Four decimal places in m require seven in km. Legitimate trailing zeros
// and scientific notation must survive. Nearby decimals can share one float.
boundaryScores(boundaryItem('359815.7012', 'm'), [
    '359815.7012 m' => 1, '359.8157012 km' => 1, '359.815701200 km' => 1,
    '3.598157012E2 km' => 1, '3598157012E-7 km' => 1, '359815701.2 mm' => 1,
    '359.81570120000001 km' => 0, '359.81570119999999 km' => 0, '359815.701200000001 m' => 0,
    '359815.7012 km' => 0, '359.8157012 m' => 0, '359.8157012 kg' => 0,
    '-359.8157012 km' => 0, '359815.7012' => 0, '' => 0
]);
foreach (['', '-'] as $sign) {
    boundaryScores(boundaryItem($sign.'359815.7012', 'm', '0.0001'), [
        $sign.'359.8157011 km' => 1, $sign.'359.8157013 km' => 1,
        $sign.'359.815701100000000001 km' => 1, $sign.'359.815701299999999999 km' => 1,
        $sign.'359.815701099999999999 km' => 0, $sign.'359.815701300000000001 km' => 0,
        $sign.'359815.701099999999 m' => 0, $sign.'359815.701300000001 m' => 0,
        $sign.'359815.7011 m' => 1, $sign.'359815.7013 m' => 1
    ]);
}

// Tiny nonzero values, signs straddling zero, and exponents in tolerance.
boundaryScores(boundaryItem('-0.0001', 'm', '0.0001'), [
    '-0.0000002 km' => 1, '-0.000000200000000001 km' => 0, '0 m' => 1,
    '-1E-30 m' => 1, '1E-30 m' => 0, '1E-000000041 m' => 0
]);
boundaryScores(boundaryItem('0.0001', 'm', '0.0000001'), [
    '0.0000000999 km' => 1, '0.0000001001 km' => 1, '0.00000010010001 km' => 0
]);
boundaryScores(boundaryItem('0', 'm'), ['0 m' => 1, '1E-1000 m' => 0, '1E-10000000 m' => 0]);
boundaryScores(boundaryItem('1', 'm'), [
    '1.'.str_repeat('0', 300).' m' => 1, '1.'.str_repeat('0', 300).'1 m' => 0
]);

// Non-power-of-ten scales, a large converted magnitude, and recurring conversions.
boundaryScores(boundaryItem('123.456', 'h', '0.0001'), [
    '444441.24 s' => 1, '444441.96 s' => 1, '444441.96000000000001 s' => 0,
    '444441.23999999999999 s' => 0, '7407.36 min' => 1
]);
boundaryScores(boundaryItem('9000000.5678', 'km'), [
    '9000000567800 mm' => 1, '9000000567800.0001 mm' => 0
]);
boundaryScores(boundaryItem('6', 'm/s'), [
    '21.6 km/h'=>1, '21.60000000000001 km/h'=>0, '21.599999999999999 km/h'=>0,
    '21.7 km/h'=>0, '6 m'=>0, '6 m s^-1'=>1, '600 cm/s'=>1
]);
boundaryScores(boundaryItem('21.6', 'km/h', '0.36'), [
    '6.1 m/s'=>1, '5.9 m/s'=>1, '6.1000000000000001 m/s'=>0, '5.8999999999999999 m/s'=>0
]);
boundaryScores(boundaryItem('12',''), [
    '12'=>1, '+12'=>1, '0012'=>1, '1.2e1'=>1, '1 2'=>0, "1\t2"=>0, '1$2'=>0,
    '1 2e0'=>0, '12.0000000000005'=>0, '12.000000000000001'=>0
]);
boundaryScores(boundaryItem('12000',''), [
    '12 000'=>1, '12,000'=>1, '$12,000'=>0, "12\u{202f}000"=>1, '1 20 00'=>0
]);
// A dollar sign is taken only where the question is about money.
boundaryScores(['prompt'=>'How much money was raised, in dollars?']+boundaryItem('12000',''), [
    '$12,000'=>1, '12,000'=>1
]);
boundaryScores(boundaryItem('0',''), ['0'=>1, '-0e1'=>1, '1e-999'=>0, '-1e-20'=>0, '1e-13'=>0]);
boundaryScores(boundaryItem('0.1','','0.05'), [
    '0.05'=>1, '.15'=>1, '0.049999999999999999'=>0, '0.15000000000000001'=>0
]);

// Only a field explicitly configured for units may accept a unit suffix.
$plain = boundaryItem('6', '');
boundaryScores($plain, [
    '6' => 1, '6e0' => 1, '6E+0' => 1, '0.6e1' => 1, '60e-1' => 1, '.6E1' => 1,
    '6 N' => 0, '6e0 N' => 0, '6E+0N' => 0, '60e-1 m/s' => 0, '6e0e0' => 0,
    '6e0 text' => 0, '6e0%' => 0, '6e0x' => 0, '6e1' => 0, '-6e0' => 0
]);
$force = boundaryItem('6', 'N');
boundaryScores($force, [
    '6 N' => 1, '6E0 N' => 1, '60E-1 N' => 1, '6 kg m/s^2' => 1, '6E0' => 0, '6E0 m' => 0
]);
$mixed = ['type' => 'multipart', 'points' => 12, 'prompt' => 'Record each measurement separately.',
    'parts' => [$plain, $force, boundaryItem('359815.7012', 'm', '0.0001')]];
$compiled = stemStudioCompileQuestion(['approved' => true] + $mixed, true);
boundaryPair($mixed, $compiled, ['qn1000' => '6e0', 'qn1001' => '6E0 N', 'qn1002' => '359.8157011 km'], [1, 1, 1]);
boundaryPair($mixed, $compiled, ['qn1000' => '6E0 N', 'qn1001' => '6e0', 'qn1002' => '359.815701300000001 km'], [0, 0, 0]);

// The Studio compiler does not emit these hand-authored formats.
foreach ([
    ['$answer = 6', '$answerformat = "percent"', ['6e0%' => 1, '6E0 N%' => 0, '6e0' => 0]],
    ['$answer = "6,2"', '$answerformat = "orderedlist"', ['6e0,2' => 1, '6E0N,2' => 0.5]],
    ['$answer = "20 m,5 s"', '$answerformat = "units,exactlist"', [
        '20 m,5 s'=>1, '5000 ms,2e1 m'=>1, '20 m,5 m'=>.5, '20 m,20 m'=>.5, '20 m,5.0000000000001 s'=>.5
    ]],
    ['$answer = "2 m,2 m"', '$answerformat = "units,exactlist"', [
        '2 m,2 s'=>.5, '2 m,100 cm'=>.5, '2 m,200 cm'=>1
    ]],
    ['$answer = "20 m,5 s"', '$answerformat = "units,orderedlist"', [
        '20 m,5 s'=>1, '5 s,20 m'=>0, '20 m,DNE'=>.5, 'DNE,5 s'=>.5
    ]],
    ['$answer = "DNE or oo or -oo"', '', ['DNE' => 1, 'oo' => 1, '-oo' => 1]]
] as [$answer, $format, $examples]) {
    $compiled = stemStudioCompileQuestion(['approved' => true] + $plain, true);
    $compiled['control'] = $answer."\n".$format."\n".'$abstolerance = 0';
    foreach ($examples as $input => $expected) {
        $_POST = ['qn0' => $input];
        $score = stemStudioStandalone($DBH, $compiled, 7, true)->scoreQuestion(0);
        $_POST = [];
        boundaryCheck($score['raw'], [$expected], 'Hand-authored grade for '.$input);
    }
}

if (preg_match('/Caught error|Warning|Notice|Deprecated/', $engineNoise)) {
    throw new RuntimeException(substr($engineNoise, 0, 300));
}
echo "$checks native and teacher-trial decimal boundary and number-format checks passed\n";
