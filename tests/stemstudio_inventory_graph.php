<?php
// The JS test pipes synthetic editor fixtures through --parity. The ordinary
// standalone run also checks the actual offline verSHion renderer.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetlinegraph.php';
if (($argv[1]??'')==='--parity') {
    $cases=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    echo json_encode(array_map('stemStudioInventoryLineGraph',$cases),JSON_THROW_ON_ERROR);
    exit;
}
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function graphInventoryCheck(bool $result,string $message): void {
    global $checks;
    if (!$result) throw new LogicException($message);
    ++$checks;
}
$source=[
    'x'=>['label'=>'Time (min)','min'=>0,'max'=>10,'step'=>1,'divisions'=>2],
    'y'=>['label'=>'Distance (km)','min'=>0,'max'=>60,'step'=>10,'divisions'=>5],
    'title'=>'Distance from home','grid'=>true,'markers'=>true,
    'points'=>[['x'=>0,'y'=>0,'label'=>'A'],['x'=>2,'y'=>20,'label'=>'B','guide'=>'both'],
        ['x'=>6,'y'=>20,'label'=>'C','guide'=>'x'],['x'=>8,'y'=>60,'label'=>'D','guide'=>'y'],
        ['x'=>10,'y'=>0,'label'=>'E']]
];
$spec=stemStudioInventoryLineGraph($source);

graphInventoryCheck($spec && array_keys($spec)===['id','params','alt'] && $spec['id']==='geometry-diagram' &&
    $spec['alt']==='Line graph of Distance (km) against Time (min).','Use only the native line graph contract');
$g=json_decode($spec['params']['diagram'],true,16,JSON_THROW_ON_ERROR);
graphInventoryCheck($g['nodes']['p0']===[156,536] && $g['nodes']['p2']===[592.8,382] &&
    $g['nodes']['p3']===[738.4,74] && $g['nodes']['p4']===[884,536],'Plot scale or vertex ordering changed');
graphInventoryCheck($g['nodes']['gx1']===[301.6,536] && $g['nodes']['gy1']===[156,382] &&
    $g['nodes']['gx2']===[592.8,536] && $g['nodes']['gy3']===[156,74],'Printed dashed projections');
graphInventoryCheck(count($g['points'])===5 && count(array_column($g['segments'],'style'))===4 &&
    count(array_column($g['labels'],'halo'))===5 && $g['labels'][1]['rotate']===-90,'Labels and guides');
graphInventoryCheck(stemStudioInventoryLineGraph(json_decode(json_encode($source),true))===$spec,'Settings round trip');

// Reject application fields, unknown nested settings, malformed text, and
// input the renderer would have to guess or silently round.
foreach (['id','source','params','alt','approved','referenceKey','answer','originalCrop','points2'] as $field) {
    foreach ([[$field],['x',$field],['points',1,$field]] as $path) {
        $bad=$source;
        $v=&$bad;
        foreach ($path as $key) $v=&$v[$key];
        $v='not a graph property';
        unset($v);
        graphInventoryCheck(stemStudioInventoryLineGraph($bad)===null,'Ignored an extra setting');
    }
}
foreach (['grid','markers','x','y','points'] as $key) {
    $bad=$source;
    unset($bad[$key]);
    graphInventoryCheck(stemStudioInventoryLineGraph($bad)===null,'Missing a required setting');
}
foreach ([null,'',true,false,[],new stdClass(),NAN,INF,-INF,100000,-100000,2.0001,
    '2.0001','٢','2e0','0x2','+ 2',"2\n","2\0",' 2/1 ',str_repeat('0',500)] as $v) {
    $bad=$source;
    $bad['points'][1]['x']=$v;
    graphInventoryCheck(stemStudioInventoryLineGraph($bad)===null,'Unsafe point coordinate');
}
foreach (["\xff",'0<1',"\u{200b}",'???','[blank]',"t\nt","\u{202d}",str_repeat('A',27),str_repeat('🐾',14)] as $v) {
    $bad=$source;
    $bad['x']['label']=$v;
    graphInventoryCheck(stemStudioInventoryLineGraph($bad)===null,'Unsafe caption');
}
foreach ([['step'=>3],['divisions'=>0],['divisions'=>2.5],['divisions'=>3],['divisions'=>5],
    ['step'=>.2],['step'=>-1],['min'=>10],['min'=>100],['label'=>'   ']] as $axis) {
    $bad=$source;
    $bad['x']=$axis+$source['x'];
    graphInventoryCheck(stemStudioInventoryLineGraph($bad)===null,'Unreadable scale');
}
foreach ([[],array_reverse($source['points']),[1=>$source['points'][0],2=>$source['points'][1]],
    [['x'=>0,'y'=>0],['x'=>.001,'y'=>0]],[['x'=>0,'y'=>0,'guide'=>'both'],['x'=>10,'y'=>40]],
    [['x'=>0,'y'=>0],['x'=>10,'y'=>40,'guide'=>'no']],array_fill(0,21,['x'=>1,'y'=>2])] as $points) {
    graphInventoryCheck(stemStudioInventoryLineGraph(['points'=>$points]+$source)===null,'Unsupported series');
}

