<?php
require_once __DIR__.'/worksheetobservations.php';

const STEM_STUDIO_MEASURE='(?:mean|average|median|modes?|range|most frequent (?:value|number|score))';
const STEM_STUDIO_MEASURE_VERB='(?:calculate|compute|find|determine|give|what (?:is|was|are))';

function stemStudioMeasureRequest(string $text): bool {
    // "What does this mean?", a function's range and an instrument's
    // operating mode are unrelated to a list of observations.
    $text=stemStudioPlainProblem($text);
    if (!preg_match('/\b'.STEM_STUDIO_MEASURE.'\b/i',$text)) return false;
    // A comma in a coefficient can look like a list of observations.
    // Remove just the verb in "What do 1,500 and 0.8 mean?" so a
    // separate request for the arithmetic mean is still checked.
    $coefficient='[+-]?\d+(?:,\d{3})*(?:\.\d+)?';
    $text=preg_replace('/\bwhat (?:does '.$coefficient.'|do '.$coefficient.' and '.$coefficient.') \Kmean(?=\s*\?)/iu','',$text);
    require_once __DIR__.'/worksheetdeviation.php';
    if (stemStudioInferenceGivens($text)) return false;
    // A horizontal launch asks for distance, not the spread of the data.
    // Restrict the exception to this single question and keep requests
    // about several trials, measurements or scores on the statistics path.
    if (preg_match('/\b(?:thrown|launched|shot|projected) horizontally\b/i',$text) &&
        preg_match('/\b(?:what is|find|determine|calculate) the (?:horizontal )?range of (?:a|an|the) '.
            '(?:ball|marble|stone|rock|arrow|projectile|object)\b[^?]*\?$/iD',$text) &&
        preg_match_all('/\b'.STEM_STUDIO_MEASURE.'\b/i',$text)===1 &&
        !preg_match('/\b(?:trials?|observations?|data|readings?|measurements?|scores?|distances?|results?|'.
            'speeds?|values?|runs?|attempts?|recorded|list|set)\b|\d\s*,\s*\d/iu',$text)) return false;
    // Require an actual request or result field. A physical quantity such
    // as "mean radius" may be a given in a completely different exercise.
    $name=STEM_STUDIO_MEASURE.'\b(?! of (?:(?:the|a|an|each|this|these|that|those|every|both) )?(?:function|relation|graph|equation|triangle|projectile|[a-z] *[=(]))';
    $object='(?= (?:of|for|from|in|to|using|including|and|excluding|without|with|count|value|reading|score|number)\b| *[?:=.,;!_\[]|$)';
    if (preg_match('/\b'.STEM_STUDIO_MEASURE_VERB.' (?:(?:the|new|all|arithmetic|sample|population) ){0,4}'.
            $name.$object.'/i',$text)) return true;
    if (preg_match('/\b'.$name.' *(?:[:=] *(?:_{2,}|\[blank\])|_{2,})/i',$text)) return true;
    return preg_match('/\b'.$name.'(?: of | for |[:?])/i',$text) &&
        preg_match('/\d *(?:[a-z°µμ]+)? *, *[+.-]?\d|\b(?:outlier|data set|readings|observations|scores|measurements)\b/iu',$text);
}

// A frequency statement describes repeated observations. Consume every
// clause, and require consistent groups before expanding their counts.
function stemStudioFrequencyScores(string $list): ?string {
    $rows=preg_split('/, (?:and )?| and /i',$list);
    $group=null;
    $values=[];
    foreach ($rows as $row) {
        if (!preg_match('/^('.STEM_STUDIO_OBSERVATION_COUNT.') (pupil|student|player)s? scored ('.
            STEM_STUDIO_OBSERVATION_NUMBER.')$/iD',$row,$m)) return null;
        $group??=strtolower($m[2]);
        $count=stemStudioObservationCount($m[1]);
        if ($count<1 || count($values)+$count>50 || $group!==strtolower($m[2])) return null;
        array_push($values,...array_fill(0,$count,$m[3]));
    }
    return implode(', ',$values);
}

