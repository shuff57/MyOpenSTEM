<?php
// Synthetic transcriptions only. Exercise the source layout, preallocation,
// sealed field checks, teacher fallback, student HTML and actual grading.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function markerCheck(bool $ok,string $why): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($why);
}
function markerLayout(string $prompt,array $kinds,array $parts=[]): ?array {
    $q=['worksheetImport'=>true,'type'=>'essay','points'=>count($kinds),
        'prompt'=>trim($prompt."\n".implode("\n",$parts))];
    $row=['parts'=>$parts,'responses'=>array_map(fn($kind)=>['kind'=>$kind,'box'=>[]],$kinds),
        'kind'=>'none','owner'=>0,'box'=>[]];
    return stemStudioInventoryLayout($q,$row,$prompt)?$q:null;
}
function markerOpen(array $q): array {
    $d=['questions'=>[$q]];
    stemStudioPlanWorksheet($d);
    return stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($d))['questions'][0];
}
function markerRender(array $q): string {
    global $DBH;
    $view=stemStudioRender($DBH,stemStudioCompileQuestion($q,true),7,true,false);
    markerCheck(empty($view['errors']),'Rendering failed');
    return html_entity_decode($view['html'],ENT_QUOTES,'UTF-8');
}
function markerScore(array $q,array $post): array {
    global $DBH;
    return array_column(stemStudioTrial($DBH,$q,$post,true)['parts'],'credit');
}
$symbol='The symbol "___" is the placeholder on the screen. How many underscores does it contain?';
$story='Read the sentence “The sample was ___ before heating.” Count the words before the placeholder.';
$code='The code ‘[blank]’ means not recorded. The observed colors are blue, green, blue. Name the most frequent color.';
foreach ([
    [$symbol,'___','How many','value','3'],
    [$story,'___','Count the words','value','3'],
    ['Log code “___” means the instrument is off. Readings are 4, 7, 8. How many readings are there?','___','How many','value','3'],
    ["2. Study the phrase “Δ __ β.”\r\nCount the words before the gap.",'__','Count the words','value','1'],
    [$code,'[blank]','Name the most','label','blue']
] as [$prompt,$literal,$instruction,$kind,$answer]) {
    foreach (['',' ___',' [blank]'] as $space) {
        $text=$prompt.$space;
        $q=markerLayout($text,[$kind]);
        markerCheck($q && count(stemStudioResponsePlan($q))===1,'Incorrect slot count: '.$text);
        stemStudioApplySingleResponse($q,$kind==='label'?'label':'number',$answer);
        markerCheck($q['type']===($kind==='label'?'string':'number') &&
            $q['prompt']===($kind==='label'?$prompt.' ___':$text),'Prompt/key changed: '.$text);
        markerCheck(!stemStudioMergedTypedPrompt($q) && !stemStudioMergedResponseBlanks($q) &&
            (stemStudioCheckableFields($q)[1]['answer']??null)===$answer,'Field not checkable: '.$text);
        markerCheck(empty($q['verified']),'Layout alone approved a key');
        stemStudioRecordCheck($q,'fields');
        $q=markerOpen($q);
        markerCheck(!empty($q['verified']) && empty($q['approved']),'Valid checked field lost its verification: '.$text);
        $html=markerRender($q);
        markerCheck(substr_count($html,'<input')===1 && substr_count($html,$literal)===1 &&
            strpos($html,$literal)<strpos($html,$instruction) && strpos($html,$instruction)<strpos($html,'name="qn0"'),
            'The input replaced the reference: '.$text);
        markerCheck(markerScore($q,['qn0'=>$answer])===[1.0] && markerScore($q,['qn0'=>'9'])===[0.0] &&
            markerScore($q,['qn0'=>''])===[0.0],'Changed response credit: '.$text);
    }
}

