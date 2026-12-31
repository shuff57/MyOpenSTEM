<?php
// Synthetic landmarks only. No original worksheet, model call or image upload.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function positionCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

$intro='Place the following terms in the correct positions on the diagram:';
$terms="**Creek**   **Old gate**   **Hill**   **Bridge**\n**Cove**   **Trail**   **Pond**   **Dune**";
$key="- Bottom right: Hill\n- Right side, top to bottom: Trail; Old gate; Pond; Creek\n".
    "- Top left: Bridge\n- Bottom left: Dune\n- Top right: Cove";
$base=['type'=>'essay','title'=>'Landmarks','points'=>1,'worksheetImport'=>true,
    'sourcePage'=>1,'sourceLabel'=>'Synthetic · Page 1','prompt'=>$intro."\n".$terms,
    'diagram'=>['id'=>'cell-diagram','alt'=>'A substitute image with callouts.'],'referenceKey'=>$key,
    'sourceWarning'=>'Check crop.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]];
stemStudioRecordCheck($base,'blind');
positionCheck(stemStudioLabelPositionsNeedsReview($base) && stemStudioSolutionEvidence($base)!==null &&
    stemStudioVerification($base)===null && !$base['verified'] && !$base['answerVerified'],
    'A valid whole-essay signature does not identify the individual credit fields');
$base['verified']=$base['answerVerified']=true;
$base['verification']='Verified';
$proposed=$base;
$proposed['diagram']['pdfObjects']=['version'=>1,'cropCheck'=>'12345678'];
positionCheck(stemStudioRecoverLabelPositions($proposed) && count($proposed['parts'])===8 &&
    $proposed['diagram']['pdfObjects']['cropCheck']==='12345678' && empty($proposed['verified']),
    'A drawing proposal must not suppress label recovery or clear the need to review it');
$q=$base;
positionCheck(stemStudioRecoverLabelPositions($q),'Recognize a complete key out of order');
$expected=['Top left: ___'=>'Bridge','Top right: ___'=>'Cove',
    'Right side, 1 of 4 from the top: ___'=>'Trail','Right side, 2 of 4 from the top: ___'=>'Old gate',
    'Right side, 3 of 4 from the top: ___'=>'Pond','Right side, 4 of 4 from the top: ___'=>'Creek',
    'Bottom left: ___'=>'Dune','Bottom right: ___'=>'Hill'];
positionCheck($q['type']==='multipart' && count($q['parts'])===8 &&
    array_column($q['parts'],'blankanswer','prompt')===$expected,'Map by named position and explicit side order');
positionCheck($q['prompt']===$intro."\nCreek · Old gate · Hill · Bridge · Cove · Trail · Pond · Dune",
    'Show the original bank in its original order without raw Markdown');
foreach (['title','points','sourcePage','sourceLabel','diagram','referenceKey'] as $field)
    positionCheck($q[$field]===$base[$field],'Preserve '.$field);
positionCheck(!$q['verified'] && !$q['answerVerified'] && $q['verification']==='' &&
    !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
    str_contains($q['sourceWarning'],'Check crop.') && str_contains($q['sourceWarning'],'right side'),
    'Clear stale checks and explain the required review');
$saved=['questions'=>[$q]];
positionCheck(stemStudioRecoverWorksheetFields(['questions'=>[$base]])===$saved &&
    stemStudioRecoverWorksheetFields($saved)===$saved,'Import recovery runs once and is stable on reopening');
$saved=stemStudioNormalizeDraft(json_decode(json_encode($saved,JSON_THROW_ON_ERROR),true));
positionCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Explicit approval required after saving');
$q=$saved['questions'][0];
$q['approved']=true;
$compiled=stemStudioCompileQuestion($q,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
positionCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
    substr_count($render['html'],'cell-diagram.png')===1 && !str_contains($render['html'],'Check crop.'),
    'Show one crop without teacher notes or released answers');
$other=$base;
$other['referenceKey']=strtr($key,['Cove'=>'Bridge','Bridge'=>'Cove']);
positionCheck(stemStudioRecoverLabelPositions($other),'Second complete mapping');
$other['approved']=true;
$different=stemStudioRender($DBH,stemStudioCompileQuestion($other,true),7,true,false);
positionCheck($render['html']===$different['html'] && $render['jsparams']===$different['jsparams'],
    'Changing private answer positions must leave student markup and scripts identical');
positionCheck(stemStudioCheckScoring($DBH,$q,$compiled)===8,'Full credit and unanswered submissions');
positionCheck(count($render['weights'])===8 && abs(array_sum($render['weights'])-1)<1e-8 &&
    (float)min($render['weights'])===.12 && (float)max($render['weights'])===.13,'Positive cent shares with no lost points');
$previous=$_POST;
try {
    $_POST=[];
    foreach ($q['parts'] as $i=>$part) {
        $name='qn'.(1000+$i);
        positionCheck(substr_count($render['html'],'id="'.$name.'"')===1 &&
            str_contains($render['html'],str_replace(' ___','',$part['prompt'])),'Distinct native input and location');
        $_POST[$name]=$part['blankanswer'];
    }
    $_POST['qn1003']=$_POST['qn1004'];
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    positionCheck(empty($score['errors']) && (float)$score['raw'][3]===0.0 && array_sum($score['raw'])==7,
        'One wrong location only loses credit for that field');
} finally {
    $_POST=$previous;
}

$variant=['prompt'=>str_replace(["\n",'Place',' in '],["\r\n",'Put',' into '],$base['prompt']),
    'points'=>7,'referenceKey'=>str_replace(["\n",'Old gate'],["\r\n",'old   GATE'],$key)]+$base;
positionCheck(stemStudioRecoverLabelPositions($variant) && array_column($variant['parts'],'blankanswer','prompt')===$expected &&
    abs(array_sum(array_column($variant['parts'],'points'))-7)<1e-8,'Line endings, case, spacing and point value');
$short=['prompt'=>$intro."\n**Pond** **Dune** **Cove** **Bridge** **Hill** **Trail**",
    'referenceKey'=>str_replace('Trail; Old gate; Pond; Creek','Trail; Pond',$key)]+$base;
positionCheck(stemStudioRecoverLabelPositions($short) && count($short['parts'])===6 &&
    $short['parts'][3]['prompt']==='Right side, 2 of 2 from the top: ___','No fixed number of side callouts');

$stale=['referenceKey'=>str_replace('Old gate','Missing',$key),'sourceWarning'=>str_repeat('é',490)]+$base;
stemStudioRecordCheck($stale,'blind');
$stale['verified']=$stale['answerVerified']=true;
positionCheck(isset(stemStudioCheckDraft($DBH,['questions'=>[$stale]],true)[0]['error']),
    'Even before local recovery, a stale whole-essay check cannot approve an incomplete key');
$before=$stale;
positionCheck(!stemStudioRecoverLabelPositions($stale) && $stale['type']==='essay' && !isset($stale['parts']) &&
    !$stale['verified'] && !$stale['answerVerified'] && !isset($stale['answerSeal']) &&
    str_contains($stale['sourceWarning'],'could not be matched') && mb_strlen($stale['sourceWarning'])<=500 &&
    isset(stemStudioCheckDraft($DBH,['questions'=>[$stale]],true)[0]['error']),'Hold stale checks on ambiguous locations');
foreach (['prompt','referenceKey','diagram','points'] as $field)
    positionCheck($stale[$field]===$before[$field],'Keep the original '.$field.' when the key is ambiguous');
$held=$stale;
positionCheck(!stemStudioRecoverLabelPositions($stale) && $stale===$held,'Hold the stale item only once');
$approved=['approved'=>true]+$before;
$edited=['rubric'=>'Teacher criteria']+$before;
leavePositionEssay($approved);
leavePositionEssay($edited);
$long=['sourceWarning'=>str_repeat('a',490)]+$base;
positionCheck(stemStudioRecoverLabelPositions($long) && mb_strlen($long['sourceWarning'])<=500 &&
    str_contains($long['sourceWarning'],'right side'),'Bound the notice on successful recovery');

function leavePositionEssay(array $source): void {
    $before=$source;
    positionCheck(!stemStudioRecoverLabelPositions($source) && $source===$before,'Leave ambiguous or customized essays intact');
}
$base=array_diff_key($base,array_flip(['verified','answerVerified','verification','answerCheck','answerSeal','sourceCheck']));
foreach ([['approved'=>true],['worksheetImport'=>false],['type'=>'string'],['qid'=>6],['pin'=>['x'=>4,'y'=>7]],
    ['parts'=>[]],['variants'=>'Other'],['bestOf'=>3],['rubric'=>'Teacher'],['hintNotes'=>'Teacher'],
    ['correct1'=>'Edited'],['points'=>0],['points'=>2.1],['points'=>9999],['sourceWarning'=>[]],
    ['diagram'=>null],['diagram'=>['id'=>'','alt'=>'Drawing']],['diagram'=>['id'=>'cell-diagram']],
    ['diagram'=>['source'=>'geometry-diagram']+$base['diagram']],['referenceKey'=>null]] as $change)
    leavePositionEssay($change+$base);
foreach ([['Top left','Top right'],['Bottom right','Lower right'],['Top left','Top'],['Cove','Hill'],
    ['Cove','Cove or Hill'],['Old gate','Unlisted'],['Trail; Old gate','Trail, Old gate'],
    ['; Creek',''],['; Creek','; Creek; Creek'],['Trail; Old gate','Old gate; Old gate'],
    ['top to bottom','bottom to top'],['Right side, top to bottom','Right side'],
    ['- Top left: Bridge',''],['- Top left: Bridge','- Top left: Bridge; Hill']] as [$from,$to])
    leavePositionEssay(['referenceKey'=>str_replace($from,$to,$key)]+$base);
leavePositionEssay(['referenceKey'=>$key."\n- Extra: North"]+$base);
foreach ([['**Hill**','Hill'],['**Hill**','**Pond**'],['**Hill**','**Other**'],['**Hill**','**Hill** **Extra**'],
    ['**Hill**','**Hill** part two'],['**Old gate**','**Old** **gate**'],['**Dune**','___'],
    ['**Dune**','**Dune**.'],['Place','Choose any two. Place']] as [$from,$to])
    leavePositionEssay(['prompt'=>str_replace($from,$to,$base['prompt'])]+$base);
echo "$checks directional label, scoring and student privacy checks passed\n";
