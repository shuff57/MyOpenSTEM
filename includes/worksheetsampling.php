<?php
// A supplied population model is not a list of observations. Only route
// written sampling questions to the blind solution and original-page
// guide review. This classification is never evidence for an answer.
function stemStudioSamplingGuide(array $q): bool {
    if (empty($q['worksheetImport']) || !is_string($q['prompt']??null) ||
        !in_array($q['type']??null,['essay','multipart'],true) ||
        isset($q['diagram']) || !empty($q['variants']) ||
        !is_array($q['responseLayout']['fields']??null) ||
        ($q['responseLayout']['owner']??null)!==0 ||
        !preg_match('/\b(?:normal|standard deviation|sample sums|z-score)\b/iu',$q['prompt'])) return false;
    $parts=$q['parts']??[$q];
    if (!is_array($parts) || !array_is_list($parts) || !$parts ||
        count($parts)!==count($q['responseLayout']['fields'])) return false;
    $text=$q['prompt'];
    foreach ($parts as $i=>$part) {
        if (!is_string($part['prompt']??null) || isset($part['diagram']) || isset($part['pin'])) return false;
        $field=$q['responseLayout']['fields'][$i]??null;
        if (($field['box']??null)!==[]) return false;
        if (($part['type']??null)==='string') {
            if (($field['kind']??null)!=='label' || !preg_match('/\btail\b/iu',$part['prompt'])) return false;
        } elseif (($part['type']??null)!=='essay' ||
            !in_array($field['kind']??null,['value','written','drawing','label'],true)) return false;
        if (isset($q['parts'])) $text.="\n".$part['prompt'];
    }
    if (strlen($text)>6000 || str_contains($text,'|') ||
        preg_match('/\b(?:data|dataset|observations?|outliers?|frequency|median|modes?|range|variance|'.
            'measurements?|recorded|scores|readings|raw|list|values|trials?|sample standard deviation)\b/iu',$text)) return false;
    $text=stemStudioPlainProblem($text);
    // Interpret only explicit N(mean, SD) notation. A pair on its own
    // might use variance as the second parameter.
    $notation='/\bN\(\s*mean\s*,\s*standard deviation\s*\)/iu';
    $text=preg_replace($notation,'normal model',$text,-1,$named);
    $number='(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?';
    $pair='/\bN\(\s*[+-]?'.$number.'\s*,\s*'.$number.'\s*\)/u';
    $text=preg_replace($pair,'normal model',$text,-1,$models);
    if ($models && (!$named || $models!==1)) return false;
    // Exclude lists, including a second task in a child response. A
    // comma may group thousands in a parameter, amount or cutoff.
    $text=preg_replace('/(?<=\d),(?=\d{3}\b)/u','',$text);
    if (preg_match('/\d\s*[,;]\s*[+-]?\$?\d|\d\s+[+-]?\d|\b(?:calculate|find|compute|give|determine) '.
        '(?:the )?(?:sample |population )?(?:mean|average|standard deviation)\b(?! of (?:S\b|the sum\b))/iu',$text)) return false;
    $text=preg_replace('/\bmean (?:of |is )?\$?[+-]?\d+(?:\.\d+)?(?: \pL{1,16})? and '.
        'standard deviation (?:of |is )?\$?\d+(?:\.\d+)?\b/iu','population parameters',$text,-1,$given);
    $text=preg_replace('/\b(?:population standard deviation|standard deviation of (?:S|the sum))\b/iu','',$text);
    if (preg_match('/\b'.STEM_STUDIO_DEVIATION_NAME.'\b/iu',$text) || $given+$models>1) return false;
    if (!$given && !$models)
        return preg_match('/\bnormal (?:model|approximation)\b.*\bprobability\b.*\bz-score\b/iu',$text)===1;
    return (bool)preg_match('/\bindependent\b|\bmean of (?:all )?sample sums\b/iu',$text) &&
        preg_match('/\b(?:normal|standard error|sample size|percentile|sum|sums|probability)\b/iu',$text);
}

// Written keys may include work or units. When both readers give just a
// number, a disagreement cannot be overruled by a later verbal verdict.
function stemStudioSamplingNumber(string $value): ?string {
    $value=trim($value);
    if (preg_match('/^[+−-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/uD',$value)) $value=str_replace(',','',$value);
    return stemStudioExactDecimal($value);
}

// Both parameter conventions occur in print. Make an explicitly squared
// positive spread unambiguous for the teacher. The student prompt and the
// numerical answers are unchanged. The final reader checks this version.
function stemStudioSamplingNotation(string $key): string {
    $amount='(?:[1-9]\d{0,2}(?:,\d{3})+|[1-9]\d*)(?:\.\d+)?';
    if (!preg_match('/^Model: ([A-Z]) ~ N\(('.$amount.'), ('.$amount.'|\('.$amount.'√[1-9]\d*\))²\)\. (.+)$/uD',
        $key,$m)) return $key;
    return sprintf(_('Using N(mean, standard deviation), %1$s ~ N(%2$s, %3$s). %4$s'),
        $m[1],$m[2],trim($m[3],'()'),$m[4]);
}

// Two sketches with the same bounds can show very different areas for
// an observation and a sample mean. Draw in standard deviation units,
// after checking the stated model and the independently reported area
// or cutoff. This is a proposal for the teacher's guide, never a key
// for automatic scoring. Unrecognized diagrams stay with the readers.
final class StemStudioNormalSketch {
    private const VALUE='[+-]?\d{1,6}(?:\.\d{1,6})?';

