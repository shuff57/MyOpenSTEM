<?php
// Offline exact-case controls through the actual writer, blind checker,
// worksheet recovery and student engine. All model responses are synthetic.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function labelAssert(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function stemStudioModelReady(string $task): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'writer'],
        'hint'=>['provider'=>'claude','model'=>'solver']]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images): array {
    global $proposed,$solutions,$compared;
    if (isset($input['questions'])) {
        if (count($proposed)===1) return ['keys'=>[['index'=>0,'type'=>'label','answer'=>$proposed[0]]]];
        $fields=[];
        foreach ($input['questions'][0]['requestedFields'] as $field) {
            $id=$field['field'];
            $fields[]=['field'=>$id,'type'=>$field['kind']==='value'?'number':'label','answer'=>$proposed[$id-1]];
        }
        return ['keys'=>[['index'=>0,'type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)]]];
    }
    $fields=[];
    $question=$input['pairs'][0]??$input['problems'][0];
    foreach ($question['requestedFields'] as $field) {
        $id=$field['field'];
        if (isset($input['pairs'])) {
            $compared[$id]=$field['proposed']['caseSensitive']??null;
            $fields[]=['field'=>$id,'check'=>'The given symbol matches the requested quantity.','verdict'=>'agree'];
        } else $fields[]=['field'=>$id,'solution'=>$solutions[$id-1]];
    }
    return ['results'=>[['index'=>0,'fields'=>array_reverse($fields)]]];
}
function labelQuestion(string $prompt,array $parts,array $keys,?array $blind=null): array {
    global $proposed,$solutions,$compared;
    $compared=[];
    $proposed=$keys;
    $solutions=$blind??$keys;
    $row=['label'=>'8','directions'=>'','prompt'=>$prompt,'parts'=>$parts,'kind'=>'none','owner'=>0,'settings'=>'','box'=>[],
        'responses'=>array_map(fn($key)=>['kind'=>is_numeric($key)?'value':'label','box'=>[]],$keys)];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    $draft=['questions'=>[$q],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $saved=stemStudioRecoverWorksheetFields($draft);
    labelAssert($saved===stemStudioRecoverWorksheetFields($saved),'Repeated recovery changed an answer');
    return stemStudioNormalizeDraft($saved)['questions'][0];
}
function labelScore(array $item,array $inputs,array $expected): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    labelAssert(stemStudioCheckScoring($DBH,$item,$compiled)===count($inputs),'Not all fields checked');
    foreach ($inputs as $i=>$value) $_POST['qn'.(isset($item['parts'])?1000+$i:0)]=$value;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    labelAssert(empty($result['errors']) && array_map('intval',$result['raw'])===$expected,
        'Unexpected score for '.json_encode([$inputs,$result['raw']]));
}
$parent='A model uses M for the mass of Earth and m for the mass of a satellite.';
$parts=['a) Which variable is the satellite mass? ___','b) Which variable is the Earth mass? ___',
    'c) How many masses are listed? ___','d) Name the planet. ___'];
$keys=['m','M','2','Earth'];
$model=labelQuestion($parent,$parts,$keys);
labelAssert($model['verified'] && empty($model['approved']) && array_column($model['parts'],'type')===['string','string','number','string'] &&
    $compared===[1=>true,2=>true,3=>null,4=>false],'Lost label case or changed an unrelated field');
labelScore($model,$keys,[1,1,1,1]);
labelScore($model,['M','m','2','earth'],[0,0,1,1]);
$reversed=labelQuestion($parent,$parts,$keys,['M','m','2','Earth']);
labelAssert(!$reversed['verified'] && !$compared,'Case disagreement reached comparison');

$genetics='Let P be the dominant allele and p the recessive allele. Use these genotype abbreviations.';
$labels=['a) Homozygous dominant ___','b) Heterozygous ___','c) Homozygous recessive ___'];
$genotypes=['PP','Pp','pp'];
$open=labelQuestion($genetics,$labels,$genotypes);
labelAssert(!$open['verified'] && !empty($open['sourceWarning']) && $open['parts'][1]['blankalt1']==='pP',
    'An alternate allele order must be shown to the teacher');
$open['approved']=true;
labelScore($open,$genotypes,[1,1,1]);
labelScore($open,['pp','PP','PP'],[0,0,0]);
labelScore($open,['Pp','pP','Pp'],[0,1,0]);
$ordered=labelQuestion($genetics.' Write the dominant letter first.',$labels,$genotypes);
labelAssert($ordered['verified'] && $ordered['parts'][1]['blankalt1']==='','Ordered answers were broadened');
labelScore($ordered,['PP','pP','pp'],[1,0,1]);
$letter=labelQuestion('Use capital B for brown and lowercase b for white. Write the letter for white ___',[],['b']);
labelAssert($letter['verified'] && $compared===[1=>true],'Missing explicit case requirement');
labelScore($letter,['B'],[0]);
labelScore($letter,['b'],[1]);
$normal=labelQuestion('Name a primary colour. ___',[],['Red'],['red']);
labelAssert($normal['verified'] && $compared===[1=>false],'Ordinary name became case sensitive');
labelScore($normal,['RED'],[1]);
$contrast=labelQuestion('A lens has focal length f and f-number F. Enter the symbol for focal length. ___',[],['f']);
labelAssert($contrast['verified'] && $compared===[1=>true],'A symbol defined only in the prompt lost its case');
labelScore($contrast,['F'],[0]);
foreach (['The answer is not case sensitive.','Use either uppercase or lowercase.'] as $directions) {
    $name=labelQuestion($directions.' Name a colour. ___',[],['Green'],['green']);
    labelAssert($name['verified'] && $compared===[1=>false],'A negative direction required case');
    labelScore($name,['GREEN'],[1]);
}
$traits=labelQuestion('Use lowercase p for white and uppercase P for purple.',
    ['Give the genotype of a heterozygous plant. ___','What colour is a dominant plant? ___'],['Pp','purple']);
labelAssert(!isset($traits['parts'][1]['casesensitive']),'A symbol definition affected the phenotype');
$traits['approved']=true;
labelScore($traits,['PP','PURPLE'],[0,1]);
$binary=labelQuestion('Is 1/3 a proper fraction? ___',[],['Yes']);
labelAssert($binary['verified'],'A classification became a fraction format request');
labelScore($binary,['YES'],[1]);

// Old whole-answer and field signatures do not prove safe case matching.
// A teacher's saved spelling and options are left as recorded.
$stale=$model;
unset($stale['parts'][0]['casesensitive']);
stemStudioRecordCheck($stale,'fields');
labelAssert(!$stale['verified'] && stemStudioCheckableFields($stale)===null,'A stale seal authorized case folding');
$stale['verified']=$stale['answerVerified']=true;
$reopened=stemStudioRecoverWorksheetFields(['questions'=>[$stale]])['questions'][0];
labelAssert(!$reopened['verified'] && !empty($reopened['sourceWarning']) && $reopened['parts']===$stale['parts'],
    'Saved controls changed or approval survived');
$legacy=stemStudioConvertKind('Case matters. Symbol ___',['Blank'=>['accept'=>[['D']]]],1);
labelScore($legacy,['D'],[1]);
labelScore($legacy,['d'],[0]);
$conflict=stemStudioConvertKind('Give the heterozygous genotype, dominant allele first ___',
    ['Blank'=>['accept'=>[['Pp','pP']]]],1)+['worksheetImport'=>true];
stemStudioRecordCheck($conflict,'blind');
labelAssert(!$conflict['verified'] && !empty($conflict['sourceWarning']) && $conflict['type']==='essay' &&
    $conflict['referenceKey']==="Pp\npP",'An incompatible case alternate was certified or erased');
$conflict['approved']=true;
$compiled=stemStudioCompileQuestion($conflict,true);
$_POST=['qn0'=>'pP'];
labelAssert(stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0)['raw'][0]==-2,
    'Approval silently credited the incompatible spelling');
$_POST=[];
echo "$checks label case, independent verification, reopen and student grading checks passed\n";
