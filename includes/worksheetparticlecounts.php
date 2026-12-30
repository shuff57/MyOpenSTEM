<?php
require_once __DIR__.'/worksheetchoiceslots.php';
require_once __DIR__.'/worksheetatomic.php';

// Only one fully printed nuclide and a direct particle count. Never estimate a
// mass from a periodic table, count drawing marks or infer an omitted charge.
function stemStudioParticleCount(string $prompt): ?string {
    $lines=preg_split('/\R/u',trim($prompt));
    if (!$lines) return null;
    $topic='(?:atomic structure|(?:subatomic )?particles|atoms|ions|isotopes|nuclides|nuclear symbols)';
    foreach ($lines as $i=>$line) {
        if (!preg_match('/^(?:(?:part|section) [a-z0-9]: )?'.$topic.'(?: (?:and|&) '.$topic.')?$/iD',trim($line)) &&
            !preg_match('/^(?:answer (?:each question|the following questions) in the spaces? provided\.'.
                '(?: use the figures? where shown\.)?|use (?:each|the) figure to answer (?:its|the) question\.)$/iD',trim($line))) break;
        unset($lines[$i]);
    }
    $text=trim(preg_replace('/\s+/u',' ',implode(' ',$lines)));
    $particle='(protons|neutrons|electrons)';
    $entity='(ion|anion|cation|atom|neutral atom)';
    $symbol='([⁰¹²³⁴⁵⁶⁷⁸⁹]{1,3}[₀-₉]{1,3}[A-Z][a-z]?(?:[¹²³⁴⁵⁶⁷⁸⁹]?[⁺⁻])?)';
    if (preg_match('/^The (?:nuclide|isotope|nuclear) symbol (?:below )?(?:shows|represents) an? '.$entity.'\. '.
        'How many '.$particle.' does it (?:have|contain)\? '.$symbol.'$/iuD',$text,$m)) {
        [,$subject,$kind,$token]=$m;
    } elseif (preg_match('/^How many '.$particle.' does (?:the '.$entity.' )?'.$symbol.' (?:have|contain)\?$/iuD',$text,$m) ||
        preg_match('/^How many '.$particle.' are (?:there )?in (?:the '.$entity.' )?'.$symbol.'\?$/iuD',$text,$m) ||
        preg_match('/^How many '.$particle.' does (?:this|the) '.$entity.' (?:have|contain)\? '.$symbol.'$/iuD',$text,$m)) {
        [,$kind,$subject,$token]=$m;
    } else return null;

    // The printed lower left number must agree with the element symbol.
    $atom=stemStudioIsotopeKey($token);
    if (!$atom || $atom['number']===null || $atom['style']!=='superscript') return null;
    $charge=stemStudioAtomCharge($atom['charge']);
    $subject=strtolower($subject);
    $consistent=match ($subject) {
        'atom','neutral atom'=>$charge===null,
        'ion'=>$charge!==null,
        'anion'=>$charge!==null && $charge<0,
        'cation'=>$charge!==null && $charge>0,
        default=>true,
    };
    if (!$consistent) return null;
    $facts=stemStudioAtomicFacts([],[],[$atom['element'],$atom['mass'],$charge],false,false,
        $subject==='neutral atom',false);
    return $facts[strtolower($kind[0])]??null;
}

// Authenticate the entire transformed question through the normal answer
// seal and repeat the calculation against the student-visible stem on load.
function stemStudioParticleCountMatches(array $q): bool {
    if (($q['worksheetImport']??null)!==true || !stemStudioPageConfirmed($q) || !empty($q['sourceWarning']) ||
        !is_string($q['prompt']??null) || ($count=stemStudioParticleCount($q['prompt']))===null) return false;
    if (($q['type']??null)==='number')
        return ($q['number']??null)===$count && ($q['tolerance']??null)==='0' &&
            stemStudioAuditedValue($q,0) && ($q['responseLayout']['fields'][0]['box']??null)===[];
    if (($q['type']??null)!=='choices' || ($q['correct']??null)!==$count ||
        isset($q['correctAlt']) || isset($q['responseLayout'])) return false;
    $options=[$count,$q['wrong1']??null,$q['wrong2']??null];
    foreach (array_slice(stemStudioDistractors($q),2) as $key) if (isset($q[$key])) $options[]=$q[$key];
    foreach ($options as $v) if (!is_string($v) || !preg_match('/^(?:0|[1-9]\d{0,2})$/D',$v)) return false;
    return count(array_unique($options))===count($options);
}

