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
foreach ([['step'=>3],['divisions'=>0],['divisions'=>2.5],['divisions'=>3],['divisions'=>8],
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

// Synthetic dense graph. Read every gridline away from the data. Check
// native ink for a horizontal segment and for letters beside all four runs.
$dense=[
    'x'=>['label'=>'Elapsed time (s)','min'=>0,'max'=>14,'step'=>1,'divisions'=>5],
    'y'=>['label'=>'Rate (m/s)','min'=>0,'max'=>90,'step'=>10,'divisions'=>5],
    'grid'=>true,'markers'=>false,'points'=>[['x'=>0,'y'=>0],['x'=>3,'y'=>60,'segmentLabel'=>'A'],
        ['x'=>7,'y'=>60,'segmentLabel'=>'B','label'=>'Q','guide'=>'x'],['x'=>10,'y'=>20,'segmentLabel'=>'C'],
        ['x'=>14,'y'=>50,'segmentLabel'=>'D']]
];
$denseSpec=stemStudioInventoryLineGraph($dense);
$g=json_decode($denseSpec['params']['diagram'],true,16,JSON_THROW_ON_ERROR);
graphInventoryCheck(count($g['nodes'])<=200 && !$g['points'] && array_column($g['scales'],'end')===[70,45],
    'Dense grid added markers or lost its subdivisions');
$denseImage=imagecreatefromstring(stemStudioRenderPng($denseSpec));
foreach (['x'=>70,'y'=>45] as $axis=>$steps) {
    for ($n=1;$n<=$steps;$n++) {
        $horizontal=$axis==='y';
        $x=$horizontal?($n<10?835:161):156+728*$n/$steps;
        $y=$horizontal?536-462*$n/$steps:89;
        $red=255;
        $px=(int)round($x*imagesx($denseImage)/960);
        $py=(int)round($y*imagesy($denseImage)/636);
        for ($d=-2;$d<=2;$d++) {
            $red=min($red,(imagecolorat($denseImage,$px+($horizontal?0:$d),$py+($horizontal?$d:0))>>16)&255);
        }
        graphInventoryCheck($red>=160 && $red<=238,"Missing or covered dense grid line $axis$n ($red)");
    }
}
foreach ([[234,382],[416,228],[598,331],[780,356]] as [$x,$y]) {
    graphInventoryCheck(inventoryGraphPixel($denseImage,$x,$y)===0x12569b,'Grid painted over a segment');
}
foreach ([[204,367],[416,194],[625,310],[760,329]] as [$x,$y]) {
    graphInventoryCheck(inventoryGraphInk($denseImage,$x-15,$y-15,30,30)>10,'Missing or displaced segment letter');
}

// A partial interval after the final printed time is still real grid
// space. Test the native renderer, including scale ports and literal labels.
$clock=[
    'x'=>['label'=>'Local time','clockLabels'=>['06:00','06:30','07:00','07:30','08:00','08:30'],'divisions'=>10,'tail'=>5],
    'y'=>['label'=>'Distance from the pier (km)','min'=>0,'max'=>150,'step'=>30,'divisions'=>10],
    'grid'=>true,'markers'=>false,'points'=>[['x'=>'06:00','y'=>0],['x'=>'06:45','y'=>60],
        ['x'=>'07:30','y'=>60],['x'=>'08:30','y'=>105]]
];
$clockSpec=stemStudioInventoryLineGraph($clock);
$clockImage=imagecreatefromstring(stemStudioRenderPng($clockSpec));
$g=json_decode($clockSpec['params']['diagram'],true,16,JSON_THROW_ON_ERROR);
graphInventoryCheck($g['nodes']['x55e']===[884,74] && array_column($g['scales'],'end')===[55,50] &&
    $g['nodes']['p1'][0]===$g['nodes']['x15'][0] && $g['nodes']['p1'][1]===$g['nodes']['y20'][1],
    'Misplaced clock vertex or trailing grid');
foreach ($clock['x']['clockLabels'] as $i=>$time) {
    $x=(int)round(156+728*$i*10/55);
    graphInventoryCheck($g['labels'][$i+2]['text']===$time && inventoryGraphInk($clockImage,$x-39,549,78,32)>30,
        'Missing native time label');
}
graphInventoryCheck(inventoryGraphInk($clockImage,874,549,28,32)===0 &&
    inventoryGraphPixel($clockImage,490,351.2)===0x12569b,'Invented a tail time or lost a plateau');
foreach (range(1,50) as $n) {
    $x=round(873*imagesx($clockImage)/960);
    $y=round((536-462*$n/50)*imagesy($clockImage)/636);
    $red=255;
    for ($d=-2;$d<=2;$d++) $red=min($red,(imagecolorat($clockImage,(int)$x,(int)$y+$d)>>16)&255);
    graphInventoryCheck($red>=160 && $red<=238,'Unreadable clock grid line');
}
$noon=['x'=>['label'=>'Time','clockLabels'=>['9am','10am','11am','12noon','1pm'],'divisions'=>4],
    'points'=>[['x'=>'9:15am','y'=>0],['x'=>'11am','y'=>20],['x'=>'12:00pm','y'=>20],['x'=>'12:45pm','y'=>0]]]+$source;
$noonImage=imagecreatefromstring(stemStudioRenderPng(stemStudioInventoryLineGraph($noon)));
graphInventoryCheck(inventoryGraphInk($noonImage,652,549,100,32)>30 &&
    inventoryGraphPixel($noonImage,702,382)===0x12569b,'Missing noon or incorrect meridian conversion');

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
    $row['settings']=json_encode($dense);
    $edited=stemStudioInventoryQuestion($row,1,'Synthetic graph',$figures);
    graphInventoryCheck(($edited['diagram']['params']??null)===$denseSpec['params'] &&
        $edited['diagram']['originalCrop']===$d['originalCrop'] && !$edited['verified'] &&
        empty($edited['approved']),'Dense graph became uneditable, lost its crop or skipped review');
    $row['settings']=json_encode($clock);
    $edited=stemStudioInventoryQuestion($row,1,'Synthetic graph',$figures);
    graphInventoryCheck(($edited['diagram']['params']??null)===$clockSpec['params'] &&
        $edited['diagram']['originalCrop']===$d['originalCrop'] && !$edited['verified'] &&
        empty($edited['approved']),'Clock redraw lost the crop or skipped review');
    foreach (['','{bad',json_encode(['id'=>'geometry-diagram']+$source),json_encode(['grid'=>null]+$source)] as $settings) {
        $row['settings']=$settings;
        $held=stemStudioInventoryQuestion($row,1,'Synthetic graph',$figures);
        graphInventoryCheck(($held['diagram']??null)===$d['originalCrop'] && !$held['verified'],'Unsupported trace replaced its source');
    }
}
echo "$checks native inventory graph checks passed\n";
