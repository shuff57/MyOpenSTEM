<?php
require_once __DIR__.'/worksheetlocalfields.php';

// One complete student-visible list. These rules deliberately leave mixed
// scales, missing observations and ambiguous comma groups for a teacher.
const STEM_STUDIO_OBSERVATION_UNIT='(?:°[CF]?|[a-zA-ZΩµμ]+[²³]?)';
const STEM_STUDIO_OBSERVATION_NUMBER='[+-]?(?:\d{1,8}(?:\.\d{1,6})?|\.\d{1,6})';
const STEM_STUDIO_OBSERVATION_COUNT='(?:one|two|three|four|five|six|seven|eight|nine|ten|\d{1,2})';

function stemStudioObservationCount(string $text): int {
    return ['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'eight'=>8,
        'nine'=>9,'ten'=>10][strtolower($text)]??(int)$text;
}

function stemStudioObservationUnits(string $token): ?array {
    if ($token==='') return ['',0,1,1];
    $unit=stemStudioFieldUnit($token);
    return $unit && $unit[0]!==''?$unit:null;
}

// Consume only explicit instructions. Any remaining modifier prevents an
// exact list match. A named outlier must occur exactly once in the same unit.
function stemStudioObservationRules(string &$text): array {
    $excluded=$round=null;
    if (preg_match('/^Include all (?:values|readings)(?:, even the outlier)?\. /i',$text,$m)) {
        $text=substr($text,strlen($m[0]));
    } elseif (preg_match('/^Exclude the outlier of ('.STEM_STUDIO_OBSERVATION_NUMBER.') *('.
        STEM_STUDIO_OBSERVATION_UNIT.')?\. /uD',$text,$m)) {
        $excluded=[stemStudioExactDecimal($m[1]),$m[2]??''];
        $text=substr($text,strlen($m[0]));
    }
    if (preg_match('/ Round (?:your answer |the result )?to (?:the nearest (whole number|integer|tenth|hundredth|thousandth)|([0-4]) decimal places?)[.]?$/iD',$text,$m)) {
        $round=isset($m[2])?(int)$m[2]:
            ['whole number'=>0,'integer'=>0,'tenth'=>1,'hundredth'=>2,'thousandth'=>3][strtolower($m[1])];
        $text=substr($text,0,-strlen($m[0]));
    }
    return [$excluded,$round];
}

function stemStudioObservationTokens(string $list,?int $count): ?array {
    // Treat a conjunction as the last delimiter, never as an intermediate
    // separator that can splice two different lists together.
    if (preg_match('/(?:, | )and /i',$list,$m,PREG_OFFSET_CAPTURE)) {
        [$delimiter,$offset]=$m[0];
        $tail=substr($list,$offset+strlen($delimiter));
        if (preg_match('/(?:, | and )/i',$tail)) return null;
        $list=substr($list,0,$offset).', '.$tail;
    }
    // The printed count must resolve thousands separators uniquely. Never
    // split a compact 1,250 or reinterpret a decimal comma as an observation.
    if (preg_match('/\d,\d/',$list) && stemStudioAmbiguousDataCommas($list)) {
        $parts=explode(', ',$list);
        if ($count===null || count($parts)!==$count) return null;
        foreach ($parts as &$part) {
            if (!preg_match('/^[+-]?(?:0|[1-9]\d{0,2}(?:,\d{3})*)(?:\.\d{1,6})?$/D',$part)) return null;
            $part=str_replace(',','',$part);
        }
        unset($part);
    } else $parts=explode(',',$list);
    if (count($parts)<2 || count($parts)>50 || ($count!==null && count($parts)!==$count)) return null;
    return $parts;
}

// Preserve repeated measurements and convert a common decimal scale to
// integers. No comparison of decimal spellings or sorting of binary floats.
function stemStudioObservations(string $list,string $target='',?array $excluded=null): ?array {
    $count=null;
    $number=STEM_STUDIO_OBSERVATION_COUNT;
    $objects='(?:data(?: set| values)?|numbers|readings|observations|temperatures|lengths|heights|masses|times|values|scores|measurements|counts|results|changes|trials|votes)';
    if (preg_match('/^(?:(?:the|these|this) )?(?:(?:following|given) )?(?:('.$number.') )?(?:(?:recorded|original) )?(?:(?:set|list) of )?'.$objects.
            '(?: are| is| were|:| gave) /i',$list,$m) ||
        preg_match('/^The (?:scores|counts|results) for ('.$number.') (?:plots|trials|students|teams) were /i',$list,$m) ||
        preg_match('/^(?:A student recorded|These are the '.$objects.'(?: received)?:) /i',$list,$m)) {
        if (isset($m[1]) && $m[1]!=='') $count=stemStudioObservationCount($m[1]);
        $list=substr($list,strlen($m[0]));
    }
    $tokens=stemStudioObservationTokens($list,$count);
    if (!$tokens) return null;
    $values=[];
    $places=0;
    $symbol=null;
    foreach ($tokens as $token) {
        if (!preg_match('/^('.STEM_STUDIO_OBSERVATION_NUMBER.') *('.STEM_STUDIO_OBSERVATION_UNIT.')?$/uD',trim($token),$m)) return null;
        $number=stemStudioExactDecimal($m[1]);
        $symbol??=$m[2]??'';
        if ($number===null || ($m[2]??'')!==$symbol) return null;
        $values[]=$number;
    }
    $units=stemStudioObservationUnits($symbol);
    if (!$units || ($target!=='' && stemStudioObservationUnits($target)!==$units)) return null;
    if ($excluded) {
        $positions=array_keys($values,$excluded[0],true);
        if ($excluded[1]!==$symbol || count($positions)!==1) return null;
        array_splice($values,$positions[0],1);
    }
    if (count($values)<2) return null;
    foreach ($values as $value) $places=max($places,strlen(explode('.',$value)[1]??''));
    $integers=[];
    foreach ($values as $value) {
        $fixed=stemStudioExactDecimal($value.'e'.$places);
        if ($fixed===null || abs((int)$fixed)>30000000) return null;
        $integers[]=(int)$fixed;
    }
    return ['values'=>$integers,'places'=>$places,'unit'=>$symbol];
}
