<?php
// Reference answers only. These routines cannot set the verification or approval bits.
function stemStudioCalculatedReference(array $item): ?string {
    $prompt=stemStudioPlainProblem($item['prompt']);
    if ($item['type']==='essay' && ($item['diagram']['source']??null)==='coordinate-grid') {
        return stemStudioGridLineReference($prompt,$item['diagram']['params']??[]);
    }
    if ($item['type']==='essay' && !isset($item['diagram'])) {
        if (!isset($item["parts"]) && ($power=stemStudioPowerKey($prompt))!==null) return $power;
        if (!isset($item["parts"]) && ($linear=stemStudioLinearKey($prompt))!==null) return $linear;
        if (!isset($item["parts"]) && ($sum=stemStudioPolynomialSum($prompt))!==null) return $sum;
        if ($factors=stemStudioProductFactors($prompt)) return stemStudioExpandedProduct($factors);
        if (($reaction=stemStudioReactionMatrix($prompt))!==null) return stemStudioReactionKey($reaction);
        if (($table=stemStudioProductTable($item['prompt']))!==null) return $table;
        if (($radical=stemStudioRadicalReference($prompt))!==null) return $radical;
        if (($interest=stemStudioInterestReference($prompt))!==null) return $interest;
        if (($vector=stemStudioVectorReference($prompt))!==null) return $vector;
    }
    return null;
}
// Restrict this shortcut to blank unit grids and a single, unrestricted line.
// Select actual lattice points. Never infer the viewport from the picture.
function stemStudioGridLineReference(string $prompt,array $params): ?string {
    foreach (['x','y'] as $axis) {
        $max=$params[$axis.'max']??null;
        if (!is_int($max) || $max<2 || $max>15 || ($params[$axis.'min']??null)!==-$max ||
            ($params[$axis.'step']??null)!==1) return null;
    }
    foreach (['points','equations','polygons'] as $field) if (($params[$field]??null)!=='') return null;
    if (!preg_match('~^(?:Graph|Plot|Draw|Sketch) (?:each |the )?(?:line|equation)(?: on the grid)?[.:]? (?:One square is one unit on each axis\. |Each square represents one unit on both axes\. )?(?:\d+[.)] )?([xy])\s*=\s*([x0-9+ -]+)\.?$~iD',$prompt,$m)) return null;
    $rhs=str_replace(' ','',trim($m[2]));
    $vertical=strtolower($m[1])==='x';
    if (preg_match('~^-?\d{1,3}$~D',$rhs)) {
        $a=0;
        $b=(int)$rhs;
    } elseif (!$vertical && preg_match('~^(-?\d{0,3})x([+-]\d{1,3})?$~D',$rhs,$parts)) {
        $a=match($parts[1]) { ''=>1, '-'=>-1, default=>(int)$parts[1] };
        $b=(int)($parts[2]??0);
    } elseif (!$vertical && preg_match('~^(-?\d{1,3})([+-])(\d{0,3})x$~D',$rhs,$parts)) {
        $a=($parts[2]==='+'?1:-1)*($parts[3]===''?1:(int)$parts[3]);
        $b=(int)$parts[1];
    } else return null;
    $points=[];
    $half=$params[$vertical?'ymax':'xmax'];
    for ($t=-$half;$t<=$half;$t++) {
        [$x,$y]=$vertical?[$b,$t]:[$t,$a*$t+$b];
        if (abs($x)<=$params['xmax'] && abs($y)<=$params['ymax']) $points[]="($x, $y)";
    }
    if (count($points)<2) return null;
    return sprintf('Draw the straight line %s = %s through %s and %s. Extend it across the grid.',
        $m[1],$rhs,$points[0],end($points));
}

