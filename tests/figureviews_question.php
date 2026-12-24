<?php
// Run the Studio compiler, question interpreter, student renderer and scorer offline.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figureviews');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

function fvassert($ok,$message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function fvquestion($item) {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function fvblocked($item) {
    try { fvquestion($item); } catch (InvalidArgumentException $e) { return true; }
    return false;
}

$checks=0;
// The same hashed image names are used by each browser. Hold the lock
// until the last temporary symlink has been removed, even on an error.
$fixtureLock=fopen(__FILE__,'r');
if (!$fixtureLock || !flock($fixtureLock,LOCK_EX)) throw new RuntimeException('Cannot lock the figure fixture');
$created=[];
register_shutdown_function(function () use (&$created,$fixtureLock) {
    foreach ($created as $path) unlink($path);
    fclose($fixtureLock);
});
$views=[];
$images=[];
foreach (['leaf-cross-section','volume-reading','slope-triangle','coordinate-grid','circle','sphere','cone','cylinder'] as $name) {
    $path=__DIR__.'/../img/studio/'.$name.'.png';
    $id='studio-'.hash_file('sha256',$path);
    $saved=__DIR__.'/../assessment/qimages/'.$id.'.png';
    if (!file_exists($saved)) {
        if (!symlink(realpath($path),$saved)) throw new RuntimeException('Cannot create temporary image');
        $created[]=$saved;
    }
    $images[$id]=$path;
    $views[]=['id'=>$id,'alt'=>'Study the '.$name.' drawing','credit'=>[100,37,100,0,0,0,0,0][count($views)]];
}
fvassert(count($views)===8,'Test images missing');
$views[0]['alt']='Leaf section with A & B, "cuticle", <x> and $answer, not <script>alert(1)</script>.';
$base=['title'=>'Figure quiz','prompt'=>'Which drawing fits the prompt?','points'=>4];
$item=['type'=>'figureviews','views'=>array_slice($views,0,4)]+$base;
$plant=['type'=>'plantcell','targets'=>['chloroplast','nucleus'],'partial'=>true]+$base;
$row=fvquestion($item);
$slider=['slider'=>true]+$item;
$sliderrow=fvquestion($slider);
$many=fvquestion(['views'=>$views]+$item);
$plantrow=fvquestion($plant);
if (in_array('--browser',$argv,true)) {
    $out=['images'=>array_map('realpath',$images)];
    foreach (['fresh'=>[$row,null],'saved'=>[$row,'3'],'many'=>[$many,'8'],
        'slider'=>[$sliderrow,null],'sliderSaved'=>[$sliderrow,'3'],
        'sliderMin'=>[fvquestion(['views'=>array_slice($views,0,2)]+$slider),null],
        'sliderMax'=>[fvquestion(['views'=>$views]+$slider),'8']] as $k=>[$r,$saved]) {
        $disp=engineShow($r,7,$saved);
        $out[$k]=['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}
fvassert(fvquestion(['slider'=>false]+$item)===$row,'Explicitly disabled slider must keep default mode');
foreach ([0,1,'true','false',null,[]] as $bad) {
    fvassert(fvblocked(['slider'=>$bad]+$item),'Non-boolean slider accepted');
}
foreach (engineSeeds(4) as $seed) {
  foreach ([$row,$sliderrow] as $index=>$question) {
    $disp=engineShow($question,$seed);
    $html=engineFiltered($disp);
    $scripts=engineScripts($disp);
    fvassert(empty($disp['errors']),json_encode($disp['errors']??[]));
    fvassert(substr_count($html,'<img ')===4 && str_contains($html,'id="qn0"'),'Figure panel or answer missing: '.$html);
    fvassert(count($scripts)===1 && !preg_match('/[\x24\x60]|\/\//',$scripts[0]),'Script changed in interpreter');
    fvassert(str_contains($scripts[0],'"slider":'.($index?'true':'false')),'Preview mode changed in interpreter');
    fvassert(!isset($disp['jsparams']['ans']) &&
        !preg_match('/<script|figureviewsscore|figureviewspartial|figureviewskey|credits|100,37|37%/i',
            $html.json_encode($disp['jsparams'],JSON_THROW_ON_ERROR)),'Markup or key leak');
    foreach (['1'=>1,'2'=>0.37,'3'=>1,'4'=>0,'0'=>0,'10'=>0,'5'=>0,'1,2'=>0,'01'=>0,'1e0'=>0,'wrong'=>0,
        ' WRONG '=>0,'wrong or wrong'=>0,'incorrect'=>0,' 3 '=>1,''=>0] as $value=>$expected) {
        $got=engineScore($question,$seed,(string)$value);
        fvassert(abs($got-$expected)<1e-9,"Answer [$value] gave $got, expected $expected");
    }
  }
    fvassert(engineScore($plantrow,$seed,'3,2')==1 && engineScore($plantrow,$seed,'2')==0.5 &&
        engineScore($plantrow,$seed,'2,7')==0,'Plant scoring');
}
$plain=engineFiltered(engineShow(fvquestion(['prompt'=>'Use $credits only as text. <em>Literal</em> $answerbox.']+$item),7));
fvassert(substr_count($plain,'id="qn0"')===1 && !str_contains($plain,'<em>Literal') &&
    str_contains(html_entity_decode($plain),'$credits'),'Prompt must not interpolate controls or HTML');
$strict=fvquestion(['partial'=>false]+$plant);
fvassert(engineScore($strict,7,'2')==0 && engineScore($strict,7,'2,3')==1,'Teacher disabled partial credit');
foreach ([['targets'=>[]],['targets'=>['wall','wall']],['targets'=>['x']],['partial'=>'false'],['partial'=>null]] as $bad) {
    fvassert(fvblocked($bad+$plant),'Invalid plant accepted');
}
foreach ([['id'=>'../x'],['id'=>'studio-'.str_repeat('f',64)],['alt'=>' '],['credit'=>100.1],['credit'=>-1],
    ['credit'=>101],['credit'=>'100'],['credit'=>true]] as $bad) {
    fvassert(fvblocked(['views'=>[$views[0],$bad+$views[1]]]+$item),'Invalid view accepted');
}
foreach ([[$views[0]],[$views[0],$views[0]],[$views[1],$views[3]],[$views[0],$views[2]],[...$views,$views[0]]] as $bad) {
    fvassert(fvblocked(['views'=>$bad]+$item),'Invalid collection accepted');
}
foreach ([$item,$slider,$plant] as $question) {
    fvassert(fvblocked(['worksheetImport'=>true]+$question),'Bypassed worksheet review');
    $q=stemStudioCompileQuestion($question,true);
    fvassert(stemStudioCheckScoring($DBH,$question,$q)===1,'Studio score check');
    $preview=stemStudioCheckDraft($DBH,['questions'=>[$question]],true)[0];
    fvassert(($preview['scoredParts']??null)===1,'Preview failed: '.($preview['error']??''));
}
fvassert(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,500));
echo "$checks figure view and Studio activity checks passed\n";
