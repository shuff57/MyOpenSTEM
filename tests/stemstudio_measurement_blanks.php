<?php
// Synthetic verSHion traces through the worksheet importer, native renderer
// and scorer. No provider, student database or persistent draft is involved.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function blankCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($why);
}
function blankRecover(array $q): array {
    $draft=['questions'=>[$q]];
    stemStudioPlanWorksheet($draft);
    $item=stemStudioRecoverWorksheetFields($draft)['questions'][0];
    blankCheck($item===stemStudioRecoverWorksheetFields(['questions'=>[$item]])['questions'][0],
        'Opening a second time changed the answer or review state');
    return $item;
}
function blankImport(string $prompt,array $answer): array {
    return blankRecover(stemStudioConvertKind($prompt,['Blank'=>['accept'=>$answer]],max(1,count($answer)))+
        ['worksheetImport'=>true,'sourcePage'=>1,'title'=>'1']);
}
function blankScore(array $q,array $answers): array {
    global $DBH;
    $q['approved']=true;
    $post=[];
    foreach ($answers as $i=>$answer) $post['qn'.($q['type']==='multipart'?1000+$i:0)]=$answer;
    return array_column(stemStudioTrial($DBH,$q,$post,true)['parts'],'credit');
}
function blankRender(array $q): string {
    global $DBH;
    $q['approved']=true;
    return stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false)['html'];
}
function blankVerifyHold(array $q): void {
    blankCheck(empty($q['approved']) && empty($q['verified']),'The import bypassed teacher approval');
    $blocked=false;
    try { stemStudioCompileQuestion($q,true); }
    catch (InvalidArgumentException $e) { $blocked=str_contains($e->getMessage(),'approve'); }
    blankCheck($blocked,'An unreviewed key was assignable');
}

foreach ([
    "Enter only a number.\na. Length AB = ___ cm\nb. Speed = ___ m/s",
    "Numbers only.\n(i) Length AB = ___ cm\n(ii) Speed = ___ m/s",
    'Enter only a number. Length AB = ___ cm and speed = ___ m/s.',
] as $prompt) {
    $q=blankImport($prompt,[['5'],['12']]);
    blankVerifyHold($q);
    blankCheck(array_column($q['parts'],'type')===['number','number'] && array_column($q['parts'],'number')===['5','12']
        && array_column($q['parts'],'tolerance')===['0','0'] && !array_column($q['parts'],'blankanswer')
        && empty($q['sourceWarning']),'The slots lost their exact numerical keys');
    $q=stemStudioNormalizeDraft(['questions'=>[$q]])['questions'][0];
    blankCheck(!str_contains(json_encode($q),'worksheetNumberBlank'),'Derived presentation state leaked into the draft');
    $html=blankRender($q);
    blankCheck(substr_count($html,'<input')===2 && !str_contains($html,'___') &&
        preg_match('~name="qn1000".*?</span> cm.*?name="qn1001".*?</span> m/s~s',$html) &&
        substr_count($html,'value=""')===2,'A printed unit detached from its own native field or showed a key');
    blankCheck(blankScore($q,['5.0','12.00'])===[1.0,1.0] && blankScore($q,['5.0001','12.0'])===[0.0,1.0]
        && blankScore($q,['12','5'])===[0.0,0.0] && blankScore($q,['5 cm','12 m/s'])===[0.0,0.0],
        'Numeric equivalence, exact tolerance, directions or field order changed');
}
$q=blankImport('Enter only a number. Plant height = ___ cm.',[['0']]);
blankCheck($q['type']==='number' && $q['number']==='0' && blankScore($q,['0.00'])===[1.0] &&
    blankScore($q,[''])===[0.0] && preg_match('~name="qn0".*?</span> cm~s',blankRender($q)),
    'The single zero measurement was missing, exposed or scored as blank');
blankCheck(!isset(stemStudioCompilePart($q)['worksheetNumberBlank']) &&
    !isset(stemStudioCompilePart($q+['pin'=>['x'=>20,'y'=>30]],true)['worksheetNumberBlank']) &&
    !isset(stemStudioCompilePart($q+['units'=>'cm'],true)['worksheetNumberBlank']),
    'Manual, pinned and unit-graded fields must retain their own presentation');
