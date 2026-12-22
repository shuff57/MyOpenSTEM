<?php
require_once __DIR__.'/../assessment/libs/figuresegments.php';

function stemStudioSegmentAnswer(array $item): string {
    return figuresegmentskey($item['labels']??null,$item['targets']??null);
}

function stemStudioSegmentQuestion(array $item): array {
    $fields=['type','title','prompt','points','librarySection','labels','graph','targets','scoring',
        'worksheetImport','approved','sourceLabel','sourceWarning','sourcePage','answerVerified','verified','verification'];
    if (array_diff(array_keys($item),$fields))
        throw new InvalidArgumentException(_('Use just the line graph and its segment grading settings for this question.'));
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $labels=$item['labels']??null;
    $model=figuresegmentsmodel($labels,$item['graph']??null);
    if (!$model)
        throw new InvalidArgumentException(_('Label 3 to 12 points with distinct letters. Check both axes and move each point to a tick, from left to right.'));
    $pick=$model['public']['pick'];
    $scoring=$item['scoring']??null;
    $goals=figuresegmentsgoals($labels,$pick,$item['targets']??null,$scoring);
    if (!$goals)
        throw new InvalidArgumentException(_('Choose the correct segments in graph order. Use one for single selection, and whole weights from 1 to 100 for partial credit.'));
    $entries=[];
    foreach ($goals as $index=>$weight) $entries[]='array('.$index.','.$weight.')';
    // Axis labels stay data even when the teacher types a formula. Only
    // the public geometry goes to the player and the printable worksheet.
    $encoded=strtr(base64_encode(json_encode($model['public'],JSON_THROW_ON_ERROR)),'+/','-_');
    $control=['loadlibrary("figurepoints")',
        '$answerformat = "figurepoints"',
        '$displayformat = "segment'.$pick.'"',
        '$readerlabel = "'.($pick==='one'?'One segment':'Selected segments').'"',
        '$response = $stuanswers[$thisq]',
        '$sim = figuresegmentssetup($thisq,"'.$labels.'","'.$encoded.'")',
        '$goal = array('.implode(',',$entries).')',
        '$credit = figuresegmentscredit($response,"'.$labels.'","'.$encoded.'",$goal,"'.$scoring.'")',
        '$answer = figurepointsscore($response,$credit)',
        '$partialcredit = figurepointspartial($response,$credit)',
        '$showanswer = figuresegmentskey("'.$labels.'",$goal)'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".
            '<p>'.($pick==='one'?'Segment':'Segments').' $answerbox</p>',
        'control'=>implode("\n",$control)];
}
