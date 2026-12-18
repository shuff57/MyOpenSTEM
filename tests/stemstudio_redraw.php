<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
function stemStudioText($value,$limit,$required=false) {return $value;}
function assertRedraw($ok,$message) {if (!$ok) throw new Exception($message);}
function stemStudioModel($instruction,$content,$task,$schema,$images) {
    global $choice,$accept,$checks,$rows;
    assertRedraw(!str_contains(json_encode($content),'PRIVATE'),'Key leaked');
    if ($task==='hint') {
        if (isset($content['exercise'])) return ['unloaded_length'=>'12 cm','loaded_length'=>'15 cm','no_load_label'=>'No load','object_label'=>'3 N'];
        if (isset($content['catalog'])) return ['id'=>$choice];
        if (isset($content['settings'])) return ['params'=>['unloaded_length'=>'12 cm','loaded_length'=>'15 cm']];
        return ['supported'=>true,'rows'=>$rows];
    }
    assertRedraw($task==='draft','Wrong verifier');
    $results=[];
    foreach ($content['exercises'] as $e) {
        $checks++;
        if ($e['hasFigure']) assertRedraw(count($images)>=3,'No render supplied');
        $results[]=['index'=>$e['index'],'clean'=>true,'supported'=>true,'matches'=>$accept,'detailsMatch'=>true,
            'sourceDetails'=>'Original figure and its scale','studentDetails'=>'Corresponding marks on the render',
            'distinctions'=>'single','sourceCounts'=>[0,0],'studentCounts'=>[0,0],
            'scaleStatus'=>'none','sourceReadings'=>[],'studentReadings'=>[],
            'evidence'=>'All labels and visible details checked.'];
    }
    return compact('results');
}
StemStudioWorksheetModels::$active=true;
$checks=0;
$id=stemStudioSaveImage(file_get_contents(__DIR__.'/../img/studio/spring.png'));
$q=['worksheetImport'=>true,'prompt'=>'Compare the springs.','diagram'=>['id'=>$id,'alt'=>'Springs'],'referenceKey'=>'PRIVATE'];
$job=['state'=>'ready','draft'=>['questions'=>[$q]]];
foreach ([[$job,'../../etc/passwd'],[$job,'studio-'.str_repeat('a',64)],[['state'=>'failed']+$job,$id],[['draft'=>[]]+$job,$id]] as [$bad,$key]) {
    try {stemStudioOriginalCrop($bad,$key);throw new Exception('Unexpected access');}
    catch (InvalidArgumentException $e) {}
}
[$item,$path]=stemStudioOriginalCrop($job,$id);
$accept=true;
$choice='invalid';
assertRedraw(stemStudioRedrawCrop($item,$path)===null,'Invalid generator');
$catalog=json_decode(file_get_contents(__DIR__.'/../img/studio/catalog.json'),true)['figures'];
$shelf=array_values(array_filter(array_keys($catalog),fn($id)=>str_starts_with($id,'shelf-')));
foreach ($shelf as $id) assertRedraw(is_file(__DIR__.'/../img/studio/sources/'.$id.'.json') && stemStudioFigurePath($id),'Missing editable illustration');
foreach (['native-wave','native-punnett','native-heating',$shelf[0],'spring'] as $choice) {
    $accept=false;
    assertRedraw(stemStudioRedrawCrop($item,$path)===null && $q===$item,'Unsafe replacement');
    $accept=true;
    $diagram=stemStudioRedrawCrop($item,$path);
    assertRedraw($diagram['source']===$choice && stemStudioFigurePath($diagram['id']),'Missing replacement');
}
$rows=[];
foreach ([['blank',6,[],'Sketch 6x - 5y = -25'],['blank',6,[],'Sketch y = 7x/2 + 5'],
    ['line',5,[0,4,1,1],'Write the equation of the line.'],['line',5,[-1,0,-1,2],'Write the equation of the line.'],
    ['none',0,[],'Through (-1,-1), slope -2.'],['none',0,[],'Through (4,-2), slope -1/2.']] as [$drawing,$width,$intersections,$prompt]) {
    $rows[]=compact('drawing','intersections','prompt')+['numbered'=>$drawing!=='none','label'=>count($rows)+1,'xHalf'=>$width,'yHalf'=>$width];
}
$text="Sketch each graph. Write the equation of each line.\n1) a 2) b 3) c 4) d 5) e 6) f";
if (isset($argv[2])) $text=file_get_contents($argv[2]);
$checks=0;
$mixed=stemStudioTemplatePage($text,$argv[1]??$path,1,'Mixed');
assertRedraw($checks===6 && count($mixed['questions']??[])===6 && count(array_column($mixed['questions'],'diagram'))===4,'Mixed grid extraction');
$accept=false;
assertRedraw(stemStudioTemplatePage($text,$path,1,'Mixed')===null,'Failed comparison must fall back');
echo "Crop ownership, redraw and mixed graph routes passed\n";

$CFG['GEN']['stem_worksheet_cheaper_key_file']='offline';
$axes=['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','x_from'=>'0','x_to'=>'16','x_count_by'=>'2','y_from'=>'0','y_to'=>'4','y_count_by'=>'0.5']];
$spring=['id'=>'spring','params'=>['picture'=>'Before and after']];
foreach ([$axes,$spring] as $spec) {
    $run=['question_index'=>0,'spec'=>$spec,'error'=>'Check the original spring measurements and labels.'];
    $source=['image'=>['file'=>'media/original.png']];
    if ($spec===$axes) $source['repairSpec']=$axes;
    $trace=['pages'=>[['page'=>1,'questions'=>[$source],'figure_runs'=>[$run]]]];
    $original=['questions'=>[$q+['type'=>'essay','title'=>'Page 1 · 1','sourcePage'=>1,'answerSeal'=>'old',
        'sourceWarning'=>'This image is a source crop. Check for visible answers.']]];
    $draft=$original;
    $accept=false;
    stemStudioRepairFigure($draft,$trace,[1=>$path]);
    assertRedraw($draft===$original,'Changed a rejected figure');
    $accept=true;
    stemStudioRepairFigure($draft,$trace,[1=>$path]);
    $item=$draft['questions'][0];
    assertRedraw(($item['diagram']['source']??null)===$spec['id'] && !isset($item['answerSeal']),'Failed repair or stale answer seal');
    assertRedraw($spec===$axes ? $item['diagram']['params']['ystep']===0.5 : $item['diagram']['params']['object_label']==='3 N','Bad repair');
}
echo "Original retention, independent repair and seal invalidation passed\n";
