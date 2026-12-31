<?php
require_once __DIR__.'/worksheetreferences.php';

// A promised alternative is part of the grading instructions. No source
// seal is needed here. An earlier hold removes that seal, so approval and
// native compilation must use the current instructions and accepted names.
function stemStudioPrintedNameMode($prompt): string {
    $text=stemStudioEvidenceText($prompt);
    $names='(?:name|label|term|spelling|word)';
    $credit='(?:(?:is|are|will be) (?:acceptable|accepted|correct|allowed|valid)|(?:may|can) be used)';
    $given='(?:printed |listed |shown )?';
    $condition='~\b(?:where|if|when) (?:two|both) '.$given.$names.'s (?:are )?(?:shown|printed|given|listed|appear),? '.
        'either(?: one| '.$names.')? '.$credit.'\b~iu';
    $choice='~\b(?:(?:either '.$given.$names.'|both '.$given.$names.'s) '.$credit.'|'.
        '(?:you (?:may|can) (?:give|enter|write|use)|accept) either (?:of the two )?'.$given.$names.'s?)\b~iu';
    $mode='';
    foreach (preg_split('~(?<=[.?!;]) +~u',$text) as $sentence) {
        if (preg_match('~\b(?:do not|don\'t|not|never|unacceptable|incorrect|neither|instead of)\b~iu',$sentence)) continue;
        $other=preg_replace($condition,'',$sentence);
        if (preg_match($choice,$other)) return 'choice';
        if ($other!==$sentence) $mode='conditional';
    }
    return $mode;
}

function stemStudioMissingPrintedNames(array $q): array {
    if (($q['worksheetImport']??false)!==true || !in_array($q['type']??null,['string','multipart'],true)) return [];
    $parts=$q['type']==='multipart'?($q['parts']??[]):[$q];
    if (!is_array($parts) || !array_is_list($parts) || count($parts)>40) return [];
    $global=stemStudioPrintedNameMode($q['prompt']??null);
    $missing=[];
    foreach ($parts as $i=>$part) {
        if (($part['type']??null)!=='string') continue;
        $local=stemStudioPrintedNameMode($part['prompt']??null);
        if (!$global && !$local) continue;
        $names=[];
        foreach (['blankanswer','blankalt1','blankalt2'] as $key) {
            $name=stemStudioEvidenceText($part[$key]??null);
            if ($name!=='') $names[mb_strtolower($name)]=true;
        }
        $primary=stemStudioEvidenceText($part['blankanswer']??null);
        if ($primary!=='' && count($names)>1) continue;
        // A conditional direction can apply to just some labels. A teacher
        // can confirm one name for a specific part of this exact diagram.
        // Do not transfer that decision to a changed name, image or prompt.
        $decision=$part['onePrintedName']??null;
        $image=$q['diagram']['id']??$q['figure']??null;
        if ($global!=='choice' && $local!=='choice' && $primary!=='' &&
            is_array($decision) && is_string($image) && $image!=='' &&
            ($decision['image']??null)===$image && ($decision['answer']??null)===$primary &&
            ($decision['prompt']??null)===($part['prompt']??'') &&
            ($decision['directions']??null)===($q['prompt']??'')) continue;
        $missing[]=$i+1;
    }
    return $missing;
}

function stemStudioPrintedNameNotice(array $q): string {
    $names=stemStudioMissingPrintedNames($q);
    if (!$names) return '';
    return ($q['type']??null)==='multipart'?
        sprintf(_('Check the accepted names for part(s) %s. Enter each allowed name as a separate answer or revise the directions.'),implode(', ',$names)):
        _('Enter each allowed name as a separate answer or revise the directions.');
}
