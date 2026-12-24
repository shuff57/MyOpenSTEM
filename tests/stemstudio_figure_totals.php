<?php
// Score the same native forms through submission, storage and grade release.
if (PHP_SAPI!=='cli') exit(2);
$pins=['type'=>'multipart','prompt'=>'Label the two marks.','points'=>2,
    'diagram'=>['id'=>'waves','alt'=>'A wave with two marked positions.'],
    'parts'=>[
        ['type'=>'string','pin'=>['x'=>25,'y'=>30],'points'=>.01,'prompt'=>'___','blankanswer'=>'2 × 4'],
        ['type'=>'string','pin'=>['x'=>75,'y'=>30],'points'=>1.99,'prompt'=>'___','blankanswer'=>'±v']
    ]];
define('GRADEBOOK_FIXTURE_ITEMS',[$pins]);
require __DIR__.'/stemstudio_gradebook.php';

function checkFigureTotals(array $history,float $grade,?array $public=null): void {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT score,scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,200]);
    $row=$read->fetch(PDO::FETCH_ASSOC);
    $read->closeCursor();
    $saved=json_decode(gzuncompress($row['scoreddata']),true,64,JSON_THROW_ON_ERROR);
    $attempts=array_column($saved['assess_versions'],'score');
    gradebookCheck((float)$row['score']===$grade && $attempts===$history,
        'Stored totals differ '.json_encode([$row['score'],$attempts,$grade,$history]));
    $teacher=gradebookRequest('gbloadassess',80,200);
    gradebookCheck($teacher['gbscore']==$grade && array_column($teacher['assess_versions'],'score')===$history,
        'Gradebook differs from storage');
    if ($public===null) return;
    $summary=gradebookRequest('getscores',200,200);
    gradebookCheck($summary['score']===end($public) && array_column($summary['prev_attempts'],'score')===$public,
        'Student summary rounded a label or disclosed held points '.json_encode([$summary['score'],$public]));
    gradebookCheck(!str_contains(json_encode($summary),'"figure_hundredths"'),'Internal score policy in summary');
}

function submitFigureTotals(int $n,string $left,string $right): void {
    $start=gradebookRequest('startassess',200,200);
    gradebookCheck(!empty($start['has_active_attempt']),'Could not start attempt');
    $reply=gradebookRequest('scorequestion',200,200,[
        'qn1000'=>$left,'qn1001'=>$right,'toscoreqn'=>'[[0,1]]','endattempt'=>'true',
        'verification'=>json_encode([['regen'=>$n,'tries'=>[0,0]]]),
        'lastloaded'=>(string)((time()-1)*1000),'timeactive'=>'1000'
    ]);
    gradebookCheck(empty($reply['error']) && empty($reply['scoreerrors']),'Label submission failed');
}

function editFigureTotals(array $points,int $release=0): void {
    $reply=gradebookRequest('gbsave',80,200,[
        'scores'=>json_encode($points),'feedback'=>'{}','releasescore'=>$release]);
    gradebookCheck(empty($reply['error']),'Could not save grades');
}

function changeFigureTotals(array $item): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    $DBH->prepare('UPDATE imas_questionset SET control=?,qtext=?,qtype=? WHERE id=1')
        ->execute([$q['control'],$q['text'],$q['type']]);
}

function regradeFigureTotals(): void {
    global $DBH,$aid,$cid;
    $info=new AssessInfo($DBH,$aid,$cid,false);
    $info->loadQuestionSettings('all',true,false);
    $record=new AssessRecord($DBH,$info,false);
    $record->loadRecord(200,false);
    $record->setTeacherInGb(true);
    $record->regradeQuestion(1,'first');
    $record->saveRecord();
}

$DBH->exec("ALTER TABLE imas_assessments ADD keepscore TEXT DEFAULT 'best'");
$DBH->exec("UPDATE imas_assessments SET submitby='by_assessment',defregens=2,showscores='total',
    scoresingb='manual',enddate=2000000000");
foreach (['last'=>.01,'best'=>1.99,'average'=>1] as $keep=>$grade) {
    $DBH->exec('DELETE FROM imas_assessment_records');
    $DBH->prepare('UPDATE imas_assessments SET keepscore=?')->execute([$keep]);
    submitFigureTotals(0,'2 * 4','±v');
    checkFigureTotals([1.99],1.99,[1.99]);
    submitFigureTotals(1,'2 × 4','+-v');
    checkFigureTotals([1.99,.01],$grade,[1.99,.01]);
    if ($keep!=='last') continue;
    editFigureTotals(['1-0-0-1'=>1]);
    checkFigureTotals([1.99,2],2,[1.99,.01]);
    editFigureTotals([],1);
    checkFigureTotals([1.99,2],2,[1.99,2]);
    editFigureTotals(['1-0-0-1'=>'']);
    checkFigureTotals([1.99,.01],.01,[1.99,.01]);
    editFigureTotals(['gen'=>1.27]);
    checkFigureTotals([1.99,.01],1.27,[1.99,.01]);
}

// Regrading an ordinary multipart question keeps the existing tenths
// policy. Putting the pins back restores the original fractional award.
$DBH->exec('DELETE FROM imas_assessment_records');
submitFigureTotals(0,'2 × 4','+-v');
checkFigureTotals([.01],.01,[.01]);
$plain=$pins;
unset($plain['diagram'],$plain['parts'][0]['pin'],$plain['parts'][1]['pin']);
changeFigureTotals($plain);
regradeFigureTotals();
checkFigureTotals([0],0,[0]);
changeFigureTotals($pins);
regradeFigureTotals();
checkFigureTotals([.01],.01,[.01]);

// New 3D figures can also have shares as small as a hundredth of a point.
$DBH->exec("DELETE FROM imas_assessment_records; UPDATE imas_assessments SET submitby='by_question';
    UPDATE imas_questions SET points=1");
changeFigureTotals(['type'=>'plantcell','prompt'=>'Select two structures.','targets'=>['wall','nucleus'],
    'partial'=>true,'partWeights'=>['wall'=>1,'nucleus'=>99],'points'=>1]);
gradebookRequest('startassess',200,200);
gradebookSubmit(200,['7']);
checkFigureTotals([.01],.01);
regradeFigureTotals();
checkFigureTotals([.01],.01);
echo "$checks native figure total and grade release checks passed\n";
