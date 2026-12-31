<?php
require_once __DIR__.'/worksheetblanks.php';
require_once __DIR__.'/worksheettable.php';

// A teacher may approve a combined written response. A single graded input
// still cannot grade two different blanks. Ignore copied, read-only context
// from stemStudioLinkExercises and the same work grids as multipart prompts.
function stemStudioMergedTypedPrompt(array $q): bool {
    if (empty($q['worksheetImport'])) return false;
    // Imported status lives on the question. Its children have independent
    // answer boxes and grading keys, even after a teacher changes their type.
    if (($q['type']??'')!=='multipart') return stemStudioMultipleTypedSlots($q);
    foreach (is_array($q['parts']??null)?$q['parts']:[] as $part) {
        if (is_array($part) && stemStudioMultipleTypedSlots($part)) return true;
    }
    return false;
}

function stemStudioMultipleTypedSlots(array $q): bool {
    if (!in_array($q['type']??'',['number','numfunc','string'],true) ||
        !is_string($q['prompt']??null) || !preg_match(STEM_STUDIO_BLANK,$q['prompt'])) return false;
    [, $prompt]=stemStudioWorksheetSlotText($q['prompt']);
    $count=preg_match_all(STEM_STUDIO_BLANK,$prompt);
    // Allow one unknown used twice only when the directions say so.
    if ($q['type']!=='string' && $count===2 &&
        preg_match('/^\s*(?:use|enter|write|put) the same (?:number|value|expression) in both blanks[.:!]\s/iu',$prompt)) return false;
    return $count>1;
}

// Only child parts have response controls. An underline in their common
// instructions can be a separate task even in older, pre-inventory drafts.
function stemStudioParentBlank(array $q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='multipart' ||
        !is_string($q['prompt']??null) || !preg_match(STEM_STUDIO_BLANK,$q['prompt'])) return false;
    return !str_contains($q['prompt'],'|') || preg_match(STEM_STUDIO_BLANK,stemStudioWithoutWorkGrids($q['prompt']));
}

// Some printed blanks intentionally remain in a shared equation. Recognize
// only a complete, one-to-one set of existing fields. This does not certify
// the answers or remove the ordinary teacher review requirement.
function stemStudioUnassignedPrompt(array $q): bool {
    // Restrict link checks to names chosen by the editor. Text like
    // "(Response A)" may also be part of an unrelated source worksheet.
    if (!empty($q['worksheetImport']) && ($q['type']??null)==='multipart' &&
        is_array($q['sharedResponses']??null) && is_array($q['parts']??null)) {
        $prompts=array_filter(array_column($q['parts'],'prompt'),'is_string');
        $source=implode("\n",array_merge([is_string($q['prompt']??null)?$q['prompt']:''],$prompts));
        foreach ($q['sharedResponses'] as $name) {
            if (!is_string($name) || !preg_match('/^Response [A-Z]$/D',$name)) return true;
            $markers=substr_count($source,'('.$name.')');
            $owners=count(array_filter($prompts,fn($p)=>str_starts_with($p,$name.'. ')));
            // A retired link (for example one changed to workspace) may still
            // have its name reserved. A live link must be unique at both ends.
            if (($markers || $owners) && ($markers!==1 || $owners!==1)) return true;
        }
    }
    // Older imports prepended nested instructions to the first child,
    // converting their underscores to [blank]. A numeric answer could then
    // be displayed in the unrelated slot above its own prompt. The old
    // warning plus that exact separator distinguishes it from ordinary text.
    if (!empty($q['worksheetImport']) && ($q['type']??null)==='multipart' &&
        is_array($q['parts']??null) && is_string($q['sourceWarning']??null) &&
        str_contains($q['sourceWarning'],_('Check the blank in the shared directions against the worksheet.'))) {
        foreach ($q['parts'] as $part) {
            if (is_string($part['prompt']??null) &&
                preg_match('/\[blank\][^\r\n]*\R(?=[\s\S]*\S)/u',$part['prompt'])) return true;
        }
    }
    if (!stemStudioParentBlank($q)) return false;
    $parts=$q['parts']??null;
    if (isset($q['bestOf']) || !is_array($parts) || !array_is_list($parts) || !$parts ||
        count($parts)>26 || count(array_filter($parts,'is_array'))!==count($parts)) return true;
    // A sentence can remain intact when every printed blank has exactly
    // one explicitly numbered response, even after sorting the children.
    $count=preg_match_all(STEM_STUDIO_BLANK,stemStudioWithoutWorkGrids($q['prompt']));
    if ($count===count($parts) && !preg_match('/^Parts \d+–\d+\h*$/mu',str_replace("\r","\n",$q['prompt']))) {
        $expected=[];
        for ($i=1;$i<=$count;$i++) $expected[]=sprintf(_('Blank %d ___'),$i);
        $names=array_column($parts,'prompt');
        if (count($names)===$count && count(array_filter($names,'is_string'))===$count &&
            !array_diff($expected,$names)) return false;
    }
    if ($count===1 && count($parts)===2 &&
        preg_match('/\b(?:alpha or beta|beta or alpha) decay\b/iu',$q['prompt']) &&
        is_string($q['referenceKey']??null) && mb_strlen($q['referenceKey'])<=100) {
        $names=array_column($parts,'prompt');
        require_once __DIR__.'/worksheetdecay.php';
        if (in_array(_('Missing particle or nucleus'),$names,true) && in_array(_('Type of decay'),$names,true) &&
            stemStudioDecayPair($q['prompt'],$q['referenceKey'])) return false;
    }
    if (preg_match('/\bBalance\b/iu',$q['prompt'])) {
        require_once __DIR__.'/stemstudiobalancefields.php';
        $layout=stemStudioBalanceLayout($q['prompt']);
        if ($layout) {
            return stemStudioCoefficientPositions($parts,$layout)===null;
        }
    }
    if (count($parts)===8 && is_string($q['referenceKey']??null) && mb_strlen($q['referenceKey'])<=4000 &&
        is_string($q['diagram']['id']??null) && ($q['diagram']['source']??'')==='geometry-diagram') {
        require_once __DIR__.'/worksheetequationlabels.php';
        if (stemStudioEquationLabelsNeedsReview($q) && ($mapped=stemStudioEquationParts($q))) {
            $names=array_column($mapped,'prompt');
            foreach ($parts as $part) {
                $index=array_search($part['prompt']??null,$names,true);
                if ($index===false) return true;
                unset($names[$index]);
            }
            return (bool)$names;
        }
    }
    return true;
}

