<?php
// Run php tests/stemstudio_atomic_tables.php. Script the post-transcription
// replies only. A provider agreement is deliberately possible on a bad key.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
$checks=0;

function atomCheck(bool $ok,string $why): void {
    if (!$ok) throw new LogicException($why);
    ++$GLOBALS['checks'];
}
function stemStudioText($s,int $max,bool $required=false): string {
    if (!is_string($s) || mb_strlen($s)>$max || ($required && !trim($s))) throw new LogicException('Invalid text');
    return trim($s);
}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instructions,$input,$role,$schema,$images=null): array {
    global $writer,$reader;
    $op=array_key_first($input);
    if ($op==='cells') return ['results'=>[]]; // No optional synonyms.
    $q=$input[$op][0];
    atomCheck(count($input[$op])===1 && $q['index']===0,'Wrong table owner');
    $entries=[];
    if ($op==='questions') {
        foreach ($q['cellOrder'] as [$r,$c]) {
            $address="$r:$c";
            if (!array_key_exists($address,$writer)) throw new LogicException("Unexpected address $address");
            $value=$writer[$address];
            if ($value===null) { // First writer missed an address. A targeted retry may return it.
                $writer[$address]=$reader[$address];
                continue;
            }
            $entries[]=[$r,$c,$value];
        }
        return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode(array_reverse($entries),JSON_THROW_ON_ERROR)]]];
    }
    atomCheck(in_array($op,['problems','pairs'],true) && isset($q['requestedFields']),'Unexpected verification route');
    foreach ($q['requestedFields'] as $field) {
        $answer=$reader[$field['row'].':'.$field['column']];
        $entries[]=['field'=>$field['field']]+($op==='problems'?['solution'=>$answer]:
            ['check'=>"The independent result is $answer.",'verdict'=>'agree']);
    }
    return ['results'=>[['index'=>0,'fields'=>array_reverse($entries)]]];
}

function atomAssignment(string $case,array $q,bool $allowed): void {
    global $DBH;
    try {
        $native=stemStudioCompileQuestion($q,true);
    } catch (InvalidArgumentException $e) {
        $issue=stemStudioAtomicAnswerIssue($q);
        atomCheck(!$allowed && ($issue===''?str_contains($e->getMessage(),'approve'):
            $issue===$e->getMessage() && str_contains($issue,'Review atomic values')),"$case: ".$e->getMessage());
        return;
    }
    atomCheck($allowed,"$case: unsafe assignment");
    // Full credit for the exact keys in their printed order, including zero.
    // Check also exercises blank and incorrect answers in AssessStandalone.
    atomCheck(stemStudioCheckScoring($DBH,$q,$native)===count(stemStudioResponsePlan($q)),"$case: native scoring");
}

function atomCached(string $case,array $q,bool $valid): void {
    // Simulate a still-authentic older decision on this exact native table.
    unset($q['sourceWarning']);
    $q['sourceCheck']=['version'=>1,'pageHash'=>hash('sha256','synthetic page')];
    $q['answerCheck']='fields';
    $q['answerVerified']=$q['verified']=true;
    $q['answerSeal']=stemStudioAnswerSeal($q);
    atomAssignment("$case cached",$q,$valid);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$q]]));
    $copy=$draft['questions'][0];
    atomCheck($copy['verified']===$valid && empty($copy['approved']) && $copy['table']===$q['table'] &&
        stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))===$draft,"$case: stale check or edited table");
    atomAssignment("$case reopened",$copy,$valid);
}

