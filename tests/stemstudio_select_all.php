<?php
// Round trip the printed choices and submit the shuffled student checkboxes.
if (PHP_SAPI!=='cli') exit(2);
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
function checkSelectAll(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function submitSelections(array $compiled,int $seed,array $selected,int $expected,bool $part=false): void {
    global $DBH;
    $_POST=[];
    unset($_SESSION['choicemap']);
    $html=stemStudioRender($DBH,$compiled,$seed,true,false)['html'];
    $name=$part?'qn1000':'qn0';
    preg_match_all('/<label for="'. $name . '-(\d+)">(\d+)<\/label>/', $html, $matches, PREG_SET_ORDER);
    $options=[];
    foreach ($matches as [,$position,$text]) {
        $options[]=(int)$text;
        if (in_array((int)$text,$selected,true)) $_POST[$name][$position]=$position;
    }
    sort($options);
    checkSelectAll($options===range(0,11),'Student did not receive every choice exactly once.');
    $raw=stemStudioStandalone($DBH,$compiled,$seed,true)->scoreQuestion(0)['raw'];
    checkSelectAll((float)$raw[0]===(float)$expected,'Student scoring disagrees with the printed options.');
    $_POST=[];
}
$choices=[];
foreach (range(0,11) as $n) $choices[]=['text'=>(string)$n,'correct'=>$n%2===0];
$question=stemStudioConvertKind('Select every even number.',['Mc'=>['answers'=>$choices]],1);
checkSelectAll($question['type']==='multans','Lost the select-all response type.');
$item=stemStudioDraftModelItem($question);
checkSelectAll($item['correct']==='0' && ($item['correct6']??null)==='10' && ($item['wrong6']??null)==='11',
    'The draft omitted options or the key zero.');
$single=stemStudioCompileQuestion($item,true);
$multi=stemStudioCompileQuestion(['type'=>'multipart','prompt'=>'Work with numbers.','points'=>2,
    'parts'=>[$item,['type'=>'number','points'=>1,'prompt'=>'Evaluate 1+1.','number'=>'2']]],true);
foreach ([7,21,132] as $seed) {
    foreach ([[$single,false],[$multi,true]] as [$q,$part]) {
        submitSelections($q,$seed,[0,2,4,6,8,10],1,$part);
        submitSelections($q,$seed,[0,2,4],0,$part);
        submitSelections($q,$seed,[0,2,4,6,8,10,11],0,$part);
        submitSelections($q,$seed,[],0,$part);
    }
}
$sparse=stemStudioCompileQuestion(['type'=>'multans','prompt'=>'Select the evens.','points'=>1,
    'correct'=>'0','correct6'=>'8','wrong5'=>'7','wrong6'=>'11'],true);
checkSelectAll(str_contains($sparse['control'],'["0","8","7","11"]'),'Sparse options were dropped.');
try {
    stemStudioCompileQuestion(['wrong6'=>'0']+$item,true);
    throw new RuntimeException('A duplicate distractor was silently accepted.');
} catch (InvalidArgumentException $expected) {}
echo "Select-all import, draft, display and scoring passed.\n";
