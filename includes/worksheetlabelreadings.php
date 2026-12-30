<?php
// A label lookup must name one heading and one row. Strip the response
// line only outside the given grid. The shared reader still enforces the
// visible rectangle, unique heading, exact ID and any unit on the ID axis.
function stemStudioTableTaskReading(string $prompt,string $context,bool $asLabel,bool $citation=false): ?array {
    $lines=$table=[];
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (str_contains($line,'|')) $table[]=$line;
        else $lines[]=$line;
    }
    $text=trim(preg_replace('/\s+/u',' ',implode(' ',$lines)));
    if ($asLabel) $text=preg_replace('/^((?:(?:[a-z]|\d{1,3})[.)] )?)copy (the [\pL\pM -]{2,70}?)'.
        ' listed (at|for) ([\pL\pM\pN -]{1,90}?):?( _{2,})?$/iuD','$1state $2 $3 $4$5',$text);
    if (!preg_match('~^(?:(?:[a-z]|\d{1,3})[.)] )?'.
        '(?:(?:use|using|read|look at|according to|based on|from) (?:the )?(?:chart|table)[,:]? (?:to )?)?'.
        '((?:find|read|give|state|identify|report|determine|what is) [\pL\pM \x27’-]{2,74} (?:at|for|of) '.
        '(?:[\pL\pM\pN \x27’+−-]|\.(?=\d)){1,90}?)(?: (?:using|from) (?:the )?(?:chart|table))?[.?!]?(?: _{2,})?$~iuD',$text,$m)) return null;
    // Resolving a chart citation must not conceal another visual, even
    // when the other reference occurs in a data cell.
    if ($citation && (!preg_match('/\b(?:chart|table)\b/iu',$text) ||
        stemStudioDirectedVisual(preg_replace('/\s*\|\s*/u','. ',implode('. ',[...$table,$m[1]])),'',$context))) return null;
    return stemStudioTableReading($context,$m[1],[],$asLabel);
}

// Only set aside a shared instruction if every response can be addressed
// by the same visible table. An answer or a later part cannot supply data.
function stemStudioSharedTableDirection(array $item): bool {
    $prompt=$item['prompt']??null;
    $parts=$item['parts']??null;
    $fields=$item['responseLayout']['fields']??null;
    if (!is_string($prompt) || !str_contains($prompt,'|') || ($item['type']??null)!=='multipart' ||
        !is_array($parts) || count($parts)<2 || count($parts)>12 ||
        !is_array($fields) || count($parts)!==count($fields)) return false;
    $lines=$grid=[];
    foreach (preg_split('/\R/u',$prompt) as $line) {
        if (str_contains($line,'|')) $grid[]=$line;
        else $lines[]=$line;
    }
    if (!preg_match('/^use the (?:table|chart) to answer (both|all|the following) (?:parts|questions)\.?$/iD',
        trim(preg_replace('/\s+/u',' ',implode(' ',$lines))),$match) ||
        (strtolower($match[1])==='both' && count($parts)!==2) ||
        stemStudioDirectedVisual(preg_replace('/\s*\|\s*/u','. ',implode('. ',$grid)),'',$prompt)) return false;
    foreach ($parts as $i=>$part) {
        $kind=$fields[$i]['kind']??null;
        $line=$part['prompt']??null;
        if (!is_string($line) || str_contains($line,'|') || !in_array($kind,['value','label'],true) ||
            !stemStudioTableTaskReading($line,$prompt,$kind==='label')) return false;
    }
    return true;
}

// A trailing label blank can sit outside a filled data table. Recheck
// the rest of the prompt for an incomplete grid or completion directions.
function stemStudioTableLabelSlots(array $q): bool {
    $parts=$q['parts']??[$q];
    $context=isset($q['parts'])?$q['prompt']:'';
    $removed=false;
    foreach ($parts as $i=>$part) {
        $prompt=$part['prompt']??'';
        if (!is_string($prompt)) return false;
        if (($q['responseLayout']['fields'][$i]['kind']??null)==='label' &&
            preg_match('/\s+_{2,}$/uD',$prompt) && stemStudioTableTaskReading($prompt,$context."\n".$prompt,true)) {
            $prompt=preg_replace('/\s+_{2,}$/uD','',$prompt);
            $removed=true;
        }
        $context.="\n".$prompt;
    }
    return $removed && !stemStudioMissingTable($context);
}

