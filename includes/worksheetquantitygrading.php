<?php
// Automatic grading for a short measured answer: a clock time, a duration,
// an angle, or a number with its unit. Both the key and the response must be
// one complete quantity. Anything else earns nothing, and an import keeps
// the written reference.
require_once __DIR__.'/worksheetlocalfields.php';
require_once __DIR__.'/worksheetprecision.php';

function stemStudioQuantityText(string $text): string {
    if (strlen($text)>100 || !mb_check_encoding($text,'UTF-8')) return '';
    $text=strtr(trim($text),['−'=>'-',"\u{00A0}"=>' ',"\u{202F}"=>' ',"\u{2009}"=>' ','’'=>"'",'º'=>'°','˚'=>'°']);
    $text=preg_replace('/\b([ap])\.\h?m\b\.?/iu','$1m',$text);
    $text=preg_replace('/(?<=[\p{L}°\d½¼¾²³])[.]$/u','',$text);
    return trim(preg_replace('/\s+/u',' ',$text)??'');
}

// Exact value of one printed number: decimal, grouped, fraction or mixed.
function stemStudioQuantityNumber(string $text): ?array {
    $text=trim($text);
    $halves=['½'=>[1,2],'¼'=>[1,4],'¾'=>[3,4]];
    if (preg_match('/^(\d{1,6})?\h?([½¼¾])$/uD',$text,$m)) {
        [$n,$d]=$halves[$m[2]];
        return [(int)$m[1]*$d+$n,$d];
    }
    if (preg_match('~^(?:(\d{1,6}) )?(\d{1,4})\h?/\h?([1-9]\d{0,3})$~D',$text,$m))
        return [(int)$m[1]*(int)$m[3]+(int)$m[2],(int)$m[3]];
    if (preg_match('/^-?[1-9]\d{0,2}(?:,\d{3}){1,2}(?:\.\d{1,6})?$/D',$text)) $text=str_replace(',','',$text);
    if (!preg_match('/^(-?)(\d{0,9})(?:\.(\d{1,6}))?$/D',$text,$m) || $m[2].($m[3]??'')==='') return null;
    $places=strlen($m[3]??'');
    $n=(int)($m[2].($m[3]??''));
    return [$m[1]==='-'?-$n:$n,10**$places];
}

// Minutes after midnight, or only a position on a 12-hour dial when the
// writer did not say which half of the day.
function stemStudioQuantityTime(string $text): ?array {
    $text=strtolower(stemStudioQuantityText($text));
    if (preg_match('/^(?:12 )?(?:noon|midday)$/D',$text)) return ['day'=>720,'dial'=>0];
    if (preg_match('/^(?:12 )?midnight$/D',$text)) return ['day'=>0,'dial'=>0];
    if (!preg_match('/^(\d{1,2})(?:[:.h]([0-5]\d))?(?: ?o\'?clock)?(?: ?(am|pm))?$/D',$text,$m)) return null;
    $hour=(int)$m[1];
    $minute=(int)($m[2]??0);
    $half=$m[3]??'';
    $written=($m[2]??'')!=='' || str_contains($text,'clock') || $half!=='';
    if (!$written || $hour>23 || ($half!=='' && ($hour<1 || $hour>12))) return null;
    $day=null;
    if ($half!=='') $day=($hour%12+($half==='pm'?12:0))*60+$minute;
    // 14:00 and 07:30 are 24-hour readings. A plain 9:00 is not.
    elseif ($hour>12 || $hour===0 || (strlen($m[1])===2 && $m[1][0]==='0')) $day=$hour*60+$minute;
    return ['day'=>$day,'dial'=>($hour%12)*60+$minute];
}

