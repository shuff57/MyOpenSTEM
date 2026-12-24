<?php
// Offline, disposable installation only. The test writes to assessment/qimages.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

function checkFigureEdits(string $id, array $params, array $edits): int {
    $spec = compact('id','params');
    $base = stemStudioRenderFigure($spec);
    foreach ($edits as $key=>$value) {
        $modified = $spec;
        $modified['params'][$key] = $value;
        $rendered = stemStudioRenderFigure($modified);
        $saved = json_decode(json_encode($modified,JSON_THROW_ON_ERROR),true);
        if ($base===$rendered || $rendered!==stemStudioRenderFigure($saved)) {
            throw new RuntimeException("Figure edit did not persist for $id.$key");
        }
    }
    return count($edits);
}

$total = checkFigureEdits('spring',[
    'orientation'=>'Hanging','picture'=>'Before and after','extension'=>25,
    'unloaded_length'=>'12 cm','loaded_length'=>'15 cm','no_load_label'=>'no load',
    'object_label'=>'3 N','spring_label'=>'none','show_extension'=>false
],['unloaded_length'=>'11 cm','loaded_length'=>'15.5 cm','no_load_label'=>'Unloaded',
    'object_label'=>'4 N','extension'=>50]);
$total += checkFigureEdits('coordinate-grid',[
    'xmin'=>-5,'xmax'=>5,'ymin'=>-5,'ymax'=>5,'equations'=>'x = 0',
    'points'=>"0,-2\n0,-4",'pt_label'=>'None','show_answers'=>true
],['points'=>"0,-1\n0,-3"]);
$total += checkFigureEdits('coordinate-grid',[
    'xmin'=>-5,'xmax'=>5,'ymin'=>-5,'ymax'=>5,'equations'=>'',
    'polygons'=>"A: -4,1 -2,1 -4,4\nB: 1,-2 3,-2 3,-4 1,-4",'shape_fill'=>true,'show_answers'=>false
],['polygons'=>'C: -4,1 -2,1 -4,3','shape_fill'=>false,'shape_shade'=>true]);
$total += checkFigureEdits('scatterplot',[
    'axes_mode'=>'Manual','x_from'=>'6','x_to'=>'18','x_count_by'=>'1',
    'y_from'=>'0','y_to'=>'25','y_count_by'=>'1','clock_hours'=>true,
    'pts'=>"6,8\n9,11\n12,17",'fit'=>false,'connect_points'=>true,'show_answers'=>true
],['clock_hours'=>false,'connect_points'=>false,'circle_point'=>2,'y_count_by'=>'0.5']);
$total += checkFigureEdits('scatterplot',[
    'axes_mode'=>'Manual','x_from'=>'100','x_to'=>'200','x_count_by'=>'10',
    'y_from'=>'90','y_to'=>'190','y_count_by'=>'10','grid_directions'=>'Both',
    'minor_gridlines'=>'5 per block','pts'=>"120,122\n130,128",'fit'=>false
],['break_x'=>true,'break_y'=>true,'minor_gridlines'=>'4 per block']);
echo "$total figure changes and reloads passed\n";

$science=0;
$science+=checkFigureEdits('lab-apparatus',['instrument'=>'Cylinder','volume'=>22.4,'show_answers'=>false],
    ['volume'=>19.8,'instrument'=>'Burette','show_answers'=>true]);
$science+=checkFigureEdits('lewis-vsepr',['molecule'=>'H2O','show_answers'=>false],
    ['molecule'=>'NH3','show_answers'=>true]);
$science+=checkFigureEdits('science-comparison',['model'=>'Liquid level','initial'=>12,'final'=>23],
    ['initial'=>7,'final'=>28]);
$science+=checkFigureEdits('science-callouts',['dimension'=>'12 mm'],['dimension'=>'2 cm']);
$science+=checkFigureEdits('dna-feature-map',['features'=>'50,240,+,Region A'],['features'=>'70,200,-,Region B']);
$science+=checkFigureEdits('pathway-process',['entities'=>"A\nB"],['entities'=>"Input\nOutput"]);
$science+=checkFigureEdits('feynman-diagram',['labels'=>true],['labels'=>false]);
$science+=checkFigureEdits('molecular-structure',['source'=>'CC(C)O','theme'=>'Light'],['theme'=>'Dark']);
echo "$science science figure changes and reloads passed\n";

