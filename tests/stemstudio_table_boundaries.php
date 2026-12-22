<?php
// Offline, synthetic imports through recovery, save, reopen and native grading.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function boundaryCheck(bool $ok,string $reason): void {
    if (!$ok) throw new RuntimeException($reason);
    ++$GLOBALS['checks'];
}
function reopenTables(array $questions): array {
    $draft=json_decode(json_encode(['questions'=>$questions],JSON_THROW_ON_ERROR),true);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'];
}
function tableCredit(array $item,array $inputs,array $expected): void {
    global $DBH;
    $item['approved']=true;
    $question=stemStudioCompileQuestion($item,true);
    $_POST=[];
    foreach ($inputs as $i=>$input) $_POST['qn'.(1000+$i)]=$input;
    $grade=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0);
    $_POST=[];
    boundaryCheck(empty($grade['errors']) && array_map('floatval',$grade['raw'])===array_map('floatval',$expected),
        'Unexpected credit or field order');
}
function tableShares(array $item,array $expected): void {
    global $DBH;
    $item['approved']=true;
    $view=stemStudioRender($DBH,stemStudioCompileQuestion($item,true),7,true,false);
    boundaryCheck(empty($view['errors']) && array_map('intval',$view['weights'])===$expected,
        'Point shares moved to a different answer after a teacher edit');
}
function tableBlocked(array $item): void {
    $item['approved']=true;
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Whole-question approval bypassed a missing field or answer');
    } catch (InvalidArgumentException $e) {
        boundaryCheck($e->getMessage()!=='','Missing review instruction');
    }
}
function staleTable(array $item): array {
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('7',64)];
    $item['answerCheck']='blind';
    $item['answerSeal']=stemStudioAnswerSeal($item);
    $item['verified']=$item['answerVerified']=true;
    return $item;
}
function checkTableHold(array $item): void {
    boundaryCheck(!empty($item['sourceWarning']) && empty($item['verified']) && empty($item['answerVerified']) &&
        !isset($item['answerSeal']) && !isset($item['answerCheck']) && !isset($item['sourceCheck']),
        'A previous check survived a layout change');
}
$essay=['type'=>'essay','title'=>'Measurements','points'=>4,'worksheetImport'=>true];
$header='Trial | Time | Mass | Volume';
$trial=function(int $count,int $repeat,string $heading,int $unknown=0) use ($essay,$header): array {
    $item=$essay;
    $item['prompt']="Complete the table.\n$header";
    for ($i=1;$i<=$count;$i++) {
        if ($i===$repeat) $item['prompt'].="\n$heading";
        $item['prompt'].="\n$i | ___ | ___ | ___";
    }
    $request=stemStudioKeyRequest($item,0);
    foreach (array_reverse(stemStudioCellRequests($request)) as $chunk) {
        $reply=[];
        foreach (array_reverse($chunk['cellOrder']) as [$r,$c])
            $reply[]=[$r,$c,$r===$unknown && $c===2?'?':(string)(10*$r+$c)];
        stemStudioApplyCellKeys($item,$chunk,json_encode($reply),$omitted);
        boundaryCheck($omitted===[],'A reversed reply omitted an address');
    }
    return staleTable($item);
};

