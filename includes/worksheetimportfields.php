<?php
require_once __DIR__.'/worksheetchoiceslots.php';
require_once __DIR__.'/worksheetblanks.php';
require_once __DIR__.'/worksheetresponseplan.php';

// Keeps the answer fields a page reading returned. Rewrites blanks that are
// shown only as context, and holds any card that ends with fewer fields than
// its page printed. Nothing here reads or writes an answer.

// A part's printed letter or number, such as "a." or "(2)".
const STEM_STUDIO_PART_MARKER='/^\h*(?:\([a-z0-9]{1,3}\)|[a-z0-9]{1,3}[.)])\h+/iu';

// Words with each printed blank as its own token, for comparing sentences.
function stemStudioFieldWords(string $text): array {
    $text=mb_strtolower(preg_replace(STEM_STUDIO_BLANK,' ⎵ ',str_replace('**','',$text)));
    preg_match_all('/⎵|[\p{L}\p{N}]+/u',$text,$m);
    return $m[0];
}

// Consecutive pipe rows: first line index, line count and trimmed cells.
function stemStudioTableSpans(array $lines): array {
    $spans=[];
    for ($i=0,$n=count($lines);$i<$n;$i++) {
        $rows=[];
        $start=$i;
        while ($i<$n && preg_match('/\h\|\h|^\h*\|/u',$lines[$i]))
            $rows[]=array_map(static fn($c)=>preg_replace('/^\*\*(.+)\*\*$/u','$1',trim($c)),explode('|',$lines[$i++]));
        if (count($rows)>1) $spans[]=['start'=>$start,'rows'=>$rows];
    }
    return $spans;
}

function stemStudioBlankCell(string $cell): bool {
    return (bool)preg_match('/^(?:_{2,}|\[blank\]|\(blank\)|)$/iD',$cell);
}

// Empty and printed blank cells compare equal between copies of one table.
function stemStudioTableSignature(array $rows): string {
    return json_encode(array_map(static fn($row)=>array_map(static fn($c)=>stemStudioBlankCell($c)?'':
        implode(' ',stemStudioFieldWords($c)),array_values($row)),$rows),JSON_INVALID_UTF8_SUBSTITUTE);
}

// Replace the printed blank in the listed [row,column] cells only.
function stemStudioSetCells(array &$lines,int $start,array $cells,string $with): void {
    foreach ($cells as [$r,$c]) {
        $pieces=explode('|',$lines[$start+$r]);
        if (!isset($pieces[$c])) continue;
        $pieces[$c]=preg_replace(STEM_STUDIO_BLANK,$with,$pieces[$c],1);
        $lines[$start+$r]=implode('|',$pieces);
    }
}

// A heading cell is never an answer when it is the corner, or when its whole
// column is printed and every column with a gap has its own heading.
function stemStudioGivenHeadingCells(array $rows): array {
    $width=count($rows[0]);
    if (count(array_unique(array_map('count',$rows)))!==1) return [];
    $gaps=$cells=[];
    for ($c=0;$c<$width;$c++) foreach (array_slice($rows,1) as $row) if (stemStudioBlankCell($row[$c])) $gaps[$c]=true;
    $titled=true;
    foreach (array_keys($gaps) as $c) if (stemStudioBlankCell($rows[0][$c])) $titled=false;
    foreach ($rows[0] as $c=>$cell) {
        if (!preg_match('/^(?:_{2,}|\[blank\])$/iD',$cell)) continue;
        if (!$c || ($titled && !isset($gaps[$c]))) $cells[]=[0,$c];
    }
    return $cells;
}

// Shared lines which write the parts' blanks out again, such as
// "R = ___   I = ___", repeat them. They are not a second set of answers.
// At least two parts must be written out, and a line with other words must
// end in two of them.
function stemStudioWithoutPartLines(array $shared,array $parts): array {
    $asked=[];
    foreach ($parts as $i=>$part) {
        $words=stemStudioFieldWords(preg_replace(STEM_STUDIO_PART_MARKER,'',$part));
        if (in_array('⎵',$words,true) && array_diff($words,['⎵'])) $asked[$i]=$words;
    }
    $found=$restated=[];
    foreach ($shared as $key=>$text) {
        foreach (preg_split('/\R/u',$text) as $n=>$line) {
            if (str_contains($line,'|') || !preg_match(STEM_STUDIO_BLANK,$line)) continue;
            $stream=stemStudioFieldWords($line);
            // Walk back from the end of the line, one whole part at a time.
            $at=count($stream);
            $used=[];
            do {
                $matched=false;
                foreach ($asked as $i=>$words) if (!isset($used[$i]) && count($words)<=$at &&
                    array_slice($stream,$at-count($words),count($words))===$words) {
                    $used[$i]=true;
                    $at-=count($words);
                    $matched=true;
                    break;
                }
            } while ($matched);
            if (!$used || ($at && count($used)<2) || in_array('⎵',array_slice($stream,0,$at),true)) continue;
            $asked=array_diff_key($asked,$used);
            $restated+=$used;
            $found[$key][$n]=$at ? rtrim(preg_replace([STEM_STUDIO_BLANK,'/\h{2,}/u'],['',' '],$line)) : null;
        }
    }
    if (count($restated)<2) return $shared;
    foreach ($found as $key=>$changed) {
        $lines=preg_split('/\R/u',$shared[$key]);
        foreach ($changed as $n=>$line) $lines[$n]=$line;
        $shared[$key]=implode("\n",array_filter($lines,static fn($line)=>$line!==null));
    }
    return $shared;
}