// Total seconds. Units run from large to small and appear once each.
function stemStudioQuantityDuration(string $text): ?array {
    $text=strtolower(stemStudioQuantityText($text));
    $phrases=['half an hour'=>[1800,1],'a half hour'=>[1800,1],'a quarter of an hour'=>[900,1],
        'quarter of an hour'=>[900,1],'an hour'=>[3600,1],'one hour'=>[3600,1],'an hour and a half'=>[5400,1]];
    if (isset($phrases[$text])) return $phrases[$text];
    if (preg_match('/^(\d{1,3}) ?h(?:(?:ou)?rs?)? ?([0-5]?\d)$/D',$text,$m))
        return [(int)$m[1]*3600+(int)$m[2]*60,1];
    $number='(?:\d{1,6} \d{1,4}\/\d{1,4}|\d{1,6}\/\d{1,4}|\d{0,6} ?[½¼¾]|\d{1,9}(?:\.\d{1,6})?|\.\d{1,6})';
    $unit='(weeks?|days?|hours?|hrs?|h|minutes?|mins?|m|seconds?|secs?|s)';
    if (!preg_match_all('/\G(?:(?: |, | and |, and )(?=\d))?('.$number.') ?'.$unit.'(?![a-z])/u',$text,$terms,PREG_SET_ORDER) ||
        implode('',array_column($terms,0))!==$text) return null;
    $total=[0,1];
    $last=PHP_INT_MAX;
    foreach ($terms as $i=>$term) {
        // "m" is a metre unless hours come first.
        if ($term[2]==='m' && (!$i || $last!==3600)) return null;
        $size=match ($term[2][0]) {'w'=>604800,'d'=>86400,'h'=>3600,'m'=>60,'s'=>1};
        $value=stemStudioQuantityNumber($term[1]);
        if (!$value || $size>=$last || ($i && $value[0]*$size>=$last*$value[1])) return null;
        $last=$size;
        $total=[$total[0]*$value[1]+$value[0]*$size*$total[1],$total[1]*$value[1]];
        // Reduce here. The student scorer loads no verification helpers.
        for ([$x,$y]=[abs($total[0]),$total[1]];$y;) [$x,$y]=[$y,$x%$y];
        if ($x>1) $total=[intdiv($total[0],$x),intdiv($total[1],$x)];
        if (abs($total[0])>1000000000000 || $total[1]>1000000000) return null;
    }
    return $total;
}

// A unit of anything except time, using the same names and prefixes as the
// independent comparison: [base, power of ten, numerator, denominator].
function stemStudioQuantityUnit(string $text): ?array {
    $text=trim(preg_replace(['/\bmiles? (?:per|an) hour\b/i','/\bkilomet(?:er|re)s? (?:per|an) hour\b/i',
        '/\bmet(?:er|re)s? per second\b/i'],['mph','km/h','m/s'],$text));
    $text=['mph'=>'mi/h','kph'=>'km/h','kmh'=>'km/h','kmph'=>'km/h'][strtolower($text)]??$text;
    // "m/s/s" divides by seconds twice.
    $text=preg_replace('~^([\p{L}]+)\h?/\h?s\h?/\h?s$~uD','$1/s^2',$text)??$text;
    if ($text==='') return null;
    $unit=stemStudioFieldUnit($text);
    return !$unit || in_array($unit[0],['s','day','week','month','year'],true) ? null : $unit;
}

// "sq cm", "square meters" and "meters squared" as their symbols, cm² and m².
// Used on what a student typed, so which keys grade themselves is unchanged.
function stemStudioQuantityPowerWords(string $unit): string {
    if (preg_match('/^(sq|square|cu|cubic)(?:\.\h*|\h+)(\pL+)\.?$/iuD',$unit,$m)) [$word,$base]=[$m[1],$m[2]];
    elseif (preg_match('/^(\pL+)\h+(squared|cubed)$/iuD',$unit,$m)) [$base,$word]=[$m[1],$m[2]];
    else return $unit;
    require_once __DIR__.'/worksheetprintedunit.php';
    [$symbol,$known]=stemStudioUnitSymbol($base);
    return $known ? $symbol.(strtolower($word[0])==='c'?'³':'²') : $unit;
}

