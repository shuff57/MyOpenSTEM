<?php
require_once __DIR__.'/worksheetprose.php';

// Restore two independent responses only for an untouched imported essay.
// Keep the original prompt, combined private reference and drawing on the parent.
function stemStudioRecoverPairedFields(array $item): array {
    if (($item['worksheetImport']??null)!==true || ($item['type']??null)!=='essay' || !empty($item['approved']) ||
        !is_int($item['points']??null) || $item['points']<1 || $item['points']>9998 ||
        !is_string($item['prompt']??null) || !is_string($item['referenceKey']??null) ||
        !is_string($item['sourceWarning']??'') || mb_strlen($item['prompt'])>2000 ||
        mb_strlen($item['referenceKey'])>1500 || !mb_check_encoding($item['prompt'],'UTF-8') ||
        !mb_check_encoding($item['referenceKey'],'UTF-8') ||
        array_diff(array_keys($item),['title','type','points','worksheetImport','sourcePage','sourceLabel',
            'sourceWarning','prompt','diagram','referenceKey','approved','answerCheck','answerSeal',
            'sourceCheck','verification','verified','answerVerified'])) return $item;

    $prompt=preg_replace('/\s+/u',' ',trim($item['prompt']));
    if (preg_match('/^On each line,? (?:write|enter) the (?:word|term) that (?:correctly )?completes the sentence[.:] (.+)$/iuD',$prompt,$m)) {
        // Reuse the prose parser's guards on ordering, answer count and ambiguity.
        $copy=$item;
        $copy['prompt']='Fill in the blanks. '.$m[1];
        if (!stemStudioRecoverProseBlanks($copy) || count($copy['parts'])!==2) return $item;
        $copy['prompt']=$item['prompt'];
        stemStudioUpdateVerification($copy);
        return $copy;
    }

    // Two explicit tasks and exactly one causal split. Never derive or grade
    // a prediction from the illustration or assign a missing explanation.
    $key=trim($item['referenceKey']);
    if (!preg_match('/^What (?:would|will) [\p{L}0-9 ,\x27’-]+\? Explain your prediction\.$/iuD',$prompt) ||
        preg_match('/\b(?:or|and|optional|bonus|choose|either|points?|marks?|credit)\b/iu',$prompt) ||
        preg_match_all('/\bbecause\b/iu',$key)!==1 ||
        !preg_match('/^(\p{L}[\p{L} \x27’-]* (?:would|will) [\p{L} \x27’-]+) (because \p{L}[\p{L}0-9 ,\x27’.-]+\.)$/iuD',$key,$m) ||
        preg_match('/\b(?:or|unknown|missing|varies|review|undetermined)\b/iu',$key)) return $item;
    $notice=_('Check the prediction, explanation and point split before approving. Both responses need manual grading.');
    $warning=trim(($item['sourceWarning']??'').' '.$notice);
    if (mb_strlen($warning)>500) return $item;
    $share=$item['points']/2;
    $item['type']='multipart';
    $item['parts']=[
        ['type'=>'essay','prompt'=>_('Prediction'),'points'=>$share,'referenceKey'=>$m[1]],
        ['type'=>'essay','prompt'=>_('Explanation'),'points'=>$share,'referenceKey'=>$m[2]]
    ];
    $item['sourceWarning']=$warning;
    unset($item['answerCheck'],$item['answerSeal'],$item['sourceCheck']);
    stemStudioUpdateVerification($item);
    return $item;
}
