<?php
// A shuffled assessment and a question copied to a library have no stable
// worksheet numbering. Normalization and direct compilation must agree.
define('SIM_NAME','plantcell');
require 'tests/sim_engine.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioauthor.php';

$cases=[
    'Using your answer from question 1, double it.'=>true,
    "Graph the data from\nQUESTION\u{00a0}#4b."=>true,
    'Use the answer to question 9.'=>true,
    'As in exercise 4, find x.'=>true,
    'The same box is problem #3 is sitting still.'=>true,
    'Take your previous result and divide by two.'=>true,
    'Given your answer to #14, what is the mass?'=>true,
    'The previous question uses this soil sample.'=>true,
    'Use the diagram from problems 2 and 3.'=>true,
    'Based on question 1a, what changes?'=>true,
    'Find the value of y in Problem 23.'=>true,
    'Using your answer to Q2, determine its square.'=>true,
    'Compare the result you obtained in Q. 3b with your estimate.'=>true,
    'Use the last problem to answer this question.'=>true,
    'Refer back to Q4 to name the species.'=>true,
    'Use the question above to estimate the height.'=>true,
    'Estimate the speed from problem No. 4.'=>true,
    'Explain the solution you found in #7.'=>true,
    'Divide the answer from question number 6 by three.'=>true,
    'Repeat Q 3 with a speed of 5 m/s.'=>true,
    'Use your calculations from exercise 9.'=>true,
    "Context from exercise 1 (for reference only)\nA sample has mass 4 g.\n\nQuestion\nUse your answer in question 1."=>true,
    "Context from exercise 1 (for reference only)\nA sample has mass 4 g.\n\nQuestion\nIn the context above, what is twice its mass?"=>false,
    'Problem 4. Add the same number to both sides.'=>false,
    'Exercise 3a. Find x.'=>false,
    'Use Figure 2 to describe the next phase.'=>false,
    'Name structure #2 and use the table above.'=>false,
    'Use the answer to part 1 and calculate the ratio.'=>false,
    'Use the markings in Diagram 2. Respond to the following question.'=>false,
    'What was the previous mass of sample 4?'=>false,
    'Use Q2 = 50 kJ and Q1 = 80 kJ to calculate efficiency.'=>false,
    'In Q2 sales grew by 12%. Find the final sales.'=>false,
    'Compute the value of q2 for the second charge.'=>false,
    'Label the last point on the graph.'=>false,
    'Use the graph above to answer this question.'=>false,
    'Use the answer to part 2 below.'=>false,
    'If Q2 represents the median, find Q2.'=>false,
    'The previous day had 4 hours of sun.'=>false,
    'Use 2 as your starting value.'=>false
];
if (($argv[1]??'')==='--examples') {
    echo json_encode($cases,JSON_THROW_ON_ERROR);
    exit;
}
$checks=0;
function referenceCheck(bool $condition,string $context):void {
    global $checks;
    ++$checks;
    if (!$condition) throw new RuntimeException($context);
}
$origin=['title'=>'Source','points'=>1,'type'=>'number','prompt'=>'How much is 12 divided by 2?',
    'number'=>'6','tolerance'=>'0','worksheetImport'=>true,'approved'=>true];
foreach ($cases as $prompt=>$blocked) {
    $test=['prompt'=>$prompt]+$origin;
    referenceCheck(stemStudioDependsOnProblem($test)===$blocked,$prompt);
    referenceCheck(!stemStudioDependsOnProblem(['worksheetImport'=>false]+$test),'Manually authored');
    $parent=['worksheetImport'=>true,'type'=>'multipart','parts'=>[['prompt'=>'Name the curve.'],['prompt'=>$prompt]]];
    referenceCheck(stemStudioDependsOnProblem($parent)===$blocked,'Part of '.$prompt);
}
$prompt='Using your answer from question 1, double it.';
$second=['title'=>'Dependent','number'=>'12','prompt'=>$prompt,'sourceWarning'=>'Check the diagram.',
    'answerVerified'=>true,'verified'=>true,'answerCheck'=>'blind','answerSeal'=>str_repeat('0',64),
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]]+$origin;
$multi=['title'=>'Parts','points'=>2,'type'=>'multipart','prompt'=>'Solve both.',
    'parts'=>[['type'=>'number','prompt'=>'What is 2 times 3?','points'=>1,'number'=>'6'],
        ['type'=>'number','prompt'=>$prompt,'points'=>1,'number'=>'12']]]+$second;
foreach ([[$origin,$second],[$second,$origin],[$second],[$multi]] as $rows) {
    $draft=stemStudioNormalizeDraft(['questions'=>$rows]);
    referenceCheck(stemStudioNormalizeDraft($draft)===$draft,'Reopening duplicated the reference warning');
    $results=stemStudioCheckDraft($DBH,$draft,true);
    foreach ($draft['questions'] as $i=>$item) {
        if ($item['title']==='Source') {
            referenceCheck(!empty($item['approved']) && !isset($results[$i]['error']),'Unrelated question was held');
            continue;
        }
        referenceCheck(!$item['approved'] && !$item['verified'] && !$item['answerVerified'],'Stale approval');
        foreach (['answerSeal','sourceCheck','answerCheck'] as $key)
            referenceCheck(!isset($item[$key]),'Stale '.$key);
        referenceCheck(str_contains($item['sourceWarning'],'Check the diagram.'),'Another source warning was lost');
        referenceCheck(str_contains($results[$i]['error']??'','different order'),'Missing actionable feedback');
        try {
            stemStudioCompileQuestion($rows[$i],true);
            throw new RuntimeException('Approval overrode a missing dependency');
        } catch (InvalidArgumentException $error) {
            referenceCheck(str_contains($error->getMessage(),'different order'),'Wrong error');
        }
        $standalone='A pack contains 6 counters. How many counters are in two packs?';
        if ($item['type']==='multipart') $item['parts'][1]['prompt']=$standalone;
        else $item['prompt']=$standalone;
        $fixed=stemStudioNormalizeDraft(['questions'=>[$item]]);
        referenceCheck($fixed['questions'][0]['sourceWarning']==='Check the diagram.','Replace only the resolved warning');
        referenceCheck(!$fixed['questions'][0]['approved'],'Fix needs new teacher approval');
        $fixed['questions'][0]['approved']=true;
        $check=stemStudioCheckDraft($DBH,$fixed,true)[0];
        referenceCheck(!isset($check['error']) && $check['scoredParts']===$item['points'],'Native render after repair');
    }
}
echo "$checks standalone question and cross-reference checks passed\n";
