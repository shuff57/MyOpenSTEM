<?php
// The correction log's offline replay and test-set export, on synthetic cases.
// Run like tests/stemstudio_fix.php, with a tmpfs on assessment/qimages.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudiocorrections.php';
require_once __DIR__.'/../includes/stemstudiofigures.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$checks=0;
function logCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function runTool(string $tool,array $args): array {
    $command=implode(' ',array_map('escapeshellarg',[PHP_BINARY,__DIR__."/$tool",...$args]));
    exec("$command 2>&1",$output,$code);
    return [$code,implode("\n",$output)];
}

$root=sys_get_temp_dir().'/log-'.bin2hex(random_bytes(8));
mkdir($root,0700);
$CFG['GEN']['stem_correction_log_dir']="$root/log";
$image=imagecreatetruecolor(300,200);
imagefill($image,0,0,imagecolorallocate($image,255,255,255));
imagefilledrectangle($image,20,20,120,120,imagecolorallocate($image,200,0,0));
imagepng($image,"$root/page.png");
$figure=stemStudioSaveImage((string)file_get_contents("$root/page.png"));
$base=['type'=>'number','prompt'=>'Find -3 - 8.','number'=>'-11','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'sourceLabel'=>'Signs.pdf · Page 1','approved'=>false];
$one=['title'=>'P1 · 1','diagram'=>['id'=>$figure,'alt'=>'Square']]+$base;
$wrong=['number'=>'5','prompt'=>'Find 3 - 8.']+$one;
$two=['title'=>'P1 · 2','type'=>'multipart','parts'=>[['type'=>'choices','prompt'=>'Pick.','correct'=>'A','wrong1'=>'B','points'=>1],
    ['type'=>'number','prompt'=>'Mass','number'=>'3','units'=>'kg','points'=>1]],'approved'=>true]+$base;
$three=['title'=>'P1 · 3','type'=>'table','table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1','accept'=>['1+']]]]]]+$base;
$save=static function (array $case) use ($root) {
    return stemStudioCorrectionSave($case+['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','decision'=>'accepted',
        'model'=>null,'sourcePage'=>1,'published'=>1],"$root/page.png",1);
};
$fix=$save(['before'=>$wrong,'after'=>$one,'siblings'=>[$wrong,$two,$three]]);
$rejected=$save(['before'=>$two,'after'=>['title'=>'REJECTED']+$two,'siblings'=>[$two],'decision'=>'rejected']);
$undone=$save(['before'=>$three,'after'=>['prompt'=>'UNDONE']+$three,'siblings'=>[$three],'superseded'=>1]);
$unseen=stemStudioCorrectionSave(['kind'=>'manual','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','before'=>$wrong,
    'after'=>$one,'siblings'=>[$one],'decision'=>'accepted','model'=>null,'sourcePage'=>1]);
logCheck($fix && $rejected && $undone && $unseen && is_file("$root/log/figures/$figure.png"),'Synthetic log');
// 6: accepted alone is not right, and neither is a superseded hand edit.
$pending=$save(['before'=>$wrong,'after'=>['title'=>'NOT ADDED']+$one,'siblings'=>[$one],'published'=>null]);
$stale=stemStudioCorrectionSave(['kind'=>'manual','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','before'=>$wrong,
    'after'=>['title'=>'STALE']+$one,'siblings'=>[$one],'decision'=>'accepted','model'=>null,'sourcePage'=>1,'superseded'=>1]);
require_once __DIR__.'/correction_cases.php';
$truth=array_column(correctionTruth("$root/log"),'id');
logCheck(!in_array($pending,$truth,true) && !in_array($stale,$truth,true) && in_array($fix,$truth,true),'Only added, current cases');
unlink("$root/log/cases/$pending.json");
unlink("$root/log/cases/$stale.json");

// 9: a page is replayable only when the file is whole and has that page.
$whole=(string)file_get_contents("$root/page.png");
file_put_contents("$root/cut.png",substr($whole,0,40));
file_put_contents("$root/half.png",substr($whole,0,(int)(strlen($whole)/2)));
ob_start();
imagejpeg($image);
$jpeg=(string)ob_get_clean();
file_put_contents("$root/page.jpg",$jpeg);
file_put_contents("$root/cut.jpg",substr($jpeg,0,(int)(strlen($jpeg)*0.7)));
$replayable=static function (string $file,int $page) use ($root,$base,$one) {
    $id=stemStudioCorrectionSave(['kind'=>'manual','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','before'=>$base,
        'after'=>$one,'siblings'=>[$one],'decision'=>'accepted','model'=>null,'sourcePage'=>$page]);
    $attached=stemStudioCorrectionAttachPage($id,41,11,"$root/$file");
    $result=stemStudioCorrectionRead($id,41,11)['page']['replayable'];
    unlink("$root/log/cases/$id.json");
    return $attached && $result;
};
$quiet=ini_set('error_log','/dev/null');
logCheck($replayable('page.png',1) && $replayable('page.jpg',1),'Whole pages');
logCheck(!$replayable('cut.png',1) && !$replayable('half.png',1) && !$replayable('cut.jpg',1),'A file cut short');
logCheck(!$replayable('page.png',5),'An image has no page 5');

