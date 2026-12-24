<?php
require_once __DIR__.'/worksheettable.php';
require_once __DIR__.'/worksheetresponseplan.php';
require_once __DIR__.'/worksheetfieldkeys.php';
require_once __DIR__.'/stemstudioanswerseal.php';

// Give every printed answer space its own field. Nothing here proves an
// answer: a field made by this file starts without a check, and one whose
// answers can be written in more than one order is held for the teacher.

function stemStudioOrderNotice(): string {
    return _('The answers in these separate fields may be correct in either order, so check them together before approving.');
}

function stemStudioSquareNotice(): string {
    return _('Each Punnett square box is its own field. A square with the parents in the other order is also correct, so check the boxes together before approving.');
}

// Two or more blanks after one question, joined only by "x", "and" or a
// comma, are separate answers. Math that merely uses several blanks (a
// power of ten, a ratio, a point, a balanced equation) stays together.
function stemStudioBlankChain(string $text): ?array {
    $text=trim($text);
    $count=preg_match_all(STEM_STUDIO_BLANK,$text,$marks,PREG_OFFSET_CAPTURE);
    if ($count<2 || $count>6 || mb_strlen($text)>1700 ||
        preg_match('/[=^→<>|$\\\\]|\b(?:balanc\w*|coefficients?|coordinates?|order(?:ed|s)?|ratios?|fractions?|points?|'.
            'intervals?|factors?|products?|equations?|expressions?|notation|formulas?|exponents?|powers?|vectors?|'.
            'matri(?:x|ces)|inequalit\w*|explain|justify|choose|select|circle|optional|either)\b/iu',$text)) return null;
    $lead=rtrim(substr($text,0,$marks[0][0][1]));
    if (!preg_match('/[?:]$/D',$lead) || !preg_match('/\pL/u',$lead)) return null;
    $shown='';
    foreach ($marks[0] as $i=>[$blank,$at]) {
        $shown.='['.($i+1).']';
        $end=$at+strlen($blank);
        if ($i===$count-1) {
            if (!preg_match('/^[.\h]*$/D',substr($text,$end))) return null;
            break;
        }
        $gap=substr($text,$end,$marks[0][$i+1][1]-$end);
        if (!preg_match('/^\h*(x|×|and|&|,|;)\h*$/iuD',$gap,$join)) return null;
        $shown.=($join[1]===',' || $join[1]===';' ? $join[1].' ' : ' '.$join[1].' ');
    }
    $prompts=[];
    for ($i=1;$i<=$count;$i++)
        $prompts[]=sprintf(_('%1$s %2$s'."\n".'Blank %3$d of %4$d: ___'),$lead,$shown,$i,$count);
    return $prompts;
}

// A line in the shared text can state the givens before its question. Keep
// those sentences for every part and move only the question and its blanks.
function stemStudioSharedChain(string $line): ?array {
    if (!($prompts=stemStudioBlankChain($line)) ||
        !preg_match(STEM_STUDIO_BLANK,$line,$mark,PREG_OFFSET_CAPTURE)) return null;
    $at=$mark[0][1];
    $sentences=preg_split('/(?<=[.!?])\h+/u',trim(substr($line,0,$at)));
    $question=array_pop($sentences);
    $keep=implode(' ',$sentences);
    if ($keep!=='' && !($prompts=stemStudioBlankChain($question.' '.substr($line,$at)))) return null;
    return [$keep,$prompts];
}

// Parents of a cross and the boxes of a square have no single right order,
// however they came to be separate fields.
function stemStudioOrderOpenParts(string $card,array $prompts): array {
    $cross=preg_match('/\b(?:punnett|cross(?:ed|es)?|offspring)\b/iu',$card);
    $open=[];
    foreach ($prompts as $i=>$prompt) {
        if (!is_string($prompt) || preg_match('/%|\bpercent/iu',$prompt)) continue;
        if (preg_match('/\bBlank [0-9]+ of [0-9]+\b/u',$prompt) ||
            ($cross && preg_match('/\b(?:parents?|genotypes?|box|cell|blank)\b/iu',$prompt))) $open[]=$i;
    }
    return count($open)>1 ? $open : [];
}

function stemStudioOpenNotice(array $prompts): string {
    return preg_grep('/\bpunnett\b.*\b(?:box|cell)\b|\b(?:box|cell)\b.*\bpunnett\b/iu',array_filter($prompts,'is_string'))
        ? stemStudioSquareNotice() : stemStudioOrderNotice();
}

