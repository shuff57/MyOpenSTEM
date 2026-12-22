<?php
// Offline regression for exact upload reuse and reopening a failed checkpoint.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('r',32)];
function cacheRecoveryCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$symbols=['type'=>'multipart','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,
    'prompt'=>'What is the symbol for the following elements?',
    'referenceKey'=>"a. Mg\nb. Ca\nc. O\nd. Na",'parts'=>[]];
foreach (['a. Magnesium','b. Calcium','c. Oxygen','d. Sodium'] as $entry) {
    $symbols['parts'][]=['type'=>'essay','prompt'=>$entry,'points'=>0.25];
}
$merged=['type'=>'essay','worksheetImport'=>true,'points'=>2,'sourcePage'=>2,
    'prompt'=>"An object moves at constant speed in a straight line.\na. What is its acceleration?\nb. What is the net force?",
    'referenceKey'=>"a. Zero acceleration.\nb. Zero net force."];
stemStudioRecordCheck($symbols,'blind');
$fresh=$merged;
stemStudioRecordCheck($fresh,'blind');
cacheRecoveryCheck(!$fresh['verified'] && !$fresh['answerVerified'] &&
    str_contains($fresh['sourceWarning'],stemStudioDemandNotice()),'A new whole answer still passed the request check');
// Recreate the pre-guard receipt from its original, unmodified fields.
// Running it through today's checks first adds a warning and invalidates it.
$merged['answerCheck']='blind';
$merged['answerSeal']=stemStudioAnswerSeal($merged);
$merged['verified']=$merged['answerVerified']=true;
cacheRecoveryCheck(!$symbols['verified'],'A new shared solution must not verify missing part keys');
$symbols['verified']=$symbols['answerVerified']=true; // A cached job from before the per-field check.
$draft=['title'=>'Science','questions'=>[$symbols,$merged],'reviewNotes'=>''];
$job=['state'=>'ready','fingerprint'=>'same','draft'=>$draft,'previousNano'=>13579];
cacheRecoveryCheck(stemStudioImportRetryPlan($job,'same')===[],'Fixture must qualify for exact reuse');
$edited=$job;
$edited['draft']['questions'][0]['parts'][0]['prompt']='a. Carbon';
cacheRecoveryCheck(stemStudioImportRetryPlan($edited,'same')===null,'Edited old imports must not bypass the signature check');
$edited=$job;
$edited['draft']['questions'][1]['referenceKey']="a. Nonzero acceleration.\nb. Zero net force.";
cacheRecoveryCheck(stemStudioImportRetryPlan($edited,'same')===null,'Edited merged key still reused');
foreach ([
    ['referenceKey'=>"b. Zero net force.\na. Zero acceleration."],
    ['referenceKey'=>'a. Zero acceleration.'],
    ['referenceKey'=>"a. Zero acceleration.\nb. ___"],
    ['referenceKey'=>'Both quantities are zero.'],
    ['sourceWarning'=>'Check the source.'],['sourcePointsReview'=>true],
    ['prompt'=>"See the previous page.\na. What is the speed?\nb. What is the net force?"],
    ['prompt'=>"Study the cart.\na. What is the speed?\nc. What is the net force?",
        'referenceKey'=>"a. The speed is constant.\nc. Zero net force."],
    ['responseLayout'=>['fields'=>[['kind'=>'written','box'=>[10,20,30,40]]],'owner'=>0,'figureBox'=>[]]],
] as $number=>$override) {
    $unsafe=$override+$merged;
    $unsafe['answerSeal']=stemStudioAnswerSeal($unsafe);
    $edited['draft']['questions'][1]=$unsafe;
    cacheRecoveryCheck(stemStudioImportRetryPlan($edited,'same')===null,'An incomplete or ambiguous split still reused '.$number);
}
$edited=$job;
$edited['draft']['questions'][]=['type'=>'essay','points'=>1,'prompt'=>'Find the speed.','worksheetImport'=>true];
$edited['draft']['reviewNotes']='1 responses need a manual key or rubric.';
cacheRecoveryCheck(stemStudioImportRetryPlan($edited,'same')===null,'A stale whole answer went to a targeted retry');
$failed=stemStudioCheckpoint(['state'=>'failed'],'verification',$draft);
cacheRecoveryCheck(stemStudioImportRetryPlan($failed,'same')===null,'Checkpoint must not become a reusable import');
foreach ([$job,$failed] as $saved) {
    $before=serialize($saved);
    $result=stemStudioRecoverWorksheetFields($saved['draft']);
    cacheRecoveryCheck(serialize($saved)===$before,'Reading an import changed the saved job');
    cacheRecoveryCheck($result===stemStudioRecoverWorksheetFields($result),'Reopening changed fields or warnings');
    $normalized=stemStudioNormalizeDraft(json_decode(json_encode($result),true));
    [$keyed,$split]=$normalized['questions'];
    cacheRecoveryCheck(array_column($keyed['parts'],'blankanswer')===['Mg','Ca','O','Na'],'Lost symbol keys');
    cacheRecoveryCheck($split['type']==='multipart' && array_column($split['parts'],'referenceKey')===
        explode("\n",$merged['referenceKey']),'Lost written parts');
    foreach ($normalized['questions'] as $q) {
        cacheRecoveryCheck(!$q['verified'] && !$q['answerVerified'] && !empty($q['sourceWarning']) &&
            !isset($q['answerSeal']) && !isset($q['answerCheck']),'Recovered fields inherited stale verification');
        if ($saved['state']==='failed') cacheRecoveryCheck(str_contains($q['sourceWarning'],'Recovered before final checks'),
            'Lost incomplete import warning');
        try {
            stemStudioCompileQuestion($q,true);
            throw new RuntimeException('Changed fields could be assigned without approval');
        } catch (InvalidArgumentException $e) {
            cacheRecoveryCheck(str_contains($e->getMessage(),'approve'),'Wrong assignment failure');
        }
        stemStudioCompileQuestion(['approved'=>true]+$q,true);
    }
}
$approved=['questions'=>[['approved'=>true]+$symbols,['approved'=>true]+$merged]];
cacheRecoveryCheck($approved===stemStudioRecoverWorksheetFields($approved),'Teacher-approved fields changed');
echo "Cached worksheet recovery and assignment gates passed\n";
