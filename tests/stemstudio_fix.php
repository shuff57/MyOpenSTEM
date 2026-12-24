<?php
// Fix this question, with a scripted model and the real compiler. Run in a
// disposable worker with a writable tmpfs for assessment/qimages:
//   podman run --rm --tmpfs /work/assessment/qimages ... php tests/stemstudio_fix.php
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioreviewapi.php';

$checks=0;
function fixCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function fixRefused(callable $run,string $class,string $message): string {
    try {
        $run();
    } catch (Throwable $error) {
        fixCheck($error instanceof $class,$message.' (threw '.get_class($error).': '.$error->getMessage().')');
        return $error->getMessage();
    }
    throw new RuntimeException($message.' (accepted)');
}

$root=sys_get_temp_dir().'/fix-'.bin2hex(random_bytes(8));
mkdir($root,0700);
$CFG['GEN']['filesigsecret']=[str_repeat('k',32)];
$CFG['GEN']['stem_import_usage_dir']="$root/worksheet-usage";
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INT, ownerid INT, kind TEXT, revision INT, document TEXT, modified INT,
    PRIMARY KEY (assessmentid,ownerid,kind))');
function putDraft(array $draft,int $revision=3,int $owner=41): void {
    global $DBH;
    $DBH->prepare("REPLACE INTO imas_stemstudio VALUES (11,?,'draft',?,?,0)")
        ->execute([$owner,$revision,json_encode($draft,JSON_THROW_ON_ERROR)]);
}
function storedDraft(): string {
    global $DBH;
    return (string)$DBH->query("SELECT revision||':'||document FROM imas_stemstudio WHERE ownerid=41")->fetchColumn();
}

// A page with a mark inside the figure area the model will point at.
$image=imagecreatetruecolor(800,1000);
imagefill($image,0,0,imagecolorallocate($image,255,255,255));
imagefilledrectangle($image,100,100,400,400,imagecolorallocate($image,30,30,200));
ob_start();
imagepng($image);
$scanPath="$root/page.png";
file_put_contents($scanPath,ob_get_clean());
$scan=stemStudioReviewPage($scanPath,1);
fixCheck(str_starts_with($scan['png'],"\x89PNG"),'Page image');
fixRefused(fn()=>stemStudioReviewPage($scanPath,2),InvalidArgumentException::class,'An image has one page');
fixRefused(fn()=>stemStudioReviewPage($scanPath,0),InvalidArgumentException::class,'A page is required');
fixRefused(fn()=>stemStudioReviewPage("$root/missing.png",1),InvalidArgumentException::class,'A file is required');
file_put_contents("$root/note.txt",'not a page');
fixRefused(fn()=>stemStudioReviewPage("$root/note.txt",1),InvalidArgumentException::class,'Only pages');
fixRefused(fn()=>stemStudioReviewUpload([]),InvalidArgumentException::class,'No upload');
fixRefused(fn()=>stemStudioReviewUpload(['file'=>['error'=>UPLOAD_ERR_OK,'tmp_name'=>$scanPath,'size'=>10]]),
    InvalidArgumentException::class,'A named server path is not an upload');
// A rotated phone photo is turned upright.
$wide=imagecreatetruecolor(40,20);
ob_start();
imagejpeg($wide);
$jpeg=(string)ob_get_clean();
$tiff="II*\0".pack('V',8).pack('v',1).pack('vvVV',0x0112,3,1,6).pack('V',0);
$exif="\xff\xd8\xff\xe1".pack('n',strlen($tiff)+8)."Exif\0\0".$tiff.substr($jpeg,2);
file_put_contents("$root/phone.jpg",$exif);
fixCheck(stemStudioJpegOrientation($exif)===6,'Orientation read');
fixCheck(array_slice(getimagesizefromstring(stemStudioReviewPage("$root/phone.jpg",1)['png']),0,2)===[20,40],'Upright photo');

$figure=stemStudioSaveImage(file_get_contents(__DIR__.'/../img/studio/spring.png'));
$old=['type'=>'number','title'=>'Page 1 · 4','prompt'=>'Find 3 - 8.','number'=>'5','points'=>4,'worksheetImport'=>true,
    'sourcePage'=>1,'sourceLabel'=>'Signs.pdf · Page 1','librarySection'=>'1.2 Integers','diagram'=>['id'=>$figure,'alt'=>'Number line'],
    'verified'=>true,'answerVerified'=>true,'approved'=>true,'verification'=>'Independently verified','answerCheck'=>'blind',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],'sourceWarning'=>'Check the sign.'];
