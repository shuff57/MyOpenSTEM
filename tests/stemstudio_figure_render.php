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

// A fractional-width SVG can have a partly transparent last column.
$cross = ['id'=>'punnett-square','params'=>['filled'=>false,'geno_ratio_style'=>'Blank line','pheno_ratio_style'=>'None']];
$preview = stemStudioFigurePreview($cross);
if ('studio-'.hash('sha256',base64_decode($preview['png'])) !== stemStudioRenderFigure($cross)) {
    throw new RuntimeException('Preview and saved alpha differ');
}
echo "Preview and Apply use the same PNG encoding\n";

$changed = stemStudioFigurePreview(['id'=>'titration-curve','params'=>['kind'=>'Strong base with a strong acid']]);
if (($changed['labels']->molarity ?? '') !== 'Base molarity (M)') {
    throw new RuntimeException('The preview did not update the control captions');
}
if (stemStudioFigureSettings('dot-plot',['dot_layout'=>true]) !== '{}') {
    throw new RuntimeException('Expected the supported dot-plot layout');
}

// A renderer diagnostic is an editor message, never a student-facing image.
if (!stemStudioFigureReady()) throw new RuntimeException('Expected a matching renderer');
stemStudioRequireFigureContract(['contract'=>stemStudioFigureCatalog()['vershion']['contract']]);
foreach ([[],['contract'=>null],['contract'=>'stale']] as $request) {
    try {
        stemStudioRequireFigureContract($request);
        throw new RuntimeException('Stale public figure request was accepted');
    } catch (InvalidArgumentException $expected) {}
}
$before = glob(__DIR__.'/../assessment/qimages/studio-*.png');
foreach ([
    ['id'=>'molecular-structure','params'=>['source'=>'N','drawing'=>'']],
    ['id'=>'geometry-diagram','params'=>['diagram'=>'{bad json']],
    ['id'=>'coordinate-grid','params'=>['polygons'=>'A: 1,1 5,1']],
    ['id'=>'coordinate-grid','params'=>['xmin'=>12,'xmax'=>9]],
    ['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','ymin'=>5,'ymax'=>3]],
    ['id'=>'scatterplot','params'=>['pts'=>'bad']],
    ['id'=>'scatterplot','params'=>['pts'=>"x,y\n1,2\n4,broken"]],
    ['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','pts'=>"1,2\n20,3"]],
    ['id'=>'residual-plot','params'=>['pts'=>'1,2']],
    ['id'=>'residual-plot','params'=>['pts'=>"1,2\n1,3"]],
    ['id'=>'histogram','params'=>['data'=>'']],
    ['id'=>'bar-chart','params'=>['data'=>"Red, twelve\nBlue, 3"]],
    ['id'=>'dot-plot','params'=>['dot_layout'=>false]],
    ['id'=>'spring','params'=>['unknown_setting'=>12]],
    ['id'=>'spring','params'=>['extension'=>INF]],
    ['id'=>'spring','params'=>['extension'=>'12']],
    ['id'=>'spring','params'=>['extension'=>101]],
    ['id'=>'spring','params'=>['show_extension'=>1]],
    ['id'=>'spring','params'=>['unloaded_length'=>str_repeat('A',501)]],
    ['id'=>'spring','params'=>['masses'=>2.5]],
    ['id'=>'spring','params'=>['orientation'=>'Diagonal']],
    ['id'=>'spring','params'=>['spring_label'=>['a']]],
    ['id'=>'titration-curve','params'=>['curve_color'=>'not a color']],
    ['id'=>'bar-chart','params'=>['data'=>str_repeat('a',24001)]],
    ['id'=>'bar-chart','params'=>['data'=>str_repeat('🌱',20000)]],
    ['id'=>'bar-chart','params'=>['a']],
    ['id'=>'bar-chart','params'=>[],'contract'=>'stale'],
    ['id'=>'no-figure','params'=>[]],
] as $bad) {
    try {
        stemStudioRenderFigure($bad);
    } catch (RuntimeException | InvalidArgumentException $error) {
        continue;
    }
    throw new RuntimeException('Invalid drawing accepted for '.$bad['id']);
}
if ($before !== glob(__DIR__.'/../assessment/qimages/studio-*.png')) {
    throw new RuntimeException('An invalid setting unexpectedly created a saved image');
}
echo "Contextual captions and legacy dot plot passed. Invalid settings and drawings rejected before saving\n";
