<?php
// Native V2 attempts close to (but below) a half-cent. Each case loses
// precision if the points pass through a five-decimal intermediate value.
if (PHP_SAPI!=='cli') exit(2);
$edges=[[1,5,1001,0],[100,55,1029,5.34],[9998,83,1001,829]];
$prompts=$responses=[];
foreach ($edges as [$points,$earned,$total,$expected]) {
    $targets=[];
    for ($i=0;$i<11;++$i) {
        $weight=$i===0?$earned:($i===10?$total-$earned-900:100);
        $targets[]=[intdiv($i,6),$i%6,$weight];
    }
    $prompts[]=['type'=>'figurepoints','prompt'=>'Plot the points.','labels'=>'ABCDEFGHIJK',
        'points'=>$points,'scoring'=>'point','min'=>0,'max'=>6,'targets'=>$targets];
    $responses[]='0,0'.str_repeat(';-',10);
}
// A true half-cent must still round up. A standard drawing keeps its
// original scoring and must not acquire the figure rounding option.
$prompts[]=['type'=>'figurepoints','prompt'=>'Plot three points.','labels'=>'ABC',
    'points'=>1,'scoring'=>'point','min'=>0,'max'=>6,'targets'=>[[0,0,1],[1,1,99],[2,2,100]]];
$responses[]='0,0;-;-';
$prompts[]=['type'=>'plot','prompt'=>'Plot three points.','plotMode'=>'dot','coordinates'=>'1,2;2,2;3,2','points'=>30];
$responses[]=';;(247,181);;;;;;';
define('GRADEBOOK_FIXTURE_ITEMS',$prompts);
require __DIR__.'/stemstudio_gradebook.php';
$DBH->exec('UPDATE imas_questions SET attempts=2');

function centsRead(int $uid): array {
    global $DBH,$aid;
    $read=$DBH->prepare('SELECT scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$uid]);
    return json_decode(gzuncompress($read->fetchColumn()),true,64,JSON_THROW_ON_ERROR);
}

foreach ([200=>'never',201=>'during'] as $uid=>$policy) {
    $DBH->prepare('UPDATE imas_assessments SET showscores=?')->execute([$policy]);
    gradebookRequest('startassess',$uid,$uid);
    $reply=gradebookSubmit($uid,$responses);
    $record=centsRead($uid);
    $version=&$record['assess_versions'][0];
    foreach ($edges as $n=>[$points,$earned,$total,$expected]) {
        $q=&$version['questions'][$n];
        $try=&$q['question_versions'][0]['tries'][0][0];
        gradebookCheck($q['score']===$expected && $try['raw']===$earned/$total &&
            !str_contains(json_encode($reply['questions'][$n]),'figure_fraction'),'Wrong cents or private marker on '.$n);
        // Recreate previously stored results from the very same fractions.
        unset($try['figure_fraction']);
        $q['score']=round(round($points*$try['raw'],5),2);
        gradebookCheck(abs($q['score']-$expected-.01)<1e-10,'Missing half-cent boundary');
        unset($try,$q);
    }
    $legacy=$version['questions'][4];
    gradebookCheck($version['questions'][3]['score']===.01 && $legacy['score']===9.99 &&
        !isset($legacy['question_versions'][0]['tries'][0][0]['figure_fraction']),'Changed half-cent or legacy drawing');
    $version['score']=round(array_sum(array_column($version['questions'],'score')),1);
    $save=$DBH->prepare('UPDATE imas_assessment_records SET score=?,scoreddata=? WHERE assessmentid=? AND userid=?');
    $save->execute([$version['score'],gzcompress(json_encode($record,JSON_THROW_ON_ERROR)),$aid,$uid]);
    $reopen=gradebookRequest('gbloadassess',80,$uid);
    foreach ($edges as $n=>[$points,$earned,$total,$expected]) {
        $teacher=$reopen['assess_versions'][0]['questions'][$n][0];
        gradebookCheck($teacher['score']===$version['questions'][$n]['score'],'Legacy grade changed on reload');
    }
    $back=gradebookRequest('startassess',$uid,$uid);
    gradebookCheck($back['questions'][0]['try']===1,'Missing original try');
    gradebookSubmit($uid,array_slice($responses,0,count($edges)),array_fill(0,count($edges),1));
    $updated=centsRead($uid)['assess_versions'][0];
    foreach ($edges as $n=>[$points,$earned,$total,$expected]) {
        $prior=$version['questions'][$n];
        $question=$updated['questions'][$n];
        $tries=$question['question_versions'][0]['tries'][0];
        gradebookCheck(count($tries)===2 && $tries[0]===$prior['question_versions'][0]['tries'][0][0] &&
            $tries[1]['raw']===$tries[0]['raw'],'Retry changed an original attempt');
        // Hidden scores use the last try. During-attempt scores use the best.
        gradebookCheck($question['score']===($policy==='during'?$prior['score']:$expected),
            'Lost the configured try policy on '.$n.' '.$policy);
    }
    unset($version);
}
echo "$checks figure cent boundaries and historical attempt checks passed\n";