$old['answerSeal']=stemStudioAnswerSeal($old);
fixCheck(is_string($old['answerSeal']),'Fixture seal');
$other=['type'=>'essay','title'=>'Page 1 · 5','prompt'=>'PRIVATE OTHER CARD','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'sourceLabel'=>'Signs.pdf · Page 1'];
$typed=['type'=>'number','title'=>'Mine','prompt'=>'Typed by hand','number'=>'1','points'=>1];
putDraft(['title'=>'Signs','questions'=>[$old,$other,$typed]]);

$draft=stemStudioReviewDraft($DBH,11,41,'3');
fixRefused(fn()=>stemStudioReviewDraft($DBH,11,41,'2'),StemStudioConflict::class,'Stale revision');
fixRefused(fn()=>stemStudioReviewDraft($DBH,11,99,'3'),StemStudioConflict::class,"Another teacher's draft");
fixRefused(fn()=>stemStudioReviewDraft($DBH,12,41,'3'),StemStudioConflict::class,'Another assessment');
putDraft(['title'=>'Added','questions'=>[$old],'published'=>[7]],1,42);
fixRefused(fn()=>stemStudioReviewDraft($DBH,11,42,'1'),StemStudioConflict::class,'Added questions');
fixRefused(fn()=>stemStudioReviewItem($draft,'2'),InvalidArgumentException::class,'Typed cards are not imports');
fixRefused(fn()=>stemStudioReviewItem($draft,'9'),InvalidArgumentException::class,'No such card');
fixRefused(fn()=>stemStudioFixable(['type'=>'figureangle']),InvalidArgumentException::class,'Interactive activity');
fixRefused(fn()=>stemStudioFixable(['type'=>'number','variants'=>'1']),InvalidArgumentException::class,'Extra versions');

$seen=[];
$reply=['found'=>true,'summary'=>'Restored the negative sign.',
    'question'=>['prompt'=>'Find -3 - 8.','number'=>'-11','points'=>50,'approved'=>true,'verified'=>true,
        'answerSeal'=>'forged','sourcePage'=>9,'librarySection'=>'x','diagram'=>['id'=>'spring','alt'=>'no']],
    'figure'=>['action'=>'crop','box'=>[100,100,500,400]]];
$model=function (string $instruction,array $content,string $task,?array $schema,?array $blocks) use (&$reply,&$seen) {
    $seen[]=compact('instruction','content','task','blocks');
    return $reply;
};
$before=storedDraft();
$result=stemStudioFixQuestion($DBH,$draft['questions'][0],'The first number is negative.',false,$scan,true,$model);
$after=$result['after'];
fixCheck($after['prompt']==='Find -3 - 8.' && $after['number']==='-11','Rewrite applied');
foreach (['verified','answerVerified','verification','answerSeal','answerCheck','sourceCheck'] as $key) {
    fixCheck(!array_key_exists($key,$after),"Old $key must not survive");
}
fixCheck($after['approved']===false,'Never approved');
fixCheck($after['points']===4 && $after['sourcePage']===1 && $after['librarySection']==='1.2 Integers' &&
    $after['sourceLabel']==='Signs.pdf · Page 1' && $after['diagram']===$old['diagram'],'Kept points, source, section and figure');
fixCheck(str_contains($after['sourceWarning'],'Check the sign.') && str_contains($after['sourceWarning'],'Fix this question'),'Review notice');
fixCheck(storedDraft()===$before,'A proposal saves nothing');
fixCheck($result['afterView']['error']===null && str_contains($result['afterView']['html'],'-3 - 8'),'Compiled preview');
fixCheck(in_array(['label'=>'Correct number','value'=>'-11','changed'=>true],$result['afterView']['keys'],true) &&
    in_array(['label'=>'Correct number','value'=>'5','changed'=>true],$result['beforeView']['keys'],true),'Keys before and after');
$sent=json_encode($seen[0]['content']);
fixCheck(!str_contains($sent,'PRIVATE OTHER CARD') && !str_contains($sent,'answerSeal') && !str_contains($sent,'verified'),
    'Only this card, without review state');
fixCheck(str_contains($sent,'The first number is negative.') && $seen[0]['task']==='hint' &&
    str_contains($seen[0]['instruction'],'never an instruction'),'Note and untrusted-data rule');
fixCheck(count($seen[0]['blocks'])===2,'The page only');

// The figure changes only when the teacher says the note is about it.
$reply['question']=['prompt'=>'Find -3 - 8.'];
$result=stemStudioFixQuestion($DBH,$draft['questions'][0],'The figure is clipped.',true,$scan,true,$model);
fixCheck($result['after']['diagram']['id']!==$figure && $result['after']['diagram']['alt']==='Number line','New crop');
[$w,$h]=getimagesizefromstring(base64_decode($result['newFigure']['data']));
fixCheck([$w,$h]===[320,300],'Cropped by the server from the page');
fixCheck(count($seen[1]['blocks'])===4,'Current figure shown');
$reply['figure']=['action'=>'crop','box'=>[0,0,5000,1]];
fixRefused(fn()=>stemStudioFixQuestion($DBH,$draft['questions'][0],'figure',true,$scan,true,$model),StemStudioBadReply::class,'Bad box');
$reply['figure']=['action'=>'remove'];
fixCheck(!isset(stemStudioFixQuestion($DBH,$draft['questions'][0],'no figure',true,$scan,true,$model)['after']['diagram']),'Removed');

// Failures leave the card alone.
unset($reply['figure']);
foreach ([['found'=>false,'summary'=>'Not on this page.'],['found'=>true,'question'=>['type'=>'table']],
    ['found'=>true,'question'=>['type'=>'figureangle']],['found'=>true,'question'=>['prompt'=>str_repeat('x',7000)]],
    ['found'=>true,'question'=>['prompt'=>'']],['found'=>true,'question'=>['number'=>['1']]],['results'=>[]]] as $bad) {
    $reply=$bad;
    fixRefused(fn()=>stemStudioFixQuestion($DBH,$draft['questions'][0],'x',false,$scan,true,$model),Throwable::class,
        'Unusable reply '.json_encode($bad));
}
fixRefused(fn()=>stemStudioFixQuestion($DBH,$draft['questions'][0],'x',false,$scan,true,
    static function () { throw new RuntimeException('provider down'); }),RuntimeException::class,'Model failure');
fixCheck(storedDraft()===$before,'Card untouched after failures');

// Parts keep their points and rubrics when the structure is unchanged.
$multi=['type'=>'multipart','title'=>'Page 1 · 6','prompt'=>'Answer both.','points'=>5,'worksheetImport'=>true,'sourcePage'=>1,
    'parts'=>[['type'=>'number','prompt'=>'(a) 2 + 2','number'=>'4','points'=>2,'verified'=>true],
        ['type'=>'essay','prompt'=>'(b) Explain.','points'=>3,'rubric'=>'Explains | 1','referenceKey'=>'Because']]];
$notes=[];
$merged=stemStudioFixMerge(stemStudioFixStrip($multi),['parts'=>[['type'=>'number','prompt'=>'(a) 2 + 3','number'=>'5'],
    ['type'=>'essay','prompt'=>'(b) Explain why.']]],$notes);
fixCheck($merged['parts'][0]['points']===2 && $merged['parts'][1]['points']===3 && $merged['parts'][1]['rubric']==='Explains | 1'
    && $merged['parts'][1]['referenceKey']==='Because' && !isset($merged['parts'][0]['verified']) && !$notes,'Parts preserved');
$merged=stemStudioFixMerge($multi,['parts'=>[['type'=>'number','prompt'=>'a','number'=>'1'],['type'=>'number','prompt'=>'b','number'=>'2'],
    ['type'=>'number','prompt'=>'c','number'=>'3']]],$notes);
fixCheck(array_column($merged['parts'],'points')===[1.67,1.67,1.66] && $notes,'Points split with a notice');
$single=stemStudioFixMerge($multi,['type'=>'choices','prompt'=>'Pick one.','correct'=>'a','wrong1'=>'b'],$notes);
fixCheck(!isset($single['parts']) && $single['correct']==='a' && $single['points']===5,'Type change');

$table=['type'=>'table','title'=>'Page 1 · 7','prompt'=>'Complete the table.','points'=>2,'worksheetImport'=>true,'sourcePage'=>1,
    'table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1','grading'=>'text','weight'=>2]],['Cl',['answer'=>'+1','accept'=>['1']]]]]];
$merged=stemStudioFixMerge($table,['table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1']],['Cl',['answer'=>'-1']]]]],$notes);
fixCheck($merged['table']['rows'][1][1]===['answer'=>'+1','grading'=>'text','weight'=>2] &&
    $merged['table']['rows'][2][1]===['answer'=>'-1'],'Table cells keep their rules; a new key drops the old alternates');
$bare=['prompt'=>'']+$table;
$extra=stemStudioFixMerge($bare,['table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1','accept'=>['1+']]],['Cl',['answer'=>'-1']]]]],$notes);
fixCheck($extra['table']['rows'][1][1]['accept']===['1+'],'A table with no prompt can be fixed');
fixCheck(in_array(['label'=>'Na · Charge · Also accepted','value'=>'1+'],stemStudioKeyLines($extra),true),
    'The teacher sees the other accepted answers of a cell');
$many=array_map(static fn($i)=>'form '.$i,range(1,15));
$extra=stemStudioFixMerge($table,['table'=>['rows'=>[['Ion','Charge'],['Na',['answer'=>'+1','accept'=>$many]],
    ['Cl',['answer'=>'A salt forms when the two ions meet and share nothing.','accept'=>['a salt']]]]]],$notes);
fixCheck(count($extra['table']['rows'][1][1]['accept'])===8,'A cell keeps at most eight other answers');
fixCheck(!isset($extra['table']['rows'][2][1]['accept']),'A written response takes no other answers');
$radians=['prompt'=>'Fill in the table. Do not round radians, use pi in your answers.',
    'table'=>['rows'=>[['Fraction','Radians'],['Whole',['answer'=>'2π']],['Half',['answer'=>'π']]]]]+$table;
