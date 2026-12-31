<?php
// A copied experimental setup can already be local to a follow-up.
// Require the same numbered source, same directions and exact givens.
// Never transfer a calculation, solution, inferred value or prior answer.
function stemStudioLocalScienceContext(array $rows): array {
    if (!array_is_list($rows)) return $rows;
    foreach ($rows as $i=>$r) {
        if (!is_string($r['prompt']??null) || !is_string($r['directions']??null) ||
            !is_array($r['parts']??null) || count(array_filter($r['parts'],'is_string'))!==count($r['parts']) ||
            !preg_match('/^Question ([1-9]\d?):\h+([^\r\n]+)\R(.+)$/suD',$r['prompt'],$m)) continue;
        [, $n,$setup,$rest]=$m;
        $source=$rows[(int)$n-1]??null;
        if ((int)$n>$i || !is_string($source['label']??null) || rtrim(trim($source['label']),'.)')!==$n ||
            !is_string($source['prompt']??null) || ($source['directions']??null)!==$r['directions'] ||
            ($source['owner']??null)!==0 || ($r['owner']??null)!==0) continue;
        if (($r['kind']??null)==='schematic' && ($source['kind']??null)==='schematic' &&
            ($source['settings']??null)==='' && ($r['settings']??null)==='' &&
            stemStudioSourceRect($r['box']??null) && ($source['box']??null)===$r['box'] &&
            $source['prompt']===$setup && preg_match('/\bis titrated with\b/iu',$setup) &&
            !preg_match('/[?_=]|\b(?:answer|result|calculate|find|show)\b/iu',$setup) &&
            count($r['parts'])===2 && str_ends_with($r['parts'][0]??'','the titration in question '.$n.'?')) {
            $rows[$i]['prompt']=$setup."\n".$rest;
            $rows[$i]['parts'][0]=str_replace('the titration in question '.$n.'?','this titration?',$r['parts'][0]);
            continue;
        }
        // A chart caption may have been repeated under a follow-up.
        // Only drop the backward reference when the entire numerical
        // caption and the original picture are present on both cards.
        if (($r['kind']??null)==='schematic' && ($source['kind']??null)==='schematic' &&
            ($source['settings']??null)==='' && ($r['settings']??null)==='' &&
            stemStudioSourceRect($r['box']??null) && $source['box']===$r['box'] &&
            !$r['parts'] && preg_match('/^The completed bar chart shows \pL[^\r\n?_]+\.$/uD',$setup) &&
            preg_match('/^(.+)\RIn question '.$n.', (the [^\r\n]+)$/suD',$rest,$chart) &&
            preg_match('/^'.preg_quote($setup,'/').'\R(?:Bar chart: [^\r\n?_=]+\R)?'.
                preg_quote($chart[1],'/').'$/uD',$source['prompt']) &&
            !preg_match('/[?_]|\b(?:answer|result|calculate|question|find|show)\b/iu',$chart[1]) &&
            preg_match('/\d/',$chart[1]) && !preg_match('/\b(?:question|problem|part|answer)\b/iu',$chart[2])) {
            $rows[$i]['prompt']=$setup."\n".$chart[1]."\n".ucfirst($chart[2]);
            continue;
        }
        if (($r['kind']??null)!=='none' || ($r['box']??null)!==[] || $r['parts'] ||
            !preg_match('/^(Reaction:\h+[^\r\n]+)\R\s*(.+)$/suD',$rest,$match) ||
            !preg_match('/⇌|↔|<=>/u',$match[1]) || preg_match('/[?_]|(?:answer|result|calculate|find|show)\b/iu',$setup.$match[1]) ||
            !preg_match('/^'.preg_quote($setup,'/').'(?: Complete the ICE table\.)?\R'.preg_quote($match[1],'/').'(?:\R|$)/uD',$source['prompt'])) continue;
        $question=$match[2];
        $local=preg_replace('/\bthe (equilibrium mixture|reaction) in question '.$n.'\b/u','this $1',$question,1);
        if ($local!==$question && !preg_match('/\b(?:question|answer|part|problem)\s*#?\d/iu',$local))
            $rows[$i]['prompt']=$setup."\n".$match[1]."\n\n".$local;
    }
    return $rows;
}

