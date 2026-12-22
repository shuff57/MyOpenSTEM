<?php
// Grade with the native scorer. The local image fixture stands in for the rendered PNG.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$count=0;
function cylinderAssert(bool $ok,string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException($label);
    ++$count;
}
function cylinderFixture(array $drawing): array {
    return ['type'=>'number','title'=>'Smallest interval','worksheetImport'=>true,'approved'=>true,
        'prompt'=>"A graduated cylinder can have numerous scales.\n\nDetermine the value for the minor grids on the cylinder.\n\nb)",
        'number'=>(string)$drawing['scales'][0]['minor'],'points'=>2,
        'diagram'=>['id'=>'block-diagram','alt'=>'Cylinder with labelled graduations','source'=>'geometry-diagram',
            'params'=>['diagram'=>json_encode($drawing)]]];
}
foreach ([[10,5,1,23],[1,1,.2,2.8],[1,0,.25,2.8],[5,0,.5,10]] as [$major,$medium,$minor,$end]) {
    $scale=['from'=>'zero','to'=>'top','labels'=>'none','start'=>0,'end'=>$end,'major'=>$major,'minor'=>$minor,'medium'=>$medium];
    $drawing=['nodes'=>['zero'=>[12,300],'top'=>[12,300-100*$end/$major]],'scales'=>[$scale],
        'labels'=>array_map(fn($i)=>['text'=>(string)($major*$i),'at'=>[140,306-100*$i]],[0,1,2])];
    $q=cylinderFixture($drawing);
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    cylinderAssert(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        !str_contains($render['html'],'"scales"'),'Unexpected metadata in student view');
    foreach ([$minor,2*$minor,-$minor] as $value) {
        $_POST=['qn0'=>(string)$value];
        $scored=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        cylinderAssert(empty($scored['errors']) && (float)$scored['raw'][0]===($value===$minor?1.0:0.0),'Wrong score');
    }
    $_POST=[];
    $bad=[['number'=>'7']+$q,['variants'=>'1,2']+$q,cylinderFixture(['scales'=>[$scale,$scale]]+$drawing),
        cylinderFixture(['labels'=>array_reverse($drawing['labels'])]+$drawing)];
    foreach ([['minor'=>0],['minor'=>-1],['minor'=>$major],['minor'=>0.00001],['start'=>1],
        ['end'=>1],['fill'=>'blue'],['level'=>0],['medium'=>.17],['label_every'=>.13],
        ['major'=>'1'],['labels'=>'auto']] as $change)
        $bad[]=cylinderFixture(['scales'=>[$change+$scale]]+$drawing);
    foreach ([[20,20],[12,350],[12,160],[12,'20'],null] as $top)
        $bad[]=cylinderFixture(['nodes'=>['top'=>$top]+$drawing['nodes']]+$drawing);
    $offset=$drawing;
    $offset['labels'][0]=['node'=>'zero','text'=>'0','offset'=>[128,6]];
    $offset['labels'][1]['offset']=[0,1.2];
    stemStudioCheckCylinderInterval(cylinderFixture($offset));
    $offset['labels'][1]['offset']=[0,3];
    $bad[]=cylinderFixture($offset);
    foreach ($bad as $stale) {
        try { stemStudioCheckCylinderInterval($stale); throw new RuntimeException('Mismatch was approved'); }
        catch (InvalidArgumentException $e) { cylinderAssert(str_contains($e->getMessage(),'cylinder'),$e->getMessage()); }
        try { stemStudioCompileQuestion($stale,true); throw new RuntimeException('Compiled stale answer'); }
        catch (InvalidArgumentException $e) { ++$count; }
    }
    foreach ([['prompt'=>'What is the volume of water?'],['worksheetImport'=>false],
        ['diagram'=>['id'=>'block-diagram','alt'=>'Photo']]] as $variation) {
        stemStudioCheckCylinderInterval($variation+['number'=>'7']+$q);
        ++$count;
    }
}
// A private, redacted replay may supply additional scale examples.
if (isset($argv[1])) {
    $questions=json_decode(file_get_contents($argv[1]),true,64,JSON_THROW_ON_ERROR)['2729'];
    $seen=0;
    foreach ($questions as $q) {
        if (($q['diagram']['source']??null)!=='geometry-diagram') continue;
        $q['approved']=true;
        stemStudioCompileQuestion($q,true);
        $drawing=json_decode($q['diagram']['params']['diagram'],true);
        $scale=$drawing['scales'][0];
        $q['number']=(string)($drawing['scales'][0]['minor']=$scale['minor']/2);
        $q['diagram']['params']['diagram']=json_encode($drawing);
        stemStudioCompileQuestion($q,true);
        $drawing['nodes'][$scale['to']][1]=($drawing['nodes'][$scale['from']][1]+$drawing['nodes'][$scale['to']][1])/2;
        $q['diagram']['params']['diagram']=json_encode($drawing);
        try { stemStudioCompileQuestion($q,true); throw new RuntimeException('Moved scale passed'); }
        catch (InvalidArgumentException $e) { cylinderAssert(str_contains($e->getMessage(),'cylinder'),$e->getMessage()); }
        ++$seen;
    }
    cylinderAssert($seen===2,'Expected two cylinder examples');
}
echo "$count cylinder interval checks passed\n";