// Repeat in the middle, just at the native cutoff, and after the split.
foreach ([15,27,28] as $repeat) {
    $source=$trial(30,$repeat,$header);
    $blocks=reopenTables([$source]);
    boundaryCheck(array_column($blocks,'points')===[3,1] &&
        array_map(static fn($b)=>count(stemStudioTableAnswerCells($b)),$blocks)===[78,12] &&
        reopenTables($blocks)===$blocks,'Split, source total or cell count changed on reopen');
    $addresses=$answers=[];
    foreach ($blocks as $b=>$block) {
        checkTableHold($block);
        $range=$block['table']['sourceRows'];
        boundaryCheck(!$b || $range['first']===$previous+1,'Nonadjacent printed rows');
        $previous=$range['last'];
        $values=array_column(stemStudioTableAnswerCells($block),'answer');
        array_push($answers,...$values);
        foreach (stemStudioResponsePlan($block) as $field) $addresses[]=[$field['row'],$field['column']];
        tableCredit($block,$values,array_fill(0,count($values),1));
        $wrong=$values;
        [$wrong[0],$wrong[1]]=[$wrong[1],$wrong[0]];
        tableCredit($block,$wrong,[0,0,...array_fill(0,count($values)-2,1)]);
    }
    boundaryCheck($addresses===stemStudioKeyRequest($source,0)['cellOrder'] && $answers===$source['tableCells'],
        'The repeated header moved an answer or source address');
}

// The unresolved marker used to become a text answer worth full credit.
$partial=reopenTables([$trial(3,2,$header,3)])[0];
checkTableHold($partial);
boundaryCheck($partial['table']['rows'][3][1]===['answer'=>''] &&
    stemStudioImportSummary(['questions'=>[$partial]])===['questions'=>1,'fields'=>9,'keyed'=>8,'missingTableKeys'=>1],
    'A missing key shifted or was counted as complete');
tableBlocked($partial);
$partial['table']['rows'][3][1]=['answer'=>'?'];
tableBlocked(reopenTables([staleTable($partial)])[0]);
$partial['table']['rows'][3][1]['grading']='text';
tableCredit($partial,['12','13','14','?','33','34','42','43','44'],array_fill(0,9,1));

// A changed subheading is not a repeated header. Keep the exact private
// checkpoint for review when splitting is unsafe or would exceed 100 items.
$full=$trial(30,15,$header);
$changed=$full;
$changed['prompt']=substr_replace($changed['prompt'],'Trial | Height | Length | Width',
    strrpos($changed['prompt'],$header),strlen($header));
boundaryCheck(!isset(stemStudioKeyRequest($changed,0)['cellOrder']),'Requested a table across a changed subheading');
foreach ([staleTable($changed),$full] as $cap=>$item) {
    $other=['type'=>'essay','points'=>1,'prompt'=>'Describe the pattern.'];
    $held=reopenTables([$item,...array_fill(0,$cap?99:0,$other)]);
    checkTableHold($held[0]);
    boundaryCheck(count($held)===($cap?100:1) && $held[0]['type']==='essay' &&
        $held[0]['prompt']===$item['prompt'] && $held[0]['tableCells']===$item['tableCells'] &&
        $held[0]['referenceKey']===$item['referenceKey'],'Lost a held table or its private original');
}
foreach (["| Trial | Value |\n1 | ___ | ___ | 2","Trial | Mass\nA | ___\nTrial | Time\nB | ___",
    "___ | Trial | Mass\n1 | A | ___\n___ | Trial | Mass\n2 | B | ___",
    "| | Trial | Mass |\n| 1 | A | ___ |\n| | Trial | Mass |\n| 2 | B | ___ |"] as $badGrid) {
    $item=['prompt'=>"Complete the table.\n$badGrid"]+$essay;
    $saved=reopenTables([$item])[0];
    boundaryCheck(!isset(stemStudioKeyRequest($item,0)['cellOrder']) && $saved['type']==='essay' &&
        $saved['prompt']===$item['prompt'] && !empty($saved['sourceWarning']),'A given or changed heading was lost');
}
boundaryCheck(count(stemStudioSourceResponseTable("| Trial | Score |\n| A | ___ |\n| B | ___ |")['blanks'])===2,
    'Uniform outer pipes prevented conversion');
