<?php
// Offline. Drawn from scratch with GD. No model, site or worksheet files.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetreferences.php';
require_once __DIR__.'/../includes/worksheetflow.php';
require_once __DIR__.'/../includes/worksheetflowline.php';

$checks=0;
function lineCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new LogicException($why);
}

function ovalSheet(bool $vertical,bool $reverse,string $issue='',int $count=3): array {
    $names=array_slice(['Grass','Vole','Hawk','Wolf','Lake'],0,$count);
    if ($issue==='repeated') $names[2]=$names[0];
    $x=25;
    $y=34;
    $rx=$vertical?114:87;
    $ry=$vertical?47:65;
    $pitch=$vertical?262:347;
    $span=$pitch*($count-1);
    $width=$vertical?740:$span+235;
    $height=$vertical?$span+164:408;
    $page=imagecreatetruecolor($width+$x+26,$height+$y+42);
    imagefill($page,0,0,0xffffff);
    // Neighbouring ink outside the given bounds cannot affect the proof.
    imagefilledrectangle($page,0,0,imagesx($page)-1,22,0x133558);
    $font=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    if ($issue!=='untitled') imagettftext($page,18,0,$x+26,$y+48,0x034537,$font,'B7');
    $nodes=[];
    foreach ($names as $i=>$name) {
        $cx=$x+($vertical?370:117+$pitch*$i);
        $cy=$y+($vertical?82+$pitch*$i:204);
        $nodes[]=[$cx,$cy];
        imagefilledellipse($page,$cx,$cy,2*$rx+1,2*$ry+1,0x1d3142);
        imagefilledellipse($page,$cx,$cy,2*$rx-9,2*$ry-9,0xffffff);
        if ($i===1 && $issue==='rim') {
            if ($vertical) imagefilledrectangle($page,$cx+$rx-10,$cy-1,$cx+$rx+1,$cy+1,0xffffff);
            else imagefilledrectangle($page,$cx-1,$cy-$ry-1,$cx+1,$cy-$ry+10,0xffffff);
        }
        if ($i===1 && $issue==='blank') continue;
        $bbox=imagettfbbox(20,0,$font,$name);
        imagettftext($page,20,0,$cx-intdiv($bbox[2]+$bbox[0],2),$cy-intdiv($bbox[1]+$bbox[7],2),0x152233,$font,$name);
    }
    for ($i=0;$i+1<$count;++$i) {
        if (!$i && $issue==='missing') continue;
        [$cx,$cy]=$nodes[$i];
        $radius=$vertical?$ry:$rx;
        $end=$pitch-2*$radius;
        $back=$i===0 && $issue==='mixed'?!$reverse:$reverse;
        $point=static function(int $p,int $s=0)use($cx,$cy,$vertical,$back,$end,$radius) {
            $p=$radius+($back?$end-$p:$p);
            return $vertical?[$cx+$s,$cy+$p]:[$cx+$p,$cy+$s];
        };
        $line=static function(int $p,int $q,int $w,int $z,int $col)use($page,$point) {
            [$x,$y]=$point($p,$q);
            [$u,$v]=$point($w,$z);
            imagefilledrectangle($page,min($x,$u),min($y,$v),max($x,$u),max($y,$v),$col);
        };
        $line(0,-2,$end,2,0x213043);
        $top=[...$point($end-24,-13),...$point($end-24,13),...$point($end)];
        if ($i || $issue!=='plain') imagefilledpolygon($page,$top,0x213043);
        if ($i) continue;
        $mid=intdiv($end,2);
        if ($issue==='double') imagefilledpolygon($page,[...$point(24,-13),...$point(24,13),...$point(0)],0x213043);
        if ($issue==='pale') imagefilledpolygon($page,[...$point(24,-13),...$point(24,13),...$point(0)],0xeeeeee);
        if ($issue==='branch') $line($mid,0,$mid+2,44,0x231122);
        if ($issue==='dot') $line($mid,24,$mid+4,28,0x141824);
        if ($issue==='cut') $line($mid,-8,$mid+2,8,0xffffff);
        if ($issue==='cracked') $line($end-21,5,$end-19,7,0xffffff);
        if ($issue==='open') $line($end-23,-8,$end-12,8,0xffffff);
        if ($issue==='rubbing') $line($end-1,-7,$end,7,0xffffff);
    }
    if ($issue==='trim') {
        if ($vertical) $y+=38;
        else $x+=36;
    }
    if ($issue==='translucent') {
        imagealphablending($page,false);
        imagesetpixel($page,$x+5,$y+5,0x33ffffff);
    }
    return [$page,compact('x','y','width','height'),$names,$nodes];
}

