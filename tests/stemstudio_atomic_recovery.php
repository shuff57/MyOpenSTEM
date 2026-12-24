<?php
// Offline. Keep the original question private to the importer until its
// physical layout has been checked, then simulate a missing writer reply.
require __DIR__.'/fixtures/stemstudio/grid-document.php';
const GRID_ROWS=[['Element','Mass number','Neutrons'],['Neon','21',''],['Lithium','','4'],['Boron','',''],['Carbon','14','']];
$checks=0;
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)]];
function atomHeld(array $draft,int $fields,int $keyed): void {
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    gridAssert(stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))===$draft,'changed on reopen');
    $summary=stemStudioImportSummary($draft);
    gridAssert($summary['fields']===$fields && $summary['keyed']===$keyed,'incorrect count '.json_encode($summary));
    foreach ($draft['questions'] as $q) {
        gridAssert($q['type']==='table' && !empty($q['sourceWarning']) &&
            empty($q['verified']) && empty($q['approved']) && empty($q['answerVerified']) &&
            !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']),'early release');
        try {
            stemStudioCompileQuestion($q,true);
            gridAssert(false,'unreviewed table compiled');
        } catch (InvalidArgumentException $e) {}
    }
}
$mode='interrupted PDF';
stemStudioWorkspace(static function($dir) {
    $path="$dir/grid.pdf";
    file_put_contents($path,gridDocument(false));
    stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','1800','-png','-singlefile',$path,"$dir/grid"],1024);
    $layout=stemStudioPdfReadText($path,1,1,32000);
    $proof=stemStudioReadPrintedGrid($path,"$dir/grid.png",1,'Practice',$layout,$review,$pending);
    gridAssert($proof && !$review && !$pending,'missing physical proof');
    $draft=stemStudioGridRecovery($proof['draft'],$proof['table']);
    atomHeld($draft,5,3);
    $rows=$draft['questions'][0]['table']['rows'];
    foreach (['11','7','','','8'] as $i=>$expected) {
        [$r,$c]=$proof['table']['blanks'][$i];
        gridAssert($rows[$r][$c]['answer']===$expected,'incorrect given or invented isotope');
    }
    $q=$proof['draft']['questions'][0];
    gridAssert(stemStudioTableBlocks($q)===null,'trusted an unproven source');
    $q['referenceKey']="11\n7\n18\n13\n8";
    $held=stemStudioGridRecovery(['questions'=>[$q]],$proof['table']);
    gridAssert($held['questions'][0]['table']['rows']===$rows &&
        $held['questions'][0]['referenceKey']===$q['referenceKey'],'borrowed an unaligned answer');
});

function atomRecoveryItem(string $directions,array $rows): array {
    return ['type'=>'essay','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,'title'=>'Table',
        'prompt'=>$directions."\n".implode("\n",array_map(static fn($row)=>implode(' | ',$row),$rows))];
}
function atomCheckpoint(array $q): array {
    $table=stemStudioSourceResponseTable($q['prompt']);
    gridAssert((bool)$table,'unrecognized grid');
    return stemStudioGridRecovery(['questions'=>[$q]],$table);
}
$mode='interrupted wide grid';
$rows=[['Element','Symbol','Atomic number','Mass number','Protons','Neutrons','Electrons'],
    ['Oxygen','O','8','16','8','8','8']];
