<?php
// Exercise the live writer and conversion boundaries without credentials.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
class StemStudioModelRetry extends RuntimeException { public bool $throttled=false; }
function stemStudioModelSettings(): array { return ['document'=>['draft'=>['provider'=>'ollama']]]; }
function stemStudioModel($prompt,$input,$task,$schema,$images): array {
    global $requests,$scenario,$seen;
    if (!str_contains($prompt,'[row,column,value]') || !isset($input['questions'][0]['cellOrder']))
        throw new LogicException('Writer was not given cell addresses.');
    $q=$input['questions'][0];
    $requests[]=$q;
    if (str_contains(json_encode($q),'PRIVATE')) throw new LogicException('Private answer sent to writer');
    if ($scenario==='lost-chunk' && count($requests)===2) return ['keys'=>[]];
    $entries=[];
    foreach ($q['cellOrder'] as [$r,$c]) {
        if ($scenario==='omitted' && count($requests)===1 && $r===3 && $c===5) continue;
        if (isset($seen[$r.':'.$c])) throw new LogicException('Duplicate request for known address');
        $seen[$r.':'.$c]=true;
        if ($scenario==='omitted' && $r===4 && $c===5) {
            $entries[]=[$r,$c,'?'];
            continue;
        }
        if ($scenario==='missing' && $r===5 && $c===4) continue;
        if ($scenario==='malformed' && $r===3 && $c===2) $entries[]=[$r,$c,'bad'];
        if ($scenario==='duplicate' && $r===12 && $c===3) $entries[]=[$r,$c,'first'];
        $entries[]=[$r,$c,$r===2 && $c===2?'0':"PRIVATE-$r-$c"];
    }
    if ($scenario==='malformed') $entries[]=[1,1,'not requested'];
    if ($scenario==='positional') $entries=array_column($entries,2);
    return ['keys'=>[['index'=>$q['index'],'type'=>'table','answer'=>json_encode(array_reverse($entries))]]];
}
$checks=0;
function addressTest(bool $ok,string $description): void {
    global $checks;
    $checks++;
    if (!$ok) throw new LogicException($description);
}
$rows=['Experiment | A | B | C | D | E | F | G','Example | 1 | 2 | 3 | 4 | 5 | 6 | 7'];
for ($i=1;$i<=26;$i++) $rows[]="Trial $i | ___ | ___ | ___ | ___ | ___ | ___ | ___";
$source=['type'=>'essay','worksheetImport'=>true,'title'=>'Exercise 2','points'=>3,
    'prompt'=>"Complete this table.\n".implode("\n",$rows)];
