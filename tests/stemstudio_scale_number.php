<?php
// Isolated print stencils only. Run normally and with -d disable_functions=imagettftext.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetscalenumber.php';
$checks=0;
function scaleCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function scalePrint(string $font,string $text,int $points=25,int $density=1,int $phase=0): GdImage {
    $im=imagecreatetruecolor(240*$density,100*$density);
    imagefill($im,0,0,0xffffff);
    imagettftext($im,$points*$density,0,22*$density+$phase,68*$density,0x2e4352,$font,$text);
    if ($density===1) return $im;
    $small=imagecreatetruecolor(240,100);
    imagecopyresampled($small,$im,0,0,0,0,240,100,240*$density,100*$density);
    return $small;
}
function scalePixels(GdImage $im): string {
    ob_start();
    imagepng($im);
    return hash('sha256',ob_get_clean());
}
$fonts=stemStudioFlowFonts();
$bounds=['x'=>8,'y'=>12,'width'=>200,'height'=>75];
$im=imagecreatetruecolor(240,100);
imagefill($im,0,0,0xffffff);
scaleCheck(stemStudioScaleNumber($im,$bounds)===null,'blank');
foreach ([['x'=>-1],['y'=>-1],['width'=>321],['height'=>141],['width'=>233],['y'=>98],
    ['x'=>'8'],['width'=>false],['x'=>PHP_INT_MAX],['height'=>0]] as $bad)
    scaleCheck(stemStudioScaleNumber($im,$bad+$bounds)===null,'reject bounds');
if (!$fonts) {
    scaleCheck(in_array('--disabled',$argv,true),'FreeType and a supported font are required');
    scaleCheck(stemStudioScaleDigit(['h'=>23,'w'=>17])===null,'no reference cannot witness');
    echo "$checks checks, unavailable font backend held.\n";
    exit;
}
scaleCheck(!in_array('--disabled',$argv,true),'disable imagettftext for fallback test');
$font=$fonts[0];
scaleCheck(!empty(stemStudioScaleSamples(40)['g']),'clipped descender in veto stencils');
$tall=imagecreatetruecolor(240,100);
imagefill($tall,0,0,0xffffff);
imagefilledrectangle($tall,25,15,35,79,0);
scaleCheck(stemStudioScaleRun($tall,$bounds)===null,'oversized source glyph admitted');
foreach (['0','1','258','-7','-320','94761'] as $label) {
    $im=scalePrint($font,$label,24);
    $hash=scalePixels($im);
    scaleCheck(stemStudioScaleNumber($im,$bounds)===(int)$label,'positive '.$label);
    scaleCheck(scalePixels($im)===$hash,'mutated');
    // A hinted zero can be too close to an O at 25pt. Never guess.
    $actual=stemStudioScaleNumber(scalePrint($font,$label),$bounds);
    scaleCheck($actual===(int)$label || ($actual===null && str_contains($label,'0')),'25pt '.$label);
}
foreach (['0','1','3','4','8','9','10','-5','17'] as $label) {
    foreach (range(0,2) as $dx) {
        $value=stemStudioScaleNumber(scalePrint($font,$label,14,3,$dx),$bounds);
        scaleCheck($value===null || $value===(int)$label,'resampled false match');
        if ($value!==null) $small=($small??0)+1;
    }
}
scaleCheck(($small??0)>=18,'too few small, resampled stencils');
if (!str_contains($font,'KaTeX')) scaleCheck(stemStudioScaleNumber(scalePrint($font,'−21'),$bounds)===-21,'Unicode minus');
foreach (['-0','003','00','1.4','0.8','2,9','23%','--2','+1','1-2','II','e3','35°','13 cm','1  2','123456','0:4'] as $label)
    scaleCheck(stemStudioScaleNumber(scalePrint($font,$label),$bounds)===null,'reject '.$label);
foreach ($fonts as $f) foreach ([15,25,38] as $size) {
    foreach (array_merge(range(0,19),[-32,66,78,99]) as $label) {
        $actual=stemStudioScaleNumber(scalePrint($f,(string)$label,$size),$bounds);
        scaleCheck($actual===null || $actual===$label,'wrong number '.$label);
    }
    foreach (str_split('OIlZoESGTBQrg!?#') as $letter)
        scaleCheck(stemStudioScaleNumber(scalePrint($f,$letter,$size),$bounds)===null,'letter '.$letter);
}
foreach ($fonts as $regular) {
    $bold=preg_replace('/(?:-Regular)?\.ttf$/D','-Bold.ttf',$regular);
    if (!is_readable($bold)) continue;
    foreach ([38,55,56,57,59] as $size) {
        $sample=scalePrint($bold,'g',$size);
        scaleCheck(stemStudioScaleNumber($sample,['x'=>8,'y'=>2,'width'=>200,'height'=>96])===null,
            'bold g read as a digit at '.$size.'pt');
    }
    $recognized=0;
    foreach (['1','5','6','10','21','54','97'] as $number) {
        $actual=stemStudioScaleNumber(scalePrint($bold,$number),$bounds);
        scaleCheck($actual===null || $actual===(int)$number,'incorrect bold digit');
        if ($actual!==null) ++$recognized;
    }
    scaleCheck($recognized>=5,'bold stencils unavailable');
    foreach (['S','O','B','l'] as $letter)
        scaleCheck(stemStudioScaleNumber(scalePrint($bold,$letter),$bounds)===null,'bold letter '.$letter);
}
$img=scalePrint($font,'125');
$ink=stemStudioScaleRun($img,$bounds);
scaleCheck(count($ink)===3,'digits');
$left=$bounds['x']+$ink[0]['x'];
$top=$bounds['y']+$ink[0]['y'];
scaleCheck(stemStudioScaleNumber($img,['x'=>$left]+$bounds)===null,'clipped side');
scaleCheck(stemStudioScaleNumber($img,['y'=>$top,'height'=>48]+$bounds)===null,'clipped top');
imagesetpixel($img,181,67,0x888888);
scaleCheck(stemStudioScaleNumber($img,$bounds)===null,'unexplained mark');
$img=scalePrint($font,'12');
imagesetpixel($img,190,64,imagecolorallocatealpha($img,255,255,255,100));
scaleCheck(stemStudioScaleNumber($img,$bounds)===12,'flattened white');
imagealphablending($img,false);
imagesetpixel($img,190,64,imagecolorallocatealpha($img,255,255,255,100));
scaleCheck(stemStudioScaleNumber($img,$bounds)===null,'transparent crop');
$img=scalePrint($font,'6');
imagettftext($img,25,0,41,50,0,$font,'2');
scaleCheck(stemStudioScaleNumber($img,$bounds)===null,'superscript');
echo "$checks checks on isolated integer scales, $small small samples read.\n";
