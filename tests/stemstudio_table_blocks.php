<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function blockAssert(bool $pass,string $why): void {
    global $checks;
    $checks++;
    if (!$pass) throw new LogicException($why);
}
$head='Sample | First | Second | Third | Fourth | Fifth';
$rows=[$head,'Demo | A | B | C | D | E'];
$reference=[$head,$rows[1]];
$answers=[];
for ($r=1;$r<=20;$r++) {
    $rows[]="Task $r | ___ | ___ | ___ | ___ | ___";
    $values=array_map(fn($c)=>(string)($r*10+$c),range(1,5));
    $reference[]="Task $r | ".implode(' | ',$values);
    array_push($answers,...$values);
}
$q=['type'=>'essay','worksheetImport'=>true,'sourcePage'=>3,'title'=>'Page 3 · Task',
    'points'=>1,'prompt'=>"Complete the table.\n".implode("\n",$rows),'referenceKey'=>implode("\n",$reference),
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('7',64)]];
stemStudioRecordCheck($q,'blind');
$table=stemStudioSourceResponseTable($q['prompt']);
blockAssert(count($table['blanks'])===100 && stemStudioPromptTable($q['prompt'])===null,'Native limit must stay at 80');
$plan=stemStudioResponsePlan($q);
blockAssert($plan[0]===['field'=>1,'kind'=>'cell','row'=>2,'column'=>2] &&
    end($plan)===['field'=>100,'kind'=>'cell','row'=>21,'column'=>6],'Original coordinates');
$request=stemStudioKeyRequest($q,4);
blockAssert($request['index']===4 && $request['tableBlanks']===100 && $request['cellOrder'][99]===[21,6] &&
    !isset($request['referenceKey']),'Bounded table request');
$reordered=$reference;
$reordered=array_merge(array_slice($reference,0,2),array_reverse(array_slice($reference,2)));
blockAssert(stemStudioGridReference($table,implode("\n",$reordered))===$answers,'Cannot match by row number alone');
$writer=$q;
$writer['tableCells']=$answers;
$writer['referenceKey']=stemStudioTableReference($table,$answers);
foreach ([$q,$writer] as $index=>$source) {
    $draft=['questions'=>[$source]];
    if ($index) stemStudioApplyTableKeys($draft); // Live path, before finishTables.
    else $draft=stemStudioRecoverWorksheetFields($draft);
    $blocks=$draft['questions'];
    blockAssert(count($blocks)===2 && array_column($blocks,'points')===[80,20],'Split at row boundaries');
    foreach ($blocks as $block) {
        $warning=$block['sourceWarning'];
        blockAssert(str_contains($warning,'No worksheet total was confirmed.') &&
            str_contains($warning,'one point per answer cell the draft total changes from 1 to 100.') &&
            str_contains($warning,'This question is worth '.$block['points'].'.') &&
            !str_contains($warning,'Original total 1.'),'Unconfirmed draft default reported as printed credit');
    }
    $collected=$coords=[];
    foreach ($blocks as $block) {
        blockAssert(!isset($block['referenceKey']) && !isset($block['tableCells']) && !isset($block['answerSeal']) &&
            !isset($block['sourceCheck']) && !$block['verified'] && !empty($block['sourceWarning']),'Stale key or check');
        blockAssert($block['table']['rows'][0]===$table['rows'][0] && $block['table']['rows'][1]===$table['rows'][1],'Worked example lost');
        foreach (stemStudioResponsePlan($block) as $address) $coords[]=[$address['row'],$address['column']];
        array_push($collected,...array_column(stemStudioTableAnswerCells($block),'answer'));
    }
    blockAssert($coords===$request['cellOrder'] && $collected===$answers,'Shifted or lost cell');
    blockAssert(stemStudioRecoverWorksheetFields($draft)===$draft,'Reopened block changed');
    blockAssert($blocks[1]['table']['sourceRows']===['first'=>18,'last'=>21,'examples'=>1],'Printed row range');
    foreach ([[3,[2,1]],[4,[3,1]],[13,[10,3]],[100,[80,20]],[9998,[7998,2000]]] as [$total,$expected]) {
        $weighted=stemStudioTableBlocks(['points'=>$total]+$source);
        blockAssert(array_column($weighted,'points')===$expected &&
            array_column($weighted,'table')===array_column($blocks,'table'),'Original points or response cells changed');
        blockAssert(!array_filter(array_column($weighted,'verified')) &&
            !str_contains($weighted[0]['sourceWarning'],'No worksheet total') &&
            str_contains($weighted[1]['sourceWarning'],'original total of '.$total.' '),'Missing split notice or review');
    }
    $one=stemStudioTableBlocks(['sourceTablePoints'=>true]+$source);
    blockAssert(array_column($one,'points')===[1,1] &&
        !str_contains($one[0]['sourceWarning'],'No worksheet total') &&
        str_contains($one[0]['sourceWarning'],'Original total 1.') &&
        str_contains($one[1]['sourceWarning'],'new total is 2.'),'Explicit one-point source must use the warned minimum');
}
blockAssert(stemStudioTableBlockPoints([80,80,1],16)===[8,7,1],'Tie order with a one-cell tail');
blockAssert(stemStudioTableBlockPoints([1,1,80,1],5)===[1,1,2,1],'Multiple minimum shares');
foreach (['title','given','duplicate','missing','extra','explanation','shift','mixed','protected','edited','points','approved'] as $case) {
    $item=$q;
    $r=$reference;
    if ($case==='title') $r[0]=str_replace('First','Third',$r[0]);
    if ($case==='given') $r[2]=str_replace('Task 1','Task 50',$r[2]);
    if ($case==='duplicate') $r[3]=$r[2];
    if ($case==='missing') array_pop($r);
    if ($case==='extra') $r[]=$r[2];
    if ($case==='explanation') $r[]='Pick either of the following rows.';
    if ($case==='shift') $r[4].=' | one more';
    if ($case==='mixed') $item['prompt'].="\nOther exercise | ___";
    if ($case==='protected') $item['qid']=8;
    if ($case==='points') $item['points']=0.25;
    if ($case==='approved') $item['approved']=true;
    $item['referenceKey']=implode("\n",$r);
    if ($case==='edited') {
        $item=$writer;
        $item['tableCells'][25]='different';
    }
    blockAssert(stemStudioTableBlocks($item)===null,'Unsafe grid accepted '.$case);
}
$extra=['type'=>'essay','prompt'=>'Describe the pattern.','points'=>1];
$capped=['questions'=>[$q,...array_fill(0,99,$extra)]];
$unchanged=$capped;
stemStudioExpandTableBlocks($capped);
blockAssert($unchanged===$capped,'100-question cap truncated a draft');
$partial=$writer;
$partial['tableCells'][80]='?';
$partial['referenceKey']=stemStudioTableReference($table,$partial['tableCells']);
$incomplete=stemStudioTableBlocks($partial);
blockAssert($incomplete[1]['table']['rows'][2][1]===['answer'=>''],'Indeterminate grade leaked');
try {
    stemStudioTableAnswerCells($incomplete[1]);
    blockAssert(false,'Unresolved cell accepted for compilation');
} catch (InvalidArgumentException $e) { blockAssert(true,'Empty grade held'); }
unset($partial['tableCells'],$partial['referenceKey']);
$empty=stemStudioTableBlocks($partial);
blockAssert(count($empty)===2 && $empty[0]['table']['rows'][2][2]===['answer'=>''],'Preserve the structure on writer failure');
$directions='Use the periodic table to complete the chart.';
$label='Element | Symbol | Atomic number | Mass number | Protons | Neutrons | Electrons';
$chem=['prompt'=>"$directions\n$label\nNeon | ___ | ___ | ___ | ___ | ___ | ___\nHelium | ___ | ___ | ___ | ___ | ___ | ___",
    'referenceKey'=>"$label\nHelium | He | 2 | ? | 2 | ? | 2\nNeon | Ne | 10 | ? | 10 | ? | 10"]+$q;
