<?php
// Written parts that answer a sentence's blanks, and a heading that names a
// shared picture, must not block a card. Synthetic text only.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/worksheetcompileguard.php';
$checks=0;
function expect(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
$essay=static fn($prompt)=>['type'=>'essay','prompt'=>$prompt,'points'=>0.5];
$repair=static fn($parts)=>stemStudioRepairSharedBlanks(['type'=>'multipart','worksheetImport'=>true,
    'prompt'=>'Rivers carry ___ to the ___.','parts'=>$parts]);
$named=$repair([$essay('First blank'),$essay('Second blank')]);
expect($named['item']['prompt']==='Rivers carry (blank) to the (blank).','named blanks');
expect($repair([$essay('Rivers carry ___'),$essay('to the ___.')])!==null,'quoted blanks');
expect($repair([$essay('First blank'),$essay('Why is this?')])===null,'one blank unclaimed');
expect($repair([$essay('Give the bounds: (___, ___)'),$essay('Explain.')])===null,'own blanks');
expect($repair([['type'=>'number','prompt'=>'First blank'],$essay('Second blank')])===null,'typed fields are left alone');
$depends=static fn($title,$prompt)=>stemStudioDependsOnProblem(['worksheetImport'=>true,'title'=>$title,'prompt'=>$prompt]);
expect(!$depends('Page 1 · 2',"Use this diagram for questions 1-4\nWhat is the radius?"),'shared picture');
expect($depends('Page 1 · 7',"Use this diagram for questions 1-4\nWhat is the radius?"),'outside the range');
expect($depends('Page 1 · 2',"Use this diagram for questions 1-4\nUse your answer to question 1."),'real dependency');
echo "$checks written blank and shared picture checks passed\n";

require_once __DIR__.'/../includes/worksheetnumberforms.php';
$find=['worksheetImport'=>true,'type'=>'number','number'=>'25','prompt'=>'Find the value of \(x\).'];
expect(stemStudioNumberFormToken($find,0,$find)==='studioform=name:x','a letter in math marks is still the letter asked for');
$wave=static fn($n)=>['type'=>'number','prompt'=>"Wave A: $n",'number'=>'1','points'=>0.5];
$chart=stemStudioChartCells("Wave | Length | Height\nA | ___ | ___",[$wave('Length'),$wave('Height')]);
expect($chart!==null && count($chart['cells'])===2,'a field may name its row by the first heading');
echo "number name and chart row checks passed\n";

$cell=static fn($n)=>['type'=>'number','prompt'=>"Row $n, Mass: ___",'number'=>'1','points'=>0.5];
$table="Name | Mass\nwater | ___\nwater | ___";
$kept=stemStudioRepairSharedBlanks(['type'=>'multipart','worksheetImport'=>true,'prompt'=>$table,'parts'=>[$cell(1),$cell(2)]]);
expect($kept!==null && substr_count($kept['item']['prompt'],'(blank)')===2,'a table keeps its shape');
expect(stemStudioRepairSharedBlanks(['type'=>'multipart','worksheetImport'=>true,'prompt'=>$table,'parts'=>[$cell(1),$cell(1)]])===null,
    'two parts for one gap leave the other unclaimed');
echo "table gap checks passed\n";

$at=static fn($n,$col)=>['type'=>'string','prompt'=>"2. Row $n, $col: ___",'blankanswer'=>'x','points'=>0.5];
$byRow=stemStudioChartCells("Name | Mass\n___ | ___",[$at(1,'Name'),$at(1,'Mass')]);
expect($byRow!==null && count($byRow['cells'])===2,'a row without a name is found by its number');
expect(stemStudioChartCells("Name | Mass\n___ | ___",[$at(2,'Name'),$at(1,'Mass')])===null,'a wrong row number matches nothing');
echo "numbered row checks passed\n";
