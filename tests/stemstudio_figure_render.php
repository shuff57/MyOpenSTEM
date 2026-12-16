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
$total += checkFigureEdits('scatterplot',[
    'axes_mode'=>'Manual','x_from'=>'6','x_to'=>'18','x_count_by'=>'1',
    'y_from'=>'0','y_to'=>'25','y_count_by'=>'1','clock_hours'=>true,
    'pts'=>"6,8\n9,11\n12,17",'fit'=>false,'connect_points'=>true,'show_answers'=>true
],['clock_hours'=>false,'connect_points'=>false,'circle_point'=>2,'y_count_by'=>'0.5']);
echo "$total figure changes and reloads passed\n";