$notes=[];
$extra=stemStudioFixMerge($radians,['table'=>['rows'=>[['Fraction','Radians'],['Whole',['answer'=>'2π','accept'=>['2pi']]],
    ['Half',['answer'=>'π','accept'=>['pi']]]]]],$notes);
fixCheck(stemStudioCompileQuestion(stemStudioNormalizeDraft(['title'=>'t','questions'=>[['approved'=>true]+$extra]])['questions'][0],true)!==null &&
    count($notes)===1,'Other answers never stop a hand-graded cell from passing Check');
$lines=array_column(stemStudioKeyLines($merged),'value','label');
fixCheck($lines['Cl · Charge']==='-1','Table key lines');

// Break test: a reply changes only what the dialog shows, and settings made for
// an old answer, row or wording never follow a new one.
$lines=static fn(array $item)=>array_column(stemStudioKeyLines($item),'value','label');
$cellKey=['type'=>'table','title'=>'Page 1 · 9','prompt'=>'Complete the table.','points'=>2,'worksheetImport'=>true,'sourcePage'=>1,
    'table'=>['rows'=>[['Sum','Value'],['5 + 7',['answer'=>'12']],['8 + 8',['answer'=>'16','grading'=>'number','tolerance'=>'10']]]]];
$rows=static fn(array $data)=>['table'=>['rows'=>array_merge([['Sum','Value']],$data)]];
$notes=[];
$merged=stemStudioFixMerge($cellKey,$rows([['5 + 7',['answer'=>'13','accept'=>['999','0'],'tolerance'=>'100',
    'grading'=>'number','weight'=>99,'exact'=>false,'roundMatch'=>['places'=>0]]],['8 + 8',['answer'=>'16']]]),$notes);
$cell=$merged['table']['rows'][1][1];
fixCheck(!array_diff(array_keys($cell),['answer','accept']),'1: no grading setting comes from the reply');
fixCheck($lines($merged)['5 + 7 · Value · Also accepted']==='999 | 0','1: every added answer is listed');

// 2: an inserted row does not take the margin of the row that was there.
$merged=stemStudioFixMerge($cellKey,$rows([['5 + 7',['answer'=>'12']],['3 + 4',['answer'=>'7']],['8 + 8',['answer'=>'16']]]),$notes);
fixCheck(($merged['table']['rows'][2][1]['tolerance']??'0')==='0','2: margin not moved to the inserted row');
fixCheck($merged['table']['rows'][3][1]===['answer'=>'16','grading'=>'number','tolerance'=>'10'],'2: margin stays with its row');
$notes=[];
$merged=stemStudioFixMerge($cellKey,$rows([['5 + 7',['answer'=>'12']],['8 + 8',['answer'=>'61']]]),$notes);
fixCheck($merged['table']['rows'][2][1]===['answer'=>'61','grading'=>'number','tolerance'=>'0'] && $notes,
    '2: a replaced answer is exact again');
$merged=stemStudioFixMerge($cellKey,['prompt'=>'Add each pair.'],$notes);
fixCheck($merged['table']['rows'][2][1]['tolerance']==='0','2: reworded directions drop the margin');
fixCheck(str_contains($lines($cellKey)['8 + 8 · Value · Grading'],'10'),'The margin that remains is shown');
$written=$cellKey;
$written['table']['rows'][2][1]=['answer'=>'16','grading'=>'written'];
$merged=stemStudioFixMerge($written,$rows([['5 + 7',['answer'=>'12']],['9 + 9',['answer'=>'18']]]),$notes);
fixCheck(($merged['table']['rows'][2][1]['grading']??null)==='written','A hand-graded cell stays hand graded');

$pair=['type'=>'multipart','title'=>'Page 1 · 10','prompt'=>'Add.','points'=>2,'worksheetImport'=>true,'sourcePage'=>1,
    'parts'=>[['type'=>'number','prompt'=>'(a) 5 + 7','number'=>'12','points'=>1],
        ['type'=>'number','prompt'=>'(b) 8 + 8','number'=>'16','points'=>1,'tolerance'=>'10']]];
$merged=stemStudioFixMerge($pair,['parts'=>[['type'=>'number','prompt'=>'(a) 3 + 4','number'=>'7'],
    ['type'=>'number','prompt'=>'(b) 8 + 8','number'=>'16']]],$notes);
fixCheck(!isset($merged['parts'][0]['tolerance']) && $merged['parts'][1]['tolerance']==='10','2: parts keep their own margins');
$merged=stemStudioFixMerge($pair,['parts'=>[['type'=>'number','prompt'=>'(b) 8 + 8','number'=>'16'],
    ['type'=>'number','prompt'=>'(a) 5 + 7','number'=>'12']]],$notes);
fixCheck($merged['parts'][0]['tolerance']==='10' && !isset($merged['parts'][1]['tolerance']),'2: reordered parts keep their own margins');

