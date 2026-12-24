<?php
// Independent field solutions are synthetic. The comparator deliberately
// agrees even on a conflict, so every blocked pair exercises a local veto.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
function quantityAssert(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function stemStudioModelReady(string $task): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'test-draft'],
        'hint'=>['provider'=>'claude','model'=>'test-solver']]];
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $calls,$solutions,$verdict;
    $calls[]=array_key_first($input);
    $problem=$input['problems'][0]??$input['pairs'][0];
    $fields=[];
    foreach ($problem['requestedFields'] as $slot) {
        $id=$slot['field'];
        if (isset($input['problems'])) {
            quantityAssert(!isset($slot['proposed']) && !isset($slot['independent']),'Private key in solver request');
            $fields[]=['field'=>$id,'solution'=>$solutions[$id-1]];
        } else {
            $fields[]=['field'=>$id,'check'=>'The requested field is supported by the supplied computation.','verdict'=>$verdict];
        }
    }
    return ['results'=>[['index'=>$problem['index'],'fields'=>array_reverse($fields)]]];
}
function quantityQuestion(string $prompt,array $parts=[],string $kind='value'): array {
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>$parts,'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>array_fill(0,max(1,count($parts)),['kind'=>$kind,'box'=>[]])];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
    return $q;
}
function quantityCheck(array $item,array $answers,bool $passes,string $review='agree'): array {
    global $calls,$solutions,$verdict;
    $calls=[];
    $solutions=$answers;
    $verdict=$review;
    $draft=['questions'=>[$item]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $expected=($passes || $review!=='agree')?['problems','pairs']:['problems'];
    $label=$item['prompt'].' / '.implode(', ',$answers);
    quantityAssert($calls===$expected,'Wrong verification route for '.$label);
    if (isset($item['tableCells'])) stemStudioApplyTableKeys($draft);
    $q=stemStudioNormalizeDraft($draft)['questions'][0];
    quantityAssert(!empty($q['verified'])===$passes && isset($q['answerSeal'])===$passes,
        'Unexpected approval after save for '.$label);
    try {
        stemStudioCompileQuestion($q,true);
        quantityAssert($passes,'Published a contradictory answer for '.$label);
    } catch (InvalidArgumentException $e) {
        quantityAssert(!$passes && str_contains($e->getMessage(),'approve'),'Unexpected block for '.$label);
    }
    return $q;
}
function quantityScore(array $item,array $responses): array {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    $_POST=$responses;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    quantityAssert(empty($result['errors']),'Unexpected student scoring error');
    return array_map('floatval',$result['raw']);
}
foreach ([
    ['Convert 2.5 liters to milliliters.','2500','25','2500 mL','2.5 L'],
    ['A 6 kg crate experiences a 12 N net force. Acceleration = ___ m/s²','2','72','2 m/s²','200 cm/s^2'],
    ['Dilute 10 mL of 0.50 M solution to 100 mL. Concentration = ___ M','0.05','5','0.05 M','50 mM'],
    ['What is the probability of getting two heads on two fair coin tosses?','0.25','0.5','1/4','\( \frac{2}{8} \)'],
    ['What percent is 4 of 10? ___%','40','4','40%','40 %'],
    ['How many meters are in 5 kilometers?','5000','500','5,000','5 km'],
    ['A sample contains 0.003 g of NaCl. Enter the mass in grams.','0.003','0.03','3 × 10⁻³ g','3 × 10^{-3} g'],
] as [$prompt,$right,$wrong,$answer,$alternate]) {
    $q=quantityQuestion($prompt);
    $bad=$q;
    stemStudioApplySingleResponse($bad,'number',$wrong);
    quantityCheck($bad,[$answer],false);
    stemStudioApplySingleResponse($q,'number',$right);
    $saved=quantityCheck($q,[$alternate],true);
    quantityAssert(quantityScore($saved,['qn0'=>$right])===[1.] && quantityScore($saved,['qn0'=>$wrong])===[0.],
        'Wrong native award for '.$prompt);
    quantityCheck($q,[$answer],false,'uncertain');
}
$pair=quantityQuestion('Read both measurements.',['a. Mass ___ g','b. Volume ___ mL']);
stemStudioApplyFieldKeys($pair,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>1,'type'=>'number','answer'=>'2'],['field'=>2,'type'=>'number','answer'=>'2']
]],stemStudioPendingFields($pair));
quantityCheck($pair,['2 mL','2 g'],false);
quantityCheck($pair,['2000 mg','0.002 L'],true);
$shared=quantityQuestion('Enter all lengths in centimeters.',['a. Length of AB ___','b. Length of CD ___']);
stemStudioApplyFieldKeys($shared,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>1,'type'=>'number','answer'=>'10'],['field'=>2,'type'=>'number','answer'=>'15']
]],stemStudioPendingFields($shared));
quantityCheck($shared,['0.1 m','150 mm'],true);
quantityCheck($shared,['0.1 m','Final answer: 150 m'],false);

