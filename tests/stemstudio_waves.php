<?php
// Synthetic worksheet layouts. Exercise the cached importer and native scorer offline.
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
function waveCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function waveRecover(array $input): array {
    global $DBH;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    waveCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeated recovery must be stable');
    $q=$draft['questions'][0];
    waveCheck(($q['diagram']??null)===($input['diagram']??null) && $q['sourcePage']===$input['sourcePage'] &&
        ($q['referenceKey']??null)===($input['referenceKey']??null),'Retain the source drawing, page and private key');
    waveCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
        !isset($q['answerSeal']) && str_contains($q['sourceWarning'],'Earlier warning.') &&
        $q['sourceWarning']!==$input['sourceWarning'],'Clear stale checks and preserve earlier warnings');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    waveCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']) &&
        stemStudioWavesNeedsReview($saved['questions'][0]),'Require teacher review after saving and reloading');
    return $saved['questions'][0];
}
function waveRoundTrip(array $input,array $answers,int $count): array {
    global $DBH;
    $q=waveRecover($input);
    waveCheck($q['type']==='multipart' && count($q['parts'])===$count &&
        array_column($q['parts'],'blankanswer')===$answers && !stemStudioUnkeyedMultipart($q),
        'Each native field has its own answer in printed order');
    $q['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$q]],true,true)[0];
    waveCheck(($check['scoredParts']??null)===count($answers),'After approval, assignment checks pass at each preview seed');
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    waveCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        substr_count($render['html'],'waves.png')===(int)isset($input['diagram']),
        'Student rendering keeps one copy of a shared image and suppresses answers');
    waveCheck(count($render['weights'])===$count && abs(array_sum($render['weights'])-$input['points'])<1e-8 &&
        max($render['weights'])-min($render['weights'])<.010001 && min($render['weights'])>0,
        'Split total points equally to cents');
    waveCheck(stemStudioCheckScoring($DBH,$q,$compiled)===count($answers),'Score every auto-graded field correct and blank');
    return [$q,$render['html']];
}
function waveScore(array $q,array $answers,array $expected): void {
    global $DBH;
    $compiled=stemStudioCompileQuestion($q,true);
    $post=$_POST;
    try {
        $_POST=[];
        foreach ($answers as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0,array_fill_keys(array_keys($answers),true));
        waveCheck(empty($score['errors']) && array_map('intval',array_intersect_key($score['raw'],$answers))===$expected,
            'Only the incorrect field should lose its own credit');
    } finally {
        $_POST=$post;
    }
}

