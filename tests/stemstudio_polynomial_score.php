<?php
// Offline comparison against hand expansions, binomial coefficients and V2.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../assessment/StudioPolynomial.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

$checks = $scores = 0;
$compare = static function (string $given, string $key, bool $want, string $var = 'x') use (&$checks): void {
    if (StudioPolynomial::equivalent($given, $key, $var) !== $want) {
        throw new RuntimeException("Unexpected polynomial comparison for [$given] against [$key] in [$var]");
    }
    ++$checks;
};

foreach ([
    ['x(x+2)+1', 'x^2+2x+1'], ['(1+x)(1-x)', '1-x^2'], ['(x-2)(x-2)', 'x^2-4x+4'],
    ['(-x)^(2)', 'x^2'], ['-x^2', '-x^2'], ['x*-2', '-2x'], ['-(x-1)^2', '-x^2+2x-1'],
    ['(x^2)^3', 'x^6'], ['x+x-x', 'x'], ['x*0', '0'], ['2^0x', 'x'],
    ['(.1+.2+.7)x', 'x'], ['.125x+.875x', 'x'], ['1.000001x-.000001x', 'x'],
    ['x/3+2x/3', 'x'], ['(3x+3)/(1+2)', 'x+1'], ['x/(-.5)', '-2x'],
    ['(2x+2)÷2', 'x+1'], ['(x+x)⁄2', 'x'], ['−3×x²+4·x−5', '-3x^2+4x-5'],
    ['999999x^6-999999', '999999x^6-999999'],
    [str_repeat('(', 24).'x'.str_repeat(')', 24), 'x'],
] as [$given, $key]) $compare($given, $key, true);

foreach ([
    '', ' ', 'x=', 'x,', 'x.', 'x()', 'x(+)', 'x(+0', 'x+0)', 'x**1', 'x++0', '--x',
    'x(0+)', 'x^', 'x^+1', 'x¹.0', 'x⁰1', 'x²³', 'x^1^1', 'x^(1+0)', 'x^(-1)*x^2',
    'x^0*x', '0^0*x', '(x-x)^0*x', 'x^(1.000001)', 'x^(1/2)*x^(1/2)', 'x^7-x^7+x',
    'x^6*x-x^6*x+x', 'x^x-x^x+x', 'x/x*x', '(x^2-1)/(x-1)-1', 'x/(x-x+1)',
    '(x+0)/(2-2)', 'x+0/0', 'x+0*(1/x)', 'x+0/(1+x^2)', 'x+sin(0)', 'sqrt(x^2)',
    'x+0y', 'x+X-X', 'x+e-e', 'x+i-i', 'x+pi-pi', '1Ex', 'x+1E-20',
    '1.00000000000000000001x', '0.999999999999999999999x', '1.0000000x',
    'x+0.000001', 'x-0.000001', 'x+1/999999999', 'x+1/1000000000',
    'x*999999999*999999999/999999999/999999999', 'x/1000000/1000000*1000000*1000000',
    'x1', 'x.1*10', 'x 1', '(x)1', 'x 0 + x', '1 1x', '1 .0x', '.5.2x*10', '1..0x',
    "0\t1x", "0\n1x", "0\x001x", "1\u{200B}x", '1,000x/1000', '1\0x/10',
    str_repeat(' ', 512).'x', str_repeat('(', 25).'x'.str_repeat(')', 25),
    str_repeat('x+', 32).'x-32x',
] as $given) $compare($given, 'x', false);
foreach (['', 'X', 'e', 'i', 'xy', 'x,y', 'x ', '1', 'π'] as $var) $compare('1', '1', false, $var);
foreach (['x^7', '1000000x', '-1000000x', 'x/2', 'x/x', 'x+0.0000000000000001'] as $key) {
    $compare($key, $key, false);
}
$tree = 'x';
for ($i = 1; $i <= 7; ++$i) {
    $tree = "($tree+$tree)";
    $compare($tree, (1 << $i).'x', $i <= 6);
}

