<?php
// Historical answer receipts from before the independent numeric evidence gate.
// No live model, network request, stored worksheet or application credentials.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
require_once __DIR__.'/../includes/stemstudioimportrequest.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_ai_url'=>'disabled://local','stem_ai_model'=>'synthetic'];

// Freeze the original receipt format here. Using today's application signer
// for a historical fixture would silently replace the evidence under test.
function legacyQuantityReceipt(array $q,string $method='blind'): array {
    $q['answerCheck']=$method;
    $payload=$q;
    unset($payload['answerSeal'],$payload['verified'],$payload['answerVerified'],$payload['verification'],$payload['approved']);
    $canonical=static function (&$value) use (&$canonical) {
        if (!is_array($value)) return;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$child) $canonical($child);
    };
    $canonical($payload);
    $q['answerSeal']=hash_hmac('sha256',"studio-answer-v1\0".json_encode($payload,JSON_THROW_ON_ERROR,64),
        $GLOBALS['CFG']['GEN']['filesigsecret'][0]);
    $q['verified']=$q['answerVerified']=true;
    $q['verification']='Verified · Independent AI solution and comparison';
    return $q;
}
function legacyQuantityJob(array $q): array {
    return ['state'=>'ready','fingerprint'=>'fixture','draft'=>['title'=>'Review','questions'=>[$q]]];
}

function legacyQuantityCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
}
function legacyQuantityBlocked(array $q,string $label): void {
    try {
        stemStudioCompileQuestion($q,true);
        throw new LogicException("$label assigned without approval");
    } catch (InvalidArgumentException $error) {
        legacyQuantityCheck(str_contains($error->getMessage(),'approve'),"$label failed outside the review gate");
    }
}
function legacyQuantityHeld(array $q,string $label): void {
    legacyQuantityCheck(empty($q['verified']) && empty($q['answerVerified']) && empty($q['approved']) &&
        !str_starts_with($q['verification']??'','Verified') && stemStudioVerification($q)===null,
        "$label still claims independent verification");
    legacyQuantityBlocked($q,$label);
}
function legacyQuantityPass(array $q,string $label): void {
    $job=legacyQuantityJob($q);
    $draft=stemStudioLatestImport($job,null)['conversion']['draft'];
    $saved=stemStudioNormalizeDraft($draft)['questions'][0];
    legacyQuantityCheck(!empty($draft['questions'][0]['verified']) && !empty($saved['verified']) &&
        stemStudioImportRetryPlan($job,'fixture')===[] && stemStudioCompileQuestion($saved,true)['points']===$q['points'],
        "$label lost a valid automatic check");
}

$source=['worksheetImport'=>true,'points'=>1,'sourcePage'=>1];
$forces='Two perpendicular forces have magnitudes 3 N and 4 N. Find the resultant magnitude in N.';
$number=['type'=>'number','prompt'=>$forces.' ___','number'=>'9']+$source;
$essay=['type'=>'essay','prompt'=>$forces,'referenceKey'=>'9 N']+$source;
$choice=['type'=>'choices','prompt'=>'Which gas is most abundant in dry air?',
    'correct'=>'Oxygen','wrong1'=>'Nitrogen','wrong2'=>'Argon']+$source;
$numericChoice=['type'=>'choices','prompt'=>$forces,'correct'=>'9','wrong1'=>'5','wrong2'=>'12']+$source;
$multi=['type'=>'multipart','prompt'=>'For each pair of perpendicular forces find the resultant in newtons.',
    'points'=>2,'referenceKey'=>"a. 9 N\nb. 13 N",'parts'=>[
        ['type'=>'essay','prompt'=>'a. 3 N and 4 N','referenceKey'=>'a. 9 N','points'=>1],
        ['type'=>'essay','prompt'=>'b. 5 N and 12 N','referenceKey'=>'b. 13 N','points'=>1],
    ]]+$source;
$parts=['type'=>'multipart','prompt'=>'Answer both questions.','points'=>2,'parts'=>[
    ['type'=>'essay','prompt'=>'Name the force that attracts objects toward Earth.','referenceKey'=>'Gravity','points'=>1],
    ['type'=>'number','prompt'=>$forces.' ___','number'=>'9','tolerance'=>'0','points'=>1],
]]+$source;
$table=['type'=>'table','prompt'=>'Complete the table.','points'=>4,'table'=>['rows'=>[
    ['Element','Symbol','Atomic number'],['Hydrogen',['answer'=>'H'],['answer'=>'1']],
    ['Helium',['answer'=>'He'],['answer'=>'9']]]]]+$source;
