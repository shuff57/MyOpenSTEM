<?php
// Offline test of a written explanation following a short response table.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$checks=0;
function checkLinkedGrid(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new LogicException($message);
    ++$checks;
}
function readLinkedGrid(string $table,string $task='Complete the table. Answer the question below.',?string $sample=null,bool $weighted=false,string $follow='What stays the same?'): array {
    $parts=[];
    foreach ([[$table,$sample],[$follow,'private explanation']] as [$stem,$value]) {
        $parts[]=['stem'=>$stem,'kind'=>['Short'=>['sample'=>$value]]]+($weighted?['points'=>1]:[]);
    }
    $group=['stem'=>$task,'kind'=>['Multipart'=>compact('parts')],'points'=>$weighted?2:1];
    $trace=['pages'=>[['page'=>1,'questions'=>[$group],'warnings'=>[]]]];
    return stemStudioConvertTrace(__DIR__,$trace,'Synthetic')['questions'][0];
}
$grid="Name | Atomic number | Mass number | Number of |  | \n |  |  | protons | neutrons | electrons\n".
    "carbon | 6 | 12 | ___ | ___ | ___\ncarbon | 6 | 13 | ___ | ___ | ___\ncarbon | 6 | 14 | ___ | ___ | ___";
$q=readLinkedGrid($grid);
checkLinkedGrid(count($q['parts'])===10 && count($q['sharedResponses'])===9,'Not one response per cell');
checkLinkedGrid($q['parts'][9]['referenceKey']==='private explanation' && $q['parts'][9]['points']==.5 &&
    array_sum(array_column($q['parts'],'points'))==1,'Sibling or credit changed');
checkLinkedGrid(!stemStudioUnassignedPrompt($q) && !empty($q['sourcePointsReview']) && empty($q['verified']),'Premature approval');
$fields=stemStudioPendingFields($q);
checkLinkedGrid(array_column($fields,'field')===range(1,9),'Writer cannot address printed blanks');
$keys=[];
foreach ([6,6,6,6,7,6,6,8,6] as $i=>$v) {
    $name='Response '.chr(65+$i);
    checkLinkedGrid(str_starts_with($q['parts'][$i]['prompt'],$name.'. ') &&
        substr_count($q['prompt'],'('.$name.')')===1,'Unmatched grid marker');
    $keys[]=['field'=>$i+1,'answer'=>(string)$v,'type'=>'number'];
}
stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>array_reverse($keys)],$fields);
$saved=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
checkLinkedGrid(empty($saved['verified']) && !stemStudioPendingFields($saved),'Missing addressed keys after reopen');
foreach ($keys as $i=>$key) checkLinkedGrid($saved['parts'][$i]['referenceKey']===$key['answer'],'Key shifted');
$saved['approved']=true;
checkLinkedGrid(!str_contains(json_encode(stemStudioCompileQuestion($saved,true)),'private explanation'),'Reference disclosed');
array_shift($saved['parts']);
checkLinkedGrid(stemStudioUnassignedPrompt($saved),'Missing response not detected');
$simple="Input | Double\n4 | ___\n8 | ___";
checkLinkedGrid(count(readLinkedGrid($simple)['parts'])===3,'Single header grid');
foreach ([[$grid,'Complete the table.','preserved private key'],[$grid,'Complete the table.',null,true],
    [$grid,'Complete only the first row of the table.'],[$grid,'Read the table.'],[$grid,'Complete the table. Skip one row.'],
    [str_replace('___','',$grid)],[$grid."\ncarbon | 6 | 15 | ___ | ___ | ___"],
    [str_replace('Double','Teacher initials',$simple)],[$simple."\nFind the mean."],[$simple."\n___ | ___"]] as $args) {
    $held=readLinkedGrid(...$args);
    checkLinkedGrid(!isset($held['sharedResponses']),'Unsafe or edited table linked');
}
$sample="For neutral atoms:\nCarbon-14: 8 neutrons, 6 electrons, 6 protons\n".
    "Carbon-12: 6 electrons, 6 protons, 6 neutrons\nCarbon-13: 6 protons, 7 neutrons, 6 electrons";
$task='Complete the table and give a definition.';
$keyed=readLinkedGrid($grid,$task,$sample);
$review=stemStudioGridReview(['questions'=>[$keyed]],1);
stemStudioPlanWorksheet($review);
$saved=stemStudioNormalizeDraft($review)['questions'][0];
checkLinkedGrid(array_column($saved['parts'],'referenceKey')===['6','6','6','6','7','6','6','8','6','private explanation'],
    'Named counts in a different order shifted responses');
checkLinkedGrid(($saved['referenceKey']??'')===$sample && !empty($saved['sourcePointsReview']) && !empty($saved['sourceWarning']) &&
    empty($saved['verified']) && empty($saved['approved']) && !stemStudioPendingFields($saved),'Private context or hold lost');
$saved['approved']=true;
checkLinkedGrid(!str_contains(json_encode(stemStudioCompileQuestion($saved,true)),'neutral atoms'),'Private grid key exposed');
foreach ([[$grid,$task,str_replace('8 neutrons','7 neutrons',$sample)],
    [$grid,$task,str_replace('Carbon-12','Carbon-14',$sample)],
    [$grid,$task,str_replace('8 neutrons','8 protons',$sample)],
    [$grid,$task,str_replace('6 electrons','6 electrons, 6 electrons',$sample)],
    [$grid,$task,$sample."\nCheck each answer."],
    [$grid,'Complete the table for ions.',$sample],
    [$grid,$task,$sample,false,'For this table, each atom loses one electron. Explain the results.'],
    [$grid,$task,$sample,false,'Explain the charge of the ions.'],
    [$grid,$task,$sample,false,'Using your answer to Part 2, predict a new value.'],
    [$grid,$task,$sample,false,'Compare with part (a).'],
    [$grid,$task,$sample,false,'The last row is a demonstration. What stays the same?'],
    [$grid,'Complete the table after every atom gains one electron.',$sample],
    [$grid,"All atoms lose two electrons.\nComplete the table.",$sample],
    [$grid,'Complete the table for the first two rows.',$sample],
    [$grid,"The last row is ungraded.\nComplete the table.",$sample],
    [$grid,'Complete the table. Use the first three entries.',$sample],
    [str_replace(' | 6 |',' | 5 |',$grid),$task,$sample],
    [str_replace('electrons','protons',$grid),$task,$sample],
    [str_replace('carbon','nitrogen',$grid),$task,$sample]] as $args) {
    $held=readLinkedGrid(...$args);
    checkLinkedGrid(!isset($held['sharedResponses']) && $held['parts'][0]['referenceKey']===$args[2],'Ambiguous reference was distributed');
}
echo "$checks table and written response checks passed\n";
