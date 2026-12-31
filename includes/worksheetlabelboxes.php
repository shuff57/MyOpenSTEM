<?php
function stemStudioLabelImage(string $id): ?GdImage {
    if (!function_exists('imagecreatefrompng') || !preg_match('/^studio-[a-f0-9]{64}$/D',$id)) return null;
    $file=__DIR__.'/../assessment/qimages/'.$id.'.png';
    if (!is_file($file) || !($info=@getimagesize($file)) || $info[2]!==IMAGETYPE_PNG ||
        $info[0]*$info[1]>4000000 || $id!=='studio-'.hash_file('sha256',$file) ||
        !($image=@imagecreatefrompng($file)) || !imageistruecolor($image)) return null;
    return $image;
}

// A long stack of labels can be too close for the normal 15% clearance.
// Require a second reading from the actual crop before offering these pins.
// The player can show a numbered list and expand the original for typing.
final class StemStudioLabelBoxes {
    private const ORDER=['first','second','third','fourth','fifth','sixth','seventh',
        'eighth','ninth','tenth','eleventh','twelfth','thirteenth','fourteenth','fifteenth',
        'sixteenth','seventeenth','eighteenth','nineteenth','twentieth'];

    public static function place(array &$q): void {
        $id=stemStudioResponseCropId($q);
        $layout=$q['responseLayout']??[];
        if (!$id || ($layout['cropId']??null)!==$id || ($layout['owner']??null)!==0 ||
            ($q['worksheetImport']??null)!==true || ($q['type']??null)!=='multipart' ||
            empty($q['sourceWarning']) || !empty($q['approved']) || !empty($q['verified']) || !empty($q['answerVerified']) ||
            array_intersect(array_keys($q),['pin','qid','bestOf','variants','sourceDetached','sourceCheck','answerSeal','answerCheck']) ||
            // pdfObjects only records what a PDF redraw could use. The
            // pins belong to this crop either way.
            array_diff(array_keys($q['diagram']),['id','alt','kind','pdfObjects']) ||
            ($q['diagram']['kind']??'static-image')!=='static-image' ||
            !is_array($q['parts']??null) || !array_is_list($q['parts']) || count($q['parts'])<4 || count($q['parts'])>26 ||
            !($spaces=stemStudioResponseSpaces($q)) || count($spaces)!==count($q['parts'])) return;
        [$l,$t,$r,$b]=$layout['figureBox'];
        $sides=['left'=>[],'right'=>[]];
        foreach ($q['parts'] as $i=>$part) {
            if (($layout['fields'][$i]['kind']??null)!=='label' || ($part['type']??'')!=='string' ||
                array_key_exists('pin',$part) || !is_string($part['prompt']??null) ||
                !preg_match('/^(left|right) (?:blank|box|label), ([a-z]+) from top[.:]?\h*___$/iD',
                    trim($part['prompt']),$m)) return;
            $side=strtolower($m[1]);
            $rank=array_search(strtolower($m[2]),self::ORDER,true);
            if ($rank===false || isset($sides[$side][$rank])) return;
            [$x1,$y1,$x2,$y2]=$spaces[$i+1];
            $left=($x1-$l)/($r-$l);
            $right=($x2-$l)/($r-$l);
            if (($side==='left'?$right>.36:$left<.64) || $right-$left<.12) return;
            $sides[$side][$rank]=[$i,$left,($y1-$t)/($b-$t),$right,($y2-$t)/($b-$t)];
        }
        if (!$sides['left'] || !$sides['right']) return;
        if (!($image=stemStudioLabelImage($id))) return;
        $pins=[];
        foreach ($sides as $boxes) {
            ksort($boxes);
            if (!array_is_list($boxes) || !self::stack($image,$boxes,$pins)) return;
        }
        foreach ($pins as $i=>$pin) $q['parts'][$i]['pin']=$pin;
        stemStudioHoldResponseLayout($q,_('Check the numbered fields against the printed boxes on both sides of the figure. Zoom in to review close labels.'));
    }

    private static function dark(GdImage $im,int $x,int $y): bool {
        $c=imagecolorat($im,$x,$y);
        return ($c>>24)<16 && max(($c>>16)&255,($c>>8)&255,$c&255)<128;
    }