// Only audited label fields next to a transcribed data grid participate.
// Null requires review. A question without a data table keeps
// its existing grading path. Earlier parts supply data, never instructions.
// "Scientific Name: ___", found by working through a key printed beside a
// chart, has no cell to be read from. This holds only for a teacher-graded
// reference whose slot names no heading of the grid, whose words are in no
// cell, and which does not send the student to the table.
function stemStudioNotGridLookup(array $part,array $texts): bool {
    $prompt=$part['prompt']??'';
    $answer=mb_strtolower(trim((string)($part['referenceKey']??'')));
    if ($answer==='' || preg_match('/\b(?:tables?|charts?|grids?|rows?|columns?|data)\b/iu',$prompt) ||
        !preg_match('/^\s*(?:[^\r\n.?!:;_\[\]|]{1,40}\R\s*)?(?:\(?(?:[a-z]|\d{1,3})[.)]\h*)?([\pL][\pL ]{1,39}?)\h*:\h*'.
            '(?:_{2,}|\[blank\])\s*$/iuD',$prompt,$slot)) return false;
    $cells=$headings=[];
    foreach ($texts as $text) {
        $first=true;
        foreach (preg_split('/\R/u',(string)$text) as $line) {
            if (!str_contains($line,'|')) { $first=true; continue; }
            $row=array_map(static fn($c)=>mb_strtolower(trim($c)),explode('|',$line));
            array_push($cells,...$row);
            array_push($headings,...($first?$row:[$row[0]]));
            $first=false;
        }
    }
    $holds=static fn(string $whole,string $piece)=>$piece!=='' &&
        preg_match('/(?<![\pL\pN])'.preg_quote($piece,'/').'(?![\pL\pN])/iu',$whole);
    foreach (preg_split('/\h+/u',mb_strtolower($slot[1])) as $word)
        foreach ($headings as $heading) if ($holds($heading,$word)) return false;
    foreach ($cells as $cell) if ($holds($cell,$answer) || (preg_match('/\pL{2}/u',$cell) && $holds($answer,$cell))) return false;
    return true;
}

// A closest-relative question is not a direct row lookup. Require one
// and only one other species of the same genus, an exact common name,
// and separate visual confirmation of the chart and accepted spellings.
function stemStudioClosestGenus(array $q): bool {
    if (($q['type']??null)!=='string' || ($q['answerCheck']??null)!=='response-guide' ||
        !function_exists('stemStudioGuideReceipt') || !stemStudioGuideReceipt($q) ||
        ($q['diagram']['source']??null)!=='geometry-diagram' ||
        !preg_match('/^Use the attached chart to answer this question\.\RWhich (?:animal|plant|species) is the '.
            '([a-z -]{2,56}) closest to\? ___\RScientific Name \| Common Name\R(.+)$/isD',$q['prompt'],$m)) return false;
    $byName=$species=[];
    foreach (preg_split('/\R/u',$m[2]) as $line) {
        if (!preg_match('/^([A-Z][a-z]+) ([a-z]+) \| ([a-zA-Z -]{2,56})$/D',$line,$row)) return false;
        $name=strtolower(trim($row[3]));
        $taxon=$row[1].' '.$row[2];
        if (!$name || isset($byName[$name]) || isset($species[$taxon])) return false;
        $byName[$name]=$row[1];
        $species[$taxon]=true;
    }
    $target=strtolower(trim($m[1]));
    if (count($byName)<3 || !isset($byName[$target])) return false;
    $matches=array_diff(array_keys($byName,$byName[$target],true),[$target]);
    return count($matches)===1 && reset($matches)===strtolower(trim($q['blankanswer']));
}

