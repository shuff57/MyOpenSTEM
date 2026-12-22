<?php
require_once __DIR__.'/stemstudioanswerseal.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetfieldkeys.php';
require_once __DIR__.'/worksheetdrawing.php';
require_once __DIR__.'/stemstudioformulamass.php';

// Historical writers sometimes supplied a filled grid instead of cell keys.
// Require a rectangular result, the original column order and a unique match
// for every response row by its printed givens. Never align on answer order
// alone. Demonstration rows may be present, but must match exactly.
function stemStudioGridReference(array $table,string $key): ?array {
    $columns=static function (string $text): array {
        $cells=array_map('trim',explode('|',trim($text)));
        if (reset($cells)==='' && end($cells)==='') $cells=array_slice($cells,1,-1);
        return $cells;
    };
    $normal=static function (string $name): string {
        $name=mb_strtolower(trim($name));
        return ['name of element'=>'element','element name'=>'element','element symbol'=>'symbol'][$name]??$name;
    };
    $source=$table['rows'];
    $labels=array_map($normal,$source[0]);
    if (in_array('',$labels,true) || count(array_unique($labels))!==count($labels)) return null;
    $lines=preg_split('/\R/u',trim($key));
    $head=array_shift($lines);
    $header=preg_match('/^Columns:\h*(.+?)\.?$/iuD',$head,$match) ?
        array_map('trim',explode(',',$match[1])) : $columns($head);
    if (array_map($normal,$header)!==$labels) return null;
    $empty=[];
    foreach ($table['blanks'] as [$row,$col]) $empty[$row][$col]=true;
    $matched=[];
    foreach ($lines as $line) {
        if (!trim($line) || preg_match('/^\h*\?\h*=\h*[^|]+$/uD',$line)) continue;
        $values=$columns($line);
        if (count($values)!==count($labels)) return null;
        $owners=[];
        foreach ($source as $r=>$row) {
            if (!$r || count($empty[$r]??[])===count($row)) continue;
            foreach ($row as $c=>$given) if (!isset($empty[$r][$c]) && $given!==$values[$c]) continue 2;
            $owners[]=$r;
        }
        if (count($owners)!==1 || isset($matched[$owners[0]])) return null;
        $matched[$owners[0]]=$values;
    }
    if (array_diff_key($empty,$matched)) return null;
    $answers=[];
    foreach ($table['blanks'] as [$row,$col]) $answers[]=$matched[$row][$col];
    return $answers;
}

// Optional classroom convention. Never choose an isotope from an average,
// change a given or supply a grade. Suggestions are private and inert until
// the teacher explicitly adopts the convention and adds student directions.
function stemStudioRoundedMassSuggestions(array &$rows,string $directions): void {
    if (!preg_match('/\bperiodic table\b/iu',$directions) ||
        preg_match('/\b(?:ions?|charge|isotopes?|never|not|without|round\w*|decimal\w*|significant|tenths?|hundredths?)\b/iu',$directions)) return;
    $columns=array_map(static fn($s)=>mb_strtolower(trim($s)),$rows[0]);
    if (count(array_unique($columns))!==count($columns)) return;
    $index=array_flip($columns);
    $m=$index['mass number']??null;
    $n=$index['neutrons']??null;
    $s=$index['element symbol']??$index['symbol']??null;
    $z=$index['atomic number']??null;
    if (!isset($m,$n,$s,$z)) return;
    $kinds=[];
    foreach ($rows[0] as $c=>$heading) if ($kind=stemStudioAtomicColumn($heading)) $kinds[$c]=$kind;
    $neutral=stemStudioAtomicNeutrality($directions,false);
    if ($neutral===null) return;
    foreach ($rows as $r=>$row) {
        if (!$r || ($row[$m]['answer']??null)!=='' || ($row[$n]['answer']??null)!=='') continue;
        $read=static fn($v)=>is_array($v)?$v['answer']:$v;
        $symbol=$read($row[$s]);
        $element=stemStudioLetteredElement($symbol);
        if (!$element || $symbol!==$element['symbol'] || $read($row[$z])!==(string)$element['number']) continue;
        // A symbol plus a number invented by the same answer writer is
        // insufficient. The printed row must identify this element on its own.
        $facts=stemStudioAtomicFacts($row,$kinds,null,false,false,$neutral,false);
        if (($facts['symbol']??null)!==$symbol || !empty($facts['charge']) || isset($facts['a'])) continue;
        foreach (['protons','electrons'] as $column)
            if (isset($index[$column]) && $read($row[$index[$column]])!==(string)$element['number']) continue 2;
        foreach (['element','element name','name of element'] as $column)
            if (isset($index[$column]) && strcasecmp($read($row[$index[$column]]),$element['name'])) continue 2;
        $weight=stemStudioFormulaMass($symbol);
        if (!$weight) continue;
        $mass=(int)round($weight);
        $rows[$r][$m]['roundedSuggestion']=(string)$mass;
        $rows[$r][$n]['roundedSuggestion']=(string)($mass-$element['number']);
    }
}

