<?php
// Offline. Mount both pinned runtimes and an empty disposable assessment/qimages.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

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
    'number'=>'4','points'=>1,'diagram'=>['id'=>$old,'source'=>'strata','params'=>$params]];
$item['answerSeal']=stemStudioAnswerSeal($item);
expectPicture(stemStudioHiddenFigureIssue($item)==='', 'Reopen the original signed diagram');
expectPicture(stemStudioHiddenFigureIssue(['approved'=>true]+$item)==='', 'Approval preserves the saved copy');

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
echo "Saved student diagram, changed settings, signature and visible-answer controls passed.\n";