// Generate a reproducible independent oracle without calling the importer or
// using the scorer's multiplication. Include every supported letter and degree.
$binomial = [1=>[1,1], [1,2,1], [1,3,3,1], [1,4,6,4,1], [1,5,10,10,5,1], [1,6,15,20,15,6,1]];
mt_srand(481902);
foreach (str_split('abcdfghjklmnopqrstuvwxyz') as $var) {
    foreach ($binomial as $power => $row) {
        $a = (mt_rand(0, 1) ? 1 : -1) * mt_rand(1, 3);
        $b = mt_rand(-4, 4);
        $given = sprintf('(%d%s%+d)^(%d)', $a, $var, $b, $power);
        $expanded = '';
        foreach ($row as $i => $choose) {
            $c = $choose * $a ** $i * $b ** ($power - $i);
            if (!$c) continue;
            $expanded .= sprintf('%+d', $c).($i ? $var : '').($i > 1 ? '^'.$i : '');
        }
        $expanded = ltrim($expanded, '+');
        $compare($given, $expanded, true, $var);
        $compare($given.'+0.000001', $expanded, false, $var);
        $compare($given.'-'.$var, $expanded, false, $var);
    }
}

$native = static function (array $q, string $given, int $want) use ($DBH, &$scores): void {
    foreach ([19, 371, 4407] as $seed) {
        $_POST = ['qn0'=>$given];
        $engine = stemStudioStandalone($DBH, $q, $seed, true);
        $grade = quiet(static fn() => $engine->scoreQuestion(0));
        if (str_ends_with($given, ',') && str_contains($q['control'], 'studiopolynomial')) {
            $stored = $engine->getState()['stuanswers'][1];
            $_POST = ['qn0'=>$stored];
            $replay = quiet(static fn() => stemStudioStandalone($DBH, $q, $seed, true)->scoreQuestion(0));
            if ($stored !== $given || $replay['raw'] !== $grade['raw']) {
                throw new RuntimeException('Rescoring changed the answer or grade');
            }
        }
        $_POST = [];
        if (!empty($grade['errors']) || (float)($grade['raw'][0] ?? -1) !== (float)$want) {
            throw new RuntimeException("Unexpected V2 polynomial score for [$given] at seed $seed");
        }
        ++$scores;
    }
};
foreach ([
    ['f(t)=t^2+1; find f(2x)', 'x', '4x^2+1',
        ['(2x)^2+1', '1+4×x²', '4*x^(2)+1', '.5(8x^2+2)', '(12x^2+3)/3'],
        ['4X^2+1', '4x^2+1.00000000000000000001', '4x^2+.999999', '(4x^2+1)x/x',
         '4x^2+1,', '4x^2+0 1', "4x^2+0\t1", "4x^2+0\x001", '4x^2+x^0',
         '4x^2+1+0y', '4x^2+1+sin(0)', '']],
    ['h(q)=2q^2-1; find h(3a-1)', 'a', '18a^2-12a+1',
        ['2(3a-1)^2-1', '1-12a+18a^2', '(36a²-24a+2)÷2'],
        ['1 8a^2-12a+1', '18a^2-12a+1+1/999999', '(2(3a-1)^2-1)a/a']],
    ['p(w)=-w^2; find p(2t+3)', 't', '-4t^2-12t-9',
        ['-(2t+3)^2', '−9−12⋅t−4t²'], ['(-2t-3)^2', '-4t^2-12t-9.000001']],
    ['g(t)=t^6; find g(z-1)', 'z', 'z^6-6z^5+15z^4-20z^3+15z^2-6z+1',
        ['(z-1)^6', '(1-z)⁶', '((z-1)^2)^3'], ['(z-1)^7', '(z-1)^6+1/1000000']],
] as [$source, $variables, $expression, $good, $bad]) {
    $item = compact('variables', 'expression') + ['type'=>'numfunc', 'worksheetImport'=>true, 'points'=>1,
        'prompt'=>'Evaluate each function. '.$source];
    $q = stemStudioCompileQuestion($item, true);
    if (!str_contains($q['control'], 'studiopolynomial')) throw new RuntimeException('Missing exact scoring');
    foreach ([$expression, ...$good] as $answer) $native($q, $answer, 1);
    foreach ($bad as $answer) $native($q, $answer, 0);
    unset($item['worksheetImport']);
    $ordinary = stemStudioCompileQuestion($item, true);
    if (str_contains($ordinary['control'], 'studiopolynomial')) throw new RuntimeException('Changed ordinary scoring');
    $native($ordinary, $expression, 1);
    // The same near miss above still falls within V2's ordinary tolerance.
    if ($variables === 'x') $native($ordinary, '4x^2+.999999', 1);
}
if ($engineNoise !== '') throw new RuntimeException('V2 polynomial engine output: '.$engineNoise);
echo "$checks exact polynomial comparisons and $scores native scores passed.\n";
