<?php
// Offline, standalone. No draft, approval, answer key or model is involved.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetintexpression.php';

$checks=0;
$check=static function (string $prompt,?int $expected) use (&$checks): void {
    ++$checks;
    $actual=stemStudioIntegerExpression($prompt);
    if ($actual!==$expected) throw new LogicException('Integer expression '.json_encode($prompt,JSON_INVALID_UTF8_SUBSTITUTE).
        ' expected '.var_export($expected,true).', got '.var_export($actual,true));
};

foreach ([
    'Evaluate each expression. −2³ + 4 · (−5) ÷ 2'=>-18,
    'Evaluate each expression. 5⁴'=>625,
    'Calculate: −2^2'=>-4,
    'Calculate (-2)²'=>4,
    'Evaluate -(−3)^{2}'=>-9,
    'Calculate (+3)^{0}'=>1,
    'Evaluate −2⁰'=>-1,
    'Evaluate (−2)⁰'=>1,
    'Calculate 0^4'=>0,
    'Evaluate 2¹⁰'=>1024,
    'Evaluate 2^12'=>4096,
    'Evaluate \(2^{12}\)'=>4096,
    'Evaluate each expression: (8 − 12)² + 2^3 ⋅ (1 − 5)'=>-16,
    'Calculate. 24 ÷ 2 ⋅ 3 ÷ 4'=>9,
    'Evaluate 3 × -2²'=>-12,
    'Calculate 5 * (7 − (1 − 4))'=>50,
    'Evaluate 7-(-3)-2'=>8,
    'Evaluate each expression. −5 − −3 + 2'=>0,
    'Calculate 2 + 3 − −2 − −7'=>14,
    'Calculate 2 − −3^2'=>11,
    'Evaluate (2 − −3²)^2'=>121,
    'Calculate 0 − −0'=>0,
    'Evaluate 7 − −1⁰'=>8,
    'Evaluate 2 − −3 * 4'=>14,
    'Evaluate \(9 − −8^{2} ÷ 4\)'=>25,
    'Evaluate (−3 · 2³)²'=>576,
    'Evaluate (2² + 3³)²'=>961,
    'Calculate (2^3)^2'=>64,
    'Calculate (3^4)^2'=>6561,
    'Evaluate -(2³)^2'=>-64,
    'Calculate ((−2)^2)^3'=>64,
    'Calculate (−2²)³'=>-64,
    'Evaluate ((2² + 4) ÷ 2)^2'=>16,
    'Calculate (1 − 1²)²'=>0,
    'Calculate (3^2 − 5)^0'=>1,
    'Calculate 72 ÷ (−6) ÷ (−3)'=>4,
    'Evaluate (4-1) ÷ −3'=>-1,
    'Evaluate +4 × (−3 + 3)'=>0,
    '**Evaluate each expression.** \(2^3 × (−2) + 11\)'=>-5,
    "**Evaluate**:\r\n\\( −5^{2} + 25 \\)"=>0,
    "Calculate\n(−4)^3 ÷ 8"=>-8,
    " **CALCULATE:**\n\t8 * 3 − 4 "=>20,
    'Evaluate 999999998 + 1'=>999999999,
    'Evaluate −999999999 ÷ 1'=>-999999999,
    'Calculate 333333333 * (-3)'=>-999999999,
    'Evaluate 2^29'=>536870912,
    'Calculate (−1)^99'=>-1,
] as $prompt=>$expected) $check($prompt,$expected);

// Powers bind before unary signs. Exercise every digit, three notations
// and both locations of the sign with independent, literal expectations.
foreach (['⁰','¹','²','³','⁴','⁵','⁶','⁷','⁸','⁹'] as $n=>$sup) {
    $magnitude=[1,2,4,8,16,32,64,128,256,512][$n];
    foreach (['^'.$n,'^{'.$n.'}',$sup] as $suffix) {
        $check('Evaluate −2'.$suffix,-$magnitude);
        $check('Evaluate (-2)'.$suffix,$n%2?-$magnitude:$magnitude);
    }
}