    // Integrate the standard normal density on the short plotting
    // interval. The convergent series is used only within four SDs.
    private static function cdf(float $z): float {
        $term=$sum=$z;
        for ($i=1;$i<=48;$i++) $sum+=$term*=$z*$z/(2*$i+1);
        return .5+exp(-$z*$z/2)*$sum/sqrt(2*M_PI);
    }

    // A recognized contradiction (false) blocks the guide even if both
    // readers agree. Unsupported models (null) have no local verdict.
    public static function propose(array $q,array $blind): string|false|null {
        if (count($q['parts']??[])!==2 || empty($q['parts'][1]['sketch']) ||
            ($blind[0]['status']??null)!=='definite' || ($blind[1]['status']??null)!=='definite') return null;
        $given=stemStudioPlainProblem($q['prompt']);
        $task=stemStudioPlainProblem($q['parts'][0]['prompt']);
        $draw=stemStudioPlainProblem($q['parts'][1]['prompt']);
        $key=$q['parts'][0]['referenceKey'];
        $answer=trim($blind[0]['answer']);
        if (!preg_match('/\bcurve\b.+\bshade\b/iu',$draw) ||
            preg_match('/\b(?:outside|unshaded|complement|except|above|greater|not)\b/iu',$task.' '.$draw)) return null;
        $value=self::VALUE;
        if (preg_match('/\bnormal with mean ('.$value.') (\pL+) and standard deviation ('.$value.') \2\b/iu',$given,$m) &&
            preg_match('/\b([1-9]\d{0,4}) independent\b/iu',$given,$count) &&
            preg_match('/\bprobability\b.+\bbetween ('.$value.') and ('.$value.') (\pL+)\.?$/iuD',$task,$bounds) &&
            $bounds[3]===$m[2] && preg_match('/^0\.(\d{2,6})$/D',$key,$places) &&
            stemStudioExactDecimal($answer)===stemStudioExactDecimal($key)) {
            [, $center,$unit,$sigma]=$m;
            $mean=(bool)preg_match('/\b(?:mean|average)\b/iu',$task);
            if ($mean===(bool)preg_match('/\b(?:one|single|individual)\b/iu',$task)) return null;
            $sd=(float)$sigma/($mean?sqrt((int)$count[1]):1);
            if ($sd<=0) return false;
            $lo=($bounds[1]-$center)/$sd;
            $hi=($bounds[2]-$center)/$sd;
            if ($lo < -3 || $lo>=0 || $hi<=0 || $hi>3) return null;
            if (abs(self::cdf($hi)-self::cdf($lo)-(float)$key)>=(.5-1e-7)*10**-strlen($places[1])) return false;
            $caption=sprintf(_('Shade between L = %1$s and U = %2$s. The area is about %3$s.'),$bounds[1],$bounds[2],$key);
        } elseif (preg_match('/\bN\(mean, standard deviation\)/iu',$given) &&
            preg_match('/\bindependent\b/iu',$given) &&
            preg_match('/\bN\(('.$value.'), ('.$value.')\)/u',$given,$model) &&
            preg_match('/\b(\d{1,2})(?:st|nd|rd|th) percentile of the mean (?:for|of) ([1-9]\d{0,4})\b/iu',$task,$p) &&
            preg_match('/\b(?:below|left)\b/iu',$draw) &&
            preg_match('/^('.$value.') (\pL+)\.?$/uD',$answer,$cut) && str_contains($given,$cut[2]) &&
            str_contains($key,$cut[1].' '.$cut[2])) {
            [, $center,$sigma]=$model;
            $unit=$cut[2];
            $mean=true;
            $sd=(float)$sigma/sqrt((int)$p[2]);
            if ($sd<=0) return false;
            if (!preg_match('/\.(\d{1,6})$/D',$cut[1],$places)) return null;
            $lo=null;
            $hi=($cut[1]-$center)/$sd;
            $half=.5*10**-strlen($places[1])/$sd;
            $area=$p[1]/100;
            if (abs($hi)>3 || $half>.1) return null;
            if (self::cdf($hi-$half)>=$area || self::cdf($hi+$half)<=$area) return false;
            $caption=sprintf(_('Shade the area to the left of K ≈ %1$s. The area is %2$s.'),$cut[1],$area);
        } else return null;
        $spread=rtrim(rtrim(sprintf('%.6F',$sd),'0'),'.');
        if ((float)$spread<=0) return null;
        $label=$mean?_('Sample mean'):_('Individual value');
        $heading=sprintf(_('%1$s (%2$s). Center C = %3$s. Standard deviation %4$s %5$s.'),
            $label,$unit,$center,abs($sd-(float)$spread)>1e-10?'≈':'=',$spread);
        $plot=self::plot($lo,$hi);
        return $plot===null?null:$heading."\n".$plot."\n".$caption;
    }

    private static function plot(?float $lo,float $hi): ?string {
        $ticks=[0=>'C'];
        if ($lo!==null) $ticks[(int)round($lo*8)]='L';
        $ticks[(int)round($hi*8)]=$lo===null?'K':'U';
        if (count($ticks)!==($lo===null?2:3)) return null;
        $rows=array_fill(0,9,'');
        for ($x=-24;$x<=24;$x++) {
            $z=$x/8;
            $height=(int)round(7*exp(-$z*$z/2));
            $inside=($lo===null || $z>=$lo) && $z<=$hi;
            for ($y=7;$y>=0;$y--)
                $rows[7-$y].=$y>$height?' ':($inside?'█':($y===$height?'·':' '));
            $rows[8].=$ticks[$x]??'─';
        }
        return implode("\n",array_map('rtrim',$rows));
    }
}
