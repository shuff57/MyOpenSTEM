<?php
function stemStudioTargetQuestion(array $item): array {
    if (isset($item['diagram']) || !empty($item['variants']) || !empty($item['pin']) || !empty($item['figure'])) {
        throw new InvalidArgumentException(_('Use only the target image for this question.'));
    }
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $path=stemStudioFigurePath($item['targetImage']['id']??'');
    $alt=stemStudioText($item['targetImage']['alt']??'',500,true);
    $zones=$item['zones']??[];
    if (!is_array($zones) || !array_is_list($zones) || count($zones)>8) {
        throw new InvalidArgumentException(_('Select up to eight regions.'));
    }
    $rows=[];
    $max=0;
    $fields=['x'=>0,'y'=>0,'rx'=>1,'ry'=>1,'credit'=>1];
    foreach ($zones as $zone) {
        if (!is_array($zone) || array_diff_key($zone,$fields,['shape'=>true]) ||
            (array_key_exists('shape',$zone) && $zone['shape']!=='rectangle')) {
            throw new InvalidArgumentException(_('Check the target region shape and fields.'));
        }
        $values=[];
        foreach ($fields as $key=>$min) {
            $v=$zone[$key]??null;
            $limit=($key==='rx' || $key==='ry')?50:100;
            if (!is_int($v) || $v<$min || $v>$limit) throw new InvalidArgumentException(_('Check the target location, size and credit.'));
            $values[]=$v;
        }
        // Existing questions use five fields. Only rectangles add a flag.
        if (isset($zone['shape'])) $values[]=1;
        $max=max($max,$zone['credit']);
        $rows[]='array('.implode(',',$values).')';
    }
    if ($max!==100) throw new InvalidArgumentException(_('Give at least one region full credit.'));
    $encode=static fn($text)=>strtr(base64_encode($text),'+/','-_');
    $control=['loadlibrary("figuretarget")','$regions = array('.implode(',',$rows).')',
        '$response = $stuanswers[$thisq]',
        '$sim = figuretargetsetup($response,$thisq,"'.$encode($path).'","'.$encode($alt).'")',
        '$answer = figuretargetscore($response,$regions)','$partialcredit = figuretargetpartial($response,$regions)',
        '$showanswer = figuretargetkey($regions)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>Across, down (%) $answerbox</p>',
        'control'=>implode("\n",$control)];
}