$base=['title'=>'Practice','type'=>'essay','points'=>1,'sourcePage'=>2,'worksheetImport'=>true,
    'sourceWarning'=>'Earlier warning.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'answerCheck'=>['version'=>1],'answerSeal'=>'stale','answerVerified'=>true,'verified'=>true];
$image=['id'=>'waves','alt'=>'Synthetic drawing for a layout test'];
$labels=$base+['diagram'=>$image,'prompt'=>"Using the diagram below, label the parts of the wave:\n".
    "#____ = amplitude  The height above equilibrium.\n#___ = trough  A low point.\n".
    "#___ = crest  A high point.\n#___ = wavelength  The length of one cycle.\n".
    "#___ = line of origin  Indicates rest position.",
    'referenceKey'=>"Trough: 4\r\nLine of origin: 2\r\nAmplitude: 5\r\nWavelength: 1\r\nCrest: 3"];
[$q,$html]=waveRoundTrip($labels,['5','4','3','1','2'],5);
waveCheck(str_contains($html,'height above equilibrium') && str_contains($html,'Diagram number') &&
    !str_contains($html,'diagram below') && !str_contains($html,'Trough: 4'),
    'Preserve definitions without displaying the number key');
waveScore($q,['5','2','3','1','2'],[1,0,1,1,1]);
$q['parts'][0]['points']=.35;
$q['parts'][4]['points']=.05;
$adjusted=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
waveCheck(array_map('floatval',$adjusted['weights'])===[.35,.20,.20,.20,.05],
    'Teacher edits to individual weights reach the native scorer');

$orders=$base+['diagram'=>$image,'prompt'=>"Rank the waves in order of increasing wavelength and amplitude:\n".
    "Wavelength: Shortest ___ ___ ___ ___ Longest\nAmplitude: Shortest ___ ___ ___ ___ Longest",
    'referenceKey'=>"Amplitude, shortest to longest: B, D, C, A\nWavelength, shortest to longest: A, C, D, B"];
[$q,$html]=waveRoundTrip($orders,['ACDB','BDCA'],2);
waveCheck(!str_contains($html,'ACDB') && !str_contains($html,'B, D, C, A') &&
    str_contains($html,'four letters'),'Explain entry format without exposing an order');
waveScore($q,['acdb','BDAC'],[1,0]);
waveScore($q,['A C D B','B, D, C, A'],[1,1]);

$example=$base+['diagram'=>$image,'prompt'=>"The wave shown below is a compression wave, also called a [blank] wave.\n".
    "Name one example of a compression wave: ___",'referenceKey'=>'Longitudinal wave. Example: a pulse in a spring.'];
[$q,$html]=waveRoundTrip($example,['longitudinal'],2);
waveCheck($q['parts'][1]['type']==='essay' && $q['parts'][1]['referenceKey']==='a pulse in a spring.' &&
    !str_contains($html,'pulse in a spring') && !str_contains($html,'longitudinal') && !str_contains($html,'shown below') &&
    array_keys(stemStudioDraftRubricOverrides($q,true)['parts'])===[1],
    'Grade alternate examples by rubric and keep both answers private');
waveScore($q,['transverse'],[0]);

foreach ([$labels,$orders,$example] as $input) {
    foreach ([['approved'=>true],['parts'=>[['type'=>'essay']]],['worksheetImport'=>false],
        ['rubric'=>'Previous criterion | 1'],['variants'=>[['prompt'=>'Alternate']]],['bestOf'=>1],
        ['correct1'=>'Teacher answer']] as $custom) {
        $candidate=$original=$custom+$input;
        waveCheck(!stemStudioRecoverWaves($candidate) && $candidate===$original,
            'Leave teacher settings, other layouts and approved questions untouched');
    }
    foreach ([['kind'=>'static-image'],['id'=>''],['id'=>'waves','source'=>'geometry-diagram']] as $diagram) {
        $result=waveRecover(['diagram'=>$diagram]+$input);
        waveCheck($result['type']==='essay','A missing image ID or different drawing type needs a teacher');
    }
    foreach (['diagram','referenceKey'] as $field) {
        $candidate=$input;
        unset($candidate[$field]);
        $result=waveRecover($candidate);
        waveCheck($result['type']==='essay' && $result['prompt']===$input['prompt'],'Do not infer absent evidence');
    }
}
foreach ([[$labels,'referenceKey','Crest: 3','Crest: 4'],[$labels,'referenceKey','Crest: 3','Trough: 3'],
    [$labels,'prompt','crest','amplitude'],[$labels,'prompt','The height','___ The height'],
    [$orders,'referenceKey','A, C, D, B','A, C, C, B'],[$orders,'referenceKey','B, D, C, A','B, D, C, E'],
    [$orders,'referenceKey','Amplitude','Wavelength'],[$orders,'prompt','Shortest','Longest'],
    [$orders,'prompt','___ ___','___'],[$orders,'referenceKey','shortest to longest','longest to shortest'],
    [$example,'referenceKey','Longitudinal','Transverse'],[$example,'referenceKey','Example:',''],
    [$example,'prompt','one example','two examples'],[$example,'prompt',': ___',": ___\nExplain why."]] as [$input,$field,$find,$replace]) {
    $input[$field]=str_replace($find,$replace,$input[$field]);
    $result=waveRecover($input);
    waveCheck($result['type']==='essay' && $result['prompt']===$input['prompt'] && !isset($result['parts']),
        'Reject duplicate, incomplete, conflicting or extra tasks without partially converting');
}
echo "Wave recovery passed $checks checks.\n";
