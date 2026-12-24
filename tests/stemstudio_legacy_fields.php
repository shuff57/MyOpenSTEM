<?php
// Synthetic cached drafts only. No site configuration or model credentials.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function legacyCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function legacyWritten(array $prompts,string $key): array {
    $parts=[];
    foreach ($prompts as $prompt) $parts[]=['type'=>'essay','points'=>1,'prompt'=>$prompt];
    return ['worksheetImport'=>true,'type'=>'multipart','title'=>'Example','sourcePage'=>1,
        'points'=>count($parts),'prompt'=>'Show the reasoning for each result.','parts'=>$parts,'referenceKey'=>$key];
}
function legacyRecovered(array $before,array $keys): array {
    global $DBH;
    $before+=['verified'=>true,'answerVerified'=>true,'verification'=>'Verified','answerCheck'=>'blind',
        'sourceWarning'=>'Review the scale.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
    $before['answerSeal']=stemStudioAnswerSeal($before);
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$before]]);
    $item=$draft['questions'][0];
    $expected=$before['parts'];
    foreach ($keys as $i=>$key) $expected[$i]['referenceKey']=$key;
    legacyCheck($item['parts']===$expected,'Lost a label, key or point weight');
    foreach (['prompt','points','title','diagram','sourcePage','referenceKey'] as $name)
        legacyCheck(($before[$name]??null)===($item[$name]??null),'Lost original evidence or metadata');
    legacyCheck(!$item['verified'] && !$item['answerVerified'] && empty($item['approved']) &&
        $item['verification']==='' && !isset($item['answerSeal']) && !isset($item['answerCheck']) &&
        !isset($item['sourceCheck']),'A parent check cannot approve individual responses');
    legacyCheck(str_contains($item['sourceWarning'],'Review the scale.') &&
        !str_contains($item['sourceWarning'],'could not be matched') &&
        !str_contains($item['sourceWarning'],'lack individual answers'),'Lost original warning or kept stale warnings');
    legacyCheck($draft===stemStudioRecoverWorksheetFields($draft),'Recovery repeated on reopen');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    legacyCheck($saved===stemStudioRecoverWorksheetFields($saved),'Changed fields after saving');
    legacyCheck(str_contains(stemStudioCheckDraft($DBH,$saved,true)[0]['error']??'','approve'),'Missing review gate');
    return $item;
}

$example=legacyWritten(['(a) Describe the first object.',"(b) Describe the second object.\nGive evidence."],
    "Using the hidden calibration method.\r\n\r\n(a) Private red sample\r\n(b) Private blue sample");
$example['parts'][0]['points']=.75;
$example['parts'][1]['points']=1.25;
$example['diagram']=['id'=>'cell-diagram','alt'=>'Shared illustration'];
$example['sourceWarning']='Review the scale. Some parts lack individual answers. Check each part and add its answer or approve manual grading before assigning.';
$ready=legacyRecovered($example,['Private red sample','Private blue sample']);
$ready['approved']=true;
$compiled=stemStudioCompileQuestion($ready,true);
$view=stemStudioRender($DBH,$compiled,7,true,false);
legacyCheck(empty($view['errors']) && !isset($view['jsparams']['ans']) &&
    stemStudioWrittenParts($view)===[0,1] && substr_count($view['html'],'cell-diagram.png')===1 &&
    !preg_match('/Private|hidden calibration|Review the scale/',json_encode($view)),
    'Student should receive two written fields and a shared drawing without private references');
legacyCheck(stemStudioRecoverWorksheetFields(['questions'=>[$ready]])['questions'][0]===$ready,
    'Changed a teacher-approved import');

$bare=legacyWritten(['a Describe speed.','b Describe time.','c Describe distance.'],
    "a) 0\nb) 0.5 seconds\nc) 2.5 m.");
legacyRecovered($bare,['0','0.5 seconds','2.5 m.']);
$wrapped=legacyWritten(["a. Describe the temperature.\nUse Celsius.",'b. Describe the pressure.'],
    "a. 18 °C\nb. 2 kPa");
legacyRecovered($wrapped,['18 °C','2 kPa']);
$units=legacyWritten(['(a) Calculate the area.','(b) Calculate the speed.'],
    "(a) (3 m)² = 9 m²\n(b) (6 m)/(2 s) = 3 m/s");