// A whole-answer seal cannot make one grading field cover several printed
// blanks. Count within each field, never across correctly separated parts.
function stemStudioMergedResponseBlanks(array $q): bool {
    if (empty($q['worksheetImport'])) return false;
    if (stemStudioParentBlank($q)) return true;
    $fields=($q['type']??'')==='multipart' ? ($q['parts']??[]) : [$q];
    if (!is_array($fields)) return false;
    foreach ($fields as $field) {
        if (!in_array($field['type']??'',['number','numfunc','string','essay'],true) ||
            !is_string($field['prompt']??null)) continue;
        $prompt=stemStudioWorksheetLiteralText($field['prompt']);
        if (str_contains($prompt,'|')) $prompt=stemStudioWithoutWorkGrids($prompt);
        if (preg_match_all(STEM_STUDIO_BLANK,$prompt)<2) continue;
        // A verified table is still an essay while its individual answers
        // are being checked. The final conversion emits native cells.
        if (stemStudioTableKeyed($q)!==null) continue;
        return true;
    }
    return false;
}

// A check on the whole essay cannot certify that these response fields
// exist. Also detect old signed imports before they reach field recovery.
function stemStudioMergedWorksheetNeedsReview(array $q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' || !is_string($q['prompt']??null)) return false;
    $prompt=trim($q['prompt']);
    if (str_contains($prompt,'|') && preg_match('/^\h*Isotope Symbol\h*\|\h*Atomic Number\h*\|\h*Mass Number\h*\|\h*Protons\h*\|\h*Electrons\h*\|\h*Neutrons\h*\|\h*Isotope Name\h*\R/imu',$prompt)
        && preg_match('/_{2,}|\[blank\]/iu',$prompt)) return true;
    return !str_contains($prompt,'|') && is_string($q['title']??null) && preg_match('/\bcontinued\h*$/iuD',$q['title']) &&
        preg_match('/^[b-z][.)]\h+/u',$prompt) &&
        preg_match_all('/^[a-z][.)]\h+(?=[^\r\n]*\d)[^\r\n]*\h+(?:molecules|atoms|formula units|mol|moles|g|kg)\h+of\h+[A-Z]/mu',$prompt)>=2;
}

