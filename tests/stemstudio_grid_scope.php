<?php
// Run php tests/stemstudio_grid_scope.php. A rectangle alone cannot tell
// whether every blank is a separate response, nor what it should be worth.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function scopeCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}

$add=[['Input','Other','Sum'],['1','2','___'],['2','4','___'],['5','6','___']];
$math=[['Input','Other','Sum','Product'],['1','2','___','___'],['2','4','___','___'],['5','6','___','___']];
$read=static function(string $directions,array $rows,string $style='empty') {
    $blanks=[];
    foreach ($rows as $r=>$row) foreach ($row as $c=>$cell) if ($cell==='___') $blanks[]=[$r,$c];
    return stemStudioGridTask(compact('directions','rows','style','blanks'));
};
$basic='1. Complete the table.';
foreach ([$basic,'5) Complete the addition table.','Fill in all of the missing values.',
    'Write one value in every empty cell.','Fill every blank cell in the table.',
    'Write one sum in each empty box in the table.','Fill in the missing entries in the table.',
    'Complete the table by adding the numbers in each row.','Complete the table. Fill in all missing values.',
    'Complete the table. Round each sum to the nearest integer.',
    'Complete the table. Use the rule: sum = input + other.',
    'Complete the table. Fill every empty cell with an integer.',
    'Complete the table. Write one answer in each empty cell.',
    'Enter the missing values in the table.'] as $direction) {
    $task=$read($direction,$add);
    scopeCheck($task && $task['total']===null,'clear direction held: '.$direction);
}
$fractions=[['Fraction','Decimal','Percent'],['2/5','___','___'],['___','0.2','___']];
scopeCheck((bool)$read('Complete the table with equivalent fractions, decimals, and percents.',$fractions),'fractional inputs');
$fractions[1][0]='2/0';
scopeCheck(!$read($basic,$fractions),'invalid denominator');
foreach (['Complete the table for y = 4x + 1.', 'Complete the table by converting each length to meters.',
    'Complete the table of area and perimeter for each square.', 'Complete the table. Use the given numbers.'] as $direction) {
    scopeCheck((bool)$read($direction,$math),'complete table operation '.$direction);
    scopeCheck(!$read($direction.' Skip the last row.',$math),'dropped condition '.$direction);
}
scopeCheck(!stemStudioGridPageTitle('Geometry / Addition',$basic.' Result'),'lost subject heading operation');
foreach (['[1 point]'=>1,'(2 marks)'=>2,'(3.00 pts.)'=>3,'(5 points) total.'=>5] as $credit=>$pts)
    scopeCheck(($read($basic.' '.$credit,$math)['total']??null)===$pts,'lost total: '.$credit);
foreach (['(2 points) per cell.','Each row (2 points).','(1 mark) x 6.','(3.5 points)','(2 pts]',
    '[6 points] [2 points]','(2 points) each','(5 points) plus a bonus.','(6 points) for the first 3 rows.',
    'Each row has 1 response.','Each box has 2 answers.','Each entry contains 2 parts.',
    'Each row has 2 credits.','1 pt per blank.','The bottom row is optional.','Ignore shaded boxes.',
    'Find the median.','Then state the largest result.','2: Name your favorite pair.',
    'Use the other table.','Give a reason for each answer.','The answers are 3, 6 and 11.',
    'Each answer is 7.','Worked solutions: 3 6 11.','Answers in order: 3, 6, 11.',
    'The second row is a worked example.','The final row is a demonstration.','Empty cells mean missing data.',
    'Fill each empty cell unless the input is even.','Check your work.','Write your answers on the lines.',
    'Write each missing value on the underscores.','Fill every blank. Fill in each empty cell.'] as $extra)
    scopeCheck(!$read($basic.' '.$extra,$math),'ignored modifier: '.$extra);
foreach (['Fill one missing value in each row of the table.','Fill in the Sum column of the table.',
    'Complete every other row of the table.','Complete the table for the first two rows.',
    'Fill cells in rows with an even input.','Complete the sentence about the table.',
    'Write the total for the table on the back.','Complete the first row of the table.',
    'Complete the table from memory if time permits.','Fill in only the missing sums in the table.',
    'Complete the table. Each row has 2 points.'] as $request)
    scopeCheck(!$read($request,$math),'assumed all cells for: '.$request);
