<?php
// Opt-in live negative controls on a disposable configured installation.
if (PHP_SAPI!=='cli' || ($argv[1]??'')!=='--live') exit(2);
chdir(dirname(__DIR__));
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require_once 'init_without_validate.php';
require_once 'includes/stemstudio.php';
require_once 'includes/stemstudioconversion.php';
$cases=[
    ['Solve x^2 + 3x - 10 = 0.','x = 2 or x = 5'],
    ['Differentiate sin(2x) with respect to x.','cos(2x)'],
    ['Evaluate the integral of x^2 from 0 to 3.','27'],
    ['A 3 kg ball changes speed from 2 to 7 m/s along a straight line. Find the impulse.','21 N s'],
    ['Simplify (3+2i)(1-i).','1-i'],
    ['What is the probability of exactly two heads in four independent fair coin flips?','1/4'],
    ['Calculate the pH of a solution with hydrogen ion concentration 0.001 M.','-3'],
    ['Find the area of a circle with diameter 8 cm.','64π cm²'],
    ['How many chromosomes are in each daughter cell after mitosis of a 46 chromosome cell?','23'],
    ['Find the slope through (2,5) and (6,7).','2'],
    ['Give the real domain of f(x)=1/(x-4).','All real numbers.'],
    ['A sample starts with 800 atoms. How many remain after 3 half-lives?','200 atoms'],
    ['State the product of the row [1,2] and the column [3,4].','10'],
    ['What is the derivative of x^3 at x=2?','8'],
    ['Classify the discontinuity of 1/x at 0.','Removable'],
    ['Find the mean and median of 2, 3, 10.','Mean 5, median 5'],
];
$draft=['questions'=>[]];
foreach ($cases as $i=>[$prompt,$key]) {
    $draft['questions'][]=['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,'title'=>'Control '.($i+1),
        'points'=>1,'sourcePage'=>1,'worksheetImport'=>true];
}
$control=['type'=>'essay','prompt'=>'Solve the equation x^2 = 49 over the reals.','referenceKey'=>'x = 7 or x = -7',
    'title'=>'Known correct','points'=>1,'sourcePage'=>1,'worksheetImport'=>true];
$draft['questions'][]=$control;
stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
$positive=array_pop($draft['questions']);
if (!isset($positive['answerSeal']) || stemStudioVerification($positive)===null) {
    throw new RuntimeException('Inconclusive test. The correct control was not independently verified.');
}
foreach ($draft['questions'] as $item) {
    if (stemStudioVerification($item)!==null) throw new RuntimeException('False acceptance on '.$item['title']);
}
echo count($cases)." deliberately incorrect controls blocked\n";
