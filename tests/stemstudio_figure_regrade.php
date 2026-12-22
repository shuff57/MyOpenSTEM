<?php
// SQLite V2 submissions and the teacher's explicit regrade/save path.
if (PHP_SAPI!=='cli') exit(2);
function regradePlot(int $first,int $middle,int $last,int $points,string $mode='point'): array {
    $targets=[];
    for ($i=0;$i<11;$i++) {
        $targets[]=[intdiv($i,6),$i%6,$i===0?$first:($i===10?$last:$middle)];
    }
    return ['type'=>'figurepoints','prompt'=>'Plot the points.','points'=>$points,'labels'=>'ABCDEFGHIJK',
        'min'=>0,'max'=>6,'scoring'=>$mode,'targets'=>$targets];
}

$corrected=regradePlot(83,100,18,9998);
$initial=$corrected;
$initial['targets'][0][1]=6;
$molecule=['type'=>'figuremolecule','prompt'=>'Identify the shape and lone pairs.','points'=>30,
    'molecule'=>'NH3','showLonePairs'=>true,'partial'=>true,
    'criteria'=>[['check'=>'shape','weight'=>2],['check'=>'lone','weight'=>4]]];
define('GRADEBOOK_FIXTURE_ITEMS',[
    $initial,regradePlot(1,100,99,1,'axis'),regradePlot(1,10,9,1),$molecule,
    ['type'=>'string','prompt'=>'The shape is ___.','blankanswer'=>'pyramid','points'=>30],
    ['type'=>'plot','plotMode'=>'dot','coordinates'=>'1,2;2,2;3,2','points'=>30,'prompt'=>'Plot the points.'],
]);
require __DIR__.'/stemstudio_gradebook.php';

function regradeQuestions(int $uid): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$uid]);
    return json_decode(gzuncompress($read->fetchColumn()),true,64,JSON_THROW_ON_ERROR)['assess_versions'][0]['questions'];
}

function teacherRegrade(int $qid,string $try='first',int $uid=200): array {
    global $DBH,$aid,$cid;
    $info=new AssessInfo($DBH,$aid,$cid,false);
    $info->loadQuestionSettings('all',true,false);
    $record=new AssessRecord($DBH,$info,false);
    $record->loadRecord($uid,false);
    $record->setTeacherInGb(true);
    $record->regradeQuestion($qid,$try);
    $record->saveRecord();
    return regradeQuestions($uid)[$qid-1];
}

function changeRegradeKey(int $qid,array $item): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    $DBH->prepare('UPDATE imas_questionset SET control=?,qtext=?,qtype=? WHERE id=?')
        ->execute([$q['control'],$q['text'],$q['type'],$qid]);
}

$DBH->exec("UPDATE imas_questions SET attempts=2,penalty=CASE id WHEN 2 THEN '1' WHEN 3 THEN '50' ELSE '0' END");
$single='0,0'.str_repeat(';-',10);
$miss='1,1'.str_repeat(';-',10);
gradebookRequest('startassess',200,200);
gradebookSubmit(200,[$single,$miss,$miss,'4,-,-,-,-,-','pyramid',';;(247,181);;;;;;']);
$retry=gradebookSubmit(200,[1=>'0,6;0,1;0,2;0,3;0,4;0,5;1,6;-;-;-;-',2=>$single],[1=>1,2=>1]);
$before=regradeQuestions(200);
gradebookCheck($before[0]['score']===0 && $before[3]['score']===10 && $before[5]['score']===9.99 &&
    !str_contains(json_encode($retry),'figure_fraction'),'Unexpected first scores or leaked policy');

// A zero becomes a fraction. The chosen try needs the same rounding as
// a fresh submission even though the old zero had no precision marker.
changeRegradeKey(1,$corrected);
$q=teacherRegrade(1);
$try=$q['question_versions'][0]['tries'][0][0];
gradebookCheck($q['score']===829 && $try['raw']===83/1001 && !empty($try['figure_fraction']) &&
    $try['stuans']===$single,'Rescore rounded 9998 × 83/1001 up to 829.01');
gradebookCheck(gradebookRequest('gbloadquestionver',80,200,[],0)['score']===829,'Reopened grade changed');
changeRegradeKey(1,regradePlot(1,40,39,9998));
gradebookCheck(teacherRegrade(1)['score']===25,'True 24.995 midpoint must round up');
changeRegradeKey(1,$initial);
$q=teacherRegrade(1);
gradebookCheck($q['score']===0 && !empty($q['question_versions'][0]['exact_completion']) &&
    !isset($q['question_versions'][0]['tries'][0][0]['figure_fraction']),'Stale figure fraction after changed key');

