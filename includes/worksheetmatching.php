<?php
// A reader can put matching blanks in the heading or in the corresponding
// parts. Keep one complete consecutive list. The page comparison must
// still confirm every term, option, field and point value.
function stemStudioInventoryMatchList(array $row): array {
    $parts=$row['parts']??null;
    $fields=$row['responses']??null;
    if (($row['kind']??null)!=='none' || ($row['owner']??null)!==0 || ($row['box']??null)!==[] ||
        !is_array($parts) || !array_is_list($parts) || ($n=count($parts))<2 || $n>10 ||
        !is_array($fields) || !array_is_list($fields) || count($fields)!==$n ||
        !is_string($row['prompt']??null) || strlen($row['prompt'])>4000 ||
        !is_string($row['directions']??null) || !str_starts_with(trim($row['prompt']),'Match ')) return $row;
    $lines=array_map('trim',preg_split('/\R/u',trim($row['prompt'])));
    $ask=array_shift($lines);
    if (!preg_match('/^Match each [^\r\n_]{2,160}\.$/iuD',$ask) ||
        preg_match('/\b(?:explain|justify|repeat|reuse|more than once|all that|give reasons|show work)\b/iu',
            $row['directions']."\n".$ask)) return $row;
    $duplicate=in_array(count($lines),[2*$n,2*$n+1],true);
    if (!$duplicate && !in_array(count($lines),[$n,$n+1],true)) return $row;
    $terms=$options=[];
    foreach ($parts as $i=>$term) {
        if (!is_string($term) || !preg_match('/^'.($duplicate?'':'_{2,}\h+').chr(97+$i).'\. ([^_\r\n]{1,120})$/uD',$term,$m) ||
            ($fields[$i]['kind']??null)!=='label' || ($fields[$i]['box']??null)!==[] ||
            ($duplicate && !preg_match('/^_{2,}\h+'.preg_quote($term,'/').'$/uD',$lines[$i]))) return $row;
        $terms[]=mb_strtolower($m[1]);
    }
    $bank=$duplicate?array_slice($lines,$n):$lines;
    foreach ($bank as $i=>$line) {
        if (!preg_match('/^'.chr(65+$i).'\. ([^_\r\n]{1,180})$/uD',$line,$m)) return $row;
        $options[]=mb_strtolower($m[1]);
    }
    if (count(array_unique($terms))!==$n || count(array_unique($options))!==count($options)) return $row;
    $row['prompt']=$ask."\n"._('Write the matching letter for each item.')."\n".implode("\n",$bank);
    return $row;
}

// A page reader can repeat the complete matching bank beside every
// individual term. Keep the bank in print order. Propose only the
// letter of a unique, verbatim description, never a position or guess.
function stemStudioInventoryMatchLetter(array $q,string $answer): ?array {
    if (($q['type']??null)!=='essay' || !empty($q['approved']) || !empty($q['sourceWarning']) ||
        array_intersect(array_keys($q),['qid','diagram','figure','variants','parts','referenceKey','answerSeal',
            'answerCheck','missingImage','rubric','pin','blankanswer','tableCells','correct']) ||
        !stemStudioAuditedField($q,0,'label') || !stemStudioPageConfirmed($q) ||
        count($q['responseLayout']['fields'])!==1 || ($q['responseLayout']['owner']??null)!==0 ||
        ($q['responseLayout']['figureBox']??null)!==[] || ($q['responseLayout']['fields'][0]['box']??null)!==[] ||
        !is_string($q['prompt']??null) || mb_strlen($q['prompt'])>1800 ||
        !preg_match('/^((?:Part [A-Z]\h+Matching\R)?Match each (?:description|definition) in Column B '.
            'to the correct term in Column A\.?)\R(_{2,}\h+[\pL][\pL\h\x27’-]{0,70}\R{1,2}Column B\R)(.+)$/suD',
            trim($q['prompt']),$m)) return null;
    if (preg_match('/\b(?:and|or|both|each|except|explain|justify|select|choose)\b/iu',$m[2])) return null;
    $lines=preg_split('/\R/u',$m[3]);
    if (count($lines)<2 || count($lines)>10) return null;
    $bank=[];
    $letter=null;
    foreach ($lines as $i=>$line) {
        if (!preg_match('/^('.chr(97+$i).')\.\h+(\pL[\pL\pN\h\x27’(),.-]{2,179})$/uD',$line,$choice) ||
            preg_match('/\b(?:above|below|all of|none of|either|or|except|column [ab]|choose|write|explain)\b/iu',$choice[2]) ||
            preg_match('/\h[a-z]\.\h/iu',$choice[2])) return null;
        $key=mb_strtolower(rtrim(trim($choice[2]),'.'));
        if (isset($bank[$key])) return null;
        $bank[$key]=true;
        if ($answer===$line || $answer===$choice[2]) $letter=$choice[1];
    }
    if ($letter===null) return null;
    $q['prompt']=$m[1]."\n"._('Write the matching letter in the blank.')."\n".$m[2].$m[3];
    $q['type']='string';
    $q['blankanswer']=$letter;
    $q['blankalt1']=$q['blankalt2']='';
    if (!stemStudioCheckableFields($q) || !stemStudioSourceReady($q)) return null;
    stemStudioUpdateVerification($q);
    return $q;
}