// 10: a full log takes no more, and what it holds can still be decided.
$open=stemStudioCorrectionSave(['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','before'=>$wrong,'after'=>$one,
    'siblings'=>[$one],'decision'=>null,'model'=>null,'sourcePage'=>1]);
$count=count(glob("$root/log/cases/*.json"));
$CFG['GEN']['stem_correction_log_max_bytes']=stemStudioCorrectionBytes("$root/log");
logCheck($save(['before'=>$wrong,'after'=>$one,'siblings'=>[$one]])===null && count(glob("$root/log/cases/*.json"))===$count,'Full');
logCheck(stemStudioCorrectionDecide($open,41,11,false),'A kept case can still be decided');
$CFG['GEN']['stem_correction_log_max_bytes']=(int)(stemStudioCorrectionBytes("$root/log")/0.8)+strlen($jpeg);
imagestring($image,3,40,150,'new page',0);
imagepng($image,"$root/new.png");
$late=stemStudioCorrectionSave(['kind'=>'manual','user'=>41,'course'=>5,'assessment'=>11,'note'=>'','before'=>$wrong,'after'=>$one,
    'siblings'=>[],'decision'=>'accepted','model'=>null,'sourcePage'=>1],"$root/new.png",1);
logCheck($late!==null,'Cases outlast pages');
unlink("$root/log/cases/$late.json");
unlink("$root/log/cases/$open.json");
unset($CFG['GEN']['stem_correction_log_max_bytes']);
ini_set('error_log',(string)$quiet);

// The replay restores a figure the server no longer has.
unlink(__DIR__."/../assessment/qimages/$figure.png");
[$code,$text]=runTool('correction_replay.php',["$root/log"]);
logCheck($code===0 && str_contains($text,'2 confirmed cases: 2 compile and grade') && str_contains($text,'does not show'),$text);
$broken=$save(['before'=>$wrong,'after'=>['number'=>'abc(']+$one,'siblings'=>[$one]]);
[$code,$text]=runTool('correction_replay.php',["$root/log"]);
logCheck($code===1 && str_contains($text,"$broken fix fails"),$text);
unlink("$root/log/cases/$broken.json");
unlink(__DIR__."/../assessment/qimages/$figure.png");
rename("$root/log/figures","$root/figures");
[$code,$text]=runTool('correction_replay.php',["$root/log"]);
logCheck($code===1 && str_contains($text,'figure missing'),$text);
rename("$root/figures","$root/log/figures");

[$code,$text]=runTool('correction_export.php',["$root/log","$root/set"]);
logCheck($code===0 && str_contains($text,'1 pages written from 1 confirmed cases') && str_contains($text,$unseen),$text);
$manifest=json_decode((string)file_get_contents("$root/set/manifest.json"),true,32,JSON_THROW_ON_ERROR);
$reference=json_decode((string)file_get_contents("$root/set/reference.json"),true,32,JSON_THROW_ON_ERROR);
$entry=$reference['9001'];
$answers=array_column($entry['questions'],'keys','id');
logCheck($manifest[0]['count']===3 && $manifest[0]['response_counts']===[1,2,1] && $manifest[0]['figure_tasks']===[1] &&
    $manifest[0]['unreviewed_tasks']===[3] && $entry['responses']===4,'Manifest: '.json_encode($manifest));
logCheck($answers===['1'=>['-11'],'2a'=>['A'],'2b'=>['3 kg'],'3.1'=>['+1']],'Keys: '.json_encode($answers));
$all=json_encode([$manifest,$reference]);
logCheck(!str_contains($all,'REJECTED') && !str_contains($all,'UNDONE') && !str_contains($all,'Signs.pdf') &&
    str_contains($all,'UNREVIEWED') && !preg_match('/"(user|assessment)"/',$all),'Only confirmed cases, no identifiers');
// The field names of the verSHion test scans this has to match.
logCheck(array_keys($manifest[0])===['id','course','count','response_counts','figure_tasks','ambiguous_tasks','page','source',
    'student','url','host','unreviewed_tasks'] && array_keys($entry)===['title','policy','responses','questions'] &&
    array_keys($entry['questions'][0])===['id','question','keys','forms','slips','wrong','variants','units_required','review'],
    'Test-set field names');
$pdf=(string)file_get_contents("$root/set/9001.pdf");
logCheck(hash('sha256',$pdf)===$manifest[0]['student'] && stemStudioPdfPageCount("$root/set/9001.pdf")===1,'One page PDF');
$raster=imagecreatefromstring(stemStudioPdfProcess(['/usr/bin/pdftoppm','-scale-to','300','-singlefile','-png',
    "$root/set/9001.pdf"],2000000));