// Split a key only when it names exactly one short answer per blank.
function stemStudioSplitKey($key,int $count): ?array {
    if (!is_string($key)) return null;
    $values=preg_split('/\h*(?:[;,\r\n&×]|\h(?:x|and)\h)\h*/iu',trim($key));
    if (count($values)!==$count) return null;
    foreach ($values as $value)
        if (mb_strlen($value)>120 || !preg_match('/[\pL\pN]/u',$value) || !stemStudioFieldAnswer($value)) return null;
    return $values;
}

// Straight ruled lines that make only an r by c grid of empty boxes. Lines
// copied from a scan can be a few units apart where they should meet.
function stemStudioRuledGrid(array $segments): ?array {
    if (count($segments)<4 || count($segments)>40) return null;
    $xs=$ys=[];
    foreach ($segments as [$x1,$y1,$x2,$y2]) {
        array_push($xs,$x1,$x2);
        array_push($ys,$y1,$y2);
    }
    $near=max(1,0.04*max(max($xs)-min($xs),max($ys)-min($ys)));
    $lines=[[],[]];
    foreach ($segments as [$x1,$y1,$x2,$y2]) {
        if (abs($y1-$y2)<=$near && abs($x1-$x2)>$near) $lines[0][]=[($y1+$y2)/2,min($x1,$x2),max($x1,$x2)];
        elseif (abs($x1-$x2)<=$near && abs($y1-$y2)>$near) $lines[1][]=[($x1+$x2)/2,min($y1,$y2),max($y1,$y2)];
        else return null;
    }
    $levels=[];
    foreach ($lines as $axis=>$found) {
        usort($found,static fn($a,$b)=>$a[0]<=>$b[0]);
        $groups=[];
        $last=null;
        foreach ($found as $line) {
            if ($last===null || $line[0]-$last>$near) $groups[]=[];
            $groups[count($groups)-1][]=$line;
            $last=$line[0];
        }
        if (count($groups)<2) return null;
        $levels[$axis]=$groups;
    }
    // Every ruled line must reach across the whole grid without a gap.
    foreach ($levels as $axis=>$groups) {
        $across=$levels[1-$axis];
        $from=$across[0][0][0];
        $to=$across[count($across)-1][0][0];
        foreach ($groups as $group) {
            usort($group,static fn($a,$b)=>$a[1]<=>$b[1]);
            $reach=$from;
            foreach ($group as [,$start,$end]) {
                if ($start>$reach+$near || $start<$from-$near || $end>$to+$near) return null;
                $reach=max($reach,$end);
            }
            if ($reach<$to-$near) return null;
        }
    }
    return [count($levels[0])-1,count($levels[1])-1];
}

function stemStudioBlankGridFigure(array $diagram): ?array {
    $raw=$diagram['params']['diagram']??null;
    if (($diagram['source']??null)!=='geometry-diagram' || !is_string($raw) || strlen($raw)>50000) return null;
    $d=json_decode($raw,true,16);
    if (!is_array($d) || !empty($d['labels']) || array_diff(array_keys($d),['labels','segments','nodes']) ||
        !is_array($d['nodes']??null) || !is_array($d['segments']??null)) return null;
    $segments=[];
    foreach ($d['segments'] as $s) {
        $a=is_string($s['from']??null)?($d['nodes'][$s['from']]??null):null;
        $b=is_string($s['to']??null)?($d['nodes'][$s['to']]??null):null;
        if (!is_array($a) || !is_array($b) || ($s['arrows']??'none')!=='none' ||
            !is_numeric($a[0]??null) || !is_numeric($a[1]??null) || !is_numeric($b[0]??null) || !is_numeric($b[1]??null)) return null;
        $segments[]=[$a[0],$a[1],$b[0],$b[1]];
    }
    return stemStudioRuledGrid($segments);
}

function stemStudioAsksSquare(string $text): bool {
    return (bool)preg_match('/\b(?:show|complete|fill(?: in)?|draw|make|set up)\b[^.?!]{0,60}\bpunnett\s+square\b/iu',$text);
}

function stemStudioSquarePrompts(): array {
    return [_('Punnett square, top left box: ___'),_('Punnett square, top right box: ___'),
        _('Punnett square, bottom left box: ___'),_('Punnett square, bottom right box: ___')];
}