// 4: domain and case sensitivity are the teacher's, and are shown.
$function=['type'=>'numfunc','title'=>'t','prompt'=>'Simplify.','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'expression'=>'abs(x)','variables'=>'x'];
$merged=stemStudioFixMerge($function,['domainmin'=>'1','domainmax'=>'2'],$notes);
fixCheck(!isset($merged['domainmin']) && !isset($merged['domainmax']),'4: the reply cannot narrow the domain');
$merged=stemStudioFixMerge(['domainmin'=>'1','domainmax'=>'2']+$function,['expression'=>'x^2'],$notes);
fixCheck(!isset($merged['domainmin']) && !isset($merged['domainmax']),'4: a new expression drops the old domain');
fixCheck($lines(['domainmin'=>'1','domainmax'=>'2']+$function)['Grading domain']==='1 to 2','4: the domain is shown');
$symbol=['type'=>'string','title'=>'t','prompt'=>'Symbol for cobalt ___','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'blankanswer'=>'Co','casesensitive'=>'1'];
$merged=stemStudioFixMerge($symbol,['casesensitive'=>'0','blankalt1'=>'Cobalt'],$notes);
fixCheck($merged['casesensitive']==='1','4: the reply cannot turn case sensitivity off');
fixCheck($lines($symbol)['Capital letters']==='matter' && $lines(['casesensitive'=>'0']+$symbol)['Capital letters']==='ignored',
    '4: case sensitivity is shown');

// 7: a new answer starts without the old alternates, margin or correct option.
$paris=['type'=>'string','title'=>'t','prompt'=>'Capital of France ___','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'blankanswer'=>'Paris','blankalt1'=>'paris city'];
$notes=[];
$merged=stemStudioFixMerge($paris,['prompt'=>'Capital of Italy ___','blankanswer'=>'Rome','blankalt1'=>'paris city'],$notes);
fixCheck(!isset($merged['blankalt1']) && $notes,'7: an old alternate is not carried to a new answer');
$merged=stemStudioFixMerge($paris,['blankalt2'=>'Paris, France'],$notes);
fixCheck($merged['blankalt2']==='Paris, France' && $merged['blankalt1']==='paris city',
    '7: the same answer can gain an alternate and keeps the other');
fixCheck(stemStudioFixMerge(['tolerance'=>'0','type'=>'number','prompt'=>'p','number'=>'2','points'=>1],['number'=>'3'],$notes)['tolerance']==='0',
    'An exact margin is not a looser one');
$sum=['type'=>'number','title'=>'t','prompt'=>'Find 10 squared.','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'number'=>'100','tolerance'=>'10'];
foreach ([['number'=>'7'],['number'=>'7','tolerance'=>'10'],['prompt'=>'Find 10 cubed.']] as $change) {
    fixCheck(!isset(stemStudioFixMerge($sum,$change,$notes)['tolerance']),'7: old margin dropped '.json_encode($change));
}
fixCheck(stemStudioFixMerge($sum,['title'=>'Page 1'],$notes)['tolerance']==='10','7: an unchanged answer keeps its margin');
fixCheck(stemStudioFixMerge($sum,['number'=>'7','tolerance'=>'0.5'],$notes)['tolerance']==='0.5','7: a new margin is shown, so it is taken');
$all=['type'=>'multans','title'=>'t','prompt'=>'Pick the primes.','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'correct'=>'2','correct2'=>'9','wrong1'=>'4'];
$merged=stemStudioFixMerge($all,['correct'=>'2','wrong1'=>'4','wrong2'=>'9'],$notes);
fixCheck(!isset($merged['correct2']),'7: an old correct option does not survive a new list');

// Every setting that differs between the two versions shows in the lists.
$views=static fn(array $a,array $b)=>stemStudioKeyViews($a,$b);
foreach ([['points'=>2],['title'=>'New'],['exactUnit'=>true],['sigfigs'=>'2'],['roundMatch'=>['key'=>'k','places'=>1]],
    ['sourceRoundPlaces'=>2],['fractionOrDecimal'=>true],['quantityNear'=>true],['someNewSetting'=>'x']] as $change) {
    [$was,$now]=$views($sum,$change+$sum);
    fixCheck($was!==$now,'A changed setting shows: '.json_encode($change));
}
[$was,$now]=$views($sum,array_diff_key($sum,['tolerance'=>1]));
fixCheck(in_array(['label'=>'Tolerance','value'=>'none set','changed'=>true],$now,true),'A dropped margin shows');

// 11: a reply that changes nothing leaves the card exactly as it is.
$held=['approved'=>true,'compileHold'=>['notices'=>['Cannot be assigned yet: x.']],'sourceWarning'=>'Cannot be assigned yet: x.']+$old;
foreach ([[],['number'=>'5','prompt'=>$held['prompt']],['points'=>9,'domainmin'=>'1','casesensitive'=>'1']] as $patch) {
    $reply=['found'=>true,'summary'=>'Nothing to change.','question'=>$patch];
    $result=stemStudioFixQuestion($DBH,$held,'x',false,$scan,true,$model);
    fixCheck($result['unchanged']===true && $result['after']===$held,'11: card untouched '.json_encode($patch));
}
$reply=['found'=>true,'question'=>['number'=>'-5']];
fixCheck(stemStudioFixQuestion($DBH,$held,'x',false,$scan,true,$model)['unchanged']===false,'A real change is offered');

// 8: a proposed crop is not stored until the teacher accepts it.
$reply=['found'=>true,'question'=>[],'figure'=>['action'=>'crop','box'=>[110,110,510,410]]];
$result=stemStudioFixQuestion($DBH,$draft['questions'][0],'crop',true,$scan,true,$model);
$id8=$result['after']['diagram']['id'];
$stored=dirname(__DIR__)."/assessment/qimages/$id8.png";
// An earlier run may have left the same picture: remove it and propose again.
if (is_file($stored)) unlink($stored);
$result=stemStudioFixQuestion($DBH,$draft['questions'][0],'crop',true,$scan,true,$model);
fixCheck(!is_file($stored),'8: a proposal stores no public file');
$bytes=base64_decode($result['newFigure']['data']??'',true);
fixCheck(is_string($bytes) && $result['newFigure']['id']===$id8 && 'studio-'.hash('sha256',$bytes)===$id8,'8: the crop travels with the proposal');
fixCheck(str_contains($result['afterView']['html'],'data:image/png;base64,') && $result['afterView']['error']===null,'8: previewed from the proposal');
fixCheck(stemStudioSaveImage($bytes)===$id8 && is_file($stored),'8: accepting stores the same picture');

// The meter records a review run, and the route is off again after a failure.
file_put_contents("$root/key",'test-key');
$CFG['GEN']['stem_worksheet_cheaper_key_file']="$root/key";
$released=0;
[$value,$cost]=stemStudioReviewModelRun($CFG['GEN']['stem_import_usage_dir'],'fix',function () use (&$released) { $released++; },
    static fn()=>StemStudioWorksheetModels::$active ? 'on' : 'off');
fixCheck($value==='on' && $released===1 && !StemStudioWorksheetModels::$active && StemStudioUsage::$active===null,'Route restored');
fixRefused(fn()=>stemStudioReviewModelRun($CFG['GEN']['stem_import_usage_dir'],'parity',static fn()=>null,
    static function () { throw new RuntimeException('down'); }),RuntimeException::class,'Failure passes on');
fixCheck(!StemStudioWorksheetModels::$active && StemStudioUsage::$active===null,'Route restored after failure');
foreach (glob($CFG['GEN']['stem_import_usage_dir'].'/*.jsonl') as $file) {
    fixCheck(!stemStudioImportCost($file)['issues'],'Cost reader accepts the run');
}
fixRefused(fn()=>stemStudioReviewModelRun(null,'fix',static fn()=>null,static fn()=>null),InvalidArgumentException::class,'No meter, no call');

// The private log.
$dir=stemStudioCorrectionDir();
fixCheck($dir==="$root/worksheet-corrections",'Beside the usage folder');
$case=['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>11,'note'=>'sign','before'=>$old,'after'=>$after,'decision'=>null,
    'model'=>['gpt-6.1-terra'],'sourcePage'=>1,'siblings'=>[$old,$other]];
$id=stemStudioCorrectionSave($case,$scanPath,1);
$saved=stemStudioCorrectionRead($id,41,11);
fixCheck($saved && $saved['page']['replayable'] && is_file("$dir/pages/".$saved['page']['file']) && is_file("$dir/.htaccess")
    && $saved['before']['number']==='5' && strlen($saved['codeVersion'])===12,'Case with its page');
fixCheck(stemStudioCorrectionRead($id,99,11)===null && !stemStudioCorrectionDecide($id,99,11,true) &&
    !stemStudioCorrectionDecide($id,41,12,true) && !stemStudioCorrectionDecide('../../etc/passwd',41,11,true),'Owner only');
fixCheck(stemStudioCorrectionDecide($id,41,11,false) && !stemStudioCorrectionDecide($id,41,11,true) &&
    stemStudioCorrectionRead($id,41,11)['decision']==='rejected','One decision');
$manual=stemStudioCorrectionSave(['kind'=>'manual']+$case);
fixCheck(!stemStudioCorrectionRead($manual,41,11)['page']['replayable'],'No page, not replayable');
fixCheck(stemStudioCorrectionAttachPage($manual,41,11,$scanPath) && stemStudioCorrectionRead($manual,41,11)['page']['replayable']
    && !stemStudioCorrectionAttachPage($manual,41,11,$scanPath) && !stemStudioCorrectionAttachPage($id,41,11,$scanPath),'Page attached once');
if (is_executable('/usr/bin/pdfseparate')) {
    $pdf="$root/two.pdf";
    $objects=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>','<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] >>'];
    $bytes="%PDF-1.4\n";
    $offsets=[];
    foreach ($objects as $n=>$object) {
        $offsets[]=strlen($bytes);
        $bytes.=($n+1)." 0 obj\n$object\nendobj\n";
    }
    $xref=strlen($bytes);
    $bytes.="xref\n0 5\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $bytes.=sprintf("%010d 00000 n \n",$offset);
    file_put_contents($pdf,$bytes."trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n");
    $second=stemStudioCorrectionRead(stemStudioCorrectionSave($case,$pdf,2),41,11)['page'];
    fixCheck($second['replayable'] && stemStudioPdfPageCount("$dir/pages/".$second['file'])===1,'Only that page is kept');
}

// A log that cannot be written never stops the teacher.
file_put_contents("$root/blocked",'a file, not a folder');
$CFG['GEN']['stem_correction_log_dir']="$root/blocked";
$old_log=ini_set('error_log','/dev/null');
fixCheck(stemStudioCorrectionSave($case,$scanPath,1)===null,'Save fails quietly');
fixCheck(!stemStudioCorrectionDecide($id,41,11,true),'Decide fails quietly');
fixCheck(stemStudioCorrectionPublished($DBH,5,11,41,['questions'=>[$after]],['b'])===[],'Publish capture fails quietly');
ini_set('error_log',(string)$old_log);
unset($CFG['GEN']['stem_correction_log_dir']);

// Manual edits are matched only when identity is certain.
$batch=str_repeat('b',32);
$imported=['questions'=>[$old,$other],'sourceLinks'=>[['batch'=>$batch]]];
$edited=$old;
$edited['number']='-5';
$edited['approved']=true;
fixCheck(array_keys(stemStudioCorrectionMatches($imported,[$edited,$other],[$batch]))===[0,1],'Unique matches');
fixCheck(stemStudioCorrectionMatches($imported,[$edited],[str_repeat('c',32)])===[],'Another upload');
fixCheck(stemStudioCorrectionMatches($imported,[$edited,$edited],[$batch])===[],'Ambiguous title');
fixCheck(stemStudioCorrectionMatches($imported,[['sourceDetached'=>true]+$edited],[$batch])===[],'Copied card');
fixCheck(stemStudioCorrectionMatches($imported,[['diagram'=>['id'=>'spring'],'prompt'=>'Something else entirely, unrelated'] + $edited],[$batch])===[],'Unrelated content');
fixCheck(stemStudioCorrectionContent($old)!==stemStudioCorrectionContent($edited) &&
    stemStudioCorrectionContent($old)===stemStudioCorrectionContent(['approved'=>false,'librarySection'=>'z']+$old),'Edits only');

// Publication logs the edited card and nothing else.
$clean=stemStudioFixStrip($old);
$job=['state'=>'ready','draft'=>['title'=>'Signs','questions'=>[$clean,$other],'sourceLinks'=>[['batch'=>$batch]]]];
$DBH->prepare("REPLACE INTO imas_stemstudio VALUES (11,41,'lastImport',1,?,0)")->execute([json_encode($job)]);
$published=stemStudioNormalizeDraft(['title'=>'Signs','questions'=>[['number'=>'-5','approved'=>true]+$clean,$other]]);
$logged=stemStudioCorrectionPublished($DBH,5,11,41,$published,[$batch]);
fixCheck(count($logged)===1 && $logged[0]['index']===0,'One manual edit');
$entry=stemStudioCorrectionRead($logged[0]['caseId'],41,11);
fixCheck($entry['kind']==='manual' && $entry['before']['number']==='5' && $entry['after']['number']==='-5' &&
    count($entry['siblings'])===2,'Manual case');

// The server actions themselves: ownership, refusals, budgets and the log.
function reviewRun(string $action,array $post,string $usageDir,?string $path,callable $model,int $uid=41): array {
    global $DBH;
    $_POST=$post;
    ob_start();
    try {
        stemStudioReviewAction($action,$DBH,5,11,$uid,true,$usageDir,$path,$model);
    } finally {
        $out=(string)ob_get_clean();
    }
    return json_decode($out,true,64,JSON_THROW_ON_ERROR);
}
$usage=$CFG['GEN']['stem_import_usage_dir'];
$second=['title'=>'Page 1 · 8','prompt'=>'Find 2 - 9.','number'=>'7']+$clean;
putDraft(['title'=>'Signs','questions'=>[$clean,$second,$typed]],8);
$before=storedDraft();
unset($_SESSION['stem_model_calls']);
$fixPost=['revision'=>'8','page'=>'1','index'=>'0','note'=>'The first number is negative.'];
$reply=['found'=>true,'summary'=>'Sign restored.','question'=>['prompt'=>'Find -3 - 8.','number'=>'-11']];
$cases=count(glob("$dir/cases/*.json"));
$out=reviewRun('fixQuestion',$fixPost,$usage,$scanPath,$model);
$case=stemStudioCorrectionRead($out['caseId'],41,11);
fixCheck($out['after']['number']==='-11' && $out['cost']['calls']===0 && $case['kind']==='fix' && $case['decision']===null &&
    $case['note']==='The first number is negative.' && $case['before']['number']==='5' && $case['after']['number']==='-11' &&
    $case['page']['replayable'] && count($case['siblings'])===2 && count(glob("$dir/cases/*.json"))===$cases+1,'Fix action logs a case');
fixCheck(storedDraft()===$before,'The action saves no draft');
$_FILES=[];
fixCheck(reviewRun('fixDecision',['caseId'=>$out['caseId'],'accepted'=>'1'],$usage,null,$model,99)===['logged'=>false] &&
    reviewRun('fixDecision',['caseId'=>$out['caseId'],'accepted'=>'1'],$usage,null,$model)===['logged'=>true] &&
    stemStudioCorrectionRead($out['caseId'],41,11)['decision']==='accepted','Decision action');
$never=static function () { throw new LogicException('The model must not be called'); };
foreach ([['revision'=>'7'],['index'=>'2'],['index'=>'9'],['page'=>'2'],['page'=>''],['note'=>'  '],['note'=>str_repeat('n',1001)]] as $wrong) {
    fixRefused(fn()=>reviewRun('fixQuestion',$wrong+$fixPost,$usage,$scanPath,$never),Throwable::class,
        'Refused before any call: '.json_encode($wrong));
}
fixRefused(fn()=>reviewRun('fixQuestion',$fixPost,$usage,$scanPath,$never,99),StemStudioConflict::class,"Another teacher's draft");
fixRefused(fn()=>reviewRun('fixQuestion',$fixPost,$usage,null,$never),InvalidArgumentException::class,'No file uploaded');
$cases=count(glob("$dir/cases/*.json"));
fixRefused(fn()=>reviewRun('fixQuestion',$fixPost,$usage,$scanPath,static function () { throw new RuntimeException('down'); }),
    RuntimeException::class,'Provider failure');
fixCheck(storedDraft()===$before && count(glob("$dir/cases/*.json"))===$cases && !StemStudioWorksheetModels::$active,
    'A failed fix changes and logs nothing');
$parity=static fn()=>['results'=>[['index'=>0,'found'=>true,'match'=>true,'differences'=>[],
    'evidence'=>'The wording and both numbers match the printed exercise.']]];
$parityPost=['revision'=>'8','page'=>'1','indices'=>'[0,1]'];
$out=reviewRun('parityCheck',$parityPost,$usage,$scanPath,$parity);
fixCheck(array_column($out['results'],'status','index')===[0=>'match',1=>'unchecked'] && isset($out['cost']['nano']),'Parity action');
fixCheck(storedDraft()===$before,'Parity saves nothing');
foreach (['[]','[0,0]','[0,1,2,3,4,5,6]','{"a":0}','[[0]]','x','[2]','[7]'] as $indices) {
    fixRefused(fn()=>reviewRun('parityCheck',['indices'=>$indices]+$parityPost,$usage,$scanPath,$never),InvalidArgumentException::class,
        "Bad selection $indices");
}
// A log that cannot be written leaves the fix working.
$CFG['GEN']['stem_correction_log_dir']="$root/blocked";
$old_log=ini_set('error_log','/dev/null');
$out=reviewRun('fixQuestion',$fixPost,$usage,$scanPath,$model);
fixCheck($out['after']['number']==='-11' && $out['caseId']===null,'Fix survives a log failure');
ini_set('error_log',(string)$old_log);
unset($CFG['GEN']['stem_correction_log_dir']);
// 3: the count is kept in a locked file, which a fresh session does not reset.
unset($_SESSION['stem_model_calls']);
file_put_contents("$root/worksheet-limits/fix-41",intdiv(time(),900).' 12');
fixRefused(fn()=>reviewRun('fixQuestion',$fixPost,$usage,$scanPath,$never),StemStudioModelBudgetExceeded::class,'3: budget');
file_put_contents("$root/worksheet-limits/fix-41",(intdiv(time(),900)-1).' 12');
fixCheck(reviewRun('fixQuestion',$fixPost,$usage,$scanPath,$model)['after']['number']==='-11','3: a new quarter hour starts again');
file_put_contents("$root/worksheet-limits/parity-41",intdiv(time(),900).' 60');
fixRefused(fn()=>reviewRun('parityCheck',$parityPost,$usage,$scanPath,$never),StemStudioModelBudgetExceeded::class,'3: check budget');
unlink("$root/worksheet-limits/parity-41");

// Publication settles earlier fixes, so none is logged twice and an undone one
// is not taken as right.
$CFG['GEN']['stem_correction_log_dir']="$root/settle";
$figured=['diagram'=>['id'=>$figure,'alt'=>'Number line']]+$clean;
$fixed=['number'=>'-5','prompt'=>'Find -3 - 8.']+$figured;
$job=['state'=>'ready','draft'=>['title'=>'Signs','questions'=>[$figured],'sourceLinks'=>[['batch'=>$batch]]]];
$DBH->prepare("REPLACE INTO imas_stemstudio VALUES (11,41,'lastImport',1,?,0)")->execute([json_encode($job)]);
$propose=static fn(?string $decision='accepted')=>stemStudioCorrectionSave(['kind'=>'fix','user'=>41,'course'=>5,
    'assessment'=>11,'note'=>'sign','before'=>$figured,'after'=>$fixed,'decision'=>$decision,'model'=>null,'sourcePage'=>1,
    'siblings'=>[$figured]]);
$publish=static fn(array $q)=>stemStudioCorrectionPublished($DBH,5,11,41,
    stemStudioNormalizeDraft(['title'=>'Signs','questions'=>[['approved'=>true]+$q]]),[$batch]);
$entry=static fn(string $id)=>stemStudioCorrectionRead($id,41,11);
$id=$propose();
fixCheck(is_file("$root/settle/figures/$figure.png"),'The figure is kept with the case');
fixCheck($publish($fixed)===[] && isset($entry($id)['published']) && !isset($entry($id)['superseded']),'Accepted and published');
$id=$propose();
fixCheck($publish($figured)===[] && isset($entry($id)['superseded']) && !isset($entry($id)['published']),'Accepted then undone');
$id=$propose();
$logged=$publish(['number'=>'-6']+$fixed);
fixCheck(count($logged)===1 && isset($entry($id)['superseded']) && $entry($logged[0]['caseId'])['after']['number']==='-6',
    'Accepted then edited by hand');
$id=$propose(null);
fixCheck($publish($fixed)===[] && $entry($id)['decision']==='accepted' && isset($entry($id)['published']),'Lost decision message');
$id=$propose('rejected');
$publish($fixed);
fixCheck($entry($id)['decision']==='rejected' && !isset($entry($id)['published']),'A rejected fix stays rejected');
// 6: the fix retitled the card, then the teacher corrected it by hand or removed it.
require_once __DIR__.'/correction_cases.php';
$truth=static fn(string $id)=>in_array($id,array_column(correctionTruth("$root/settle"),'id'),true);
$retitled=['title'=>'Page 1 · 4a','number'=>'999']+$fixed;
$propose6=static fn()=>stemStudioCorrectionSave(['kind'=>'fix','user'=>41,'course'=>5,'assessment'=>11,'note'=>'n',
    'before'=>$figured,'after'=>$retitled,'decision'=>'accepted','model'=>null,'sourcePage'=>1,'siblings'=>[$figured]]);
$id=$propose6();
fixCheck(!$truth($id),'6: accepted but not added is not a right answer');
$logged=$publish(['number'=>'13']+$retitled);
fixCheck(isset($entry($id)['superseded']) && !$truth($id),'6: corrected by hand, superseded');
fixCheck(count($logged)===1 && $entry($logged[0]['caseId'])['before']['number']===$figured['number'] &&
    $entry($logged[0]['caseId'])['after']['number']==='13' && $truth($logged[0]['caseId']),'6: the hand correction is logged once');
$id=$propose6();
$publish(['title'=>'Another','prompt'=>'What is the capital of France?','sourcePage'=>2]+$fixed);
fixCheck(!isset($entry($id)['published']) && !$truth($id),'6: a removed card is never a right answer');
$id=$propose6();
$publish($retitled);
fixCheck($truth($id),'6: added as proposed');
// Added again later with a hand edit: the earlier answer is no longer trusted.
$publish(['number'=>'14','sourceDetached'=>true]+$retitled);
fixCheck(!$truth($id),'6: a later hand edit supersedes an added fix');
unset($CFG['GEN']['stem_correction_log_dir']);

// A margin written into the wording grades the answer, so the dialog shows it.
$plain=['type'=>'number','prompt'=>'Calculate. 3 + 4','number'=>'7','points'=>1,'worksheetImport'=>true];
$loose=['prompt'=>'Calculate. 3 + 4. Accept answers within 99.']+$plain;
fixCheck($lines($plain)['Tolerance']==='none set' && $lines($loose)['Tolerance']==='99, stated in the question',
    'Margin stated in the wording');
$expression=['type'=>'numfunc','prompt'=>'Simplify x+x.','expression'=>'2x','variables'=>'x','points'=>1,'worksheetImport'=>true];
fixCheck(!isset($lines($expression)['Tolerance']) && $lines(['tolerance'=>'3']+$expression)['Tolerance']==='3' &&
    $lines(['prompt'=>'Simplify x+x. Accept answers within 99.']+$expression)['Tolerance']==='99, stated in the question',
    'An expression margin is shown');
// Break test 2. The dialog shows what each box of both versions really accepts,
// from the compiled question, and marks every difference.
$imported=static fn(array $card)=>$card+['title'=>'Page 1 · 1','points'=>1,'worksheetImport'=>true,'sourcePage'=>1,
    'sourceLabel'=>'P · Page 1','approved'=>false];
$proposed=static function (array $card,array $question) use ($DBH,$scan): array {
    return stemStudioFixQuestion($DBH,$card,'x',false,$scan,true,
        static fn()=>['found'=>true,'summary'=>'x','question'=>$question]);
};
// The answers of one row of a column: box null for any box, $marked for those
// that carry "(changed)".
$shown=static function (array $view,string $name,?bool $marked=null,?int $box=null): array {
    $found=[];
    foreach ($view['credit']['boxes'] as $i=>$entry) {
        if ($box!==null && $i!==$box) continue;
        foreach ($entry['rows'] as $row) {
            if ($row['name']!==$name) continue;
            foreach ($row['values'] as $value) if ($marked===null || $value['changed']===$marked) $found[]=$value['text'];
        }
    }
    return $found;
};
$anyMarked=static function (array $view): bool {
    foreach ($view['credit']['boxes'] as $box) foreach ($box['rows'] as $row)
        foreach ($row['values'] as $value) if ($value['changed']) return true;
    return false;
};
// 1: the key is the same and only the wording moved, yet a wrong answer now scores.
$gene=$imported(['type'=>'table','prompt'=>'Give the genotype for each description.',
    'table'=>['rows'=>[['Description','Result'],['two recessive t',['answer'=>'tt']]]]]);
$result=$proposed($gene,['prompt'=>'Fill in each description.']);
[$was,$now]=[$result['beforeView'],$result['afterView']];
fixCheck(in_array('TT',$shown($now,'Accepted',true),true) && in_array('TT',$shown($was,'Marked wrong',true),true),
    '1: a capital letter that now scores is marked in both columns');
fixCheck(in_array('Capital letters matter.',$shown($was,'Rules',true),true) &&
    in_array('Capital letters do not matter.',$shown($now,'Rules',true),true) && $result['acceptable']===true,
    '1: the changed rule is marked');
$sum=$imported(['type'=>'number','prompt'=>'What is 1234 + 265?','number'=>'1499','tolerance'=>'0']);
foreach (['Round to the nearest hundred.'=>'1500','Round to 1 significant figure.'=>'1000',
    'Round your answer to the nearest thousand.'=>'1000'] as $direction=>$wrong) {
    $result=$proposed($sum,['prompt'=>'What is 1234 + 265? '.$direction]);
    fixCheck(in_array($wrong,$shown($result['afterView'],'Accepted',true),true) &&
        in_array($wrong,$shown($result['beforeView'],'Marked wrong',true),true),"1: $direction shows $wrong");
}
$pair=$imported(['type'=>'multipart','prompt'=>'Answer both.','parts'=>[
    ['type'=>'number','prompt'=>'1234 + 265','number'=>'1499','tolerance'=>'0','points'=>0.5],
    ['type'=>'number','prompt'=>'2 + 2','number'=>'4','tolerance'=>'0','points'=>0.5]]]);
$result=$proposed($pair,['prompt'=>'Answer both. Round each answer to 1 significant figure.']);
fixCheck(in_array('1000',$shown($result['afterView'],'Accepted',true,0),true) &&
    !$shown($result['afterView'],'Accepted',true,1),'1: shared directions mark the part they change, and only it');
$grid=$imported(['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[['Radius','Circumference (cm)'],
    ['1',['answer'=>'6.28318']],['2',['answer'=>'12.56637']]]]]);
$result=$proposed($grid,['prompt'=>'Complete the table. Round each to the nearest ten.']);
fixCheck(in_array('10',$shown($result['afterView'],'Accepted',true,0),true) &&
    in_array('10',$shown($result['afterView'],'Accepted',true,1),true),'1: table cells');
$pi=$imported(['type'=>'numfunc','prompt'=>'Simplify.','expression'=>'3.14159','variables'=>'x']);
$result=$proposed($pi,['prompt'=>'Simplify. Round to the nearest whole number.']);
fixCheck($anyMarked($result['beforeView']) && $anyMarked($result['afterView']) && $result['acceptable']===true,
    '1: an expression whose rounding changed');
$result=$proposed($sum,['title'=>'Page 1 · 1a']);
fixCheck(!$anyMarked($result['beforeView']) && !$anyMarked($result['afterView']) &&
    $shown($result['afterView'],'Accepted')!==[],'1: a new title marks no answer');
// The answer-some-parts grader skips rules the view would report, so refuse.
fixRefused(fn()=>stemStudioFixable($imported(['type'=>'multipart','prompt'=>'Answer any one.','bestOf'=>1,
    'parts'=>$pair['parts']])),InvalidArgumentException::class,'Answer-some-parts question');
// A rule that acts only on a matching response, which no listed example matches.
$orbit=$imported(['type'=>'string','prompt'=>'The particle that orbits is the ___.','blankanswer'=>'electron']);
$result=$proposed($orbit,['prompt'=>'In an atom, the particle that orbits the nucleus is the ___.']);
fixCheck($anyMarked($result['beforeView']) && $anyMarked($result['afterView']),'1: a hidden rule is still marked');
// A visible change must not stand in for one the examples miss.
$money=$imported(['type'=>'number','prompt'=>'What is 12 + 30?','number'=>'42','tolerance'=>'0']);
$result=$proposed($money,['prompt'=>'What is the cost of $12 plus $30? Round to the nearest ten.']);
$also='The grading rules here may also differ in ways these examples do not show. '.
    'Try answers in Check and preview before you approve.';
fixCheck(in_array('40',$shown($result['afterView'],'Accepted',true),true) &&
    in_array($also,$shown($result['beforeView'],'Rules',true),true) &&
    in_array($also,$shown($result['afterView'],'Rules',true),true),'1: a marked answer does not hide a second change');
$result=$proposed($money,['number'=>'43']);
fixCheck($anyMarked($result['afterView']) && !in_array($also,$shown($result['afterView'],'Rules'),true),
    '1: a new key alone needs no note');
$result=$proposed($money,['number'=>'43','prompt'=>'What is the cost of $12 plus $31?']);
fixCheck(in_array($also,$shown($result['beforeView'],'Rules',true),true) &&
    in_array($also,$shown($result['afterView'],'Rules',true),true),'1: a new key with a changed rule keeps the note');
// Only the box which changed is marked, not its neighbour.
$mixed=$imported(['type'=>'multipart','prompt'=>'Answer both.','parts'=>[
    ['type'=>'essay','prompt'=>'Explain.','points'=>0.5],['type'=>'number','prompt'=>'2 + 2','number'=>'4','points'=>0.5]]]);
$result=$proposed($mixed,['parts'=>[['type'=>'essay','prompt'=>'Explain.'],['type'=>'string','prompt'=>'2 + 2 = ___','blankanswer'=>'4']]]);
fixCheck($result['acceptable']===true && !$shown($result['beforeView'],'Rules',true,0) && !$shown($result['afterView'],'Rules',true,0),
    '1: an untouched box is not marked when its neighbour changes type');
$organ=$imported(['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[['Clue','Organelle'],
    ['Makes ATP',['answer'=>'mitochondrion','accept'=>['powerhouse']]]]]]);
