<?php
// One printed task can have several labelled answer blanks (Formula ___,
// Molar mass ___, A. ___ ... G. ___) or ask for two named quantities
// ("find the volume and surface area"). The writer sometimes returns one
// essay with a combined key. Split it into one part per blank only when every
// blank finds exactly one line or clause of that key with the same label.
// Never infer an answer, and never split on a partial match.

const STEM_STUDIO_BLANK='/_{2,}|\[blank\]/iu';

// Labels only. LaTeX and plain spellings of the same printed label must
// compare equal; the student's prompt is never rewritten.
function stemStudioBlankNotation(string $text): string {
    $text=preg_replace(['/\\\\[()\[\]]/','/\$([^$\r\n]*)\$/','/\^\{?\\\\circ\}?|\\\\circ\b/'],['','$1','°'],$text);
    $text=strtr($text,['\\angle'=>'∠','\\triangle'=>'△','\\sum'=>'Σ','\\Sigma'=>'Σ','∑'=>'Σ','\\mu'=>'µ','\\Omega'=>'Ω']);
    return preg_replace(['/∠\h+/u','/\bm\h+(?=∠)/u'],['∠','m'],$text);
}

// One printed line can hold several blanks: "F_N = ___; F_g = ___" or
// "p = ___ kg m/s q = ___". Cut between two blanks only at a comma, a
// semicolon or the next "label =". Return null if any piece stays unclear.
function stemStudioBlankSegments(string $line): ?array {
    require_once __DIR__.'/worksheetresponseplan.php';
    $segments=[];
    foreach (preg_split('/\h{2,}|\t/u',$line) as $chunk) {
        preg_match_all(STEM_STUDIO_BLANK,$chunk,$blanks,PREG_OFFSET_CAPTURE);
        if (count($blanks[0])<1) return null;
        $start=0;
        for ($i=1;$i<count($blanks[0]);$i++) {
            $from=$blanks[0][$i-1][1]+strlen($blanks[0][$i-1][0]);
            $between=substr($chunk,$from,$blanks[0][$i][1]-$from);
            // LaTeX thin spaces are not separators.
            if (preg_match('/^([^;,]*?)(?<!\\\\)[;,]\h*(?=[^;,]*[\p{L}#∠])/u',$between,$m)) $cut=[strlen($m[1]),strlen($m[0])];
            elseif (preg_match('~^(\h*(?:'.stemStudioUnitSymbols().')?)\h+(?=[^\h=][^=]{0,40}=\h*$)~u',$between,$m)) $cut=[strlen($m[1]),strlen($m[0])];
            else return null;
            $segments[]=trim(substr($chunk,$start,$from+$cut[0]-$start));
            $start=$from+$cut[1];
        }
        $segments[]=trim(substr($chunk,$start));
    }
    return $segments;
}

// Key clauses. "Masses per mole: N = 28.02 g; H = 8.064 g" yields the
// clauses "N = ..." and "H = ..." under the heading "Masses per mole".
function stemStudioBlankKeyEntries(string $key,bool $commas=false): array {
    $entries=[];
    foreach (preg_split('/\R/u',trim(strtr($key,['∑'=>'Σ']))) as $line) {
        $line=trim($line);
        if ($line==='') continue;
        $heading='';
        $rest=$line;
        if (preg_match('/^([^:=;]{1,40}):\h*(.*)$/uD',$line,$m)) [$heading,$rest]=[trim($m[1]),$m[2]];
        // With a comma list on the page, "a = 2, v = 4" holds two clauses.
        // A comma inside one value does not.
        foreach (preg_split($commas?'/;\h*|,\h+(?=(?:m?∠)?[\p{L}\d_#]{1,8}\h*=)/u':'/;\h*/u',$rest) as $j=>$clause) {
            $clause=trim($clause);
            if ($clause==='') continue;
            $full=$j===0 && $heading!=='' ? $heading.': '.$clause : $clause;
            $entries[]=['full'=>$full,'bare'=>$clause,'heading'=>$heading];
        }
    }
    return $entries;
}

