<?php
// php tests/stemstudio_checker_wording.php — the import's local checks read a
// checker's ordinary wording (a degree mark, subscript digits, a column's
// counted noun, a cell stated as a sentence) without ever accepting a
// different result. Every card goes through the whole import check with a
// scripted reader. No model call.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused',
    'stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
function stemStudioModelReady(string $unused): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instruction,$input,$task,$schema,$images): array {
    global $script;
    $compare=isset($input['pairs']);
    $results=[];
    foreach ($input[$compare?'pairs':'problems']??[] as $problem) {
        if (!isset($problem['requestedFields'])) continue;
        $fields=[];
        foreach ($problem['requestedFields'] as $address) {
            $id=$address['field'];
            $fields[]=['field'=>$id]+($compare
                ? ['check'=>$script['check'][$id-1]??'The worksheet supports this key for this field.',
                    'verdict'=>$script['verdict']??'agree']
                : ['solution'=>$script['solution'][$id-1]]);
        }
        $results[]=['index'=>$problem['index'],'fields'=>$fields];
    }
    return ['results'=>$results];
}
$count=0;
function wordingCheck(bool $ok,string $why): void {
    global $count;
    ++$count;
    if (!$ok) throw new RuntimeException($why);
}
function wordingRun(array $card,array $reader): bool {
    global $script;
    $script=$reader;
    $draft=['questions'=>[$card]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return ($draft['questions'][0]['answerCheck']??null)==='fields' && !empty($draft['questions'][0]['verified']);
}
function wordingNumber(string $prompt,string $key): array {
    return ['worksheetImport'=>true,'type'=>'number','title'=>'Card','points'=>1,'prompt'=>$prompt,'number'=>$key,
        'tolerance'=>'0','responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
}
function wordingTable(string $directions,string $head,array $rows,array $keys): array {
    $prompt=$directions."\n".$head."\n".implode("\n",array_map(static fn($row)=>"$row | ___",$rows));
    $table=stemStudioSourceResponseTable($prompt);
    wordingCheck($table!==null,'The example is not a response table');
    return ['worksheetImport'=>true,'type'=>'essay','title'=>'Card','points'=>count($keys),'prompt'=>$prompt,
        'tableCells'=>$keys,'referenceKey'=>stemStudioTableReference($table,$keys)];
}

// A degree mark is the unit of a requested angle.
$angle=wordingNumber('Find the measure of the unknown angle in the triangle.','67');
$said=static fn(string $result)=>['solution'=>["The three angles make a straight angle.\nFinal answer: $result"]];
foreach (['67°','67 degrees','67'] as $result)
    wordingCheck(wordingRun($angle,$said($result)),"The right angle '$result' was held");
foreach (['66°','67.5°','67 cm','67 rad','67 m','113°'] as $result)
    wordingCheck(!wordingRun($angle,$said($result)),"'$result' was accepted for 67 degrees");
wordingCheck(!wordingRun(['number'=>'66']+$angle,$said('67°')),'A wrong angle key was verified');
wordingCheck(!wordingRun($angle,$said('67°')+['verdict'=>'disagree']),'A disagreeing audit was ignored');
wordingCheck(!wordingRun($angle,$said('67°')+['check'=>['The unknown angle is 66°.']]),'A different audited angle was accepted');
foreach (['Find the length of the side opposite the unknown angle.',
    'Find the measure of the unknown angle in radians.',
    'Find the angle sum of the polygon.',
    'Find the measure of angle A and the length of side AB.',
    'How many angles are obtuse?',
    'Find the temperature.'] as $ask) {
    wordingCheck(wordingRun(wordingNumber($ask,'67'),$said('67')),"The example card cannot be checked: $ask");
    wordingCheck(!wordingRun(wordingNumber($ask,'67'),$said('67°')),"A degree mark was read into: $ask");
}

// Subscript digits print the same formula.
$formulas=static fn(array $keys)=>wordingTable('Write the formula of each compound.','Compound | Formula',
    ['calcium chloride','carbon monoxide'],$keys);
$right=['solution'=>['CaCl₂','CO']];
wordingCheck(wordingRun($formulas(['CaCl2','CO']),$right),'Subscript digits held a right formula');
foreach ([['CaCl₃','CO'],['CaCl₂','Co'],['Ca₂Cl','CO'],['CaCl²','CO']] as $other)
    wordingCheck(!wordingRun($formulas(['CaCl2','CO']),['solution'=>$other]),'A different formula passed: '.implode(', ',$other));
wordingCheck(!wordingRun($formulas(['CaCl3','CO']),$right),'A wrong formula key was verified');
wordingCheck(!wordingRun($formulas(['CaCl2','CO']),$right+['verdict'=>'uncertain']),'An unsure audit was ignored');
foreach (['log₂8'=>'log28','Ca²⁺'=>'Ca2','x₁2'=>'x12','SO₄²⁻'=>'SO42'] as $printed=>$plain)
    wordingCheck(stemStudioFieldContradicts(['type'=>'cell','answer'=>$plain],$printed),"$printed was read as $plain");
wordingCheck(!stemStudioFieldContradicts(['type'=>'cell','answer'=>'H2SO4'],'H₂SO₄'),'H₂SO₄ is not H2SO4');
wordingCheck(!stemStudioFieldContradicts(['type'=>'cell','answer'=>'Fe2O3'],'Fe₂O₃') &&
    stemStudioFieldContradicts(['type'=>'cell','answer'=>'Fe2O3'],'Fe₃O₂'),'Iron oxide counts');

// A column's own counted noun is its unit.
$bars=static fn(array $keys)=>wordingTable('Count the grid squares under each bar.','Bar | Height (squares)',
    ['Red','Blue'],$keys);
$counted=['solution'=>["Red reaches the third line.\nFinal answer: 3 squares","Final answer: 5"],
    'check'=>['The red top is about 40 px above the axis, which is 3 squares.','The blue bar is 5 squares.']];
wordingCheck(wordingRun($bars(['3','5']),$counted),'A note naming the counted squares held a right key');
wordingCheck(!wordingRun($bars(['4','5']),$counted),'A wrong count key was verified');
foreach (['which is 4 squares','which is 3 px','which is 3 cm','which is 40 px','which is 3 half squares'] as $end)
    wordingCheck(!wordingRun($bars(['3','5']),['solution'=>['3','5'],
        'check'=>["The red top is above the axis, $end."]]),"A note ending '$end' was accepted for 3");
foreach (['4 squares','3 cm','3 boxes'] as $result)
    wordingCheck(!wordingRun($bars(['3','5']),['solution'=>[$result,'5']]),"'$result' was accepted for 3 squares");
wordingCheck(stemStudioColumnCount('Height (squares)')==='squares','The counted noun was not read');
foreach (['Height (cm)','Time (seconds)','Cost (dollars)','Angle (degrees)','Length (px)','Height','(squares) measured'] as $head)
    wordingCheck(stemStudioColumnCount($head)===null,"$head names no plain count");

// A cell can be stated as a sentence naming its own column and row.
$symbols=static fn(array $keys)=>wordingTable('Use a periodic table.','Element | Atomic Symbol',['Neon','Calcium'],$keys);
$sentences=['solution'=>['The atomic symbol for neon is Ne.','Atomic symbol of Calcium is Ca']];
wordingCheck(wordingRun($symbols(['Ne','Ca']),$sentences),'A stated cell was held');
wordingCheck(!wordingRun($symbols(['Na','Ca']),$sentences),'A wrong symbol key was verified');
foreach (['The atomic symbol for neon is Na.','The atomic symbol for neon is not Ne.',
    'The atomic symbol for neon is Ne or Na.','The atomic symbol for neon is NE.',
    'The atomic symbol for sodium is Ne.','The mass number for neon is Ne.',
    'The atomic symbol for neon is Ne?','Some say the atomic symbol for neon is Ne.'] as $sentence)
    wordingCheck(!wordingRun($symbols(['Ne','Ca']),['solution'=>[$sentence,'Ca']]),"Accepted: $sentence");

// A symbol's case is part of the row it names.
$names=static fn(array $rows,array $keys)=>wordingTable('Name what each symbol stands for.','Symbol | Name',$rows,$keys);
$cobalt=['solution'=>['The name of Co is cobalt.','The name of Ni is nickel.']];
wordingCheck(wordingRun($names(['Co','Ni'],['cobalt','nickel']),$cobalt),'A stated name was held');
wordingCheck(!wordingRun($names(['CO','Ni'],['cobalt','nickel']),$cobalt),'Co was read as the CO row');
foreach ([['CO','Co'],['Co','CO'],['pH','PH'],['mRNA','MRNA']] as [$row,$other])
    wordingCheck(stemStudioCellSentence([['Symbol','Name'],[$row,'___']],['row'=>1,'column'=>2],"The name of $other is x.")
        !=='x',"$other was read as $row");

echo "OK ($count checks)\n";
