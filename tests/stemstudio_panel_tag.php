<?php
// Standalone chart walk. All marks and titles are drawn in memory.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetplotcounts.php';
$checks=0;
function panelTagAssert(bool $test,string $why): void {
    global $checks;
    ++$checks;
    if (!$test) throw new LogicException($why);
}

function panelTagImage(string $name,string $fault='',bool $right=false): array {
    $im=imagecreatetruecolor(704,357);
    $bounds=['x'=>21,'y'=>16,'width'=>660,'height'=>330];
    imagefill($im,0,0,0xffffff);
    // The code on the page outside the crop belongs to a different graph.
    $font=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    imagettftext($im,13,0,157,14,0,$font,'Y7');
    $x=$right?600:35;
    if ($fault==='inside') $x=260;
    if ($fault==='clipped') $x=16;
    imagettftext($im,19,0,$x,61,0x155e5b,$font,$name);
    if ($fault==='other') imagefilledellipse($im,$x+50,41,9,9,0);
    if ($fault==='stray') imagefilledellipse($im,163,80,11,11,0x132533);
    imagefilledrectangle($im,116,257,566,259,0);
    $truth=[1,0,2,1,3,1];
    foreach ($truth as $i=>$n) {
        $x=140+80*$i;
        imagefilledrectangle($im,$x-1,249,$x+1,267,0);
        for ($k=0;$k<$n;++$k) {
            $y=240-18*$k;
            if ($fault==='square' && !$i) imagefilledrectangle($im,$x-7,$y-7,$x+7,$y+7,0);
            elseif ($fault==='slant' && !$i) imagefilledellipse($im,$x+5,$y,14,14,0);
            elseif ($fault==='broken' && !$i) {
                imagefilledellipse($im,$x,$y,14,14,0);
                imageline($im,$x-8,$y,$x+8,$y,0xffffff);
            } else imagefilledellipse($im,$x,$y,14,14,0x132533);
        }
    }
    $rows=stemStudioMarkRows($im,$bounds);
    return [$im,$bounds,$rows,stemStudioPlotAxis($rows),$truth];
}
foreach ([false,true] as $right) {
    foreach (['H7','K4'] as $tag) {
        [$im,$bounds,$rows,$axis,$truth]=panelTagImage($tag,'',$right);
        panelTagAssert(stemStudioPlotSymbols($rows,$axis,'dot',$im,$bounds,$tag)===$truth,'Lost printed panel '.$tag);
        foreach ([null,'A1','H1','K1','7','X'.$tag[1],strtolower($tag),$tag.'7'] as $other)
            panelTagAssert(stemStudioPlotSymbols($rows,$axis,'dot',$im,$bounds,$other)===null,'Skipped unexplained title');
        panelTagAssert(stemStudioPlotSymbols($rows,$axis,'dot')===null,'Assumed unidentified marks were a title');
        foreach (['inside','clipped','other','stray','square','broken','slant'] as $fault) {
            [$im,$bounds,$rows,$axis]=panelTagImage($tag,$fault,$right);
            panelTagAssert(stemStudioPlotSymbols($rows,$axis,'dot',$im,$bounds,$tag)===null,'Accepted '.$fault);
        }
    }
}
// These are horizontal profiles of a sampled stack. The shoulders round
// in opposite directions, but each dot still has a continuous dark core.
[$im,$bounds,$rows,$axis,$truth]=panelTagImage('');
$profiles=[10,12,14,16,18,18,18,19,20,20,18,18,18,16,16,14,10,8,8,10,14,15,16,18,18,18,20,20,20,18,18,18,16,14,12,10,6];
$x=$axis['ticks'][0];
foreach ($profiles as $i=>$w) {
    $y=$axis['top']-4-$i;
    $rows[$y]=substr_replace($rows[$y],str_repeat('.',31),$x-15,31);
    $rows[$y]=substr_replace($rows[$y],str_repeat('#',$w),$x-intdiv($w,2),$w);
}
foreach (array_slice($axis['ticks'],1) as $tick) {
    for ($i=1;$i<70;++$i) {
        $y=$axis['top']-$i;
        $rows[$y]=substr_replace($rows[$y],str_repeat('.',31),$tick-15,31);
    }
}
panelTagAssert(stemStudioPlotSymbols($rows,$axis,'dot')===[2,0,0,0,0,0],'Round-off at a touching pair');
foreach ([-7,0,7] as $offset) {
    $bad=$rows;
    $y=$axis['top']-13+$offset;
    $bad[$y]=substr_replace($bad[$y],str_repeat('.',7),$x-10,7);
    panelTagAssert(stemStudioPlotSymbols($bad,$axis,'dot')===null,'Broken mark survived the circle fit');
}
echo "$checks panel, lettering, alignment and rasterized mark checks passed.\n";