// Shared blanks which the parts ask for again, one part to each blank. A part
// repeats a shared line, adding its heading ("Frequencies, HH: ___"), or a
// run of a longer sentence. Case matters: HH, Hh and hh differ. A repeated
// label line is dropped and a repeated sentence keeps a "(blank)". Returns
// null unless every shared blank has exactly one such part.
function stemStudioOwnedSharedBlanks(array $shared,array $parts): ?array {
    $words=static function (string $text): array {
        preg_match_all('/_{2,}|\[blank\]|[\p{L}\p{N}]+/iu',str_replace('**','',$text),$m);
        return array_map(static fn($w)=>preg_match(STEM_STUDIO_BLANK,$w)?'⎵':$w,$m[0]);
    };
    $lines=$stream=$blanks=[];
    foreach ($shared as $t=>$text) foreach (preg_split('/\R/u',$text) as $n=>$line) {
        if (str_contains($line,'|') && preg_match(STEM_STUDIO_BLANK,$line)) return null;
        $start=count($stream);
        foreach ($words($line) as $word) {
            if ($word==='⎵') $blanks[count($stream)]=true;
            $stream[]=$word;
        }
        $lines[]=[$t,$n,$start,array_slice($stream,$start),$line];
    }
    if (!$blanks) return null;
    $owned=$dropped=$order=[];
    $loose=false;
    foreach ($parts as $part) {
        // "2) First blank, before the arrow: ___ →" names its blank by place
        // on the one shared line with the same label.
        if (preg_match('/^\h*(?:(\d{1,3}|[a-z])[.)]\h+)?(first|second|third|fourth|fifth|sixth)\h+(?:blank|gap)'.
            '(,?\h+before\h+the\h+arrow)?\h*:\h*(?:_{2,}|\[blank\])\h*(?:→|->)?[\h.]*$/iuD',$part,$m)) {
            $named=array_values(array_filter($lines,static fn($row)=>in_array('⎵',$row[3],true) &&
                ($m[1]==='' || preg_match('/^\h*'.preg_quote($m[1],'/').'[.)]\h/iu',$row[4]))));
            if (count($named)!==1) continue;
            [,,$start,$own,$line]=$named[0];
            $nth=array_search(strtolower($m[2]),['first','second','third','fourth','fifth','sixth'],true);
            $places=array_keys($own,'⎵',true);
            if (!isset($places[$nth])) continue;
            if (!empty($m[3])) {
                $pieces=preg_split('/→|->/u',$line,2);
                if (count($pieces)!==2 || preg_match_all(STEM_STUDIO_BLANK,$pieces[0])<=$nth) continue;
            }
            $at=$start+$places[$nth];
            if (isset($owned[$at])) return null;
            $owned[$at]=true;
            $order[]=$at;
            $loose=true;
            continue;
        }
        $asked=$words(preg_replace([STEM_STUDIO_PART_MARKER,
            '/^\h*(?:(?:first|second|third|fourth|fifth|sixth|next|last)\h+(?:blank|gap)|(?:blank|gap)\h*\d+)\h*[:.)]\h*/iu'],'',$part));
        if (count(array_keys($asked,'⎵',true))!==1) continue;
        $hits=[];
        foreach ($lines as [$t,$n,$start,$own,$line]) {
            $size=count($own);
            if (count(array_keys($own,'⎵',true))!==1 || $size<2 || $size>count($asked) ||
                array_slice($asked,-$size)!==$own) continue;
            $heading=array_slice($asked,0,count($asked)-$size);
            if (array_diff($heading,array_slice($stream,0,$start))) continue;
            $label=preg_match('/[:=]\h*(?:_{2,}|\[blank\])\h*$/iu',$line);
            $hits[]=[$start+array_search('⎵',$own,true),$label?$t.':'.$n:null,$heading];
        }
        // A part which quotes a clause may capitalise its opening article,
        // and three words are then enough: "The parasite ___".
        $article=in_array($asked[0]??'',['The','A','An'],true);
        if (!$hits && count($asked)>=($article?3:4)) {
            for ($at=0,$end=count($stream)-count($asked);$at<=$end;$at++) {
                $run=array_slice($stream,$at,count($asked));
                $folded=$article && $run[0]===strtolower($asked[0]);
                if ($folded) $run[0]=$asked[0];
                if ($run!==$asked) continue;
                $hits[]=[$at+array_search('⎵',$asked,true),null,[]];
                if ($folded || count($asked)<4) $loose=true;
            }
        }
        if (count($hits)!==1) continue;
        [$at,$line,$heading]=$hits[0];
        if (isset($owned[$at])) return null;
        $owned[$at]=true;
        $order[]=$at;
        if ($line!==null) $dropped[$line]=$heading;
    }
    if (array_diff_key($blanks,$owned)) return null;
    // The looser readings also have to ask for the blanks in printed order.
    $sorted=$order;
    sort($sorted);
    if ($loose && $order!==$sorted) return null;
    $result=[];
    foreach ($shared as $t=>$text) {
        $rows=preg_split('/\R/u',$text);
        $keep=$rows;
        foreach ($rows as $n=>$row) {
            if (isset($dropped[$t.':'.$n])) $keep[$n]=null;
            else $keep[$n]=preg_replace(STEM_STUDIO_BLANK,'(blank)',$row);
        }
        // A heading with nothing left under it is repeated by every part.
        foreach ($rows as $n=>$row) {
            if (!preg_match('/:\h*$/u',$row)) continue;
            $under=[];
            for ($next=$n+1;$next<count($rows) && trim($rows[$next])!=='';$next++) $under[]=$t.':'.$next;
            if ($under && !array_diff($under,array_keys($dropped)) &&
                !array_diff($words($row),$dropped[$under[0]])) $keep[$n]=null;
        }
        $result[$t]=trim(preg_replace('/\n{3,}/',"\n\n",implode("\n",array_filter($keep,static fn($row)=>$row!==null))));
    }
    return $result;
}