// Each array in the expected rows represents exactly one printed blank.
// The index after the heading includes any worked examples.
function atomImport(string $case,string $directions,array $rows,bool $ready,array $responses=[],array $blind=[]): array {
    global $writer,$reader;
    $values=$lines=[];
    foreach ($rows as $r=>$row) {
        foreach ($row as $c=>$cell) if (is_array($cell)) {
            $values[$r.':'.($c+1)]=$cell['answer'];
            $row[$c]='___';
        }
        $lines[]=implode(' | ',$row);
    }
    $writer=$responses+$values;
    $reader=$blind+$values;
    $prompt=$directions."\n".implode("\n",$lines);
    $q=['type'=>'essay','worksheetImport'=>true,'sourcePage'=>1,'title'=>'Page 1 · 1','points'=>1,'prompt'=>$prompt];
    $row=['kind'=>'table','parts'=>[],'responses'=>[],'owner'=>0];
    atomCheck(stemStudioInventoryLayout($q,$row,$prompt) && array_map(static fn($field)=>
        $field['row'].':'.$field['column'],stemStudioResponsePlan($q))===array_keys($values),"$case: layout");
    $draft=['questions'=>[$q]];
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    if (!$ready) atomCheck(empty($draft['questions'][0]['verified']),"$case: unsafe source check");
    stemStudioApplyTableKeys($draft);
    $draft=stemStudioNormalizeDraft(stemStudioFinishTables($draft));
    $saved=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true);
    atomCheck(stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($saved))===$draft,"$case: changed on reload");
    $actual=[$rows[0]];
    foreach ($draft['questions'] as $q) {
        atomCheck($q['type']==='table' && $q['prompt']===$directions && empty($q['approved']) && $q['verified']===$ready,
            "$case: changed directions or release decision");
        atomAssignment($case,$q,$ready);
        $start=count($actual)===1?1:2;
        $block=$q['table']['rows'];
        atomCheck(array_slice($block,0,$start)===array_slice($rows,0,$start),"$case: lost header or worked row");
        array_push($actual,...array_slice($block,$start));
    }
    atomCheck($actual===$rows,"$case: changed a given, key, suggestion or position");
    if (!$responses && !$blind && count($draft['questions'])===1) atomCached($case,$q,$ready);
    return $draft;
}

// Exercise repaired keys only after their ordinary review hold was verified.
function atomReviewed(array $draft): void {
    foreach ($draft['questions'] as $q) atomAssignment('reviewed repair',['approved'=>true]+$q,true);
}

function atomAnswer($value): array {return ['answer'=>(string)$value];}
$atoms=[
    ['Lithium','Li',3,'6.94'],['Carbon','C',6,'12.011'],['Sodium','Na',11,'22.990'],['Sulfur','S',16,'32.06'],
    ['Helium','He',2,'4.0026'],['Hydrogen','H',1,'1.008'],['Neon','Ne',10,'20.18'],['Magnesium','Mg',12,'24.305'],
    ['Chlorine','Cl',17,'35.45'],['Boron','B',5,'10.81'],['Beryllium','Be',4,'9.012'],['Oxygen','O',8,'15.999'],
    ['Nitrogen','N',7,'14.007'],['Iron','Fe',26,'55.845'],['Copper','Cu',29,'63.546'],['Zinc','Zn',30,'65.38'],
    ['Fluorine','F',9,'18.998'],['Argon','Ar',18,'39.948'],['Potassium','K',19,'39.098'],['Calcium','Ca',20,'40.078'],
    ['Cobalt','Co',27,'58.933'],['Aluminum','Al',13,'26.982'],
];
$base='Complete the table for neutral atoms.';
$rule=$base.' Round each given atomic mass to the nearest whole number to estimate the mass number.';
$estimate=[['Element','Atomic number','Atomic mass','Mass number','Neutrons']];
$given=[['Element','Atomic number','Mass number (A)','Protons','Neutrons']];
foreach (array_slice($atoms,0,11) as [$name,$symbol,$z,$weight]) {
    $a=(int)round((float)$weight);
    $estimate[]=[$name,(string)$z,$weight,atomAnswer($a),atomAnswer($a-$z)];
    $given[]=[$name,(string)$z,(string)$a,atomAnswer($z),atomAnswer($a-$z)];
}
$verified=atomImport('22 blanks',$rule,$estimate,true)['questions'][0];
$verified['table']['rows'][1][4]['accept']=['5'];
atomCached('wrong alternative',$verified,false);
atomImport('printed isotope masses',$base,$given,true);
atomImport('omitted address',$rule,$estimate,true,['2:4'=>null]);
atomImport('blind disagreement',$rule,$estimate,false,[],['11:5'=>'6']);
atomReviewed(atomImport('missing mass',$rule,$estimate,false,['2:4'=>'?']));
atomReviewed(atomImport('missing neutron',$base,$given,false,['1:5'=>'?']));
// Untyped JSON zero is malformed in both positions. Only hydrogen has zero
// neutrons. Filling lithium with the same zero would silently corrupt its grade.
atomReviewed(atomImport('reconstruct zero',$rule,$estimate,false,['6:5'=>0,'1:5'=>0]));
$wrong=$estimate;
$wrong[1][4]=atomAnswer(5);
atomImport('wrong neutron',$rule,$wrong,false);
$wrong[1][3]=atomAnswer(8);
atomImport('wrong consistent pair',$rule,$wrong,false);
$rejected=['worksheetImport'=>true,'approved'=>true,'type'=>'table','prompt'=>$rule,
    'points'=>4,'table'=>['rows'=>$wrong]];
