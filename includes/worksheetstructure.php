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

// A sentence may be transcribed once with blanks and again as named
// response fields. Keep each slot on its part only, after matching every
// name, unit and position exactly. Never remove an extra student task.
function stemStudioSharedQuantitySlots(array $row): array {
    if (($row['kind']??null)!=='none' || ($row['owner']??null)!==0 || ($row['box']??null)!==[] ||
        !is_string($row['prompt']??null) || !is_array($row['parts']??null) || !array_is_list($row['parts']) ||
        ($n=count($row['parts']))<2 || $n>6 || !is_array($row['responses']??null) ||
        count($row['responses'])!==$n || preg_match_all('/_{2,}|\[blank\]|\(blank\)/iu',$row['prompt'])!==$n)
        return $row;
    $changed=$row['prompt'];
    $seen=[];
    foreach ($row['parts'] as $i=>$part) {
        if (!is_string($part) || ($row['responses'][$i]['kind']??null)!=='value' ||
            ($row['responses'][$i]['box']??null)!==[] ||
            !preg_match('~^(\pL+(?:\h+\pL+){0,3}):\h+_{2,}\h+([a-zA-Z/²³]{1,12})$~uD',trim($part),$m)) return $row;
        $name=mb_strtolower($m[1]);
        $pattern='~\b((?i:'.preg_quote($name,'~').' of)\h+)_{2,}(?=\h+'.preg_quote($m[2],'~').
            '(?:[.,;]|\h+(?:and|or)\h|$))~u';
        if (isset($seen[$name]) || preg_match_all($pattern,$changed,$hits,PREG_OFFSET_CAPTURE)!==1 ||
            strpos($changed,'__')!==$hits[0][0][1]+strlen($hits[1][0][0])) return $row;
        $seen[$name]=true;
        $changed=preg_replace($pattern,'$1(blank)',$changed);
    }
    $row['prompt']=$changed;
    return $row;
}

// A table can be a classification exercise on one card and the data
// for later written questions. Omit only the duplicated, empty marking
// column on those later cards. Keep the unmodified crop for comparison.
function stemStudioSharedClassification(array $rows): array {
    $source=$rows[0]??null;
    $directions=$source['directions']??null;
    if (!is_string($directions) || !array_is_list($rows) || count($rows)<2 || count($rows)>12 ||
        ($source['kind']??null)!=='table' || ($source['owner']??null)!==0 || ($source['settings']??null)!=='' ||
        !stemStudioSourceRect($source['box']??null) || !is_string($source['prompt']??null) ||
        ($source['parts']??null)!==[] || ($source['responses']??null)!==[] ||
        !preg_match('/\bUse the table for questions ([1-9]\d?)[–-]([1-9]\d?)\./u',$directions,$range) ||
        $range[2]-$range[1]+1!==count($rows) || preg_match('/_|\[blank\]|\(blank\)/i',$directions)) return $rows;
    $table=explode("\n",$source['prompt']);
    $title=array_shift($table);
    if (count($table)<3 || count($table)>21 ||
        !preg_match('/^([^|_?]{1,180}\.) Mark each (?:line|row) ([A-Z]) for \pL+ or ([A-Z]) for [^|_?]{1,180}\.$/uD',$title,$codes) ||
        $codes[2]===$codes[3] || !str_ends_with($table[0]," | $codes[2] or $codes[3]")) return $rows;
    $data=[];
    foreach ($table as $i=>$line) {
        $columns=explode(' | ',$line);
        if (count($columns)<3 || ($i && count($columns)!==$width) ||
            ($i && end($columns)!=='___')) return $rows;
        $width=count($columns);
        array_pop($columns);
        foreach ($columns as $cell)
            if (trim($cell)==='' || preg_match('/[|_?]|\[blank\]|\(blank\)/i',$cell)) return $rows;
        $data[]=implode(' | ',$columns);
    }
    $prefix=$codes[1]."\n".implode("\n",$table)."\n";
    foreach ($rows as $i=>$row) {
        if (($row['label']??null)!==(string)($range[1]+$i) || ($row['directions']??null)!==$directions ||
            ($row['kind']??null)!=='table' || ($row['box']??null)!==$source['box'] ||
            ($row['owner']??null)!==0 || ($row['settings']??null)!=='' || !is_string($row['prompt']??null)) return $rows;
        if (!$i) continue;
        if (!str_starts_with($row['prompt'],$prefix) || !is_array($row['parts']??null) || !array_is_list($row['parts']) ||
            !is_array($row['responses']??null) || !array_is_list($row['responses']) ||
            count($row['responses'])!==max(1,count($row['parts']))) return $rows;
        $task=substr($row['prompt'],strlen($prefix));
        if (!preg_match('/^(?:Prepare|Find|Calculate|Explain|Use)\b/',$task)) return $rows;
        foreach ([$task,...$row['parts']] as $text)
            if (!is_string($text) || trim($text)==='' ||
                preg_match('/[|_\r\n]|\[blank\]|\(blank\)|\b(?:mark|label|classify|column|each (?:line|row)|fill|enter)\b/i',$text) ||
                str_contains($text,"$codes[2] or $codes[3]")) return $rows;
        foreach ($row['responses'] as $field)
            if (($field['kind']??null)!=='written' || ($field['box']??null)!==[]) return $rows;
    }
    $reference=$codes[1]."\n".implode("\n",$data)."\n";
    foreach ($rows as $i=>$row) if ($i) $rows[$i]['prompt']=$reference.substr($row['prompt'],strlen($prefix));
    return $rows;
}

