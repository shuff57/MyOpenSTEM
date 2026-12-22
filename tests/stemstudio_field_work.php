<?php
// Local synthetic inventory, key writer, saved-check and native student paths.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function workCheck(bool $pass,string $why): void {
    global $checks;
    if (!$pass) throw new RuntimeException($why);
    ++$checks;
}
function workQuestion(array $parts,array $kinds,array $answers,string $intro='Use the diagram shown.'): array {
    $row=['label'=>'1','directions'=>'','prompt'=>$intro,'parts'=>$parts,'kind'=>'none','box'=>[],'settings'=>'','owner'=>0,
        'responses'=>array_map(fn($kind)=>['kind'=>$kind,'box'=>[]],$kinds)];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('e',64)];
    $q['points']=6;
    $fields=[];
    foreach ($answers as $i=>[$type,$answer]) {
        $q['parts'][$i]['points']=count($parts)===3?$i+1:3;
        $fields[]=['field'=>$i+1,'type'=>$type,'answer'=>$answer];
    }
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>array_reverse($fields)],stemStudioPendingFields($q));
    return $q;
}
function workReopen(array $q): array {
    $draft=stemStudioFinishTables(['questions'=>[$q]]);
    workCheck($draft===stemStudioFinishTables($draft),'Warnings or content changed on the second read');
    return stemStudioNormalizeDraft(json_decode(json_encode($draft),true))['questions'][0];
}
function workAttachVisual(array &$q): void {
    $missing=$q;
    stemStudioRecordCheck($missing,'fields');
    workCheck(!workReopen($missing)['verified'],'Accepted a directed reference without its diagram');
    $q['diagram']=str_contains($q['prompt'],'graph') ?
        ['id'=>'motion-graphs','alt'=>'Motion graphs over time.'] :
        ['id'=>'free-body-diagram','alt'=>'Two opposing forces on a block.'];
    // Retire the missing-figure notice before binding the check to this draft.
    stemStudioUpdateVerification($q);
}
function workHold(array $q,string $label): void {
    // Supply a matching old seal directly, as if the solver and comparison
    // both accepted a short key. Even a direct assignment must recheck it.
    $q['answerCheck']=isset($q['responseLayout'])?'fields':'blind';
    $q['answerSeal']=stemStudioAnswerSeal($q);
    $q['verified']=$q['answerVerified']=true;
    workCheck(stemStudioCheckableFields($q)===null && stemStudioVerification($q)===null,"$label accepted a short key");
    $restored=workReopen($q);
    workCheck(!$restored['verified'] && !$restored['answerVerified'] && !isset($restored['answerCheck']) &&
        str_contains($restored['sourceWarning']??'','short answer'),"$label did not explain the hold");
    foreach ([$q,$restored] as $item) {
        try {
            stemStudioCompileQuestion($item,true);
            throw new RuntimeException("$label assigned without review");
        } catch (InvalidArgumentException $error) {
            workCheck(str_contains($error->getMessage(),'approve'),"$label failed for an unrelated reason");
        }
    }
    if (isset($q['parts'])) workCheck($restored['parts']===$q['parts'] && $restored['points']===$q['points'],
        "$label changed answers, positions, prompts or points");
    $approved=['approved'=>true]+$restored;
    workCheck(stemStudioCompileQuestion($approved,true)['points']===$q['points'] &&
        stemStudioFinishTables(['questions'=>[$approved]])['questions'][0]===$approved,"$label changed teacher approval");
}
$parts=['a) Name the interaction: ___.','b) State its magnitude: ___ N.','c) Explain why the forces subtract.'];
$kinds=['label','value','written'];
$keys=[['label','friction'],['number','6'],['essay','The forces act in opposite directions, so their magnitudes subtract.']];
$base=workQuestion($parts,$kinds,$keys);
workCheck(array_column($base['parts'],'type')===['string','number','essay'] &&
    count(stemStudioCheckableFields($base))===3,'A request in a different part changed the short fields');
