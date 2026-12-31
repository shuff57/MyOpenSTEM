<?php
require_once __DIR__.'/worksheetdecimal.php';
require_once __DIR__.'/worksheetcredit.php';
require_once __DIR__.'/worksheetquantitygrading.php';
require_once __DIR__.'/worksheetnumberforms.php';
// Local work is intentionally limited to exact, complete expressions. A
// printed label may identify the part but is never one of its operands.
function stemStudioFieldExpression(string $line): ?string {
    if (preg_match('/[₀-₉]/u',$line)) return null;
    $line=stemStudioPlainProblem($line);
    // Parenthesized expressions and numbers ending in a decimal point can
    // be operands. Never discard them to manufacture a two-operand sum.
    $line=preg_replace('/^(?:[a-z][.)]|\d{1,2}\))\h+/iD','',$line);
    $line=preg_replace('/\h*=?\h*(?:_{2,}|\[blank\])\h*[.]?$/iD','',$line);
    if (!$line || preg_match('/\d\h*[xX]\h*\d/u',$line)) return null;
    return trim($line);
}

// Dimensions, decimal scale and exact time factors for common worksheet
// quantities. Preserve symbol case (notably m, M, mL and ML). Unsupported
// units cannot be silently stripped from an independent measurement.
function stemStudioFieldUnit(string $text): ?array {
    $text=strtr($text,['μ'=>'u','µ'=>'u','^2'=>'²','^3'=>'³','m2'=>'m²','m3'=>'m³','s2'=>'s²']);
    if ($text==='') return ['',0,1,1];
    if ($text==='%' || strtolower($text)==='percent') return ['',-2,1,1];
    if (substr_count($text,'/')===1) {
        [$first,$second]=explode('/',$text);
        if (preg_match('/[·⋅*]|\h/u',$second)) return null;
        $a=stemStudioFieldUnit($first);
        $b=stemStudioFieldUnit($second);
        if (!$a || !$b || !$a[0] || !$b[0]) return null;
        return [$a[0].'/'.$b[0],$a[1]-$b[1],$a[2],$b[2]];
    }
    // A momentum or work answer often has a compound unit. Compare a
    // single product of two symbols, preserving case and decimal prefixes.
    if (preg_match('/^([a-zA-ZΩµμ]+[²³]?)(?:\h*[·⋅*]\h*|\h+)([a-zA-ZΩµμ]+[²³]?)$/uD',$text,$terms)) {
        $a=stemStudioFieldUnit($terms[1]);
        $b=stemStudioFieldUnit($terms[2]);
        if (!$a || !$b || !$a[0] || !$b[0] || $a[2]!==1 || $b[2]!==1) return null;
        $factors=[$a[0],$b[0]];
        sort($factors,SORT_STRING);
        if ($factors===['N','s']) return ['g·m/s',$a[1]+$b[1]+3,1,1];
        return [implode('·',$factors),$a[1]+$b[1],1,1];
    }
    $names=['millimeter'=>'mm','centimeter'=>'cm','meter'=>'m','kilometer'=>'km',
        'milligram'=>'mg','gram'=>'g','kilogram'=>'kg','milliliter'=>'mL','liter'=>'L',
        'second'=>'s','minute'=>'min','hour'=>'h','mole'=>'mol','newton'=>'N','ampere'=>'A',
        'volt'=>'V','ohm'=>'Ω','joule'=>'J','degree'=>'°',
        'month'=>'month','year'=>'year','day'=>'day','week'=>'week','dollar'=>'$','euro'=>'€','cent'=>'cent',
        'mile'=>'mi','foot'=>'ft','feet'=>'ft','inch'=>'in','inche'=>'in','pound'=>'lb','yard'=>'yd','ounce'=>'oz'];
    $word=str_replace(['metre','litre'],['meter','liter'],strtolower($text));
    $text=$names[preg_replace('/s$/D','',$word)]??$text;
    // Months and years have variable duration. Compare like terms only.
    if (in_array($text,['month','year','day','week','$','€','£'],true)) return [$text,0,1,1];
    if ($text==='cent' || $text==='¢') return ['$',-2,1,1];
    if ($text==='h' || $text==='min') return ['s',0,$text==='h'?3600:60,1];
    if (in_array($text,['°','°C','°F','K','rad','ft','in','lb','mi','yd','oz'],true)) return [$text,0,1,1];
    // As for customary lengths, compare like units only. A plain length
    // and a cubic measurement are different even with the same number.
    if (preg_match('/^(ft|in|mi|yd)(?:³|3)$/uD',$text,$match)) return [$match[1].'³',0,1,1];
    if (!preg_match('/^(da|[Mkhcdmun]?)(m|g|[Ll]|s|mol|M|Pa|Hz|N|A|V|W|J|Ω)([²³]?)$/uD',$text,$m)) return null;
    $power=['M'=>6,'k'=>3,'h'=>2,'da'=>1,''=>0,'d'=>-1,'c'=>-2,'m'=>-3,'u'=>-6,'n'=>-9][$m[1]];
    $unit=['l'=>'L','M'=>'mol/L'][$m[2]]??$m[2];
    if ($unit==='m' && $m[3]==='³') return ['L',3*$power+3,1,1];
    if ($m[3]!=='' && !in_array($unit,['m','s'],true)) return null;
    return [$unit.$m[3],$power*(['²'=>2,'³'=>3][$m[3]]??1),1,1];
}