// In a numbered passage, an explicit "(3) ___" and its matching
// "3. ___" response are the same task. Require the entire consecutive
// range on the card, including its printed title and response kinds.
function stemStudioNumberedPassage(array $row): array {
    if (($row['kind']??null)!=='none' || ($row['owner']??null)!==0 || ($row['box']??null)!==[] ||
        ($row['settings']??null)!=='' || !is_string($row['prompt']??null) || !is_string($row['directions']??null) ||
        !is_string($row['label']??null) || !preg_match('/^([1-9]\d?)\h*[-–]\h*([1-9]\d?)$/uD',$row['label'],$m) ||
        ($n=$m[2]-$m[1]+1)<2 || $n>12 || !is_array($row['parts']??null) || !array_is_list($row['parts']) ||
        !is_array($row['responses']??null) || !array_is_list($row['responses']) || count($row['responses'])!==$n ||
        count($row['parts'])!==$n || preg_match('/_{2,}|\[blank\]|\(blank\)/iu',$row['directions']) ||
        preg_match_all('/_{2,}|\[blank\]|\(blank\)/iu',$row['prompt'])!==$n ||
        preg_match_all('/\((\d+)\)\h+___(?!_)/u',$row['prompt'],$gaps)!==$n) return $row;
    foreach ($gaps[1] as $i=>$number) {
        if ($number!==(string)($m[1]+$i) || $row['parts'][$i]!==$number.'. ___' ||
            ($row['responses'][$i]['kind']??null)!=='label' || ($row['responses'][$i]['box']??null)!==[]) return $row;
    }
    $row['prompt']=str_replace('___','(blank)',$row['prompt']);
    return $row;
}

// A sequence can be reprinted in full with separately named fields.
// Match the adjacent terms on both sides, including an open end. Never
// infer a missing value or touch later requests for reasoning or checks.
function stemStudioNamedTermSlots(array $row): array {
    if (($row['kind']??null)!=='none' || ($row['owner']??null)!==0 || ($row['box']??null)!==[] ||
        ($row['settings']??null)!=='' || !is_string($row['prompt']??null) || !is_string($row['directions']??null) ||
        !is_array($row['parts']??null) || !array_is_list($row['parts']) || !is_array($row['responses']??null) ||
        !array_is_list($row['responses']) || count($row['parts'])!==count($row['responses']) ||
        !preg_match('/\bsequence\b[^\n]*\btwo missing terms\b[^\n]*\n([0-9, ._-]+)$/iD',$row['prompt'],$m) ||
        preg_match_all('/_{2,}|\[blank\]|\(blank\)/iu',$row['directions']."\n".$row['prompt'])!==2) return $row;
    $terms=explode(', ',$m[1]);
    if (count($terms)<4 || count($terms)>16 ||
        count(preg_grep('/^(?:___|-?\d+(?:\.\d+)?)$/D',$terms))!==count($terms) ||
        count($blanks=array_keys($terms,'___',true))!==2) return $row;
    foreach ($blanks as $i=>$j) {
        $left=$terms[$j-1]??null;
        $right=$terms[$j+1]??null;
        if ($left==='___' || $right==='___') return $row;
        $location=$left===null?"before $right":($right===null?"after $left":"between $left and $right");
        $nth=$i?'Second':'First';
        if (($row['parts'][$i]??null)!=="$nth missing term ($location)" ||
            ($row['responses'][$i]['kind']??null)!=='value' || ($row['responses'][$i]['box']??null)!==[]) return $row;
    }
    $row['prompt']=str_replace('___','(blank)',$row['prompt']);
    return $row;
}

