<?php
// Synthetic numbered angles. Use the native student renderer and scorer.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioanglefields.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function angleFieldCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function scoreAngleFields(array $compiled,array $answers,array $expected): void {
    global $DBH;
    $_POST=[];
    foreach ($answers as $i=>$answer) $_POST['qn'.(1000+$i)]=$answer;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    angleFieldCheck(empty($result['errors']) && array_map('floatval',$result['raw'])===$expected,
        'Incorrect score for '.json_encode($answers));
}

$intro='Determine the angles in this kite. Given \(m\angle 22 = 51\).';
$rows="\\(m\\angle 17\\) = ___   \\(m\\angle 19\\) = ___\nm∠18 = ___";
$key='∠17 = 9°, ∠18 = 114°, ∠19 = 93°.';
$source=['worksheetImport'=>true,'title'=>'Kite','type'=>'essay','points'=>2,'sourceWarning'=>'Check crop.',
    'prompt'=>$intro."\n".$rows,'referenceKey'=>$key,
    'diagram'=>['id'=>'cell-diagram','alt'=>'A substitute drawing.']];
stemStudioRecordCheck($source,'blind');
$source['verified']=$source['answerVerified']=true;
$source['verification']='Verified';
$pending=$source;
$pending['diagram']['pdfObjects']=['version'=>1,'cropCheck'=>'12345678'];
$unpacked=stemStudioRecoverWorksheetFields(['questions'=>[$pending]])['questions'][0];
angleFieldCheck($unpacked['type']==='multipart' && $unpacked['diagram']===$pending['diagram'] &&
    empty($unpacked['approved']) && empty($unpacked['verified']),'Keep a pending drawing on the original angle task');
$q=stemStudioRecoverWorksheetFields(['questions'=>[$source]])['questions'][0];
angleFieldCheck($q['type']==='multipart' && $q['diagram']===$source['diagram'] &&
    str_starts_with($q['prompt'],$intro) && !str_contains($q['prompt'],'___') &&
    str_contains($q['sourceWarning'],'Check crop.'),'Retain the shared diagram, instructions, givens and warnings');
angleFieldCheck(array_column($q['parts'],'blankanswer')===['9','93','114'] &&
    array_column($q['parts'],'points')===[0.67,0.67,0.66],'Match the printed labels in reading order and conserve points');
angleFieldCheck(!isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
    !$q['verified'] && !$q['answerVerified'] && empty($q['approved']),'An old check must not survive a split');
angleFieldCheck(stemStudioRecoverAngleFields($q)===$q,'Do not split twice');
$saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(json_decode(json_encode(['questions'=>[$q]]),true)));
angleFieldCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Approval required after reopening');
$q=$saved['questions'][0];
$q['approved']=true;
angleFieldCheck((stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['scoredParts']??null)===3,
    'Every response should be scorable after teacher approval');
$compiled=stemStudioCompileQuestion($q,true);
$student=stemStudioRender($DBH,$compiled,7,true,false);
angleFieldCheck(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
    substr_count($student['html'],'cell-diagram.png')===1 && !preg_match('/Check crop|114°|93°|9°/u',$student['html']),
    'Show one shared diagram without private answers or notes');
scoreAngleFields($compiled,['9','93°','114 °'],[1.,1.,1.]);
scoreAngleFields($compiled,['9°','114','93'],[1.,0.,0.]);
scoreAngleFields($compiled,['09°','93.0',''],[0.,0.,0.]);
scoreAngleFields($compiled,['9.0','093','-114'],[0.,0.,0.]);
scoreAngleFields($compiled,[9,93,114],[1.,1.,1.]);
scoreAngleFields($compiled,[9.000000000000002,93.5,114.0],[0.,0.,1.]);
angleFieldCheck(figureLabelInput(0)==='0' && figureLabelInput(null)==='' && figureLabelInput(true)==='' &&
    figureLabelInput(['9'])==='' && figureLabelInput(INF)==='','Only valid numbers or typed text are labels');
$edit=$q;
$edit['parts'][0]['blankanswer']='60';
angleFieldCheck(str_contains(stemStudioCheckDraft($DBH,['questions'=>[$edit]],true)[0]['error']??'','degree-sign'),
    'Stale degree alternatives must block publication');
$edit['parts'][0]['blankalt1']='60°';
$edit['parts'][0]['blankalt2']='60 °';
$updated=stemStudioCompileQuestion($edit,true);
scoreAngleFields($updated,['60°','93','114'],[1.,1.,1.]);
scoreAngleFields($updated,['9°','93','114'],[0.,1.,1.]);
$q['parts'][0]['blankalt2']='09°';
$saved=stemStudioRecoverWorksheetFields(['questions'=>[$q]])['questions'][0];
scoreAngleFields(stemStudioCompileQuestion($saved,true),['09°','93','114'],[1.,1.,1.]);

foreach ([
    ['approved'=>true],['worksheetImport'=>false],['diagram'=>null],['type'=>'number'],
    ['rubric'=>'Written explanation'],['variants'=>'1,2'],['points'=>0],['referenceKey'=>''],
    ['referenceKey'=>'∠17 = 9°, ∠18 = 114°'],['referenceKey'=>$key.', ∠20 = 6°'],
    ['referenceKey'=>str_replace('∠18','∠17',$key)],['referenceKey'=>str_replace('∠18','∠29',$key)],
    ['referenceKey'=>str_replace('114°','114',$key)],['referenceKey'=>str_replace('9°','9.1°',$key)],
    ['referenceKey'=>str_replace('93°','191°',$key)],['referenceKey'=>$key.' or another value'],
    ['prompt'=>$source['prompt']."\nExplain your answer."],['prompt'=>'Show work. '.$source['prompt']],
    ['prompt'=>'Choose any two. '.$source['prompt']],['prompt'=>'Point ___: '.$source['prompt']],
    ['prompt'=>str_replace('18','17',$source['prompt'])],['prompt'=>str_replace('22','17',$source['prompt'])],
    ['prompt'=>$source['prompt'].' and x = ___'],['prompt'=>$intro."\nm∠17 = ___",'referenceKey'=>'∠17 = 9°'],
] as $diff) {
    $bad=$diff+$source;
    angleFieldCheck(stemStudioRecoverAngleFields($bad)===$bad,'Unexpected recovery '.json_encode($diff));
}

foreach ([9,12,26,27] as $size) {
    $fields=$keys=[];
    for ($i=1;$i<=$size;$i++) {
        $fields[]="m∠$i = ___";
        $keys[]="∠$i = ".(50+$i)."°";
    }
    $bulk=['prompt'=>"Calculate these angles.\n".implode("\n",$fields),
        'referenceKey'=>implode(', ',array_reverse($keys)),'points'=>1]+$source;
    $item=stemStudioRecoverAngleFields($bulk);
    if ($size>26) {
        angleFieldCheck($item===$bulk,'Do not exceed the diagram label limit');
        continue;
    }
    $item['approved']=true;
    angleFieldCheck((stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0]['scoredParts']??null)===$size &&
        abs(array_sum(array_column($item['parts'],'points'))-1)<1e-8,'Preserve longer lists and exact total credit');
    scoreAngleFields(stemStudioCompileQuestion($item,true),range(51,50+$size),array_fill(0,$size,1.));
}
echo "$checks angle field checks passed\n";
