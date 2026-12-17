<?php
// Offline reader tests. The model is scripted, the renderer is real.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioText($value,$limit,$required=false) {return $value;}
function requireScience(bool $ok,string $what): void {
    if (!$ok) throw new RuntimeException($what);
}
function stemStudioModel($instruction,$content,$task,$schema,$images) {
    global $rows,$reject,$instrumentReview;
    if (isset($instrumentReview)) {
        if ($task==='hint') {
            requireScience($schema['properties']['rows']['items']['properties']['panels']['items']['required']===['last','title','depth'],'measured schema');
            return ['supported'=>true,'rows'=>$rows];
        }
        requireScience($task==='review' && count($images)===6 && !str_contains(json_encode($content),'levelTick'),'blind specialist');
        return ['results'=>[$instrumentReview]];
    }
    if ($task==='hint') return ['supported'=>true,'rows'=>$rows];
    $results=[];
    foreach ($content['exercises'] as $q) {
        $results[]=['index'=>$q['index'],'matches'=>true,'supported'=>true,'clean'=>true,
            'detailsMatch'=>true,'evidence'=>'All panel marks and labels match','sourceDetails'=>'Labels and contact points.',
            'studentDetails'=>'Labels and contact points.','distinctions'=>'preserved','sourceCounts'=>[0,0],
            'studentCounts'=>[0,0],'scaleStatus'=>'measured','sourceReadings'=>[15],'studentReadings'=>[$reject?16:15]];
    }
    return compact('results');
}
StemStudioWorksheetModels::$active=true;
$force=['title'=>'A','left'=>'10 N','right'=>'5 N','up'=>'','down'=>'','lengths'=>[100,50,0,0],'caption'=>''];
$cylinder=['first'=>1,'last'=>50,'minor'=>1,'medium'=>0,'major'=>5,'level'=>15,'title'=>'A'];
foreach ([
    ['Free-body diagrams. Find the net force.'."\n1. Blocks",$force,'forces'],
    ["Graduated cylinders\n mL   mL\nAdd 2 mL of water.",$cylinder,'cylinders']
] as [$text,$panel,$kind]) {
    $rows=[['label'=>1,'prompt'=>'Compare the diagrams.','panels'=>[$panel,array_replace($panel,['title'=>'B'])]]];
    foreach ([false,true] as $reject) {
        $draft=stemStudioTemplatePage($text,__FILE__,1,'example');
        requireScience($reject ? $draft===null : ($draft['questions'][0]['diagram']['source']??'')==='geometry-diagram',$kind);
    }
    requireScience(stemStudioScienceDrawing($kind,array_fill(0,5,$panel))===null,'panel cap');
}
$reject=false;
requireScience(stemStudioTemplatePage("Graduated cylinders\n mL",__FILE__,1,'mismatch')===null,'lost cylinder');
requireScience(stemStudioScienceDrawing('forces',[['left'=>'']+$force])===null,'missing force');
requireScience(stemStudioScienceDrawing('cylinders',[['level'=>55]+$cylinder])===null,'invalid level');
requireScience(stemStudioCircleSpec(['degrees'=>30,'segment'=>'radius','measurement'=>'d = 3 in.'])===null,'segment mismatch');
requireScience(stemStudioCircleSpec(['degrees'=>30,'segment'=>'radius','measurement'=>'r = 3 in.'])!==null,'printed radius');
$grid=['numbered'=>true,'xHalf'=>6,'yHalf'=>6,'allBlankUnitGrids'=>true];
requireScience(stemStudioBlankGridSpec($grid+['numberEvery'=>2])['params']['xnum']==='Every 2nd line','grid labels');
requireScience(stemStudioBlankGridSpec($grid+['numberEvery'=>3])===null,'unsupported stride');
echo "Science layout and editability checks passed\n";

$arrow=['side'=>'left','inward'=>true,'length'=>100,'label'=>'4 N'];
$arrows=[$arrow,array_replace($arrow,['inward'=>false,'length'=>50,'label'=>'2 N'])];
$panel=['arrows'=>$arrows];
$spec=stemStudioScienceDrawing('blocks',[$panel]);
$g=json_decode($spec['params']['diagram'],true);
requireScience($g['segments'][4]['to']==='left0' && $g['segments'][5]['from']==='left1' &&
    $g['nodes']['left0'][1]!==$g['nodes']['left1'][1],'stacked arrow direction');