// [exact number, unit text]. The unit can be empty.
function stemStudioQuantityMeasure(string $text): ?array {
    $text=stemStudioQuantityText($text);
    $number='(-?(?:\d{1,6} \d{1,4}\/\d{1,4}|\d{1,6}\/\d{1,4}|\d{1,3}(?:,\d{3}){1,2}(?:\.\d{1,6})?|'.
        '\d{0,6} ?[½¼¾]|\d{1,9}(?:\.\d{1,6})?|\.\d{1,6}))';
    if (preg_match('/^([$€£]) ?'.$number.'$/uD',$text,$m)) [$value,$unit]=[$m[2],$m[1]];
    elseif (preg_match('/^'.$number.' ?([^\d\s,=+~<>≈±][^=+~<>≈±,]{0,30})?$/uD',$text,$m)) [$value,$unit]=[$m[1],trim($m[2]??'')];
    else return null;
    $value=stemStudioQuantityNumber($value);
    return $value ? [$value,$unit] : null;
}

function stemStudioQuantityAngle(string $text): ?array {
    if (!preg_match('/^(\d{1,3}(?:\.\d{1,4})?) ?(°|degrees?|deg)?$/iuD',stemStudioQuantityText($text),$m)) return null;
    return [stemStudioQuantityNumber($m[1]),($m[2]??'')===''?'':'°'];
}

// Which kind of answer a key is. A bare number is never one of these.
function stemStudioQuantityKind(string $key): ?string {
    $time=stemStudioQuantityTime($key);
    if ($time && $time['day']===null) return null;
    // "14.50" and "0.45" are decimals unless something says clock.
    if ($time) return preg_match('/[:h]|[ap]m|noon|midnight|midday|clock/i',stemStudioQuantityText($key))
        ? 'time' : null;
    // "1970s" names a decade.
    if (preg_match('/^(?:1[5-9]|20)\d0s$/D',stemStudioQuantityText($key))) return null;
    $angle=stemStudioQuantityAngle($key);
    if ($angle && $angle[1]!=='') return 'angle';
    if (stemStudioQuantityDuration($key)) return 'duration';
    $measure=stemStudioQuantityMeasure($key);
    return $measure && stemStudioQuantityUnit($measure[1]) ? 'measure' : null;
}

function stemStudioQuantitySame(array $a,array $b): bool {
    return $a[0]*$b[1]===$b[0]*$a[1];
}

// One duration term written in the named unit.
function stemStudioQuantityInUnit(string $text,string $unit): bool {
    if (!preg_match('/^[\d .\/½¼¾]+?\h?([a-z]+)$/uD',strtolower(stemStudioQuantityText($text)),$m)) return false;
    $size=stemStudioQuantityDuration('1 '.$m[1]);
    return $size!==null && $size===stemStudioQuantityDuration('1 '.$unit);
}

