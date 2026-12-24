<?php
// Run offline from the project root. Use --stress for all 48 sampled squares.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$sample=in_array('--stress',$argv,true) ?
    [1,2,3,4,5,7,8,9,10,12,16,31,32,37,47,50,75,99,111,257,511,512,987,999] : [1,3,99,999];
$checks=0;
$trials=0;
function expansionCheck(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function expansionResponse(array $q,string $answer,int $seed): float {
    global $DBH;
    mt_srand($seed);
    $_POST=['qn0'=>$answer];
    $r=stemStudioStandalone($DBH,$q,$seed,true)->scoreQuestion(0);
    $_POST=[];
    expansionCheck(empty($r['errors']) && count($r['raw'])===1,'Failed to score.');
    return (float)$r['raw'][0];
}
foreach ($sample as $m) foreach ([$m,-$m] as $b) {
    $a=sprintf('%+d',$b);
    $c=2*$b;
    $s=sprintf('%+d',$c);
    $d=$b*$b;
    $prompt="Expand (x$a)^2. Combine like terms and use powers.";
    $answer="x^2{$s}x+$d";
    $item=['type'=>'numfunc','points'=>1,'prompt'=>$prompt,'expression'=>$answer,'variables'=>'x',
        'worksheetImport'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
    $q=stemStudioCompileQuestion($item,true);
    expansionCheck(stemStudioVerifiedArithmetic($item),'Unverified square '.$prompt);
    $positives=[
        $answer,"x^2+$d{$s}x","{$c}x+x^2+$d","{$c}x+$d+x^2","$d+x^2{$s}x","$d{$s}x+x^2",
        "$d+x^(2)$s*x","x^(2)+($c)x+$d","x²{$s}·x+$d","({$c}x)+(x^2+$d)","$d+(x^2{$s}x)",
        "x^2+({$c}x)+$d","$d+x*($c)+x^2","1*x^(2){$s}x+$d","x^2$s.00x+$d.0",
        "x^2{$s}⋅x+$d","(x)^2+$d$s*x","x^(2) $s x + $d","(x^2+$d){$s}x","($d)+x²+($c)*(x)"
    ];
    // This contract explicitly requires powers, integer coefficients and
    // combining like terms. A bare instruction to expand may not require all three.
    $negatives=[
        "(x$a)^2","(x$a)*(x$a)","(x$a)(x$a)","x*(x$s)+$d","(x$s)*x+$d",
        "x^2$s.0000000000000000000001*x+$d","x^2$s*x+$d.00000000000000000001",
        "x^2{$s}x+$d.0000000001","x^2{$s}x+".($d+1),"x^2".sprintf('%+d',$c+1)."x+$d",
        "x^2{$s}x+$d+0x","x^2{$s}x+$d+1-1","x^2{$a}x{$a}x+$d",
        "x^2{$s}x+$d+x-x","x^2{$s}x+$d+x-x+1000*x^(4)-1000*x^(4)",
        "x^2{$s}x+$d+x^(-2)","x^(2.00000000000001)$s*x+$d",
        "x*x{$s}x+$d","x^2{$s}x^1+$d","x^2{$s}x+$d*1","x^2{$s}x*1*1+$d",
        "x^(2*1){$s}x+$d","(1*x)^2{$s}x+$d",''
    ];
    foreach ([0=>$negatives,1=>$positives] as $want=>$values) foreach ($values as $response) {
        foreach ([7,99,4242] as $seed) {
            expansionCheck(expansionResponse($q,$response,$seed)===(float)$want,
                "$prompt · expected $want for [$response] at seed $seed");
            ++$checks;
        }
        if (in_array($response,[$answer,"(x$a)^2","$d+x^2{$s}x","x^2$s.0000000000000000000001*x+$d"],true)) {
            $trial=stemStudioTrial($DBH,$item,['qn0'=>$response],true);
            expansionCheck(($trial['parts'][0]['credit']??null)!==null &&
                (float)$trial['parts'][0]['credit']===(float)$want,"Teacher trial disagrees on $response");
            ++$trials;
        }
    }
}

function expansionHeld(array $item,bool $approved=false): void {
    $item['approved']=$approved;
    $item['answerCheck']='blind';
    $item['answerSeal']??=stemStudioAnswerSeal($item);
    $item['verified']=$item['answerVerified']=true;
    $reopened=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    expansionCheck(!$reopened['verified'] && !$reopened['answerVerified'],'Reused a previous approval');
    try {stemStudioCompileQuestion($reopened,true);}
    catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException('Unexpected expansion approval for '.$item['prompt']);
}

$old=['type'=>'numfunc','points'=>1,'variables'=>'x','prompt'=>'Expand (x-3)^2.',
    'expression'=>'x^2-6*x+9','worksheetImport'=>true,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$strict=['prompt'=>"Expand (x − 3)².\nCombine like terms and use powers.",'title'=>'PRIVATE TITLE']+$old;
expansionHeld($old);
expansionHeld(['prompt'=>$strict['prompt'].' Show your work.']+$strict,true);
expansionHeld(['type'=>'number','number'=>'3']+$old);
expansionHeld(['type'=>'string','blankanswer'=>'wrong']+$old);
$formatted=['prompt'=>"Expand \x60(x-3)^2\x60. Combine like terms and use powers."]+$old;
expansionCheck(stemStudioVerifiedArithmetic($formatted),'Balanced math fences hid the grading rule');
expansionHeld(['prompt'=>"Expand \x60(x-3)^2. Combine like terms and use powers."]+$old);
$legacy=$old;
$legacy['answerCheck']='blind';
$legacy['answerSeal']=stemStudioAnswerSeal($legacy);
$recovered=stemStudioRecoverWorksheetFields(['questions'=>[$legacy]])['questions'][0];
expansionCheck(empty($recovered['verified']) && empty($recovered['answerSeal']) &&
    str_contains($recovered['sourceWarning']??'','Combine like terms and use powers.'),'Missing opt-in advice');
$recovered['prompt']=$strict['prompt'];
expansionHeld(['answerSeal'=>$legacy['answerSeal']]+$recovered);
$recovered['approved']=true;
$approved=stemStudioCompileQuestion($recovered,true);
expansionCheck(expansionResponse($approved,'(x-3)^2',99)===0.,'Approval lost the chosen grading rule');
expansionCheck(expansionResponse($approved,'9-6x+x^2',99)===1.,'Signed answer order changed the grade');

// No change to ordinary authored questions or prior explicit approvals.
$authored=$strict;
unset($authored['worksheetImport'],$authored['sourceCheck']);
foreach ([$authored,['approved'=>true]+$old,['approved'=>true,'domainmin'=>'-2','domainmax'=>'2']+$old] as $ordinary) {
    $q=stemStudioCompileQuestion($ordinary,true);
    expansionCheck(!str_contains($q['control'],'sameform') &&
        expansionResponse($q,'(x-3)^2',99)===1.,'Existing equivalence grading was replaced');
}
foreach (['Expand (x-3)^3.','Write in expanded form. (x-3)^2','Expand (x₁-3)^2.',
    'Please expand the following polynomial. (x-3)(x-3)','Expand (x+1000)^2.'] as $prompt) {
    expansionHeld(['prompt'=>$prompt]+$old);
}
expansionHeld(['type'=>'multipart','prompt'=>'Expand each product.','parts'=>[
    ['type'=>'numfunc','points'=>1,'variables'=>'x','prompt'=>'(x+3)^2','expression'=>'x^2+6x+9'],
    ['type'=>'numfunc','points'=>1,'variables'=>'x','prompt'=>'(x-3)^2','expression'=>'x^2-6x+9']
],'worksheetImport'=>true,'points'=>2]);
foreach ([['expression'=>'x^2-6x+8'],['expression'=>'x^2-3x-3x+9'],['expression'=>'x^2-6x+9+x-x'],
    ['expression'=>'x^2-6x^1+9'],['expression'=>'x^2-6x+9+0x'],['variables'=>'x,y'],
    ['domainmin'=>'0','domainmax'=>'4'],['tolerance'=>'0.01']] as $edit) {
    expansionHeld($edit+$strict);
    expansionHeld($edit+$strict,true);
}

$DBH->exec("CREATE TABLE imas_stemstudio (assessmentid INTEGER,ownerid INTEGER,kind TEXT,revision INTEGER,document TEXT,modified INTEGER);
    INSERT INTO imas_stemstudio VALUES (3,5,'draft',1,'{}',0)");
$draft=stemStudioNormalizeDraft(['title'=>'Private','questions'=>[['expression'=>'9-6*x+x^2','domainmin'=>'','domainmax'=>'']+$strict]]);
stemStudioSave($DBH,3,5,'draft',1,$draft);
$loaded=stemStudioLoad($DBH,3,5,'draft')['document'];
expansionCheck($draft===$loaded && $loaded['questions'][0]['verified'],'Reopen changed the checked expression');
$check=stemStudioCheckDraft($DBH,$loaded,true)[0];
expansionCheck(($check['scoredParts']??0)===1 && $check['seeds']===[7,99,4242],'Native preflight failed');
$q=stemStudioCompileQuestion($loaded['questions'][0],true);
$v=stemStudioRender($DBH,$q,7,true,false);
expansionCheck(empty($v['errors']) && !isset($v['jsparams']['ans']),'Student received an answer payload');
$images=[];
$paper=stemStudioWorksheetHtml($v['html'],false,$images);
foreach ([$paper,$v['html']] as $view) {
    expansionCheck(str_contains($view,'Combine like terms and use powers.') && str_contains($view,'Use integer coefficients'),
        'Missing student instructions');
    expansionCheck(!preg_match('/PRIVATE|requiretimes|regex:|abstolerance|answerformat|9-6|6\\s*\\*?x/',$view),'Private key or control code reached students');
}
expansionCheck(expansionResponse($q,'x²−6·x+9',4242)===1. && expansionResponse($q,'(x-3)^2',4242)===0.,'Reopened scores disagree');
echo "$checks expansion scores and $trials teacher trials passed with import holds, approvals, drafts and paper checks.\n";