    private static function stack(GdImage $im,array $boxes,array &$pins): bool {
        $w=imagesx($im);
        $h=imagesy($im);
        $x1=(int)round($boxes[0][1]*$w);
        $x2=(int)round($boxes[0][3]*$w);
        $margin=(int)ceil(($x2-$x1)*.1);
        if ($x2-$x1<80) return false;
        // Scan the full height. A skipped rectangle changes every rank below it.
        $lines=[];
        $last=-2;
        $strokes=[];
        // Search the entire side, including shifted boxes. Follow a stroke
        // beyond the column boundary so a leader into the picture is not
        // mistaken for another blank.
        $leftSide=$x1<$w/2;
        $limit=(int)ceil(.38*$w);
        for ($y=0;$y<$h;$y++) {
            // Even a narrower or slightly offset box can change which
            // rectangle is first. Veto unaccounted strokes in this column.
            $run=0;
            for ($j=0;$j<$limit;$j++) {
                $c=imagecolorat($im,$leftSide?$j:$w-1-$j,$y);
                if (($c>>24)<16 && min(($c>>16)&255,($c>>8)&255,$c&255)<195) {
                    ++$run;
                    continue;
                }
                if ($run>=min(($x2-$x1)/2,$w*.12)) {
                    $strokes[]=[$y,$j-$run];
                    break;
                }
                $run=0;
            }
            for ($x=$x1+$margin;$x<=$x2-$margin;$x++) if (!self::dark($im,$x,$y)) continue 2;
            if ($last!==$y-1) $lines[]=[$y,$y];
            else $lines[count($lines)-1][1]=$y;
            $last=$y;
        }
        if (count($lines)!==2*count($boxes)) return false;
        foreach ($strokes as [$y,$startX]) {
            foreach ($lines as [$start,$end]) if ($y>=$start-2 && $y<=$end+2) continue 2;
            // A horizontal leader can stop inside this strip. Only allow
            // it beside the middle of a matched rectangle, never above it.
            $edge=$leftSide?$x2:$w-$x1;
            if (abs($startX-$edge)<=$w*.02) {
                foreach ($boxes as $box) {
                    $mid=($box[2]+$box[4])*$h/2;
                    if (abs($y-$mid)<=($box[4]-$box[2])*$h/4) continue 2;
                }
            }
            return false;
        }
        foreach ($boxes as $rank=>[$i,$left,$top,$right,$bottom]) {
            $a=$lines[$rank*2][1];
            $b=$lines[$rank*2+1][0];
            $tolerance=max(3,($b-$a)*.2);
            if ($b-$a<10 || abs($top*$h-$a)>$tolerance || abs($bottom*$h-$b)>$tolerance ||
                abs($left*$w-$x1)>$margin/3 || abs($right*$w-$x2)>$margin/3) return false;
            // Require closed sides and an empty interior. A name, prefilled
            // number or missing border keeps the entire set below the image.
            $edges=[];
            foreach ([$x1,$x2] as $side=>$center) {
                $radius=intdiv($margin,3);
                for ($offset=$radius;$offset>=-$radius;$offset--) {
                    $x=$center+($side?-$offset:$offset);
                    if ($x<0 || $x>=$w) continue;
                    for ($y=$a;$y<=$b;$y++) if (!self::dark($im,$x,$y)) continue 2;
                    $edges[]=$x;
                    break;
                }
            }
            if (count($edges)!==2) return false;
            [$u,$v]=$edges;
            // Antialiasing can shift an edge by a pixel along its length.
            // Require a continuous dark row within each measured stroke.
            foreach ([$lines[$rank*2],$lines[$rank*2+1]] as [$start,$end]) {
                for ($y=$start;$y<=$end;$y++) {
                    for ($x=$u;$x<=$v;$x++) if (!self::dark($im,$x,$y)) continue 2;
                    break;
                }
                if ($y>$end) return false;
            }
            // Allow a light tint and slight compression near a stroke.
            for ($x=$u+2;$x<=$v-2;$x++) for ($y=$a+2;$y<=$b-2;$y++) {
                $c=imagecolorat($im,$x,$y);
                $light=min(($c>>16)&255,($c>>8)&255,$c&255);
                if (($c>>24)>16 || $light<200 ||
                    ($light<216 && $x>$u+3 && $x<$v-3 && $y>$a+3 && $y<$b-3)) return false;
            }
            $width=round(100*($v-$u)/$w,2);
            if ($width<12 || $width>36) return false;
            $pins[$i]=['x'=>round(50*($u+$v)/$w,2),'y'=>round(50*($a+$b)/$h,2),'width'=>$width];
        }
        return true;
    }
}
