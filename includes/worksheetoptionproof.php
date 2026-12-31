<?php

// On an analogue scale, readings that are numerically equal need not
// show the same precision. Compute the place of the estimated digit
// from the minor marks. Never infer that digit on a hidden/missing crop.
function stemStudioCylinderOption(array $q): ?array {
    $d=$q['diagram']??[];
    $p=$d['params']??[];
    if (($q['type']??null)!=='choices' || !empty($q['sourceWarning']) ||
        ($d['source']??'')!=='volume-reading' || ($p['instrument']??'')!=='Graduated cylinder' ||
        ($p['unit']??'')!=='mL' || ($p['answer']??null)!==false || !empty($p['title']) ||
        !stemStudioReadingImage($d['id']??'') || !stemStudioReadingImage($d['originalCrop']['id']??'') ||
        !preg_match('/^([1-9]\d{0,2}) mL$/D',$p['size']??'',$size) ||
        !preg_match('/^(?:1|0\.(0{0,2}1)) mL$/D',$p['marks']??'',$marks) ||
        !is_numeric($p['reading']??null) || !is_finite((float)$p['reading']) ||
        $p['reading']<=0 || $p['reading']>=$size[1] ||
        !preg_match('/\bcorrect number of significant figures\.\s+What volume does the '.
            $size[1].' mL graduated cylinder show\?$/iuD',$q['prompt'])) return null;
    $places=1+strlen($marks[1]??'');
    $reading=number_format((float)$p['reading'],$places,'.','');
    if ((float)$p['reading']!==(float)$reading || ($q['correct']??'')!==$reading.' mL') return null;
    $options=stemStudioChoiceOptions($q);
    if (count($options)<3 || count($options)>4) return null;
    $possible=[];
    foreach ($options as $v) {
        if (!preg_match('/^(0|[1-9]\d{0,2})(?:\.(\d{1,6}))? mL$/D',$v,$match)) return null;
        if (strlen($match[2]??'')===$places &&
            abs((float)$v-(float)$reading)<=(float)$p['marks']+1e-10) $possible[]=$v;
    }
    return $possible===[$q['correct']]?['item'=>$q,'mode'=>'options','options'=>$options,
        'expected'=>$possible,'scale'=>true]:null;
}

// A second vote for a single answer is insufficient after a failed
// comparison. Derive the possible changes independently, and require
// both readings to account for *every* printed option, in different
// orders. Leave qualifications, missing alternatives and ties in review.
function stemStudioChangeOption(string $stem,array $options): ?string {
    $stem=strtolower(preg_replace('/\s+/u',' ',trim($stem)));
    if (preg_match('/^if the (volume|temperature) of a gas is (increased|decreased) while the '.
        '(volume|temperature) is (increased|decreased), the pressure will:$/D',$stem,$m) && $m[1]!==$m[3]) {
        // P₂/P₁ = (T₂/T₁) / (V₂/V₁), for fixed n. If T and V move
        // together, *all three* comparisons with the original P occur.
        $heat=($m[1]==='temperature'?$m[2]:$m[4])==='increased';
        $sign=$m[2]===$m[4]?0:($heat?1:-1);
    } elseif (preg_match('/^assume that we (?:want|wanted) to keep the gas in a container at a constant pressure\. '.
        'if we (heated|cooled) the gas, the volume of the gas would have to:$/D',$stem,$m)) {
        $sign=$m[1]==='heated'?1:-1;
    } else return null;
    $byEffect=[];
    foreach ($options as $option) {
        $effect=match (strtolower(rtrim($option,'.'))) {
            'decrease'=>-1,
            'increase'=>1,
            'remain the same','stay the same'=>2,
            'either increase or decrease or remain the same','increase, decrease, or remain the same'=>0,
            'either increase or decrease, depending on the amount of heat'=>3,
            default=>null
        };
        if ($effect===null || isset($byEffect[$effect])) return null;
        $byEffect[$effect]=$option;
    }
    return count($byEffect)===4 && isset($byEffect[-1],$byEffect[1],$byEffect[2])?($byEffect[$sign]??null):null;
}