// A comparative temperature question asks for the column at an
// extremum, not the contents of a named cell. Recompute the winning
// name from every printed value. A derived appearance stays written
// and needs a separate review of the image, guide and alternatives.
function stemStudioTemperatureExtreme(array $q): bool {
    if (($q['type']??null)!=='multipart' || count($q['parts'])!==2 ||
        ($q['answerCheck']??null)!=='response-guide' || !function_exists('stemStudioGuideReceipt') ||
        !stemStudioGuideReceipt($q) || !stemStudioResponseCropId($q) ||
        $q['parts'][0]['type']!=='string' || $q['parts'][1]['type']!=='essay' ||
        !preg_match('/^Which star in the table is the (coolest|hottest)\?\h*_{2,}$/iD',$q['parts'][0]['prompt'],$m) ||
        !preg_match('/^What colou?r does the '.$m[1].' star appear\?$/iD',$q['parts'][1]['prompt']) ||
        !preg_match('/\bWhich star in the table is the '.$m[1].',? and what colou?r does it appear\?\R'.
            'Star \| ([^\r\n]+)\RSurface temp(?:\.|erature) \(K\) \| ([^\r\n]+)$/iD',$q['prompt'],$table) ||
        substr_count($q['prompt'],"\n")>6 || preg_match_all('/^.*\h\|\h.*$/mu',$q['prompt'])!==2) return false;
    $names=explode(' | ',$table[1]);
    $values=explode(' | ',$table[2]);
    if (count($values)!==count($names) || count($names)<2 || count($names)>12 ||
        count(array_unique(array_map('mb_strtolower',$names)))!==count($names)) return false;
    foreach ($values as $i=>$value) {
        if (!preg_match('/^\p{L}[\pL\pN\x27 -]{0,39}$/uD',$names[$i]) ||
            !preg_match('/^[1-9](?:\d{0,5}|\d{0,2},\d{3})$/D',$value)) return false;
        $values[$i]=(int)str_replace(',','',$value);
    }
    $indices=array_keys($values,strtolower($m[1])==='coolest'?min($values):max($values),true);
    return count($indices)===1 && $q['parts'][0]['blankanswer']===$names[$indices[0]];
}

// A written choice of explanation printed above a blank calculation
// table answers the "why" question, not a request to copy a cell. Keep
// the table veto for lookups and automatic answers. Require the actual
// explanation among the options and a fresh, independent guide receipt.
function stemStudioWrittenExplanationChoice(array $q): bool {
    if (($q['type']??null)!=='multipart' || ($q['answerCheck']??null)!=='response-guide' ||
        !function_exists('stemStudioGuideReceipt') || !stemStudioGuideReceipt($q) ||
        !function_exists('stemStudioSharedMeasurementTable') || !stemStudioWrittenGuide($q) ||
        isset($q['diagram']['source']) || !stemStudioResponseCropId($q) ||
        ($q['responseLayout']['fields'][0]['kind']??null)!=='label' ||
        !preg_match('/^(Why [^\r\n?_|]{4,180}\?) Choose \(a\), \(b\), \(c\), or \(d\)\.$/uD',$q['parts'][0]['prompt'],$m) ||
        preg_match('/\b(?:table|row|column|grid|cell|chart)s?\b/iu',$m[1])) return false;
    $lines=preg_split('/\R/u',$q['prompt']);
    $index=array_keys($lines,$m[1],true);
    if (count($index)!==1) return false;
    $choices=[];
    foreach (['a','b','c','d'] as $i=>$key) {
        $line=$lines[$index[0]+1+$i]??'';
        if (!str_starts_with($line,"($key) ") || !trim($text=substr($line,4)) || str_contains($text,'|')) return false;
        $choices[]=$text;
    }
    if (count(array_unique($choices))!==4 || !in_array($q['parts'][0]['referenceKey'],$choices,true)) return false;
    // Recheck that every value belongs to a separately named, printed
    // answer box. A table with even one supplied result is not eligible.
    $prompt=implode("\n",array_slice($lines,$index[0]));
    $layout=$q['responseLayout'];
    if (!str_contains($prompt,'(blank)') || str_contains($prompt,'__')) return false;
    $row=stemStudioSharedMeasurementTable(['prompt'=>str_replace('(blank)','___',$prompt),
        'directions'=>implode("\n",array_slice($lines,0,$index[0])),'parts'=>array_column($q['parts'],'prompt'),
        'responses'=>$layout['fields'],'box'=>$layout['figureBox']??null,'owner'=>$layout['owner'],
        'kind'=>'schematic','settings'=>'']);
    return $row['prompt']===$prompt;
}