// $unit is a unit the worksheet already states. Students may then leave it
// out, and may not convert the value into a different unit silently.
// $bare: the question does not ask for units, so the key's number alone is
// right. $near: the key was read off a graph or rounded, so it takes the
// closeness an imported number field has by default.
function stemStudioQuantityMatches(string $response,string $key,string $kind,string $unit='',
    bool $bare=false,bool $near=false): bool {
    if ($kind==='time') {
        $want=stemStudioQuantityTime($key);
        $got=stemStudioQuantityTime($response);
        if (!$want || $want['day']===null || !$got) return false;
        return $got['day']===null ? $got['dial']===$want['dial'] : $got['day']===$want['day'];
    }
    if ($kind==='angle') {
        $want=stemStudioQuantityAngle($key);
        $got=stemStudioQuantityAngle($response);
        return $want && $got && stemStudioQuantitySame($want[0],$got[0]);
    }
    if ($kind==='duration') {
        $want=stemStudioQuantityDuration($key);
        $got=stemStudioQuantityDuration($response);
        if (!$want) return false;
        // A unit named by the question fixes the written unit, so a
        // conversion cannot be answered by repeating the given value.
        if ($got && $unit!=='') return stemStudioQuantityInUnit($response,$unit) &&
            stemStudioQuantitySame($want,$got);
        if ($got) return stemStudioQuantitySame($want,$got);
        if ($unit==='') {
            // Only a key of one number and one unit fixes what a bare number counts.
            if (!$bare || !preg_match('~^(\d[\d.,/ ½¼¾]*?|\.\d+|[½¼¾])\h?[a-z]+$~uD',
                    strtolower(stemStudioQuantityText($key)),$m) || !($printed=stemStudioQuantityNumber($m[1]))) return false;
            $given=stemStudioQuantityNumber(stemStudioQuantityText($response));
            return $given && stemStudioQuantitySame($printed,$given);
        }
        $given=stemStudioQuantityNumber(stemStudioQuantityText($response));
        $one=$given?stemStudioQuantityDuration('1 '.$unit):null;
        return $one && stemStudioQuantitySame($want,[$given[0]*$one[0],$given[1]*$one[1]]);
    }
    if ($kind!=='measure') return false;
    $want=stemStudioQuantityMeasure($key);
    if (!$want || !($target=stemStudioQuantityUnit($want[1]))) return false;
    if ($bare && !$want[0][0])
        $response=preg_replace('/^zero(?=$| )/iu','0',stemStudioQuantityText($response));
    $got=stemStudioQuantityMeasure($response);
    if (!$got) return false;
    $close=static fn(array $a,array $b): bool => $near && $b[0] &&
        abs($a[0]/$a[1]-$b[0]/$b[1])<=0.0015*abs($b[0]/$b[1]);
    if ($bare && $unit==='' && $got[1]==='')
        return stemStudioQuantitySame($got[0],$want[0]) || $close($got[0],$want[0]);
    $given=$got[1]===''?$unit:stemStudioQuantityPowerWords($got[1]);
    if ($given==='' || !($actual=stemStudioQuantityUnit($given)) || $actual[0]!==$target[0]) return false;
    // A unit named by the question fixes the scale as well.
    if ($unit!=='' && stemStudioQuantityUnit($unit)!==$actual) return false;
    $decimal=static function (array $value): ?array {
        // Cross-multiplication keeps fractions exact.
        return abs($value[0])>1000000000 || $value[1]>1000000000 ? null : $value;
    };
    if (!($a=$decimal($want[0])) || !($b=$decimal($got[0]))) return false;
    if ($actual===$target && $close($b,$a)) return true;
    return stemStudioFieldMagnitude((string)$a[0],$b[1]*$target[2]*$actual[3],$target[1])===
        stemStudioFieldMagnitude((string)$b[0],$a[1]*$actual[2]*$target[3],$actual[1]);
}

// The unit a worksheet states for this answer, if any.
function stemStudioQuantityStatedUnit(string $prompt,string $kind): string {
    if ($kind!=='measure' && $kind!=='duration') return '';
    $unit=stemStudioPrintedUnit($prompt)??stemStudioDestinationUnit(
        preg_replace('/\h*(?:_{2,}|\[blank\])\h*[.!?]?\h*$/iuD','',$prompt));
    if ($unit===null && preg_match('/\bhow\h+many\h+(\pL+)\b/iu',$prompt,$m)) $unit=$m[1];
    if (!is_string($unit) || $unit==='') return '';
    return ($kind==='duration' ? (bool)stemStudioQuantityDuration('1 '.$unit) : (bool)stemStudioQuantityUnit($unit)) ? $unit : '';
}

// The result a reader states, never a number picked out of its working.
function stemStudioQuantityClaim(string $report): string {
    $report=trim($report);
    if (preg_match_all('/^\h*(?:\*\*)?Final answer:(?:\*\*)?\h*(.+?)\h*$/imu',$report,$m))
        $report=end($m[1]);
    return stemStudioReportedField($report);
}

// Wording that asks for more than one exact quantity, or states a unit or
// notation rule that the scorer does not enforce.
function stemStudioQuantityQualified(string $prompt): bool {
    return stemStudioRequestsWork($prompt) || (bool)preg_match(
        '/\b(?:explain|justify|why|how do you know|reasons? for|prove|estimate[ds]?|approximat\w*|round(?:ed|ing)?|'.
        'nearest|roughly|about how|between|at least|at most|possible|tolerance|accept (?:answers? )?within|units?|format|in the form|hh:mm|show (?:that|how|why|your)|(?:12|24)[- ]?hour)\b/iu',$prompt);
}

