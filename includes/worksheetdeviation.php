<?php
require_once __DIR__.'/worksheetobservations.php';

// A proposed answer may match the mean or one of two different definitions
// of standard deviation. Check the requested statistic using the complete
// student-visible data, before inviting agreement from a second reader.
const STEM_STUDIO_DEVIATION_NAME='(?:standard[\s\p{Pd}]+deviation|std\.?[\s\p{Pd}]*dev(?:iation)?|s\.?d)';

// A sample size or confidence interval starts from summary statistics.
// Recognize one only if every deviation is a stated given, no list of
// observations is printed and no descriptive statistic is requested too.
// The answer still needs the usual independent solution and page review.
function stemStudioInferenceGivens(string $text): bool {
    $text=preg_replace('/\s+/u',' ',stemStudioPlainProblem($text));
    if (!preg_match('/\b(?:what|find|determine|calculate|compute|construct|how large)\b[^.?!]{0,60}\b(?:sample size|confidence interval)\b/iu',$text) ||
        str_contains($text,'|') || preg_match('/\d *, *[−+-]?\d+(?:\.\d+)? *, *[−+-]?\d/u',$text) ||
        preg_match('/\b(?:calculate|compute|find|determine|give|what (?:is|was|are|were)) (?:(?:the|a|an) )?(?:\pL+ ){0,2}'.
            '(?:mean|average|median|modes?|range|variance|'.STEM_STUDIO_DEVIATION_NAME.')\b/iu',$text)) return false;
    $left=preg_replace('/\b'.STEM_STUDIO_DEVIATION_NAME.'(?: (?:of|for) [\pL ]{1,60})? (?:is|was|of|=) ?\$?\d|'.
        '\d of a '.STEM_STUDIO_DEVIATION_NAME.'\b/iu','',$text,-1,$givens);
    return $givens>0 && !preg_match('/\b'.STEM_STUDIO_DEVIATION_NAME.'\b/iu',$left);
}

function stemStudioDeviationRequest(string $text): bool {
    if (stemStudioInferenceGivens($text)) return false;
    return (bool)preg_match('/\b'.STEM_STUDIO_DEVIATION_NAME.'\b(?!\h+cards?\b)/iu',$text);
}

// Return a finite decimal only when the requested precision is provable.
// The unscaled variance is N/D. The actual variance is N/(D*10^(2*places)).
function stemStudioDeviationValue(int $n,int $d,int $places,?int $round): ?string {
    if ($n<0 || $d<=0 || $places<0 || $places>6) return null;
    if (!$n) return '0';
    $gcd=stemStudioGcd($n,$d);
    $n=intdiv($n,$gcd);
    $d=intdiv($d,$gcd);
    if ($round===null) {
        // A rational square has square numerator and denominator in lowest
        // terms. sqrt suggests the roots, the integer products prove them.
        $a=(int)round(sqrt($n));
        $b=(int)round(sqrt($d));
        if ($a*$a!==$n || $b*$b!==$d) return null;
        $scaled=$a*10**(8-$places);
        if (!is_int($scaled) || $scaled%$b!==0) return null;
        return stemStudioExactDecimal(intdiv($scaled,$b).'e-8');
    }
    if ($round<0 || $round>4) return null;
    $a=$n*10**(2*max(0,$round-$places));
    $b=$d*10**(2*max(0,$places-$round));
    if (!is_int($a) || !is_int($b) || !is_int(4*$a)) return null;
    $v=(int)round(sqrt($a/$b));
    $low=$b*(2*$v-1)**2;
    $high=$b*(2*$v+1)**2;
    // Exact half-way cases need a specified rounding convention.
    if (!is_int($low) || !is_int($high) || ($v>0 && 4*$a<=$low) || 4*$a>=$high) return null;
    return stemStudioExactDecimal($v.'e-'.$round);
}

// For observations scaled to integers, use the same numerator for both
// conventions. stemStudioObservations bounds n to 50 and |x| to 30 million.
function stemStudioVarianceNumerator(array $values): int {
    $sum=array_sum($values);
    $squares=array_sum(array_map(static fn($v)=>$v*$v,$values));
    return count($values)*$squares-$sum*$sum;
}

function stemStudioDeviationFacts(string $prompt,?array &$observations=null): ?array {
    $observations=null;
    if (PHP_INT_SIZE<8 || strlen($prompt)>8000 || preg_match('/[₀-₉]/u',$prompt)) return null;
    $text=stemStudioPlainProblem($prompt);
    $unit=STEM_STUDIO_OBSERVATION_UNIT;
    $mode=null;
    // Accept an explicit convention only as an instruction or part of the
    // actual request. A word in an example must not select the denominator.
    if (preg_match('/^Use (?:the )?(?:whole )?(sample|population)(?: formula)?[.:] /i',$text,$m)) {
        $mode=strtolower($m[1]);
        $text=substr($text,strlen($m[0]));
    }
    [$excluded,$round]=stemStudioObservationRules($text);
    $request='(?:calculate|compute|find|determine|what is) (?:the )?(?:(sample|population) )?'.STEM_STUDIO_DEVIATION_NAME;
    $target='';
    if (preg_match('/^(.*?)\. '.$request.'(?: in ('.$unit.'))?[.?]?(?: *_{2,})?$/iuD',$text,$m)) {
        $list=$m[1];
        $inline=strtolower($m[2]??'');
        $target=$m[3]??'';
    } elseif (preg_match('/^'.$request.' (?:of|for) (.+?)[.?]?$/iuD',$text,$m)) {
        $list=$m[2];
        $inline=strtolower($m[1]??'');
    } else return null;
    if ($inline!=='') {
        if ($mode!==null && $inline!==$mode) return null;
        $mode=$inline;
    }
    $data=stemStudioObservations($list,$target,$excluded);
    if (!$data) return null;
    $observations=$data+['round'=>$round];
    ['values'=>$values,'places'=>$places,'unit'=>$symbol]=$data;
    $size=count($values);
    $scale=10**$places;
    $sum=array_sum($values);
    $numerator=stemStudioVarianceNumerator($values);
    $denominator=$size*($size-($mode==='sample'?1:0));
    $mean=$sum/($scale*$size);
    $ss=$numerator/($size*$scale*$scale);
    return ['sum'=>$sum/$scale,'mean'=>$mean,
        'squared deviations'=>array_map(static fn($x)=>($x/$scale-$mean)**2,$values),'sum of squares'=>$ss,
        'population SD'=>sqrt($ss/$size),'sample SD'=>sqrt($ss/($size-1)),'unit'=>$symbol,
        'convention'=>$mode,'requested result'=>$mode===null?null:stemStudioDeviationValue($numerator,$denominator,$places,$round)];
}