$cells=['type'=>'essay','prompt'=>"Complete the table.\nElement | Symbol | Atomic number\nHydrogen | ___ | ___\nHelium | ___ | ___",
    'tableCells'=>['H','1','He','9'],'points'=>4]+$source;
$cells['referenceKey']=stemStudioTableReference(stemStudioPromptTable($cells['prompt']),$cells['tableCells']);
$objectCells=$cells;
$objectCells['tableCells']=array_map(static fn($answer)=>['answer'=>$answer],$cells['tableCells']);
$written=['type'=>'essay','prompt'=>'Describe the role of chlorophyll.','referenceKey'=>'Captures light energy.']+$source;
$algebra=['type'=>'numfunc','prompt'=>'Square x.','variables'=>'x','expression'=>'x^2']+$source;
$exact=['type'=>'number','prompt'=>'Calculate. 7 + 5','number'=>'12','tolerance'=>'0']+$source;

$cases=[
    'number'=>[$number,'blind'],
    'calculation'=>[$number,'calculation'],
    'reconciliation'=>[$number,'reconciled'],
    'written quantity'=>[$essay,'blind'],
    'source comparison'=>[$essay+['sourceWarning'=>'Check the section directions against the original page.',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]],'blind'],
    'numeric choice'=>[$numericChoice,'blind'],
    'text choice'=>[$choice,'blind'],
    'labelled quantities'=>[$multi,'blind'],
    'mixed parts'=>[$parts,'fields'],
    'native mixed table'=>[$table,'fields'],
    'original table cells'=>[$cells,'fields'],
    'structured table cells'=>[$objectCells,'blind'],
];
foreach ($cases as $label=>[$item,$method]) {
    $q=legacyQuantityReceipt($item,$method);
    $job=legacyQuantityJob($q);
    // Assignment can use a saved revision without first opening the editor.
    legacyQuantityBlocked($q,$label);
    $restored=stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0];
    legacyQuantityHeld($restored,"Restored $label");
    legacyQuantityCheck(stemStudioImportRetryPlan($job,'fixture')===[],"$label triggered another import");
    if (isset($item['tableCells'])) {
        $answers=array_map(static fn($cell)=>$cell['answer']??$cell,$item['tableCells']);
        legacyQuantityCheck($restored['type']==='table' &&
            array_column(stemStudioTableAnswerCells($restored),'answer')===$answers,
            'Recovering a historical table lost its keys');
    } else {
        foreach (['number','referenceKey','correct','wrong1','parts','table'] as $field) {
            if (isset($item[$field])) legacyQuantityCheck($restored[$field]===$item[$field],"$label changed $field");
        }
    }
    $draft=json_decode(json_encode(['questions'=>[$restored]],JSON_THROW_ON_ERROR),true);
    legacyQuantityHeld(stemStudioNormalizeDraft($draft)['questions'][0],"Saved $label");
    $draft['questions'][0]['approved']=true;
    $approved=stemStudioNormalizeDraft($draft)['questions'][0];
    if (isset($item['table']) || isset($item['tableCells'])) {
        // The older receipt predates the independent periodic-table check.
        // A fresh teacher check alone cannot make helium's atomic number 9.
        legacyQuantityCheck(empty($approved['approved']) && $approved['table']['rows'][2][2]['answer']==='9' &&
            str_contains(stemStudioAtomicAnswerIssue($approved),'row 2, column 3'),
            "The contradictory atomic number was approved, edited or misplaced in $label");
        legacyQuantityBlocked($approved,$label);
        $fixed=$draft;
        $fixed['questions'][0]['table']['rows'][2][2]['answer']='2';
        $approved=stemStudioNormalizeDraft($fixed)['questions'][0];
    }
    legacyQuantityCheck($approved['approved']===true && stemStudioCompileQuestion($approved,true)['points']===$item['points'],
        "Approval did not release $label");
}

// Existing explicit decisions survive reopening, even if a historic automatic
// result on the same card has expired. Never put that edit in the import cache.
$old=legacyQuantityReceipt($number);
$teacher=legacyQuantityJob(['approved'=>true]+$old);
$approved=stemStudioLatestImport($teacher,null)['conversion']['draft']['questions'][0];
legacyQuantityCheck($approved['approved']===true && empty($approved['verified']) && empty($approved['answerVerified']) &&
    stemStudioCompileQuestion($approved,true)['points']===1 &&
    stemStudioImportRetryPlan($teacher,'fixture')===null,'Teacher approval lost or treated as automatic cache evidence');
