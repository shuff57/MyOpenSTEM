<?php
// A fresh trace may give the reader one written reference per printed
// blank. Use native scoring only for a complete, unambiguous answer whose
// field and key already passed the independent comparison.
require_once __DIR__.'/worksheetnumberforms.php';
require_once __DIR__.'/worksheetquantitygrading.php';
require_once __DIR__.'/worksheetruledlabels.php';
require_once __DIR__.'/worksheetcellgrading.php';

function stemStudioCheckedMathNumber(array $q,int $i): ?string {
    if (count($q['parts'])!==2 || preg_match('/\b(?:estimate\w*|round\w*|work|justify|explain|prove|nearest|'.
        'radians?|temperature|bearings?|lengths?|units?|perimeter|area)\b|π/iu',$q['prompt'])) return null;
    $part=$q['parts'][$i];
    $own=stemStudioNumberFormLine($part['prompt']);
    $key=trim(str_replace('−','-',$part['referenceKey']));
    $other=stemStudioNumberFormLine($q['parts'][1-$i]['prompt']);
    if (preg_match('/^slope[ :=_]*$/iD',$own) && preg_match('/^y[- ]intercept[ :=_]*$/iD',$other) &&
        preg_match('/\b(?:state|find|identify|give|determine) (?:the )?slope and (?:the )?y[- ]intercept\b/i',$q['prompt']) &&
        preg_match('~^(-?)([1-9]\d{0,4})/([1-9]\d{0,4})$~D',$key,$m)) {
        // The number grader accepts an exact terminating decimal, its
        // reduced fraction, and m = ... only for an actual slope field.
        $value=stemStudioNumberFormRatio($m[1],$m[2],$m[3]);
        $form='frac';
    } elseif (isset($q['diagram']['id']) && stemStudioTrianglePair($q['prompt'],$own,$other) &&
        preg_match('/^([a-z]|∠[A-Z]{1,3}) *= *_$/uD',$own,$label)) {
        $name=$label[1];
        if (!preg_match('/^(?:'.preg_quote($name,'/').'\h*=\h*)?([1-9]\d{0,2})\h*(?:°|degrees?)?$/uD',$key,$m))
            return null;
        $value=$m[1];
        $form=str_starts_with($name,'∠')?'angle':'name:'.$name;
        if ($form==='angle' && (int)$value>=180) return null;
    } else return null;
    if ($value===null || !stemStudioLosslessNumber($value)) return null;
    $number=['type'=>'number','number'=>$value,'tolerance'=>'0']+$part;
    unset($number['referenceKey']);
    $q['parts'][$i]=$number;
    $token=stemStudioNumberFormToken($q,$i,$number);
    return in_array($form,explode(';',substr($token,strlen(STEM_STUDIO_NUMBER_FORM))),true)?$value:null;
}

// A single labeled comparison or direct wave reading, with no second
// question, explanation, unit conversion or rounding request.
function stemStudioCheckedWaveBlank(array $q): ?array {
    if (!isset($q['diagram']['id']) || !stemStudioPageConfirmed($q) || !is_string($q['referenceKey']??null)) return null;
    $text=trim(preg_replace('/\s+/u',' ',$q['prompt']));
    $text=preg_replace('/^Use (?:the )?(?:information in the )?graphs? to answer the questions?\. /i','',$text);
    $key=trim($q['referenceKey']);
    $end='\? (?:\[blank\]|___)$';
    $alt=$plural='';
    $quantity=[];
    if (preg_match('/^Which wave(?: below)? (?:has|carries) (?:the |a )?(?:smaller|larger|greater|higher|lower|'.
        'longer|shorter|more|less) (?:amplitude|wavelength|frequency|energy), ([A-Z]) or ([A-Z])'.$end.'/D',$text,$m)) {
        if ($m[1]===$m[2] || !in_array($key,[$m[1],$m[2]],true)) return null;
        $alt='wave '.$key;
    } elseif (preg_match('/^What is the same for waves ([A-Z]) and ([A-Z])(?: below)?: (amplitude|wavelength|frequency), '.
        '(amplitude|wavelength|frequency),? or (amplitude|wavelength|frequency)'.$end.'/D',$text,$m)) {
        $choices=array_slice($m,3);
        $term=strtolower($key);
        if ($m[1]===$m[2] || count(array_unique($choices))!==3 || !in_array($term,$choices,true)) return null;
        // These three printed nouns have fixed forms. Fill the two editable
        // spelling slots without a proposal and a second model comparison.
        $alt='the '.$term;
        $plural=$term==='frequency'?'frequencies':$term.'s';
    } elseif (preg_match('/^(?:How (?:large|long|high)|What) is the (?:amplitude|wavelength) of the wave(?: below| shown)?'.
        $end.'/iD',$text) && stemStudioQuantityKind($key)==='measure' &&
        ($measure=stemStudioQuantityMeasure($key)) && ($unit=stemStudioQuantityUnit($measure[1])) &&
        $unit[0]==='m' && $measure[0][0]>0) {
        $quantity=['quantityAnswer'=>'measure','quantityUnit'=>''];
    } else return null;
    $q['prompt']=str_replace('[blank]','___',$q['prompt']);
    $q['type']='string';
    unset($q['referenceKey']);
    return $q+['blankanswer'=>$key,'blankalt1'=>$alt,'blankalt2'=>$plural]+$quantity;
}

