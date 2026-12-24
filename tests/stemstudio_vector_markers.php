<?php
// Run locally: php tests/stemstudio_vector_markers.php
// Synthetic Poppler streams only. Compare packed output against independently
// read, ordinary editable paths, including order, paint and every control.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudiovector.php';

$checks=0;
function markerCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}

function markerRead(string $body,string $words='',?GdImage $page=null): array {
    $svg='<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.
        'viewBox="0 0 2000 300">'.$body.'</svg>';
    $bbox='<doc><page width="2000" height="300">'.$words.'</page></doc>';
    return (new StemStudioPdfDrawing())->read($svg,$bbox,[0,0,2000,300],[2000,300],$page,2000,[true]);
}
function markerHold(string $why,string $body,string $words=''): void {
    try { markerRead($body,$words); }
    catch (InvalidArgumentException $e) {
        markerCheck(trim($e->getMessage())!=='','No explanation for '.$why);
        return;
    }
    throw new LogicException('Unexpectedly accepted '.$why);
}

function markerPath(float $x,float $y,int $variation=0,string $close='',string $extra=''): string {
    // Four small, independent control changes give 81 possible X profiles.
    $handles=[];
    for ($i=0;$i<4;$i++) {
        $handles[]=2.2+($variation%3)/100;
        $variation=intdiv($variation,3);
    }
    [$a,$b,$c,$d]=$handles;
    $shape="M0 -4 C$a -4 4 -2.2 4 0 C4 2.2 $b 4 0 4 C-$c 4 -4 2.2 -4 0 C-4 -2.2 -$d -4 0 -4".$close;
    return '<path d="'.$shape.'" transform="matrix(1,0,0,1,'.$x.','.$y.')" fill="#3060c0" stroke="#204060" '.
        'stroke-linecap="round" stroke-linejoin="round" stroke-width="1" '.$extra.'/>';
}

// Independent decoder. Each returned item represents *one* paint operation.
function markerExpand(array $paths): array {
    $out=[];
    foreach ($paths as $path) {
        if (!isset($path['marks'])) {
            $out[]=$path;
            continue;
        }
        markerCheck(count($path['markX'])<=64 && count($path['markY'])<=64,'Exceeded the profile table');
        markerCheck(!isset($path['dx']) && !isset($path['dy']) && !isset($path['moveClip']),'Unexpected shift');
        foreach ($path['marks'] as [$x,$y,$i,$j]) {
            $xs=$path['markX'][$i];
            $ys=$path['markY'][$j];
            markerCheck(count($xs)===12 && count($ys)===12 && $x>=0 && $x<=2000 && $y>=0 && $y<=300,
                'Invalid marker centre or offset count');
            $item=$path;
            unset($item['marks'],$item['markX'],$item['markY']);
            $point=0;
            foreach ($path['d'] as $k=>$cmd) {
                for ($at=1;$at<count($cmd);$at+=2) {
                    $p=$k===6?0:$point++%12;
                    markerCheck($cmd[$at]===$path['markX'][0][$p] && $cmd[$at+1]===$path['markY'][0][$p] &&
                        hypot($xs[$p]-$cmd[$at],$ys[$p]-$cmd[$at+1])<=.0500001,'Changed marker family');
                    $item['d'][$k][$at]=round($x+$xs[$p],3);
                    $item['d'][$k][$at+1]=round($y+$ys[$p],3);
                }
            }
            $out[]=$item;
        }
    }
    return $out;
}

$dot=markerPath(100,80);
$line='<path d="M20 220 L150 220" fill="none" stroke="#011223"/>';
$paths=static fn($art)=>markerRead($art)['paths'];
$sizes=static fn($paths)=>array_map(static fn($p)=>count($p['marks']??[]),$paths);
markerCheck(count($paths(str_repeat($dot,23)))===23,'Ordinary markers changed below the threshold');
markerCheck($sizes($paths(str_repeat($dot,24)))===[24],'Threshold is not 24');
foreach (['',' Z',' Z M0 -4'] as $end) {
    $body='';
    $expected=[];
    for ($i=0;$i<100;$i++) {
        // Explicitly keep duplicate positions and translucent overlapping paint.
        $piece=markerPath(100+.01*($i%7),80+.01*($i%3),$i%19,$end,'stroke-opacity=".75" fill-opacity=".502"');
        $body.=$piece;
        $expected[]=$paths($piece)[0];
    }
    $packed=$paths($body);
    markerCheck($sizes($packed)===[100] && count($packed[0]['markX'])===19,'Unexpected compact structure');
    markerCheck(markerExpand($packed)===$expected,'Reordered or altered overlapping marks');
    markerCheck(markerExpand(json_decode(json_encode($packed,JSON_THROW_ON_ERROR),true))==$expected,
        'Reload changed independent geometry');
}

