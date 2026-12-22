<?php
// Evaluate only a complete, unambiguous request on one displayed reading.
// The input, factor and key remain decimal strings until their scaled
// integers are small enough for an exact product.
function stemStudioReadingProduct(string $left,string $right): ?string {
    $product=1;
    $places=0;
    foreach ([$left,$right] as $term) {
        $value=stemStudioExactDecimal($term);
        if ($value===null || PHP_INT_SIZE<8) return null;
        $digits=str_replace('.','',$value);
        if (strlen(ltrim($digits,'-0'))>9) return null;
        $product*=(int)$digits;
        $places+=strlen(explode('.',$value,2)[1]??'');
    }
    return stemStudioExactDecimal($product.'e-'.$places);
}

// Absolute temperatures satisfy 9 C = 5 (F - 32). For differences the
// offsets cancel. An explicit formula must also agree with the scales.
function stemStudioReadingTemperature(string $from,string $value,string $key,array $directions,bool $difference): ?string {
    if (!in_array($from,['°C','°F'],true) || count($directions)>2) return null;
    $destination=$formula=null;
    foreach ($directions as $line) {
        if ($difference && preg_match('/^(?:give|report|enter) (?:a |the )?(nonnegative|positive) difference$/iD',$line,$m)) {
            if ($value==='0' && strtolower($m[1])==='positive') return null;
            continue;
        }
        if (preg_match('/^(?:convert|give|state|express|report|write|enter)(?: (?:it|(?:the |this |that |your |both |all |each )?'.
            '(?:reading|value|temperature|result|answer)s?))? (?:in|to) (degrees? (?:Celsius|Fahrenheit)|°[CF])'.
            '(?: using (.+))?$/iuD',$line,$m)) {
            if ($destination!==null || (isset($m[2]) && $formula!==null)) return null;
            $destination=match(strtolower($m[1])) {
                'degree celsius','degrees celsius'=>'°C',
                'degree fahrenheit','degrees fahrenheit'=>'°F',
                default=>$m[1]
            };
            if (isset($m[2])) $formula=$m[2];
        } elseif ($formula===null && preg_match('/^(?:use |using )?(?:the formula )?([CF]\h*=.+)$/uD',$line,$m)) {
            $formula=$m[1];
        } else return null;
    }
    if ($destination!==($from==='°C'?'°F':'°C')) return null;
    if ($formula!==null) {
        if ($difference) return null;
        $expr=strtr(preg_replace('/\h/u','',$formula),['−'=>'-','÷'=>'/','×'=>'*','·'=>'*']);
        $valid=$destination==='°F' ?
            '/^F=(?:(?:1\.8|\(9\/5\))\*?C|9\/5\*C|C\*(?:1\.8|9\/5|\(9\/5\))|9\*?C\/5)\+32$/D' :
            '/^C=(?:\(F-32\)(?:\*(?:5\/9|\(5\/9\))|\/1\.8)|(?:5\/9\*|\(5\/9\)\*?)\(F-32\)|5\*?\(F-32\)\/9)$/D';
        if (!preg_match($valid,$expr)) return null;
    }
    [$c,$f]=$from==='°C'?[$value,$key]:[$key,$value];
    $adjusted=$difference?$f:stemStudioReadingValue(['operation'=>'sum','values'=>[$f,'-32']]);
    return $adjusted!==null && stemStudioFieldMagnitude($c,9,0)===stemStudioFieldMagnitude($adjusted,5,0)
        ? $destination : null;
}

// An explicit mass per volume may supply the factor for a single fluid.
// Do not infer density from the name of a liquid, assume water, or choose
// between substances, rows or several possible mass measurements.
function stemStudioReadingMass(string $from,string $value,string $key,array $directions): ?string {
    $volume=stemStudioFieldUnit($from);
    if (count($directions)!==2 || ($volume[0]??null)!=='L' || str_starts_with($value,'-')) return null;
    $substance='(?: (?:of |for )?(?:the |this |that )?(?:test )?(?:liquid|solution|fluid|substance|material|sample))?';
    $number='(\d{1,9}(?:\.\d{1,9})?|\.\d{1,9})';
    $measure='([\pLµμ³^3]+)';
    $destination=$density=null;
    foreach ($directions as $line) {
        if (preg_match('~^(?:give|state|report|calculate|find|write|express|enter) (?:the )?(?:resulting |corresponding )?mass'.$substance.
            ' in '.$measure.'$~iuD',$line,$m)) {
            if ($destination!==null) return null;
            $destination=$m[1];
            continue;
        }
        if ($density!==null) return null;
        if (preg_match('~^(?:each|one) '.$measure.$substance.' (?:has a mass of|weighs) '.$number.'\h*'.$measure.'$~iuD',$line,$m)) {
            [,$per,$density,$mass]=$m;
        } elseif (preg_match('~^(?:use |(?:use |given )?(?:a |the )?density'.$substance.' (?:is |of |= ?)?|'.
            '(?:the |this )?(?:test )?(?:liquid|solution|fluid|substance|material|sample) has a density of )'.
            $number.'\h*'.$measure.'(?:\h*/\h*| per )'.$measure.'$~iuD',$line,$m)) {
            [,$density,$mass,$per]=$m;
        } else return null;
    }
    if ($destination===null || $density===null || stemStudioExactDecimal($density)==='0') return null;
    $to=stemStudioFieldUnit($destination);
    $numerator=stemStudioFieldUnit($mass);
    $denominator=stemStudioFieldUnit($per);
    if (($to[0]??null)!=='g' || ($numerator[0]??null)!=='g' || ($denominator[0]??null)!=='L') return null;
    $product=stemStudioReadingProduct($value,$density);
    $power=$volume[1]-$denominator[1]+$numerator[1]-$to[1];
    return $product!==null && stemStudioFieldMagnitude($product,1,$power)===stemStudioFieldMagnitude($key,1,0)
        ? $destination : null;
}

function stemStudioReadingConversion(array $source,string $value,string $key,array $directions): ?array {
    if (!$directions || !in_array($source['operation'],['read','difference'],true)) return null;
    $heading=stemStudioReadingHeading($source['column']);
    $from=$source['unit'];
    $destination=null;
    if (preg_match('/^(?:(?:air|water|sample|initial|final) )?temperature$/iuD',$heading)) {
        $destination=stemStudioReadingTemperature($from,$value,$key,$directions,$source['operation']==='difference');
    } elseif ($source['operation']==='read' && preg_match('/^(?:(?:liquid|sample|fluid) )?volume$/iuD',$heading) &&
        !preg_grep('/\b(?:mass|weight|density|volume)\b/iu',$source['otherColumns'])) {
        $destination=stemStudioReadingMass($from,$value,$key,$directions);
    } elseif ($from==='' && count($directions)===1 &&
        preg_match('/^square (?:the |this |that )?(?:displayed )?(?:reading|value|amount|count)$/iD',$directions[0]) &&
        stemStudioReadingProduct($value,$value)===$key) {
        $destination='';
    }
    return $destination===null ? null : ['consistent'=>true,'unit'=>$destination?:null,'nouns'=>[],'source'=>$source];
}
