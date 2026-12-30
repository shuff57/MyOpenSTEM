<?php
// Keep these checks aligned with wordBankGroup for already recovered drafts.
// Counting only the lines we can parse can quietly drop a malformed option.
function stemStudioLabelBankCount(string $prompt): int {
    $terms=[];
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (!preg_match('/^\h*(?:\([a-z]\)|[a-z]\h*[.):–—-])/iu',$line)) continue;
        if (!preg_match('/^([A-Z])\.[ \t]+([\p{L}\p{M}’\x27 -]{1,80})[ \t]*$/uD',$line,$entry) ||
            count($terms)>=26 || $entry[1]!==chr(65+count($terms))) return 0;
        $term=mb_strtolower(preg_replace('/ +/',' ',trim($entry[2])));
        if (!preg_match('/\p{L}/u',$term) || in_array($term,$terms,true)) return 0;
        $terms[]=$term;
    }
    return count($terms);
}

// Some imports attach the one shared drawing to the first numbered blank
// only. Recover the printed context, never the answers or a guessed order.
function stemStudioShareLabelDrawing(array &$questions): void {
    if (!array_is_list($questions)) return;
    foreach ($questions as $start=>$first) {
        if (empty($first['worksheetImport']) || empty($first['sourcePage']) || empty($first['diagram']['id']) ||
            !is_string($first['prompt']??null) || !is_string($first['title']??null) ||
            !preg_match('/^(.*?)([1-9]\d{0,2})$/uD',$first['title'],$title) || preg_match('/\d$/D',$title[1]) ||
            !preg_match('/\bword bank\b[^\n]{0,110}\b(?:drawing|diagram|figure)\b/iu',$first['prompt']) ||
            !preg_match('/\bWrite the letter from the word bank on the correct line\.?\s*\[blank\]\s*$/iuD',$first['prompt'])) continue;
        $prompt=$first['prompt'];
        if (substr_count($prompt,'[blank]')!==1 || substr_count(strtolower($prompt),'[blank]')!==1 || mb_strlen($prompt)>1990 ||
            preg_match('/\b(?:optional|choose any|bonus|points?|marks?)\b/iu',$prompt)) continue;
        $count=stemStudioLabelBankCount($prompt);
        if ($count<2) continue;
        $number=(int)$title[2];
        if ($number+$count>1000 || ($questions[$start-1]['prompt']??null)===$prompt ||
            ($questions[$start+$count]['prompt']??null)===$prompt) continue;
        $points=0;
        for ($offset=0;$offset<$count;$offset++) {
            $q=$questions[$start+$offset]??null;
            if (empty($q['worksheetImport']) || ($q['type']??null)!=='essay' || ($q['prompt']??null)!==$prompt ||
                ($q['sourcePage']??null)!==$first['sourcePage'] || ($q['sourceLabel']??null)!==($first['sourceLabel']??null) ||
                ($q['title']??null)!==$title[1].($number+$offset) || !is_int($q['points']??null) || $q['points']<1 ||
                !empty($q['approved']) || array_intersect_key($q,array_flip(['rubric','parts','variants','pin','bestOf','qid','hintNotes','figure'])) ||
                ($offset && (!empty($q['diagram']) || !empty($q['referenceKey']) || !empty($q['verified']) ||
                    !empty($q['answerVerified']) || !empty($q['answerSeal'])))) continue 2;
            $points+=$q['points'];
        }
        if ($points>9998) continue;
        for ($offset=0;$offset<$count;$offset++) {
            $q=&$questions[$start+$offset];
            $q['diagram']=$first['diagram'];
            if ($offset) unset($q['diagram']['pdfObjects']);
            $q['prompt']=str_replace('[blank]',($number+$offset).'. [blank]',$prompt);
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.
                _('Shared drawing restored. Check the printed position and enter the correct word-bank letter before assigning.'));
            unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
            $q['answerVerified']=$q['verified']=false;
            $q['verification']='';
            unset($q);
        }
    }
}

// The assessor uses a question title as a description. A number kept only
// there disappears from the actual exercise, especially after shuffling.
function stemStudioPrintedBank(array $q): ?array {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
        !is_string($q['prompt']??null) || empty($q['diagram']) ||
        !preg_match('/^(Use the word bank(?: below)? to label the parts of (?:a|an|the) [\p{L} -]{1,80}\.?\R'.
            'Word bank:\h*([^\r\n_]+))\R(?:___|\[blank\])\s*$/iuD',$q['prompt'],$m)) return null;
    return [$m[1],array_map('trim',explode(',',$m[2]))];
}

