<?php
// Opt-in scoring for imported scientific quantities. Parse a single number
// directly, without evaluating an expression or trusting a client-side value.
global $allowedmacros;
$allowedmacros[]='stemstudioquantityscore';
$allowedmacros[]='stemstudiotablealias';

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