foreach (['A ___ cm and B ___ cm','A ___ cm | B','No slot here.','A ___ cm and B [blank]'] as $text) {
    $q['prompt']=$text;
    blankCheck(!isset(stemStudioCompilePart($q,true)['worksheetNumberBlank']),'An ambiguous marker was moved inline');
}

foreach (['Include units in every answer.','Units are optional.','Show all your work.',
    'Explain your reasoning.','Enter only a number. Include units with each answer.'] as $direction) {
    $q=blankImport($direction."\n(i) Length AB = ___ cm\n(ii) Length BC = ___ cm",[['413'],['729']]);
    blankVerifyHold($q);
    blankCheck(array_column($q['parts'],'type')===['essay','essay'] &&
        array_column($q['parts'],'referenceKey')===['413','729'] && !empty($q['sourceWarning']) &&
        !stemStudioCheckableFields($q),'An instruction or a private numeric reference disappeared');
    if (str_contains($direction,'only')) blankCheck(str_contains($q['sourceWarning'],'conflict'),'Missing contradiction warning');
    $html=blankRender($q);
    blankCheck(!str_contains($html,'413') && !str_contains($html,'729') && substr_count($html,'<textarea')===2 &&
        blankScore($q,['413','729 cm'])===[null,null],'Written work leaked or received an automatic grade');
}
foreach ([['5','5.0'],['005']] as $keys) {
    $q=blankImport('Numbers only. Include units with every answer. Length AB = ___ cm.',[$keys]);
    blankCheck($q['type']==='essay' && $q['referenceKey']===implode("\n",$keys) && !empty($q['sourceWarning']) &&
        blankScore($q,[$keys[0]])===[null],'A contradictory direction overrode or exposed the original spellings');
}

foreach ([
    ['Numbers only. Tube ID = ___ mm',['42'],'42.0'],
    ['Numbers only. Length = ___ mm',['005'],'5'],
    ['Numbers only. Length = ___ mm',['5','5.0'],'5.00'],
    ['Numbers only. Length = ___ mm',['5.0','five'],'5'],
    ['Numbers only. Copy exactly. Length = ___ mm',['5.0'],'5'],
    ['Numbers only. Use two significant figures. Length = ___ mm',['5.0'],'5'],
    ['Record the radius to two decimal places. Radius = ___ cm',['5.00'],'5'],
    ['Numbers only. Length = ___ mm',['9007199254740993'],'9007199254740992'],
    ['Numbers only. Diagram label = ___',['3'],'3.0'],
    ['Length = ___ cm',['5.0'],'5'],
    ['Hydrogen symbol = ___',['H'],'h'],
    ['Part of a flower = ___',['stigma'],'style'],
] as [$prompt,$keys,$wrong]) {
    $q=blankImport($prompt,[$keys]);
    blankCheck($q['type']==='string' && $q['blankanswer']===$keys[0] && $q['blankalt1']===($keys[1]??'') &&
        blankScore($q,[$wrong])===[0.0],'A literal key changed meaning: '.$prompt);
    foreach ($keys as $key) blankCheck(blankScore($q,[$key])===[1.0],'A supplied spelling stopped working: '.$prompt);
}

$q=blankImport("Numbers only.\n(i) A = ___ cm\n(ii) B = ___ cm\n(iii) C = ___ cm",[['0'],[],['12']]);
blankCheck(array_column($q['parts'],'type')===['number','essay','number'] && !empty($q['sourceWarning']) &&
    blankScore($q,['0.0','12','12.0'])===[1.0,null,1.0],'An empty middle slot shifted the last key');
$q=blankImport("Numbers only.\n(i) A = ___ cm\n(ii) B = ___ cm\n(iii) C = ___ cm",[['0'],['12']]);
blankCheck(!array_column($q['parts'],'number') && !empty($q['sourceWarning']) &&
    blankScore($q,['0','12','12'])===[null,null,null],'A shorter answer vector silently graded the wrong fields');

