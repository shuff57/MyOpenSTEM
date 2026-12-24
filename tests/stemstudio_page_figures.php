<?php
// Offline, in-process simulation. Exercise the real inventory, cropper,
// geometry validation and per-index audits. Count expensive operations at
// their boundaries without running a model or saving any student assets.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetinventory.php';
require_once __DIR__.'/../includes/worksheetblanks.php';
require_once __DIR__.'/../includes/stemstudioindependent.php';
require_once __DIR__.'/../includes/stemstudioapproval.php';
require_once __DIR__.'/../includes/stemstudiotemplatepage.php';
require_once __DIR__.'/../includes/stemstudiousage.php';

function figureCheck(bool $pass,string $why): void {
    if (!$pass) throw new RuntimeException($why);
}
function stemStudioSaveImage(string $png): string {
    global $saves;
    ++$saves;
    figureCheck((getimagesizefromstring($png)[2]??null)===IMAGETYPE_PNG,'Expected a real cropped PNG');
    return 'studio-'.hash('sha256',$png);
}
function stemStudioRenderPng(array $spec): string {
    global $renders;
    ++$renders;
    ob_start();
    imagepng(imagecreatetruecolor(630,180)); // Legacy engine returned an error banner.
    return ob_get_clean();
}
function stemStudioRenderFigure(array $spec): string {
    global $renders;
    ++$renders;
    return 'studio-'.hash('sha256',serialize($spec));
}
function stemStudioFigurePath(string $id): string {
    return '/img/studio/spring.png'; // stand-in for drawing the comparison sheet
}
function stemStudioKeyImages(array $questions,array $batch): array {
    return [['type'=>'text','text'=>'Synthetic comparison images']];
}
function stemStudioModel($prompt,$data,$role,$schema,$images): array {
    global $rows,$audits,$traces,$generation,$mode;
    if (isset($data['page'])) return ['results'=>$rows];
    if (isset($data['repairs'])) {
        $generation='B';
        return ['results'=>[$data['repairs'][0]['entry']]];
    }
    if ($role==='hint') {
        figureCheck(!$data && $images['type']==='image','Tracing depends on more than the original crop');
        ++$traces;
        if ($mode==='failure') throw new RuntimeException('Synthetic failure');
        if ($mode==='unsupported') return ['results'=>[]];
        return ['results'=>[['index'=>0,'edges'=>[[50,100,850,400,0,1]],'circles'=>[],'shading'=>[],
            'labels'=>[['at'=>[500,500],'text'=>$generation]]]]];
    }
    $cards=$data['cards']??$data['questions']??$data['exercises'];
    $audits[]=array_column($cards,'index');
    figureCheck(!str_contains(json_encode($data),'PRIVATE'),'Review received an answer');
    if (isset($data['questions'])) figureCheck(count($images)===1+count($cards)*2,'Lost an audit attachment');
    $results=[];
    foreach ($cards as $row) {
        $i=$row['index'];
        $reject=$i===1 && ($mode==='reject' || ($mode==='repair' && $generation==='A'));
        $results[]=['index'=>$i,'matches'=>!$reject,'clean'=>true,'supported'=>true,'credit'=>['total'=>'','parts'=>[]],
            'evidence'=>'Compared all marks for this question.','responseCount'=>1,'detailsMatch'=>true,
            'distinctions'=>'single','sourceCounts'=>[0,0],'studentCounts'=>[0,0],'scaleStatus'=>'none',
            'sourceReadings'=>[],'studentReadings'=>[],'sourceDetails'=>'Source marks','studentDetails'=>'Student marks'];
    }
    return compact('results');
}
function resetFigures(string $scenario='ok',string $letter='A'): void {
    global $audits,$renders,$saves,$traces,$generation,$mode;
    $audits=[];
    $renders=$saves=$traces=0;
    $generation=$letter;
    $mode=$scenario;
}
function visualRow(int $i): array {
    return ['index'=>$i,'kind'=>'grid','label'=>(string)($i+1),'prompt'=>'Identify the marking '.($i+1).'.',
        'directions'=>'','owner'=>0,'settings'=>'','box'=>[0,0,500,1000],'parts'=>[],'credit'=>['total'=>'','parts'=>[]],
        'responses'=>[['kind'=>'written','box'=>[]]]];
}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$image=imagecreatetruecolor(320,160);
imagefilledrectangle($image,160,0,319,159,0xffffff);
$path=tempnam(sys_get_temp_dir(),'page-figures-');
try {
    imagepng($image,$path);
    resetFigures();
    $legacy=new StemStudioPageFigures($image);
    $dense=['kind'=>'line-graph','settings'=>json_encode([
        'x'=>['label'=>'u','min'=>0,'max'=>10,'step'=>1,'divisions'=>5],
        'y'=>['label'=>'v','min'=>0,'max'=>10,'step'=>2],
        'grid'=>true,'markers'=>false,'points'=>[['x'=>0,'y'=>2],['x'=>7,'y'=>8,'segmentLabel'=>'K']]
    ])]+visualRow(0);
    $left=stemStudioInventoryQuestion($dense,1,'Synthetic',$legacy);
    $dense['box']=[500,0,1000,1000];
    $right=stemStudioInventoryQuestion($dense,1,'Synthetic',$legacy);
    figureCheck($renders===1 && $saves===2 && $left['diagram']['id']!==$right['diagram']['id'] &&
        array_keys($left['diagram'])===['id','alt'] && array_keys($right['diagram'])===['id','alt'] &&
        $left['diagram']['alt']==='Worksheet figure · 1' && !$left['verified'] && !$right['verified'],
        'Legacy engine error replaced or mixed up original crops');
    unset($legacy);
    resetFigures();
    $mixed=['kind'=>'schematic','parts'=>['Explain the change.','Read the level.'],
        'owner'=>2,'responses'=>[['kind'=>'written','box'=>[]],['kind'=>'value','box'=>[100,50,250,150]]],
        'cropId'=>'untrusted']+visualRow(0);
    $example=stemStudioInventoryQuestion($mixed,1,'Synthetic',$image);
    figureCheck(isset($example['responseLayout']['cropId']) &&
        $example['diagram']['id']===$example['responseLayout']['cropId'] &&
        $example['diagram']['id']!=='untrusted','Tie printed blanks only to the stored crop');
    figureCheck(stemStudioResponseSpaces($example)===[2=>[100,50,250,150]],'Part-specific blank lost');
    $example['diagram']['id']='different';
    figureCheck(stemStudioResponseSpaces($example)===null,'Reused a position on a different image');
    $mixed['owner']=1;
    $example=stemStudioInventoryQuestion($mixed,1,'Synthetic',$image);
    figureCheck(!isset($example['responseLayout']['cropId']),'Conflicting owner suggested a pin');
    $mixed['owner']=2;
    $mixed['kind']='grid';
    $example=stemStudioInventoryQuestion($mixed,1,'Synthetic',$image);
    $scan=$example['diagram']['originalCrop']??[];
    figureCheck(isset($example['diagram']['source'],$scan['id']) && $scan['id']!==$example['diagram']['id'] &&
        $scan['id']===$example['responseLayout']['cropId'] && $scan['id']!=='untrusted' &&
        !isset(stemStudioFieldRequests($example)[1]['figureBlank']),'Projected a scanned blank onto regenerated artwork');
    $restored=$example;
    $restored['diagram']=$scan;
    figureCheck(stemStudioFieldRequests($restored)[1]['figureBlank']===[200,50,500,150],
        'Restoring the original failed to recover the part-specific position');
    $example['diagram']['originalCrop']['id']='different';
    figureCheck(stemStudioResponseSpaces($example)===null,'A replaced scan retained stale positions');
    $rows=array_map('visualRow',range(0,9));
    resetFigures();
    $baseline=array_map(fn($r)=>stemStudioInventoryQuestion($r,1,'Synthetic',$image),$rows);
    figureCheck([$traces,$renders,$saves]===[10,10,10],'Unshared reference cost');
    resetFigures();
    $draft=stemStudioInventoryPage($path,1,'Synthetic');
    figureCheck([$traces,$renders,$saves,$audits]===[1,1,1,[range(0,9)]],'Repeated inventory work or missing audit');
    foreach ($draft['questions'] as $i=>$q) {
        figureCheck($q['sourceCheck']['pageHash']===hash_file('sha256',$path),'Incorrect source binding');
        unset($q['sourceCheck']);
        figureCheck($q===$baseline[$i],'Wrong drawing, alt text, ownership, response layout or verification');
    }
    echo "10 shared visuals · traces 10 to 1, renders 10 to 1, all 10 owners audited\n";
    resetFigures('ok','C');
    $next=stemStudioInventoryPage($path,1,'Synthetic');
    figureCheck($traces===1 && $renders===1 && $next['questions'][0]['diagram']!==$baseline[0]['diagram'],
        'Repeated import inherited the previous inference');
    resetFigures('repair');
    $fixed=stemStudioInventoryPage($path,1,'Synthetic')['questions'];
    figureCheck($traces===2 && $renders===2 && $audits===[range(0,9),range(0,9)] &&
        $fixed[0]['diagram']['id']!==$fixed[1]['diagram']['id'],'Reused a rejected trace or skipped re-audit');
    resetFigures('unsupported');
    $static=stemStudioInventoryPage($path,1,'Synthetic')['questions'];
    figureCheck([$traces,$renders,$saves]===[1,0,1] && !isset($static[0]['diagram']['source']),
        'Unsupported drawings must remain static');
    resetFigures();
    $structured=stemStudioStructuredPage('Isotopes',$path,1,'Synthetic')['questions'];
    figureCheck(count($structured)===10 && $saves===1 && $audits===[range(0,9)] &&
        array_column($structured,'diagram')===array_column($static,'diagram'),'Repeated structured save or ownership drift');

    // Share the proposal, never the verdict. Preserve the four-candidate cap.
    resetFigures('reject');
    $questions=[];
    foreach (range(0,4) as $i) $questions[]=['type'=>'essay','worksheetImport'=>true,
        'title'=>"Example $i",'prompt'=>"Compare the orbits in case $i.",'referenceKey'=>'PRIVATE',
        'sourceWarning'=>'This image is a source crop. Check for visible answers.','diagram'=>$static[$i]['diagram']];
    $before=$questions;
    $left=stemStudioTaskCrop($image,[0,0,500,1000]);
    stemStudioUpgradeCrops($questions,array_fill(0,5,$left),$path);
    figureCheck([$traces,$renders,$audits]===[1,1,[[0,1,2,3]]] && $questions[1]===$before[1] && $questions[4]===$before[4],
        'An unreviewed or rejected row inherited a sibling verdict');
    foreach ([0,2,3] as $i) figureCheck(isset($questions[$i]['sourceCheck'],$questions[$i]['diagram']['source']) &&
        $questions[$i]['diagram']['originalCrop']===$before[$i]['diagram'] &&
        $questions[$i]['diagram']['alt']===$before[$i]['diagram']['alt'] && $questions[$i]['referenceKey']==='PRIVATE',
        'Lost per-question metadata after redraw');
    echo "Independent repair, unsupported fallback, structured import and per-owner redraw checks passed\n";
} finally {
    unlink($path);
}

