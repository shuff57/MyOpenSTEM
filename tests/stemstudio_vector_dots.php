<?php
// Synthetic Poppler streams. No external programs, PDFs or uploads.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiovector.php';

function dotCheck(bool $ok,string $reason): void {
    if (!$ok) throw new LogicException($reason);
}
function dotRead(string $source,string $words,string $runs,int $scale=2000,string $draw='filled'): array {
    $svg='<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.
        'viewBox="0 0 2000 200">'.$source.'</svg>';
    $bbox='<doc><page width="2000" height="200">'.$words.'</page></doc>';
    $raw='<pdf2xml><page number="1">'.$runs.'</page></pdf2xml>';
    $printed=StemStudioPdfDrawing::printedWords($bbox,$raw,1);
    $h=intdiv($scale,10);
    $canvas=imagecreatetruecolor($scale,$h);
    imagefill($canvas,0,0,0xffffff);
    $px=static fn(float $v)=>(int)round($v*$scale/2000);
    imagerectangle($canvas,$px(40),$px(79),$px(47),$px(89),0);
    foreach ([100,$draw==='neighbor'?114.06:118] as $x) {
        if ($draw==='missing') continue;
        imagefilledellipse($canvas,$px($x+7),$px(84),$px(14),$px(14),$draw==='red'?0xff0000:0x336699);
        if ($draw==='hollow') imagefilledellipse($canvas,$px($x+7),$px(84),$px(10),$px(10),0xffffff);
    }
    return (new StemStudioPdfDrawing())->read($svg,$bbox,[10,10,250,150],[$scale,$h],
        $draw==='absent'?null:$canvas,$scale,$printed);
}
function dotHold(string $name,string $source,string $words,string $runs,string $draw='filled'): void {
    global $holds;
    try {
        dotRead($source,$words,$runs,2000,$draw);
    } catch (InvalidArgumentException $e) {
        dotCheck(trim($e->getMessage())!=='','Missing teacher guidance');
        $holds++;
        return;
    }
    throw new LogicException('Unexpected marker acceptance for '.$name);
}

$holds=0;
$circle='M7 -12 C3.6863 -12 1 -9.3137 1 -6 C1 -2.6863 3.6863 0 7 0 '.
    'C10.3137 0 13 -2.6863 13 -6 C13 -9.3137 10.3137 -12 7 -12 Z M7 -12';
$defs='<defs><g><g id="glyph-2-1"><path d="'.$circle.'"/></g></g></defs>';
$fill='<g fill="#336699"><use x="100" y="90" xlink:href="#glyph-2-1"/></g>';
$stroke='<path d="'.$circle.'" transform="matrix(1,0,0,1,100,90)" fill="none" '.
    'stroke-linejoin="round" stroke-linecap="round" stroke="#336699" stroke-width="2"/>';
$pair=$fill.$stroke;
$next=str_replace('100','118',$pair);
$axis='<path d="M20 120 L210 120" fill="none" stroke="#000000"/>';
$word='<word xMin="100" xMax="114" yMin="76" yMax="92">●</word>';
$run='<text top="76" left="100" width="14" height="16">●</text>';
$double=str_replace(['114','●'],['132','●●'],$word);
$both=str_replace(['14','●'],['32','●●'],$run);
$number='<g fill="#000000"><use x="40" y="90" xlink:href="#glyph-1-0"/></g>';
$zero='<word xMin="40" xMax="48" yMin="77" yMax="91">0</word>';
$digit='<text top="77" left="40" width="8" height="14">0</text>';
$single=$defs.$pair.$axis;
foreach ([1800,2000] as $scale) {
    $one=dotRead($single,$word,$run,$scale);
    $expected=dotRead($stroke.$axis,'','',$scale);
    $expected['paths'][0]['fill']='#336699';
    dotCheck($one===$expected,'Only fill should differ from the exact measured outline');
    $two=dotRead($defs.$axis.$pair.$next.$number,$double.$zero,$both.$digit,$scale);
    dotCheck(array_column($two['paths'],'fill')===[null,'#336699','#336699'] &&
        array_column($two['labels'],'text')===['0'],'Adjacent markers, paint order or numeric tick lost');
    dotCheck($two['paths'][2]['d'][0][1]-$two['paths'][1]['d'][0][1]>16,'Combined distinct positions');
    // At the smaller scan size their antialias margins overlap, but the two
    // measured strokes are disjoint. Keep each independently selectable.
    $close=dotRead($defs.$pair.str_replace('100','114.06',$pair),
        str_replace('132','128.06',$double),str_replace('32','28.06',$both),$scale,'neighbor');
    dotCheck(count($close['paths'])===2 && !$close['labels'],'Lost a close neighbor');
    $old='<defs><g><symbol overflow="visible" id="glyph-2-1"><path style="stroke:none;" d="'.$circle.
        '"/></symbol></g></defs>';
    dotCheck(dotRead($old.$pair.$axis,$word,$run,$scale)===$one,'Legacy glyph dialect');
    $rounded=str_replace(',100,90)',',100.006,90)',$single);
    $adjusted=dotRead($rounded,$word,$run,$scale);
    dotCheck($adjusted['paths'][0]['d']===dotRead(str_replace(',100,90)',',100.006,90)',$stroke),'','',$scale)
        ['paths'][0]['d'],'Keep measured subpixel positions');
}