// A drawing can provide its own numbered callouts without a word bank.
// "Label each part of speech" and "identify each numbered equation" are
// different exercises. A title ending in a number is not a drawing cue.
function stemStudioNumberedDrawingPrompt(string $prompt,bool $safe=true): bool {
    return preg_match('/\b(?:numbered|labelled|labeled|diagram|drawing|figure|illustration|image|picture)\b/iu',$prompt) &&
        preg_match('/\b(?:name|identify|label)\b/iu',$prompt) &&
        preg_match('/\b(?:each|every|numbered|labelled|labeled)\h+(?:of\h+the\h+)?(?:part|structure|feature|component|organ|label|region)s?\b/iu',$prompt) &&
        !preg_match('/\b(?:word\s+(?:bank|list)|speech|sentence|equation|paragraph)\b/iu',$prompt) &&
        (!$safe || !preg_match('/\b(?:choose|select|optional|bonus|either|any|only|except|skip|letter|points?|marks?|extra credit|'.
            'functions?|purposes?|explain|describe|compare|justify|discuss|why|draw|sketch|calculate)\b/iu',$prompt));
}

// A legacy transcriber can leave the number only in the title or repeat
// it on the last line. If both are present they must agree.
function stemStudioDrawingLabelSlot(string $prompt,bool $safe=true): ?array {
    if (mb_strlen($prompt)>2000 || preg_match_all('/_{2,}|\[blank\]/iu',$prompt)!==1 ||
        !preg_match('/\R\h*(?:(?:Label\h+|#)?([1-9]\d?)\h*[.):]\h*)?(?:\[blank\]|_{2,})\s*$/iuD',
            $prompt,$match,PREG_OFFSET_CAPTURE)) return null;
    $intro=rtrim(substr($prompt,0,$match[0][1]));
    if (!stemStudioNumberedDrawingPrompt($intro,$safe) ||
        (!isset($match[1]) && !preg_match('/\b(?:numbered|labelled|labeled)\b/iu',$intro))) return null;
    return [$intro,isset($match[1])?(int)$match[1][0]:null];
}

function stemStudioSingleLabelPrompt(string $prompt): bool {
    return (preg_match('/\bword\s+(?:bank|list)\b/iu',$prompt) || stemStudioNumberedDrawingPrompt($prompt)) &&
        preg_match('/\b(?:label|identify|name|fill|blanks?|parts?)\b/iu',$prompt) &&
        preg_match('/\R\h*(?:\[blank\]|_{2,})\s*$/iuD',$prompt) &&
        preg_match_all('/_{2,}|\[blank\]/iu',$prompt)===1;
}

// A check of the combined solution doesn't identify which numbered label
// belongs to a single essay if the rest of the group couldn't be recovered.
function stemStudioSharedKeyNeedsReview(array $q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??null)!=='essay' || !is_string($q['prompt']??null)) return false;
    // An independent check of a word alone does not validate the recovered
    // association between the word, the crop and the printed number.
    if (stemStudioDrawingLabelSlot($q['prompt'],false) &&
        (stemStudioRestoredDrawingLabel($q) || isset($q['sourcePage']) || !empty($q['diagram']['id']))) return true;
    return is_string($q['referenceKey']??null) && stemStudioSingleLabelPrompt($q['prompt']) &&
        preg_match_all('/(?:\A|\R)\h*[1-9]\d{0,2}[.):]\h+\S/u',$q['referenceKey'])>1;
}

function stemStudioRestoredDrawingLabel(array $q): bool {
    return is_string($q['sourceWarning']??null) && str_contains($q['sourceWarning'],'Shared diagram restored by printed number.');
}