// The words around a key must ask for that kind of quantity. A key can
// look like one and mean something else: "2m" in algebra, "15:20" as a
// ratio, "20 degrees" on a thermometer.
function stemStudioQuantityAsked(string $prompt,string $key,string $kind,string $unit): bool {
    $key=stemStudioQuantityText($key);
    if ($kind==='time') return preg_match('/\b(?:am|pm|noon|midnight|midday)\b|\d ?[ap]m$/i',$key) ||
        (preg_match('/\b(?:time|when|clock)\b/iu',$prompt) && !preg_match('/\bratio\b/iu',$prompt));
    if ($kind==='angle') return preg_match('/\bangles?\b|∠|\bbearings?\b/iu',$prompt) &&
        !preg_match('/\bradians?\b|π|\btemperature\b|°\h?[CF]\b|\b(?:celsius|fahrenheit)\b/iu',$prompt);
    if (preg_match('/\b(?:simplif\w*|expand|factori[sz]\w*|expressions?|algebra\w*|like terms|formula|solve|in terms of|ratio)\b/iu',
        $prompt)) return false;
    // A letter glued to the number can be a variable the question defines.
    if (preg_match('/\d([a-z])$/D',$key,$m) &&
        preg_match('/(?<![\p{L}\d])(?<!\d )'.$m[1].'(?!\p{L})/u',$prompt)) return false;
    if ($unit!=='') return true;
    // Without a named unit any equal quantity is accepted, including the
    // one a conversion question starts from.
    if (preg_match('/\b(?:convert|change|express|rewrite|equivalent|(?:write|give)\b[^.?!]{0,40}\b(?:in|as))\b/iu',$prompt))
        return false;
    return (bool)preg_match('/\b(?:how (?:far|long|much|fast|heavy|tall|high|wide|deep|old)|distance|length|height|width|'.
        'depth|speed|velocity|acceleration|mass|weight|area|volume|capacity|perimeter|circumference|radius|diameter|'.
        'temperature|time|duration|force|voltage|current|resistance|power|energy|pressure|frequency|density|cost|price)\b/iu',
        $prompt);
}

// Whether the worksheet itself asks the student to write the unit. A course
// heading such as "Unit 6" is not such a request.
function stemStudioQuantityWantsUnits(string $text): bool {
    require_once __DIR__.'/worksheetresponseplan.php';
    return !in_array(stemStudioUnitInstruction($text,$remaining,false),['','optional'],true) ||
        preg_match('/\bunits\b|\bunit\b(?!\h*(?:\d|[IVX]+\b|:|review\b|test\b))|(?-i:\bSI\b)|'.
            '\blabel(?:s|ed|led)?\b[^.?!\n]{0,30}\b(?:answers?|values?|results?)\b|'.
            '\b(?:answers?|values?|results?)\b[^.?!\n]{0,30}\blabel(?:s|ed|led)?\b/iu',$text)===1;
}