// The four boxes of an ASCII square in a private reference, row by row.
function stemStudioSquareKey($key): ?array {
    if (!is_string($key) || preg_match_all('/^\h*[A-Za-z]{1,2}\h*\|\h*([A-Za-z]{2})\h*\|\h*([A-Za-z]{2})\h*\|?\h*$/mu',
        $key,$rows,PREG_SET_ORDER)!==2) return null;
    return [$rows[0][1],$rows[0][2],$rows[1][1],$rows[1][2]];
}

// Rewrite a page reading before its fields are planned, so the independent
// audit sees and counts the same separate fields students will.
function stemStudioSplitInventoryRow(array $row): array {
    unset($row['_hold']);
    $row=stemStudioSeparateRow($row);
    $parts=$row['parts']??null;
    if (!is_array($parts) || !array_is_list($parts) || count(array_filter($parts,'is_string'))!==count($parts) ||
        !is_string($row['prompt']??null) || !is_string($row['directions']??null)) return $row;
    $all=trim($row['directions']."\n".$row['prompt']."\n".implode("\n",$parts));
    // A square read as a table still has its parents in either order.
    if (($row['kind']??null)==='table') {
        if (stemStudioAsksSquare($all)) $row['_hold']=stemStudioOrderNotice();
        return $row;
    }
    $open=stemStudioOrderOpenParts($all,$parts);
    // Written review keeps a teacher approval from fixing an order.
    foreach ($open as $i) if (isset($row['responses'][$i]['kind']))
        $row['responses'][$i]=['kind'=>'written','box'=>[]];
    if ($open) $row['_hold']=stemStudioOpenNotice($parts);
    elseif (!isset($row['_hold']) && count($parts)>1 && stemStudioAsksSquare($all)) $row['_hold']=stemStudioOrderNotice();
    return $row;
}

function stemStudioSeparateRow(array $row): array {
    $parts=$row['parts']??null;
    $fields=$row['responses']??null;
    if (($row['kind']??null)==='table' || !is_array($parts) || !array_is_list($parts) ||
        !is_array($fields) || !array_is_list($fields) || !is_string($row['prompt']??null) ||
        !is_string($row['directions']??null) || !is_int($row['owner']??null) ||
        count(array_filter($parts,'is_string'))!==count($parts) || !empty($row['credit']['parts'])) return $row;
    $asks=stemStudioAsksSquare(trim($row['directions']."\n".$row['prompt']."\n".implode("\n",$parts)));

    // Blanks joined together inside the shared text belong to no part.
    $shared=[];
    $text=['directions'=>$row['directions'],'prompt'=>$row['prompt']];
    foreach ($text as $name=>$value) {
        $lines=preg_split('/\R/u',$value);
        foreach ($lines as $i=>$line) {
            if (!($chain=stemStudioSharedChain($line))) continue;
            array_push($shared,...$chain[1]);
            if ($chain[0]!=='') $lines[$i]=$chain[0];
            else unset($lines[$i]);
        }
        $text[$name]=trim(implode("\n",$lines));
    }
    $expanded=[];
    $split=[];
    $grid=null;
    if ($asks && ($row['kind']??null)==='schematic' && is_string($row['settings']??null)) {
        $settings=json_decode($row['settings'],true,8);
        $edges=is_array($settings['edges']??null)?$settings['edges']:[];
        if ($edges && empty($settings['labels']) && empty($settings['circles']) &&
            empty($settings['ellipses']) && empty($settings['shading']) &&
            !array_filter($edges,static fn($e)=>!is_array($e) || count($e)!==6 || count(array_filter($e,'is_int'))!==6 || $e[5]!==0))
            $grid=stemStudioRuledGrid(array_map(static fn($e)=>array_slice($e,0,4),$edges));
    }
    $square=[];
    foreach ($parts as $i=>$part) {
        if ($grid===[2,2] && preg_match('/\bpunnett\s+square\b/iu',$part) && !preg_match(STEM_STUDIO_BLANK,$part) &&
            !preg_match('/%|\bpercent/iu',$part)) $square[]=$i;
    }
    foreach ($parts as $i=>$part) {
        $children=count($square)===1 && $square[0]===$i ? stemStudioSquarePrompts() : stemStudioBlankChain($part);
        $expanded[]=$children??[$part];
        if ($children) $split[$i]=true;
    }
    if (!$split && !$shared) return $row;
    $written=['kind'=>'written','box'=>[]];
    $prompts=array_merge($shared,...$expanded);
    if (count($prompts)<2 || count($prompts)>12 || count(array_unique($prompts))!==count($prompts)) return $row;
    $total=count($prompts);
    if (!$parts) {
        if (count($fields)!==1 && count($fields)!==$total) return $row;
        $responses=array_fill(0,$total,$written);
        $owner=0;
    } else {
        $new=array_sum(array_map('count',$expanded));
        if (count($fields)===count($parts)) {
            $responses=array_fill(0,count($shared),$written);
            foreach ($expanded as $i=>$children) {
                if (isset($split[$i])) array_push($responses,...array_fill(0,count($children),$written));
                else $responses[]=$fields[$i];
            }
        } elseif (count($fields)===$total) {
            $responses=$fields;
            $at=0;
            foreach ([$shared?:null,...$expanded] as $n=>$children) {
                if ($children===null) continue;
                if (!$n || isset($split[$n-1])) foreach (array_keys($children) as $k) $responses[$at+$k]=$written;
                $at+=count($children);
            }
        } else return $row;
        // The figure's owner moves with its part, or becomes shared.
        $owner=0;
        if ($row['owner']>0 && !isset($split[$row['owner']-1])) {
            $owner=count($shared)+1;
            for ($i=0;$i<$row['owner']-1;$i++) $owner+=count($expanded[$i]??[]);
        }
    }
    $row['directions']=$text['directions'];
    $row['prompt']=$text['prompt'];
    $row['parts']=$prompts;
    $row['responses']=$responses;
    $row['owner']=$owner;
    $row['_hold']=count($square)===1?stemStudioSquareNotice():stemStudioOrderNotice();
    return $row;
}

