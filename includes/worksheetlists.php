<?php
// An answer check on a single written question does not establish that
// students can answer every printed blank.
function stemStudioListNeedsReview(array $q): bool {
    if (empty($q['worksheetImport']) || ($q['type']??'')!=='essay' ||
        !is_string($q['prompt']??null) || preg_match_all('/_{2,}|\[blank\]/iu',$q['prompt'])<2) return false;
    return (bool)preg_match('/(?:\AConvert the following(?: to [A-Za-zµ]+)?\h*:\h*\R|\bfill in the missing charges\b)/iu',trim($q['prompt'])) ||
        // Other wordings belong here only when every key is proved. A failed
        // proof leaves the list to the ordinary labelled-blank splitter.
        (is_string($q['referenceKey']??null) && stemStudioConversionList($q['prompt'],$q['referenceKey'])!==null);
}

// Directions that ask to convert, followed only by "quantity = ___ [unit]"
// items, one or several to a line. Return [directions, [[given, unit], ...]].
function stemStudioConversionItems(string $prompt): ?array {
    $directions=$items=[];
    foreach (preg_split('/\R/u',trim($prompt)) as $line) {
        $line=trim($line);
        if ($line==='') continue;
        if (!preg_match('/_{2,}|\[blank\]/iu',$line)) {
            if ($items) return null;
            $directions[]=$line;
            continue;
        }
        $count=preg_match_all('/\G((?:\d{1,3}(?: \d{3})+|\d+)(?:\.\d+)?\h+[A-Za-zµ]+)\h*=\h*(?:_{2,}|\[blank\])(?:\h*([A-Za-zµ]+))?\h*(?:[;,]\h*)?/u',
            $line,$found,PREG_SET_ORDER);
        if (!$count || implode('',array_column($found,0))!==$line) return null;
        foreach ($found as $m) $items[]=[$m[1],$m[2]??''];
    }
    $directions=implode("\n",$directions);
    if (count($items)<2 || count($items)>40 || !preg_match('/\bconvert\b/iu',$directions) ||
        preg_match('/\b(?:choose|select|circle|pick|any|only|either|optional|bonus|credit|points?|marks?|show|explain|work|'.
            'round|significant|scientific)\b/iu',$directions)) return null;
    return [$directions,$items];
}

// For each conversion the given and the supplied answer must describe
// the same decimal quantity. No floating-point comparison or rounding.
function stemStudioConversionValue(string $text): ?array {
    if (!preg_match('/^((?:\d{1,3}(?: \d{3})+|\d+)(?:\.\d+)?)\h+(([GMkhdcmµ]?)([mLgJsB]))$/uD',$text,$m)) return null;
    $prefix=['G'=>9,'M'=>6,'k'=>3,'h'=>2,'d'=>-1,'c'=>-2,'m'=>-3,'µ'=>-6,''=>0];
    $number=str_replace(' ','',$m[1]);
    if (strlen($number)>18 || ($m[4]==='B' && !in_array($m[3],['','k','M','G'],true))) return null;
    $digits=ltrim(str_replace('.','',$number),'0');
    $mantissa=rtrim($digits,'0');
    if ($mantissa==='' || strlen($mantissa)>14) return null;
    $exp=$prefix[$m[3]]-strlen(explode('.',$number,2)[1]??'')+strlen($digits)-strlen($mantissa);
    return ['quantity'=>[$m[4],$mantissa,$exp],'unit'=>$m[2],'number'=>$number];
}

function stemStudioConversionList(string $prompt,string $key): ?array {
    $list=stemStudioConversionItems($prompt);
    if (!$list) return null;
    [$direction,$items]=$list;
    $target=preg_match('/\bto ([GMkhdcmµ]?[mLgJsB])\h*(?:[.:]|$)/mu',$direction,$heading)?$heading[1]:'';
    $keys=preg_split('/(?:\h*;\h*|\R)/u',trim($key));
    if (count($keys)!==count($items)) return null;
    $rows=[['Given','Converted value']];
    $bytes=false;
    foreach ($items as $i=>[$quantity,$printed]) {
        $line=rtrim(trim($keys[$i]),'.');
        // A key may repeat its given before the answer, never another one.
        if (str_starts_with($line,$quantity)) $line=preg_replace('/^'.preg_quote($quantity,'/').'\h*=\h*/u','',$line);
        $given=stemStudioConversionValue($quantity);
        $answer=stemStudioConversionValue($line);
        if (!$answer || !$given || $answer['quantity']!==$given['quantity'] ||
            ($target ?: $printed)!==$answer['unit'] || ($printed!=='' && $printed!==$answer['unit']) ||
            $given['unit']===$answer['unit']) return null;
        $bytes=$bytes || $given['quantity'][0]==='B';
        $rows[]=[$quantity,['answer'=>$answer['number'].' '.$answer['unit']]];
    }
    $warning=_('Review the measurements and units. These conversions use exact decimal values. Check the share of points for each row.');
    if ($bytes) $warning.=' '._('Confirm that the worksheet uses decimal byte prefixes (1 kB = 1000 B).');
    return [$direction,['rows'=>$rows,'exact'=>true],$warning];
}

