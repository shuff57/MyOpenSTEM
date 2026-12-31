<?php
// Student worksheets can have blanks before every formula. Keep the printed
// species and phases intact and solve for coefficients only. Reject ionic
// charges, nested groups, unknown elements and ambiguous reaction systems.
function stemStudioReactionMatrix(string $prompt): ?array {
    if (strlen($prompt)>800) return null;
    $labels=[];
    // Some balancing exercises also require a tally on each side.
    if (preg_match('/^Balance each equation(?: below)? by writing the correct coefficients[.] Ensure the number of atoms on both sides matches[.] (.+?) • Atom Count Before: (.+?) • Atom Count After: (.+)$/uD',$prompt,$parts)) {
        if ($parts[2]!==$parts[3] || !preg_match('/^• [A-Z][a-z]?: _{2,}(?:(?: • |, )[A-Z][a-z]?: _{2,})*$/uD',$parts[2])) return null;
        preg_match_all('/[A-Z][a-z]?:/',$parts[2],$fields);
        $labels=array_map(static fn($v)=>rtrim($v,':'),$fields[0]);
        $equation=$parts[1];
        if (str_starts_with($equation,'$') && str_ends_with($equation,'$')) $equation=substr($equation,1,-1);
        $prompt='Balance equation: '.$equation;
    }
    if (!preg_match('/^Balance (?:the (?:following )?)?(?:chemical )?equations?: (.+) -> (.+)$/D',$prompt,$m)) return null;
    $species=$matrix=[];
    $elements=' H He Li Be B C N O F Ne Na Mg Al Si P S Cl Ar K Ca Cr Mn Fe Co Ni Cu Zn Br Ag Sb I Ba Hg Pb ';
    foreach ([$m[1],$m[2]] as $side=>$terms) {
        $sign=$side?-1:1;
        if ($side) $split=count($species);
        foreach (explode('+',$terms) as $term) {
            if (!preg_match('/^_{2,}\s*([A-Z][A-Za-z0-9()]{0,60}?)\s*(\((?:s|aq|l|g)\))?$/D',trim($term),$parts)) return null;
            $i=count($species);
            $name=$parts[1].($parts[2]??'');
            if ($i>=8 || in_array($name,$species,true)) return null;
            $species[]=$name;
            $rest=$parts[1];
            while ($rest!=='') {
                if (!preg_match('/^(?:([A-Z][a-z]?)|\(((?:[A-Z][a-z]?(?:[1-9]\d?)?)+)\))([1-9]\d?)?/',$rest,$token)) return null;
                $rest=substr($rest,strlen($token[0]));
                $factor=$sign*(int)($token[3]??1);
                preg_match_all('/([A-Z][a-z]?)([1-9]\d?)?/',$token[1]?:$token[2],$atoms,PREG_SET_ORDER);
                foreach ($atoms as $atom) {
                    if (!str_contains($elements,' '.$atom[1].' ')) return null;
                    $matrix[$atom[1]][$i]=($matrix[$atom[1]][$i]??0)+$factor*(int)($atom[2]??1);
                }
            }
        }
    }
    if ($labels && $labels!==array_keys($matrix)) return null;
    return $labels?[$species,$split,array_values($matrix),$labels]:[$species,$split,array_values($matrix)];
}

// Return the primitive positive integer ratio in the printed species order.
// Both the written reference and the individual score fields use this same
// list. Neither needs to extract numbers from a formatted equation.
function stemStudioReactionCoefficients(array $parsed): ?array {
    [$species,,$matrix]=$parsed;
    $n=count($species);
    $rows=$matrix;
    foreach ($rows as $i=>$row) $rows[$i]=$row+array_fill(0,$n,0);
    // Integer row reduction, with the final species as the one free
    // variable. Bound intermediates before multiplying two entries.
    $denominator=1;
    for ($k=0;$k<$n-1;$k++) {
        $pivot=$k;
        while (isset($rows[$pivot]) && !$rows[$pivot][$k]) $pivot++;
        if (!isset($rows[$pivot])) return null;
        [$rows[$pivot],$rows[$k]]=[$rows[$k],$rows[$pivot]];
        foreach ($rows as $i=>$row) {
            if ($i===$k || !$row[$k]) continue;
            $g=0;
            for ($j=0;$j<$n;$j++) {
                $value=$row[$j]*$rows[$k][$k]-$row[$k]*$rows[$k][$j];
                if (!is_int($value)) return null;
                $rows[$i][$j]=$value;
                $g=stemStudioGcd($g,$value);
            }
            if ($g) foreach ($rows[$i] as $j=>$v) {
                if (abs($v)>1000000000*$g) return null;
                $rows[$i][$j]=intdiv($v,$g);
            }
        }
    }
    for ($i=0;$i<$n-1;$i++) {
        $a=abs($rows[$i][$i]);
        $b=abs($rows[$i][$n-1]);
        if (!$a || !$b) return null;
        $d=intdiv($a,stemStudioGcd($a,$b));
        $denominator*=intdiv($d,stemStudioGcd($d,$denominator));
        if ($denominator>999) return null;
    }
    $coefficients=[];
    foreach ($species as $i=>$name) {
        $c=$i===$n-1?$denominator:intdiv(-$denominator*$rows[$i][$n-1],$rows[$i][$i]);
        if ($c<1 || $c>999) return null;
        $coefficients[]=$c;
    }
    // Independently tally every element on the two sides, including any
    // non-pivot rows, before issuing the reference.
    foreach ($matrix as $atoms) {
        $sum=0;
        foreach ($atoms as $i=>$qty) $sum+=$qty*$coefficients[$i];
        if ($sum!==0) return null;
    }
    return $coefficients;
}

function stemStudioReactionEquation(array $parsed,array $coefficients,bool $explicitOnes): string {
    [$species,$split]=$parsed;
    foreach ($species as $i=>$name) {
        $c=$coefficients[$i];
        $species[$i]=($c===1 && !$explicitOnes?'':$c).$name;
    }
    return implode(' + ',array_slice($species,0,$split)).' -> '.implode(' + ',array_slice($species,$split));
}

function stemStudioReactionKey(array $parsed,bool $explicitOnes=false): ?string {
    $coefficients=stemStudioReactionCoefficients($parsed);
    if (!$coefficients) return null;
    $key=stemStudioReactionEquation($parsed,$coefficients,$explicitOnes);
    if (!isset($parsed[3])) return $key;
    $counts=[];
    foreach ($parsed[2] as $row=>$atoms) {
        $total=0;
        foreach ($atoms as $i=>$qty) if ($i<$parsed[1]) $total+=$qty*$coefficients[$i];
        $counts[]=$parsed[3][$row].' = '.$total;
    }
    if (!$counts) return $key;
    $tally=implode(', ',$counts);
    return "$key\nBefore: $tally\nAfter: $tally";
}