// Half-hundredth centres and a second starting direction must also survive.
$half=str_replace('4 -2.2 4 0 C4 2.2','4.01 -2.2 4.01 0 C4.01 2.2',$dot);
$rotated=str_replace('matrix(1,0,0,1,','matrix(0,-1,1,0,',$half);
$red=str_replace('#3060c0','#cc0033',$dot);
$thin=str_replace('stroke-width="1"','stroke-width=".7"',$red);
$groups=[$half,$rotated,$red,$thin];
$expected=[];
$body='';
foreach ($groups as $one) {
    $body.=str_repeat($one,24);
    array_push($expected,...array_fill(0,24,$paths($one)[0]));
}
$packed=$paths($body);
markerCheck($sizes($packed)===[24,24,24,24] && $packed[0]['marks'][0][0]===100.005,
    'Rotation, half-hundredth centre or paint boundary lost');
markerCheck(markerExpand($packed)===$expected,'A second shape or paint changed');

$body='';
$expected=[];
for ($i=0;$i<81;$i++) {
    $piece=markerPath(100,80,$i);
    $body.=$piece;
    $expected[]=$paths($piece)[0];
}
$packed=$paths($body);
markerCheck(count($packed[0]['markX'])===64 && markerExpand($packed)===$expected,
    'Profile overflow merged, lost or changed an instance');

foreach ([
    'open contour'=>str_replace('-4" transform','-3.9" transform',$dot),
    'bad terminal move'=>markerPath(100,80,0,' Z M0 -3'),
    'non-tangent'=>str_replace('C2.2 -4','C2.2 -3.99',$dot),
    'unlike oval'=>str_replace('matrix(1,0,0,1,','matrix(1,0,0,1.1,',$dot),
    'wide stroke'=>str_replace('stroke-width="1"','stroke-width="5"',$dot),
    'non-round join'=>str_replace('linejoin="round"','linejoin="bevel"',$dot),
    'dash'=>markerPath(100,80,0,'','stroke-dasharray="2 4"'),
    'solid block'=>str_replace('stroke="#204060"','stroke="none"',$dot)
] as $why=>$unsupported)
    markerCheck(count($paths(str_repeat($unsupported,24)))===24,'Packed '.$why);
$drift=str_replace('C2.2 -4','C2.26 -4',$dot);
markerCheck($sizes($paths(str_repeat($dot,24).$drift))===[24,0],'Near but different control accepted');
markerCheck($sizes($paths(str_repeat($dot,24).$line.str_repeat($dot,24)))===[24,0,24],
    'A series crossed another path');

// Clip and glyph layer boundaries. Only the centre may touch an edge.
// The printed glyph uses the original, per-instance coverage proof.
$clip='<defs><clipPath id="clip1"><path d="M100 50 L120 50 L120 90 L100 90 Z"/></clipPath></defs>';
$in=static fn($dots)=>$clip.'<g clip-path="url(#clip1)">'.$dots.'</g>';
$clipped=$paths($in(str_repeat($dot,24)));
markerCheck($sizes($clipped)===[24] && $clipped[0]['clip']==[100,50,20,40],'Missing inclusive clip edge');
markerCheck(count($paths($in(str_repeat(markerPath(99.99,80),24))))===24,'Centre outside clip');
markerCheck($sizes($paths($in(str_repeat($dot,24)).str_repeat($dot,24)))===[24,24],'Merged different clips');
$word='<word xMin="100" xMax="101" yMin="79" yMax="81">P</word>';
$glyph='<g fill="#000000"><use x="100" y="80" xlink:href="#glyph-1-8"/></g>';
$outside=str_replace('x="100"','x="2100"',$glyph);
$split=str_repeat(markerPath(60,80),24).$glyph.str_repeat(markerPath(140,80),24);
markerCheck($sizes(markerRead($split,$word)['paths'])===[24,24],'Packed across a glyph');
markerCheck($sizes($paths(str_replace($glyph,$outside,$split)))===[24,24],'Packed across an exterior glyph');
$around=str_repeat(markerPath(60,80),18).str_repeat(markerPath(140,80),18);
markerCheck($sizes(markerRead($glyph.$around,$word)['paths'])===[36],
    'Union of disjoint points hid a visible label');
