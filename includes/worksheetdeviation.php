<?php
require_once __DIR__.'/worksheetobservations.php';

// A proposed answer may match the mean or one of two different definitions
// of standard deviation. Check the requested statistic using the complete
// student-visible data, before inviting agreement from a second reader.
const STEM_STUDIO_DEVIATION_NAME='(?:standard[\s\p{Pd}]+deviation|std\.?[\s\p{Pd}]*dev(?:iation)?|s\.?d)';
function stemStudioDeviationRequest(string $text): bool {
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

function stemStudioDeviationFacts(string $prompt): ?array {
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
    ['values'=>$values,'places'=>$places,'unit'=>$symbol]=$data;
    $size=count($values);
    $scale=10**$places;
    $sum=array_sum($values);
    $squares=array_sum(array_map(static fn($v)=>$v*$v,$values));
    // With at most 50 terms of magnitude 30 million, each intermediate
    // product is bounded by 2.25e18. Repeated measurements count each time.
    $numerator=$size*$squares-$sum*$sum;
    $denominator=$size*($size-($mode==='sample'?1:0));
    $mean=$sum/($scale*$size);
    $ss=$numerator/($size*$scale*$scale);
    return ['sum'=>$sum/$scale,'mean'=>$mean,
        'squared deviations'=>array_map(static fn($x)=>($x/$scale-$mean)**2,$values),'sum of squares'=>$ss,
        'population SD'=>sqrt($ss/$size),'sample SD'=>sqrt($ss/($size-1)),'unit'=>$symbol,
        'convention'=>$mode,'requested result'=>$mode===null?null:stemStudioDeviationValue($numerator,$denominator,$places,$round)];
}