foreach ([
    '', '2 + 3', 'What is 2 + 3?', 'Simplify 2 + 3', 'Find 2 + 3', 'Calculate each expression. 2 + 3',
    'Evaluate each function. 2 + 3', 'Do not calculate 2+3', 'Evaluate2+3', 'Example: Evaluate 2+3',
    'Evaluate each expression.', '**Evaluate 3+4', 'Evaluate** 3+4', '**Evaluate each expression**.: 3+4',
    '**Calculate 3+4**', 'Evaluate **3+4**', 'Evaluate. $3+4$', 'Calculate \(1+2', 'Evaluate 1+2\)',
    'Evaluate \(1\)+\(2\)', 'Evaluate 1\(2+3\)', 'Calculate \(\(1+2\)\)', 'Evaluate \[2+3\]', 'Evaluate \(2^12\)',
    'Evaluate 2+3 = 5', 'Calculate 2 + 3 ___', 'Evaluate 2+3. Explain.', "Evaluate 2+3\n-1",
    "Evaluate 2\n+3", "Calculate 2+3\x00", "Evaluate 2+\xff3", "Evaluate 1\u{200b}2 + 4",
    'Evaluate 1 + 2; 3 × 4', 'Evaluate 3 + 2 =', 'Calculate 1.5 + 2.5', 'Evaluate 1e2 + 3',
] as $prompt) $check($prompt,null);

foreach ([
    // Literals and unary signs alone do not pose an operation.
    '7', '(−7)', '((+3))', '-(5)', '1 2 + 3', '1,234 + 3', '03+4', '2₃ + 1', '２+３',
    '2(3+4)', '(2+3)(4-1)', '(3+4)2', '4x5','4 X 5','x + 3','4/2', '4 ÷ 2 / 1',
    '1 +', '* 2', '3+()', '((1+2)', '(1+2))','1+2(', '2**3', '2--3','3 + −4', '--3*4',
    '2- -3', '2 - -3', '2 − -3', '2 - −3', '2−−3', '2− −3', '2 −−3', '2 − − 3', '2 − +3',
    '2 − −-3', '2 − −03', '2 − −3^2^3', '2 − −3²^2', '2 − −8 ÷ 3', '2 × − −3',
    '8 ÷ 2(2 + 2)', '8 ÷ (2²)(3 − 1)', '8 ÷ 2³(2)', '2 − −3(4)',
    '0⁰', '0^0', '(3−3)^{0}', '(-0)^0', '(-2)^-1', '4⁻¹', '2^+2', '2^1.0', '2^',
    '2^{}', '2^{3', '2^3}', '2^{{3}}', '2^{1+1}', '2^(3)', '2^3^2', '3^2^4', '(3^4)^2^1',
    '(2^3)²^2', '(2^3)^2²', '(3²^2)²', '(3² − 9)^0', '(0^0)^2', '(2^10)^3',
    '(2^30)^0', '(3² ÷ 2)²', '(4² ÷ 0)^2', '999999999 − −1 − 1',
    '2^3²', '3²^2', '3²2', '2^{1}2', '2² ³', '2 ²', '2^03', '2⁰³', '2^100',
    '1 ÷ 0', '0 ÷ 0', '5 ÷ (2-2)', '1 ÷ 2 × 2', '2 × (3 ÷ 2)', '0 ⋅ (5 ÷ 2)',
    '3 ÷ 2 + 3 ÷ 2', '(3 ÷ 2)^0', '−999999999 − 1', '999999999 + 1 - 1', '2^30 - 1',
    '999999999 * 999999999 × 0', '0 * 1000000000', '(1000000000 - 1)', '10⁹',
    '1^999999999', str_repeat('(',13).'3+2'.str_repeat(')',13), '1'.str_repeat('+1',33),
    str_repeat('9',600).'+1', str_repeat('(',48).'2+3'.str_repeat(')',48),
] as $body) $check('Evaluate '.$body,null);

$check('Evaluate '.str_repeat('(',12).'3+2'.str_repeat(')',12),5);
$check('Calculate 1'.str_repeat('+1',32),33);
$check('Evaluate '.str_repeat('(',12).'1'.str_repeat(')^2',12),1);
$check('Evaluate '.str_repeat('(',13).'1'.str_repeat(')^2',13),null);
$check('Evaluate 1'.str_repeat(' − −1',31),32);
$check('Evaluate 1'.str_repeat(' − −1',32),null); // 97 tokens
$check('Evaluate (1'.str_repeat('+1',31).')^1',32);
$check('Evaluate (1'.str_repeat('+1',32).')^1',null);
echo "$checks standalone integer-expression checks passed.\n";
