<?php
// Synthetic Poppler output only. No PDF tools, images, model or database.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiovector.php';

function sampleCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
}
function sampleRead(string $art,string $words=''): array {
    $svg='<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.
        'viewBox="0 0 2000 1000">'.$art.'</svg>';
    $text='<doc><page width="2000" height="1000">'.$words.'</page></doc>';
    return (new StemStudioPdfDrawing())->read($svg,$text,[0,0,2000,1000],[2000,1000]);
}
function sampleHold(string $art,string $why,string $words=''): void {
    try {
        sampleRead($art,$words);
    } catch (InvalidArgumentException $e) {
        sampleCheck(trim($e->getMessage())!=='','Missing recovery message');
        return;
    }
    throw new LogicException($why);
}
function samplePath(array $d,string $extra=''): string {
    $cmd=implode(' ',array_map(static fn($p)=>implode(' ',$p),$d));
    return '<path fill="none" stroke="#204a8f" stroke-width="2" stroke-linecap="round" '.
        'stroke-linejoin="round" d="'.$cmd.'" '.$extra.'/>';
}

// Four to seven points per pixel, a plateau, near-horizontal extrema,
// sharp corners and an isolated step. Every retained point must be verbatim.
$d=[];
for ($i=0;$i<4801;$i++) {
    $x=round(100+0.16*$i,2);
    $y=round(330-165*exp(-(($x-475)/110)**2),2);
    if ($i===599) $y-=0.01;
    if ($i>=1000 && $i<=1008) $y=325;
    if ($i>=1300 && $i<=1306) $y+=7;
    if ($i===1900) $y+=0.21;
    $d[]=[$i?'L':'M',$x,round($y,2)];
}
$clip='<defs><clipPath id="clip1"><path d="M115 140 L840 140 L840 350 L115 350 Z"/></clipPath></defs>';
$curve=samplePath($d,'clip-path="url(#clip1)" stroke-opacity=".75"');
$word='<word xMin="200" xMax="212" yMin="200" yMax="214">X</word>';
$letter='<g fill="#000000"><use x="200" y="212" xlink:href="#glyph-1-8"/></g>';
$art=sampleRead($clip.$letter.$curve,$word);
sampleCheck(count($art['paths'])===1 && array_column($art['labels'],'text')===['X'],'Mark or label dropped');
$path=$art['paths'][0];
sampleCheck($path['stroke']==='#204a8f' && $path['strokeOpacity']===0.75 && $path['lineWidth']==2 &&
    $path['clip']==[115,140,725,210],'Paint or clipping changed');
$out=$path['d'];
sampleCheck(count($out)<2500 && $out[0]===$d[0] && end($out)===end($d),'Endpoints or reduction');
$kept=[0=>true];
$start=0;
foreach (array_slice($out,1) as $point) {
    $end=$start+1;
    while (isset($d[$end]) && $d[$end]!==$point) $end++;
    sampleCheck(isset($d[$end]) && $end-$start<=8,'Invented, reordered or excessively spaced point');
    $kept[$end]=true;
    [,$x,$y]=$d[$start];
    $dx=$point[1]-$x;
    $dy=$point[2]-$y;
    for ($j=$start+1;$j<$end;$j++) {
        $cross=abs(($d[$j][2]-$y)*$dx-($d[$j][1]-$x)*$dy);
        sampleCheck(hypot($dx,$dy)<=1.5 && $cross/hypot($dx,$dy)<=0.015+1e-9 &&
            $cross/$dx<=0.05+1e-9,'Chord exceeded the error bound');
    }
    $start=$end;
}
foreach ([599,1000,1008,1299,1300,1306,1307,1899,1900,1901] as $i)
    sampleCheck(isset($kept[$i]),'A corner or step moved');
for ($i=1;$i<count($d)-1;$i++) {
    [,$x,$y]=$d[$i];
    $a=$y<=>$d[$i-1][2];
    $b=$d[$i+1][2]<=>$y;
    if ($x<=117 || $x>=838 || $a!==$b)
        sampleCheck(isset($kept[$i]),'A clip edge, plateau or extremum moved');
}