foreach (['missing','absent','hollow','red'] as $draw) dotHold('raster '.$draw,$single,$word,$run,$draw);
dotHold('absent glyph',$defs.$stroke.$axis,$word,$run);
dotHold('absent definition',$pair.$axis,$word,$run);
dotHold('absent outline',$defs.$fill.$axis,$word,$run);
dotHold('painted twice',$defs.$pair.$pair.$axis,$word,$run);
dotHold('two claimed as one',$defs.$pair.$next.$axis,$word,$run);
dotHold('touching or overlapping outlines',$defs.$pair.str_replace('100','113.92',$pair),
    str_replace('132','127.92',$double),str_replace('32','27.92',$both),'neighbor');
dotHold('missing second mark',$single,$double,$both);
dotHold('duplicate printed runs',$single,$word,$run.$run);
dotHold('duplicate text boxes',$single,$word.$word,$run);
dotHold('absent text evidence',$single,$word,'');
dotHold('conflicting ActualText',$single,$word,str_replace('●','0',$run));
dotHold('numeric label with a matching ring',$single,str_replace('●','0',$word),str_replace('●','0',$run));
dotHold('misplaced word',$single,str_replace('100','99',$word),str_replace(['100','14'],['99','15'],$run));
dotHold('duplicate numeric runs',$single.$number,$word.$zero,$run.$digit.$digit);
dotHold('intervening mark',$defs.$fill.$axis.$stroke,$word,$run);
dotHold('covered marker',$single.'<path fill="#ffffff" d="M95 70 L122 70 L122 100 L95 100 Z"/>',$word,$run);
dotHold('crossing line',$single.'<path fill="none" stroke="#111111" d="M80 57 L134 111"/>',$word,$run);
dotHold('letter disguised as dot',str_replace('3.6863','5.5',$single),$word,$run);
dotHold('different control point',$defs.$fill.str_replace('3.6863','3.72',$stroke),$word,$run);
dotHold('second contour',str_replace(' Z M7 -12',' Z M7 -12 L9 -12 Z',$single),$word,$run);
dotHold('invisible shape',str_replace('<path d=','<path opacity="0" d=',$defs).$pair,$word,$run);
dotHold('invisible outline',str_replace('<path d=','<path fill-opacity="0" d=',$defs).$pair,$word,$run);
dotHold('wrong ink',$defs.$fill.str_replace('#336699','#336698',$stroke),$word,$run);
dotHold('offset outline',str_replace(',100,90)',',100.02,90)',$single),$word,$run);
dotHold('skipped outline',$defs.$fill.str_replace(',100,90)',',900,90)',$stroke).$stroke,$word,$run);
dotHold('dashed outline',$defs.$fill.str_replace('<path','<path stroke-dasharray="2 1"',$stroke),$word,$run);
dotHold('translucent stroke',str_replace('stroke-width','stroke-opacity=".75" stroke-width',$single),$word,$run);
$clip='<defs><clipPath id="clip1"><path d="M50 50 L150 50 L150 130 L50 130 Z"/></clipPath></defs>';
dotHold('clipped fill',$clip.$defs.'<g clip-path="url(#clip1)">'.$pair.'</g>',$word,$run);
dotHold('clipped stroke',$clip.$defs.$fill.str_replace('<path','<path clip-path="url(#clip1)"',$stroke),$word,$run);
echo "Printed dots, intact axes and tick text at two scales, and $holds unsafe cases passed.\n";