// A graph may have a table of measurements below it and a final line
// asking for one more value at each setting. Keep the image and all the
// labels. Treat a transcribed gap as a reference only when a separate
// named field owns it, in the same order in both the text and the image.
function stemStudioSharedMeasurementTable(array $row): array {
    if (($row['kind']??null)!=='schematic' || ($row['owner']??null)!==0 || ($row['settings']??null)!=='' ||
        !stemStudioSourceRect($row['box']??null) || !is_string($row['prompt']??null) ||
        !is_string($row['directions']??null) || preg_match('/_{2,}|\[blank\]|\(blank\)/iu',$row['directions']) ||
        !is_array($row['parts']??null) || !array_is_list($row['parts']) || !is_array($row['responses']??null) ||
        !array_is_list($row['responses']) || ($n=count($row['parts']))<4 || $n>24 ||
        count($row['responses'])!==$n || preg_match('/\[blank\]|\(blank\)/iu',$row['prompt'])) return $row;
    $lines=preg_split('/\R/u',$row['prompt']);
    $table=preg_grep('/\|/',$lines);
    if (count($table)<3 || array_key_last($table)-array_key_first($table)+1!==count($table)) return $row;
    $end=array_key_last($table);
    $headers=array_map('trim',explode('|',array_shift($table)));
    if (count($headers)<3 || !preg_match('/^\pL+ \(([\pL°]+)\)$/uD',array_shift($headers),$unit) ||
        count(array_unique($headers))!==count($headers) ||
        count(preg_grep('~^\pL+(?: \pL+){0,2} \([\pL/°²³]+\)$~uD',$headers))!==count($headers)) return $row;
    $i=0;
    if (($row['responses'][0]['kind']??null)==='label') {
        if (($row['responses'][0]['box']??null)!==[] || !is_string($row['parts'][0]) ||
            !str_ends_with($lines[0],'?') || !str_starts_with($row['parts'][0],$lines[0].' Choose ') ||
            preg_match('/_{2,}|\[blank\]|\(blank\)/iu',$row['parts'][0])) return $row;
        ++$i;
    }
    if (preg_match_all('/_{2,}/',$row['prompt'])!==$n-$i) return $row;
    $settings=$bands=[];
    foreach ($table as $line) {
        $cells=array_map('trim',explode('|',$line));
        $setting=array_shift($cells).' '.$unit[1];
        if (isset($settings[$setting]) || !preg_match('/^\d+(?:\.\d+)? /D',$setting) ||
            $cells!==array_fill(0,count($headers),'___')) return $row;
        $settings[$setting]=true;
        $bands[]=array_map(static fn($name)=>"$setting: $name ___",$headers);
    }
    $extra=preg_grep('/^[^|]*__[^|]*$/D',$lines);
    if ($extra) {
        if (count($extra)!==1 || array_key_first($extra)<=$end ||
            !preg_match('/^(\pL[^:_?!]{1,72}): (.+)$/uD',reset($extra),$caption)) return $row;
        $slots=array_map(static fn($s)=>"___ at $s",array_keys($settings));
        $text=implode(', ',$slots);
        if ($caption[2]!==$text && $caption[2]!==$text.'.') return $row;
        $bands[]=array_map(static fn($s)=>$caption[1].': '.$s,$slots);
    }
    [$left,$top,$right,$bottom]=$row['box'];
    foreach ($bands as $band) {
        $x=$left;
        $y=null;
        foreach ($band as $name) {
            $field=$row['responses'][$i]??[];
            if (($row['parts'][$i]??null)!==$name || ($field['kind']??null)!=='value' ||
                !stemStudioSourceRect($field['box']??null)) return $row;
            ++$i;
            [$l,$t,$r,$b]=$field['box'];
            if ($l<$x || $t<$top || $r>$right || $b>$bottom || ($y!==null && $y!==[$t,$b])) return $row;
            $y=[$t,$b];
            $x=$r;
        }
        $top=$y[1];
    }
    if ($i===$n) $row['prompt']=str_replace('___','(blank)',$row['prompt']);
    return $row;
}

