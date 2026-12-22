<?php
require_once __DIR__.'/worksheetdecimal.php';

// Only a fixed set of simple, case-sensitive symbols may enter a native
// grading rule. Compound units and equivalence remain on the normal path.
const STEM_STUDIO_UNIT_SYMBOLS=['mm','cm','m','km','mg','g','kg','mL','L','s','min','h','mol','N','J','W','V','A','Hz','Pa','kPa'];
const STEM_STUDIO_QUANTITY_UNITS=[
    'length'=>'m','height'=>'m','distance'=>'m','displacement'=>'m','width'=>'m','mass'=>'g','volume'=>'L',
    'time'=>'s','duration'=>'s','speed'=>'m/s','velocity'=>'m/s','force'=>'N','energy'=>'J','current'=>'A',
    'power'=>'W','voltage'=>'V','resistance'=>'Ω','frequency'=>'Hz','pressure'=>'Pa'
];

function stemStudioUnitSymbolRule(string $symbol): string {
    if (!in_array($symbol,STEM_STUDIO_UNIT_SYMBOLS,true)) {
        throw new InvalidArgumentException(_('Choose a supported unit symbol or allow equivalent measurements.'));
    }
    // Match the symbol against the original spelling. The native scorer
    // independently enforces legal thousands groups and site comma rules.
    return 'ignore_case,0,ignore_commas,1,regex:^[+-]?(?:[0-9]+(?:[.][0-9]*)?|[.][0-9]+)(?:[Ee][+-]?[0-9]+)?'.$symbol.'$,=1';
}

function stemStudioUnitSymbolHint(array $part): string {
    if (($part['type']??null)!=='number' || ($part['exactUnit']??null)!==true) return '';
    $symbol=stemStudioText($part['units']??'',60);
    if (!in_array($symbol,STEM_STUDIO_UNIT_SYMBOLS,true)) return '';
    return '<small>'.encodeQuickQuestionText(sprintf(_('Type %s after the number, using this capitalization.'),$symbol)).'</small>';
}

// Check the rest of the *same field*, including shared directions. A
// printed suffix and a second, typed suffix would leave two answer sites.
// Look for an output direction, never select a unit from the given data.
function stemStudioSymbolContextConflict(string $text,string $symbol): bool {
    if (stemStudioPrintedUnit(stemStudioWorksheetLiteralText($text))!==null) return true;
    $unit='(?:'.stemStudioUnitSymbols().'|(?:(?:milli|centi|kilo)?(?:met(?:re|er)|gram|lit(?:re|er))|'.
        'second|minute|hour|mole|newton|joule|watt|volt|ampere|kilopascal|pascal)s?|hertz)(?![\pL\d])';
    if (preg_match('~\b'.$unit.' (?:or|and/or) '.$unit.'~iu',$text)) return true;
    $direction='(?:give|write|record|report|enter|type|express|state|calculate|compute|find|convert|'.
        'what is|how many|answers?|responses?|results?)';
    // A decimal point in a conversion is not a sentence boundary.
    $request='(?:'.$direction.' (?:[^.?!;]|\.(?=\d)){0,100}?\b(?:in|to|using)|use|using|units?:)';
    if (!preg_match_all('~\b'.$request.' ('.$unit.')(?=\s*(?:[,.;!?)]|$|(?:for|only|throughout|in|on|as)\b))~iu',$text,$matches))
        return false;
    require_once __DIR__.'/worksheetlocalfields.php';
    foreach ($matches[1] as $target) {
        if ($target===$symbol) continue;
        // Full names can reinforce the chosen symbol. Case-distinct short
        // symbols, scales and unsupported destinations require review.
        if (strlen($target)<=3 || stemStudioFieldUnit($target)!==stemStudioFieldUnit($symbol)) return true;
    }
    return false;
}

