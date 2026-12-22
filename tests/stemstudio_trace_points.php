<?php
// Offline source trace, native compiler and one correct student field at a time.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function creditExpect(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new LogicException($why);
    ++$checks;
}

function creditTrace(array $questions): array {
    $items=[];
    foreach ($questions as $i=>$q)
        $items[]=['label'=>(string)($i+1),'status'=>'saved','question_index'=>$i,'figure'=>'none'];
    return ['pages'=>[['page'=>1,'warnings'=>[],'items'=>$items,'questions'=>$questions]]];
}
function creditRead(array $question): array {
    $trace=creditTrace([$question]);
    $before=json_encode($trace,JSON_THROW_ON_ERROR);
    $draft=stemStudioConvertTrace(__DIR__,$trace,'Synthetic');
    creditExpect(json_encode($trace,JSON_THROW_ON_ERROR)===$before,'The original trace must remain intact.');
    return $draft['questions'][0];
}
function creditGroup(array ...$parts): array {
    return ['stem'=>'Calculate each value.','kind'=>['Multipart'=>compact('parts')]];
}
function creditPart(int $n,$points=null): array {
    return ['stem'=>'Divide '.(2*$n).' by two.','kind'=>['Short'=>['sample'=>(string)$n]],'points'=>$points];
}
function creditReopen(array $item): array {
    $draft=json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    return $draft['questions'][0];
}
function creditScore(array $item,array $weights): void {
    global $DBH;
    $item=creditReopen($item);
    creditExpect(empty($item['sourcePointsReview']) && $item['points']==array_sum($weights) &&
        array_column($item['parts'],'points')===$weights,'Reopening changed the supplied weights or held a valid question.');
    $item['approved']=true;
    $compiled=stemStudioCompileQuestion($item,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    creditExpect(empty($student['errors']) && array_map('floatval',$student['weights'])===array_map('floatval',$weights),
        'The student view must use each field’s actual share.');
    $post=$_POST;
    try {
        foreach ($weights as $correct=>$points) {
            $_POST=[];
            foreach ($weights as $i=>$p) $_POST['qn'.(1000+$i)]=$i===$correct?(string)($i+1):'0';
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            creditExpect(empty($score['errors']) && array_sum($score['raw'])==1 && $score['raw'][$correct]==1 &&
                round($compiled['points']*array_sum($score['scores']),2)==$points,
                'An isolated correct response did not earn its assigned points.');
        }
    } finally {
        $_POST=$post;
    }
}

// Explicit one-point exercises must not gain another point for every split.
$drill="Balance these equations.\na) Fe + O2 → Fe2O3\nb) K + Br2 → KBr\nc) H2 + Cl2 → HCl";
$table="Time (s) | Height (m)\n0 | 0\n1 | 7\n2 | 11";
$plot="Graph the following data on the grid below and answer the questions. Show work.\n$table\n$table\n";
$short=['kind'=>['Short'=>['sample'=>'']]];
foreach ([null,1,1.0,5] as $points) {
    $row=['stem'=>$drill,'points'=>$points]+$short;
    $trace=creditTrace([$row]);
    stemStudioSplitReactionDrills($trace);
    $draft=stemStudioConvertTrace(__DIR__,$trace,'Reactions');
    creditExpect(array_column($draft['questions'],'points')===($points===null?[1,1,1]:[(int)$points]),
        'The reaction drill gained credit or an unweighted drill stopped splitting.');
    foreach ([0,1] as $index) {
        $rows=[['stem'=>$plot.'What is the height after one second?']+$short,
            ['stem'=>$plot.'What is the height after two seconds?']+$short];
        $rows[$index]['points']=$points;
        $trace=creditTrace($rows);
        stemStudioSplitSharedPlot($trace);
        $after=$trace['pages'][0]['questions'];
        creditExpect($points===null?count($after)===3:$after===$rows,
            'A graph split duplicated an explicit score or broke an unweighted graph.');
    }
}

$inferred=creditRead(creditGroup(creditPart(1,1),creditPart(2,4),creditPart(3,2)));
creditScore($inferred,[1,4,2]);
creditScore(creditRead(creditGroup(creditGroup(creditPart(1,.1),creditPart(2,.65)),creditPart(3,.25))),[.1,.65,.25]);
creditScore(creditRead(creditGroup(creditPart(1,.01),creditPart(2,.99))+['points'=>1]),[.01,.99]);
$inferred['approved']=true;
$inferred['points']=4;
foreach ([1,1,2] as $i=>$p) $inferred['parts'][$i]['points']=$p;
creditScore($inferred,[1,1,2]);

// Neither a page audit nor a later key check validates a disputed score.
foreach ([
    creditPart(1,1.5),creditPart(1,0),creditPart(1,9999),creditPart(1,['invalid']),
    creditGroup(creditPart(1,2),creditPart(2,1))+['points'=>1],
    creditGroup(creditPart(1,2),creditPart(2)),
    creditGroup(creditPart(1,.2),creditPart(2,.3)),
    creditGroup(creditPart(1,.001),creditPart(2,.999)),
    creditGroup(creditPart(1,9998),creditPart(2,1)),
    creditGroup(creditGroup(creditPart(1),creditPart(2))+['points'=>.01],creditPart(3,.99)),
    creditGroup(creditGroup(creditPart(1,1),creditPart(2,3))+['points'=>2],creditPart(3,1)),
    creditGroup(creditGroup(creditPart(1,1),creditPart(2)),creditPart(3))
] as $source) {
    $item=creditRead($source);
    $item['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('f',64)];
    stemStudioRecordCheck($item,'blind');
    $item=creditReopen($item);
    creditExpect(!empty($item['sourcePointsReview']) && str_contains($item['sourceWarning']??'','points') &&
        empty($item['verified']) && isset(stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0]['error']),
        'An invalid or incomplete source allocation escaped review.');
    $item['approved']=true;
    creditExpect(!empty(stemStudioCompileQuestion($item,true)['points']),'The held allocation cannot be repaired.');
}

$choice=['stem'=>'Which is even?','points'=>.5,'kind'=>['Mc'=>['answers'=>[['text'=>'3'],['text'=>'4']]]]];
$draft=['questions'=>[creditRead($choice)]];
$draft['questions'][0]['referenceKey']='4';
stemStudioRestoreChoices($draft,creditTrace([$choice]));
$restored=$draft['questions'][0];
creditExpect($restored['type']==='choices' && $restored['correct']==='4' &&
    !empty($restored['sourcePointsReview']) && !stemStudioSourceReady($restored),
    'Restoring a choice eliminated the original credit dispute.');

$long=[];
foreach (range(1,13) as $i) {
    $part=creditPart($i,$i);
    $part['stem'].=' '.str_repeat('Context ',22);
    $long[]=$part;
}
$packed=creditRead(creditGroup(...$long));
creditExpect(!empty($packed['sourcePointsReview']) && $packed['points']===91 &&
    array_column($packed['parts'],'points')===[3,7,11,15,19,23,13],
    'A grouped written fallback must retain the combined shares and require review.');
$unweighted=array_map(static fn($part)=>array_diff_key($part,['points'=>true]),$long);
$packed=creditRead(creditGroup(...$unweighted));
creditExpect(empty($packed['sourcePointsReview']) && $packed['points']===1 &&
    array_column($packed['parts'],'points')===[.15,.15,.14,.14,.14,.14,.14],
    'A plain written fallback must retain the original distribution.');
echo "$checks trace credit checks passed.\n";
