<?php
// Local conditional scorer and renderer, no account or model required.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function optionalCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    $checks++;
}
function optionalScore(array $question,array $submitted,float $expected): void {
    global $DBH;
    $_POST=[];
    foreach ($submitted as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    $result=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0);
    optionalCheck(empty($result['errors']) && count($result['raw'])===1 &&
        abs($result['raw'][0]-round($expected,3))<.00001,'Expected '.$expected.' for '.json_encode($submitted).' got '.json_encode($result));
}
function optionalReject(array $item): void {
    try { stemStudioCompileQuestion($item,true); }
    catch (InvalidArgumentException $e) { optionalCheck(true, 'Rejected'); return; }
    throw new RuntimeException('Unexpected acceptance '.json_encode($item));
}
$input=['type'=>'multipart','points'=>1,'worksheetImport'=>true,
    'prompt'=>'Choose a minimum of 2 of the 4 parts to complete for credit.',
    'referenceKey'=>"a. 0.749 mol\nb. 0.0213 mol\nc. 1.13 × 10⁻⁵ mol\nd. 5.96 × 10²³ molecules"];
foreach (range('a','d') as $letter) $input['parts'][]=['type'=>'essay','points'=>.25,'prompt'=>$letter.'. Find the quantity.'];
stemStudioRecoverResponseKeys($input);
$input['bestOf']=2;
optionalReject($input);
$input['approved']=true;
$question=stemStudioCompileQuestion($input,true);
optionalCheck($question['type']==='conditional' && $question['points']===1,'One score for the whole question');
$render=stemStudioRender($DBH,$question,7,true,false);
optionalCheck(empty($render['errors']) && substr_count($render['html'],'<input')===4 &&
    str_contains($render['html'],'any 2 of 4') && !str_contains(json_encode($render),'0.749'),'Student rendering and answer privacy');
