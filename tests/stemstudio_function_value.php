<?php
// Direct exact-arithmetic checks, independent of any supplied worksheet key.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/worksheetfunctionvalue.php';

$checked=0;
$check=static function (string $body,?array $expected) use (&$checked): void {
    $actual=stemStudioAdditionalFunctionValue($body);
    if ($actual!==$expected) throw new RuntimeException('Function value mismatch for '.$body.
        ' expected '.json_encode($expected).' got '.json_encode($actual));
    ++$checked;
};
foreach ([
    '\(g(t)=|2t+3|+5\); find \(g(-4)\)'=>[10,1,'g(-4)'],
    'f(x)=-2|x|; find f(-3)'=>[-6,1,'f(-3)'],
    'F(r) = - | -3r + 2 | + 4, evaluate F(2).'=>[0,1,'F(2)'],
    '\(H(t)=\left|t-2\right|+4\): calculate \(H(-1)\)?'=>[7,1,'H(-1)'],
    'g(Z) = 3 | 4 − 2Z | − 13; Find g(−3)'=>[17,1,'g(-3)'],
    'h(y)=|-y-3|-8; calculate h(-3)'=>[-8,1,'h(-3)'],
    'M(b) = +4|−2+b|; find M(+7)'=>[20,1,'M(7)'],
    'f(x) = |9999x+9999|; find f(9999)'=>[99990000,1,'f(9999)'],
    '\(f(x)=-3\cdot 5^{-x+2}-1\); find \(f(4)\)'=>[-28,25,'f(4)'],
    '\(w(n)=-2\cdot 2^{2n}+1\); Find \(w(-1)\)'=>[1,2,'w(-1)'],
    'f(x)=2^x; find f(-3)'=>[1,8,'f(-3)'],
    'f(x)=-2^x; find f(2)'=>[-4,1,'f(2)'],
    'f(x)=-2^x; find f(-2)'=>[-1,4,'f(-2)'],
    'g(t)=3^t; find g(-2)'=>[1,9,'g(-2)'],
    'g(t) = 3^t-2; find g(2)'=>[7,1,'g(2)'],
    'g(t) = 3^{t-2}; find g(2)'=>[1,1,'g(2)'],
    'g(t) = -2 * 3^(t - 2) + 5; find g(0)'=>[43,9,'g(0)'],
    '\(p(t) = 6×4^{2-t}-1\), evaluate \(p(4)\).'=>[-5,8,'p(4)'],
    'h(x) = -3\cdot5^{-x+2} - 1; find h(2)'=>[-4,1,'h(2)'],
    'g(t) = 9 * 3^t - 1; find g(-2)'=>[0,1,'g(-2)'],
    '\(P(X) = 2^{−3X−1} + 2\); calculate P(−2)'=>[34,1,'P(-2)'],
    'p(r)=2^r; find p(29)'=>[536870912,1,'p(29)'],
    'p(r)=2^r; find p(-29)'=>[1,536870912,'p(-29)'],
    'k(q)=10^q+1234; find k(-8)'=>[123400000001,100000000,'k(-8)'],
] as $body=>$expected) $check($body,$expected);

// Combinations with negative, zero and positive arguments. The rows are
// evaluated independently of the expression parser and its linear helper.
foreach ([
    ['-3',13,-30,1],['-2',9,-14,1],['-1',5,-6,1],['0',1,-2,1],
    ['1',-3,0,1],['2',-3,1,1],['3',1,3,2],['4',5,7,4],
] as [$x,$abs,$n,$d]) {
    $check("v(t) = 2|3-2t| - 5; find v($x)",[$abs,1,"v($x)"]);
    $check("v(t) = -2 * 2^{1-t} + 2; find v($x)",[$n,$d,"v($x)"]);
}