$cards=stemStudioTableBlocks($chem);
blockAssert(count($cards)===1 && $cards[0]['table']['roundedDirections']===$directions,'Small grid mapping');
foreach ([1,3,24] as $value) {
    $one=stemStudioTableBlocks(['points'=>$value,'sourceTablePoints'=>true]+$chem);
    blockAssert(array_column($one,'points')===[$value] && $one[0]['table']===$cards[0]['table'],
        'An incomplete single table must preserve its explicit total');
}
$grid=$cards[0]['table'];
blockAssert($grid['rows']===$grid['roundedSource'] && $grid['rows'][1][3]===['answer'=>'','roundedSuggestion'=>'20'] &&
    $grid['rows'][2][5]===['answer'=>'','roundedSuggestion'=>'2'],'Optional mass estimates');
foreach (['Use ions.','Do not round.','Use the isotope given.','Round to the nearest tenth.','Use two significant figures.'] as $instruction) {
    $case=$chem;
    $case['prompt']=$instruction.' '.$case['prompt'];
    $cards=stemStudioTableBlocks($case);
    blockAssert(!isset($cards[0]['table']['roundedSource']),'Contradictory convention '.$instruction);
}
$chem['referenceKey']=str_replace('Ne | 10','Ne | 11',$chem['referenceKey']);
$grid=stemStudioTableBlocks($chem)[0]['table'];
blockAssert(!isset($grid['rows'][1][3]['roundedSuggestion']) && isset($grid['rows'][2][3]['roundedSuggestion']),'Cross-check the element');
$transfer=['prompt'=>"Complete the table.\nItem | First | Second\nA | ___ | ___",
    'referenceKey'=>'silver; 0','verified'=>true,'answerSeal'=>'untrusted','privateNote'=>'must stay private']+$q;
