<?php
// Local inventory, native grader, teacher trials and paper. No configured site or model.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function reducedAssert(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($why);
}
function reducedScore(array $item,array $compiled,string $response,int $expected): void {
    global $DBH;
    $post=['qn0'=>$response];
    $_POST=$post;
    $r=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    reducedAssert(empty($r['errors']) && (float)$r['raw'][0]===(float)$expected,'Wrong native score for '.$response);
    $trial=stemStudioTrial($DBH,$item,$post,true);
    reducedAssert(($trial['parts'][0]['credit']??null)!==null && (float)$trial['parts'][0]['credit']===(float)$expected,
        'Wrong teacher trial score for '.$response);
}

$plain='Simplify 1/2 + 1/3. Enter a reduced fraction.';
$format=null;
foreach ([
    [$plain,'5/6', ['(5)/(6)','+5/6','(5/6)','5 / 6','(-5)/(-6)'],
        ['10/12','(15)/(18)','0.833333333333333','5.0/6','5.00000000000001/6','5/6.000000000000001',
            '5/(2*3)','5/6+0','1/2+1/3','5/0','5/6*x/x','5/6/1','500000000001/600000000000','5/7','6/5','-5/6','5/','']],
    ['Calculate 1/6 − 1/2. Give your answer as a fraction in lowest terms.','-1/3',
        ['−1/3','(-1)/(3)','-(1/3)','1/(-3)','-((1)/(3))'], ['1/3','-2/6','-0.333333333333333','-1/(1+2)']],
    ['Enter a reduced fraction: 7/8 + 1/2','11/8',['(11)/(8)'],['22/16','1 3/8','1.375']],
    ['(-5/6) × (-3/5). Write your answer as a reduced fraction.','1/2',['(1)/(2)'],['-1/2','15/30','0.5']],
    ['Simplify 1/2 ÷ (-3/4). Enter a reduced fraction.','-2/3',['2/−3','(-2)/3'],['-4/6','-2/3+0']],
    ['Evaluate 1 + 1/999. Write the result as a fraction in simplest terms.','1000/999',
        ['(1000)/(999)'],['2000/1998','100000001/99900001','1000000000/999000000']],
] as [$prompt,$key,$valid,$invalid]) {
    reducedAssert(implode('/',stemStudioFractionProblem(stemStudioPlainProblem($prompt))??[])===$key,'Wrong rational calculation for '.$prompt);
    $draft=['questions'=>[stemStudioInventoryQuestion(['label'=>'5','directions'=>'','prompt'=>$prompt,
        'parts'=>[],'kind'=>'none','box'=>[],'owner'=>0,'settings'=>'','responses'=>[['kind'=>'value','box'=>[]]]],1,'Lab',null)]];
    stemStudioCompleteKeys($draft);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $item=$draft['questions'][0];
    reducedAssert($item['prompt']===$prompt && ($item['expression']??'')===$key &&
        !empty($item['verified']) && empty($item['approved']),'Lost imported fraction for '.$prompt);
    $q=stemStudioCompileQuestion($item,true);
    $check=stemStudioCheckDraft($DBH,$draft,true)[0];
    reducedAssert(($check['scoredParts']??0)===1 && $check['seeds']===[7,99,4242],'Preflight failed');
    reducedAssert(preg_match('/^\$requiretimes = "(.+)"$/m',$q['control'],$m)===1,'Missing syntax check');
    $format??=$m[1];
    reducedAssert($m[1]===$format && $format===stemStudioPercentFractionFormat(),'Syntax check must be independent of the answer');
    foreach ([$key,...$valid] as $response) reducedScore($item,$q,$response,1);
    foreach ($invalid as $response) reducedScore($item,$q,$response,0);
    if ($prompt===$plain) {
        $view=stemStudioRender($DBH,$q,7,true,false);
        $images=[];
        foreach ([$view['html'],stemStudioWorksheetHtml($view['html'],false,$images)] as $html) {
            reducedAssert(str_contains($html,'one fraction a/b') && !preg_match('~5/6|regex:|requiretimes|abstolerance~',$html),
                'Missing directions or private key in student output');
        }
    }
}

$original=['worksheetImport'=>true,'type'=>'numfunc','variables'=>'x','expression'=>'5/6','points'=>1,'prompt'=>$plain];
foreach ([
    ['expression'=>'10/12'],['expression'=>'5/7'],['expression'=>'5.0/6'],['expression'=>'5/6+0'],['expression'=>'(5)/(6)'],
    ['tolerance'=>'0.1'],['domainmin'=>'-1'],['variables'=>'x,y'],['type'=>'number','number'=>'0.833333333333333'],
    ['prompt'=>'Simplify 1/2 + 1/3. Enter a reduced fraction. Explain why.'],
    ['prompt'=>'1/2 + 1/2. Enter a reduced fraction.','expression'=>'1/1'],
    ['prompt'=>'1/2 - 1/2. Enter a reduced fraction.','expression'=>'0/1'],
    ['prompt'=>'1/2 ÷ 0. Enter a reduced fraction.'],['prompt'=>'1/2 + 1/3 + 0. Enter a reduced fraction.'],
    ['prompt'=>'1/2 + 1/3. Enter a fraction in lowest terms with a positive denominator.'],
    ['prompt'=>'1/997 + 1/991. Enter a reduced fraction.'],['prompt'=>'1/2 + 1/3. Give your answer in lowest terms and round.'],
    ['prompt'=>'1/2 + 1/₃. Enter a reduced fraction.'],
    ['type'=>'multipart','prompt'=>'Enter a reduced fraction.','parts'=>[
        ['prompt'=>'1/2 + 1/3']+$original,['prompt'=>'1/2 - 1/3','expression'=>'1/6']+$original],'points'=>2],
] as $edit) {
    $q=$edit+$original;
    stemStudioRecordCheck($q,'blind');
    reducedAssert(empty($q['verified']) && stemStudioVerification($q)===null,'An old signature overrode the form constraint');
    try {stemStudioCompileQuestion($q,true);}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Missing review requirement');
}
foreach ([['prompt'=>'1/2 + 1/3'],['worksheetImport'=>false]] as $edit) {
    $item=$edit+$original;
    $q=stemStudioCompileQuestion($item,true);
    reducedAssert(!str_contains($q['control'],'sameform'),'Changed existing expression rules');
    reducedScore($item,$q,'10/12',1);
}
echo "$checks reduced-fraction import, grading, trial and review checks passed.\n";