// Only a converter's own new draft may be restructured, never a saved,
// checked, approved or teacher-configured question.
function stemStudioFreshImport(array $q): bool {
    return ($q['worksheetImport']??null)===true && empty($q['approved']) && is_int($q['points']??null) &&
        $q['points']>0 && $q['points']<=9998 && is_string($q['prompt']??null) &&
        in_array($q['type']??null,['essay','multipart'],true) &&
        !array_intersect_key($q,array_flip(['qid','bestOf','answerSeal','answerCheck','responseLayout','tableCells',
            'variants','rubric','pin','sourceCheck','table','figure','sharedResponses']));
}

// Keep the exact total while sharing one part's points among its fields.
function stemStudioShareCredit(int|float $points,int $count): ?array {
    $cents=(int)round($points*100);
    if ($cents<$count) return null;
    $shares=[];
    for ($i=0;$i<$count;$i++) $shares[]=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
    return $shares;
}

function stemStudioChartLine(string $line): string {
    $cells=array_map(static fn($c)=>preg_replace('/_{2,}|\[blank\]/iu','___',
        preg_replace('/^\*\*(.+)\*\*$/u','$1',trim($c))),explode('|',trim($line)));
    if (count($cells)>2 && $cells[0]==='' && end($cells)==='') $cells=array_slice($cells,1,-1);
    return implode("\x1f",$cells);
}

// A chart whose rows were copied into separate parts is one table. The
// parts must repeat its rows exactly and cover its blanks one for one.
function stemStudioCollapseChartParts(array &$q): bool {
    $parts=$q['parts']??null;
    if (($q['type']??null)!=='multipart' || !is_array($parts) || !array_is_list($parts) || count($parts)<2 ||
        !str_contains($q['prompt'],'|') || !($table=stemStudioPromptTable($q['prompt'],2,STEM_STUDIO_TABLE_MAX_CELLS)) ||
        count($table['blanks'])!==count($parts) || preg_match(STEM_STUDIO_BLANK,$table['directions']) ||
        !stemStudioTableIsTask($table)) return false;
    $rows=array_map(static fn($row)=>stemStudioChartLine(implode(' | ',
        array_map(static fn($c)=>$c===''?'___':$c,$row))),$table['rows']);
    // Which blank each printed row holds, for rows with exactly one.
    $owners=[];
    foreach ($table['blanks'] as $i=>[$r]) $owners[$r][]=$i;
    $keys=[];
    foreach ($parts as $part) {
        if (!is_array($part) || ($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['type','prompt','points','referenceKey'])) return false;
        $blank=null;
        foreach (preg_split('/\R/u',trim($part['prompt'])) as $line) {
            if (!str_contains($line,'|')) return false;
            $found=array_keys($rows,stemStudioChartLine($line),true);
            if (count($found)!==1) return false;
            if (!preg_match(STEM_STUDIO_BLANK,$line)) continue;
            $mine=$owners[$found[0]]??[];
            if ($blank!==null || count($mine)!==1) return false;
            $blank=$mine[0];
        }
        if ($blank===null || array_key_exists($blank,$keys)) return false;
        $keys[$blank]=$part['referenceKey']??null;
    }
    ksort($keys);
    $keys=array_values($keys);
    unset($q['parts']);
    $q['type']='essay';
    // Supplied keys stay as unchecked cell proposals. Otherwise the writer
    // answers each cell through the ordinary table request.
    if (stemStudioTableFromAnswers($table,$keys) && count(array_filter($keys,'stemStudioFieldAnswer'))===count($keys)) {
        $q['tableCells']=$keys;
        $q['referenceKey']=stemStudioTableReference($table,$keys);
    }
    return true;
}