foreach (['verified','answerVerified'] as $flag) {
    $partial=legacyQuantityJob([$flag=>false]+$old);
    legacyQuantityHeld(stemStudioLatestImport($partial,null)['conversion']['draft']['questions'][0],
        "Legacy result with $flag cleared");
}

legacyQuantityPass(legacyQuantityReceipt($written),'Written explanation');
legacyQuantityPass(legacyQuantityReceipt($algebra),'Algebraic expression');
// Numbers printed in the givens do not turn the student's text into a quantity.
$symbols=['type'=>'table','prompt'=>'Name the symbol of each element.','points'=>2,'table'=>['rows'=>[
    ['Element','Symbol','Atomic number'],['Hydrogen',['answer'=>'H'],'1'],['Helium',['answer'=>'He'],'2']]]]+$source;
legacyQuantityPass(legacyQuantityReceipt($symbols,'fields'),'Text table with numerical givens');
$arithmetic=['type'=>'multipart','prompt'=>'Calculate each.','parts'=>[
    ['type'=>'number','prompt'=>'a. 7 + 5','number'=>'12','points'=>1,'tolerance'=>'0'],
    ['type'=>'number','prompt'=>'b. 7 - 5','number'=>'2','points'=>1,'tolerance'=>'0'],
],'points'=>2]+$source;
legacyQuantityPass(legacyQuantityReceipt($arithmetic,'arithmetic-fields'),'Exact arithmetic fields');
legacyQuantityCheck(stemStudioVerifiedArithmetic($exact),'Local arithmetic stopped working');
$correct=['number'=>'5']+$number;
$correctTable=$table;
$correctTable['table']['rows'][2][2]['answer']='2';
foreach ([[$correct,'blind'],[$correct,'calculation'],[$correct,'reconciled'],[$correctTable,'fields'],
          [['correct'=>'Nitrogen','wrong1'=>'Oxygen']+$choice,'blind']] as [$q,$method]) {
    stemStudioRecordCheck($q,$method);
    legacyQuantityPass($q,"Current $method ".$q['type']);
}

// Merely editing the old key, even to the correct value, is not new evidence.
$editedTable=legacyQuantityReceipt($table,'fields');
$editedTable['table']=$correctTable['table'];
foreach ([['number'=>'5']+$old,$editedTable,['answerSeal'=>'invalid']+$old] as $changed) {
    legacyQuantityBlocked($changed,'Changed result');
    legacyQuantityCheck(stemStudioImportRetryPlan(legacyQuantityJob($changed),'fixture')===null,
        'Changed result was eligible for reuse');
}
$job=legacyQuantityJob($old);
legacyQuantityCheck(stemStudioImportRetryPlan($job,'different')===null,'A different fingerprint reused the old job');
foreach ([['diagram'=>['id'=>'studio-'.str_repeat('0',64)]],['sourceWarning'=>'Check the original drawing.']] as $extra) {
    $unsafe=legacyQuantityJob(legacyQuantityReceipt($extra+$number));
    legacyQuantityCheck(stemStudioImportRetryPlan($unsafe,'fixture')===null,'Bypassed image or source review');
}

// A different missing key may be retried. It must never send the historical
// answer back out for another verdict, including after the held copy is saved.
$held=['verified'=>false,'answerVerified'=>false,'verification'=>'']+$old;
$missing=['type'=>'essay','prompt'=>$exact['prompt'],'verified'=>false]+$source;
foreach ([$old,$held] as $first) {
    $job=legacyQuantityJob($first);
    legacyQuantityCheck(stemStudioImportRetryPlan($job,'fixture')===[],'Repeat reuse requested a paid conversion');
    $job['draft']['questions'][]=$missing;
    $job['draft']['reviewNotes']='1 responses need a manual key or rubric. ';
    $plan=stemStudioImportRetryPlan($job,'fixture');
    legacyQuantityCheck($plan===[1] || $plan===[],'A missing key retried a retired answer');
}