foreach ([
    [['Trial','Mass'],['A',['answer'=>'4']],['Trial','Time'],['B',['answer'=>'7']]],
    [['','Trial','Mass'],['1','A',['answer'=>'4']],[['answer'=>'7'],'Trial','Mass'],['2','B',['answer'=>'1']]],
    [['Item','Yes or No'],['A',['answer'=>'none']],['B',['answer'=>'Yes']]]
] as $rows) {
    $old=['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>$rows]]+$essay;
    $held=reopenTables([staleTable($old)])[0];
    checkTableHold($held);
    boundaryCheck($held['table']['rows']===$rows && reopenTables([$held])[0]===$held,'Changed an old table on review');
}

// Simulate a prior release checking only the first table. Explicit underlines,
// empty pipe cells and a separate blank outside the table all need a response.
foreach (["Trial | Score\nC | ___\nD | ___","Trial | Score | Group\nC |  | Red\nD |  | Blue",'Mean score: [blank]'] as $extra) {
    $item=$essay+['prompt'=>"Complete the exercise.\nTrial | Score\nA | ___\nB | ___\n\n$extra"];
    boundaryCheck(!isset(stemStudioKeyRequest($item,0)['cellOrder']),'Asked for only part of the exercise');
    $table=stemStudioPromptTable($item['prompt']);
    $item['tableCells']=['0','12'];
    $item['referenceKey']=stemStudioTableReference($table,$item['tableCells']);
    $old=staleTable($item);
    $held=reopenTables([$old])[0];
    checkTableHold($held);
    boundaryCheck(array_intersect_key($held,$item)===$item && reopenTables([$held])[0]===$held,'Lost the original task or key');
    $native=['type'=>'table','prompt'=>$table['directions'],
        'table'=>['rows'=>stemStudioTableFromAnswers($table,$item['tableCells'])]]+$essay;
    $cached=reopenTables([staleTable($native)])[0];
    checkTableHold($cached);
    tableBlocked($cached);
}

// Entering a leading zero or an equivalent exponent cannot change a decimal
// grade. Explicit text, including a code or a required notation, stays exact.
$values=[['Reading','Code','Written notation'],
    [['answer'=>'−.50'],['answer'=>'007','grading'=>'text'],['answer'=>'2E-3','grading'=>'text']],
    [['answer'=>'+.25'],['answer'=>'.50','grading'=>'text'],['answer'=>'.00']],
    [['answer'=>'-.75 kg'],['answer'=>'00','grading'=>'text'],['answer'=>'0.00','grading'=>'number','tolerance'=>'0']]];
$decimals=['type'=>'table','prompt'=>'Record the measurements.','table'=>['rows'=>$values]]+$essay;
$saved=reopenTables([$decimals])[0];
boundaryCheck($saved['table']['rows']===$values,'Changed a saved spelling, tolerance or grading rule');
tableCredit($saved,['-0.50','007','2E-3','2.5e-1','.50','0','-7.5E-1','00','0'],array_fill(0,9,1));
tableCredit($saved,['0.50','7','0.002','-0.25','0.50','.01','-.74','0','.0001'],array_fill(0,9,0));
tableCredit($saved,array_fill(0,9,''),array_fill(0,9,0));
$legacy=['type'=>'table','prompt'=>'Write the amount.',
    'table'=>['rows'=>[['Amount'],[['answer'=>'.50','accept'=>['half']]]]]]+$essay;
tableCredit($legacy,['half'],[1]);
$weighted=['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[
    ['Trial','Reading','Mass'],
    ['A',['answer'=>'0','weight'=>2],['answer'=>'-.50 kg','weight'=>4]],
    ['B',['answer'=>'5.01','weight'=>1],['answer'=>'100 g','weight'=>3]]
]]]+$essay;
$edited=reopenTables([$weighted])[0];
[$edited['table']['rows'][1],$edited['table']['rows'][2]]=[$edited['table']['rows'][2],$edited['table']['rows'][1]];
$saved=reopenTables([$edited])[0];
tableShares($saved,[1,3,2,4]);
tableCredit($saved,['5.01','100','0','-0.5'],[1,1,1,1]);
tableCredit($saved,['0','-0.5','5.01','100'],[0,0,0,0]);