// A letter blank next to a numbered term is not an empty data grid.
// Parse both columns from a single physical page, independently of the
// conversion. Reject gaps, continuations into another exercise, re-used
// terms, and phrases whose printed letters are not explicit.
function stemStudioPrintedMatches(string $text): ?array {
    if (strlen($text)>32000 || str_contains($text,"\t") ||
        !preg_match('/\b(Match the terms in Column I with the (?:phrases|definitions) in Column II\.\s+'.
            'Write the letter of the correct (?:phrase|definition) in\s+the blank at the left\.)\s*\R'.
            '(\h*)(Column I\h{3,})Column II\h*$/imu',$text,$m,PREG_OFFSET_CAPTURE)) return null;
    $directions=preg_replace('/\s+/u',' ',$m[1][0]);
    $indent=mb_strlen($m[2][0]);
    $split=mb_strlen($m[3][0]);
    if ($split<13 || $indent+$split>200) return null;
    $lines=preg_split('/\R/u',substr($text,$m[0][1]+strlen($m[0][0])));
    $terms=$bank=[];
    foreach ($lines as $line) {
        if (!trim($line)) continue;
        $left=trim(mb_substr($line,$indent,$split));
        $right=rtrim(mb_substr($line,$indent+$split));
        if ($left==='' && count($terms)===count($bank) && preg_match('/^\h{10,}Copyright\b/iu',$right)) break;
        if ($left==='' && $right==='') {
            if ($terms && count($terms)===count($bank)) break;
            continue;
        }
        if ($left!=='') {
            if (!preg_match('/^([1-9]\d?)\.\h+([\pL][\pL -]{0,59})$/uD',$left,$a)) {
                if (count($terms)!==count($bank) || !preg_match('/^\d+\. /',$left)) return null;
                break;
            }
            $n=(int)$a[1];
            if ($terms && $n!==array_key_last($terms)+1) return null;
            $terms[$n]=$a[2];
        }
        if ($right!=='') {
            if (preg_match('/^([a-z])\.\h+(.+)$/D',$right,$a)) {
                if ($a[1]!==chr(97+count($bank))) return null;
                $bank[$a[1]]=$a[2];
            } elseif ($bank && preg_match('/^\h{2,6}([\pL][\pL ,.()\'-]*)$/uD',$right,$a)) {
                $bank[array_key_last($bank)].=' '.$a[1];
            } else return null;
        }
        if (max(count($terms),count($bank))>12) return null;
    }
    if (count($terms)<3 || count($terms)!==count($bank)) return null;
    foreach ($bank as $label=>$value) {
        if (!preg_match('/^[\pL][\pL ,.()\'-]{1,199}$/uD',$value)) return null;
        $bank[$label]=preg_replace('/\h+/u',' ',$value);
    }
    foreach ([$terms,$bank] as $list)
        if (count(array_unique(array_map('mb_strtolower',$list)))!==count($terms)) return null;
    return compact('directions','terms','bank')+['printed'=>$m[1][0]];
}

