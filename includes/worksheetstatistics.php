<?php
require_once __DIR__.'/worksheetdeviation.php';
require_once __DIR__.'/worksheetmeasures.php';

// A generic scalar parser accepts captions like "mean =". Here the label
// itself is a claim, including the distinction between s and σ.
function stemStudioStatisticAmount(string $text,array $facts): ?string {
    $text=stemStudioReportedField($text);
    if (isset($facts['measure'])) {
        $name=match($facts['measure']) {
            'mean'=>'(?:mean|average|arithmetic mean)',
            'mode'=>'(?:mode|most frequent (?:number|value|score))',
            default=>$facts['measure']
        };
        $label='(?i:'.$name.')';
    } else {
        $symbol=$facts['convention']==='sample'?'s':'σ';
        $label=$symbol.'|(?i:(?:'.$facts['convention'].' )?'.STEM_STUDIO_DEVIATION_NAME.')';
    }
    $text=preg_replace('/^(?i:the )?(?:'.$label.')\h*(?:[:=]|(?i:\bis\b))\h*/u','',$text);
    if (strpbrk($text,':=')!==false) return null;
    $scalar=stemStudioFieldScalar($text);
    if (!$scalar) return null;
    $unit=stemStudioObservationUnits($scalar[2]!==''?$scalar[2]:$facts['unit']);
    return $unit && $unit[0]===stemStudioObservationUnits($facts['unit'])[0]?$text:null;
}

function stemStudioStatisticConflict(array $item,string $key,array $facts): bool {
    if (!isset($facts['measure']) && !isset($facts['population SD'],$facts['sample SD'])) return false;
    if (!isset($facts['requested result'])) return true;
    $answer=stemStudioStatisticAmount($key,$facts);
    $unit=$facts['unit'];
    if (isset($item['units']) && $item['units']!=='' && (!is_string($item['units']) ||
        stemStudioFieldUnit($item['units'])!==stemStudioFieldUnit($unit))) return true;
    return $answer===null || stemStudioFieldContradicts(['type'=>'number','answer'=>$answer],$facts['requested result'],$unit);
}

function stemStudioStatisticFieldConflict(array $item,string $prompt): bool {
    $field=match($item['type']??null) {
        'essay'=>'referenceKey','number'=>'number','choices'=>'correct',default=>null
    };
    if (!$field || !is_string($item[$field]??null) || !empty($item['parts']) || !empty($item['variants'])) return true;
    $facts=stemStudioDeviationRequest($prompt)?stemStudioDeviationFacts($prompt):stemStudioMeasureFacts($prompt);
    if (!$facts || stemStudioStatisticConflict($item,$item[$field],$facts)) return true;
    if ($field==='correct') {
        foreach (['wrong1','wrong2','wrong3'] as $option) {
            if (!isset($item[$option]) || $item[$option]==='') continue;
            // An unrecognized expression might be a second correct option.
            $other=is_string($item[$option])?stemStudioStatisticAmount($item[$option],$facts):null;
            if ($other===null || !stemStudioFieldContradicts(['type'=>'number','answer'=>$facts['requested result']],
                $other,$facts['unit'])) return true;
        }
    }
    return false;
}

// Use identical checks for a fresh writer, field verification and reopening
// an older signed answer. An unknown convention always needs teacher review.
function stemStudioStatisticsConflict(array $item): bool {
    if (empty($item['worksheetImport']) || !is_string($item['prompt']??null)) return false;
    if (stemStudioDeviationRequest($item['prompt']) || stemStudioMeasureRequest($item['prompt']))
        return stemStudioStatisticFieldConflict($item,$item['prompt']);
    if (!is_array($item['parts']??null)) return false;
    foreach ($item['parts'] as $part) {
        if (!is_string($part['prompt']??null) ||
            (!stemStudioDeviationRequest($part['prompt']) && !stemStudioMeasureRequest($part['prompt']))) continue;
        // Keep any instruction from the parent unless it is just a neutral
        // heading. Never ignore a different convention or a subset rule.
        $shared=stemStudioPlainProblem($item['prompt']);
        if (preg_match('/^Answer (?:both|all|the following) questions[.:]?$/iD',$shared)) $shared='';
        $text=preg_replace('/^\h*(?:\([a-z]\)|[a-z][.)])\h+/iu','',$part['prompt']);
        if (stemStudioStatisticFieldConflict($part,$shared.' '.$text)) return true;
    }
    return false;
}