function stemStudioInterestReference(string $text): ?string {
    $text=stemStudioInterestBody($text);
    $amount='\$([1-9]\d{0,2}(?:,\d{3}){1,2}|[1-9]\d{0,8})(?:\.(\d{2}))? at (\d{1,3}(?:\.\d{1,4})?)%';
    if (preg_match('~^Use simple interest to find the ending balance\. '.$amount.' for (.+) years?\.?$~D',$text,$m)) {
        $duration=stemStudioRational($m[4]);
        if (PHP_INT_SIZE<8 || !$duration || $duration[0]<=0 || $duration[0]>100*$duration[1]) return null;
        // Keep P(1 + rt) rational until the last cent. A floating-point
        // factor just below a half cent can round a whole class's keys down.
        $principal=(int)str_replace(',','',$m[1])*100+(int)$m[2];
        $places=strlen(explode('.',$m[3],2)[1]??'');
        $base=100*(10**$places)*$duration[1];
        $factor=$base+(int)str_replace('.','',$m[3])*$duration[0];
        $gcd=stemStudioGcd($principal,$base);
        $numerator=intdiv($principal,$gcd)*$factor;
        $denominator=intdiv($base,$gcd);
        if (!is_int($numerator)) return null;
        $cents=intdiv($numerator,$denominator)+(2*($numerator%$denominator)>=$denominator?1:0);
        return $cents<=1000000000000?'$'.number_format(intdiv($cents,100)).sprintf('.%02d',$cents%100):null;
    } elseif (preg_match('~^Find the total value of the investment after the time given\. '.$amount.' compounded (annually|semiannually|quarterly|monthly) for ([1-9]\d?) years?\.?$~D',$text,$m)) {
        $periods=['annually'=>1,'semiannually'=>2,'quarterly'=>4,'monthly'=>12][$m[4]];
        $factor=(1+$m[3]/(100*$periods))**($periods*$m[5]);
    } else return null;
    $balance=((float)str_replace(',','',$m[1])+(int)$m[2]/100)*$factor;
    if (!is_finite($balance) || $balance>1e10) return null;
    return '$'.number_format($balance,2,'.',',');
}

function stemStudioVectorReference(string $text): ?string {
    if (!preg_match('~^Find (the cross product of the given vectors|a vector that is perpendicular to the given vectors|the area of a (?:triangle|parallelogram) with the given (?:vertices|vectors as two adjacent sides)|the volume of a parallelepiped with the given vectors as adjacent edges)\. (.+)$~D',$text,$parts)) return null;
    $body=strtr($parts[2],['\langle'=>'(', '\rangle'=>')']);
    $vector='(-?\d{1,3}), *(-?\d{1,3}), *(-?\d{1,3})';
    $count=preg_match_all('~([A-Z]|\\\\vec\{[a-z]\}) *= *\( *'.$vector.' *\)~',$body,$rows,PREG_SET_ORDER);
    $volume=str_contains($parts[1],'volume');
    $needed=$volume?3:2;
    $values=[];
    foreach ($rows as $row) $values[$row[1]]=array_map('intval',array_slice($row,2));
    // Consume the entire declaration list. Decline extra instructions,
    // duplicate names, missing coordinates and unsupported vector operations.
    if (!$count || count($values)!==$count) return null;
    $declarations=implode(' ',array_column($rows,0));
    if (!str_ends_with($body,$declarations)) return null;
    $prefix=trim(substr($body,0,-strlen($declarations)));
    $subtract=static fn($b,$a)=>array_map(static fn($x,$y)=>$x-$y,$b,$a);
    $vectors=[];
    if (preg_match_all('~\\\\overrightarrow\{([A-Z])([A-Z])\}~',$body,$pairs,PREG_SET_ORDER)) {
        $names=array_column($pairs,0);
        $operator=str_contains($parts[1],'cross product')?' × ':' and ';
        $expression=$volume && count($names)===3 ? $names[0].', '.$names[1].', and '.$names[2] : implode($operator,$names);
        if ($prefix!==$expression.' Given:') return null;
        foreach ($pairs as [,$a,$b]) {
            if (!isset($values[$a],$values[$b])) return null;
            $vectors[]=$subtract($values[$b],$values[$a]);
        }
    } elseif ($prefix==='' && str_contains($parts[1],'vertices') && $count===3) {
        [$p,$q,$r]=array_values($values);
        $vectors=[$subtract($q,$p),$subtract($r,$p)];
    } elseif ($count===$needed && str_starts_with(array_key_first($values),'\vec')) {
        $vectors=array_values($values);
        $expected=str_contains($parts[1],'cross product')?implode(' × ',array_keys($values)):'';
        if ($prefix!==$expected) return null;
    }
    if (count($vectors)!==$needed) return null;
    [[$x,$y,$z],[$a,$b,$c]]=$vectors;
    $cross=[$y*$c-$z*$b,$z*$a-$x*$c,$x*$b-$y*$a];
    $label='⟨'.implode(', ',$cross).'⟩';
    if ($volume) {
        $value=abs(array_sum(array_map(static fn($v,$w)=>$v*$w,$cross,$vectors[2])));
        return $value.' cubic units';
    }
    if (str_contains($parts[1],'perpendicular') && !array_filter($cross)) return null;
    if (!str_contains($parts[1],'area')) return $label;
    $square=array_sum(array_map(static fn($v)=>$v*$v,$cross));
    $d=str_contains($parts[1],'triangle')?2:1;
    $root=(int)sqrt($square);
    $area=$root*$root===$square ? (string)($root/$d) : '√'.$square.($d===2?' / 2':'');
    return $area.' square units (cross product '.$label.')';
}

