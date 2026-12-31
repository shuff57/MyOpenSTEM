<?php
// Additional acceptance tests derived from the printed answer, independently
// of the scoring code, generated aliases, and the importer's cell classifier.
function stemSymbolExamples(string $answer,string $header,string $prompt,array $headers=[],array $row=[]): ?array {
    if (!preg_match('/\b(?:isotope|symbol|nuclide|ion)\b/i',$header)) return null;
    $plain=array_combine(mb_str_split('⁰¹²³⁴⁵⁶⁷⁸⁹₀₁₂₃₄₅₆₇₈₉⁺⁻'),str_split('01234567890123456789+-'));
    if (preg_match('/^([A-Z][a-z]?)([¹²³⁴⁵⁶⁷⁸⁹]?)([⁺⁻])$/uD',trim($answer),$ion)) {
        $symbol=$ion[1];
        $n=(int)(strtr($ion[2],$plain)?:1);
        $sign=strtr($ion[3],$plain);
        $right=[$symbol.'^'.$n.$sign,$symbol.$n.$sign,$symbol.$sign.$n];
        if ($n===1) $right[]=$symbol.$sign;
        $wrong=[$symbol,$symbol.$n.($sign==='+'?'-':'+'),$symbol.'^'.($n+1).$sign,strtolower($symbol).$n.$sign];
        return [$right,$wrong];
    }
    if (!preg_match('/^([⁰¹²³⁴⁵⁶⁷⁸⁹]+)([₀₁₂₃₄₅₆₇₈₉]*)([A-Z][a-z]?)(⁰|[¹²³⁴⁵⁶⁷⁸⁹]?[⁺⁻])?$/uD',trim($answer),$m)) return null;
    $mass=strtr($m[1],$plain);
    $number=strtr($m[2],$plain);
    $symbol=$m[3];
    $charge=strtr($m[4]??'',$plain);
    if ($charge==='0') $charge='';
    $given=$mass.$symbol.$charge;
    $right=[];
    $context=$prompt.' '.$header;
    $specific=preg_match('/\b(?:nuclear (?:notation|symbols?)|superscripts?|subscripts?|hyphen(?:ated)? (?:form|notation)|atomic numbers?|Z|(?:full|complete) (?:(?:nuclide|isotopic|isotope) )?(?:notation|symbols?))\b/i',$context);
    $fromName=false;
    foreach ($headers as $i=>$title) {
        if (preg_match('/^(?:isotope name|hyphen notation)$/i',trim($title)) && is_string($row[$i]??null) &&
            preg_match('/^[A-Za-z]{3,16}[-‐‑–]'.$mass.'$/uD',trim($row[$i]))) $fromName=true;
    }
    $bare=strcasecmp(trim($header),'Nuclear Symbol')===0 && $fromName &&
        !preg_match('/\b(?:atomic numbers?|nuclear|subscripts?|superscripts?|(?:full|complete) (?:(?:nuclide|isotopic|isotope) )?(?:symbols?|notation)|Z)\b/i',$prompt);
    if (!$specific || $bare) {
        $right[]=$given;
        $right[]=trim($mass.' '.$symbol.' '.$charge);
        if ($charge==='' && !$bare) $right[]=$symbol.'-'.$mass;
        if ($charge!=='') $right[]=$mass.$symbol.'^'.$charge;
    }
    $wrong=[$mass,mb_strtolower($answer),$mass.strtolower($symbol).$charge,($mass+1).$symbol.$charge];
    if (strlen($mass)>1) $wrong[]=substr($mass,0,1).' '.substr($mass,1).' '.$symbol.$charge;
    if (strlen($symbol)>1) $wrong[]=$mass.' '.$symbol[0].' '.$symbol[1].$charge;
    if (preg_match('/\bnuclear (?:notation|symbols?)\b/i',$context)) {
        $wrong[]=$symbol.'-'.$mass;
        if (!$bare) $wrong[]=$given;
    }
    if ($charge==='') $wrong[]=$given.'+';
    else {
        $wrong[]=$mass.$symbol;
        $wrong[]=strtr($given,'+-','-+');
    }
    if ($number!=='') {
        $suffix=$symbol.($charge===''?'':'^'.$charge);
        $right[]='^'.$mass.'_'.$number.$suffix;
        $wrong[]='^'.$mass.'_'.($number+1).$suffix;
        $linear=$mass.' '.$number.' '.$symbol;
        $tail=$charge===''?'':' '.$charge;
        if (!$specific || $bare) {
            $right[]=$linear.$tail;
            if (strlen($charge)===1) $right[]=$linear.' 1'.$charge;
        } elseif (preg_match('/\bnuclear (?:notation|symbols?)\b/i',$context)) $wrong[]=$linear.$tail;
        $wrong[]=$mass.' '.($number+1).' '.$symbol.$tail;
        $wrong[]=$number.' '.$mass.' '.$symbol.$tail;
        $wrong[]=$linear.($charge===''?' +':strtr($tail,'+-','-+'));
    }
    return [$right,$wrong];
}
