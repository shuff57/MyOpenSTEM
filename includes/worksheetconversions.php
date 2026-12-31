<?php
// One rounded value, not a request for working, significant figures,
// trailing zeroes or a fraction. Use only positive, finite literals.
const STEM_STUDIO_TO_DECIMAL='Write each as a decimal. Round to the thousandths place.';
const STEM_STUDIO_TO_PERCENT='Write each as a percent. Round to the nearest tenth of a percent.';

function stemStudioRoundedPercentKey(string $text): ?array {
    if (preg_match('/^'.preg_quote(STEM_STUDIO_TO_PERCENT,'/').' ((?:0|[1-9]\d{0,3})(?:\.\d{1,5})?)$/D',$text,$m))
        $percent=true;
    elseif (preg_match('/^'.preg_quote(STEM_STUDIO_TO_DECIMAL,'/').' ((?:0|[1-9]\d{0,3})(?:\.\d{1,4})?)%$/D',$text,$m))
        $percent=false;
    else return null;
    // Scale before rounding. A decimal converted to percent tenths
    // needs 1000 times its value. Percent to thousandths needs 10.
    $literal=explode('.',$m[1]);
    $divisor=10**strlen($literal[1]??'');
    $scaled=(int)implode('',$literal)*($percent?1000:10);
    $rounded=intdiv(2*$scaled+$divisor,2*$divisor);
    $places=$percent?1:3;
    $s=str_pad((string)$rounded,$places+1,'0',STR_PAD_LEFT);
    return ['percent'=>$percent,'number'=>substr($s,0,-$places).'.'.substr($s,-$places)];
}

// Compare the independent page transcription with Poppler's layout.
// Match the exact directions, numbering and values, and use the existing
// independent arithmetic checker on each result. Commit no partial page.
function stemStudioConversionPage(array &$draft,string $layout,int $page): bool {
    if (!str_contains($layout,'Write each as a') || strlen($layout)>32000 ||
        !array_is_list($draft['questions']??[]) || !$draft['questions']) return false;
    $direction=null;
    $needsValue=$footer=false;
    $out=[];
    foreach (preg_split('/\R/u',trim($layout)) as $line) {
        $line=preg_replace('/\h+/u',' ',trim($line));
        if ($line==='') continue;
        if ($footer) return false;
        if (!$direction && (preg_match('/^[\pL -]{1,70} Name_{3,}$/uD',$line) ||
            preg_match('/^Fractions, Decimals, and Percents Date_{3,} Period_{3,}$/D',$line))) continue;
        if (str_starts_with($line,'©') && count($out)===count($draft['questions'])) {
            if (mb_strlen($line)>360 || preg_match('/[%_=]|\b(?:round|show|explain|write|answer|solve|use|work)\b/iu',$line))
                return false;
            $footer=true;
            continue;
        }
        if (in_array($line,[STEM_STUDIO_TO_PERCENT,STEM_STUDIO_TO_DECIMAL],true)) {
            if ($needsValue || $line===$direction) return false;
            $direction=$line;
            $needsValue=true;
            continue;
        }
        if (!$direction || !preg_match('/^\d{1,3}[.)] [0-9.]+%?(?: \d{1,3}[.)] [0-9.]+%?)*$/D',$line)) return false;
        preg_match_all('/(\d{1,3})[.)] ([0-9.]+%?)/',$line,$matches,PREG_SET_ORDER);
        foreach ($matches as [,$label,$value]) {
            $q=$draft['questions'][count($out)]??null;
            $expected=$direction.' '.$value;
            if ($label!==(string)(count($out)+1) || ($q['worksheetImport']??null)!==true ||
                ($q['type']??null)!=='essay' || ($q['sourcePage']??null)!==$page ||
                ($q['title']??null)!==sprintf(_('Page %d'),$page).' · '.$label ||
                !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
                ($q['referenceKey']??'')!=='' || !empty($q['sourceWarning']) || !is_string($q['prompt']??null) ||
                preg_replace('/\s+/u',' ',trim($q['prompt']))!==$expected ||
                array_diff(array_keys($q),['worksheetImport','prompt','title','sourcePage','sourceLabel','type','points',
                    'approved','verification','verified','answerVerified','referenceKey']) ||
                !($key=stemStudioRoundedPercentKey($expected))) return false;
            unset($q['referenceKey']);
            $q['type']='number';
            $q['number']=$key['number'];
            $q['tolerance']='0';
            if (stemStudioVerification($q)!=='Percent conversion') return false;
            stemStudioUpdateVerification($q);
            $out[]=$q;
            $needsValue=false;
        }
    }
    if ($needsValue || !$out || count($out)!==count($draft['questions'])) return false;
    $draft['questions']=$out;
    return true;
}