$accepted=array_replace($rejected,['table'=>['rows'=>$estimate]]);
$attempt=['questions'=>[$accepted,$rejected,array_replace($rejected,['approved'=>false]),$rejected]];
$stored=stemStudioNormalizeDraft($attempt);
$reason=stemStudioAtomicAnswerIssue($rejected);
atomCheck(str_contains($reason,'row 1, column 4') && stemStudioApprovalIssues($attempt,$stored)===
    [['index'=>1,'reason'=>$reason],['index'=>3,'reason'=>$reason]],'Report only retracted approvals, in order');
atomCheck(stemStudioApprovalIssues($stored,$stored)===[] &&
    stemStudioApprovalIssues(['questions'=>[]],['questions'=>[]])===[],'No warning on unchanged or empty drafts');
$wrong=$estimate;
$wrong[1][1]='4';
atomImport('contradictory givens',$rule,$wrong,false);
$wrong=$given;
$wrong[1][4]=atomAnswer(0);
atomImport('preserve typed zero',$base,$wrong,false);
atomImport('retain earlier wrong answer during repair',$base,$wrong,false,['2:5'=>'?']);

foreach (['',' Round atomic masses to the nearest tenth.',' Round the atomic mass in the first row only.',
    ' Do not use rounded atomic masses.'] as $extra) atomImport('unsupported'.$extra,$base.$extra,$estimate,false);
foreach (['Neutron count','No. of neutrons','Neutrons (n⁰)'] as $heading) {
    $other=$estimate;
    $other[0][4]=$heading;
    atomImport($heading,$base,$other,false);
}
atomImport('no neutron column',$base,[['Element','Atomic mass','Mass number'],
    ['Lithium','6.94',atomAnswer(7)],['Carbon','12.011',atomAnswer(12)]],false);
atomImport('sample IDs',$base,[['Sample','Element','Atomic mass','Protons','Neutrons'],
    ['Tray-1','Lithium','6.94',atomAnswer(3),atomAnswer(4)],['Tray-2','Carbon','12.011',atomAnswer(6),atomAnswer(6)]],false);
foreach ([['Li',4],['Be',3]] as [$symbol,$z]) atomImport('identity '.$symbol,$base,[
    ['Element','Symbol','Atomic number'],['Lithium',atomAnswer($symbol),atomAnswer($z)]],false);

$periodic='Use the periodic table to complete this table for neutral atoms.';
$weightRule=$periodic.' Round each atomic mass to the nearest whole number to estimate the mass number.';
$weights=[$estimate[0],['Chlorine','17',atomAnswer('35.45'),atomAnswer(35),atomAnswer(18)],
    ['Lithium','3',atomAnswer('6.94'),atomAnswer(7),atomAnswer(4)]];
atomImport('consistent weights',$weightRule,$weights,true);
$weights[1][2]=atomAnswer('35.8');
atomImport('inconsistent weight',$weightRule,$weights,false);

