<?php
// One complete definition and one integer substitution. Return the reduced
// rational value and the name of the requested value, never a rounded key.
function stemStudioAdditionalFunctionValue(string $body): ?array {
    if (PHP_INT_SIZE<8 || strlen($body)>300 || preg_match('/[\x00-\x1f\x7f]/',$body)) return null;
    $body=trim(str_replace('−','-',$body),' ');
    if (!preg_match('/^([^,;:]+)[,;:] *(?i:find|evaluate|calculate) +([^,;:]+?)[.?]?$/D',$body,$parts)) return null;
    // A math span must enclose the entire definition or entire call. Leave
    // other backslashes in place so a split operand cannot become a number.
    $unwrap=static function(string $text): string {
        $text=trim($text,' ');
        return str_starts_with($text,'\(') && str_ends_with($text,'\)') ? trim(substr($text,2,-2),' ') : $text;
    };
    $definition=$unwrap($parts[1]);
    $call=$unwrap($parts[2]);
    if (!preg_match('/^([a-zA-Z]) *\( *([a-zA-Z]) *\) *= *(.+)$/D',$definition,$m)) return null;
    [, $name, $variable, $rule]=$m;
    $positive='[1-9][0-9]{0,3}';
    $whole='(?:0|'.$positive.')';
    if ($name===$variable || strpbrk($name.$variable,'eEiI')!==false ||
        !preg_match('/^'.$name.' *\( *([+-]?) *('.$whole.') *\)$/D',$call,$arg) ||
        preg_match('/[0-9] +[0-9]/',$rule)) return null;
    $input=(int)($arg[1].$arg[2]);

    // A bare exponent owns just one symbol. In TeX, ^(x-1) raises only
    // the opening parenthesis, so require braces for a compound exponent.
    $tex=str_starts_with($parts[1],'\(');
    if ($tex) $rule=preg_replace('~\\\\left\|([^|\\\\]+)\\\\right\|~','|$1|',$rule);
    $rule=str_replace(['\cdot',' '],['×',''],$rule);
    $term='(?:'.$positive.')?'.$variable;
    $linear='[+-]?(?:'.$term.'(?:[+-]'.$whole.')?|'.$whole.'[+-]'.$term.')';
    $shift='([+-]'.$whole.')?';
    $exponent=$variable.'|\{'.$linear.'\}'.($tex?'':'|\('.$linear.'\)');
    if (preg_match('~^([+-]?)('.$positive.')?\|('.$linear.')\|'.$shift.'$~D',$rule,$value)) {
        [, $sign, $factor, $inner]=$value;
        $base=null;
        $offset=(int)($value[4]??0);
    } elseif (preg_match('~^([+-]?)(?:('.$positive.')(?:×|\*))?('.$positive.')\^('.$exponent.')'.$shift.'$~D',$rule,$value)) {
        [, $sign, $factor, $base, $power]=$value;
        $base=(int)$base;
        $inner=$power===$variable?$power:substr($power,1,-1);
        $offset=(int)($value[5]??0);
    } else return null;

    // Only after checking all symbols against the declaration may we use
    // the linear parser's x. A sign before a power belongs to its multiplier.
    require_once __DIR__.'/stemstudioverify.php';
    $terms=stemStudioLinearSide(str_replace($variable,'x',$inner),false);
    if (!$terms || !$terms[0]) return null;
    $argument=$terms[0]*$input+$terms[1];
    $coefficient=($sign==='-'?-1:1)*($factor===''?1:(int)$factor);
    $denominator=1;
    if ($base===null) {
        $numerator=$coefficient*abs($argument)+$offset;
    } else {
        // Four-digit operands and a nine-digit power cap keep the largest
        // intermediate below 10^13. Never let exponentiation promote to float.
        $count=abs($argument);
        if ($count>29) return null;
        $scale=1;
        for ($i=0;$i<$count;$i++) {
            $scale*=$base;
            if ($scale>999999999) return null;
        }
        if ($argument<0) $denominator=$scale;
        $numerator=$coefficient*($argument<0?1:$scale)+$offset*$denominator;
    }
    // A reciprocal power has magnitude at most one before applying
    // the four-digit multiplier and shift. Its numerator may be larger.
    if ($denominator===1 && abs($numerator)>999999999) return null;
    $divisor=stemStudioGcd(abs($numerator),$denominator);
    return [intdiv($numerator,$divisor),intdiv($denominator,$divisor),$name.'('.$input.')'];
}
