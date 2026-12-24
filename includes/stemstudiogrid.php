<?php
require_once __DIR__.'/../assessment/libs/figuregridmodel.php';

function stemStudioGridQuestion(array $item): array {
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $start=figuregridmeasure($item['grid']??null);
    $goal=figuregridmeasure($item['solution']??null);
    if (!$start || !$goal || $start['turns']!==$goal['turns'] || isset($item['diagram']) ||
        !empty($item['variants']) || !empty($item['pin']) || !empty($item['figure'])) {
        throw new InvalidArgumentException(_('Check both grid outlines and the order of their sides.'));
    }
    $rules=$item['criteria']??null;
    if (!is_array($rules) || !array_is_list($rules) || !$rules || count($rules)>2 ||
        !is_bool($item['partial']??null) || !is_bool($item['showMeasurements']??null)) {
        throw new InvalidArgumentException(_('Choose measurements, visibility and partial credit.'));
    }
    $rows=[];
    foreach ($rules as $rule) {
        $name=$rule['measure']??null;
        $weight=$rule['weight']??null;
        $tol=$rule['tolerance']??null;
        if (!is_array($rule) || count($rule)!==3 || !in_array($name,['area','perimeter'],true) ||
            isset($rows[$name]) || !is_int($tol) || $tol<0 || $tol>20 || !is_int($weight) || $weight<1 || $weight>100) {
            throw new InvalidArgumentException(_('Choose each measurement once. Use whole weights from 1 to 100 and tolerances from 0 to 20.'));
        }
        $rows[$name]='array("'.$name.'",'.$tol.','.$weight.')';
    }
    $control=['loadlibrary("figuregrid")',
        '$answerformat = "figuregrid"',
        '$response = $stuanswers[$thisq]',
        '$start = array('.implode(',',$item['grid']).')',
        '$sim = figuregridsetup($thisq,$start,'.(int)$item['showMeasurements'].')',
        '$goal = array('.implode(',',$item['solution']).')',
        '$rules = array('.implode(',',$rows).')',
        '$credit = figuregridcredit($response,$start,$goal,$rules,'.(int)$item['partial'].')',
        '$answer = figuregridscore($response,$credit)',
        '$partialcredit = figuregridpartial($response,$credit)',
        '$showanswer = figuregridkey($goal)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>Side positions $answerbox</p>',
        'control'=>implode("\n",$control)];
}