// A dropdown can name two options sharing a prefix. Keep an unexpected
// answer or condition intact for review, even on a previously checked draft.
$choiceTable=function(string $heading,array $answers) use ($essay): array {
    $item=$essay+['prompt'=>"Complete the table.\nTrial | $heading\nA | ___\nB | ___"];
    $item['tableCells']=$answers;
    $item['referenceKey']=stemStudioTableReference(stemStudioPromptTable($item['prompt']),$answers);
    return reopenTables([staleTable($item)])[0];
};
foreach (['No or None of these','No or No change','Metallic ion or non-metallic ion'] as $heading) {
    $options=explode(' or ',$heading);
    $keys=str_starts_with($heading,'Metallic')?['metallic','non-metallic']:$options;
    $saved=$choiceTable($heading,$keys);
    boundaryCheck($saved['table']['rows'][1][1]===['answer'=>$options[0],'options'=>$options] &&
        $saved['table']['rows'][2][1]===['answer'=>$options[1],'options'=>$options],'Lost the exact printed choices');
    tableCredit($saved,['0','1'],[1,1]);
    tableCredit($saved,['1','0'],[0,0]);
}
foreach (['none','nothing','nonsense','yes, but only if forced'] as $unexpected) {
    $held=$choiceTable('Yes or No',[$unexpected,'No']);
    checkTableHold($held);
    boundaryCheck($held['table']['rows'][1][1]===['answer'=>$unexpected] && reopenTables([$held])[0]===$held,
        'Unexpected wording was changed to a dropdown value');
}
$ambiguous=$choiceTable('No increase or No change',['No','No increase']);
checkTableHold($ambiguous);
boundaryCheck($ambiguous['table']['rows'][1][1]===['answer'=>'No'],'Chose between two ambiguous abbreviations');
boundaryCheck(stemStudioHeaderChoices('Yes or No or Sometimes')===null,'Combined two options into a single choice');

// Teacher edits move the prompt, answer, alternative, unit and weight together.
$parts=[
    ['type'=>'number','points'=>3,'prompt'=>'Final velocity','number'=>'0.00','units'=>'m/s','tolerance'=>'0'],
    ['type'=>'string','points'=>1,'prompt'=>'Two digit code: ___','blankanswer'=>'00','casesensitive'=>true],
    ['type'=>'number','points'=>2,'prompt'=>'Displacement','number'=>'-0.50','units'=>'m','tolerance'=>'0'],
    ['type'=>'string','points'=>2,'prompt'=>'Element: ___','blankanswer'=>'Neon','blankalt1'=>'Ne','casesensitive'=>true],
    ['type'=>'number','points'=>1,'prompt'=>'Mass','number'=>'2.5E-1','units'=>'kg','tolerance'=>'0']
];
$mixed=['type'=>'multipart','prompt'=>'Solve each part.','points'=>9,'parts'=>$parts]+$essay;
$saved=reopenTables([$mixed])[0];
$entries=['0 m/s','00','-0.5 m','Ne','250 g'];
tableCredit($saved,$entries,[1,1,1,1,1]);
tableCredit($saved,['0 kg','0','0.5 m','ne','250 m'],[0,0,0,0,0]);
$edited=[$parts[4],$parts[3],$parts[0],$parts[2],$parts[1]];
$edited[1]['blankalt1']='NE';
$saved['parts']=$edited;
$saved=reopenTables([$saved])[0];
boundaryCheck($saved['parts']===$edited && reopenTables([$saved])[0]===$saved,'An edited part changed on reopen');
tableShares($saved,[1,2,3,2,1]);
tableCredit($saved,['250 g','NE','0 m/s','-0.50 m','00'],[1,1,1,1,1]);
tableCredit($saved,$entries,[0,0,0,0,0]);
echo "$checks table boundary, native scoring and mixed-response checks passed\n";