// Two correctly separated graded fields may each start with a reference.
$q=markerLayout('Use the printed examples.',['value','label'],['a) '.$story.' ___','b) '.$code.' __']);
markerCheck($q!==null,'Quoted text blocked a correct multipart task');
stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>2,'type'=>'label','answer'=>'blue'],['field'=>1,'type'=>'number','answer'=>'3']
]],stemStudioPendingFields($q));
markerCheck(array_column(stemStudioCheckableFields($q)??[],'answer')===['3','blue'],'Mixed labels changed owners');
stemStudioRecordCheck($q,'fields');
$q=markerOpen($q);
$html=markerRender($q);
markerCheck(preg_match('/The sample was ___.*?Count the words.*?name="qn1000".*?\[blank\].*?Name the most.*?name="qn1001"/su',$html) &&
    markerScore($q,['qn1000'=>'3','qn1001'=>'green'])===[1.0,0.0] &&
    markerScore($q,['qn1000'=>'0','qn1001'=>'blue'])===[0.0,1.0],'Two fields shared marks or moved');

// An alternate reader can produce a positional answer vector. Never compact
// the supplied list, count a quote as a second field or silently discard keys.
foreach ([$symbol,$story] as $prompt) {
    $text=$prompt.' ___';
    $blank=['Blank'=>['accept'=>[['3']]]];
    markerCheck(stemStudioTraceFieldCount($text,$blank)===1,'Reference inflated the field budget');
    $q=markerOpen(stemStudioConvertKind($text,$blank,2)+['worksheetImport'=>true]);
    markerCheck($q['type']==='string' && $q['prompt']===$text && $q['blankanswer']==='3' && empty($q['approved']),
        'A single answer was split or prematurely approved');
    $q['approved']=true;
    markerCheck(substr_count(markerRender($q),'___')===1 && markerScore($q,['qn0'=>'3'])===[1.0],
        'Teacher could not use the original answer');
    $bad=markerOpen(stemStudioConvertKind($text,['Blank'=>['accept'=>[[],['3']]]],2)+['worksheetImport'=>true]);
    markerCheck($bad['type']==='essay' && $bad['prompt']===$text && str_contains($bad['referenceKey'],'2 · 3') &&
        !empty($bad['sourceWarning']) && empty($bad['verified']),'A mismatched list invented an extra graded response');
}
foreach ([
    'Fill in the story: “The sample reached ___ °C.”',
    'Read the sentence “Water freezes at ___ °C.” Complete it.',
    'The symbol "___" is the chemical symbol for iron. Which element does it identify?',
    'Read the sentence “The answer is ___.” Count the words and fill in the blank.',
    'An example with “___”',
    'Read the sentence “The sample was ___ before heating." Count the words.',
] as $text) {
    $pieces=quickWorksheetNumberPieces($text);
    markerCheck($pieces!==null && implode('___',$pieces)===$text,'A genuine quoted input was skipped: '.$text);
    markerCheck(markerLayout($text.' Another value ___',['value'])===null,'A second input vanished: '.$text);
}
$table="The code “___” means not recorded. Count the readings.\nRun | Distance\nA | 5\nB | ___";
markerCheck(stemStudioWorksheetLiteralText($table)===$table &&
    markerLayout($table,['value','value'],['a) Sum ___','b) Count ___'])===null,'Missing data was silently inferred');
markerCheck(markerLayout($story.' ___ plus ___',['value'])===null,'Two real fields merged after the reference');
markerCheck(markerLayout('The code “___” means not recorded. [blank]',['value'])===null,
    'A marker alone was counted as a second request');
markerCheck(markerLayout('The code “___” means not recorded. Day two was ___ . How many readings were missing?',['value'])===null,
    'An unquoted observation was interpreted as the response');
markerCheck(markerLayout('The symbol “___” is the placeholder for ___. What symbol would fit?',['value'])===null,
    'A gap inside the definition was treated as the answer');
$q=markerLayout('Fill in the story: “The temperature reached ___ °C.”',['value']);
stemStudioApplySingleResponse($q,'number','0');
$q['approved']=true;
markerCheck(preg_match('/reached <span><input[^>]+name="qn0".*?<\/span> °C/u',markerRender($q)) &&
    markerScore($q,['qn0'=>'0'])===[1.0] && markerScore($q,['qn0'=>'8'])===[0.0],
    'The genuine quoted writing space lost its native input');
echo "$checks quoted marker checks passed\n";