optionalCheck(stemStudioCheckScoring($DBH,$input,$question)===4,'Scoring probe');
$draft=stemStudioNormalizeDraft(['title'=>'Chemistry','questions'=>[$input]]);
optionalCheck($draft['questions'][0]['bestOf']===2 && !$draft['questions'][0]['verified'],'Review stays manual');
$checksForDraft=stemStudioCheckDraft($DBH,$draft,true);
optionalCheck(($checksForDraft[0]['scoredParts']??null)===4 && count($checksForDraft[0]['seeds'])===3,'Draft rendering and scoring');
$answers=array_column($input['parts'],'number');
for ($i=0;$i<81;$i++) {
    $submitted=[];
    $correct=0;
    foreach ($answers as $j=>$answer) {
        $state=intdiv($i,3**$j)%3;
        if ($state===0) continue;
        if ($state===1) $correct++;
        $submitted[$j]=$state===1?$answer:'0';
    }
    optionalScore($question,$submitted,min(1,$correct/2));
}
optionalScore($question,['','0.0213','0.0000113'],1);
// No tolerance was stated, so half a printed place is not accepted.
optionalScore($question,['.7485', '0.02124', '1.136e-5', '5.98e23'],0);
optionalScore($question,['.74849','0.021351','1.134e-5','5.965E23'],0);
optionalScore($question,['.749','0.02130','1.136e-5','5.98e23'],1);
// A teacher's own tolerance widens those parts.
$wide=$input;
$wide['parts'][0]['tolerance']='0.0005';
$wide['parts'][1]['tolerance']='0.00005';
optionalScore(stemStudioCompileQuestion($wide,true),['.7485','0.02134'],1);
optionalScore($question,['bad','0','-1.13e-5','0'],0);
foreach ([0,-1,4,9,2.1,null,'2',true] as $bad) optionalReject(array_replace($input,['bestOf'=>$bad]));
foreach (['sigfigs'=>'2','type'=>'essay','units'=>'kg','tolerance'=>'-1','number'=>'abc'] as $key=>$value) {
    $bad=$input;
    $bad['parts'][1][$key]=$value;
    optionalReject($bad);
}
$probe=$input;
unset($probe['bestOf']);
optionalCheck(stemStudioCompileQuestion($probe,true)['type']==='multipart','Default individual scoring');
foreach ([2,3,4,5,6] as $n) {
    $item=['type'=>'multipart','prompt'=>'Find each value.','points'=>7,'parts'=>[]];
    for ($i=0;$i<$n;$i++) $item['parts'][]=['type'=>'number','prompt'=>'Value '.($i+1),'number'=>strval($i-1),'tolerance'=>'0'];
    for ($required=1;$required<$n;$required++) {
        $item['bestOf']=$required;
        $q=stemStudioCompileQuestion($item,true);
        optionalCheck(stemStudioCheckScoring($DBH,$item,$q)===$n,'All allowed counts');
        optionalScore($q,[1=>'0'],1/$required);
        optionalScore($q,[1=>'bogus'],0);
        optionalScore($q,[1=>''],0);
    }
}
// Studio accepts longer independently graded sets while the quick form and
// optional pooling keep their original six-part boundary.
$long=['type'=>'multipart','prompt'=>'Find each value.','points'=>8,'parts'=>[]];
for ($i=0;$i<8;$i++) $long['parts'][]=['type'=>'number','prompt'=>'Value '.($i+1),'number'=>strval($i+1),'points'=>1];
$eight=stemStudioCompileQuestion($long,true);
optionalCheck(stemStudioCheckScoring($DBH,$long,$eight)===8,'The eighth answer must be checked');
optionalReject(['bestOf'=>3]+$long);
$quickRejected=false;
try { buildQuickMultipartQuestion($long); } catch (InvalidArgumentException $e) { $quickRejected=true; }
optionalCheck($quickRejected,'Keep the quick form limit');
$defaults = ['type'=>'multipart','prompt'=>'Find the distance.','points'=>3,'bestOf'=>1,'parts'=>[
    ['type'=>'number','prompt'=>'First trip','number'=>'100'],
    ['type'=>'number','prompt'=>'Second trip','number'=>'0']
]];
$q=stemStudioCompileQuestion($defaults,true);
optionalScore($q,['100.15'],1);
optionalScore($q,['100.1501'],0);
optionalScore($q,[1=>'1.5e-6'],1);
optionalScore($q,[1=>'1.51e-6'],0);
$exact=$defaults;
$exact['parts'][0]['tolerance']='0.1';
$exact['parts'][1]['tolerance']='0';
$q=stemStudioCompileQuestion($exact,true);
foreach (['99.9','100','100.1','1.001e2'] as $a) optionalScore($q,[$a],1);
foreach (['99.899999999999999','100.100000000000001','100.1000001','99.89999',''] as $a) optionalScore($q,[$a],0);
foreach (['1e-13','1e-999','-0.0000000000000001','0 m','0 + 0',''] as $b) optionalScore($q,[1=>$b],0);
optionalScore($q,[1=>'0'],1);
optionalScore($q,[1=>'-0.000e2'],1);
foreach (['','0','0.05'] as $tolerance) {
    $formatted=$defaults;
    foreach (['-2.7','1000000'] as $i=>$number) {
        $formatted['parts'][$i]['number']=$number;
        $formatted['parts'][$i]['tolerance']=$tolerance;
    }
    $q=stemStudioCompileQuestion($formatted,true);
    optionalScore($q,['−2.7'],1);
    optionalScore($q,['−27e−1'],1);
    foreach (['1,000,000','1 000 000',"1\u{202f}000\u{202f}000",'+1,000,000.0'] as $value)
        optionalScore($q,[1=>$value],1);
    foreach (["1\t000\t000","1\n000\n000",'10 00 000','1,000 000','1 000,000','1,00,0000','1,000000',
        '1 0 0 0 0 0 0','1e999','1000000 kg','1 × 10^6',''] as $value)
        optionalScore($q,[1=>$value],0);
    $GLOBALS['CFG']['nocommathousandsseparator']=1;
    optionalScore($q,[1=>'1,000,000'],0);
    optionalScore($q,[1=>'1 000 000'],1);
    unset($GLOBALS['CFG']['nocommathousandsseparator']);
    $formatted['parts'][0]['number']='1e-4';
    $formatted['parts'][0]['tolerance']=$tolerance===''?'':'0';
    $q=stemStudioCompileQuestion($formatted,true);
    optionalScore($q,['1e−4'],1);
    optionalScore($q,['1e4'],0);
}
echo "$checks optional numeric scoring checks passed\n";
