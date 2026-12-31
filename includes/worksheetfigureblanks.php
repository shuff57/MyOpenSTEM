<?php
// A reader can transcribe a full figure caption and also make a
// separate part for each of its blanks. Only remove the repeated
// lines when their labels, units and parts match in printed order.
// This runs before the independent page audit, never on edited cards.
function stemStudioFigureBlanks(array $row): array {
    $text=$row['prompt']??null;
    $parts=$row['parts']??null;
    $fields=$row['responses']??null;
    if (($row['kind']??null)!=='schematic' || ($row['owner']??null)!==0 ||
        ($row['settings']??null)!=='' || !stemStudioSourceRect($row['box']??null) ||
        !is_string($text) || mb_strlen($text)>3000 || !str_contains($text,'___') ||
        !is_string($row['directions']??null) || !is_array($parts) || !array_is_list($parts) ||
        !is_array($fields) || !array_is_list($fields) || count($fields)!==count($parts) ||
        count(array_filter($parts,'is_string'))!==count($parts)) return $row;
    foreach ($fields as $field) if (!is_array($field) || array_diff(array_keys($field),['kind','box'])) return $row;
    // Equilibrium graph. The expression and numerical value of K have
    // the same printed label but are two different responses.
    if (str_contains($text,'⇌') && preg_match('/^K expression: K = ___\R([^\r\n]+)\RK = ___$/mu',$text,$m)) {
        $slots=explode(' M ',trim($m[1]));
        $n=count($slots);
        if ($n<2 || $n>6 || count(array_unique($slots))!==$n || count($parts)!==$n+2 ||
            !preg_match('/\b(?:write|give) the K expression\b[^_\r\n]* K = ___$/iuD',$parts[0]) ||
            !preg_match('/\b(?:calculate|estimate|find) K\b[^_\r\n]* K = ___$/iuD',$parts[$n+1])) return $row;
        $names=[];
        foreach ($slots as $i=>$slot) {
            $suffix=$i+1===$n ? $slot : $slot.' M';
            if (!preg_match('/^\[([A-Z][a-zA-Z0-9₀-₉]{0,18})\]eq = ___ M$/uD',$suffix,$name) ||
                isset($names[$name[1]]) || !str_ends_with($parts[$i+1],$suffix) ||
                !preg_match('/\bequilibrium concentration of '.preg_quote($name[1],'/').'\h/u',$parts[$i+1])) return $row;
            $names[$name[1]]=true;
        }
        foreach ($fields as $i=>$field) if (($field['box']??null)!==[] || ($field['kind']??null)!=='value' ||
            preg_match_all(STEM_STUDIO_BLANK,$parts[$i])!==1) return $row;
        $new=trim(str_replace($m[0],'',$text,$count));
        if ($count!==1 || preg_match(STEM_STUDIO_BLANK,$new)) return $row;
        $row['prompt']=$new;
        // Concentrations read from the curves are estimates. Ask for a
        // written guide, so the teacher can credit any careful reading.
        for ($i=1;$i<=$n;$i++) if (preg_match('/\b(?:read|estimate)\b/iu',$parts[$i])) $row['responses'][$i]['kind']='written';
        return $row;
    }
    // Two carts, before and after. Preserve the six printed positions
    // and put the common work requirement with the written response.
    if (count($parts)!==7 || !preg_match('/\bShow your work and include units\.$/uD',$row['directions']) ||
        !preg_match('/\bcarts?\b/iu',$text) || !preg_match('/\RMomentum before ___ kg m\/s\RMomentum after ___ kg m\/s'.
            '\RVelocities after A ___ m\/s, B ___ m\/s\RKinetic energy ___ J before, ___ J after(?=\R|$)/u',$text,$m) ||
        ($fields[6]['kind']??null)!=='written' || ($fields[6]['box']??null)!==[] || !trim($parts[6])) return $row;
    $terms=['momentum before','momentum after','velocity of cart A after','velocity of cart B after',
        'kinetic energy before','kinetic energy after'];
    foreach ($terms as $i=>$term) {
        $unit=['kg m/s','m/s','J'][intdiv($i,2)];
        if (($fields[$i]['kind']??null)!=='value' || !stemStudioSourceRect($fields[$i]['box']??null) ||
            stripos($parts[$i],$term)===false || !str_ends_with($parts[$i],'___ '.$unit) ||
            preg_match_all(STEM_STUDIO_BLANK,$parts[$i])!==1) return $row;
    }
    [$before,$after]=explode($m[0],$text,2);
    if (!trim($before) || preg_match(STEM_STUDIO_BLANK,$before.$after)) return $row;
    if (trim($after)!=='') {
        if (!preg_match('/^\(a\) [^\r\n]+\R\(b\) [^\r\n]+\R\(c\) [^\r\n]+$/uD',trim($after)) ||
            !str_ends_with(trim($after),$parts[6]) || !str_starts_with($parts[6],'(c) ') ||
            !str_starts_with($parts[0],'(a) ') || !str_starts_with($parts[2],'(b) ') ||
            !str_starts_with($parts[3],'(b) ')) return $row;
        $before.="\n".rtrim(substr(trim($after),0,-strlen($parts[6])));
        $row['parts'][6]=$parts[6]."\nShow your work and include units for this question.";
    } elseif (!preg_match('/^Show your work and check that kinetic energy is conserved\.$/iuD',$parts[6])) return $row;
    else $row['parts'][6]='Check that kinetic energy is conserved. Show your work and include units.';
    $row['prompt']=$before;
    $row['directions']=rtrim(substr($row['directions'],0,-strlen('Show your work and include units.')));
    return $row;
}