foreach ([false,true] as $vertical) foreach ([false,true] as $reverse) {
    $case=($vertical?'vertical':'horizontal').($reverse?' reverse':' forward');
    foreach ([3,4,5] as $n) {
        [$page,$bounds,$names,$nodes]=ovalSheet($vertical,$reverse,$n===4?'untitled':'',$n);
        $g=stemStudioOvalLineGeometry($page,$bounds);
        lineCheck(($g['axis']??null)===($vertical?'y':'x'),"Missing geometry $case $n");
        lineCheck(count($g['boxes'])===$n && count($g['paths'])===$n-1,"Incomplete chain $case $n");
        foreach ($nodes as $j=>[$cx,$cy]) {
            [$x,$y,$w,$h]=$g['boxes'][$j];
            lineCheck(abs($cx-$x-intdiv($w,2))<=1 && abs($cy-$y-intdiv($h,2))<=1,"Page coordinates $case $j");
        }
        $positions=stemStudioFlowLocations($page,$g['boxes'],$names);
        lineCheck($positions===array_flip($names),"Label reading $case $n");
        $edges=stemStudioFlowConnections($page,$bounds,$g);
        foreach ($g['paths'] as $j=>$path) {
            lineCheck($path===['from'=>$j,'to'=>$j+1,'mark'=>$reverse?'reverse':'forward'],"Direction $case $n");
            lineCheck($edges['out'][$j+(int)$reverse]===$j+(int)!$reverse,"Connection $case $n");
        }
        if ($n!==3) continue;
        // Two commonly confused relations with an explicit printed convention.
        [$first,$middle,$last]=$reverse?array_reverse($names):$names;
        $q=['type'=>'multipart','prompt'=>'Use the food web. Arrows point from food to consumer.',
            'parts'=>[['type'=>'string','prompt'=>"(a) Direct consumer of $first: ___",'blankanswer'=>$middle],
                      ['type'=>'string','prompt'=>"(b) Organism eaten directly by $middle: ___",'blankanswer'=>$first]],
            'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'label'],['kind'=>'label']]]];
        foreach ([false,true] as $bad) {
            $card=$q;
            if ($bad) foreach ([0,1] as $index) $card['parts'][$index]['blankanswer']=$last;
            $claims=stemStudioFlowClaims($card);
            lineCheck(count($claims)===2,"Missing claims $case");
            foreach ($claims as $claim) {
                $next=$edges['out'][$positions[$claim['origin']]]??null;
                lineCheck(($next===$positions[$claim['word']])===!$bad,"Incorrect direct link $case");
            }
        }
    }
    foreach (['missing','plain','cut','double','pale','branch','dot','mixed','rim','blank','cracked',
              'open','rubbing','trim','translucent'] as $damage) {
        [$page,$bounds]=ovalSheet($vertical,$reverse,$damage);
        lineCheck(stemStudioOvalLineGeometry($page,$bounds)===null,"Ambiguous $case $damage");
    }
    [$page,$bounds,$names]=ovalSheet($vertical,$reverse,'repeated');
    $geometry=stemStudioOvalLineGeometry($page,$bounds);
    lineCheck($geometry && stemStudioFlowLocations($page,$geometry['boxes'],['Grass'])===null,"Repeated name $case");
}
foreach ([[],['x'=>0,'y'=>0,'width'=>'100','height'=>100],['x'=>0,'y'=>0,'width'=>2601,'height'=>200],
          ['x'=>-1,'y'=>0,'width'=>128,'height'=>128]] as $invalid)
    lineCheck(stemStudioOvalLineGeometry($page,$invalid)===null,'Unsafe bounds');
echo "Touching oval flow checks: $checks passed.\n";