// Offer automatic grading for written keys that the independent reader
// restated as the same quantity, on a card checked against the page.
// Anything less keeps the written field.
function stemStudioUpgradeQuantities(array &$q,array $solutions): void {
    if (empty($q['worksheetImport']) || !empty($q['approved']) || isset($q['qid']) || isset($q['bestOf']) ||
        !empty($q['variants']) || !stemStudioPageConfirmed($q)) return;
    $multi=($q['type']??null)==='multipart';
    if (!$multi && !stemStudioSingleNativeField($q)) return;
    $candidate=$q;
    $changed=$unsure=false;
    foreach ($multi?$q['parts']:[$q] as $i=>$part) {
        $key=$part['referenceKey']??null;
        if (($part['type']??null)!=='essay' || !is_string($key) || !isset($solutions[$i+1]) ||
            ($q['responseLayout']['fields'][$i]['kind']??null)!=='value' || isset($part['rubric']) ||
            isset($part['pin']) || !($kind=stemStudioQuantityKind($key))) continue;
        $prompt=stemStudioFieldGradingPrompt($q,$i);
        $volume=!$multi && stemStudioVolumeKey($q,$key)!==null;
        if (!$volume && stemStudioQuantityQualified($prompt)) continue;
        // Read the unit from the label students will see, as scoring does.
        $label=stemStudioWorksheetLabelPrompt($part['prompt']);
        $unit=stemStudioQuantityStatedUnit($label,$kind);
        // The key must satisfy the printed unit itself, and a reader that
        // left out am or pm did not state the same time.
        $claim=stemStudioQuantityClaim($solutions[$i+1]);
        if (!stemStudioQuantityAsked($prompt,$key,$kind,$unit) ||
            !stemStudioQuantityMatches($key,$key,$kind,$unit) ||
            !stemStudioQuantityMatches($claim,$key,$kind,$unit) ||
            ($kind==='time' && stemStudioQuantityTime($claim)['day']===null)) continue;
        if (mb_strlen($label)>2000 || substr_count(stemStudioWorksheetLiteralText($label),'___')!==1) continue;
        // Whether the reader's work shows that the key was rounded.
        $rounded=preg_match('/≈|≅|\\\\approx\b|\bround(?:s|ed|ing)?\b/iu',$solutions[$i+1])===1;
        // A direct reading without it is exact. Anything else that may be
        // rounded is held for the teacher.
        if ($volume) {
            // The worksheet specifies tenths. Store that precision for a
            // whole result as well, after both readers agreed on the value.
            $key=preg_replace('/^([0-9]+) /','$1.0 ',$key);
            $rounded=false;
        } elseif ($rounded && !stemStudioShowsUnrounded($solutions[$i+1],$key)) {
            $rounded=!stemStudioReadsScale($prompt,$prompt);
            if ($rounded) $unsure=true;
        } elseif (!$rounded && stemStudioFromGraph($q,$part,$prompt) && !stemStudioReadsScale($prompt,$prompt)) $unsure=true;
        unset($part['referenceKey']);
        $part=['type'=>'string','prompt'=>$label,'blankanswer'=>trim($key),'blankalt1'=>'','blankalt2'=>'',
            'quantityAnswer'=>$kind,'quantityUnit'=>$unit]+
            ($rounded?['quantityNear'=>true]:[])+$part;
        if ($multi) $candidate['parts'][$i]=$part;
        else {
            unset($candidate['referenceKey']);
            $candidate=$part+$candidate;
        }
        $changed=true;
    }
    if (!$changed || !stemStudioCheckableFields($candidate)) return;
    if ($unsure) {
        $notice=stemStudioPrecisionNotice('quantity');
        if (!str_contains($candidate['sourceWarning']??'',$notice))
            $candidate['sourceWarning']=trim(($candidate['sourceWarning']??'').' '.$notice);
    }
    $q=$candidate;
}

function stemStudioFromGraph(array $item,array $part,string $text): bool {
    return (isset($item['diagram']) || isset($part['diagram'])) && preg_match('/\bgraphs?\b/iu',$text)===1;
}

// [number, unit] when a key written as one, such as "5 cm", may also be
// answered "5": the question does not ask for units and the key is plainly a
// measurement.
function stemStudioBareKeyUnit(string $key,string $text): ?array {
    require_once __DIR__.'/worksheetprintedunit.php';
    require_once __DIR__.'/worksheetresponseplan.php';
    if (!($split=stemStudioKeyUnit($key)) || preg_match('/^(?:1[5-9]|20)\d0s$/D',trim($key)) ||
        preg_match('/\b(?:simplif\w*|expand|factori[sz]\w*|expressions?|algebra\w*|like terms|solve for|in terms of|ratio|'.
            'codes?|identifiers?|isotopes?|verbatim|exactly as|spell\w*)\b/iu',$text) ||
        stemStudioUnitOtherSense($split[1],$text)) return null;
    // A single letter against the number can be a variable: "2m".
    if (preg_match('/\d[a-zA-Z]$/D',trim($key)) && !stemStudioQuantityAsked($text,trim($key),'measure','')) return null;
    $rule=stemStudioUnitInstruction($text,$remaining,false);
    if ($rule==='optional' || $rule==='bare') return $split;
    return $rule==='' && !stemStudioQuantityWantsUnits($text) ? $split : null;
}