// Check a direct restatement ("The pressure was 85 Pa. Report ... kPa").
// Never extract one number from a word problem to grade a calculation.
// A match only removes this veto. Source and blind checks still apply.
function stemStudioSymbolReadingConflict(string $text,string $requested,string $symbol,?string $answer): bool {
    require_once __DIR__.'/worksheetlocalfields.php';
    $dimension=stemStudioFieldUnit($symbol)[0]??null;
    if (isset(STEM_STUDIO_QUANTITY_UNITS[$requested]) && STEM_STUDIO_QUANTITY_UNITS[$requested]!==$dimension) return true;
    $quantity=implode('|',array_keys(STEM_STUDIO_QUANTITY_UNITS));
    if (!preg_match('~(?:^|[.?!] (?:\([a-z0-9]+\)|[a-z0-9]+[.)]) )(?:the )?(?:(?:net|signed|measured) )?'.
        '('.$quantity.') (?:is|was|measures|measured|equals|=) ([+−-]?(?:[\d,]+(?:\.\d+)?|\.\d+)(?:[eE][+-]?\d+)?)'.
        ' ?([a-zΩµμ]+(?:/[a-z]+)?)\.?$~iuD',trim($text),$m)) return false;
    $name=strtolower($m[1]);
    if (isset(STEM_STUDIO_QUANTITY_UNITS[$requested]) && $requested!==$name) return false;
    $unit=match (strtolower($m[3])) {
        'pascal','pascals'=>'Pa','kilopascal','kilopascals'=>'kPa','watt','watts'=>'W','hertz'=>'Hz',
        default=>$m[3]
    };
    if (STEM_STUDIO_QUANTITY_UNITS[$name]!==$dimension || (stemStudioFieldUnit($unit)[0]??null)!==$dimension) return true;
    return $answer!==null && stemStudioFieldContradicts(['type'=>'number','answer'=>$answer.' '.$symbol],
        $m[2].' '.$unit,$symbol);
}

// "Answer in mL" can mean that mL is printed beside the field. Require
// an actual direction to type the suffix, and a single explicit symbol.
// Never derive a grade from the units in the givens or the proposed key.
function stemStudioRequestedSymbol(string $prompt,?bool &$conflict=null,?string $answer=null): ?string {
    require_once __DIR__.'/worksheetfieldkeys.php';
    $conflict=false;
    $text=trim(preg_replace('/\s+/u',' ',$prompt));
    if (!preg_match('~(?:^|(?<=[.?!]) )(?:(?:\([a-z\d]{1,3}\)|[a-z\d]{1,3}[.)]) )?'.
        '(?:enter|give|report|type|write|record) (?:(?:the |your )?(?:final |total |measured |calculated )?'.
        '(?<quantity>answer|result|value|measurement|'.implode('|',array_keys(STEM_STUDIO_QUANTITY_UNITS)).') as )?'.
        '(?:a |the )?number (?:immediately )?followed by (?:the (?:unit )?symbol )?(?<symbol>[a-z]{1,3})'.
        '(?: in (?:the same|this) (?:answer|response|field|box))?[.!]?$~iuD',$text,$match,PREG_OFFSET_CAPTURE)) return null;
    $unit=$match['symbol'][0];
    $other=substr($text,0,$match[0][1]);
    if (!in_array($unit,STEM_STUDIO_UNIT_SYMBOLS,true)) return null;
    $conflict=stemStudioSymbolReadingConflict($other,strtolower($match['quantity'][0]),$unit,$answer) ||
        stemStudioSymbolContextConflict($other,$unit) || !stemStudioBareNumberAllowed($other) ||
        stemStudioUnitInstruction($other,$remaining,false)!=='' ||
        stemStudioUnitInstruction($text,$remaining,false)!=='required' ||
        preg_match('/\b(?:equivalent|alternatives?|instead|optional|without|case insensitive|any unit|nearest|round(?:ed)?|decimal places?|digits?|significant figures?)\b/iu',$other);
    return $conflict?null:$unit;
}

// Keep the printed spelling separate from the numeric value. A blind
// solution must include the requested symbol, not a convertible substitute.
function stemStudioSymbolNumber(string $value,string $symbol): ?string {
    $value=str_replace('−','-',$value);
    if (!in_array($symbol,STEM_STUDIO_UNIT_SYMBOLS,true) ||
        !preg_match('~^([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)\h*'.$symbol.'$~uD',trim($value),$matches) ||
        stemStudioExactDecimal($matches[1])===null) return null;
    return $matches[1];
}