foreach (['Give a reason for your choice.','How did you calculate it?','Why?','Show how you got your answer.',
    'Write your equation.','Draw a free-body diagram.','Sketch the force diagram.','Cite evidence for this.',
    'Show your working.','Describe your method.','Explain your answer.','Justify your answer.','Show your work.'] as $direction) {
    foreach ([0,1] as $i) {
        $changed=$parts;
        $changed[$i].=' '.$direction;
        $q=workQuestion($changed,$kinds,$keys);
        workCheck(($q['parts'][$i]['referenceKey']??null)===$keys[$i][1] &&
            $q['parts'][$i]['type']==='essay' && $q['parts'][1-$i]===$base['parts'][1-$i] &&
            $q['parts'][2]===$base['parts'][2],"$direction lost a reference or changed another response");
        workHold($q,$direction);
        $old=$base;
        $old['parts'][$i]['prompt']=$changed[$i];
        workHold($old,'Previous native '.$direction);
    }
}
$single=['type'=>'essay','worksheetImport'=>true,'points'=>2,'prompt'=>'Name the interaction: ___. Give a reason.',
    'responseLayout'=>['fields'=>[['kind'=>'label','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
stemStudioApplySingleResponse($single,'label','the force of friction');
workCheck($single['type']==='essay' && $single['referenceKey']==='the force of friction','Lost the multiword key');
workHold($single,'Single label');
foreach (['Name the interaction. Give a reason for your choice.'=>'friction',
    'Calculate its magnitude. Show how you got your answer.'=>'6'] as $prompt=>$key) {
    workHold(['type'=>'essay','worksheetImport'=>true,'points'=>2,'prompt'=>$prompt,'referenceKey'=>$key],
        'Legacy single response without a layout');
}
foreach (['Use the diagram shown.','Use the substitution method.','Find the work done.','Use the equation shown.',
    'The scale increases in steps of 0.5.'] as $given) {
    workCheck(stemStudioCheckableFields(workQuestion($parts,$kinds,$keys,$given))!==null,"Extra work inferred from $given");
}

// An explicit second answer field for this exact instruction satisfies it.
// Grade the short field natively and leave the explanation teacher-scored.
foreach (['',' Explain your answer.'] as $shared) {
    foreach ([0,1] as $i) {
        $short=$parts[$i].($shared===''?' Explain your answer.':'');
        $written='The surface resists sliding when the two surfaces are in contact.';
        if ($i===1) $written='The opposing forces have magnitudes 10 N and 4 N, so the difference is 6 N.';
        $pair=[$short,'c) Explain your answer.'];
        $answers=[$keys[$i],['essay',$written]];
        $q=workQuestion($pair,[$kinds[$i],'written'],$answers,'Use the diagram shown.'.$shared);
        workCheck(count(stemStudioCheckableFields($q)??[])===2 && $q['parts'][0]['type']===$base['parts'][$i]['type'],
            'A separate answer and explanation were merged');
        workAttachVisual($q);
        stemStudioRecordCheck($q,'fields');
        $saved=workReopen($q);
        workCheck($saved['verified'] && array_column($saved['parts'],'prompt')===$pair,'Lost a genuine check or a prompt');
        $compiled=stemStudioCompileQuestion($saved,true);
        $student=stemStudioRender($DBH,$compiled,7,true,false);
        workCheck(stemStudioWrittenParts($student)===[1] && !str_contains(json_encode($student),$written) &&
            array_sum($student['weights'])==6,'Incorrect private reference, point total or written field');
        foreach ([$keys[$i][1],$i?'8':'tension',''] as $test=>$answer) {
            $_POST=['qn1000'=>$answer];
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            $_POST=[];
            workCheck($score['raw']==[$test===0?1:0,0],'Unexpected score for a correct, wrong or blank response');
        }
        $bad=$q;
        $bad['parts'][1]['referenceKey']='friction';
        workHold($bad,'Edited written reference');
        $bad=$q;
        $bad['parts'][1]['prompt']='c) Explain why the surfaces became warm.';
        workHold($bad,'Unrelated written response');
    }
}
$pair=['a) Name the force: ___. Explain your answer.','b) Explain your answer.'];
$keys=[['label','static friction'],['essay','Static friction.']];
workHold(workQuestion($pair,['label','written'],$keys),'Repeating a label is not an explanation');
$pair[1]='Compare. Explain your answer.';
$keys[1][1]='The surfaces do not slide relative to each other.';
workHold(workQuestion($pair,['label','written'],$keys),'A task is not a part label');

// No extra blank is needed for a second independent task to be present.
// Keep the short controls intact. The hold requires a teacher to decide
// where any missing field belongs and how to distribute the points.
$speed=['number','6'];
$force=['number','12'];
$label=['label','friction'];
foreach ([
    'Find the speed. Also write the net force in newtons.'=>$speed,
    'Find the speed and calculate the net force.'=>$speed,
    'Find the speed, then determine the acceleration.'=>$speed,
    'What is the speed? What was the acceleration?'=>$speed,
    'How far did it travel? What was its average speed?'=>$speed,
    'How fast was it moving? What was the distance?'=>$speed,
    'Find the speed. What is the acceleration?'=>$speed,
    'What is the speed and what is the acceleration?'=>$speed,
    'Speed: ___ m/s. Also find the net force.'=>$speed,
    'Find x. Also find y.'=>$speed,
    'Find the value of x. Determine the value of y.'=>$speed,
    'What is the mass of X? What is the mass of Y?'=>$speed,
    'Calculate the initial velocity. Find the final velocity.'=>$speed,
    'Calculate the kinetic energy. Determine the potential energy.'=>$speed,
    'How many protons? How many neutrons?'=>$speed,
    'Find its average speed (m/s) and state how many boxes it carries.'=>$speed,
    'Report the mass. Also write how many pellets are in the bag.'=>$speed,
    'Calculate speed and report the number of seats.'=>$speed,
    'How many lamps are on? Calculate the current.'=>$speed,
    'Name the interaction: ___. What was the acceleration?'=>$label,
    'Name the interaction. Also describe the energy transfer.'=>$label,
    'Name the interaction. Also identify the material.'=>$label,
] as $task=>$answer) {
    $kind=$answer===$label?'label':'value';
    $pair=['a) '.$task,'b) Find the mass.'];
    $q=workQuestion($pair,[$kind,'value'],[$answer,['number','2']]);
    workCheck(($q['parts'][0][$kind==='label'?'blankanswer':'number']??null)===$answer[1] &&
        str_contains(stemStudioFieldWorkWarning($q),'Two requests'),"Lost a key or missed the second task in $task");
    workHold($q,$task);
}
$two='Find the speed. Also write the net force in newtons.';
workHold(['type'=>'number','number'=>'6','tolerance'=>'0','worksheetImport'=>true,'points'=>3,'prompt'=>$two],
    'Single previously signed number');
workHold(['type'=>'essay','referenceKey'=>'6','worksheetImport'=>true,'points'=>3,'prompt'=>$two],
    'Single previously signed bare reference');
foreach (['Find the speed. Write your answer in m/s.','Find the speed. Give the same speed in m/s.',
    'Calculate the mass. What is the mass in grams?','Use the graph. Find the speed.',
    'Calculate the mass of X. What is the mass of X?','Find x. Write the value of x.',
    'How far did it travel? Give the distance in km.','How fast was it moving? State the speed in m/s.',
    'Find the force and state the units.','Find the speed. Also write the speed in m/s.',
    'Find the speed and state how many decimal places you used.',
    'Calculate speed and report the number of significant figures you used.',
    'How many boxes are loaded? Report how many boxes there are.',
    'Find the speed. Give how many significant figures you used.',
    'Find the root. Give an approximation.','What is the mass? Give the exact answer.',
    'Find the radius, then use it to find the area.','Measure the side length and calculate the area.',
    'Find x. Write the answer as a fraction.','Solve for x. Give the solution.',
    'Find the perimeter. Write a simplified expression.','Calculate the speed. Give the result to three significant figures.',
    'Identify the process. Give the scientific name.','Name the organelle. Write the full name.',
    'Find the speed. Round your answer to two decimal places.'] as $one) {
    workCheck(!stemStudioExtraFieldRequest($one),"False second request in $one");
}
foreach ([
    ['Find the speed. Also write the net force in newtons.',['a) Find the speed.','b) Write the net force in newtons.']],
    ['Use the diagram shown.',['a) '.$two,'b) Write the net force in newtons: ___.']],
    ['Use the graph.',['a) What is the speed?','b) What is the net force?']],
] as [$heading,$pair]) {
    $q=workQuestion($pair,['value','value'],[$speed,$force],$heading);
    workCheck(count(stemStudioCheckableFields($q)??[])===2,'Request already has an individual field');
    if (str_starts_with($heading,'Use the ')) workAttachVisual($q);
    stemStudioRecordCheck($q,'fields');
    $saved=workReopen($q);
    workCheck($saved['verified'] && $saved['parts']===$q['parts'],'Lost a check on separated fields');
    $compiled=stemStudioCompileQuestion($saved,true);
    foreach (['12','3',''] as $test=>$answer) {
        $_POST=['qn1000'=>'6','qn1001'=>$answer];
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST=[];
        workCheck($score['raw']==[1,$test===0?1:0],'Second score changed for a correct, wrong or blank answer');
    }
}
$pair=['a) '.$two,'b) Write the applied force in newtons: ___.'];
workHold(workQuestion($pair,['value','value'],[$speed,$force]),'Similar sibling is not the same request');
echo "Worksheet work and reasoning passed ($checks checks)\n";