// Only an explicit destination belongs to the answer. A mass or length
// elsewhere in the question can be a given in a different unit.
function stemStudioDestinationUnit(string $text,bool $column=false): ?string {
    if (!$column && preg_match('/\bhow many (seconds?|minutes?|hours?|days?|years?) did it take to decay from '.
        '[\d,]+ atoms to [\d,]+ atoms\?$/iD',trim($text),$duration)) return strtolower($duration[1]);
    if (preg_match('/([$€£])\h*(?:_{2,}|\[blank\])(?:\h*[.,;!?]?)?\h*$/uD',$text,$m)) {
        // A closing math delimiter in "$x = $ ___" is not a dollar unit.
        return $m[1]==='$' && stemStudioInlineMathBlank($text)!==null ? null : $m[1];
    }
    if ($column) {
        if (preg_match('/(?:\(([^()]+)\)|\[([^\[\]]+)\])\h*$/uD',$text,$m)) $text=end($m);
        if (trim($text)!=='' && stemStudioFieldUnit(trim($text))) return trim($text);
    }
    if (preg_match('~(?:_{2,}|\[blank\]|\b(?:to|in)\h+)\h*([^\s.,;?]+)[.,;?]?\h*$~iuD',$text,$m) ||
        preg_match('~\bhow\h+many\h+(\S+)\h+(?:are\h+(?:there\h+)?)?in\b~iu',$text,$m)) {
        if (stemStudioFieldUnit($m[1])) return $m[1];
    }
    return preg_match('/\b(?:what\h+percent(?:age)?|as\h+a\h+percent)\b/iu',$text)?'%':null;
}