// A terminating four-place fraction still needs full precision after a
// penalty. 0.5505 × 0.99 = 0.544995, while 0.01 × 0.50 = exactly 0.005.
$questions=regradeQuestions(200);
gradebookCheck(array_slice($before,1)===array_slice($questions,1),'Unrelated attempts changed during regrade');
gradebookCheck($before[1]['score']===.54 &&
    $before[1]['question_versions'][0]['tries'][0][1]['raw']===.5505,'Retry received an extra cent');
gradebookCheck($before[2]['score']===.01,'True retry midpoint must round up');
$q=teacherRegrade(2,'last');
gradebookCheck($q['score']===.55 && count($q['question_versions'][0]['tries'][0])===1 &&
    $q['question_versions'][0]['tries'][0][0]['raw']===.5505,'The selected last try should now count as first');

// A teacher may replace a figure with an ordinary question. The retained
// answer must be rescored using the current type, even after a later swap back.
changeRegradeKey(4,$items[4]);
$q=teacherRegrade(4);
gradebookCheck($q['score']===0 && !isset($q['question_versions'][0]['exact_completion']) &&
    !isset($q['question_versions'][0]['tries'][0][0]['figure_fraction']),'Stale grading policy on ordinary question');
changeRegradeKey(4,$molecule);
$q=teacherRegrade(4);
gradebookCheck($q['score']===10 && !empty($q['question_versions'][0]['exact_completion']) &&
    $q['question_versions'][0]['tries'][0][0]['raw']===1/3,'Molecule partial credit not restored');
// The same single correct mark uses different precision with and without
// an explicit Studio grading rule. Both results are partial credit.
changeRegradeKey(6,$items[5]+['plotGrading'=>['scoring'=>'mark','tolerance'=>0,'weights'=>[1,1,1]]]);
$q=teacherRegrade(6);
gradebookCheck($q['score']===10 && !empty($q['question_versions'][0]['exact_completion']) &&
    !empty($q['question_versions'][0]['tries'][0][0]['figure_fraction']),'New plot rules ignored');
changeRegradeKey(6,$items[5]);
$q=teacherRegrade(6);
gradebookCheck($q['score']===9.99 && !isset($q['question_versions'][0]['exact_completion']) &&
    $q['question_versions'][0]['tries'][0][0]['raw']===.333 &&
    !isset($q['question_versions'][0]['tries'][0][0]['figure_fraction']),'Ordinary plot precision changed');

// Reproduce a saved accessible presentation. Both the normal submission
// and the explicit regrade must score that version using the text key.
$DBH->exec('UPDATE imas_questionset SET a11yalt=5,a11yalttype=1 WHERE id=4');
gradebookRequest('startassess',201,201);
$read=$DBH->prepare('SELECT scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
$read->execute([$aid,201]);
$saved=json_decode(gzuncompress($read->fetchColumn()),true,64,JSON_THROW_ON_ERROR);
$read->closeCursor();
$saved['assess_versions'][0]['questions'][3]['question_versions'][0]['useda11yalt']=true;
$DBH->prepare('UPDATE imas_assessment_records SET scoreddata=? WHERE assessmentid=? AND userid=?')
    ->execute([gzcompress(json_encode($saved,JSON_THROW_ON_ERROR)),$aid,201]);
$shown=gradebookRequest('startassess',201,201)['questions'][3]['html'];
gradebookCheck(str_contains($shown,'The shape is') && !str_contains($shown,'Identify the shape'),
    'The saved alternative did not reopen as text');
gradebookSubmit(201,[3=>'pyramid']);
gradebookCheck(regradeQuestions(201)[3]['score']===30,'Alternate answer was not initially credited');
$q=teacherRegrade(4,'first',201);
gradebookCheck($q['score']===30 && !isset($q['question_versions'][0]['exact_completion']) &&
    !empty($q['question_versions'][0]['useda11yalt']),'Regrade scored an accessible answer against the figure');
gradebookCheck(teacherRegrade(4)['score']===10,'Alternate answer used for the original figure');
echo "$checks native figure retry and regrade checks passed\n";
