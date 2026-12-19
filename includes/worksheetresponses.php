<?php
// Per-letter keys for lettered parts that arrive with one shared key.
// Ported from the PC2 candidate (patch 3c06749b, worksheetresponses.php) so
// a later merge of the full file resolves to the same functions.
require_once __DIR__.'/stemstudioformulamass.php';

// Entry point (same name as the PC2 candidate). This branch carries only the
// multipart path: lettered parts that share one key. A choice of parts
// ("answer any two") needs a teacher's scoring decision and is left alone.
function stemStudioRecoverResponseKeys(array &$q): void {
    if (empty($q['worksheetImport']) || !empty($q['approved']) || !empty($q['variants']) ||
        !is_string($q['referenceKey']??null) || !is_string($q['prompt']??null) || ($q['type']??'')!=='multipart') return;
    if (preg_match('/\b(?:choose|complete|answer|solve|do)\s+(?:a\s+minimum\s+of\s+|any\s+|at\s+least\s+|only\s+)?(?:[1-9]|one|two|three|four|five)\s+(?:out\s+)?of\s+(?:the\s+)?(?:[2-9]|two|three|four|five|six|following)\b/iu',$q['prompt'])) return;
    stemStudioRecoverLetteredParts($q);
}

// Split only an ordered, one-to-one private reference. A checked essay is
// not approval for a new scoring format, even if every part is recoverable.
function stemStudioRecoverLetteredParts(array &$q): void {
    $parts=$q['parts']??null;
    if (!is_array($parts) || !array_is_list($parts) || count($parts)<2 || count($parts)>8 ||
        isset($q['bestOf']) || !preg_match('/^\h*[a-h][.)]\h+/imu',$q['referenceKey'])) return;
    foreach ($parts as $part) {
        if (($part['type']??null)!=='essay' || !is_string($part['prompt']??null) ||
            array_diff(array_keys($part),['type','prompt','points','pin'])) return;
    }
    if (!preg_match('/^\h*[a-h][.)]\h+/iu',$parts[0]['prompt'])) return;
    $lines=preg_split('/\R/u',trim($q['referenceKey']));
    if (preg_match('/^Use\h+.+$/iu',$lines[0])) array_shift($lines);
    $hold=static function(string $warning) use (&$q): void {
        unset($q['answerSeal'],$q['answerCheck']);
        if (!str_contains($q['sourceWarning']??'',$warning))
            $q['sourceWarning']=trim(($q['sourceWarning']??'').' '.$warning);
        stemStudioUpdateVerification($q);
    };
    $manual=[];
    foreach ($parts as $i=>$part) {
        $letter=chr(97+$i);
        $pattern='/^\h*'.$letter.'[.)]\h+(.+)$/iuD';
        if (count($parts)!==count($lines) || !preg_match($pattern,trim($part['prompt']),$p) ||
            !preg_match($pattern,trim($lines[$i]),$k) ||
            preg_match('/_{2,}|\[blank\]|\h+[a-h][.)]\h+/iu',$k[1])) {
            $hold(_('Check the part labels and missing answers. The private reference could not be matched in order.'));
            return;
        }
        $answer=trim($k[1]);
        $converted=stemStudioLetteredField($part,$q['prompt'],$p[1],$answer);
        if ($converted===null) {
            $parts[$i]['referenceKey']=$answer;
            $manual[]=$letter;
        } else $parts[$i]=$converted;
    }
    // Keep the complete source reference, including any method or work, for
    // teacher comparison. Only native prompt and answer fields are compiled.
    $q['parts']=$parts;
    $hold($manual ? sprintf(_('Review the written responses (%s). Check the source, formulas, molar masses and units before assigning.'),implode(', ',$manual)) :
        _('Check each matched answer, its units and the point values before assigning.'));
}

// Parse one printed result without interpreting arbitrary expressions.
function stemStudioLetteredQuantity(string $text): ?array {
    if (!preg_match('~^([+−-]?\d{1,12}(?:\.(\d{1,12}))?)(?:\h*[×x]\h*10(?:\^([+−-]?\d{1,2})|([⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹]{1,2})))?(?:\h*(g|mol|moles?|molecules?|formula units?|atoms?|g/mol|amu))?$~uD',$text,$m)) return null;
    $exponent=$m[3]??'';
    if ($exponent==='') $exponent=strtr($m[4]??'',['⁺'=>'+','⁻'=>'-','⁰'=>'0','¹'=>'1','²'=>'2',
        '³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9']);
    $power=(int)str_replace('−','-',$exponent);
    if (abs($power)>30) return null;
    $number=str_replace('−','-',$m[1]).($power?'e'.$power:'');
    $decimals=strlen($m[2]??'');
    $tolerance=$decimals || $power ? 0.5*10**($power-$decimals) : 0;
    return ['number'=>$number,'tolerance'=>(string)$tolerance,'unit'=>$m[5]??''];
}

