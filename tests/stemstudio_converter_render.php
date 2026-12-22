<?php
// Offline CLI. Mount a disposable assessment/qimages and the verSHion runtime.
// The document converter rasterizes figures at its own scale. An imported
// editable figure must store the standalone render that reopening produces.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/quickassessmentquestions.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';

function convertWithMedia(string $png, array $figure, string $stem='Find the radius and area of the circle.'): array {
    $draft = stemStudioWorkspace(function($workspace) use($png,$figure,$stem) {
        mkdir("$workspace/media");
        file_put_contents("$workspace/media/art.png",$png);
        $question = ['stem'=>$stem,'kind'=>['Short'=>['sample'=>'']],
            'image'=>['file'=>'media/art.png'],'figure'=>$figure];
        return stemStudioConvertTrace($workspace,['pages'=>[['page'=>1,'warnings'=>[],'questions'=>[$question]]]],'Offline test');
    });
    return json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR)['questions'][0];
}

function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "ok · $message\n";
}

$geometry = ['ellipses'=>[['center'=>'O','rx'=>230,'ry'=>230,'width'=>4]],
    'nodes'=>['O'=>[250,250],'t'=>[250,20],'b'=>[250,480]],
    'segments'=>[['from'=>'t','to'=>'b','style'=>'dashed']],
    'labels'=>[['at'=>[330,250],'size'=>40,'text'=>'4.8 in']]];
$spec = ['id'=>'geometry-diagram','params'=>['diagram'=>json_encode($geometry),'width'=>500,'height'=>500,'font'=>'Sans']];
$canonical = stemStudioRenderFigure($spec);
$path = __DIR__.'/..'.stemStudioFigurePath($canonical);

// Stage the converter output at a different scale, as the document engine does.
$image = imagecreatefrompng($path);
$small = imagescale($image,(int)round(imagesx($image)*2/3),(int)round(imagesy($image)*2/3));
imagesavealpha($small,true);
ob_start(); imagepng($small); $scaled = ob_get_clean();
check(hash('sha256',$scaled)!==hash_file('sha256',$path),'staged converter image differs from the standalone render');

$item = convertWithMedia($scaled,$spec);
$diagram = $item['diagram'];
check($diagram['id']===$canonical,'imported figure stores the standalone render');
check($diagram['source']==='geometry-diagram' && $diagram['params']===$spec['params'],'editable settings are kept unchanged');
check(stemStudioRenderFigure(['id'=>$diagram['source'],'params'=>$diagram['params']])===$diagram['id'],'reopening reproduces the approved image');
check(!str_contains($item['sourceWarning']??'','source crop'),'an editable figure carries no crop warning');

// Settings the standalone renderer rejects cannot be reopened, so keep a crop.
$bad = ['id'=>'geometry-diagram','params'=>['width'=>-5]];
$item = convertWithMedia($scaled,$bad);
check(!isset($item['diagram']['source']) && !isset($item['diagram']['params']),'unrenderable settings fall back to a crop');
check(is_file(__DIR__.'/..'.stemStudioFigurePath($item['diagram']['id'])),'the crop image is saved');
check(str_contains($item['sourceWarning']??'','source crop'),'the crop fallback warns the teacher');

