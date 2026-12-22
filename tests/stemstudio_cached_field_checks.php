<?php
// Offline. Reopen signed historical questions as well as incomplete and
// changed copies, and check the same assignment gate used after autosave.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
$CFG['GEN']['filesigsecret']=[random_bytes(32)];

function cachedFieldAssert(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
function cachedFieldJob(array $item): array {
    return ['state'=>'ready','fingerprint'=>'fixture','draft'=>['title'=>'Review','questions'=>[$item]]];
}
function cachedFieldRead(array $item): array {
    $job=cachedFieldJob($item);
    $original=serialize($job);
    $draft=stemStudioLatestImport($job,null)['conversion']['draft'];
    cachedFieldAssert(serialize($job)===$original,'Reading a saved job changed its content');
    cachedFieldAssert(stemStudioRecoverWorksheetFields($draft)===$draft,'Recovery changed on a second read');
    return $draft['questions'][0];
}
function cachedFieldHold(array $item,string $label): void {
    $restored=cachedFieldRead($item);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$restored]]),true))['questions'][0];
    cachedFieldAssert(stemStudioImportRetryPlan(cachedFieldJob($item),'fixture')===null,"$label reused");
    $flags=['verified'=>true,'answerVerified'=>true,'verification'=>true];
    foreach ([$restored,$saved] as $copy) {
        cachedFieldAssert(!$copy['verified'] && !$copy['answerVerified'] && $copy['verification']==='',"$label still green");
        cachedFieldAssert(array_diff_key($copy,$flags)===array_diff_key($item,$flags),"$label changed teacher content");
    }
    foreach ([$item,$restored,$saved] as $copy) {
        try {
            stemStudioCompileQuestion($copy,true);
            throw new RuntimeException("$label assigned without review");
        } catch (InvalidArgumentException $error) {
            cachedFieldAssert(str_contains($error->getMessage(),'approve'),"$label failed outside the review gate");
        }
    }
    $teacher=['approved'=>true]+$item;
    cachedFieldAssert(cachedFieldRead($teacher)===$teacher,"$label overwrote a teacher's decision");
}
function cachedFieldPass(array $item,string $label): void {
    $restored=cachedFieldRead($item);
    cachedFieldAssert($restored===$item && !empty($restored['verified']),"$label lost a valid check");
    cachedFieldAssert(stemStudioReusableImport(cachedFieldJob($item),'fixture'),"$label no longer reusable");
    $saved=stemStudioNormalizeDraft(['questions'=>[$restored]])['questions'][0];
    cachedFieldAssert($saved['verified'] && stemStudioCompileQuestion($saved,true)['points']===$item['points'],
        "$label failed the assignment gate");
}
function cachedWholeCheck(array $item,string $method='blind'): array {
    // Simulate an old whole-reference success. Do not pass this through
    // today's verification rules until the original seal is attached.
    $item=['answerCheck'=>$method,'verified'=>true,'answerVerified'=>true,'verification'=>'Verified']+$item;
    $item['answerSeal']=stemStudioAnswerSeal($item);
    return $item;
}

$arithmetic=['type'=>'multipart','points'=>2,'worksheetImport'=>true,'prompt'=>'Calculate each.',
    'referenceKey'=>"a. 12\nb. 2",'parts'=>[
        ['type'=>'essay','prompt'=>'a. 7 + 5','referenceKey'=>'12','points'=>1],
        ['type'=>'essay','prompt'=>'b. 7 - 5','referenceKey'=>'2','points'=>1],
    ]];
foreach (['blind','calculation','reconciled'] as $method) {
    cachedFieldPass(cachedWholeCheck($arithmetic,$method),"Correct $method arithmetic");
    $bad=$arithmetic;
    $bad['parts'][0]['referenceKey']='2';
    $bad['parts'][1]['referenceKey']='12';
    cachedFieldHold(cachedWholeCheck($bad,$method),"Swapped $method arithmetic");
    $bad['referenceKey']='Use the indicated operations.';
    cachedFieldHold(cachedWholeCheck($bad,$method),"Contradicted $method arithmetic");
}
foreach (['?','___','a. unknown','Unclear','Answer: unreadable','N/A','Answers may vary.'] as $placeholder) {
    $bad=$arithmetic;
    $bad['parts'][0]['referenceKey']=$placeholder;
    cachedFieldHold(cachedWholeCheck($bad),'Uncertain written key');
}
$labels=['type'=>'multipart','points'=>2,'worksheetImport'=>true,'prompt'=>'Name both structures.',
    'referenceKey'=>"a. Nucleus\nb. Cell wall",'parts'=>[
        ['type'=>'essay','prompt'=>'a. Inner structure','referenceKey'=>'Nucleus','points'=>1],
        ['type'=>'essay','prompt'=>'b. Outer structure','referenceKey'=>'Cell wall','points'=>1]]];