// Real request path with a disposable PNG and an in-memory private job.
// The Word permission check uses the same bytes as a fingerprint only.
$_SESSION=[];
stemStudioWorkspace(static function ($dir) use ($essay,$held,$cells,$missing,$exact) {
    global $DBH;
    $DBH=new PDO('sqlite::memory:');
    $DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INT,ownerid INT,kind TEXT,revision INT,document TEXT,modified INT)');
    $path=$dir.'/source.png';
    imagepng(imagecreatetruecolor(12,12),$path);
    $job=legacyQuantityJob(legacyQuantityReceipt($essay));
    $job['draft']['questions'][]=$held;
    $models=StemStudioWorksheetModels::models();
    $job['fingerprint']=stemStudioImportFingerprint($path,false,[],$models);
    $DBH->prepare("INSERT INTO imas_stemstudio VALUES(1,1,'lastImport',2,?,0)")->execute([json_encode($job,JSON_THROW_ON_ERROR)]);
    $fail=static fn()=>throw new LogicException('Reusing completed historical answers dispatched another conversion');
    $reuse=['reuse'=>'1'];
    $result=stemStudioSubmitImport($DBH,1,1,null,$path,'Again.png',false,$reuse,$fail);
    legacyQuantityCheck(!empty($result['reused']) && $result['importRevision']===2 &&
        empty($_SESSION['stem_model_calls']['worksheet']) && count($result['draft']['questions'])===2 &&
        stemStudioLoad($DBH,1,1,'lastImport')['document']===$job,'Reuse spent a request or displaced the original');
    foreach ($result['draft']['questions'] as $q) legacyQuantityHeld($q,'Repeated upload');
    legacyQuantityCheck(!stemStudioFreeWordPreview($path,$reuse,$models,$job),'Different document type reused a fingerprint');
    $job['fingerprint']=stemStudioImportFingerprint($path,true,[],$models);
    legacyQuantityCheck(stemStudioFreeWordPreview($path,$reuse,$models,$job) &&
        !stemStudioFreeWordPreview($path,['reuse'=>'0'],$models,$job),'Word preview lost the reuse choice');

    // Repair the other question. The returned table must still need approval,
    // and the actual stored job must remain reusable on the next upload.
    $job['fingerprint']=stemStudioImportFingerprint($path,false,[],$models);
    $job['draft']['questions']=[legacyQuantityReceipt($cells,'fields'),$missing];
    $job['draft']['reviewNotes']='1 responses need a manual key or rubric. ';
    $DBH->prepare("UPDATE imas_stemstudio SET document=? WHERE kind='lastImport'")
        ->execute([json_encode($job,JSON_THROW_ON_ERROR)]);
    $repair=static function ($input) use ($exact) {
        legacyQuantityCheck($input['retryIndices']===[1],'A targeted retry included the original table');
        $draft=$input['retryDraft'];
        stemStudioUpdateVerification($exact);
        $draft['questions'][1]=$exact;
        $draft['reviewNotes']='';
        return ($input['deferRecovery']??false)===true ? $draft : stemStudioRecoverWorksheetFields($draft);
    };
    $result=stemStudioSubmitImport($DBH,1,1,null,$path,'Retry.png',false,$reuse,$repair);
    $stored=stemStudioLoad($DBH,1,1,'lastImport')['document'];
    legacyQuantityCheck(stemStudioImportRetryPlan($stored,$stored['fingerprint'])===[],
        'A successful repair lost eligibility for free reuse');
    $calls=$_SESSION['stem_model_calls']['worksheet']??[];
    $repeat=stemStudioSubmitImport($DBH,1,1,null,$path,'Repeat.png',false,$reuse,$fail);
    legacyQuantityCheck(!empty($repeat['reused']) && ($_SESSION['stem_model_calls']['worksheet']??[])===$calls,
        'Completed repair consumed another request');
    $latest=stemStudioLatestImport($stored,null)['conversion'];
    foreach ([$result,$repeat,$latest] as $response) {
        [$grid,$answer]=$response['draft']['questions'];
        legacyQuantityHeld($grid,'Table after a missing-key retry');
        legacyQuantityCheck($grid['type']==='table' && array_column(stemStudioTableAnswerCells($grid),'answer')===$cells['tableCells'] &&
            $answer['number']==='12' && $answer['verified'],'Recovery lost table cells or the newly checked answer');
        legacyQuantityCheck((stemStudioReconnectGroups($response['draft'],1,1)[0]['indices']??[])===[0,1],
            'Local table recovery detached the questions from their source');
    }
});
echo "Historical numeric answers require review and reuse the saved import without another conversion.\n";