// The answer is the final result of a worked line (after its last = or ≈).
function stemStudioBlankValue(string $text): string {
    $cut=max(strrpos($text,'=')===false?-1:strrpos($text,'=')+1, strrpos($text,'≈')===false?-1:strrpos($text,'≈')+strlen('≈'));
    if ($cut>=0) $text=substr($text,$cut);
    return rtrim(trim($text),'.');
}

// A printed answer line can be just a label and an equals sign, with the
// space after it as the blank: "ΣF =", "\\(m =\\)". Return that label.
function stemStudioEqualsLabel(string $line): ?string {
    $text=trim($line);
    if (str_starts_with($text,'\\(') && str_ends_with($text,'\\)')) $text=trim(substr($text,2,-2));
    $text=strtr($text,['\\sum'=>'Σ','∑'=>'Σ','\\Sigma'=>'Σ']);
    $text=preg_replace('/(?<=Σ)\h+/u','',$text);
    if (!preg_match('/^([\p{L}Σ%][\p{L}\d %_]{0,19}?)\h*=$/uD',$text,$m)) return null;
    return trim($m[1]);
}

function stemStudioBlankMatch(array $patterns,array $entries,array &$used): ?string {
    $found=null;
    foreach ($entries as $k=>$entry) {
        foreach ($patterns as [$regex,$field,$needsMass]) {
            if ($needsMass && !preg_match('/\bmass/iu',$entry['heading'])) continue;
            if (!preg_match($regex,$entry[$field],$m)) continue;
            if ($found!==null && $found[0]!==$k) return null; // Ambiguous: two clauses fit.
            $found=[$k,trim($m[1])];
            break;
        }
    }
    if ($found===null || isset($used[$found[0]])) return null;
    $used[$found[0]]=true;
    $value=stemStudioBlankValue($found[1]);
    return $value==='' || preg_match(STEM_STUDIO_BLANK,$value) ? null : $value;
}

// Return [intro, [[prompt, key], ...]] or null.
function stemStudioBlankSlots(string $prompt,string $key): ?array {
    // A key that says it has no values cannot supply one to any blank.
    if (preg_match('/\b(?:cannot (?:be )?(?:determined?|found|calculated)|(?:not enough|insufficient) information)\b/iu',$key)) return null;
    $intro=[];
    $slots=[];
    $context=[];
    foreach (preg_split('/\R/u',trim($prompt)) as $line) {
        if (!preg_match(STEM_STUDIO_BLANK,$line) && ($label=stemStudioEqualsLabel($line))!==null) {
            $slots[]=[trim(implode("\n",[...$context,trim($line)])),$label,'',true];
            $context=[];
            continue;
        }
        if (!preg_match(STEM_STUDIO_BLANK,$line)) {
            // Keep directions between rows with the next response instead
            // of moving every sample heading above the first blank.
            if (!$slots) $intro[]=$line;
            else $context[]=$line;
            continue;
        }
        $segments=stemStudioBlankSegments(trim($line));
        if ($segments===null) return null;
        foreach ($segments as $segment) {
            if (preg_match_all(STEM_STUDIO_BLANK,$segment)!==1) return null;
            [$before,$after]=array_map('trim',preg_split(STEM_STUDIO_BLANK,$segment,2));
            if ($before==='' && $after==='') return null;
            $slots[]=[trim(implode("\n",[...$context,$segment])),$before,$after,false];
            $context=[];
        }
    }
    // Studio allows at most 12 written parts in one question.
    if (count($slots)<2 || count($slots)>12) return null;
    if ($context) $slots[count($slots)-1][0].="\n".implode("\n",$context);
    $labels=array_map(fn($s)=>mb_strtolower($s[1].'|'.$s[2]),$slots);
    if (count(array_unique($labels))!==count($labels)) return null;
    $entries=stemStudioBlankKeyEntries(stemStudioBlankNotation($key),
        (bool)preg_match('/(?:_{2,}|\[blank\])[^\r\n,;_]{0,20},\h/u',$prompt));
    $used=[];
    $parts=[];
    foreach ($slots as [$segment,$before,$after,$equals]) {
        $before=trim(stemStudioBlankNotation($before));
        $after=trim(stemStudioBlankNotation($after));
        // "#___ = crest": the name follows the blank, and the key may give
        // either side first. The blank takes the other side.
        if (in_array($before,['','#'],true) && preg_match('/^=\h*(.+?)\.?$/uD',$after,$m)) {
            $name=preg_replace('/\h+/u','\h+',preg_quote($m[1],'/'));
            $value=stemStudioBlankMatch([['/^#?\h*([^=:\s]{1,12})\h*=\h*'.$name.'\.?$/iuD','full',false],
                ['/^'.$name.'(?![\p{L}\d])\h*[:=]\h*#?\h*([^=:]{1,40}?)\.?$/iuD','full',false]],$entries,$used);
            if ($value===null) return null;
            $parts[]=[$segment,$value];
            continue;
        }
        $b=preg_replace('/\h+/u','\h+',preg_quote(rtrim($before,":= \t"),'/'));
        $a=preg_replace('/\h+/u','\h+',preg_quote($after,'/'));
        // The label must end there: %N never matches %Na.
        $sep=$equals ? '(?![\p{L}\d])\h*=\h*' : '(?![\p{L}\d])\h*[:=]?\h*';
        if ($before!=='' && $after!=='') $regex='/^'.$b.$sep.'(.+?)\h*'.$a.'\.?$/iuD';
        elseif ($before!=='') $regex='/^'.$b.$sep.'(.+)$/iuD';
        else $regex='/^(.+?)\h+'.$a.'\.?$/iuD';
        $patterns=[[$regex,'full',false],[$regex,'bare',false]];
        // "Mass of N ___" is keyed as "N = ..." under a heading about mass.
        if ($after==='' && preg_match('/^mass(?:es)?\h+of\h+(.+?)\h*[:=]?$/iuD',$before,$m)) {
            $patterns[]=['/^'.preg_quote(trim($m[1]),'/').'(?![\p{L}\d])\h*[:=]\h*(.+)$/uD','bare',true];
        }
        $value=stemStudioBlankMatch($patterns,$entries,$used);
        if ($value===null) return null;
        $parts[]=[$segment,$value];
    }
    return [trim(implode("\n",$intro)),$parts];
}

