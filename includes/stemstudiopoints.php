<?php
require_once __DIR__.'/../assessment/libs/figurepointsgraph.php';
require_once __DIR__.'/stemstudiosegments.php';

function stemStudioPointsQuestion(array $item): array {
    if (is_array($item['graph']??null) && ($item['graph']['mode']??null)==='segments') return stemStudioSegmentQuestion($item);
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $labels=$item['labels']??null;
    $targets=$item['targets']??null;
    $min=$item['min']??null;
    $max=$item['max']??null;
    $mode=$item['scoring']??null;
    $graph=array_key_exists('graph',$item);
    if (isset($item['diagram']) || !empty($item['variants']) || !empty($item['pin']) || !empty($item['figure']) ||
        !is_string($labels) || !preg_match('/^[A-Z]{1,12}$/D',$labels) || count(array_unique(str_split($labels)))!==strlen($labels) ||
        !is_array($targets) || !array_is_list($targets) || count($targets)!==strlen($labels) ||
        (!$graph && (!is_int($min) || !is_int($max) || $max<2 || $max>10 || ($min!==0 && $min!==-$max))) ||
        !in_array($mode,['all','point','axis'],true)) {
        throw new InvalidArgumentException(_('Check the grid limits, scoring and one letter per point.'));
    }
    if ($graph) {
        $model=figurepointsgraphmodel($item['graph']);
        if (array_key_exists('min',$item) || array_key_exists('max',$item) || !$model)
            throw new InvalidArgumentException(_('Check both axis labels, ranges, tick intervals and fixed coordinates. Leave at least one coordinate for students.'));
        if (!figurepointsgraphgoals($targets,$model))
            throw new InvalidArgumentException(_('Place each point on a tick, match the fixed coordinates and use whole weights from 1 to 100.'));
        // Encode only the whitelisted public geometry. Axis text must never
        // become question control code, even when it contains a formula.
        $encoded=strtr(base64_encode(json_encode($model['public'],JSON_THROW_ON_ERROR)),'+/','-_');
        $setup='figurepointsgraphsetup($thisq,"'.$labels.'","'.$encoded.'")';
        $score='figurepointsgraphcredit($response,"'.$encoded.'",$goal,"'.$mode.'")';
    } else {
        $setup='figurepointssetup($thisq,"'.$labels.'",'.$min.','.$max.')';
        $score='figurepointscredit($response,'.$min.','.$max.',$goal,"'.$mode.'")';
    }
    $entries=[];
    foreach ($targets as $target) {
        if (!$graph && (!is_array($target) || !array_is_list($target) || count($target)!==3 ||
            count(array_filter($target,'is_int'))!==3 || $target[2]<1 || $target[2]>100 ||
            $target[0]<$min || $target[0]>$max || $target[1]<$min || $target[1]>$max))
            throw new InvalidArgumentException(_('Use whole coordinates inside the grid and weights from 1 to 100.'));
        $entries[]='array('.implode(',',$target).')';
    }
    $control=['loadlibrary("figurepoints")',
        '$answerformat = "figurepoints"',
        '$response = $stuanswers[$thisq]',
        '$sim = '.$setup,
        '$goal = array('.implode(',',$entries).')',
        '$credit = '.$score,
        '$answer = figurepointsscore($response,$credit)',
        '$partialcredit = figurepointspartial($response,$credit)',
        '$showanswer = figurepointskey("'.$labels.'",$goal)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>Point coordinates $answerbox</p>',
        'control'=>implode("\n",$control)];
}
