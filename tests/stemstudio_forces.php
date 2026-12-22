<?php
// Synthetic worked force problems only. No worksheet images or provider calls.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function forceCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function forceRoundTrip(array $input,array $keys): void {
    global $DBH;
    stemStudioRecordCheck($input,'blind');
    forceCheck(stemStudioVerification($input)===null,'A whole-answer check must not certify multiple forces');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $q=$draft['questions'][0];
    forceCheck($draft===stemStudioRecoverWorksheetFields($draft),'Recovery is idempotent');
    forceCheck($q['type']==='multipart' && $q['referenceKey']===$input['referenceKey'] &&
        $q['sourcePage']===$input['sourcePage'] && str_starts_with($q['sourceWarning'],'Earlier warning.'),
        'Preserve shared working, source and earlier warnings');
    forceCheck(!isset($q['answerCheck']) && !isset($q['answerSeal']) && !isset($q['sourceCheck']) &&
        !$q['verified'] && !$q['answerVerified'],'Invalidate prior checks');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    forceCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Teacher approval required after reload');
    $q=$saved['questions'][0];
    forceCheck(array_column($q['parts'],'referenceKey')===$keys &&
        array_column($q['parts'],'type')===array_fill(0,count($keys),'essay'),'Separate private keys for written work');
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    forceCheck(empty($render['errors']) && !isset($render['jsparams']['ans']),'Render manual response fields');
    forceCheck(substr_count($render['html'],'<textarea')===count($keys),'Each response has its own written input');
    $visible=html_entity_decode(strip_tags($render['html']));
    foreach ($keys as $key) forceCheck(!str_contains($visible,$key),'No teacher solutions in student view');
    forceCheck(count($render['weights'])===count($keys) && abs(array_sum($render['weights'])-$input['points'])<1e-8 &&
        min($render['weights'])>0 && max($render['weights'])-min($render['weights'])<.010001,'Conserve point totals');
    if (isset($input['diagram'])) {
        forceCheck(!preg_match('/\b(left|right|upward|downward)\b/i',$visible),'Do not expose vector directions');
        forceCheck(str_contains($q['sourceWarning'],'Compare each vector'),'Keep the diagram review requirement');
        forceCheck(substr_count($render['html'],'block-diagram.png')===1 && !str_contains($q['prompt'],'second blank') &&
            substr_count(implode(' ',array_column($q['parts'],'prompt')),'direction')===2,
            'Share one figure and retain direction requirements on both vectors');
    }
}
$common=['title'=>'Synthetic work','type'=>'essay','points'=>1,'sourcePage'=>2,'worksheetImport'=>true,
    'sourceWarning'=>'Earlier warning.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$cases=['For 4 kg: a = 24/4 = 6 m/s²','For 8 kg: a = 24/8 = 3 m/s²'];
$pair=['prompt'=>'Show your work. Find accelerations when a 24 N net force is applied to a 4 kg object and to a 8 kg object.',
    'referenceKey'=>"Given: F = 24 N; m = 4 kg and 8 kg.\nFormula: a = F/m.\n".implode("\n",$cases)]+$common;
forceRoundTrip($pair,$cases);
$weights=['Earth, using g ≈ 9.8 m/s²: W ≈ (120 kg)(9.8 m/s²) = 1,176 N.',
    'Mars, interpreting the given g as 3.7 m/s²: W = (120 kg)(3.7 m/s²) = 444 N. The printed unit kg·m/s² measures force.'];
$gravity=['prompt'=>"Show your work.\nWhat is the weight of a 120 kg mass on Earth? On Mars (\\(g = 3.7\\) kg·m s⁻²)",
    'referenceKey'=>"Given: m = 120 kg. Formula: W = mg.\n".implode("\n",$weights)]+$common;
forceRoundTrip($gravity,$weights);
$review=$gravity;
forceCheck(stemStudioRecoverForces($review) && $review['prompt']===$gravity['prompt'] &&
    str_contains($review['sourceWarning'],'force unit') && str_contains($review['sourceWarning'],'Earlier warning.'),
    'Flag inconsistent units without silently changing source or teacher notes');
$regular=str_replace(['interpreting the given g as',' The printed unit kg·m/s² measures force.'],['using g =',''],$weights);
forceRoundTrip(['prompt'=>str_replace('kg·m s⁻²','m/s²',$gravity['prompt']),
    'referenceKey'=>"Given: m = 120 kg. Formula: W = mg.\n".implode("\n",$regular)]+$gravity,$regular);
foreach ([
    ['referenceKey'=>str_replace('1,176','1,175',$gravity['referenceKey'])],
    ['referenceKey'=>str_replace('1,176','11,76',$gravity['referenceKey'])],
    ['referenceKey'=>str_replace('Mars','Earth',$gravity['referenceKey'])],
    ['referenceKey'=>str_replace('(120 kg)','(121 kg)',$gravity['referenceKey'])],
    ['referenceKey'=>str_replace('3.7','3.8',$gravity['referenceKey'])],
    ['referenceKey'=>$gravity['referenceKey']."\nAlso grade this."],
    ['prompt'=>$gravity['prompt'].' Give the total.'],['approved'=>true],['rubric'=>'Teacher rules'],
] as $change) {
    $original=$q=$change+$gravity;
    forceCheck(!stemStudioRecoverForces($q) && $q===$original,'No partial or conflicting split');
}
$vectors=['ΣF = 25 - 10 = 15 N left','m = Fgrav/g = 50/10 = 5 kg','a = ΣF/m = 15/(50/10) = 3 m/s² left'];
$block=['diagram'=>['id'=>'block-diagram','alt'=>'Synthetic block illustration'],
    'prompt'=>"Show your work. For the force diagram, find net force, mass and acceleration. ".
        "Give the direction (the second blank) of two vector quantities.\nZ.\nΣF =\nm =\na =",
    'referenceKey'=>"Using g = 10 m/s²:\nThe vertical forces cancel: 50 - 50 = 0 N.\n".implode("\n",$vectors)]+$common;
$split=['ΣF = 25 - 10 = 15 N','left',$vectors[1],'a = ΣF/m = 15/(50/10) = 3 m/s²','left'];
forceRoundTrip($block,$split);
forceRoundTrip(['prompt'=>str_replace(' (the second blank)','',$block['prompt'])]+$block,$vectors);
forceRoundTrip(['prompt'=>str_replace('second blank',"second\nblank",$block['prompt']),
    'referenceKey'=>str_replace('left','right.',$block['referenceKey']),'points'=>3]+$block,
    str_replace('left','right',$split));
foreach ([
    ['approved'=>true],['points'=>0],['parts'=>[['type'=>'essay']]],['worksheetImport'=>false],['rubric'=>[]],
    ['parts'=>''],['sourceWarning'=>[]],
    ['prompt'=>str_replace('Show your work. ','',$block['prompt'])],
    ['diagram'=>null],['prompt'=>$block['prompt'].' Also give the velocity.'],['referenceKey'=>''],
    ['referenceKey'=>str_replace('3 m/s² left','3 m/s² right',$block['referenceKey'])],
    ['referenceKey'=>str_replace('25 - 10','25 - 8',$block['referenceKey'])],
    ['referenceKey'=>str_replace('50 - 50','50 - 40',$block['referenceKey'])],
    ['referenceKey'=>str_replace('= 5 kg','= 7 kg',$block['referenceKey'])],
    ['referenceKey'=>str_replace('= 3 m/s²','= 4 m/s²',$block['referenceKey'])],
    ['referenceKey'=>str_replace($vectors[2],'',$block['referenceKey'])],
    ['referenceKey'=>str_replace('g = 10','g = 0',$block['referenceKey'])],
    ['referenceKey'=>str_replace('24/4','24/8',$pair['referenceKey'])]+$pair,
    ['referenceKey'=>str_replace('6 m/s²','5 m/s²',$pair['referenceKey'])]+$pair,
] as $changes) {
    $original=$q=$changes+$block;
    forceCheck(!stemStudioRecoverForces($q) && $q===$original,'Leave unsupported, missing or conflicting work unchanged');
}
echo "Force response checks passed: $checks\n";