// Two blocks. Alternate the printed name and symbol, retain the worked row
// and place seven missing mass/neutron pairs on both sides of the split.
$wide=[['Element','Symbol','Mass number','Atomic number','Protons','Neutrons','Electrons'],
    ['Bromine','Br','80','35','35','45','35']];
$missing=[];
foreach ($atoms as [$name,$symbol,$z,$weight]) {
    $r=count($wide);
    $a=(int)round((float)$weight);
    $keep=[$r%2,$r%3===0?4:2];
    if ($r<=10) $keep[]=6;
    $row=[$name,$symbol,$a,$z,$z,$a-$z,$z];
    foreach ($row as $c=>$v) $row[$c]=in_array($c,$keep,true)?(string)$v:atomAnswer($v);
    $wide[]=$row;
    if ($r%3===0) $missing["$r:3"]=$missing["$r:6"]='?';
}
foreach ([true,false] as $express) {
    $directions=$periodic;
    if ($express) $directions.=' If the mass number is missing, round the atomic mass to the nearest whole number.';
    else foreach (array_keys($missing) as $address) {
        [$r,$c]=explode(':',$address);
        $wide[$r][$c-1]=['answer'=>'','roundedSuggestion'=>$wide[$r][$c-1]['answer']];
    }
    $draft=atomImport($express?'rounded':'undetermined',$directions,$wide,false,$missing);
    if ($express) atomReviewed($draft);
    $summary=stemStudioImportSummary($draft);
    atomCheck($summary['questions']===2 && $summary['fields']===101 && $summary['keyed']===($express?101:87) &&
        ($summary['missingTableKeys']??0)===($express?0:14),'Miscounted answers or credited private estimates');
}
atomCheck($engineNoise==='','Unexpected scoring diagnostic');

