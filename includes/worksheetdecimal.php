<?php
// Compare the value that was printed, including .5 and scientific notation,
// before any conversion to a native float can erase significant differences.
function stemStudioExactDecimal(string $text): ?string {
    $text=trim(str_replace('−','-',$text));
    if (!preg_match('/^([+-]?)([0-9]{0,24})(?:\.([0-9]{0,24}))?(?:[eE]([+-]?[0-9]{1,2}))?$/D',$text,$m)) return null;
    $digits=$m[2].($m[3]??'');
    $power=(int)($m[4]??0);
    if ($digits==='' || abs($power)>48) return null;
    $point=strlen($m[2])+$power;
    if ($point<0) {
        $digits=str_repeat('0',-$point).$digits;
        $point=0;
    }
    $digits=str_pad($digits,$point,'0');
    $whole=ltrim(substr($digits,0,$point),'0');
    $fraction=rtrim(substr($digits,$point),'0');
    return ($m[1]==='-' && ($whole!=='' || $fraction!=='')?'-':'').($whole===''?'0':$whole).
        ($fraction===''?'':'.'.$fraction);
}

// A single compact comma can be a decimal mark. Mixing compact commas and
// spaced delimiters, or using thousands groups, can change the sample size.
// Call only on a list of bare numbers after checking the token grammar.
function stemStudioAmbiguousDataCommas(string $list): bool {
    return preg_match('/,\d{3}(?!\d)/D',$list) ||
        (preg_match('/,\d/',$list) && (substr_count($list,',')===1 || preg_match('/,\s+|,and /i',$list)));
}

// Compare a requested rounding against the displayed digits, not a binary
// floating-point approximation. Do not choose a convention for exact ties.
// A negative place denotes rounding to tens, hundreds or thousands.
function stemStudioRoundedDecimalMatches(string $literal,int $places,string $answer): bool {
    $input=stemStudioExactDecimal($literal);
    if ($input===null || $places < -3 || $places>3 || !stemStudioLosslessNumber($answer)) return false;
    [$whole,$fraction]=array_pad(explode('.',ltrim($input,'-')),2,'');
    $whole=str_pad($whole,max(1,-$places),'0',STR_PAD_LEFT);
    $point=strlen($whole)+$places;
    if ($point>=strlen((string)PHP_INT_MAX)) return false;
    $digits=$whole.$fraction;
    $discard=rtrim(substr($digits,$point),'0');
    if ($discard==='5') return false;
    $scaled=(int)str_pad(substr($digits,0,$point),$point,'0');
    if (($discard[0]??'0')>='5') ++$scaled;
    if ($input[0]==='-') $scaled=-$scaled;
    return stemStudioExactDecimal($scaled.'e'.(-$places))===stemStudioExactDecimal($answer);
}

// Match buildQuickQuestionPart's actual number conversion and serialization.
// An unrepresentable answer must remain available as a written reference.
function stemStudioLosslessNumber(string $answer): bool {
    if (!preg_match('/^-?(?:0|[1-9]\d{0,8})(?:\.\d{1,8})?$/D',$answer)) return false;
    $value=filter_var($answer,FILTER_VALIDATE_FLOAT);
    return $value!==false && is_finite($value) &&
        stemStudioExactDecimal($answer)===stemStudioExactDecimal(json_encode($value,JSON_THROW_ON_ERROR));
}

// Remove only whole answer wrappers. The independent reviewer still sees
// the original wording. Never search a derivation for an intermediate value.
function stemStudioReportedField(string $text): string {
    $text=trim($text);
    for ($i=0;$i<5;$i++) {
        if (preg_match('~^(?:final\h+)?(?:answer|solution|result)(?:\h*[:=]|\h+is\b)\h*(.+)$~iuD',$text,$m) ||
            preg_match('~^\\\\\((.+)\\\\\)$~uD',$text,$m) ||
            preg_match('~^\\\\\[(.+)\\\\\]$~uD',$text,$m) ||
            preg_match('~^\$([^$]+)\$$~uD',$text,$m) ||
            preg_match('~^\\\\(?:boxed|mathrm|text)\{((?:[^{}\r\n]++|\{[^{}\r\n]*\})+)\}$~uD',$text,$m) ||
            preg_match('~^\*\*([^\r\n]+)\*\*$~uD',$text,$m)) {
            $text=trim($m[1]);
        } else break;
    }
    return $text;
}

