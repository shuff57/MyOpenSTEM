<?php
// CLI companion to stemstudio_image_activity.mjs. The test runner creates
// and removes a private qimages directory outside the application tree.
if (PHP_SAPI!=='cli' || $argc!==2) exit(2);
function imageCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
}
$stage=realpath($argv[1]);
$store=$stage.'/assessment/qimages';
imageCheck($stage && str_starts_with(basename($stage),'studio-image-test-') &&
    realpath($store)===$store && $store!==realpath(__DIR__.'/../assessment/qimages'),'Missing isolated image store');
define('SIM_NAME','figureangle');
require __DIR__.'/sim_engine.php';
require $stage.'/includes/stemstudiotrial.php';
imageCheck((new ReflectionFunction('stemStudioSaveImage'))->getFileName()===$stage.'/includes/stemstudiofigures.php',
    'Image store is outside the test directory');
$input=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
if (isset($input['png'])) {
    $bytes=base64_decode($input['png'],true);
    $id=stemStudioSaveImage($bytes);
    $stored=file_get_contents($store.'/'.$id.'.png');
    imageCheck($id==='studio-'.hash('sha256',$stored) &&
        array_slice(getimagesizefromstring($stored),0,2)===array_slice(getimagesizefromstring($bytes),0,2),
        'Native image storage changed the size or identity');
    echo json_encode(['id'=>$id],JSON_THROW_ON_ERROR);
    exit;
}
$draft=stemStudioNormalizeDraft(['title'=>'Import images','questions'=>[$input['item']]]);
$item=$draft['questions'][0];
imageCheck($item===($input['item']+['answerVerified'=>false,'verified'=>false,'verification'=>'']) &&
    stemStudioNormalizeDraft($draft)===$draft,'Draft normalization changed the imported activity');
imageCheck($item['worksheetImport'] && $item['approved']===false,'Approval carried through import');
try {
    stemStudioCompileQuestion($item,true);
    throw new RuntimeException('Unapproved import compiled');
} catch (InvalidArgumentException $error) {
    imageCheck(str_contains($error->getMessage(),'approve'),'Unexpected approval error');
}
$item['approved']=true;
$draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
imageCheck($draft['questions'][0]===$item,'Reviewed answers changed on save');
$q=stemStudioCompileQuestion($item,true);
$labels=$item['type']==='multipart';
imageCheck(stemStudioCheckScoring($DBH,$item,$q)===($labels?4:1),'Native scoring check failed');
$row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
    'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
    'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
$disp=engineShow($row,7);
$body=engineFiltered($disp);
$script=implode('',engineScripts($disp));
imageCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']),'Unexpected student key or error');
if ($labels) {
    imageCheck(str_contains($body,stemStudioFigurePath($item['diagram']['id'])),'Missing stored student diagram');
    imageCheck(!preg_match('/Filament protein|H2O|blankanswer|blankalt|casesensitive/u',$body.$script),'A private alias leaked');
    if (!isset($item['diagram']['labels']))
        imageCheck(!preg_match('/β-actin|H₂O|Glucose/u',$body.$script),'Typed-only answers leaked');
    preg_match_all('/<button [^>]*class="studio-label"[^>]*>([^<]*)<\/button>/u',$body,$chips);
    $correct=['qn1000'=>'Filament protein','qn1001'=>'H2O','qn1002'=>'Co','qn1003'=>'CO'];
    $wrong=['qn1000'=>'beta-actin','qn1001'=>'Glucose','qn1002'=>'CO','qn1003'=>'Co'];
    $trial=stemStudioTrial($DBH,$item,$wrong,true)['parts'];
    $report=['words'=>array_map('html_entity_decode',$chips[1]),'weights'=>array_column($trial,'points'),
        'full'=>engineScoreAll($row,7,$correct),'swapped'=>engineScoreAll($row,7,$wrong),
        'trial'=>array_column($trial,'credit')];
} else {
    imageCheck($item['type']==='figureangle' && preg_match('/window\.FigureAngle\.start\((\{.*\})\);\}\);$/D',$script,$match),
        'No measurement player');
    $config=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
    $image=$item['targetImage'];
    $expected=['id'=>$config['id'],'qn'=>0,'saved'=>'','angle'=>$item['angle'],
        'image'=>['src'=>stemStudioFigurePath($image['id']),'alt'=>$image['alt']]];
    imageCheck($config===$expected && !preg_match('/"target"|tolerance|figureanglecredit|figureanglekey/',$body.$script),
        'Measurement settings changed or grading information leaked');
    $scores=[];
    for ($value=0;$value<=180;$value++) $scores[]=engineScore($row,7,(string)$value);
    foreach (['','181','67.0','-1'] as $invalid) imageCheck((float)engineScore($row,7,$invalid)===0.0,'Invalid angle scored');
    $trial=[];
    foreach (['67°','61','74'] as $answer) $trial[]=stemStudioTrial($DBH,$item,['qn0'=>$answer],true)['parts'][0]['credit'];
    $report=['image'=>$config['image'],'settings'=>$config['angle'],'scores'=>$scores,'trial'=>$trial];
}
imageCheck(!preg_match('/Caught error|Warning|Notice|Fatal error/',$engineNoise),'Native engine reported a problem');
echo json_encode($report,JSON_THROW_ON_ERROR);