// These legacy formats make useful suggestions ONLY inside the teacher's
// transfer dialog. An unnumbered list may span columns within a single row,
// never multiple rows. Explicit cell labels take precedence over positions.
function stemStudioGridSuggestions(array $table,string $key): array {
    $count=count($table['blanks']);
    $none=array_fill(0,$count,'');
    $labels=[];
    foreach ($table['blanks'] as $i=>[$r,$c]) {
        if (!preg_match('/^([A-Za-z0-9]{1,3})[.)]/D',$table['rows'][$r][$c],$m)) continue;
        $label=strtolower($m[1]);
        if (isset($labels[$label])) return $none;
        $labels[$label]=$i;
    }
    $key=trim($key);
    $values=$none;
    if ($labels) {
        if (count($labels)!==$count) return $none;
        $seen=[];
        foreach (preg_split('/\R|;/u',$key) as $entry) {
            if (!preg_match('/^\h*([A-Za-z0-9]{1,3})[.):]\h+([^|;\r\n]+)$/uD',$entry,$m)) return $none;
            $label=strtolower($m[1]);
            if (!isset($labels[$label]) || isset($seen[$label])) return $none;
            $seen[$label]=true;
            $values[$labels[$label]]=trim($m[2]);
        }
    } elseif (str_starts_with($key,'[')) {
        $list=json_decode($key,false,4);
        if (!is_array($list) || count($list)!==$count) return $none;
        foreach ($list as $i=>$entry) {
            if (is_array($entry) && count($entry)===1) $entry=$entry[0];
            if (!is_string($entry) && !is_int($entry)) return $none;
            $values[$i]=trim((string)$entry);
        }
    } elseif (count(array_unique(array_column($table['blanks'],0)))===1 &&
        !preg_match('/[|:=\r\n]|→|(?:^|;)\h*[a-z0-9]{1,3}[.)]\h+/iu',$key)) {
        $values=array_map('trim',explode(';',$key));
        if (count($values)!==$count) return $none;
    }
    foreach ($values as $i=>$value) {
        if (!stemStudioFieldAnswer($value) || mb_strlen($value)>120 ||
            preg_match('/[;\r\n|?]|\b(?:otherwise|unless|assum\w*|depends|either|if|or)\b/iu',$value)) $values[$i]='';
    }
    return $values;
}

// Some worksheets print a reference chart above the exercise. The native
// table renders the original directions, so retain a complete rectangle of
// givens there. Never move a chart from below the exercise or discard a task.
function stemStudioReferenceChart(string $prompt,string $directions): bool {
    if (!str_starts_with(trim($prompt),$directions) || str_contains($directions,'?') ||
        preg_match(STEM_STUDIO_BLANK,$directions)) return false;
    $columns=$rows=0;
    $ended=false;
    foreach (preg_split('/\R/u',$directions) as $line) {
        if (!str_contains($line,'|')) {
            if ($rows) $ended=true;
            continue;
        }
        if ($ended || !preg_match('/\h\|\h/u',$line)) return false;
        $cells=array_map('trim',explode('|',trim($line)));
        if (reset($cells)==='' && end($cells)==='') $cells=array_slice($cells,1,-1);
        if (!$columns) $columns=count($cells);
        if (count($cells)!==$columns || $columns<2 || $columns>STEM_STUDIO_TABLE_MAX_COLUMNS ||
            in_array('',$cells,true)) return false;
        $rows++;
    }
    return $rows>=2 && $rows<=41;
}