resetFigures();
$work=new StemStudioPageFigures($image);
foreach ([[0,0,'500',1000],[0,0,500.0,1000],['x'=>0,0,500,1000],[0,0,500,1001]] as $invalid) {
    figureCheck($work->crop([0,0,500,1000])===$left && $work->crop($invalid)===null,'Malformed box hit cache');
}
$right=$work->crop([500,0,1000,1000]);
figureCheck($right!==$left,'Different rectangles aliased');
$work->schematic($left);
$work->schematic($right);
$work->schematic($left);
figureCheck($traces===2,'Changed pixels reused a trace');
$grid=['xHalf'=>4,'yHalf'=>5,'numbered'=>true];
$ids=[];
foreach ([4,7,4] as $half) {
    $grid['xHalf']=$half;
    $row=['settings'=>json_encode($grid)]+visualRow(0);
    $ids[]=stemStudioInventoryQuestion($row,1,'Synthetic',$work)['diagram']['id'];
}
figureCheck($renders===2 && $ids[0]!==$ids[1] && $ids[0]===$ids[2],'Changed grid parameters ignored');
$sameDrawing=['settings'=>json_encode($grid)]+visualRow(0);
$first=stemStudioInventoryQuestion($sameDrawing,1,'Synthetic',$work)['diagram'];
$second=stemStudioInventoryQuestion(['box'=>[500,0,1000,1000]]+$sameDrawing,1,'Synthetic',$work)['diagram'];
figureCheck($first['id']===$second['id'] && $first['originalCrop']['id']!==$second['originalCrop']['id'] &&
    $renders===2 && $saves===2,'A repeated rendered picture inherited another question’s worksheet image');
