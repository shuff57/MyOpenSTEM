<?php
require_once __DIR__.'/worksheetlocalfields.php';
require_once __DIR__.'/worksheetreadingconversions.php';

// Check the actual cell or pair of cells visible to students. These checks
// only veto an automatic approval. They never write an answer or replace a
// teacher's decision, the source audit or the answer-blind comparison.
function stemStudioChartReadingConflict(array $item): bool {
    if (($item['answerCheck']??null)==='response-guide' && function_exists('stemStudioGuideReceipt') &&
        stemStudioGuideReceipt($item)) {
        // A calculated expected count is not an observed value copied
        // from its cell. Prove every margin, requested address and key.
        require_once __DIR__.'/worksheetstatguide.php';
        if (StemStudioStatGuide::proved($item)) return false;
    }
    foreach (stemStudioChartReadings($item) as $reading) if (!$reading['consistent']) return true;
    return false;
}

// Arithmetic on the displayed digits, before any conversion to a PHP
// float. Two 17-digit signed integers and their sum fit in 64 bits.
function stemStudioReadingValue(array $selection): ?string {
    $values=array_map('stemStudioExactDecimal',$selection['values']);
    if (in_array(null,$values,true)) return null;
    if ($selection['operation']==='read') return $values[0];
    $digits=0;
    foreach ($values as $value) $digits=max($digits,strlen(explode('.',$value,2)[1]??''));
    $amounts=[];
    foreach ($values as $value) {
        $pieces=explode('.',$value,2);
        $scaled=$pieces[0].str_pad($pieces[1]??'',$digits,'0');
        if (strlen(ltrim($scaled,'-0'))>17 || PHP_INT_SIZE<8) return null;
        $amounts[]=(int)$scaled;
    }
    $n=$selection['operation']==='sum' ? array_sum($amounts) : abs($amounts[0]-$amounts[1]);
    if (!$digits) return (string)$n;
    $number=str_pad((string)abs($n),$digits+1,'0',STR_PAD_LEFT);
    return stemStudioExactDecimal(($n<0?'-':'').substr($number,0,-$digits).'.'.substr($number,-$digits));
}

// A unit is meaningful only when the selected heading names it or the
// directions request a compatible conversion. Never infer a material's
// density, a missing price, or a time interval from the answer.
function stemStudioReadingUnit(string $name): ?string {
    if (preg_match('/^(square|cubic) ((?:(?:kilo|centi|milli)?met(?:er|re))s?)$/iD',$name,$m)) {
        $metric=stemStudioFieldUnit($m[2]);
        if (!$metric || $metric[0]!=='m') return null;
        return ([3=>'km',0=>'m',-2=>'cm',-3=>'mm'][$metric[1]]).(strtolower($m[1])==='square'?'²':'³');
    }
    return stemStudioFieldUnit($name)?$name:null;
}

// Keep the scope of a multiplier independent of the question's key.
// "Seed counts are in tens" must never scale the neighbouring pot counts.
function stemStudioReadingHeading(string $column): string {
    return mb_strtolower(trim(preg_replace('/\s*(?:\([^()]*\)|\[[^\[\]]*\])$/u','',$column)));
}

function stemStudioReadingNouns(string $heading): array {
    if (!preg_match('/^([\pL -]+) (?:count|size|total)$/uD',$heading,$m) &&
        !preg_match('/^(?:number|count) of ([\pL -]+)$/uD',$heading,$m)) return [];
    $noun=$m[1];
    $plural=preg_match('/(?:x|z|ch|sh)$/D',$noun)?$noun.'es':
        (preg_match('/[^aeiou]y$/D',$noun)?substr($noun,0,-1).'ies':$noun.'s');
    return [$noun,$plural];
}

// A familiar column or row can be excluded explicitly. An unknown subject
// is insufficient evidence for either the printed or the scaled answer.
function stemStudioScaleScope(array $reading,string $subject): ?string {
    if ($subject==='') return 'all';
    $subject=mb_strtolower(preg_replace('/^the /iu','',$subject));
    $matches=static function(string $column) use ($subject): bool {
        $name=stemStudioReadingHeading($column);
        return in_array($subject,[$name,$name.'s',...stemStudioReadingNouns($name)],true) ||
            (preg_match('/^(counts?|sizes?|totals?)$/D',$subject) && str_ends_with(' '.$name,' '.rtrim($subject,'s')));
    };
    $hits=[];
    if ($matches($reading['column'])) $hits[]='column';
    foreach ($reading['otherColumns'] as $other) if ($matches($other)) $hits[]='other';
    $row=preg_replace('/ (?:row|totals?|counts?|values?|readings?)$/D','',$subject);
    foreach ($reading['labels'] as $id) if ($row===mb_strtolower($id)) $hits[]='row';
    foreach ($reading['otherRows'] as $id) if ($row===mb_strtolower($id)) $hits[]='other';
    return count($hits)===1?$hits[0]:null;
}

