<?php
// Compare a proposed short name to the ink in a bounded set of printed
// nodes. No vocabulary, OCR service, inferred answer or stored transcript.
// A similar silhouette alone must never approve a response or change a key.
function stemStudioFlowInk(GdImage $image,array $box,bool $node=true): ?array {
    [$x,$y,$w,$h]=$box;
    if ($x<0 || $y<0 || $x+$w>imagesx($image) || $y+$h>imagesy($image) ||
        $w<16 || $h<10 || $w>1024 || $h>320 || $w*$h>180000) return null;
    $pad=$node?max(3,(int)round(min($w,$h)*.12)):1;
    $left=$w; $right=0; $top=$h; $bottom=0; $ink=0;
    $mask=imagecreatetruecolor($w,$h);
    for ($row=$pad;$row<$h-$pad;++$row) {
        for ($col=$pad;$col<$w-$pad;++$col) {
            $rgb=imagecolorat($image,$x+$col,$y+$row);
            if ($rgb>>24) return null;
            $value=255-((($rgb>>16)&255)*3+(($rgb>>8)&255)*6+($rgb&255))/10;
            if ($value<=24) continue;
            imagesetpixel($mask,$col,$row,(int)min(255,round(($value-24)*1.2))*0x010101);
            if ($value<118) continue;
            $ink++;
            $left=min($left,$col);
            $right=max($right,$col+1);
            $top=min($top,$row);
            $bottom=max($bottom,$row+1);
        }
    }
    $width=$right-$left; $height=$bottom-$top;
    if ($height<9 || $width<15 || $width>15*$height || $ink<30 ||
        $ink<.09*$width*$height || $ink>.7*$width*$height ||
        min($left,$top,$w-$right,$h-$bottom)<=$pad) return null;
    if ($node && (abs($left+$right-$w)>.22*$w || abs($top+$bottom-$h)>.26*$h)) return null;
    // Compare darkness at a common size. A separate aspect-ratio test
    // prevents a short word from being stretched across a longer one.
    $out=imagecreatetruecolor(48,14);
    imagecopyresampled($out,$mask,0,0,$left,$top,48,14,$width,$height);
    $values=[];
    $energy=0;
    for ($j=0;$j<14;++$j) for ($i=0;$i<48;++$i) {
        $v=imagecolorat($out,$i,$j)&255;
        $values[]=$v;
        $energy+=$v*$v;
    }
    return ['aspect'=>$width/$height,'energy'=>$energy,'values'=>$values];
}

function stemStudioFlowFonts(): array {
    if (!function_exists('imagettftext') || !function_exists('imagettfbbox')) return [];
    // The first installed copy of each face is enough. These are fixed
    // application or system paths, never a path supplied in a worksheet.
    $fonts=[];
    foreach ([
        ['/usr/share/fonts/truetype/noto/NotoSans-Regular.ttf','/usr/share/fonts/google-noto/NotoSans-Regular.ttf',
            '/usr/share/fonts/noto/NotoSans-Regular.ttf'],
        ['/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf','/usr/share/fonts/liberation-sans-fonts/LiberationSans-Regular.ttf',
            '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf'],
        ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/dejavu-sans-fonts/DejaVuSans.ttf'],
        [__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf']
    ] as $locations) {
        foreach ($locations as $path) if (is_readable($path)) {
            $fonts[]=$path;
            break;
        }
    }
    return $fonts;
}

function stemStudioFlowSample(string $word,string $font): ?array {
    if (!preg_match('/^[A-Za-z]{3,18}$/D',$word)) return null;
    $box=imagettfbbox(36,0,$font,$word);
    if (!$box) return null;
    $w=$box[2]-$box[0]+22;
    if ($w<32 || $w>1024) return null;
    $im=imagecreatetruecolor($w,88);
    imagefill($im,0,0,0xffffff);
    if (!imagettftext($im,36,0,10-$box[0],60,0,$font,$word)) return null;
    return stemStudioFlowInk($im,[0,0,$w,88],false);
}

function stemStudioFlowSimilarity(array $a,array $b): float {
    if (abs($a['aspect']-$b['aspect'])>.18*min($a['aspect'],$b['aspect'])) return 0.;
    $sum=0;
    $v=$b['values'];
    foreach ($a['values'] as $i=>$value) $sum+=$value*$v[$i];
    return 2*$sum/($a['energy']+$b['energy']);
}

// Require one strong, distinct location per term, with no collisions.
// Ambiguous or partially clipped labels cannot establish a contradiction.
function stemStudioFlowLocations(GdImage $page,array $boxes,array $terms): ?array {
    if (!$terms || count($terms)>8 || count($boxes)<3 || count($boxes)>8 || !array_is_list($boxes)) return null;
    $masks=[];
    foreach ($boxes as $i=>$box) {
        $masks[$i]=stemStudioFlowInk($page,$box);
        if (!$masks[$i]) return null;
    }
    $locations=[];
    $fonts=stemStudioFlowFonts();
    foreach ($fonts as $regular) {
        $bold=preg_replace('/(?:-Regular)?\.ttf$/D','-Bold.ttf',$regular);
        if ($bold!==$regular && is_readable($bold)) $fonts[]=$bold;
    }
    foreach ($terms as $word) {
        $scores=array_fill(0,count($boxes),0.);
        foreach ($fonts as $font) {
            $sample=stemStudioFlowSample($word,$font);
            if (!$sample) continue;
            foreach ($masks as $i=>$mask) $scores[$i]=max($scores[$i],stemStudioFlowSimilarity($sample,$mask));
        }
        arsort($scores,SORT_NUMERIC);
        $order=array_keys($scores);
        $best=$order[0];
        if ($scores[$best]<.85 || $scores[$best]-$scores[$order[1]]<.14 || in_array($best,$locations,true)) return null;
        $locations[$word]=$best;
    }
    return $locations;
}