// Fresh inventory only. An exact count returned as a written key can have
// missed the numeric checker because a charged symbol looks like a unit.
function stemStudioFreshParticleCount(array $q): ?array {
    if (($q['type']??null)!=='essay' || !empty($q['approved']) || !empty($q['verified']) ||
        !empty($q['answerVerified']) || ($q['sourceWarning']??'')!=='' || ($q['verification']??'')!=='' ||
        !is_string($q['referenceKey']??null) || !preg_match('/^(?:0|[1-9]\d{0,2})$/D',$q['referenceKey']) ||
        !is_string($q['prompt']??null) || !preg_match('/[₀-₉]/u',$q['prompt']) ||
        array_diff(array_keys($q),['type','prompt','title','points','worksheetImport','sourcePage','sourceLabel',
            'referenceKey','responseLayout','diagram','sourceCheck','sourceWarning','verified','answerVerified',
            'verification','approved']) || !is_int($q['sourcePage']??null) || $q['sourcePage']<1 ||
        !stemStudioPageConfirmed($q) || array_diff(array_keys($q['sourceCheck']),['version','pageHash']) ||
        !stemStudioAuditedValue($q,0) || ($q['responseLayout']['owner']??null)!==0 ||
        ($q['responseLayout']['fields'][0]['box']??null)!==[] || !stemStudioSingleNativeField($q) ||
        array_diff(array_keys($q['responseLayout']),['owner','figureBox','fields']) ||
        array_diff(array_keys($q['responseLayout']['fields'][0]),['kind','box']) ||
        !stemStudioSourceReady($q) || stemStudioFieldWorkWarning($q)!=='' || stemStudioResponseFormatWarning($q)!=='') return null;
    // An eligible field may have failed an independent comparison. Never
    // promote it on the strength of this calculation alone.
    if (stemStudioCheckableFields($q)) return null;
    $box=$q['responseLayout']['figureBox']??null;
    if (isset($q['diagram'])) {
        $id=$q['diagram']['id']??null;
        if (!stemStudioSourceRect($box) || !is_string($id) || array_diff(array_keys($q['diagram']),['id','alt'])) return null;
        try { if (!stemStudioReadingImage($id)) return null; }
        catch (InvalidArgumentException $e) { return null; }
    } elseif ($box!==[] || preg_match('/\bfigures?\b/i',$q['prompt'])) return null;

    $key=$q['referenceKey'];
    unset($q['referenceKey']);
    // Move a complete consecutive list to radio buttons. Only the values
    // matter: no letter or position-dependent answer can survive shuffling.
    $lines=preg_split('/\R/u',trim($q['prompt']));
    $options=[];
    while ($lines && preg_match('/^([A-D])([.)])\h+(0|[1-9]\d{0,2})$/D',trim(end($lines)),$m)) {
        if (count($options)>=4 || (isset($separator) && $separator!==$m[2])) return null;
        $separator=$m[2];
        array_pop($lines);
        array_unshift($options,[$m[1],$m[3]]);
    }
    if ($options) {
        if (!in_array(count($options),[3,4],true) || array_column($options,0)!==range('A',end($options)[0])) return null;
        $q['prompt']=trim(implode("\n",$lines));
        $q['type']='choices';
        unset($q['responseLayout']);
        $wrong=1;
        foreach ($options as [,$value]) $q[$value===$key?'correct':'wrong'.$wrong++]=$value;
        if (count(stemStudioChoiceOptions($q))!==count($options)) return null;
    } else {
        $q['type']='number';
        $q['number']=$key;
        $q['tolerance']='0';
    }
    if (!stemStudioParticleCountMatches($q)) return null;
    stemStudioRecordCheck($q,'particle-count');
    return !empty($q['verified']) && !empty($q['answerVerified']) && empty($q['sourceWarning']) ? $q : null;
}