// Preserve every given and request on cards that can be shuffled. All
// changes here run before the independent comparison with the page.

// In a decay interval calculation the starting and ending populations and
// the duration of a half-life completely specify the problem. A reference
// to a different question is still essential if any one is missing.
function stemStudioStandaloneDecay(array $row): array {
    if (($row['kind']??null)!=='none' || ($row['parts']??null)!==[] ||
        ($row['directions']??null)!=='' || !is_string($row['prompt']??null)) return $row;
    $time='(?:seconds?|minutes?|hours?|days?|years?)';
    $count='(?:[1-9]\d{0,2}(?:,\d{3})+|[1-9]\d*)';
    if (preg_match('/^If the half[-‐]life of the sample from (?:question|problem) [1-9]\d? '.
        '(is (?:[1-9]\d*(?:\.\d+)?|0\.\d+) '.$time.', how many '.$time.' did it take to decay from '.
        $count.' atoms to '.$count.' atoms\?)$/iuD',$row['prompt'],$m))
        $row['prompt']='If the half-life of the sample '.$m[1];
    return $row;
}

// An exact series of halvings can be checked without interpreting a
// reviewer's intermediate numbers. Verify the printed counts, the units,
// the proposed key and the independently reported final answer together.
function stemStudioHalfLifeAgreement(array $q,string $solution): ?bool {
    if (($q['type']??null)!=='number' || ($q['tolerance']??null)!=='0' ||
        !is_string($q['prompt']??null) || !empty($q['sourceWarning']) || !empty($q['approved']) ||
        !stemStudioAuditedField($q,0,'value') || !stemStudioPageConfirmed($q) ||
        array_intersect(array_keys($q),['parts','diagram','sourceRoundPlaces','units','exactUnit','variants','pin','figure','sigfigs']))
        return null;
    $count='([1-9]\d{0,2}(?:,\d{3}){1,3}|[1-9]\d{0,11})';
    if (preg_match('/^If you had a sample of '.$count.' atoms, and you started with a sample of '.$count.
        ' atoms, how many half[-‐]lives have elapsed\?$/iuD',$q['prompt'],$m)) {
        [, $end,$start]=$m;
        $unit='half[-‐]li(?:fe|ves)';
        $minutes=null;
    } elseif (preg_match('/^If the half[-‐]life of the sample is ([1-9]\d{0,4}) minutes?, how many hours? '.
        'did it take to decay from '.$count.' atoms to '.$count.' atoms\?$/iuD',$q['prompt'],$m)) {
        [, $minutes,$start,$end]=$m;
        $unit='h|hr|hours?';
    } else return null;
    if (PHP_INT_SIZE<8) return null;
    $start=(int)str_replace(',','',$start);
    $end=(int)str_replace(',','',$end);
    $steps=0;
    while ($start>$end && $start%2===0) {
        $start=intdiv($start,2);
        ++$steps;
    }
    if ($start!==$end || !$steps || ($minutes!==null && $steps*$minutes%60!==0)) return null;
    $expected=(string)($minutes===null?$steps:intdiv($steps*$minutes,60));
    $declarations=stemStudioDeclaredResult($solution);
    return $declarations && ($q['number']??null)===$expected &&
        preg_match('/^'.$expected.'(?:\h+(?:'.$unit.'))?\.?$/iuD',trim(end($declarations)))===1;
}

