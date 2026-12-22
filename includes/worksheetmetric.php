<?php
// A grouped "measurement | metric conversions" heading spans the three
// answer columns. Do not relax the rectangular parser for other tables.
function stemStudioMetricValue(string $text,bool $deka): ?array {
    if (!preg_match('/^((?:[0-9]{1,3}(?:,[0-9]{3})+|[0-9]+)(?:\.[0-9]+)?)\h+((da|[khdcmuµD]?)([mlLg]))$/uD',$text,$m)) return null;
    if ($m[3]==='D' && !$deka) return null;
    $power=['k'=>3,'h'=>2,'da'=>1,'D'=>1,''=>0,'d'=>-1,'c'=>-2,'m'=>-3,'u'=>-6,'µ'=>-6][$m[3]];
    // Compare decimal digits and scale, without rounding a supplied key.
    $number=str_replace(',','',$m[1]);
    $fraction=explode('.',$number,2)[1]??'';
    $digits=ltrim(str_replace('.','',$number),'0');
    $mantissa=rtrim($digits,'0');
    if (strlen($mantissa)>14 || strlen($fraction)>12 || strlen($number)>24) return null;
    $scale=$digits===''?0:$power-strlen($fraction)+strlen($digits)-strlen($mantissa);
    return ['base'=>[$m[4],$mantissa,$scale],'unit'=>$m[2],'answer'=>$number.' '.$m[2]];
}

// A final duplicated letter is safe to keep only when both lists repeat it
// in place and the exact quantities and destination units distinguish the rows.
function stemStudioVolumeConversions(array $parts,array $keys): ?array {
    $out=$seen=[];
    $repeated=false;
    $unit='(?:mL|cL|dL|L|daL|hL|kL|cm³)';
    foreach ($parts as $i=>$part) {
        $plain=preg_replace('/\\\\\(([\d,.]+)\\\\\)/u','$1',trim($part['prompt']));
        if (!preg_match('/^([a-h])([.)])\h+([\d,.]+)\h+('.$unit.')\h*=\h*(?:_{2,}|\[blank\])\h*('.$unit.')$/uD',$plain,$row) ||
            !preg_match('/^([a-h])([.)])\h+([\d,.]+)\h+('.$unit.')$/uD',trim($keys[$i]),$key)) return null;
        if ($i===0) $punctuation=$row[2];
        if ($key[1]!==$row[1] || $key[2]!==$punctuation || $row[2]!==$punctuation ||
            $key[4]!==$row[5] || $row[4]===$row[5]) return null;
        if ($row[1]!==chr(97+$i)) {
            if ($i<2 || $i!==count($parts)-1 || $row[1]!==chr(96+$i)) return null;
            $repeated=true;
        }
        // One cubic centimetre is exactly one millilitre. Normalize only for
        // comparison, after checking the unit as printed in the private key.
        $source=stemStudioMetricValue($row[3].' '.($row[4]==='cm³'?'mL':$row[4]),false);
        $target=stemStudioMetricValue($key[3].' '.($key[4]==='cm³'?'mL':$key[4]),false);
        if (!$source || !$target || $source['base']!==$target['base']) return null;
        $identity=implode(':',$source['base']).':'.$row[5];
        if (isset($seen[$identity])) return null;
        $seen[$identity]=true;
        $out[]=['type'=>'number','prompt'=>$part['prompt'],'points'=>$part['points'],
            'number'=>str_replace(',','',$key[3]),'tolerance'=>'0'];
    }
    return ['parts'=>$out,'repeated'=>$repeated];
}

// null means unrelated. An empty result leaves a questionable chart in
// writing, with its original private reference and a teacher review warning.
function stemStudioMetricRows(array $item): ?array {
    if (empty($item['worksheetImport']) || !empty($item['parts']) || !empty($item['variants']) ||
        !empty($item['pin']) || array_intersect(['rubric','bestOf','tolerance','sigfigs','table'],array_keys($item)) ||
        !is_string($item['prompt']??null) || !is_string($item['referenceKey']??null)) return null;
    $lines=array_map('trim',preg_split('/\R/u',trim($item['prompt'])));
    $directions=array_shift($lines);
    if (count($lines)<3 || !preg_match('/\bconvert\b/iu',$directions) ||
        !preg_match('/^\|?\h*((?:given\h+)?measurements?)\h*\|\h*((?:convert\h+to\h+)?metric\h+units)\h*\|?$/iuD',$lines[0],$head)) return null;
    array_shift($lines);
    if (count($lines)*3>STEM_STUDIO_TABLE_MAX_CELLS ||
        preg_match('/\b(?:round\w*|significant|precision|approximate\w*|choose|optional|any|only|show|explain|nearest)\b|_{2,}|\[blank\]/iu',$directions)) return [];
    $keys=array_map('trim',preg_split('/\R/u',trim($item['referenceKey'])));
    // A capital D is a nonstandard classroom notation, never lowercase d.
    $deka=(bool)preg_match('/^Using\h+D\h+for\h+de[ck]a\h*\(10\):?$/uD',$keys[0]);
    if ($deka) array_shift($keys);
    if (count($keys)!==count($lines)) return [];
    $rows=[['#',$head[1],$head[2].' 1',$head[2].' 2',$head[2].' 3']];
    $usesD=false;
    foreach ($lines as $i=>$line) {
        if (str_starts_with($line,'|') && str_ends_with($line,'|')) $line=substr($line,1,-1);
        $row=array_map('trim',explode('|',$line));
        $label=$i+1;
        if (count($row)!==5 || !preg_match('/^'.$label.'[.)]?$/D',$row[0]) ||
            !preg_match('/^'.$label.'[.)]\h+(.+)$/uD',$keys[$i],$key)) return [];
        $given=stemStudioMetricValue($row[1],$deka);
        $answers=array_map('trim',explode(';',$key[1]));
        if (!$given || count($answers)!==3) return [];
        $seen=[$given['unit']=>true];
        if (str_starts_with($given['unit'],'D')) $usesD=true;
        foreach ($answers as $j=>$answer) {
            $value=stemStudioMetricValue($answer,$deka);
            if (!$value || $value['base']!==$given['base'] || isset($seen[$value['unit']]) ||
                !preg_match('/^(?:_{2,}|\[blank\])\h*(\S+)$/uD',$row[$j+2],$blank) ||
                $blank[1]!==$value['unit']) return [];
            $seen[$value['unit']]=true;
            if (str_starts_with($value['unit'],'D')) $usesD=true;
            $row[$j+2]=['answer'=>$value['answer']];
        }
        $rows[]=$row;
    }
    return ['directions'=>$directions,'rows'=>$rows,'usesD'=>$usesD];
}
