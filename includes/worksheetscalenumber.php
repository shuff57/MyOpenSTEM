<?php
require_once __DIR__.'/worksheetflowlabels.php';

// Read a small isolated run of ink, not a text transcript. The caller must
// establish its position relative to the tick, and verify the entire scale.
// Keep each character's aspect ratio, spacing and baseline as evidence.
function stemStudioScaleRun(GdImage $image,array $bounds,bool $vetoStencil=false): ?array {
    foreach (['x','y','width','height'] as $key) if (!is_int($bounds[$key]??null)) return null;
    ['x'=>$x,'y'=>$y,'width'=>$w,'height'=>$h]=$bounds;
    if (!imageistruecolor($image) || $w<6 || $h<12 || $w>320 || $h>140 ||
        min($x,$y)<0 || $x+$w>imagesx($image) || $y+$h>imagesy($image)) return null;
    $mask=imagecreatetruecolor($w,$h);
    $max=0;
    for ($j=0;$j<$h;++$j) for ($i=0;$i<$w;++$i) {
        $rgb=imagecolorat($image,$x+$i,$y+$j);
        if ($rgb>>24) return null;
        $ink=255-intdiv(3*($rgb>>16)+6*(($rgb>>8)&255)+($rgb&255),10);
        if ($ink<20) continue;
        if ($i<2 || $i>=$w-2 || $j<2 || $j>=$h-2) return null;
        imagesetpixel($mask,$i,$j,$ink*0x010101);
        $max=max($max,$ink);
    }
    if ($max<112) return null;
    $runs=[];
    $run=null;
    for ($i=1;$i<$w;++$i) {
        $a=$h; $b=-1;
        for ($j=2;$j<$h-2;++$j) if ((imagecolorat($mask,$i,$j)&255)>=$max*.35) {
            $a=min($a,$j);
            $b=max($b,$j);
        }
        if ($b>=0) {
            $run=$run===null?[$i,$a,$i,$b]:[$run[0],min($run[1],$a),$i,max($run[3],$b)];
        } elseif ($run!==null) {
            $runs[]=$run;
            if (count($runs)>6) return null;
            $run=null;
        }
    }
    if (!$runs) return null;
    // Reject stray low-contrast strokes, dots or separators. An antialiased
    // edge is permitted directly adjacent to the solid ink.
    for ($j=2;$j<$h-2;++$j) for ($i=2;$i<$w-2;++$i) {
        $v=imagecolorat($mask,$i,$j)&255;
        if (!$v || $v>=$max*.35) continue;
        for ($b=$j-1;$b<=$j+1;++$b) for ($a=$i-1;$a<=$i+1;++$a) {
            if ((imagecolorat($mask,$a,$b)&255)>=$max*.35) continue 3;
        }
        return null;
    }
    $glyphs=[];
    foreach ($runs as [$l,$t,$r,$b]) {
        $w0=$r-$l+1; $h0=$b-$t+1;
        // A descender can put a reference letter beyond the observed glyph
        // cap. These extra shapes can only veto a match, never supply a digit.
        if ($h0>($vetoStencil?80:64) || $w0>76) return null;
        $stamp=imagecreatetruecolor(14,20);
        imagecopyresampled($stamp,$mask,0,0,$l,$t,14,20,$w0,$h0);
        $v=[]; $energy=0;
        for ($j=0;$j<20;++$j) for ($i=0;$i<14;++$i) {
            $z=imagecolorat($stamp,$i,$j)&255;
            $energy+=$z*$z;
            $v[]=$z;
        }
        if (!$energy) return null;
        $glyphs[]=['x'=>$l,'y'=>$t,'w'=>$w0,'h'=>$h0,'v'=>$v,'norm'=>sqrt($energy)];
    }
    return $glyphs;
}

