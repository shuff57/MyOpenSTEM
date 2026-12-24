<?php
// Native scorer checks with synthetic data only. A local image stands in for
// the PNG. The browser suite renders the real drawings through verSHion.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function checkAngleRedraw(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function rejectAngleRedraw(array $item): void {
    try { stemStudioCheckAngleRedraw($item); }
    catch (InvalidArgumentException $e) { checkAngleRedraw(true,'Rejected'); return; }
    throw new RuntimeException('Invalid angle drawing accepted '.json_encode($item));
}
if (($argv[1]??null)==='--generated') {
    require_once __DIR__.'/../includes/stemstudioconversion.php';
    $items=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    foreach ($items as ['item'=>$item,'settings'=>$settings]) {
        stemStudioCheckAngleRedraw($item);
        rejectAngleRedraw(['number'=>'0','type'=>'number']+$item);
        $inventory=['type'=>'essay','prompt'=>$item['prompt'],'responseLayout'=>[
            'owner'=>0,'fields'=>[['kind'=>'value','box'=>[]]]]];
        $spec=stemStudioInventoryAngles($settings,$inventory);
        if (!$spec || $spec['params']!==$item['diagram']['params'] || $spec['alt']!==$item['diagram']['alt'])
            throw new RuntimeException('Imported drawing cannot be reopened: '.json_encode($settings));
        if ($settings['evidence']==='printed') {
            $different=count($settings['givens'])===1?'three':'two';
            $wrong=preg_replace('/^The (two|three|four) /','The '.$different.' ',$item['prompt']);
            try {
                stemStudioCheckAngleRedraw(['prompt'=>$wrong]+$item);
                throw new RuntimeException('Conflicting sector count reached grading');
            } catch (InvalidArgumentException $e) {}
            if (stemStudioInventoryAngles($settings,['prompt'=>$wrong]+$inventory)!==null)
                throw new RuntimeException('Conflicting sector count reached inventory');
        }
    }
    echo "$checks generated drawings checked\n";
    exit;
}
$vertex='worksheetAngle';
$g=['nodes'=>[$vertex=>[22,288],'ray0'=>[288,288],'ray1'=>[274.981,205.8015],'ray2'=>[22,22]],
    'segments'=>array_map(fn($i)=>['from'=>$vertex,'to'=>'ray'.$i],[0,1,2]),
    'angles'=>[
        ['vertex'=>$vertex,'from'=>'ray0','to'=>'ray1','label'=>'18°','arcs'=>0,'reflex'=>false],
        ['vertex'=>$vertex,'from'=>'ray1','to'=>'ray2','label'=>'y°','arcs'=>1,'reflex'=>false],
        ['vertex'=>$vertex,'from'=>'ray0','to'=>'ray2','right'=>true],
    ]];
$image=['id'=>'cell-diagram','source'=>'geometry-diagram','params'=>['diagram'=>json_encode($g)],
    'originalCrop'=>['id'=>'studio-'.str_repeat('a',64),'alt'=>'Private reference y = 72°'],
    'alt'=>'Right angle split into 18° and y°.'];
$item=['worksheetImport'=>true,'approved'=>true,'type'=>'number','title'=>'Angles','points'=>2,
    'number'=>'72','prompt'=>'Find the missing angle y.','diagram'=>$image];