legacyRecovered($units,['(3 m)² = 9 m²','(6 m)/(2 s) = 3 m/s']);
$many=range(1,12);
$numeric=legacyWritten(array_map(fn($n)=>"($n) Explain sample $n.",$many),
    implode("\n",array_map(fn($n)=>"$n) Answer $n",$many)));
legacyRecovered($numeric,array_map(fn($n)=>"Answer $n",$many));

$cache=$bare+['verified'=>true,'answerVerified'=>true,'answerCheck'=>'blind'];
$cache['answerSeal']=stemStudioAnswerSeal($cache);
$job=['state'=>'ready','fingerprint'=>'same','draft'=>['questions'=>[$cache]]];
legacyCheck(stemStudioImportRetryPlan($job,'same')===[],'A complete legacy mapping must be reusable offline');
$job['draft']['questions'][0]['parts'][1]['prompt']='b Edited item.';
legacyCheck(stemStudioImportRetryPlan($job,'same')===null,'An edit cannot reuse the old signature');

function legacyUnchanged(array $item): void {
    $original=$item;
    stemStudioRecoverLegacyFields($item);
    legacyCheck($item===$original,'Changed an ambiguous, unsupported or teacher-edited item');
}
foreach ([
    "(b) First\n(a) Second", "(a) First\n(a) Duplicate", "(a) First\n(c) Gap",
    "(a) First\nb. Mixed format", "(a) First\n(b) ___", "(a) First\n(b) [blank]", "(a) First\n(b) {}",
    "(a) First\n(b) Uncertain", "(a) First\n(b) Answers may vary", "(a) First\n(b)   ",
    "(a) First\n(b) Review", "(a) First\n(b) Undetermined.", "(a) First\n(b) not enough information",
    "(a) First\n(b) ".str_repeat('y',2001),
    "(a) First\n(b) Second\n(c) Extra", "(a) First\n(b) Second\nTrailing work",
    "(a) First; (b) Embedded\n(b) Second", "(a) First\n(b) Second c: extra",
    "(a) First;(b)Embedded\n(b) Second", "(a) First; b)Embedded\n(b) Second",
    "Aside\n(a) First\n(b) Second", "Using a) First\n(a) First\n(b) Second",
    "Using a second formula.\nGiven x.\n(a) First\n(b) Second",
    "a First\nb Second", "1) First\n2) Second", "First\nSecond", str_repeat('x',4001), "\xff"
] as $key) legacyUnchanged(['referenceKey'=>$key]+$example);
foreach ([
    ['approved'=>true],['worksheetImport'=>false],['sourceWarning'=>str_repeat('x',500)],
    ['type'=>'essay'],['points'=>9],['qid'=>1],['rubric'=>'Use evidence | 2'],['bestOf'=>1],
    ['hintNotes'=>'Teacher note'],['variants'=>'a,b'],['responseLayout'=>['fields'=>[]]],
    ['prompt'=>'Complete any two of the following parts.'],['prompt'=>'Choose one prompt.']
] as $patch) legacyUnchanged($patch+$example);
foreach ([
    ['prompt'=>'(a) Describe both ___ and ___.'],['prompt'=>'(b) Duplicate'],['prompt'=>'(a) One (b) Two.'],
    ['prompt'=>'No label'],['prompt'=>'(a) '],['type'=>'number','number'=>'0'],['referenceKey'=>''],
    ['referenceKey'=>'Teacher answer'],['rubric'=>'Note | 1'],['points'=>.751],
    ['pin'=>['x'=>12,'y'=>14]],['sourceWarning'=>'Check this part.']
] as $patch) {
    $other=$example;
    $other['parts'][0]=$patch+$other['parts'][0];
    legacyUnchanged($other);
}
legacyUnchanged(legacyWritten(['a First','b Second'],"a. One\nb. Two"));
legacyUnchanged(legacyWritten(['a = 3','b = 7','c = 9'],"a. One\nb. Two\nc. Three"));
legacyUnchanged(legacyWritten(['(a) Same row','(b) Same  row'],"a. One\nb. Two"));
legacyUnchanged(legacyWritten(['(a) First','(d) Fourth'],"a. One\nd. Four"));
$numeric['parts'][]=['type'=>'essay','points'=>1,'prompt'=>'(13) Last'];
$numeric['referenceKey'].="\n13) End";
$numeric['points']=13;
legacyUnchanged($numeric);
echo "$checks legacy labelled field checks passed\n";