// A completed ICE table and the calculation below it are different
// student controls. Only separate them when the second task already
// supplies every concentration needed to stand alone, and every printed
// species, amount, answer line and table address can be accounted for.
function stemStudioEquilibriumCards(array $row): ?array {
    if (($row['kind']??null)!=='table' || ($row['parts']??null)!==[] || ($row['responses']??null)!==[] ||
        ($row['owner']??null)!==0 || ($row['settings']??null)!=='' || !stemStudioSourceRect($row['box']??null) ||
        !empty($row['_hold']) || !is_string($row['prompt']??null) || !str_contains($row['prompt'],'ICE table') ||
        !is_string($row['directions']??null) || preg_match(STEM_STUDIO_BLANK,$row['directions']) ||
        ($row['credit']['total']??null)!=='' || ($row['credit']['parts']??null)!==[]) return null;
    $lines=preg_split('/\R/u',$row['prompt']);
    if (count($lines)!==16 || !preg_match('/^([^?\r\n_]+)\. Complete the ICE table\.$/uD',$lines[0],$setup) ||
        !str_starts_with($lines[1],'Reaction: ') || !str_contains($lines[1],'⇌') ||
        !str_starts_with($lines[9],'Let x be the change in ') ||
        preg_match(STEM_STUDIO_BLANK,$lines[1].$lines[9]) ||
        $lines[10]!=='K expression: K = ___' || $lines[11]!=='x = ___' || $lines[13]!=='K = ___' ||
        $lines[14]!=='(a) Fill in the Change and Equilibrium rows.' ||
        $lines[15]!=='(b) Calculate K for this reaction.') return null;
    $table=array_map(static fn($line)=>explode(' | ',$line),array_slice($lines,2,5));
    if (array_column($table,0)!==['','Initial (M)','Change (M)','Equilibrium (M)','Equilibrium value (M)']) return null;
    $width=count($table[0]);
    if ($width<3 || $width>6 || array_filter($table,static fn($r)=>count($r)!==$width)) return null;
    $given=$known=$labels=[];
    for ($j=1;$j<$width;$j++) {
        if (!preg_match('/^([A-Z][A-Za-z0-9₀-₉]{0,16})\((?:g|aq)\)$/uD',$table[0][$j],$species) ||
            !str_contains($lines[1],$table[0][$j]) || !preg_match('/^\d{1,4}(?:\.\d{1,6})?$/D',$table[1][$j]) ||
            $table[2][$j]!=='___' || $table[3][$j]!=='___') return null;
        $name='['.$species[1].']';
        $labels[]=$name.'eq = ___ M';
        $given[]=$name.' = '.$table[1][$j].' M';
        if ($table[4][$j]!=='___') {
            if (!preg_match('/^\d{1,4}(?:\.\d{1,6})?$/D',$table[4][$j])) return null;
            $known[]=$name.' = '.$table[4][$j].' M';
        }
    }
    if (count(array_unique($labels))!==count($labels) || count($known)!==1 ||
        $lines[7]!=='Starting concentrations: '.implode(', ',$given).'.' ||
        $lines[8]!=='At equilibrium '.$known[0].'.' || $lines[12]!==implode(' ',$labels)) return null;
    $a=$b=$row;
    $number=rtrim(trim($row['label']),'.)');
    $a['label']=$number.'(a)';
    $a['prompt']=implode("\n",[...array_slice($lines,0,10),$lines[14]]);
    $grid=stemStudioSourceResponseTable($a['prompt']);
    if (!$grid || count($grid['blanks'])!==3*count($labels)-1) return null;
    $b['label']=$number.'(b)';
    $b['kind']='none';
    $b['box']=[];
    $b['prompt']=implode("\n",[$setup[1].'.',$lines[1],...array_slice($lines,7,3)]);
    $b['parts']=[$lines[10],$lines[11],...$labels,$lines[15].' '.$lines[13]];
    $b['responses']=array_fill(0,count($b['parts']),['kind'=>'value','box'=>[]]);
    $b['responses'][0]['kind']='written';
    return [$a,$b];
}

function stemStudioSeparateCalculations(array $rows): ?array {
    $out=[];
    foreach ($rows as $i=>$r) {
        if (!is_array($r) || ($r['index']??null)!==$i || !is_string($r['label']??null) ||
            !preg_match('/^'.($i+1).'[.)]?$/D',trim($r['label']))) return null;
        foreach (stemStudioEquilibriumCards($r)??[$r] as $card) {
            $card['index']=count($out);
            $out[]=$card;
        }
    }
    return count($out)>count($rows) && count($out)<=32?$out:null;
}
