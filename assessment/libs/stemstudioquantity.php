<?php
// Opt-in scoring for imported scientific quantities. Parse a single number
// directly, without evaluating an expression or trusting a client-side value.
global $allowedmacros;
$allowedmacros[]='stemstudioquantityscore';
$allowedmacros[]='stemstudiotablealias';
$allowedmacros[]='stemstudiowrittenquantity';
$allowedmacros[]='stemstudioblankcoefficient';
$allowedmacros[]='stemstudiotableshare';
$allowedmacros[]='stemstudiowithunit';
$allowedmacros[]='stemstudioexactexpression';
$allowedmacros[]='stemstudioroundedkey';
$allowedmacros[]='stemstudiomargin';
$allowedmacros[]='stemstudiowordform';
$allowedmacros[]='stemstudiodollarsign';
$allowedmacros[]='stemstudioelementpair';
$allowedmacros[]='stemstudiopair';
$allowedmacros[]='stemstudiocomplex';
$allowedmacros[]='stemstudiosignword';
$allowedmacros[]='stemstudioelectron';
$allowedmacros[]='stemstudiosamedigits';
$allowedmacros[]='stemstudiosigned';
$allowedmacros[]='stemstudiohassign';

// The number forms compare one key. Give them the rounded value when that is
// the number typed; the number scorer still decides, so a miss only refuses.
function stemstudioroundedkey($response,$key,$rounded) {
    if (!is_string($response) || strlen($response)>128 || !is_scalar($rounded)) return $key;
    require_once __DIR__.'/../DecimalComparison.php';
    $text=str_replace('−','-',$response);
    preg_match_all('/-?(?:\d{1,3}(?:,\d{3})+|\d+)?(?:\.\d+)?(?:[eE][+-]?\d+)?/',$text,$found);
    foreach ($found[0] as $number) {
        $number=str_replace(',','',$number);
        if (is_numeric($number) && \IMathAS\assessment\DecimalComparison::within($number,(string)$rounded,'0')===true)
            return $rounded;
    }
    return $key;
}

// Whether an imported expression has the key's value, with no margin. The
// expression scorer still decides what else is right about the response.
function stemstudioexactexpression($response,$keys,$variables,$domain=''): int {
    if (!is_string($response) || !is_string($keys) || !is_string($variables) || !is_string($domain)) return 0;
    require_once __DIR__.'/../../includes/worksheetexpressionexact.php';
    return (int)stemStudioExpressionAgrees($response,$keys,$variables,$domain);
}

// A number written with the unit of its key, on an imported field that does
// not ask for units. $bare also takes the number alone.
function stemstudiowithunit($response,$keys,$unit,$tolerance,$bare=''): int {
    if (!is_string($response) || !is_string($keys) || !is_string($unit) || !is_string($tolerance)) return 0;
    require_once __DIR__.'/../../includes/worksheetprintedunit.php';
    return (int)stemStudioPrintedUnitMatches($response,$keys,$unit,$tolerance,$bare==='bare');
}

// The name of an element with its own symbol after it. Symbols keep their case.
function stemstudioelementpair($response,$name,$symbol): int {
    if (!is_string($response) || strlen($response)>60 || !is_string($name) || !is_string($symbol)) return 0;
    return (int)(preg_match('/^\s*(?i:'.preg_quote($name,'/').')\s*\(\s*'.preg_quote($symbol,'/').'\s*\)\s*\.?\s*$/uD',
        normalizemathunicode($response))===1);
}

