<?php
// Fresh GD artwork in a translated window. No source file, model, network,
// database or installed OCR tool. Run with the same GD/FreeType as imports.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetinstrument.php';
$checks=0;
function instrumentAssert(bool $condition,string $reason): void {
    global $checks;
    ++$checks;
    if (!$condition) throw new LogicException($reason);
}

function instrumentLabel(GdImage $page,int $x,int $y,int $size,string $text): void {
    $font=__DIR__.'/../katex/fonts/KaTeX_SansSerif-Regular.ttf';
    $box=imagettfbbox($size,0,$font,$text);
    if (!imagettftext($page,$size,0,$x-intdiv($box[0]+$box[2],2),$y-intdiv($box[1]+$box[7],2),0x143035,$font,$text))
        throw new LogicException('FreeType required');
}

function instrumentArtwork(GdImage $im): array {
    $w=imagesx($im); $h=imagesy($im);
    $page=imagecreatetruecolor($w+82,$h+134);
    imagefill($page,0,0,0xffffff);
    imagecopy($page,$im,37,89,0,0,$w,$h);
    instrumentLabel($page,250,40,26,'Instructions outside figure 82');
    return [$page,['x'=>37,'y'=>89,'width'=>$w,'height'=>$h]];
}

function instrumentTube(bool $water,bool $left=false,string $fault='',bool $slim=false): array {
    $page=imagecreatetruecolor(710,646);
    imagefill($page,0,0,0xffffff);
    $x=$water?247:300;
    $r=$water?($slim?411:479):350;
    $major=$water?3:4;
    $pitch=$water?22:24;
    $n=$water?18:16;
    $marked=$water?10:13;
    $level=110+$pitch*$marked+($fault==='between'?10:0);
    $ink=0x102424;
    $red=0xc92631;
    foreach ([$x,$r] as $wall) imagefilledrectangle($page,$wall-2,70,$wall+2,540,$ink);
    if ($water) {
        for ($col=$x+5;$col<=$r-5;++$col) {
            $z=($col-.5*($x+$r))/(.5*($r-$x));
            $y=$level-(int)round(28*$z*$z);
            if ($fault==='flat') $y=$level;
            if ($fault==='tilted') $y+=(int)round(14*$z);
            if ($fault==='nick' && $col===$x+38) $y-=10;
            imageline($page,$col,$y-4,$col,$y,0x244fa7);
            imageline($page,$col,$y+1,$col,532,0x99dafa);
            if ($fault==='second') imagesetpixel($page,$col,237,0x244fa7);
            if ($fault==='extra') imagesetpixel($page,$col,235,$ink);
        }
        imagefilledrectangle($page,$x-2,538,$r+2,540,$ink);
    } else {
        $inset=$slim?16:8;
        if ($fault==='hairline') $inset=19;
        if ($fault==='offCenter') $inset=21;
        imagefilledrectangle($page,$x+$inset,$level,$r-($fault==='offCenter'?11:$inset),558,$red);
        if ($fault!=='bulb') {
            if ($slim) {
                imagefilledellipse($page,325,553,68,68,$ink);
                imagefilledellipse($page,325,553,60,60,$red);
            } else imagefilledellipse($page,325,571,76,76,$red);
        }
        if ($fault==='ragged') imagefilledrectangle($page,$x+7,488,$r-7,490,$red);
        if ($fault==='slice') imagefilledrectangle($page,318,523,332,523,0xffffff);
        if ($fault==='secondRim') imagefilledrectangle($page,317,530,332,532,$ink);
        if ($fault==='blocked') imagefilledrectangle($page,309,522,337,532,$ink);
        if ($fault==='break') imagefilledrectangle($page,$x+6,458,$r-6,462,0xffffff);
        if ($fault==='detached') imagefilledrectangle($page,$x+6,532,$r-6,536,0xffffff);
    }
    for ($i=0;$i<=$n;++$i) {
        if ($i===5 && $fault==='missing') continue;
        $y=110+$pitch*$i+($fault==='shift' && $i===3?6:0);
        $full=$i%$major===0;
        $len=$full?57:28;
        imagefilledrectangle($page,$left?$x-$len:$r,$y-1,$left?$x:$r+$len,$y+1,$ink);
        if (!$full || ($fault==='lost' && $i===$major)) continue;
        $v=$water?70-2*$i:4-$i/2;
        if ($fault==='reverse') $v=-$v;
        if ($fault==='wrong' && $i===0) $v+=2;
        instrumentLabel($page,$left?$x-109:$r+109,$y,23,$fault==='word' && !$i?'k':(string)$v);
    }
    if ($fault==='faint') {
        // Extra pale minor marks halve the printed interval.
        for ($i=0;$i<$n;++$i) {
            $y=110+$pitch*$i+intdiv($pitch,2);
            imagefilledrectangle($page,$r,$y-1,$r+20,$y+1,0xbbbbbb);
        }
    }
    return instrumentArtwork($page);
}