foreach (range(1,21) as $z) {
    $el=stemStudioNumberedElement($z);
    $rows[]=[$el['name'],'___',$z>=18?(string)$z:'___',$z<=7?'___':(string)(2*$z),'___','___',$z<=7?(string)$z:'___'];
}
$neutral='Use the periodic table to complete the chart for neutral atoms.';
foreach ([false,true] as $specified) {
    $q=atomRecoveryItem($neutral.($specified?' Round each atomic mass to the nearest whole number.':''),$rows);
    $draft=atomCheckpoint($q);
    atomHeld($draft,101,$specified?101:87);
    if ($specified) {
        $scored=0;
        foreach ($draft['questions'] as $card) {
            $card['approved']=true;
            $scored+=stemStudioCheckScoring($DBH,$card,stemStudioCompileQuestion($card,true));
        }
        gridAssert($scored===101,'incomplete scoring after teacher approval');
    }
    gridAssert(count($draft['questions'])===2,'lost split');
    foreach ($draft['questions'] as $card) {
        $source=$card['table']['sourceRows'];
        gridAssert($card['table']['rows'][1]===$rows[1],'worked row changed');
        foreach ($card['table']['rows'] as $r=>$row) {
            if ($r<2) continue;
            $z=$source['first']+$r-3;
            gridAssert($row[1]['answer']===stemStudioNumberedElement($z)['symbol'] &&
                $row[4]['answer']===(string)$z,'wrong row after split');
            if ($z<=7 && !$specified) {
                foreach ([3,5] as $c) gridAssert($row[$c]['answer']==='' &&
                    isset($row[$c]['roundedSuggestion']),'an optional estimate was counted or lost');
            }
            if ($z>7) gridAssert($row[5]['answer']===(string)$z,'printed isotope ignored');
        }
    }
}
$mode='symbols, calculations and neutron counts';
$work='Give the symbol and number of neutrons for each atom. Show your calculations.';
$pair=['','Symbol','Calculation','# neutrons'];
$sheet=[array_merge($pair,$pair)];
foreach ([['Helium','Carbon'],['Iodine','Boron'],['Fluorine','Sulfur'],['Radium','Oxygen']] as [$a,$b])
    $sheet[]=[$a,'___','___','___',$b,'___','___','___'];
$q=atomRecoveryItem($work,$sheet);
$reply=[[1,4,'undetermined'],[1,3,'A - 2'],[1,2,'He']];
stemStudioApplyCellKeys($q,stemStudioKeyRequest($q,0),json_encode($reply),$omitted);
gridAssert(count($omitted)===21,'lost explicit uncertainty or addresses');
$draft=['questions'=>stemStudioTableBlocks($q)];
atomHeld($draft,24,9);
$actual=$draft['questions'][0]['table']['rows'];
foreach ([1=>['He','C'],['I','B'],['F','S'],['Ra','O']] as $r=>[$left,$right]) {
    gridAssert($actual[$r][1]['answer']===$left && $actual[$r][5]['answer']===$right,'crossed two groups');
    gridAssert($actual[$r][2]['answer']===($r===1?'A - 2':'') && $actual[$r][6]['answer']==='' &&
        $actual[$r][3]['answer']==='' && $actual[$r][7]['answer']==='','invented work or neutron count');
}
$mode='adverse cases';
foreach (['Complete the table for neutral atoms except for iron.','Complete the table. Show your calculations.'] as $task)
    atomHeld(atomCheckpoint(atomRecoveryItem($task,$rows)),101,0);
foreach (['Sample','Name'] as $name)
    atomHeld(atomCheckpoint(atomRecoveryItem('Complete the table.',[[$name,'Symbol','N'],['Neon','___','___']])),2,0);
foreach ([' Give the isotope symbol.',' Use ion symbols.',' Except for the first atom.'] as $qualifier)
    atomHeld(atomCheckpoint(atomRecoveryItem($work.$qualifier,$sheet)),24,0);
$changed=$sheet;
$changed[1][0]='Copper-65';
$changed[2][4]='Xe';
$changed[3][4]='Unknown';
$draft=atomCheckpoint(atomRecoveryItem($work,$changed));
atomHeld($draft,24,5);
$values=$draft['questions'][0]['table']['rows'];
gridAssert($values[1][1]['answer']==='' && $values[1][5]['answer']==='C' &&
    $values[2][1]['answer']==='I' && $values[2][5]['answer']==='' &&
    $values[3][1]['answer']==='F' && $values[3][5]['answer']==='','guessed from an ineligible label');
$sheet[0][4]='Tray';
atomHeld(atomCheckpoint(atomRecoveryItem($work,$sheet)),24,0);
$contradiction=atomCheckpoint(atomRecoveryItem('Complete the table for neutral atoms.',[
    ['Element','Atomic number','Protons','Electrons'],['Oxygen','7','___','___'],['Neon','10','___','___']
]));
atomHeld($contradiction,4,2);
$values=$contradiction['questions'][0]['table']['rows'];
gridAssert($values[1][2]['answer']==='' && $values[1][3]['answer']==='' &&
    $values[2][2]['answer']==='10' && $values[2][3]['answer']==='10','ignored conflict or lost adjacent row');
echo "$checks interrupted atomic table recovery checks passed\n";