// A blind reader may repeat a printed field marker before a single answer.
// Only compare a complete, literal claim. Never hunt for numbers in work,
// reinterpret reaction equations or treat a species abbreviation as a label.
function stemStudioFieldClaim(string $text,bool $numeric,string $answer): string {
    if (preg_match('/\R/u',$text) || substr_count($text,'=')>1) return $text;
    $raw=$text;
    // (8) cm can be a measurement, not a subpart marker.
    if ($numeric && preg_match('~^\(([^()]+)\)\h*([^()]+)$~uD',$text,$m) &&
        stemStudioExactDecimal($m[1])!==null && stemStudioFieldUnit(trim($m[2])))
        return $m[1].' '.trim($m[2]);
    $id='(?:[a-z](?:_?[0-9]{1,2})?|[0-9]{1,3})';
    $marker='(?:part|label|field|blank|point|row|sample|position|structure)\h+#?(?:\('.$id.'\)|'.$id.')\h*[:=.]';
    // Omit bare numeric colons (ratios) and letter periods (e.g. E. coli).
    $marker.='|[a-z]\h*[:=]|\('.$id.'\)(?:\h*[:=]|(?=\h))|'.$id.'\)';
    if ($numeric) $marker.='|'.$id.'\.(?=\h)';
    if (preg_match('~^(?:'.$marker.')\h*(.+)$~iuD',$text,$m)) $text=stemStudioReportedField($m[1]);
    if ($numeric) {
        if (preg_match('~^\(([^()]+)\)$~uD',$text,$m)) $text=trim($m[1]);
        $quantity='(?:\pL(?:_?[0-9]{1,2})?|(?:water\h+)?depth|(?:net\h+)?contents)';
        if (preg_match('~^(?:'.$quantity.'\h*)?(?:[<>]=?|!=|[≤≥≠])\h*(.+)$~iuD',$text,$m) &&
            stemStudioFieldScalar($m[1])!==null) return '';
        if (preg_match('~^'.$quantity.'\h*\(([^()]+)\)\h*[:=]\h*(.+)$~iuD',$text,$m) &&
            stemStudioFieldUnit(trim($m[1])) && stemStudioExactDecimal($m[2])!==null)
            return $m[2].' '.trim($m[1]);
        if (preg_match('~^'.$quantity.'\h*[:=]\h*([^=]+)$~iuD',$text,$m)) $text=stemStudioReportedField($m[1]);
        if (preg_match('~^\(([^()]+)\)$~uD',$text,$m)) $text=trim($m[1]);
        if (preg_match('~^(.*\d)\h*\(([^()]+)\)\.?$~uD',$text,$m) && stemStudioFieldUnit(trim($m[2])))
            $text=$m[1].' '.trim($m[2]);
        if ($text!==$raw && !stemStudioFieldAnswer($text)) return '';
        return $text!==$raw && stemStudioFieldScalar($text)!==null ? $text : $raw;
    }
    if ($text===$raw) return $raw;
    if (preg_match('~^\(([^()]+)\)$~uD',$text,$m)) $text=trim($m[1]);
    if (!stemStudioFieldAnswer($text)) return '';
    if (!preg_match('/^(?:the|a|an)\h+/iu',$answer))
        $text=preg_replace('/^(?:the|a|an)\h+(?=\pL)/iu','',$text);
    if (!preg_match('/^\pL[\pL\pM\pN⁺⁻+-]*(?:\h+[\pL\pM\pN⁺⁻+-]+){0,2}[.?!]*$/uD',$text) ||
        preg_match('/\b(?:is|are|was|were|because|or|and|has|shows|means)\b/iu',$text)) return $raw;
    return $text;
}

// Fe₂O₃ is how Fe2O3 is printed. Only a subscript that follows an element
// letter or a closing bracket is a count, and only when no plain digit runs on
// from it (log₂8 is not log28). Charges and superscripts are never folded.
function stemStudioPlainSubscripts(string $text): string {
    if (preg_match('/[⁰¹²³⁴⁵⁶⁷⁸⁹⁺⁻]|[+−-]/u',$text)) return $text;
    return preg_replace_callback('/(?<=[A-Za-z)\]])[₀-₉]++(?![0-9])/u',static fn($m)=>strtr($m[0],
        ['₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4','₅'=>'5','₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9']),$text);
}

