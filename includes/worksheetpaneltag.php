<?php
require_once __DIR__.'/worksheetscalenumber.php';
require_once __DIR__.'/worksheetreferences.php';

// Verify a small panel identifier separately from the plot. A nearby
// number, short legend or mark must not silently become a panel name.
// Score all competing capitals before consulting the requested identifier.
function stemStudioPanelLetter(array $glyph): ?string {
    static $cached=[];
    $height=$glyph['h'];
    if ($height<12 || $height>40) return null;
    if (!isset($cached[$height])) {
        $samples=[];
        $fonts=stemStudioFlowFonts();
        foreach ($fonts as $regular) {
            $bold=preg_replace('/(?:-Regular)?\.ttf$/D','-Bold.ttf',$regular);
            if ($bold!==$regular && is_readable($bold)) $fonts[]=$bold;
        }
        foreach ($fonts as $font) {
            $cap=imagettfbbox(32,0,$font,'H');
            if (!$cap || $cap[1]-$cap[7]<16) continue;
            $points=32*$height/($cap[1]-$cap[7]);
            foreach (str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ') as $letter) {
                $image=imagecreatetruecolor(96,76);
                imagefill($image,0,0,0xffffff);
                if (!imagettftext($image,$points,0,10,60,0,$font,$letter)) continue;
                $run=stemStudioScaleRun($image,['x'=>0,'y'=>0,'width'=>96,'height'=>76]);
                if ($run && count($run)===1) $samples[$letter][]=$run[0];
            }
        }
        // Keep the stencil pool bounded even on mixed-size worksheets.
        if (count($cached)>=3) unset($cached[array_key_first($cached)]);
        $cached[$height]=$samples;
    }
    if (count($cached[$height])<26) return null;
    $ratio=$glyph['w']/$height;
    $scores=[];
    foreach ($cached[$height]+stemStudioScaleSamples($height) as $name=>$group) {
        $scores[$name]=0;
        foreach ($group as $sample) {
            $difference=abs($ratio-$sample['w']/$sample['h']);
            if ($difference>.14) continue;
            $sum=0;
            foreach ($sample['v'] as $i=>$v) $sum+=$v*$glyph['v'][$i];
            $scores[$name]=max($scores[$name],$sum/($sample['norm']*$glyph['norm'])-.45*$difference);
        }
    }
    arsort($scores,SORT_NUMERIC);
    [$first,$second]=array_keys($scores);
    if (!is_string($first) || !preg_match('/^[A-Z]$/D',$first) || $scores[$first]<.92 ||
        $scores[$first]-$scores[$second]<.05) return null;
    return $first;
}

function stemStudioPrintedTag(GdImage $page,array $box): ?string {
    $run=stemStudioScaleRun($page,$box);
    if (!$run || count($run)<2 || count($run)>4) return null;
    $height=max(array_column($run,'h'));
    if ($height<12 || $height>40 || min(array_column($run,'h'))<$height-2 ||
        max(array_column($run,'y'))-min(array_column($run,'y'))>2) return null;
    $word=stemStudioPanelLetter($run[0]);
    if ($word===null) return null;
    foreach ($run as $i=>$glyph) {
        if (!$i) continue;
        if ($glyph['x']-($run[$i-1]['x']+$run[$i-1]['w'])>.32*$height ||
            ($digit=stemStudioScaleDigit($glyph))===null) return null;
        $word.=$digit;
    }
    return $word;
}
