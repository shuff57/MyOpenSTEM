<?php
// Synthetic paired questions, private grading references and assessment replay.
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
$count=0;
function pairedCheck(bool $ok,string $why): void {
    global $count;
    if (!$ok) throw new RuntimeException($why);
    ++$count;
}
$base=['type'=>'essay','worksheetImport'=>true,'title'=>'Samples','sourceWarning'=>'Check wording.',
    'points'=>3,'sourcePage'=>1,'sourceLabel'=>'Synthetic','sourceCheck'=>['version'=>1]];
$prediction=['prompt'=>"What will happen if the lamps are removed?\nExplain your prediction.",
    'diagram'=>['id'=>'cell-diagram','alt'=>'Test illustration'],
    'referenceKey'=>'The shoots will turn pale because they receive less light. Their growth may slow.']+$base;
$terms=['prompt'=>"On each line enter the word that completes the sentence:\nThe root takes in ___, and the leaf absorbs ___ .",
    'referenceKey'=>'water; light']+$base;
foreach ([$prediction,$terms] as $i=>$input) {
    stemStudioRecordCheck($input,'blind');
    $split=stemStudioRecoverWorksheetFields(['questions'=>[$input]])['questions'][0];
    pairedCheck($split['type']==='multipart' && count($split['parts'])===2,'Distinct responses');
    foreach (['title','sourcePage','sourceLabel','diagram','points','prompt','referenceKey'] as $key)
        pairedCheck(($split[$key]??null)===($input[$key]??null),'Preserve '.$key);
    pairedCheck(array_column($split['parts'],'points')===[1.5,1.5],'Equal shares');
    pairedCheck(str_starts_with($split['sourceWarning'],$base['sourceWarning']),'Keep prior warnings');
    pairedCheck(empty($split['answerVerified']) && empty($split['verified']) && empty($split['approved']) &&
        !isset($split['answerSeal']) && !isset($split['answerCheck']) && !isset($split['sourceCheck']),'No stale approval');
    pairedCheck(!stemStudioUnkeyedMultipart($split),'Both references available');
    if ($i) pairedCheck(array_column($split['parts'],'blankanswer')===['water','light'],'Preserve blank order');
    else pairedCheck(implode(' ',array_column($split['parts'],'referenceKey'))===$input['referenceKey'],
        'Reassemble original key');
    $draft=['questions'=>[$split]];
    pairedCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Repeat recovery stable');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft),true));
    pairedCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Must review before approval');
    $saved['questions'][0]['approved']=true;
    $check=stemStudioCheckDraft($DBH,$saved,true)[0];
    pairedCheck(($check['scoredParts']??null)===($i?2:0),$check['error']??'Incorrect automatic scoring');
    pairedCheck(!str_contains($check['html'],$i?'water':'pale') && !str_contains($check['html'],'less light'),
        'Keep keys out of student preview');
    $edited=$saved['questions'][0];
    $edited['parts'][0]['points']=2;
    $edited['parts'][1]['points']=1;
    pairedCheck(stemStudioRecoverPairedFields($edited)===$edited,'Keep teacher weights');
    foreach ([['approved'=>true],['worksheetImport'=>false],['type'=>'string'],['points'=>0],['points'=>1.5],
              ['referenceKey'=>''],['prompt'=>[]],['sourceWarning'=>str_repeat('x',500)],['rubric'=>'Teacher edits'],
              ['parts'=>[]],['variants'=>'x'],['pin'=>1]] as $diff) {
        pairedCheck(stemStudioRecoverPairedFields($diff+$input)===($diff+$input),'Changed restricted input');
    }
}
foreach ([
    ['prompt'=>'What will happen?'],
    ['prompt'=>'What will happen? Explain your prediction. Bonus question.'],
    ['prompt'=>'What will happen? Why? Explain your prediction.'],
    ['prompt'=>'What will happen to size or shape? Explain your prediction.'],
    ['referenceKey'=>'The seedlings will grow.'],
    ['referenceKey'=>'They will thin because light falls because it is winter.'],
    ['referenceKey'=>'They will pale because ___.'],
    ['referenceKey'=>'They will shrink because causes vary or are unknown.']
] as $diff) pairedCheck(stemStudioRecoverPairedFields($diff+$prediction)===($diff+$prediction),'Ambiguous prediction');
foreach ([
    ['referenceKey'=>'water'],['referenceKey'=>'water; light; sugar'],['referenceKey'=>'water; water'],
    ['referenceKey'=>'water or minerals; light'],['diagram'=>$prediction['diagram']],
    ['prompt'=>'Enter the values. Root ___, leaf ___.']
] as $diff) pairedCheck(stemStudioRecoverPairedFields($diff+$terms)===($diff+$terms),'Unmatched blanks');
echo "$count paired response checks passed\n";
