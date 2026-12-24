<?php
require_once __DIR__.'/questionpartpoints.php';
require_once __DIR__.'/worksheetfieldkeys.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetresponses.php';

// A wrapped second label may hide a missing or repeated response. Require
// another token after the punctuation. A quantity can end with "2 g."
// or use a parenthesized unit, such as "(3 m)²".
function stemStudioLegacyNestedLabel(string $text): bool {
    $text=preg_replace('/\(\h*[+-]?\d+(?:\.\d+)?\h+[a-z]\h*\)/iu',' ',$text);
    return (bool)preg_match('/(?:^|[\s;,])(?:\(?(?:[a-z]|\d{1,2})\)(?=\s+\S|[\p{L}0-9])|(?:[a-z]|\d{1,2})[.:]\s+\S)/iu',$text);
}

// Independently read a complete a, b, c ... or 1, 2, 3 ... sequence on each
// side. Bare letters are permitted only in a run of at least three prompts,
// never as evidence of a key. Do not guess from an unlabelled list's length.
function stemStudioLegacyLabels(array $lines, bool $prompts): ?array {
    $values=[];
    foreach ($lines as $i=>$line) {
        if (!preg_match('/^(\((?:[a-z]|\d{1,2})\)|(?:[a-z]|\d{1,2})[.):]|[a-z])\h+(\S.*)$/isuD',
            trim($line),$row)) return null;
        $label=trim($row[1],'().:');
        if (!$i) {
            $first=$label;
            $style=str_replace($label,'#',$row[1]);
            if (!in_array($first,['a','A','1'],true)) return null;
            if ($style==='#' && (!$prompts || count($lines)<3 || $first!=='a')) return null;
        }
        $expected=$first==='1' ? (string)($i+1) : chr(ord($first)+$i);
        if ($row[1]!==str_replace('#',$expected,$style)) return null;
        if ($style==='#' && preg_match('/^[=+<>×÷]/u',$row[2])) return null;
        if (stemStudioLegacyNestedLabel($row[2])) return null;
        if (!$prompts && (!stemStudioFieldAnswer($row[2]) || preg_match(STEM_STUDIO_BLANK,$row[2]) ||
            preg_match('/^(?:review|unknown|undetermined|not enough information|uncertain|missing|not provided|n\/a|answers? (?:may )?vary|\?+)[.!]?$/iuD',$row[2]))) return null;
        $values[$label]=$row[2];
    }
    return $values;
}

// A saved multipart can contain a labelled private reference but no references
// on its written parts. Preserve the shared work verbatim. Never rewrite an
// existing part key (even an empty one), native answer, rubric or teacher edit.
function stemStudioRecoverLegacyFields(array &$item): void {
    if (($item['type']??null)!=='multipart' || ($item['worksheetImport']??null)!==true ||
        !empty($item['approved']) || !is_int($item['points']??null) ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>2000 ||
        !is_string($item['referenceKey']??null) || mb_strlen($item['referenceKey'])>4000 ||
        !mb_check_encoding($item['referenceKey'],'UTF-8') || !mb_check_encoding($item['prompt'],'UTF-8') ||
        !is_string($item['sourceWarning']??'') || !is_array($item['parts']??null) ||
        !array_is_list($item['parts']) || count($item['parts'])<2 || count($item['parts'])>12 ||
        array_diff(array_keys($item),['title','type','points','worksheetImport','sourcePage','sourceLabel',
            'sourceWarning','prompt','diagram','referenceKey','approved','answerCheck','answerSeal',
            'sourceCheck','verification','verified','answerVerified','parts']) ||
        stemStudioOptionalParts($item) || preg_match('/\b(?:choose|select|pick|optional|either|bonus|extra credit)\b/iu',$item['prompt'])) return;
    foreach ($item['parts'] as $part) {
        if (($part['type']??null)!=='essay' || !isset($part['points']) || !is_string($part['prompt']??null) ||
            mb_strlen($part['prompt'])>2000 || array_diff(array_keys($part),['type','prompt','points'])) return;
    }
    if (stemStudioMergedResponseBlanks($item)) return;
    try {
        if (parseQuestionPartPoints(array_column($item['parts'],'points'))[1]!==$item['points']) return;
    } catch (InvalidArgumentException $e) { return; }
    $prompts=stemStudioLegacyLabels(array_column($item['parts'],'prompt'),true);
    if (!$prompts || count(array_unique(preg_replace('/\s+/u',' ',$prompts)))!==count($prompts)) return;
    $lines=stemStudioLetteredKeyLines($item['referenceKey']);
    // Keep a single shared assumption or formula on the parent. Never drop
    // a possible response, or join arbitrary prose after an answer.
    if (count($lines)===count($prompts)+1 && mb_strlen($lines[0])<=300 &&
        preg_match('/^(?:Using|Given|Assume|Assuming)\h+\S/iu',$lines[0]) &&
        !stemStudioLegacyNestedLabel($lines[0]) &&
        !preg_match('/\b(?:answer|part|solution)s?\b|_{2,}|\[blank\]/iu',$lines[0]))
        array_shift($lines);
    if (count($lines)!==count($prompts)) return;
    $answers=stemStudioLegacyLabels($lines,false);
    if (!$answers || array_keys($prompts)!==array_keys($answers)) return;

    $copy=$item;
    foreach (array_keys($prompts) as $i=>$label) $copy['parts'][$i]['referenceKey']=$answers[$label];
    if (stemStudioUnkeyedMultipart($copy)) return;
    $obsolete=[
        _('Check the part labels and missing answers. The private reference could not be matched in order.'),
        _('Some parts lack individual answers. Check each part and add its answer or approve manual grading before assigning.')
    ];
    $copy['sourceWarning']=trim(str_replace($obsolete,'',$copy['sourceWarning']??''));
    stemStudioHoldResponseLayout($copy,_('Check each matched answer before approving. Grade the written responses manually.'));
    if (mb_strlen($copy['sourceWarning'])>500) return;
    $item=$copy;
}