// The key omits the given symbol column, so position alone cannot align
// rows. Require the printed mass and atomic number to explain every cell.
function stemStudioRecoverIsotopeGrid(array &$q): bool {
    $table=stemStudioPromptTable($q['prompt']);
    if (!$table || !is_string($q['referenceKey']??null) ||
        !preg_match('/^(?:given the following isotopes,? )?(?:determine (?:the )?atomic number, (?:the )?mass number, (?:the )?(?:number of )?protons, electrons,? and neutrons|(?:complete|fill in) the (?:isotope )?table)[.:]?$/iuD',
            preg_replace('/\s+/u',' ',$table['directions']))) return false;
    $rows=$table['rows'];
    $lines=preg_split('/\R/u',trim($q['referenceKey']));
    if (count($rows)<3 || count($lines)!==count($rows) || count($table['blanks'])!==6*(count($rows)-1)) return false;
    $columns=static fn(string $line)=>array_map('trim',explode('|',$line));
    $headers=array_map('strtolower',$rows[0]);
    if ($headers!==['isotope symbol','atomic number','mass number','protons','electrons','neutrons','isotope name'] ||
        array_map('strtolower',$columns($lines[0]))!==array_slice($headers,1)) return false;
    $answers=$seen=[];
    foreach (array_slice($rows,1,null,true) as $i=>$row) {
        $isotope=stemStudioIsotopeKey($row[0]);
        if (!$isotope || $isotope['style']!=='superscript' || $isotope['number']===null || $isotope['charge']!=='') return false;
        $z=$isotope['element']['number'];
        $mass=$isotope['mass'];
        $name=strtolower($isotope['element']['name']).'-'.$mass;
        $values=$columns($lines[$i]);
        if (isset($seen[$name]) || array_map('strtolower',$values)!==
            [(string)$z,(string)$mass,(string)$z,(string)$z,(string)($mass-$z),$name]) return false;
        $seen[$name]=true;
        array_push($answers,...$values);
    }
    $filled=stemStudioTableFromAnswers($table,$answers);
    if (!$filled) return false;
    // Keep essential reference illustrations. An exact duplicate of the
    // response grid is redundant now that the grid itself accepts answers.
    if (($q['diagram']['source']??'')==='geometry-diagram') {
        require_once __DIR__.'/worksheetdrawing.php';
        $grid=stemStudioTableDrawing($q['prompt']);
        if ($grid && $grid['params']===($q['diagram']['params']??null)) unset($q['diagram']);
    }
    $q['type']='table';
    $q['prompt']=$table['directions'];
    $q['table']=['rows'=>$filled];
    unset($q['referenceKey']);
    stemStudioPrepareResponseTable($q);
    return true;
}

// A continuation can lose both the preceding directions and the key.
// Separate only an uninterrupted run of distinct chemistry quantities.
// Supply neither a guessed operation nor a guessed grading key.
function stemStudioRecoverContinuedQuantities(array &$q): bool {
    if (trim($q['referenceKey']??'')!=='' || isset($q['diagram']) || !empty($q['figure'])) return false;
    $lines=preg_split('/\R/u',trim($q['prompt']));
    $count=count($lines);
    if ($count<3 || $count>8) return false;
    $seen=$parts=[];
    $cents=$q['points']*100;
    foreach ($lines as $i=>$line) {
        if (!preg_match('/^([b-z])([.)])\h+(.+?)\h+of\h+([A-Za-z0-9₀-₉()]+)$/uD',trim($line),$m) ||
            stemStudioFormulaMass($m[4])===null) return false;
        if (!$i) [$start,$delimiter]=[ord($m[1]),$m[2]];
        if (ord($m[1])!==$start+$i || $m[2]!==$delimiter) return false;
        $given=stemStudioLetteredNotation($m[3]);
        if (!preg_match('/^(.+?)\h+(molecules|atoms|formula units|mol|moles|g|kg)$/uD',$given,$value)) return false;
        $amount=$value[1];
        if (preg_match('/^\d{1,3}(?:\h\d{3}){1,3}$/uD',$amount)) $amount=preg_replace('/\h/u','',$amount);
        $number=stemStudioLetteredQuantity($amount);
        if (!$number || $number['unit']!=='' || (float)$number['number']<=0) return false;
        $key=(float)$number['number'].' '.$value[2].' '.$m[4];
        if (isset($seen[$key])) return false;
        $seen[$key]=true;
        $parts[]=['type'=>'essay','prompt'=>trim($line),'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
    }
    $q['type']='multipart';
    $q['prompt']='';
    $q['parts']=$parts;
    return true;
}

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
        !is_string($q['prompt']??null) || (isset($q['referenceKey']) && !is_string($q['referenceKey']))) return;
    foreach (array_keys($q) as $field) {
        if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return;
    }
    if (stemStudioMergedWorksheetNeedsReview($q)) {
        if (str_contains($q['prompt'],'|')) {
            $warning=stemStudioRecoverIsotopeGrid($q) ?
                _('Check the matched isotope rows and point total before assigning.') :
                _('Check the isotope table against the worksheet. The rows and answers could not all be matched.');
        } else {
            $warning=stemStudioRecoverContinuedQuantities($q) ?
                _('Add the missing directions from the previous page and check the point values for each part.') :
                _('Check this continuation against the previous page. Confirm the directions, parts and answers.');
        }
        if (!str_contains($q['sourceWarning']??'',$warning))
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
        unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
        stemStudioUpdateVerification($q);
        return;
    }
    if (!isset($q['referenceKey'])) return;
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
    // Directions that cover every item make a question mark unnecessary. The
    // one-to-one labelled key below shows these are tasks, not answer options.
    $each=!$quantities && !$examples &&
        preg_match('/\b(?:each of (?:the following|these)|(?:for|in) each)\b/iu',$intro) &&
        !preg_match('/\b(?:which|match|order|rank|arrange|sort|put|one of|only|any)\b/iu',$intro);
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
        } elseif ($each ? $gap : !str_contains($task[2],'?')) return;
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
