<?php
// Synthetic circuits. Exercise cached import, teacher approval, student
// rendering and the native written-response scorer without any provider.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('c',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function circuitCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function circuitRoundTrip(array $input,array $keys): array {
    global $DBH;
    $count=count($keys);
    stemStudioRecordCheck($input,'blind');
    circuitCheck(stemStudioVerification($input)===null,'A single signed answer cannot certify all the circuits');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    circuitCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'A second recovery changed the parts');
    $q=$draft['questions'][0];
    circuitCheck($q['type']==='multipart' && count($q['parts'])===$count && $q['referenceKey']===$input['referenceKey'] &&
        ($q['diagram']??null)===($input['diagram']??null) && $q['sourcePage']===$input['sourcePage'],'Keep the original evidence');
    circuitCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerCheck']) &&
        !isset($q['answerSeal']) && !isset($q['sourceCheck']) && str_starts_with($q['sourceWarning'],'Earlier warning.'),
        'A new arrangement needs a new check');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    circuitCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Teacher approval is required on reload');
    $q=$saved['questions'][0];
    circuitCheck(array_column($q['parts'],'referenceKey')===$keys && array_column($q['parts'],'type')===array_fill(0,$count,'essay'),
        'Retain each private calculation');
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    circuitCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'<textarea')===$count,'Separate written responses');
    if (isset($input['diagram'])) circuitCheck(substr_count($render['html'],'circuit-diagram.png')===1,'Share one illustration');
    $visible=html_entity_decode(strip_tags($render['html']));
    foreach ($keys as $key) circuitCheck(!str_contains($visible,$key),'Keep the calculation private');
    foreach ($keys as $i=>$key) $_POST['qn'.(1000+$i)]=$key;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    circuitCheck(empty($score['errors']) && $score['allans'] && $score['raw']===array_fill(0,$count,-2.0),
        'Even exact matches await teacher grading');
    $weights=$score['answeights'];
    circuitCheck(count($weights)===$count && abs(array_sum($weights)-$input['points'])<1e-8 && min($weights)>0 &&
        max($weights)-min($weights)<.010001,'Conserve points to the cent');
    return $q;
}

