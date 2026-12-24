<?php
// Exercise old signed imports, cache reopening and the actual assignment gate offline.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('k',32)];
function unkeyedCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$question=['type'=>'multipart','worksheetImport'=>true,'points'=>2,'sourcePage'=>1,
    'prompt'=>'Consider a neutral atom of gold.','referenceKey'=>"Element: Gold\nNet charge: 0",
    'parts'=>[
        ['type'=>'essay','prompt'=>'Name the element.','points'=>1],
        ['type'=>'number','prompt'=>'Give its net charge.','number'=>'0','points'=>1]
    ]];
foreach (['blind','calculation','reconciled'] as $method) {
    $legacy=$question+['answerCheck'=>$method,'verified'=>true,'answerVerified'=>true,
        'verification'=>'Verified','sourceWarning'=>'Check the heading.',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
    $legacy['answerSeal']=stemStudioAnswerSeal($legacy);
    unkeyedCheck(!stemStudioVerifiedArithmetic($legacy),'Trusted a previously signed shared answer');
    $job=['state'=>'ready','fingerprint'=>'same','draft'=>['questions'=>[$legacy]]];
    unkeyedCheck(stemStudioImportRetryPlan($job,'same')===null,'Reused an unsplittable answer as an exact hit');
    try {
        stemStudioCompileQuestion($legacy,false);
        throw new RuntimeException('Assigned without a key or approval');
    } catch (InvalidArgumentException $e) {
        unkeyedCheck(str_contains($e->getMessage(),'approve'),'Wrong assignment rejection');
    }
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$legacy]]);
    $held=$draft['questions'][0];
    unkeyedCheck(!$held['verified'] && !$held['answerVerified'] && $held['verification']==='' &&
        str_contains($held['sourceWarning'],'Check the heading.') &&
        str_contains($held['sourceWarning'],'manual grading'),'Missing teacher review warning');
    unkeyedCheck($draft===stemStudioRecoverWorksheetFields($draft),'Duplicate warning on reopen');
    unkeyedCheck($held['parts']===$legacy['parts'] && $held['referenceKey']===$legacy['referenceKey'],
        'A review hold must preserve the original evidence');
    $held['approved']=true;
    unkeyedCheck(stemStudioRecoverWorksheetFields(['questions'=>[$held]])['questions'][0]===$held,
        'Changed an approved draft');
    unkeyedCheck(stemStudioCompileQuestion($held,false)['points']===2,'Manual grading was blocked');
}
foreach ([null,false,0,''," \t\n","\u{00a0}",'[]','[blank]','[{"kind":"essay","stem":"A question"}]',
    $question['referenceKey'],['Gold']] as $bad) {
    $q=$question;
    $q['parts'][0]['referenceKey']=$bad;
    stemStudioRecordCheck($q,'blind');
    unkeyedCheck(!$q['verified'] && !$q['answerVerified'],'Accepted a missing or copied reference');
}
$keyed=$question;
$keyed['parts'][0]['referenceKey']='Gold';
stemStudioRecordCheck($keyed,'blind');
unkeyedCheck($keyed['verified'] && stemStudioCompileQuestion($keyed,false)['points']===2,
    'Blocked a keyed written part or zero answer');
foreach ([['type'=>'number','number'=>0],['type'=>'string','blankanswer'=>'0'],['type'=>'essay','referenceKey'=>'0'],
    ['type'=>'choices','correct'=>'Gold'],['type'=>'multans','correct'=>'Gold','correct2'=>'Silver'],
    ['type'=>'numfunc','expression'=>'x'],['type'=>'chemeqn','equation'=>'2H2+O2->2H2O'],
    ['type'=>'matching','match1'=>'Gold']] as $native) {
    $q=$keyed;
    $q['parts'][1]=$native+['prompt'=>'Answer the second part.','points'=>1];
    stemStudioRecordCheck($q,'blind');
    unkeyedCheck($q['verified'],'Required an essay reference for a native answer');
    $q['parts'][1]=['type'=>$native['type'],'prompt'=>'Answer the second part.','points'=>1];
    stemStudioRecordCheck($q,'blind');
    unkeyedCheck(!$q['verified'],'Verified a missing native answer');
}
unset($question['worksheetImport']);
unkeyedCheck(stemStudioCompileQuestion($question,false)['points']===2,'Blocked teacher-authored writing');

// A signed key for just the first conversion used to award full credit for
// "400" alone. Check the actual assignment path and previously stored flags.
$conversion=['type'=>'number','number'=>'400','points'=>3,'worksheetImport'=>true,
    'prompt'=>"Convert each length to cm:\n4 m = ___\n25 mm = ___"];
$labels=['type'=>'essay','points'=>3,'worksheetImport'=>true,
    'prompt'=>'Label the plant cell. A: ___; B: [blank]; C: ___',
    'referenceKey'=>"A: Nucleus\nB: Cell wall\nC: Chloroplast"];
