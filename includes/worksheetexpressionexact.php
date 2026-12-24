<?php
// An imported expression key with no stated margin. The engine's own check
// samples values within 0.15% of the key, so 3.606 passes for sqrt(13) and
// 2.0001x for 2x. This second check can only refuse: it compares the two
// expressions to about one part in ten billion, which still allows the
// rounding of floating-point arithmetic between equal forms. Scoring uses it,
// so it loads nothing that the engine does not already have.
require_once __DIR__.'/../assessment/mathparser.php';
require_once __DIR__.'/../assessment/interpret5.php';
require_once __DIR__.'/../assessment/macros/parsers.php';

const STEM_STUDIO_SAME_VALUE=1e-10;

// $keys may hold alternatives joined by " or ". $domain is "lower,upper".
function stemStudioExpressionAgrees(string $response,string $keys,string $variables,string $domain=''): bool {
    if ($response==='' || strlen($response)>512) return false;
    [$vars,$functions,$bounds]=numfuncParseVarsDomain($variables===''?'x':$variables,$domain);
    $text=normalizemathunicode(trim($response," \n\r\t\v\x00,"));
    $text=preg_replace_callback(
        '/(arcsinh|arccosh|arctanh|arcsin|arccos|arctan|arcsec|arccsc|arccot|root|sqrt|sign|sinh|cosh|tanh|sech|csch|coth|abs|sin|cos|tan|sec|csc|cot|exp|log|ln)[\(\[]/i',
        static fn($m)=>strtolower($m[0]),$text);
    $list=implode(',',$vars);
    $given=parseMathQuiet(numfuncPrepForEval($text,$vars),$list,[],implode(',',$functions),true);
    if ($given===false) return false;
    foreach (explode(' or ',normalizemathunicode($keys)) as $key) {
        $expected=parseMathQuiet(makepretty(numfuncPrepForEval(trim($key),$vars)),$list,[],implode(',',$functions),true);
        if ($expected===false) continue;
        $pairs=$sizes=[];
        // Fixed points, so one response always earns one score. They avoid
        // whole numbers, where many different expressions happen to meet.
        for ($i=1;$i<=60;$i++) {
            $at=[];
            foreach ($vars as $j=>$name) {
                $step=$i*[0.6180339887498949,0.7548776662466927,0.5698402909980532][$j%3];
                $at[$name]=$bounds[$j][0]+($bounds[$j][1]-$bounds[$j][0])*($step-floor($step));
            }
            $a=$expected->evaluateQuiet($at);
            if (!is_numeric($a) || !is_finite((float)$a)) continue;
            $pairs[]=[(float)$a,$given->evaluateQuiet($at)];
            $sizes[]=abs((float)$a);
        }
        if (!$pairs) continue;
        sort($sizes);
        $typical=$sizes[intdiv(count($sizes),2)];
        // Where the key passes near zero, equal forms differ by round-off.
        $floor=$typical==0 ? 1e-12 : 1e-13*min($typical,1e6);
        $misses=0;
        foreach ($pairs as [$a,$b]) {
            if (!is_numeric($b) || !is_finite((float)$b)) continue 2;
            $gap=abs($a-(float)$b);
            $local=max(abs($a),abs((float)$b));
            if ($gap<=STEM_STUDIO_SAME_VALUE*$local+$floor) continue;
            // Too large to be rounding, so it is a different expression even
            // when only a few points show it, as 9-x does against abs(x-9).
            if ($gap>1e-6*max($local,$typical)+$floor) continue 2;
            $misses++;
        }
        // A high power can cancel badly close to its root.
        if ($misses<=intdiv(count($pairs),10)) return true;
    }
    return false;
}
