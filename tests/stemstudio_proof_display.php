<?php
// Offline presentation tests. The expected strings are student prompts,
// never generated answers. No verification receipt, database or model.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetproofdisplay.php';

$checks=0;
$check=static function(string $source,string $expected) use (&$checks): void {
    ++$checks;
    $display=stemStudioProofDisplay($source);
    if ($display!==$expected || stemStudioProofDisplay($display)!==$display)
        throw new LogicException('Unexpected proof display '.json_encode([$source,$expected,$display],
            JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
};

$numeric=[
    ["Section b:\r\n  **Solve each equation.**\r\n\\(3z-4=2\\)",
        "Section b:\r\n  Solve each equation.\r\n3z−4=2"],
    [" **SOLVE FOR k:**\n  -(k + 2) = -3  "," SOLVE FOR k:\n  −(k + 2) = −3  "],
    ['Solve the following equations (answers as fractions or decimals). \(5x - 4 = -1\)',
        'Solve the following equations (answers as fractions or decimals). 5x − 4 = −1'],
    ["Section C\nSolve the following equations. Some of the problems will have negative, fraction or decimal answers.\n".
        '\(2(3b - 2) = 2b - 1\)',
        "Section C\nSolve the following equations. Some of the problems will have negative, fraction or decimal answers.\n".
        '2(3b − 2) = 2b − 1'],
    ['Solve the equation: \(7-\frac{4z-3}{6}=9\)','Solve the equation: 7−(4z−3)/(6)=9'],
    ['Solve the equation: \(7-\frac{4z+3}{6}=9\)','Solve the equation: 7−(4z+3)/(6)=9'],
    ['Solve each equation. \(2=-\dfrac{-4z−3}{6}+1\)','Solve each equation. 2=−(−4z−3)/(6)+1'],
    ['Solve each proportion: \(\tfrac{2}{-5} = \frac{3}{k}\)','Solve each proportion: (2)/(−5) = (3)/(k)'],
    ['Solve the proportion. -3/4 = x/8','Solve the proportion. −3/4 = x/8'],
    ['Evaluate \(12\) + \(3\)','Evaluate 12 + 3'],
    ['Calculate \(−24\) \div \(-4\)','Calculate (−24) ÷ (−4)'],
    ['Calculate \(13\) \cdot \(+3\)','Calculate 13 × (+3)'],
    ['Evaluate \(2\) - \(−1\)','Evaluate 2 − (−1)'],
    ['**Solve for w**: 3w - 4 = 11','Solve for w: 3w − 4 = 11'],
    ['**Evaluate each function**. n(t)=3t²−1; find n(-2)','Evaluate each function. n(t)=3t²−1; find n(−2)'],
    ['Evaluate each function. \(g(t)=3*t^{4}-t^2-1\); Find \(g(-2)\)?',
        'Evaluate each function. g(t)=3×t⁴−t²−1; Find g(−2)?'],
    ['**Evaluate each function.** \(F(X) = -2 \cdot 3^{-X+2} - 1\), Calculate \(F(-2)\).',
        'Evaluate each function. F(X) = −2 × 3^(−X+2) − 1, Calculate F(−2).'],
    ['Evaluate each function. g(t)=3^{t-2}; find g(2)','Evaluate each function. g(t)=3^(t−2); find g(2)'],
    ['Evaluate each function. g(t)=3^t-2; find g(2)','Evaluate each function. g(t)=3^(t)−2; find g(2)'],
    ['Evaluate each function. f(x) = -2 * 3^(x - 2) + 5; evaluate f(0)',
        'Evaluate each function. f(x) = −2 × 3^(x − 2) + 5; evaluate f(0)'],
    ['Evaluate each function: \(H(t)=\left|t-2\right|+4\): calculate \(H(-1)\)?',
        'Evaluate each function: H(t)=|t−2|+4: calculate H(−1)?'],
    ['Evaluate each function. F(r) = - | -3r + 2 | + 4, evaluate F(2).',
        'Evaluate each function. F(r) = − | −3r + 2 | + 4, evaluate F(2).'],
    ["Section A.\n**Evaluate each expression.**\n\\(2 − −3^2\\)","Section A.\nEvaluate each expression.\n2 − (−3²)"],
];
foreach ($numeric as [$source,$expected]) {
    $proof=stemStudioSolveNumericPrompt($source,$label);
    if (!$proof) throw new LogicException('Missing numeric control '.$source);
    $check($source,$expected);
    // Some new Unicode display spellings are intentionally display only.
    $again=stemStudioSolveNumericPrompt($expected,$other);
    if ($again && ($proof!==$again || $label!==$other)) throw new LogicException('Changed arithmetic '.$source);
}

$symbolic=[
    ['**Evaluate each function**: $g(t)=3*t^{2}-2t+4$; Find $g(a-1)$',
        'Evaluate each function: g(t)=3×t²−2t+4; Find g(a−1)'],
    ['Evaluate each function. \[f(v)=2\times v^2+1\], evaluate \(f(r^2-2r)\).',
        'Evaluate each function. f(v)=2× v²+1, evaluate f(r²−2r).'],
    ["**Evaluate each function.**\r\n".'\(h(x)=-x^3+4\); calculate \(h(-2\cdot a)\)',
        "Evaluate each function.\r\nh(x)=−x³+4; calculate h(−2× a)"],
];
foreach ($symbolic as [$source,$expected]) {
    $proof=stemStudioSubstitutionProof($source);
    if (!$proof || $proof!==stemStudioSubstitutionProof($expected)) throw new LogicException('Changed polynomial '.$source);
    $check($source,$expected);
}

// Unsupported formulas, literals, hyphens, malformed spans and additional
// instructions must all remain byte-for-byte identical.
foreach ([
    'Use the two-step rule. Solve each equation. 2x-1=7',
    'Solve each equation. 2x - 1 = 7. Show step-by-step work.',
    'Solve each equation. **2x-1=7**', '**Solve each equation. 2x** - 1=7',
    'Solve each equation. 3\frac{x-2}{5}=7', 'Solve each equation. \(\frac{x-2}{0}=7\)',
    'Solve each equation. \(2x=1\)\(2\)', 'Solve for x: \(2z - 1=5\)',
    'Solve the proportion. 3/0 = x/-1', 'Evaluate each function. \(f(x)=2^(x-1)\); find \(f(3)\)',
    'Evaluate each function. \(f(t)=t\)\(-2\); Find f(3)', 'Evaluate each function. \(h(x)=2^{-x+2\); Find h(4)',
    'Evaluate each function. h(x)=2^x; find g(-2)', 'Evaluate each function. f(x)=|x-2; Find f(2)',
    'Evaluate each function. f(t)=t^2; find f(x-2) and explain', 'Evaluate each function. g(t)=t^2; find g(2 3x)',
    'Evaluate each function. f(t)=t^2; find f(x-y)', 'Evaluate each function. f(t)=t^2; find f(2*x*3)',
    '  Type the literal string "x-y".  ', "Evaluate 1+\xff2", 'Evaluate 2--3', 'Calculate \(2^12\)',
] as $source) $check($source,$source);

// The compiler owns the display copy. Never rewrite the saved prompt or
// key, or reformat the same text in a teacher's non-imported question.
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
foreach ([[$numeric[4],'number','number','-2.25'],[$symbolic[0],'numfunc','expression','3a^2-8a+9']]
    as [[$source,$expected],$type,$field,$answer]) {
    $part=['type'=>$type,'prompt'=>$source,$field=>$answer];
    $fields=stemStudioCompilePart($part,true);
    if ($fields['prompt']!==$expected || $fields[$field]!==$answer || $part['prompt']!==$source ||
        stemStudioCompilePart($part,false)['prompt']!==$source ||
        stemStudioCompilePart(['type'=>'essay','prompt'=>$source],true)['prompt']!==$source)
        throw new LogicException('Unexpected display scope for '.$type);
}
echo "$checks proof display cases and compiler scope checks passed.\n";