$proposal=stemStudioTableTransfer($transfer);
$context="Given measurements.\nMaterial | Density\nA | 2\nB | 9\n\n";
$contextual=['prompt'=>$context.$transfer['prompt']]+$transfer;
$chart=stemStudioTableTransfer($contextual)['blocks'][0];
blockAssert($chart['prompt']===$context.'Complete the table.' && count($chart['table']['rows'])===2,'Retain a complete reference above the exercise');
blockAssert(stemStudioTableBlocks($contextual)===null,'Context chart is manual only');
foreach (['A | 2'=>'A | ___','B | 9'=>'B | 9 | 7','Material | Density'=>'Material | '] as $from=>$to) {
    try { stemStudioTableTransfer(['prompt'=>str_replace($from,$to,$contextual['prompt'])]+$transfer);
        blockAssert(false,'Unsupported reference chart'); }
    catch (InvalidArgumentException $e) { blockAssert(true,'Rejected ambiguous chart'); }
}
blockAssert(array_keys($proposal)===['blocks','removeGrid'] && !$proposal['removeGrid'] &&
    !array_diff(array_keys($proposal['blocks'][0]),['title','prompt','points','table']) &&
    $proposal['blocks'][0]['points']===2,'Transfer should only return a local proposal');
$suggestions=static function ($item) {
    $values=[];
    foreach (stemStudioTableTransfer($item)['blocks'][0]['table']['rows'] as $row)
        foreach ($row as $cell) if (is_array($cell)) $values[]=$cell['answer'];
    return $values;
};
blockAssert(stemStudioTableBlocks($transfer)===null && $suggestions($transfer)===['silver','0'],'Manual one-row suggestions only');
$multi=['prompt'=>$transfer['prompt']."\nB | ___ | ___",'referenceKey'=>'[["red"],["green"],["blue"],[0]]']+$transfer;
blockAssert($suggestions($multi)===['red','green','blue','0'],'Aligned array key');
foreach (['[["red"],["green"],["blue"]]','red;green;blue;0','["red","green","blue",["up","down"]]',
    '["red","green","blue",{"answer":"0"}]',"Different | First | Second\nA | 1 | 2\nB | 3 | 4",
    "Item | First | Second\nA | 1 | 2\nC | 3 | 4"] as $bad) {
    blockAssert($suggestions(['referenceKey'=>$bad]+$multi)===['','','',''],'Never shift an ambiguous key');
}
$letter=['prompt'=>str_replace('___ | ___','a) ___ | b. ___',$transfer['prompt']),'referenceKey'=>"b. eight\na) seven"]+$transfer;
blockAssert($suggestions($letter)===['seven','eight'],'Suggestions follow printed cell IDs');
blockAssert($suggestions(['referenceKey'=>'b: only']+$letter)===['','only'],'Known location on sparse key');
foreach (['b. one; b. two','a) one; c) two','one; two','["two","one"]'] as $bad)
    blockAssert($suggestions(['referenceKey'=>$bad]+$letter)===['',''],'Reject ambiguous labeled suggestions');
blockAssert($suggestions(['referenceKey'=>'?; unknown']+$transfer)===['',''],'Leave uncertain cells unfilled');
blockAssert($suggestions(['referenceKey'=>'silver; gold if heated']+$transfer)===['silver',''],'Conditional answer held');
foreach (['qid','variants','rubric','bestOf','hintNotes','parts','pin','figure','tolerance','sigfigs','tableCells','table'] as $key) {
    try {
        stemStudioTableTransfer([$key=>null]+$transfer);
        blockAssert(false,'Protected value '.$key);
    } catch (InvalidArgumentException $e) { blockAssert(true,'Blocked'); }
}
foreach ([['title'=>[]],['approved'=>true],['type'=>'number'],['worksheetImport'=>false],['points'=>0],
    ['points'=>10000],['prompt'=>'A | B'],['prompt'=>"Complete the table.\nValue | Count\nA | ___\nB | ___\nWhat conclusion follows?"],
    ['prompt'=>str_repeat('n',21000).$transfer['prompt']],['referenceKey'=>[]]] as $overrides) {
    try {
        stemStudioTableTransfer($overrides+$transfer);
        blockAssert(false,'Unsupported proposal');
    } catch (InvalidArgumentException $e) { blockAssert(true,'Invalid transfer'); }
}
$diagram=stemStudioTableDrawing($transfer['prompt']);
if ($diagram) {
    $same=['source'=>$diagram['id'],'params'=>$diagram['params']];
    blockAssert(stemStudioTableTransfer(['diagram'=>$same]+$transfer)['removeGrid'],'Duplicate grid removed');
    $same['params']['extra']=true;
    blockAssert(!stemStudioTableTransfer(['diagram'=>$same]+$transfer)['removeGrid'],'Custom diagram preserved');
}
echo "$checks addressed table, review and round-trip checks passed\n";