requireScience(stemStudioScienceDrawing('blocks',[['arrows'=>[...$arrows,$arrow]]])===null,'arrow overflow');
$im=imagecreatetruecolor(600,500);
imagefill($im,0,0,0xffffff);
imagerectangle($im,202,112,250,160,0);
imagerectangle($im,202,212,250,260,0);
$png=tempnam(sys_get_temp_dir(),'blocks');
try {
    imagepng($im,$png);
    $rows=[['label'=>1,'prompt'=>'Find the net force.','panels'=>[$panel]]];
    $text="Net\tForce Worksheet";
    requireScience(stemStudioTemplatePage($text,$png,1,'partial')===null,'missing block');
    $rows[]=['label'=>2]+$rows[0];
    $draft=stemStudioTemplatePage($text,$png,1,'complete');
    requireScience(count($draft['questions']??[])===2,'unreadable numbering');
} finally {unlink($png);}

$im=imagecreatetruecolor(300,330);
imagefill($im,0,0,0xffffff);
imagefilledrectangle($im,91,180,149,279,0x00dddd);
imagerectangle($im,90,50,150,280,0);
for ($i=1;$i<=20;$i++) {
    $len=$i%10===0?28:($i%5===0?19:11);
    imageline($im,150-$len,280-10*$i,150,280-10*$i,0);
}
ob_start();
imagepng($im);
$bytes=ob_get_clean();
$marks=stemStudioCylinderMarks($bytes,1);
requireScience(count($marks)===1 && $marks[0]['levelTick']===10,'colored level');
requireScience(!stemStudioCylinderMarks($bytes,2),'incomplete measurement');
$input=['last'=>100,'depth'=>0.2,'title'=>'A'];
$measured=stemStudioMeasuredCylinder($input,$marks[0]);
requireScience($measured==['first'=>5,'last'=>100,'minor'=>5,'medium'=>25,'major'=>50,'level'=>50,'title'=>'A','depth'=>1],'matching vessel');
foreach (['last'=>0,'depth'=>-1,'title'=>'guess'] as $key=>$bad) {
    requireScience(!stemStudioMeasuredCylinder([$key=>$bad]+$input,$marks[0]),'reject incorrect '.$key);
}
echo "Stacked arrows and measured scale checks passed\n";
$check=['sourceReadings'=>[50],'sourceCounts'=>[0,1,16,2,2,1,3]];
requireScience(stemStudioCylinderReviewMatches($check,$marks,[$measured]),'reader and pixel agreement');
$check['sourceCounts'][2]++;
requireScience(!stemStudioCylinderReviewMatches($check,$marks,[$measured]),'spurious graduation');
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'test','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$reviewsLeft=1;
$rows=[['label'=>1,'prompt'=>'Read the instrument.','panels'=>[$input]]];
$instrumentReview=['index'=>0,'clean'=>true,'matches'=>true,'supported'=>true,'detailsMatch'=>true,
    'evidence'=>'All twenty marks are present.','sourceDetails'=>'Twenty original marks','studentDetails'=>'Twenty rendered marks',
    'distinctions'=>'single','sourceCounts'=>[0,1,16,2,2,1,3],'studentCounts'=>[0,1,16,2,2,1,3],
    'scaleStatus'=>'measured','sourceReadings'=>[50],'studentReadings'=>[50]];
$png=tempnam(sys_get_temp_dir(),'scale');
try {
    file_put_contents($png,$bytes);
    $draft=stemStudioTemplatePage("Graduated cylinders\n mL",$png,1,'test');
    requireScience(count($draft['questions']??[])===1,'measured review rejected');
    $id=$draft['questions'][0]['diagram']['id'];
    $path=dirname(__DIR__).stemStudioFigurePath($id);
    $wrong=$marks;
    $wrong[0]['ticks']++;
    requireScience(!stemStudioRenderedCylinders($path,$wrong),'wrong output count');
    $instrumentReview['supported']=false;
    $question=stemStudioTemplatePage("Graduated cylinders\n mL",$png,1,'test')['questions'][0];
    requireScience(!empty($question['diagram']['source']) && empty($question['sourceCheck']) &&
        !empty($question['sourceWarning']) && empty($question['verified']),'ambiguous original needs review');
    $instrumentReview['matches']=false;
    requireScience(stemStudioTemplatePage("Graduated cylinders\n mL",$png,1,'test')===null,'altered image accepted');
    $instrumentReview['matches']=$instrumentReview['supported']=true;
    $instrumentReview['sourceReadings']=$instrumentReview['studentReadings']=[45];
    requireScience(stemStudioTemplatePage("Graduated cylinders\n mL",$png,1,'test')===null,'pixel conflict accepted');
} finally {unlink($png);}
