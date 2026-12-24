<?php
// A check of a whole solution cannot establish which value goes in each
// inline blank, especially when the solution gives alternate assumptions.
function stemStudioForceBlanksNeedsReview(array $q): bool {
    if (($q['worksheetImport']??false)!==true || ($q['type']??'')!=='essay' ||
        !is_string($q['prompt']??null)) return false;
    $text=$q['prompt'];
    return preg_match('/\bdiagrams?\b/i',$text) && preg_match_all('/=\s*_{3,}/',$text)>=2 &&
        preg_match('/\bF_N\s*=/',$text) && preg_match('/\bF_g\s*=/',$text) &&
        preg_match('/\bm\s*=/',$text) && preg_match('/\ba\s*=/',$text);
}

// Preserve each assignment verbatim, including a shared equality such as
// F_N = F_g = ... . The numeric values are only used to reject conflicts.
function stemStudioForceAssignments(string $text,bool $prompt=false): ?array {
    $entries=[];
    foreach (preg_split('/; | and |\R/u',$text) as $entry) {
        if (!preg_match('~^(F_N|F_f|F_app|F_g|m|a) = (.+)$~uD',$entry,$match)) return null;
        [, $name, $value]=$match;
        $fields=[$name];
        if (!$prompt && $name==='F_N' && str_starts_with($value,'F_g = ')) {
            $fields[]='F_g';
            $value=substr($value,6);
        }
        $unit=match ($name) {'m'=>'kg','a'=>'m/s²',default=>'N'};
        $number=null;
        $direction='';
        if (!$prompt || $value!==($name==='a'?'___ m/s²':'___')) {
            if (!preg_match('~^((?:0|[1-9]\d{0,6})(?:\.\d{1,6})?) '.$unit.'(?: (right|upward))?$~uD',$value,$amount)) return null;
            $number=(float)$amount[1];
            $direction=$amount[2]??'';
            if (($name!=='a' && $direction!=='') || ($name==='m' && !$number)) return null;
        }
        foreach ($fields as $field) {
            if (isset($entries[$field])) return null;
            $entries[$field]=['text'=>$entry,'value'=>$number,'direction'=>$direction];
        }
    }
    return $entries;
}

// Restrict the arithmetic check to these two printed layouts. The teacher
// still checks the arrows and any assumptions against the original drawing.
function stemStudioForceValuesAgree(array $entries,?float $gravity): bool {
    $value=array_map(static fn($entry)=>$entry['value'],$entries);
    if (in_array(null,$value,true)) return false;
    $direction=$entries['a']['direction'];
    if ($gravity!==null && abs($value['F_g']-$gravity*$value['m'])>1e-7) return false;
    if (isset($value['F_app'])) {
        if ($value['F_N']!==$value['F_g'] || $direction!==($value['a']?'right':'')) return false;
        $force=$value['F_app']-$value['F_f'];
    } else {
        if (isset($value['F_f']) || $direction!=='upward') return false;
        $force=$value['F_N']-$value['F_g'];
    }
    return abs($force-$value['m']*$value['a'])<1e-7;
}

function stemStudioForceBlankKeys(array $entries,string $key): ?array {
    $blanks=array_filter($entries,static fn($entry)=>$entry['value']===null);
    $keys=[];
    $g='([1-9]\d?(?:\.\d{1,6})?) m/s²';
    // The only alternatives we can separate are two explicit values for g.
    // Require the same fields in both cases and carry BOTH conditions into
    // each affected part. No solution is selected on the teacher's behalf.
    if (preg_match('~^(?:(.+?)\. )?(With g = '.$g.': )(.+?)\. (If g = '.$g.' is used instead: )(.+?)\.$~uD',$key,$m)) {
        if ((float)$m[3]===(float)$m[6]) return null;
        $common=$m[1]===''?[]:stemStudioForceAssignments($m[1]);
        $first=stemStudioForceAssignments($m[4]);
        $second=stemStudioForceAssignments($m[7]);
        if ($common===null || !$first || !$second || array_intersect_key($common,$first) ||
            array_diff_key($first,$second) || array_diff_key($second,$first)) return null;
        foreach ($first as $name=>$entry) {
            $keys[$name]=$m[2].$entry['text'].".\n".$m[5].$second[$name]['text'].'.';
        }
        $cases=[[$first,(float)$m[3]],[$second,(float)$m[6]]];
    } else {
        $common=stemStudioForceAssignments($key);
        if (!$common) return null;
        $cases=[[[],null]];
    }
    foreach ($common as $name=>$entry) $keys[$name]=$entry['text'];
    if (array_diff_key($blanks,$keys) || array_diff_key($keys,$blanks)) return null;
    foreach ($cases as [$answers,$gravity]) {
        if (!stemStudioForceValuesAgree($answers+$common+$entries,$gravity)) return null;
    }
    return $keys;
}

