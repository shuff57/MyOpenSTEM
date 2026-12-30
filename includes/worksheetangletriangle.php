<?php
require_once __DIR__.'/worksheetanglecontext.php';
require_once __DIR__.'/worksheetdecimal.php';

// An independent result can veto a contradictory written answer. Read
// only a complete scalar claim, never a number from a worked explanation.
function stemStudioTriangleReferenceConflict(array $q): bool {
    if (empty($q['worksheetImport']) || !in_array($q['type']??null,['number','essay'],true) ||
        !is_string($q['prompt']??null)) return false;
    $angle=($q['sourceCheck']['angleBasis']??null)==='triangle' ? stemStudioPdfAngleTriangle($q) :
        (empty($q['diagram'])?stemStudioTextTriangleAngle($q['prompt']):null);
    if ($angle===null) return false;
    $expected=stemStudioExactDecimal((string)$angle);
    if ($q['type']==='number') {
        $number=$q['number']??null;
        if (!is_numeric($number) || !is_finite((float)$number) ||
            stemStudioExactDecimal(is_float($number)?json_encode($number):(string)$number)!==$expected) return true;
    }
    if (!is_string($q['referenceKey']??null) || !empty($q['variants'])) return false;

    $key=stemStudioReportedField(preg_replace('/\.$/D','',trim($q['referenceKey'])));
    $key=strtr($key,['^{\circ}'=>'°','^\circ'=>'°','\angle'=>'∠','\measuredangle'=>'∠']);
    if (preg_match('/^(?:(?:the\h+)?(?:measure\h+of\h+)?(?:missing\h+)?angle\h*|m?\h*∠\h*)?'.
        '([a-z])?\h*(?:=|:|\bis\b)\h*(.+)$/iuD',$key,$named)) $key=stemStudioReportedField($named[2]);
    if (!preg_match('/^([+−-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?)\h*(?:°|deg(?:rees?)?)?\.?$/iuD',
        $key,$claim)) return false;
    if (!empty($named[1])) {
        stemStudioAngleTail($q['prompt'],$target);
        if ($target!==null && $named[1]!==$target) return true;
    }
    return stemStudioExactDecimal($claim[1])!==$expected;
}

