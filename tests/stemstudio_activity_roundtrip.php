<?php
// Run from stemstudio_activities.mjs against an isolated checkout with a writable qimages directory.
if (PHP_SAPI !== 'cli') exit(2);
$data = json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
$item = $data['item'];
define('SIM_NAME',$item['type'] === 'plantcell' ? 'plantcell' : 'figureviews');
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
    $item['views'][$i]['id'] = $id;
}
$draft=stemStudioNormalizeDraft(['title'=>'Imported figure','questions'=>[$item]]);
if ($draft['questions'][0]!==$item) throw new Exception('Draft changed imported activity');
$q=stemStudioCompileQuestion($draft['questions'][0],true);
if (stemStudioCheckScoring($DBH,$item,$q)!==1) throw new Exception('Activity score check failed');
$row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
    'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
    'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
if (SIM_NAME==='plantcell') {
    $shares=$item['partWeights']??['chloroplast'=>1,'nucleus'=>1];
    // The assessment engine rounds fractional credit to the nearest thousandth.
    $cases=['2,3'=>1,'3,2'=>1,'2'=>round($shares['chloroplast']/array_sum($shares),3),
        '3'=>round($shares['nucleus']/array_sum($shares),3),'2,7'=>0];
    $disp=engineShow($row,7);
    if (isset($disp['jsparams']['ans']) || preg_match('/partWeights|plantcellweighted|plantcellpartial/',
        engineFiltered($disp).implode('',engineScripts($disp)))) throw new Exception('Grading details leaked');
} else {
    $cases=!empty($item['slider']) ? ['1'=>0,'2'=>0.25,'3'=>1,'4'=>0.25,'5'=>0] : ['1'=>1,'2'=>0,'3'=>0.3];
}
foreach ($cases as $answer=>$expected) {
    $score = engineScore($row,7,(string)$answer);
    if (abs($score-$expected)>1e-8) throw new Exception("Unexpected score $score for $answer");
}
echo SIM_NAME." exported activity scored correctly\n";
