<?php
// A teacher may leave every printed response for manual grading, or key a
// specific measurement after reviewing it. Use the real local V2 endpoints.
if (PHP_SAPI!=='cli') exit(2);
$manual=['type'=>'multipart','points'=>1,'worksheetImport'=>true,'approved'=>true,
    'sourcePage'=>4,'sourcePointsReview'=>true,'referenceKey'=>'Private combined answer',
    'prompt'=>'Record the seedling lengths.','parts'=>[
        ['type'=>'essay','points'=>.34,'prompt'=>'1. Stem: [blank] cm','referenceKey'=>''],
        ['type'=>'essay','points'=>.33,'prompt'=>'2. Root: ______________ mm','referenceKey'=>''],
        ['type'=>'essay','points'=>.33,'prompt'=>'Compare the two measurements.','referenceKey'=>''],
    ]];
$updated=$manual;
$updated['parts'][0]['type']='number';
$updated['parts'][0]['number']='12';
$updated['parts'][0]['tolerance']='0';
$updated['parts'][1]['referenceKey']='Private root answer';
$examples=($argv[1]??'')==='--teacher'
    ? json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR)
    : [$manual,$updated];
// The server normalizes these fields on save after the teacher edit.
foreach ($examples as &$example) $example+=['answerVerified'=>false,'verified'=>false,'verification'=>''];
unset($example);
define('GRADEBOOK_FIXTURE_ITEMS',$examples);
require __DIR__.'/stemstudio_gradebook.php';
$input=['qn1000'=>'12','qn1001'=>'55','qn1002'=>'The stem is longer.',
    'qn2000'=>'12','qn2001'=>'55','qn2002'=>'The stem is longer.'];
$parts='[[0,1,2],[0,1,2]]';
$token=json_encode(array_fill(0,2,['regen'=>0,'tries'=>[0,0,0]]));
$time=(time()-2)*1000;
function printedCheck(array $response,int $tries): void {
    gradebookCheck(empty($response['error']) && empty($response['scoreerrors']) &&
        !str_contains(json_encode($response),'Private '),'Unexpected submission error or reference disclosure');
    foreach ([0,1] as $n) {
        $q=$response['questions'][$n];
        gradebookCheck(empty($q['errors']) && $q['try']===$tries && !isset($q['jsparams']['ans']),
            'Wrong try or exposed answers');
        preg_match_all('/<(textarea|input)\b[^>]*\bname="qn(\d+)"/i',$q['html'],$matches);
        $first=1000*($n+1);
        gradebookCheck(array_map('intval',$matches[2])===range($first,$first+2) &&
            $matches[1]===[$n?'input':'textarea','textarea','textarea'],'Incorrect response controls');
    }
}
printedCheck(gradebookRequest('startassess',200,200),0);
$save=gradebookRequest('autosave',200,200,$input+['autosave-tosaveqn'=>$parts,'autosave-verification'=>$token,
    'autosave-timeactive'=>'[1000,1000]','autosave-lastloaded'=>json_encode([$time,$time])]);
gradebookCheck(($save['autosave']??null)==='done','Autosave failed');
$again=gradebookRequest('startassess',200,200);
printedCheck($again,0);
foreach ($again['questions'] as $q) {
    gradebookCheck($q['usedautosave']===[0,1,2] && str_contains($q['html'],'The stem is longer.'),'Lost saved response');
}
$submit=gradebookRequest('scorequestion',200,200,$input+['toscoreqn'=>$parts,'verification'=>$token,
    'timeactive'=>'2000,2000','lastloaded'=>"$time,$time"]);
printedCheck($submit,1);
printedCheck(gradebookRequest('startassess',200,200),1);
foreach ([0,1] as $n) {
    $q=gradebookRequest('gbloadquestionver',80,200,[],$n);
    foreach ($q['parts'] as $i=>$part) {
        $auto=$n===1 && !$i;
        gradebookCheck((bool)$part['req_manual']===!$auto && $part['score']==($auto?.34:0) &&
            $part['points_possible']==($i?.33:.34),'Wrong per-field credit or review state');
        $answer=$q['other_tries'][$i][0];
        gradebookCheck($answer===$input['qn'.(1000*($n+1)+$i)],
            'Submission history belongs to a different field');
    }
}
$marks=['0-0-0-0'=>1,'0-0-0-1'=>0,'0-0-0-2'=>1,'0-1-0-1'=>1,'0-1-0-2'=>1];
$result=gradebookRequest('gbsave',80,200,['scores'=>json_encode($marks),'feedback'=>'{}','releasescore'=>1]);
// AssessRecord records the assessment total to tenths. Individual
// questions and each earned share must retain their full precision.
gradebookCheck($result['newscores']['0-0-0'][0]===.67 && $result['newscores']['0-1-0'][0]===1 &&
    $result['gbscore']===1.7,'Teacher marks did not apply with one-point totals');
foreach ([0=>[.34,0,.33],1=>[.34,.33,.33]] as $n=>$expected) {
    $review=gradebookRequest('gbloadquestionver',200,200,[],$n);
    gradebookCheck(array_column($review['parts'],'score')===$expected &&
        !array_filter(array_column($review['parts'],'req_manual')) && !str_contains(json_encode($review),'Private '),
        'Wrong released response or key disclosure');
}
echo "$checks manual split, autosave, gradebook and history checks passed\n";
