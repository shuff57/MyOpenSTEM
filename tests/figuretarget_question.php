<?php
// Exercise the compiled Studio target through the real offline learner engine.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuretarget');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$checks=0;
function ftassert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function ftquestion(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}

function ftblocked(array $overrides): void {
    global $item;
    try { ftquestion($overrides+$item); }
    catch (InvalidArgumentException $e) { ftassert(true,''); return; }
    throw new RuntimeException('Accepted malformed question '.json_encode($overrides));
}

$full=['x'=>50,'y'=>20,'rx'=>8,'ry'=>10,'credit'=>100];
$partial=['x'=>58,'y'=>20,'rx'=>8,'ry'=>10,'credit'=>37];
$other=['x'=>87,'y'=>79,'rx'=>2,'ry'=>3,'credit'=>100];
$corner=['x'=>0,'y'=>0,'rx'=>1,'ry'=>1,'credit'=>12];
$item=['type'=>'figuretarget','points'=>4,'prompt'=>'Mark the requested structure.',
    'targetImage'=>['id'=>'cell-diagram','alt'=>'Cell A & B, "membrane" <x> $answer <script>alert(1)</script>'],
    'zones'=>[$full,$partial,$other,$corner]];
$row=ftquestion($item);
$alternate=ftquestion(['zones'=>[['x'=>6,'y'=>83]+$full]]+$item);
if (in_array('--browser',$argv,true)) {
    $out=['image'=>realpath(__DIR__.'/../img/studio/cell-diagram.png')];
    foreach (['fresh'=>null,'saved'=>'23.1,47.8','zero'=>'0,0','invalid'=>'120,40'] as $key=>$saved) {
        $disp=engineShow($row,7,$saved);
        $out[$key]=['html'=>engineFiltered($disp),'js'=>engineScripts($disp)];
    }
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

// Only the unique widget ID may change when the teacher changes the rubric.
function ftpublic(array $disp): string {
    ftassert(empty($disp['errors']),json_encode($disp['errors']??[]));
    $html=engineFiltered($disp);
    ftassert(substr_count($html,'<img ')===1 && substr_count($html,'id="qn0"')===1 &&
        str_contains($html,'/img/studio/cell-diagram.png') && !str_contains($html,'<script'),$html);
    ftassert(!isset($disp['jsparams']['ans']) && count(engineScripts($disp))===1,'Unexpected learner key or scripts');
    $public=$html.json_encode($disp['jsparams'],JSON_THROW_ON_ERROR);
    ftassert(!preg_match('/figuretarget(?:key|partial|score)|regions|87,79|37%/i',$public),'Private region in learner view');
    return preg_replace('/figuretarget_[a-f0-9]+/','figuretarget_ID',$public);
}
$band=[[50,35,50,3,100,1],[50,35,50,6,50,1]];
ftassert(figuretargetkey($band)==='35% down, any horizontal position','Full-width band answer');
ftassert(figuretargetkey([[50,35,50,3,100]])==='50% across, 35% down','An oval still depends on both axes');
foreach (['0,32'=>100,'100,38'=>100,'55,39'=>50,'50,43'=>0] as $answer=>$score)
    ftassert(figuretargetpoints($answer,$band)===$score,'Height must determine the score');
$reversed=ftquestion(['zones'=>array_reverse($item['zones'])]+$item);
$weighted=ftquestion(['zones'=>[$full,['credit'=>1]+$partial,['credit'=>99]+$other]]+$item);
$box=['shape'=>'rectangle']+$full;
$boxItem=['zones'=>[$box,$partial,$other,$corner]]+$item;
$boxed=ftquestion($boxItem);
$mixed=ftquestion(['zones'=>[['shape'=>'rectangle']+$partial,$full]]+$item);
ftassert(str_contains($row['control'],'array(50,20,8,10,100)') &&
    str_contains($boxed['control'],'array(50,20,8,10,100,1)'),'Preserve five-field ellipses and flag only rectangles');
ftassert(stemStudioNormalizeDraft(['questions'=>[$boxItem]])['questions'][0]['zones']===$boxItem['zones'],
    'Draft normalization changed the region shape');
foreach (engineSeeds(3) as $seed) {
    foreach ([null,'23.1,47.8'] as $saved) {
        ftassert(ftpublic(engineShow($row,$seed,$saved))===ftpublic(engineShow($alternate,$seed,$saved)),
            'Changing only hidden regions changed the learner payload');
        ftassert(ftpublic(engineShow($row,$seed,$saved))===ftpublic(engineShow($boxed,$seed,$saved)),
            'Region shape changed the learner payload');
    }
    $cases=['50,20'=>1,'50.0,20.0'=>1,' 50 , 20 '=>1,'42,20'=>1,'41.9,20'=>0,'58,20'=>1,
        '58.1,20'=>.37,'54.8,28'=>1,'50,30'=>1,'50,30.1'=>0,'66,20'=>.37,'66.1,20'=>0,
        '58,30'=>.37,'58,31'=>0,'87,79'=>1,'0,0'=>.12,'1,0'=>.12,'1,1'=>0,'100,100'=>0];
    foreach (['','0','0,','0,0,0',',0','-0,0','-1,0','100.1,20','50,101','5e1,20','50.00,20',
        '50,20.01','50;20','50,20%','50,20x','50,20 or 0,0','wrong',' WRONG ','incorrect','NaN,20'] as $bad) {
        $cases[$bad]=0;
    }
    foreach ($cases as $answer=>$expected) {
        $score=engineScore($row,$seed,(string)$answer);
        ftassert(abs($score-$expected)<1e-9,"Answer [$answer] gave $score, expected $expected");
    }
    ftassert(engineScore($reversed,$seed,'58,20')==1 && engineScore($reversed,$seed,'58.1,20')==.37,
        'Overlapping zones should use the highest credit in either order');
    ftassert(engineScore($alternate,$seed,'50,20')==0 && engineScore($alternate,$seed,'6,83')==1,
        'Teacher changes must affect grading');
    ftassert(engineScore($weighted,$seed,'66,20')==.01 && engineScore($weighted,$seed,'87,79')==.99,
        'Allow teacher-configured credit at both ends of the partial range');
    foreach (['42,10','42,30','58,10','58,30','42,20','50,10','50,30','58,20','57.9,29.9'] as $point) {
        ftassert(engineScore($boxed,$seed,$point)==1,'Rectangle missed '.$point);
    }
    foreach (['41.9,20','42,9.9','50,30.1','58.1,30'] as $point) {
        ftassert(engineScore($boxed,$seed,$point)==0,'Rectangle overflow at '.$point);
    }
    ftassert(engineScore($row,$seed,'42,10')==0 && engineScore($mixed,$seed,'66,30')==.37 &&
        engineScore($mixed,$seed,'66.1,30')==0 && engineScore($mixed,$seed,'50,20')==1 &&
        engineScore($boxed,$seed,'58.1,20')==.37,'Mixed shapes must preserve the highest matching credit');
    $revealed=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??'';
    ftassert(str_contains($revealed,'50% across, 20% down') && str_contains($revealed,'87% across, 79% down') &&
        !str_contains($revealed,'58% across'),'Show only fully correct locations when solutions are enabled');
}
$edge=ftquestion(['zones'=>[['x'=>100,'y'=>100,'rx'=>50,'ry'=>50]+$full]]+$item);
ftassert(engineScore($edge,7,'100,100')==1 && engineScore($edge,7,'100.1,100')==0 &&
    engineScore($edge,7,'100,100.1')==0,'Keep both axes in bounds');
$canvas=ftquestion(['zones'=>[['x'=>50,'y'=>50,'rx'=>50,'ry'=>50]+$box]]+$item);
foreach (['0,0','0,100','100,0','100,100'] as $point) ftassert(engineScore($canvas,7,$point)==1,'Canvas corner '.$point);
ftassert(engineScore($canvas,7,'100,100.1')==0 && engineScore($canvas,7,'-0.1,0')==0,'Bound rectangle responses');
foreach (['ellipse','circle','Rectangle','',1,true,null,[]] as $shape) ftblocked(['zones'=>[['shape'=>$shape]+$full]]);
foreach ([null,42,'wrong',['angle'=>0]+$box,['extra'=>null]+$full,[0=>1]+$full] as $bad)
    ftblocked(['zones'=>[$full,$bad]]);
foreach ([[0],[2],['1'],[1,1],[null],[true]] as $flag)
    ftassert(figuretargetpoints('50,20',[array_merge([50,20,8,10,100],$flag)])===0,'Invalid macro shape accepted');
foreach ([['x'=>-1],['y'=>101],['x'=>1.5],['x'=>null],['rx'=>0],['ry'=>51],['rx'=>'8'],
    ['credit'=>0],['credit'=>101],['credit'=>true],['credit'=>37.5],['credit'=>'100']] as $bad) {
    ftblocked(['zones'=>[$full,$bad+$partial]]);
}
foreach ([[],[$partial],['bad'=>$full],array_fill(0,9,$full)] as $zones) ftblocked(['zones'=>$zones]);
foreach ([['id'=>'../x'],['id'=>'studio-'.str_repeat('f',64)],['alt'=>' ']] as $bad) {
    ftblocked(['targetImage'=>$bad+$item['targetImage']]);
}
foreach ([['prompt'=>' '],['worksheetImport'=>true],['diagram'=>['id'=>'circle']],['pin'=>true],
    ['figure'=>'circle'],['variants'=>'a,1']] as $bad) ftblocked($bad);
$compiled=stemStudioCompileQuestion($item,true);
ftassert(stemStudioCheckScoring($DBH,$item,$compiled)===1,'Studio full credit and blank checks');
$preview=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
ftassert(($preview['scoredParts']??null)===1,'Studio preview failed '.($preview['error']??''));
$boxPreview=stemStudioCheckDraft($DBH,['questions'=>[$boxItem]],true)[0];
ftassert(($boxPreview['scoredParts']??null)===1,'Rectangle preview failed '.($boxPreview['error']??''));
ftassert(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,500));
echo "$checks figure target compiler, privacy and grading checks passed\n";