// A known arithmetic contradiction is a veto even when a reviewer agrees.
// A match alone never certifies a field. The independent comparison, source
// review and the other guards still apply.
function stemStudioFieldContradicts(array $proposed,string $independent,?string $target=null): bool {
    $answer=stemStudioReportedField($proposed['answer']);
    $independent=stemStudioReportedField($independent);
    $cell=($proposed['type']??null)==='cell';
    if ($cell && in_array($independent,$proposed['accept']??[],true)) return false;
    $numeric=($proposed['type']??null)==='number' ||
        (($cell || ($proposed['type']??null)==='essay') && (bool)stemStudioFieldScalar($answer));
    $independent=stemStudioFieldClaim($independent,$numeric,$answer);
    if ($independent==='') return true;
    if ($cell && in_array($independent,$proposed['accept']??[],true)) return false;
    // Two complete clock times or durations are directly comparable.
    if (($proposed['type']??null)==='essay' && in_array($kind=stemStudioQuantityKind($answer),['time','duration'],true)) {
        $claim=stemStudioQuantityClaim($independent);
        if ($kind==='time' ? stemStudioQuantityTime($claim) : stemStudioQuantityDuration($claim))
            return !stemStudioQuantityMatches($claim,$answer,$kind);
    }
    if (preg_match('/^(yes|no|true|false)(?:$|[.,;:!?])/iD',trim($answer),$choice) &&
        preg_match('/^(yes|no|true|false)(?:$|[.,;:!?])/iD',trim($independent),$other)) {
        $opposite=['yes'=>'no','no'=>'yes','true'=>'false','false'=>'true'];
        if ($opposite[strtolower($choice[1])]===strtolower($other[1])) return true;
    }
    $a=stemStudioExactDecimal($answer);
    $b=stemStudioExactDecimal($independent);
    if ($a!==null && $b!==null) return $a!==$b;
    if (in_array($proposed['type']??null,['number','cell','essay'],true)) {
        $left=stemStudioFieldScalar($answer);
        $right=stemStudioFieldScalar($independent);
        // "Undefined" is a legitimate result, but never the same result as
        // a finite number. Compare complete claims only: 1/0, derivations,
        // explanatory prose and explicit aliases still use the usual checks.
        if (($left && stemStudioFieldUnit($left[2]) && $right===null) ||
            ($right && stemStudioFieldUnit($right[2]) && $left===null)) {
            $other=$left?$independent:$answer;
            if (preg_match('/^(?:(?:\pL(?:_?\d{1,2})?|slope|[fg]\(x\))\h*[:=]\h*)?'.
                '(?:undefined|not\h+defined|does\h+not\h+exist|DNE|no\h+(?:real\h+)?solutions?)[.]?$/iuD',$other)) return true;
        }
        if ($left!==null && $right!==null) {
            if (!$left || !$right) return true;
            $unit=stemStudioFieldUnit($left[2]!==''?$left[2]:($target??''));
            $other=stemStudioFieldUnit($right[2]!==''?$right[2]:($target??''));
            // The same printed unit needs no table of names. "4 rods"
            // repeats "4 rods" and still differs from "5 rods".
            if ((!$unit || !$other) && $left[2]!=='' && $left[2]===$right[2] &&
                ($target===null || $target===$left[2]))
                return stemStudioFieldMagnitude($left[0],$right[1],0)!==stemStudioFieldMagnitude($right[0],$left[1],0);
            if (!$unit || !$other || $unit[0]!==$other[0] ||
                ($target!==null && $unit!==stemStudioFieldUnit($target))) return true;
            return stemStudioFieldMagnitude($left[0],$right[1]*$unit[2]*$other[3],$unit[1])!==
                stemStudioFieldMagnitude($right[0],$left[1]*$other[2]*$unit[3],$other[1]);
        }
    }
    if (($cell || ($proposed['type']??null)==='string') && empty($proposed['accept'])) {
        // A sentence stop on a short label cannot hide a different name.
        // Keep formula notation, explicit aliases and the original case rule.
        $word=rtrim($independent,'.!?');
        if ($word!==$independent && preg_match('/^\pL[\pL\pM ]{0,50}$/uD',$answer) &&
            preg_match('/^\pL[\pL\pM ]{0,50}$/uD',$word)) {
            if (str_contains($independent,'?') || str_contains($independent,'..')) return true;
            $independent=rtrim($word);
        }
    }
    if (($cell || ($proposed['type']??null)==='string') &&
        preg_match('/^\pL[\pL\pM\pN +⁺⁻-]{0,50}$/uD',$independent) &&
        preg_match('/^\pL[\pL\pM\pN +⁺⁻-]{0,50}$/uD',$answer)) {
        [$answer,$independent]=[stemStudioPlainSubscripts($answer),stemStudioPlainSubscripts($independent)];
        return $cell || !empty($proposed['caseSensitive']) ? $answer!==$independent :
            mb_strtolower($answer)!==mb_strtolower($independent);
    }
    return false;
}