// A simplified complex integer has at most one real and one imaginary
// term. Accept either order, ±i, explicit multiplication and Unicode minus.
// Do not grant credit for copying the unsimplified problem into the box.
function stemstudiocomplex($response,$real,$imag): int {
    if (!is_string($response) || strlen($response)>96 || preg_match('/\d\h+\d/u',$response)) return 0;
    $s=preg_replace('/\h+/u','',strtr($response,['−'=>'-','·'=>'*','×'=>'*']));
    if (!$s) return 0;
    if ($s[0]==='(' && str_ends_with($s,')')) $s=substr($s,1,-1);
    $pieces=preg_split('/(?<!^)(?=[+-])/D',$s);
    if (count($pieces)>2) return 0;
    $parts=[];
    foreach ($pieces as $term) {
        if (!preg_match('/^([+-]?)(?:(\d{1,8})(?:\.0+)?(\*?i)?|(i))$/D',$term,$m)) return 0;
        $index=str_ends_with($term,'i')?1:0;
        if (isset($parts[$index])) return 0;
        $parts[$index]=($m[1]==='-'?-1:1)*(($m[2]??'')===''?1:(int)$m[2]);
    }
    return (int)(($parts[0]??0)==$real && ($parts[1]??0)==$imag);
}

// A two-item pair, "a, b" or "(a, b)", in order. A slash joins signs only.
// Case is exact, as "T, t" are alleles, except for two ordinary words and
// the "N" of a sign legend.
function stemstudiopair($response,$first,$second,$exact=false): int {
    if (!is_string($response) || strlen($response)>80 || !is_string($first) || !is_string($second)) return 0;
    if (!preg_match('~^(\()?\s*([^,/()]+?)\s*([,/])\s*([^,/()]+?)\s*(?(1)\))$~uD',
        trim(strtr($response,['−'=>'-','–'=>'-'])),$m)) return 0;
    $signs=['+','-','N','0'];
    if ($m[3]==='/' && !(in_array($first,$signs,true) && in_array($second,$signs,true))) return 0;
    $words=preg_match('/^\p{L}{3,}$/u',$first) && preg_match('/^\p{L}{3,}$/u',$second);
    $same=static fn(string $given,string $item): bool => $given===$item ||
        (!$exact && ($words || $item==='N') && mb_strtolower($given)===mb_strtolower($item));
    return (int)($same($m[2],$first) && $same($m[4],$second));
}

// "-", "(-)" or "negative (-)" for a negative charge, and the same for "+".
function stemstudiosignword($response,$sign): int {
    if (!is_string($response) || strlen($response)>40 || ($sign!=='+' && $sign!=='-')) return 0;
    $text=rtrim(mb_strtolower(preg_replace('/\s+/u','',strtr($response,['−'=>'-','–'=>'-','‑'=>'-']))),'.');
    $word=$sign==='-'?'negative':'positive';
    return (int)in_array($text,[$sign,"($sign)","$word($sign)"],true);
}

// The symbol of an electron, with its sign.
function stemstudioelectron($response): int {
    return (int)(is_string($response) && in_array(trim($response),['e-','e⁻','e−','e–'],true));
}

// The same formula with plain or subscript digits. Case and order are exact.
// A charged formula takes only its listed spellings.
function stemstudiosamedigits($response,$keys,$exact=[]): int {
    if (!is_string($response) || strlen($response)>120 || !is_array($keys) || !is_array($exact)) return 0;
    if (in_array(trim($response),$exact,true)) return 1;
    $plain=static fn(string $v)=>trim(strtr($v,['₀'=>'0','₁'=>'1','₂'=>'2','₃'=>'3','₄'=>'4','₅'=>'5',
        '₆'=>'6','₇'=>'7','₈'=>'8','₉'=>'9']));
    foreach ($keys as $key) if (is_string($key) && $plain($response)===$plain($key)) return 1;
    return 0;
}

// Whether a response carries a sign, and a number too where one is required.
function stemstudiosigned($response,$number=false): bool {
    return is_string($response) && preg_match('/[+\-−–⁺⁻±]/u',$response)===1 &&
        (!$number || preg_match('/[0-9⁰¹²³⁴-⁹]/u',$response)===1);
}

// Whether a response is signed with one of the given signs.
function stemstudiohassign($response,$signs,$exact=[]): bool {
    if (!is_string($response) || !is_string($signs) || !is_array($exact)) return false;
    // A spelling the card lists is its own answer, signs and all.
    if (in_array(mb_strtolower(trim($response)),array_map('mb_strtolower',$exact),true)) return false;
    $text=strtr($response,['−'=>'-','–'=>'-','⁻'=>'-','⁺'=>'+','±'=>'+-']);
    return (str_contains($signs,'+') && str_contains($text,'+')) ||
        (str_contains($signs,'-') && preg_match('/(?<![\p{L}])-|\d-/u',$text)===1);
}

