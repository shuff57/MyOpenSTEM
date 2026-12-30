<?php
// "First" and "second" may just enumerate the two members of an equal
// pair. A positional scorer cannot distinguish a swap from two mistakes.
// Require adjacent, unpositioned labels for the same figure or subfigure.
function stemStudioUnorderedAngleSlots(array $q): array {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' || !empty($q['approved']) ||
        isset($q['qid']) || isset($q['bestOf']) || !empty($q['variants']) || !is_string($q['prompt']??null) ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) || count($q['parts'])>26) return [];
    $text=trim(preg_replace('/\s+/u',' ',$q['prompt']));
    if (!preg_match('/\bangles\b/iu',$text) ||
        !preg_match('/\b(?:equal|congruent|same (?:size|measure))\b/iu',$text) ||
        !preg_match('/\b(?:identify|label|mark|name|list|give|which|find)\b/iu',$text)) return [];
    $ordered='/\b(?:(?:anti|counter)?clockwise|order(?:ed)?|starting|start|begin|from|before|after|then|'.
        'first|second|1st|2nd|respectively|left to right|right to left|top to bottom|bottom to top|'.
        'smaller|larger|smallest|largest|ascending|descending)\b/iu';
    if (preg_match($ordered,preg_replace('/\b(?:in )?(?:any|either) order\b/iu','',$text))) return [];
    $slots=[];
    $prior=null;
    foreach ($q['parts'] as $i=>$part) {
        $field=$q['responseLayout']['fields'][$i]??null;
        if (!in_array($part['type']??null,['string','essay'],true) || isset($part['pin']) ||
            !is_string($part['prompt']??null) || ($field['kind']??null)!=='label' || ($field['box']??null)!==[] ||
            !preg_match('/^(?:(.{1,80}?)\h*[:–—-]\h*)?(first|second|1st|2nd)\h+(?:equal\h+)?angle'.
                '(?:\h+to\h+(?:label|mark|name))?\h*[:.?]?\h*(?:_{2,}|\[blank\])?\h*[.]?$/iuD',
                trim($part['prompt']),$m) || preg_match($ordered,$m[1])) {
            $prior=null;
            continue;
        }
        if (in_array(strtolower($m[2]),['first','1st'],true)) {
            $prior=$m[1];
            continue;
        }
        if ($prior===$m[1]) {
            $slots[$i-1]=true;
            $slots[$i]=true;
        }
        $prior=null;
    }
    return $slots;
}

// A short type name and that same name followed by "triangle" identify
// the same class. Only add the short form to a newly keyed, audited label.
// Do not infer a classification from the diagram or change existing keys.
function stemStudioTriangleShortName(array $q,int $i,array $part): ?string {
    if (!stemStudioAuditedField($q,$i,'label') || !empty($q['approved']) ||
        array_intersect(array_keys($q),['qid','bestOf','variants','answerSeal','answerCheck']) ||
        !empty($part['casesensitive']) || ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='' ||
        !preg_match('/^(isosceles|equilateral|scalene) triangle$/iD',$part['blankanswer'],$m)) return null;
    $context=trim($q['prompt']);
    if ($context!=='' && !preg_match('/^(?:here is (?:a|the) triangle|look at the triangle|complete each part)[.:]?$/iD',$context))
        return null;
    $task=trim(preg_replace('/\s+/u',' ',$part['prompt']));
    return preg_match('/^(?:(?:\([a-z0-9]\)|[a-z0-9][.)]) )?(?:what (?:type|kind) of triangle is (?:it|this|shown)|'.
        '(?:name|identify|state) the type of triangle(?: shown)?)\s*[?:.]?\s*___[.]?$/iD',$task) ? $m[1] : null;
}
