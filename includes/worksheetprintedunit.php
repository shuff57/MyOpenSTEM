<?php
// A unit printed with a key, or beside its box, on a question that does not
// ask for units. A bare number is right there, and so is the number with that
// same unit. Another unit is still wrong, and so is a converted one. Scoring
// uses this too, so it loads nothing that the engine does not already have.
require_once __DIR__.'/../assess2/questions/answerboxhelpers.php';

// Each symbol with the other ways it is written.
const STEM_STUDIO_UNIT_NAMES=[
    'mm'=>['millimeter','millimeters','millimetre','millimetres'],
    'cm'=>['centimeter','centimeters','centimetre','centimetres'],
    'm'=>['meter','meters','metre','metres'],
    'km'=>['kilometer','kilometers','kilometre','kilometres'],
    'mg'=>['milligram','milligrams'],
    'g'=>['gram','grams'],
    'kg'=>['kilogram','kilograms'],
    'mL'=>['ml','milliliter','milliliters','millilitre','millilitres'],
    'L'=>['l','liter','liters','litre','litres'],
    's'=>['sec','secs','second','seconds'],
    'min'=>['mins','minute','minutes'],
    'h'=>['hr','hrs','hour','hours'],
    'mol'=>['mole','moles'],
    'molecules'=>['molecule'],
    'atoms'=>['atom'],
    'formula units'=>['formula unit'],
    'N'=>['newton','newtons'],
    'J'=>['joule','joules'],
    'W'=>['watt','watts'],
    'V'=>['volt','volts'],
    'A'=>['amp','amps','ampere','amperes'],
    'Ω'=>['ohm','ohms'],
    'Pa'=>['pascal','pascals'],
    'Hz'=>['hertz'],
    'kPa'=>['kilopascal','kilopascals'],
    'kJ'=>['kilojoule','kilojoules'],
    'K'=>['kelvin','kelvins'],
    '°'=>['degree','degrees','deg'],
    '°C'=>['degC','° C','degree C','degrees C','deg C','degree Celsius','degrees Celsius'],
    '°F'=>['degF','° F','degree F','degrees F','deg F','degree Fahrenheit','degrees Fahrenheit'],
    '%'=>['percent'],
    'in'=>['inch','inches'],
    'ft'=>['foot','feet'],
    'mi'=>['mile','miles'],
    'yd'=>['yard','yards'],
    'lb'=>['lbs','pound','pounds'],
    'oz'=>['ounce','ounces'],
];

// One spelling for comparison, converted as the player and the scorer do.
function stemStudioUnitFold(string $text): string {
    $text=normalizemathunicode(strtr($text,['µ'=>'μ']));
    return trim(preg_replace('/[\s\p{Zs}]+/u',' ',$text)??'');
}

// [symbol, whether the unit is one this file knows] for a symbol or name.
function stemStudioUnitSymbol(string $unit): array {
    $fold=stemStudioUnitFold($unit);
    foreach (STEM_STUDIO_UNIT_NAMES as $symbol=>$names) {
        if ($fold===stemStudioUnitFold($symbol)) return [$symbol,true];
    }
    foreach (STEM_STUDIO_UNIT_NAMES as $symbol=>$names) {
        foreach ($names as $name) if ($fold===stemStudioUnitFold($name) ||
            (strlen($name)>3 && strcasecmp($fold,$name)===0)) return [$symbol,true];
    }
    return [$unit,false];
}