// Keep "other" meaningful for the student and for the key writer, even
// if the earlier question will be shuffled away. Supply only the example
// already printed in the preceding prompt. Never carry an answer across.
function stemStudioDecayContext(array $rows): array {
    $rows=array_map('stemStudioStandaloneDecay',$rows);
    foreach ($rows as $i=>$row) {
        if (!$i || ($row['kind']??null)!=='none' || ($row['parts']??null)!==[] ||
            ($row['directions']??null)!=='' || !is_string($row['prompt']??null) ||
            !preg_match('/^In what other ways (might it be useful to know a sample[’\x27]s half[-‐]life\?)$/iuD',$row['prompt'],$m)) continue;
        $earlier=$rows[$i-1];
        if (($earlier['kind']??null)!=='none' || ($earlier['parts']??null)!==[] ||
            ($earlier['directions']??null)!=='' || !is_string($earlier['prompt']??null) ||
            !preg_match('/^Can you determine the age of (?:something(?: \(like a fossil\))?|a fossil|an object) '.
                'by examining its half[-‐]life\? Explain\.?$/iuD',$earlier['prompt'])) continue;
        $rows[$i]['prompt']='Besides determining age, in what other ways '.$m[1];
    }
    return $rows;
}

// A word bank may print a single description beside several numbered
// lines. When a reader copies that whole stem onto each line, keep the
// original points and state each line's role, even after shuffling.
// Never assign a term to a specific position from the answer key.
function stemStudioListPositions(array &$draft): array {
    $rows=$draft['questions']??null;
    if (!is_array($rows) || !array_is_list($rows) || count($rows)>80) return [];
    $sizes=['two'=>2,'three'=>3,'four'=>4,'five'=>5];
    $groups=$lists=[];
    foreach ($rows as $i=>$q) {
        if (!is_string($q['prompt']??null) || strlen($q['prompt'])>2400 ||
            !is_int($q['sourcePage']??null)) continue;
        $groups[$q['sourcePage']][$q['prompt']][]=$i;
    }
    foreach ($groups as $stems) foreach ($stems as $prompt=>$indices) {
        if (count($indices)<2 || !preg_match('/^(.{12,1900})\n\n\[blank\] The (two|three|four|five) '.
            '(?:main )?(?:types|kinds|forms|parts|classes) of [\pL -]{2,90}[.:]?$/suD',$prompt,$m) ||
            ($n=$sizes[$m[2]])!==count($indices) || end($indices)-$indices[0]+1!==$n ||
            preg_match('/[_?\[\]|]|\b(?:order|alphabetical|first|last|rank|sequence)\b/i',$m[1])) continue;
        $bank=explode("\n",$m[1]);
        if (count($bank)<2 || count($bank)>12 ||
            count(preg_grep('/\S\h{2,}\S/u',$bank))!==count($bank)) continue;
        foreach ($indices as $j=>$i) {
            $q=$rows[$i];
            if (empty($q['worksheetImport']) || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
                !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['referenceKey']) ||
                array_intersect(['diagram','parts','sourceCheck','responseLayout','qid','answerCheck','answerSeal'],array_keys($q)) ||
                !is_string($q['title']??null) || !preg_match('/^Page '.$q['sourcePage'].' · ([1-9]\d?)$/uD',$q['title'],$label) ||
                ($j && (int)$label[1]!==$previous+1)) continue 2;
            $previous=(int)$label[1];
        }
        $list=[];
        foreach ($indices as $j=>$i) $list[$i]=$draft['questions'][$i]['prompt']=$prompt."\n".
            sprintf(_('Response %1$d of %2$d. Give one term here. Use a different term for each response in this list.'),$j+1,$n);
        $lists[]=[$list,preg_split('/\h{2,}|\n/u',$m[1])];
    }
    return $lists;
}

