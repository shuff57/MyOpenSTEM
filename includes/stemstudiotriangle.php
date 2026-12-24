<?php
// Only the starting triangle and display preference go to the widget.
// Keep the example solution and scoring criteria in server-side control.
function stemStudioTriangleQuestion(array $item): array {
    if (isset($item['diagram']) || !empty($item['variants']) || !empty($item['pin']) || !empty($item['figure'])) {
        throw new InvalidArgumentException(_('Use only the triangle for this question.'));
    }
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $start=$item['triangle']??null;
    $goal=$item['solution']??null;
    $rules=$item['criteria']??null;
    $base=$start['base']??null;
    if (!is_int($base) || $base<1 || $base>100) {
        throw new InvalidArgumentException(_('Use a whole-number base from 1 to 100.'));
    }
    $decimal=static fn($v,$min,$max)=>(is_int($v) || is_float($v)) && is_finite($v) &&
        $v>=$min && $v<=$max && round($v,2)==$v;
    foreach ([$start,$goal] as $i=>$point) {
        if (!is_array($point) || count($point)!==($i ? 2 : 3) ||
            !$decimal($point['offset']??null,-$base,2*$base) || !$decimal($point['height']??null,0,2*$base)) {
            throw new InvalidArgumentException(_('Check both points. Use at most two decimal places and keep each point on the grid.'));
        }
    }
    if (!is_bool($item['partial']??null) ||
        (array_key_exists('showMeasurements',$item) && !is_bool($item['showMeasurements']))) {
        throw new InvalidArgumentException(_('Choose whether to award partial credit and show measurements.'));
    }
    if (!is_array($rules) || !array_is_list($rules) || !$rules || count($rules)>4) {
        throw new InvalidArgumentException(_('Select one to four measurements to grade.'));
    }
    $rows=[];
    foreach ($rules as $rule) {
        $name=$rule['measure']??null;
        $weight=$rule['weight']??null;
        if (!is_array($rule) || count($rule)!==3 ||
            !in_array($name,['area','height','offset','perimeter'],true) || isset($rows[$name]) ||
            !$decimal($rule['tolerance']??null,0,10000) || !is_int($weight) || $weight<1 || $weight>100) {
            throw new InvalidArgumentException(_('Use distinct measurements, tolerances from 0 to 10000 with up to two decimal places and whole weights from 1 to 100.'));
        }
        $rows[$name]='array("'.$name.'",'.$rule['tolerance'].','.$weight.')';
    }
    $public=implode(',',[$base,$start['offset'],$start['height'],(int)($item['showMeasurements']??true)]);
    $control=['loadlibrary("figuretriangle")',
        '$answerformat = "figuretriangle"',
        '$response = $stuanswers[$thisq]',
        '$sim = figuretrianglesetup($response,$thisq,'.$public.')',
        '$goal = array('.$goal['offset'].','.$goal['height'].')',
        '$rules = array('.implode(',',$rows).')',
        '$credit = figuretrianglecredit($response,'.$base.',$goal,$rules,'.(int)$item['partial'].')',
        '$answer = figuretrianglescore($response,$credit)',
        '$partialcredit = figuretrianglepartial($response,$credit)',
        '$showanswer = figuretrianglekey($goal)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>Offset, height $answerbox</p>',
        'control'=>implode("\n",$control)];
}
