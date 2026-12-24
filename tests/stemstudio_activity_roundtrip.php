<?php
// Run from stemstudio_activities.mjs against an isolated checkout with a writable qimages directory.
if (PHP_SAPI !== 'cli') exit(2);
$data = json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
$item = $data['item'];
define('SIM_NAME',match ($item['type']) {
    'plantcell','flower3d','figureviews','figuregrid','figurepoints','figuretriangle','figureangle'=>$item['type'],
    default=>throw new Exception('Unknown activity')
});
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$files = [];
register_shutdown_function(function() use (&$files) {
    foreach ($files as $file) unlink($file);
});
foreach ($data['uploads'] as $i => $png) {
    $bytes = base64_decode($png,true);
    $im = imagecreatefromstring($bytes);
    imagesavealpha($im,true);
    ob_start();
    imagepng($im);
    $path = __DIR__.'/../assessment/qimages/studio-'.hash('sha256',ob_get_clean()).'.png';
    $exists = file_exists($path);
    $id = stemStudioSaveImage($bytes);
    if (!is_file($path) || basename($path) !== "$id.png") throw new Exception('Saved figure mismatch');
    if (!$exists) $files[] = $path;
    if (SIM_NAME==='figureangle') {
        if ($i!==0 || $item['angle']['mode']!=='measure') throw new Exception('Unexpected measurement image');
        $item['targetImage']['id']=$id;
    } else $item['views'][$i]['id'] = $id;
}
$draft=stemStudioNormalizeDraft(['title'=>'Imported figure','questions'=>[$item]]);
if ($draft['questions'][0]!==$item) throw new Exception('Draft changed imported activity');
$q=stemStudioCompileQuestion($draft['questions'][0],true);
if (stemStudioCheckScoring($DBH,$item,$q)!==1) throw new Exception('Activity score check failed');
$row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
    'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
    'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
if (SIM_NAME==='figureangle') {
    $cases=[''=>0,'-1'=>0,'181'=>0,$item['target'].'°'=>1,$item['target'].'.0'=>0];
    for ($i=0;$i<=180;$i++) {
        $gap=abs($item['target']-$i);
        $cases[$i]=$i%$item['angle']['step'] ? 0 : ($gap<=$item['tolerance'] ? 1 :
            (isset($item['near']) && $gap<=$item['near']['tolerance'] ? $item['near']['percent']/100 : 0));
    }
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) ||
        !preg_match('/window\.FigureAngle\.start\((\{.*\})\);\}\);$/D',implode('',engineScripts($disp)),$m))
        throw new Exception('Unexpected solution or missing protractor');
    $config=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
    $expected=['id'=>$config['id'],'qn'=>0,'saved'=>'','angle'=>$item['angle']];
    if (isset($item['targetImage'])) {
        $image=$item['targetImage'];
        $expected['image']=['src'=>stemStudioFigurePath($image['id']),'alt'=>trim($image['alt'])];
    }
    if ($config!==$expected) throw new Exception('Protractor settings changed or grading data leaked');
} elseif (SIM_NAME==='figurepoints') {
    $cases=['1,3;2,5;4,4'=>1,'1,3;2,2;-'=>.5,'-;2,5;4,4'=>.75,'2,5;1,3;4,4'=>.25,
        '1,3;2,5;4,7'=>0,'1,3;2,5'=>0,''=>0];
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) || preg_match('/"targets"|"scoring"|figurepointscredit|figurepointskey/',
        engineFiltered($disp).implode('',engineScripts($disp)))) throw new Exception('Plot key leaked');
} elseif (SIM_NAME==='figuregrid') {
    $cases=['3,8,8,13,13,3'=>1,'3, 8, 8, 13, 13, 3'=>1,'3,7,8,13,13,3'=>.25,
        '4,8,8,13,13,3'=>0,'3,8,8,13,13,3,2'=>0,''=>0];
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) || preg_match('/"solution"|"criteria"|figuregridcredit|figuregridkey/',
        engineFiltered($disp).implode('',engineScripts($disp)))) throw new Exception('Grid key leaked');
} elseif (SIM_NAME==='figuretriangle') {
    $cases=['3,4'=>1,'(3, 4.01)'=>1,'4,4.01'=>.75,'3,4.02'=>.25,'5,7'=>0,''=>0];
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) || preg_match('/"solution"|"criteria"|figuretrianglecredit|figuretrianglekey/',
        engineFiltered($disp).implode('',engineScripts($disp)))) throw new Exception('Construction key leaked');
} elseif (SIM_NAME==='flower3d') {
    $wanted=stemStudioPlantTargets($item);
    $full=implode(',',$wanted);
    $cases=[''=>0,$full=>1,implode(',',array_reverse($wanted))=>1,$full.','.$wanted[0]=>0];
    if (count($wanted)>1) {
        $shares=$item['partWeights']??array_fill_keys($item['targets'],1);
        $cases[$wanted[0]]=empty($item['partial'])?0:$shares[$item['targets'][0]]/array_sum($shares);
    }
    $outside=array_diff(range(1,10),$wanted);
    if ($outside) $cases[$full.','.reset($outside)]=0;
    $disp=engineShow($row,7);
    $content=engineFiltered($disp).implode('',engineScripts($disp));
    if (isset($disp['jsparams']['ans']) || !str_contains($content,'"flower":true') ||
        preg_match('/partWeights|flower3d(?:weighted|partial|key|score)|"targets"|"description":/',$content))
        throw new Exception('Flower wiring missing or private grading leaked');
} elseif (SIM_NAME==='plantcell') {
    $shares=$item['partWeights']??['chloroplast'=>1,'nucleus'=>1];
    // Keep the assigned fraction until the course applies its point value.
    $cases=['2,3'=>1,'3,2'=>1,'2'=>$shares['chloroplast']/array_sum($shares),
        '3'=>$shares['nucleus']/array_sum($shares),'2,7'=>0];
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) || preg_match('/partWeights|plantcellweighted|plantcellpartial/',
        engineFiltered($disp).implode('',engineScripts($disp)))) throw new Exception('Grading details leaked');
} elseif (!empty($item['slider']) && count($item['views'])===3) {
    // Winter morning. Only the second reading shows a six-degree rise.
    $cases=['1'=>0,'2'=>1,'3'=>0,'4'=>0,''=>0];
} else {
    $cases=!empty($item['slider']) ? ['1'=>0,'2'=>0.25,'3'=>1,'4'=>0.25,'5'=>0] : ['1'=>1,'2'=>0,'3'=>0.3];
}
foreach ($cases as $answer=>$expected) {
    $score = engineScore($row,7,(string)$answer);
    if (abs($score-$expected)>1e-8) throw new Exception("Unexpected score $score for $answer");
}
echo SIM_NAME." exported activity scored correctly\n";