function stemStudioRecoverForceBlanks(array &$q): bool {
    if (!stemStudioForceBlanksNeedsReview($q) || !empty($q['approved']) || ($q['parts']??[])!==[] ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['sourceWarning']??'') || !is_string($q['referenceKey']??null) ||
        !is_string($q['diagram']['id']??null) || trim($q['diagram']['id'])==='' ||
        mb_strlen($q['prompt'])>2000 || mb_strlen($q['referenceKey'])>4000 ||
        !mb_check_encoding($q['prompt'],'UTF-8') || !mb_check_encoding($q['referenceKey'],'UTF-8') ||
        array_diff(array_keys($q),['title','type','points','worksheetImport','sourcePage','sourceLabel','sourceWarning',
            'prompt','diagram','referenceKey','parts','approved','answerCheck','answerSeal','sourceCheck',
            'verification','verified','answerVerified'])) return false;
    $lines=preg_split('/\R/u',trim($q['prompt']),2);
    if (count($lines)!==2 || !preg_match('/^Use the (?:given information|information given) for (?:each|the) diagram to fill in (?:all|the) missing blanks\.$/iD',$lines[0])) return false;
    $entries=stemStudioForceAssignments($lines[1],true);
    if (!$entries || !in_array(array_keys($entries),[
        ['F_N','F_g','m','a'],['F_N','F_f','F_g','m','a'],['F_N','F_f','F_app','F_g','m','a']
    ],true)) return false;
    $keys=stemStudioForceBlankKeys($entries,trim($q['referenceKey']));
    if (!$keys) {
        $notice=_('Check the missing forces, mass and acceleration against the diagram. The reference does not give an unambiguous answer for every blank.');
        if (preg_match('/\b(?:cannot be determined uniquely|if vertical acceleration)\b/i',$q['referenceKey']))
            $notice=_('The reference depends on an unstated vertical acceleration. Check the diagram and specify the vertical motion and gravity assumption before grading these blanks.');
    } else {
        $labels=['F_N'=>_('Normal force F_N (N)'), 'F_f'=>_('Friction force F_f (N)'),
            'F_app'=>_('Applied force F_app (N)'), 'F_g'=>_('Gravitational force F_g (N)'),
            'm'=>_('Mass m (kg)'), 'a'=>_('Acceleration a (m/s²)')];
        $intro=[$lines[0]];
        $parts=[];
        $cents=$q['points']*100;
        $count=count($keys);
        foreach ($entries as $name=>$entry) {
            if (isset($keys[$name])) {
                $parts[]=['type'=>'essay','prompt'=>$labels[$name],'referenceKey'=>$keys[$name],
                    'points'=>(intdiv($cents,$count)+(count($parts)<$cents%$count?1:0))/100];
            } else $intro[]=$entry['text'];
        }
        $q['type']='multipart';
        $q['prompt']=implode("\n",$intro);
        $q['parts']=$parts;
        $notice=str_contains($q['referenceKey'],'With g = ')
            ? _('The reference gives two values for gravity. Decide which to accept and check each direction and point value against the diagram before approving.')
            : _('Check the diagram, directions, gravity assumption and points for each blank before approving.');
    }
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    if (!str_contains($q['sourceWarning']??'',$notice)) $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    stemStudioUpdateVerification($q);
    return $keys!==null;
}