function instrumentDial(int $radius=299,string $fault=''): array {
    $x=$radius+38; $y=$radius+56;
    $im=imagecreatetruecolor($x*2,$y+95);
    imagefill($im,0,0,0xffffff);
    $ink=0x132326; $red=0xc22d10;
    imagefilledarc($im,$x,$y,2*$radius,2*$radius,180,360,$ink,IMG_ARC_PIE);
    imagefilledarc($im,$x,$y,2*$radius-8,2*$radius-8,180,360,0xffffff,IMG_ARC_PIE);
    $point=static fn(float $a,float $d,float $shift=0)=>[
        $x-(int)round($radius*$d*cos($a)-$shift*sin($a)),
        $y-(int)round($radius*$d*sin($a)+$shift*cos($a))
    ];
    for ($i=0;$i<=12;++$i) {
        $a=$i*M_PI/12;
        if ($fault==='skip' && $i===1) continue;
        $start=$i%3?.91:.845;
        imagefilledpolygon($im,[...$point($a,$start,-2),...$point($a,.963,-2),
            ...$point($a,.963,2),...$point($a,$start,2)],$ink);
        if ($i%3 || ($fault==='lost' && !$i)) continue;
        [$lx,$ly]=$point($a,.717);
        $num=$fault==='reverse'?12-$i:$i;
        if (str_starts_with($fault,'join')) {
            $num*=10;
            if ($i===12) $lx=$x+(int)round(.75*$radius);
        }
        instrumentLabel($im,$lx,$ly,21,(string)$num);
    }
    if (str_starts_with($fault,'join')) {
        // Join a horizontal rule precisely to the side of the final zero.
        $right=0;
        for ($j=$y-15;$j<=$y+15;++$j) for ($i=$x+(int)(.69*$radius);$i<$x+.84*$radius;++$i) {
            $p=imagecolorat($im,$i,$j);
            if (3*($p>>16)+6*(($p>>8)&255)+($p&255)<1450) $right=max($right,$i);
        }
        imagefilledrectangle($im,$right,$y-2,$x+(int)round(.91*$radius),$y+2,$ink);
        if ($fault==='joinExtra') imagefilledrectangle($im,$right+1,$y-6,$right+3,$y-4,$ink);
    }
    $needle=static function(float $i) use ($point,$im,$red) {
        $a=$i*M_PI/12;
        imagefilledpolygon($im,[...$point($a,0,-3),...$point($a,.825,-3),
            ...$point($a,.825,3),...$point($a,0,3)],$red);
    };
    if ($fault!=='none') $needle($fault==='between'?5.45:($fault==='near'?5.07:5));
    if ($fault==='pair') $needle(7);
    imagefilledellipse($im,$x,$y,21,21,$red);
    return instrumentArtwork($im);
}

