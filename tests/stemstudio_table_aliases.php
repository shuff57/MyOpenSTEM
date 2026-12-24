<?php
// Synthetic, offline checks of reopened table keys and native student answers.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$stemStudioLiveScoring=false;
$stemCellMeaningTestJudge=static function(){throw new RuntimeException('Unexpected meaning check');};
$checks=0;
function aliasCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function aliasTable(array $cells,bool $exact=false): array {
    $rows=[['Sample','Reading']];
    foreach ($cells as $i=>$cell) $rows[]=['Item '.($i+1),$cell];
    return ['type'=>'table','points'=>8,'prompt'=>'Fill the chart.','table'=>['rows'=>$rows,'exact'=>$exact]];
}
function aliasExercise(array $item,array $cases): void {
    global $DBH;
    $saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]]),true))['questions'][0];
    aliasCheck($item['table']===$saved['table'],'Reopening rewrote a table');
    $q=stemStudioCompileQuestion($saved,true);
    $row=['id'=>17,'qtype'=>$q['type'],'qtext'=>$q['text'],'description'=>$q['description'],'control'=>$q['control'],
        'qcontrol'=>'','answer'=>'','solution'=>'','solnopts'=>0,'hasimg'=>0,'a11yalttype'=>0,'a11yalt'=>0,
        'solutionopts'=>0,'lastmoddate'=>0];
    $_POST=[];
    $student=stemStudioStandalone($DBH,$row,7,false);
    $view=$student->displayQuestion(0,['showans'=>false,'includeans'=>false]);
    aliasCheck(empty($view['errors']) && !str_contains(json_encode($view),'private alias'),'Leaked a key in the student view');
    $count=count($item['table']['rows'])-1;
    foreach ($cases as [$answers,$expected]) {
        $submitted=[];
        foreach ($answers as $i=>$v) $submitted['qn'.(1000+$i)]=$v;
        $_POST=$submitted;
        $result=stemStudioStandalone($DBH,$row,7,false)->scoreQuestion(0);
        $_POST=[];
        aliasCheck(!$result['errors'] && count($expected)===$count && $result['raw']==$expected,
            'Student response '.json_encode($submitted).' received '.json_encode($result['raw']).' instead of '.json_encode($expected));
        require_once __DIR__.'/../includes/stemstudiotrial.php';
        $trial=stemStudioTrial($DBH,$saved,$submitted,true);
        aliasCheck(array_column($trial['parts'],'credit')==$expected,'Trial did not match the native score');
        $shares=$result['answeights'];
        aliasCheck(array_column($trial['parts'],'points')==array_map(fn($n)=>$n*8/array_sum($shares),$shares),'Changed cell weights');
    }
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    aliasCheck(($check['scoredParts']??0)===$count,$check['error']??'Wrong count');
}
$legacy=aliasTable([
    ['answer'=>'.50','accept'=>['half','one half','0.75','1/2'],'weight'=>2],
    ['answer'=>'0.50','accept'=>['HALF','one half','.75','1/2']],
    ['answer'=>'−2','accept'=>['zero','0','−5','private alias'],'weight'=>4],
    ['answer'=>'1.59','accept'=>['3.25'],'weight'=>1],
])+['worksheetImport'=>true,'approved'=>true];
aliasExercise($legacy,[
    [['.50','0.50','−2','1.59'],[1,1,1,1]],
    [['0.50','.50','-2','1.59'],[1,1,1,1]],
    [['0.50','.50','-2','1.6'],[1,1,1,0]],
    // No tolerance was stated, so half a printed place is not accepted.
    [['0.505','0.495','0','3.255'],[0,0,1,0]],
    [['.755','0.745','-5.0','3.245'],[0,0,1,0]],
    [['0.5','.500','0','3.250'],[1,1,1,1]],
    [['.75','0.750','-5.0','3.25'],[1,1,1,1]],
    [['0.7550000000000001','.7449999999999999','-5.0000000000000001','3.25501'],[0,0,0,0]],
    [['HALF','half','ZERO','3.25'],[1,1,1,1]],
    [[' one   Half ','ONE HALF','PRIVATE ALIAS','3.3'],[1,1,1,0]],
    [['1/2','1/2','zero','3.15'],[1,1,1,0]],
    [['2/4','0.25+0.25','half','-5'],[0,0,0,0]],
    [[],[0,0,0,0]],
]);
aliasExercise(aliasTable([
    ['answer'=>'0.50 m','accept'=>['0.75 m','50 cm','1.2','half a meter']],
    ['answer'=>'−.50 μm','accept'=>['−.75 μm','−.25','zero']],
    ['answer'=>'9007199254740993','accept'=>['9007199254740995','huge']],
    ['answer'=>'0.0001','accept'=>['−2.5e−3','none','NA']],
],true),[
    [['.75','-.75','9007199254740995','-0.0025'],[1,1,1,1]],
    [['0.75 m','−.75 μm','9007199254740993','−2.5e−3'],[1,1,1,1]],
    [['50 cm','zero','huge','none'],[1,1,1,1]],
    [['1.2','−.25','9007199254740992','NA'],[1,1,0,1]],
    [['50','−.75 μM','9007199254740994','-0.002500000000001'],[0,0,0,0]],
    [['0.75 M','-.751','9007199254740996','0'],[0,0,0,0]],
    [['0.7501','−.50','9007199254740995.0001','n/a'],[0,1,0,0]],
]);
aliasExercise(aliasTable([
    ['answer'=>'Blue','accept'=>['Light blue']],
    ['answer'=>'Blue','accept'=>['Light blue'],'grading'=>'text'],
    ['answer'=>'NaCl','accept'=>['Sodium chloride']],
    ['answer'=>'2','accept'=>['3.25'],'grading'=>'number','tolerance'=>'0.1'],
    ['answer'=>'2','accept'=>['NaCl','slope = 2','x or y','"two"','$answer','\\two','one + one']],
]),[
    [['LIGHT BLUE','Light blue','Sodium chloride','3.35','NaCl'],[1,1,1,1,1]],
    [['Light  Blue','light blue','sodium chloride','3.3500001','nacl'],[1,0,0,0,0]],
    [['blue','blue','Na Cl','1.9','"two"'],[1,0,1,1,1]],
    [['red','green','nacl','3.14','x'],[0,0,0,0,0]],
    [[4=>'x or y'],[0,0,0,0,1]],
    [[4=>'$answer'],[0,0,0,0,1]],
    [[4=>'\\two'],[0,0,0,0,1]],
    [[4=>'one + one'],[0,0,0,0,1]],
    [[4=>'1+1'],[0,0,0,0,0]],
]);
aliasExercise(aliasTable([['answer'=>'No','options'=>['No','Yes'],'accept'=>['No']]]),[[['0'],[1]],[['1'],[0]],[[],[0]]]);
// Check both the original spelling on the teacher's answer sheet and
// native normalization of typed Unicode on primary and alternate keys.
$symbols=aliasTable([
    ['answer'=>'H₂O','accept'=>['CO₂','Fe₂O₃','NaCl'],'grading'=>'text'],
    ['answer'=>'Co','accept'=>['Li⁺','Fe³⁺'],'grading'=>'text'],
    ['answer'=>'−7','accept'=>['−.50','–18'],'grading'=>'text'],
    ['answer'=>'A‑17','accept'=>['X‐1'],'grading'=>'text'],
]);
$symbolCases=[
    [['H₂O','Co','−7','A‑17'],[1,1,1,1]],
    [['CO₂','Li⁺','-.50','X‐1'],[1,1,1,1]],
    [['Fe₂O₃','Fe³⁺','-18','A‑17'],[1,1,1,1]],
    [['H_2O','Co','-7','X‐1'],[1,1,1,1]],
    [['H2O','CO','7','a‑17'],[0,0,0,0]],
    [['h₂o','co','-0.50','A-17'],[0,0,0,0]],
    [['co₂','li⁺','-.5','x‐1'],[0,0,0,0]],
    [['fe₂o₃','fe³⁺','+18','X-1'],[0,0,0,0]],
    [[],[0,0,0,0]],
];
foreach (['-','−','‒','–','—','―'] as $minus) {
    $symbolCases[]=[['NaCl','Co',$minus.'7','A‑17'],[1,1,1,1]];
    $symbolCases[]=[['nacl','co',$minus.'.50','A-17'],[0,0,1,0]];
}
aliasExercise($symbols,$symbolCases);
$compiled=stemStudioCompileQuestion($symbols,true);
$keyView=stemStudioRender($DBH,$compiled,7,true,true);
aliasCheck(array_values($keyView['jsparams']['ans'])===['H₂O','Co','−7','A‑17'],'Teacher display lost its original spelling');
$plainView=stemStudioRender($DBH,$compiled,7,true,false);
aliasCheck(!preg_match('/H₂O|H_2O|CO₂|CO_2|NaCl|Fe₂O₃|−7|A‑17/u',json_encode($plainView,JSON_UNESCAPED_UNICODE)),
    'A text key reached a student preview');