function stemStudioSplitSquare(array &$q): bool {
    if (($q['type']??null)!=='multipart' || !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        !is_array($q['diagram']??null) || stemStudioBlankGridFigure($q['diagram'])!==[2,2]) return false;
    $found=[];
    foreach ($q['parts'] as $i=>$part) {
        if (!is_array($part) || ($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['type','prompt','points','referenceKey','sourceWarning'])) continue;
        $text=trim(str_replace('[picture]','',$part['prompt']));
        if (!preg_match(STEM_STUDIO_BLANK,$text) && !preg_match('/%|\bpercent|\bexplain|\bwhy\b/iu',$text) &&
            (stemStudioAsksSquare($text) || ($text==='' && stemStudioAsksSquare($q['prompt'])))) $found[]=$i;
    }
    if (count($found)!==1 || count($q['parts'])+3>12) return false;
    $part=$q['parts'][$found[0]];
    if (!($shares=stemStudioShareCredit($part['points']??0,4))) return false;
    $keys=stemStudioSquareKey($part['referenceKey']??null);
    $boxes=[];
    foreach (stemStudioSquarePrompts() as $i=>$prompt)
        $boxes[]=['type'=>'essay','prompt'=>$prompt,'points'=>$shares[$i]]+($keys?['referenceKey'=>$keys[$i]]:[]);
    if (isset($part['sourceWarning'])) $boxes[0]['sourceWarning']=$part['sourceWarning'];
    array_splice($q['parts'],$found[0],1,$boxes);
    return true;
}