// Fixed local fonts and a bounded set of stencil sizes. Include lookalike
// letters as vetoes. The proposed answer never selects a font or a numeral.
function stemStudioScaleSamples(int $height): array {
    static $cache=[];
    $size=max(12,min(64,2*(int)round($height/2)));
    if (isset($cache[$size])) return $cache[$size];
    $samples=[];
    $fonts=stemStudioFlowFonts();
    foreach ($fonts as $regular) {
        $bold=preg_replace('/(?:-Regular)?\.ttf$/D','-Bold.ttf',$regular);
        if ($bold!==$regular && is_readable($bold)) $fonts[]=$bold;
    }
    foreach ($fonts as $font) {
        $box=imagettfbbox(32,0,$font,'0');
        if (!$box || $box[1]-$box[7]<16) continue;
        $points=32*$size/($box[1]-$box[7]);
        foreach (str_split('0123456789OolIZSBTGg') as $char) {
            // Keep room below the baseline for veto letters with a descender.
            $w=$size+24; $baseline=$size+15;
            $h=$baseline+max(10,(int)ceil(.4*$size));
            $im=imagecreatetruecolor($w,$h);
            imagefill($im,0,0,0xffffff);
            if (!imagettftext($im,$points,0,10,$baseline,0,$font,$char)) continue;
            $run=stemStudioScaleRun($im,['x'=>0,'y'=>0,'width'=>$w,'height'=>$h],$char==='g');
            if ($run && count($run)===1) $samples[$char][]=$run[0];
            // A small raster may be a resampled print, not a glyph hinted
            // at its final size. Challenge both digits and veto letters with
            // the same high-resolution samples and subpixel translations.
            if ($size>18) continue;
            $large=imagecreatetruecolor(3*$w,3*$h);
            imagefill($large,0,0,0xffffff);
            if (!imagettftext($large,3*$points,0,30,3*$baseline,0,$font,$char)) continue;
            for ($dx=0;$dx<=2;++$dx) {
                imagecopyresampled($im,$large,0,0,$dx,0,$w-1,$h,3*($w-1),3*$h);
                $run=stemStudioScaleRun($im,['x'=>0,'y'=>0,'width'=>$w,'height'=>$h]);
                if ($run && count($run)===1) $samples[$char][]=$run[0];
            }
        }
    }
    return $cache[$size]=$samples;
}

function stemStudioScaleDigit(array $glyph): ?string {
    $scores=[];
    $ratio=$glyph['w']/$glyph['h'];
    foreach (stemStudioScaleSamples($glyph['h']) as $char=>$samples) {
        $score=0;
        foreach ($samples as $sample) {
            $difference=abs($ratio-$sample['w']/$sample['h']);
            if ($difference>.14) continue;
            $sum=0;
            foreach ($sample['v'] as $i=>$v) $sum+=$v*$glyph['v'][$i];
            $score=max($score,$sum/($sample['norm']*$glyph['norm'])-.45*$difference);
        }
        $scores[$char]=$score;
    }
    arsort($scores,SORT_NUMERIC);
    $keys=array_keys($scores);
    if (count($keys)<10 || !is_int($keys[0]) || $scores[$keys[0]]<.88 ||
        $scores[$keys[0]]-$scores[$keys[1]]<.045) return null;
    return (string)$keys[0];
}

// Bounds in original page pixels with at least two blank pixels on every
// side. No decimals, rotated text, partly clipped signs or guessed digits.
function stemStudioScaleNumber(GdImage $image,array $bounds): ?int {
    $run=stemStudioScaleRun($image,$bounds);
    if (!$run) return null;
    $negative=$run[0]['w']>=2*$run[0]['h']; // a bold minus can be exactly 2:1
    if ($negative) $minus=array_shift($run);
    if (!$run || count($run)>5) return null;
    $h=max(array_column($run,'h'));
    $top=min(array_column($run,'y'));
    if ($h<12 || max(array_column($run,'y'))-$top>max(1,.09*$h) ||
        min(array_column($run,'h'))<$h-max(1,.10*$h)) return null;
    if ($negative) {
        $gap=$run[0]['x']-$minus['x']-$minus['w'];
        $mid=($minus['y']+$minus['h']/2-$top)/$h;
        if ($minus['w']<.22*$h || $minus['w']>1.10*$h || $minus['h']>.20*$h ||
            $mid<.38 || $mid>.72 || $gap>.5*$h) return null;
        foreach ($minus['v'] as $v) if ($v<24) return null;
    }
    $text='';
    foreach ($run as $i=>$glyph) {
        if ($i && $glyph['x']-($run[$i-1]['x']+$run[$i-1]['w'])>.52*$h) return null;
        $digit=stemStudioScaleDigit($glyph);
        if ($digit===null) return null;
        $text.=$digit;
    }
    if ($text[0]==='0' && ($negative || strlen($text)>1)) return null;
    return (int)$text*($negative?-1:1);
}