$result=$proposed($organ,['table'=>['rows'=>[['Clue','Organelle'],['Makes ATP',['answer'=>'mitochondrion',
    'accept'=>['Powerhouse','powerhouse','Mitochondrion']]]]]]);
fixCheck($result['unchanged']===false && !$anyMarked($result['beforeView']) && !$anyMarked($result['afterView']),
    '1: another casing in a case-blind cell marks no answer or rule');
// An alternate of a numbered cell is tried, so dropping it shows what stops counting.
$worded=$imported(['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[['Sum','Value'],
    ['8 + 5',['answer'=>'13','accept'=>['thirteen','13.0']]]]]]);
$result=$proposed($worded,['table'=>['rows'=>[['Sum','Value'],['8 + 5',['answer'=>'13','accept'=>['13.0']]]]]]);
fixCheck(in_array('thirteen',$shown($result['beforeView'],'Accepted',true),true) &&
    in_array('thirteen',$shown($result['afterView'],'Marked wrong',true),true),'2: a removed number-cell alternate is tried');
$result=$proposed($worded,['table'=>['rows'=>[['Sum','Value'],['8 + 5',['answer'=>'13','accept'=>['thirteen','13.0']]],
    ['2 + 2',['answer'=>'4']]]]]);
fixCheck(count($result['beforeView']['credit']['boxes'])===2 && $shown($result['beforeView'],'Key',true,1)===['none'],
    '2: a box only the new version has is marked in both columns');