cachedFieldPass(cachedWholeCheck($labels),'Correct written labels');
$bad=$labels;
$bad['parts'][0]['referenceKey']='Cell wall';
$bad['parts'][1]['referenceKey']='Nucleus';
cachedFieldHold(cachedWholeCheck($bad),'Swapped written labels');
$mixed=$bad;
$mixed['referenceKey']="A. Nucleus\nB. Cell wall";
$mixed['parts'][0]['referenceKey']='a. cell wall';
$mixed['parts'][1]['referenceKey']='b. nucleus';
cachedFieldHold(cachedWholeCheck($mixed),'Swapped labels with different capitalization');
$numbered=$labels;
$numbered['referenceKey']="1. Nucleus\n2. Cell wall";
$numbered['parts'][0]['prompt']='1. Inner structure';
$numbered['parts'][1]['prompt']='2. Outer structure';
$numbered['parts'][0]['referenceKey']='1. Nucleus';
$numbered['parts'][1]['referenceKey']='2. Cell wall';
cachedFieldPass(cachedWholeCheck($numbered),'Correct numbered labels');
$numbered['parts'][0]['referenceKey']='2. Cell wall';
cachedFieldHold(cachedWholeCheck($numbered),'Incorrect printed answer number');
$teacher=['approved'=>true]+cachedWholeCheck($bad);
cachedFieldAssert(stemStudioCompileQuestion($teacher,true)['points']===2,'Teacher review could not override a held reference');
$prose=$labels;
$prose['prompt']='Explain both observations.';
$prose['referenceKey']="a. Growth was absent.\nb. Escherichia coli.";
$prose['parts'][0]['prompt']='a. Was there any growth on the control plate?';
$prose['parts'][1]['prompt']='b. Which organism grew on the second plate?';
$prose['parts'][0]['referenceKey']='No. There was no growth in this sample.';
$prose['parts'][1]['referenceKey']='E. coli was present in the other sample.';
cachedFieldPass(cachedWholeCheck($prose),'Genuine written explanations');
$written=['type'=>'essay','points'=>1,'worksheetImport'=>true,
    'prompt'=>'Describe the role of chlorophyll.','referenceKey'=>'Captures light energy.'];
stemStudioRecordCheck($written,'blind');
cachedFieldPass($written,'Checked single written answer');
$written['referenceKey']='A later edit.';
cachedFieldHold($written,'Changed single written answer');
$protected=['type'=>'essay','points'=>1,'worksheetImport'=>true,
    'prompt'=>'Name an angle complementary to ∠ABC.','referenceKey'=>'∠CBD',
    'diagram'=>['id'=>'block-diagram','alt'=>'Drawing'],'rubric'=>'Teacher checks the named angle.'];
stemStudioRecordCheck($protected,'blind');
cachedFieldAssert($protected['verified'] && cachedFieldRead($protected)===$protected,'Valid protected essay lost its check');
$protected['referenceKey']='∠DEF';
cachedFieldAssert(stemStudioRecoverWorksheetFields(['questions'=>[$protected]])['questions'][0]===$protected,
    'General recovery changed a protected teacher edit');
cachedFieldHold($protected,'Protected illustrated answer in the latest-import preview');

$table=['type'=>'table','points'=>2,'worksheetImport'=>true,'prompt'=>'Calculate each.',
    'table'=>['rows'=>[['Expression','Value'],['7 + 5',['answer'=>'12']],['7 - 5',['answer'=>'2']]]]];
stemStudioRecordCheck($table,'fields');
cachedFieldPass($table,'Current native table');
foreach ([['answer'=>''],['answer'=>'?'],['answer'=>'2'],['answer'=>'12','grading'=>'written']] as $replacement) {
    $bad=$table;
    $bad['table']['rows'][1][1]=$replacement;
    cachedFieldHold($bad,'Changed native table');
}
foreach ([null,'untrusted'] as $invalid) {
    $bad=$table;
    if ($invalid===null) unset($bad['answerSeal']);
    else $bad['answerSeal']=$invalid;
    cachedFieldHold($bad,'Untrusted cache');
}
$pending=$table;
$pending['sourceWarning']='Check the original worksheet.';
stemStudioRecordCheck($pending,'fields');
cachedFieldAssert(!$pending['verified'] && $pending['answerVerified'] && cachedFieldRead($pending)===$pending,
    'A pending source was promoted or a valid answer check was removed');
$pending['verified']=true;
cachedFieldAssert(!cachedFieldRead($pending)['verified'],'An answer-only check certified the source');
$pair=$arithmetic;
unset($pair['referenceKey']);
foreach ($pair['parts'] as &$part) {
    $part['type']='number';
    $part['number']=$part['referenceKey'];
    $part['tolerance']='0';
    unset($part['referenceKey']);
}
unset($part);
foreach (['arithmetic-fields','fields'] as $method) {
    stemStudioRecordCheck($pair,$method);
    cachedFieldPass($pair,'Current checked fields');
    $bad=$pair;
    $bad['parts'][0]['number']='2';
    $bad['parts'][1]['number']='12';
    cachedFieldHold($bad,'Changed checked fields');
}
$expired=stemStudioCheckpoint(['state'=>'running','started'=>time()-3000],'verification',['questions'=>[$table,$pair]]);
$copy=stemStudioLatestImport($expired,null)['conversion'];
cachedFieldAssert($copy['state']==='failed','Expired job marked ready');
foreach ($copy['draft']['questions'] as $q) {
    cachedFieldAssert(!$q['verified'] && !$q['answerVerified'] && !$q['approved'] && !isset($q['answerSeal']),
        'A checkpoint regained a check');
}
echo "Cached field checks, label ordering, source holds, teacher approval and assignment gates passed\n";
