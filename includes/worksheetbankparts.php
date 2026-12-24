<?php
// A check on one essay cannot validate the placement of each letter on a
// diagram. Flag this layout even when the key or drawing is missing.
function stemStudioBankPartsNeedsReview(array $q): bool {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
        !is_string($q['prompt']??null)) return false;
    $text=str_replace(["\r\n","\r"],"\n",$q['prompt']);
    return preg_match('/^\h*word\h+bank\h*:?\h*$/imu',$text) &&
        preg_match('/\blabel\s+(?:the\s+)?(?:cell|diagram|figure|drawing)\b/iu',$text) &&
        preg_match_all('/^\h*[A-Z][.)]\h*(?:_{2,}|\[blank\])\h*$/imu',$text)>=2;
}

// Only split a complete one-to-one bank. Match the teacher's key by printed
// letter, never by bank order, key order or inferred positions in the image.
function stemStudioRecoverBankParts(array &$q): bool {
    if (!stemStudioBankPartsNeedsReview($q) || !empty($q['approved']) || !empty($q['parts']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['referenceKey']??null) || mb_strlen($q['referenceKey'])>2000 ||
        !is_array($q['diagram']??null) || ($q['diagram']['kind']??'static-image')!=='static-image' ||
        isset($q['diagram']['source']) || isset($q['diagram']['params']) ||
        (empty($q['diagram']['id']) && !isset($q['diagram']['kind'])) ||
        array_intersect_key($q,array_flip(['variants','rubric','pin','table','tableCells','bestOf',
            'qid','figure','blankanswer','number','expression','equation','hintNotes']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;

    $text=str_replace(["\r\n","\r"],"\n",trim($q['prompt']));
    $sections=preg_split('/\n(?=\h*(?:[A-Z][.)]\h*)?(?:_{2,}|\[blank\]))/iu',$text,2);
    if (count($sections)!==2 || mb_strlen($sections[0])>2000) return false;
    $intro=rtrim($sections[0]);
    $headings=preg_split('/^\h*word\h+bank\h*:?\h*$/imu',$intro);
    if (count($headings)!==2 || !preg_match('/^(?:directions?:\s*)?(?:use|using) (?:the )?word bank'.
        '(?: provided)?,? (?:to )?(?:correctly )?label (?:the )?(?:cell|diagram|figure|drawing)\.?$/iuD',
        preg_replace('/\s+/u',' ',trim($headings[0])))) return false;
    // One space can join a multi-word label. Do not guess where one
    // option ends if OCR has collapsed the column separators.
    $terms=$labels=[];
    foreach (explode("\n",trim($headings[1])) as $line) {
        foreach (preg_split('/(?:\h*[,;]\h*|\h{2,}|\t)/u',trim($line)) as $term) {
            $term=mb_strtolower($term);
            if (!preg_match('/^[\p{L}][\p{L} \x27’-]{0,79}$/uD',$term) || isset($terms[$term])) return false;
            $terms[$term]=true;
        }
    }
    $cell=null;
    foreach (explode("\n",$sections[1]) as $line) {
        $line=trim($line);
        if ($line==='') continue;
        if (preg_match('/^(?:_{2,}|\[blank\])\h+(cell)$/iuD',$line,$match)) {
            if ($cell!==null || $labels) return false;
            $cell='___ '.$match[1];
        } elseif (preg_match('/^([A-Z])([.)])\h*(?:_{2,}|\[blank\])$/uD',$line,$match)) {
            if ($match[1]!==chr(65+count($labels))) return false;
            $labels[$match[1]]=$match[1].$match[2].' ___';
        } else return false;
    }
    $count=count($labels)+(int)($cell!==null);
    $key=preg_split('/\R/u',trim($q['referenceKey']));
    if (count($labels)<2 || $count>26 || count($key)!==$count) return false;
    $answers=$parts=[];
    if ($cell!==null) {
        if (!isset($terms['plant'],$terms['animal']) ||
            !preg_match('/^(plant|animal)\h+cell$/iuD',trim(array_shift($key)),$type)) return false;
        unset($terms['plant'],$terms['animal']);
        $parts[]=['type'=>'string','prompt'=>$cell,'blankanswer'=>$type[1]];
    }
    foreach ($key as $line) {
        if (!preg_match('/^([A-Z])[.)]\h+(.+)$/uD',trim($line),$match)) return false;
        $label=$match[1];
        $answer=preg_replace('/\h+/u',' ',$match[2]);
        $term=mb_strtolower($answer);
        if (!isset($labels[$label],$terms[$term]) || isset($answers[$label])) return false;
        $answers[$label]=$answer;
        unset($terms[$term]);
    }
    if ($terms) return false;
    foreach ($labels as $letter=>$prompt) {
        $parts[]=['type'=>'string','prompt'=>$prompt,'blankanswer'=>$answers[$letter]];
    }
    $cents=100*$q['points'];
    foreach ($parts as $i=>$part) {
        $parts[$i]['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
    }
    $q['type']='multipart';
    $q['prompt']=$intro;
    $q['parts']=$parts;
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.
        _('Check that each letter lines up with the diagram, then confirm each answer and point value before assigning.'));
    stemStudioUpdateVerification($q);
    return true;
}
