<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
const STEM_STUDIO_IMPORT_EXPIRY=2690;
function pipelineCheck($ok,$msg) { if (!$ok) throw new Exception($msg); }
function stemStudioText($value,$limit,$required=false) {return $value;}
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused'];
StemStudioWorksheetModels::$active=true;
$job=['state'=>'running','started'=>time(),'fingerprint'=>'test'];
$q=['type'=>'essay','verified'=>true,'answerSeal'=>'seal','approved'=>true,'referenceKey'=>'ok','sourceCheck'=>['version'=>1]];
$draft=['questions'=>[$q,['type'=>'essay']]];
$partial=stemStudioCheckpoint($job,'answers',$draft);
pipelineCheck(stemStudioImportProgress($partial)['keys']===1 && $draft['questions'][0]===$q,'Key count or draft mutation');
pipelineCheck(!$partial['draft']['questions'][0]['verified'] && !isset($partial['draft']['questions'][0]['answerSeal']),'Unsafe checkpoint');
pipelineCheck(stemStudioImportRetryPlan($partial,'test')===null && stemStudioImportProgress(['started'=>1]+$job)===null,'Cache or expiration');
$range=['first'=>5,'last'=>7,'through'=>6];
$prefix=['questions'=>[['sourcePage'=>5]+$q,['sourcePage'=>6]+$q]];
$pages=stemStudioPageCheckpoint($job,$range+['extra'=>'private'],$prefix);
pipelineCheck(str_contains($pages['draft']['reviewNotes'],'5–6') && str_contains($pages['draft']['reviewNotes'],'5–7'),
    'The saved draft did not identify which pages it covered');
pipelineCheck(stemStudioImportProgress($pages)['partialPages']===$range &&
    !isset(stemStudioLatestImport($pages,null)['conversion']['draft']),'Recovery metadata');
$fallback=stemStudioPageCheckpoint($pages,null,[]);
pipelineCheck($fallback['stage']==='conversion' && $fallback['draft']===$pages['draft'] &&
    $fallback['partialPages']===$range && !isset(stemStudioCheckpoint($fallback,'answers',$draft)['partialPages']),
    'Full conversion displaced or inherited the recovery range');
foreach ([['first'=>0],['through'=>7],['last'=>25],['through'=>'6'],['through'=>5],['first'=>4]] as $invalid) {
    try {
        stemStudioPageCheckpoint($job,$invalid+$range,$prefix);
        throw new Exception('Invalid page progress accepted');
    } catch (InvalidArgumentException $expected) {}
}
foreach ([[6,5],[5,7],[4,5],[5,6,5]] as $wrong) {
    try {
        stemStudioPageCheckpoint($job,$range,['questions'=>array_map(fn($n)=>['sourcePage'=>$n]+$q,$wrong)]);
        throw new Exception('Wrong page accepted');
    } catch (InvalidArgumentException $expected) {}
}
$events=[];
$work=function ($n) use (&$events) {
    $events[]=$n;
    $file=$n===1 ? __FILE__ : __DIR__.'/stemstudio_cost.php';
    $curl=curl_init('file://'.$file);
    curl_setopt($curl,CURLOPT_RETURNTRANSFER,true);
    for ($k=0;$k<2;$k++) pipelineCheck(StemStudioParallel::send($curl)===file_get_contents($file),'Response crossed');
    $events[]=-$n;
    return $n;
};
pipelineCheck(iterator_to_array(StemStudioParallel::groups([1,2,3],$work))===[1,2,3],'Ordered checks');
pipelineCheck($events===[1,2,-1,-2,3,-3],'Concurrency bound');
$mixed=iterator_to_array(StemStudioParallel::groups([0,1,2],static function ($n) {
    if ($n===0) return 'local';
    $curl=curl_init('file://'.__FILE__);
    curl_setopt($curl,CURLOPT_RETURNTRANSFER,true);
    return StemStudioParallel::send($curl);
}));
pipelineCheck($mixed===['local',file_get_contents(__FILE__),file_get_contents(__FILE__)],'Mixed synchronous and curl responses');
$CFG['GEN']['stem_worksheet_parallel']=false;
$events=[];
iterator_to_array(StemStudioParallel::groups([1,2],$work));
pipelineCheck($events===[1,-1,2,-2],'Sequential switch');
$spec=['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','x_from'=>'0','x_to'=>'16','x_count_by'=>'2','y_from'=>'0','y_to'=>'4','y_count_by'=>'0.5']];
$fixed=stemStudioRepairAxes($spec);
pipelineCheck($fixed['params']['ystep']===0.5 && !stemStudioInactiveAxes($fixed) && stemStudioRenderFigure($fixed),'Axes repair');
foreach (['0','?',-1,'1e309'] as $bad) {
    $spec['params']['x_count_by']=$bad;
    pipelineCheck(stemStudioRepairAxes($spec)===null,'Unsafe axes accepted');
}
$base=['drawing'=>'line','xHalf'=>5,'yHalf'=>5,'prompt'=>'Write the equation.'];
foreach ([[0,4,1,1],[-1,1,-1,3],[1,1,3,2]] as $points) {
    $result=stemStudioMixedGrid($base+['intersections'=>$points]);
    $id=stemStudioRenderFigure($result);
    echo $id.' '.$result['params']['equations']."\n";
    if (isset($argv[1])) copy(dirname(__DIR__).stemStudioFigurePath($id),$argv[1].'/graph'.$points[0].'.png');
}
foreach ([[1,2,1,2],[6,2,3,4],['0',4,1,1],[],[1,2,3]] as $bad)
    pipelineCheck(stemStudioMixedGrid($base+['intersections'=>$bad])===null,'Unsafe line');
echo "Checkpoint, concurrency and rendering passed\n";
