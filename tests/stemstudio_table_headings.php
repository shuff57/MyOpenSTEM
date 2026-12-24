<?php
// Synthetic two-tier headings. The local script supplies only addressed
// replies and independently checks the student prompt at each stage.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
$checks=0;
$mode='two-tier headings';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
$directions='Complete the table for neutral atoms.';
$rows=[
    ['Element','Atomic number','Mass number','Number of','',''],
    ['','','','protons','neutrons','electrons'],
    ['Helium','2','4','2','2','2'],
    ['Carbon','6','14','a. ___','[blank]','___'],
    ['Neon','___','20','10','','___'],
];
$head=['Element','Atomic number','Mass number','Number of protons','Number of neutrons','Number of electrons'];
$flat=[$head,...array_slice($rows,2)];
function headingPrompt(array $rows,bool $outer=false): string {
    global $directions;
    return $directions."\n".implode("\n",array_map(static fn($row)=>($outer?'| ':'').implode(' | ',$row).($outer?' |':''),$rows));
}
$prompt=headingPrompt($rows);
$expected=headingPrompt($flat);
$keys=['2:4'=>'6','2:5'=>'8','2:6'=>'6','3:2'=>'10','3:5'=>'10','3:6'=>'10'];
$order=[[2,4],[2,5],[2,6],[3,2],[3,5],[3,6]];
$q=['type'=>'essay','worksheetImport'=>true,'sourcePage'=>1,'title'=>'Activity','points'=>7,'prompt'=>$prompt];
$inventory=['kind'=>'table','parts'=>[],'responses'=>[],'owner'=>0];
gridAssert(stemStudioInventoryLayout($q,$inventory,$prompt),'lost inventory');
gridAssert(!stemStudioInventoryLayout($q,['parts'=>['a','b']]+$inventory,$prompt),'swallowed a second exercise');
foreach ([false,true] as $outer) {
    $table=stemStudioSourceResponseTable(headingPrompt($rows,$outer));
    gridAssert($table && $table['rows']===$flat && $table['requestPrompt']===headingPrompt($flat,$outer) && $table['directions']===$directions,
        'changed heading, printed data or directions');
    $plain=stemStudioSourceResponseTable(headingPrompt($flat,$outer));
    unset($table['requestPrompt']);
    gridAssert($table===$plain,'response addresses differ from a flat table');
}
gridAssert(!stemStudioSourceResponseTable($prompt."\nWhat is the atomic number of neon?"),'folded in another task');
gridAssert(!stemStudioSourceResponseTable($prompt."\nExplain ___"),'dropped an extra blank');
// A second identity column adds padding in the heading only. Preserve
// emphasis, position, and text following the table in the solver input.
$wide=[
    ['Name','Symbol','Atomic number','Mass number','Number of','',''],
    ['','','','','protons','neutrons','electrons'],
];
foreach ([['**Lithium**','Li',3,7],['Boron','B',5,11],['Fluorine','F',9,19],['Oxygen','O',8,18],
    ['Sulfur','S',16,34],['Nickel','Ni',28,60],['Magnesium','Mg',12,24]] as $row)
    $wide[]=[...$row,'___','___','___'];
$body=headingPrompt($wide)."\nInclude every row.";
$wideRequest=stemStudioKeyRequest(['prompt'=>$body]+$q,0);
gridAssert($wideRequest['tableBlanks']===21 && $wideRequest['cellOrder'][0]===[1,5] &&
    $wideRequest['cellOrder'][20]===[7,7],'counted heading padding as answers');
gridAssert(array_slice(explode("\n",$wideRequest['prompt']),2)===array_slice(explode("\n",$body),3),
    'changed formatting or trailing directions');
$limit=[$rows[0],$rows[1],...array_fill(0,40,$rows[3])];
gridAssert(count(stemStudioSourceResponseTable(headingPrompt($limit))['blanks'])===120 &&
    stemStudioSourceResponseTable(headingPrompt([...$limit,$rows[3]]))===null &&
    stemStudioSourceResponseTable(headingPrompt([$head,...array_fill(0,41,$rows[3])]))===null,
    'changed the 40 data row limit');
$wrong=$q;
$reply=json_encode([[1,1,'C'],[2,4,'6']],JSON_THROW_ON_ERROR);
stemStudioApplyCellKeys($wrong,stemStudioKeyRequest($wrong,0),$reply);
gridAssert(empty($wrong['verified']) && !array_diff($wrong['tableCells'],['?']),'accepted a stale header address');
// The headings cannot establish the charge or select an isotope.
foreach ([['Complete the table.', '14', ['6','8','6']],[$directions, '___', ['12','6','6','6']]] as [$task,$mass,$values]) {
    $uncertain=[$rows[0],$rows[1],['Carbon','6',$mass,'___','___','___']];
    $item=['prompt'=>str_replace($directions,$task,headingPrompt($uncertain))]+$q;
    $table=stemStudioSourceResponseTable($item['prompt']);
    gridAssert(isset($table['requestPrompt']) && count($table['blanks'])===count($values),'lost uncertain blank');
    $check=stemStudioAtomicTableCheck($task,stemStudioTableFromAnswers($table,$values));
    gridAssert(!empty($check['issue']),'inferred missing charge or mass number');
}
$variant=$rows;
$variant[0]=['Name','Z','A','','No. of',''];
$variant[1]=['','','','electrons','protons','neutrons'];
gridAssert(stemStudioMergedAtomicHeader($variant)===['Name','Z','A','No. of electrons','No. of protons','No. of neutrons'],
    'changed centered title or particle order');