function stemStudioSplitChains(array &$q): bool {
    if (($q['type']??null)==='essay') {
        if (isset($q['parts'])) return false;
        // The blanks must be the only ones and end the question.
        $lines=preg_split('/\R/u',trim($q['prompt']));
        $last=array_pop($lines);
        if (!($chain=stemStudioSharedChain($last))) return false;
        [$keep,$prompts]=$chain;
        $intro=trim(implode("\n",$lines)."\n".$keep);
        if (preg_match(STEM_STUDIO_BLANK,$intro) || str_contains($intro,'|') ||
            mb_strlen($intro)>2000 || !($shares=stemStudioShareCredit($q['points'],count($prompts)))) return false;
        $keys=stemStudioSplitKey($q['referenceKey']??null,count($prompts));
        $q['parts']=[];
        foreach ($prompts as $i=>$prompt)
            $q['parts'][]=['type'=>'essay','prompt'=>$prompt,'points'=>$shares[$i]]+($keys?['referenceKey'=>$keys[$i]]:[]);
        $q['type']='multipart';
        $q['prompt']=$intro!==''?$intro:_('Complete each part.');
        unset($q['referenceKey']);
        return true;
    }
    $parts=$q['parts']??null;
    if (!is_array($parts) || !array_is_list($parts) || !$parts ||
        count(array_filter($parts,'is_array'))!==count($parts)) return false;
    $changed=false;
    $out=[];
    foreach ($parts as $part) {
        $prompts=($part['type']??null)==='essay' && is_string($part['prompt']??null) &&
            !array_diff(array_keys($part),['type','prompt','points','referenceKey','sourceWarning'])
            ? stemStudioBlankChain($part['prompt']) : null;
        if (!$prompts || !($shares=stemStudioShareCredit($part['points']??0,count($prompts)))) {
            $out[]=$part;
            continue;
        }
        $keys=stemStudioSplitKey($part['referenceKey']??null,count($prompts));
        foreach ($prompts as $i=>$prompt)
            $out[]=['type'=>'essay','prompt'=>$prompt,'points'=>$shares[$i]]+($keys?['referenceKey'=>$keys[$i]]:[])+
                (!$i && isset($part['sourceWarning'])?['sourceWarning'=>$part['sourceWarning']]:[]);
        $changed=true;
    }
    // A shared line of joined blanks moves to fields at the start. Every
    // part is then worth the same share of the unchanged question total,
    // so parts already weighted differently stay where they are.
    $equal=count(array_unique(array_map(static fn($p)=>(string)($p['points']??''),$parts)))===1;
    $lines=preg_split('/\R/u',$q['prompt']);
    $moved=[];
    foreach ($lines as $i=>$line) {
        if (!$equal || str_contains($q['prompt'],'|') || !($chain=stemStudioSharedChain($line))) continue;
        foreach ($chain[1] as $prompt) $moved[]=['type'=>'essay','prompt'=>$prompt];
        if ($chain[0]!=='') $lines[$i]=$chain[0];
        else unset($lines[$i]);
    }
    $rest=trim(implode("\n",$lines));
    if ($moved && !preg_match(STEM_STUDIO_BLANK,$rest) &&
        ($shares=stemStudioShareCredit($q['points'],count($moved)+count($out)))) {
        $out=[...$moved,...$out];
        foreach ($out as $i=>&$entry) $entry['points']=$shares[$i];
        unset($entry);
        $q['prompt']=$rest!==''?$rest:_('Complete each part.');
        $changed=true;
    }
    if (!$changed || count($out)>12 || count(array_unique(array_column($out,'prompt')))!==count($out)) return false;
    $q['parts']=$out;
    return true;
}

// Call on a new draft before any field is planned or keyed.
function stemStudioRestructureImports(array &$draft): void {
    foreach ($draft['questions'] as &$q) {
        if (!stemStudioFreshImport($q)) continue;
        // A key made only of separators is no key. Let the writer answer.
        $empty=static function (array &$node): void {
            if (is_string($node['referenceKey']??null) && preg_match('/^[\s;,|]*$/uD',$node['referenceKey']))
                unset($node['referenceKey']);
        };
        $empty($q);
        foreach (is_array($q['parts']??null)?array_keys($q['parts']):[] as $i)
            if (is_array($q['parts'][$i])) $empty($q['parts'][$i]);
        if (stemStudioCollapseChartParts($q)) continue;
        $next=$q;
        $square=stemStudioSplitSquare($next);
        $chain=stemStudioSplitChains($next);
        $prompts=is_array($next['parts']??null)?array_column($next['parts'],'prompt'):[];
        $open=stemStudioOrderOpenParts($next['prompt']."\n".implode("\n",array_filter($prompts,'is_string')),$prompts);
        if (!$square && !$chain && !$open) continue;
        stemStudioHoldResponseLayout($next,$square ? stemStudioSquareNotice() : stemStudioOpenNotice($prompts));
        $q=$next;
    }
    unset($q);
}

// "No answer was supplied" describes the conversion, not a question whose
// every answer has since been checked. A seal that was valid is renewed for
// the same item without that one server sentence.
function stemStudioDropAnsweredNotice(array &$q): void {
    $notice=_('No answer was supplied. Verify the prompt and add a key or use manual grading.');
    if (empty($q['worksheetImport']) || empty($q['verified']) || empty($q['answerVerified']) ||
        !is_string($q['sourceWarning']??null) || !str_contains($q['sourceWarning'],$notice)) return;
    $sealed=isset($q['answerSeal']);
    if ($sealed && (!is_string($q['answerSeal']) || ($seal=stemStudioAnswerSeal($q))===null ||
        !hash_equals($seal,$q['answerSeal']))) return;
    $next=$q;
    $next['sourceWarning']=trim(str_replace($notice,'',$next['sourceWarning']));
    if ($next['sourceWarning']==='') unset($next['sourceWarning']);
    if ($sealed) $next['answerSeal']=stemStudioAnswerSeal($next);
    if (stemStudioVerification($next)!==null && stemStudioSourceReady($next)) $q=$next;
}
