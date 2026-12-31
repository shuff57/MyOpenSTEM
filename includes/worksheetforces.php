<?php
// An essay-level check cannot verify each requested quantity separately.
function stemStudioForcesNeedsReview(array $q): bool {
    if (($q['worksheetImport']??false)!==true || ($q['type']??'')!=='essay' ||
        !is_string($q['prompt']??null)) return false;
    $text=stemStudioPlainProblem($q['prompt']);
    return (preg_match('/\bweight\b/i',$text) && preg_match_all('/\bon (?:Earth|Mercury|Venus|Mars|Jupiter|Saturn|Uranus|Neptune|the Moon)\b/i',$text)>=2) ||
        (preg_match('/\bforce diagram\b/i',$text) && preg_match('/\bmass\b/i',$text) &&
            preg_match('/\bacceleration\b/i',$text)) ||
        (preg_match('/\baccelerations\b/i',$text) && preg_match('/\bnet force\b/i',$text) &&
            preg_match_all('/\d[- ]*kg\b/i',$text)===2);
}

// Check a transcribed result at its printed precision. A missing result is
// never filled in by evaluating the expression.
function stemStudioForceMatches(string $result,float $expected): bool {
    $dot=strpos($result,'.');
    $places=$dot===false ? 0 : strlen($result)-$dot-1;
    return (float)$result>0 && abs(round($expected,$places)-(float)$result)<1e-8;
}