$tables=['kind'=>'table','parts'=>["X | Y\n1 | 2\n3 | 4","X | Y\n1 | 2\n3 | 7"],
    'responses'=>array_fill(0,2,['kind'=>'written','box'=>[]])]+visualRow(0);
foreach ([1,2,1] as $owner) {
    $q=stemStudioInventoryQuestion(['owner'=>$owner]+$tables,1,'Synthetic',$work);
    figureCheck($q && $q['responseLayout']['owner']===$owner,'Lost shared table owner');
    $tablesSeen[]=$q['diagram']['id'];
}
figureCheck($renders===4 && $tablesSeen[0]!==$tablesSeen[1] && $tablesSeen[0]===$tablesSeen[2],
    'Different transcriptions of one visual shared a render');
foreach ([1,1.0,'1'] as $typed)
    $work->diagram(['id'=>'synthetic','params'=>['size'=>$typed]],$left,'Same crop');
figureCheck($renders===7,'A changed parameter type could bypass render validation');
$temporary=stemStudioInventoryQuestion(['kind'=>'table','directions'=>'Complete the table.',
    'prompt'=>"Item | Color\nOne | ___\nTwo | ___",'responses'=>[]]+visualRow(0),
    1,'Synthetic',new StemStudioPageFigures($image));
figureCheck($temporary && !isset($temporary['diagram']['originalCrop']) && $saves===2,
    'Saved a redundant scan for a native response table');
