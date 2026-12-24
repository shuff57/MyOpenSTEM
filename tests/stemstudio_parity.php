<?php
// Check against page, with a scripted model and the real renderer. Run like
// tests/stemstudio_fix.php, with a writable tmpfs for assessment/qimages.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioparity.php';
require_once __DIR__.'/../includes/stemstudioreviewpage.php';

$checks=0;
function parityCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

$figure=stemStudioSaveImage(file_get_contents(__DIR__.'/../img/studio/spring.png'));
$items=[
    0=>['type'=>'number','title'=>'1','prompt'=>'A 3 kg mass moves 12 m. Find the value.','number'=>'731','points'=>1,
        'diagram'=>['id'=>$figure,'alt'=>'spring'],'worksheetImport'=>true],
    1=>['type'=>'choices','title'=>'2','prompt'=>'Which is a gas?','correct'=>'Neon','wrong1'=>'Iron','wrong2'=>'Lead','wrong3'=>'Zinc','points'=>1],
    2=>['type'=>'table','title'=>'3','prompt'=>'Complete the table.','points'=>2,
        'table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1']],['Cl',['answer'=>'-1']]]]],
    3=>['type'=>'multipart','title'=>'4','prompt'=>'Answer both.','points'=>2,
        'parts'=>[['type'=>'number','prompt'=>'(a) 2 + 2','number'=>'4','points'=>1],['type'=>'essay','prompt'=>'(b) Explain.','points'=>1]]],
    4=>['type'=>'number','title'=>'5','prompt'=>'Broken key','number'=>'abc(','points'=>1],
    5=>['type'=>'essay','title'=>'6','prompt'=>'Lost figure','points'=>1,'diagram'=>['id'=>str_repeat('0',32),'alt'=>'x']],
];
$items[0]['approved']=false;
$frozen=json_encode($items);
$page=['png'=>file_get_contents(__DIR__.'/../img/studio/spring.png')];

$seen=[];
$rows=[];
$model=function (string $instruction,array $content,string $task,?array $schema,?array $blocks) use (&$seen,&$rows) {
    $seen[]=compact('instruction','content','task','schema','blocks');
    return ['results'=>$rows];
};
$good='The wording, the numbers and the units match the printed exercise.';
$rows=[
    ['index'=>0,'found'=>true,'match'=>true,'evidence'=>$good,'differences'=>[]],
    ['index'=>1,'found'=>true,'match'=>false,'evidence'=>$good,
        'differences'=>[['field'=>'choices','page'=>'Argon','question'=>'Neon']]],
    // A verdict that says match while listing a difference counts as a difference.
    ['index'=>2,'found'=>true,'match'=>true,'evidence'=>$good,'differences'=>[['field'=>'table','page'=>'K','question'=>'Na']]],
    ['index'=>99,'found'=>true,'match'=>true,'evidence'=>$good,'differences'=>[]],
];
$results=array_column(stemStudioParityCheck($DBH,$items,$page,true,$model),null,'index');
parityCheck(array_keys($results)===[0,1,2,3,4,5],'Every requested card answered, nothing else');
parityCheck($results[0]['status']==='match','Match');
parityCheck($results[1]['status']==='differs' && $results[1]['differences'][0]===['field'=>'choices','page'=>'Argon','question'=>'Neon'],'Difference quoted');
parityCheck($results[2]['status']==='differs','Listed differences win');
parityCheck($results[3]['status']==='unchecked','Missing row is not a match');
parityCheck($results[4]['status']==='unchecked' && str_contains($results[4]['reason'],'Check'),'Broken key is not checked');
parityCheck($results[5]['status']==='unchecked','A missing figure is not checked');
parityCheck(json_encode($items)===$frozen,'No card changes');

parityCheck(count($seen)===1 && $seen[0]['task']==='hint','One request per page');
parityCheck(array_column($seen[0]['content']['exercises'],'index')===[0,1,2,3],'Only comparable cards are sent');
$views=array_column($seen[0]['content']['exercises'],'student_view','index');
parityCheck(str_contains($views[0],'12 m') && str_contains($views[0],'[answer box]') && !str_contains($views[0],'731'),'No answer key: '.$views[0]);
parityCheck(substr_count($views[1],'( )')===4 && str_contains($views[1],'Neon') && str_contains($views[1],'Zinc'),'Choices shown: '.$views[1]);
parityCheck(str_contains($views[2],'Charge') && str_contains($views[2],'|') && str_contains($views[2],'[answer box]')
    && !str_contains($views[2],'-1'),'Table shown: '.$views[2]);