function stemStudioReadingScale(string $word): int {
    return ['ten'=>1,'hundred'=>2,'thousand'=>3,'million'=>6][rtrim(strtolower($word),'s')]??0;
}

// Accept at most one explicit operation on a selected reading. Ambiguous
// scope, incompatible dimensions and contradictory requests stay in review.
function stemStudioReadingOperation(array $reading,array $directions): ?array {
    $change=$destination=null;
    $heading=stemStudioReadingHeading($reading['column']);
    $scale=stemStudioReadingScale($reading['unit']);
    $hasScale=(bool)$scale;
    $actual=$asPrinted=false;
    $nouns=stemStudioReadingNouns($heading);
    $described=$objects=null;
    foreach ($directions as $sentence) {
        if (preg_match('/^(?:(?:give|write|enter|express|report|state|convert|respond)(?: (?:both|the|your|all|each))?'.
            '(?: (?:answer|reading|result|value)s?)? (?:in|to|using) (.+)|use (.+) for (?:your|the) answer|'.
            '(?:all |your )?answers? (?:must|should) be (?:in )?(.+))$/iuD',$sentence,$m)) {
            if ($destination!==null || !($destination=stemStudioReadingUnit(end($m)))) return null;
        } elseif (preg_match('/^(?:give|report|enter|find) (?:the )?actual (?:number|count|total)(?: of ([\pL -]+))?$/iuD',$sentence,$m)) {
            if ($actual) return null;
            $actual=true;
            $described=isset($m[1])?mb_strtolower($m[1]):null;
        } elseif (preg_match('/^(?:give|report|enter) (?:the )?(?:number of |count of )?(?:value|reading|amount|count|groups?) as (?:displayed|shown|printed)(?:,? without converting)?$/iuD',$sentence)) {
            $asPrinted=true;
        } elseif (preg_match('/^(?:([\pL -]+) (?:are|were|is) (?:shown|recorded|given|listed) in|'.
            '(?:the )?(?:table|chart) (?:records|shows|lists) ([\pL -]+) in|(?:each entry represents|entries show)(?: groups of)?) '.
            '(ten|hundred|thousand|million)s?(?: of ([\pL -]+))?$/iuD',$sentence,$m)) {
            if ($hasScale) return null;
            $hasScale=true;
            $subject=$m[1]?:$m[2];
            $scope=stemStudioScaleScope($reading,$subject);
            if ($scope===null || ($reading['operation']!=='read' && $scope==='row')) return null;
            if ($scope!=='other') {
                $scale=stemStudioReadingScale($m[3]);
                if (isset($m[4])) {
                    $objects=mb_strtolower($m[4]);
                    // A size column can explicitly name a different counted
                    // object. Require the same object in the actual request
                    // and reject any other heading that could also own it.
                    if (!in_array($objects,$nouns,true) && ($scope!=='column' || !str_ends_with($heading,' size') ||
                        stemStudioFieldUnit($objects) || stemStudioScaleScope($reading,$objects)!==null)) return null;
                    $nouns[]=$objects;
                }
            }
        } elseif (preg_match('/^(?:give|report|enter) (?:a |the )?(nonnegative|positive) (?:distance|difference)$/iD',$sentence,$m)) {
            if ($reading['operation']!=='difference' || (strtolower($m[1])==='positive' && stemStudioReadingValue($reading)==='0')) return null;
        } elseif (preg_match('/^(?:(?:give|report|enter|write) (?:only the number|the number only)|read each part carefully)$/iD',$sentence)) {
            continue;
        } else {
            if ($change) return null;
            if (preg_match('/^(?:report|enter|give|calculate|find|take) (?:the )?(half|twice|double|triple)(?: of)?'.
                ' (?:the |that )?(?:displayed )?(?:reading|value|amount|result|count)$/iD',$sentence,$m)) {
                $change=['half'=>[1,2],'twice'=>[2,1],'double'=>[2,1],'triple'=>[3,1]][strtolower($m[1])];
            } elseif (preg_match('/^(multiply|divide) (?:it|(?:the |that )?(?:reading|result|value|amount|count)) by '.
                '([1-9][0-9]{0,4}|two|three|four|five|six|seven|eight|nine|ten)(?: before entering it| and enter the result)?$/iD',$sentence,$m)) {
                $factor=stemStudioReadingInteger($m[2]);
                $change=strtolower($m[1])==='multiply'?[$factor,1]:[1,$factor];
            } elseif (preg_match('/^(?:add (.+) to|subtract (.+) from) (?:the |that )?(?:reading|value|amount|count)$/iD',$sentence,$m)) {
                if (!($n=stemStudioReadingInteger(end($m)))) return null;
                $change=[1,1,$m[1]!==''?$n:-$n];
            } elseif (preg_match('/^negate (?:the |that )?(?:reading|value|amount|count)$/iD',$sentence)) {
                $change=[1,1,0,true];
            } else return null;
        }
    }
    if (($objects!==null && !in_array($objects,stemStudioReadingNouns($heading),true) && $described!==$objects) ||
        ($actual && (!$hasScale || ($described!==null && !in_array($described,$nouns,true)))) ||
        ($asPrinted && ($actual || $change || $destination)) || ($scale && (!$actual && !$asPrinted || $change || $destination)) ||
        ($change && $destination)) return null;
    return [$destination,$change??[1,1],$actual?$scale:0,$nouns];
}

