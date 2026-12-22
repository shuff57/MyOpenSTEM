<?php
// Offline regression for a periodic chart with given examples and 80 responses.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('w',32)];
$imasroot='';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';

function wideCheck(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function wideReject(array $rows,string $label): void {
    try {
        stemStudioCompileQuestion(['type'=>'table','points'=>1,'table'=>['rows'=>$rows]],true);
    } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('Accepted '.$label);
}
$chart=[
    '___ | Element | Symbol | Atomic Number | # of protons | # of electrons | Atomic Mass | Rounded Atomic Mass | (show work) # of Neutrons | Period',
    '1 | Oxygen | O | 8 | 8 | 8 | 15.999 | 16 | 16 - 8 = 8 | 2',
];
$answers=[];
foreach ([
    ['Helium','He',2,'4.0026',1],['Lithium','Li',3,'6.94',2],['Beryllium','Be',4,'9.0122',2],
    ['Boron','B',5,'10.81',2],['Carbon','C',6,'12.011',2],['Nitrogen','N',7,'14.007',2],
    ['Fluorine','F',9,'18.998',2],['Neon','Ne',10,'20.180',2],['Sodium','Na',11,'22.990',3],
    ['Hydrogen','H',1,'1.008',1]
] as [$name,$symbol,$z,$mass,$period]) {
    $chart[]=count($chart).' | '.$name.str_repeat(' | ___',8);
    $rounded=(int)round((float)$mass);
    array_push($answers,$symbol,(string)$z,(string)$z,(string)$z,$mass,(string)$rounded,
        "$rounded − $z = ".($rounded-$z),(string)$period);
}
$prompt="Use the periodic table to fill in the below chart.\n".implode("\n",$chart);
$table=stemStudioPromptTable($prompt);
wideCheck($table && count($table['rows'])===12 && count($table['blanks'])===80 &&
    $table['blanks'][0]===[2,2] && $table['blanks'][79]===[11,9],'Transcription changed the response locations');
wideCheck(stemStudioPromptTable('| '.implode(" |\n| ",$chart).' |')['rows']===$table['rows'],'Outer pipes changed column positions');
$twelve=stemStudioPromptTable(implode("\n",array_map(fn($s)=>$s.' | given | fixed',$chart)));
wideCheck(count($twelve['rows'][0])===12 && $twelve['blanks']===$table['blanks'],'Twelve columns changed the response locations');
wideCheck(stemStudioPromptTable(implode("\n",array_map(fn($s)=>$s.' | given | fixed | extra',$chart)))===null,'Parsed 13 columns');
wideCheck(stemStudioPromptTable(str_replace('1 | Oxygen','___ | Oxygen',$prompt))===null,'Parsed 81 responses');
$item=['type'=>'essay','worksheetImport'=>true,'points'=>1,'prompt'=>$prompt,'tableCells'=>$answers,
    'referenceKey'=>stemStudioTableReference($table,$answers)];
$draft=['questions'=>[$item]];
stemStudioApplyTableKeys($draft);
wideCheck($draft['questions'][0]['type']==='table' && !stemStudioVerifiedArithmetic($draft['questions'][0]),
    'Conversion must not approve an unchecked key');
stemStudioRecordCheck($item,'blind');
$draft=['questions'=>[$item]];
stemStudioApplyTableKeys($draft);
$graded=$draft['questions'][0];
$rows=$graded['table']['rows'];
wideCheck($graded['type']==='table' && $graded['points']===80 && stemStudioVerifiedArithmetic($graded),'Verified key lost');
wideCheck($rows[1]===$table['rows'][1] && array_column($rows,0)===array_column($table['rows'],0) &&
    array_column($rows,1)===array_column($table['rows'],1),'Worked example or row labels shifted');
wideCheck(array_column(stemStudioTableAnswerCells($graded),'answer')===$answers,'Answer keys shifted');
$question=stemStudioCompileQuestion($graded,true);
$graded['table']['rows'][11][9]['answer']='2';
wideCheck(!stemStudioVerifiedArithmetic($graded),'Editing the last cell retained approval');
$twelveRows=array_map(fn($row)=>[...$row,'given','fixed'],$rows);
wideCheck(count(stemStudioTableAnswerCells(['table'=>['rows'=>$twelveRows]]))===80,'Rejected 12 columns');
wideReject(array_map(fn($row)=>[...$row,'extra'],$twelveRows),'13 columns');
$extra=$rows;
$extra[1][9]=['answer'=>'2'];
wideReject($extra,'81 graded responses');
$ragged=$rows;
array_pop($ragged[11]);
wideReject($ragged,'ragged last row');
$tall=array_fill(0,41,array_fill(0,10,'given'));
$tall[40][9]=['answer'=>'2'];
wideCheck(count(stemStudioTableAnswerCells(['table'=>['rows'=>$tall]]))===1,'Rejected 40 data rows');
$tall[]=array_fill(0,10,'given');
wideReject($tall,'41 data rows');
$render=stemStudioStandalone($DBH,$question,7,true)->displayQuestion(0,['showans'=>false,'includeans'=>false]);
$html=filter($render['html']);
wideCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) && !str_contains($html,'4.0026'),
    'Student render failed or leaked the key');
wideCheck(substr_count($html,'<table')===1 && substr_count($html,'scope="col"')===10 &&
    substr_count($html,'scope="row"')===11 && str_contains($html,'overflow-x:auto') &&
    str_contains($html,'position:sticky') && str_contains($html,'tabindex="0"'),'Missing headers or horizontal scroll');
preg_match_all('/<th scope="row"[^>]*>([^<]+)<\/th>/',$html,$labels);
wideCheck($labels[1]===array_column(array_slice($rows,1),1),'Row headings should identify the elements');
preg_match_all('/\bid="qn(\d+)"/',$html,$ids);
wideCheck(array_map('intval',$ids[1])===range(1000,1079),'Expected one ordered box per response');
wideCheck(substr_count($html,'<textarea')===10 && stemStudioCheckScoring($DBH,$draft['questions'][0],$question)===70,
    'Ten written calculations must remain separate from the 70 auto-graded values');
foreach ($answers as $i=>$answer) $_POST['qn'.(1000+$i)]=$answer;
$_POST['qn1000']='he';
$_POST['qn1079']='2';
$raw=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0)['raw'];
$_POST=[];
foreach ($answers as $i=>$answer) {
    if ($i%8===6) continue;
    wideCheck(isset($raw[$i]) && (float)$raw[$i]===(in_array($i,[0,79],true)?0.0:1.0),'Misgraded part '.($i+1));
}
// A different chart may have 80 machine-graded values. Exercise the last index there too.
$numeric=['type'=>'table','points'=>80,'table'=>['rows'=>[array_fill(0,10,'Measurement')]]];
for ($n=1;$n<=10;$n++) {
    $numeric['table']['rows'][]=[(string)$n,'Trial '.$n,...array_fill(0,8,['answer'=>'5'])];
}
wideCheck(stemStudioCheckScoring($DBH,$numeric,stemStudioCompileQuestion($numeric,true))===80,
    'Expected all 80 numeric responses to be graded');
if (in_array('--html',$argv,true)) {
    echo $html;
    exit;
}
echo "Wide-table import, verification, native rendering and grading passed\n";