function instrumentQuestion(string $name,string $key,string $interval): array {
    return ['worksheetImport'=>true,'prompt'=>"Read this $name.",'type'=>'multipart',
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('2',64)],
        'diagram'=>['id'=>'studio-'.str_repeat('3',64),'alt'=>'Instrument diagram'],
        'responseLayout'=>['owner'=>0,'fields'=>[['kind'=>'value'],['kind'=>'value']]],
        'parts'=>[['type'=>'number','prompt'=>'1. Current reading: ___','points'=>1.25,'number'=>$key],
            ['type'=>'number','prompt'=>'2. Value of each small division: ___','points'=>.75,'number'=>$interval]],
        'answerCheck'=>['source'=>'independent'],'answerSeal'=>'opaque','verified'=>true,'answerVerified'=>true,
        'verification'=>'prior','sourceWarning'=>'Preserve this earlier instruction.'];
}

function instrumentProbe(array $q,array $art,string $name,?int $hold=null): void {
    [$image,$bounds]=$art;
    $fields=stemStudioInstrumentRequests($q);
    instrumentAssert(!empty($fields),$name.' should be inspected');
    $old=$q;
    stemStudioReviewInstrument($q,$image,$bounds,$fields);
    if ($hold===null) {
        instrumentAssert($q===$old,$name.' changed a corroborated question');
        return;
    }
    instrumentAssert(!isset($q['sourceCheck']) && !isset($q['answerCheck']) && !isset($q['answerSeal']) && !$q['verified'] &&
        !$q['answerVerified'] && $q['verification']==='' && str_starts_with($q['sourceWarning'],$old['sourceWarning']) &&
        (!$hold || str_contains($q['sourceWarning'],"Part $hold.")),$name.' missed a required hold');
    foreach (['verification','verified','answerVerified','sourceWarning','sourceCheck','answerCheck','answerSeal'] as $field)
        unset($q[$field],$old[$field]);
    instrumentAssert($q===$old,$name.' mutated assessment data');
}

$hot=instrumentQuestion('thermometer','-2.5','0.5');
$wet=instrumentQuestion('graduated cylinder','50','2');
$dial=instrumentQuestion('pressure gauge','5','1');
foreach ([false,true] as $left) {
    instrumentProbe($hot,instrumentTube(false,$left),'Half degree with negative sign');
    instrumentProbe($wet,instrumentTube(true,$left),'Read bottom of meniscus');
}
foreach ([false,true] as $left) {
    instrumentProbe($hot,instrumentTube(false,$left,'',true),'Fine column over an outlined bulb');
    instrumentProbe($wet,instrumentTube(true,$left,'',true),'Slender graduated cylinder');
    foreach (['between','missing','shift','lost','reverse','wrong'] as $fault) foreach ([false,true] as $water)
        instrumentProbe($water?$wet:$hot,instrumentTube($water,$left,$fault,true),'Slender scale '.$fault,1);
    foreach (['break','hairline','offCenter','slice','ragged','secondRim','blocked','bulb'] as $fault)
        instrumentProbe($hot,instrumentTube(false,$left,$fault,true),'Slender column '.$fault,1);
    foreach (['flat','tilted','nick','second','extra'] as $fault)
        instrumentProbe($wet,instrumentTube(true,$left,$fault,true),'Slender vessel '.$fault,1);
}
instrumentProbe($dial,instrumentDial(),'Angular marks');
instrumentProbe($dial,instrumentDial(394),'Larger angular marks');
$joined=instrumentQuestion('tachometer','50','10');
instrumentProbe($joined,instrumentDial(325,'join'),'Scale rule meeting final zero');
instrumentProbe($joined,instrumentDial(325,'joinExtra'),'Extra ink merging with a number',1);
foreach ([[$hot,instrumentTube(false)],[$wet,instrumentTube(true)],[$dial,instrumentDial()]] as [$q,$art]) {
    foreach ([0,1] as $part) {
        $wrong=$q;
        $wrong['parts'][$part]['number']='18';
        instrumentProbe($wrong,$art,'Contradicted reading or division',$part+1);
    }
    $one=$q;
    $one['responseLayout']['fields']=[$one['responseLayout']['fields'][0]];
    unset($one['parts']);
    $one['type']='number';
    $one['number']=$q['parts'][0]['number'];
    instrumentProbe($one,$art,'Single direct reading');
    $one['number']='111';
    instrumentProbe($one,$art,'Single wrong reading',0);
}
foreach (['bulb','faint','break','detached','between','missing','wrong','word','shift','reverse','lost'] as $fault)
    instrumentProbe($hot,instrumentTube(false,false,$fault),"Thermometer $fault",1);
