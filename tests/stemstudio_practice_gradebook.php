<?php
// Run the published randomized items through the student and teacher APIs.
if (PHP_SAPI!=='cli') exit(2);
function practiceFixtures(): array {
    $grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>true,'xHalf'=>8,'yHalf'=>6]);
    // The fixture has a separate image store. Run the packaged renderer
    // in its own process and save the bytes inside that isolated store.
    $p=proc_open([PHP_BINARY,'-r', 'require "includes/stemstudio.php"; require "includes/stemstudioconversion.php";'.
        'echo stemStudioRenderPng(json_decode($argv[1],true));',json_encode($grid)],
        [1=>['pipe','w']],$pipes,dirname(__DIR__));
    $bytes=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($p)!==0) throw new RuntimeException('Grid render failed');
    $id=stemStudioSaveImage($bytes);
    stemStudioRememberStudentRender(stemStudioStudentRenderKey($grid['id'],$grid['params'],$id));
    $items=[
        ['type'=>'essay','prompt'=>'Graph each line. Plot the y-intercept and one other point. y = 2x + 1',
            'diagram'=>['id'=>$id,'source'=>$grid['id'],'params'=>$grid['params'],'alt'=>'Blank grid']],
        ['type'=>'number','prompt'=>'Find the sum. 8 + 5 = ___','number'=>'13','tolerance'=>'0']
    ];
    foreach ($items as &$q) {
        $q+=['points'=>2,'worksheetImport'=>true];
        stemStudioOfferPractice($q);
        $q['approved']=true;
    }
    return stemStudioNormalizeDraft(['questions'=>$items])['questions'];
}
define('GRADEBOOK_FIXTURE_ITEMS','practiceFixtures');
require __DIR__.'/stemstudio_gradebook.php';
gradebookCheck((int)$DBH->query('SELECT count(*) FROM imas_questionset WHERE CAST(isrand AS INTEGER)=1')->fetchColumn()===2,'Lost randomized flag');
foreach ([200,201] as $learner) {
    $start=gradebookRequest('startassess',$learner,$learner);
    [$graph,$sum]=$start['questions'];
    gradebookCheck(!empty($graph['exact_completion']) && str_contains($graph['html'],'figureline_') &&
        str_contains(json_encode($graph['jsparams']),'figurelineStart'),'Missing interactive line');
    gradebookCheck(!preg_match('/Example points|lineVersions|numericVersions|figurelinecredit|listm|answerSeal/',json_encode($start)),
        'Private answer data in student payload');
    gradebookCheck(preg_match('/y = (\d+)x \+ (\d+)/',$graph['html'],$m) &&
        preg_match('/(\d+) \+ (\d+) = /',$sum['html'],$n),'Missing seeded questions');
    $a=(int)$m[1]; $b=(int)$m[2];
    $x=$a+$b<=6?1:-1;
    $wrong=$learner===201?1:0;
    $answers=[$x.','.($a*$x+$b+$wrong).';0,'.$b,(string)($n[1]+$n[2]+$wrong)];
    $reply=gradebookSubmit($learner,$answers);
    gradebookCheck(empty($reply['error']) && count($reply['questions'])===2,'Could not submit');
    foreach ($answers as $i=>$answer) {
        $teacher=gradebookRequest('gbloadquestionver',80,$learner,[],$i);
        gradebookCheck((float)$teacher['rawscore']===(float)(1-$wrong),'Wrong stored score');
        gradebookCheck($teacher['other_tries'][0][0]===$answer,'Lost student answer');
        gradebookCheck(!isset($reply['questions'][$i]['rawscore']),'Hidden score disclosed');
    }
}
echo "$checks published practice checks passed\n";