// A printed question and its explanation sometimes share one answer
// line. If both questions were also copied verbatim into separate parts,
// that line is not a third task. Keep the directions, figure and both
// parts intact and have the page reader check the resulting card.
function stemStudioPairedQuestions(array $row): array {
    if (($row['kind']??null)!=='schematic' || ($row['settings']??null)!=='' ||
        ($row['owner']??null)!==0 || !stemStudioSourceRect($row['box']??null) ||
        !is_string($row['directions']??null) || trim($row['directions'])==='' ||
        !is_string($row['prompt']??null) || !is_array($row['parts']??null) ||
        array_keys($row['parts'])!==[0,1] || !is_array($row['responses']??null) ||
        array_keys($row['responses'])!==[0,1] ||
        !in_array($row['responses'][0]['kind']??null,['value','label','written'],true) ||
        ($row['responses'][1]['kind']??null)!=='written' ||
        ($row['responses'][0]['box']??null)!==[] || ($row['responses'][1]['box']??null)!==[] ||
        preg_match('/_{2,}|\[blank\]|\(blank\)/iu',$row['directions'])!==0 ||
        !preg_match('/^(.+\?)\s+_{2,}$/suD',trim($row['prompt']),$printed)) return $row;
    foreach ($row['parts'] as $part) {
        if (!is_string($part) ||
            !preg_match('/^(?:Who|What|Which|When|Why|Where|How)\h+[^\r\n?!_\[\]]{4,240}\?$/iuD',$part) ||
            preg_match('/\(blank\)/iu',$part)) return $row;
    }
    [$task,$follow]=$row['parts'];
    if ($task===$follow) return $row;
    $exact=$task.' '.$follow;
    $combined=str_starts_with($task,'How many ') && $follow==='What are they?'
        ?substr($task,0,-1).' and what are they?':null;
    $source=preg_replace('/\s+/u',' ',$printed[1]);
    if ($source===$exact || $source===$combined) $row['prompt']='';
    return $row;
}

// Rewrite a page reading before its fields are planned, so the independent
// audit sees and counts the same separate fields students will.
function stemStudioSplitInventoryRow(array $row): array {
    unset($row['_hold']);
    $row=stemStudioPairedQuestions($row);
    $row=stemStudioSeparateRow(stemStudioSeparateMoleculeCounts($row));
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

// A particle diagram can ask for two separate counts in one sentence.
// Copy the printed species, label and box verbatim. A total, a printed
// pair of answers, a part-specific image or a weighted part stays intact.
function stemStudioSeparateMoleculeCounts(array $row): array {
    $parts=$row['parts']??null;
    $fields=$row['responses']??null;
    if (($row['kind']??null)!=='schematic' || ($row['owner']??null)!==0 ||
        !is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>=12 ||
        !is_array($fields) || !array_is_list($fields) || count($parts)!==count($fields) ||
        !is_string($row['prompt']??null) || !is_string($row['directions']??null) ||
        ($row['credit']['parts']??null)!==[] || !str_contains($row['prompt'],'→') ||
        preg_match('/\b(?:sum|total|together|combined|ratio|altogether|either|single|pair)\b/iu',
            $row['directions']."\n".$row['prompt'])) return $row;
    $formula='((?:[A-Z][a-z]?[₁-₉]?){1,4})';
    foreach ($fields as $field) if (($field['box']??null)!==[]) return $row;
    foreach ($parts as $i=>$part) {
        if (!is_string($part) || !in_array($fields[$i]['kind']??null,['written','value'],true) ||
            !preg_match('/^((?:\([a-z]\) )?How many )'.$formula.' and '.$formula.
                '( molecules are in the (?:Before|After) box\?)$/uD',$part,$m)) continue;
        if ($m[2]===$m[3]) return $row;
        foreach ([$m[2],$m[3]] as $species) {
            if (!preg_match('/(?<![\pL₀-₉])'.preg_quote($species,'/').'(?![\pL₀-₉])/u',$row['prompt'])) return $row;
            foreach ($parts as $other) {
                if (!is_string($other) || str_ends_with($other,'How many '.$species.$m[4])) return $row;
            }
        }
        array_splice($row['parts'],$i,1,[$m[1].$m[2].$m[4],$m[1].$m[3].$m[4]]);
        array_splice($row['responses'],$i,1,array_fill(0,2,['kind'=>'value','box'=>[]]));
        break;
    }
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