// The order of a proposed list is not an answer requirement. Show
// teachers the complete set to check for repeats. Use only distinct,
// verbatim bank entries on the same unedited written prompts, before
// sending each proposed guide through its normal independent checks.
function stemStudioListGuides(array &$draft,array $lists): void {
    foreach ($lists as [$list,$bank]) {
        $terms=[];
        foreach ($list as $i=>$prompt) {
            $q=$draft['questions'][$i]??null;
            $term=$q['referenceKey']??null;
            if (($q['type']??null)!=='essay' || ($q['prompt']??null)!==$prompt || empty($q['worksheetImport']) ||
                !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
                array_intersect(['parts','sourceCheck','qid','answerCheck','answerSeal'],array_keys($q)) ||
                !is_string($term) || !in_array($term,$bank,true) || !preg_match('/^[\pL\pN -]{1,60}$/uD',$term) ||
                !preg_match('/\pL/u',$term) || in_array(mb_strtolower($term),array_map('mb_strtolower',$terms),true)) continue 2;
            $terms[]=$term;
        }
        $guide=sprintf(_('Accept one entry from this list in any order, with each used once. The entries are %s.'),
            implode(', ',$terms));
        foreach ($list as $i=>$_) $draft['questions'][$i]['referenceKey']=$guide;
    }
}

// A cumulative ledger can carry the events from every preceding entry
// verbatim. Remove the cross-references only when the whole chain is
// present, in order, with identical directions and no answers or figures.
// Work from the student transcription, before keys or checks exist.
function stemStudioLedgerEntries(array $rows): array {
    $directions=$rows[0]['directions']??null;
    if (count($rows)<2 || count($rows)>10 || !array_is_list($rows) || !is_string($directions) ||
        !preg_match('/\brunning balance\b/i',$directions) || !preg_match('/\baccounts?\b/i',$directions) ||
        preg_match('/_{2,}|\[blank\]|\b(?:answer|solution|question|exercise)\b/iu',$directions)) return $rows;
    $events=$updated=[];
    foreach ($rows as $i=>$r) {
        if (($r['label']??null)!==(string)($i+1) || ($r['directions']??null)!==$directions ||
            ($r['kind']??null)!=='none' || ($r['box']??null)!==[] || ($r['owner']??null)!==0 ||
            ($r['settings']??null)!=='' || !is_string($r['prompt']??null) || !is_array($r['parts']??null) ||
            count($r['parts'])!==count(array_filter($r['parts'],'is_string')) ||
            !is_array($r['responses']??null) || count($r['responses'])!==max(1,count($r['parts']))) return $rows;
        foreach ($r['responses'] as $field)
            if (($field['kind']??null)!=='written' || ($field['box']??null)!==[]) return $rows;
        $text=$r['prompt'];
        foreach ($events as $j=>$event) {
            $prefix='From question '.($j+1).': '.$event."\n";
            if (!str_starts_with($text,$prefix)) return $rows;
            $text=substr($text,strlen($prefix));
        }
        $text=ltrim($text,"\n");
        $facts=preg_replace('/ Update and check the ledger after each event\.$/D','',$text);
        if (!preg_match('/^On [A-Za-z]{3,9} [1-9]\d?\b[^\r\n?|_]{1,399}\.$/D',$facts) ||
            !preg_match('/\$[0-9]/',$facts) || in_array($facts,$events,true) ||
            preg_match('/\b(?:answer|solution|question|problem|exercise|previous|calculate|find|show|post|explain)\b/i',$facts) ||
            str_contains($facts,'[blank]')) return $rows;
        if ($events) $r['prompt']="Earlier events\n".implode("\n",$events)."\n\nCurrent events\n".$text;
        $events[]=$facts;
        $updated[]=$r;
    }
    return $updated;
}

