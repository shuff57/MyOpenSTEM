<?php
require_once __DIR__.'/worksheetchoiceslots.php';
require_once __DIR__.'/worksheetdeviation.php';
require_once __DIR__.'/worksheetmeasures.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetplotdata.php';
require_once __DIR__.'/worksheetsampling.php';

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
        foreach (stemStudioDistractors($item) as $option) {
            if (!isset($item[$option]) || $item[$option]==='') continue;
            // An unrecognized expression might be a second correct option.
            $other=is_string($item[$option])?stemStudioStatisticAmount($item[$option],$facts):null;
            if ($other===null || !stemStudioFieldContradicts(['type'=>'number','answer'=>$facts['requested result']],
                $other,$facts['unit'])) return true;
        }
    }
    return false;
}

// A vocabulary bank asks for a letter, not a calculation of s. Require
// bare names in every blank and a prose bank without observations.
function stemStudioMeasureVocabulary(array $item): bool {
    $prompt=$item['prompt']??null;
    if (!is_string($prompt) || ($item['type']??null)!=='multipart' || !is_array($item['parts']??null) ||
        count($item['parts'])<2 || isset($item['diagram']) ||
        !preg_match('/\bmatch each (?:measure|statistic|term) (?:with|to) (?:what it describes|its (?:description|definition))\./iu',$prompt) ||
        preg_match('/\d|[=+×÷]|\b(?:calculate|find|compute|determine|evaluate|estimate|solve|show)\b/iu',
            preg_replace('/\bmiddle 50%/iu','',$prompt)) ||
        preg_match_all('/^\h*[A-Z][.)]\h+\pL/mu',$prompt)<count($item['parts'])) return false;
    foreach ($item['parts'] as $i=>$part) {
        if (($item['responseLayout']['fields'][$i]['kind']??null)!=='label' ||
            !in_array($part['type']??null,['essay','string'],true) || !is_string($part['prompt']??null) ||
            !preg_match('/^_{2,}\h*(?:[a-z][.)]\h*)?(?:mean|median|mode|range|IQR|interquartile range|'.
                '(?:(?:sample|population) )?(?:standard deviation|variance)(?: [sσ])?)$/iuD',trim($part['prompt']))) return false;
    }
    return true;
}

// Use identical checks for a fresh writer, field verification and reopening
// an older signed answer. An unknown convention always needs teacher review.
// A conceptual T/F statement about a sampling formula supplies no
// observations. Only defer that judgment to the independent readers when
// the whole statement uses symbols, with an audited choice of T or F.
function stemStudioSamplingStatement(array $q): bool {
    if (($q['type']??null)!=='string' || !in_array($q['blankanswer']??null,['T','F'],true) ||
        !stemStudioAuditedField($q,0,'label') || count($q['responseLayout']['fields'])!==1 ||
        !empty($q['parts']) || !empty($q['variants']) || isset($q['diagram'])) return false;
    $text=trim($q['prompt']);
    return preg_match('/^(?:[\p{L} ]{2,60}\R)?(?:The )?standard deviation of (?:the sample mean|x̄|x-bar)'.
        '\h+(?:is|=)\h*σ\h*\/\h*√\h*n(?:,\h*so\h+[\p{L} ,]{3,120})?\.\s+T\s+F\h+_{2,}$/iuD',$text) &&
        !preg_match('/\b(?:calculate|find|estimate|compute|round|explain|justify|data|observations)\b/iu',$text);
}