// A second set checks ion charge, scope, precision and unrelated tables.
$neutral='Complete the table for neutral atoms.';
$ionPrompt='Complete the table for each ion.';
$round='Round each atomic mass to the nearest whole number.';
$ordinary='Complete the table.';
$estimated=[['Element','Atomic mass','Neutrons'],['Cl','35.45',atomAnswer(18)],['C','12.011',atomAnswer(6)]];
$blankMass=[['Element','Mass number','Neutrons'],['Cl',atomAnswer(35),atomAnswer(18)]];
$cases=[
    'ion valid'=>[true,$ionPrompt,[['Ion symbol','Protons','Electrons'],['Mg²⁺',atomAnswer(12),atomAnswer(10)]]],
    'ion wrong electrons'=>[false,$ionPrompt,[['Ion symbol','Protons','Electrons'],['Mg²⁺',atomAnswer(12),atomAnswer(12)]]],
    'grouped ion charges'=>[true,$ionPrompt,[['Ion','Protons','Electrons','Charge'],
        ['Mg^(2+)',atomAnswer(12),atomAnswer(10),atomAnswer('+2')],['Cl^{1-}',atomAnswer(17),atomAnswer(18),atomAnswer('-1')]]],
    'swapped ion signs'=>[false,$ionPrompt,[['Ion','Protons','Electrons','Charge'],
        ['Mg^(2+)',atomAnswer(12),atomAnswer(14),atomAnswer('-2')],['Cl^(−1)',atomAnswer(17),atomAnswer(16),atomAnswer('+1')]]],
    'damaged charge'=>[false,$ionPrompt,[['Ion','Protons','Electrons'],['Mg^(2+}',atomAnswer(12),atomAnswer(10)]]],
    'full nuclear symbol'=>[true,$ordinary,[['Symbol','Mass number','#of Protons','Electrons','Charge'],
        ['²⁴₁₂Mg',atomAnswer(24),atomAnswer(12),atomAnswer(12),atomAnswer(0)],
        ['²⁴₁₂Mg²⁺',atomAnswer(24),atomAnswer(12),atomAnswer(10),atomAnswer('2+')]]],
    'wrong nuclear charge'=>[false,$ordinary,[['Symbol','Mass number','#of Protons','Electrons','Charge'],
        ['²⁴₁₂Mg',atomAnswer(24),atomAnswer(12),atomAnswer(10),atomAnswer('2+')]]],
    'unknown charge from shorthand'=>[false,$ordinary,[['Symbol','Mass number','Protons','Electrons','Charge'],
        ['Mg-24',atomAnswer(24),atomAnswer(12),atomAnswer(12),atomAnswer(0)]]],
    'hyphen reference'=>[true,$neutral,[['Hyphen notation','Nuclear symbol','Protons','Neutrons','Electrons'],
        ['Carbon-14',atomAnswer('¹⁴₆C'),atomAnswer(6),atomAnswer(8),atomAnswer(6)]]],
    'wrong hyphen reference'=>[false,$neutral,[['Hyphen notation','Nuclear symbol','Protons','Neutrons','Electrons'],
        ['Carbon-14',atomAnswer('¹⁴₆C'),atomAnswer(6),atomAnswer(6),atomAnswer(6)]]],
    'abbreviated headings'=>[true,$round,[['Element','#of protons','Avg atomic mass','Mass number','Neutrons'],
        ['C',atomAnswer(6),'12.011',atomAnswer(12),atomAnswer(6)]]],
    'ion swapped electron counts'=>[false,$ionPrompt,[['Ion symbol','Protons','Electrons'],
        ['Mg²⁺','12',atomAnswer(18)],['Cl⁻','17',atomAnswer(10)]]],
    'ion signed charge'=>[true,$ionPrompt,[['Element','Protons','Charge','Electrons'],
        ['Na','11','+1',atomAnswer(10)],['F','9','1−',atomAnswer(10)]]],
    'ion opposite signs'=>[false,$ionPrompt,[['Element','Protons','Charge','Electrons'],
        ['Na','11','+1',atomAnswer(12)],['F','9','1−',atomAnswer(8)]]],
    'neutral electrons alone'=>[false,$neutral,[['Element','Electrons'],['Na',atomAnswer(10)],['Al',atomAnswer(14)]]],
    'neutral aliases'=>[true,'All atoms are neutral. Complete the table.',
        [['Element','Mass number','p⁺','n⁰','e⁻'],['C','14',atomAnswer(6),atomAnswer(8),atomAnswer(6)]]],
    'neutral aliases wrong'=>[false,$neutral,[['Element','Mass number','p⁺','n⁰','e⁻'],
        ['C','14',atomAnswer(8),atomAnswer(6),atomAnswer(8)]]],
    'mass number alone'=>[false,$ordinary,[['Element','Mass number'],['Cl',atomAnswer(35)],['O',atomAnswer(16)]]],
    'real isotope'=>[true,'Complete the table for chlorine-35.',$blankMass],
    'tray is not isotope'=>[false,'Complete the table for tray Cl-35. Its mass number is unknown.',$blankMass],
    'temperature is not isotope'=>[false,'The sample was stored at 25C. Complete the chart.',
        [['Element','Mass number','Neutrons'],['C',atomAnswer(25),atomAnswer(19)]]],
    'decimal split'=>[false,$round,[['Element','Atomic mass','Mass number','Neutrons'],['C','12. 99',atomAnswer(99),atomAnswer(93)]]],
    'competing mass number'=>[false,$round.' For carbon, use a mass number of 14.',$estimated],
    'competing isotope'=>[false,$round.' Use Cl-37 for chlorine.',$estimated],
    'competing isotope in words'=>[false,$round.' Use carbon 14 for carbon.',$estimated],
    'competing neutron count'=>[false,$round.' Carbon has 8 neutrons.',$estimated],
    'ordinary all-row direction'=>[true,'Complete each row. '.$round,$estimated],
    'rounding applicable'=>[true,$round,$estimated],
    'standard weights in order'=>[true,$round,[['Element','Standard atomic weight','Mass number','Neutrons'],
        ['C','12.011',atomAnswer(12),atomAnswer(6)],['O','15.999',atomAnswer(16),atomAnswer(8)]]],
    'standard weights crossed'=>[false,$round,[['Element','Standard atomic weight','Mass number','Neutrons'],
        ['C','15.999',atomAnswer(16),atomAnswer(10)],['O','12.011',atomAnswer(12),atomAnswer(4)]]],
    'commerce charge'=>[true,'Complete the table. Each ticket costs $2.',
        [['Tickets','Charge'],['3',atomAnswer(6)],['7',atomAnswer(14)]]],
];
foreach (['Mg²⁺'=>true,'Mg⁻'=>false,'Ca²⁺'=>false] as $symbol=>$ready) {
    $cases['ion symbol '.$symbol]=[$ready,$ionPrompt,[['Element name','Ion symbol','Electrons','Protons','Charge'],
        ['Magnesium',atomAnswer($symbol),'10',atomAnswer(12),'2+']]];
}
foreach ($cases as $case=>[$ready,$directions,$rows]) atomImport($case,$directions,$rows,$ready);