foreach (['nick','second','extra','flat','tilted','missing','between','reverse'] as $fault)
    instrumentProbe($wet,instrumentTube(true,true,$fault),"Cylinder $fault",1);
foreach (['skip','reverse','between','near','lost','none','pair'] as $fault)
    instrumentProbe($dial,instrumentDial(314,$fault),"Gauge $fault",1);
instrumentProbe($hot,instrumentTube(true),'Wrong diagram',1);
instrumentProbe($dial,instrumentTube(false),'Unrelated instrument',1);
instrumentProbe(instrumentQuestion('digital gauge','5','1'),instrumentDial(),'Unsupported digital instrument',1);
foreach (['If the thermometer cooled further, report its reading.','Calculate the volume of the cylinder.',
    'Compare both gauges.','Measure the pressure in your own experiment.','Read the dot plot.'] as $stem)
    instrumentAssert(stemStudioInstrumentRequests(array_replace($hot,['prompt'=>$stem]))===[],'Unrelated reading');
foreach ([['approved'=>true],['qid'=>43],['variants'=>['variable']],['diagram'=>['source'=>['manual']]],
    ['diagram'=>['drawing'=>['manual']]],['responseLayout'=>['owner'=>1]]] as $change) {
    $edited=$old=array_replace($hot,$change);
    [$image,$bounds]=instrumentTube(true);
    stemStudioReviewInstrument($edited,$image,$bounds,stemStudioInstrumentRequests($hot));
    instrumentAssert($edited===$old,'Stale or staff-authored decision');
}
foreach ([['worksheetImport'=>false],['sourceCheck'=>[]]] as $change) {
    [$image,$bounds]=instrumentTube(true);
    $edited=$old=array_replace($hot,$change);
    stemStudioReviewInstrument($edited,$image,$bounds,stemStudioInstrumentRequests($hot));
    instrumentAssert($edited===$old,'A local draft without import evidence was revisited');
}
$partial=$hot;
$partial['parts'][0]=['type'=>'essay','prompt'=>'Explain your reasoning.'];
$partial['parts'][1]['number']='1';
instrumentAssert(stemStudioInstrumentRequests($partial)===['thermometer',[1=>'step']],'Written field counted as a measurement');
instrumentProbe($partial,instrumentTube(false),'Mixed written and numeric responses',2);
$partial['parts'][1]['prompt']='What would the reading be if the temperature rose?';
instrumentAssert(!stemStudioInstrumentRequests($partial),'Conditional follow-up targeted as a direct measurement');
$translated=$hot;
$translated['parts'][0]['number']='−2.50';
$translated['parts'][1]['number']='.5';
instrumentProbe($translated,instrumentTube(false),'Equivalent signed value');
$translated['parts'][0]['number']='-2.499';
instrumentProbe($translated,instrumentTube(false),'Nearby but incorrect answer',1);
[$page,$bounds]=instrumentTube(true);
instrumentProbe($wet,[$page,array_replace($bounds,['x'=>-1])],'Out-of-page bounds',1);
instrumentProbe($wet,[$page,array_replace($bounds,['width'=>PHP_INT_MAX])],'Oversized bounds',1);
imagealphablending($page,false);
imagesetpixel($page,$bounds['x']+16,$bounds['y']+61,0x7fffffff);
instrumentProbe($wet,[$page,$bounds],'Uncertain transparency',1);
$unknown=$wet;
$unknown['parts'][0]['number']=['unparsed'];
instrumentProbe($unknown,instrumentTube(true),'Unusable key',1);
echo "Instrument evidence passed $checks checks.\n";
