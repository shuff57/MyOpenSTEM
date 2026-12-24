<?php
// Offline regression cases for printed force diagrams with inline answers.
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
function forceBlankCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}

function forceBlankReview(array $input): array {
    global $DBH;
    stemStudioRecordCheck($input,'blind');
    forceBlankCheck(stemStudioVerification($input)===null,'A single answer check cannot certify multiple blanks');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    forceBlankCheck($saved===stemStudioRecoverWorksheetFields($saved),'Recovery must not duplicate parts or warnings');
    $q=$saved['questions'][0];
    forceBlankCheck($q['diagram']===$input['diagram'] && $q['referenceKey']===$input['referenceKey'] &&
        $q['points']===$input['points'] && str_starts_with($q['sourceWarning'],$input['sourceWarning']),
        'Retain figure, full private reference, points and existing review notes');
    forceBlankCheck(!array_intersect(array_keys($q),['answerCheck','answerSeal','sourceCheck']) &&
        !$q['verified'] && !$q['answerVerified'],'Invalidate earlier checks');
    forceBlankCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Require approval after reload');
    return $q;
}

function forceBlankRoundTrip(array $input,array $keys): void {
    global $DBH;
    $q=forceBlankReview($input);
    forceBlankCheck($q['type']==='multipart' && array_column($q['parts'],'referenceKey')===$keys &&
        array_column($q['parts'],'type')===array_fill(0,count($keys),'essay'),'Private references in blank order');
    $q['approved']=true;
    $render=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    forceBlankCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'<textarea')===count($keys) && substr_count($render['html'],'block-diagram.png')===1,
        'One shared drawing and one written response per blank');
    $visible=stemStudioPlain($render['html']);
    foreach ($keys as $key) forceBlankCheck(!str_contains($visible,$key),'No private keys in the learner prompt');
    $weights=$render['weights'];
    forceBlankCheck(count($weights)===count($keys) && min($weights)>0 &&
        max($weights)-min($weights)<.010001 && abs(array_sum($weights)-$input['points'])<1e-8,
        'Individually weighted blanks must conserve the original total');
}

$base=['type'=>'essay','points'=>1,'title'=>'Synthetic force diagram','worksheetImport'=>true,
    'diagram'=>['id'=>'block-diagram','alt'=>'Practice diagram'],'sourcePage'=>3,
    'sourceWarning'=>'Earlier warning.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$intro="Use the given information for the diagram to fill in the missing blanks.\n";
$simple=['prompt'=>$intro."F_N = ___; F_f = 32 N; F_app = 32 N; F_g = ___\nm = 3 kg\na = ___ m/s²",
    'referenceKey'=>'F_N = 29.4 N; F_g = 29.4 N; a = 0 m/s²']+$base;
forceBlankRoundTrip($simple,explode('; ',$simple['referenceKey']));

// Both assumptions travel with each affected result. A chained equality
// remains intact instead of reconstructing a second numeric answer.
$with='With g = 9.8 m/s²: ';
$instead='If g = 10 m/s² is used instead: ';
$pair=$with.'F_N = 98 N and F_g = 98 N. '.$instead.'F_N = F_g = 100 N.';
$normal=$with."F_N = 98 N.\n".$instead.'F_N = F_g = 100 N.';
$weight=$with."F_g = 98 N.\n".$instead.'F_N = F_g = 100 N.';
$mass=['prompt'=>$intro."F_N = ___; F_f = 10 N; F_app = 30 N; F_g = ___\nm = ___\na = 2 m/s² right",
    'referenceKey'=>'m = 10 kg. '.$pair,'points'=>5]+$base;
forceBlankRoundTrip($mass,[$normal,$weight,'m = 10 kg']);
$friction=['prompt'=>$intro."F_N = ___; F_f = ___; F_app = 30 N; F_g = ___\nm = 10 kg\na = 2 m/s² right",
    'referenceKey'=>'F_f = 10 N. '.$pair]+$base;
forceBlankRoundTrip($friction,[$normal,'F_f = 10 N',$weight]);
$vertical=['prompt'=>$intro."F_N = 72 N; F_g = ___\nm = 6 kg\na = ___ m/s²",
    'referenceKey'=>$with.'F_g = 58.8 N and a = 2.2 m/s² upward. '.$instead.'F_g = 60 N and a = 2 m/s² upward.']+$base;
forceBlankRoundTrip($vertical,[$with."F_g = 58.8 N.\n".$instead.'F_g = 60 N.',
    $with."a = 2.2 m/s² upward.\n".$instead.'a = 2 m/s² upward.']);
$ambiguous=['prompt'=>$intro."F_N = 95 N; F_f = 10 N; F_g = ___\nm = ___\na = ___ m/s²",
    'referenceKey'=>'If vertical acceleration is zero, one possible solution assumes constant gravity.']+$base;
$held=forceBlankReview($ambiguous);
forceBlankCheck($held['type']==='essay' && !isset($held['parts']) && $held['prompt']===$ambiguous['prompt'] &&
    str_contains($held['sourceWarning'],'vertical acceleration'),'Never select an unstated physical assumption');
foreach ([
    str_replace('98 N','99 N',$mass['referenceKey']),
    str_replace('100 N','97 N',$mass['referenceKey']),
    str_replace('m = 10 kg','m = 10 N',$mass['referenceKey']),
    str_replace('F_N = F_g','F_N',$mass['referenceKey']),
    str_replace('F_g = 98','F_N = 98',$mass['referenceKey']),
    str_replace('g = 10 m','g = 9.8 m',$mass['referenceKey']),
    'm = 10 kg. '.$pair.' Another possibility exists.',
    'm = 10 kg. '.$with.'F_N = 98 N and F_g = 98 N.',
    'F_N = 98 N; F_g = 98 N; m = 11 kg',
] as $bad) {
    $q=forceBlankReview(['referenceKey'=>$bad]+$mass);
    forceBlankCheck($q['type']==='essay' && !isset($q['parts']) && $q['prompt']===$mass['prompt'],
        'A conflict, duplicate, missing answer or unsupported alternative must never yield a partial split');
}
foreach ([
    ['approved'=>true],['worksheetImport'=>false],['parts'=>[['type'=>'essay']]],['points'=>0],
    ['points'=>'1'],['rubric'=>'Grade all work together'],['table'=>[]],['correct1'=>'Accept units'],
    ['hintNotes'=>'Teacher notes'],['qid'=>45],['diagram'=>null],['diagram'=>['id'=>[]]],
    ['referenceKey'=>[]],['sourceWarning'=>[]],['prompt'=>$simple['prompt']."\nAnswer any two."],
    ['prompt'=>str_replace(['F_N = ___','F_g = ___'],['F_N = 29.4 N','F_g = 29.4 N'],$simple['prompt'])],
    ['prompt'=>"Show your work. For the force diagram, find net force, mass and acceleration.\nΣF =\nm =\na ="],
] as $change) {
    $q=$original=$change+$simple;
    forceBlankCheck(!stemStudioRecoverForceBlanks($q) && $q===$original,'Keep other tasks and teacher edits intact');
}
echo "Force blank checks passed: $checks\n";