// Check scaled native pixels independently of geometry node order. The
// checks exercise rendered line direction, a dashed guide, title, axes and
// handedness. They are not a comparison to an uploaded worksheet.
function inventoryGraphPixel(GdImage $im,float $x,float $y): int {
    return imagecolorat($im,(int)round($x*imagesx($im)/960),(int)round($y*imagesy($im)/636))&0xffffff;
}
function inventoryGraphInk(GdImage $im,int $x,int $y,int $w,int $h): int {
    $ink=0;
    for ($i=$x;$i<$x+$w;$i++) for ($j=$y;$j<$y+$h;$j++)
        if (inventoryGraphPixel($im,$i,$j)===0x20364b) $ink++;
    return $ink;
}
$im=imagecreatefromstring(stemStudioRenderPng($spec));
graphInventoryCheck(imagesx($im)*636===imagesy($im)*960,'Changed renderer aspect ratio');
foreach ([[228.8,459],[447.2,382],[665.6,228],[811.2,305]] as [$px,$py]) {
    graphInventoryCheck(inventoryGraphPixel($im,$px,$py)===0x12569b,'Missing rising, horizontal or falling segment');
}
graphInventoryCheck(inventoryGraphPixel($im,156,350)===0x20364b &&
    inventoryGraphPixel($im,447,240)===0xa6bacb,'Missing axis or grid');
$dark=0;
for ($yp=420;$yp<520;$yp++) if (inventoryGraphPixel($im,301.6,$yp)===0x486079) $dark++;
graphInventoryCheck($dark>20 && $dark<85,'Missing or solid guide');
foreach ([[300,5,360,40],[265,330,65,36],[0,180,54,250],[350,583,260,50]] as $rect)
    graphInventoryCheck(inventoryGraphInk($im,...$rect)>10,'Missing title, point caption or axis label');
$initial=$spec;

$signed=['x'=>['label'=>'Elapsed time (s)','min'=>'−1.2','max'=>2.4,'step'=>0.6,'divisions'=>3],
    'y'=>['label'=>'Velocity (m/s)','min'=>-30,'max'=>30,'step'=>10,'divisions'=>5],
    'title'=>'','grid'=>false,'markers'=>false,
    'points'=>[['x'=>-1.2,'y'=>4.375],['x'=>'−.124','y'=>23.1,'label'=>'F','guide'=>'both'],
        ['x'=>1.231,'y'=>-12.25,'label'=>'G','guide'=>'y'],['x'=>2.4,'y'=>-29.999]]];
$spec=stemStudioInventoryLineGraph($signed);
graphInventoryCheck($spec && $spec['alt']==='Line graph of Velocity (m/s) against Elapsed time (s).','Signed graph with units');
$drawing=json_decode($spec['params']['diagram'],true,16,JSON_THROW_ON_ERROR);
graphInventoryCheck(!$drawing['points'] && in_array('−1.2',array_column($drawing['labels'],'text'),true) &&
    abs($drawing['nodes']['p1'][0]-(156+728*(1.2-0.124)/3.6))<1e-7,'Sign, unmarked line or off-grid coordinate');
$plain=imagecreatefromstring(stemStudioRenderPng($spec));
graphInventoryCheck(inventoryGraphPixel($plain,447,240)===0xffffff &&
    inventoryGraphInk($plain,300,5,360,40)===0,'Added invisible grid or invented title');

$largest=$source;
$largest['x']['divisions']=4;
$largest['y']['max']=80;
$largest['points']=array_map(static fn($i)=>['x'=>$i/2,'y'=>$i%2?50:20,'label'=>(string)($i+1),
    'guide'=>$i>0 && $i<=7?'both':''],range(0,19));
$spec=stemStudioInventoryLineGraph($largest);
graphInventoryCheck($spec && count(json_decode($spec['params']['diagram'],true)['nodes'])===200 &&
    getimagesizefromstring(stemStudioRenderPng($spec))[2]===IMAGETYPE_PNG,'Largest supported graph cannot render');
$largest['points'][8]['guide']='x';
graphInventoryCheck(stemStudioInventoryLineGraph($largest)===null,'An extra guide exceeded the geometry node limit');

// Run this additional path only in a disposable assessment image directory.
if (($argv[1]??'')==='--integration') {
    $figures=new StemStudioPageFigures(imagescale($im,720,477));
    $row=['label'=>'1','directions'=>'','prompt'=>'Read the distance at two minutes.',
        'parts'=>[],'kind'=>'line-graph','owner'=>0,'box'=>[0,0,1000,1000],'settings'=>json_encode($source),
        'responses'=>[['kind'=>'value','box'=>[]]]];
    $question=stemStudioInventoryQuestion($row,1,'Synthetic graph',$figures);
    $d=$question['diagram']??[];
    graphInventoryCheck(($d['source']??'')===$initial['id'] && $d['params']===$initial['params'] &&
        $d['alt']===$initial['alt'] && $d['id']!==$d['originalCrop']['id'] && !$question['verified'] &&
        empty($question['approved']) && !isset($question['referenceKey']),'Imported graph, crop or review state');
    foreach (['','{bad',json_encode(['id'=>'geometry-diagram']+$source),json_encode(['grid'=>null]+$source)] as $settings) {
        $row['settings']=$settings;
        $held=stemStudioInventoryQuestion($row,1,'Synthetic graph',$figures);
        graphInventoryCheck(($held['diagram']??null)===$d['originalCrop'] && !$held['verified'],'Unsupported trace replaced its source');
    }
}
echo "$checks native inventory graph checks passed\n";