// Extract square factors from a single real monomial. Keep the conventional
// classroom form, but also cover a zero product with a negative remaining
// radicand. This is a proposed key, still subject to independent review.
function stemStudioRadicalReference(string $text): ?string {
    if (!preg_match('~^Simplify\. \\\\sqrt\{([1-9]\d{0,5})((?:[a-z](?:\^\{[1-9]\})?){1,4})\}$~D',$text,$match)) return null;
    $n=(int)$match[1];
    $factor=(int)sqrt($n);
    while ($n%($factor*$factor)!==0) --$factor;
    $rest=intdiv($n,$factor*$factor);
    $outside=$factor>1?(string)$factor:'';
    $inside=$rest>1?(string)$rest:'';
    preg_match_all('/([a-z])(?:\^\{([1-9])\})?/',$match[2],$terms,PREG_SET_ORDER);
    $vars=$even=$odd=$zero=[];
    foreach ($terms as $term) {
        $name=$term[1];
        if (isset($vars[$name]) || in_array($name,['e','i'],true)) return null;
        $vars[$name]=true;
        $power=(int)($term[2]??1);
        $pairs=intdiv($power,2);
        if ($pairs) {
            $outside.=$name.($pairs>1?"^$pairs":'');
            if ($pairs%2) $even[]=$name;
            if ($power%2===0) $zero[]=$name;
        }
        if ($power%2) {
            $inside.=$name;
            $odd[]=$name;
        }
    }
    $root=$inside===''?'':"√($inside)";
    $value=$outside.$root;
    if ($value==='') return '1';
    if (!$even && (!$odd || !$zero)) return $value;
    $answer=$value.' assuming nonnegative variables.';
    $real=$even?"|$outside|":$outside;
    if ($odd && $zero) {
        $answer.=' For real variables, if '.implode(' or ',array_map(static fn($v)=>"$v = 0",$zero)).
            ', the original value is 0 regardless of the other factors. Otherwise ';
    } else $answer.=' For general real variables ';
    return $answer.$real.$root.($odd?" when $inside ≥ 0. Otherwise there is no real value.":'.');
}

// A table with one blank in a product relation. Keep units and the worked
// calculation in the reference. The independent solver still has to agree.
function stemStudioProductTable(string $prompt): ?string {
    if (substr_count($prompt,'[blank]')!==1 || preg_match('/\b(?:round|significant|convert|angle|friction)\b/i',$prompt)) return null;
    $lines = preg_split('/\R/u',trim($prompt));
    if (count($lines)<2) return null;
    $cells = array_map('trim',explode('|',array_pop($lines)));
    $header = array_map('trim',explode('|',array_pop($lines)));
    if (count($cells)!==4 || !preg_match('/^(?:[A-Z]|[1-9]\d?)$/D',array_shift($cells))) return null;
    $rule = match ($header) {
        ['#','Mass m','Velocity v','Momentum p'] => [['m','v','p'],['kg','m/s','kg·m/s'],true],
        ['','Force F (N)','Distance d (m)','Work W (J)'] => [['F','d','W'],['N','m','J'],false],
        ['','Voltage (V)','Current (A)','Power (W)'] => [['V','I','P'],['V','A','W'],false],
        ['','Density (g/mL)','Volume (mL)','Mass (g)'] => [['ρ','V','m'],['g/mL','mL','g'],false],
        default => null
    };
    if (!$rule || str_contains(implode('',$lines),'|')) return null;
    [$names,$units,$inline] = $rule;
    $missing = array_search('[blank]',$cells,true);
    if ($missing===false) return null;
    $values = [];
    foreach ($cells as $i=>$cell) {
        if ($i===$missing) continue;
        $suffix = $inline ? ' '.preg_quote($units[$i],'~') : '';
        if (!preg_match('~^((?:\d{1,6}|[1-9]\d{0,2},\d{3})(?:\.\d{1,4})?)'.$suffix.'$~Du',$cell,$m)) return null;
        $values[$i] = (float)str_replace(',','',$m[1]);
    }
    [$a,$b,$op] = match ($missing) {0=>[2,1,'÷'],1=>[2,0,'÷'],2=>[0,1,'×']};
    if ($missing!==2 && !$values[$b]) return null;
    $answer = $missing===2 ? $values[$a]*$values[$b] : $values[$a]/$values[$b];
    if (abs($answer-round($answer,6))>1e-10 || $answer>1e10) return null;
    $answer = round($answer,6);
    return "$names[$missing] = $names[$a] $op $names[$b] = $values[$a] $units[$a] $op $values[$b] $units[$b] = $answer $units[$missing]";
}
