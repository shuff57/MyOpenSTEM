<?php
require_once __DIR__.'/worksheetresult.php';

// Older sealed references need a broader conflict check than the strict
// sequential parser used to create fields. This parser can veto a check,
// never generate a new key. Recognise printed labels only, including (i)–
// (xii), and leave decimals, names and unlabelled prose alone.
function stemStudioSealedLabel(string $line): ?array {
    $tag='(?:[a-z]|\d{1,3}|ii|iii|iv|vi{1,3}|ix|xi{1,2})';
    if (!preg_match('/^(\('.$tag.'\)|'.$tag.'[.):])\h+(\S.*)$/isuD',trim($line),$row)) return null;
    return [strtolower(trim($row[1],'().:')),trim($row[2])];
}

// Earlier checks did not record enough information to recheck the final
// quantities and selected options. Leave other signatures unchanged,
// including local arithmetic and the source grid used by split tables.
function stemStudioNeedsResultCheck(array $item): bool {
    if (empty($item['worksheetImport']) ||
        !in_array($item['answerCheck']??null,['blind','fields','calculation','reconciled','option-set','diagram-reading'],true)) return false;
    $quantity=static function($value): bool {
        if (!is_string($value)) return false;
        $answer=stemStudioSealedLabel($value)[1]??$value;
        return stemStudioQuantitativeKey(['type'=>'essay','answer'=>$answer]);
    };
    foreach ([$item,...(is_array($item['parts']??null)?$item['parts']:[])] as $part) {
        $type=$part['type']??null;
        if (in_array($type,['number','choices'],true)) return true;
        if ($type==='essay' && $quantity($part['referenceKey']??null)) return true;
    }
    if (is_array($item['tableCells']??null)) {
        foreach ($item['tableCells'] as $cell) if ($quantity($cell['answer']??$cell)) return true;
    }
    if (is_array($item['table']['rows']??null)) {
        foreach ($item['table']['rows'] as $row) {
            if (!is_array($row)) continue;
            foreach ($row as $cell) if (is_array($cell) && $quantity($cell['answer']??null)) return true;
        }
    }
    return false;
}

// Only the server can issue an independent model check. Bind it to the
// entire item, including diagrams, parts and source warnings. Browser JSON
// round trips may reorder properties or serialize integral floats as ints.
function stemStudioAnswerSeal(array $item): ?string {
    return stemStudioAnswerSignature($item,stemStudioNeedsResultCheck($item)?'studio-result-v2':'studio-answer-v1');
}

// Restore the unchanged conversion at no additional cost. This test
// never provides evidence that the proposed answers are correct.
function stemStudioRetiredResult(array $item): bool {
    return is_string($item['answerSeal']??null) && stemStudioNeedsResultCheck($item) &&
        ($prior=stemStudioAnswerSignature($item,'studio-answer-v1'))!==null && hash_equals($prior,$item['answerSeal']);
}

function stemStudioAnswerSignature(array $item,string $purpose): ?string {
    $secret=$GLOBALS['CFG']['GEN']['filesigsecret']??null;
    if (is_array($secret)) $secret=$secret[0]??null;
    if (!is_string($secret) || strlen($secret)<16) return null;
    unset($item['answerSeal'],$item['verified'],$item['answerVerified'],$item['verification'],$item['approved']);
    $sort=static function (&$value) use (&$sort) {
        if (!is_array($value)) return;
        if (!array_is_list($value)) ksort($value,SORT_STRING);
        foreach ($value as &$child) $sort($child);
    };
    $sort($item);
    $json=json_encode($item,0,64);
    if ($json===false) return null;
    return hash_hmac('sha256',$purpose."\0".$json,$secret);
}
