<?php
// Use a PDF text layer to constrain the page reader. Do not accept
// answers, diagram geometry or transcribed questions on its authority.
function stemStudioMixedPageTasks(string $text): ?array {
    if (strlen($text)>16000 || preg_match('/\b(?:answer key|worked solutions?|answers on(?! the lines\.)|continued on|previous page|next page)\b/iu',$text))
        return null;
    // Some publishers embed the entire leading label exercise as one
    // image. The text layer starts at a later number, and a printed
    // problem explicitly refers back to the image.
    if (preg_match('/\b(?:pictured|illustrated) above\b/iu',$text) &&
        preg_match('/\bname\h*:?[\h_]*_{4,}/iu',$text) &&
        preg_match_all('/^\h{0,8}([1-9]\d?)\.\h+\pL[^\r\n]*\?[\h_]*_{3,}/mu',$text,$matches)>=4) {
        $labels=array_map('intval',$matches[1]);
        $first=$labels[0];
        $n=count($labels);
        if ($first>=4 && $first<=13 && $n<=18 && $labels===range($first,$first+$n-1) &&
            preg_match_all('/(?<!\S)[1-9]\d?[.)](?=\h|$)/mu',$text)===$n)
            return ['count'=>$n+2,'columns'=>1,'first'=>$first,'plate'=>true];
    }
    if (!preg_match('/^\h*directions?:\h+\S/imu',$text)) return null;
    // Whitespace from the text extractor can leave right-column
    // questions on otherwise empty lines. Require a paired row to fix
    // the gutter and consecutive labels down both columns.
    $plots=preg_match('/^\h*directions?:[^\r\n]{0,120}\b(?:dot plots|climate graphs)\b/imu',$text);
    $mixed=preg_match('/^\h*T\h{1,5}F\h{1,5}[1-9]\d?[.)]\h+|(?:\h+True\h+False)\h*$/imu',$text) &&
        preg_match('/^\h*[1-9]\d?[.)]\h+match\h+(?:each|the)\b/imu',$text) &&
        preg_match('/\b(?:plots?|charts?|show your work)\b/iu',$text);
    $school=preg_match('/^\h*Name\h+_{4,}\h+Date\h+_{4,}\h+Period\h+_{3,}\h*$/imu',$text);
    $sections=$school && preg_match('/^\h*Part A:[^\r\n]{2,64}\h{2,}Part B:\h+\pL/imu',$text);
    // Leave self-contained drawing types with dedicated redrawers on
    // the native path. Only use the shared route for complex layouts.
    $diagrams=$school && preg_match('/\b(?:graphs?|curves?|numbered blanks under each)\b/iu',$text) &&
        ($sections || preg_match('/\b[1-9]\d?[.)]\h+match each\b/iu',$text));
    $meters=$school && preg_match('/^\h*directions?:[^\r\n]{0,96}\bread each instrument\b/imu',$text) &&
        preg_match('/^\h*_{3,14}\h+[1-9]\d?[.)]\h+\pL/mu',$text) && preg_match('/\b(?:digital|analog) meter\b/iu',$text);
    if (!$plots && !$mixed && !$diagrams && !$meters) return null;
    $left=$right=$alone=[];
    $number='(?:(?:_{2,14}|T\h{1,5}F)\h{1,5})?([1-9]\d?)[.)]\h+\pL';
    $gutter=null;
    foreach (preg_split('/\R/u',$text) as $line) {
        if (strlen($line)>512) return null;
        if (preg_match('/^\h{0,9}'.$number.'/iu',$line,$m)) $left[]=(int)$m[1];
        if (preg_match('/^(.*?\S\h{2,})'.$number.'/iu',$line,$m)) {
            $pos=mb_strlen($m[1]);
            $gutter??=$pos;
            if ($pos<28 || $pos>100 || abs($gutter-$pos)>3) return null;
            $right[]=(int)$m[2];
        } elseif (preg_match('/^(\h{10,})'.$number.'/iu',$line,$m)) {
            $alone[]=mb_strlen($m[1]);
            $right[]=(int)$m[2];
        }
    }
    $n=count($left)+count($right);
    if ($n<4 || $n>12 || array_merge($left,$right)!==range(1,$n) ||
        preg_match_all('/(?:^\h*|\h{2,}|(?:_{2,14}|T\h{1,5}F)\h{1,5})[1-9]\d?[.)](?=\h|$)/imu',$text)!==$n) return null;
    $plot=preg_match('/\bstem(?:\h*-\h*|\h+)and(?:\h*-\h*|\h+)leaf\b/iu',$text)?'leaves':
        (preg_match('/\bdot plots?\b/iu',$text)?'dots':null);
    $type=$plot?['display'=>$plot]:[];
    if (!$right && ($mixed || $meters)) return ['count'=>$n,'columns'=>1,'mixed'=>true]+$type;
    if ((!$plots && !$diagrams) || count($left)<2 || count($right)<2) return null;
    // An entire second column can start on otherwise empty rows.
    // Require at least three aligned labels well beyond the margin.
    if ($gutter===null && $diagrams && count($alone)>=3 && min($alone)>=32 && max($alone)<=100)
        $gutter=$alone[0];
    if (!$gutter) return null;
    foreach ($alone as $column) if (abs($column-$gutter)>3) return null;
    return ['count'=>$n,'columns'=>2,'mixed'=>true]+$type;
}

// A jump in printed numbering is not evidence of missing diagram
// fields. Require two complete disjoint sets before the visual audit.
function stemStudioPlateLabels(array $rows,int $first): bool {
    foreach ([0,1] as $i) {
        $r=$rows[$i]??null;
        if (!is_string($r['label']??null) || ($r['kind']??null)!=='schematic' ||
            ($r['owner']??null)!==0 || ($r['settings']??null)!=='' || !stemStudioSourceRect($r['box']??null) ||
            $r['box']!==$rows[0]['box'] || !is_array($r['parts']??null) || !array_is_list($r['parts']) ||
            !is_array($r['responses']??null) || !array_is_list($r['responses']) ||
            count($r['parts'])!==count($r['responses'])) return false;
        $n=count($r['parts']);
        if ($n<2 || $n>12 || ($i===1 && $n!==$first-1)) return false;
        $labels=$i===0?range('A',chr(64+$n)):range(1,$n);
        if (!preg_match('/^'.$labels[0].'\h*[-–]\h*'.end($labels).'$/uD',trim($r['label']))) return false;
        foreach ($labels as $j=>$label) {
            $slot=$r['responses'][$j];
            if (!is_string($r['parts'][$j]) || !preg_match('/\b'.$label.'\b/u',$r['parts'][$j]) ||
                ($slot['kind']??null)!=='label' || !stemStudioSourceRect($slot['box']??null)) return false;
        }
    }
    return true;
}