// A box that does not ask for units takes the unit of its key as well: the
// one printed after its blank, or the one written in a text key.
function stemStudioPrintedUnitRules(array $item,array &$compiled): void {
    if (empty($item['worksheetImport']) || isset($item['bestOf']) || !empty($item['variants']) ||
        !in_array($item['type']??null,['multipart','number','string'],true)) return;
    require_once __DIR__.'/worksheetfieldkeys.php';
    require_once __DIR__.'/worksheetresponseplan.php';
    require_once __DIR__.'/worksheetprecision.php';
    require_once __DIR__.'/stemstudiooptional.php';
    require_once __DIR__.'/../assessment/DecimalComparison.php';
    $multi=$item['type']==='multipart';
    $loaded=false;
    foreach ($multi?($item['parts']??[]):[$item] as $i=>$part) {
        $slot=$multi?"[$i]":'';
        $own=(string)($part['prompt']??'');
        $text=(string)($item['prompt']??'')."\n".($multi?$own:'')."\n".stemStudioFieldGradingPrompt($item,$i);
        $format='';
        if (($part['type']??null)==='string') {
            if (isset($part['quantityAnswer']) ||
                !($split=stemStudioBareKeyUnit((string)($part['blankanswer']??''),$text))) continue;
            [$keys,$unit]=$split;
            [$tolerance,$bare]=['0','bare'];
        } elseif (($part['type']??null)==='number') {
            $unit=stemStudioPrintedUnit($own);
            // "___ cm long." and "___ kg of sugar." print the unit too.
            // "___ g of salt per L." does not: the unit goes on.
            if ($unit===null && preg_match_all('~(?:_{2,}|(?i:\[blank\]))\h*('.stemStudioUnitSymbols().
                ')\h+(?:long|wide|tall|high|deep|thick|apart|away|above (?:the )?ground|'.
                'in (?:length|width|height|depth|diameter|radius)|of (?!per\b)\pL+(?:\h+(?!per\b)\pL+)?)'.
                '(?=\h*(?:[.,;)?]|\R|$))~u',$own,$m)===1) $unit=$m[1][0];
            // A lettered key such as "0.749 mol" becomes this wording on import.
            if ($unit===null && preg_match('~ Enter the number in (g|mol|moles?|molecules?|formula units?|atoms?|g/mol|amu)\.$~uD',
                $own,$m)) {
                $unit=$m[1];
                $text=str_replace($m[0],'',$text);
            }
            // A degree mark alone is left to the angle forms, which know a
            // temperature from an angle.
            require_once __DIR__.'/worksheetprintedunit.php';
            if ($unit===null || $unit==='°' || stemStudioUnitOtherSense($unit,$text) || ($part['units']??'')!=='' ||
                ($part['sigfigs']??'')!=='' || !empty($part['variants']) ||
                stemStudioScientificInput($item,$part) ||
                !in_array(stemStudioUnitInstruction($text,$remaining,false),['','optional'],true)) continue;
            $keys=str_replace('−','-',trim((string)($part['number']??'')));
            $tolerance=\IMathAS\assessment\DecimalComparison::authored(stemStudioImportTolerance($item,$part,$multi));
            if ($tolerance===null || !is_numeric($keys)) continue;
            [$tolerance,$bare]=[(string)$tolerance,''];
            // The player skips its "use a number" warning for this field.
            $line='/^(\$answerformat'.preg_quote($slot,'/').' = ")([^"\n]*)"$/m';
            if (preg_match($line,$compiled['control'],$m)) {
                if (!str_starts_with($m[2],'studioform=')) continue;
                $compiled['control']=preg_replace_callback($line,
                    static fn($m)=>$m[1].$m[2].';unit"',$compiled['control']);
            } else $format='$answerformat'.$slot.' = "studioform=unit"';
        } else continue;
        if (!$loaded) {
            $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
            $loaded=true;
        }
        if ($format!=='') $compiled['control'].="\n".$format;
        $compiled['control'].="\n".stemStudioPrintedUnitControl($compiled['control'],$slot,
            'getstuans($stuanswers,$thisq'.($multi?",$i":'').')',$keys,$unit,$tolerance,$bare);
    }
}