// One explicit edit to a unitless list. Validate the original count before
// editing, and refuse to guess which or how many tied values should change.
function stemStudioRevisedObservations(string $list,string $edit): ?string {
    $ordinals=['third'=>3,'fourth'=>4,'fifth'=>5,'sixth'=>6,'seventh'=>7,'eighth'=>8,'ninth'=>9,'tenth'=>10];
    $list=preg_replace('/^For the (scores|values|measurements|results) /i','',$list);
    $list=preg_replace('/^The first ('.STEM_STUDIO_OBSERVATION_COUNT.') /i','The $1 ',$list);
    $data=stemStudioObservations($list);
    if (!$data || $data['unit']!=='') return null;
    $values=array_map(static fn($v)=>stemStudioExactDecimal($v.'e-'.$data['places']),$data['values']);
    $value=STEM_STUDIO_OBSERVATION_NUMBER;
    if (preg_match('/^(?:discard|remove) the (highest|lowest) (?:score|value|measurement|result)$/iD',$edit,$m)) {
        $target=strtolower($m[1])==='highest'?max($values):min($values);
        $replacement=[];
    } elseif (preg_match('/^replace ('.$value.') (?:by|with) ('.$value.')$/iD',$edit,$m)) {
        $target=stemStudioExactDecimal($m[1]);
        $replacement=[$m[2]];
    } elseif (preg_match('/^with (?:a|an) ('.implode('|',array_keys($ordinals)).') (?:result|value|score|reading) of ('.
        $value.') included$/iD',$edit,$m)) {
        if (count($values)+1!==$ordinals[strtolower($m[1])]) return null;
        return implode(', ',[...$values,$m[2]]);
    } else return null;
    $positions=array_keys($values,$target,true);
    if (count($positions)!==1) return null;
    array_splice($values,$positions[0],1,$replacement);
    return implode(', ',$values);
}

// Represent the requested value as an exact decimal or a reduced fraction.
// Refuse a halfway round without a specified tie rule, or a single answer
// to a list with several modes (including all singleton observations).
function stemStudioMeasureResult(string $kind,array $values,int $places,?int $round): ?string {
    sort($values,SORT_NUMERIC);
    $n=count($values);
    $d=10**$places;
    if ($kind==='mean') {
        $top=array_sum($values);
        $d*=$n;
    } elseif ($kind==='median') {
        $top=$values[intdiv($n-1,2)]+$values[intdiv($n,2)];
        $d*=2;
    } elseif ($kind==='range') {
        $top=$values[$n-1]-$values[0];
    } elseif ($kind==='mode') {
        $counts=array_count_values($values);
        $modes=array_keys($counts,max($counts),true);
        if (count($modes)!==1) return null;
        $top=$modes[0];
    } else return null;
    $gcd=stemStudioGcd(abs($top),$d);
    $top=intdiv($top,$gcd);
    $d=intdiv($d,$gcd);
    if ($round===null) {
        if (100000000%$d!==0) return $top.'/'.$d;
        return stemStudioExactDecimal(($top*intdiv(100000000,$d)).'e-8');
    }
    $magnitude=abs($top)*10**$round;
    $remainder=2*($magnitude%$d);
    if ($remainder===$d) return null;
    $v=intdiv($magnitude,$d)+(int)($remainder>$d);
    return stemStudioExactDecimal(($top<0?-$v:$v).'e-'.$round);
}

function stemStudioMeasureFacts(string $prompt): ?array {
    if (PHP_INT_SIZE<8 || strlen($prompt)>8000 || preg_match('/[₀-₉]/u',$prompt)) return null;
    $text=stemStudioPlainProblem($prompt);
    [$excluded,$round]=stemStudioObservationRules($text);
    $request=STEM_STUDIO_MEASURE_VERB.' (?:the )?(?:new |arithmetic )?('.STEM_STUDIO_MEASURE.')';
    $target='';
    $edit=null;
    if (preg_match('/^(.+?)\. (replace .+?) and '.$request.'[.?]?$/iD',$text,$m) ||
        preg_match('/^(.+?)\. (with .+? included), '.$request.'[.?]?$/iD',$text,$m) ||
        preg_match('/^(.+?), ((?:discard|remove) the .+?)\. '.$request.
            ' of the remaining (?:values|scores|measurements|results)[.?]?$/iD',$text,$m)) {
        [,$list,$edit,$name]=$m;
    } elseif (preg_match('/^'.$request.' (?:of|for) (.+?)[.?]?$/iD',$text,$m)) {
        [,$name,$list]=$m;
    } elseif (preg_match('/^(.+?)\. '.$request.'(?: (?:score|count|value|reading))?(?: in ('.
        STEM_STUDIO_OBSERVATION_UNIT.'))?[.?]?$/iuD',$text,$m)) {
        [,$list,$name]=$m;
        $target=$m[3]??'';
        if (preg_match('/\bscored\b/i',$list)) $list=stemStudioFrequencyScores($list);
    } else return null;
    if (!$list) return null;
    if ($edit!==null) {
        if ($excluded || !($list=stemStudioRevisedObservations($list,$edit))) return null;
    }
    $kind=match(strtolower($name)) {
        'average'=>'mean','modes','most frequent value','most frequent number','most frequent score'=>'mode',
        default=>strtolower($name)
    };
    $data=stemStudioObservations($list,$target,$excluded);
    if (!$data) return null;
    return ['measure'=>$kind,'unit'=>$data['unit'],
        'requested result'=>stemStudioMeasureResult($kind,$data['values'],$data['places'],$round)];
}