// Every accepted way of writing one unit, or an empty list when neither the
// unit nor its parts are known.
function stemStudioUnitSpellings(string $unit): array {
    $unit=trim($unit);
    if ($unit==='') return [];
    [$symbol,$known]=stemStudioUnitSymbol($unit);
    if ($known) return array_values(array_unique(array_merge([$unit,$symbol],STEM_STUDIO_UNIT_NAMES[$symbol])));
    // A squared or cubed unit: cm², cm^2, cm2, sq cm, square centimeters.
    if (preg_match('/^(.+?)(?:\^([23])|([²³]))$/uD',$unit,$m) && ($base=stemStudioUnitSpellings($m[1]))) {
        $power=($m[2]??'')!=='' ? $m[2] : ($m[3]==='²'?'2':'3');
        $short=$power==='2' ? ['sq','square'] : ['cu','cubic'];
        $after=$power==='2' ? 'squared' : 'cubed';
        $out=[$unit];
        foreach ($base as $one) {
            array_push($out,$one.'^'.$power,$one.($power==='2'?'²':'³'),$short[0].' '.$one,$short[0].'. '.$one,
                $short[1].' '.$one,$one.' '.$after);
            if (strlen($one)<3) $out[]=$one.$power;
        }
        return array_values(array_unique($out));
    }
    // A rate: m/s, meters per second.
    if (substr_count($unit,'/')===1) {
        [$top,$bottom]=array_map('trim',explode('/',$unit));
        $a=stemStudioUnitSpellings($top);
        $b=stemStudioUnitSpellings($bottom);
        if (!$a || !$b) return [];
        $out=[$unit];
        foreach ($a as $one) foreach ($b as $per) array_push($out,$one.'/'.$per,$one.' per '.$per);
        return array_values(array_unique($out));
    }
    // A product: N·m, N m.
    if (preg_match('/^([^·⋅*\s\/]+)\h*[·⋅*\h]\h*([^·⋅*\s\/]+)$/uD',$unit,$m) &&
        stemStudioUnitSpellings($m[1]) && stemStudioUnitSpellings($m[2]))
        return [$unit,$m[1].'·'.$m[2],$m[1].'*'.$m[2],$m[1].' '.$m[2]];
    return [];
}

// A counted word and its singular, for a unit that is a thing counted.
function stemStudioNounSpellings(string $noun): array {
    if (!preg_match('/^\p{L}{3,}s$/u',$noun)) return [$noun];
    return [$noun,preg_replace(['/ies$/','/(ch|sh|x|ss)es$/','/s$/'],['y','$1',''],$noun,1)];
}

// The unit a column heading prints after its name, or the thing it counts:
// "Wavelength (m)", "Wavelength (squares)". A letter in brackets is often a
// variable, as in "Mass (m)", so one letter must fit the named quantity.
function stemStudioColumnUnit(string $header,string $directions): ?string {
    if (preg_match('/^(?:(?:number of )?dollars|.+\bin dollars)$/iuD',trim($header))) return '$';
    if (!preg_match('/^(.+?)\h*\(\h*([^()]{1,20}?)\h*\)$/uD',trim($header),$m)) return null;
    [,$name,$unit]=$m;
    require_once __DIR__.'/worksheetquantitygrading.php';
    // "(sq cm)" is cm².
    $unit=stemStudioQuantityPowerWords($unit);
    if ($unit==='$') return '$';
    static $quantities=['m'=>'length|wavelength|amplitude|distance|height|width|depth|position|displacement|radius|diameter|perimeter',
        'g'=>'mass','s'=>'time|period|duration','h'=>'time|duration','min'=>'time|period|duration','L'=>'volume|capacity',
        'l'=>'volume|capacity','A'=>'current','N'=>'force|weight|tension|friction','J'=>'energy|work|heat','W'=>'power',
        'V'=>'voltage|potential','K'=>'temperature','°'=>'angle|bearing|temperature'];
    if (stemStudioUnitSpellings($unit)) {
        if (isset($quantities[$unit]) && !preg_match('/\b(?:'.$quantities[$unit].')\b/iu',$name)) return null;
        return $unit;
    }
    // A measure such as days or cents, or a counted noun that the directions
    // count as well.
    require_once __DIR__.'/worksheetlocalfields.php';
    $unit=mb_strtolower($unit);
    if ($unit==='dollars') return '$';
    if (!preg_match('/^\pL{3,}s$/u',$unit) || preg_match('/^(?:thousands|millions|billions|hundreds|tens|ones|tenths|'.
        'hundredths|thousandths|decimals|fractions|percents|words|digits|units|dozens)$/u',$unit) ||
        (!stemStudioFieldUnit($unit) && !preg_match('/\b'.$unit.'?\b/iu',$directions))) return null;
    return $unit;
}