foreach ([null,'one',[1=>1],[1],[''],[' '],[['bad']],array_fill(0,9,'a'),[str_repeat('a',121)],
    ["a\nb"],['a *or* b'],['a·or·b'],['&ZeroWidthSpace;'],['1e999'],['-1e-999']] as $invalid)
    $bad[]=['answer'=>'1','accept'=>$invalid];
$bad[]=['answer'=>'blue *or* cyan'];
$bad[]=['answer'=>'One two three four','accept'=>['word']];
$bad[]=['answer'=>'1','accept'=>['one'],'grading'=>'number','tolerance'=>0];
$bad[]=['answer'=>'Yes','options'=>['Yes','No'],'accept'=>['Y']];
$bad[]=['answer'=>'Yes','options'=>['Yes','No'],'accept'=>['No']];
$bad[]=['answer'=>'Yes','options'=>['Yes',[]]];
$bad[]=['answer'=>'Yes','options'=>['Yes',' Yes ']];
foreach ($bad as $cell) {
    $item=aliasTable([['answer'=>'2'],$cell]);
    try {
        stemStudioCompileQuestion($item,true);
        throw new RuntimeException('Accepted invalid cell '.json_encode($cell));
    } catch (InvalidArgumentException $e) {
        aliasCheck(str_contains($e->getMessage(),'Row 2, column 2.'),'No usable cell address: '.$e->getMessage());
    }
}
foreach (['word',['word',null],['word',''],['word','3'],['word','*or*'],array_fill(0,9,'word')] as $badList)
    aliasCheck(stemstudiotablealias('word',$badList,[])===0,'Accepted an invalid mixed alias list');
echo "$checks table alternative checks passed.\n";
