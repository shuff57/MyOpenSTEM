<?php
// A bare lettered value could be an answer option. Accept only a quantity
// of a known substance paired with a result in the requested unit. The next
// response pass decides if the key can be scored or requires written work.
function stemStudioMergedQuantity(string $intro,string $entry,string $answer): bool {
    $entry=stemStudioLetteredNotation($entry);
    if (!preg_match('/^(.+?)\h+of\h+([A-Za-z0-9₀-₉()]+)\.?$/uD',$entry,$m) ||
        stemStudioFormulaMass($m[2])===null || !($given=stemStudioLetteredQuantity($m[1])) ||
        (float)$given['number']<=0 || !in_array($given['unit'],['g','mol','moles','atoms','molecules','formula units'],true) ||
        preg_match('/\h+(?:[a-h][.)]|\([a-h]\))\h+/iu',$answer)) return false;
    $result=stemStudioLetteredNotation(preg_replace('/^.*=\h*/u','',$answer));
    $result=preg_replace('/\h+'.preg_quote($m[2],'/').'\.?$/uD','',$result);
    $value=stemStudioLetteredQuantity($result);
    return $value && (float)$value['number']>0 && in_array($value['unit'],['g','mol','moles'],true) &&
        stemStudioLetteredUnitMatches($intro,$value['unit']);
}

// Some worksheets arrive as a single written response despite having a
// separately labelled key for every line. Do not infer a key or split choices.
function stemStudioRecoverMergedParts(array &$q): void {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' || !empty($q['approved']) ||
        !empty($q['parts']) || !empty($q['variants']) || isset($q['rubric']) ||
        isset($q['pin']) || isset($q['table']) || isset($q['tableCells']) || isset($q['bestOf']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || !is_string($q['referenceKey']??null)) return;
    foreach (array_keys($q) as $field) {
        if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return;
    }
    // Each row must be a required task. Optional work, printed weights, and
    // selection lists need a teacher's interpretation before dividing points.
    $directions=preg_replace('/\s+/u',' ',$q['prompt']);
    if (preg_match('/\b(?:choose|select|pick|circle|tick|underline|options?|choices?|optional|either|bonus|extra credit|'.
        'all of the above|none of the above|which of (?:these|the following)|true or false|multiple[- ]choice|'.
        '(?:mark|check) (?:all|one|the)|best answer|correct answer|write the letter|'.
        '(?:any|answer|solve|complete|attempt|do|respond to|address|write) (?:(?:only|at least|a minimum of) )?(?:one|two|three|four|five|six|seven|eight|\d+)|'.
        '(?:(?:a |one )?single|one|1) (?:paragraph|essay|answer|response)|(?:paragraph|essay) (?:about|covering|addressing)|'.
        '\d+\s*(?:pts?|points?|marks?))\b|\|/iu',$directions)) return;
    $lines=preg_split('/\R/u',trim($q['prompt']));
    $keys=stemStudioLetteredKeyLines($q['referenceKey']);
    $count=count($keys);
    if ($count<2 || $count>8 || count($lines)<=$count) return;
    $rows=array_splice($lines,-$count);
    $intro=trim(implode("\n",$lines));
    $quantities=!str_contains(implode("\n",$rows),'?') &&
        preg_match('/\b(?:how many|calculate|determine|find)\h+(?:the\h+)?(?:number of\h+)?'.
            '(?:moles?|grams?|mass)\b[^?!.]*\beach\b[^?!.]*[?.:]?$/iuD',$intro) &&
        !preg_match('/\b(?:only|any|at least|minimum|up to|skip|omit|instead|except|'.
            '(?:one|two|three|four|five|six|seven|eight|\d+)\s+(?:out of|of|required|responses|questions|parts|tasks))\b/iu',$intro);
    if ($intro==='' || mb_strlen($intro)>2000 ||
        preg_match('/\?|\[blank\]|_{2,}|^\h*\(?[a-z][.)](?:\h|$)/imu',$quantities?rtrim($intro,'?'):$intro)) return;

    // Short category names are otherwise indistinguishable from answer options.
    // Accept them only for a request for examples with an element and symbol
    // on every key line. Other tasks need a keyed quantity or a question.
    $examples=!$quantities && preg_match('/\b(?:give|name|provide|identify|list|write)\b[^.!?]*\b(?:atoms?|elements?)\b[^.!?]*\b(?:following|each|characteristics|categories)\b/iu',$intro);
    $parts=[];
    $tasks=[];
    $cents=$q['points']*100;
    $repeated=[];
    $previous=0;
    $gap=false;
    $labels='/^(\([a-zA-Z]\)|[a-zA-Z][.)])\h+(.+)$/uD';
    foreach ($rows as $i=>$row) {
        $prompt=trim($row);
        $key=trim($keys[$i]);
        if (!preg_match($labels,$prompt,$task) || !preg_match($labels,$key,$answer) ||
            $task[1]!==$answer[1] || mb_strlen($prompt)>2000 || mb_strlen($key)>2000 ||
            preg_match('/\[blank\]|_{2,}|^(?:correct|incorrect|true|false|yes|no|n\/a)[.!]?$/iuD',$answer[2])) return;
        // Repeated OCR rows cannot establish two independent scoring opportunities.
        $text=preg_replace('/\h+/u',' ',trim($task[2]));
        if (isset($tasks[$text])) return;
        $tasks[$text]=true;
        $letter=trim($task[1],'(.)');
        $position=ord(strtolower($letter))-96;
        if (!$i) $first=$task[1];
        if ((!$i && $position!==1) || $position<=$previous ||
            strtr($task[1],$letter,ctype_upper($letter)?'A':'a')!==$first) return;
        if ($position!==$previous+1) $gap=true;
        $previous=$position;
        if ($quantities) {
            if ($gap || $task[1][0]==='(' || !stemStudioMergedQuantity($intro,$task[2],$answer[2])) return;
        } elseif ($examples) {
            if (!preg_match('/^([\p{L} -]+)\h+\([A-Z][a-z]?\)\.?$/uD',$answer[2],$sample)) return;
            if (strcasecmp($task[2],trim($sample[1]))===0) $repeated[]=$letter;
        } elseif (!str_contains($task[2],'?')) return;
        // Keep the original total even when a point cannot divide evenly.
        $part=['type'=>'essay','prompt'=>$prompt,'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
        if (!$quantities) $part['referenceKey']=$key;
        $parts[]=$part;
    }
    $q['type']='multipart';
    $q['prompt']=$intro;
    $q['parts']=$parts;
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $warning=_('Check each separated question, reference answer and point value against the worksheet before approving.');
    if ($gap) $warning.=' '._('The printed labels skip a letter. Check for missing parts.');
    if ($examples) $warning.=' '._('These are sample answers. Check the categories and allow other valid examples.');
    if ($repeated) $warning.=' '.sprintf(_('Check the wording of %s. The prompt repeats the example answer.'),implode(', ',$repeated));
    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    stemStudioUpdateVerification($q);
}