// A follow-up may repeat both the scenario and the exact comparison
// requested in a blank table. It needs no result from another card if
// every row, month and condition is already given. Keep the stated task,
// never fill in the table or obtain an amount from a proposed solution.
function stemStudioMonthlyComparison(array $rows): array {
    foreach ($rows as $i=>$r) {
        if (($r['kind']??null)!=='none' || ($r['box']??null)!==[] || ($r['owner']??null)!==0 ||
            !is_string($r['prompt']??null) || !is_array($r['parts']??null) ||
            count($r['parts'])!==count(array_filter($r['parts'],'is_string')) ||
            !preg_match('~^([^\n|?_]{30,600})\nThe results above are from question ([1-9]\d?): '.
                '(net income for ([A-Z][a-z]+) and ([A-Z][a-z]+), with a two-month total, on the ([A-Z][a-z]+) basis '.
                'and the ([A-Z][a-z]+) basis\. Show losses with a minus sign\.)\n(Suppose [^\n]+)$~D',$r['prompt'],$m) ||
            $m[4]===$m[5] || $m[6]===$m[7] || !str_contains($m[1],$m[4]) || !str_contains($m[1],$m[5]) ||
            !str_contains($m[8],'Which monthly results above would change?')) continue;
        $prior=[];
        foreach ($rows as $j=>$source) if (($source['label']??null)===$m[2]) $prior[]=$j;
        if (count($prior)!==1 || $prior[0]>=$i) continue;
        $source=$rows[$prior[0]];
        if (($source['kind']??null)!=='table' || ($source['parts']??null)!==[] || ($source['responses']??null)!==[] ||
            !is_string($r['directions']??null) || ($source['directions']??null)!==$r['directions'] ||
            ($source['prompt']??null)!==$m[1]."\nCalculate net income for each cell. Show losses with a minus sign. ".
                "Add a two-month total beside each row.\nBasis | $m[4] | $m[5] | Total\n".
                "$m[6] | ___ | ___ | ___\n$m[7] | ___ | ___ | ___") continue;
        $rows[$i]['prompt']=$m[1]."\nThe monthly results above refer to net income for $m[4] and $m[5] ".
            "on the $m[6] basis and the $m[7] basis.\n".$m[8];
    }
    return $rows;
}

// Only use a copied setup when the earlier card on this very page supplies
// exactly the same quantities, schematic and directions. Do not attempt to
// infer a value, carry over an answer, or rewrite other dependencies.
function stemStudioCopiedGivens(array $rows): array {
    $mass='m[₁₂12]\h*=\h*(?:[1-9]\d*(?:\.\d+)?|0\.\d+)\h*(?:kg|g)';
    foreach ($rows as $i=>$r) {
        if (($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 ||
            ($r['settings']??null)!=='' || !stemStudioSourceRect($r['box']??null) ||
            !is_string($r['prompt']??null) || !is_string($r['directions']??null) ||
            !is_array($r['parts']??null) || count(array_filter($r['parts'],'is_string'))!==count($r['parts']) ||
            !preg_match('/^([^\r\n]+)\RProblem ([1-9]\d?) givens: ([A-Za-z][A-Za-z -]{1,48}) with ('.
                $mass.' and '.$mass.')\.$/uD',$r['prompt'],$m)) continue;
        [, $question,$number,$setup,$quantities]=$m;
        $j=(int)$number-1;
        $source=$rows[$j]??null;
        if ($j>=$i || !is_string($source['label']??null) || rtrim(trim($source['label']),'.)')!==$number ||
            !is_string($source['prompt']??null) ||
            !preg_match('/^'.preg_quote($setup.': '.$quantities,'/').'\. Find (?:the acceleration and the string tension|a and T)\.$/uD',
                $source['prompt'])) continue;
        foreach (['directions','kind','settings','box','owner'] as $key)
            if (($source[$key]??null)!==$r[$key]) continue 2;
        $compare=str_contains($question,'than in problem '.$number.'?');
        $phrase=$compare?'than in problem '.$number.'?':'The masses in problem '.$number.' ';
        if (!str_contains($question,$phrase)) continue;
        $replace=$compare?'than in the comparison setup?':'The masses in the setup ';
        $context=($compare?'Comparison setup':'Setup').': '.$setup.' with '.$quantities.'.';
        $rows[$i]['prompt']=$context."\n".str_replace($phrase,$replace,$question);
        $rows[$i]['parts']=str_replace($phrase,$replace,$r['parts']);
    }
    return $rows;
}