$written=['type'=>'essay','referenceKey'=>'y = 72°']+array_diff_key($item,['number'=>true]);
$inner=$g;
$inner['nodes']['ray3']=[-244,288];
foreach ($inner['nodes'] as &$point) $point[0]+=266;
unset($point);
$inner['segments'][]=['from'=>$vertex,'to'=>'ray3'];
$inner['angles'][2]=['vertex'=>$vertex,'from'=>'ray2','to'=>'ray3','right'=>true,'radius'=>23,'color'=>'#20364b'];
$marked=$item;
$marked['prompt']='The three angles lie on a straight line. Find y.';
$marked['diagram']['params']['diagram']=json_encode($inner);
$marked['diagram']['alt']='Adjacent angles are 18°, y°, and a right angle marked with a square.';
foreach ([$written,$item,$marked] as $source) {
    $draft=stemStudioNormalizeDraft(['questions'=>[$source]]);
    $q=$draft['questions'][0];
    checkAngleRedraw($q['diagram']===$source['diagram'],'A saved drawing lost its settings or original crop.');
    $compiled=stemStudioCompileQuestion($q,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    checkAngleRedraw(empty($student['errors']) && !isset($student['jsparams']['ans']) &&
        str_contains($student['html'],'cell-diagram.png') &&
        !preg_match('/private reference|72°|72&deg;|worksheetAngle|ray1|studio-aaaaa/i',$student['html']),
        'The original image, key or geometry was visible to students.');
    checkAngleRedraw($compiled['points']===2 && $compiled['type']===$source['type'],'Changed scoring or type.');
    // An imported number with no stated tolerance takes no margin.
    checkAngleRedraw($source['type']==='number' ? (bool)preg_match('/^\$abstolerance = 0$/m',$compiled['control'])
        : !str_contains($compiled['control'],'$abstolerance'),'Changed the imported tolerance.');
}
foreach (['label'=>'90°','reflex'=>true,'arcs'=>1,'right'=>false,'radius'=>1,'from'=>'ray0','to'=>'ray1'] as $field=>$change) {
    $edited=$inner;
    $edited['angles'][2][$field]=$change;
    $q=$marked;
    $q['diagram']['params']['diagram']=json_encode($edited);
    rejectAngleRedraw($q);
}
$edited=$inner;
$edited['nodes']['ray3'][1]+=1;
$q=$marked;
$q['diagram']['params']['diagram']=json_encode($edited);
rejectAngleRedraw($q);
rejectAngleRedraw(['number'=>'71']+$marked);
rejectAngleRedraw(['prompt'=>'The two angles form a right angle. Find y.']+$marked);
rejectAngleRedraw(['prompt'=>'The three angles meet around a point. Find y.']+$marked);
$_POST=['qn0'=>'72'];
$result=stemStudioStandalone($DBH,stemStudioCompileQuestion($marked,true),7,true)->scoreQuestion(0);
$_POST=[];
checkAngleRedraw(empty($result['errors']) && (float)$result['raw'][0]===1.0,'Marked sector changed the answer.');
$suffix="Find y.\nGive the angle in degrees as a number without the degree sign.";
stemStudioCheckAngleRedraw(['prompt'=>'The outer angle is a right angle. '.$suffix]+$item);
stemStudioCheckAngleRedraw(['prompt'=>'The TWO angles form a right angle. '.$suffix]+$item);
stemStudioCheckAngleRedraw(['prompt'=>'The 2 angles form a right angle. '.$suffix]+$item);
rejectAngleRedraw(['prompt'=>'The three angles form a right angle. '.$suffix]+$item);
rejectAngleRedraw(['prompt'=>'The 4 angles form a right angle. '.$suffix]+$written);
rejectAngleRedraw(['prompt'=>'The two angles form a straight line. '.$suffix]+$item);
rejectAngleRedraw(['prompt'=>'The two angles form a right angle. Find z.']+$written);
rejectAngleRedraw(['prompt'=>'The two angles form a right angle. '.$suffix,'number'=>'71']+$item);
rejectAngleRedraw(['prompt'=>'The angles lie on a straight line. '.$suffix]+$item);
rejectAngleRedraw(['prompt'=>'The angles meet around a point. '.$suffix]+$item);
foreach (['0','0.25'] as $tolerance) {
    $q=stemStudioCompileQuestion(['tolerance'=>$tolerance]+$item,true);
    foreach (['72','71.8','72.2','71','73'] as $response) {
        $_POST=['qn0'=>$response];
        $score=stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0);
        $_POST=[];
        $expected=abs((float)$response-72)<=(float)$tolerance ? 1. : 0.;
        checkAngleRedraw(empty($score['errors']) && (float)$score['raw'][0]===$expected,'Grading changed for '.$response);
    }
}
foreach ([$item,$written] as $q) {
    $bad=$q;
    $bad[$q['type']==='number'?'number':'referenceKey']=$q['type']==='number'?'71.9':'y = 71.9°';
    try { stemStudioCompileQuestion($bad,true); throw new RuntimeException('Stale key compiled'); }
    catch (InvalidArgumentException $e) { checkAngleRedraw(str_contains($e->getMessage(),'angle drawing'),'Stale key check missed.'); }
}
foreach ([
    ['variants'=>'1,72'],['prompt'=>'Find the angle z.'],['prompt'=>'Find angles y and z.'],
    ['units'=>'rad'],['number'=>'72+0'],['referenceKey'=>'x = 72°'],['referenceKey'=>'y = 75°'],
    ['parts'=>[['prompt'=>'Other']]],['type'=>'string']
] as $change) rejectAngleRedraw($change+$item);
foreach ([
    ['angles',1,'label','72°'],['angles',1,'label','x°'],['angles',0,'label','17°'],
    ['angles',0,'label','y°'],['angles',0,'arcs',1],['angles',1,'reflex',true],
    ['angles',1,'from','ray0'],['angles',2,'right',false],['angles',2,'to','ray1'],
    ['segments',1,'label','y = 72°'],['segments',0,'to','ray2'],
    ['nodes','ray1',1,200],['nodes','ray2',0,25],['nodes','ray0',0,'bad'],
    ['labels',0,'text','y = 72°'],
] as [$group,$index,$key,$value]) {
    $changed=$g;
    $changed[$group][$index][$key]=$value;
    $q=$item;
    $q['diagram']['params']['diagram']=json_encode($changed);
    rejectAngleRedraw($q);
}
$regular=$item;
$regular['diagram']['params']['diagram']='{"labels":[{"text":"worksheetAngle"}]}';
stemStudioCheckAngleRedraw(['number'=>'Other question']+$regular);
echo "$checks angle redraw checks passed\n";