// "Find the volume and surface area ..." with a key giving each by name.
function stemStudioNamedQuantities(string $prompt,string $key): ?array {
    if (preg_match(STEM_STUDIO_BLANK,$prompt) ||
        !preg_match('/\b(find|calculate|determine|compute)\h+(?:the\h+)?([a-z][a-z ,]{2,80}?)\h+(?:for|of|in|on|from|when|if)\b/iu',$prompt,$m)) return null;
    $names=preg_split('/\h*,\h*(?:and\h+)?(?:the\h+)?|\h+and\h+(?:the\h+)?/iu',trim($m[2]));
    $names=array_values(array_filter(array_map('trim',$names),fn($n)=>$n!==''));
    if (count($names)<2 || count($names)>4 || count(array_unique(array_map('mb_strtolower',$names)))!==count($names)) return null;
    foreach ($names as $name) if (str_word_count($name)>3) return null;
    $entries=stemStudioBlankKeyEntries($key);
    $used=[];
    $parts=[];
    foreach ($names as $name) {
        $regex='/^'.preg_replace('/\h+/u','\h+',preg_quote($name,'/')).'(?![\p{L}\d])\h*[:=]\h*(.+)$/iuD';
        $value=stemStudioBlankMatch([[$regex,'full',false],[$regex,'bare',false]],$entries,$used);
        if ($value===null) return null;
        $parts[]=[ucfirst(strtolower($m[1])).' the '.$name.'.',$value];
    }
    return [trim($prompt),$parts];
}