// Use the same whole-point allocation as the teacher's table review. First
// give a point to any card whose proportional share is less than one. Then
// distribute the remainders, breaking ties in worksheet order. A recorded
// worksheet total fits one native question, so no share can exceed 9998.
function stemStudioTableBlockPoints(array $counts,int $total): array {
    $total=max($total,count($counts));
    $result=array_fill(0,count($counts),0);
    while ($counts) {
        $sum=array_sum($counts);
        foreach ($counts as $i=>$cells) {
            if ($cells*$total >= $sum) continue;
            $result[$i]=1;
            unset($counts[$i]);
            --$total;
            continue 2;
        }
        $remaining=$total;
        $remainders=[];
        foreach ($counts as $i=>$cells) {
            $result[$i]=intdiv($cells*$total,$sum);
            $remaining-=$result[$i];
            $remainders[$i]=$cells*$total%$sum;
        }
        arsort($remainders,SORT_NUMERIC);
        foreach (array_slice(array_keys($remainders),0,$remaining) as $i) ++$result[$i];
        break;
    }
    return $result;
}

// A generated copy of the answer grid is redundant once the cells become
// native. Older imports stored just the drawing without width, height or
// font. Compare the entire drawing byte for byte. Keep reference charts,
// markup, label banks and any extra or partly edited settings.
function stemStudioRedundantTableGrid(array $item,string $directions): bool {
    $diagram=$item['diagram']??null;
    if (!is_array($diagram) || ($diagram['source']??null)!=='geometry-diagram' ||
        array_diff_key($diagram,array_flip(['id','source','params','alt'])) || str_contains($directions,'|')) return false;
    $grid=stemStudioTableDrawing($item['prompt']);
    if (!$grid) return false;
    $params=$diagram['params']??null;
    if ($params===$grid['params']) return true;
    return $params===['diagram'=>$grid['params']['diagram']] &&
        in_array($diagram['alt']??'',['','Worksheet table',_('Worksheet table')],true);
}

// This tag records a typed inventory origin only. It is never an answer
// check. Bind the whole original question, including its drawing and page.
// The separate page audit is attached after inventory and grants no access.
function stemStudioInventoryGridSeal(array $item): ?string {
    unset($item['sourceGridSeal'],$item['sourceCheck']);
    // Normalizing an unsolved checkpoint adds this empty display string.
    if (($item['verification']??null)==='') unset($item['verification']);
    return stemStudioAnswerSeal(['inventoryGrid'=>$item]);
}

// Without any keys, recover only an unchanged, explicit fill-in exercise.
// Legacy essays, context, compound instructions and ambiguous row/column
// identities remain available through the teacher's manual transfer.
function stemStudioUnkeyedInventoryGrid(array $q,array $table): bool {
    if (!is_string($q['sourceGridSeal']??null) || isset($q['referenceKey']) ||
        ($seal=stemStudioInventoryGridSeal($q))===null || !hash_equals($seal,$q['sourceGridSeal']) ||
        !stemStudioRedundantTableGrid($q,$table['directions'])) return false;
    $rows=$table['rows'];
    $directions=trim(preg_replace('/\s+/u',' ',$table['directions']));
    if (!preg_match('/^(?:please )?(?:complete|fill (?:in|out)) ([^.!?;:]+)(?:[.:](?: (.*))?)?$/iuD',$directions,$m)) return false;
    $task=$m[1];
    if (!preg_match('/^(?:(?:the|each|every|all|all the) )?(?:(?:missing|empty|blank|following) )?'.
        '(?:table|grid|chart|rows?|columns?|cells?|blanks?|values?|entries|boxes|spaces|measurements?)'.
        '(?: in the (?:table|grid|chart))?(?: below)?$/iuD',$task)) {
        // "Complete each ...": require a named quantity from the one
        // missing column, never a second task about the same givens.
        $columns=array_unique(array_column($table['blanks'],1));
        if (count($columns)!==1 || !preg_match('/^each [\p{L} ’\x27-]+$/iuD',$task) ||
            preg_match('/\b(?:and|or|except|only|example|reference|not|then|skip)\b/iu',$task)) return false;
        $name=trim(preg_replace('/\s*\([^()]*\)$/u','',$rows[0][$columns[0]]));
        if (mb_strlen($name)<3 || !preg_match('/\b'.preg_quote($name,'/').'\b/iu',$task)) return false;
    }
    // Keep a single note about a worked row or how to format the values.
    if (isset($m[2])) {
        if (preg_match('/^(?:the )?([\p{L}\d-]+) row is (?:a|an) (?:worked )?example\.?$/iuD',$m[2],$note)) {
            $examples=array_slice(array_column($rows,0),1,$table['blanks'][0][0]-1);
            if (!$examples || (strcasecmp($note[1],'first')!==0 &&
                !in_array(mb_strtolower($note[1]),array_map('mb_strtolower',$examples),true))) return false;
        } elseif (!preg_match('/^(?:(?:include|use) (?:a )?(?:minus|negative|plus|positive) sign'.
            '(?: for (?:a |an )?(?:decrease|increase|negative values?|positive values?))?|' .
            'round (?:to )?(?:the nearest (?:whole number|tenth|hundredth)|\d{1,2} (?:decimal places?|significant figures?)))\.?$/iuD',$m[2])) return false;
    }
    if (str_contains($q['prompt'],'?') || preg_match_all(STEM_STUDIO_BLANK,$q['prompt'])!==count($table['blanks'])) return false;
    foreach ([$rows[0],array_slice(array_column($rows,0),1)] as $labels) {
        if (in_array('',$labels,true) || count(array_unique(array_map('mb_strtolower',$labels)))!==count($labels)) return false;
    }
    foreach ($table['blanks'] as [$r,$c]) {
        if (!$c || $rows[$r][$c]==='' || stemStudioHeaderChoices($rows[0][$c]) ||
            preg_match('/\b(?:example|demo|reference)\b/iu',$rows[$r][0])) return false;
    }
    return true;
}

