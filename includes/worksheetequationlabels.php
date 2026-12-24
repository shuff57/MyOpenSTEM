<?php
// A single answer check cannot certify placement of labels in a drawing.
function stemStudioEquationLabelsNeedsReview(array $q): bool {
    return ($q['worksheetImport']??false)===true && in_array($q['type']??'',['essay','multipart'],true) &&
        is_string($q['prompt']??null) && preg_match('/\blabel the diagram and fill in the blanks below\./i',$q['prompt']) &&
        preg_match('/\*\*[^\r\n*]+ Equation\*\*\R\h*_{2,}\h+_{2,}\h*\R/iu',$q['prompt']);
}

// Read only explicit, isolated horizontal answer lines. Box outlines share
// their endpoints with other strokes. The closed arrowhead identifies the
// shaft and separates the two columns and the two rows within each column.
function stemStudioEquationDrawing(string $raw,string $heading,array $rows,string $bridge): bool {
    $d=json_decode($raw,true,16);
    if (!is_array($d) || array_diff(array_keys($d),['nodes','segments','paths','labels'])) return false;
    foreach (['nodes','segments','paths','labels'] as $field) {
        if (!is_array($d[$field]??null) || !$d[$field] || count($d[$field])>256) return false;
    }
    $point=static fn($p)=>is_array($p) && array_is_list($p) && count($p)===2 && is_int($p[0]) && is_int($p[1]);
    $nodes=$d['nodes'];
    foreach ($nodes as $p) if (!$point($p)) return false;
    $used=[];
    $arrow=null;
    foreach ($d['paths'] as $path) {
        $ids=$path['nodes']??null;
        if (!is_array($ids) || !array_is_list($ids) || count($ids)>4) return false;
        foreach ($ids as $id) {
            if (!is_string($id) || !isset($nodes[$id])) return false;
            $used[]=$id;
        }
        if (($path['kind']??null)==='quadratic' && count($ids)===3) continue;
        if ($arrow || ($path['kind']??null)!=='polyline' || count($ids)!==4 || $ids[0]!==$ids[3]) return false;
        [$a,$tip,$b]=array_map(static fn($id)=>$nodes[$id],$ids);
        if ($a[0]!==$b[0] || $tip[0]<=$a[0] || !($a[1]<$tip[1] && $tip[1]<$b[1])) return false;
        $arrow=[$a[0],$tip[1]];
    }
    if (!$arrow) return false;
    foreach ($d['segments'] as $segment) {
        if (!is_array($segment) || array_diff(array_keys($segment),['from','to'])) return false;
        foreach (['from','to'] as $end) {
            $id=$segment[$end]??null;
            if (!is_string($id) || !isset($nodes[$id])) return false;
            $used[]=$id;
        }
    }
    $counts=array_count_values($used);
    $strokes=[];
    $shaft=null;
    foreach ($d['segments'] as ['from'=>$from,'to'=>$to]) {
        if ($counts[$from]>1 && $counts[$to]>1) continue;
        [$x,$y]=$nodes[$from];
        [$end,$bottom]=$nodes[$to];
        if ($counts[$from]!==1 || $counts[$to]!==1 || $x>=$end || $y!==$bottom) return false;
        if ($nodes[$to]===$arrow) {
            if ($shaft!==null) return false;
            $shaft=$x;
        } else $strokes[]=[$x,$end,$y];
    }
    if ($shaft===null || count($strokes)!==8) return false;
    usort($strokes,static fn($a,$b)=>$a[2]<=>$b[2]);
    [$one,$two]=$strokes;
    if ($one[2]!==$two[2] || $one[2]>=$strokes[2][2]) return false;
    if ($one[0]>$two[0]) [$one,$two]=[$two,$one];
    if ($one[1]>=$shaft || $two[0]<=$arrow[0]) return false;
    $lines=[[],[],[],[]];
    foreach (array_slice($strokes,2) as [$x,$end,$y]) {
        if (($x<=$arrow[0] && $end>=$shaft) || $y===$arrow[1]) return false;
        $row=($x>$arrow[0]?2:0)+($y>$arrow[1]?1:0);
        $lines[$row][]=[$x,$end,$y,'___'];
    }
    $seen=$sawBridge=false;
    foreach ($d['labels'] as $label) {
        if (!$point($label['at']??null) || !is_string($label['text']??null)) return false;
        [$x,$y]=$label['at'];
        $text=trim($label['text']);
        if ($y<$one[2] && !$seen && $text===$heading) { $seen=true; continue; }
        if ($y<=$one[2] || $y===$arrow[1] || $text==='' || str_contains($text,'_')) return false;
        if ($x>=$shaft && $x<=$arrow[0]) {
            if ($sawBridge || $bridge!==$text || $y>=$arrow[1]) return false;
            $sawBridge=true;
            continue;
        }
        $row=($x>$arrow[0]?2:0)+($y>$arrow[1]?1:0);
        $lines[$row][]=[$x,$x,$y,$text];
    }
    if (!$seen || $sawBridge!==($bridge!=='')) return false;
    foreach ($lines as $i=>$line) {
        if (!$line) return false;
        usort($line,static fn($a,$b)=>$a[0]<=>$b[0]);
        foreach ($line as $j=>[$x,$end,$y]) {
            if (($j && $x<=$line[$j-1][1]) || abs($y-$line[0][2])>5) return false;
        }
        if (implode(' ',array_column($line,3))!==$rows[$i]) return false;
    }
    return true;
}