foreach ([
    // Other question types, variable/constant collisions and scope errors.
    'f(x)=2x^2-3; find f(2)', 'g(x)=3x; find g(2)', 'f(x)=x^3; find f(2)',
    'x(x)=|x|; find x(2)', 'i(x)=|x|; find i(2)', 'f(E)=2^E; find f(2)',
    'f(i)=2^i; find f(2)', 'e(x)=2^x; find e(2)', 'I(x)=|x|; find I(2)',
    'f(t)=|2x|; find f(1)', 'f(t)=|t+x|; find f(1)', 'F(t)=2^t; find f(2)',
    'f(T)=2^t; find f(2)', 'f(x)=2^x; find g(2)', 'f(x)=2^x; find f(t)',
    'f(x)=2^x; find f(2) or f(3)', 'f(x)=2^x; find f(2) to the nearest tenth.',
    'f(x)=2^x; find f(2) = 4', 'f(x)=|x|; find f(-2). Explain.',
    'f(x)=2^x; find f(2) + 3', 'f(x)=2^x; find f(2) cm', 'f(x)=|x|; find f(-2)%',
    'Evaluate each function. f(x)=2^x; find f(1)', 'f(x)=2^x; find f(1); find f(2)',
    // Preserve fence boundaries, spaces between digits, command names and signs.
    '\(f(x)=2^x; find f(2)', 'f(x)=2^x\); find f(2)', 'f(x)=2^x; find \(f(2)',
    'f(x)=2^x; find f(2)\)', '\(f(x)=2\)\(^x\); find f(2)',
    'f(x)=\(2^x\); find f(2)', '\(f(x)=2^(x+1)\); find f(2)',
    '\(f(x)=\left|x|\); find f(2)', '\(f(x)=|x\right|\); find f(2)',
    'f(x)=2 3^x; find f(2)', 'f(x)=2^x; find f(1 2)', 'f(x)=|2 4x|; find f(2)',
    'f(x)=2^{x+2 1}; find f(2)', 'f(x)=2^x+1 1; find f(2)',
    'f(x)=2\c dot 3^x; find f(2)', 'f(x)=2\cdotted3^x; find f(2)',
    'f(x)=2\times3^x; find f(2)', 'f(x)=2**3^x; find f(2)', 'f(x)=2x3^x; find f(2)',
    'f(x)=2*|x|; find f(2)', 'f(x)=|2*x|; find f(2)', 'f(x)=2^{2*x}; find f(2)',
    'f(x)=--2^x; find f(2)', 'f(x)=2^-x; find f(2)', 'f(x)=2^x+-1; find f(2)',
    'f(x)=2^{x--3}; find f(2)', 'f(x)=2*−3^x; find f(2)', 'f(x)=2^x; find f(--2)',
    'f(x)=2₃^x; find f(2)', 'f(x)=2^x; find f(02)', 'f(x)=2^x; find f(2.0)',
    // Nonlinear/ambiguous operands and values exceeding the integer limits.
    'f(x)=|x|+|x|; find f(2)', 'f(x)=||x||; find f(2)', 'f(x)=|x+|; find f(2)',
    'f(x)=|x|x; find f(2)', 'f(x)=|x²|; find f(2)', 'f(x)=|0x+2|; find f(2)',
    'f(x)=0^x; find f(-2)', 'f(x)=(-2)^x; find f(2)', 'f(x)=2^x^2; find f(2)',
    'f(x)=2^2x; find f(2)', 'f(x)=2^{x²}; find f(2)', 'f(x)=2^{2x; find f(2)',
    'f(x)=2^{x}+3^x; find f(2)', 'f(x)=2^x; find f(-30)', 'f(x)=10^x; find f(9)',
    'f(x)=2^{9999x}; find f(9999)', 'f(x)=9999*10^x; find f(8)',
    'f(x)=9999|9999x|; find f(-9999)', 'f(x)=|x|; find f(10000)',
    'f(x)=2^x; find f(2)'."\n", "f(x)=2^x;\0 find f(3)", str_repeat(' ',301).'f(x)=|x|; find f(2)',
] as $body) $check($body,null);
echo "Exact function values passed $checked checks.\n";