foreach ([[0,1,'Sample'],[0,3,'Quantity'],[0,4,'Number of'],[0,5,'___'],[1,0,'___'],[1,2,'[blank]'],
    [1,3,''],[1,4,'proton'],[1,5,'charge'],[1,5,''],[2,4,'neutrons'],[3,3,'variable'],[3,5,['answer'=>'6']]] as [$r,$c,$v]) {
    $bad=$rows;
    $bad[$r][$c]=$v;
    gridAssert(stemStudioMergedAtomicHeader($bad)===null,'ambiguous merge at '.$r.','.$c);
}
gridAssert(stemStudioMergedAtomicHeader(array_slice($rows,0,2))===null,'missing data rows');
$bad=$rows;
array_pop($bad[2]);
gridAssert(stemStudioMergedAtomicHeader($bad)===null,'ragged body');
$noBlanks=headingPrompt(array_slice($rows,0,3));
gridAssert(stemStudioSourceResponseTable($noBlanks)===null,'gave a completed table phantom blanks');

function stemStudioModel($instructions,$input,$role,$schema,$images=null): array {
    global $expected,$order,$keys,$calls;
    $op=array_key_first($input);
    if ($op==='cells') return ['results'=>[]];
    $calls[]=$op;
    $entry=$input[$op][0];
    gridAssert(($entry['prompt']??$entry['question'])===$expected,"$op: different prompt or leaked answers");
    $reply=[];
    if ($op==='questions') {
        $retry=isset($entry['sourceBlankCount']);
        gridAssert($entry['cellOrder']===($retry?[[2,5]]:$order) && $entry['tableBlanks']===($retry?1:6),'writer addresses');
        foreach ($entry['cellOrder'] as [$r,$c]) {
            if (!$retry && $r===2 && $c===5) continue;
            $reply[]=[$r,$c,$keys["$r:$c"]];
        }
        return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode(array_reverse($reply),JSON_THROW_ON_ERROR)]]];
    }
    gridAssert(in_array($op,['problems','pairs'],true) && count($entry['requestedFields'])===6,'unexpected solver route');
    foreach ($entry['requestedFields'] as $i=>$field) {
        [$r,$c]=$order[$i];
        gridAssert([$field['row'],$field['column']]===$order[$i] && $field['field']===$i+1,'shifted reader address');
        $answer=$keys["$r:$c"];
        $reply[]=['field'=>$i+1]+($op==='problems'?['solution'=>$answer]:['check'=>"The result is $answer.",'verdict'=>'agree']);
    }
    return ['results'=>[['index'=>0,'fields'=>array_reverse($reply)]]];
}
foreach (['valid','held','conflict'] as $mode) {
    $calls=[];
    $keys['2:5']=$mode==='conflict'?'7':'8';
    $item=$q;
    if ($mode==='held') $item['sourceWarning']='Check the printed table.';
    $draft=['questions'=>[$item]];
    stemStudioCompleteKeys($draft);
    $written=$draft['questions'][0];
    gridAssert($written['prompt']===$prompt && $written['tableCells']===array_values($keys) && empty($written['verified']),
        'modified source, mismatched keys or early release');
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    if ($mode==='valid') gridAssert($calls===['questions','questions','problems','pairs'],'missing independent checks');
    stemStudioApplyTableKeys($draft);
    $draft=stemStudioNormalizeDraft(stemStudioFinishTables($draft));
    $card=$draft['questions'][0];
    gridAssert($card['type']==='table' && $card['prompt']===$directions && $card['points']===7 &&
        empty($card['approved']) && $card['verified']===($mode==='valid'),'changed scoring or review decision');
    $native=$card['table']['rows'];
    gridAssert($native[0]===$head && $native[1]===$rows[2] && $native[2][3]['label']==='a.' && $native[3][3]==='10' &&
        count(stemStudioResponsePlan($card))===6,'lost heading, worked example, label or given');
    gridAssert(stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))===$draft,'changed on reopen');
    if ($mode!=='valid') {
        try {
            stemStudioCompileQuestion($card,true);
            gridAssert(false,'unreviewed table compiled');
        } catch (InvalidArgumentException $e) {}
        continue;
    }
    gridAssert(stemStudioCheckScoring($DBH,$card,stemStudioCompileQuestion($card,true))===6,'native scoring');
}
echo "Merged table headings: $checks checks passed.\n";