// The existing cap still accepts exactly 3,000 commands without changes.
// A later tick may first expose the overflow. Preserve both strokes, dash
// phase and paint order, even with two separately sampled curves.
$within=array_slice($d,0,3000);
$first=samplePath($within);
sampleCheck(sampleRead($first)['paths'][0]['d']===$within,'Changed a drawing already inside the cap');
$tick=samplePath([['M',10,10],['L',15,10]],'stroke-dasharray="2 1" stroke-dashoffset="0.5"');
$late=sampleRead($first.$tick)['paths'];
sampleCheck(count($late)===2 && count($late[0]['d'])<2500 &&
    $late[1]===sampleRead($tick)['paths'][0],'Lost the tick or changed its dash phase');
$second=str_replace(['#204a8f','stroke-width="2"'],['#225544','stroke-width="3"'],$first);
$pair=sampleRead($first.$second)['paths'];
sampleCheck(array_column($pair,'stroke')===['#204a8f','#225544'] &&
    count($pair[0]['d'])+count($pair[1]['d'])<=3000,'Overlaid strokes were merged or exceeded the cap');

$raw=$path;
$raw['d']=$d;
$paths=[$raw];
$radii=[[1,0]];
$saved=stemStudioSampledStrokeSavings($paths,$radii);
sampleCheck($saved===count($d)-count($out) && $paths===[$path] && $radii===[[1.015,0]],
    'Incorrect command count or missing allowance for text occlusion');
sampleCheck(!stemStudioSampledStrokeSavings($paths,$radii) && $paths===[$path],'Second pass accumulated error');
foreach ([['dash'=>[2,1],'dashOffset'=>0],['fill'=>'#ffffff'],['cap'=>'square'],['join'=>'miter'],
    ['lineWidth'=>0.5],['lineWidth'=>5],['d'=>array_slice($d,0,2499)]] as $change) {
    $paths=[$change+$raw];
    $radii=[[1,0]];
    sampleCheck(!stemStudioSampledStrokeSavings($paths,$radii) && $paths===[$change+$raw] &&
        $radii===[[1,0]],'Ineligible paint or path was reduced');
}
foreach ([['M',420,100],['Z'],['C',419,120,420,120,420,120],['L',419.84,300],['L',400,300]] as $bad) {
    $variant=$d;
    $variant[2000]=$bad;
    sampleHold(samplePath($variant),'Altered a gap, closure, cubic, vertical or reversed segment');
}
sampleHold(samplePath($d,'stroke-dasharray="3 3"'),'Changed dash spacing on a dense curve');
$flat=$rough=$wide=$tooMany=$tangent=[];
for ($i=0;$i<=6000;$i++) {
    $x=round(100+0.16*$i,2);
    $op=$i?'L':'M';
    $tooMany[]=[$op,$x,215];
    if ($i>=4000) continue;
    $flat[]=[$op,$x,215];
    $x0=round(100+$i*0.2,2);
    $tangent[]=[$op,$x0,round(215.01-0.1*($x0-213)-($i===565?0.01:0),2)];
    $rough[]=[$op,$x,200+($i%2?0.01:0)];
    $wide[]=[$op,100+$i*0.4,220];
}
sampleHold($letter.samplePath($flat),'A covered glyph was exposed',$word);
// The original touches the expanded text box at (213,215); the nearest
// chord misses that corner by 0.01 px in Y. Retain the original refusal.
$clear=sampleRead(samplePath($tangent))['paths'][0]['d'];
sampleCheck(!in_array($tangent[565],$clear,true),'The occlusion test must exercise a replaced vertex');
sampleHold($letter.samplePath($tangent),'Subpixel displacement exposed a covered label',$word);
sampleHold(samplePath($rough),'An oscillating signal was discarded');
sampleHold(samplePath($wide),'A sparse line was reduced');
sampleHold(samplePath($tooMany),'Changed the input ceiling');
sampleHold($first.str_repeat($tick,400),'Changed the path ceiling');
echo "Dense sampled curves, exact bends, clipping, paint order, label safety and original budgets passed.\n";
