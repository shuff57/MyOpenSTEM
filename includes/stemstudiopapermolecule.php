<?php
// Paper counterpart of the verSHion VSEPR model. Unit vectors are relative
// to the nucleus in the middle. Positive rotated Z points out of the page.
final class StemStudioPaperMolecule {
    private const FONT=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    private const HALF=276;
    private const UNIT=215;
    private array $view;

    public function __construct(private array $model) {
        $vectors=array_column($model['atoms'],'pos');
        foreach ($model['lone'] as $v) $vectors[]=$v;
        $this->view=self::project($vectors,...$model['open']);
        $best=self::clearance($this->view);
        // An ordinary front view of an octahedron can hide two atoms.
        // Search only camera angles. No bond or atom moves in model space.
        if ($best<0.65) {
            foreach ([0,15,30,35,45,60,75,90] as $tilt) {
                foreach (range(0,165,15) as $turn) {
                    $view=self::project($vectors,$turn,$tilt);
                    $score=self::clearance($view);
                    if ($score>$best+0.001) {
                        $this->view=$view;
                        $best=$score;
                    }
                }
            }
        }
    }

    private static function project(array $points, float $turn, float $tilt): array {
        $a=deg2rad($turn);
        $b=deg2rad($tilt);
        $ca=cos($a); $sa=sin($a); $cb=cos($b); $sb=sin($b);
        $out=[];
        foreach ($points as [$x,$y,$z]) {
            $depth=-$sa*$x+$ca*$z;
            $out[]=[$ca*$x+$sa*$z, $sb*$depth-$cb*$y, $cb*$depth+$sb*$y];
        }
        return $out;
    }

    private static function clearance(array $view): float {
        $distance=1;
        foreach ($view as $i=>[$x,$y]) {
            if (!$i) continue;
            // Protect the numbered circles from both other circles and
            // bonds pointing in the same apparent direction.
            foreach ($view as $j=>[$a,$b]) {
                if ($i===$j) continue;
                $distance=min($distance,hypot($x-$a,$y-$b));
                $t=max(0,min(1,($a*$x+$b*$y)/max(1e-8,$a*$a+$b*$b)));
                $distance=min($distance,1.5*hypot($x-$a*$t,$y-$b*$t));
            }
        }
        return $distance;
    }

    public function description(): string {
        // A nonvisual reader or an image-free handout can still distinguish
        // atoms and work out a 3D angle. Do not append shape or angle keys.
        $labels=[];
        foreach ($this->view as $i=>[$x,$y,$z]) {
            if (!$i) continue;
            $label=isset($this->model['atoms'][$i]) ? $this->model['atoms'][$i]['sym'].' '.$i : 'Dot pair';
            $values=array_map(static fn($n)=>number_format($n,5,'.',''),[$x,-$y,$z]);
            $labels[]=$label.' ('.implode(', ',$values).')';
        }
        return $this->model['name'].'. From the central '.$this->model['atoms'][0]['sym'].
            ', directions in units of one bond (right, up, toward you) are '.implode(', ',$labels).'.';
    }

    private static function text($im, int $x, int $y, string $label, int $ink): void {
        if (function_exists('imagettftext') && is_file(self::FONT)) {
            $box=imagettfbbox(22,0,self::FONT,$label);
            imagettftext($im,22,0,$x-intdiv($box[0]+$box[2],2),$y-intdiv($box[1]+$box[7],2),
                $ink,self::FONT,$label);
        } else {
            imagestring($im,5,$x-intdiv(imagefontwidth(5)*strlen($label),2),
                $y-intdiv(imagefontheight(5),2),$label,$ink);
        }
    }

    public function displayWidth(): int { return self::HALF; }

    public function png(): string {
        $c=self::HALF;
        $im=imagecreate(2*$c,2*$c);
        $white=imagecolorallocate($im,255,255,255);
        $ink=imagecolorallocate($im,21,32,40);
        $grey=imagecolorallocate($im,229,235,237);
        $points=[];
        foreach ($this->view as $i=>[$px,$py,$z]) {
            $atom=isset($this->model['atoms'][$i]);
            $radius=self::UNIT*($atom ? 1 : 0.65);
            $dx=$px*$radius;
            $dy=$py*$radius;
            $x=$c+(int)round($dx);
            $y=$c+(int)round($dy);
            $len=max(1,hypot($dx,$dy));
            $u=$dx/$len;
            $v=$dy/$len;
            $points[]=[$x,$y];
            if (!$i) continue;
            if (!$atom) {
                // A pale lobe anchors the nonbonding pair to the center.
                // Keep the dots visible even on a monochrome photocopy.
                imagefilledpolygon($im,[$c,$c,(int)round($x-33*$v),(int)round($y+33*$u),
                    (int)round($x+33*$v),(int)round($y-33*$u)],$grey);
                imagefilledellipse($im,$x,$y,66,66,$grey);
                continue;
            }
            if ($z>0.16) {
                imagefilledpolygon($im,[$c,$c,(int)round($x-17*$v),(int)round($y+17*$u),
                    (int)round($x+17*$v),(int)round($y-17*$u)],$ink);
            } elseif ($z< -0.16) {
                imagesetthickness($im,5);
                for ($d=48;$d<$len-35;$d+=12) {
                    $r=17*$d/$len;
                    $a=$c+$d*$u;
                    $b=$c+$d*$v;
                    imageline($im,(int)round($a-$v*$r),(int)round($b+$u*$r),
                        (int)round($a+$v*$r),(int)round($b-$u*$r),$ink);
                }
            } else {
                imagesetthickness($im,5);
                imageline($im,$c,$c,$x,$y,$ink);
            }
        }
        imagesetthickness($im,1);
        foreach ($points as $i=>[$x,$y]) {
            if (isset($this->model['atoms'][$i])) {
                $label=$this->model['atoms'][$i]['sym'].($i?' '.$i:'');
                imagefilledellipse($im,$x,$y,84,84,$ink);
                imagefilledellipse($im,$x,$y,77,77,$i?$white:$grey);
                self::text($im,$x,$y,$label,$ink);
            } else {
                imagefilledellipse($im,$x-12,$y,14,14,$ink);
                imagefilledellipse($im,$x+12,$y,14,14,$ink);
            }
        }
        ob_start();
        try {
            return imagepng($im,null,9) ? ob_get_contents() : '';
        } finally {
            ob_end_clean();
        }
    }
}
