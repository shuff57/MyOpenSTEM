<?php
// Offline end-to-end draft -> verification -> student question compiler checks.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('i',32)];
$imasroot='';
function illustratedCheck(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function illustratedTable(array $question): array {
    $draft=['questions'=>[$question]];
    stemStudioApplyTableKeys($draft);
    return $draft['questions'][0];
}
function illustratedBlocked(array $question): bool {
    try {
        stemStudioCompileQuestion($question,true);
        return false;
    } catch (InvalidArgumentException $e) {
        return str_contains($e->getMessage(),'approve');
    }
}

// This exercise intentionally gives the names and asks for their functions.
$leaf=['type'=>'essay','worksheetImport'=>true,'points'=>1,'title'=>'Reading a leaf',
    'prompt'=>"Use the diagram to complete the table.\nStructure | Function\nStomata | ___\nXylem | ___",
    'tableCells'=>['Gas exchange','Water transport'],
    'diagram'=>['id'=>'leaf-cross-section','alt'=>'Cross section of a leaf','source'=>'leaf-cross-section','params'=>['show_answers'=>true]]];
$leaf['referenceKey']=stemStudioTableReference(stemStudioPromptTable($leaf['prompt']),$leaf['tableCells']);
stemStudioRecordCheck($leaf,'blind');
$table=illustratedTable($leaf);
illustratedCheck($table['type']==='table' && ($table['diagram']??null)===$leaf['diagram'],'Response table lost its editable reference diagram');
illustratedCheck($table['verified'] && stemStudioVerifiedArithmetic($table),'Unchanged checked figure and table remain verified');
$student=stemStudioCompileQuestion($table,true);
illustratedCheck(substr_count($student['text'],'<img ')===1 && str_contains($student['text'],'/img/studio/leaf-cross-section.png') &&
    str_contains($student['text'],'alt="Cross section of a leaf"') && substr_count($student['text'],'$answerbox[')===2,
    'Student question must include the original image, description and both graded boxes');
illustratedCheck(!str_contains($student['text'],'Gas exchange') && !str_contains($student['text'],'Water transport'),'Teacher keys appeared in student content');
// The named library PNG is labelled. Turning off a JSON flag must never
// make that same PNG an approved student copy, even with a fresh check.
$hidden=$leaf;
$hidden['diagram']['params']['show_answers']=false;
stemStudioRecordCheck($hidden,'blind');
$conflict=illustratedTable($hidden);
$conflict['approved']=true;
$review=stemStudioNormalizeDraft(['questions'=>[$conflict]])['questions'][0];
illustratedCheck(!$review['approved'] && !$review['verified'] && !isset($review['answerSeal']),
    'A labelled reference cannot remain approved as a student copy');
try {
    stemStudioCompileQuestion($conflict,true);
    throw new RuntimeException('Hidden-answer settings printed the labelled master');
} catch (InvalidArgumentException $e) {
    illustratedCheck(str_contains($e->getMessage(),'student copy'),'Explain how to repair the mismatched drawing');
}
foreach (['id'=>'volume-reading','alt'=>'Another description','params'=>['show_answers'=>true,'label_size'=>'Large']] as $field=>$value) {
    $edited=$table;
    $edited['diagram'][$field]=$value;
    illustratedCheck(illustratedBlocked($edited),"Changing $field must invalidate approval");
}
// A redraw of the answer grid itself would duplicate the native table.
// Even one extra feature means that equivalence no longer holds.
$drawn=$leaf;
$spec=stemStudioTableDrawing($drawn['prompt']);
$drawn['diagram']=['id'=>'leaf-cross-section','source'=>$spec['id'],'params'=>$spec['params'],'alt'=>'Grid'];
stemStudioRecordCheck($drawn,'blind');
illustratedCheck(!isset(illustratedTable($drawn)['diagram']),'Exact response grid was duplicated');
foreach (['markup'=>['items'=>[]],'labels'=>['words'=>['A','B']],
          'originalCrop'=>['id'=>'studio-'.str_repeat('5',64),'alt'=>'Original reference']] as $field=>$data) {
    $annotated=$drawn;
    $annotated['diagram'][$field]=$data;
    $kept=illustratedTable($annotated);
    illustratedCheck(($kept['diagram']??null)===$annotated['diagram'] && !$kept['verified'],
        "Converting a checked table removed or approved extra $field data");
}
$geometry=json_decode($drawn['diagram']['params']['diagram'],true);
$geometry['labels'][]=['text'=>'A','at'=>[150,60],'size'=>24];
$drawn['diagram']['params']['diagram']=json_encode($geometry);
$changed=illustratedTable($drawn);
illustratedCheck(($changed['diagram']??null)===$drawn['diagram'] && illustratedBlocked($changed),'Edited geometry must survive and require review');
$crop=$leaf;
unset($crop['diagram']['source'],$crop['diagram']['params']);
$crop['sourceWarning']='This image is a source crop. Check for visible answers.';
stemStudioRecordCheck($crop,'blind');
$held=illustratedTable($crop);
illustratedCheck(($held['diagram']??null)===$crop['diagram'] && !$held['verified'] && illustratedBlocked($held),
    'Unreviewed crop must stay attached and held even after the answer was checked');
$held['approved']=true;
illustratedCheck(str_contains(stemStudioCompileQuestion($held,true)['text'],'leaf-cross-section.png'),'Approved crop missing from student question');
echo "Illustrated table import, student text and edit gates passed\n";

// One cell asks for both a formula and its name. Two boxes in the same
// table let students earn credit for either answer independently.
$grid=['type'=>'essay','worksheetImport'=>true,'points'=>1,
    'prompt'=>"Write the formula and name for each compound.\nIon | Chloride | Oxide\nCalcium | ___ | ___\nIron(III) | ___ | ___",
    'tableCells'=>['CaCl₂ — calcium chloride','CaO — calcium oxide','FeCl3 — iron(III) chloride','Fe₂O₃ — iron(III) oxide']];
function illustratedCheckedTable(array $item): array {
    $item['referenceKey']=stemStudioTableReference(stemStudioPromptTable($item['prompt']),$item['tableCells']);
    stemStudioRecordCheck($item,'blind');
    return illustratedTable($item);
}
$split=illustratedCheckedTable($grid);
illustratedCheck($split['points']===8 && $split['verified'] && count(stemStudioTableAnswerCells($split))===8,
    'Four compound pairs should become eight separately checked answers');
illustratedCheck($split['table']['rows'][0]===['Ion','Chloride','Oxide'] &&
    $split['table']['rows'][1]===['Calcium · Formula',['answer'=>'CaCl₂'],['answer'=>'CaO']] &&
    $split['table']['rows'][4]===['Iron(III) · Name',['answer'=>'iron(III) chloride'],['answer'=>'iron(III) oxide']],
    'Keep the anion headings, cation labels, oxidation states and response order');
$student=stemStudioCompileQuestion($split,true);
illustratedCheck(substr_count($student['text'],'<table')===1 && substr_count($student['text'],'$answerbox[')===8 &&
    !str_contains($student['text'],'calcium chloride') && !str_contains($student['text'],'FeCl3'),'Visible table should contain blanks, no answer key');
// Chemical names and formulas are exact, so neither reaches the grading model.
illustratedCheck(str_contains($student['control'],'CaCl2') && str_contains($student['control'],'CaCl_2') &&
    substr_count($student['control'],'ignore_case=0')===4 && substr_count($student['control'],'ignore_case=1')===4 &&
    !str_contains($student['control'],'$stemmeaning['),'Typed or subscript formula answers are case-sensitive, chemical names are exact');
$split['table']['rows'][1][1]['answer']='CaCl';
illustratedCheck(illustratedBlocked($split),'Changing a formula invalidates the imported seal');
$partial=$grid;
$partial['tableCells'][3]='iron(III) oxide';
$unresolved=illustratedCheckedTable($partial);
illustratedCheck($unresolved['points']===4 && illustratedBlocked($unresolved) && !empty($unresolved['sourceWarning']),
    'A partial grid must never shift cells or be assigned without review');
$namesOnly=$grid;
$namesOnly['prompt']=str_replace('formula and name','name',$grid['prompt']);
illustratedCheck(illustratedCheckedTable($namesOnly)['points']===4,'A model cannot create a second task the worksheet did not request');
$excess=$grid;
$excess['prompt']=explode("\nCalcium",$grid['prompt'])[0].str_repeat("\nCalcium | ___ | ___",21);
$excess['tableCells']=array_fill(0,42,'CaCl2 — calcium chloride');
illustratedCheck(illustratedCheckedTable($excess)['points']===42,'A split cannot exceed the table size limit');
echo "Compound grid, grading mode and student answer isolation checks passed\n";

// Exercise the real standalone renderer and scorer without an installation.
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_POST=['qn1000'=>'CaCl2','qn1001'=>'CaO','qn1002'=>'calcium chloride','qn1003'=>'CALCIUM OXIDE',
    'qn1004'=>'fecl3','qn1005'=>'Fe₂O₃','qn1006'=>'iron(III) chloride','qn1007'=>'iron(II) oxide'];
$scores=stemStudioStandalone($DBH,$student,7,true)->scoreQuestion(0)['raw'];
$_POST=[];
illustratedCheck(array_map('floatval',$scores)===[1.0,1.0,1.0,1.0,0.0,1.0,1.0,0.0],
    'The grader should reject only incorrect capitalization of the formula and the wrong oxidation state');
$render=stemStudioRender($DBH,stemStudioCompileQuestion($table,true),7,true,false);
illustratedCheck(empty($render['errors']) && substr_count($render['html'],'leaf-cross-section.png')===1 &&
    !str_contains($render['html'],'min-width:320px') && str_contains($render['html'],'<th scope="row">Stomata</th>') &&
    str_contains($render['html'],'qn1000') && str_contains($render['html'],'qn1001') &&
    !str_contains($render['html'],'Gas exchange') && !str_contains($render['html'],'Water transport'),
    'The delivered question needs its picture and two working answer boxes, with no exposed answers');
echo "Student render and per-cell scoring passed\n";

// A generated mass number never proves another generated answer.
$atom=['type'=>'essay','worksheetImport'=>true,'points'=>1,
    'prompt'=>"Complete table 2.\nElement | Atomic mass | Neutrons\nCl | 35.45 | ___\nC | 12.011 | ___",
    'tableCells'=>['18','6']];
$ambiguous=illustratedCheckedTable($atom);
illustratedCheck(illustratedBlocked($ambiguous) && !$ambiguous['verified'] &&
    str_contains($ambiguous['sourceWarning'],'isotope'),'Average mass without a convention must stay held');
$example=$atom;
$example['prompt']="Example: C-12.\n".str_replace('Neutrons','(show work) # of Neutrons',$atom['prompt']);
$example['tableCells']=['35 − 17 = 18','12 − 6 = 6'];
illustratedCheck(illustratedBlocked(illustratedCheckedTable($example)),'One example cannot establish every row’s isotope');
$rounded=$atom;
$rounded['prompt']="Round each atomic mass to the nearest whole number.\n".$atom['prompt'];
illustratedCheck(illustratedCheckedTable($rounded)['verified'],'Honor a printed classroom rounding rule');
$rounded['prompt']="Do not round the atomic masses.\n".$atom['prompt'];
illustratedCheck(illustratedBlocked(illustratedCheckedTable($rounded)),'Do not treat a prohibition as a rounding rule');
$given=$atom;
$given['prompt']="Complete the table.\nElement | Mass number | Neutrons\nCl | 35 | ___\nC | 12 | ___";
illustratedCheck(illustratedCheckedTable($given)['verified'],'Given mass numbers support neutron counts');
$generated=$given;
$generated['prompt']="Complete the table.\nElement | Mass number | Neutrons\nCl | ___ | ___\nC | ___ | ___";
$generated['tableCells']=['35','18','12','6'];
illustratedCheck(illustratedBlocked(illustratedCheckedTable($generated)),'Inferred mass numbers do not establish an isotope');
$isotopes=$atom;
$isotopes['prompt']="Complete the table.\nElement | Neutrons\nCl-35 | ___\n¹²C | ___";
illustratedCheck(illustratedCheckedTable($isotopes)['verified'],'Given isotopes support neutron counts');

function illustratedJoined(string $intro,array $answers): array {
    $draft=['questions'=>[]];
    foreach ($answers as $row=>$answer) {
        $item=['type'=>'essay','worksheetImport'=>true,'points'=>1,'prompt'=>$intro."\n".$row.' | ___','referenceKey'=>$answer];
        stemStudioRecordCheck($item,'blind');
        $draft['questions'][]=$item;
    }
    stemStudioMergeKeyedRows($draft);
    illustratedCheck(count($draft['questions'])===1,'Split table should rejoin');
    return $draft['questions'][0];
}
$joined=illustratedJoined("Complete the table.\nElement | Neutrons",['Cl'=>'18','C'=>'6']);
illustratedCheck(illustratedBlocked($joined),'Joining split rows cannot bypass the isotope check');
$joined=illustratedJoined("Complete the table.\nElement | Neutrons",['Cl'=>'undetermined','C'=>'6']);
illustratedCheck(illustratedBlocked($joined),'Joining split rows cannot bypass the conditional answer check');
$joined=illustratedJoined("Write the formula and name for each compound.\nIon | Chloride",
    ['Calcium'=>'CaCl₂ — calcium chloride','Iron(III)'=>'FeCl3 — iron(III) chloride']);
illustratedCheck($joined['points']===4 && $joined['verified'],'Joined and intact compound grids grade the same way');
echo "Neutron basis and split-row verification checks passed\n";

// A recorded list can carry a complete checked key and still give a learner only one answer box.
$molar=['type'=>'essay','worksheetImport'=>true,'points'=>1,
    'prompt'=>"Calculate the molar mass for each of the following compounds:\na. NaCl\nb. Fe₂O₃\nc. MgCO₃\nd. Ba(OH)₂\ne. (NH₄)₃PO₄\nf. Ca₃(PO₄)₂\ng. C₆H₁₂O₆\nh. C₂₀H₂₈O₂\ni. C₅H₅N\nj. C₁₇H₃₅COOH",
    'referenceKey'=>"a. 58.44 g/mol\nb. 159.69 g/mol\nc. 84.31 g/mol\nd. 171.34 g/mol\ne. 149.09 g/mol\nf. 310.17 g/mol\ng. 180.16 g/mol\nh. 300.44 g/mol\ni. 79.10 g/mol\nj. 284.48 g/mol"];
stemStudioRecordCheck($molar,'blind');
$mass=illustratedTable($molar);
illustratedCheck($mass['type']==='table' && $mass['points']===1 && $mass['verified'] &&
    count(stemStudioTableAnswerCells($mass))===10 && illustratedTable($mass)===$mass,'Ten independent molar masses with the same total weight');
$structured=$molar;
$structured['tableCells']=array_map(fn($line)=>substr($line,3),explode("\n",$molar['referenceKey']));
$asCells=illustratedCheckedTable($structured);
illustratedCheck($asCells['verified'] && $asCells['points']===$mass['points'] &&
    array_column(stemStudioTableAnswerCells($asCells),'answer')===$structured['tableCells'],
    'Structured and written keys must preserve the same answers and point total');
foreach (['59.44 g/mol','58.44 kg/mol','58.44'] as $badMass) {
    $structured['tableCells'][0]=$badMass;
    $held=illustratedCheckedTable($structured);
    illustratedCheck(!$held['verified'] && !empty($held['sourceWarning']) && illustratedBlocked($held),
        'A structured molar-mass key cannot bypass formula and unit checks');
}
$question=stemStudioCompileQuestion($mass,true);
$student=stemStudioRender($DBH,$question,7,true,false)['html'];
illustratedCheck(substr_count($student,'<input')===10 && !str_contains($student,'58.44') &&
    substr_count($student,'g/mol')===10 && str_contains($student,'e. (NH₄)₃PO₄'),'Expose only givens, units and numbered fields');
$_POST=array_combine(array_map(fn($n)=>'qn'.$n,range(1000,1009)),['58.44','10','84.31','171.34','149.09','310.17','180.16','300.44','79.10','284.48']);
$scores=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0)['raw'];
$_POST=[];
illustratedCheck(array_map('floatval',$scores)===[1.0,0.0,1.0,1.0,1.0,1.0,1.0,1.0,1.0,1.0],'One wrong mass costs one row');
foreach (['b. 159.69 g/mol'=>'d. 159.69 g/mol','159.69'=>'195.69','58.44 g/mol'=>'58.44 kg/mol',"\nj. 284.48 g/mol"=>''] as $from=>$to) {
    $bad=$molar;
    $bad['referenceKey']=str_replace($from,$to,$bad['referenceKey']);
    stemStudioRecordCheck($bad,'blind');
    $bad=illustratedTable($bad);
    illustratedCheck(!$bad['verified'] && $bad['type']==='essay' && illustratedBlocked($bad),'Never infer omitted labels, reorder values or change units');
}
$edit=$molar;
$edit['referenceKey']=str_replace('58.44','59.44',$edit['referenceKey']);
illustratedCheck(illustratedBlocked(illustratedTable($edit)),'Do not renew a changed key');
$optional=['type'=>'multipart','worksheetImport'=>true,'points'=>1,'parts'=>array_fill(0,4,['type'=>'essay','prompt'=>'Compute a mass.','points'=>0.25,'referenceKey'=>'2 g']),
    'prompt'=>'Choose a minimum of 2 of the 4 parts to complete for credit.','referenceKey'=>'One answer per part.'];
