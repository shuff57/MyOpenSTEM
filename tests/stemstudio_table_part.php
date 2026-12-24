<?php
// Offline synthetic checks of native cells for a table that opens a larger
// exercise, and of long-table cards around unresolved keys.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$stemStudioLiveScoring=false;
$stemCellMeaningTestJudge=static fn()=>null;
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function partCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}
function partCredit(array $q,array $answers): array {
    global $DBH;
    $q['approved']=true;
    $in=[];
    foreach (array_values($answers) as $i=>$v) $in['qn'.(1000+$i)]=$v;
    return array_column(stemStudioTrial($DBH,$q,$in,true)['parts'],'credit');
}
// Correct answers earn every cell. Blank, wrong and rotated entries earn none
// of the cells whose value differs.
function partScores(array $q,array $keys): void {
    partCheck(partCredit($q,$keys)==array_fill(0,count($keys),1),'Correct keys rejected');
    partCheck(!array_filter(partCredit($q,array_fill(0,count($keys),''))),'Blank earned credit');
    partCheck(!array_filter(partCredit($q,array_fill(0,count($keys),'999'))),'Wrong value earned credit');
    $moved=array_merge(array_slice($keys,1),[$keys[0]]);
    $credit=partCredit($q,$moved);
    foreach ($keys as $i=>$key) partCheck(!empty($credit[$i])===($moved[$i]===$key),'Swapped cell scored '.$i);
}

$grid="Name | Atomic number | Mass number | Number of |  | \n |  |  | protons | neutrons | electrons\n".
    "carbon | 6 | 12 | ___ | ___ | ___\ncarbon | 6 | 13 | ___ | ___ | ___\ncarbon | 6 | 14 | ___ | ___ | ___";
$reference="For neutral atoms:\nCarbon-12: 6 protons, 6 neutrons, 6 electrons\n".
    "Carbon-13: 6 protons, 7 neutrons, 6 electrons\nCarbon-14: 6 protons, 8 neutrons, 6 electrons";
$keys=['6','6','6','6','7','6','6','8','6'];
$definition=['type'=>'essay','prompt'=>'What are isotopes?','points'=>0.5,'referenceKey'=>'Same protons, different neutrons.'];
$raw=['type'=>'multipart','worksheetImport'=>true,'title'=>'Page 1 · 3','points'=>1,'sourcePage'=>1,
    'prompt'=>'Complete the table and the sentences below about isotopes of carbon.',
    'parts'=>[['type'=>'essay','prompt'=>$grid,'points'=>0.5,'referenceKey'=>$reference],$definition],
    'verified'=>false,'answerVerified'=>false];

function partSplit(array $q): array {
    $draft=['questions'=>[$q]];
    stemStudioApplyTableKeys($draft);
    return $draft['questions'];
}
$out=partSplit($raw);
partCheck(count($out)===2 && $out[0]['type']==='table' && $out[1]['type']==='essay','Table did not get its own card');
[$table,$written]=$out;
partCheck(count(stemStudioTableAnswerCells($table))===9 && $table['points']===9 && $written['points']===1,'Cells or points');
partCheck($written['prompt']===$definition['prompt'] && $written['referenceKey']===$definition['referenceKey'],'Written task changed');
partCheck(empty($table['verified']) && empty($table['answerVerified']) && empty($table['approved']) &&
    !isset($table['answerSeal']) && !isset($table['referenceKey']) && !isset($table['parts']),'Gained trust');
partCheck(str_contains($table['sourceWarning'],'assumes neutral atoms') &&
    str_contains($table['sourceWarning'],'changes from 1 to 10'),'Teacher is not told');
partScores($table,$keys);
$again=['questions'=>$out];
stemStudioApplyTableKeys($again);
partCheck($again['questions']===$out,'Second pass changed the draft');
$saved=stemStudioNormalizeDraft(['questions'=>$out])['questions'];
partCheck($saved[0]['table']===$table['table'] && empty($saved[0]['approved']),'Reload changed the table');

// The fresh trace names every cell first. The same native card must result,
// whether the writer later turned a field into a typed number or not.
$nodes=[];
foreach ([[$grid,$reference],['What are isotopes?','Same protons, different neutrons.']] as [$stem,$value])
    $nodes[]=['stem'=>$stem,'kind'=>['Short'=>['sample'=>$value]]];
$group=['stem'=>$raw['prompt'],'kind'=>['Multipart'=>['parts'=>$nodes]],'points'=>1];
$fresh=stemStudioConvertTrace(__DIR__,['pages'=>[['page'=>1,'questions'=>[$group],'warnings'=>[]]]],'Synthetic')['questions'][0];
partCheck(count($fresh['sharedResponses']??[])===9,'Expected the named shared form');
foreach ([false,true] as $typed) {
    $q=$fresh;
    if ($typed) $q['parts'][0]=['type'=>'number','prompt'=>$q['parts'][0]['prompt'],'points'=>$q['parts'][0]['points'],'number'=>'6'];
    $out=partSplit($q);
    partCheck(count($out)===2 && $out[0]['type']==='table' && $out[1]['type']==='essay','Fresh shape not converted');
    partCheck($out[0]['prompt']===$raw['prompt'] && !isset($out[0]['sharedResponses']) && empty($out[0]['verified']),'Directions or trust');
    partScores($out[0],$keys);
}