// Keep the complete printed rows in the parent. References are only copied
// from the key. A formula coefficient is separate only if its blank is drawn.
function stemStudioEquationParts(array $q): ?array {
    $text=trim(str_replace(["\r\n","\r"],"\n",$q['prompt']));
    if (!preg_match('/(?:^|\n)(?:Please )?label the diagram and fill in the blanks below\.\n\*\*([^*\n]+ Equation)\*\*\n___\h+___\n(.+)$/isuD',$text,$m) ||
        substr_count($text,'___')!==8 || preg_match_all(STEM_STUDIO_BLANK,$text)!==8) return null;
    $rows=explode("\n",$m[2]);
    if (count($rows)!==5 && count($rows)!==6) return null;
    $bridge=count($rows)===6?array_splice($rows,2,1)[0]:'';
    if (array_splice($rows,2,1)!==['→'] || ($bridge!=='' && !preg_match('/^\p{L}+(?: \p{L}+)*$/uD',$bridge))) return null;
    $drawing=$q['diagram']['params']['diagram']??null;
    if (!is_string($drawing) || strlen($drawing)>100000 ||
        !stemStudioEquationDrawing($drawing,$m[1],$rows,$bridge)) return null;
    $key=preg_split('/(?:\R\h*)+/u',trim($q['referenceKey']));
    if (!in_array(count($key),[3,4],true) ||
        !preg_match('/^Labels: (\p{L}+(?: \p{L}+)*) \(left\); (\p{L}+(?: \p{L}+)*) \(right\)\.$/uD',$key[0],$labels)) return null;
    $words=explode(' → ',$key[1]);
    $formula=explode(' → ',$key[2]);
    if (count($words)!==2 || count($formula)!==2) return null;
    if ($bridge!=='' && str_ends_with(mb_strtolower($formula[1]),' ('.mb_strtolower($bridge).')')) {
        $formula[1]=mb_substr($formula[1],0,-3-mb_strlen($bridge));
    }
    $parts=[];
    foreach ([_('Left label'),_('Right label')] as $i=>$name) {
        $parts[]=['type'=>'essay','prompt'=>$name,'referenceKey'=>$labels[$i+1]];
    }
    $names=[_('Left word row'),_('Left formula row'),_('Right word row'),_('Right formula row')];
    $omission=null;
    if (isset($key[3])) {
        if (!preg_match('/^Add the coefficient ([1-9]\d{0,2}) before (\S+), although no blank is printed there\.$/uD',
            $key[3],$note)) return null;
        $omission=[$note[1],$note[2]];
    }
    foreach ([$words[0],$formula[0],$words[1],$formula[1]] as $row=>$answer) {
        $tokens=explode(' + ',$rows[$row]);
        $values=explode(' + ',$answer);
        if (count($tokens)!==count($values) || !in_array(count($tokens),[2,3],true)) return null;
        $n=0;
        foreach ($tokens as $i=>$token) {
            $value=$values[$i];
            if ($row%2===0) {
                if (!preg_match('/^\p{L}+(?: \p{L}+)*(?: \([\p{L} ]+\))?$/uD',$value)) return null;
                if (mb_strtolower($token)===mb_strtolower($value)) continue;
                if ($token!=='___') return null;
            } else {
                if (!preg_match('/^(?:([1-9]\d{0,2}) )?((?:[A-Z][a-z]?[₀-₉0-9]*)+)$/uD',$value,$term)) return null;
                if ($token===$value) continue;
                if ($term[1]!=='' && $token===$term[2]) {
                    // Accept an explicitly documented omission, never a
                    // mismatched fixed term or an extra answer field.
                    if ($omission!==[$term[1],$term[2]]) return null;
                    $omission=null;
                    continue;
                }
                if ($term[1]!=='' && $token==='___ '.$term[2]) $value=$term[1];
                elseif ($token!=='___') return null;
            }
            $parts[]=['type'=>'essay','prompt'=>sprintf(_('%s · blank %d'),$names[$row],++$n),'referenceKey'=>$value];
        }
        if (!$n) return null;
    }
    return count($parts)===8 && $omission===null?$parts:null;
}