// The control lines that give credit for the unit. $stemunit is for the panel
// that lists what a card accepts. The rule carries its own copy of the key, so it
// holds only while the key stands as built.
function stemStudioPrintedUnitControl(string $control,string $slot,string $response,string $keys,string $unit,string $tolerance,
    string $bare): string {
    require_once __DIR__.'/worksheetroundingrules.php';
    $same=stemStudioKeyUnchanged($control,$slot);
    if ($same===null) return '';
    return '$stemunit'.$slot.' = '.quoteQuickQuestionString($unit)."\n".
        'if ('.$same.' && stemstudiowithunit('.$response.','.implode(',',array_map('quoteQuickQuestionString',
            [$keys,$unit,$tolerance,$bare])).')) {'."\n".
        '    $overridescore'.$slot.' = 1'."\n".'}';
}

// Native controls for the parts above. A teacher's extra spellings stay
// literal alternatives beside the quantity rule.
function stemStudioQuantityRules(array $item,array &$compiled): void {
    if (empty($item['worksheetImport']) || isset($item['bestOf'])) return;
    $multi=($item['type']??null)==='multipart';
    $loaded=false;
    foreach ($multi?($item['parts']??[]):[$item] as $i=>$part) {
        $kind=$part['quantityAnswer']??null;
        $key=$part['blankanswer']??null;
        if (($part['type']??null)!=='string' || !is_string($kind) || !is_string($key) ||
            stemStudioQuantityKind($key)!==$kind) continue;
        // Read it from the prompt students see now, not the one first checked.
        $unit=is_string($part['prompt']??null)?stemStudioQuantityStatedUnit($part['prompt'],$kind):'';
        require_once __DIR__.'/worksheetfieldkeys.php';
        $prompt=stemStudioFieldGradingPrompt($item,$i);
        $text=(string)($item['prompt']??'')."\n".($multi?(string)($part['prompt']??''):'')."\n".$prompt;
        // "5 N" on a compass question is north, so only the key as written counts.
        require_once __DIR__.'/worksheetprintedunit.php';
        if ($kind==='measure' && ($measure=stemStudioQuantityMeasure($key)) &&
            stemStudioUnitOtherSense(trim($measure[1]),$text)) continue;
        $bare=in_array($kind,['measure','duration'],true) && !stemStudioQuantityWantsUnits($text) &&
            ($unit!=='' || stemStudioQuantityAsked($prompt,$key,$kind,$unit));
        // Exact, also for a rounded or graph value: only that value is right.
        $args=[$key,$kind.($bare?'+bare':''),$unit,
            (string)($part['blankalt1']??''),(string)($part['blankalt2']??'')];
        if (!$loaded) {
            $compiled['control'].="\n".'loadlibrary("stemstudioquantity")';
            $loaded=true;
        }
        $slot=$multi?"[$i]":'';
        $compiled['control'].="\n".'$overridescore'.$slot.' = stemstudiowrittenquantity(getstuans($stuanswers,$thisq'.
            ($multi?",$i":'').'),'.implode(',',array_map('quoteQuickQuestionString',$args)).')';
        $hint=match ($kind) {
            'time'=>_('Write the time, for example 7:15 pm.'),
            'angle'=>_('Give the angle in degrees.'),
            'duration'=>$unit==='' && !$bare?_('Include the units of time.'):'',
            default=>$unit==='' && !$bare?_('Include the unit.'):''
        };
        if ($hint==='') continue;
        $box='$answerbox'.$slot;
        $compiled['text']=str_replace($box,$box.' <span class="studio-answer-hint">'.encodeQuickQuestionText($hint).'</span>',
            $compiled['text'],$count);
    }
}