// Blank the shared copy of a sentence which a part asks for in full.
// Returns null when nothing shared is restated, or a longer blank is not.
// Short lines count only when written out by $own, the question's own parts.
function stemStudioRestatedIntro(array $shared,array $parts,?array $own=null): ?array {
    $given=$shared;
    $shared=stemStudioWithoutPartLines($shared,$own??$parts);
    $same=$shared===$given ? null : $shared;
    $stream=[];
    foreach ($shared as $text) array_push($stream,...stemStudioFieldWords($text));
    $blanks=array_keys($stream,'⎵',true);
    if (!$blanks) return $same;
    $covered=[];
    foreach ($parts as $part) {
        $words=stemStudioFieldWords(preg_replace(STEM_STUDIO_PART_MARKER,'',$part));
        if (count($words)<5 || !in_array('⎵',$words,true)) continue;
        for ($at=0,$n=count($stream)-count($words);$at<=$n;$at++) {
            if (array_slice($stream,$at,count($words))!==$words) continue;
            foreach (array_keys($words,'⎵',true) as $offset) $covered[$at+$offset]=true;
        }
    }
    if (array_diff($blanks,array_keys($covered))) return $same;
    return array_map(static fn($text)=>preg_replace(STEM_STUDIO_BLANK,'(blank)',$text),$shared);
}