$colour=imagecolorat($raster,60,60);
logCheck(imagesx($raster)===300 && (($colour>>16)&255)>150 && (($colour>>8)&255)<80,'The page image is in the PDF');
[$code]=runTool('correction_export.php',["$root/log",dirname(__DIR__).'/tests/out']);
logCheck($code===2 && !file_exists(__DIR__.'/out'),'Never into the repository');
[$code]=runTool('correction_export.php',["$root/log","$root/set"]);
logCheck($code===2,'Never over an existing export');
// Publishing must not wait on the log: many open fixes against a full page of
// long questions are gone through well inside a request's time limit. Cases are
// read newest first, so the oldest one here is the last to be reached.
mt_srand(7);
$words=explode(' ','the a of mass force cart speed water energy cell acid wave lens circuit charge field moles gas heat find');
$long=static function () use ($words) {
    $text='';
    while (strlen($text)<1500) $text.=$words[mt_rand(0,count($words)-1)].' ';
    return $text;
};
$page=[];
for ($i=0;$i<30;$i++) $page[]=['title'=>'P1 · '.($i+1),'prompt'=>$long()]+$base;
$page=stemStudioNormalizeDraft(['title'=>'P','questions'=>$page])['questions'];
$save12=static function (array $before,array $after) {
    return stemStudioCorrectionSave(['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>12,'note'=>'','before'=>$before,
        'after'=>$after,'siblings'=>[],'decision'=>'accepted','model'=>null,'sourcePage'=>1]);
};
$oldest=$save12(['number'=>'1']+$page[0],$page[0]);
for ($i=0;$i<150;$i++) {
    $card=['title'=>"Old $i",'prompt'=>$long()]+$base;
    $save12($card,['number'=>'-10']+$card);
}
$started=microtime(true);
stemStudioCorrectionSettle(41,12,$page);
$spent=microtime(true)-$started;
logCheck($spent<STEM_STUDIO_CORRECTION_SETTLE_SECONDS+3 && isset(stemStudioCorrectionRead($oldest,41,12)['published']),
    'Publishing with a long log: '.round($spent,1).' s');
// Break test 2, item 6: the same question added elsewhere with another answer.
$CFG['GEN']['stem_correction_log_dir']="$root/elsewhere";
$six=stemStudioNormalizeDraft(['title'=>'P','questions'=>[['title'=>'P1 · 1','type'=>'number','prompt'=>'What is 6 + 7?',
    'number'=>'12','approved'=>true]+$base]])['questions'][0];
$bad=['number'=>'999']+$six;
$good=['number'=>'13']+$six;
$trusted=static fn()=>array_column(array_column(correctionTruth("$root/elsewhere"),'after'),'number');
$made=stemStudioCorrectionSave(['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>21,'note'=>'','before'=>$six,'after'=>$bad,
    'siblings'=>[],'decision'=>'accepted','model'=>null,'sourcePage'=>1]);
stemStudioCorrectionSettle(41,21,[$bad]);
logCheck($trusted()===['999'],'6: added as proposed');
stemStudioCorrectionSettle(41,22,[['points'=>9]+$bad]);
stemStudioCorrectionSettle(41,22,[['title'=>'P1 · 2','prompt'=>'What is 2 + 2?','number'=>'4']+$six]);
stemStudioCorrectionSettle(42,22,[$good]);
logCheck($trusted()===['999'],'6: the same answer, another question or another teacher changes nothing');
stemStudioCorrectionSettle(41,22,[$good]);
logCheck($trusted()===[] && isset(stemStudioCorrectionRead($made,41,21)['superseded']),
    '6: another answer elsewhere retires it');

// Item 5: hand edits are logged inside a budget too, so a full log cannot hold publishing.
$CFG['GEN']['stem_correction_log_dir']="$root/budget";
$DBH=new PDO('sqlite::memory:');
$DBH->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INT, ownerid INT, kind TEXT, revision INT, document TEXT, modified INT,
    PRIMARY KEY (assessmentid,ownerid,kind))');
$DBH->prepare("REPLACE INTO imas_stemstudio VALUES (23,41,'lastImport',1,?,0)")->execute([json_encode(['draft'=>
    ['title'=>'P','questions'=>[$six],'sourceLinks'=>[['batch'=>'budget']]]])]);
$publish=static fn()=>stemStudioCorrectionPublished($DBH,5,23,41,['questions'=>[$good]],['budget']);
$CFG['GEN']['stem_correction_log_seconds']=0;
logCheck($publish()===[] && !glob("$root/budget/cases/*.json"),'5: nothing is logged past the budget');
unset($CFG['GEN']['stem_correction_log_seconds']);
logCheck(count($publish())===1,'5: the same edit is logged inside it');
unset($CFG['GEN']['stem_correction_log_dir']);
echo "$checks correction log checks passed\n";