// A table with a pipe reference needs no atomic reading.
$general=$raw;
$general['prompt']='Complete the table.';
$general['parts'][0]=['type'=>'essay','points'=>0.5,'prompt'=>"Input | Double\n4 | ___\n8 | ___",
    'referenceKey'=>"Input | Double\n4 | 8\n8 | 16"];
$out=partSplit($general);
partCheck(count($out)===2 && $out[0]['type']==='table','Keyed table not converted');
partScores($out[0],['8','16']);

// Anything ambiguous, edited or dependent keeps its original form.
$cases=[
    'approved'=>['approved'=>true],
    'picture'=>['diagram'=>['id'=>'x']],
    'pinned'=>['pin'=>true],
    'ions'=>['prompt'=>'Complete the table.'."\n".'These are ions.'],
    'condition'=>['prompt'=>'Complete only the first row of the table.'],
];
foreach ($cases as $name=>$change) partCheck(partSplit($change+$raw)===[$change+$raw],'Converted '.$name);
foreach ([
    'wrong count'=>[0,'referenceKey',str_replace('8 neutrons','7 neutrons',$reference)],
    'missing row'=>[0,'referenceKey',preg_replace('/\nCarbon-14.*$/','',$reference)],
    'no key'=>[0,'referenceKey',''],
    'dependent'=>[1,'prompt','Use your table to explain what an isotope is.'],
] as $name=>[$i,$field,$value]) {
    $q=$raw;
    $q['parts'][$i][$field]=$value;
    partCheck(partSplit($q)[0]['type']!=='table' && count(partSplit($q))===1,'Converted '.$name);
}
// A later task that may depend on the table stays with it, in both shapes.
foreach (['What stays the same?','Which isotope has the most neutrons?','What pattern do you notice?',
    'What is the difference?','What is constant?','What are these?','Define the pattern.'] as $follow) {
    $q=$raw;
    $q['parts'][1]['prompt']=$follow;
    partCheck(partSplit($q)===[$q] || count(partSplit($q))===1,'Orphaned raw: '.$follow);
    $q=$fresh;
    $q['parts'][9]['prompt']=$follow;
    partCheck(count(partSplit($q))===1,'Orphaned fresh: '.$follow);
}
foreach (['What is an isotope?','b) Define the term isotope.','What is meant by an isotope?'] as $follow) {
    $q=$raw;
    $q['parts'][1]['prompt']=$follow;
    partCheck(count(partSplit($q))===2,'Kept a definition: '.$follow);
}
// A typed decimal field is exact. A table cell would widen it.
$q=$fresh;
$q['parts'][0]=['type'=>'number','prompt'=>$q['parts'][0]['prompt'],'points'=>$q['parts'][0]['points'],'number'=>'1.59'];
partCheck(count(partSplit($q))===1,'Widened a decimal key');
foreach (['moved'=>'Response B. Row 1, Number of protons','edited'=>'Count the protons.'] as $name=>$prompt) {
    $q=$fresh;
    $q['parts'][0]['prompt']=$prompt;
    partCheck(count(partSplit($q))===1,'Converted '.$name);
}
$q=$fresh;
$q['parts'][3]['referenceKey']='';
partCheck(count(partSplit($q))===1,'Converted a missing fresh key');
$linked=['questions'=>[$raw],'sourceLinks'=>[]];
stemStudioApplyTableKeys($linked);
partCheck(count($linked['questions'])===1,'Shifted linked question positions');

// A long table ends a card before its unresolved rows when no card is added.
function partLong(int $rows,array $unknown): array {
    $head='Sample | A | B | C | D';
    $lines=[$head];
    $cells=[];
    for ($r=1;$r<=$rows;$r++) {
        $lines[]="Item $r | ___ | ___ | ___ | ___";
        for ($c=1;$c<=4;$c++) $cells[]=in_array($r,$unknown,true) && $c===1 ? '?' : (string)($r*10+$c);
    }
    $q=['type'=>'essay','worksheetImport'=>true,'title'=>'Long','points'=>1,'prompt'=>"Complete the table.\n".implode("\n",$lines)];
    $t=stemStudioSourceResponseTable($q['prompt']);
    $q['tableCells']=$cells;
    $q['referenceKey']=stemStudioTableReference($t,$cells);
    return stemStudioTableBlocks($q);
}
$blocks=partLong(25,[18,19]);
partCheck(array_column(array_column(array_column($blocks,'table'),'sourceRows'),'first')===[1,18],'Complete rows stayed blocked');
partCheck(!str_contains($blocks[0]['sourceWarning'],'Fill every empty') &&
    str_contains($blocks[1]['sourceWarning'],'Fill every empty'),'Blank notice on the wrong card');
partScores($blocks[0],array_column(stemStudioTableAnswerCells($blocks[0]),'answer'));
try {
    stemStudioCompileQuestion(['approved'=>true]+$blocks[1],true);
    partCheck(false,'Unresolved card compiled');
} catch (InvalidArgumentException $e) { partCheck(true,'Held'); }
partCheck(array_sum(array_column($blocks,'points'))===100,'Lost points');
// Moving the boundary must not add a third card, or split a short table.
partCheck(array_column(array_column(array_column(partLong(40,[5]),'table'),'sourceRows'),'first')===[1,21],'Added a card');
partCheck(count(partLong(10,[8]))===1,'Split a small table');
echo "Table part and card boundary checks passed ($checks checks)\n";