// Some diagrams have a block of labelled givens and unknowns beside them.
// A reader can transcribe the whole block and then list each unknown as a
// response. Move only exact copies to their own fields. Require the complete
// one-to-one mapping, including case, subscripts, order and equals signs.
function stemStudioCopiedQuantities(array $r): ?string {
    $parts=$r['parts'];
    if (count($parts)<2 || count($parts)>12 || count($parts)!==count($r['responses']) ||
        ($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 ||
        preg_match(STEM_STUDIO_BLANK,$r['directions']) ||
        preg_match_all(STEM_STUDIO_BLANK,$r['prompt'])!==count($parts)) return null;
    $symbol='([A-Za-z](?:_[A-Za-z0-9]{1,3}|[₀-₉0-9]{1,2})?)\h*=\h*';
    $want=$seen=$found=$lines=[];
    foreach ($parts as $i=>$part) {
        if (!in_array($r['responses'][$i]['kind']??null,['value','written'],true) ||
            ($r['responses'][$i]['box']??null)!==[] ||
            !preg_match('/^\h*'.$symbol.'_{2,}\h*$/uD',$part,$m)) return null;
        $want[]=$m[1];
    }
    foreach (preg_split('/\R/u',$r['prompt']) as $line) {
        if (!preg_match(STEM_STUDIO_BLANK,$line) && !preg_match('/^\h*'.$symbol.'/u',$line)) {
            $lines[]=$line;
            continue;
        }
        $terms=[];
        foreach (preg_split('/\h{2,}(?='.$symbol.')/u',trim($line)) as $term) {
            if (!preg_match('/^'.$symbol.'(_{2,}|[+−-]?\d+(?:\.\d+)?\h*[\pLΩ°]{0,6})$/uD',$term,$m) ||
                isset($seen[$m[1]])) return null;
            $seen[$m[1]]=true;
            if ($m[2][0]==='_') $found[]=$m[1];
            else $terms[]=$term;
        }
        if ($terms) $lines[]=implode('    ',$terms);
    }
    return $found===$want && count($seen)>count($want) ? trim(implode("\n",$lines)) : null;
}

// When labelled fields already ask for each property, keep the named
// element and let the fields carry the questions. A reordered, incomplete,
// qualified or differently worded set still needs the original sentence.
function stemStudioElementFields(array $r): ?string {
    if (count($r['parts'])!==4 || count($r['responses'])!==4 ||
        ($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 ||
        !preg_match('/^(The (?:highlighted )?element is [a-z]{3,20}\.)\s+'.
            'Its atomic number is _{2,}, it is in group _{2,} and period _{2,}, '.
            'and a neutral atom has _{2,} valence electrons\.$/iD',$r['prompt'],$match)) return null;
    foreach (['Atomic number','Group','Period','Valence electrons in a neutral atom'] as $i=>$label) {
        if (($r['responses'][$i]['kind']??null)!=='value' ||
            !preg_match('/^'.$label.':\h*_{2,}$/iD',$r['parts'][$i])) return null;
    }
    return $match[1];
}

// Some readers copy a horizontal table with "? ___" in a cell, then
// transcribe that very space a second time in the corresponding field.
// Match the exact row, column, unit and symbol for every unknown. Leave
// the question marks on the table, and the input spaces on the fields.
function stemStudioCopiedTableSpaces(array $r): ?string {
    if (($r['kind']??null)!=='schematic' || ($r['owner']??null)!==0 ||
        !str_contains($r['prompt'],'|') || !str_contains($r['prompt'],'?') ||
        count($r['parts'])!==count($r['responses'])) return null;
    $lines=preg_split('/\R/u',$r['prompt']);
    $tables=stemStudioTableSpans($lines);
    if (count($tables)!==1 || count($tables[0]['rows'])!==2) return null;
    [$header,$row]=$tables[0]['rows'];
    if (count($header)!==count($row) || count($row)<3 ||
        count(array_unique($header))!==count($header) ||
        !preg_match('/^(\pL+) \((\pL+)\)$/uD',$header[0],$x) ||
        !preg_match('/^\pL+ \(\pL+\)$/uD',$row[0])) return null;
    $changed=false;
    foreach ($row as $i=>$cell) {
        if (!$i) continue;
        if (!preg_match('/^-?\d+(?:\.\d+)?$/D',$header[$i])) return null;
        if (preg_match('/^-?\d+(?:\.\d+)?$/D',$cell)) continue;
        if (!preg_match('/^\?(?:\h+_{2,})?$/D',$cell)) return null;
        $label="Table: $row[0] at $x[1] = $header[$i] $x[2]: $cell";
        $hits=array_keys($r['parts'],$label,true);
        if (count($hits)!==1 || ($r['responses'][$hits[0]]['kind']??null)!=='value') return null;
        if ($cell!=='?') {
            $row[$i]='?';
            $changed=true;
        }
    }
    if (!$changed) return null;
    $lines[$tables[0]['start']+1]=implode(' | ',$row);
    // An equation line and its continuation can also be printed under
    // the axes. Remove only when an explicit field ends in that equation.
    $last=count($lines)-1;
    if ($last>=$tables[0]['start']+3 && preg_match('/^_{2,}$/D',$lines[$last]) &&
        preg_match('/^\pL+\h*=\h*\pL+\h*[×*]\h*\pL+\h*=\h*_{2,}$/uD',$lines[$last-1])) {
        $matches=[];
        foreach ($r['parts'] as $i=>$part) if (str_ends_with($part,'. '.$lines[$last-1]) &&
            ($r['responses'][$i]['kind']??null)==='value') $matches[]=$i;
        if (count($matches)===1) array_splice($lines,-2);
    }
    return implode("\n",$lines);
}

// One sentence with k blanks, repeated once for each blank. Mark which gap
// each copy asks for. The answers may be interchangeable, so hold the card.
function stemStudioRepeatedSentenceRow(array $row): array {
    $groups=[];
    foreach ($row['parts'] as $i=>$part) {
        $plain=preg_replace('/(?:\b|\()(?:first|second|third|fourth|1st|2nd|3rd|4th)\h+blank\)?\h*:?\h*/iu','',$part);
        $groups[implode(' ',stemStudioFieldWords($plain))][]=$i;
    }
    foreach ($groups as $members) {
        $count=count($members);
        if ($count<2) continue;
        foreach ($members as $i) if (preg_match_all(STEM_STUDIO_BLANK,$row['parts'][$i])!==$count) continue 2;
        foreach ($members as $j=>$i) {
            $seen=0;
            $row['parts'][$i]=preg_replace_callback(STEM_STUDIO_BLANK,static function ($m) use (&$seen,$j) {
                return $seen++===$j?$m[0]:'(other blank)';
            },$row['parts'][$i]);
        }
        $row['_hold']=_('One sentence has several blanks. Check whether their answers may be given in either order.');
    }
    return $row;
}

// "Find the volume and surface area" asks for two quantities, however many
// lines the paper leaves. An unordered pair of one quantity is not matched.
function stemStudioNamedQuantityRow(array $row): array {
    if (($row['parts']??null)!==[] || ($row['owner']??null)!==0 ||
        !in_array($row['kind']??null,['none','grid','triangle','circle','schematic'],true) ||
        !is_string($row['directions']??null) || !is_string($row['prompt']??null) ||
        !is_array($row['responses']??null) || count($row['responses'])!==1) return $row;
    $field=$row['responses'][0]??null;
    if (!is_array($field) || !in_array($field['kind']??null,['value','written'],true) || ($field['box']??null)!==[])
        return $row;
    $name='((?:total |lateral )?surface area|volume|area|perimeter|circumference|diameter|radius|slope|'.
        'y-?intercept|x-?intercept|mean|median|mode|range|mass|density|speed|velocity|acceleration|'.
        'distance|displacement|current|voltage|resistance)';
    $text=trim($row['directions']."\n".$row['prompt']);
    if (preg_match('/\b(?:choose|either|or)\b/iu',$text) || preg_match(STEM_STUDIO_BLANK,$text) || str_contains($text,'|') ||
        preg_match_all('/\b(?:find|calculate|determine|compute|give|state)\h+(?:both\h+)?(?:(?:the|its|each)\h+)?'.$name.
            '\h+and\h+(?:(?:the|its)\h+)?'.$name.'\b(?!\h*(?:,|and\b))/iu',$text,$m,PREG_SET_ORDER)!==1) return $row;
    [,$one,$two]=$m[0];
    if (mb_strtolower($one)===mb_strtolower($two)) return $row;
    $row['parts']=[mb_strtoupper(mb_substr($one,0,1)).mb_substr($one,1).': ___',
        mb_strtoupper(mb_substr($two,0,1)).mb_substr($two,1).': ___'];
    $row['responses']=[['kind'=>'value','box'=>[]],['kind'=>'value','box'=>[]]];
    $row['_quantities']=true;
    return $row;
}

// Cells and sentences that a card only shows as context. A real answer space
// is never removed: anything uncertain is left printed for the card checks.
function stemStudioContextRows(array $rows): array {
    $tasks=[];
    $usable=static fn($r)=>is_array($r) && is_string($r['directions']??null) && is_string($r['prompt']??null) &&
        is_array($r['parts']??null) && is_array($r['responses']??null) &&
        count(array_filter($r['parts'],'is_string'))===count($r['parts']);
    // Tables some other card asks the student to complete in full.
    foreach ($rows as $i=>$r) {
        if (!$usable($r) || ($r['kind']??'')!=='table' || $r['responses'] || $r['parts']) continue;
        foreach (stemStudioTableSpans(preg_split('/\R/u',$r['prompt'])) as $span)
            $tasks[stemStudioTableSignature($span['rows'])][$i]=true;
    }
    foreach ($rows as $i=>$r) {
        if (!$usable($r)) continue;
        $outside=$r['parts']?'?':'';
        foreach (['directions','prompt'] as $name) {
            $lines=preg_split('/\R/u',$r[$name]);
            foreach ($lines as $line) if (!str_contains($line,'|')) $outside.=$line;
        }
        $change=static function (string $text) use ($tasks,$i,$r,$outside): string {
            $lines=preg_split('/\R/u',$text);
            $spans=stemStudioTableSpans($lines);
            if (!$spans) return $text;
            foreach ($spans as $span) {
                $head=stemStudioGivenHeadingCells($span['rows']);
                $body=[];
                foreach (array_slice($span['rows'],1,null,true) as $y=>$row) foreach ($row as $x=>$cell)
                    if (preg_match('/^(?:_{2,}|\[blank\])$/iD',$cell)) $body[]=[$y,$x];
                stemStudioSetCells($lines,$span['start'],$head,'');
                // Another card completes this same table, and this one asks
                // its own question with fewer answers than the table has gaps.
                $others=$tasks[stemStudioTableSignature($span['rows'])]??[];
                unset($others[$i]);
                if ($others && $r['responses'] && count($r['responses'])<count($body) && str_contains($outside,'?'))
                    stemStudioSetCells($lines,$span['start'],$body,'(blank)');
            }
            return implode("\n",$lines);
        };
        foreach (['directions','prompt'] as $name) $rows[$i][$name]=$change($r[$name]);
        $rows[$i]['parts']=array_map($change,$r['parts']);
        if (count($r['parts'])<1) continue;
        $rows[$i]['prompt']=stemStudioCopiedQuantities($rows[$i])??stemStudioElementFields($rows[$i])??
            stemStudioCopiedTableSpaces($rows[$i])??$rows[$i]['prompt'];
        $intro=stemStudioRestatedIntro([$rows[$i]['directions'],$rows[$i]['prompt']],$rows[$i]['parts']);
        if ($intro) [$rows[$i]['directions'],$rows[$i]['prompt']]=$intro;
        $rows[$i]=stemStudioRepeatedSentenceRow($rows[$i]);
        $intro=stemStudioOwnedSharedBlanks([$rows[$i]['directions'],$rows[$i]['prompt']],$rows[$i]['parts']);
        if ($intro) [$rows[$i]['directions'],$rows[$i]['prompt']]=$intro;
    }
    return $rows;
}

// Printed answer spaces in one card's student text. A table copied into a
// part counts once, as do adjacent ruled lines and a repeated ratio line.
function stemStudioPrintedBlankCount(array $texts): int {
    $count=0;
    $tables=[];
    foreach ($texts as $text) {
        $lines=preg_split('/\R/u',(string)$text);
        foreach (stemStudioTableSpans($lines) as $span) {
            $key=stemStudioTableSignature($span['rows']);
            foreach (array_keys($span['rows']) as $r) {
                if (!isset($tables[$key])) foreach ($span['rows'][$r] as $c=>$cell)
                    if (($r || $c) && preg_match(STEM_STUDIO_BLANK,$cell)) $count++;
                $lines[$span['start']+$r]='';
            }
            $tables[$key]=true;
        }
        $ruled=false;
        $inline=(bool)preg_match('/(?:_{2,}|\[blank\])\h*[^\h_:]/u',implode("\n",$lines));
        foreach ($lines as $line) {
            if ($inline && preg_match('/^\h*_{2,}(?:\h*:\h*_{2,})+\h*$/uD',$line)) continue;
            if (preg_match('/^\h*(?:(?:_{2,}|\[blank\])\h*)+$/iuD',$line)) {
                if (!$ruled) $count++;
                $ruled=true;
                continue;
            }
            if (trim($line)!=='') $ruled=false;
            $count+=preg_match_all(STEM_STUDIO_BLANK,$line);
        }
    }
    return $count;
}

// What the first page reading printed for each card, even if later rejected.
function stemStudioInventoryExpectations(array $rows): array {
    $expected=[];
    $shown=stemStudioContextRows($rows);
    foreach ($rows as $i=>$raw) {
        $r=$shown[$i]??$raw;
        if (!is_array($r) || !is_string($r['prompt']??null)) continue;
        $directions=is_string($r['directions']??null)?$r['directions']:'';
        $parts=is_array($r['parts']??null)?array_values(array_filter($r['parts'],'is_string')):[];
        $responses=is_array($raw['responses']??null)?count($raw['responses']):0;
        $table=$parts?null:stemStudioSourceResponseTable(trim($directions."\n".$r['prompt']));
        // Two named quantities on one line are two fields on either route.
        $named=empty(stemStudioNamedQuantityRow($raw)['_quantities'])?0:2;
        $count=max($responses,$named,stemStudioPrintedBlankCount([trim($directions."\n".$r['prompt']),...$parts]),
            $table?count($table['blanks']):0);
        $expected[]=['label'=>trim(is_string($r['label']??null)?$r['label']:''),'fields'=>$count,
            'text'=>implode("\n",$parts?:[$r['prompt']])];
    }
    return $expected;
}

// Inputs a student actually gets. An essay holding a whole table is one.
function stemStudioGradedInputs(array $q): int {
    if (($q['type']??'')==='table') {
        $count=0;
        foreach (array_slice($q['table']['rows']??[],1) as $row)
            if (is_array($row)) $count+=count(array_filter($row,'is_array'));
        return $count;
    }
    if (is_array($q['parts']??null)) return count($q['parts']);
    return 1;
}

// The reader can return both an inline quantity and an identical part
// for that quantity. Resolve a complete, ordered set before the blind
// checks. A partial match must keep the unassigned-blank warning.
function stemStudioLinkRepeatedMeasures(array &$q): void {
    if (($q['type']??null)!=='multipart' || ($q['worksheetImport']??null)!==true || !empty($q['approved']) ||
        ($q['sourceWarning']??null)!==_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.') ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) ||
        ($n=count($q['parts']))<2 || $n>8 || !is_string($q['prompt']??null) ||
        preg_match_all(STEM_STUDIO_BLANK,$q['prompt'])!==$n ||
        array_intersect(array_keys($q),['qid','variants','answerSeal','sourceCheck','sharedResponses','responseLayout',
            'sourcePointsReview','pin','tableCells','rubric','bestOf'])) return;
    $parts=[];
    $offset=0;
    foreach ($q['parts'] as $part) {
        if (($part['type']??null)!=='essay' || empty($part['referenceKey']) ||
            !is_string($part['prompt']??null) || preg_match_all(STEM_STUDIO_BLANK,$part['prompt'])!==1 ||
            !preg_match('/^\pL[^|\r\n_]+ ___\h+[a-zA-Zµ°]{1,6}[²³]?\.?$/uD',$part['prompt'])) return;
        $phrase=rtrim($part['prompt'],'.');
        $at=strpos($q['prompt'],$phrase,$offset);
        if ($at===false || substr_count($q['prompt'],$phrase)!==1 ||
            preg_match('/^[\pL\pN²³\/·]/u',substr($q['prompt'],$at+strlen($phrase)))) return;
        $offset=$at+strlen($phrase);
        $parts[]=$part['prompt'];
    }
    if (!stemStudioOwnedSharedBlanks([$q['prompt']],$parts)) return;
    $index=0;
    $candidate=$q;
    $candidate['prompt']=preg_replace_callback(STEM_STUDIO_BLANK,static function () use (&$index) {
        return sprintf(_('(part %d)'),++$index);
    },$q['prompt']);
    $candidate['sourceWarning']=_('Check the section directions against the original page.');
    if (stemStudioOwnBlankCount($candidate)!==$n || !stemStudioCheckableFields($candidate)) return;
    stemStudioUpdateVerification($candidate);
    $q=$candidate;
}

// A single unordered list can be copied into the stem and also split
// into one written response per slot. Require an exact, one-to-one
// repetition, including every ordinal. A fresh page review still has
// to check the task and the full set of answers together.
function stemStudioWrittenList(array &$q): void {
    if (($q['worksheetImport']??false)!==true || ($q['type']??null)!=='multipart' ||
        !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
        array_intersect(array_keys($q),['responseLayout','qid','diagram','variants','figure','answerCheck','answerSeal','rubric']) ||
        ($q['sourceWarning']??null)!==_('The shared prompt contains a blank with no answer field. Move it into a part or add a part before assigning.') ||
        !is_array($q['parts']??null) || !array_is_list($q['parts']) || !is_string($q['prompt']??null)) return;
    $n=count($q['parts']);
    $numbers=[2=>'two',3=>'three',4=>'four'];
    $ordinals=['first','second','third','fourth'];
    $plain=static fn($s)=>trim(preg_replace('/\s+/u',' ',preg_replace(STEM_STUDIO_BLANK,'___',$s)));
    $text=$plain($q['prompt']);
    if (!isset($numbers[$n]) ||
        !preg_match('/^(The '.$numbers[$n].' (factors|components|types|parts)(?: [\pL -]{1,155})? are) '.
            '(?:___, ){'.($n-2).'}___,? and ___\.?$/iuD',$text,$m) ||
        preg_match('/\b(?:ordered|order|respectively|sequence|first|last|increasing|decreasing)\b/iu',$text)) return;
    $next=$q;
    $answers=[];
    foreach ($q['parts'] as $j=>$part) {
        if (($part['type']??null)!=='essay' || array_diff(array_keys($part),['type','points','prompt','referenceKey']) ||
            !is_string($part['prompt']??null) || !stemStudioFieldAnswer($part['referenceKey']??null) ||
            preg_replace('/^\d{1,3}[.)] /','',$plain($part['prompt']))!==$m[1].' ('.$ordinals[$j].' blank) ___') return;
        $answer=mb_strtolower(trim(preg_replace('/\s+/u',' ',$part['referenceKey'])));
        if (isset($answers[$answer])) return;
        $answers[$answer]=true;
        $next['parts'][$j]['prompt']=sprintf(_('Blank %d'),$j+1);
        $next['parts'][$j]['referenceKey'].="\n"._('Accept the listed answers in any order. Credit each distinct answer only once.');
    }
    $next['prompt']=preg_replace(STEM_STUDIO_BLANK,'(blank)',$q['prompt'])."\n"._('Give each answer once, in any order.');
    $next['sourceWarning']=_('Check the answers together. Accept any order.');
    if (stemStudioImportCompileError($next)===null) $q=$next;
}

function stemStudioOwnBlankCount(array $q): int {
    if (($q['type']??'')==='table') return 0;
    $parts=array_values(array_filter(array_column($q['parts']??[],'prompt'),'is_string'));
    $prompt=is_string($q['prompt']??null)?$q['prompt']:'';
    if ($parts) {
        // A shared sentence or table repeated in a part is one blank.
        $restated=stemStudioRestatedIntro([$prompt],$parts);
        if ($restated) $prompt=$restated[0];
        $copies=[];
        foreach ($parts as $part) foreach (stemStudioTableSpans(preg_split('/\R/u',$part)) as $span)
            $copies[stemStudioTableSignature($span['rows'])]=true;
        $lines=preg_split('/\R/u',$prompt);
        foreach (stemStudioTableSpans($lines) as $span) if (isset($copies[stemStudioTableSignature($span['rows'])]))
            foreach (array_keys($span['rows']) as $r) $lines[$span['start']+$r]='';
        $prompt=implode("\n",$lines);
    }
    return stemStudioPrintedBlankCount([$prompt,...$parts]);
}

// Keep the event in P(X = a) distinct from P(X > a). The word tokens
// deliberately drop punctuation for matching prose to a printed page.
function stemStudioPartSentence(string $text,array $words): string {
    $key=implode(' ',$words);
    if (preg_match_all('/\bP\h*\(\h*\pL\pM*\h*(<=|>=|!=|[=<>≤≥≠])\h*([−-]?)\h*\d+(?:\.\d+)?\h*\)/iu',
        $text,$events,PREG_SET_ORDER)) {
        foreach ($events as $event)
            $key.=' '.strtr($event[1].$event[2],['≤'=>'<=','≥'=>'>=','≠'=>'!=','−'=>'-']);
    }
    return $key;
}

// Two parts asking with the same blank sentence cannot be told apart.
function stemStudioRepeatsPartSentence(array $q): bool {
    $seen=[];
    foreach (($q['type']??'')==='multipart' ? $q['parts'] : [] as $i=>$part) {
        $prompt=(string)($part['prompt']??'');
        $words=stemStudioFieldWords($prompt);
        $sentences=count($words)>=3 ? [stemStudioPartSentence($prompt,$words)=>true] : [];
        foreach (preg_split('/\R|(?<=[.?!])\h+/u',$prompt) as $sentence) {
            $words=stemStudioFieldWords($sentence);
            if (in_array('⎵',$words,true) && count($words)>=6) $sentences[stemStudioPartSentence($sentence,$words)]=true;
        }
        foreach (array_keys($sentences) as $sentence) {
            if (isset($seen[$sentence]) && $seen[$sentence]!==$i) return true;
            $seen[$sentence]=$i;
        }
    }
    return false;
}

// Which finished question shows this card. null when that is not certain.
function stemStudioExpectationOwner(array $card,array $questions): ?int {
    $words=array_unique(array_diff(stemStudioFieldWords($card['text']),['⎵']));
    if (!$words) return null;
    $scores=[];
    foreach ($questions as $i=>$q) {
        $text=($q['prompt']??'')."\n".implode("\n",array_column($q['parts']??[],'prompt'));
        // Moving the printed alternatives into a selector must not
        // make that task look like a second blank on an earlier card.
        // Include every visible option, never a correctness marker.
        if (($q['type']??null)==='choices' && $card['label']!=='' &&
            str_ends_with((string)($q['title']??''),' · '.$card['label'])) {
            foreach (['correct',...stemStudioDistractors($q)] as $option)
                if (is_string($q[$option]??null)) $text.="\n".$q[$option];
        }
        foreach ($q['table']['rows']??[] as $row) $text.="\n".implode(' ',array_filter($row,'is_string'));
        $score=count(array_intersect($words,stemStudioFieldWords($text)))/count($words);
        if ($score<.6) continue;
        if ($card['label']!=='' && str_ends_with((string)($q['title']??''),' · '.$card['label'])) $score+=.5;
        $scores[$i]=$score;
    }
    if (!$scores) return null;
    $best=array_keys($scores,max($scores));
    return count($best)===1?$best[0]:null;
}

function stemStudioLostFieldNotice(): string {
    return _('The page shows more answer spaces than this question has fields. Compare it with the original page before approving.');
}

// Runs on the finished draft of either route. $printed maps a page number to
// what its first page reading returned.
function stemStudioHoldLostFields(array &$draft,array $printed): void {
    if (!is_array($draft['questions']??null)) return;
    $hold=$pages=[];
    foreach ($draft['questions'] as $i=>$q) {
        if (empty($q['worksheetImport']) || !empty($q['approved'])) continue;
        $pages[$q['sourcePage']??0][$i]=$q;
        if (stemStudioOwnBlankCount($q)>stemStudioGradedInputs($q)) $hold[$i]=stemStudioLostFieldNotice();
        elseif (stemStudioRepeatsPartSentence($q))
            $hold[$i]=_('Two parts ask with the same sentence. Check which answer belongs to each before approving.');
    }
    foreach ($printed as $page=>$read) {
        $questions=$pages[$page]??[];
        $need=$unmatched=[];
        foreach ($read['expected']??[] as $card) {
            $owner=stemStudioExpectationOwner($card,$questions);
            if ($owner===null) $unmatched[]=$card;
            else $need[$owner]=($need[$owner]??0)+$card['fields'];
        }
        foreach ($need as $i=>$count)
            if (stemStudioGradedInputs($questions[$i])<$count) $hold[$i]??=stemStudioLostFieldNotice();
        // A card that cannot be placed is checked against the whole page.
        if ($unmatched && array_sum(array_map('stemStudioGradedInputs',$questions))<
            array_sum(array_column($read['expected'],'fields')))
            foreach (array_keys($questions) as $i) $hold[$i]??=stemStudioLostFieldNotice();
    }
    foreach ($hold as $i=>$notice) stemStudioHoldResponseLayout($draft['questions'][$i],$notice);
}

// A part holding its own response table becomes its own question, which the
// table step can grade by cell. Shared text keeps its context without gaps.
function stemStudioSplitTableParts(array &$trace): void {
    foreach ($trace['pages'] as &$page) {
        $questions=$page['questions']??[];
        $items=$page['items']??[];
        if (!$questions || ($items && count($items)!==count($questions))) continue;
        foreach ($items as $i=>$s) if (($s['question_index']??null)!==$i) continue 2;
        // Blank sentences which some part on this page asks for itself.
        $asked=[];
        foreach ($questions as $q) foreach ($q['kind']['Multipart']['parts']??[] as $part)
            if (is_string($part['stem']??null)) $asked[]=$part['stem'];
        $carried=[];
        $expanded=$sources=[];
        foreach ($questions as $i=>$q) {
            $parts=$q['kind']['Multipart']['parts']??null;
            $stem=$q['stem']??null;
            if (!is_array($parts) || !is_string($stem)) {
                $expanded[]=$q;
                if ($items) $sources[]=array_replace($items[$i],['question_index'=>count($expanded)-1]);
                continue;
            }
            $tables=[];
            foreach ($parts as $n=>$part) if (is_string($part['stem']??null) && empty($part['kind']['Multipart']) &&
                stemStudioSourceResponseTable($part['stem'])) $tables[$n]=true;
            // A shared blank sentence that a part asks for is context here.
            $own=array_column($parts,'stem');
            $lines=preg_split('/\R/u',$stem);
            foreach ($lines as $n=>$line) {
                if (!preg_match(STEM_STUDIO_BLANK,$line) || str_contains($line,'|')) continue;
                $key=implode(' ',stemStudioFieldWords($line));
                $restated=stemStudioRestatedIntro([$line],array_values(array_filter($asked,'is_string')),
                    array_values(array_filter($own,'is_string')));
                // Without such a part, the first copy stays the real field. A
                // short line such as "x = ___" may be two separate answers.
                if (!$restated && (count(stemStudioFieldWords($line))<6 || !isset($carried[$key]))) {
                    $carried[$key]=true;
                    continue;
                }
                $lines[$n]=preg_replace(STEM_STUDIO_BLANK,'(blank)',$line);
            }
            $stem=implode("\n",$lines);
            $q['stem']=$stem;
            // Printed credit belongs to the whole group, so keep it together.
            if (!$tables || isset($q['points'])) {
                $expanded[]=$q;
                if ($items) $sources[]=array_replace($items[$i],['question_index'=>count($expanded)-1]);
                continue;
            }
            // A gap in a shared table is context only when a part prints the
            // same table to complete. Otherwise leave the question whole.
            $copies=[];
            foreach (array_keys($tables) as $n) foreach (stemStudioTableSpans(preg_split('/\R/u',$parts[$n]['stem'])) as $span)
                $copies[stemStudioTableSignature($span['rows'])]=true;
            $lines=preg_split('/\R/u',$stem);
            foreach (stemStudioTableSpans($lines) as $span) {
                $gaps=[];
                $outer=!array_filter($span['rows'],static fn($row)=>$row[0]!=='' || end($row)!=='');
                foreach ($span['rows'] as $r=>$row) foreach ($row as $c=>$cell)
                    if ($r && stemStudioBlankCell($cell) && !($outer && (!$c || $c===count($row)-1))) $gaps[]=[$r,$c];
                if (!$gaps) continue;
                if (!isset($copies[stemStudioTableSignature($span['rows'])])) {
                    $expanded[]=$q;
                    if ($items) $sources[]=array_replace($items[$i],['question_index'=>count($expanded)-1]);
                    continue 2;
                }
                foreach ($gaps as [$r,$c]) {
                    $pieces=explode('|',$lines[$span['start']+$r]);
                    $pieces[$c]=' (blank) ';
                    $lines[$span['start']+$r]=implode('|',$pieces);
                }
            }
            $shared=implode("\n",$lines);
            $groups=[];
            $plain=[];
            foreach ($parts as $n=>$part) {
                if (!isset($tables[$n])) { $plain[]=$part; continue; }
                if ($plain) $groups[]=['parts'=>$plain];
                $plain=[];
                $groups[]=['table'=>$part];
            }
            if ($plain) $groups[]=['parts'=>$plain];
            foreach ($groups as $g=>$group) {
                $child=$q;
                if (isset($group['table'])) {
                    $child['stem']=trim($shared."\n".$group['table']['stem']);
                    $child['kind']=$group['table']['kind'];
                } else {
                    $child['stem']=$shared;
                    $child['kind']['Multipart']['parts']=$group['parts'];
                }
                // Question ids also locate the original crop, so keep them.
                $expanded[]=$child;
                if ($items) $sources[]=array_replace($items[$i],['question_index'=>count($expanded)-1,
                    'label'=>($items[$i]['label']??$i+1).' ('.($g+1).')']);
            }
        }
        if (count($expanded)<=100) {
            $page['questions']=$expanded;
            if ($items) $page['items']=$sources;
        }
    }
    unset($page);
}

// A sheet title above the balancing direction stops the equation reading.
// Returns the text from that direction on, only when this makes it readable.
function stemStudioWithoutSheetTitle(string $prompt): string {
    require_once __DIR__.'/stemstudiobalancefields.php';
    if (stemStudioBalanceLayout($prompt)!==null) return $prompt;
    $lines=preg_split('/\R/u',trim($prompt));
    for ($i=0;$i<2 && count($lines)>1;$i++) {
        $line=trim(array_shift($lines));
        // A heading only: no number, blank, sentence or request of its own.
        if (preg_match('/[0-9_.?!:;=|→]|\[blank\]/u',$line) || count(preg_split('/\s+/u',$line))>8 ||
            preg_match('/^(?:find|calculate|name|write|list|state|give|balance|identify|classify|predict|show|explain|determine)\b/iu',$line))
            break;
        $rest=implode("\n",$lines);
        if (stemStudioBalanceLayout($rest)!==null) return $rest;
    }
    return $prompt;
}

// After the page audit, give a titled balancing card one numbered answer box
// for each printed blank: "[1] N2 + [2] H2 -> [3] NH3". Its keys are then
// solved and compared like any other numbers. An equation with a printed
// coefficient or a ratio line keeps the ordinary equation handling.
function stemStudioNumberedBalanceCard(array &$q): void {
    $prompt=stemStudioWithoutSheetTitle($q['prompt']);
    if ($prompt===$q['prompt']) return;
    $q['prompt']=$prompt;
    $layout=stemStudioBalanceLayout($prompt);
    if (!$layout || $layout['given'] || preg_match('/_{3,}\h*:/u',$prompt) ||
        !preg_match('/^balance (?:(?:the|these|each of the|each) )?(?:following )?(?:chemical )?equations?(?: below)?[.:]$/iuD',
            $layout['intro'])) return;
    $sides=[[],[]];
    $blanks=[];
    foreach ($layout['formulas'] as $i=>$formula) {
        $sides[$i<$layout['matrix'][1]?0:1][]='['.($i+1).'] '.$formula;
        $blanks[]='Blank '.($i+1).' [blank]';
    }
    require_once __DIR__.'/worksheetresponseplan.php';
    $field=$q['responseLayout']['fields'][0];
    $field['kind']='value';
    $q['type']='multipart';
    $q['prompt']=$layout['intro']."\n".implode(' + ',$sides[0]).' → '.implode(' + ',$sides[1]);
    $q['parts']=stemStudioPlanWrittenParts($blanks,$q['points']);
    $q['responseLayout']['fields']=array_fill(0,count($blanks),$field);
}