$base=['title'=>'Practice circuits','type'=>'essay','points'=>5,'sourcePage'=>2,'worksheetImport'=>true,
    'sourceWarning'=>'Earlier warning.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
function circuitSheet(array $rows,array $answers,bool $convert): array {
    global $base;
    $task=$convert?'Find the unknown quantity (CONVERT to the base unit FIRST, then solve).':'Solve for the unknown measurement.';
    $key=[];
    foreach (['a','b','c'] as $i=>$label) $key[]=$label.') '.implode('; ',$answers[$i]);
    return ['diagram'=>['id'=>'circuit-diagram','alt'=>'Synthetic circuit illustration'],
        'prompt'=>"R = V / I. $task\n".implode(' | ',$rows)."\n".implode("\n",$rows),'referenceKey'=>implode("\n",$key)]+$base;
}
$rows=['a) I = 5 A; R = 400 Ω; V = ?','b) I = ?; R = 15 Ω; V = 30 V','c) I = 3 A; R = ?; V = 10 V'];
$answers=[['V = IR = (5 A)(400 Ω) = 2,000 V'],['I = V/R = 30 V / 15 Ω = 2 A'],['R = V/I = 10 V / 3 A = 10/3 Ω']];
$plain=circuitSheet($rows,$answers,false);
$regular=circuitRoundTrip($plain,array_merge(...$answers));
circuitCheck(!str_contains($regular['prompt'],' | ') && str_starts_with($regular['parts'][2]['prompt'],$rows[2]),
    'Keep one copy of each diagram label and its givens');
$units=['a) I = ?; R = 2 Ω; V = 750 mV = ___ V','b) R = ?; I = 60 mA = ___ A; V = 3 V','c) I = 8 A; R = 250 mΩ = ___ Ω; V = ?'];
$answers=[['750 mV = 0.75 V','I = V/R = 0.75 V / 2 Ω = 0.375 A'],['60 mA = 0.060 A','R = V/I = 3 V / 0.060 A = 50 Ω'],
    ['250 mΩ = 0.25 Ω','V = IR = (8 A)(0.25 Ω) = 2 V']];
$convert=circuitSheet($units,$answers,true);
$converted=circuitRoundTrip($convert,array_merge(...$answers));
circuitCheck(!str_contains(implode(' ',array_column($converted['parts'],'prompt')),'___') &&
    str_contains($converted['parts'][2]['prompt'],'60 mA') && str_contains($converted['parts'][3]['prompt'],'60 mA'),
    'Keep givens visible while separating each conversion from its solution');

$keys=['I = 40 mA = 0.040 A','V = 12 V','R = V/I = 12 V ÷ 0.040 A = 300 Ω'];
$bulb=['prompt'=>"R = V / I. Check your units.\n".
    "How much resistance does a lamp have if it has a current of 40 mA through it in a 12 V circuit?",
    'points'=>1,'referenceKey'=>implode("\n",$keys)]+$base;
$original=['prompt'=>$bulb['prompt']."\nI = 40 mA = ___\nV = ___\nR = ?"]+$bulb;
circuitRoundTrip($original,$keys);
$old=['type'=>'multipart','sourceWarning'=>$base['sourceWarning'].' '.
    _('Each answer blank is now its own part, keyed from the matching line of the original answer. Check each part and its point value against the worksheet before approving.'),
    'parts'=>[['type'=>'essay','prompt'=>'I = 40 mA = ___','referenceKey'=>'0.040 A','points'=>0.5],
        ['type'=>'essay','prompt'=>"V = ___\nR = ?",'referenceKey'=>'12 V','points'=>0.5]]]+$bulb;
$fixed=circuitRoundTrip($old,$keys);
circuitCheck(str_contains($fixed['parts'][2]['prompt'],'resistance') && !str_contains($fixed['parts'][1]['prompt'],'R = ?'),
    'Restore the final unknown on its own line');
foreach ([$plain,$convert,$old] as $q) {
    foreach ([['approved'=>true],['hintNotes'=>'Teacher note'],['rubric'=>'Teacher grading'],['qid'=>1],
        ['worksheetImport'=>false],['points'=>0],['points'=>1.5],['sourceWarning'=>[]],['bestOf'=>2],
        ['referenceKey'=>$q['referenceKey']."\nShow another method."],['prompt'=>$q['prompt']."\nExtra credit."],
        ['referenceKey'=>implode("\n",array_reverse(explode("\n",$q['referenceKey'])))]] as $patch) {
        $test=$before=$patch+$q;
        circuitCheck(!stemStudioRecoverCircuits($test) && $test===$before,'Leave teacher edits and incomplete tasks intact');
    }
}
foreach ([['rubric'=>'Signed work'],['points'=>0.4],['prompt'=>'State the voltage'],['referenceKey'=>'13 V'],['type'=>'string']] as $patch) {
    $test=$old;
    $test['parts'][1]=$patch+$test['parts'][1];
    $before=$test;
    circuitCheck(!stemStudioRecoverCircuits($test) && $test===$before,'Preserve edited part keys, prompts, types and points');
}
foreach ([
    ['diagram'=>null]+$plain,['parts'=>[$old['parts'][0]]]+$plain,
    ['referenceKey'=>str_replace('2,000 V','200 V',$plain['referenceKey'])]+$plain,
    ['referenceKey'=>str_replace('2,000 V','2,00 V',$plain['referenceKey'])]+$plain,
    ['referenceKey'=>str_replace('10/3 Ω','10/2 Ω',$plain['referenceKey'])]+$plain,
    ['referenceKey'=>str_replace('10/3 Ω','10/0 Ω',$plain['referenceKey'])]+$plain,
    ['referenceKey'=>str_replace('c) ','b) ',$plain['referenceKey'])]+$plain,
    ['prompt'=>preg_replace('/5 A;/','6 A;',$plain['prompt'],1)]+$plain,
    ['prompt'=>str_replace('400 Ω','400 V',$plain['prompt'])]+$plain,
    ['prompt'=>str_replace('R = 400 Ω','I = 400 A',$plain['prompt'])]+$plain,
    ['prompt'=>str_replace('2 Ω','0 Ω',$convert['prompt'])]+$convert,
    ['referenceKey'=>str_replace('0.060 A','0.60 A',$convert['referenceKey'])]+$convert,
    ['referenceKey'=>str_replace('250 mΩ','250 mA',$convert['referenceKey'])]+$convert,
    ['referenceKey'=>str_replace('0.375 A','0.375 V',$convert['referenceKey'])]+$convert,
    ['referenceKey'=>str_replace('60 mA = 0.060 A; ','',$convert['referenceKey'])]+$convert,
    ['referenceKey'=>str_replace('300 Ω','301 Ω',$old['referenceKey'])]+$old,
    ['referenceKey'=>implode("\n",array_slice($keys,0,2))]+$old,
    ['prompt'=>str_replace('40 mA','400 mA',$old['prompt'])]+$old,
    ['sourceWarning'=>'Earlier warning.']+$old,
] as $before) {
    $test=$before;
    circuitCheck(!stemStudioRecoverCircuits($test) && $test===$before,'Never manufacture or silently fix a circuit answer');
}
$series=['diagram'=>['id'=>'circuit-diagram','alt'=>'Two lamps in series.'],'points'=>1]+$base;
$voltage='Vₜ = V₁ + V₂ = 2.5 V + 4 V = 6.5 V.';
$current='In a series circuit, current is the same throughout, so I₁ = Iₜ = 0.5 A.';
$resistance='Using Rₜ = Vₜ/Iₜ, Rₜ = 6.5 V ÷ 0.5 A = 13 Ω.';
$drops="Vₜ = ___    V₁ = 2.5 V    V₂ = 4 V";
$amps=['prompt'=>"Use units in each circuit.\nWhat is the total voltage (Vₜ)? What is the current at the resistor (I₁)?\n".
    $drops."\nIₜ = 0.5 A    I₁ = ___    I₂ = 0.5 A",'referenceKey'=>"$voltage $current"]+$series;
$ohms=['prompt'=>"Use units in each circuit.\nSolve for all of the missing values. Use Ohm’s Law to solve for resistance.\n".
    $drops."\nIₜ = 0.5A\nRₜ = ___",'referenceKey'=>"$voltage $resistance"]+$series;
foreach ([[$amps,'I₁',$current],[$ohms,'Rₜ',$resistance]] as [$input,$label,$second]) {
    $split=circuitRoundTrip($input,[$voltage,$second]);
    circuitCheck(str_contains($split['prompt'],'V₁ = 2.5 V') && str_contains($split['prompt'],'V₂ = 4 V') &&
        str_contains($split['prompt'],'Iₜ = 0.5') && !str_contains($split['prompt'],'___') &&
        str_contains($split['parts'][0]['prompt'],'Vₜ') && str_contains($split['parts'][1]['prompt'],$label),
        'Retain the givens and label the two responses');
    $test=$input;
    stemStudioRecordCheck($test,'blind');
    $test['diagram']['alt']='Teacher edit';
    $before=$test;
    circuitCheck(!stemStudioRecoverCircuits($test) && $test===$before,'A stale check cannot replace a teacher edit');
}
foreach ([
    ['approved'=>true]+$amps,['rubric'=>'Teacher guidance']+$ohms,['diagram'=>null]+$amps,
    ['prompt'=>str_replace('V₁ = 2.5 V','V₁ = 2.6 V',$amps['prompt'])]+$amps,
    ['prompt'=>str_replace('I₂ = 0.5 A','I₂ = 2.5 A',$amps['prompt'])]+$amps,
    ['prompt'=>str_replace('I₁ = ___','I₂ = ___',$amps['prompt'])]+$amps,
    ['prompt'=>str_replace('Iₜ = 0.5A','Iₜ = 0.5mA',$ohms['prompt'])]+$ohms,
    ['prompt'=>str_replace('each circuit','each parallel circuit',$ohms['prompt'])]+$ohms,
    ['prompt'=>$ohms['prompt']."\nI₂ = ___"]+$ohms,
    ['referenceKey'=>str_replace('6.5 V','6.6 V',$amps['referenceKey'])]+$amps,
    ['referenceKey'=>str_replace('0.5 A','0.6 A',$amps['referenceKey'])]+$amps,
    ['referenceKey'=>str_replace('6.5 V ÷','6.6 V ÷',$ohms['referenceKey'])]+$ohms,
    ['referenceKey'=>str_replace('13 Ω','13.000001 Ω',$ohms['referenceKey'])]+$ohms,
    ['referenceKey'=>str_replace('13 Ω','13 A',$ohms['referenceKey'])]+$ohms,
    ['referenceKey'=>$voltage]+$amps,['referenceKey'=>"$voltage $current"]+$ohms,
] as $before) {
    $test=$before;
    circuitCheck(!stemStudioRecoverCircuits($test) && $test===$before,'Do not infer or correct missing circuit work');
}
echo "$checks circuit recovery checks passed\n";