// Never guess a letter from the order of a model-generated list. Every
// unkeyed card, term, bank entry and independently printed letter must
// agree. Only a bijection of exact, proposed phrases is eligible. The
// field solver and page reviewer must still check the new student form.
function stemStudioRestoreMatchLetters(array &$draft,array $page,array $printed): array {
    $sources=array_column($page['items']??[],null,'question_index');
    if (count($sources)!==count($page['items']??[]) || count($sources)!==count($page['questions']??[]) ||
        count($sources)!==count($draft['questions']??[])) return [];
    $bank=$printed['bank'];
    $phrases=array_values($bank);
    $terms=$printed['terms'];
    $direction=$printed['directions'];
    $letters='';
    foreach ($bank as $key=>$value) $letters.="\n$key. $value";
    $proposed=$seen=[];
    foreach ($sources as $i=>$source) {
        $n=$source['number']??null;
        if (!is_int($n) || !isset($terms[$n])) continue;
        $raw=$page['questions'][$i]??[];
        $q=$draft['questions'][$i]??[];
        $options=$raw['kind']['Mc']['answers']??[];
        $stem=$direction."\n\n".$terms[$n];
        if (isset($seen[$n]) || ($source['label']??null)!==(string)$n || ($source['status']??null)!=='saved' ||
            ($source['figure']??null)!=='none' || !empty($source['reason']) || !empty($source['figure_review']) ||
            ($source['directions']['origin']??null)!=='printed_on_page' ||
            ($source['directions']['text']??null)!==$direction || ($raw['stem']??null)!==$stem ||
            count($options)!==count($bank) || array_column($options,'text')!==$phrases ||
            array_filter($options,static fn($o)=>!empty($o['correct']) || !empty($o['image']) || !empty($o['figure'])) ||
            ($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
            !empty($q['verified']) || !empty($q['answerVerified']) || !empty($q['sourceWarning']) ||
            ($q['sourcePage']??null)!==($page['page']??null) || ($q['prompt']??null)!==$stem."\n".implode("\n",$phrases) ||
            array_intersect(array_keys($q),['qid','diagram','figure','missingImage','parts','responseLayout','variants',
                'sourceCheck','answerCheck','answerSeal','rubric','sourcePointsReview','pin','tableCells','number','expression']) ||
            ($answer=array_search($q['referenceKey']??null,$bank,true))===false || in_array($answer,$seen,true)) return [];
        $seen[$n]=$answer;
        unset($q['referenceKey']);
        $q['prompt']=$direction."\n\nColumn I\n___ ".$terms[$n]."\n\nColumn II".$letters;
        if (mb_strlen($q['prompt'])>1900) return [];
        $q['type']='string';
        $q['blankanswer']=$answer;
        $q['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>[['kind'=>'label','box'=>[]]]];
        $q['sourceWarning']=_('Check the section directions against the original page.');
        if (!stemStudioCheckableFields($q)) return [];
        stemStudioUpdateVerification($q);
        $proposed[$i]=$q;
    }
    if (count($seen)!==count($terms)) return [];
    foreach ($proposed as $i=>$q) $draft['questions'][$i]=$q;
    return array_fill_keys(array_keys($proposed),true);
}

// A section can request work in the space provided for calculations.
// A separate, closed SI-unit bank at the end of that column has only
// letter slots. Require the task, unit symbols and absence of any further
// work area in the extracted column. Item-specific work always wins.
function stemStudioUnitMatchTask(string $stem,array $terms,array $options,array $lines,int $row,int $left): ?string {
    if (!preg_match('/(?:^|\n)Show your work in the space provided\.\n\n'.
        '(Match each (?:physical )?quantity (?:with|to) its SI unit\.(?: One unit is not used\.)?)$/iD',$stem,$m) ||
        substr_count(strtolower($stem),'show your work')!==1 ||
        stemStudioRequestsWork(str_replace($m[0],'',$stem)) ||
        !preg_match('/\bSI unit\b/i',implode(' ',$lines))) return null;
    foreach (array_slice($lines,$row+1) as $line)
        if (trim(mb_substr($line,max(0,$left-3)))!=='') return null;
    foreach ($terms as $term) if (!preg_match('/^[a-z]+(?: [a-z]+){0,2}$/iD',$term)) return null;
    foreach ($options as $symbol)
        if (!preg_match('~^(?:kg|m|s|A|K|mol|cd|Hz|N|Pa|J|W|C|V|F|Ω|T|H|Wb)(?:[²³]|[·/](?:m|s|kg|A|K|mol|N)[²³]?)*$~uD',$symbol))
            return null;
    return $m[1];
}

// A single unkeyed matching exercise may have more choices than blanks.
// A printed row establishes the two columns, never a correct pairing.
// Require the PDF text, the page reader and a complete, labelled proposal.
// The normal solution and source checks still run on the resulting parts.
function stemStudioBankFields(array $q,array $raw,string $text): ?array {
    $match=$raw['kind']['Matching']??null;
    $pairs=$match['pairs']??[];
    $bank=$match['distractors']??[];
    $stem=trim($raw['stem']??'');
    if (!is_array($pairs) || !is_array($bank) || !array_is_list($pairs) || !array_is_list($bank) ||
        ($n=count($pairs))<2 || $n>10 || count($bank)<$n || count($bank)>$n+1 ||
        ($q['type']??'')!=='essay' || empty($q['worksheetImport']) || empty($q['referenceKey']) ||
        !is_string($q['referenceKey']) || !empty($q['approved']) || !empty($q['verified']) ||
        !empty($q['answerVerified']) || !empty($q['sourceWarning']) || !empty($q['answerWarning']) ||
        !empty($raw['image']) || !empty($raw['figure']) || empty($q['points']) ||
        array_intersect(array_keys($q),['qid','diagram','figure','missingImage','parts','responseLayout',
            'variants','sourceCheck','answerCheck','answerSeal','rubric','sourcePointsReview','pin','tableCells']) ||
        !preg_match('/(?:^|\n)Match\h+[^_\n]+$/iuD',$stem) ||
        preg_match('/\b(?:justify|explain|repeat|reuse|more than once|as many|all that|give reasons)\b/i',$stem) ||
        !($shares=stemStudioShareCredit($q['points'],$n))) return null;
    $terms=$options=[];
    foreach ($pairs as $i=>$pair) {
        if (($pair['right']??null)!=='' || !preg_match('/^'.chr(97+$i).'\. ([^_\r\n]{1,120})$/uD',$pair['left']??'',$m))
            return null;
        $terms[]=$m[1];
    }
    $sorted=array_merge(array_column($pairs,'right'),$bank);
    sort($sorted);
    if ($q['prompt']!==$stem."\n".implode(', ',array_column($pairs,'left'))."\n".implode(', ',$sorted)) return null;
    // In a two-column PDF, text from an unrelated problem may run between
    // these rows, but it must stay to the left of the matching block.
    $lines=preg_split('/\R/u',$text);
    $row=$left=null;
    foreach ($bank as $i=>$entry) {
        if (!is_string($entry) || !preg_match('/^'.chr(65+$i).'\. ([^_\r\n]{1,120})$/uD',$entry,$m)) return null;
        $options[chr(65+$i)]=$m[1];
        $suffix=isset($pairs[$i])?'_{2,}\h+'.preg_quote($pairs[$i]['left'],'/').'\h{2,}':'';
        // Poppler can flatten superscript digits. Permit this only in the
        // SI unit column and verify the rendered symbol against the scan.
        $unit=preg_match('/\bSI unit\b/i',$stem) && preg_match('/[²³]/u',$entry);
        $printedEntry=preg_quote($entry,'/');
        if ($unit) $printedEntry=strtr($printedEntry,['²'=>'[²2]','³'=>'[³3]']);
        $pattern='/(?:^|\h{2,})\K'.$suffix.$printedEntry.'\h*$/uD';
        $printed=preg_grep($pattern,$lines);
        if (count($printed)!==1) return null;
        $next=array_key_first($printed);
        preg_match($pattern,$lines[$next],$pos,PREG_OFFSET_CAPTURE);
        $col=mb_strlen(substr($lines[$next],0,$pos[0][1]));
        if ($i===0) $left=$col;
        elseif ($next<=$row || ($i<$n && abs($left-$col)>2) || $col<$left-2) return null;
        if ($i) for ($j=$row+1;$j<$next;$j++) if (mb_strlen(rtrim($lines[$j]))>$left) return null;
        $row=$next;
    }
    if (count(array_unique(array_map('mb_strtolower',$terms)))!==$n ||
        count(array_unique(array_map('mb_strtolower',$options)))!==count($bank) ||
        preg_match('/(?:^|\h{2,})(?:_{2,}\h+[a-z]\.\h+|'.chr(65+count($bank)).'\.\h+)/u',$lines[$row+1]??'')) return null;
    $answers=preg_split('/\R/u',trim($q['referenceKey']));
    if (count($answers)!==count($bank)) return null;
    $parts=$used=[];
    foreach ($terms as $i=>$term) {
        if (!preg_match('/^'.chr(97+$i).'\.\h+([A-Z])\h+\((.+)\)$/uD',$answers[$i],$m) ||
            !isset($options[$m[1]]) || isset($used[$m[1]]) ||
            !in_array($m[2],[$options[$m[1]],$term.': '.$options[$m[1]]],true)) return null;
        $used[$m[1]]=true;
        $parts[]=['type'=>'string','prompt'=>$pairs[$i]['left'].' ___','blankanswer'=>$m[1],'points'=>$shares[$i]];
    }
    if (isset($answers[$n])) {
        $letter=array_key_first(array_diff_key($options,$used));
        if ($answers[$n]!=='Not used: '.$letter.' ('.$options[$letter].')' ||
            !preg_match('/\bone\b[^.\n]*\bnot used\b/i',$stem)) return null;
    }
    if (stemStudioRequestsWork($stem)) {
        $stem=stemStudioUnitMatchTask($stem,$terms,$options,$lines,$row,$left);
        if ($stem===null) return null;
    }
    unset($q['referenceKey']);
    $q['prompt']=$stem."\n"._('Write the matching letter for each item.')."\n\n".implode("\n",$bank);
    $q['type']='multipart';
    $q['parts']=$parts;
    $q['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>array_fill(0,$n,['kind'=>'label','box'=>[]])];
    $q['sourceWarning']=_('Check the section directions against the original page.');
    if (mb_strlen($q['prompt'])>1900 || !stemStudioCheckableFields($q)) return null;
    stemStudioUpdateVerification($q);
    return $q;
}