foreach (['Numbers only.'=>'number','Use two significant figures.'=>'string','Include units.'=>'essay'] as $direction=>$type) {
    $nodes=[['stem'=>"Group A. $direction\n(i) AB = ___ cm\n(ii) CD = ___ cm",'points'=>1.25,
        'kind'=>['Blank'=>['accept'=>[['5.0'],['12']]]]],
        ['stem'=>'Group B. Numbers only. Mass = ___ kg','points'=>0.75,'kind'=>['Blank'=>['accept'=>[['3']]]]]];
    $q=blankRecover(stemStudioConvertKind('Use the diagram.',['Multipart'=>['parts'=>$nodes]],2)+
        ['worksheetImport'=>true,'sourcePage'=>1,'title'=>'1']);
    $grade=match ($type) {'number'=>1.0,'string'=>0.0,'essay'=>null};
    blankCheck(array_column($q['parts'],'type')===[$type,$type,'number'] &&
        array_column($q['parts'],'points')===[0.63,0.62,0.75] && blankScore($q,['5','12.0','3.0'])===[$grade,$grade,1.0],
        'Flattening changed the scope of group instructions or credit shares: '.$direction);
}
$nodes=[];
foreach (['A','B','C'] as $name) {
    $nodes[]=['stem'=>"Group $name. Numbers only.\n(i) Width = ___ cm\n(ii) Length = ___ cm\n(iii) Height = ___ cm",
        'kind'=>['Blank'=>['accept'=>[['1'],['2'],['3']]]]];
}
$q=stemStudioConvertKind('Use the model.',['Multipart'=>['parts'=>$nodes]],9)+['worksheetImport'=>true,'sourcePage'=>1,'title'=>'1'];
blankCheck(array_column($q['parts'],'type')===array_fill(0,9,'string') &&
    blankScore($q,['1','2','3','1','2','3','1','2','3'])===array_fill(0,9,1.0),
    'An oversized group silently lost its individual response fields');

$old=['type'=>'string','prompt'=>'Enter only a number. Height = ___ cm','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'title'=>'1','blankanswer'=>'5','blankalt1'=>'','blankalt2'=>'','verified'=>true,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('c',64)]];
$held=blankRecover($old);
blankCheck($held['type']==='string' && $held['blankanswer']==='5' && empty($held['verified']) &&
    !isset($held['sourceCheck']) && !empty($held['sourceWarning']) && !stemStudioCheckableFields($old),
    'An old literal key was silently regraded or independently approved');
$old['approved']=true;
blankCheck(blankRecover($old)===$old && blankScore($old,['5.0'])===[0.0] && blankScore($old,['5'])===[1.0],
    'An explicit teacher approval or literal grade was overwritten');

foreach (['Include units in every answer.', 'Do not include units.', 'Write the unit with your answer.',
    'Enter answers with a ° symbol.', 'Use a degree symbol.', 'Give answers to two significant figures.', ''] as $direction) {
    $angle=['type'=>'essay','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,'title'=>'1',
        'prompt'=>"Find the missing angles. $direction\nm∠5 = ___    m∠42 = ___",
        'referenceKey'=>'m∠42 = 133°, m∠5 = 47°',
        'diagram'=>['id'=>'parallel-lines','alt'=>'The two marked angles share a straight line.']];
    $q=blankRecover($angle);
    if ($direction!=='') {
        blankVerifyHold($q);
        blankCheck($q['type']==='essay' && $q['prompt']===$angle['prompt'] && $q['referenceKey']===$angle['referenceKey']
            && blankScore($q,['47, 133'])===[null],'Angle recovery replaced a printed presentation rule: '.$direction);
    } else {
        blankCheck($q['type']==='multipart' && blankScore($q,['47','133°'])===[1.0,1.0] &&
            blankScore($q,['133°','47'])===[0.0,0.0],'An ordinary angle answer moved to a different printed label');
    }
}
// Shared measurement instructions apply to SI value slots, not a binary
// concept label. The original six-character lines survive draft storage.
foreach ([
    ['Write the measurements.',['a = ______ m/s²','F = ______ N','d = ______ m'],'value'],
    ['Work = ______ J',[],'value'],
    ['Is it greater? Circle one: Yes / No',[],'label'],
] as [$stem,$parts,$kind]) {
    $row=['label'=>'2','directions'=>'A cart speeds up on a straight track. Use SI units.','prompt'=>$stem,
        'kind'=>'none','box'=>[],'settings'=>'','parts'=>$parts,'owner'=>0,
        'responses'=>array_fill(0,max(1,count($parts)),['kind'=>$kind,'box'=>[]])];
    $q=stemStudioInventoryQuestion($row,1,'Motion',null);
    if ($parts) {
        stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
            ['field'=>2,'type'=>'number','answer'=>'8'],['field'=>3,'type'=>'number','answer'=>'9'],
            ['field'=>1,'type'=>'number','answer'=>'3']]],stemStudioPendingFields($q));
    } else {
        stemStudioApplySingleResponse($q,$kind==='label'?'label':'number',$kind==='label'?'Yes':'24');
    }
    $q=blankRecover($q);
    $expected=$kind==='label'?'string':'number';
    blankCheck(array_column($q['parts']??[$q],'type')===array_fill(0,max(1,count($parts)),$expected) &&
        count(stemStudioCheckableFields($q)??[])===max(1,count($parts)) && empty($q['sourceWarning']),
        'A section-wide SI direction blocked an eligible response');
    $answers=$parts?['3.0','8.0','9']:[$kind==='label'?'Yes':'24.0'];
    blankCheck(blankScore($q,$answers)===array_fill(0,count($answers),1.0) &&
        blankScore($q,array_fill(0,count($answers),$kind==='label'?'No':'7'))===array_fill(0,count($answers),0.0),
        'An SI or concept response was scored on the wrong field');
    $html=strip_tags(blankRender($q),'<input>');
    blankCheck(!str_contains($html,'___') && substr_count($html,'<input')===count($answers) &&
        (!$parts || (array_column($q['parts'],'prompt')===$parts && preg_match('~a = <input[^>]+> m/s².*?F = <input[^>]+> N.*?d = <input[^>]+> m~s',$html))),
        'Native SI input placement lost the measurement, changed the draft, or added an extra input');
}
foreach (['Use SI units. F = ___','Use SI units. Mass = ___ lb','Use SI units. Speed = ___ km/h',
    'Include the SI unit. F = ___ N','Use SI units. F = ___ N. Include units.',
    'Use SI units. F = ___ N. Show your work.','Use SI units. F = ___ N. Round to the nearest tenth.'] as $prompt) {
    blankCheck(!stemStudioBareNumberAllowed($prompt),'A missing SI suffix or a written requirement was ignored: '.$prompt);
}
blankCheck(stemStudioUnitInstruction('Use SI units. Mass = ___')==='required' &&
    stemStudioUnitInstruction('Use SI units. Is it greater? Yes / No')==='' &&
    stemStudioUnitInstruction('Use SI units. Is it greater? Yes / No. Include units.')==='required',
    'Only a standalone SI heading can be discarded for the binary choice');
