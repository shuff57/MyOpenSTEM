<?php
// A label lookup must name one heading and one row. Strip the response
// line only outside the given grid. The shared reader still enforces the
// visible rectangle, unique heading, exact ID and any unit on the ID axis.
function stemStudioTableTaskReading(string $prompt,string $context,bool $asLabel,bool $citation=false): ?array {
    $lines=$table=[];
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (str_contains($line,'|')) $table[]=$line;
        else $lines[]=$line;
    }
    $text=trim(preg_replace('/\s+/u',' ',implode(' ',$lines)));
    if ($asLabel) $text=preg_replace('/^((?:(?:[a-z]|\d{1,3})[.)] )?)copy (the [\pL\pM -]{2,70}?)'.
        ' listed (at|for) ([\pL\pM\pN -]{1,90}?):?( _{2,})?$/iuD','$1state $2 $3 $4$5',$text);
    if (!preg_match('~^(?:(?:[a-z]|\d{1,3})[.)] )?'.
        '(?:(?:use|using|read|look at|according to|based on|from) (?:the )?(?:chart|table)[,:]? (?:to )?)?'.
        '((?:find|read|give|state|identify|report|determine|what is) [\pL\pM \x27’-]{2,74} (?:at|for|of) '.
        '(?:[\pL\pM\pN \x27’+−-]|\.(?=\d)){1,90}?)(?: (?:using|from) (?:the )?(?:chart|table))?[.?!]?(?: _{2,})?$~iuD',$text,$m)) return null;
    // Resolving a chart citation must not conceal another visual, even
    // when the other reference occurs in a data cell.
    if ($citation && (!preg_match('/\b(?:chart|table)\b/iu',$text) ||
        stemStudioDirectedVisual(preg_replace('/\s*\|\s*/u','. ',implode('. ',[...$table,$m[1]])),'',$context))) return null;
    return stemStudioTableReading($context,$m[1],[],$asLabel);
}

// Only set aside a shared instruction if every response can be addressed
// by the same visible table. An answer or a later part cannot supply data.
function stemStudioSharedTableDirection(array $item): bool {
    $prompt=$item['prompt']??null;
    $parts=$item['parts']??null;
    $fields=$item['responseLayout']['fields']??null;
    if (!is_string($prompt) || !str_contains($prompt,'|') || ($item['type']??null)!=='multipart' ||
        !is_array($parts) || count($parts)<2 || count($parts)>12 ||
        !is_array($fields) || count($parts)!==count($fields)) return false;
    $lines=$grid=[];
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (str_contains($line,'|')) $grid[]=$line;
        else $lines[]=$line;
    }
    if (!preg_match('/^use the (?:table|chart) to answer (both|all|the following) (?:parts|questions)\.?$/iD',
        trim(preg_replace('/\s+/u',' ',implode(' ',$lines))),$match) ||
        (strtolower($match[1])==='both' && count($parts)!==2) ||
        stemStudioDirectedVisual(preg_replace('/\s*\|\s*/u','. ',implode('. ',$grid)),'',$prompt)) return false;
    foreach ($parts as $i=>$part) {
        $kind=$fields[$i]['kind']??null;
        $line=$part['prompt']??null;
        if (!is_string($line) || str_contains($line,'|') || !in_array($kind,['value','label'],true) ||
            !stemStudioTableTaskReading($line,$prompt,$kind==='label')) return false;
    }
    return true;
}

// A trailing label blank can sit outside a filled data table. Recheck
// the rest of the prompt for an incomplete grid or completion directions.
function stemStudioTableLabelSlots(array $q): bool {
    $parts=$q['parts']??[$q];
    $context=isset($q['parts'])?$q['prompt']:'';
    $removed=false;
    foreach ($parts as $i=>$part) {
        $prompt=$part['prompt']??'';
        if (!is_string($prompt)) return false;
        if (($q['responseLayout']['fields'][$i]['kind']??null)==='label' &&
            preg_match('/\s+_{2,}$/uD',$prompt) && stemStudioTableTaskReading($prompt,$context."\n".$prompt,true)) {
            $prompt=preg_replace('/\s+_{2,}$/uD','',$prompt);
            $removed=true;
        }
        $context.="\n".$prompt;
    }
    return $removed && !stemStudioMissingTable($context);
}

// Only audited label fields next to a transcribed data grid participate.
// Null requires review. A question without a data table keeps
// its existing grading path. Earlier parts supply data, never instructions.
function stemStudioLabelReadings(array $q): array {
    if (empty($q['worksheetImport']) || isset($q['qid']) || !is_string($q['prompt']??null) ||
        (isset($q['parts']) && !is_array($q['parts'])) ||
        !in_array($q['type']??null,['string','essay','multipart'],true) ||
        !is_array($q['responseLayout']['fields']??null) ||
        !in_array('label',array_column($q['responseLayout']['fields'],'kind'),true)) return [];
    $parts=$q['parts']??[$q];
    $context=isset($q['parts'])?$q['prompt']:'';
    $sources=0;
    foreach ([$context,...array_column($parts,'prompt')] as $text)
        if (is_string($text) && preg_match_all('/^[^\r\n]*\h\|\h[^\r\n]*$/mu',$text)>=2) ++$sources;
    if (!$sources) return [];
    $shared=stemStudioSharedTableDirection($q)?[]:
        array_diff(array_map('strtolower',stemStudioReadingSentences($context)),['read each part carefully']);
    $checks=[];
    foreach ($parts as $i=>$part) {
        $prompt=$part['prompt']??'';
        if (!is_string($prompt)) return [null];
        $context.="\n\n".$prompt;
        if (($q['responseLayout']['fields'][$i]['kind']??null)!=='label') continue;
        $checks[$i]=null;
        if ($sources!==1 || $shared || !stemStudioAuditedField($q,$i,'label') || ($part['type']??null)!=='string' ||
            ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='' ||
            !is_string($part['blankanswer']??null) || !($reading=stemStudioTableTaskReading($prompt,$context,true))) continue;
        $value=$reading['values'][0];
        $sensitive=!empty($part['casesensitive']);
        if ($part['blankanswer']!==$value && ($sensitive || strcasecmp($part['blankanswer'],$value)!==0)) continue;
        $checks[$i]=['sensitive'=>$sensitive]+$reading;
    }
    return $checks;
}

// A correct noun cited from the wrong row is not independent evidence.
// Preserve the original report (including its wording) for the comparison.
function stemStudioLabelReport(array $reading,string $solution): ?string {
    $row=preg_quote($reading['labels'][0],'~');
    $head=preg_quote($reading['column'],'~');
    $value=preg_quote($reading['values'][0],'~');
    if (!$reading['sensitive']) $value='(?i:'.$value.')';
    $claim=trim(preg_replace('/\s+/u',' ',stemStudioReportedField($solution)));
    return preg_match('~^(?:'.$row.'\s*[:=]\s*|(?i:(?:the )?'.$head.' (?:for|of|at) )'.$row.' is |'.
        '(?i:in the )'.$row.' (?i:row, (?:the )?'.$head.' is ))?('.$value.')[.]?$~uD',$claim,$match)?$match[1]:null;
}