function stemStudioCheckedBlankCandidate(array $q): ?array {
    if (($q['worksheetImport']??null)!==true || empty($q['verified']) || empty($q['answerVerified']) ||
        !empty($q['approved']) || !is_string($q['answerSeal']??null) ||
        array_intersect(array_keys($q),['qid','variants','bestOf','rubric','responseLayout','tableCells','pin','sketch',
            'figure','sourceDetached','sigfigs','units','tolerance','sourcePointsReview','compileHold']) ||
        !in_array($q['sourceWarning']??'',['',_('This image is a source crop. Check for visible answers.'),
            _('Check the section directions against the original page.')],true) ||
        !in_array($q['answerCheck']??null,['fields','blind','reconciled'],true) ||
        $q['answerSeal']!==stemStudioAnswerSeal($q) || stemStudioVerification($q)===null || !stemStudioSourceReady($q)) return null;
    if ($q['type']==='multipart' && $q['answerCheck']==='fields' && stemStudioCheckableFields($q)) {
        $candidate=$q;
        $bank=stemStudioPageConfirmed($q) && stemStudioCellLabelBank($q);
        foreach ($q['parts'] as $i=>$part) {
            if ($part['type']!=='essay') continue;
            if ($bank) {
                $part+=['blankanswer'=>trim($part['referenceKey']),'blankalt1'=>'','blankalt2'=>''];
                $part['type']='string';
            } elseif (($number=stemStudioCheckedMathNumber($q,$i))!==null) {
                $part+=['number'=>$number,'tolerance'=>'0'];
                $part['type']='number';
            } else return null; // Keep the original pair if either written key is ambiguous.
            unset($part['referenceKey']);
            $candidate['parts'][$i]=$part;
        }
        if ($candidate===$q || !stemStudioCheckableFields($candidate)) return null;
    } elseif ($q['type']==='essay' && $q['answerCheck']!=='fields') {
        return stemStudioCheckedWaveBlank($q);
    } else return null;
    return $candidate;
}

// An unchecked transcription and a correct answer to it can agree. Put the
// original, signed card in the normal page audit before changing its scorer.
function stemStudioRequestBlankCheck(array &$q): void {
    if (($q['type']??null)!=='multipart' || !empty($q['sourceWarning']) || isset($q['sourceCheck']) ||
        !stemStudioCheckedBlankCandidate($q)) return;
    $q['sourceWarning']=_('Check the section directions against the original page.');
    stemStudioRecordCheck($q,'fields');
}

function stemStudioFreshCheckedBlanks(array &$q): void {
    if (!stemStudioPageConfirmed($q) || !($candidate=stemStudioCheckedBlankCandidate($q))) return;
    if (($candidate['sourceWarning']??'')===_('Check the section directions against the original page.'))
        unset($candidate['sourceWarning']);
    $candidate['answerSeal']=stemStudioAnswerSeal($candidate);
    stemStudioUpdateVerification($candidate);
    if (empty($candidate['verified'])) return;
    if ($candidate['type']==='multipart' && stemStudioCellLabelBank($candidate) &&
        !StemStudioRuledLabels::placeBank($candidate))
        stemStudioHoldResponseLayout($candidate,_('The writing lines could not be matched confidently. Check each label and arrow before approving.'));
    $q=$candidate;
}