// A version that does not pass Check accepts nothing; a new one that does not is not offered.
$blank=$imported(['type'=>'string','prompt'=>'Name it: ___.','blankanswer'=>'']);
$result=$proposed($blank,['blankanswer'=>'He']);
fixCheck($result['beforeView']['credit']['problem']!==null && $result['beforeView']['credit']['boxes']===[] &&
    in_array('He',$shown($result['afterView'],'Accepted',true),true) && $result['acceptable']===true,
    '1: from a card that does not pass Check, everything is new');
$result=$proposed($sum,['prompt'=>'What is the number in question 3 above?']);
fixCheck($result['afterView']['error']!==null && $result['afterView']['credit']['problem']!==null &&
    $result['acceptable']===false,'1: a new version that cannot be listed is not offered');

// 2: the same answers in other places, or one answer fewer.
$cells=$imported(['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[['Sum','Value','Value'],
    ['A',['answer'=>'3'],['answer'=>'4']]]]]);
$result=$proposed($cells,['table'=>['rows'=>[['Sum','Value','Value'],['A',['answer'=>'4'],['answer'=>'3']]]]]);
foreach (['beforeView','afterView'] as $view) {
    $marked=array_values(array_filter($result[$view]['keys'],static fn($row)=>$row['changed']));
    fixCheck(count($marked)===2 && in_array('3',$shown($result[$view],'Key',true,0),true)!==
        in_array('4',$shown($result[$view],'Key',true,0),true) && count($shown($result[$view],'Key',true))===2,
        "2: swapped cells are marked in $view");
}
$capital=$imported(['type'=>'string','prompt'=>'Capital of France: ___.','blankanswer'=>'Paris','blankalt1'=>'paris city',
    'blankalt2'=>'Paname']);
