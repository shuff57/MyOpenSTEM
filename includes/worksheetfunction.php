<?php
// Only exact, short decimal results for f(x) = a*b^(cx+d)+e with an
// integer argument. Group the exponent explicitly before applying the offset.
function stemStudioExponentialValue(string $plain): ?string {
    if (strlen($plain)>300) return null;
    $compact=preg_replace('/\s+/u','',$plain);
    if (!preg_match('~^(?:Evaluateeachfunction[.:]?)?([a-z])\(([a-z])\)=(-?[1-9]\d?)×([2-9]|10)\^\{(-?[1-9]?)\2([+-]\d{1,2})?\}([+-]\d{1,3})?;Find\1\((-?\d{1,2})\)\.?$~D',$compact,$m)) return null;
    $factor=match($m[5]) {''=>1,'-'=>-1,default=>(int)$m[5]};
    $exponent=$factor*(int)$m[8]+(int)$m[6];
    if (abs($exponent)>8) return null;
    $denominator=(int)$m[4]**max(0,-$exponent);
    $numerator=(int)$m[3]*(int)$m[4]**max(0,$exponent)+(int)$m[7]*$denominator;
    if (abs($numerator)>100000000 || ($numerator*100000000)%$denominator!==0) return null;
    return rtrim(rtrim(number_format($numerator/$denominator,8,'.',''),'0'),'.');
}
