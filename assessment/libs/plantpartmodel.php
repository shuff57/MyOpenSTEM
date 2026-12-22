<?php
// The part number is a persisted student answer. A change of mesh or color
// must never silently renumber an existing assessment.
function plantpartdata(bool $flower): array {
    static $catalog=[];
    $model=$flower?'flower3d':'plantcell';
    if (!isset($catalog[$model])) {
        $parts=json_decode(file_get_contents(__DIR__.'/'.$model.'/parts.json'),true,16,JSON_THROW_ON_ERROR);
        $order=$flower
            ? ['petal','sepal','anther','filament','stigma','style','ovary','ovule','receptacle','stalk']
            : ['vacuole','chloroplast','nucleus','mitochondrion','cytoplasm','membrane','wall'];
        if (!is_array($parts) || !array_is_list($parts) || count($parts)!==count($order) || array_column($parts,'id')!==$order)
            throw new RuntimeException('The numbered parts do not match the saved model.');
        $catalog[$model]=$parts;
    }
    return $catalog[$model];
}

function plantparttargets(bool $flower,$targets): array {
    $order=array_column(plantpartdata($flower),'id');
    $numbers=[];
    foreach ((array)$targets as $id) {
        $index=array_search($id,$order,true);
        if ($index===false || in_array($index+1,$numbers,true)) return [];
        $numbers[]=$index+1;
    }
    return $numbers;
}

function plantpartinput(bool $flower,$value,$part): string {
    if (is_array($value)) $value=$part===null?'':($value[$part]??'');
    if (!is_scalar($value)) return '';
    $text=(string)$value;
    if ($flower && (is_bool($value) || strlen($text)>512 || str_contains($text,"\0"))) return '';
    return trim($text);
}

// Never drop an unknown or repeated token to turn a wrong answer into a hit.
function plantpartnumbers(bool $flower,$text): array {
    if (!is_string($text) || ($flower && strlen($text)>512)) return [];
    // Pasted numbers often have nonbreaking spaces beside the comma. Parse
    // the same spacing as the player, keeping the original String response
    // for exact and partial credit. Never join digits or infer a comma.
    $text=preg_replace('/[\p{Z}\x09-\x0D\x{200B}\x{FEFF}]/u',' ',$text);
    if ($text===null) return [];
    $text=trim($text,' ');
    $pattern=$flower?'/^(?:10|[1-9])(?: *, *(?:10|[1-9])){0,9}$/D':'/^[1-7](?: *, *[1-7]){0,6}$/D';
    if (!preg_match($pattern,$text)) return [];
    $numbers=array_map('intval',explode(',',$text));
    return count(array_unique($numbers))===count($numbers)?$numbers:[];
}

function plantpartfraction(bool $flower,$text,$targets) {
    $wanted=plantparttargets($flower,$targets);
    $chosen=plantpartnumbers($flower,$text);
    if (!$wanted || !$chosen || array_diff($chosen,$wanted)) return 0;
    return count($chosen)/count($wanted);
}

// Only echo an exact, validated set. A native String question interprets
// " or " in its answer as an alternative, even if it came from a student.
function plantpartscore(bool $flower,$stua,$targets,$part) {
    $text=plantpartinput($flower,$stua,$part);
    if (plantpartfraction($flower,$text,$targets)==1) return $text;
    return strcasecmp($text,'wrong')===0?'incorrect':'wrong';
}

function plantpartpartial(bool $flower,$stua,$targets,$part) {
    $text=plantpartinput($flower,$stua,$part);
    $fraction=plantpartfraction($flower,$text,$targets);
    return ($fraction>0 && $fraction<1)?[$text,$fraction]:[];
}

// The share order follows the teacher's targets, independent of click order.
function plantpartweighted(bool $flower,$stua,$targets,$shares,$part) {
    $text=plantpartinput($flower,$stua,$part);
    $wanted=plantparttargets($flower,$targets);
    $chosen=plantpartnumbers($flower,$text);
    if (!$chosen || array_diff($chosen,$wanted) || !is_array($shares) || !array_is_list($shares) ||
        count($shares)!==count($wanted)) return [];
    $earned=0;
    foreach ($wanted as $i=>$number) {
        $share=$shares[$i];
        if (!is_numeric($share) || $share!=(int)$share || $share<1 || $share>100) return [];
        if (in_array($number,$chosen,true)) $earned+=$share;
    }
    $total=array_sum($shares);
    return $earned<$total?[$text,$earned/$total]:[];
}

function plantpartkey(bool $flower,$targets) {
    $labels=[];
    $parts=plantpartdata($flower);
    foreach (plantparttargets($flower,$targets) as $n) $labels[]="Part $n (".$parts[$n-1]['name'].')';
    return $labels?implode(', ',$labels):($flower?'Check the flower targets':'Check the plant cell targets');
}

function plantpartsetup(bool $flower,$stua,$qn,$count,$part) {
    $model=$flower?'flower3d':'plantcell';
    $parts=plantpartdata($flower);
    // Only an explicit zero may expose the names in a reading activity.
    if ($flower && (!is_int($count) || $count<0 || $count>count($parts))) return '';
    $count=max(0,min(count($parts),intval($count)));
    $data=[];
    $list='';
    foreach ($parts as $index=>$item) {
        $number=$index+1;
        // A graded view gets only anonymous display data. Additional fields
        // in a future catalog stay private by default.
        $visible=['id'=>'p'.$number,'color'=>$item['color'],'clue'=>$item['clue']];
        if (!$count) $visible+=['name'=>$item['name'],'description'=>$item['description']];
        $data[]=$visible;
        $line=$count?'Part '.$number.'. '.$item['clue']:$item['name'].'. '.$item['description'];
        $list.='<li>'.htmlspecialchars($line,ENT_QUOTES,'UTF-8').'</li>';
    }
    $id=uniqid($model.'_');
    $cfg=['id'=>$id,'qn'=>$part===null?intval($qn)-1:1000*intval($qn)+intval($part),'count'=>$count,
        'parts'=>$data,'saved'=>plantpartnumbers($flower,plantpartinput($flower,$stua,$part))];
    if ($flower) $cfg['flower']=true;
    $json=json_encode($cfg,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    // This rule is shared by exact, equal-share and weighted grading. Never
    // send a teacher's key or weighting scheme to an unreleased question.
    $help=$count===0?'Rotate the model and choose a part to learn its function.'
        : ($count===1?'Select one part or type its number in the answer box.'
            :"Choose $count parts or type their numbers separated by commas. Select a part again to remove it. ".
                'For full marks, choose all the correct parts. Any incorrect choice gives zero for the whole answer.');
    $js=file_get_contents(__DIR__.'/figurelocks.js').file_get_contents(__DIR__.'/'.$model.'/model.js')
        .file_get_contents(__DIR__.'/plantcell/answer.js');
    return '<div style="max-width:680px"><p class="studio-specimen-'.$model.'-'.$count.'">'.$help.'</p><div id="'.$id.'"><ul>'.$list.'</ul></div></div>'
        .'<script type="text/javascript">initstack.push(function(){'.$js.'plantcellStart('.$json.');});</script>';
}