// Split only at row boundaries, after all trace-indexed checks. The public
// table compiler retains its original per-question limit. Repeat the header
// and worked examples, never duplicate an answer, never truncate the draft.
function stemStudioTableBlocks(array $q,bool $manual=false,?array $printedGrid=null): ?array {
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='essay' || !empty($q['approved']) ||
        !is_string($q['prompt']??null) || !str_contains($q['prompt'],'|') ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 || !is_string($q['referenceKey']??'') ||
        array_intersect(array_keys($q),['qid','variants','rubric','sketch','bestOf','hintNotes','parts','pin','figure','tolerance','sigfigs'])) return null;
    $table=stemStudioSourceResponseTable($q['prompt']);
    if (!$table ||
        (str_contains($table['directions'],'|') && (!$manual || !stemStudioReferenceChart($q['prompt'],$table['directions']))) ||
        preg_match(STEM_STUDIO_BLANK,$table['directions']) ||
        mb_strlen($table['directions'])>1900 || stemStudioCompoundGrid($table['directions'],$table['rows'])) return null;
    $large=count($table['blanks'])>STEM_STUDIO_TABLE_MAX_CELLS;
    $answers=$q['tableCells']??null;
    // Only a just-read PDF can supply this independent physical layout.
    // Never look it up on the draft or use it to vouch for a proposed key.
    $unkeyed=$printedGrid===$table && $answers===null && !isset($q['diagram']) && ($q['referenceKey']??'')==='';
    if (!$manual && !$large && !$unkeyed && $answers===null && !str_contains($q['referenceKey']??'','|') &&
        !stemStudioUnkeyedInventoryGrid($q,$table)) return null;
    if ($answers===null) {
        $answers=trim($q['referenceKey']??'')==='' ? array_fill(0,count($table['blanks']),'') :
            stemStudioGridReference($table,$q['referenceKey']);
        if ($manual && $answers===null) $answers=stemStudioGridSuggestions($table,$q['referenceKey']);
    }
    if (!is_array($answers) || !array_is_list($answers) || count($answers)!==count($table['blanks'])) return null;
    if (isset($q['tableCells']) && (!stemStudioTableFromAnswers($table,$answers) ||
        ($q['referenceKey']??null)!==stemStudioTableReference($table,$answers))) return null;
    $missing=[];
    foreach ($answers as $i=>$value) {
        $text=is_array($value)?($value['answer']??null):$value;
        if ($manual && is_string($text) && (mb_strlen($text)>120 ||
            preg_match('/[;\r\n]|\b(?:if|otherwise|assum\w*|unless|undetermined|not specified|depends)\b/iu',$text))) $text='';
        if (!is_string($text) || mb_strlen($text)>120) return null;
        if (!stemStudioFieldAnswer($text) || preg_match('/\?|_{2,}|\[blank\]/iu',$text)) {
            $missing[$i]=true;
            // The table builder requires nonempty keys. Mark the blank in the
            // exact original position again before returning any draft.
            $answers[$i]='?';
        }
    }
    if (!$large && !$missing && isset($q['tableCells'])) return null;
    $rows=stemStudioTableFromAnswers($table,$answers);
    if (!$rows) return null;
    foreach ($missing as $i=>$_) {
        [$r,$c]=$table['blanks'][$i];
        $rows[$r][$c]=['answer'=>'']+array_intersect_key($rows[$r][$c],['label'=>true]);
    }
    // Preserve every submitted key, including disagreements. Reconstruct
    // omissions only where printed facts independently determine each
    // answer. These cards still go through the usual teacher review.
    $recovered=[];
    $instructions=$table['directions']."\n".implode("\n",$rows[0]);
    if ($missing && !$manual && !$unkeyed && !stemStudioRequestsWork($instructions) &&
        !preg_match('/\b(?:sig(?:nificant)?\s*(?:figs?|figures?|digits?)|units?|explain|justify)\b/iu',$instructions)) {
        $fill=stemStudioAtomicTableCheck($table['directions'],$rows)['fill'];
        foreach ($missing as $i=>$_) {
            [$r,$c]=$table['blanks'][$i];
            if (!isset($fill[$r][$c])) continue;
            $rows[$r][$c]['answer']=$fill[$r][$c];
            $recovered[$r]=true;
            unset($missing[$i]);
        }
    }
    stemStudioRoundedMassSuggestions($rows,$table['directions']);
    $base=[$rows[0]];
    $blocks=[];
    $used=0;
    foreach ($rows as $r=>$row) {
        if (!$r) continue;
        $slots=count(array_filter($row,'is_array'));
        if (!$slots) {
            if (!$blocks) {
                $base[]=$row;
                continue;
            }
            // A page break may repeat the complete header. Keep that row
            // in the printed range so subsequent addresses do not shift.
            // A different heading could change the task or its units.
            // A proven physical grid may contain a fully printed example
            // among the tasks. Leave this row in place, with no new field.
            if ($printedGrid!==$table && ($row!==$rows[0] || in_array('',$row,true) || count(array_unique($row))!==count($row) ||
                !array_filter($rows[$r+1]??[],'is_array'))) return null;
        }
        if (!$blocks || $used+$slots>STEM_STUDIO_TABLE_MAX_CELLS) {
            $blocks[]=['rows'=>$base,'first'=>$r,'points'=>0];
            $used=0;
        }
        $j=count($blocks)-1;
        $blocks[$j]['rows'][]=$row;
        $blocks[$j]['last']=$r;
        $blocks[$j]['points']+=$slots;
        $used+=$slots;
    }
    if (stemStudioRedundantTableGrid($q,$table['directions'])) unset($q['diagram']);
    $out=[];
    $title=$q['title']??_('Table');
    // A transfer proposal carries cell counts for the editor to verify.
    // Only automatic conversion writes final point values into the cards.
    $sourcePoints=$manual ? null : stemStudioSourceTablePoints($q);
    $counts=array_column($blocks,'points');
    $points=$sourcePoints===null ? $counts : stemStudioTableBlockPoints($counts,$sourcePoints);
    $total=array_sum($points);
    unset($q['tableCells'],$q['responseLayout'],$q['referenceKey'],$q['sourceGridSeal']);
    foreach ($blocks as $index=>$block) {
        $item=$q;
        $item['type']='table';
        $item['table']=['rows'=>$block['rows'],'sourceRows'=>[
            'first'=>$block['first'],'last'=>$block['last'],'examples'=>count($base)-1
        ]];
        if ($large) $item['title']=mb_substr($title,0,220).' · '.sprintf(_('Rows %d–%d'),$block['first'],$block['last']);
        $item['prompt']=$table['directions']?:_('Complete the table.');
        $item['points']=$points[$index];
        $warning=$large ? _('This table spans several questions. Check the row ranges, answer cells and point values.') :
            _('Check the recovered table cells against the worksheet.');
        if ($sourcePoints!==null && $sourcePoints<$total) {
            $warning.=' '.sprintf(_('Original total %1$d. Each of the %2$d questions needs at least one whole point. The new total is %3$d. Review the weights before assigning.'),
                $sourcePoints,count($blocks),$total);
        } elseif ($sourcePoints!==null && $large) {
            $warning.=' '.sprintf(_('The original total of %1$d is split by answer cell count. This question is worth %2$d.'),
                $total,$item['points']);
        } elseif ($q['points']!==$total) {
            $warning.=' '.sprintf(_('No worksheet total was confirmed. At one point per answer cell the draft total changes from %1$d to %2$d. This question is worth %3$d.'),
                $q['points'],$total,$item['points']);
        }
        if ($recovered && array_intersect_key($recovered,array_flip(range($block['first'],$block['last']))))
            $warning.=' '._('Some missing answers were calculated from the table. Check the element, mass number and neutron count against the worksheet.');
        if ($missing) $warning.=' '._('Fill every empty answer cell before assigning.');
        stemStudioHoldResponseLayout($item,$warning);
        stemStudioPrepareResponseTable($item,$sourcePoints!==null);
        // A calculation can be correct yet require manual grading under
        // the worksheet's directions. Offer only complete automatic pairs.
        foreach (stemStudioMassEstimateHolds($item) as $key=>$mode) {
            [$r]=explode('.',$key,2);
            foreach ($item['table']['rows'][$r] as $c=>$cell) {
                if (isset($cell['roundedSuggestion'])) unset($item['table']['rows'][$r][$c]['roundedSuggestion']);
            }
        }
        foreach ($item['table']['rows'] as $row) foreach ($row as $cell) {
            if (!is_array($cell) || !isset($cell['roundedSuggestion'])) continue;
            $item['table']['roundedSource']=$item['table']['rows'];
            $item['table']['roundedDirections']=$item['prompt'];
            break 2;
        }
        $out[]=$item;
    }
    return $out;
}

