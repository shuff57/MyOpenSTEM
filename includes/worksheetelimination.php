<?php
// Generate worked keys only for two explicit integer equations in x,y.
// This is not a verification method. The draft still needs a blind solve.
function stemStudioEliminationKey(string $prompt): ?string {
    $s=stemStudioPlainProblem(str_replace('**','',$prompt));
    if (preg_match('/\b(?:graph|round|decimal|estimate|substitution method|inequality)\b/i',$s)) return null;
    $equation='(-?\d{0,4})\s*x\s*([+-])\s*(\d{0,4})\s*y\s*=\s*(-?\d{1,5})';
    if (!preg_match('~(?:^|^PRACTICE Quick Review Elimination method: .* )Solve each system by elimination\. '.$equation.'(?:, |; | )'.$equation.'$~D',$s,$m)) return null;
    $pair=static function($a,$sign,$b,$c) {
        $x=match($a) {''=>1,'-'=>-1,default=>(int)$a};
        return [$x,($sign==='-'?-1:1)*($b===''?1:(int)$b),(int)$c];
    };
    [$a,$b,$c]=$pair(...array_slice($m,1,4));
    [$d,$e,$f]=$pair(...array_slice($m,5,4));
    $det=$a*$e-$b*$d;
    if (!$det || !$a || !$b || !$d || !$e) return null;
    $nx=$c*$e-$b*$f;
    $ny=$a*$f-$c*$d;
    if ($a*$nx+$b*$ny!==$c*$det || $d*$nx+$e*$ny!==$f*$det) return null;
    $fraction=static function(int $num) use ($det) {
        $g=stemStudioGcd($num,$det);
        $n=intdiv($det<0 ? -$num : $num,$g);
        $den=intdiv(abs($det),$g);
        return $den===1 ? (string)$n : "$n/$den";
    };
    $x=$fraction($nx);
    $y=$fraction($ny);
    return "Multiply equation 1 by ($e) and subtract ($b) times equation 2 to eliminate y: "
        ."($det)x = $nx, so x = $x. Substitute into equation 1: "
        ."y = ($c - ($a)($x))/($b) = $y. Solution: ($x, $y).";
}