// A preview should render the same pixels as Apply without writing an image.
$trial = ['id'=>'cell-diagram','params'=>['cell'=>'Plant cell','show_answers'=>false]];
$before = glob(__DIR__.'/../assessment/qimages/studio-*.png');
$preview = stemStudioRenderPng($trial);
if ($before !== glob(__DIR__.'/../assessment/qimages/studio-*.png')) {
    throw new RuntimeException('A preview unexpectedly saved a question image');
}
$saved = stemStudioRenderFigure($trial);
$path = __DIR__.'/../assessment/qimages/'.$saved.'.png';
if (imagecomparepixels($preview, file_get_contents($path)) === false) {
    throw new RuntimeException('Student copy differs from the image the teacher previewed');
}
function imagecomparepixels($left, $right) {
    $a = imagecreatefromstring($left);
    $b = imagecreatefromstring($right);
    if (imagesx($a)!==imagesx($b) || imagesy($a)!==imagesy($b)) return false;
    for ($y=0; $y<imagesy($a); $y++) {
        for ($x=0; $x<imagesx($a); $x++) {
            if (imagecolorat($a,$x,$y)!==imagecolorat($b,$x,$y)) return false;
        }
    }
    return true;
}
echo "Transient preview and applied student image match\n";

// A graded reference uses actual saved pixels. Claiming hidden answers
// cannot turn the named master or a re-upload of it into a student copy.
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$imasroot='';
function checkHiddenDrawing(array $drawing, bool $allow): void {
    $target=['type'=>'figuretarget','points'=>1,'title'=>'Locate the tissue','prompt'=>'Choose a tissue.',
        'targetImage'=>$drawing,'zones'=>[['x'=>30,'y'=>50,'rx'=>6,'ry'=>7,'credit'=>100]]];
    $question=['type'=>'string','points'=>1,'title'=>'Read the figure','prompt'=>'Name a tissue. ___',
        'blankanswer'=>'Epidermis','diagram'=>$drawing];
    foreach ([$target,$question] as $item) {
        try {
            $result=stemStudioCompileQuestion(json_decode(json_encode($item),true),true);
            if (!$allow) throw new RuntimeException('Accepted a conflicting image for '.$item['type']);
            $path=stemStudioFigurePath($drawing['id']);
            if ($item['type']==='figuretarget') {
                if (!str_contains($result['control'],strtr(base64_encode($path),'+/','-_')))
                    throw new RuntimeException('The target image changed');
            } elseif (!str_contains($result['text'],$path)) throw new RuntimeException('The diagram changed');
        } catch (InvalidArgumentException $error) {
            if ($allow || !str_contains($error->getMessage(),'student copy')) throw $error;
        }
    }
}
$leaf='leaf-cross-section';
$base=['alt'=>'Leaf section','source'=>$leaf,'params'=>['show_answers'=>false]];
$hidden=stemStudioRenderFigure(['id'=>$leaf,'params'=>$base['params']]);
$key=stemStudioRenderFigure(['id'=>$leaf,'params'=>['show_answers'=>true]]);
$raw=file_get_contents(__DIR__.'/../img/studio/'.$leaf.'.png');
$copy=stemStudioSaveImage($raw);
// The catalog and the current runtime may have different fonts. Both
// labelled copies must be rejected, even when their pixels differ.
if ($key===$hidden || $copy===$hidden) throw new RuntimeException('Check the labelled reference fixture');
checkHiddenDrawing(['id'=>$leaf]+$base,false);
checkHiddenDrawing(['id'=>$copy]+$base,false);
checkHiddenDrawing(['id'=>$key]+$base,false);
checkHiddenDrawing(['id'=>$key,'alt'=>'Labelled leaf for a different task'],true);
checkHiddenDrawing(['id'=>'cell-diagram']+$base,false);
checkHiddenDrawing(['id'=>$hidden,'params'=>['show_answers'=>'false']]+$base,false);
checkHiddenDrawing(['id'=>$hidden,'source'=>'missing-figure']+$base,false);
checkHiddenDrawing(['id'=>$hidden]+$base,true);
checkHiddenDrawing(['id'=>$saved,'source'=>'cell-diagram','alt'=>'Cell section','params'=>$trial['params']],true);
checkHiddenDrawing(['id'=>$saved]+$base,false);
checkHiddenDrawing(['id'=>$hidden,'params'=>['show_answers'=>false,'stomata'=>'Closed']]+$base,false);
unset($_SESSION['stem_student_renders']);
$before=glob(__DIR__.'/../assessment/qimages/studio-*.png');
checkHiddenDrawing(['id'=>$hidden]+$base,true);
checkHiddenDrawing(['id'=>$saved,'source'=>'cell-diagram','alt'=>'Cell section','params'=>array_reverse($trial['params'],true)],true);
if (count($_SESSION['stem_student_renders']??[])!==2 || $before!==glob(__DIR__.'/../assessment/qimages/studio-*.png')) {
    throw new RuntimeException('Reopening must validate two student copies without publishing another image.');
}
checkHiddenDrawing(['id'=>$key]+$base,false);
checkHiddenDrawing(['id'=>stemStudioSaveImage(file_get_contents(__DIR__.'/../img/studio/rectangle.png'))]+$base,false);
checkHiddenDrawing(['id'=>$leaf,'params'=>['show_answers'=>true]]+$base,true);
checkHiddenDrawing(['id'=>$leaf,'alt'=>'Reviewed leaf reference'],true);
checkHiddenDrawing(['id'=>'lab-apparatus','source'=>'lab-apparatus','alt'=>'Apparatus','params'=>['show_answers'=>false]],true);
checkHiddenDrawing(['id'=>'lab-apparatus','source'=>'lab-apparatus','alt'=>'Apparatus','params'=>['show_answers'=>false,'volume'=>7]],false);
checkHiddenDrawing(['id'=>$copy,'alt'=>'Reviewed reference'],true);
// The pre-rendered starter has its own verified student pixels. An arbitrary
// drawing with a starter prefix, stale parameters or a different source does not.
$starters=json_decode(file_get_contents(__DIR__.'/../img/studio/hidden-starters.json'),true,16,JSON_THROW_ON_ERROR);
if (count($starters)<3) throw new RuntimeException('Missing hidden classroom images');
foreach ($starters as $name=>$proof) {
    $starter=['id'=>$name,'source'=>substr($name,8),'alt'=>'Student picture',
        'params'=>array_reverse($proof['params'],true)];
    checkHiddenDrawing($starter,true);
    checkHiddenDrawing(['source'=>'leaf-cross-section']+$starter,false);
    checkHiddenDrawing(['params'=>['show_answers'=>false,'extra'=>true]]+$starter,false);
    checkHiddenDrawing(['id'=>$starter['source']]+$starter,false);
}
checkHiddenDrawing(['id'=>'starter-map-scale','source'=>'map-scale','params'=>['show_answers'=>false],
    'alt'=>'Worked example'],false);
foreach ([hash('sha256',$raw),bin2hex(random_bytes(32))] as $digest) {
    $id='studio-'.$digest;
    $path=__DIR__.'/../assessment/qimages/'.$id.'.png';
    $handle=fopen($path,'xb');
    if (!$handle) throw new RuntimeException('Use a clean disposable image directory');
    try {
        fwrite($handle,$raw);
        fclose($handle);
        checkHiddenDrawing(['id'=>$id]+$base,false);
    } finally { unlink($path); }
}
echo "Hidden drawing settings, native render identities and deliberate references passed\n";


// A renderer diagnostic is an editor message, never a student-facing image.
foreach ([
    ['id'=>'molecular-structure','params'=>['source'=>'N','drawing'=>'']],
    ['id'=>'geometry-diagram','params'=>['diagram'=>'{bad json']],
] as $bad) {
    try {
        stemStudioRenderFigure($bad);
    } catch (RuntimeException | InvalidArgumentException $error) {
        continue;
    }
    throw new RuntimeException('Invalid drawing accepted for '.$bad['id']);
}
echo "Invalid molecules and geometry rejected before saving\n";