function stemStudioChargeList(string $prompt,string $key): ?array {
    // Separate the directions and any completed example from the list.
    if (!preg_match('/\A(.*?\bFill in the missing charges\.(?:\h+The first one has been done for you\.)?)\h*\R(.+)\z/isu',trim($prompt),$m)) return null;
    $directions=$m[1];
    $list=$m[2];
    if (preg_match('/_{2,}|\[blank\]|\b(?:choose|optional|bonus|only answer|any (?:two|three|four|five|six|[0-9]+)|points?|marks?)\b/iu',$directions)) return null;
    if (preg_match('/^([A-Z][A-Za-z₀-₉]*)_([¹²³⁴⁵⁶⁷⁸⁹]?[⁺⁻])_\h+/u',$list,$example)) {
        $directions.="\n".$example[1].$example[2];
        $list=substr($list,strlen($example[0]));
    } elseif (str_contains($directions,'first one has been done')) return null;
    $items=preg_split('/\s+/u',trim($list));
    $keys=preg_split('/(?:\h*;\h*|\R)/u',trim($key));
    if (count($items)!==count($keys) || count($keys)<2 || count($keys)>40) return null;
    $rows=[['Ion','Charge']];
    $seen=[];
    foreach ($items as $i=>$token) {
        if (!preg_match('/^((?:[A-Z][a-z]?[₀-₉]*){1,12})(?:_{2,}|\[blank\])$/uD',$token,$ion) ||
            isset($seen[$ion[1]]) || !preg_match('/^'.preg_quote($ion[1],'/').'([¹²³⁴⁵⁶⁷⁸⁹]?)([⁺⁻])$/uD',trim($keys[$i]),$charge)) return null;
        $seen[$ion[1]]=true;
        $rows[]=[$ion[1],['answer'=>($charge[1]?:'¹').$charge[2]]];
    }
    $warning=_('Check every ion and charge against the worksheet, including the sign. Check the share of points for each row.');
    if (isset($seen['NO₄'])) $warning.=' '._('Check the printed NO₄ formula and the intended ion with the teacher before approving.');
    return [$directions,['rows'=>$rows],$warning];
}

function stemStudioRecoverList(array &$q): void {
    if (!stemStudioListNeedsReview($q) || !empty($q['approved'])) return;
    $result=null;
    if (is_string($q['referenceKey']??null) && is_string($q['sourceWarning']??'') &&
        mb_strlen($q['prompt'])<=2000 && mb_strlen($q['referenceKey'])<=4000 && is_int($q['points']??null) && $q['points']>0 && $q['points']<=9998 &&
        !array_diff(array_keys($q),['worksheetImport','type','title','prompt','points','referenceKey',
            'sourceLabel','sourcePage','sourceWarning','sourceCheck','answerSeal','answerCheck','approved',
            'verified','answerVerified','verification']) &&
        (!isset($q['answerSeal']) || $q['answerSeal']===stemStudioAnswerSeal($q))) {
        $result=stemStudioConversionList($q['prompt'],$q['referenceKey']) ?? stemStudioChargeList($q['prompt'],$q['referenceKey']);
    }
    if ($result) {
        [$q['prompt'],$q['table'],$warning]=$result;
        $q['type']='table';
        unset($q['referenceKey'],$q['answerSeal'],$q['answerCheck'],$q['sourceCheck']);
    } else $warning=_('Several blanks share one answer. Check the order, symbols and units before separating the responses.');
    if (!str_contains($q['sourceWarning']??'',$warning)) $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
    stemStudioUpdateVerification($q);
}
