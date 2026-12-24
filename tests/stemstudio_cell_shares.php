<?php
// Synthetic table in the same offline compiler used for imported worksheets.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function shareCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function shareScore(array $compiled,array $answers): array {
    global $DBH;
    $previous=$_POST;
    try {
        unset($_SESSION['choicemap']);
        $_POST=[];
        foreach ($answers as $i=>$v) $_POST['qn'.(1000+$i)]=$v;
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        shareCheck(empty($score['errors']),'Native scorer errors');
        return $score;
    } finally {
        $_POST=$previous;
    }
}

$item=['type'=>'table','points'=>8,'prompt'=>'Fill in the missing values.','worksheetImport'=>true,
    'table'=>['rows'=>[
        ['Sample','Mass','State','Substance'],
        ['Trial A',['answer'=>'8743'],'solid',['answer'=>'calcite','accept'=>['calc spar']]],
        ['Trial B','27',['answer'=>'liquid','options'=>['solid','liquid']],'water']
    ]]];
$item['answerCheck']='blind';
$item['answerSeal']=stemStudioAnswerSeal($item);
stemStudioUpdateVerification($item);
shareCheck($item['verified'] && $item['answerVerified'],'Start with an independently checked table');
$original=stemStudioCompileQuestion($item,true);
shareCheck(str_contains($original['control'],'$answeights = [1,1,1]'."\n"),'Missing shares keep the old equal grading');
$equal=$item;
$equal['approved']=true;
$equal['table']['rows'][1][3]['weight']=1;
shareCheck(stemStudioCompileQuestion($equal,true)===$original,'Explicit default produces identical control code');

$edited=$item;
$edited['table']['rows'][1][1]['weight']=2;
$edited['table']['rows'][2][2]['weight']=7;
$draft=json_decode(json_encode(['questions'=>[$edited]],JSON_THROW_ON_ERROR),true);
$saved=stemStudioNormalizeDraft($draft);
$weighted=$saved['questions'][0];
shareCheck($weighted['table']===$edited['table'] && $weighted['points']===8,'Preserve shares and point total after save');
shareCheck(!$weighted['verified'] && !$weighted['answerVerified'] && $weighted['verification']==='' &&
    isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Old independent check cannot approve edited weights');
$weighted['approved']=true;
$compiled=stemStudioCompileQuestion($weighted,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
shareCheck($compiled['points']===8 && array_map('intval',$render['weights'])===[2,1,7],
    'Only answer cells participate, in printed order, with missing shares defaulting to one');
shareCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
    !preg_match('/8743|calcite|calc spar|answeights/i',$render['html']) &&
    $compiled['text']===$original['text'],'Student view hides private keys and grading control');
shareCheck(stemStudioCheckScoring($DBH,$weighted,$compiled)===3,'Keys earn full credit and empty cells earn none');
$score=shareScore($compiled,['8743','calc spar','0']);
shareCheck(array_map('floatval',$score['raw'])===[1.,1.,0.] &&
    array_map('floatval',$score['scores'])===[.2,.1,0.] && abs(8*array_sum($score['scores'])-2.4)<1e-8,
    'Number and accepted alternative earn three of ten shares');
$score=shareScore($compiled,['12','invalid','1']);
shareCheck(array_map('floatval',$score['scores'])===[0.,0.,.7],'Dropdown alone earns seven shares');
$scaled=$weighted;
$scaled['table']['rows'][1][1]['weight']=20;
$scaled['table']['rows'][1][3]['weight']=10;
$scaled['table']['rows'][2][2]['weight']=70;
shareCheck(shareScore(stemStudioCompileQuestion($scaled,true),['12','invalid','1'])['scores']===$score['scores'],
    'Scaling every share equally leaves grades unchanged');

foreach ([null,'','2','1.5',false,true,1.0,1.5,0,-1,100,[],['value'=>1]] as $invalid) {
    $bad=$weighted;
    $bad['table']['rows'][2][2]['weight']=$invalid;
    try {
        stemStudioCompileQuestion($bad,true);
        shareCheck(false,'Invalid share reached the native scorer');
    } catch (InvalidArgumentException $e) {
        shareCheck(str_contains($e->getMessage(),'data row 2, column 3'),'Identify the invalid cell');
    }
}

$written=$weighted;
$written['table']['rows'][0][3]='Explain';
$written['table']['rows'][1][3]=['answer'=>'Mass is conserved during melting.','weight'=>3];
$writtenRender=stemStudioRender($DBH,stemStudioCompileQuestion($written,true),7,true,false);
$example=stemStudioRubricDraftExample($writtenRender,[1],$writtenRender['weights'],$written['points']);
shareCheck(!str_contains($writtenRender['html'],'conserved') && $example['written_parts'][0]['maximum_points']===2.,
    'Written responses keep the reference private and receive a proportional rubric maximum');

// A larger recovered table can have many shares per point. Do not round
// individual shares to cents before the native scorer sees them.
$large=$weighted;
$large['points']=1;
$rows=[['Trial','Reading A','Reading B']];
$answers=[];
for ($r=1;$r<=17;$r++) {
    $rows[]=['Trial '.$r,['answer'=>(string)$r],['answer'=>(string)(100+$r),'weight'=>$r===17?99:1]];
    array_push($answers,'','');
}
$answers[33]='117';
$large['table']['rows']=$rows;
$question=stemStudioCompileQuestion($large,true);
$preview=stemStudioCheckDraft($DBH,['questions'=>[$weighted,$large]],true);
shareCheck(array_column($preview,'scoredParts')===[3,34],'Preview independent tables, including all 34 cells');
$score=shareScore($question,$answers);
shareCheck(array_sum($score['answeights'])==132 && array_sum($score['scores'])===.75,
    'The last cell alone is worth 99 of 132 shares');
echo "Table cell shares passed $checks checks.\n";