function stemStudioRestorePrintedLabels(array &$questions): void {
    $sets=[];
    foreach ($questions as $i=>$q) {
        if (stemStudioSharedKeyNeedsReview($q)) {
            if (empty($q['approved']) && empty($q['qid'])) {
                $slot=stemStudioDrawingLabelSlot($q['prompt'],false);
                $notice=$slot ? _('Check which number this field refers to and confirm the drawing and answer before assigning.') :
                    _('Several numbered answers share one field. Check the drawing and specify which labels students should answer before assigning.');
                if ($slot && stemStudioRestoredDrawingLabel($q)) {
                    $missing=_('Enter the missing answer for this label or keep it for manual grading.');
                    $notice=!is_string($q['referenceKey']??null) || trim($q['referenceKey'])==='' ? $missing : '';
                    if (!$notice) $q['sourceWarning']=trim(str_replace($missing,'',$q['sourceWarning']));
                }
                if ($notice!=='' && is_string($q['sourceWarning']??'') && !str_contains($q['sourceWarning']??'',$notice))
                    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
                unset($q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
                stemStudioUpdateVerification($q);
                $questions[$i]=$q;
            }
            continue;
        }
        $bank=stemStudioPrintedBank($q);
        if (!$bank) continue;
        $group=serialize([$q['sourceLabel']??null,$q['sourcePage']??null,$bank[0]]);
        $sets[$group][]=$i;
    }
    foreach ($sets as $indices) {
        $first=$questions[$indices[0]];
        [$intro,$terms]=stemStudioPrintedBank($first);
        $count=count($terms);
        $safe=$count>=2 && $count<=26 && count($indices)===$count && mb_strlen($intro)<=1970 &&
            count(array_unique(array_map('mb_strtolower',$terms)))===$count && !empty($first['sourcePage']) &&
            !empty($first['diagram']['id']);
        foreach ($terms as $term) if (!preg_match('/^\p{L}[\p{L}\p{M} \x27’-]{0,79}$/uD',$term)) $safe=false;
        $labels=[];
        $prefix=null;
        foreach ($indices as $i) {
            $q=$questions[$i];
            if (!is_string($q['title']??null) || !preg_match('/^(.+ · )([1-9]\d?)$/uD',$q['title'],$match) ||
                ($prefix!==null && $prefix!==$match[1]) ||
                (int)$match[2]>$count || in_array($match[2],$labels,true) ||
                ($q['diagram']['id']??null)!==($first['diagram']['id']??null) || !empty($q['approved']) ||
                array_intersect_key($q,array_flip(['parts','variants','pin','qid','rubric','figure','bestOf','hintNotes']))) {
                $safe=false;
                break;
            }
            $prefix=$match[1];
            $labels[$i]=$match[2];
        }
        foreach ($indices as $i) {
            $q=&$questions[$i];
            if (empty($q['approved']) && empty($q['qid'])) {
                if ($safe) $q['prompt']=$intro."\n".sprintf(_('Label %s: ___'),$labels[$i]);
                $notice=$safe ? _('Check the label number against the drawing and the answer before assigning.') :
                    _('Students cannot see the question title. Specify the label to identify in the prompt and check the drawing.');
                if (!str_contains($q['sourceWarning']??'',$notice))
                    $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
                unset($q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
                stemStudioUpdateVerification($q);
            }
            unset($q);
        }
    }
}

// One unnumbered short key belongs to its own row. Only a numbered list
// can supply multiple rows. Never let a list replace a competing row key,
// or assume that a missing number shifts the answers following it.
function stemStudioDrawingLabelAnswers(array $questions,array $numbers): ?array {
    $answers=$seen=[];
    $combined=false;
    foreach ($numbers as $i=>$number) {
        $key=$questions[$i]['referenceKey']??'';
        if (!is_string($key) || mb_strlen($key)>2000) return null;
        if (trim($key)==='') continue;
        $lines=array_filter(preg_split('/\R/u',trim($key)),static fn($line)=>trim($line)!=='');
        if (count($lines)>1) {
            if ($combined) return null;
            $combined=true;
        }
        foreach ($lines as $line) {
            $answer=trim($line);
            $position=$number;
            if (preg_match('/^(?:\(([1-9]\d?)\)|([1-9]\d?)[.):])(?:\h+(.*))?$/uD',$answer,$m)) {
                $position=(int)($m[1]?:$m[2]);
                if (!in_array($position,$numbers,true) || (count($lines)===1 && $position!==$number)) return null;
                $answer=trim($m[3]??'');
            } elseif (count($lines)>1 || preg_match('/^[#(]?\d+[.):]/u',$answer)) return null;
            if (isset($seen[$position])) return null;
            $seen[$position]=true;
            if ($answer==='' || preg_match('/^(?:_{2,}|\[blank\]|\?+)$/iuD',$answer)) continue;
            if (mb_strlen($answer)>120 || !preg_match('/\p{L}/u',$answer) ||
                preg_match('/^null$|[<>|;\t]|_{2,}|\[blank\]|\bor\b|(?:^|[\s,])#?\(?\d+(?:[.):](?!\d)|\h+[-–—])|'.
                    '\b(?:unknown|not visible|not shown|no answer|cannot determine|not enough information|'.
                    'no (?:\w+ )?(?:diagram|drawing|figure|image) was (?:supplied|provided))\b/iu',$answer)) return null;
            // Preserve any existing individual reference verbatim. Only
            // the review dialog removes an echoed number for the proposal.
            $answers[$position]=count($lines)===1 ? $key : $answer;
        }
    }
    return $answers;
}

// One printed drawing can arrive as a series of indistinguishable essays,
// with one combined numbered reference and one crop. Match by printed ID,
// never by answer order. These remain suggestions for teacher review.
function stemStudioDistributeDiagramKeys(array &$questions,bool $beforeSolve=false): void {
    if (!array_is_list($questions)) return;
    $groups=$slots=[];
    foreach ($questions as $i=>$q) {
        $prompt=$q['prompt']??null;
        if (!is_string($prompt) || mb_strlen($prompt)>1970) continue;
        $slot=stemStudioDrawingLabelSlot($prompt);
        if ($slot) $slots[$i]=$slot;
        elseif (!preg_match('/\bword\s+(?:bank|list)\b/iu',$prompt) ||
            !preg_match('/\[blank\]\s*$/iuD',$prompt) || !stemStudioSingleLabelPrompt($prompt)) continue;
        $groups[serialize([$q['sourcePage']??null,$q['sourceLabel']??null,$slot[0]??$prompt])][]=$i;
    }
    foreach ($groups as $indices) {
        $first=$questions[$indices[0]];
        $slot=$slots[$indices[0]]??null;
        $n=count($indices);
        if ($n<2 || $n>26 || $indices!==range($indices[0],$indices[0]+$n-1) ||
            !is_int($first['sourcePage']??null) || $first['sourcePage']<1 ||
            !is_string($first['sourceLabel']??null) || trim($first['sourceLabel'])==='') continue;
        $diagram=$first['diagram']??null;
        if ($slot && !$diagram) foreach ($indices as $i) {
            if (isset($questions[$i]['diagram'])) { $diagram=$questions[$i]['diagram']; break; }
        }
        if (!is_string($diagram['id']??null) || trim($diagram['id'])==='' ||
            !is_string($diagram['alt']??'') || array_diff(array_keys($diagram),['id','alt','kind','pdfObjects']) ||
            ($diagram['kind']??'static-image')!=='static-image' ||
            (!$slot && (!is_string($first['referenceKey']??null) || mb_strlen($first['referenceKey'])>2000))) continue;
        $prompt=$slot[0]??rtrim(preg_replace('/\R\h*\[blank\]\s*$/iuD','',$first['prompt']));
        $expected=range(1,$n);
        if (preg_match('/\bthere is no\h*#\h*([1-9]\d?)\b/iu',$prompt,$gap)) {
            $missing=(int)$gap[1];
            if ($missing<2 || $missing>$n || preg_match_all('/\bthere is no\h*#/iu',$prompt)!==1) continue;
            $expected=array_values(array_diff(range(1,$n+1),[$missing]));
        }
        $answers=[];
        if (!$slot) foreach (preg_split('/\R/u',trim($first['referenceKey'])) as $line) {
            if (!preg_match('/^([1-9]\d?)\.\h+([^\r\n<>|]{1,120})$/uD',$line,$match) ||
                isset($answers[$match[1]]) || !in_array((int)$match[1],$expected,true) ||
                !preg_match('/\p{L}/u',$match[2]) || preg_match('/_{2,}|\[blank\]|\d+\.\h/u',$match[2])) continue 2;
            $answers[$match[1]]=trim($match[2]);
        }
        if (!$slot && count($answers)!==$n) continue;
        if ($slot) {
            preg_match_all('/\b(\d+)\h*(?:to|through|[-–—])\h*(\d+)\b/iu',$prompt,$ranges,PREG_SET_ORDER);
            foreach ($ranges as $range) if ((int)$range[1]!==1 || (int)$range[2]!==max($expected)) continue 2;
            preg_match_all('/\b(\d+)\h+(?:numbered\h+)?(?:parts|structures|features|components|organs|labels|regions)\b/iu',$prompt,$counts);
            foreach ($counts[1] as $count) if ((int)$count!==$n) continue 2;
        }
        // A damaged final row can fall outside its group because its source
        // label or heading changed. Don't turn a prefix into a complete set.
        $after=$indices[0]+$n;
        if ($slot && ($questions[$after]['title']??null)==='Page '.$first['sourcePage'].' · '.(max($expected)+1) &&
            is_string($questions[$after]['prompt']??null) &&
            (str_starts_with($questions[$after]['prompt'],$prompt) || stemStudioDrawingLabelSlot($questions[$after]['prompt'],false))) continue;
        $numbers=[];
        $total=0;
        foreach ($indices as $i) {
            $q=$questions[$i];
            if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' ||
                !empty($q['approved']) || !is_int($q['points']??null) || $q['points']<1 ||
                array_intersect_key($q,array_flip(['parts','rubric','variants','pin','table','tableCells','bestOf',
                    'qid','hintNotes','figure','blankanswer','number','units','tolerance','sigfigs','expression','equation'])) ||
                !is_string($q['title']??null) || !preg_match('/^Page ([1-9]\d*) · ([1-9]\d?)$/uD',$q['title'],$m) ||
                (int)$m[1]!==$first['sourcePage'] || !in_array((int)$m[2],$expected,true) || in_array((int)$m[2],$numbers,true) ||
                (!$slot && $i!==$indices[0] && (isset($q['diagram']) || isset($q['referenceKey']) || isset($q['answerSeal']) ||
                  isset($q['answerCheck']) || isset($q['sourceCheck']) || !empty($q['verified']) || !empty($q['answerVerified'])))) continue 2;
            if ($slot && (stemStudioRestoredDrawingLabel($q) || !is_string($q['sourceWarning']??'') ||
                (isset($q['diagram']) && $q['diagram']!==$diagram) ||
                (isset($slots[$i][1]) && $slots[$i][1]!== (int)$m[2]) ||
                array_diff(array_keys($q),['type','prompt','title','diagram','points','index','worksheetImport','sourceLabel',
                    'sourcePage','sourceWarning','referenceKey','approved','verified','answerVerified','verification',
                    'answerCheck','answerSeal','sourceCheck']))) continue 2;
            $numbers[$i]=(int)$m[2];
            $total+=$q['points'];
        }
        if ($total>9998) continue;
        if ($slot) {
            $answers=stemStudioDrawingLabelAnswers($questions,$numbers);
            if ($answers===null) continue;
        }
        $notice='Shared diagram restored by printed number. Labels: '.implode(', ',$expected).'. '.
            _('Check the crop and every suggested answer against the original. Resolve ambiguous positions before assigning.');
        foreach ($numbers as $i=>$number) {
            $q=&$questions[$i];
            $q['prompt']=$prompt."\nLabel ".$number.': ___';
            // Restore the shared image without spreading unconfirmed
            // drawing data to another question or inflating the draft.
            if (!isset($q['diagram'])) {
                $q['diagram']=$diagram;
                unset($q['diagram']['pdfObjects']);
            }
            $warning=$q['sourceWarning']??'';
            if (isset($answers[$number])) {
                $q['referenceKey']=$answers[$number];
                $warning=str_replace(_('No answer was supplied. Verify the prompt and add a key or use manual grading.'),'',$warning);
            } else {
                unset($q['referenceKey']);
                if (!$beforeSolve) $warning=trim($warning.' '._('Enter the missing answer for this label or keep it for manual grading.'));
            }
            $q['sourceWarning']=trim($warning.' '.$notice);
            unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
            $q['verified']=$q['answerVerified']=false;
            $q['verification']='';
            unset($q);
        }
    }
}

// The editor can reopen a saved draft after its cached import or the
// original file is gone. Re-run the import guard on a copy, never on the
// teacher's current draft. The second check can return narrow grouping
// evidence for the projected rows of an authenticated file.
function stemStudioConfirmPrintedLabels(PDO $db,int $aid,int $owner,int $revision,mixed $start,mixed $rows,
        ?array &$review=null): bool {
    if ($aid<1 || $owner<1 || $revision<1 || !is_int($start) || $start<0 ||
        !is_array($rows) || !array_is_list($rows) || count($rows)<2 || count($rows)>26) return false;
    $saved=stemStudioLoad($db,$aid,$owner,'draft');
    if ($saved['revision']!==$revision) throw new StemStudioConflict(_('The saved draft changed. Reopen it and check the labels again.'));
    $draft=$saved['document'];
    $items=$draft['questions']??null;
    $end=$start+count($rows);
    if (!empty($draft['published']) || !is_array($items) || !array_is_list($items) ||
        count($items)>100 || $end>count($items)) return false;
    $first=$items[$start];
    $slot=is_string($first['prompt']??null) ? stemStudioDrawingLabelSlot($first['prompt']) : null;
    if (!$slot || $slot[1]!==null || !is_string($first['diagram']['id']??null) ||
        !preg_match('/^studio-[a-f0-9]{64}$/D',$first['diagram']['id']) ||
        !is_string($first['referenceKey']??null) ||
        count(preg_split('/\R/u',trim($first['referenceKey'])))!==count($rows)) return false;
    // If the draft carries file signatures they must identify this entire
    // set as one upload for this assessment and teacher. A filename is not
    // evidence that two different uploads belong together.
    if (array_key_exists('sourceLinks',$draft)) {
        foreach (stemStudioReconnectGroups($draft,$aid,$owner) as $group) {
            if (!array_diff(range($start,$end-1),$group['indices'])) $matched=$group;
        }
        if (!isset($matched)) return false;
    }
    $hash=null;
    $titles=array_column(array_slice($items,$start,count($rows)),'title');
    foreach ($items as $i=>$q) {
        if (!is_array($q)) return false;
        $inside=$i>=$start && $i<$end;
        if ((($q['prompt']??null)===$first['prompt'])!==$inside) return false;
        if (($q['sourcePage']??null)!==($first['sourcePage']??null) ||
            ($q['sourceLabel']??null)!==($first['sourceLabel']??null)) {
            if ($inside) return false;
            continue;
        }
        if (!$inside && in_array($q['title']??null,$titles,true)) return false;
        if (array_key_exists('sourceCheck',$q)) {
            $check=$q['sourceCheck'];
            if (($check['version']??null)!==1 || !is_string($check['pageHash']??null) ||
                !preg_match('/^[a-f0-9]{64}$/D',$check['pageHash']) ||
                ($hash!==null && $hash!==$check['pageHash'])) return false;
            $hash=$check['pageHash'];
        }
    }
    $preview=$items;
    stemStudioDistributeDiagramKeys($preview);
    foreach ($rows as $j=>$row) {
        $i=$start+$j;
        $old=$items[$i];
        $seen=$row['question']??null;
        $number=$row['number']??null;
        $next=$preview[$i];
        if (!is_array($seen) || !is_int($number) || !is_string($row['answer']??null) ||
            !empty($old['approved']) || !empty($seen['approved']) || stemStudioRestoredDrawingLabel($old) ||
            ($j && (array_key_exists('diagram',$old) || array_key_exists('referenceKey',$old))) ||
            !stemStudioRestoredDrawingLabel($next) || $next['prompt']!==$slot[0]."\nLabel ".$number.': ___' ||
            ($next['diagram']??null)!==$first['diagram'] || ($next['referenceKey']??null)!==$row['answer']) return false;
        // Autosave recomputes the displayed verification status. Keep the
        // underlying signatures, source, points and all authored data exact.
        foreach (['verified','answerVerified','verification'] as $key) unset($seen[$key],$old[$key]);
        if (stemStudioSourceValue($seen)!==stemStudioSourceValue($old)) return false;
    }
    if ($review!==null && isset($matched)) {
        // Locate the original signatures by content, never by card order.
        // Only the server's validated transformation may replace them.
        $batch=$matched['batch'];
        $match=$matched['match'];
        $key=stemStudioSourceLinkKey();
        $source=array_column($draft['sourceLinks'],'rows','batch')[$batch];
        $changes=[];
        for ($i=$start;$i<$end;++$i) {
            $digest=stemStudioReviewedLabelDigest($preview[$i]);
            if ($digest===null) return false;
            $from=stemStudioSourceRow($key,$aid,$owner,$batch,$match,count($source),stemStudioSourceCardDigest($items[$i]));
            if (!in_array($from,$source,true)) return false;
            $to=stemStudioSourceRow($key,$aid,$owner,$batch,$match,count($source),$digest);
            $changes[]=compact('from','to');
        }
        $review=compact('batch','match','changes');
    }
    return true;
}

// A word bank can span several drawings. The independent reader sometimes
// lists all of one drawing's numbered labels in its first solution. Recover
// suggestions only when every label, number, crop boundary and existing key
// agrees. A list cannot certify which pointer the student sees.
function stemStudioSuggestBankLabels(array &$questions,array $solved): int {
    $filled=0;
    $groups=[];
    $pattern='/\bword bank:\h*\R(.+?)\R\s*\[blank\]\s*$/isuD';
    foreach ($questions as $i=>$q) {
        $prompt=$q['prompt']??'';
        if (!is_string($prompt) || mb_strlen($prompt)>1950 ||
            !preg_match('/\beach (?:part|structure|label|component)\b/iu',$prompt) ||
            preg_match('/\b(?:optional|bonus|choose any|skip|except|extra credit)\b/iu',$prompt) ||
            !preg_match($pattern,$prompt) ||
            substr_count($prompt,'[blank]')!==1) continue;
        $groups[serialize([$q['sourcePage']??null,$q['sourceLabel']??null,$prompt])][]=$i;
    }
    foreach ($groups as $indices) {
        $start=$indices[0];
        $first=$questions[$start];
        $n=count($indices);
        if ($n<2 || $n>26 || $indices!==range($start,$start+$n-1) || empty($first['sourcePage']) ||
            empty($first['sourceLabel']) || !isset($solved[$start]) ||
            !preg_match($pattern,$first['prompt'],$m)) continue;
        $terms=preg_split('/\h{2,}|\h*\R\h*/u',trim($m[1]));
        if (count($terms)!==$n) continue;
        $bank=[];
        foreach ($terms as $term) {
            if (!preg_match('~^[\p{L}][\p{L} /-]{0,79}$~uD',$term)) continue 2;
            $bank[mb_strtolower($term)]=$term;
        }
        if (count($bank)!==$n) continue;
        $proposal=$answers=[];
        $diagram=null;
        $next=1;
        foreach ($indices as $offset=>$i) {
            $q=$questions[$i];
            $number=$offset+1;
            if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
                ($q['title']??null)!=='Page '.$q['sourcePage'].' · '.$number ||
                array_intersect_key($q,array_flip(['qid','parts','figure','bestOf','variants','pin','rubric','hintNotes']))) continue 2;
            if (isset($q['diagram'])) {
                $diagram=$q['diagram'];
                if ($number!==$next || empty($diagram['id']) || array_diff(array_keys($diagram),['alt','id']) ||
                    !is_string($solved[$i]??null)) continue 2;
                foreach (preg_split('/\h*;\h*|\R/u',trim($solved[$i])) as $line) {
                    if (!preg_match('/^([1-9]\d?)\.\h+(.+?)\.?$/uD',trim($line),$entry) ||
                        (int)$entry[1]!==$next || !isset($bank[$term=mb_strtolower($entry[2])])) continue 3;
                    $answers[$next++]=$bank[$term];
                    unset($bank[$term]);
                }
            }
            if (!$diagram || $number>=$next || !is_string($q['referenceKey']??'')) continue 2;
            $answer=trim($q['referenceKey']??'');
            if ($answer!=='' && mb_strtolower($answer)!==mb_strtolower($answers[$number])) continue 2;
            $q['diagram']=$diagram;
            $q['prompt']=str_replace('[blank]','Label '.$number.': ___',$q['prompt']);
            if ($answer==='') $q['referenceKey']=$answers[$number];
            $q['sourceWarning']=trim(str_replace(_('No answer was supplied. Verify the prompt and add a key or use manual grading.'),'',$q['sourceWarning']??''));
            stemStudioHoldResponseLayout($q,_('Check the numbered label and suggested answer against the original diagram before assigning.'));
            $proposal[$i]=$q;
        }
        if ($bank || $next!==$n+1) continue;
        foreach ($proposal as $i=>$q) {
            if (trim($questions[$i]['referenceKey']??'')==='') $filled++;
            $questions[$i]=$q;
        }
    }
    return $filled;
}