function stemStudioForceFields(array $q): ?array {
    $text=str_replace(['**','\\sum F','\\sumF'],['','ΣF','ΣF'],stemStudioPlainProblem($q['prompt']));
    $text=preg_replace('/^(?:please )?(?:be sure to )?show (?:your |all )?work(?: for (?:the )?following problems)?[.!:]? /i','',$text,1,$work);
    if (!$work) return null;
    $key=array_map('trim',preg_split('/\R/u',trim($q['referenceKey'])));
    $n='(?:0|[1-9]\d{0,6})(?:\.\d{1,6})?';
    $accel='m\/s(?:²|\^2)';

    // One mass at two locations. Use only explicitly worked keys and
    // preserve the original unit, including a possible transcription error.
    if (preg_match('/^What is the weight of a ('.$n.') kg mass on Earth\? On '.
        '(Mercury|Venus|Mars|Jupiter|Saturn|Uranus|Neptune|the Moon) \(g = ('.$n.') '.
        '((?:kg[· ]+)?(?:'.$accel.'|m s⁻²))\)[.?]?$/uD',$text,$p)) {
        if (isset($q['diagram']) || count($key)!==3 || $p[1]<=0 || $p[3]<=0 ||
            !preg_match('/^Given: m = ('.$n.') kg\. Formula: W = mg\.?$/D',$key[0],$given) ||
            $given[1]!=$p[1]) return null;
        $fields=[];
        $conflict=str_starts_with($p[4],'kg');
        foreach ([1=>'Earth',2=>$p[2]] as $i=>$place) {
            $line=$key[$i];
            // A unit explanation stays in the private reference only.
            if ($conflict && $i===2) $line=preg_replace('/ (?:The )?printed unit kg·m\/s² [\pL ,]{1,120}\.$/iuD','',$line);
            if (!preg_match('/^'.preg_quote($place,'/').', (?:using g [=≈]|interpreting the given g as) ('.$n.') '.$accel.
                ': W [=≈] \(('.$n.') kg\)\(('.$n.') '.$accel.'\) [=≈] ((?:[1-9]\d{0,2}(?:,\d{3})+(?:\.\d{1,6})?|'.$n.')) N\.?$/uD',$line,$m) ||
                $m[2]!=$p[1] || $m[3]!=$m[1] || ($i===2 && $m[1]!=$p[3]) ||
                !stemStudioForceMatches(str_replace(',','',$m[4]),$m[2]*$m[3])) return null;
            $fields[]=[sprintf(_('Weight on %s. Show your work and units.'),$place),$key[$i]];
        }
        $notice=$conflict ? _('The printed unit for g is a force unit. Check the source and correct the acceleration unit in the prompt before assigning.') :
            _('Check the gravitational acceleration used for each location and review both point values.');
        return [$q['prompt'],$fields,$notice];
    }

    // Two different masses under one force. Require the givens, the
    // substitution and the final acceleration to agree for each object.
    if (preg_match('/^(?:determine|find|calculate) (?:the )?accelerations(?: that result)? when (?:a )?('.$n.')[- ]N net force '.
        'is applied to (?:a )?('.$n.')[- ]kg object and (?:then )?(?:to )?(?:a )?('.$n.')[- ]kg object[.?]?$/iD',$text,$p)) {
        if (count($key)!==4 || min((float)$p[1],(float)$p[2],(float)$p[3])<=0 || $p[2]==$p[3] ||
            !preg_match('/^Given: F = ('.$n.') N; m = ('.$n.') kg (?:or|and) ('.$n.') kg\.?$/D',$key[0],$g) ||
            $p[1]!=$g[1] || $p[2]!=$g[2] || $p[3]!=$g[3] ||
            !preg_match('/^Formula: a = F\/m\.?$/D',$key[1])) return null;
        $fields=[];
        foreach ([2,3] as $i) {
            if (!preg_match('/^For ('.$n.') kg: a = ('.$n.')\/('.$n.') (?:=|≈) ('.$n.') '.$accel.'\.?$/uD',$key[$i],$r) ||
                $p[$i]!=$r[1] || $p[1]!=$r[2] || $p[$i]!=$r[3] || !stemStudioForceMatches($r[4],$p[1]/$p[$i])) return null;
            $fields[]=[sprintf(_('Acceleration for the %s kg object. Include your work and units.'),$p[$i]),$key[$i]];
        }
        return [$q['prompt'],$fields];
    }

    // The figure provides magnitudes and directions. We can check internal
    // arithmetic but only a teacher can compare the vectors to the drawing.
    if (!is_array($q['diagram']??null) || (empty($q['diagram']['id']) && empty($q['diagram']['kind'])) ||
        !preg_match('/^For (?:each|the) force diagram,? (?:find|determine|calculate) (?:the )?(?:net|resultant|net or resultant) '.
            'force(?: \(ΣF\))?,? (?:the )?mass,? and (?:the )?acceleration(?: of the object)?\. '.
            '(?:Identify|Give|State) the direction(?: \(the second blank\))? of (?:the )?two vector quantities\. '.
            '(?:[a-z][.)] )?ΣF\s*= m\s*= a\s*=$/iuD',$text)) return null;
    $lines=preg_split('/\R/u',trim($q['prompt']));
    if (count($lines)<4) return null;
    $slots=stemStudioPlainProblem(implode(' ',array_splice($lines,-3)));
    if (!preg_match('/^ΣF\s*= m\s*= a\s*=$/uD',str_replace(['\\sum F','\\sumF'],'ΣF',$slots))) return null;
    $intro=preg_replace('/\s*\(the\s+second\s+blank\)/iu','',trim(implode("\n",$lines)),1,$separate);
    if (!preg_match('/^Using g = ('.$n.') '.$accel.':$/uD',array_shift($key),$gravity) || $gravity[1]<=0) return null;
    if (count($key)===4) {
        if (!preg_match('/^The vertical forces cancel: ('.$n.') [−-] ('.$n.') = 0 N\.?$/uD',array_shift($key),$cancel) ||
            $cancel[1]!=$cancel[2]) return null;
    }
    $direction='(left|right|downward|upward)';
    if (count($key)!==3 ||
        !preg_match('/^ΣF = (?:(('.$n.') [−-] ('.$n.')) = )?('.$n.') N '.$direction.'\.?$/uD',$key[0],$f) ||
        !preg_match('/^m = Fgrav\/g = ('.$n.')\/('.$n.') (?:≈|=) ('.$n.') kg\.?$/uD',$key[1],$m) ||
        !preg_match('/^a = ΣF\/m = ('.$n.')\/\(('.$n.')\/('.$n.')\) (?:≈|=) ('.$n.') '.$accel.' '.$direction.'\.?$/uD',$key[2],$a) ||
        $m[1]<=0 || $gravity[1]!=$m[2] || $m[1]!=$a[2] || $m[2]!=$a[3] ||
        $f[4]!=$a[1] || $f[5]!==$a[5] || ($f[1]!=='' && abs($f[2]-$f[3]-$f[4])>1e-8) ||
        (isset($cancel) && ($cancel[1]!=$m[1] || !in_array($f[5],['left','right'],true))) ||
        !stemStudioForceMatches($m[3],$m[1]/$m[2]) || !stemStudioForceMatches($a[4],$f[4]/($m[1]/$m[2]))) return null;
    // Keep the direction separate only when the worksheet asks for its own blank.
    if ($separate) {
        $forceWork=substr(rtrim($key[0],'.'),0,-strlen(' '.$f[5]));
        $accelWork=substr(rtrim($key[2],'.'),0,-strlen(' '.$a[5]));
        return [$intro,[
            [_('Net force magnitude (N). Show your work.'),$forceWork],
            [_('Net force direction'),$f[5]],
            [_('Mass (kg). Show your work.'),$key[1]],
            [_('Acceleration magnitude (m/s²). Show your work.'),$accelWork],
            [_('Acceleration direction'),$a[5]]
        ]];
    }
    return [$intro,[
        [_('Net force (N). Show your work and include the direction.'),$key[0]],
        [_('Mass (kg). Show your work.'),$key[1]],
        [_('Acceleration (m/s²). Show your work and include the direction.'),$key[2]]
    ]];
}

function stemStudioRecoverForces(array &$q): bool {
    if (!stemStudioForcesNeedsReview($q) || !empty($q['approved']) || ($q['parts']??[])!==[] ||
        !is_string($q['sourceWarning']??'') ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        mb_strlen($q['prompt'])>2000 || !is_string($q['referenceKey']??null) || mb_strlen($q['referenceKey'])>4000 ||
        array_intersect_key($q,array_flip(['variants','rubric','pin','table','tableCells','bestOf','qid','figure',
            'blankanswer','number','expression','equation','hintNotes','tolerance','units','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $split=stemStudioForceFields($q);
    if (!$split) return false;
    [$intro,$fields]=$split;
    $count=count($fields);
    $cents=$q['points']*100;
    $q['type']='multipart';
    $q['prompt']=$intro;
    $q['parts']=[];
    foreach ($fields as $i=>[$prompt,$key]) {
        $q['parts'][]=['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,
            'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
    }
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $notice=$split[2]??($count>2 ? _('Compare each vector with the diagram. Check the gravity assumption, rounding, directions and points for each written response.') :
        _('Check both masses, calculations and points for each written response.'));
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    stemStudioUpdateVerification($q);
    return true;
}