// [number, unit] of a written key such as "5 cm", "12cm^3" or "$5". Only a
// unit this file knows: "5 apples" and "2 x" are not measurements.
function stemStudioKeyUnit(string $key): ?array {
    $key=trim(str_replace('−','-',$key));
    $number='(-?(?:(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d+)?|\.\d+))';
    if (preg_match('/^([$€£])\h?'.$number.'$/uD',$key,$m)) return [str_replace(',','',$m[2]),$m[1]];
    if (!preg_match('/^'.$number.'\h?([^\d\s.,+\-=][^=+~<>≈±,]{0,30})$/uD',$key,$m) ||
        !stemStudioUnitSpellings($m[2])) return null;
    return [str_replace(',','',$m[1]),trim($m[2])];
}

// A letter that is a unit's symbol and can be something else: N is north, m is
// minutes or million. The question's own wording says which.
function stemStudioUnitOtherSense(string $unit,string $wording): bool {
    static $senses=['N'=>['north|compass|bearing|latitude','newtons?|force|weight|tension'],
        'W'=>['west|compass|bearing|longitude','watts?|power'],
        'K'=>['thousands?|salary|salaries|marathon|race','kelvins?|temperatures?'],
        'm'=>['millions?|how many minutes|how long (?:does|did|will|would)|duration',
            'met(?:er|re)s?|distance|length|height|width|far|tall|m\/s|displacement|area|perimeter|speed|velocity']];
    if (!isset($senses[$unit])) return false;
    [$other,$own]=$senses[$unit];
    return preg_match('~\b(?:'.$other.')\b~iu',$wording)===1 && !preg_match('~\b(?:'.$own.')\b~iu',$wording);
}

// Whether the response is one of the keys (" or " between them), within the
// tolerance, written with the unit. $bare also allows the number alone, for a
// box whose own grading does not.
function stemStudioPrintedUnitMatches(string $response,string $keys,string $unit,string $tolerance,bool $bare=false): bool {
    if (strlen($response)>60 || !mb_check_encoding($response,'UTF-8') || preg_match('/[\x00-\x1f\x7f]/',$response))
        return false;
    $text=stemStudioUnitFold(str_replace('−','-',$response));
    $number='([+-]?(?:(?:\d{1,3}(?:,\d{3})+|\d+)(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)';
    $money=in_array($unit,['$','€','£'],true);
    if ($money && preg_match('/^(-?)'.preg_quote($unit,'/').' ?'.$number.'$/uD',$text,$m)) {
        $value=$m[1].$m[2];
    } else {
        if (!preg_match('/^'.$number.'(?: ?(?![\d.,+\-])(.+?))??\.?$/uD',$text,$m)) return false;
        $value=$m[1];
        $written=$m[2]??'';
        if ($written==='') {
            if (!$bare) return false;
        } else {
            $known=$money ? ($unit==='$'?['dollar','dollars']:($unit==='€'?['euro','euros']:['pound','pounds'])) :
                stemStudioUnitSpellings($unit);
            $spellings=$known ?: stemStudioNounSpellings($unit);
            $found=false;
            foreach ($spellings as $spelling) {
                $spelling=stemStudioUnitFold($spelling);
                // Names ignore capitals. Symbols keep them: mm is not Mm.
                if ($written===$spelling || ((!$known || preg_match('/^[a-z ]{4,}$/iD',$spelling)) &&
                    strcasecmp($written,$spelling)===0)) {
                    $found=true;
                    break;
                }
            }
            if (!$found) return false;
        }
    }
    require_once __DIR__.'/../assessment/DecimalComparison.php';
    $value=str_replace(',','',$value);
    foreach (explode(' or ',$keys) as $key) {
        if (\IMathAS\assessment\DecimalComparison::within($value,trim($key),$tolerance)===true) return true;
    }
    return false;
}
