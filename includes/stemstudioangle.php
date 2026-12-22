<?php
require_once __DIR__.'/../assessment/libs/figureanglemodel.php';

function stemStudioAngleQuestion(array $item): array {
    // Do not combine a protractor with a second answer source, widget or key.
    $fields=['type','title','prompt','points','librarySection','angle','target','tolerance','near','targetImage',
        'worksheetImport','approved','sourceLabel','sourceWarning','sourcePage','answerVerified','verified','verification'];
    if (array_diff(array_keys($item),$fields)) {
        throw new InvalidArgumentException(_('Use only the protractor and its grading settings for this question.'));
    }
    $prompt=stemStudioText($item['prompt']??'',2000,true);
    $angle=$item['angle']??null;
    if (!figureanglemodel($angle)) {
        throw new InvalidArgumentException(_('Check the protractor mode, side, scale, readout and starting angle. Start on a tick. Use 1° steps to measure.'));
    }
    $public=['angle'=>$angle];
    if ($angle['mode']==='measure') {
        $image=$item['targetImage']??null;
        if (!is_array($image) || count($image)!==2 || !is_string($image['id']??null) || !is_string($image['alt']??null)) {
            throw new InvalidArgumentException(_('Choose a figure to measure and describe it for students.'));
        }
        $alt=stemStudioText($image['alt'],500,true);
        if (!preg_match('/[^\s\x{FEFF}]/u',$alt) || str_contains($image['alt'],"\0")) {
            throw new InvalidArgumentException(_('Describe the figure without giving away the answer.'));
        }
        $public['image']=['src'=>stemStudioFigurePath($image['id']),'alt'=>$alt];
    } elseif (array_key_exists('targetImage',$item)) {
        throw new InvalidArgumentException(_('Use an image only when measuring an angle.'));
    }
    $step=$angle['step'];
    $target=$item['target']??null;
    $tolerance=$item['tolerance']??null;
    if (!is_int($target) || $target<0 || $target>180 || $target%$step!==0) {
        throw new InvalidArgumentException(_('Choose a whole-number target from 0° to 180° that students can reach on this scale.'));
    }
    if (!figureanglegrading($target,$step,$tolerance,0,0)) {
        throw new InvalidArgumentException(_('Use a nonnegative whole-degree tolerance that leaves at least one answer outside full credit.'));
    }
    $outer=$percent=0;
    if (array_key_exists('near',$item)) {
        $near=$item['near'];
        if (!is_array($near) || count($near)!==2 || ($near['percent']??null)===0 ||
            !figureanglegrading($target,$step,$tolerance,$near['tolerance']??null,$near['percent']??null)) {
            throw new InvalidArgumentException(_('For partial credit, use a larger tolerance up to 180° and a whole percentage from 1 to 99.'));
        }
        $outer=$near['tolerance'];
        $percent=$near['percent'];
    }
    // Keep teacher text out of the interpreted control language. The public
    // payload contains no solution, acceptable range or partial-credit rule.
    $encoded=strtr(base64_encode(json_encode($public,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)),'+/','-_');
    $control=['loadlibrary("figureangle")',
        '$answerformat = "figureangle"',
        '$readerlabel = "Angle in degrees"',
        '$answerboxsize = 8',
        '$response = $stuanswers[$thisq]',
        '$sim = figureanglesetup($response,$thisq,"'.$encoded.'")',
        '$credit = figureanglecredit($response,'.implode(',',[$target,$step,$tolerance,$outer,$percent]).')',
        '$answer = figureanglescore($response,$credit)',
        '$partialcredit = figureanglepartial($response,$credit)',
        '$showanswer = figureanglekey('.implode(',',[$target,$step,$tolerance]).')'];
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>'<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>Angle in degrees $answerbox</p>',
        'control'=>implode("\n",$control)];
}
