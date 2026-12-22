<?php
// Native multans autosaves, including pre-existing compressed assessment records.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../assess2/AssessRecord.php';

$checks=0;
function checkSave($actual,$expected,string $description): void {
    global $checks;
    ++$checks;
    if ($actual!==$expected) throw new RuntimeException($description.': '.json_encode($actual));
}
function savedAttempt(array $saved=[],string $compress='gzcompress'): AssessRecord {
    $record=new AssessRecord(null,new class {
        public function getSetting($key) { return $key==='id'?5:null; }
    });
    $record->setRecord(['userid'=>1,'starttime'=>100,
        'scoreddata'=>$compress(json_encode(['autosaves'=>$saved],JSON_THROW_ON_ERROR))]);
    return $record;
}
function savePart(AssessRecord $record,int $qn,int $pn,array $answers=[]): array {
    $_POST=$answers+['autosave-tosaveqn'=>json_encode([$qn=>[$pn]])];
    $error=$record->setAutoSave(110,1000,$qn,$pn);
    checkSave($error,'','Autosave error');
    return $record->getAutoSaves($qn);
}

$_SESSION=['choicemap'=>[5=>[0=>[1,2,0],3000=>[2,0,1],3001=>[1,2,0]]]];
$record=savedAttempt();
$both=savePart($record,0,0,['qn0'=>[0=>'0',2=>'2']]);
checkSave($both['stuans'][0],'1|0','Map both selected boxes');
$one=savePart($record,0,0,['qn0'=>[2=>'2']]);
checkSave($one['stuans'][0],'0','A remaining mapped zero is a real answer');
$empty=savePart($record,0,0);
checkSave([$empty['stuans'][0],$empty['post']['qn0']],['',[]],'Clear last standalone selection');
checkSave(savePart($record,0,0),$empty,'Repeat empty save');
checkSave(savePart($record,0,0,['qn0'=>['0']])['stuans'][0],'1','Select again after clearing');

$multipart=['time'=>2,'timeactive'=>20,'work'=>'prior explanation',
    'post'=>['qn3000'=>[0=>'0',2=>'2'],'qn3001'=>[1=>'1'],'qn3002'=>'typed','qn3003'=>'@FILE:kept'],
    'stuans'=>['2|1','2','typed','@FILE:kept']];
foreach (['gzcompress','gzencode'] as $format) {
    $record=savedAttempt([0=>$one,2=>$multipart],$format);
    checkSave($record->getAutoSaves(2),$multipart,'Load an earlier multipart attempt');
    $after=savePart($record,2,1,['qn3000'=>[1=>'1'],'qn3002'=>'unrelated','qn0'=>['0']]);
    $expected=array_replace($multipart,['time'=>10,'timeactive'=>1000]);
    $expected['post']['qn3001']=[];
    $expected['stuans'][1]='';
    checkSave($after,$expected,'Only the requested part is cleared');
    checkSave($record->getAutoSaves(0),$one,'Unrelated question is unchanged');
    $record=savedAttempt([0=>$one,2=>$after],$format);
    $expected['post']['qn3000']=[];
    $expected['stuans'][0]='';
    checkSave(savePart($record,2,0),$expected,'First multipart answer also clears after reload');
    checkSave(savePart($record,0,0),$empty,'Clear a loaded standalone attempt');
    checkSave($record->getAutoSaves(2),$expected,'Clearing a standalone answer preserves every other part');
}

// A missing input alone is not evidence that the student cleared boxes.
// Keep radios, matching rows, old fields with incomplete maps and malformed
// or ambiguous records intact when there is no reliable checkbox identity.
$map=[1,2,0];
foreach ([
    [['qn0'=>'0'],'1',$map], [['qn0'=>'typed'],'typed',null],
    [['qn0-0'=>'2','qn0-1'=>'0'],'2|0',[$map,$map]],
    [['qn0'=>[0=>'0']],'1',[$map,$map]], [['qn0'=>[0=>'0']],'1',null],
    [['qn0'=>[0=>'0']],'1',[2,1,0]], [['qn0'=>[2=>'2']],'0',[1,0]],
    [['qn0'=>[0=>'2']],'0',$map], [['qn0'=>[0=>'0']],'mismatch',$map],
    [['qn0'=>[0=>'0'],'qn1000'=>[1=>'1']],'1',$map],
    [['qn0'=>['other'=>'0']],'1',$map], [[], '0', $map]
] as [$post,$answer,$choices]) {
    $_SESSION['choicemap'][5][0]=$choices;
    $before=['time'=>10,'timeactive'=>1000,'post'=>$post,'stuans'=>[$answer]];
    checkSave(savePart(savedAttempt([$before]),0,0),$before,'Preserve other or ambiguous answer');
}
$_SESSION['choicemap'][5][0]=$map;
$kept=savePart(savedAttempt([$one]),0,0,['qn0-val'=>'metadata']);
checkSave([$kept['post']['qn0'],$kept['stuans'][0]],[[2=>'2'],'0'],'A present field does not imply cleared answers');
echo "$checks standalone, legacy, multipart and sibling checkbox autosave checks passed\n";