// A proposed worked conversion must agree independently with the given
// substance. Never turn a wrong divisor (e.g. oxygen's mass for F₂) into a key.
function stemStudioLetteredConversion(string $entry,string $work,array $result): bool {
    if (!preg_match('/^(.+?)\h+of\h+(?:[^,]+,\h*)?([A-Za-z0-9₀-₉()]+)\.?$/uD',$entry,$m) ||
        !($given=stemStudioLetteredQuantity($m[1])) || (float)$given['number']<=0 ||
        ($mass=stemStudioFormulaMass($m[2]))===null) return false;
    if (preg_match('~(\d+(?:\.\d+)?)\h*g\h*/\h*mol\b~u',$work,$w) &&
        abs((float)$w[1]-$mass)>max(0.01,$mass*0.001)) return false;
    $factor=static fn($unit)=>match($unit) {
        'mol','mole','moles'=>1, 'g'=>$mass,
        'molecules','molecule','formula unit','formula units'=>6.02214076e23,
        default=>null
    };
    $from=$factor($given['unit']);
    $to=$factor($result['unit']);
    if (!$from || !$to || $from===$to) return false;
    $expected=(float)$given['number']*$to/$from;
    return (float)$result['number']>0 && abs((float)$result['number']-$expected)<=(float)$result['tolerance']+$expected*1e-12;
}

function stemStudioLetteredField(array $part,string $prompt,string $entry,string $answer): ?array {
    $directions=$prompt."\n".$entry;
    if (mb_strlen($part['prompt'])>1930 || stemStudioNumberNeedsNotation($directions) ||
        stemStudioRequestsWork($directions) ||
        preg_match('/\b(?:explain|justify|prove|derive|describe|draw|sketch|scientific notation)\b/iu',$directions) ||
        preg_match('/_{2,}|\[blank\]/iu',$entry)) return null;
    $work='';
    if (preg_match('/^(.+)\h*=\h*([^=]+)$/uD',$answer,$m)) {
        $work=$m[1];
        $answer=trim($m[2]);
    }
    $value=stemStudioLetteredQuantity($answer);
    // Some worked keys repeat the substance after the final unit, e.g. "g F₂".
    if (!$value && $work!=='' && preg_match('/^(.+\h+g)\h+([A-Za-z0-9₀-₉()]+)$/uD',$answer,$m) &&
        preg_match('/\h'.preg_quote($m[2],'/').'\.?$/uD',$entry)) $value=stemStudioLetteredQuantity($m[1]);
    if (($work!=='' || preg_match('/^\d.*\b(?:g|mol|moles?|molecules?|formula units?)\h+of\h+/u',$entry)) &&
        (!$value || !stemStudioLetteredConversion($entry,$work,$value))) return null;
    if ($value) {
        if ($value['unit']==='g/mol' && stemStudioMolarMassValue($entry,$answer)===null) return null;
        $part['type']='number';
        $part['number']=$value['number'];
        $part['tolerance']=$value['tolerance'];
        if ($value['unit']!=='') $part['prompt'].=' '.sprintf(_('Enter the number in %s.'),$value['unit']);
        return $part;
    }
    if (mb_strlen($answer)>120) return null;
    if (stemStudioFormulaMass($answer)!==null) {
        $part['casesensitive']='1';
        $sub=array_combine(range(0,9),preg_split('//u','₀₁₂₃₄₅₆₇₈₉',-1,PREG_SPLIT_NO_EMPTY));
        $plain=strtr($answer,array_flip($sub));
        $alternate=$plain===$answer?strtr($answer,$sub):$plain;
        if ($alternate!==$answer) $part['blankalt1']=$alternate;
    } elseif (preg_match('/^(group|period)\h+([1-9]|1[0-8])$/iD',$answer,$m)) {
        if (strcasecmp($m[1],'period')===0 && (int)$m[2]>7) return null;
        $part['blankalt1']=$m[2];
    } elseif (!preg_match('/^[A-Za-z]{3,15}$/D',$answer) ||
        !preg_match('/\bname(?:s)?\b/iu',$prompt) || !preg_match('/\b(?:elements?|periodic table)\b/iu',$prompt) ||
        !preg_match('/^[A-Z][a-z]?$/D',$entry) || stemStudioFormulaMass($entry)===null ||
        preg_match('/^(?:none|unknown|uncertain|depends|undetermined|unspecified|missing|blank|TBD)$/iD',$answer)) return null;
    $part['type']='string';
    $part['prompt'].=' ___';
    $part['blankanswer']=$answer;
    return $part;
}

if (!function_exists('stemStudioMolarMassValue')) {
function stemStudioMolarMassValue(string $formula,string $answer): ?string {
    $mass=stemStudioFormulaMass($formula);
    if ($mass===null || !preg_match('/^(\d{1,8}(?:\.\d{1,8})?)\h*g\h*\/\h*mol\h*$/uD',$answer,$m) ||
        abs($mass-(float)$m[1])>max(0.01,$mass*0.001)) return null;
    return $m[1].' g/mol';
}
}