function stemStudioLocalFieldConflict(string $prompt,string $answer): bool {
    $plain=stemStudioFieldExpression($prompt);
    if ($plain===null || stemStudioFieldScalar($answer)===null) return false;
    $rule=stemStudioIndependentNumber($plain);
    if (!$rule || !is_finite((float)$rule[0]) || abs($rule[0])>1e12 || round($rule[0],8)!==(float)$rule[0]) return false;
    return stemStudioFieldContradicts(['type'=>'number','answer'=>$answer],number_format($rule[0],8,'.',''),
        $rule[2]??stemStudioDestinationUnit($prompt));
}

// All or none. Only a fresh, independently source-checked arithmetic list
// can bypass the writer. Check each result again using the inverse relation.
// Other instructions, givens, attached art and supplied keys always opt out.
function stemStudioFillArithmeticFields(array &$q): bool {
    // A mismatch about printed points does not change the operands. Keep
    // local keys and the source hold instead of dispatching a paid solve.
    $onlyCredit=!empty($q['sourcePointsReview']) && ($q['sourceWarning']??null)===stemStudioCreditNotice();
    if (empty($q['worksheetImport']) || !empty($q['approved']) || ($q['type']??null)!=='multipart' ||
        ($q['sourceCheck']['version']??null)!==1 || !is_string($q['sourceCheck']['pageHash']??null) ||
        !preg_match('/^[a-f0-9]{64}$/D',$q['sourceCheck']['pageHash']) ||
        (!$onlyCredit && !empty($q['sourceWarning'])) || array_intersect(array_keys($q),['referenceKey','pin','variants','bestOf',
            'diagram','figure','rubric','hintNotes','answerCheck','answerSeal','qid','tolerance','sigfigs','units']) ||
        count($q['parts']??[])<2 || count($q['parts'])>8 ||
        count($q['responseLayout']['fields']??[])!==count($q['parts']) ||
        ($q['responseLayout']['owner']??null)!==0 || ($q['responseLayout']['figureBox']??null)!==[] ||
        !preg_match('/^(?:Calculate|Evaluate)(?: each(?: expression)?)?[.:]?$/iD',trim($q['prompt']))) return false;
    $solved=[];
    $style=null;
    foreach ($q['parts'] as $i=>$part) {
        if (($part['type']??null)!=='essay' || array_diff(array_keys($part),['type','prompt','points']) ||
            ($q['responseLayout']['fields'][$i]['kind']??null)!=='value' ||
            ($q['responseLayout']['fields'][$i]['box']??null)!==[]) return false;
        $prefix='';
        if (preg_match('/^\h*([a-z]|\d{1,2})([.)])\h+/i',$part['prompt'],$label)) {
            $number=ctype_digit($label[1]);
            if (strtolower($label[1])!==($number ? (string)($i+1) : chr(97+$i))) return false;
            $prefix=($number?'number':'letter').$label[2];
        }
        $style??=$prefix;
        if ($style!==$prefix) return false;
        $plain=stemStudioFieldExpression($part['prompt']);
        if (!$plain || !preg_match('/^(-?\d{1,4})\s*([+*×÷-])\s*(-?\d{1,4})$/Du',$plain,$m)) return false;
        $answer=stemStudioArithmeticValue($plain);
        if ($answer===null) return false;
        [$a,$b]=[(int)$m[1],(int)$m[3]];
        $verified=match ($m[2]) {
            '+'=>$answer-$b===$a,
            '-'=>$answer+$b===$a,
            '*','×'=>$b===0 ? $answer===0 : ($answer%$b===0 && intdiv($answer,$b)===$a),
            '÷'=>$b!==0 && $answer*$b===$a
        };
        if (!$verified) return false;
        $solved[]=stemStudioKeyedPart($part,'value','number',(string)$answer,$q);
    }
    if (array_unique(array_column($solved,'type'))!==['number']) return false;
    $q['parts']=$solved;
    stemStudioRecordCheck($q,'arithmetic-fields');
    return true;
}
