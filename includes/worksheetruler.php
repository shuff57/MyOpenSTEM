<?php
// A whole-essay check cannot certify individual cm and mm response fields.
function stemStudioRulerNeedsReview(array $q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' || !is_string($q['prompt']??null)) return false;
    $text=preg_replace('/\s+/u',' ',$q['prompt']);
    return preg_match('/\bmetric ruler\b/i',$text) &&
        preg_match('/\bzero edge to each arrow in both cm and mm\b/i',$text);
}

// Only verify the order and consistency of a supplied key. Never create
// answers from pixel estimates. Accept one horizontal centimetre scale with
// downward arrowheads and exactly one pair of unit labels per reading.
function stemStudioRulerTips(array $diagram): ?array {
    if (($diagram['source']??null)!=='geometry-diagram' || empty($diagram['id']) ||
        isset($diagram['markup']) || !is_string($diagram['params']['diagram']??null)) return null;
    $d=json_decode($diagram['params']['diagram'],true,32);
    foreach (['labels','nodes','scales','segments','paths'] as $k) if (!is_array($d[$k]??null)) return null;
    $scale=$d['scales'][0]??null;
    if (count($d['scales'])!==1 || ($scale['start']??null)!==0 || ($scale['major']??null)!==1 ||
        ($scale['minor']??null)!==0.1 || !is_int($scale['end']??null) || $scale['end']<1 || $scale['end']>100) return null;
    $point=static function($id) use ($d) {
        $p=is_string($id)?($d['nodes'][$id]??null):null;
        return is_int($p[0]??null) && is_int($p[1]??null) && min($p[0],$p[1])>=0 && max($p[0],$p[1])<=10000 ? $p : null;
    };
    $zero=$point($scale['from']??null);
    $end=$point($scale['to']??null);
    if (!$zero || !$end || $zero[1]!==$end[1] || $end[0]<=$zero[0]) return null;
    $span=$end[0]-$zero[0];
    $ticks=10*$scale['end'];
    $units=['cm'=>0,'mm'=>0];
    $numbers=[];
    foreach ($d['labels'] as $label) {
        $text=$label['text']??null;
        if (!is_string($text)) return null;
        if (isset($units[$text])) $units[$text]++;
        elseif (ctype_digit($text)) $numbers[]=(int)$text;
        elseif (!in_array(strtolower($text),['centimeters','metric ruler'],true)) return null;
    }
    if ($numbers!==range(1,$scale['end']) || $units['cm']!==$units['mm'] || $units['cm']<2 || $units['cm']>40) return null;
    $shafts=[];
    foreach ($d['segments'] as $segment) {
        $a=$point($segment['from']??null);
        $b=$point($segment['to']??null);
        if (!$a || !$b) return null;
        if ($a[1]===$b[1]) continue;
        if ($a[0]!==$b[0] || $a[1]>$b[1] || isset($shafts[$segment['to']])) return null;
        $shafts[$segment['to']]=true;
    }
    $tips=[];
    foreach ($d['paths'] as $path) {
        if (!isset($path['fill'])) continue;
        $ids=$path['nodes']??null;
        if (($path['kind']??null)!=='polyline' || !is_array($ids) || !array_is_list($ids) ||
            count($ids)!==4 || $ids[0]!==$ids[3]) return null;
        [$a,$b,$tip]=array_map($point,$ids);
        if (!$a || !$b || !$tip || !isset($shafts[$ids[2]]) || $a[1]!==$b[1] || $tip[1]<=$a[1] ||
            $a[0]>=$tip[0] || $tip[0]>=$b[0] || $tip[1]>$zero[1] || ($zero[1]-$tip[1])*$ticks>$span ||
            $tip[0]<$zero[0] || $tip[0]>$end[0]) return null;
        unset($shafts[$ids[2]]);
        // Express the tip in whole millimetres, with exact halves rounded up.
        $tips[]=intdiv(2*($tip[0]-$zero[0])*$ticks+$span,2*$span);
    }
    if ($shafts || count($tips)!==$units['cm'] || count(array_unique($tips))!==count($tips)) return null;
    sort($tips,SORT_NUMERIC);
    return $tips;
}

function stemStudioRulerRows(array $q): ?array {
    if (!is_array($q['diagram']??null) || !is_string($q['referenceKey']??null) ||
        !is_int($q['points']??null) || $q['points']<1 || $q['points']>9998 ||
        mb_strlen($q['prompt'])>2000 || mb_strlen($q['referenceKey'])>2000) return null;
    $prompt=preg_replace('/\s+/u',' ',trim($q['prompt']));
    if (!preg_match('/\bclosest millimeter marking\./i',$prompt) ||
        !preg_match('/\bhalfway in between two marks, use the next highest millimeter mark\./i',$prompt) ||
        !preg_match('/\bwrite the length from the zero edge to each arrow in both cm and mm\.(?: Check your answers below\.)?$/iD',$prompt) ||
        preg_match('/\b(?:only|except|skip|optional|choose any|explain|estimate|ignore|exclude|not|show|bonus)\b|\d|_{2,}|\[blank\]/i',$prompt)) return null;
    $tips=stemStudioRulerTips($q['diagram']);
    $key=preg_split('/\R/u',trim($q['referenceKey']));
    if (!$tips || trim(array_shift($key))!=='Left to right:' || count($tips)!==count($key)) return null;
    $rows=[[_('Arrow from left'),'cm','mm']];
    foreach ($tips as $i=>$mm) {
        if (!preg_match('/^'.($i+1).'\.\h+((?:0|[1-9]\d{0,2})\.\d) cm;\h+((?:0|[1-9]\d{0,3})) mm$/uD',trim($key[$i]),$m) ||
            (int)str_replace('.','',$m[1])!==$mm || (int)$m[2]!==$mm) return null;
        $rows[]=[(string)($i+1),['answer'=>$m[1].' cm'],['answer'=>$m[2].' mm']];
    }
    return $rows;
}

function stemStudioRecoverRuler(array &$q): bool {
    if (!stemStudioRulerNeedsReview($q) || !empty($q['approved']) ||
        array_intersect_key($q,array_flip(['variants','rubric','parts','pin','table','tableCells','bestOf','qid',
            'figure','blankanswer','blankalt1','blankalt2','number','expression','equation','hintNotes','units','tolerance','sigfigs']))) return false;
    foreach (array_keys($q) as $field) if (preg_match('/^(?:correct|wrong)\d*$/D',$field)) return false;
    $rows=stemStudioRulerRows($q);
    if ($rows) {
        $q['type']='table';
        $q['table']=['rows'=>$rows,'exact'=>true];
        unset($q['referenceKey']);
    }
    $notice=$rows ? _('Compare each arrow with the original ruler from left to right. Verify both measurements and the rounding before assigning.') :
        _('The arrow positions and paired cm and mm answers could not be matched safely. Check the original ruler and the key.');
    if (!str_contains($q['sourceWarning']??'',$notice))
        $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$notice);
    unset($q['answerCheck'],$q['answerSeal'],$q['sourceCheck']);
    stemStudioUpdateVerification($q);
    return $rows!==null;
}