// A local, teacher-requested proposal. Unlike automatic recovery this can
// open a blank grid when a private written reference cannot be aligned.
// Return only the proposed structure. The editor owns the original reference,
// unrelated figure, provenance and approval reset when the teacher applies it.
function stemStudioTableTransfer(array $item): array {
    $invalid=_('Choose an unapproved imported written question with one rectangular table and at least two answer cells.');
    if (array_intersect(array_keys($item),['qid','variants','rubric','sketch','bestOf','hintNotes','parts','pin','figure','tolerance','sigfigs','tableCells','table']) ||
        !empty($item['approved']) || !is_int($item['points']??null) || $item['points']<1 || $item['points']>9998 ||
        !is_string($item['prompt']??null) || mb_strlen($item['prompt'])>20000 || !preg_match(STEM_STUDIO_BLANK,$item['prompt']) ||
        !is_string($item['title']??'') || mb_strlen($item['title']??'')>254 ||
        !is_string($item['referenceKey']??'') || mb_strlen($item['referenceKey']??'')>16000) {
        throw new InvalidArgumentException($invalid);
    }
    $source=array_intersect_key($item,array_flip(['worksheetImport','type','title','prompt','points','referenceKey']));
    $blocks=stemStudioTableBlocks($source,true);
    if (!$blocks) throw new InvalidArgumentException($invalid);
    $removeGrid=stemStudioRedundantTableGrid($item,$blocks[0]['prompt']);
    $result=['blocks'=>array_map(static fn($b)=>array_intersect_key($b,array_flip(['title','points','prompt','table'])),$blocks),
        'removeGrid'=>$removeGrid];
    $points=stemStudioSourceTablePoints($item);
    if ($points!==null) $result['sourcePoints']=$points;
    return $result;
}

function stemStudioExpandTableBlocks(array &$draft): void {
    $out=[];
    $remaining=100-count($draft['questions']);
    foreach ($draft['questions'] as $q) {
        $blocks=stemStudioTableBlocks($q);
        if (!$blocks || count($blocks)-1>$remaining) {
            $out[]=$q;
            continue;
        }
        $remaining-=count($blocks)-1;
        array_push($out,...$blocks);
    }
    $draft['questions']=$out;
}
