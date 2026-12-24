<?php
// Run with the same isolated PHP CLI requirements as stemstudio_gradebook.php.
// Use a value where rounding a fraction to either 3 or 4 decimals loses points.
if (PHP_SAPI!=='cli') exit(2);
$maximum=9998;
$cases=[
    [['type'=>'plantcell','targets'=>['wall','nucleus'],'partial'=>true,
        'partWeights'=>['wall'=>2,'nucleus'=>4]],'7'],
    [['type'=>'figurepoints','labels'=>'AB','min'=>-6,'max'=>6,'scoring'=>'point',
        'targets'=>[[-2,3,2],[4,-6,4]]],'-2,3;-'],
    [['type'=>'flower3d','targets'=>['stalk','stigma'],'partial'=>true,
        'partWeights'=>['stalk'=>2,'stigma'=>4]],'10'],
    [['type'=>'figuretriangle','triangle'=>['base'=>10,'offset'=>5,'height'=>7],
        'solution'=>['offset'=>-1.25,'height'=>4.75],'partial'=>true,
        'criteria'=>[['measure'=>'area','weight'=>2,'tolerance'=>0],['measure'=>'offset','weight'=>4,'tolerance'=>0.1]]],'-1.14,4.75'],
    [['type'=>'figuregrid','showMeasurements'=>true,'partial'=>true,
        'grid'=>[2,7,9,14,14,2],'solution'=>[3,8,8,13,13,3],
        'criteria'=>[['measure'=>'area','weight'=>4,'tolerance'=>0],['measure'=>'perimeter','weight'=>2,'tolerance'=>0]]],'3,7,8,13,13,3'],
    [['type'=>'plot','plotMode'=>'dot','coordinates'=>'-5,-3;1,-4',
        'plotGrading'=>['scoring'=>'mark','tolerance'=>0,'weights'=>[2,4]]],';;(115,291);;;;;;'],
    [['type'=>'figuremolecule','molecule'=>'NH3','showLonePairs'=>true,'partial'=>true,
        'criteria'=>[['check'=>'shape','weight'=>2],['check'=>'lone','weight'=>4]]],'4,-,-,-,-,-'],
];
define('GRADEBOOK_FIXTURE_ITEMS',array_map(static fn($case)=>$case[0]+[
    'points'=>$maximum,'prompt'=>'Respond using the figure.'],$cases));
require __DIR__.'/stemstudio_gradebook.php';
$DBH->exec('UPDATE imas_questions SET attempts=2');
$answers=array_column($cases,1);
copy("$root/includes/stemstudiotrial.php","$dir/includes/stemstudiotrial.php");
require "$dir/includes/stemstudiotrial.php";
$rows=$DBH->query('SELECT qtype,control FROM imas_questionset ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
foreach ($items as $n=>$item) {
    $response=['qn0'=>$answers[$n]];
    $trial=stemStudioTrial($DBH,$item,$response,true)['parts'][0];
    $question=stemStudioCompileQuestion($item,true);
    $engine=stemStudioStandalone($DBH,$question,7,true);
    $_POST=$response;
    $result=$engine->scoreQuestion(0);
    gradebookCheck(empty($result['errors']) && $result['raw'][0]===2/6 &&
        $trial['credit']===$result['raw'][0] && $trial['points']==$maximum &&
        AssessUtils::embeddedScore($result['scores'],$rows[$n])===2/6,'Teacher trial or embedded precision for '.$item['type']);
    $session=json_decode(json_encode($engine->getState(),JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $resume=stemStudioStandalone($DBH,$question,7,true);
    $resume->setState($session);
    gradebookCheck($resume->getState()['rawscores'][0][0]===2/6 &&
        $resume->scoreQuestion(0)['raw'][0]===2/6,'Standalone restoration for '.$item['type']);
}
$_POST=[];

function precisionRecord(int $uid): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT score,scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$uid]);
    [$score,$packed]=$read->fetch(PDO::FETCH_NUM);
    $read->closeCursor();
    return [(float)$score,json_decode(gzuncompress($packed),true,64,JSON_THROW_ON_ERROR)];
}