// Check a printed statistics symbol bank by meaning as well as letter.
// A partial/mixed list, a repeated match or a quantitative task must still
// go through the normal calculation guard.
function stemStudioStatisticSymbols(array $q): bool {
    if (($q['type']??null)!=='multipart' || !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        ($n=count($q['parts']))<2 || $n>10 || isset($q['diagram']) || !empty($q['variants']) ||
        !preg_match('/^Match each symbol (?:with|to) (?:what it represents|its (?:meaning|definition))\.\R'.
            '(.+)$/isuD',trim($q['prompt']),$m)) return false;
    $names=['μ'=>'population mean','σ'=>'population standard deviation','x̄'=>'sample mean',
        'p̂'=>'sample proportion','s'=>'sample standard deviation','n'=>'sample size',
        'σ²'=>'population variance','s²'=>'sample variance','p'=>'population proportion'];
    $lines=preg_split('/\R/u',$m[1]);
    if (count($lines)<$n || count($lines)>$n+1) return false;
    $bank=[];
    foreach ($lines as $i=>$line) {
        if (!preg_match('/^'.chr(65+$i).'[.)]\h+(\pL+(?:\h+\pL+){1,2})$/uD',trim($line),$m)) return false;
        $term=mb_strtolower($m[1]);
        if (isset($bank[$term]) || !in_array($term,$names,true)) return false;
        $bank[$term]=trim($line);
    }
    foreach ($q['parts'] as $i=>$part) {
        if (!stemStudioAuditedField($q,$i,'label') || ($part['type']??'')!=='essay' ||
            !is_string($part['prompt']??null) || !is_string($part['referenceKey']??null) ||
            !preg_match('/^_{2,}\h+'.chr(97+$i).'[.)]\h+(\S+)$/uD',trim($part['prompt']),$m)) return false;
        $term=$names[$m[1]]??'';
        if (!isset($bank[$term]) || $part['referenceKey']!==$bank[$term]) return false;
        unset($bank[$term]);
    }
    return true;
}

function stemStudioStatisticsConflict(array $item): bool {
    if (empty($item['worksheetImport']) || !is_string($item['prompt']??null)) return false;
    // A plotted median is read directly from a mark. There is no list of
    // observations from which to recompute it. Require the dedicated visual
    // choice review, and never discard written data or a second request.
    if (($item['type']??null)==='choices' && isset($item['diagram']) &&
        preg_match('/^The accompanying (?:diagram shows a )?box-and-whisker plot '.
            '(?:of|represents) [\pL ’\x27-]{1,150}\. What is the median score\?$/iuD',
            stemStudioPlainProblem($item['prompt']))) {
        require_once __DIR__.'/worksheetchoicechecks.php';
        if (stemStudioChoiceDrawing($item) && ($item['sourceWarning']??'')===stemStudioChoiceDrawingNotice()) return false;
    }
    if (stemStudioSamplingStatement($item) || stemStudioStatisticSymbols($item)) return false;
    // A model convention in the shared directions isn't a request for
    // a calculation. The selector still needs an independent choice.
    if (($item['type']??null)==='choices' && !isset($item['diagram']) && empty($item['parts']) &&
        preg_match('/\bnormal (?:curve|distribution)\b/iu',$item['prompt']) &&
        preg_match('/\bwhich (?:statement|claim)\b[^?]+\b(?:false|true|correct|incorrect)\?/iu',$item['prompt'])) {
        $remaining=preg_replace('/\bN\(\s*mean\s*,\s*standard deviation\s*\)/iu','',$item['prompt'],-1,$named);
        if ($named && !stemStudioDeviationRequest($remaining) && !stemStudioMeasureRequest($remaining)) return false;
    }
    if (stemStudioSamplingGuide($item) && (!isset($item['answerCheck']) ||
        ($item['answerCheck']==='response-guide' && stemStudioGuideReceipt($item)))) return false;
    if (stemStudioDeviationRequest($item['prompt']) || stemStudioMeasureRequest($item['prompt']))
        return stemStudioStatisticFieldConflict($item,$item['prompt']);
    if (!is_array($item['parts']??null) || stemStudioMeasureVocabulary($item)) return false;
    foreach ($item['parts'] as $i=>$part) {
        if (!is_string($part['prompt']??null) ||
            (!stemStudioDeviationRequest($part['prompt']) && !stemStudioMeasureRequest($part['prompt']))) continue;
        if (is_int($i) && isset($item['diagram']['source']) && StemStudioPlotData::matches($item,$i)) continue;
        // Keep any instruction from the parent unless it is just a neutral
        // heading. Never ignore a different convention or a subset rule.
        $shared=stemStudioPlainProblem($item['prompt']);
        if (preg_match('/^Answer (?:both|all|the following) questions[.:]?$/iD',$shared)) $shared='';
        $text=preg_replace('/^\h*(?:\([a-z]\)|[a-z][.)])\h+/iu','',$part['prompt']);
        if (stemStudioStatisticFieldConflict($part,$shared.' '.$text)) return true;
    }
    return false;
}
