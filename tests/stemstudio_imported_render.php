<?php
// Offline. Mount both pinned runtimes and an empty disposable assessment/qimages.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
session_start(['save_path'=>sys_get_temp_dir(),'use_cookies'=>0,'cache_limiter'=>'']);

function oldPicture(array $params): string {
    return stemStudioWorkspace(static function ($dir) use ($params) {
        stemStudioEngine($dir, ['VERSHION_RENDER_FIG'=>'strata',
            'VERSHION_FIG_PARAMS'=>json_encode($params,JSON_THROW_ON_ERROR),
            'VERSHION_OUT'=>"$dir/old.png"], 15);
        return stemStudioSaveImage(file_get_contents("$dir/old.png"));
    });
}
function expectPicture(bool $ok, string $why): void {
    if (!$ok) throw new RuntimeException($why);
}

$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$params=['show_answers'=>false,'style'=>'Print','title'=>'Rock layers'];
$old=oldPicture($params);
$current=stemStudioRenderFigure(['id'=>'strata','params'=>$params]);
expectPicture($old!==$current,'Fixture must exercise the difference between the two renderers');
$item=['worksheetImport'=>true,'type'=>'number','prompt'=>'Count the layers.',
    'number'=>'4','points'=>1,'diagram'=>['id'=>$old,'source'=>'strata','params'=>$params,'alt'=>'Unlabelled rock layers']];
$item['answerSeal']=stemStudioAnswerSeal($item);
expectPicture(stemStudioHiddenFigureIssue($item)==='', 'Reopen the original signed diagram');
expectPicture(stemStudioHiddenFigureIssue(['approved'=>true]+$item)==='', 'Approval preserves the saved copy');

// Earlier numeric questions used the v1 receipt. The picture remains
// authentic while the old answer still needs explicit teacher review.
$retired=$item;
$retired['answerCheck']='blind';
$retired['answerSeal']=stemStudioAnswerSignature($retired,'studio-answer-v1');
$retired=stemStudioNormalizeDraft(['questions'=>[$retired]])['questions'][0];
expectPicture(stemStudioRetiredResult($retired) && !$retired['verified'] && !$retired['answerVerified'],
    'An older picture receipt must not reverify the answer');
unset($_SESSION['stem_legacy_student_renders']);
expectPicture(stemStudioHiddenFigureIssue($retired)==='', 'Check a retired receipt without cached evidence');
try {
    stemStudioCompileQuestion($retired,true);
    throw new RuntimeException('A picture receipt cannot replace teacher approval');
} catch (InvalidArgumentException $e) {}
$retired['approved']=true;
$retired=stemStudioNormalizeDraft(['questions'=>[$retired]])['questions'][0];
expectPicture($retired['approved'] && !$retired['answerVerified'] &&
    str_contains(stemStudioCompileQuestion($retired,true)['text'],$old),'Allow teacher-reviewed legacy art');
$retired['number']='5';
expectPicture(stemStudioHiddenFigureIssue($retired)!=='','Changed key reused an older picture receipt');

// The earlier success must not bless a subsequent upload or a changed draft.
$other=$item;
unset($other['answerSeal']);
expectPicture(stemStudioHiddenFigureIssue($other)!=='', 'An unsigned import needs a current render');
$other['diagram']['id']=$current;
expectPicture(stemStudioHiddenFigureIssue($other)==='', 'Current editor copies still work without import evidence');
$other=$item;
$other['prompt']='A different task';
expectPicture(stemStudioHiddenFigureIssue($other)!=='', 'The previous receipt cannot validate a new task');
$other=$item;
$other['diagram']['params']['title']='New settings';
$other['answerSeal']=stemStudioAnswerSeal($other);
expectPicture(stemStudioHiddenFigureIssue($other)!=='', 'An intact receipt alone does not prove the pixels');
$other=$item;
$other['diagram']['id']=oldPicture(['show_answers'=>true]+$params);
$other['answerSeal']=stemStudioAnswerSeal($other);
expectPicture(stemStudioHiddenFigureIssue($other)!=='', 'A labeled copy cannot stand in for the student image');
// A check followed by publication used to charge both renderers on
// each pass. With 31 different pictures this crossed the 120-render limit.
if (in_array('--batch',$argv,true)) {
    $_SESSION=[];
    $batch=[];
    for ($i=1;$i<=31;$i++) {
        $q=['approved'=>true]+$item;
        $q['diagram']['params']['title']='Layers '.$i;
        $q['diagram']['id']=oldPicture($q['diagram']['params']);
        $q['answerSeal']=stemStudioAnswerSeal($q);
        $batch[]=$q;
    }
    foreach ($batch as $q) stemStudioCompileQuestion($q,true);
    $spent=array_sum($_SESSION['stem_model_calls']['render']);
    expectPicture($spent>0 && $spent<=62 && count($_SESSION['stem_legacy_student_renders'])===31,'Unexpected render count');
    foreach ($batch as $q) stemStudioCompileQuestion($q,true);
    expectPicture(array_sum($_SESSION['stem_model_calls']['render'])===$spent,'Publication spent the render budget twice');
    unset($q['answerSeal']);
    expectPicture(stemStudioHiddenFigureIssue($q)!=='','Unsigned copy reused a signed comparison');
    echo "31 signed diagrams passed a second compilation without repeat renders.\n";
}
$_SESSION['stem_model_calls']['render']=[intdiv(time(),900)=>120];
try {
    stemStudioHiddenFigureIssue($other);
    throw new RuntimeException('A render limit was treated as a picture mismatch');
} catch (StemStudioModelBudgetExceeded $e) {}
session_destroy();
echo "Saved student diagram, changed settings, signature and visible-answer controls passed.\n";
