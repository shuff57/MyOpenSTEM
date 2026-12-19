<?php
// Compile structured teacher choices into ordinary String questions. Only validated
// IDs, integer percentages and encoded descriptions enter Common Control.
function stemStudioPlantTargets(array $item): array {
    $parts = json_decode(file_get_contents(__DIR__.'/../assessment/libs/plantcell/parts.json'),true,16,JSON_THROW_ON_ERROR);
    $ids = array_column($parts,'id');
    $targets = $item['targets'] ?? null;
    if (!is_array($targets) || !array_is_list($targets) || !$targets || count($targets)>count($ids)) {
        throw new InvalidArgumentException(_('Choose at least one plant cell structure.'));
    }
    $numbers = [];
    foreach ($targets as $target) {
        $index = array_search($target,$ids,true);
        if ($index===false || in_array($index+1,$numbers,true)) {
            throw new InvalidArgumentException(_('Select each plant cell structure only once.'));
        }
        $numbers[] = $index+1;
    }
    return $numbers;
}

function stemStudioActivityQuestion(array $item): array {
    if (!empty($item['variants']) || !empty($item['pin'])) {
        throw new InvalidArgumentException(_('Remove pinned answers and number variants from this activity.'));
    }
    $prompt = stemStudioText($item['prompt'] ?? '',2000,true);
    $read = '$stua = $stuanswers[$thisq]';
    if ($item['type']==='plantcell') {
        stemStudioPlantTargets($item);
        if (array_key_exists('partial',$item) && !is_bool($item['partial'])) {
            throw new InvalidArgumentException(_('Choose whether to award partial credit.'));
        }
        $control = ['loadlibrary("plantcell")','$targets = array("'.implode('","',$item['targets']).'")',
            $read,'$sim = plantcellsetup($stua,$thisq,count($targets))','$answer = plantcellscore($stua,$targets)'];
        if (array_key_exists('partWeights',$item)) {
            $weights=$item['partWeights'];
            if (empty($item['partial']) || !is_array($weights) || count($weights)!==count($item['targets']) || count($weights)<2)
                throw new InvalidArgumentException(_('Select two or more structures and enable partial credit before assigning shares.'));
            $shares=[];
            foreach ($item['targets'] as $target) {
                $value=$weights[$target]??null;
                if (!is_int($value) || $value<1 || $value>100)
                    throw new InvalidArgumentException(_('Give each selected structure a whole number of shares from 1 to 100.'));
                $shares[]=$value;
            }
            $control[] = '$partialcredit = plantcellweighted($stua,$targets,array('.implode(',',$shares).'))';
        } elseif (!empty($item['partial'])) {
            $control[] = '$partialcredit = plantcellpartial($stua,$targets)';
        }
        $control[] = '$showanswer = plantcellkey($targets)';
        $label = _('Selected part numbers');
    } else {
        if (array_key_exists('slider',$item) && !is_bool($item['slider'])) {
            throw new InvalidArgumentException(_('Choose whether to preview figures with a slider.'));
        }
        $slider = !empty($item['slider']) ? ',null,true' : '';
        $views = $item['views'] ?? null;
        if (!is_array($views) || !array_is_list($views) || count($views)<2 || count($views)>8) {
            throw new InvalidArgumentException(_('Add between two and eight figure choices.'));
        }
        $images = $alts = $credits = [];
        foreach ($views as $view) {
            $id = $view['id'] ?? null;
            $credit = $view['credit'] ?? null;
            if (!is_string($id) || !preg_match('/^studio-[a-f0-9]{64}$/D',$id) || in_array($id,$images,true)) {
                throw new InvalidArgumentException(_('Choose a different saved drawing for each figure.'));
            }
            stemStudioFigurePath($id);
            if (!is_int($credit) || $credit<0 || $credit>100) {
                throw new InvalidArgumentException(_('Use whole-number percentages from 0 to 100.'));
            }
            $images[] = $id;
            $alts[] = 'b64:'.strtr(base64_encode(stemStudioText($view['alt'] ?? '',500,true)),'+/','-_');
            $credits[] = $credit;
        }
        if (!in_array(100,$credits,true) || min($credits)===100) {
            throw new InvalidArgumentException(_('Give at least one figure full credit and one a lower score.'));
        }
        $control = ['loadlibrary("figureviews")','$images = array("'.implode('","',$images).'")',
            '$alts = array("'.implode('","',$alts).'")','$credits = array('.implode(',',$credits).')',
            $read,'$sim = figureviewssetup($stua,$thisq,$images,$alts'.$slider.')','$answer = figureviewsscore($stua,$credits)',
            '$partialcredit = figureviewspartial($stua,$credits)','$showanswer = figureviewskey($credits)'];
        $label = _('Selected figure number');
    }
    $text = '<p>'.nl2br(encodeQuickQuestionText($prompt),false).'</p>'."\n".'$sim'."\n".'<p>'.encodeQuickQuestionText($label).' $answerbox</p>';
    return ['type'=>'string','description'=>mb_substr(Sanitize::stripHtmlTags($prompt),0,254),
        'text'=>$text,'control'=>implode("\n",$control)];
}