parityCheck(str_contains($views[3],'(a) 2 + 2') && str_contains($views[3],'(b) Explain.'),'Parts shown: '.$views[3]);
parityCheck(!str_contains(json_encode($seen[0]['content']),'731'),'The key is nowhere in the request');
parityCheck(count($seen[0]['blocks'])===4 && $seen[0]['blocks'][2]['text']==='Student figure for index 0','Page and figure');

// 5: a library figure is sent; a grid, a drawing pad or an unseen picture is not checked.
$heating=['type'=>'number','title'=>'7','prompt'=>'Read the temperature of the flat line at B.','number'=>'0','points'=>1,'figure'=>'heating'];
$grid=['type'=>'figurepoints','title'=>'8','prompt'=>'Plot both points from the table.','points'=>2,'labels'=>'XZ','min'=>-10,'max'=>10,
    'targets'=>[[-3,2,3],[4,-5,1]],'scoring'=>'axis'];
$pad=['type'=>'essay','title'=>'9','prompt'=>'Sketch the force diagram.','points'=>1,
    'sketch'=>['version'=>1,'width'=>600,'height'=>400,'background'=>'blank']];
$rows=array_map(static fn($i)=>['index'=>$i,'found'=>true,'match'=>true,'evidence'=>$good,'differences'=>[]],[0,1,2]);
$seen=[];
$results=array_column(stemStudioParityCheck($DBH,[0=>$heating,1=>$grid,2=>$pad],$page,true,$model),null,'index');
parityCheck($results[0]['status']==='match' && count($seen[0]['blocks'])===4,'5: the library figure is sent');
$sent=base64_decode($seen[0]['blocks'][3]['source']['data']);
parityCheck(array_slice(getimagesizefromstring($sent),0,2)===
    array_slice(getimagesize(__DIR__.'/../img/quickscience/heating-curve.png'),0,2),'5: that figure');
parityCheck($results[1]['status']==='unchecked' && $results[2]['status']==='unchecked' &&
    array_column($seen[0]['content']['exercises'],'index')===[0],'5: a grid and a drawing pad are not checked: '.json_encode($results));

// A printed blank kept as text never reads as a second answer box.
$text=stemStudioStudentText('<p>A [blank] charge, a (blank) ion and ___ shell.</p><textarea></textarea>');
parityCheck($text==="A ____ charge, a ____ ion and ____ shell.\n[answer box]",'Printed blanks: '.$text);
parityCheck(str_contains(STEM_STUDIO_PARITY_PROMPT,'[answer box]') && !str_contains(STEM_STUDIO_PARITY_PROMPT,'[blank] is'),'Prompt');

// Anything uncertain stays unchecked.
foreach ([[],['index'=>0,'found'=>false,'match'=>true,'evidence'=>$good,'differences'=>[]],
    ['index'=>0,'found'=>true,'match'=>true,'evidence'=>'ok','differences'=>[]],
    ['index'=>0,'found'=>true,'match'=>true,'evidence'=>'I cannot see the page clearly enough to compare it.','differences'=>[]],
    ['index'=>0,'found'=>true,'match'=>'true','evidence'=>$good,'differences'=>[]],
    ['index'=>0,'found'=>true,'match'=>true,'evidence'=>$good]] as $bad) {
    $rows=$bad ? [$bad] : [];
    $status=stemStudioParityCheck($DBH,[0=>$items[0]],$page,true,$model)[0]['status'];
    parityCheck($status==='unchecked','Unclear reply: '.json_encode($bad)." gave $status");
}
$row=['index'=>0,'found'=>true,'match'=>true,'evidence'=>$good,'differences'=>[]];
$rows=[$row,$row];
parityCheck(stemStudioParityCheck($DBH,[0=>$items[0]],$page,true,$model)[0]['status']==='unchecked','A repeated row is ambiguous');
try {
    stemStudioParityCheck($DBH,[0=>$items[0]],$page,true,static function () { throw new RuntimeException('down'); });
    throw new LogicException('Model failure swallowed');
} catch (RuntimeException $error) {
    parityCheck($error->getMessage()==='down','A failed request reaches the teacher as an error');
}
echo "$checks parity checks passed\n";
