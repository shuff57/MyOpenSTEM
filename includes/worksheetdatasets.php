<?php
require_once __DIR__.'/worksheetmeasures.php';

// Propose numeric boxes only for an exact, terminating decimal. A tie for
// most frequent value, a repeating mean, or a method-dependent statistic
// stays written. Preserve the original decimal precision on the card.
function stemStudioDataSetNumbers(string $list,bool $plot,?array &$observations=null): array {
    $observations=null;
    $data=stemStudioObservations(str_replace('−','-',$list));
    if (!$data || $data['unit']!=='' || count($data['values'])<3 || count($data['values'])>32) return [];
    $observations=$data;
    $answers=[];
    foreach ($plot?[1=>'median']:['mean','median','mode','range'] as $i=>$kind) {
        $value=stemStudioMeasureResult($kind,$data['values'],$data['places'],null);
        if ($value!==null && stemStudioLosslessNumber($value)) $answers[$i]=$value;
    }
    return $answers;
}

function stemStudioDataSetPlan(array $q,?array &$observations=null): ?array {
    $observations=null;
    if (($q['type']??null)!=='multipart' || empty($q['worksheetImport']) || !is_string($q['prompt']??null) ||
        !is_array($q['parts']??null) || !in_array(count($q['parts']),[4,5],true) ||
        !preg_match('/^([^\r\n]+)\R[a-h][.)]\h+([+−\d,.\h-]+)$/uD',trim($q['prompt']),$data) ||
        !($layout=stemStudioDataSetHeading($data[1])) || array_column($q['parts'],'prompt')!==$layout[0]) return null;
    return ['plot'=>$layout[2],'numbers'=>stemStudioDataSetNumbers($data[2],$layout[2],$observations)];
}

function stemStudioDataSetNotice(bool $plot): string {
    return $plot
        ? _('Check the lower and upper quartiles and the box plot using the quartile method taught in class.')
        : _('Check the written answers and choose whether to use the sample or population standard deviation.');
}

function stemStudioDataSetHeading(string $heading): ?array {
    $summary='mean\h*,\h*median\h*,\h*mode\h*,\h*range\h*,?\h+and standard deviation';
    $quartiles='lower quartile,\h*(?:the )?(?:middle|meddle) quartile\h*\((?:the )?median\),?\h*(?:and )?(?:the )?upper quartile';
    if (preg_match('/^(?:find|calculate|determine) (?:the )?'.$summary.' of (?:the following|each) (?:data )?sets?[.: -]*$/iD',$heading))
        return [['Mean','Median','Mode','Range','Standard deviation'],$summary,false];
    if (preg_match('/^(?:find|calculate|determine) (?:the )?'.$quartiles.
        ' and (?:then )?draw (?:a )?(?:neat )?box plots? (?:to represent the values )?for each (?:of these|data set)[.: -]*$/iD',$heading))
        return [['Lower quartile','Middle quartile (median)','Upper quartile','Draw a box plot for this data set.'],$quartiles,true];
    return null;
}

// A lettered data set may need five answers. A single response per letter
// loses the individual results. Keep the printed heading and the data at
// their exact precision, and give each letter a complete, standalone card.
// The ordinary independent page review must confirm *all* the new cards.
function stemStudioDataSetCards(array $row): ?array {
    if (($row['kind']??null)!=='none' || ($row['owner']??null)!==0 || ($row['box']??null)!==[] ||
        ($row['settings']??null)!=='' || ($row['prompt']??null)!=='' ||
        ($row['credit']['total']??null)!=='' || ($row['credit']['parts']??null)!==[] ||
        !is_string($row['label']??null) || !preg_match('/^([1-9]\d?)[.)]?$/D',trim($row['label']),$label) ||
        !is_string($row['directions']??null) || !is_array($row['parts']??null) || !array_is_list($row['parts']) ||
        !is_array($row['responses']??null) || !array_is_list($row['responses']) ||
        count($row['responses'])!==count($row['parts'])) return null;
    $heading=preg_replace('/\s+/u',' ',trim($row['directions']));
    if (!($layout=stemStudioDataSetHeading($heading))) return null;
    [$prompts,$subtitle,$plot]=$layout;
    $length=$plot?2:1;
    if (count($row['parts'])<2*$length || count($row['parts'])>8*$length || count($row['parts'])%$length) return null;
    $number='[+−-]?(?:0|[1-9]\d{0,5})(?:\.\d{1,4})?';
    $out=[];
    for ($j=0;$j<count($row['parts']);$j+=$length) {
        $letter=chr(97+count($out));
        $part=$row['parts'][$j];
        if (!is_string($part) || !is_array($row['responses'][$j]) ||
            ($row['responses'][$j]['box']??null)!==[] || ($row['responses'][$j]['kind']??null)!=='written' ||
            !preg_match('/^('.$letter.'[.)])\h+('.$number.'(?:\h*,\h*'.$number.'){2,31})\.?'.
                '(?:\R(?:'.$subtitle.')\.?)?$/iuD',trim($part),$data)) return null;
        if ($plot) {
            $second=$row['parts'][$j+1];
            if (!is_string($second) || ($row['responses'][$j+1]['kind']??null)!=='drawing' ||
                ($row['responses'][$j+1]['box']??null)!==[] ||
                !preg_match('/^'.$letter.'[.)]\h+(?:draw a )?box plot for (?:the )?data set\h*:?\h*'.
                    preg_quote($data[2],'/').'\.?$/iuD',trim($second))) return null;
        }
        $copy=$row;
        $copy['label']=$label[1].$letter;
        $copy['prompt']=$data[1].' '.$data[2];
        $copy['parts']=$prompts;
        $copy['responses']=array_fill(0,count($prompts),['kind'=>'written','box'=>[]]);
        foreach (array_keys(stemStudioDataSetNumbers($data[2],$plot)) as $i) $copy['responses'][$i]['kind']='value';
        if ($plot) $copy['responses'][3]['kind']='drawing';
        $out[]=$copy;
    }
    return $out;
}

// Renumber only an originally consecutive, correctly labelled set. The
// prompt and source page retain the original exercise and letter as well.
function stemStudioExpandDataSets(array $rows): ?array {
    $out=[];
    foreach ($rows as $i=>$r) {
        if (!is_array($r) || ($r['index']??null)!==$i || !is_string($r['label']??null) ||
            !preg_match('/^'.($i+1).'[.)]?$/D',trim($r['label']))) return null;
        foreach (stemStudioDataSetCards($r)??[$r] as $card) {
            $card['index']=count($out);
            $out[]=$card;
        }
    }
    return count($out)>count($rows) && count($out)<=32?$out:null;
}