function stemStudioSplitLabelledBlanks(array &$q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' || !empty($q['approved']) ||
        !empty($q['parts']) || !empty($q['variants']) ||
        array_intersect(array_keys($q),['rubric','table','tableCells','bestOf','pin','tolerance','sigfigs','units','number','blankanswer']) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        !is_string($q['prompt']??null) || !is_string($q['referenceKey']??null) || trim($q['referenceKey'])==='' ||
        mb_strlen($q['prompt'])>3000 || mb_strlen($q['referenceKey'])>4000) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    // A prompt that sets its own weights or response count needs a teacher.
    if (preg_match('/\b(?:choose|select|pick|circle|optional|either|bonus|extra credit|true or false|'.
        '(?:any|answer|complete|attempt|solve|do) (?:(?:only|at least) )?(?:one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|\d+)|'.
        '\d+\s*(?:pts?|points?|marks?))\b/iu',preg_replace('/\s+/u',' ',$q['prompt']))) return false;
    // A specialized recovery owns its shape. If it recognized this task but
    // held it (for example an inconsistent composition key), keep it whole.
    foreach (['stemStudioCompositionNeedsReview','stemStudioPrismNeedsReview','stemStudioDecayNeedsReview',
        'stemStudioForcesNeedsReview','stemStudioForceBlanksNeedsReview','stemStudioCircuitsNeedsReview','stemStudioWavesNeedsReview',
        'stemStudioListNeedsReview','stemStudioDensityNeedsReview','stemStudioBankPartsNeedsReview'] as $owner) {
        if (function_exists($owner) && $owner($q)) return false;
    }
    if (str_contains($q['prompt'],'|')) return stemStudioRecoverKeyedTable($q);
    $split=stemStudioBlankSlots($q['prompt'],$q['referenceKey']) ?? stemStudioNamedQuantities($q['prompt'],$q['referenceKey']);
    if (!$split) return false;
    [$intro,$found]=$split;
    if (mb_strlen($intro)>2000) return false;
    $count=count($found);
    $cents=$q['points']*100;
    $parts=[];
    foreach ($found as $i=>[$prompt,$value]) {
        if (mb_strlen($prompt)>2000) return false;
        $parts[]=['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$value,
            'points'=>(intdiv($cents,$count)+($i<$cents%$count?1:0))/100];
    }
    $q['type']='multipart';
    $q['prompt']=$intro;
    $q['parts']=$parts;
    // Only the short results belong in the individual keys. Keep the
    // original teacher reference for worked steps and grading exceptions.
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $warning=_('Each answer blank is now its own part, keyed from the matching line of the original answer. Check each part and its point value against the worksheet before approving.');
    if (!str_contains($q['sourceWarning']??'',$warning)) $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    stemStudioUpdateVerification($q);
    return true;
}

