<?php
// Offline display contract. The caller retains the source for grading.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetintexpression.php';

$checks=0;
$check=static function (string $input,string $expected,?int $value) use (&$checks): void {
    ++$checks;
    $display=stemStudioIntegerDisplay($input);
    if ($display!==$expected || stemStudioIntegerDisplay($display)!==$display ||
        stemStudioIntegerExpression($input)!==$value || stemStudioIntegerExpression($display)!==$value) {
        throw new LogicException('Integer display mismatch '.json_encode([$input,$expected,$display],
            JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE));
    }
};

foreach ([
    ['Evaluate each expression. 5⁴','Evaluate each expression. 5⁴',625],
    ['Evaluate each expression. −2³ + 4 · (−5) ÷ 2','Evaluate each expression. −2³ + 4 × (−5) ÷ 2',-18],
    ['**Calculate**: \( 2^{12} ÷ (-4) \)','Calculate: 2¹² ÷ (−4)',-1024],
    ["**Evaluate each expression.**\n−2 ⋅ (5 − 7) + 1","Evaluate each expression.\n−2 × (5 − 7) + 1",5],
    ["**EVALUATE:**\r\n\\(−2^2 + 7\\)","EVALUATE:\r\n−2² + 7",3],
    ['**Calculate** \(3 * -4\)','Calculate 3 × −4',-12],
    ['Calculate -3 * -2^2','Calculate −3 × −2²',12],
    ['Evaluate -(−3)^{2}','Evaluate −(−3)²',-9],
    ['Calculate (-2) ^ {2}','Calculate (−2)²',4],
    ['Calculate 2^10 - 2^{10}','Calculate 2¹⁰ − 2¹⁰',0],
    ['Evaluate \(2¹²\)','Evaluate 2¹²',4096],
    ['Evaluate (−1) ^99','Evaluate (−1)⁹⁹',-1],
    ['Calculate 7-(-3)-2','Calculate 7−(−3)−2',8],
    ['Evaluate each expression. −5 − −3 + 2','Evaluate each expression. −5 − (−3) + 2',0],
    ['Calculate 2 + 3 − −2 − −7','Calculate 2 + 3 − (−2) − (−7)',14],
    ['Calculate 2 − −3^2','Calculate 2 − (−3²)',11],
    ['Evaluate (2 − −3²)^2','Evaluate (2 − (−3²))²',121],
    ['**Evaluate** \(9 − −8^{2} ÷ 4\)','Evaluate 9 − (−8²) ÷ 4',25],
    ['Calculate 0 − −0','Calculate 0 − (−0)',0],
    ['Evaluate 2 − −1^0','Evaluate 2 − (−1⁰)',3],
    ['Calculate (−3 · 2³)²','Calculate (−3 × 2³)²',576],
    ['Evaluate (3^4)^2','Evaluate (3⁴)²',6561],
    ['Evaluate -(2³)^2','Evaluate −(2³)²',-64],
    ['Calculate ((−2)^2)^3','Calculate ((−2)²)³',64],
    ['Evaluate +2*(-3) + 6','Evaluate +2×(−3) + 6',0],
] as $row) $check(...$row);

// Extra display parentheses must not push a valid expression past the
// evaluator's nesting or token bounds.
$deep='Calculate '.str_repeat('(',12).'2 − −3'.str_repeat(')',12);
$check($deep,$deep,5);
$long='Evaluate 1'.str_repeat(' − −1',31);
$check($long,$long,32);

foreach (['⁰','¹','²','³','⁴','⁵','⁶','⁷','⁸','⁹'] as $n=>$power) {
    $value=[1,2,4,8,16,32,64,128,256,512][$n];
    $check('Evaluate -2^'.$n,'Evaluate −2'.$power,-$value);
    $check('Calculate \((-2)^{'.$n.'}\)','Calculate (−2)'.$power,$n%2?-$value:$value);
}

// No repair, trimming, replacement or joining spans when intent is unclear.
foreach ([
    '', '  Evaluate 1\(2+3\)  ', 'Evaluate \(2\)\(3\) + 4', 'Calculate \(12 + 3', 'Calculate 12 + 3\)',
    '**Evaluate**: \(2^12\)', 'Evaluate \(12 x -3\)', 'Calculate 7X6', 'Evaluate \(7 \times 6\)',
    'Calculate 2 * x', 'Evaluate 2₃ + 4', 'Calculate 2**4', 'Evaluate 2^2^3', 'Calculate 2^(3)',
    'Evaluate 2--3', 'Calculate 3 + −4', 'Evaluate 2 - -3', 'Calculate 2 − -3', 'Calculate 2 − −3²^2',
    'Calculate (2^3)^2^2', 'Evaluate 8 ÷ 2(2 + 2)', 'Calculate (2³ − 8)⁰',
    '**Evaluate 3*4**', 'Evaluate **3*4**', 'Evaluate $2^3$', 'Calculate 4/2', 'Calculate 3 ÷ 2',
    'Evaluate 0^0', 'Evaluate 2^30', 'Calculate -7', 'Evaluate -4 * 2 = ___', 'Evaluate -4 * 2. Explain.',
    "Evaluate 1 + 2\n-3", "Evaluate 2+\xff3", 'Calculate '.str_repeat(' ',512).'-2^2'
] as $input) $check($input,$input,null);

// Compile the same source as an imported and a hand-authored problem. A
// synthetic teacher decision isolates presentation from automatic approval.
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$import=['worksheetImport'=>true,'approved'=>true];
$source='**Calculate**: \( -2^2 + 4 \)';
$part=['type'=>'number','prompt'=>$source,'number'=>'0','tolerance'=>'0','points'=>1];
// An imported number box also refuses a dollar sign, which is scoring, and is
// marked for a teacher suggestion, which is neither scoring nor display.
$withoutMoney=fn(string $control): string => preg_replace('/\n(?:loadlibrary\("stemstudioquantity"\)\n)?'.
    'if \(stemstudiodollarsign\(getstuans\(\$stuanswers,\$thisq(?:,\d+)?\)\)\) \{\n'.
    '    \$overridescore(?:\[\d+\])? = 0\n\}/','',preg_replace('/\n\$stemmeaning\[\d+\] = .*$/m','',$control));
$imported=stemStudioCompileQuestion($part+$import,true);
$authored=stemStudioCompileQuestion($part,true);
if (!str_contains($imported['text'],'Calculate: −2² + 4') ||
    !str_contains(html_entity_decode($authored['text']),$source) || $part['prompt']!==$source ||
    $withoutMoney($imported['control'])!==$authored['control'] ||
    stemStudioCompilePart(['type'=>'essay','prompt'=>$source],true)['prompt']!==$source) {
    throw new LogicException('Only the imported number display should change.');
}
$other=['type'=>'number','prompt'=>'Calculate 4 * (-3)','number'=>'-12','tolerance'=>'0','points'=>2];
$group=['type'=>'multipart','prompt'=>'In order.','points'=>3,'parts'=>[$part,$other]];
$compiled=stemStudioCompileQuestion($group+$import,true);
if (!str_contains($compiled['text'],'Calculate: −2² + 4') || !str_contains($compiled['text'],'Calculate 4 × (−3)') ||
    $withoutMoney($compiled['control'])!==stemStudioCompileQuestion($group,true)['control']) {
    throw new LogicException('Imported parts should retain their own prompt, key and weight.');
}
echo "$checks integer display cases and compiler scope checks passed.\n";