function stemStudioLabelReadings(array $q): array {
    if (empty($q['worksheetImport']) || isset($q['qid']) || !is_string($q['prompt']??null) ||
        (isset($q['parts']) && !is_array($q['parts'])) ||
        !in_array($q['type']??null,['string','essay','multipart'],true) ||
        !is_array($q['responseLayout']['fields']??null) ||
        !in_array('label',array_column($q['responseLayout']['fields'],'kind'),true)) return [];
    $parts=$q['parts']??[$q];
    $context=isset($q['parts'])?$q['prompt']:'';
    $sources=0;
    foreach ([$context,...array_column($parts,'prompt')] as $text)
        if (is_string($text) && preg_match_all('/^[^\r\n]*\h\|\h[^\r\n]*$/mu',$text)>=2) ++$sources;
    if (!$sources) return [];
    // These answers are not copied labels. Require a fresh signed
    // guide and recompute the complete comparison again on reload.
    if ($sources===1 && ($q['answerCheck']??null)==='response-guide' && stemStudioGuideReceipt($q)) {
        require_once __DIR__.'/worksheetgridguide.php';
        if (StemStudioGridGuide::derived($q)) return [];
    }
    if (stemStudioClosestGenus($q) || stemStudioTemperatureExtreme($q) ||
        ($sources===1 && stemStudioWrittenExplanationChoice($q))) return [];
    $shared=stemStudioSharedTableDirection($q)?[]:
        array_diff(array_map('strtolower',stemStudioReadingSentences($context)),['read each part carefully']);
    $checks=[];
    foreach ($parts as $i=>$part) {
        $prompt=$part['prompt']??'';
        if (!is_string($prompt)) return [null];
        $context.="\n\n".$prompt;
        if (($q['responseLayout']['fields'][$i]['kind']??null)!=='label') continue;
        // A name worked out beside a grid is not a lookup in it.
        if (($part['type']??null)==='essay' && stemStudioNotGridLookup($part,[$q['prompt'],...array_column($parts,'prompt')]))
            continue;
        $checks[$i]=null;
        if ($sources!==1 || $shared || !stemStudioAuditedField($q,$i,'label') || ($part['type']??null)!=='string' ||
            ($part['blankalt1']??'')!=='' || ($part['blankalt2']??'')!=='' ||
            !is_string($part['blankanswer']??null) || !($reading=stemStudioTableTaskReading($prompt,$context,true))) continue;
        $value=$reading['values'][0];
        $sensitive=!empty($part['casesensitive']);
        if ($part['blankanswer']!==$value && ($sensitive || strcasecmp($part['blankanswer'],$value)!==0)) continue;
        $checks[$i]=['sensitive'=>$sensitive]+$reading;
    }
    return $checks;
}

// A correct noun cited from the wrong row is not independent evidence.
// Preserve the original report (including its wording) for the comparison.
function stemStudioLabelReport(array $reading,string $solution): ?string {
    $row=preg_quote($reading['labels'][0],'~');
    $head=preg_quote($reading['column'],'~');
    $value=preg_quote($reading['values'][0],'~');
    if (!$reading['sensitive']) $value='(?i:'.$value.')';
    $claim=trim(preg_replace('/\s+/u',' ',stemStudioReportedField($solution)));
    return preg_match('~^(?:'.$row.'\s*[:=]\s*|(?i:(?:the )?'.$head.' (?:for|of|at) )'.$row.' is |'.
        '(?i:in the )'.$row.' (?i:row, (?:the )?'.$head.' is ))?('.$value.')[.]?$~uD',$claim,$match)?$match[1]:null;
}
