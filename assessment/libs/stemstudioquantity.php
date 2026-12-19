<?php
// Opt-in scoring for imported scientific quantities. Parse a single number
// directly, without evaluating an expression or trusting a client-side value.
global $allowedmacros;
$allowedmacros[]='stemstudioquantityscore';

function stemstudioquantityscore($response,$key,$limit): int {
    if (!is_scalar($response) || strlen((string)$response)>128 ||
        !is_numeric($key) || !is_finite((float)$key) || !is_numeric($limit) ||
        !is_finite((float)$limit) || $limit<=0) return 0;
    $text=str_replace('−','-',trim((string)$response));
    if (preg_match('/^[+-]?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D',$text)) $text=str_replace(',','',$text);
    if (!preg_match('/^([+-]?(?:\d+(?:\.\d*)?|\.\d+))'.
        '(?:[eE]([+-]?\d{1,3})|\h*[×xX*·⋅]\h*10(?:\h*\^\h*([+-]?\d{1,3})|([⁻⁺]?[⁰¹²³⁴⁵⁶⁷⁸⁹]{1,3})))?$/uD',
        $text,$m,PREG_UNMATCHED_AS_NULL)) return 0;
    $power=$m[2]??$m[3]??strtr($m[4]??'0',['⁻'=>'-','⁺'=>'+','⁰'=>'0','¹'=>'1','²'=>'2',
        '³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9']);
    $value=(float)($m[1].'e'.$power);
    if (!is_finite($value) || ($value==0 && (float)$m[1]!=0)) return 0;
    return (int)(abs($value-$key)<$limit);
}
