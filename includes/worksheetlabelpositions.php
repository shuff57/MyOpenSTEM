<?php
// An old whole-essay seal can still be valid even if individual positions
// are missing. Check the task independently of the crop and private key.
function stemStudioLabelPositionsNeedsReview(array $q): bool {
    return ($q['worksheetImport']??null)===true && ($q['type']??null)==='essay' &&
        is_string($q['prompt']??null) &&
        preg_match('/^\s*(?:Put|Place) the following terms (?:in|into) the correct positions on the diagram:\h*\R/iu',$q['prompt']) &&
        preg_match_all('/\*\*[^*\r\n]+\*\*/u',$q['prompt'])>=2;
}

function stemStudioRecoverLabelPositions(array &$q): bool {
    if (!stemStudioLabelPositionsNeedsReview($q) || !empty($q['approved']) ||
        !is_string($q['sourceWarning']??'') ||
        array_diff(array_keys($q),['type','title','prompt','points','referenceKey','diagram','index','worksheetImport',
            'sourcePage','sourceLabel','sourceCheck','sourceWarning','answerCheck','answerSeal','answerVerified',
            'approved','verified','verification'])) return false;
    $split=stemStudioSplitLabelPositions($q);
    if (!$split && empty($q['verified']) && empty($q['answerVerified']) && empty($q['answerSeal']) &&
        empty($q['answerCheck']) && empty($q['verification'])) return false;
    $notice=$split ?
        _('Check the four corner labels and the right side from top to bottom against the drawing. Confirm every answer and point value.') :
        _('The label positions could not be matched. Check the drawing and the answer for each location before assigning.');
    $prior=trim($q['sourceWarning']??'');
    $q['sourceWarning']=mb_substr(trim($notice.' '.$prior),0,500);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $split;
}

// A picture with four corner callouts and an ordered column of side callouts
// can arrive as one essay. Only the private key identifies these locations.
// Keep the picture intact and never infer pin coordinates from the words.
function stemStudioSplitLabelPositions(array &$q): bool {
    if (!is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        mb_strlen($q['prompt'])>2000 ||
        !is_string($q['referenceKey']??null) || mb_strlen($q['referenceKey'])>2000 ||
        !is_array($q['diagram']??null) ||
        array_diff(array_keys($q['diagram']),['id','kind','alt','pdfObjects']) ||
        ($q['diagram']['kind']??'static-image')!=='static-image' ||
        !is_string($q['diagram']['id']??null) || !preg_match('/^[a-z0-9-]{1,90}$/D',$q['diagram']['id']) ||
        !is_string($q['diagram']['alt']??null) || trim($q['diagram']['alt'])==='' ||
        mb_strlen($q['diagram']['alt'])>500) return false;

    if (!preg_match('/^([^\r\n]+)\R\h*\*\*(.+)\*\*$/suD',trim($q['prompt']),$match)) return false;
    $bank=[];
    foreach (preg_split('/\*\*\s+\*\*/u',$match[2]) as $term) {
        $term=preg_replace('/\h+/u',' ',trim($term));
        $name=mb_strtolower($term);
        if (!preg_match('/^\p{L}[\p{L}\p{M} \x27’-]{0,79}$/uD',$term) ||
            preg_match('/\bor\b/iu',$term) || isset($bank[$name])) return false;
        $bank[$name]=$term;
    }
    $count=count($bank);
    if ($count<6 || $count>26) return false;
    $prompt=$match[1]."\n".implode(' · ',$bank);

    $locations=[];
    foreach (preg_split('/\R/u',trim($q['referenceKey'])) as $line) {
        if (!preg_match('/^-\h+(Top left|Top right|Bottom left|Bottom right|Right side, top to bottom):\h+(.+)$/iuD',
            trim($line),$entry)) return false;
        $location=strtolower($entry[1]);
        if (isset($locations[$location])) return false;
        $answers=explode(';',$entry[2]);
        $side=$location==='right side, top to bottom';
        if (count($answers)!==($side?$count-4:1)) return false;
        foreach ($answers as $answer) {
            $name=mb_strtolower(preg_replace('/\h+/u',' ',trim($answer)));
            if (!isset($bank[$name])) return false;
            $locations[$location][]=$bank[$name];
            unset($bank[$name]);
        }
    }
    if ($bank || count($locations)!==5) return false;

    $parts=[];
    $cents=$q['points']*100;
    foreach (['top left','top right','right side, top to bottom','bottom left','bottom right'] as $location) {
        foreach ($locations[$location] as $i=>$answer) {
            $label=count($locations[$location])===1 ? ucfirst($location) :
                sprintf(_('Right side, %1$d of %2$d from the top'),$i+1,$count-4);
            $parts[]=['type'=>'string','prompt'=>$label.': ___','blankanswer'=>$answer,
                'points'=>(intdiv($cents,$count)+(count($parts)<$cents%$count?1:0))/100];
        }
    }
    $q['type']='multipart';
    $q['prompt']=$prompt;
    $q['parts']=$parts;
    return true;
}
