<?php
// Synthetic printed sentences and private keys. No model calls or real worksheet content.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function proseCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function proseRoundTrip(array $input,array $answers,array $shares): array {
    global $DBH;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $q=$draft['questions'][0];
    proseCheck($q['type']==='multipart' && array_column($q['parts'],'blankanswer')===$answers,
        'Expose an independent field for each term in reading order');
    foreach (['prompt','title','points','referenceKey','sourcePage','sourceLabel'] as $field)
        proseCheck($q[$field]===$input[$field],'Preserve '.$field);
    proseCheck(array_column($q['parts'],'points')===$shares,'Divide the exact point total in cents');
    proseCheck(!isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
        empty($q['approved']) && !$q['verified'] && !$q['answerVerified'] && $q['verification']==='',
        'A whole-essay check cannot approve the split');
    proseCheck(str_starts_with($q['sourceWarning'],'Keep my note.') && str_contains($q['sourceWarning'],'reading order') &&
        !str_contains($q['sourceWarning'],'share one response field'),'Keep earlier warnings and retire obsolete advice');
    proseCheck(stemStudioRecoverWorksheetFields($draft)===$draft,'Repeated field recovery is stable');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    proseCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Approval still required after a reload');
    $q=$saved['questions'][0];
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    proseCheck(empty($render['errors']) && !isset($render['jsparams']['ans']) &&
        count($render['weights'])===count($answers),'Native preview renders one field per term without the key');
    $fields=[];
    foreach ($answers as $i=>$answer) {
        $name='qn'.(1000+$i);
        proseCheck($q['parts'][$i]['prompt']==='Blank '.($i+1).' ___' &&
            substr_count($render['html'],'id="'.$name.'"')===1 &&
            !str_contains($render['html'],$answer) && abs($render['weights'][$i]-$shares[$i])<1e-8,
            'Correct native field, private answer and point allocation');
        $fields[$name]=$answer;
    }
    proseCheck(stemStudioCheckScoring($DBH,$q,$compiled)===count($answers),'All correct and all blank submissions');
    $previous=$_POST;
    try {
        foreach ($fields as $name=>$answer) {
            $_POST=$fields;
            $_POST[$name]='incorrect';
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            $index=(int)substr($name,2)-1000;
            proseCheck(empty($score['errors']) && (float)$score['raw'][$index]===0.0 &&
                array_sum($score['raw'])==count($answers)-1,'One wrong answer affects only its own grade');
        }
    } finally {
        $_POST=$previous;
    }
    return $q;
}

$old='Several worksheet blanks share one response field. Check which answers earn credit and split the field or approve it as written.';
$base=['type'=>'essay','title'=>'Synthetic reading','points'=>1,'worksheetImport'=>true,
    'sourcePage'=>1,'sourceLabel'=>'Synthetic · Page 1','sourceWarning'=>'Keep my note. '.$old,
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
    'prompt'=>"Fill in the blanks to complete the definition\nof a weather term.\n\nA drizzle, or ___ rain, falls in tiny ___.",
    'referenceKey'=>'light; droplets'];
stemStudioRecordCheck($base,'blind');
$two=proseRoundTrip($base,['light','droplets'],[0.5,0.5]);
$three=['prompt'=>"Directions: Fill in the blanks.\r\n\r\nA stream carries ____ through a valley into a [blank]\r\nthat drains to the ___.",
    'referenceKey'=>'loose sediment; lake; ocean']+$base;
proseRoundTrip($three,['loose sediment','lake','ocean'],[0.34,0.33,0.33]);
proseRoundTrip(['points'=>5]+$three,['loose sediment','lake','ocean'],[1.67,1.67,1.66]);
// A teacher may change a share and add an accepted spelling without recovery rebalancing it.
$two['parts'][0]['blankalt1']='gentle';
$two['parts'][0]['points']=0.25;
$two['parts'][1]['points']=0.75;
$approved=['questions'=>[$two]];
proseCheck(stemStudioRecoverWorksheetFields($approved)===$approved,'Preserve approved teacher edits');
$compiled=stemStudioCompileQuestion($two,true);
$preview=stemStudioRender($DBH,$compiled,7,true,false);
proseCheck($preview['weights']==[0.25,0.75],'Teacher-selected weights reach the native preview');
$previous=$_POST;
try {
    $_POST=['qn1000'=>'gentle','qn1001'=>'droplets'];
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    proseCheck(empty($score['errors']) && array_sum($score['raw'])==2,'Teacher alternate answer earns credit');
} finally {
    $_POST=$previous;
}

foreach ([
    ['approved'=>true],['worksheetImport'=>false],['type'=>'string'],['diagram'=>null],['diagram'=>['id'=>'abc']],
    ['pin'=>['x'=>2]],['parts'=>[]],['variants'=>'a,1'],['rubric'=>'Reasoning'],['hintNotes'=>'Teacher edit'],
    ['table'=>[]],['tableCells'=>[]],['bestOf'=>1],['qid'=>12],['figure'=>'wave'],['correct2'=>'a'],
    ['points'=>1.5],['points'=>0],['points'=>9999],['prompt'=>null],['referenceKey'=>null],
    ['sourceWarning'=>str_repeat('é',500)],
    ['referenceKey'=>'light'],['referenceKey'=>'light; droplets; rain'],['referenceKey'=>'light;'],
    ['referenceKey'=>'light;;droplets'],['referenceKey'=>'light; LIGHT'],['referenceKey'=>'a) light; b) droplets'],
    ['referenceKey'=>'light or gentle; droplets'],['referenceKey'=>'light; accept droplets'],
    ['referenceKey'=>'light; ___'],['referenceKey'=>'light; unknown'],['referenceKey'=>"light; droplets\nCheck units"],
    ['referenceKey'=>'light; <b>droplets</b>'],['referenceKey'=>'light; '.str_repeat('x',81)],
    ['prompt'=>'Fill in the blanks. A ___ B ___.'],['prompt'=>'Fill in the blanks. Pick ___ or ___.'],
    ['prompt'=>'Fill in the blanks. Rain is ___ and ___.'],['prompt'=>'Fill in the blanks. Rain ___ + wind ___.'],
    ['prompt'=>'Fill in the blanks. The ___ish clouds produce ___.'],['prompt'=>'Fill in the blanks. Cold ___ | warm ___.'],
    ['prompt'=>'Fill in the blanks. Answer ___ for two points and give ___.'],
    ['prompt'=>'Fill in the blanks to complete two of three statements. Wind carries ___ toward ___.'],
    ['prompt'=>'Fill in the blanks. First ___ falls. Then ___ forms.'],
    ['prompt'=>'Use the word bank. A drizzle is ___ rain with tiny ___.'],
    ['prompt'=>'Fill in the blanks. A '.str_repeat('cloud ___ ',13).'forms.',
        'referenceKey'=>implode(';',range('a','m'))]
] as $patch) {
    $input=$original=$patch+$base;
    proseCheck(!stemStudioRecoverProseBlanks($input) && $input===$original,
        'Decline ambiguous or protected input without changes: '.json_encode($patch));
}
echo "$checks prose blank recovery, review and native grading checks passed\n";