$table=stemStudioSourceResponseTable($source['prompt']);
$full=stemStudioKeyRequest($source,0);
$groups=stemStudioCellRequests($full);
addressTest(array_column($groups,'tableBlanks')===[77,77,28],'Split only between rows');
addressTest(array_merge(...array_column($groups,'cellOrder'))===$full['cellOrder'],'Every source address exactly once');
foreach (['complete','duplicate','missing','malformed','positional'] as $scenario) {
    $seen=$requests=[];
    $draft=['questions'=>[$source],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft,true);
    $item=$draft['questions'][0];
    addressTest(count($requests)===3 && count($seen)===182,'Unexpected call count');
    if (in_array($scenario,['malformed','positional'],true)) {
        addressTest(!isset($item['tableCells'],$item['referenceKey']),'Wrong addresses cannot stand in for an entire grid');
        continue;
    }
    addressTest(count($item['tableCells'])===182 && $item['tableCells'][0]==='0','First value, including zero');
    addressTest(!stemStudioVerification($item),'An unverified wide grid cannot pass');
    stemStudioApplyTableKeys($draft);
    addressTest(count($draft['questions'])===3,'Lost a block');
    foreach ($draft['questions'] as $card) {
        addressTest(!$card['verified'] && !isset($card['answerSeal']) && !isset($card['tableCells']),'Old approval on new blocks');
        $meta=$card['table']['sourceRows'];
        foreach ($card['table']['rows'] as $j=>$row) foreach ($row as $col=>$cell) {
            if (!is_array($cell)) continue;
            $r=$j+$meta['first']-1-$meta['examples'];
            $c=$col+1;
            $expect=$r===2 && $c===2?'0':"PRIVATE-$r-$c";
            if (($scenario==='duplicate' && $r===12 && $c===3) ||
                ($scenario==='missing' && $r===5 && $c===4)) $expect='';
            addressTest($cell['answer']===$expect,"Misaligned $scenario at $r,$c");
        }
    }
}
$small=['prompt'=>"Complete this table.\nLetter | Formula\nM | ___\nN | ___"]+$source;
$sm=stemStudioSourceResponseTable($small['prompt']);
$request=stemStudioKeyRequest($small,0);
foreach ([[[1,2,'0'],[1,2,'1']], [['1',2,'0']], [[1,1,'0']], [[4,2,'0']], [[1,2,'x'],'y'],
    [[1,2,'x','bad']], [123], ['short']] as $i=>$bad) {
    $got=stemStudioCellAnswers($sm,$request,$bad);
    addressTest($i===0?$got===[0=>'?']:$got===null,'Ambiguous reply '.$i);
}
$answer=json_encode([[2,2,['answer'=>'C2H3O2-','accept'=>['NO3-','CH3COO-']]],[1,2,'NaCl']]);
$copy=$small;
stemStudioApplyCellKeys($copy,$request,$answer);
stemStudioApplyCellKeys($copy,$request,json_encode([[1,2,'changed']]));
addressTest($copy['tableCells'][0]==='NaCl','A duplicate call replaced a completed answer');
$draft=['questions'=>[$copy]];
stemStudioApplyTableKeys($draft);
$rows=$draft['questions'][0]['table']['rows'];
addressTest($rows[2][1]===['answer'=>'C2H3O2-','accept'=>['CH3COO-']],'Formula aliases need the same composition');
foreach (['unknown','??','[blank]','__','',null,0,['answer'=>'good','accept'=>[],'verified'=>true]] as $invalid) {
    $copy=$small;
    stemStudioApplyCellKeys($copy,$request,json_encode([[1,2,$invalid],[2,2,'0']]));
    addressTest(!stemStudioCheckableFields($copy),'Placeholder eligible for a field check');
    $draft=['questions'=>[$copy]];
    stemStudioApplyTableKeys($draft);
    $card=$draft['questions'][0];
    addressTest($card['table']['rows'][1][1]['answer']==='' && $card['table']['rows'][2][1]['answer']==='0',
        'Unknown cells must be empty and their neighbors must stay put');
    try {
        stemStudioTableAnswerCells($card);
        addressTest(false,'Unresolved gradeable placeholder');
    } catch (InvalidArgumentException $e) { addressTest(true,'Blocked incomplete table'); }
}
foreach (['omitted','lost-chunk'] as $scenario) {
    $seen=$requests=[];
    $draft=['questions'=>[$source],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    addressTest(count($requests)===4 && count($seen)===182,'Omitted address retry count');
    $q=$draft['questions'][0];
    if ($scenario==='omitted') {
        addressTest($requests[3]['cellOrder']===[[3,5]] && $requests[3]['tableBlanks']===1,
            'A retry included an intentional unknown or a completed answer');
        addressTest($q['tableCells'][10]==='PRIVATE-3-5' && $q['tableCells'][17]==='?' &&
            str_starts_with($draft['reviewNotes'],'1 '),'Manual answer count or retry alignment');
    } else {
        addressTest($requests[3]['cellOrder']===$requests[1]['cellOrder'] &&
            !in_array('?',$q['tableCells'],true) && $draft['reviewNotes']==='','An earlier chunk masked a missing response');
    }
    $q['referenceKey']='An edited teacher reference';
    addressTest(stemStudioCellRetry($q,$requests[0],null)===null,'Teacher reference retried');
}
echo "$checks addressed cell, split, completeness and privacy checks passed\n";
