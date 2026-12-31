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
        if (!$c || $rows[$r][$c]==='' || stemStudioHeaderChoices($rows[0][$c]) || stemStudioListedChoices($rows[0][$c]) ||
            preg_match('/\b(?:example|demo|reference)\b/iu',$rows[$r][0])) return false;
    }
    return true;
}

// A row can contain several different atoms, each followed by its own
// symbol, work space and neutron count. Never combine their givens. A
// full printed name can recover the symbol, but cannot establish an
// isotope or supply a student's calculation.
function stemStudioAtomicWorkSymbols(string $directions,array $rows): array {
    if (!preg_match('/\bsymbols?\b/iu',$directions) ||
        !preg_match('/\bneutrons?\b/iu',$directions) ||
        preg_match('/\b(?:isotop\w*|nucl\w*|ions?|charges?|missing|except|only|instead|not|unless)\b/iu',$directions)) return [];
    $header=$rows[0];
    if (count($header)%4) return [];
    foreach (array_chunk($header,4) as [$label,$symbol,$work,$neutrons]) {
        if (($label!=='' && !in_array(stemStudioAtomicColumn($label),['name','element'],true)) ||
            stemStudioAtomicColumn($symbol)!=='symbol' || !preg_match('/^(?:work|calculations?)$/iuD',$work) ||
            stemStudioAtomicColumn($neutrons)!=='n') return [];
    }
    $fill=[];
    foreach ($rows as $r=>$row) {
        if (!$r) continue;
        for ($c=0;$c<count($header);$c+=4) {
            $name=$row[$c];
            if (!is_string($name) || ($row[$c+1]??null)!==['answer'=>''] ||
                !is_array($row[$c+2]) || !is_array($row[$c+3])) continue;
            $element=stemStudioLetteredElement($name);
            if ($element && !strcasecmp($name,$element['name'])) $fill[$r][$c+1]=$element['symbol'];
        }
    }
    return $fill;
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
    if ($missing && !$manual &&
        !preg_match('/\b(?:sig(?:nificant)?\s*(?:figs?|figures?|digits?)|units?|explain|justify)\b/iu',$instructions)) {
        // On a physical grid with no writer reply, require unambiguous
        // chemistry headings before deriving anything. A generic Symbol
        // and N or Name and Period need not be about atoms at all.
        $fill=[];
        if (stemStudioRequestsWork($instructions)) {
            $fill=stemStudioAtomicWorkSymbols($table['directions'],$rows);
        } elseif (!$unkeyed || (preg_match('/\b(?:neutrons?|protons?|atomic number)\b/iu',implode(' ',$rows[0])) &&
            !in_array(null,array_map('stemStudioAtomicColumn',$rows[0]),true))) {
            $fill=stemStudioAtomicTableCheck($table['directions'],$rows)['fill'];
        }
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
    // One unresolved key stops its whole card from being assigned. When a
    // long table already spans cards, end a card before the first unresolved
    // row, but only if that adds no card.
    $break=$large && $missing ? stemStudioTableBlockBreak($rows,$table['blanks'][array_key_first($missing)][0]) : null;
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
        if (!$blocks || $used+$slots>STEM_STUDIO_TABLE_MAX_CELLS || $r===$break) {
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
        if ($missing && array_filter($block['rows'],static fn($row)=>array_filter($row,
            static fn($cell)=>is_array($cell) && $cell['answer']==='')))
            $warning.=' '._('Fill every empty answer cell before assigning.');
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

// The row where a card should end early, or null when that would add a card.
function stemStudioTableBlockBreak(array $rows,int $row): ?int {
    $cards=static function (?int $break) use ($rows): int {
        $count=$used=0;
        foreach ($rows as $r=>$cells) {
            $slots=$r ? count(array_filter($cells,'is_array')) : 0;
            if (!$slots) continue;
            if (!$count || $used+$slots>STEM_STUDIO_TABLE_MAX_CELLS || $r===$break) {
                $count++;
                $used=0;
            }
            $used+=$slots;
        }
        return $count;
    };
    return $cards($row)===$cards(null) ? $row : null;
}

// The key of one table field. Null when the field carries a grading rule or
// alternate spelling that a plain table cell would silently drop.
function stemStudioTablePartKey(array $part): ?string {
    $name=['essay'=>'referenceKey','number'=>'number','string'=>'blankanswer'][$part['type']]??null;
    if (!$name || array_diff(array_keys($part),['type','prompt','points',$name,'tolerance','blankalt1','blankalt2']) ||
        !in_array($part['tolerance']??'0',['','0',0],true) ||
        ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='') return null;
    $key=$part[$name]??'';
    // A decimal table cell accepts rounding. Keep an exact decimal key as it is.
    if (!is_string($key) || ($part['type']==='number' && !preg_match('/^[-+−]?\d+$/uD',$key))) return null;
    return $key;
}

// Moving a later task away from its table is safe only when the task can be
// read alone. Recognize a request to define a term and nothing else.
function stemStudioStandaloneDefinition(string $prompt): bool {
    $term='(?!(?:the|this|that|these|those|it|its|they|them|each|your|my|same|different|differences?|'.
        'similar(?:ity|ities)?|patterns?|trends?|changes?|changing|constant|common|shown|given)\b)[\p{L}-]+(?:\h+[\p{L}-]+)?';
    return preg_match('/^(?:(?:[a-z]|\d{1,2})[.)]\h*)?(?:what (?:is an?|are) '.$term.'\?|define(?: an?| the (?:term|word))? '.$term.'[.]?|'.
        'what is meant by (?:an? |the (?:term|word) )?'.$term.'\?)$/iuD',trim($prompt))===1;
}

// An exercise can open with a response table and follow it with written
// work. Give the table its own native card so each cell is graded. Every
// cell needs a supplied key that fits its printed row. Anything ambiguous,
// edited or dependent on the table keeps its original form.
function stemStudioSplitTablePart(array $q): ?array {
    $parts=$q['parts']??null;
    if (($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' || !empty($q['approved']) ||
        !is_array($parts) || !array_is_list($parts) || count($parts)<2 || !is_string($q['prompt']??null) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        array_intersect_key($q,array_flip(['qid','variants','pin','bestOf','rubric','hintNotes','sketch','diagram',
            'figure','sigfigs','tolerance','wordBank']))) return null;
    foreach ($parts as $part) {
        if (!is_array($part) || !is_string($part['type']??null) || !is_string($part['prompt']??null) ||
            !is_numeric($part['points']??null) || $part['points']<=0) return null;
    }
    require_once __DIR__.'/worksheetsharedgrid.php';
    require_once __DIR__.'/worksheetgridtask.php';
    $names=$q['sharedResponses']??null;
    if ($names!==null) {
        // A fresh trace can name each cell in the shared text. Rebuild the
        // grid only when every name, address and field still agree.
        if (!is_array($names) || !array_is_list($names) || count($names)>=count($parts)) return null;
        $lines=preg_split('/\R/u',trim($q['prompt']));
        $grid=preg_grep('/ \| /',$lines);
        if (!$grid || array_keys($grid)!==range(count($lines)-count($grid),count($lines)-1)) return null;
        $found=[];
        $text=preg_replace_callback('/\((Response [A-Z])\)/',static function ($m) use (&$found) {
            $found[]=$m[1];
            return '___';
        },implode("\n",$grid));
        $table=stemStudioPromptTable($text);
        if (!$table || $found!==$names || $table['directions']!=='' || count($table['blanks'])!==count($names)) return null;
        $answers=[];
        foreach ($table['blanks'] as $i=>[$r,$c]) {
            if ($parts[$i]['prompt']!==$names[$i].'. '.sprintf(_('Row %d, %s'),$r,$table['rows'][0][$c])) return null;
            $answers[]=stemStudioTablePartKey($parts[$i]);
        }
        $directions=trim(implode("\n",array_slice($lines,0,count($lines)-count($grid))));
        $reference=is_string($q['referenceKey']??null)?$q['referenceKey']:'';
        $count=count($names);
    } else {
        $table=stemStudioPromptTable($parts[0]['prompt']);
        $directions=trim($q['prompt']);
        $reference=stemStudioTablePartKey($parts[0]);
        if ($reference===null || !$table || $table['directions']!=='' || !stemStudioWholeSharedTable($directions)) return null;
        $counts=stemStudioSharedParticleCounts($table['rows'],trim($reference));
        if ($counts) {
            if (stemStudioAtomicNeutrality($directions,false)===null ||
                preg_match('/\b(?:ions?|ionized|charged|charge|cations?|anions?)\b/iu',$directions)) return null;
            $answers=array_map(static fn($b)=>$counts[$b[0]][$b[1]],$table['blanks']);
        } else $answers=stemStudioGridReference($table,$reference);
        $count=1;
    }
    if (!stemStudioGridData($table['rows']) || !$answers) return null;
    foreach ($answers as $answer) {
        if (!is_string($answer) || mb_strlen($answer)>120 || !stemStudioFieldAnswer($answer) ||
            preg_match('/\?|_{2,}|\[blank\]/iu',$answer)) return null;
    }
    $written=array_slice($parts,$count);
    foreach ($written as $part) if (!stemStudioStandaloneDefinition($part['prompt'])) return null;
    $rows=stemStudioTableFromAnswers($table,$answers);
    if (!$rows) return null;
    $tableShare=array_sum(array_column(array_slice($parts,0,$count),'points'));
    $writtenShare=array_sum(array_column($written,'points'));
    $points=stemStudioSourceTablePoints($q)===null ? [count($table['blanks']),count($written)] :
        stemStudioTableBlockPoints([(int)round($tableShare*100),(int)round($writtenShare*100)],$q['points']);
    $notice=sprintf(_('The table is now a separate question with one graded cell per blank. The draft total changes from %1$d to %2$d. Check both point values.'),
        $q['points'],array_sum($points));
    $shared=$q;
    unset($shared['parts'],$shared['referenceKey'],$shared['sharedResponses'],$shared['responseLayout']);
    $grid=['type'=>'table','prompt'=>$directions,'points'=>$points[0],'table'=>['rows'=>$rows]]+$shared;
    stemStudioHoldResponseLayout($grid,preg_match('/^\h*for neutral atoms\b/iu',$reference) ?
        $notice.' '._('The answer key assumes neutral atoms. Confirm that the worksheet means neutral atoms.') : $notice);
    stemStudioPrepareResponseTable($grid,stemStudioSourceTablePoints($q)!==null);
    $rest=$shared;
    $rest['points']=$points[1];
    if (is_string($q['title']??null)) $rest['title']=mb_substr($q['title'],0,250).' (b)';
    if (count($written)===1) {
        $rest=array_merge($rest,$written[0],['points'=>$points[1]]);
    } else {
        $cents=$points[1]*100;
        $left=$cents;
        foreach ($written as $i=>$part) {
            $share=$i===count($written)-1 ? $left : (int)floor($cents*$part['points']/$writtenShare);
            $written[$i]['points']=$share/100;
            $left-=$share;
        }
        $rest=['prompt'=>'','parts'=>$written]+$rest;
    }
    stemStudioHoldResponseLayout($rest,$notice);
    return [$grid,$rest];
}

// A frequency exercise may put a partially filled count table in the shared
// text, its empty relative table in part two and both filled tables in the
// teacher keys. Require the same axes, every given and the exact arithmetic.
// Never infer a missing answer from the order of the keys.
function stemStudioFrequencyTables(array $q): ?array {
    if (($q['type']??null)!=='multipart' || ($q['worksheetImport']??null)!==true || !empty($q['approved']) ||
        !empty($q['verified']) || !empty($q['answerVerified']) || ($q['points']??null)!==1 ||
        !empty($q['sourceTablePoints']) || array_intersect_key($q,array_flip(['qid','variants','rubric','bestOf',
            'hintNotes','referenceKey','tableCells','sharedResponses','pin','responseLayout','compileHold'])) ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) || count($q['parts'])<4 ||
        !is_string($q['prompt']??null) || !str_contains($q['prompt'],'|')) return null;
    [$a,$b]=$q['parts'];
    foreach ([$a,$b] as $part) {
        if (($part['type']??null)!=='essay' || !is_string($part['referenceKey']??null) ||
            !is_string($part['prompt']??null) || array_diff(array_keys($part),['type','prompt','points','referenceKey'])) return null;
    }
    if (!preg_match('/^(?:a[.)]\h*)?(?:fill in|complete) [^.?!]*\btable(?: above)?[.:]?$/iuD',trim($a['prompt'])) ||
        !preg_match('/\brelative frequency table\b/iu',$b['prompt'])) return null;
    $counts=stemStudioSourceResponseTable($q['prompt']);
    $relative=stemStudioSourceResponseTable($b['prompt']);
    if (!$counts || !$relative || count($relative['blanks'])>STEM_STUDIO_TABLE_MAX_CELLS ||
        preg_match(STEM_STUDIO_BLANK,$counts['directions'].$relative['directions']) ||
        str_contains($counts['directions'].$relative['directions'],'|')) return null;
    $rows=$counts['rows'];
    $last=count($rows)-1;
    $width=count($rows[0])-1;
    if ($last<3 || $width<3 || $rows[0]!==$relative['rows'][0] ||
        array_column($rows,0)!==array_column($relative['rows'],0) ||
        count($relative['blanks'])!==$last*$width || strcasecmp($rows[$last][0],'total') ||
        strcasecmp($rows[0][$width],'total') || !ctype_digit($rows[$last][$width]) ||
        (int)$rows[$last][$width]<1 || strlen($rows[$last][$width])>8) return null;
    $total=(int)$rows[$last][$width];
    $axis=static fn($v)=>mb_strtolower(str_replace(['–','−'],'-',trim($v)));
    foreach ([$rows[0],array_column($rows,0)] as $names) {
        $names=array_map($axis,array_slice($names,1));
        if (in_array('',$names,true) || count(array_unique($names))!==count($names)) return null;
    }
    foreach (array_slice($q['parts'],2) as $part) {
        if (!is_string($part['prompt']??null) || str_contains($part['prompt'],'|') ||
            preg_match(STEM_STUDIO_BLANK,$part['prompt']) || !is_numeric($part['points']??null)) return null;
    }
    $numbers=$grids=[];
    foreach ([$counts,$relative] as $i=>$table) {
        $lines=preg_split('/\R/u',trim($q['parts'][$i]['referenceKey']));
        if (count($lines)!==$last+2 || !preg_match('/^\|(?:\h*:?-{3,}:?\h*\|)+$/uD',$lines[1])) return null;
        unset($lines[1]);
        $key=[];
        foreach ($lines as $line) {
            if (!preg_match('/^\|(.+)\|$/uD',$line,$m)) return null;
            $cells=array_map('trim',explode('|',$m[1]));
            if (count($cells)!==$width+1) return null;
            $key[]=$cells;
        }
        if (array_map($axis,array_slice($key[0],1))!==array_map($axis,array_slice($rows[0],1))) return null;
        $label=$axis($key[0][0]);
        if ($label!==$axis($rows[0][0]) && !($rows[0][0]==='' && $label==='age')) return null;
        $answers=[];
        foreach ($key as $r=>$line) {
            if (!$r) continue;
            $name=$axis($rows[$r][0]);
            if ($name!==$axis($line[0]) && !($label==='age' && $name==='ages '.$axis($line[0]))) return null;
            for ($c=1;$c<=$width;$c++) {
                $value=$line[$c];
                if ($i===0) {
                    if (!preg_match('/^\d{1,8}$/D',$value) || (int)$value>$total) return null;
                    $numbers[$r][$c]=(int)$value;
                } else {
                    // Both factors are bounded to eight digits. Compare the
                    // decimal exactly, without rounding a nearby fraction.
                    if (!preg_match('/^(?:0|1)(?:\.(\d{1,8}))?$/D',$value,$digits)) return null;
                    $scale=10**strlen($digits[1]??'');
                    if ((int)str_replace('.','',$value)*$total!==$numbers[$r][$c]*$scale) return null;
                }
                $given=$table['rows'][$r][$c];
                if ($given==='___') $answers[]=$value;
                elseif ($given!==$value) return null;
            }
        }
        $grids[$i]=stemStudioTableFromAnswers($table,$answers);
        if (!$grids[$i]) return null;
    }
    foreach ($numbers as $row) if (array_sum($row)!==2*$row[$width]) return null;
    foreach ($numbers[$last] as $c=>$value) if (array_sum(array_column($numbers,$c))!==2*$value) return null;

    $common=$q;
    unset($common['parts']);
    $common['sourceWarning']=trim(str_replace(_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.'),'',$common['sourceWarning']??''));
    stemStudioHoldResponseLayout($common,_('Two tables and their follow-up questions were separated. Check the cells and the new total of three points before approving.'));
    $context=preg_replace(STEM_STUDIO_BLANK,'(blank)',$q['prompt']);
    $cards=[];
    foreach ([$counts['directions']."\n".$a['prompt'],$context."\n".$relative['directions']] as $i=>$prompt) {
        $grid=['type'=>'table','prompt'=>$prompt,'table'=>['rows'=>$grids[$i]]]+$common;
        // Retain rounding and grading warnings on these unsigned tables.
        stemStudioPrepareResponseTable($grid);
        $cards[]=$grid;
    }
    $parts=array_slice($q['parts'],2);
    $weights=array_map(static fn($p)=>(int)round(100*$p['points']),$parts);
    if (count($weights)>100 || min($weights)<1) return null;
    $shares=stemStudioTableBlockPoints($weights,100);
    foreach ($parts as $i=>$part) $parts[$i]['points']=$shares[$i]/100;
    $cards[]=['prompt'=>$context,'parts'=>$parts]+$common;
    foreach (array_keys($cards) as $i) {
        $cards[$i]['title']=mb_substr($q['title']??'',0,249).' ('.($i+1).')';
    }
    return $cards;
}

// A count and its classification are two responses even when printed on
// the same line. Only separate complete, unambiguous pairs in a fresh import.
function stemStudioSplitFrequencyAnswers(array &$q): void {
    if (($q['type']??null)!=='multipart' || ($q['worksheetImport']??null)!==true || !empty($q['approved']) ||
        !empty($q['verified']) || !empty($q['answerVerified']) || !is_array($q['parts']??null) ||
        !array_is_list($q['parts']) || !preg_match('/\bfrequency table\b/iu',$q['prompt']??'') ||
        array_intersect_key($q,array_flip(['qid','variants','rubric','bestOf','hintNotes','referenceKey',
            'tableCells','sharedResponses','pin','responseLayout','compileHold']))) return;
    require_once __DIR__.'/worksheetstructure.php';
    $parts=[];
    foreach ($q['parts'] as $part) {
        if (!is_array($part) || array_intersect_key($part,array_flip(['pin','variants','responseLayout']))) return;
        if (($part['type']??null)!=='essay' ||
            !preg_match('/^((?<label>[a-z][.)]\h*)?how many (?<noun>\p{L}+) [^?!]+\?)\s+(?<category>what type of frequency is (?:this|that)\?)$/iuD',
                trim($part['prompt']??''),$ask)) {
            $parts[]=$part;
            continue;
        }
        if (array_diff(array_keys($part),['prompt','type','points','referenceKey']) ||
            !preg_match('/^(0|[1-9]\d{0,7})(?:\h+'.preg_quote($ask['noun'],'/').')?\h*;\h*((?:joint|marginal) frequency)\.?$/iuD',
                trim($part['referenceKey']??''),$key) ||
            !is_numeric($part['points']??null) || !($shares=stemStudioShareCredit($part['points'],2))) return;
        $parts[]=['type'=>'number','prompt'=>$ask[1],'number'=>$key[1],'tolerance'=>'0','points'=>$shares[0]];
        $parts[]=['type'=>'essay','prompt'=>$ask['label'].$ask['category'],'referenceKey'=>$key[2],'points'=>$shares[1]];
    }
    if (count($parts)===count($q['parts']) || count($parts)>12) return;
    $q['parts']=$parts;
    stemStudioHoldResponseLayout($q,_('The count and the type of frequency now have separate answer boxes. Check both keys and the split credit.'));
}

function stemStudioExpandTableBlocks(array &$draft): void {
    $out=[];
    $remaining=100-count($draft['questions']);
    // Links and published copies address questions by position.
    $splitParts=empty($draft['published']) && !isset($draft['sourceLinks']);
    foreach ($draft['questions'] as $q) {
        if ($splitParts && $remaining>=2 && ($grids=stemStudioFrequencyTables($q))) {
            $remaining-=2;
            array_push($out,...$grids);
            continue;
        }
        if ($splitParts && $remaining>0 && ($pair=stemStudioSplitTablePart($q))) {
            $remaining--;
            array_push($out,...$pair);
            continue;
        }
        if ($splitParts) stemStudioSplitFrequencyAnswers($q);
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
