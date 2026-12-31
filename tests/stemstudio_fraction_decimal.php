<?php
// Run offline. Compare exactly the keys and literals used by native V2
// student submissions, teacher trials, printed copies and older drafts.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

function exactEntryCheck(bool $ok,string $why): void {
    if (!$ok) throw new RuntimeException($why);
}
function exactEntryScore(array $question,string $response,$hidden,int $seed): float {
    global $DBH;
    mt_srand($seed);
    $_POST=['qn0'=>$response];
    if ($hidden!==null) $_POST['qn0-val']=$hidden;
    $r=stemStudioStandalone($DBH,$question,$seed,true)->scoreQuestion(0);
    $_POST=[];
    exactEntryCheck(empty($r['errors']) && count($r['raw'])===1,'Unable to score the field.');
    return (float)$r['raw'][0];
}
$base=['type'=>'number','points'=>2,'worksheetImport'=>true,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]];
$direction="Section B\nSolve the following equations (answers as fractions or decimals).\n";
$cases=[
    ['4z - 7 = 2','2.25',['2.25','+2.2500','9/4','18 / 8','(9)/(4)','-9/-4','(9/4)',' 9÷4 ','09/0004'],
        ['2.2500000000000001','2.2499999999999999','2.25/1','2.25+0','2 1/4','9/4,',',2.25','2 .25',"2.\t25",'9/(4','9)/4']],
    ['8t + 1 = -2','-0.375',['-3/8','3/-8','-(3/8)','3/(-8)','−.375','-0.375000','(-3)/(8)','-6⁄16'],
        ['3/8','-0.37501','-.3749999999999999999999999','-3/-8','-3/(+8)+0','--3/8']],
    ['2x = 1','0.5',['.5','+.5','0.50','1/2','2/4','+1/2','(-1)/(-2)','-(-1/2)','1∕2','5'.str_repeat('0',80).'/1'.str_repeat('0',81)],
        ['1/3','0.500000000000000000000001','1.0/2','5e-1','10/2 0','0 . 5','(1/2)/(2/2)']],
    ['3x = 0','0',['0','-0.00','0/19','0/(-3)','+00/2'],['0/0','1/99999999999999999999','0.000000000000000001']],
    ['3x = 12','4',['4','4.','4/1','80/20'],['4.00000000000000001','4e0','4.0001','4+0','4,']],
    ['\(6 = 7 - (x)/(8)\)','8',['8','48/6'],['-8','1/8','8.00001']],
    ['\(4 = (2t+3)/(2)\)','2.5',['2.5','5/2'],['5','-2.5','2.4999999999999999']],
];
$scores=0;
$trials=0;
foreach ($cases as [$equation,$key,$good,$bad]) {
    $item=['prompt'=>$direction.$equation,'number'=>$key]+$base;
    $item['answerCheck']='blind';
    $item['answerSeal']=stemStudioAnswerSignature($item,'studio-answer-v1');
    $item['verified']=$item['answerVerified']=true;
    $item=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    exactEntryCheck($item['verified'] && $item['answerVerified'] && stemStudioVerification($item)==='Linear equation',
        'The new calculation must stand on its own after a save.');
    $q=stemStudioCompileQuestion($item,true);
    exactEntryCheck($q['type']==='calculated' && str_contains($q['control'],'fracordec,studioexact') &&
        str_contains($q['text'],'Do not round.'),'Student prompt lost its exact entry mode.');
    $preview=stemStudioRender($DBH,$q,7,true,false);
    exactEntryCheck(empty($preview['errors']) && !str_contains($preview['html'],'pbtn0') &&
        !str_contains($preview['jsparams'][0]['longtip'],'DNE') && !isset($preview['jsparams'][0]['ans']),
        'Preview gave conflicting entry instructions or showed the answer.');
    $copy=['approved'=>true,'tolerance'=>'0','qid'=>42]+$item;
    exactEntryCheck(stemStudioCompileQuestion($copy,true)['control']===$q['control'],'Explicit approval changed the scoring contract.');
    foreach ([1=>$good,0=>[...$bad,'',' ','/','3/0','3/00','0/(-0)','+','DNE','∞','0/1+1','4,0','12/','@','-',
        '1/2/3','1/(2+2)','1 OR 1','1^2','2 / 2.5',str_repeat('0',1025).$key]] as $want=>$inputs) {
        foreach ($inputs as $value) {
            foreach ([7=>null,9=>$key,42=>'-80',94=>['4']] as $seed=>$hidden) {
                exactEntryCheck(exactEntryScore($q,$value,$hidden,$seed)===(float)$want,
                    "Wrong credit on $equation for [$value], expected $want at seed $seed");
                ++$scores;
            }
            $trial=stemStudioTrial($DBH,$item,['qn0'=>$value],true);
            exactEntryCheck(($trial['parts'][0]['credit']??null)===(float)$want,
                "Trial disagreement on $equation for [$value]");
            ++$trials;
        }
    }
    $failed=false;
    try { stemStudioTrial($DBH,$item,['qn0'=>'84','qn0-val'=>$key],true); }
    catch (InvalidArgumentException $e) { $failed=true; }
    exactEntryCheck($failed,'Trial accepted a browser-evaluated value.');
}
foreach ([
    ['number'=>'29','prompt'=>"Evaluate each function.\ng(t) = 2t^2 - 3; find g(-4)"],
    ['number'=>'4','prompt'=>"Solve each equation.\n3x + 2 = 14"],
] as $entry) {
    $item=$entry+$base;
    exactEntryCheck(stemStudioVerifiedArithmetic($item),'Independent computation was missing.');
    foreach ([false,true] as $approved) {
        $q=stemStudioCompileQuestion(['approved'=>$approved]+$item,true);
        exactEntryCheck($q['type']==='number' && str_contains($q['control'],'$abstolerance = 0'),
            'Ordinary decimal solution did not use zero tolerance.');
        exactEntryCheck(exactEntryScore($q,$item['number'].'.00001',null,7)===0.,'Near miss received credit.');
        exactEntryCheck(exactEntryScore($q,$item['number'],null,9)===1.,'Correct number rejected.');
    }
}
$item=['prompt'=>$direction.'2x = 1','number'=>'0.5']+$base;
foreach ([['number'=>'0.51'],['units'=>'m'],['sigfigs'=>'2'],['tolerance'=>'0.01'],
          ['prompt'=>$direction.'2x = 1. Show work.']] as $changes) {
    $edit=$changes+$item;
    exactEntryCheck(!stemStudioVerifiedArithmetic($edit),'Invalid or unsupported edit verified.');
    try {stemStudioCompileQuestion(['approved'=>true]+$edit,true);}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('A changed question silently fell back to decimal-only scoring.');
}
unset($item['worksheetImport'],$item['sourceCheck']);
exactEntryCheck(stemStudioCompileQuestion($item,true)['type']==='number','Changed ordinary authored questions.');
echo "$scores native exact scores, $trials teacher trials, saved edits and decimal controls passed.\n";