// Read a single scalar result, never a substring of an explanation or an
// intermediate step. Null leaves prose to the independent examiner. An empty
// result holds a malformed, ambiguous or unsupported scalar for review.
function stemStudioFieldScalar(string $text): ?array {
    $text=stemStudioReportedField(str_replace('−','-',$text));
    if (preg_match('/^(?:\pL(?:_?\d{1,2})?|mass|length|distance|volume|area|perimeter|height|width|'.
        'speed|time|acceleration|velocity|momentum|force|energy|power|current|voltage|density|temperature|'.
        'slope|probability|mean|median|total)\h*[:=]\h*([^=\r\n]+)$/iuD',$text,$match))
        $text=stemStudioReportedField($match[1]);
    if (preg_match('/^[+-]?(?:\d|\.\d)[^\r\n?]*\?+$/uD',$text)) return [];
    $text=preg_replace('~\\\\(?:mathrm|text)\{([a-zA-ZΩµμ%°²³./· ]+)\}~u','$1',$text);
    $text=strtr($text,['\\,'=>' ','\\:'=>' ','\\;'=>' ','\\cdot'=>'·','\\%'=>'%','^{2}'=>'²','^{3}'=>'³']);
    $text=preg_replace('~\h*/\h*~u','/',$text);
    // Currency is conventionally prefixed. Keep the currency alongside the
    // value rather than letting a contradictory amount pass as prose.
    if (preg_match('/^([+-]?)\h*([$€£])\h*([+-]?)([0-9.,]+)$/uD',$text,$money)) {
        if ($money[1]!=='' && $money[3]!=='') return [];
        $text=$money[1].$money[3].$money[4].$money[2];
    }
    $text=preg_replace('~^([+-]?)\\\\[dt]?frac\{(\d+)\}\{(\d+)\}~u','$1$2/$3',$text);
    $text=preg_replace_callback('~(?<=\d)\h*(?:[×x*]|\\\\times)\h*10\h*(?:\^(?:\{([+-]?\d+)\}|([+-]?\d+))|([⁺⁻]?[⁰¹²³⁴⁵⁶⁷⁸⁹]+))~u',
        static fn($m)=>'e'.strtr(end($m),
            ['⁺'=>'+','⁻'=>'-','⁰'=>'0','¹'=>'1','²'=>'2','³'=>'3','⁴'=>'4','⁵'=>'5','⁶'=>'6','⁷'=>'7','⁸'=>'8','⁹'=>'9']),$text);
    if (preg_match('~^[+-]?[\d.]+\h*(?:[×x*]\h*10\^|[eE])[+-]?[\d{}]*[{}][\d{}+-]*$~uD',$text)) return [];
    $text=preg_replace('/(?<=[ms])([23])(?=[\s.\/]|$)/u','^$1',$text);
    $unit='[a-zA-ZΩµμ]+(?:[²³]|\^[23])?';
    $product='(?:(?:\h*[·⋅*]\h*|\h+)'.$unit.')?';
    if (!preg_match('~^([+-]?(?:[\d,]+(?:\.\d+)?|\.\d+)(?:[eE][+-]?\d+)?)(?:\h*/\h*(\d+))?'.
        '\h*([$€£%°a-zA-ZΩµμ]+(?:[²³]|\^[23])?'.$product.'(?:/'.$unit.$product.')?)?\.?$~uD',$text,$m)) return null;
    $number=$m[1];
    if (str_contains($number,',')) {
        if (!preg_match('/^[+-]?[1-9]\d{0,2}(?:,\d{3})+(?:\.\d+)?$/D',$number)) return [];
        $number=str_replace(',','',$number);
    }
    $value=stemStudioExactDecimal($number);
    $denominator=($m[2]??'')===''?'1':$m[2];
    if ($value===null || !preg_match('/^[1-9]\d{0,7}$/D',$denominator)) return [];
    return [$value,(int)$denominator,$m[3]??''];
}

// Multiply a decimal by a bounded positive integer and a power of ten.
// Comparing the normalized digit strings keeps adjacent high-precision
// values distinct and avoids rounding recurring fractions before comparison.
function stemStudioFieldMagnitude(string $value,int $factor,int $power): array {
    if ($value==='0') return ['0',0];
    $power-=strlen(explode('.',$value,2)[1]??'');
    $digits=ltrim(str_replace(['-','.'],'',$value),'0');
    $carry=0;
    $product='';
    for ($i=strlen($digits)-1;$i>=0;$i--) {
        $n=(int)$digits[$i]*$factor+$carry;
        $product=($n%10).$product;
        $carry=intdiv($n,10);
    }
    if ($carry) $product=$carry.$product;
    $short=rtrim($product,'0');
    return [($value[0]==='-'?'-':'').$short,$power+strlen($product)-strlen($short)];
}