// Money written where the question does not ask for it.
function stemstudiodollarsign($response): int {
    return (int)(is_string($response) && preg_match('/[$\x{ff04}\x{fe69}]/u',$response)===1);
}

// A share of a whole typed as a fraction or a percent: exactly the keyed
// decimal, with no rounding. Plain numbers are graded by the number part.
function stemstudiotableshare($response,$key): int {
    if (!is_string($response) || strlen($response)>40 || !is_string($key) || !is_numeric($key)) return 0;
    $given=trim(preg_replace('/\s+/u',' ',normalizemathunicode($response))??'');
    if (preg_match('/^(\d{1,9}) ?\/ ?(\d{1,9})$/D',$given,$m)) {
        if ((int)$m[2]===0) return 0;
        $value=(int)$m[1]/(int)$m[2];
    } elseif (preg_match('/^(\d{1,3}(?:\.\d{1,9})?|\.\d{1,9}) ?(?:%|percent)$/iD',$given,$m)) $value=(float)$m[1]/100;
    else return 0;
    if ((float)$key===0.0 || (float)$key===1.0) return (int)((float)$value===(float)$key);
    return (int)(abs($value-(float)$key)<=1e-9);
}

// An imported balancing equation: an empty box whose coefficient is 1 counts
// once every other coefficient ($required) is written and the equation is not
// left wholly blank ($others). Anything else is graded as usual.
function stemstudioblankcoefficient($own,$required,$others) {
    if (!($own===null || (is_string($own) && trim($own)===''))) return '';
    if (!is_array($required) || !is_array($others)) return '';
    $written=static fn($v): bool => is_scalar($v) && preg_match('/^\h*[1-9]\d{0,2}\h*$/D',(string)$v)===1;
    foreach ($required as $value) if (!$written($value)) return '';
    return array_filter($others,$written) ? 1 : '';
}

// One clock time, duration, angle or measurement, graded exactly. Extra
// spellings entered by a teacher stay literal alternatives.
function stemstudiowrittenquantity($response,$key,$kind,$unit='',...$alternates): int {
    if (!is_string($response) || strlen($response)>100 || !is_string($key) || !is_string($kind) ||
        !is_string($unit)) return 0;
    require_once __DIR__.'/../../includes/worksheetquantitygrading.php';
    // "measure+bare+near": the rules stated on stemStudioQuantityMatches.
    $rules=explode('+',$kind);
    if (stemStudioQuantityMatches($response,$key,$rules[0],$unit,
        in_array('bare',$rules,true),in_array('near',$rules,true))) return 1;
    $given=stemStudioQuantityText($response);
    foreach ($alternates as $alternate) {
        if (is_string($alternate) && $given!=='' && strcasecmp($given,stemStudioQuantityText($alternate))===0) return 1;
    }
    return 0;
}

// Optional literal alternatives for an otherwise numeric worksheet cell.
// Use the native string field's Unicode and whitespace rules. The caller
// leaves every nonmatch to the ordinary number scorer, including blanks.
function stemstudiotablealias($response,$words,$literals): int {
    if (!is_string($response) || strlen($response)>8000 || !is_array($words) || !array_is_list($words) ||
        !is_array($literals) || !array_is_list($literals) || count($words)+count($literals)>8) return 0;
    $clean=static fn($value)=>trim(preg_replace('/\s+/u',' ',normalizemathunicode($value))??'');
    $given=$clean($response);
    if ($given==='' || is_numeric($given)) return 0;
    $match=false;
    foreach ([$words,$literals] as $sensitive=>$list) {
        foreach ($list as $alias) {
            if (!is_string($alias) || mb_strlen($alias)>120 || preg_match('/[\x00-\x1f\x7f]/',$alias)) return 0;
            $key=$clean($alias);
            if ($key==='' || is_numeric($key) || stripos($key,'*or*')!==false) return 0;
            if ($sensitive ? $key===$given : strtoupper($key)===strtoupper($given)) $match=true;
        }
    }
    return (int)$match;
}