// The native input belongs to the active writing space. Context can cite a
// literal underscore, and the scratch grid may come before or after it.
foreach (["\n","\r\n","\r","\u{0085}","\u{2028}","\u{2029}"] as $break) {
    $context="Context from exercise 3a (for reference only)\nThe sample shows “___” and [blank].\n\nQuestion\n";
    $grid="Formula | Substitution | Answer\n___ | [blank] | ___";
    foreach (["$grid\nActive Δ ___ end","Active Δ ___ end\n$grid"] as $body) {
        foreach (['number'=>['number'=>'8','tolerance'=>'0'],'string'=>['blankanswer'=>'Ar','casesensitive'=>true]] as $type=>$key) {
            $prompt=str_replace("\n",$break,$context.$body);
            $sample=['worksheetImport'=>true,'type'=>$type,'prompt'=>$prompt,'points'=>2,'approved'=>true]+$key;
            blankCheck(!stemStudioMultipleTypedSlots($sample),'Reference text caused an extra control');
            $html=blankRender($sample);
            blankCheck(substr_count($html,'<input')===1 && substr_count($html,'___')===3 &&
                preg_match('~Active Δ (?:<span>)?<input[^>]+name="qn0".*? end~su',$html),
                'A writing space in the example or scratch grid received the answer');
            blankCheck(blankScore($sample,[$type==='number'?'8':'Ar'])===[1.0] &&
                blankScore($sample,[$type==='number'?'0':'AR'])===[0.0],'Example changed grading');
            $sample['prompt'].=$break.'One more [blank].';
            blankCheck(stemStudioMultipleTypedSlots($sample),'An additional task was hidden by context');
        }
    }
}
foreach (["Context (for reference only)\nRead ___", "Context\nRead ___\n\nQuestion",
          "An example with “___”", "Read the prompt “___” and write"] as $prefix) {
    $sample=['worksheetImport'=>true,'type'=>'number','number'=>'3','prompt'=>$prefix."\nMeasure ___ cm"];
    blankCheck(stemStudioMultipleTypedSlots($sample),'Quoted or incomplete context silently removed a field');
}
echo "$checks native measurement blank and angle direction checks passed\n";
