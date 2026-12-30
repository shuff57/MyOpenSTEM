<?php
// A single essay check cannot validate several diagram labels, two separate
// rankings, or both a term and an open-ended example. Keep old checks held.
function stemStudioWavesNeedsReview(array $q): bool {
    if (($q['worksheetImport']??false)!==true) return false;
    if (($q['type']??'')==='multipart') return ($q['waveParts']??false)===true;
    if (($q['type']??'')!=='essay' || !is_string($q['prompt']??null)) return false;
    $text=$q['prompt'];
    if (!preg_match('/_{2,}|\[blank\]/i',$text)) return false;
    return (preg_match('/\bparts of (?:a|the) wave\b/i',$text) && preg_match('/\b(?:amplitude|wavelength|crest|trough)\b/i',$text)) ||
        (preg_match('/\bwavelengths?\b/i',$text) && preg_match('/\bamplitudes?\b/i',$text) &&
            preg_match('/\b(?:order|rank|longest|shortest)\b/i',$text)) ||
        (preg_match('/\bcompression(?:al)?\s+waves?\b/i',$text) && preg_match('/\bexamples?\b/i',$text));
}

function stemStudioRecoverWaves(array &$q): bool {
    if (($q['type']??'')!=='essay' || !stemStudioWavesNeedsReview($q) || !empty($q['approved']) ||
        ($q['parts']??[])!==[] || array_intersect_key($q,array_flip(['variants','rubric','pin','table',
            'tableCells','bestOf','qid','figure','blankanswer','blankalt1','blankalt2','number','expression',
            'equation','hintNotes','units','tolerance','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $fields=null;
    if (is_int($q['points']??null) && $q['points']>=1 && $q['points']<=9998 &&
        mb_strlen($q['prompt'])<=2000 && is_string($q['referenceKey']??null) && mb_strlen($q['referenceKey'])<=2000)
        $fields=stemStudioWaveFields($q);
    $notice=_('This wave question still has one response. Compare each requested answer with the worksheet and key before assigning.');
    if ($fields!==null) {
        [$q['prompt'],$parts,$notice]=$fields;
        $count=count($parts);
        $cents=100*$q['points'];
        foreach ($parts as $i=>$part) $parts[$i]['points']=(intdiv($cents,$count)+($i<$cents%$count?1:0))/100;
        $q['type']='multipart';
        $q['waveParts']=true;
        $q['parts']=$parts;
    }
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $fields!==null;
}

// All three layouts refer to an illustration. Use only explicit keys and
// preserve the existing drawing for the teacher to compare with each answer.
function stemStudioWaveFields(array $q): ?array {
    $image=$q['diagram']??null;
    if (!is_array($image) || ($image['kind']??'static-image')!=='static-image' ||
        isset($image['source']) || isset($image['params']) ||
        !is_string($image['id']??null) || trim($image['id'])==='') return null;
    $lines=static fn(string $text)=>array_map(fn($line)=>preg_replace('/\h+/u',' ',trim($line)),
        preg_split('/\R+/u',trim($text)));
    $prompt=$lines($q['prompt']);
    $key=$lines($q['referenceKey']);
    $intro=array_shift($prompt);
    $parts=$answers=[];
    $gap='(?:_{2,}|\[blank\])';
    if (count($prompt)===5 && count($key)===5 &&
        preg_match('/^(?:in|using) the diagram(?: below)?,? (?:identify|label) the parts of (?:a|the) wave'.
            '(?: (?:by )?using the (?:provided )?definitions)?[.:]?$/iD',$intro)) {
        $term='(crest|trough|line of origin|wavelength|amplitude)';
        foreach ($key as $line) {
            if (!preg_match('/^'.$term.' ?: ?([1-5])$/iD',$line,$m) ||
                isset($answers[strtolower($m[1])]) || in_array($m[2],$answers,true)) return null;
            $answers[strtolower($m[1])]=$m[2];
        }
        foreach ($prompt as $line) {
            if (!preg_match('/^# ?'.$gap.' ?= ?'.$term.' ((?:the|signifies|indicates|a) [a-z ,\-]{2,150})\.?$/iD',$line,$m)) return null;
            $name=strtolower($m[1]);
            if (!isset($answers[$name])) return null;
            $parts[]=['type'=>'string','prompt'=>sprintf(_('%s — %s. Diagram number: ___'),ucfirst($m[1]),$m[2]),
                'blankanswer'=>$answers[$name]];
            unset($answers[$name]);
        }
        return [preg_replace('/ diagram below\b/i',' diagram',$intro),$parts,
            _('Compare each numbered wave label with the diagram and review its points before assigning.')];
    }
    if (count($prompt)===2 && count($key)===2 &&
        preg_match('/^(?:list|rank) the (?:following )?waves in order of increasing wavelength and (?:increasing )?amplitude[.:]?$/iD',$intro)) {
        // Require the same explicit direction in the instructions, each row
        // and the key. Each answer must use A through D exactly once.
        foreach ($key as $line) {
            if (!preg_match('/^(wavelength|amplitude), shortest to longest: ([A-D](?:, ?[A-D]){3})$/iD',$line,$m) ||
                isset($answers[strtolower($m[1])])) return null;
            $letters=strtoupper(str_replace([',',' '],'',$m[2]));
            if (count(array_unique(str_split($letters)))!==4) return null;
            $answers[strtolower($m[1])]=$letters;
        }
        foreach ($prompt as $line) {
            if (!preg_match('/^(wavelength|amplitude): shortest(?: '.$gap.'){4} longest$/iD',$line,$m)) return null;
            $name=strtolower($m[1]);
            if (!isset($answers[$name])) return null;
            $letters=str_split($answers[$name]);
            $parts[]=['type'=>'string','prompt'=>sprintf(_('%s, shortest to longest: ___'),$m[1]),
                'blankanswer'=>$answers[$name],'blankalt1'=>implode(' ',$letters),'blankalt2'=>implode(', ',$letters)];
            unset($answers[$name]);
        }
        return [$intro.' '._('Enter four letters together for each order.'),
            $parts,_('Check both orders against the diagram, including any ties. Review the accepted formats and points.')];
    }
    if (count($prompt)===1 && count($key)===1 &&
        preg_match('/^the wave (?:depicted|shown) below is a compression wave, also (?:known as|called) a '.$gap.' wave\.$/iD',$intro) &&
        preg_match('/^((?:give|name) one example of a compression wave): '.$gap.'$/iD',$prompt[0],$example) &&
        preg_match('/^(longitudinal) wave\. Example: ([a-z][a-z \x27\-]{2,100}\.?)$/iD',$key[0],$m)) {
        // The example is a reference for the teacher, never the only
        // acceptable student response. The printed blank omits "wave".
        $parts[]=['type'=>'string','prompt'=>_('The compression wave in the diagram is also known as a ___ wave.'),
            'blankanswer'=>strtolower($m[1])];
        $parts[]=['type'=>'essay','prompt'=>$example[1].'.','referenceKey'=>$m[2],
            'rubric'=>_('Gives a valid example of a compression wave | 1')];
        return [_('Use the wave diagram to answer both parts.'),$parts,
            _('Check the wave term and points. Grade the example by hand and accept other valid examples.')];
    }
    return null;
}