function stemStudioRecoverEquationLabels(array &$q): bool {
    if (!stemStudioEquationLabelsNeedsReview($q) || $q['type']!=='essay' || !empty($q['approved']) ||
        ($q['parts']??[])!==[] || !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['sourceWarning']??'') || !is_string($q['referenceKey']??null) ||
        !is_string($q['diagram']['id']??null) || trim($q['diagram']['id'])==='' ||
        ($q['diagram']['source']??null)!=='geometry-diagram' ||
        mb_strlen($q['prompt'])>2000 || mb_strlen($q['referenceKey'])>4000 ||
        !mb_check_encoding($q['prompt'],'UTF-8') || !mb_check_encoding($q['referenceKey'],'UTF-8') ||
        array_diff(array_keys($q),['title','type','points','worksheetImport','sourcePage','sourceLabel','sourceWarning',
            'prompt','diagram','referenceKey','parts','approved','answerCheck','answerSeal','sourceCheck',
            'verification','verified','answerVerified'])) return false;
    $parts=stemStudioEquationParts($q);
    if ($parts) {
        $cents=100*$q['points'];
        foreach ($parts as $i=>$part) {
            $parts[$i]['points']=(intdiv($cents,count($parts))+($i<$cents%count($parts)?1:0))/100;
        }
        $q['type']='multipart';
        $q['parts']=$parts;
        $old=_('Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.');
        $q['sourceWarning']=trim(str_replace($old,'',$q['sourceWarning']??''));
        $notice=_('Check both labels, each word and formula blank, and the points for manual grading before approval.');
        if (str_contains($q['referenceKey'],'no blank is printed'))
            $notice.=' '._('The key includes a coefficient without a printed blank. Review the equation and clarify the instructions before assigning.');
    } else {
        $notice=_('Match both diagram labels and each word and formula blank to the reference. Check for missing coefficients before splitting or grading manually.');
    }
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    // The editor caps the warning at 500 characters. Keep the review
    // action readable even if an older import already filled the field.
    $prior=trim(str_replace($notice,'',$q['sourceWarning']??''));
    $notice=mb_substr($notice,0,500);
    $room=500-mb_strlen($notice)-1;
    if (mb_strlen($prior)>$room) $prior=$room>1?rtrim(mb_substr($prior,0,$room-1)).'…':'';
    $q['sourceWarning']=trim($prior.' '.$notice);
    stemStudioUpdateVerification($q);
    return $parts!==null;
}
