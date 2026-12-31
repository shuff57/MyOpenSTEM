<?php
// A rounded volume in one box. Derive the expected dimension from
// consistent *length* labels, never from the writer's proposed answer.
// This can propose a unit, never verify a measurement or certify a key.
function stemStudioVolumeUnit(array $q): ?string {
    if (empty($q['worksheetImport']) || !empty($q['approved']) || isset($q['qid']) ||
        ($q['type']??null)!=='essay' || !is_string($q['prompt']??null) ||
        !str_contains(strtolower($q['prompt']),'volume') || !stemStudioPageConfirmed($q) ||
        !stemStudioAuditedValue($q,0) || count($q['responseLayout']['fields'])!==1 ||
        ($q['responseLayout']['fields'][0]['box']??null)!==[] ||
        array_intersect(array_keys($q),['parts','rubric','pin','figure','tolerance','sigfigs','variants','units'])) return null;
    $text=preg_replace('/\s+/u',' ',trim($q['prompt']));
    if (!preg_match('/^(?:volume of prisms and cylinders[.:]? )?(?:find|calculate) the volume of each (?:figure|solid)\. '.
        'round (?:your )?answers to the nearest tenth(?:,? if necessary)?\.(?: (.*))?$/iD',$text,$m)) return null;
    $body=$m[1]??'';
    $unit='(?:mm|cm|m|km|in|ft|yd|mi)';
    $value='(?:[1-9]\d{0,3}(?:\.\d{1,3})?|0\.(?!0+\b)\d{1,3})';
    if (isset($q['diagram'])) {
        if ($body!=='' && !preg_match('/^(?:find|calculate) the volume of (?:the|this) (?:figure|solid)\.$/iD',$body)) return null;
        $drawing=$q['diagram']['pdfObjects']??null;
        $labels=$drawing['labels']??null;
        if (($drawing['version']??null)!==1 || !is_string($drawing['cropCheck']??null) ||
            !is_array($drawing['paths']??null) || !$drawing['paths'] || !is_string($q['diagram']['id']??null) ||
            !is_array($labels) || !array_is_list($labels) || count($labels)<2 || count($labels)>24) return null;
        $body='';
        $records=[];
        foreach ($labels as $label) {
            if (!is_string($label['text']??null) || strlen($label['text'])>24 || isset($label['rotation']) ||
                !is_numeric($label['x']??null) || !is_numeric($label['y']??null)) return null;
            $records[]=[$label['text'],(int)round(100*$label['x']),(int)round(100*$label['y'])];
            $body.=$label['text'].' ';
        }
        if (!preg_match('/^(?:'.$value.' *'.$unit.' ){2,12}$/D',$body)) return null;
        // Reject labels moved from another crop. This consistency check
        // does not replace either independent reading of the visible ink.
        $pair=[$q['diagram']['id'],count($drawing['paths']),$records];
        if (hash('crc32b',json_encode($pair,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==$drawing['cropCheck']) return null;
    } else {
        // A description may contain several sentences. After removing
        // explicit lengths, allow only words describing the dimensions.
        // In particular, a second unit system written out as words or an
        // instruction to report a different quantity must not slip through.
        if (!preg_match('/^A (?:cylinder|(?:square|triangular|hexagonal|trapezoidal|rectangular) prism) /i',$body) ||
            strlen($body)>500 || !preg_match('/^[a-zA-Z0-9. ,\x27]+$/D',$body)) return null;
        $words=preg_replace('/\b'.$value.' *'.$unit.'\b/',' ',$body);
        if (!preg_match('/^(?:[ ,.]|(?:a|an|and|the|of|with|in|on|each|along|other|its|is|are|has|have|'.
                'cylinder|square|triangular|hexagonal|trapezoidal|rectangular|prism|trapezoid(?:\x27s)?|'.
                'bases?|sides?|edges?|tall|long|wide|high|height|width|lengths?|radius|diameter|parallel|'.
                'regular|altitude|apothem|measures?|measuring)\b)+$/iD',$words)) return null;
    }
    $count=preg_match_all('/(?<![\d.])'.$value.' *('.$unit.')\b/',$body,$found);
    if ($count<2 || $count!==preg_match_all('/\d+(?:\.\d+)?/',$body) || count(array_unique($found[1]))!==1) return null;
    return $found[1][0].'³';
}

// Supply a missing unit only on the initial draft. The blind reader
// still has to reproduce both the amount and the cubic unit from scratch.
function stemStudioVolumeKey(array $q,string $answer,bool $supplyUnit=false): ?string {
    if (!preg_match('/^([1-9]\d{0,7}(?:\.\d)?|0\.[1-9])(?:\h*([a-z]{1,2})(?:³|\^3))?$/uD',$answer,$m) ||
        !($unit=stemStudioVolumeUnit($q))) return null;
    if (isset($m[2]) ? $m[2].'³'!==$unit : !$supplyUnit) return null;
    return $m[1].' '.$unit;
}
