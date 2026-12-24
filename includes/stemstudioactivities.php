<?php
// Compile structured teacher choices into ordinary String questions. Only validated
// IDs, integer percentages and encoded descriptions enter Common Control.
function stemStudioPlantTargets(array $item): array {
    require_once __DIR__.'/../assessment/libs/plantpartmodel.php';
    $flower=($item['type']??null)==='flower3d';
    $targets = $item['targets'] ?? null;
    if (!is_array($targets) || !array_is_list($targets) || !$targets || count($targets)>count(plantpartdata($flower))) {
        throw new InvalidArgumentException($flower?_('Choose at least one flower structure.'):_('Choose at least one plant cell structure.'));
    }
    $numbers=plantparttargets($flower,$targets);
    if (!$numbers) throw new InvalidArgumentException($flower?_('Select each flower structure only once.'):_('Select each plant cell structure only once.'));
    return $numbers;
}

// Only the exact public instructions in Studio's 3D starter library imply
// specific structures. Titles, target order, points and shares are editable.
// Keep this check in authoring, never in scoring saved assessment attempts.
function stemStudioSpecimenStarterConflict(array $item): bool {
    $model=$item['type']??null;
    if (!in_array($model,['plantcell','flower3d'],true) || !is_string($item['prompt']??null)) return false;
    $words=trim(preg_replace('/[\p{Z}\x09-\x0D\x{feff}]+/u',' ',$item['prompt'])??'');
    $starter=match ($words) {
        'Select the structure that contains most of the cell’s DNA and the one that carries out photosynthesis.'
            => ['plantcell',['nucleus','chloroplast']],
        'Select the two parts that make up a stamen.'
            => ['flower3d',['anther','filament']],
        'On the 3D flower, select the part that develops into the fruit and the part that develops into a seed.'
            => ['flower3d',['ovary','ovule']],
        'Select the large compartment that stores water and the rigid outer layer that resists its pressure.'
            => ['plantcell',['vacuole','wall']],
        'In the 3D cell, select the organelle that captures light for photosynthesis and the one that produces most ATP during aerobic respiration.'
            => ['plantcell',['chloroplast','mitochondrion']],
        default => null
    };
    if (!$starter) return false;
    $targets=$item['targets']??null;
    if ($model!==$starter[0] || !is_array($targets) || !array_is_list($targets) || count($targets)!==count($starter[1])) return true;
    foreach ($starter[1] as $id) if (!in_array($id,$targets,true)) return true;
    return false;
}

function stemStudioActivityQuestion(array $item): array {
    if (!empty($item['variants']) || !empty($item['pin'])) {
        throw new InvalidArgumentException(_('Remove pinned answers and number variants from this activity.'));
    }
    $prompt = stemStudioText($item['prompt'] ?? '',2000,true);
    $read = '$stua = $stuanswers[$thisq]';
    if (in_array($item['type'],['plantcell','flower3d'],true)) {
        $library=$item['type'];
        stemStudioPlantTargets($item);
        if (stemStudioSpecimenStarterConflict($item))
            throw new InvalidArgumentException(_('The 3D starter prompt and answer key disagree. Edit the prompt or use the original model and structures.'));
        if (array_key_exists('partial',$item) && !is_bool($item['partial'])) {
            throw new InvalidArgumentException(_('Choose whether to award partial credit.'));
        }
        $control = ['loadlibrary("'.$library.'")','$targets = array("'.implode('","',$item['targets']).'")',
            $read,'$sim = '.$library.'setup($stua,$thisq,count($targets))','$answer = '.$library.'score($stua,$targets)'];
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
            $control[] = '$partialcredit = '.$library.'weighted($stua,$targets,array('.implode(',',$shares).'))';
        } elseif (!empty($item['partial'])) {
            $control[] = '$partialcredit = '.$library.'partial($stua,$targets)';
        }
        $control[] = '$showanswer = '.$library.'key($targets)';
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