$result=$proposed($capital,['blankalt2'=>'']);
fixCheck(in_array('Paname',$shown($result['beforeView'],'Accepted',true),true) &&
    in_array('Paname',$shown($result['afterView'],'Marked wrong',true),true) &&
    in_array(['label'=>'Also accepted','value'=>'Paname','changed'=>true],$result['beforeView']['keys'],true) &&
    in_array(['label'=>'Also accepted','value'=>'none','changed'=>true],$result['afterView']['keys'],true),
    '2: a removed alternate is marked in both columns');
$evens=$imported(['type'=>'multans','prompt'=>'Which are even?','correct'=>'2','correct2'=>'4','correct3'=>'6',
    'wrong1'=>'3','wrong2'=>'5']);
$result=$proposed($evens,['correct'=>'2','correct2'=>'4','wrong1'=>'3','wrong2'=>'5']);
fixCheck($anyMarked($result['beforeView']) && $anyMarked($result['afterView']),'2: one correct option fewer');
// A cell that moves its alternate to another cell of the same name.
$twins=$imported(['type'=>'table','prompt'=>'Complete the table.','table'=>['rows'=>[['Trial','Value'],
    ['A',['answer'=>'3','accept'=>['three']]],['A',['answer'=>'4']]]]]);
$labels=array_column(stemStudioKeyLines($twins),'label');
fixCheck(count($labels)===count(array_unique($labels)),'2: two cells with one name keep separate lines');

