<?php
// Exact polynomial composition, independent of the importer and gradebook.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/worksheetpolysubstitution.php';

$total=0;
$check=static function(bool $ok,string $case) use (&$total): void {
    if (!$ok) throw new RuntimeException('Function substitution failed for '.$case);
    ++$total;
};
$heading='Evaluate each function. ';
// Hand-expanded polynomials. Coefficient index zero is the constant term.
$cases=[
    [$heading.'f(t)=3t^2-2t+4; find f(2x)','x',[4,-4,12,0,0,0,0],'12x^2-4x+4','4 − 4x + 12x²'],
    [$heading.'f(t)=3t^2-2t+4, evaluate f(x-1)','x',[9,-8,3,0,0,0,0],'3x^2-8x+9','\(9 + 3x^{2} - 8x\)'],
    [$heading.'f(x)=x^3+1; find f(x-2)','x',[-7,12,-6,1,0,0,0],'x^3-6x^2+12x-7','x³ - 6*x² + 12*x − 7'],
    [$heading.'f(t)=t^3-t^2; find f(-3a)','a',[0,0,-9,-27,0,0,0],'-27a^3-9a^2','\(-9a^{2}-27\cdot a^{3}\)'],
    [$heading.'f(t)=t^3-t^2; find f(r^2)','r',[0,0,0,0,-1,0,1],'r^6-r^4','−r⁴+r⁶'],
    ["**Evaluate each function.**\r\n".'\(h(y)=y²−4y+3\), Find \(h(3−a)\).',
        'a',[0,-2,1,0,0,0,0],'a^2-2a','\[a^2−2a\]'],
    ['**Evaluate each function**: g(s) = -s+4, Calculate g(-b+1)?',
        'b',[3,1,0,0,0,0,0],'b+3','$3+b$'],
    ['Evaluate each function: p(r) = 3*r^2 + 2*r + 1; find p(−2a³ + 4)',
        'a',[57,0,0,-52,0,0,12],'12a^6-52a^3+57','57+12×a^6−52·a³'],
    [$heading.'\(s(z)=2\cdot z^{2}+1\); find \(s(r^2+2r)\)',
        'r',[1,0,8,8,2,0,0],'2r^4+8r^3+8r^2+1','1+8r²+2r⁴+8r³'],
    [$heading.'q(t)=t^6; evaluate q(x-1)',
        'x',[1,-6,15,-20,15,-6,1],'x^6-6x^5+15x^4-20x^3+15x^2-6x+1','x⁶−6x⁵+15x⁴−20x³+15x²−6x+1'],
    [$heading.'f(x)=-x²+1; find f(-x)','x',[1,0,-1,0,0,0,0],'-x^2+1','1-x²'],
    [$heading.'a(t)=999999t-999999; calculate a(s)',
        's',[-999999,999999,0,0,0,0,0],'999999s-999999','−999999+999999*s'],
];
foreach ($cases as $i=>[$source,$variable,$coefficients,$expression,$alternate]) {
    $proof=stemStudioSubstitutionProof($source);
    $check($proof===compact('variable','coefficients','expression'),"proof $i");
    foreach ([$expression,$alternate,'\('.$expression.'\)'] as $answer)
        $check(stemStudioSubstitutionMatches($answer,$proof),"equivalent $i $answer");
    foreach ([strtoupper($expression),str_replace($variable,'z',$expression),$expression.'+1',
        $expression.'+0.00000001','('.$expression.')/1','Answer: '.$expression,$expression.' or 0'] as $answer)
        $check(!stemStudioSubstitutionMatches($answer,$proof),"incorrect $i $answer");
    $check(stemStudioSubstitutionProof($source.' Explain your reasoning.')===null,"extra instruction $i");
}