resetFigures('failure');
$work=new StemStudioPageFigures($image);
try { $work->schematic($left); throw new LogicException('Expected exception'); }
catch (RuntimeException $e) { figureCheck($e->getMessage()==='Synthetic failure','Unexpected error'); }
$mode='ok';
figureCheck($work->schematic($left)!==null && $traces===2,'Transient failure poisoned the next read');
foreach (range(0,24) as $i) {
    $piece=$work->crop([$i*10,0,500,1000]);
    $work->schematic($piece);
    $work->diagram(null,$piece,"Row $i");
    $work->diagram(['id'=>'synthetic','params'=>['value'=>$i]],$piece,"Render $i");
}
foreach (['crops','traces','assets','renders'] as $field)
    figureCheck(count((new ReflectionProperty($work,$field))->getValue($work))===24,'Unbounded '.$field);
figureCheck([$traces,$saves]===[26,25],'Skipped an uncached result past capacity');
$ref=WeakReference::create($image);
unset($image,$work);
figureCheck(!$ref->get(),'A page outlived its conversion');

// Incompressible pixels force two disjoint requests over the aggregate
// limit, then a single oversize crop. All three requests must still work.
mt_srand(42);
$image=imagecreatetruecolor(1200,1200);
for ($y=0;$y<1200;$y++) for ($x=0;$x<1200;$x++) imagesetpixel($image,$x,$y,mt_rand(0,0xffffff));
$work=new StemStudioPageFigures($image);
foreach ([[0,0,500,1000],[500,0,1000,1000],[0,0,1000,1000]] as $box) {
    $png=$work->crop($box);
    figureCheck(strlen($png)>2*1024*1024 && getimagesizefromstring($png)[1]===1200,'Dropped a large crop');
}
figureCheck(count((new ReflectionProperty($work,'crops'))->getValue($work))===1 &&
    (new ReflectionProperty($work,'bytes'))->getValue($work)<=4*1024*1024,'Unbounded crop memory');
echo "Typed rectangles, pixel identity, changed settings, error recovery, bounds and disposal passed\n";