// A printed table with blank cells can arrive as one essay whose key lists one
// line per blank, in row order, with an empty line for a box left unmarked.
// Rebuild the native table only when the line count matches the blanks
// exactly. Columns where each row has exactly one X (Sink? / Float?) become
// choice cells: X or — (left blank). Any other empty line means no answer.
function stemStudioRecoverKeyedTable(array &$q): bool {
    $table=stemStudioPromptTable($q['prompt']);
    if (!$table || count($table['blanks'])<2 || isset($q['qid']) || isset($q['hintNotes'])) return false;
    // A prior whole-essay check cannot resolve a conflicting row or a
    // missing mark. Retain the original response and key for manual review.
    $hold=static function () use (&$q): bool {
        if (empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']) && !isset($q['answerCheck'])) return false;
        unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
        $warning=_('Check the table against the original. The answer lines could not be matched safely to all rows and columns.');
        if (!str_contains($q['sourceWarning']??'',$warning)) $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
        stemStudioUpdateVerification($q);
        return false;
    };
    if (preg_match(STEM_STUDIO_BLANK,$table['directions'])) return $hold();
    $lines=array_map('trim',preg_split('/\R/u',rtrim($q['referenceKey'])));
    // Never take a pipe-delimited header or even a single row as
    // one literal key. Keep clear single-answer mathematical notation.
    foreach ($lines as $line) {
        if (str_contains($line,'|') && !preg_match('/^(?:\|(?=\h*[^|\s])[^|]+\|(?:\h*[+−*-]\h*\d+(?:\.\d+)?)?|P\([^()|]+\|[^()|]+\))$/uD',$line)) return $hold();
    }
    // A trailing unmarked box loses its empty line when the key is trimmed.
    // Restore empties only within the last row; the mark check below decides.
    $last=end($table['blanks'])[0];
    $tail=count(array_filter($table['blanks'],fn($b)=>$b[0]===$last));
    $missing=count($table['blanks'])-count($lines);
    if ($missing>0 && $missing<$tail) $lines=array_merge($lines,array_fill(0,$missing,''));
    if (count($lines)!==count($table['blanks'])) return $hold();
    $mark=static fn(string $v): bool => (bool)preg_match('/^(?:x|✓|✔)$/iuD',$v);
    $byColumn=[];
    foreach ($table['blanks'] as $i=>[$r,$c]) $byColumn[$c][$r]=$lines[$i];
    $marks=[];
    foreach ($byColumn as $c=>$values) {
        if (count($values)>1 && !array_filter($values,fn($v)=>$v!=='' && !$mark($v))) $marks[]=$c;
    }
    // A column of missing answers is indistinguishable from a column
    // nobody marked. Require explicit instructions and evidence in each.
    if ($marks) {
        if (count($marks)<2 || !preg_match('/\b(?:place|put|write|mark|enter)\s+(?:(?:an?|one|the)\s+)?(?:[xX]\b|[✓✔]|check\s*mark\b)/iu',$table['directions']))
            return $hold();
        foreach ($marks as $c) if (!array_filter($byColumn[$c],$mark)) return $hold();
    }
    foreach (array_unique(array_column($table['blanks'],0)) as $r) {
        $present=$hits=0;
        foreach ($marks as $c) {
            if (!array_key_exists($r,$byColumn[$c])) continue;
            $present++;
            $hits+=$mark($byColumn[$c][$r]);
        }
        if ($marks && ($present!==count($marks) || $hits!==1)) return $hold();
    }
    // A key line can repeat its row's given or the column name before the
    // answer ("AsF₃: arsenic trifluoride", "Sink: Brick, Aluminum").
    // Preserve case in row identifiers such as CO and Co. A label must
    // identify this row or this column uniquely. Never strip an unmatched
    // label or keep it as a literal answer in a different cell.
    $norm=static fn(string $v): string => preg_replace('/\s+/u',' ',trim($v));
    $givenRows=[];
    foreach ($table['rows'] as $r=>$row) {
        if (!$r) continue;
        foreach ($row as $v) {
            if ($v!=='' && !preg_match('/^(?:[A-Za-z0-9]{1,3}[.)]\h*)?(?:_{2,}|\[blank\])$/iuD',$v))
                $givenRows[$norm($v)][$r]=true;
        }
    }
    foreach ($table['blanks'] as $i=>[$r,$c]) {
        if (!str_contains($lines[$i],':')) continue;
        if (!preg_match('/^([^:]{1,120}):\h*(\S.*)$/uD',$lines[$i],$m)) return $hold();
        $label=$norm($m[1]);
        if ($label==='' || str_contains($m[2],':')) return $hold();
        $rows=$givenRows[$label]??[];
        if ($rows) {
            if (count($rows)!==1 || !isset($rows[$r])) return $hold();
        } else {
            $matching=[];
            $ignoreCase=preg_match('/^[A-Za-z]{4,}$/D',$label)?'i':'';
            foreach ($table['rows'][0] as $col=>$header) {
                if (preg_match('/(?:^|\W)'.preg_quote($label,'/').'(?:\W|$)/u'.$ignoreCase,$norm($header))) $matching[]=$col;
            }
            if ($matching!==[$c]) return $hold();
        }
        $lines[$i]=trim($m[2]);
    }
    require_once __DIR__.'/worksheetcellkeys.php';
    $answers=[];
    foreach ($table['blanks'] as $i=>[$r,$c]) {
        // Older drafts may contain one serialized cell address per line.
        // Keep the original reference available for manual review.
        if (stemStudioCellAddressText($lines[$i])) return $hold();
        if (in_array($c,$marks,true)) $answers[]='X';
        elseif ($lines[$i]==='') return $hold();
        else $answers[]=$lines[$i];
    }
    $rows=stemStudioTableFromAnswers($table,$answers);
    if (!$rows) return false;
    foreach ($table['blanks'] as $i=>[$r,$c]) {
        if (in_array($c,$marks,true)) $rows[$r][$c]=['answer'=>$mark($lines[$i])?'X':'—','options'=>['X','—']];
    }
    // An exact redraw of the response grid is redundant once the grid accepts answers.
    if (($q['diagram']['source']??'')==='geometry-diagram') {
        require_once __DIR__.'/worksheetdrawing.php';
        $grid=stemStudioTableDrawing($q['prompt']);
        if ($grid && $grid['params']===($q['diagram']['params']??null)) unset($q['diagram']);
    }
    $q['type']='table';
    $q['prompt']=$table['directions'];
    $q['table']=['rows'=>$rows];
    unset($q['referenceKey'],$q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    $warning=_('Each blank cell now holds the matching line of the original answer. Check every cell, the X or — columns, and how credit is shared before approving.');
    if (!str_contains($q['sourceWarning']??'',$warning)) $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    stemStudioPrepareResponseTable($q);
    stemStudioUpdateVerification($q);
    return true;
}

// Several imported questions can share one diagram and one prompt, differing
// only by the printed label in the teacher title ("Page 1 · 8"). Students do
// not see that title, so put each label on its own blank.
function stemStudioLabelSiblings(array &$questions): void {
    $groups=[];
    foreach ($questions as $i=>$q) {
        if (empty($q['worksheetImport']) || !is_string($q['prompt']??null) ||
            !is_string($q['diagram']['id']??null) || $q['diagram']['id']==='') continue;
        // A word-bank set the printed-label restore recognized stays with it,
        // including groups it left whole for a teacher.
        if (function_exists('stemStudioPrintedBank') && stemStudioPrintedBank($q)) continue;
        $prompt=rtrim($q['prompt']);
        if (mb_strlen($prompt)>1995 || !preg_match('/\b(?:label|identify|name)\b/iu',$prompt) ||
            preg_match_all(STEM_STUDIO_BLANK,$prompt)!==1 || !preg_match('/\R\h*(?:_{2,}|\[blank\])$/iuD',$prompt)) continue;
        $group=serialize([$q['sourceLabel']??null,$q['sourcePage']??null,$q['diagram']['id'],$prompt]);
        $groups[$group][]=$i;
    }
    foreach ($groups as $indices) {
        $count=count($indices);
        if ($count<2 || $count>26) continue;
        $labels=[];
        $prefix=null;
        foreach ($indices as $i) {
            $q=$questions[$i];
            if (($q['type']??null)!=='essay' || !empty($q['approved']) || !is_string($q['title']??null) ||
                array_intersect_key($q,array_flip(['parts','rubric','variants','pin','table','tableCells','bestOf','qid',
                    'hintNotes','figure','blankanswer','number','units','tolerance','sigfigs'])) ||
                !preg_match('/^(.+ · )([1-9]\d?|[A-Za-z])$/uD',$q['title'],$m) ||
                ($prefix!==null && $prefix!==$m[1]) || in_array($m[2],$labels,true)) continue 2;
            $prefix=$m[1];
            $labels[$i]=$m[2];
        }
        // Keep a mixed numbering scheme or a duplicate letter with the teacher.
        if (count(array_unique(array_map('strtoupper',$labels)))!==$count ||
            (array_filter($labels,'ctype_digit') && count(array_filter($labels,'ctype_digit'))!==$count)) continue;
        foreach ($labels as $i=>$label) {
            $questions[$i]['prompt']=preg_replace('/(_{2,}|\[blank\])$/iuD',$label.'. $1',rtrim($questions[$i]['prompt']));
            unset($questions[$i]['answerCheck'],$questions[$i]['answerSeal'],$questions[$i]['sourceCheck']);
            $warning=_('Several questions shared the same text and diagram, so each now names its printed label. Check that every label matches the diagram before approving.');
            if (!str_contains($questions[$i]['sourceWarning']??'',$warning))
                $questions[$i]['sourceWarning']=trim(($questions[$i]['sourceWarning']??'').' '.$warning);
            stemStudioUpdateVerification($questions[$i]);
        }
    }
}