foreach ([
    // One declaration, one matching call and exactly one argument symbol.
    'f(t)=2t; find f(4)', 'f(t)=t^2; find f(-3)', 'f(t)=4; find f(x)',
    'f(t)=t-t+1; find f(x)', 'f(t)=t; find f(x-x+4)', 'f(t)=t; find f(0x)',
    'f(t)=2x; find f(x)', 'f(t)=t+x; find f(a)', 'f(t)=t; find f(x+y-y)',
    'f(t)=t; find f(f)', 'g(g)=g; find g(a)', 'f(t)=t; find g(x)', 'f(t)=t; find F(x)',
    'i(t)=t; find i(x)', 'f(i)=i; find f(x)', 'e(t)=t; find e(x)', 'f(t)=t; find f(e)',
    'f(t)=t; find f(i)', 'f(t)=t; find f(pi)', 'f(t)=t; find f(x), f(y)',
    'f(t)=t, g(x)=2x; find f(x)', 'f(t)=t; find f(g(x))', 'f(t)=t; find f(x)+1',
    'f(t)=t; find f(x) = x', 'f(t)=t; find f(x) cm', 'f(t)=t; find f(x) and simplify',
    // No joining separate math fragments, missing grouped operands or numbers.
    '\(f(t)=t\)\(+1\); find f(x)', 'f(t)=t; find \(f(x\)\(+1)\)',
    'f(t)=t; find f(\(2\)\(x\))', '\(f(t)=t; find f(x)', 'f(t)=t; find f(x)\)',
    '\(f(t)=t\); find \(f(x)', 'f(t)=t; find f(2 3x)', 'f(t)=1 2t; find f(x)',
    'f(t)=2\cdott; find f(x)', 'f(t)=2t; find f(\frac{x}{2})', 'f(t)=t/2; find f(x)',
    'f(t)=t; find f(x/2)', 'f(t)=t; find f(x^-1)', 'f(t)=t; find f(x^0)',
    'f(t)=t; find f(x²³)', 'f(t)=t; find f(x₂)', 'f(t)=t; find f(x^2^2)',
    'f(t)=t; find f(x--2)', 'f(t)=t; find f(-+x)', 'f(t)=t; find f(x+)',
    'f(t)=t; find f(2*x*3)', 'f(t)=t; find f(2x3)', 'f(t)=t; find f(2(x+1))',
    'f(t)=t; find f(2.5x)', 'f(t)=2t; find f(|x|)', 'f(t)=2^t; find f(x)',
    // Valid algebra can still be beyond this exact, bounded path.
    'f(t)=t^7; find f(x)', 'f(t)=t^2; find f(x^4)', 'f(t)=t^3; find f(x^3)',
    'f(t)=1000000t; find f(x)', 'f(t)=999999t; find f(2x)', 'f(t)=t^6; find f(100x)',
    'f(t)=999999t+1; find f(x+1)', 'f(t)=999999t+t; find f(x)',
    'f(t)=t; find f('.str_repeat('x+',100).'x)', "f(t)=t;\0 find f(x)",
] as $body) $check(stemStudioSubstitutionProof($heading.$body)===null,"unsupported $body");
foreach (['', 'Example: '.$cases[0][0], '**'.$cases[0][0], str_repeat(' ',501).$cases[0][0],
    'f(t)=3t²; find f(2x)'] as $body) $check(stemStudioSubstitutionProof($body)===null,'scope '.$body);

$proof=stemStudioSubstitutionProof($cases[0][0]);
foreach (['','\(12x^2\)\(-4x+4\)','\(12x^2-4x+4','1 2x²-4x+4','3(2x)^2-2(2x)+4',
    'f(2x)=12x²-4x+4', '12x²-4x+4+y-y', '12x²-4x+4 or 12x²-4x+4',
    '12x^2--4x+4','12x₀²-4x+4','12x^2-4x+4.',str_repeat(' ',201).$proof['expression']]
    as $answer) $check(!stemStudioSubstitutionMatches($answer,$proof),'bad response '.$answer);
foreach ([[], ['expression'=>'wrong']+$proof, ['coefficients'=>[4,-4,12]]+$proof] as $invalid)
    $check(!stemStudioSubstitutionMatches($proof['expression'],$invalid),'broken proof');
echo "Polynomial substitution passed $total checks.\n";