// Read one printed right-triangle exercise from an untouched PDF proposal.
// The caller checks the source audit separately. Neither a proposed solution
// nor the apparent size of an acute angle supplies a missing measurement.
function stemStudioPdfAngleTriangle(array $q): ?float {
    if (($q['worksheetImport']??null)!==true || !in_array($q['type']??null,['number','essay'],true) ||
        !empty($q['sourceDetached']) || !empty($q['variants']) || !is_string($q['prompt']??null) ||
        !preg_match('/^Find angle ([A-Z])(?: in degrees)?[.?:]?(?:\s+_{3,})?$/D',$q['prompt'],$target)) return null;
    $diagram=$q['diagram']??null;
    if (!is_array($diagram) || array_diff(array_keys($diagram),['kind','id','alt','pdfObjects']) ||
        (array_key_exists('kind',$diagram) && $diagram['kind']!=='static-image') ||
        !is_string($diagram['id']??null) || !preg_match('/^studio-[a-f0-9]{64}$/D',$diagram['id'])) return null;
    $pdf=$diagram['pdfObjects']??null;
    if (!is_array($pdf) || array_diff(array_keys($pdf),['version','width','height','paths','labels','cropCheck']) ||
        ($pdf['version']??null)!==1 || !is_string($pdf['cropCheck']??null)) return null;
    foreach (['width','height'] as $dim) {
        if (!is_int($pdf[$dim]??null) || $pdf[$dim]<8 || $pdf[$dim]>2000) return null;
    }
    foreach (['paths'=>2,'labels'=>4] as $field=>$count) {
        if (!is_array($pdf[$field]??null) || !array_is_list($pdf[$field]) || count($pdf[$field])!==$count) return null;
    }

    // Restrict automatic reading to simple dark, opaque strokes and text.
    // The allowlists also exclude offsets, clipping, dashes and hidden ink.
    $ink=static fn($color)=>is_string($color) && preg_match('/^#(?:[0-7][a-f0-9]){3}$/iD',$color);
    $finite=static fn($v)=>is_int($v) || (is_float($v) && is_finite($v));
    $triangle=$mark=null;
    $weight=0;
    foreach ($pdf['paths'] as $path) {
        if (!is_array($path) || array_diff(array_keys($path),['d','fill','stroke','lineWidth','cap','join','rule']) ||
            !array_key_exists('fill',$path) || $path['fill']!==null || !$ink($path['stroke']??null) ||
            !$finite($path['lineWidth']??null) || $path['lineWidth']<1 ||
            !in_array($path['cap']??null,['butt','round','square'],true) ||
            !in_array($path['join']??null,['miter','round','bevel'],true) ||
            !in_array($path['rule']??null,['nonzero','evenodd'],true)) return null;
        $weight=max($weight,$path['lineWidth']);
        $d=$path['d']??null;
        if (!is_array($d) || !array_is_list($d) || count($d)<3 || count($d)>5) return null;
        $points=[];
        foreach (['M','L','L'] as $i=>$op) {
            $c=$d[$i];
            if (!is_array($c) || !array_is_list($c) || count($c)!==3 || $c[0]!==$op ||
                !$finite($c[1]) || !$finite($c[2]) ||
                min($c[1],$c[2],$pdf['width']-$c[1],$pdf['height']-$c[2])<$path['lineWidth']) return null;
            $points[]=[$c[1],$c[2]];
        }
        if (count($d)===3) $mark=$points;
        // Poppler may emit a trailing move back to the closed path's start.
        elseif ($d[3]===['Z'] && (count($d)===4 || $d[4]===$d[0])) $triangle=$points;
        else return null;
    }
    if (!$triangle || !$mark || ($right=stemStudioPdfTriangleSquare($triangle,$mark,$weight))===null) return null;

    $names=$records=[];
    $degrees=$given=null;
    foreach ($pdf['labels'] as $label) {
        if (!is_array($label) || array_diff(array_keys($label),['text','x','y','width','height','color','rotation']) ||
            !is_string($label['text']??null) || !$ink($label['color']??null) ||
            (array_key_exists('rotation',$label) && !in_array($label['rotation'],[-90,90],true))) return null;
        foreach (['x'=>'width','y'=>'height'] as $axis=>$dim) {
            if (!$finite($label[$axis]??null) || !$finite($label[$dim]??null) || $label[$dim]<4 ||
                $label[$axis]<$label[$dim]/2 || $label[$axis]+$label[$dim]/2>$pdf[$dim]) return null;
        }
        $text=$label['text'];
        $letter=preg_match('/^[A-Z]$/D',$text);
        if (!$letter && !preg_match('/^((?:0|[1-9]\d?)(?:\.\d{1,3})?)°$/uD',$text,$number)) return null;
        $vertex=stemStudioPdfTriangleVertex($triangle,$label,(bool)$letter,$weight);
        if ($vertex===null) return null;
        if ($letter) {
            if (isset($names[$text]) || in_array($vertex,$names,true)) return null;
            $names[$text]=$vertex;
        } else {
            if ($given!==null || $vertex===$right) return null;
            $given=$vertex;
            $degrees=(float)$number[1];
            if ($degrees<=0 || $degrees>=90) return null;
        }
        $records[]=[$text,(int)round(100*$label['x']),(int)round(100*$label['y'])];
    }
    // Use the same ordered crop/label pairing as stemStudioPreparePdfDrawings.
    $pair=hash('crc32b',json_encode([$diagram['id'],2,$records],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    $missing=$names[$target[1]]??null;
    if ($pair!==$pdf['cropCheck'] || count($names)!==3 || $missing===null ||
        $missing===$given || $missing===$right || $degrees===null) return null;
    return round(90-$degrees,3);
}

// The two ends of the open corner must land on different incident sides
// at the same distance from the right vertex. Its bend closes that square.
function stemStudioPdfTriangleSquare(array $triangle,array $mark,float $weight): ?int {
    [[$x1,$y1],[$x2,$y2],[$x3,$y3]]=$mark;
    foreach ($triangle as $i=>[$x,$y]) {
        // PDF coordinates are rounded to hundredths of a pixel.
        if (hypot($x1+$x3-$x2-$x,$y1+$y3-$y2-$y)>.1) continue;
        [$a,$b]=$triangle[($i+1)%3];
        [$c,$d]=$triangle[($i+2)%3];
        $u=hypot($a-$x,$b-$y);
        $v=hypot($c-$x,$d-$y);
        $side=hypot($x1-$x,$y1-$y);
        if ($side<4*$weight || $side>min($u,$v)/4 ||
            abs(($a-$x)*($c-$x)+($b-$y)*($d-$y))>.001*$u*$v) return null;
        $first=[$x+$side*($a-$x)/$u,$y+$side*($b-$y)/$u];
        $second=[$x+$side*($c-$x)/$v,$y+$side*($d-$y)/$v];
        foreach ([[$first,$second],[$second,$first]] as [$p,$q]) {
            if (hypot($p[0]-$x1,$p[1]-$y1)<=.1 && hypot($q[0]-$x3,$q[1]-$y3)<=.1) return $i;
        }
    }
    return null;
}

// Require the whole label near just one vertex. The degree mark must lie
// inside all three edges, and a vertex name entirely outside the triangle.
function stemStudioPdfTriangleVertex(array $triangle,array $label,bool $letter,float $weight): ?int {
    $x=$label['x'];
    $y=$label['y'];
    $radius=hypot($label['width'],$label['height'])/2+$weight/2;
    $owner=null;
    $clearance=INF;
    foreach ($triangle as $i=>[$a,$b]) {
        [$c,$d]=$triangle[($i+1)%3];
        [$e,$f]=$triangle[($i+2)%3];
        $length=hypot($c-$a,$d-$b);
        $winding=(($c-$a)*($f-$b)-($d-$b)*($e-$a))<=>0;
        $distance=$winding*(($c-$a)*($y-$b)-($d-$b)*($x-$a))/$length;
        $clearance=min($clearance,$distance);
        $near=($letter?.25:.4)*min($length,hypot($e-$a,$f-$b));
        if (hypot($x-$a,$y-$b)+$radius<=$near) {
            if ($owner!==null) return null;
            $owner=$i;
        }
    }
    if ($letter ? $clearance>=-$radius : $clearance<=$radius) return null;
    return $owner;
}
