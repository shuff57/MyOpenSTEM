<?php
// Synthetic stale approvals. Check normalization and assignment independently.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function tableApprovalCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function tableApprovalTrial(array $cell,bool $hold): void {
    $q=['type'=>'table','worksheetImport'=>true,'title'=>'Garden','points'=>5,'prompt'=>'Complete the entries.',
        'table'=>['rows'=>[['Sample','Result'],['A',['answer'=>'0']],['B',$cell+['weight'=>2]]]],
        'approved'=>true,'verified'=>true,'answerVerified'=>true,'verification'=>'Prior review',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],'answerCheck'=>'fields'];
    $q['answerSeal']=stemStudioAnswerSeal($q);
    $draft=stemStudioNormalizeDraft(['questions'=>[$q]]);
    tableApprovalCheck(stemStudioNormalizeDraft(json_decode(json_encode($draft),true))===$draft,'Unstable reload');
    $next=$draft['questions'][0];
    tableApprovalCheck($next['table']===$q['table'] && $next['points']===$q['points'],'Reload changed cell data or points');
    tableApprovalCheck(stemStudioUnresolvedTableKeys($q)===$hold && $next['approved']===!$hold,'Wrong approval after reload');
    if ($hold) {
        tableApprovalCheck(!$next['verified'] && !$next['answerVerified'] && empty($next['verification']) &&
            $next['answerCheck']===$q['answerCheck'] && $next['answerSeal']===$q['answerSeal'] &&
            $next['sourceCheck']===$q['sourceCheck'],'A missing key retained approval or lost its evidence');
        $unset=$q;
        unset($unset['approved']);
        stemStudioUpdateVerification($unset);
        tableApprovalCheck(!array_key_exists('approved',$unset) && !$unset['verified'] && !$unset['answerVerified'],
            'An incomplete table acquired an approval flag or stayed verified');
    }
    foreach ([$q,$next] as $candidate) {
        try {
            $compiled=stemStudioCompileQuestion($candidate,true);
            tableApprovalCheck(!$hold && $compiled['points']===5,'Unexpected admission to assignment');
        } catch (InvalidArgumentException $e) {
            tableApprovalCheck($hold,'Rejected a confirmed key or teacher-graded field');
        }
    }
}

foreach (['','  ','?','???','__','___','[blank]','null','{}','[]','[[]]','review','Unknown','UNDeterMined',
    'Unresolved','Unreadable','not enough information'] as $marker) {
    tableApprovalTrial(['answer'=>$marker],true);
    tableApprovalTrial(['answer'=>$marker,'grading'=>'written'],false);
    if (trim($marker)!=='') tableApprovalTrial(['answer'=>$marker,'grading'=>'text'],false);
}
tableApprovalTrial(['answer'=>'?','options'=>['?','increase']],false);
tableApprovalTrial(['answer'=>'','options'=>['?','increase']],true);
tableApprovalTrial(['answer'=>'','grading'=>'text'],true);
tableApprovalTrial(['answer'=>'?','grading'=>'number','tolerance'=>'0'],true);
tableApprovalTrial(['answer'=>'0','grading'=>'number','tolerance'=>'0'],false);
tableApprovalTrial(['answer'=>'unknown substance'],false);
tableApprovalCheck(!stemStudioUnresolvedTableKeys(['type'=>'table','table'=>['rows'=>[['A'],[['answer'=>'?']]]]]),
    'Hand-authored questions must not inherit an import hold');
echo "Imported table approval passed ($checks checks)\n";