$start=gradebookRequest('startassess',200,200);
$save=gradebookRequest('autosave',200,200,[
    'qn0'=>$answers[0],'autosave-tosaveqn'=>'[[0]]','autosave-lastloaded'=>json_encode([(time()-1)*1000]),
    'autosave-verification'=>'[{"regen":0,"tries":[0]}]','autosave-timeactive'=>'[1000]'
]);
$reopen=gradebookRequest('startassess',200,200);
gradebookCheck(($save['autosave']??null)==='done' && $reopen['questions'][0]['try']===0 &&
    $reopen['questions'][0]['seed']===$start['questions'][0]['seed'] &&
    str_contains($reopen['questions'][0]['html'],'value="7"'),'Lost the unfinished attempt on resume');
$reply=gradebookSubmit(200,$answers);
[$total,$record]=precisionRecord(200);
$gb=gradebookRequest('gbloadassess',80,200);
foreach ($items as $n=>$item) {
    $question=$record['assess_versions'][0]['questions'][$n];
    $teacher=$gb['assess_versions'][0]['questions'][$n][0];
    gradebookCheck(!isset($reply['questions'][$n]['rawscore']) &&
        $question['question_versions'][0]['tries'][0][0]['raw']===2/6 &&
        $question['score']===3332.67 && $teacher['gbscore']===3332.67 && $teacher['status']==='partial' &&
        $teacher['parts'][0]['score']===3332.667 && $teacher['rawscore']===.3333 &&
        $teacher['parts'][0]['rawscore']===.3333,'Stored fraction, display precision or release for '.$item['type']);
}
// The gradebook must add the cents students actually earned per item.
$earnedCents=333267*count($items);
gradebookCheck($total===$earnedCents/100 && $total===$gb['gbscore'] &&
    $total===$record['assess_versions'][0]['score'],'Assessment total precision');

// Model an already started assessment saved by a previous engine. Its
// recorded 3- and 4-decimal tries must survive unrelated work and a retry.
gradebookRequest('startassess',201,201);
gradebookSubmit(201,array_slice($answers,0,2));
[, $old]=precisionRecord(201);
$original=[.333,.3333];
foreach ($original as $n=>$credit) {
    $q=&$old['assess_versions'][0]['questions'][$n];
    $q['question_versions'][0]['tries'][0][0]['raw']=$q['rawscore']=$credit;
    $q['score']=round($maximum*$credit,2);
    unset($q['question_versions'][0]['figure_hundredths']);
    unset($q);
}
$old['assess_versions'][0]['score']=6661.7;
$update=$DBH->prepare('UPDATE imas_assessment_records SET score=?, scoreddata=? WHERE assessmentid=? AND userid=?');
$update->execute([6661.7,gzcompress(json_encode($old,JSON_THROW_ON_ERROR)),$aid,201]);
$before=gradebookRequest('gbloadassess',80,201);
gradebookCheck($before['gbscore']===6661.7,'Loading changed a legacy assessment');
$again=gradebookRequest('startassess',201,201);
gradebookCheck($again['questions'][0]['try']===1 && $again['questions'][2]['try']===0,'History missing on resume');
gradebookSubmit(201,[2=>$answers[2]]);
[$updated, $after]=precisionRecord(201);
// New figure credit opts the total in to cents, without repricing older tries.
gradebookCheck($updated===9994.33 && $updated===gradebookRequest('gbloadassess',80,201)['gbscore'],
    'Mixed old and new figures lost credit');
foreach ($original as $n=>$credit) {
    $q=$after['assess_versions'][0]['questions'][$n];
    gradebookCheck($q['score']===round($maximum*$credit,2) &&
        $q['question_versions'][0]['tries'][0][0]['raw']===$credit,'Earlier grade recalculated on another submission');
}
gradebookCheck($after['assess_versions'][0]['questions'][2]['score']===3332.67,'New work used old precision');
gradebookSubmit(201,[0=>'7,3'],[0=>1]);
[, $retry]=precisionRecord(201);
$q=$retry['assess_versions'][0]['questions'][0];
gradebookCheck($q['score']===$maximum && array_column($q['question_versions'][0]['tries'][0],'raw')===[.333,1],
    'New retry changed the original grade or lost credit');
echo "$checks figure precision, teacher trial, resumed assessment and historical grade checks passed\n";