stemStudioRecordCheck($optional,'blind');
illustratedCheck(!$optional['verified'] && str_contains($optional['sourceWarning'],'every part') &&
    illustratedBlocked($optional),'Optional responses cannot silently count as mandatory');
$required=array_replace($optional,['prompt'=>'Calculate all four masses.']);
unset($required['sourceWarning']);
stemStudioRecordCheck($required,'blind');
illustratedCheck($required['verified'],'All mandatory parts keep ordinary verification');
echo "Molar mass rows and optional grading review passed\n";

// Exercise the actual scoring engine with correct and incorrect student input.
$cases=[
    ['Value','-1','-1','-'], ['Value','-2','−2','2-'], ['Value','10000','10000','10001'],
    ['Value','0.01','0.01','0'], ['Value','0.1 g','0.1','0'], ['Value','123.000','123','123.1'],
    ['Value','1.2','1.21','1.29'], ['Charge','-2','²⁻','2'], ['Charge','+3','3+','3-'],
    ['Charge','²⁻','²⁻','2+'], ['Charge','1+','⁺','-'], ['Ion','SO₄²⁻','SO₄²⁻','SO4-'],
    ['Ion','SO4 2-','SO₄²⁻','so4 2-'], ['Ion','NO3-','NO₃⁻','NO₂⁻'], ['Ion','NH₄⁺','NH₄⁺','NH4-'],
    ['Symbol','C','C','c'], ['Value','1.59 g/cm³','1.6','1.58']
];
$rows=[['Example','Value','Charge','Ion','Symbol']];
foreach ($cases as $i=>[$heading,$answer]) {
    $row=[(string)($i+1),'','','',''];
    $row[array_search($heading,$rows[0],true)]=['answer'=>$answer];
    $rows[]=$row;
}
$question=stemStudioCompileQuestion(['type'=>'table','points'=>1,'table'=>['rows'=>$rows]],true);
foreach ([2=>1.,3=>0.] as $column=>$expected) {
    foreach ($cases as $i=>$case) $_POST['qn'.(1000+$i)]=$case[$column];
    $scores=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0)['raw'];
    $_POST=[];
    foreach ($cases as $i=>$case) illustratedCheck((float)$scores[$i]===$expected,
        "Incorrect score for {$case[0]} key {$case[1]} with student answer {$case[$column]}");
}
foreach ([$molar,$leaf] as $question) {
    $question['approved']=true;
    illustratedCheck(illustratedTable($question)===$question,'Preserve the teacher-approved grading format and points');
}
$first=['type'=>'essay','worksheetImport'=>true,'points'=>2,'approved'=>true,
    'prompt'=>"Complete the table.\nSymbol | Name\nHe | ___",'referenceKey'=>'Helium'];
$second=['type'=>'essay','worksheetImport'=>true,'points'=>1,
    'prompt'=>"Complete the table.\nSymbol | Name\nN | ___",'referenceKey'=>'Nitrogen'];
foreach (['stemStudioMergeTableRows','stemStudioMergeKeyedRows'] as $merge) {
    $draft=['questions'=>[$first,$second]];
    $merge($draft);
    illustratedCheck($draft['questions']===[$first,$second],'Approval of one row cannot extend to another question');
}
echo "Numeric precision, chemical notation and teacher approval boundaries passed\n";