$table=['worksheetImport'=>true,'type'=>'essay','points'=>2,'tableCells'=>['2500','0.75'],
    'prompt'=>"Complete the table.\nSample | Volume (mL) | Volume (L)\nA | ___ | 2.5\nB | 750 | ___"];
$table['referenceKey']=stemStudioTableReference(stemStudioSourceResponseTable($table['prompt']),$table['tableCells']);
quantityCheck($table,['2.5 L','750 L'],false);
$saved=quantityCheck($table,['2.5 L','750 mL'],true);
quantityAssert(quantityScore($saved,['qn1000'=>'2500','qn1001'=>'750'])===[1.,0.],'Table column mix-up');
foreach ([
    ['2','2 min','s',true],['120','2 min','s',false],['1','1/0',null,true],
    ['0.02','1/60 min','min',true],['5','5,00',null,true],['1','1 × 10^{0',null,true],
    ['1','1.00000000000000001 g','g',true],['0.1','100.00000000000000001 mg','g',true],
    ['0.1','100.00000000000000000 mg','g',false],['1','1 ML','mL',true],
    ['2','2 widgets','m',true],['1','1 cm³','mL',false],['−3','-300 cm','m',false],
    ['1','1 g/mL','kg/m³',true],['1000','1 g/mL','kg/m³',false],
    ['10','36 km/h','m/s',false],['10','36 km/h','mi',true],
    ['36','$20',null,true],['20','$20.00','$',false],['-20','−$20.00','$',false],
    ['0.25','25 cents','$',false],['20','€20','$',true],['1000','$1,000.00','$',false],
    ['8','8 months','months',false],['8','9 months','months',true],['8','8 years','months',true],
    ['0.05','5%',null,false],['1','The equation gives 1 after substitution.',null,false],
] as [$value,$other,$target,$conflict]) {
    quantityAssert(stemStudioFieldContradicts(['type'=>'number','answer'=>$value],$other,$target)===$conflict,
        'Quantity mismatch for '.$other);
}
quantityAssert(stemStudioDestinationUnit('Time: ____ months')==='months' &&
    stemStudioDestinationUnit('Price: $___')==='$','Missing calendar or currency context');
quantityAssert(stemStudioFieldContradicts(['type'=>'essay','answer'=>'Yes'],'No.') &&
    stemStudioFieldContradicts(['type'=>'essay','answer'=>'False, it changes.'],'True') &&
    !stemStudioFieldContradicts(['type'=>'essay','answer'=>'Nonsense'],'Yes'),'Opposing binary responses');
quantityAssert(stemStudioLocalFieldConflict('Convert 2.5 L to mL.','25 mL') &&
    !stemStudioLocalFieldConflict('Convert 2.5 L to mL.','2500 mL'),'Missed a local conversion conflict');
quantityAssert(!stemStudioLocalFieldConflict('Write each as a percent. Round to the nearest tenth of a percent. 0.325','32.5%'),
    'A requested percentage was compared as a decimal ratio');