// Some printed tables put the raised sign before the magnitude. Use only
// the given symbol and charge, even if both scripted solvers agree.
$signed=[['Ion','Number of Protons','Number of Electrons'],
    ['Zn⁺²',atomAnswer(30),atomAnswer(28)],['Na⁺¹',atomAnswer(11),atomAnswer(10)],
    ['N⁻³',atomAnswer(7),atomAnswer(10)],['O⁻²',atomAnswer(8),atomAnswer(10)],
    ['Br⁻¹',atomAnswer(35),atomAnswer(36)],['Fe⁺³',atomAnswer(26),atomAnswer(23)]];
atomImport('raised sign first',$ionPrompt,$signed,true);
atomImport('raised sign first, blind disagreement',$ionPrompt,$signed,false,[],['1:3'=>'32']);
atomImport('raised charges contradict neutrality',$neutral,$signed,false);
$empty=$signed;
$wanted=[];
foreach (array_slice($signed,1,null,true) as $r=>$row) {
    $empty[$r][1]=$empty[$r][2]=atomAnswer('');
    $wanted[$r]=[1=>$row[1]['answer'],2=>$row[2]['answer']];
}
$derived=stemStudioAtomicTableCheck($ionPrompt,$empty);
atomCheck($derived['checked']===12 && $derived['fill']===$wanted && !$derived['notice'],
    'Could not derive every count from the printed ion alone');
foreach (['reversed positive'=>[1,3,32], 'reversed negative'=>[4,3,6], 'wrong proton'=>[3,2,8]] as $why=>[$r,$c,$value]) {
    $bad=$signed;
    $bad[$r][$c-1]=atomAnswer($value);
    atomImport($why,$ionPrompt,$bad,false);
}
foreach (['Zn⁺2','Zn+²','Zn⁺⁰','Zn⁺²⁺','Zn⁺²²','Zn⁻₁','Xx⁺²','CO⁺²','Zn⁺² note','²⁴Zn⁺²'] as $invalid)
    atomCheck(stemStudioAtomicIdentity($invalid)===null,'Ambiguous, invalid or mixed charge '.$invalid);

// Give both scripted readers the same result. A contradictory instruction,
// period, weight or charge must survive neither first import nor a cached check.
$heading=['Element','Charge','Electrons','Protons'];
atomImport('charge corroborates neutral',$neutral,[$heading,['Sodium','0',atomAnswer(11),atomAnswer(11)]],true);
atomImport('charge contradicts neutral',$neutral,[$heading,['Sodium','+1',atomAnswer(10),atomAnswer(11)]],false);
atomImport('explicit charge in caption','Complete the table for sodium ions with charge +1.',
    [$heading,['Sodium','-1',atomAnswer(12),atomAnswer(11)]],false);
atomImport('period contradicts identity',$ordinary,[['Element','Period','Mass number','Protons','Neutrons'],
    ['Lithium','5','7',atomAnswer(3),atomAnswer(4)]],false);
atomImport('printed average contradicts element',$ordinary,[['Element','Atomic mass','Mass number','Protons','Neutrons'],
    ['Carbon','21.09','14',atomAnswer(6),atomAnswer(8)]],false);
