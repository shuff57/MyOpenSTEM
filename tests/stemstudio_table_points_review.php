<?php
// A shared page check and correct answers cannot resolve conflicting points.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetcredit.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function rowCreditCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}

function rowCredit(int $value,bool $keyed,int $printed=1,int $audit=1): array {
    $q=['type'=>'essay','worksheetImport'=>true,'sourcePage'=>1,'points'=>1,
        'prompt'=>"Complete the table.\nInput | Double input\n$value | ___",
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]];
    stemStudioApplyPrintedCredit($q,['credit'=>['total'=>(string)$printed,'parts'=>[]]],
        ['credit'=>['total'=>(string)$audit,'parts'=>[]]]);
    if ($keyed) {
        $q['referenceKey']=(string)(2*$value);
        stemStudioRecordCheck($q,'blind');
    }
    return $q;
}

foreach ([false,true] as $keyed) {
    $merge=$keyed?'stemStudioMergeKeyedRows':'stemStudioMergeTableRows';
    $a=rowCredit(2,$keyed);
    $b=rowCredit(3,$keyed);
    $held=rowCredit(4,$keyed,1,2);
    rowCreditCheck(!empty($held['sourcePointsReview']) && !empty($held['sourceWarning']),
        'The two readings disagree about the third row.');
    foreach ([[$a,$held],[$held,$b],[$a,$held,$b]] as $rows) {
        $draft=['questions'=>$rows];
        $merge($draft);
        rowCreditCheck($draft['questions']===$rows,"$merge must preserve each held row and never join across it.");
    }
    // Adjacent compatible rows can still join on either side of the hold.
    $draft=['questions'=>[$a,$b,$held,rowCredit(5,$keyed),rowCredit(6,$keyed)]];
    $merge($draft);
    $qs=$draft['questions'];
    rowCreditCheck(array_column($qs,'points')===[2,1,2] && $qs[1]===$held,
        "$merge must isolate the disagreement and keep the confirmed row totals.");
    if (!$keyed) {
        rowCreditCheck(count(stemStudioPromptTable($qs[0]['prompt'])['blanks'])===2 &&
            !empty($qs[0]['sourceTablePoints']),'The joined pre-solve table still has two blanks and explicit credit.');
    } else {
        rowCreditCheck(!empty($qs[0]['verified']) && !empty($qs[2]['verified']) &&
            array_column(stemStudioTableAnswerCells($qs[2]),'answer')===['10','12'],
            'Clean rows retain their checked answers in order.');
    }
    rowCreditCheck(!stemStudioSourceReady($qs[1]) && empty($qs[1]['verified']),
        'A page check and even a correct blind answer cannot confirm disputed points.');
}
echo "$checks worksheet table points review checks passed.\n";