function stemStudioReadingInteger(string $text): ?int {
    if (preg_match('/^[1-9][0-9]{0,4}$/D',$text)) return (int)$text;
    return ['one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'eight'=>8,'nine'=>9,'ten'=>10][strtolower($text)]??null;
}

function stemStudioReadingMatches(array $reading,array $directions,string $answer): ?array {
    $operation=stemStudioReadingOperation($reading,$directions);
    $value=stemStudioReadingValue($reading);
    $key=stemStudioExactDecimal($answer);
    if ($value===null || $key===null) return null;
    if (!$operation || in_array($reading['unit'],['°C','°F'],true)) {
        $conversion=stemStudioReadingConversion($reading,$value,$key,$directions);
        if ($conversion || !$operation) return $conversion;
    }
    [$destination,$change,$scale,$nouns]=$operation;
    [$multiply,$divide]=$change;
    if (!empty($change[2])) {
        $value=stemStudioReadingValue(['values'=>[$value,(string)$change[2]],'operation'=>'sum']);
        if ($value===null) return null;
    }
    if (!empty($change[3]) && $value!=='0') $value=$value[0]==='-'?substr($value,1):'-'.$value;
    $unit=$reading['unit'];
    $from=stemStudioFieldUnit($unit);
    if ($destination!==null) {
        $to=stemStudioFieldUnit($destination);
        if (!$from || !$to || $from[0]!==$to[0]) return null;
        $multiply*=$from[2]*$to[3];
        $divide*=$to[2]*$from[3];
        $scale+=$from[1]-$to[1];
        $unit=$destination;
    }
    $consistent=stemStudioFieldMagnitude($value,$multiply,$scale)===stemStudioFieldMagnitude($key,$divide,0);
    return ['consistent'=>$consistent,'unit'=>$unit!=='' && stemStudioFieldUnit($unit)?$unit:null,
        'nouns'=>$nouns,'source'=>$reading];
}

// This narrows the result for a local veto only. Keep the entire blind
// report (including its reasoning and units) for the independent comparison.
function stemStudioChartReport(array $reading,string $report): ?string {
    $source=$reading['source'];
    $report=stemStudioReportedField($report);
    $mentions=static function(string $label) use ($report): bool {
        $id=preg_quote($label,'~');
        if (preg_match('/^[+\-−]?[.\d]/u',$label) || mb_strlen($label)===1)
            return (bool)preg_match('~\b(?:row|at|for|from|in) (?:the )?'.$id.'(?![\pL\pN_.])~u',$report);
        return (bool)preg_match('~(?<![\pL\pN_])'.$id.'(?![\pL\pN_])~iu',$report);
    };
    if (preg_match('/[<>≠≤≥]|!=|\b(?:instead|correction|either|or|unless|assuming)\b/iu',$report) ||
        array_filter($source['otherRows'],$mentions)) return null;
    foreach ($source['otherColumns'] as $other) {
        $name=stemStudioReadingHeading($other);
        if ($name!=='' && $mentions($name)) return null;
    }
    // Read only a whole scalar or an explicit final result. A line of
    // unfenced intermediate work never counts as an independent answer.
    $claim=$report;
    if (preg_match('/(?:[:=]|\b(?:equals|gives|means|is|add to|I get|I chose))\h*([^:=\r\n]+)$/iuD',$report,$end))
        $claim=trim($end[1]);
    $claim=preg_replace('/\h+as (?:printed|shown|displayed)[.]?$/iuD','',$claim);
    $number=stemStudioFieldScalar($claim);
    if (!$number) return null;
    if ($reading['unit']===null && $number[1]===1 && $number[2]!=='') {
        $noun=mb_strtolower($number[2]);
        $heading=stemStudioReadingHeading($source['column']);
        if (in_array($noun,$reading['nouns'],true) || ($noun===$heading && $source['unit']==='' &&
            preg_match('/^\pL{3,}s$/uD',$noun) && !stemStudioFieldUnit($number[2]))) return $number[0];
    }
    return $claim;
}

// Only a labelled caption or a recognisable data title can be set aside.
// A short line, a capital letter or missing punctuation is not evidence.
function stemStudioReadingCaption(string $text): bool {
    if (preg_match('/\b(?:add|subtract|multiply|divide|square|cube|use|using|express|negate|give|report (?:in|the)|take|find|'.
        'reporting|answer|respond|round|half|double|twice|triple|times|less|more|each|per|scale|convert|'.
        'tens?|hundreds?|thousands?|millions?|must|should|enter|show|difference|sum|what)\b/iu',$text)) return false;
    return (bool)preg_match('/^(?:(?:trial|experiment|survey|table) [0-9]{1,3}: [\pL -]{2,70}|'.
        '(?:[\pL-]+ |[12][0-9]{3} ){1,6}(?:surveys?|census|matrix|observations|reports?|logs?|trials?|data|measurements)|'.
        '(?:mass|time|volume|growth|height|length|temperature|measurements) in the [\pL -]{2,40})$/iuD',$text);
}

// Separate lines with punctuation at the table boundaries, but let a
// question wrap onto a second line without inventing a new instruction.
function stemStudioReadingSentences(string $text): array {
    $groups=[];
    $chunk='';
    $before=true;
    foreach (preg_split('/\R/u',$text) as $line) {
        $line=trim(preg_replace('/\h+/u',' ',$line));
        if ($line==='') continue;
        if (str_contains($line,'|')) {
            if ($chunk!=='') $groups[]=$chunk;
            $before=false;
            $chunk='';
            continue;
        }
        if ($before && $chunk==='' && stemStudioReadingCaption($line)) continue;
        $line=preg_replace('/^(?:[a-z]|[0-9]{1,3})[.)] /i','',$line);
        if ($chunk!=='' && preg_match('/^(?:use|using|from|according to|based on|answer|give|take|convert|multiply|'.
            'divide|report|enter|find|read|what|add|subtract|negate|respond|write|round|express)\b/iu',$line)) {
            $groups[]=$chunk;
            $chunk='';
        }
        $chunk=trim($chunk.' '.$line);
    }
    if ($chunk!=='') $groups[]=$chunk;
    $sentences=[];
    foreach ($groups as $group) foreach (preg_split('/[.?!;](?=\s+|$)\s*/u',$group,-1,PREG_SPLIT_NO_EMPTY) as $sentence)
        $sentences[]=trim($sentence);
    return $sentences;
}

function stemStudioReadingRequest(string $sentence): ?string {
    if (preg_match('/^(?:use|using|read|look at|according to|based on|from) (?:the )?(?:chart|table)\b(.+)$/iuD',$sentence,$m))
        return $m[1];
    if (($request=stemStudioTrailingTableRequest($sentence))!==null) return $request;
    if (preg_match('/^(?:find|read|give|state|identify|report|determine|what is) .+ (?:at|for|of) .+$/iuD',$sentence)
        && !preg_match('/\b(?:actual|as displayed|as printed|as shown|in|to|half|double|triple|twice)\b/iu',$sentence))
        return $sentence;
    return null;
}

// Only a literal, uniquely addressed cell plus a single rounding instruction
// can use this path. Never infer a unit, a second operation or a tie rule.
function stemStudioRoundedChart(array $text,string $source,string $answer): ?array {
    if (count($text)!==2) return null;
    $places=$reading=null;
    foreach ($text as $sentence) {
        if (preg_match('/^round(?: (?:your|the|this) (?:answer|reading|value|result))? to (?:the )?nearest '.
            '(integer|whole number|tenth|hundredth|thousandth|ten|hundred|thousand)(?: only)?$/iD',$sentence,$m)) {
            $places=['integer'=>0,'whole number'=>0,'tenth'=>1,'hundredth'=>2,'thousandth'=>3,
                'ten'=>-1,'hundred'=>-2,'thousand'=>-3][strtolower($m[1])];
        } elseif (($request=stemStudioReadingRequest($sentence))!==null) {
            $reading=stemStudioTableReading($source,$request);
        }
    }
    if ($places===null || ($reading['operation']??'')!=='read' || stemStudioReadingScale($reading['unit']) ||
        !stemStudioRoundedDecimalMatches($reading['values'][0],$places,$answer)) return null;
    $unit=$reading['unit']!=='' && stemStudioFieldUnit($reading['unit'])?$reading['unit']:null;
    return ['consistent'=>true,'unit'=>$unit,'nouns'=>[],'source'=>$reading,'places'=>$places];
}

// The shared prompt or a single subpart can contain a given table. Only
// share the data rows across parts. An operation on (a) never applies to (b).
function stemStudioChartReadings(array $item): array {
    $context=$item['prompt']??'';
    if (empty($item['worksheetImport']) || !is_string($context) ||
        !in_array($item['type']??null,['number','multipart'],true) ||
        !empty($item['variants']) ||
        isset($item['bestOf']) || isset($item['qid']) || isset($item['tableCells'])) return [];
    $multipart=$item['type']==='multipart';
    $parts=$multipart?($item['parts']??[]):[$item];
    if (!is_array($parts) || !$parts || count($parts)>12) return [];
    $sources=[];
    $prompts=[$context];
    if ($multipart) foreach ($parts as $part) if (is_string($part['prompt']??null)) $prompts[]=$part['prompt'];
    foreach ($prompts as $prompt) {
        if (!str_contains($prompt,'|')) continue;
        if (preg_match_all('/^[^\r\n]*\h\|\h[^\r\n]*$/mu',str_replace(["\r\n","\r"],"\n",$prompt))>=2) $sources[]=$prompt;
    }
    if (!$sources) return [];
    $instructions=stemStudioSharedTableDirection($item)?[]:stemStudioReadingSentences($context);
    $results=[];
    foreach ($parts as $i=>$part) {
        if (($part['type']??null)!=='number' || !is_string($part['prompt']??null)) continue;
        $text=$instructions;
        if ($multipart) array_push($text,...stemStudioReadingSentences($part['prompt']));
        $selection=null;
        $directions=[];
        foreach ($text as $sentence) {
            $request=stemStudioReadingRequest($sentence);
            if ($request===null) { $directions[]=$sentence; continue; }
            $results[$i]=['consistent'=>false,'unit'=>null];
            if (count($sources)!==1 || $selection || !($selection=stemStudioTableReading($sources[0],$request))) continue 2;
        }
        if (!$selection) {
            if (preg_match('/\b(?:table|chart)\b/iu',implode(' ',$text))) $results[$i]=['consistent'=>false,'unit'=>null];
            continue;
        }
        if (!is_string($part['number']??null) || !in_array($part['tolerance']??'',['','0'],true) ||
            array_intersect_key($part,array_flip(['sigfigs','units','exactUnit','variants']))) continue;
        if (array_key_exists('sourceRoundPlaces',$part)) {
            $rounded=stemStudioRoundedChart($text,$sources[0],$part['number']);
            if ($rounded && $part['sourceRoundPlaces']===$rounded['places'] &&
                stemStudioAuditedValue($item,$i) && ($part['tolerance']??null)==='0') $results[$i]=$rounded;
            continue;
        }
        if ($check=stemStudioReadingMatches($selection,$directions,$part['number'])) $results[$i]=$check;
    }
    return $results;
}