$label=quantityQuestion('Name the most abundant gas in dry air. ___',[],'label');
$wrong=$label;
stemStudioApplySingleResponse($wrong,'label','Oxygen');
foreach (['Nitrogen','Nitrogen.','NITROGEN!','Nitrogen?'] as $solution) quantityCheck($wrong,[$solution],false);
stemStudioApplySingleResponse($label,'label','Nitrogen');
quantityCheck($label,['Nitrogen'],true);
quantityCheck($label,['nitrogen.'],true);
quantityCheck($label,['Nitrogen?'],false);
quantityCheck($label,['Nitrogen...'],false);
quantityCheck($label,['Nitrogen.'],false,'uncertain');
$symbol=quantityQuestion('Name this chemical element. Write its chemical symbol ___',[],'label');
stemStudioApplySingleResponse($symbol,'label','Co');
quantityAssert(!empty($symbol['casesensitive']),'Expected a case-sensitive symbol');
quantityCheck($symbol,['Co.'],true);
quantityCheck($symbol,['CO.'],false);
quantityCheck($symbol,['Answer: CO'],false);
quantityCheck($symbol,['\(\mathrm{CO}\)'],false);
quantityCheck($symbol,['Final answer: **Co**'],true);
foreach (['Final answer: **unknown**','\boxed{?}','\(\mathrm{unresolved}\)','Result: [blank]'] as $unresolved) {
    quantityAssert(!stemStudioFieldAnswer($unresolved),'An unresolved result with formatting looked like an answer');
    quantityCheck($symbol,[$unresolved],false);
}
foreach ([
    ['Find x in this relationship. ___','4','x = 9','\(x=4\)'],
    ['Read the mass. ___ kg','6','Mass = 5 kg','Mass: \boxed{6000\,\mathrm{g}}'],
    ['Find the perimeter in mm. ___','8','\boxed{4}','Result: 8'],
    ['Find the momentum. ___ kg·m/s','5','30 kg·m/s','5 N s'],
    ['Read the acceleration. ___ m/s²','2','a = 5 m / s²','\[a = 200\,\mathrm{cm/s}^{2}\]'],
    ['Read the time. ___ s','7','7?','Solution: $7$'],
] as [$prompt,$answer,$bad,$good]) {
    $quantity=quantityQuestion($prompt);
    stemStudioApplySingleResponse($quantity,'number',$answer);
    quantityCheck($quantity,[$bad],false);
    quantityCheck($quantity,[$good],true);
}
// A single task still sends an empty parts list. Check its prompt instead
// of treating the lack of multipart captions as a successful comparison.
foreach ([
    ['Give the final mass. ___ kg','6','Final mass: ','6 kg','8 kg'],
    ['Find the total distance for A. ___ m','4','Total distance for A = ','400 cm','410 cm'],
    ['Determine the net force. ___ N','15','Net force on the cart: ','15 N','-15 N'],
    ['What is the potential energy? ___ J','12','**Potential energy:** ','\(12\ \mathrm{J}\)','14 J'],
    ['Give the time at mile 7. ___ s','32','Time at mile 7: ','32 s, from the plot.','13 s, from the plot.'],
    ['How many tiles are shaded? ___','17','Shaded tiles: ','17','15'],
    ['What is the greatest common factor? ___','5','Greatest common factor: ','5 because 5 divides both.','10'],
    ['Report the new mass. ___ kg','5','The new mass is ','5 kg.','5 g.'],
    ['What is the change in height? ___ m','-6','Change in height = ','-6 m.','6 m.'],
    ['Give the acceleration at 4 seconds. ___ m/s²','1.8','Acceleration at 4 seconds: ','1.80 m/s²','1.81 m/s²'],
    ['Give the total cash balance. $___','8','Total cash balance: ','$8.00','$3'],
    ['How many red birds arrived? ___','12','Number of red birds = ','12','32'],
    ['Determine the volume of iron. ___ mL','28','Volume of iron: ','0.028 L','0.28 L'],
    ['How many cubes are missing? ___','3','Missing cubes: ','3 (three missing).','4 (four missing).'],
    ['What is the slope over the first interval? ___','-0.5','Slope over the first interval: ','-1/2','+1/2'],
    ['Difference for the red team: ___','9','Difference for the red team: ','9','8']
] as [$prompt,$answer,$label,$good,$bad]) {
    $quantity=quantityQuestion($prompt);
    stemStudioApplySingleResponse($quantity,'number',$answer);
    quantityCheck($quantity,[$label.$good],true);
    quantityCheck($quantity,[$label.$bad],false);
}
$quantity=quantityQuestion('How far did the cart move? ___ m');
stemStudioApplySingleResponse($quantity,'number','6');
foreach (['2x = 12','Distance = 2 m + 4 m = 6 m','Given: 12 m. Half of this is 6 m.',
    'We know x = 5, so x + 1 = 6.','Distance = 6 m because 12/2 = 6.'] as $work)
    quantityCheck($quantity,[$work],true);
quantityAssert(stemStudioFieldContradicts(['type'=>'cell','answer'=>'Heat'],'Final answer: Work'),
    'A result heading concealed a different table key');
foreach (['5 kg · m / s','5000 g m/s','0.005 Mg·m/s','5 N⋅s','5000 mN*s','\(5\,\mathrm{kg}\cdot\mathrm{m/s}\)'] as $value)
    quantityAssert(!stemStudioFieldContradicts(['type'=>'number','answer'=>'5'],$value,'kg·m/s'),
        'Equivalent reported momentum held');
foreach (['5001 g m/s','5 N·m','5 m/s·kg','5 kg·m/s²','5.01 N s'] as $wrong)
    quantityAssert(stemStudioFieldContradicts(['type'=>'number','answer'=>'5'],$wrong,'kg·m/s'),
        'A conflicting reported momentum survived');
foreach (['2x = 10','We know x = 5, so x + 1 = 6.','First divide 12 by 2. Then subtract 1.'] as $work)
    quantityAssert(stemStudioFieldScalar($work)===null,'Treated an equation or derivation as the reported value');
quantityAssert(stemStudioFieldContradicts(['type'=>'cell','answer'=>'Oxygen'],'Nitrogen.'),
    'Sentence punctuation bypassed a short table label');
echo "Field units, exact fractions, scientific notation, table addresses, labels and native scores passed\n";
