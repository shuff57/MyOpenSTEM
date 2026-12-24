<?php
// Exercise the real worksheet editor suggestion, verification, save,
// teacher trial, and native assessment against the same sample answers.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

function combinedCheck(bool $ok,string $case): void {
    if (!$ok) throw new RuntimeException($case);
}
$base=['type'=>'numfunc','points'=>3,'variables'=>'x','worksheetImport'=>true,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
$scores=0;
$trials=0;
$examples=[
    ['Simplify:3x+2x-3.','x','5x-3',['5x-3','-3+5*x','x*5-3','5.0(x)-3'],
        ['3x+2x-3','(2+3)x-3','5x-3*1','5x-3.00000000001','5x-3+0','5x-3+x-x','5x-3+0y']],
    ["Combine  like terms: 2x² + 3x².",'x','5x²',['5x^2','5*x^(2)','5x²'],
        ['5x*x','5x^1*x','(2+3)x^2','5x^(1+1)','2x^2+3x^2','(x*1)^2*5']],
    ['Simplify each sum. (x-2)+(1-x).','x','-1',['-1','(-1)'],['-2+1','-1+x-x','1-2','0']],
    ['Simplify: (x+3)*(x-3).','x','x^(2)-9',['x²-9','-9+(x^2)'],
        ['(x-3)*(x+3)','x^2-3^2','x^2-9*1','x^2+3x-3x-9']],
    ['Simplify: (x+1)*2x-x.','x','x^2*2+x',['2x^2+x','x+x^2*2'],['x*(2x+1)','2x*x+x']],
    ['Simplify each expression. `3x-3x`.','x','0',['0','0.0'],['3x-3x','0x','0*x','1-1','x-x']],
    ['Multiply and simplify, if necessary. -2y(3y-2).','y','−6y²+4·y',['-6y^2+4y','4*y-6y^2'],
        ['-2y(3y-2)','-6x^2+4x','-6y*y+4y','4y-6y^2+0']],
    ['Distributive Property. Simplify: 2(x-y)+4x-y.','y, x','6×x-3y',['6x-3y','-3y+6*x'],
        ['2(x-y)+4x-y','6x-3x','-3y+6x+0x']],
    ['Simplify: \(3\cdot x^{3}+2\times x^{3}-3\).','x','5x^3-3',['5*x³-3','-3+5x^3'],
        ['x^3*5-1*3','x^3*5-2-1','5x^(3*1)-3']],
    ['Simplify: 3x^3(2x^3-1)+x^3.','x','6x⁶−2x³',['6x^6-2x^3','-2x^3+6x^6'],
        ['3x^3(2x^3-1)+x^3','6x^6-3x^3+x^3','6x^6-2x^2*x']],
];
foreach ($examples as [$prompt,$variables,$expression,$good,$bad]) {
    $item=compact('prompt','variables','expression')+$base;
    $before=stemStudioExpressionOptions($item);
    combinedCheck(!empty($before['notice']) && ($before['suggestion']['prompt']??null)===$prompt.' '.STEM_STUDIO_COMBINE_DIRECTION,
        "Missing or incorrect suggestion on $prompt");
    combinedCheck(!stemStudioVerifiedArithmetic($item),"Automatic approval before opt-in on $prompt");
    $item['prompt']=$before['suggestion']['prompt'];
    $item=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    combinedCheck(stemStudioVerifiedArithmetic($item) && stemStudioExpressionOptions($item)['notice']==='',
        "Correct form did not survive reopening $prompt");
    $q=stemStudioCompileQuestion($item,true);
    combinedCheck(str_contains($q['control'],'sameform') && str_contains($q['text'],'Omit zero terms'),"Missing form hint $prompt");
    foreach ([1=>$good,0=>[...$bad,'']] as $want=>$answers) foreach ($answers as $answer) {
        foreach ([7,99,4242] as $seed) {
            mt_srand($seed);
            $_POST=['qn0'=>$answer];
            $grade=stemStudioStandalone($DBH,$q,$seed,true)->scoreQuestion(0);
            $_POST=[];
            combinedCheck(empty($grade['errors']) && (float)$grade['raw'][0]===(float)$want,
                "Unexpected credit for [$answer] at $seed on $prompt");
            ++$scores;
        }
        $trial=stemStudioTrial($DBH,$item,['qn0'=>strtr($answer,'xy','XY')],true);
        combinedCheck(($trial['parts'][0]['credit']??null)===(float)$want,"Trial disagreement [$answer] on $prompt");
        ++$trials;
    }
}

$valid=['prompt'=>"Simplify: 3x+2x-3. Use  integer coefficients\nand powers.",'expression'=>'5x-3']+$base;
combinedCheck(stemStudioVerifiedArithmetic($valid),'Line break dropped the requested form.');
$unsafe=[
    ['variables'=>'x,x'],['variables'=>'x,y'],['variables'=>'y'],['expression'=>'x+4x-3'],
    ['expression'=>'5x-2'],['expression'=>'5x-3+0'],['expression'=>'5x-3*1'],['expression'=>'5x^1-3'],
    ['domainmin'=>'0','domainmax'=>'10'],['tolerance'=>'0.01'],['prompt'=>$valid['prompt'].' Show work.'],
    ['prompt'=>'Simplify: 3\cdotx+2x-3.'],['prompt'=>'Simplify: 3x+2\timesx-3.'],
    ['prompt'=>'Simplify: \(3\cdotx+2x-3\).'],['prompt'=>'Simplify: 3x+2x-3 when x is 5.'],
    ['prompt'=>'Simplify: 3x+2x-3. Factor completely.'],['prompt'=>'Simplify: 3x+2x-3+1 0-10.'],
    ['prompt'=>'Simplify: 3x+2x-3+xy-xy.','variables'=>'x,y'],['prompt'=>'Simplify: 3x+2x-3+x^7-x^7.'],
    ['prompt'=>'Simplify: 3x+2x-3+(x+y)*(x-y)-(x+y)*(x-y).','variables'=>'x,y'],
];
foreach ($unsafe as $edit) {
    $item=$edit+$valid;
    if (!stemStudioCombinedDirection($item['prompt'])) {
        combinedCheck(stemStudioExpressionOptions($item)['suggestion']===null,'Unsafe suggestion for '.$item['prompt']);
        $item['prompt'].=' '.STEM_STUDIO_COMBINE_DIRECTION;
    }
    $item['approved']=true;
    combinedCheck(!stemStudioCombinedTerms($item) && !stemStudioVerifiedArithmetic($item),'Invalid proof on '.$item['prompt']);
    try {stemStudioCompileQuestion($item,true);}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('A teacher edit dropped form grading on '.json_encode($edit));
}
$ordinary=$valid;
unset($ordinary['worksheetImport'],$ordinary['sourceCheck']);
combinedCheck(!str_contains(stemStudioCompileQuestion($ordinary,true)['control'],'sameform'),'Changed authored grading.');
echo "$scores native scores, $trials teacher trials and ".count($unsafe)." unsupported edits passed.\n";