$packing=[['Order','Jars','Full crates','Jars left over'],['A','45','___','___'],['B','65','___','___']];
scopeCheck((bool)$read($basic.' Each crate holds 24 jars.',$packing),'packing relation lost');
scopeCheck(!$read($basic.' Each case contains 2 items.',$packing),'unrelated condition accepted');
foreach (['line'=>'Write each missing value on its short line.','underscore'=>'Write your answers on the underscores.'] as $style=>$text) {
    scopeCheck((bool)$read($basic.' '.$text,$add,$style),'lost answer style '.$style);
    scopeCheck(!$read($basic.' '.$text.' Use lines and underscores.',$add,$style),'mixed answer styles');
}
foreach (['Teacher initials','Comments','Notes','Workspace','Score','Rough work','Sum:','SUM',
    'TA use','Reserved','Peer review','N/A','Grade','For marker','Sign here','For office','Rubric',
    'For staff use','Sum (extra credit)','Leave blank','Do not fill','Required?','Check','Unscored',
    'Answer key','Answer: 10','Solution','Sketch the sum','Date','Product (2 pts)','Product (optional)',
    'Area and perimeter','Name or formula','Mass (underline largest)','Area (pick any two)','Product (1pt)'] as $label) {
    $rows=$math;
    $rows[0][3]=$label;
    scopeCheck(!$read($basic,$rows),'unproved output column: '.$label);
}
foreach (['Skip','Extra credit','Leave blank','A 1pt','B 2pts','Do not enter','Not used','Teacher use',
    'Part 2','Optional','Example','No response','---','Sketch square','Circle top'] as $label) {
    $rows=[['Task','Input','Double'],['A','3','___'],[$label,'4','___'],['C','1','___']];
    scopeCheck(!$read($basic,$rows),'unproved row: '.$label);
}
$units=[['Distance (m)','Time (s)','Speed (m/s)'],['2','1','___'],['3','3','___']];
scopeCheck((bool)$read($basic.' Use speed = distance / time.',$units),'ordinary equation');
$units[0]=['Length (cm)','Length(cm)','Area (cm2)'];
scopeCheck(!$read($basic,$units),'ambiguous duplicates with spaces');
$worked=$add;
$worked[1][2]='3';
$rule=' The first row is a worked example.';
scopeCheck((bool)$read($basic.$rule,$worked) && !$read($basic.$rule,$add) &&
    !$read($basic.$rule.$rule,$worked) && !$read($basic.$rule.' The second row is a worked example.',$worked),
    'worked row inconsistent with blanks');
foreach ([['Other','Input','Product'],['First','Second','Product'],['Directions','Take away','Subtract'],
    ['2. Multiply','each pair','Products']] as $section) {
    $rows=$add;
    array_splice($rows,2,0,[$section]);
    scopeCheck(!$read($basic,$rows),'internal section heading accepted');
}
foreach (['Addition','Subtraction','Even Rows','Two Decimal Places','Teacher Key','Calculating area','Density'] as $title)
    scopeCheck(!stemStudioGridPageTitle($title,$basic.' Input Other Result'),'lost title '.$title);
foreach (['Practice','Math Practice','Algebra','Science worksheet','Reading a map','Measuring speed'] as $title)
    scopeCheck(stemStudioGridPageTitle($title,$basic.' Map distance Time Speed (m/s)'),'page title '.$title);

// A printed example in the middle remains a given on recovery. An omitted
// address cannot shift later keys across it, even on interruption.
$q=['worksheetImport'=>true,'sourcePage'=>1,'title'=>'Question 1','type'=>'essay','points'=>4,'sourceTablePoints'=>true,
    'prompt'=>"Complete the table.\nInput | Double\n2 | ___\n3 | 6\n4 | ___\n5 | ___"];
$grid=stemStudioSourceResponseTable($q['prompt']);
$request=['cellOrder'=>[[1,2],[3,2],[4,2]]];
foreach ([false,true] as $complete) {
    $item=$q;
    $reply=[[4,2,'10'],[1,2,'4']];
    if ($complete) $reply[]=[3,2,'8'];
    stemStudioApplyCellKeys($item,$request,json_encode($reply));
    scopeCheck(($item['tableCells']??null)===['4',$complete?'8':'?','10'],'wrong checkpoint addresses');
    $draft=['questions'=>[$item]];
    $restored=stemStudioGridRecovery($draft,$grid);
    if ($complete) {
        scopeCheck($restored===$draft,'complete writer answer changed before verification');
        continue;
    }
    $card=$restored['questions'][0];
    scopeCheck($card['type']==='table' && $card['points']===4 && $card['table']['rows'][2]===['3','6'] &&
        empty($card['verified']) && !isset($card['answerSeal']),'printed example turned into a response');
    foreach ([1=>'4',3=>'',4=>'10'] as $r=>$answer)
        scopeCheck($card['table']['rows'][$r][1]['answer']===$answer,'moved key across a worked example');
    $draft['questions'][0]['referenceKey']='Edited privately.';
    scopeCheck(stemStudioGridRecovery($draft,$grid)===$draft,'overwrote an edited reference');
}
echo "$checks whole-task, address and credit checks passed\n";