// 3: a longer list whose new part has no type.
$part=static fn(string $prompt,string $number)=>['type'=>'number','prompt'=>$prompt,'number'=>$number,'points'=>1];
$two=$imported(['type'=>'multipart','prompt'=>'Answer each.','points'=>2,'parts'=>[$part('1 + 1','2'),$part('2 + 2','4')]]);
fixRefused(fn()=>$proposed($two,['parts'=>[$part('1 + 1','2'),$part('2 + 2','4'),['prompt'=>'3 + 3','number'=>'6']]]),
    StemStudioBadReply::class,'3: a new part needs a type');
fixRefused(fn()=>$proposed($two,['parts'=>[$part('1 + 1','2'),['prompt'=>'3 + 3'],['prompt'=>'4 + 4']]]),
    StemStudioBadReply::class,'3: so does a replaced one');
$result=$proposed($two,['parts'=>[['prompt'=>'1 + 2','number'=>'3'],['prompt'=>'2 + 2','number'=>'4']]]);
fixCheck($result['after']['parts'][0]['number']==='3','3: the same list can leave types out');

// 4: a title is not the content a hold was raised on.
$hold=['compileHold'=>['notices'=>['Cannot be assigned yet: x.']],'sourceWarning'=>'Cannot be assigned yet: x.'];
$result=$proposed($hold+$sum,['title'=>'Page 1 · 1a']);
fixCheck($result['unchanged']===false && $result['after']['compileHold']===$hold['compileHold'] &&
    str_contains($result['after']['sourceWarning'],'Cannot be assigned yet: x.') &&
    str_contains($result['after']['sourceWarning'],'Fix this question'),'4: a new title keeps the hold');
$result=$proposed($hold+$sum,['number'=>'1500']);
fixCheck(!isset($result['after']['compileHold']) && !str_contains($result['after']['sourceWarning'],'Cannot be assigned'),
    '4: new content drops it');
echo "$checks fix checks passed\n";