// The option letters can also be the column names of a p-value table.
// Bind each one to the header, compute the selected set, and spell out
// "Study" in every option so it survives the native answer shuffle.
function stemStudioStudyOptions(string $stem,array $options,string $key): ?array {
    if (!preg_match('/(?:^|\R)(?<count>Three|Four|Several) studies reported the p-values below\. '.
        'At α = (?<alpha>0\.\d{1,6}), which studies reject H[₀0]\?\RStudy \| (?<names>[A-Z](?: \| [A-Z]){2,3})\R'.
        'p-value \| (?<values>[0-9. |]+)$/iuD',$stem,$m) || (float)$m['alpha']<=0 ||
        preg_match('/\b(?:Bonferroni|adjust(?:ed|ment)?|multiple comparisons|one[- ]sided|two[- ]sided)\b/i',$stem) ||
        preg_match_all('/\b(?:p-value|Study) \|/iu',$stem)!==2) return null;
    if (preg_match_all('/α\h*=\h*([0-9.]*[0-9])/u',$stem,$level))
        foreach ($level[1] as $v) if ((float)$v!==(float)$m['alpha']) return null;
    $names=explode(' | ',$m['names']);
    $values=explode(' | ',$m['values']);
    $count=match (strtolower($m['count'])) {'three'=>3,'four'=>4,default=>count($names)};
    if (!preg_match('/^[A-Z](?: \| [A-Z])+$/D',$m['names']) || count(array_unique($names))!==$count ||
        count($names)!==$count || count($values)!==$count || count($options)!==4) return null;
    $wanted=[];
    foreach ($values as $i=>$value) {
        if (!preg_match('/^(?:0(?:\.\d{1,8})?|1(?:\.0{1,8})?)$/D',$value) ||
            (float)$value===(float)$m['alpha']) return null;
        if ((float)$value<(float)$m['alpha']) $wanted[]=$names[$i];
    }
    sort($wanted);
    $seen=$labels=[];
    foreach ($options as $option) {
        if (in_array(strtolower($option),['all three','all four'],true)) {
            if (strtolower($option)!==(count($names)===3?'all three':'all four')) return null;
            $set=$names;
        } else {
            if (!preg_match('/^[A-Z](?: only|(?:, [A-Z]){0,2},? and [A-Z])$/D',$option)) return null;
            preg_match_all('/\b[A-Z]\b/',$option,$letters);
            $set=$letters[0];
            if (array_diff($set,$names) || count($set)!==count(array_unique($set))) return null;
        }
        sort($set);
        $token=implode('',$set);
        if (isset($seen[$token])) return null;
        $seen[$token]=true;
        $labels[$option]=count($set)===1?sprintf(_('Study %s only'),$set[0]):sprintf(_('Studies %s'),implode(', ',$set));
        if ($set===$wanted) $match=$option;
    }
    return isset($match) && $match===$key?[$labels[$key],array_values($labels)]:null;
}

// Reassemble only a checked answer with a complete, unmarked option list.
// The old seal does not survive the change of grading format. A failed
// option audit leaves the original written response exactly as it was.
function stemStudioPrintedOptionCandidate(array $q): ?array {
    if (($q['type']??null)!=='essay' || !isset($q['referenceKey']) || empty($q['answerVerified']) ||
        !in_array($q['answerCheck']??null,['fields','blind'],true) || !isset($q['answerSeal']) ||
        $q['answerSeal']!==stemStudioAnswerSeal($q) || !stemStudioVerification($q) ||
        array_intersect(array_keys($q),['parts','table','diagram','sketch','figure','pin','sourceCheck']) ||
        !preg_match('/^(.+)\R([aA])\. ([^\r\n]+)\R[bB]\. ([^\r\n]+)\R[cC]\. ([^\r\n]+)\R[dD]\. ([^\r\n]+)$/suD',
            $q['prompt'],$m)) return null;
    $options=array_slice($m,3);
    $key=$q['referenceKey'];
    if (($q['sourceWarning']??'')===stemStudioChoiceOrderWarning() && !isset($q['responseLayout'])) {
        if (!($studies=stemStudioStudyOptions($m[1],$options,$key))) return null;
        [$key,$options]=$studies;
    } elseif (($q['sourceWarning']??'')===_('Check the printed options and answer before choosing how to grade this question.') &&
        ($q['responseLayout']['fields']??null)===[['kind'=>'label','box'=>[]]] &&
        ($q['responseLayout']['owner']??null)===0 && ($q['responseLayout']['figureBox']??null)===[]) {
        $options=preg_replace('/^☐\h+/u','',$options,-1,$boxes);
        if ($boxes!==4 || stemStudioChangeOption($m[1],$options)!==$key) return null;
    } else return null;
    if (!in_array($key,$options,true) || count(array_unique($options))!==4) return null;
    $q['type']='choices';
    $q['correct']=$key;
    $q['prompt']=$m[1];
    unset($q['referenceKey'],$q['answerVerified'],$q['answerCheck'],$q['answerSeal'],$q['responseLayout']);
    foreach (array_values(array_diff($options,[$key])) as $i=>$wrong) $q['wrong'.($i+1)]=$wrong;
    $options=stemStudioChoiceOptions($q);
    return count($options)===4?['item'=>$q,'mode'=>'options','options'=>$options,'expected'=>[$key]]:null;
}
