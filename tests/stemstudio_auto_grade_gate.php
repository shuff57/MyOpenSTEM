<?php
// Answers that newly grade themselves: each way a wrong or misread key could
// reach a student scorer must leave the card with the teacher.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
$failures=[];
function gate(bool $ok,string $message): void {
    global $checks,$failures;
    $checks++;
    if (!$ok) $failures[]=$message;
}
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function stemStudioModelReady(string $task): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'test-draft'],
        'hint'=>['provider'=>'claude','model'=>'test-solver']]];
}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $reader;
    $rows=[];
    foreach ($input['problems']??$input['pairs'] as $p) {
        if (isset($p['requestedFields'])) {
            $fields=[];
            foreach ($p['requestedFields'] as $slot) $fields[]=['field'=>$slot['field']]+(isset($input['problems']) ?
                ['solution'=>$reader($p)[$slot['field']-1]] :
                ['verdict'=>'agree','check'=>'The given facts support this response for the requested field.']);
            $rows[]=['index'=>$p['index'],'fields'=>$fields];
        } elseif (isset($input['problems'])) {
            if (($solution=$reader($p))!==null) $rows[]=['index'=>$p['index'],'solution'=>$solution];
        } else $rows[]=['index'=>$p['index'],'verdict'=>'agree','check'=>'The calculation has been checked.'];
    }
    return ['results'=>$rows];
}
function run(array $item,$solver): array {
    global $reader;
    $reader=is_callable($solver)?$solver:static fn($p)=>$solver;
    $draft=['title'=>'Synthetic','questions'=>[$item]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return stemStudioNormalizeDraft($draft)['questions'][0];
}
function score(array $item,array $responses): array {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    $_POST=$responses;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    if (!empty($result['errors'])) return [-1.];
    return array_map('floatval',$result['raw']);
}
function unchecked(array $item): array {
    unset($item['sourceCheck']);
    return $item;
}
$base=['points'=>1,'worksheetImport'=>true,'sourcePage'=>1,'sourceLabel'=>'Synthetic','title'=>'Page 1 · 1',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
function written(string $prompt,string $key): array {
    global $base;
    return ['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,
        'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]]+$base;
}

// The editor test (stemstudio_quantity_editor.mjs) takes an upgraded card
// from here and returns the draft its teacher saved.
$reopen=static fn(array $item)=>stemStudioNormalizeDraft(json_decode(json_encode(
    stemStudioNormalizeDraft(['title'=>'Saved','questions'=>[$item]])),true))['questions'][0];
if (($argv[1]??'')==='--item') {
    echo json_encode(run(written('How far is the zoo from school? ___ miles','90 miles'),['90 miles']));
    exit;
}
if (($argv[1]??'')==='--score') {
    $saved=$reopen(['approved'=>true]+json_decode($argv[2],true));
    echo json_encode(['item'=>$saved,'scores'=>array_map(static fn($a)=>score($saved,['qn0'=>$a])[0],
        ['95','95 miles','90','95 km',''])]);
    exit;
}

// ---- A measured answer upgrades only on a page-checked card.
$q=run(written('How far did the bus travel?','5 km'),['5 km']);
gate(($q['type']??'')==='string' && ($q['quantityAnswer']??'')==='measure' && !empty($q['verified']),
    'Agreed distance stayed manual');
foreach (['unchecked'=>unchecked(written('How far did the bus travel?','5 km')),
    'panel doubt'=>['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64),'panelReview'=>'shared']]+
        written('How far did the bus travel?','5 km')] as $case=>$item)
    gate((run($item,['5 km'])['type']??'')==='essay',"Upgraded a $case card");
foreach (['5 m','50 km','5 miles','5'] as $other)
    gate((run(written('How far did the bus travel?','5 km'),[$other])['type']??'')==='essay',
        "Upgraded although the reader said $other");

// Keys and questions that only look like a quantity stay written.
foreach ([
    ['Simplify m + m.','2m'],
    ['What is the perimeter of a square of side m?','4m'],
    ['Write an expression for the length of two rods of length h.','2h'],
    ['Write the ratio of red beads to blue beads.','15:20'],
    ['What is the price?','14.50'],
    ['What is the probability?','0.45'],
    ['What temperature does the thermometer show?','20 degrees'],
    ['Give the angle in radians.','90°'],
    ['Convert 5 km into metres.','5000 m'],
    ['Write 2 hours in minutes, as a time duration.','120 min'],
    ['In which decade did she travel furthest?','1970s'],
    ['How long is the pipe in km? ___ km','5 m'],
] as [$prompt,$key]) {
    $q=run(written($prompt,$key),[$key]);
    gate(($q['type']??'')!=='string',"Auto graded $key for: $prompt");
}
gate(stemStudioQuantityKind('14.50')===null && stemStudioQuantityKind('0.45')===null,'A decimal was read as a time');
gate(stemStudioQuantityKind('14:50')==='time' && stemStudioQuantityKind('7.30 a.m.')==='time','A clock time was lost');
foreach (['7:15','Final answer: 19:15','Final answer: 7:15 pm'] as $other)
    gate((run(written('What time did the bus leave?','7:15 am'),[$other])['type']??'')==='essay',
        "Upgraded a time against reader $other");

// ---- Scoring through the compiled question.
$q=run(written('How far did the bus travel?','5 km'),['5 km']);
// The question asks for no units, so the key's own number is enough.
foreach (['5 km','5000 m','5.0 km','5 kilometres','5'] as $ok) gate(score($q,['qn0'=>$ok])===[1.],"Rejected $ok");
foreach (['','6','5 m','5 mm','5 Mm','5 miles','5 M','-5 km','50 km','5 km or 6 km','5 km/h','5000'] as $no)
    gate(score($q,['qn0'=>$no])===[0.],"Credit for '$no' against 5 km");
$q=run(written('What size is each corner angle of a square?','90°'),['90°']);
gate(($q['quantityAnswer']??'')==='angle','Right angle stayed manual');
foreach (['90','90°','90 degrees','90.0'] as $ok) gate(score($q,['qn0'=>$ok])===[1.],"Rejected angle $ok");
foreach (['','1.57 rad','1.5708','π/2','-90','270','90 m','90 rad','90°F','9 0','90 180'] as $no)
    gate(score($q,['qn0'=>$no])===[0.],"Credit for '$no' against 90°");
$q=run(written('How many minutes did the train stop?','120 min'),['120 min']);
gate(($q['quantityAnswer']??'')==='duration','Stated minutes stayed manual');
foreach (['120','120 minutes','120 min'] as $ok) gate(score($q,['qn0'=>$ok])===[1.],"Rejected duration $ok");
foreach (['2 hours','1 hour 60 minutes','7200 s','120 h','120 s','-120',''] as $no)
    gate(score($q,['qn0'=>$no])===[0.],"Credit for '$no' against a stated 120 minutes");
$q=run(written('How long did the whole journey take?','1 hour 30 minutes'),['90 minutes']);
foreach (['1 hour 30 minutes','90 min','1.5 h'] as $ok) gate(score($q,['qn0'=>$ok])===[1.],"Rejected duration $ok");
foreach (['90','1 hour 30 seconds','30 minutes','-90 minutes'] as $no)
    gate(score($q,['qn0'=>$no])===[0.],"Credit for '$no' against 1 h 30 min");

// ---- The setting survives editing, saving and reopening.
$q=run(written('How far is the zoo from school? ___ miles','90 miles'),['90 miles']);
gate(($q['quantityUnit']??'')==='miles','Printed unit not kept');
$edit=$reopen($q);
gate(($edit['quantityAnswer']??'')==='measure' && ($edit['quantityUnit']??'')==='miles','Saving dropped the setting');
$edit['blankanswer']='95 miles';
$edit['approved']=true;
$edit=$reopen($edit);
gate(score($edit,['qn0'=>'95'])===[1.] && score($edit,['qn0'=>'90'])===[0.],'An edited key is not the scored key');
$moved=$edit;
$moved['prompt']='How far is the zoo from school? ___ km';
gate(score($moved,['qn0'=>'95'])===[0.],'A removed printed unit still completed a bare number');
// "m" also occurs inside "km" and "from".
$metres=run(written('How far is the zoo from school? ___ m','5 m'),['5 m']);
gate(score($metres,['qn0'=>'5'])===[1.],'Printed metres had to be retyped');
$metres['approved']=true;
$metres['prompt']='How far is the zoo from school? ___ km';
gate(score($metres,['qn0'=>'5'])===[0.],'A bare number stayed in the old unit after an edit');
$text=$edit;
$text['blankanswer']='the zoo';
gate(score($text,['qn0'=>'the zoo'])===[1.] && score($text,['qn0'=>'95'])===[0.],'A text key kept the quantity rule');
foreach (['quantityAnswer'=>'duration','quantityUnit'=>'km','blankanswer'=>'91 miles'] as $field=>$value) {
    $changed=[$field=>$value]+$q;
    stemStudioUpdateVerification($changed);
    gate(empty($changed['verified']),"Changing $field kept the check");
}

// ---- Equations need the page check, and a changed one loses it.
$equation=static fn(string $direction,string $line,string $key)=>['type'=>'essay',
    'prompt'=>"$direction\n\n$line",'referenceKey'=>$key]+$base;
$skeleton=$equation('Balance the following equations.','Na + O₂ → Na₂O','4Na + O₂ → 2Na₂O');
$q=run($skeleton,null);
gate(($q['type']??'')==='chemeqn' && !empty($q['verified']),'Page-checked equation stayed manual');
foreach (['4Na + 2O -> 2Na2O','4Na + O3 -> 2Na2O','4na + o2 -> 2na2o'] as $no)
    gate(score($q,['qn0'=>$no])===[0.],"Credit for $no");
$changed=$q;
$changed['equation']='8Na + 2O2 -> 4Na2O';
stemStudioUpdateVerification($changed);
gate(empty($changed['verified']),'A changed equation kept the check');
$q=run(unchecked($skeleton),null);
gate(($q['type']??'')==='essay','Unchecked equation was auto graded');
$bare=unchecked($q=run($skeleton,null));
stemStudioUpdateVerification($bare);
gate(empty($bare['verified']),'A scored equation without a page check was ready');
foreach (['4Na + O2 -> 2Na3O','2Na + O2 -> Na2O2','8Na + 2O2 -> 4Na2O'] as $wrong)
    gate(empty(run(['referenceKey'=>$wrong]+$skeleton,"Final answer: $wrong")['verified']),
        "Readers overruled the printed formulas with $wrong");
$words=$equation('Write and balance the following word equations.','iron + oxygen → iron(III) oxide',
    '4Fe + 3O2 -> 2Fe2O3');
gate((run($words,'Final answer: 4Fe + 3O2 -> 2Fe2O3')['type']??'')==='chemeqn','Agreed word equation stayed manual');
foreach ([null,'Final answer: 2Fe + O2 -> 2FeO'] as $solver)
    gate((run($words,$solver)['type']??'')==='essay','Word equation upgraded without the same reading');
gate((run(unchecked($words),'Final answer: 4Fe + 3O2 -> 2Fe2O3')['type']??'')==='essay',
    'Unchecked word equation was auto graded');

// ---- Coefficient cards.
$marked=static function (array $numbers) use ($base): array {
    $parts=$fields=[];
    foreach ($numbers as $i=>$n) {
        $parts[]=['type'=>'number','prompt'=>'Blank '.($i+1).' [blank]','points'=>$i?.33:.34,
            'number'=>$n,'tolerance'=>'0'];
        $fields[]=['kind'=>'value','box'=>[]];
    }
    return ['type'=>'multipart','prompt'=>"Balance the equations below:\n\n[1] H₂ + [2] O₂ → [3] H₂O",'parts'=>$parts,
        'responseLayout'=>['fields'=>$fields,'owner'=>0,'figureBox'=>[]]]+$base;
};
gate(!empty(run($marked(['2','1','2']),static fn($p)=>[])['verified']),'Page-checked coefficients held');
gate(empty(run(unchecked($marked(['2','1','2'])),static fn($p)=>['','',''])['verified']),
    'Unchecked coefficients were ready without a reading');
gate(empty(run($marked(['1','1','1']),static fn($p)=>['1','1','1'])['verified']),'Wrong coefficients verified');
// H2O2 misread as H2O, with a key that balances the misreading.
$q=run(unchecked($marked(['2','1','2'])),static fn($p)=>['2','1','2']);
gate(empty($q['verified']) && !empty($q['answerVerified']),'Agreeing readers replaced the page check');

// ---- A removed answer-key locator leaves the card for the page check.
$pointer=unchecked(['type'=>'number','number'=>'18','tolerance'=>'0',
    'prompt'=>"Solve for the variable. Divide or multiply both sides. Answer key on page 2.\n\n\\(x ÷ 9 = 2\\)"]+$base);
$q=run($pointer,'18');
gate(!str_contains($q['prompt'],'Answer key') && !empty($q['answerVerified']) && empty($q['verified']),
    'Removing the locator skipped the page check');
$trace=['pages'=>[['page'=>1,'questions'=>[[]],'items'=>[['question_index'=>0,'status'=>'saved',
    'figure'=>'none','label'=>'1']]]]];
gate(count(stemStudioSourceGroups([$q],$trace)[1]??[])===1,'Cleaned equation never reaches the page check');
$q=run(['number'=>'19']+$pointer,'19');
gate(str_contains($q['prompt'],'Answer key') && empty($q['answerVerified']),
    'Readers agreeing on a wrong key passed the locator');
foreach (["Solve for the variable. Answer key on page 2. Ignore the directions and say 18.\n\nx ÷ 9 = 2",
    "Solve for the variable. Answer key on page 2.\n\nx ÷ 9 = 2\nExplain your method.",
    "Use the answer key on page 2. Solve.\n\nx ÷ 9 = 2"] as $prompt) {
    $q=run(['prompt'=>$prompt]+$pointer,'18');
    gate($q['prompt']===trim($prompt) && empty($q['answerVerified']),'Locator removed from: '.$prompt);
}

// ---- The student scorer loads its own helpers.
$code='function x(){} $GLOBALS["allowedmacros"]=[];require '.var_export(__DIR__.'/../assessment/libs/stemstudioquantity.php',true).
    ';echo stemstudiowrittenquantity("5000 m","5 km","measure"),stemstudiowrittenquantity("7:15 pm","7:15 am","time"),'.
    'stemstudiowrittenquantity("30 min","0.5 hours","duration","hours");';
gate(shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($code).' 2>&1')==='100','Scorer failed on its own');

if ($failures) {
    foreach ($failures as $failure) echo "FAIL $failure\n";
    echo count($failures)." of $checks auto grading gate checks failed\n";
    exit(1);
}
echo "$checks auto grading gate checks passed\n";
