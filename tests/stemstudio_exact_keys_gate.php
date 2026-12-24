<?php
// A key that cannot be told exact from rounded stays held even when the
// independent readers agree with it. Replies are synthetic and offline.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[str_repeat('g',32)];
$checks=0;
function gateCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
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
    global $solutions;
    $problem=$input['problems'][0]??$input['pairs'][0];
    $fields=[];
    foreach ($problem['requestedFields'] as $slot) $fields[]=isset($input['problems'])
        ? ['field'=>$slot['field'],'solution'=>$solutions[$slot['field']-1]]
        : ['field'=>$slot['field'],'check'=>'The requested field is supported.','verdict'=>'agree'];
    return ['results'=>[['index'=>$problem['index'],'fields'=>$fields]]];
}
// Returns the saved card after agreeing readers.
function gateRun(array $item,array $answers): array {
    global $solutions;
    $solutions=$answers;
    $draft=['questions'=>[$item]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return stemStudioNormalizeDraft($draft)['questions'][0];
}
function gateHeld(array $q,string $name): void {
    gateCheck(empty($q['verified']) && empty($q['answerVerified']) && !isset($q['answerSeal']),"$name approved itself");
    try {
        stemStudioCompileQuestion($q,true);
        gateCheck(false,"$name compiled without approval");
    } catch (InvalidArgumentException $e) {
        gateCheck(str_contains($e->getMessage(),'approve'),"$name: ".$e->getMessage());
    }
    // The teacher can still accept it.
    $q['approved']=true;
    stemStudioCompileQuestion($q,true);
}
function gateQuestion(string $prompt): array {
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>[],'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
    return $q;
}

// Written quantities.
$quantity=gateQuestion('What is the speed of the cart? ___');
$quantity['referenceKey']='3.33 m/s';
$q=gateRun($quantity,['Final answer: 3.33 m/s']);
gateCheck($q['type']==='string' && !empty($q['verified']),'A plain quantity was held: '.json_encode($q));
$q=gateRun($quantity,['I rounded this.'."\nFinal answer: 3.33 m/s"]);
gateCheck($q['type']==='string' && stemStudioPrecisionHeld($q),'Unsupported rounding not flagged');
gateHeld($q,'Unsure quantity');

// Imported number fields. Every agreeing route ends in a recorded check.
foreach (['Solve for x.'=>true,'How many seats are there in total?'=>false] as $prompt=>$unsure) {
    $key=$unsure?'1.59':'400';
    $number=stemStudioImportedNumber(['type'=>'number','points'=>1,'worksheetImport'=>true,'prompt'=>$prompt,
        'number'=>$key,'title'=>'Synthetic','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]],$prompt);
    gateCheck(stemStudioPrecisionHeld($number)===$unsure,"Wrong flag for $prompt");
    stemStudioRecordCheck($number,'fields');
    $q=stemStudioNormalizeDraft(['questions'=>[$number]])['questions'][0];
    if (!$unsure) {
        gateCheck(!empty($q['verified']) && isset($q['answerSeal']),'A count was held: '.json_encode($q));
        continue;
    }
    gateHeld($q,'Unsure number');
    gateCheck(!stemStudioPrecisionHeld(['tolerance'=>'0']+$number),'An exact tolerance stayed held');
    $multi=['type'=>'multipart','points'=>1,'worksheetImport'=>true,'prompt'=>'Solve.','parts'=>[$number]];
    gateCheck(stemStudioPrecisionHeld($multi) && stemStudioVerification($multi)===null,'A part released its card');
}
echo "Exact key hold checks passed ($checks)\n";