function stemstudioquantityscore($response,$key,$limit,$mode='legacy'): int {
    if (!is_scalar($response) || strlen((string)$response)>128 ||
        !is_numeric($key) || !is_finite((float)$key) || !is_numeric($limit) ||
        !is_finite((float)$limit) || $limit<0 ||
        !in_array($mode,['legacy','number','relative','scientific'],true)) return 0;
    $text=str_replace('−','-',trim((string)$response));
    if ($mode!=='legacy') require_once __DIR__.'/../DecimalComparison.php';
    // A best-of answer without the scientific notation hint is still
    // an ordinary numeric box. Blanks never represent zero.
    if ($mode==='number' || $mode==='relative') {
        // Accept one consistently grouped number. Never join pasted answers
        // or turn a misplaced thousands separator into an extra digit.
        $text=trim(preg_replace('/\p{Zs}/u',' ',$text)??'');
        $text=str_replace(['‒','–','—','―'],'-',$text);
        if (str_contains($text,',') || str_contains($text,' ')) {
            if ((!empty($GLOBALS['CFG']['nocommathousandsseparator']) && str_contains($text,',')) ||
                !preg_match('/^[+-]?\d{1,3}([, ])\d{3}(?:\1\d{3})*(?:\.\d*)?(?:[eE][+-]?\d+)?$/D',$text,$groups)) return 0;
            $text=str_replace($groups[1],'',$text);
        }
        if (!is_numeric($text) || !is_finite((float)$text)) return 0;
        if ($mode==='relative') return (int)(abs((float)$text-(float)$key)<(float)$limit);
        return (int)(\IMathAS\assessment\DecimalComparison::within($text,$key,$limit)===true);
    }
    if (preg_match('/^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D',$text)) $text=str_replace(',','',$text);
    if (!preg_match('/^([+-]?(?:\d+(?:\.\d*)?|\.\d+))'.
        '(?:[eE]([+-]?\d{1,3})|\h*[×xX*·⋅]\h*10(?:\h*\^\h*([+-]?\d{1,3})|([⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹]{1,3})))?$/uD',
        $text,$m,PREG_UNMATCHED_AS_NULL)) return 0;
    $power=$m[2]??$m[3]??strtr($m[4]??'0',['⁻'=>'-','⁺'=>'+','⁰'=>'0','¹'=>'1','²'=>'2',
        '³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9']);
    $decimal=$m[1].'e'.$power;
    $value=(float)$decimal;
    if (!is_finite($value) || ($value==0 && (float)$m[1]!=0)) return 0;
    if ($mode==='scientific') return (int)(\IMathAS\assessment\DecimalComparison::within($decimal,$key,$limit)===true);
    // Already published controls and default relative tolerances supply
    // their original exclusive floating-point limit as the third argument.
    return (int)(abs($value-$key)<$limit);
}

// A margin the teacher turned on for this box.
function stemstudiomargin($response,$places,$rounded,$also,$units,$required) {
    require_once __DIR__.'/../../includes/worksheetroundingrules.php';
    return stemStudioMarginMatch($response,(int)$places,(string)$rounded,(array)$also,(array)$units,(bool)$required);
}

// A word answer ending in one period, or with one article in front. Without
// $articles only "the" may be, so "a" cannot negate the word.
function stemstudiowordform($response,$keys,$articles=false) {
    if (!is_string($response)) return false;
    $text=mb_strtolower(trim(preg_replace('/\s+/u',' ',str_replace('’',"'",$response))));
    $text=preg_replace('/\.$/D','',$text);
    $text=preg_replace($articles?'/^(?:a|an|the) /u':'/^the /u','',rtrim($text));
    $keys=array_map(static fn($key)=>mb_strtolower(str_replace('’',"'",$key)),$keys);
    return $text!=='' && in_array($text,$keys,true);
}