// Some archived traces include both disabled coordinate-grid tick switches.
// Compare the renderer's actual PNGs before and after migrating those switches,
// including a blank grid whose empty equation must survive reopening.
$disabled=['x_tick_marks'=>false,'y_tick_marks'=>false];
foreach (['','y = x + 2'] as $equation) {
    $params=['xmin'=>-6,'xmax'=>8,'xstep'=>2,'ymin'=>-3,'ymax'=>5,'ystep'=>1,
        'equations'=>$equation,'points'=>'','show_answers'=>false];
    $grid=['id'=>'coordinate-grid','params'=>$params+$disabled];
    $original=stemStudioWorkspace(function($dir) use($grid) {
        stemStudioEngine($dir,['VERSHION_RENDER_FIG'=>$grid['id'],'VERSHION_FIG_PARAMS'=>json_encode($grid['params']),
            'VERSHION_OUT'=>"$dir/grid.png"],15);
        return file_get_contents("$dir/grid.png");
    });
    $item=convertWithMedia($original,$grid,'Read the coordinate grid.');
    $diagram=$item['diagram'];
    check(($diagram['source']??null)==='coordinate-grid' && $diagram['params']===$params &&
        !str_contains($item['sourceWarning']??'','source crop'),'only the disabled coordinate-grid switches are removed');
    $reopen=['id'=>$diagram['source'],'params'=>$diagram['params']];
    check(stemStudioRenderPng($reopen)===$original && $diagram['id']===stemStudioSaveImage($original),
        'reopening the migrated grid preserves every rendered pixel');
    $reopen['params']['xstep']=1;
    check(stemStudioRenderFigure($reopen)!==$diagram['id'],'the migrated horizontal scale remains editable');
}
$rejected=false;
try { stemStudioRenderPng($grid); } catch (InvalidArgumentException) { $rejected=true; }
check($rejected,'the public drawing editor still rejects unsupported parameters');
foreach ([
    ['x_tick_marks'=>true]+$grid['params'], ['y_tick_marks'=>true]+$grid['params'],
    ['x_tick_marks'=>0]+$grid['params'], ['y_tick_marks'=>'false']+$grid['params'],
    ['unknown_option'=>false]+$grid['params'], ['x_tick_marks'=>false]+$params,
    $disabled, ['xstep'=>0]+$grid['params'],
] as $unsupported) {
    $item=convertWithMedia($original,['id'=>'coordinate-grid','params'=>$unsupported],'Read the grid.');
    check(!isset($item['diagram']['source']) && !isset($item['diagram']['params']) &&
        str_contains($item['sourceWarning']??'','source crop') && $item['diagram']['id']===stemStudioSaveImage($original),
        'unsupported grid settings keep the original image for review');
}
$item=convertWithMedia($scaled,['id'=>'geometry-diagram','params'=>$spec['params']+$disabled]);
check(!isset($item['diagram']['source']) && str_contains($item['sourceWarning']??'','source crop'),
    'the tick-switch migration only applies to coordinate grids');

// An imported response grid and the separate editable reference must both
// survive conversion. Changing the reference must invalidate its signed key.
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('s',32)];
$leaf=['id'=>'leaf-cross-section','params'=>['stomata'=>'Open','show_answers'=>false]];
$leafId=stemStudioRenderFigure($leaf);
$given=file_get_contents(__DIR__.'/..'.stemStudioFigurePath($leafId));
$stem="Use the diagram to complete the table.\nStructure | Function\nStomata | ___\nXylem | ___";
$question=convertWithMedia($given,$leaf,$stem);
$question['tableCells']=['Gas exchange','Water transport'];
$question['referenceKey']=stemStudioTableReference(stemStudioPromptTable($question['prompt']),$question['tableCells']);
stemStudioRecordCheck($question,'blind');
$draft=['questions'=>[$question]];
stemStudioApplyTableKeys($draft);
$reopened=json_decode(json_encode($draft['questions'][0],JSON_THROW_ON_ERROR),true,80,JSON_THROW_ON_ERROR);
check($reopened['type']==='table' && $reopened['diagram']===$question['diagram'] && $reopened['answerVerified'],
    'a converted table retains its separately rendered leaf and checked answer key');
$diagram=$reopened['diagram'];
check(stemStudioRenderFigure(['id'=>$diagram['source'],'params'=>$diagram['params']])===$leafId,
    'reopening the table reproduces the original leaf');
$diagram['params']['stomata']='Closed';
$diagram['id']=stemStudioRenderFigure(['id'=>$diagram['source'],'params'=>$diagram['params']]);
$reopened['diagram']=$diagram;
check($diagram['id']!==$leafId && stemStudioVerification($reopened)===null,
    'closing the stomata changes the image and invalidates the answer check');
echo "all converter render checks passed\n";