$nested=['worksheetImport'=>true]+$question;
$nested['parts'][0]['referenceKey']='Gold';
$nested['parts'][0]['prompt']='Element: ___; symbol: ___';
foreach ([$conversion,$labels,$nested] as $item) {
    foreach (['blind','calculation','reconciled'] as $method) {
        $fresh=$item;
        stemStudioRecordCheck($fresh,$method);
        unkeyedCheck(!$fresh['verified'] && !$fresh['answerVerified'] && stemStudioSolutionEvidence($fresh)!==null,
            'Whole-answer agreement cannot establish a response for each blank');
        $legacy=$fresh;
        $legacy['verified']=$legacy['answerVerified']=true;
        $legacy['verification']='Verified';
        $job=['state'=>'ready','fingerprint'=>'same','draft'=>['questions'=>[$legacy]]];
        unkeyedCheck(stemStudioImportRetryPlan($job,'same')===null,'Unresolved merged blanks were reusable');
        foreach ([$fresh,$legacy] as $before) {
            $draft=stemStudioRecoverWorksheetFields(['questions'=>[$before]]);
            unkeyedCheck($draft===stemStudioRecoverWorksheetFields($draft),'Merged warning was not stable');
            $held=$draft['questions'][0];
            unkeyedCheck(!$held['verified'] && !$held['answerVerified'] && $held['verification']==='' &&
                str_contains($held['sourceWarning'],'one response field') && array_intersect_key($held,$item)===$item,
                'Review must preserve the teacher key, points and prompt');
            $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
            foreach ([$before,$saved] as $unapproved) {
                try {
                    stemStudioCompileQuestion($unapproved,true);
                    throw new RuntimeException('Assigned multiple blanks with a single checked answer');
                } catch (InvalidArgumentException $e) {
                    // Approval cannot split one scalar field, so do not ask for it.
                    unkeyedCheck(str_contains($e->getMessage(),
                        $held['type']==='number'?'one graded field':'approve'),'Wrong assignment rejection');
                }
            }
            $held['approved']=true;
            if ($held['type']==='number') {
                try {
                    stemStudioCompileQuestion($held,true);
                    throw new RuntimeException('Approved one numeric field for two separate conversions');
                } catch (InvalidArgumentException $e) {
                    unkeyedCheck(str_contains($e->getMessage(),'one graded field'),'Wrong approved scalar rejection');
                }
                $saved=stemStudioNormalizeDraft(['questions'=>[$held]])['questions'][0];
                unkeyedCheck(!$saved['approved'] && !$saved['verified'] && $saved['number']==='400',
                    'A stale approval survived or the original key was lost');
                continue;
            }
            unkeyedCheck(stemStudioRecoverWorksheetFields(['questions'=>[$held]])['questions'][0]===$held &&
                stemStudioCompileQuestion($held,true)['points']===$item['points'],'Teacher decision was not preserved');
        }
    }
}
$single=['prompt'=>'4 m = ___ cm']+$conversion;
foreach ([['type'=>'string','blankanswer'=>'400'],['type'=>'numfunc','expression'=>'x','variables'=>'x']] as $native) {
    $q=$native+['prompt'=>$conversion['prompt'],'worksheetImport'=>true,'points'=>2];
    stemStudioRecordCheck($q,'blind');
    unkeyedCheck(!$q['verified'],'A typed field covered multiple blanks');
}
$separate=$keyed;
$separate['parts'][0]['prompt']='Element: ___';
$separate['parts'][1]['prompt']='Charge: [blank]';
foreach ([$single,$separate] as $control) {
    stemStudioRecordCheck($control,'blind');
    unkeyedCheck($control['verified'],'Single answer or distinct fields were incorrectly held');
}
// A work grid is not a set of independent numeric answers. A bare value
// still cannot certify the requested work without teacher review.
$workGrid=['prompt'=>"Show your work.\nFormula | Substitution | Answer\n___ | ___ | ___"]+$single;
unkeyedCheck(!stemStudioMergedResponseBlanks($workGrid),'Misread a work grid as separate answers');
stemStudioRecordCheck($workGrid,'blind');
unkeyedCheck(!$workGrid['verified'] && !$workGrid['answerVerified'],'A number alone verified the required work');
$workGrid['approved']=true;
unkeyedCheck(stemStudioCompileQuestion($workGrid,true)['points']===3,'A teacher cannot choose numeric grading');
$recoverable=['prompt'=>"Identify the parts.\nA. ___\nB. ___",'referenceKey'=>"A. Nucleus\nB. Cell wall"]+$labels;
stemStudioRecordCheck($recoverable,'blind');
$recoverable['verified']=$recoverable['answerVerified']=true;
$job=['state'=>'ready','fingerprint'=>'same','draft'=>['questions'=>[$recoverable]]];
unkeyedCheck(stemStudioImportRetryPlan($job,'same')===[],'Signed, separable blanks should recover locally');
$split=stemStudioRecoverWorksheetFields($job['draft'])['questions'][0];
unkeyedCheck(!$split['verified'] && array_column($split['parts'],'referenceKey')===['Nucleus','Cell wall'],
    'Local recovery must retain both answers for teacher review');
$job['draft']['questions'][0]['referenceKey']="A. Cytoplasm\nB. Cell wall";
unkeyedCheck(stemStudioImportRetryPlan($job,'same')===null,'A changed reference bypassed the old signature');
echo "Unkeyed import review passed\n";