markerHold('late mark on label',$glyph.$around.$dot,$word);
markerCheck($sizes(markerRead(str_repeat($dot,24).$glyph,$word)['paths'])===[24],
    'Earlier filled markers hid a later label');
$ring=str_replace('fill="#3060c0"','fill="none"',$dot);
markerCheck($sizes(markerRead($glyph.str_repeat($ring,30),$word)['paths'])===[30],
    'A hollow dot with a clear centre hid a visible label');
markerHold('ring edge on label',$glyph.str_repeat(str_replace(',100,80)',',104,80)',$ring),25),$word);

// A printed black-circle character may own the next hollow outline.
// Keep that one path separate even when identical outlines follow it.
$page=imagecreatetruecolor(2000,300);
imagefill($page,0,0,0xffffff);
imagefilledellipse($page,104,80,9,9,0x204060);
$symbol='<defs><g id="glyph-1-8"><path d="M4 -8 C6.2 -8 8 -6.2 8 -4 C8 -1.8 6.2 0 4 0 '.
    'C1.8 0 0 -1.8 0 -4 C0 -6.2 1.8 -8 4 -8 Z M4 -8"/></g></defs>';
$fill='<g fill="#204060"><use x="100" y="84" xlink:href="#glyph-1-8"/></g>';
$circleWord='<word xMin="100" xMax="108" yMin="76" yMax="84">●</word>';
$outline=static fn($x)=>str_replace('fill="#3060c0"','fill="none"',markerPath($x,80,0,' Z M0 -4'));
$pair=$symbol.$fill.$outline(104);
$separate=markerRead($pair.str_repeat($outline(180),24),$circleWord,$page);
markerCheck($sizes($separate['paths'])===[0,24] && $separate['paths'][0]['fill']==='#204060' &&
    $separate['paths'][1]['fill']===null && !$separate['labels'],'Glyph fill applied to a series');
$held=false;
try { markerRead($pair.str_repeat($outline(104),24),$circleWord,$page); }
catch (InvalidArgumentException $e) { $held=true; }
markerCheck($held,'Packed strokes hid the printed dot');

// Centre on the far edge, and a rejected exterior object between two runs.
$edge=$paths($in(str_repeat(markerPath(120,90),24)));
markerCheck($sizes($edge)===[24],'Clip edge lost');
$skip='<path d="M3000 20 L3010 30" fill="none" stroke="#000000"/>';
markerCheck($sizes($paths(str_repeat($dot,24).$skip.str_repeat($dot,24)))===[24,24],
    'Combined marks across a skipped stroke');

// Ordinary path/command budgets continue to apply separately.
markerCheck(count($paths(str_repeat($line,392).str_repeat($dot,8).$line))===394,'Eight-dot recovery failed');
markerHold('seven separate marks at cap',str_repeat($line,393).str_repeat($dot,7).$line);
markerHold('ordinary 401 paths',str_repeat($line,401));
$limit=$paths(str_repeat($dot,3600));
markerCheck($sizes($limit)===[3600] && strlen(json_encode($limit))<220000,'3,600 bounded points failed');
markerHold('3,601 points',str_repeat($dot,3601));
markerHold('3,601 across series',str_repeat($dot,1800).str_repeat($red,1801));
$trace='<path fill="none" stroke="#112233" d="M2 2 '.str_repeat('L3 4 ',2995).'"/>';
markerHold('more than 3000 regular commands after packing',str_repeat($dot,24).$trace);
echo "OK $checks lossless marker checks\n";
