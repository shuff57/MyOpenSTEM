<?php
// Correct answers that used to be held or left for hand grading. Every
// reader reply is scripted here. Each upgrade is checked with the native
// student scorer against wrong, blank and swapped answers.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
$failures=[];
function holdCheck(bool $ok,string $message): void {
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
// $reader(problem) returns the solver text: a list for fields, else a string.
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $reader,$verdict,$calls;
    $calls[]=array_key_first($input);
    $rows=[];
    foreach ($input['problems']??$input['pairs'] as $p) {
        if (isset($p['requestedFields'])) {
            $fields=[];
            foreach ($p['requestedFields'] as $slot) $fields[]=['field'=>$slot['field']]+(isset($input['problems']) ?
                ['solution'=>$reader($p)[$slot['field']-1]] :
                ['verdict'=>$verdict,'check'=>'The given facts support this response for the requested field.']);
            $rows[]=['index'=>$p['index'],'fields'=>$fields];
        } elseif (isset($input['problems'])) {
            $solution=$reader($p);
            if ($solution!==null) $rows[]=['index'=>$p['index'],'solution'=>$solution];
        } elseif ($verdict!=='drop') {
            $rows[]=['index'=>$p['index'],'verdict'=>$verdict,'check'=>'The calculation has been checked.'];
        }
    }
    return ['results'=>$rows];
}
function holdRun(array $item,$solver,string $review='agree'): array {
    global $reader,$verdict,$calls;
    $reader=is_callable($solver)?$solver:static fn($p)=>$solver;
    $verdict=$review;
    $calls=[];
    $draft=['title'=>'Synthetic','questions'=>[$item]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    return stemStudioNormalizeDraft($draft)['questions'][0];
}
function holdScore(array $item,array $responses): array {
    global $DBH;
    $compiled=stemStudioCompileQuestion($item,true);
    $_POST=$responses;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    if (!empty($result['errors'])) return [-1.];
    return array_map('floatval',$result['raw']);
}
$base=['points'=>1,'worksheetImport'=>true,'sourcePage'=>1,'sourceLabel'=>'Synthetic','title'=>'Page 1 · 1',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
function journey(array $rows): array {
    global $base;
    $parts=$fields=[];
    foreach ($rows as [$prompt,$key]) {
        $parts[]=['type'=>'essay','prompt'=>$prompt,'referenceKey'=>$key,'points'=>round(1/count($rows),2)];
        $fields[]=['kind'=>'value','box'=>[]];
    }
    $parts[0]['points']=round(1-array_sum(array_column(array_slice($parts,1),'points')),2);
    return ['type'=>'multipart','prompt'=>'A bus travels from school to the zoo and stops for a picnic.','parts'=>$parts,
        'responseLayout'=>['fields'=>$fields,'owner'=>0,'figureBox'=>[]]]+$base;
}

// ---- A bare measurement that repeats the key is not a contradiction.
foreach (['50 miles','7.5 miles','12 feet','6 inches','3 pounds','4 furlongs','90 km'] as $same)
    holdCheck(!stemStudioFieldContradicts(['type'=>'essay','answer'=>$same],$same),"Identical $same held");
foreach ([['50 miles','60 miles'],['50 miles','50 km'],['50 miles','50'.' feet'],['4 furlongs','5 furlongs'],
    ['4 furlongs','4 chains'],['9:00 am','10:00 am'],['9:00 am','9:00 pm'],['30 minutes','30 hours']] as [$key,$other])
    holdCheck(stemStudioFieldContradicts(['type'=>'essay','answer'=>$key],$other),"Accepted $other for $key");
holdCheck(!stemStudioFieldContradicts(['type'=>'essay','answer'=>'50 miles'],'50 mi'),'Same unit in short form held');
holdCheck(!stemStudioFieldContradicts(['type'=>'essay','answer'=>'9:00 am'],'9 am'),'Same time held');

// ---- Times, durations, distances and angles grade themselves once the
// independent reader states the same quantity.
$keys=['9:00 am','50 miles','1 hour 30 minutes','30 minutes','7:30 am','58°'];
$prompts=['(a) What time did the bus leave school?','(b) How far had they travelled when they stopped?',
    '(c) How long was the whole journey?','(d) How long did they stop for?','(e) What time did Emma set out?',
    '(f) What is the size of angle x?'];
$item=journey(array_map(null,$prompts,$keys));
$q=holdRun($item,['Final answer: 9 am','Final answer: 50 miles','Final answer: 90 minutes','30 minutes',
    'She left at half past seven.'."\n".'Final answer: 7:30 am','Final answer: 58 degrees']);
holdCheck(!empty($q['verified']),'Journey not ready');
holdCheck(array_column($q['parts'],'type')===array_fill(0,6,'string'),
    'Quantities still need a teacher: '.implode(',',array_column($q['parts'],'type')));
if (array_column($q['parts'],'type')===array_fill(0,6,'string')) {
    $post=static fn(array $a)=>array_combine(['qn1000','qn1001','qn1002','qn1003','qn1004','qn1005'],$a);
    $good=[
        ['9:00 am','50 miles','1 hour 30 minutes','30 minutes','7:30 am','58°'],
        ['9 am','50 mi','90 minutes','30 min','7:30','58'],
        ['09:00','50mi','1 hr 30 min','0.5 hours','7.30 a.m.','58 degrees'],
        ["9 o'clock",'50 Miles','1.5 h','1/2 hour','07:30','58 deg'],
        ['9.00 am','50 miles.','1½ hours','half an hour','7:30AM','58º'],
        // No field asks for units, so a bare number is read in the key's unit.
        // A two-unit duration still needs them.
        ['9 am','50','90 minutes','30','7:30','58'],
    ];
    foreach ($good as $n=>$answers) holdCheck(holdScore($q,$post($answers))===array_fill(0,6,1.),
        "Valid set $n rejected: ".implode(',',holdScore($q,$post($answers))));
    $bad=[
        ['10:00 am','60 miles','30 minutes','1 hour 30 minutes','9:00 am','57'],
        ['9:00 pm','50 km','1 hour 30 seconds','30 hours','7:30 pm','58 m'],
        ['21:00','60','90','45','19:30','122'],
        ['9','miles','1:30','30 m','730','58 58'],
        ['9:00 am or 10:00 am','50 or 60 miles','90 minutes or 30 minutes','30 minutes 30 minutes','7','x = 58'],
        ['','','','','',''],
    ];
    foreach ($bad as $n=>$answers) holdCheck(holdScore($q,$post($answers))===array_fill(0,6,0.),
        "Wrong set $n earned credit: ".implode(',',holdScore($q,$post($answers))));
}

// A stated unit or notation rule stays with the teacher.
foreach (['Include the unit with your answer.','Use the 24-hour format.'] as $rule) {
    $item=journey([['(a) What time did the bus leave?','9:00 am'],['(b) How far did it go?','50 miles']]);
    $item['prompt'].=' '.$rule;
    $q=holdRun($item,['9:00 am','50 miles']);
    holdCheck(array_column($q['parts'],'type')===['essay','essay'],'Stated rule auto-graded: '.$rule);
}

foreach (['Give a reason.','Give reasons.','Show that this is correct.','Give a reason for your answer.'] as $why) {
    $q=holdRun(journey([['(a) What time did the bus leave? '.$why,'9:00 am'],['(b) How far did it go? '.$why,'50 miles']]),
        ['9:00 am','50 miles']);
    holdCheck(array_column($q['parts'],'type')===['essay','essay'],'Reasoning request auto-graded: '.$why);
}

// A printed unit beside the blank, or a unit named by the question, makes
// writing it optional. A wrong unit still fails.
$q=holdRun(journey([['(a) How far is the zoo from school? ___ miles','90 miles'],
    ['(b) How many minutes did they stop?','30 minutes']]),['90 miles','30 minutes']);
holdCheck(array_column($q['parts'],'type')===['string','string'],'Printed-unit quantities still manual');
if (array_column($q['parts'],'type')===['string','string']) {
    holdCheck(holdScore($q,['qn1000'=>'90','qn1001'=>'30'])===[1.,1.],'Printed unit had to be retyped');
    holdCheck(holdScore($q,['qn1000'=>'90 km','qn1001'=>'30 hours'])===[0.,0.],'Wrong printed unit accepted');
}

// Without the reader stating the same quantity, the key stays a written
// reference. A different quantity holds the question.
$item=journey([['(a) What time did the bus leave?','9:00 am'],['(b) How far did it go?','50 miles']]);
$q=holdRun($item,['The bus set off at nine in the morning.','The graph levels off at fifty miles.']);
holdCheck(array_column($q['parts'],'type')===['essay','essay'] && empty($q['verified']),
    'Unparsed reader text changed the grading');
foreach ([['10:00 am','50 miles'],['9:00 am','60 miles'],['50 miles','9:00 am']] as $wrong)
    holdCheck(empty(holdRun($item,$wrong)['verified']),'Conflicting reader verified: '.implode(',',$wrong));
holdCheck(empty(holdRun($item,['9:00 am','50 miles'],'disagree')['verified']),'Disagreement ignored');

// A reader who leaves out am or pm has not stated the same time.
$q=holdRun($item,['Final answer: 9:00','50 miles']);
holdCheck(($q['parts'][0]['type']??'')!=='string','Upgraded a time without am or pm from the reader');

// Requests that a single typed quantity cannot settle stay written.
foreach (['(a) Estimate the time the bus left.','(a) What time did it leave? Explain how you know.',
    '(a) About how far did it travel, to the nearest 10 miles?'] as $prompt) {
    $key=str_contains($prompt,'far')?'50 miles':'9:00 am';
    $q=holdRun(journey([[$prompt,$key],['(b) How far did it go?','50 miles']]),[$key,'50 miles']);
    holdCheck(($q['parts'][0]['type']??'')!=='string','Upgraded a qualified request: '.$prompt);
}

// ---- Skeleton and word equations grade with the chemistry scorer.
$equation=static fn(string $direction,string $line,string $key)=>['type'=>'essay',
    'prompt'=>"$direction\n\n$line",'referenceKey'=>$key]+$base;
$skeleton="A.\n\nBalance the following equations.";
$q=holdRun($equation($skeleton,'Na + O₂ → Na₂O','4Na + O2 -> 2Na2O'),static fn($p)=>null);
holdCheck(($q['type']??'')==='chemeqn' && !empty($q['verified']),'Skeleton equation not proven locally');
if (($q['type']??'')==='chemeqn') {
    foreach (['4Na + O2 -> 2Na2O','4Na+O₂→2Na₂O','1O2 + 4Na -> 2Na_2O','4 Na + 1 O2 -> 2 Na2O'] as $ok)
        holdCheck(holdScore($q,['qn0'=>$ok])===[1.],"Valid equation rejected: $ok");
    foreach (['','Na + O2 -> Na2O','8Na + 2O2 -> 4Na2O','2Na2O -> 4Na + O2','4Na + O2 -> Na2O','2Na + O2 -> 4Na2O',
        '4Na + O -> 2Na2O','4NA + O2 -> 2NA2O'] as $no)
        holdCheck(holdScore($q,['qn0'=>$no])===[0.],"Wrong equation earned credit: $no");
}
$q=holdRun($equation($skeleton,'Na + O₂ → Na₂O','2Na + O2 -> Na2O2'),static fn($p)=>null);
holdCheck(empty($q['verified']) && ($q['type']??'')==='essay','A key for another product was accepted');

$words="B.\n\nWrite and balance the following word equations.";
$iron=$equation($words,'iron + oxygen → iron(III) oxide','4Fe + 3O2 -> 2Fe2O3');
$q=holdRun($iron,"Skeleton first.\nFinal answer: 4Fe + 3O2 → 2Fe2O3");
holdCheck(($q['type']??'')==='chemeqn' && !empty($q['verified']),'Agreed word equation still manual');
if (($q['type']??'')==='chemeqn') {
    holdCheck(holdScore($q,['qn0'=>'3O2 + 4Fe -> 2Fe2O3'])===[1.],'Reordered reactants rejected');
    foreach (['','4Fe + 3O2 -> 2Fe3O2','2Fe2O3 -> 4Fe + 3O2','8Fe + 6O2 -> 4Fe2O3','Fe + O2 -> Fe2O3'] as $no)
        holdCheck(holdScore($q,['qn0'=>$no])===[0.],"Wrong word equation earned credit: $no");
}
$q=holdRun($iron,'Iron rusts to give 2Fe + O2 -> 2FeO.');
holdCheck(($q['type']??'')==='essay','Upgraded without the same equation from the reader');
foreach ([['4Fe + 3O2 -> Fe2O3'],['8Fe + 6O2 -> 4Fe2O3']] as [$key]) {
    $q=holdRun($equation($words,'iron + oxygen → iron(III) oxide',$key),"Final answer: $key");
    holdCheck(($q['type']??'')!=='chemeqn','Auto graded an unbalanced or unreduced key '.$key);
}
$q=holdRun($equation('Write the balanced equation and classify the reaction.','iron + oxygen → iron(III) oxide',
    '4Fe + 3O2 -> 2Fe2O3'),'4Fe + 3O2 -> 2Fe2O3');
holdCheck(($q['type']??'')!=='chemeqn','A second request was dropped');

// ---- Numbered coefficient markers are proven from the printed species.
$marked=static function (string $line,array $numbers) use ($base): array {
    $parts=$fields=[];
    foreach ($numbers as $i=>$n) {
        $parts[]=['type'=>'number','prompt'=>'Blank '.($i+1).' [blank]','points'=>round(1/count($numbers),2),
            'number'=>$n,'tolerance'=>'0'];
        $fields[]=['kind'=>'value','box'=>[]];
    }
    $parts[0]['points']=round(1-array_sum(array_column(array_slice($parts,1),'points')),2);
    return ['type'=>'multipart','prompt'=>"Balance the equations below:\n\n$line",'parts'=>$parts,
        'responseLayout'=>['fields'=>$fields,'owner'=>0,'figureBox'=>[]],
        'sourceWarning'=>_('No answer was supplied. Verify the prompt and add a key or use manual grading.')]+$base;
};
$line='[1] HCl + [2] CaCO₃ → [3] CaCl₂ + [4] H₂O + [5] CO₂';
$q=holdRun($marked($line,['2','1','1','1','1']),static fn($p)=>[]);
holdCheck(!empty($q['verified']) && !$calls,'Printed atom counts did not settle the coefficients');
if (!empty($q['verified'])) {
    $post=static fn(array $a)=>array_combine(['qn1000','qn1001','qn1002','qn1003','qn1004'],$a);
    holdCheck(holdScore($q,$post(['2','1','1','1','1']))===array_fill(0,5,1.),'Correct coefficients rejected');
    holdCheck(holdScore($q,$post(['1','2','2','2','2']))===array_fill(0,5,0.),'Swapped coefficients earned credit');
    holdCheck(holdScore($q,$post(['','','','','']))===array_fill(0,5,0.),'Blank coefficients earned credit');
}
foreach ([['1','1','1','1','1'],['4','2','2','2','2'],['2','1','1','1','2']] as $wrong) {
    $q=holdRun($marked($line,$wrong),static fn($p)=>$wrong);
    holdCheck(empty($q['verified']),'Readers overruled the atom count: '.implode(',',$wrong));
}
// A proven key on a flagged card must still reach the original page check.
$trace=['pages'=>[['page'=>1,'questions'=>[[]],'items'=>[['question_index'=>0,'status'=>'saved',
    'figure'=>'none','label'=>'1']]]]];
$flagged=$marked($line,['2','1','1','1','1']);
unset($flagged['sourceCheck'],$flagged['responseLayout']);
$q=holdRun($flagged,static fn($p)=>[]);
holdCheck(empty($q['verified']) && !empty($q['answerVerified']),'Flagged card skipped the page check');
holdCheck(count(stemStudioSourceGroups([$q],$trace)[1]??[])===1,'Proven coefficients never reach the page check');
$flagged['parts'][0]['number']='1';
holdCheck(!stemStudioSourceGroups([holdRun($flagged,['1','1','1','1','1'])],$trace),'Wrong coefficients reached the page check');
foreach (['[2] HCl + [1] CaCO₃ → [3] CaCl₂ + [4] H₂O + [5] CO₂','2 HCl + [2] CaCO₃ → [3] CaCl₂ + [4] H₂O + [5] CO₂'] as $odd)
    holdCheck(stemStudioMarkedCoefficients($marked($odd,['2','1','1','1','1']))===null,'Read a marker as a value: '.$odd);

// ---- A printed page locator for an answer key cannot block a proven equation.
$pointer=['type'=>'number','number'=>'18','tolerance'=>'0',
    'prompt'=>"Solve for the variable. Divide or multiply both sides. Answer key on page 2.\n\n\\(x ÷ 9 = 2\\)"]+$base;
unset($pointer['sourceCheck']);
$q=holdRun($pointer,'18');
holdCheck(!empty($q['answerVerified']) && !str_contains($q['prompt'],'Answer key') && $calls,'Key locator still blocks the equation');
holdCheck(empty(holdRun($pointer,'19')['answerVerified']),'Different reader verified the equation');
$q=holdRun(['number'=>'19']+$pointer,'18');
holdCheck(empty($q['answerVerified']),'Wrong equation key verified after removing the locator');

// ---- A lost or unreadable audit reply does not outrank exact arithmetic.
class HoldTerra {
    public static function run(array $items,$solver,string $review='agree'): array {
        global $reader,$verdict,$calls,$CFG;
        $reader=is_callable($solver)?$solver:static fn($p)=>$solver;
        $verdict=$review;
        $calls=[];
        $draft=['questions'=>$items];
        stemStudioAuditLocalAnswers($draft['questions'],[],static fn(callable $op)=>$op());
        return $draft['questions'];
    }
}
$sum=['type'=>'number','number'=>'4','tolerance'=>'0','prompt'=>"Find the quotient.\n(−28) ÷ (−7) = ___",
    'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]]+$base;
stemStudioUpdateVerification($sum);
holdCheck(!empty($sum['verified']),'Fixture is not locally proven');
$audit=static fn($solver,string $review='agree')=>HoldTerra::run([$sum],$solver,$review)[0];
holdCheck(!empty($audit(static fn($p)=>null)['verified']),'A missing reply demoted a page-checked card');
$unchecked=$sum;
unset($unchecked['sourceCheck']);
stemStudioUpdateVerification($unchecked);
holdCheck(empty(HoldTerra::run([$unchecked],static fn($p)=>null)[0]['verified']),
    'Arithmetic alone confirmed an unchecked transcription');
holdCheck(!empty($audit('(−28) ÷ (−7) = 4'."\n".'Final answer: 4')['verified']),'An agreeing reader held it');
holdCheck(!empty($audit('Both signs are negative so the result is positive.'."\n".'Final answer: 4')['verified']),
    'A matching final value held it');
foreach (['Final answer: -4','Final answer: 5','(−28) ÷ (−7) = -4','The quotient is negative four.'] as $other)
    holdCheck(empty($audit($other)['verified']),'Audit kept a key despite: '.$other);
foreach (['disagree','uncertain'] as $no)
    holdCheck(empty($audit('Final answer: 4',$no)['verified']),"Audit ignored a $no verdict");
$other=$sum;
$other['prompt']='What is the capital of France?';
holdCheck(empty(HoldTerra::run([['verified'=>true]+$other],static fn($p)=>null)[0]['verified']),
    'An unproven key survived a missing reply');

// ---- A whole page settled by atom counts still gets the second reading.
// Losing that reading must not undo the proof.
$CFG['GEN']+=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true,
    'stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
holdCheck(StemStudioWorksheetModels::terraPrimary(),'Audit path not reachable in this test');
$png=tempnam(sys_get_temp_dir(),'hold');
imagepng(imagecreatetruecolor(20,20),$png);
function holdPage(array $item,$solver,string $review='agree'): array {
    global $reader,$verdict,$calls,$png;
    $reader=is_callable($solver)?$solver:static fn($p)=>$solver;
    $verdict=$review;
    $calls=[];
    $draft=['title'=>'Synthetic','questions'=>[$item]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>$png]);
    return stemStudioNormalizeDraft($draft)['questions'][0];
}
$card=$marked($line,['2','1','1','1','1']);
unset($card['sourceWarning']);
[$good,$bad]=['2 HCl + CaCO₃ → CaCl₂ + H₂O + CO₂','HCl + CaCO₃ → CaCl₂ + H₂O + CO₂'];
foreach (['agreeing reader'=>["Final answer: $good",'agree'],
    'no reading'=>[static fn($p)=>null,'agree'],
    'same equation, comparison lost'=>["Final answer: $good",'drop']] as $case=>[$solver,$review]) {
    $q=holdPage($card,$solver,$review);
    holdCheck(!empty($q['verified']) && $calls,"$case demoted a proven card");
}
foreach (['disagreement'=>["Final answer: $good",'disagree'],
    'doubt'=>["Final answer: $good",'uncertain'],
    'declined'=>['','agree'],
    'other equation, comparison lost'=>["Final answer: $bad",'drop']] as $case=>[$solver,$review])
    holdCheck(empty(holdPage($card,$solver,$review)['verified']),"$case kept the card ready");
// A scored equation has no written key to compare, so no reading can move it.
$q=holdPage(['type'=>'essay','prompt'=>"Balance the following equations.\n\nNa + O₂ → Na₂O",
    'referenceKey'=>'4Na + O₂ → 2Na₂O']+$base,'');
holdCheck(!empty($q['verified']) && $q['type']==='chemeqn' && !$calls,'Proven equation card was not ready');
StemStudioWorksheetModels::$active=false;
unlink($png);

if ($failures) {
    foreach ($failures as $failure) echo "FAIL $failure\n";
    echo count($failures)." of $checks family hold checks failed\n";
    exit(1);
}
echo "$checks family hold checks passed\n";