atomImport('caption disagrees with row','Complete the table for chlorine.',
    [['Element','Mass number','Protons','Neutrons'],['Oxygen','16',atomAnswer(8),atomAnswer(8)]],false);
foreach (['Neutrons (# of n)','# of Neutrons (n°)'] as $heading)
    atomImport('header '.$heading,$ordinary,[['Element','Mass number','Protons',$heading],
        ['Carbon','14',atomAnswer(6),atomAnswer(7)]],false);
foreach ([7=>true,8=>false] as $mass=>$valid) {
    atomImport('rounded header '.$mass,$round,[['Element','Atomic mass','Rounded atomic mass','Protons','Neutrons'],
        ['Lithium','6.94',(string)$mass,atomAnswer(3),atomAnswer($mass-3)]],$valid);
    atomImport('separate rounded answer '.$mass,$periodic,[['Element','Atomic number','Rounded atomic mass','Protons'],
        ['Lithium','3',atomAnswer($mass),atomAnswer(3)]],$valid);
}
$exception='Complete the table for neutral atoms except for lithium, which has lost one electron.';
foreach ([2,3] as $answer) {
    $rows=[['Element','Mass number','Electrons','Protons'],['Oxygen','16',atomAnswer(8),atomAnswer(8)],
        ['Lithium','7',atomAnswer($answer),atomAnswer(3)]];
    $draft=atomImport('exception '.$answer,$exception,$rows,false);
    $review=stemStudioAtomicOptions($draft['questions'][0]);
    atomCheck($review['issue']!=='' && !$review['changes'],'No inferred correction for a mixed charge instruction');
    if ($answer===2) atomReviewed($draft);
}
foreach (['the nearest whole number'=>['7','6.94'],'two decimal places'=>['6.94','6.9'],
        'the nearest tenth'=>['6.9','6.94']] as $precision=>[$right,$wrong]) {
    foreach ([$right,$wrong] as $value) {
        atomImport($precision.' '.$value,'Use the periodic table. Round the atomic weight to '.$precision.'.',
            [['Element','Atomic weight','Protons'],['Lithium',atomAnswer($value),atomAnswer(3)]],$value===$right);
    }
}
foreach (['Show the subtraction for each neutron count.', 'Write each neutron count as a subtraction equation.',
    'Include the calculation used to find the number of neutrons.'] as $work) {
    atomImport($work,$neutral.' '.$work,[['Element','Mass number','Protons','Neutrons'],
        ['Carbon','14',atomAnswer(6),atomAnswer(8)]],false);
}
$workRows=[['Element','Mass number','Protons','Neutrons (show your work)'],['Carbon','14',atomAnswer(6),atomAnswer(8)]];
atomImport('show work in column heading',$neutral,$workRows,false);
$answerless=[['Sample','Symbol','Atomic number','Mass number','Neutrons'],
    ['Tray A',atomAnswer('C'),atomAnswer(6),atomAnswer(''),atomAnswer('')]];
stemStudioRoundedMassSuggestions($answerless,$periodic);
atomCheck(!isset($answerless[1][3]['roundedSuggestion']),'Writer-supplied identity cannot establish its own mass estimate');

$malformed=[['element'=>'Element','p'=>'Protons','n'=>'Neutrons','a'=>'Mass number'],
    ['element'=>'C','p'=>atomAnswer(7),'n'=>atomAnswer(8),'a'=>'14']];
foreach ([$malformed,[array_fill(0,13,'Protons'),array_fill(0,13,atomAnswer(1))],
    [$estimated[0],['C',atomAnswer(7)]]] as $rows) {
    $item=['worksheetImport'=>true,'type'=>'table','points'=>2,'prompt'=>$ordinary,'table'=>['rows'=>$rows]];
    stemStudioNormalizeDraft(['questions'=>[$item]]);
    $review=stemStudioAtomicTableCheck($ordinary,$rows,true);
    atomCheck($review['notice']!=='' && !$review['changes'] && !$review['fill'],'Malformed layout must not suggest answers');
}

echo "$checks atomic table import, cached verification and native scoring checks passed\n";
