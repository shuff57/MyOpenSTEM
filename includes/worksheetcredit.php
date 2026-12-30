<?php
require_once __DIR__.'/questionpartpoints.php';

// Both page readers transcribe credit independently. Keep this separate
// from drawing coordinates, response counts and the proposed answer key.
const STEM_STUDIO_CREDIT_RULES = <<<'CREDIT'
Read credit directly from the original page for each exercise. credit.total is the printed point total as a decimal string, or "" if absent. Apply explicit section rules such as "3 points each" to each affected exercise. credit.parts contains one decimal string per separately weighted part in printed order, or [] when no part scores are printed. For a 4-point question use e.g. {"total":"4","parts":["1.5","2.5"]}. With no printed credit use {"total":"","parts":[]}. Never infer weights, split a printed total, or use a page total, label, example, unit, graph point or student score. For incomplete weights, optional or bonus scores, unequal cell values or unclear rules set credit.parts to ["?"]. Put scoring annotations in credit. Keep all directions and conditions for earning credit in the prompts.
CREDIT;

function stemStudioCreditSchema(): array {
    return ['type'=>'object','additionalProperties'=>false,'required'=>['total','parts'],
        'properties'=>['total'=>['type'=>'string'],'parts'=>['type'=>'array','items'=>['type'=>'string']]]];
}

function stemStudioPrintedTotal($value): ?int {
    return is_string($value) && preg_match('/^[1-9][0-9]{0,3}(?:\.0{1,2})?$/D',$value) &&
        (int)$value<=9998 ? (int)$value : null;
}

// Preserve the distinction between no assigned total and a printed one
// point, especially on tables. Constrain the spelling before using the
// same hundredths and total validation as the assignment editor.
function stemStudioPrintedCredit($credit): ?array {
    if (!is_array($credit) || count($credit)!==2 || !is_string($credit['total']??null) ||
        !is_array($credit['parts']??null) || !array_is_list($credit['parts']) || count($credit['parts'])>26) return null;
    $whole=$credit['total'];
    $parts=$credit['parts'];
    $total=stemStudioPrintedTotal($whole);
    if ($whole!=='' && $total===null) return null;
    if ($parts) {
        foreach ($parts as $part) if (!is_string($part) ||
            !preg_match('/^(?:[0-9]{1,4}(?:\.[0-9]{1,2})?|\.[0-9]{1,2})$/D',$part)) return null;
        try { [$parts,$sum]=parseQuestionPartPoints($parts); }
        catch (InvalidArgumentException $e) { return null; }
        if ($total!==null && $total!==$sum) return null;
        $total=$sum;
    }
    return ['total'=>$total,'parts'=>$parts];
}

function stemStudioCreditNotice(): string {
    return _('Check the printed points and each part’s share against the worksheet. The assigned values need your review.');
}

function stemStudioHoldPrintedCredit(array &$q): void {
    $q['sourcePointsReview']=true;
    $notice=stemStudioCreditNotice();
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
}

// Autosave keeps incomplete fields editable. It must not preserve approval
// for a distribution the native compiler would refuse. Best-of questions
// retain inactive shares for when the teacher returns to individual grading.
function stemStudioValidDraftCredit(array $q): bool {
    $total=filter_var($q['points']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>9998]]);
    if ($total===false || is_bool($q['points'])) return false;
    if (($q['type']??'')!=='multipart') return true;
    $parts=$q['parts']??null;
    if (!is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>26) return false;
    if (array_key_exists('bestOf',$q)) return is_int($q['bestOf']) && $q['bestOf']>0 &&
        $q['bestOf']<count($parts) && count($parts)<=6;
    $values=[];
    foreach ($parts as $part) {
        if (!is_array($part) || !is_numeric($part['points']??null)) return false;
        $values[]=$part['points'];
    }
    try { return parseQuestionPartPoints($values)[1]===$total; }
    catch (InvalidArgumentException $e) { return false; }
}

// A clear bracketed annotation can contradict two otherwise matching
// reports. Ordinary instructions such as "Plot 3 points" do not qualify.
function stemStudioPrintedCreditConflict(string $text,?float $amount): bool {
    if (!preg_match_all('/(?:[\[(]\h*|\bworth\h+)(\d+(?:\.\d+)?|\.\d+)\h*(?:pts?|points?|marks?)\b/iu',$text,$m))
        return false;
    foreach ($m[1] as $number) if ($amount===null || (float)$number!==$amount) return true;
    return false;
}

function stemStudioEvenCredit(int $total,int $count,int $index): int|float {
    $cents=$total*100;
    return (intdiv($cents,$count)+($index<$cents%$count?1:0))/100;
}

// Called only after auditing the complete page, before any solver runs.
// A disagreement must not discard the exercises or trigger another call.
function stemStudioApplyPrintedCredit(array &$q,array $row,array $check): void {
    $read=stemStudioPrintedCredit($row['credit']??null);
    $audit=stemStudioPrintedCredit($check['credit']??null);
    $count=count($q['parts']??[]);
    if (!$read || !$audit) {
        stemStudioHoldPrintedCredit($q);
        // Incomplete weights cannot erase a separately confirmed total.
        $total=stemStudioPrintedTotal($row['credit']['total']??null);
        if ($total===null || $total!==stemStudioPrintedTotal($check['credit']['total']??null)) return;
        $parts=[];
    } else {
        if ($read['total']!==$audit['total']) {
            stemStudioHoldPrintedCredit($q);
            return;
        }
        $total=$read['total'];
        $parts=$read['parts'];
        if ($parts!==$audit['parts'] || ($parts && count($parts)!==$count)) {
            // Never project cell weights onto a table or an unconfirmed
            // response order onto a set of independently graded parts.
            stemStudioHoldPrintedCredit($q);
            $parts=[];
        }
    }
    if (stemStudioPrintedCreditConflict($q['prompt'],$total)) stemStudioHoldPrintedCredit($q);
    foreach ($q['parts']??[] as $i=>$part) if (stemStudioPrintedCreditConflict($part['prompt'],$parts[$i]??null))
        stemStudioHoldPrintedCredit($q);
    if ($total===null) return;
    $q['points']=$total;
    if ($q['type']==='essay' && str_contains($q['prompt'],'|')) $q['sourceTablePoints']=true;
    if ($count) {
        foreach ($q['parts'] as $i=>&$part)
            $part['points']=$parts[$i]??stemStudioEvenCredit($total,$count,$i);
        unset($part);
    }
}
