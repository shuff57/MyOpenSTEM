<?php
// Synthetic row values only. No model requests.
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
function densityCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
$intro="Density of water = 1 g/cm³. Show your formula and units. Round answers to the tenths place.";
$header="Formula | Mass | Volume | Density | Sink? | Float?";
$rows=["___ | 9.8 g | 10 cm³ | ___ | ___ | ___","___ | 30 g | ___ | 0.4 g/cm³ | ___ | ___",
    "___ | ___ | 8 cm³ | 7 g/cm³ | ___ | ___"];
$key="D = m/V\n1.0 g/cm³\n\nX\nV = m/D\n75.0 cm³\n\nX\nm = D × V\n56.0 g\nX";
$text=$intro."\n".$header."\n".implode("\n",$rows);
$base=['title'=>'Buoyancy','type'=>'essay','worksheetImport'=>true,'points'=>1,'prompt'=>$text,
    'referenceKey'=>$key,'sourcePage'=>7,'sourceWarning'=>'Check drawing.',
    'diagram'=>['id'=>'block-diagram','alt'=>'Sample block'],'sourceCheck'=>['version'=>1]];
stemStudioRecordCheck($base,'blind');
densityCheck(stemStudioVerification($base)===null,'A single check cannot verify alignment');
$draft=stemStudioRecoverWorksheetFields(['questions'=>[$base]]);
densityCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeat reads are stable');
$draft=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
$q=$draft['questions'][0];
densityCheck($q['type']==='multipart' && $q['referenceKey']===$key && str_starts_with($q['prompt'],$intro) &&
    $q['diagram']===$base['diagram'] && $q['sourcePage']===7,'Keep shared instructions, diagram, page and private original');
densityCheck(array_column($q['parts'],'referenceKey')===["D = m/V\n1.0 g/cm³\nFloat","V = m/D\n75.0 cm³\nFloat","m = D × V\n56.0 g\nSink"],
    'Match each formula and measurement, using unrounded density for buoyancy');
densityCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) && !isset($q['answerCheck']) &&
    !isset($q['sourceCheck']) && str_starts_with($q['sourceWarning'],'Check drawing.') &&
    isset(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),'Require approval after reload');
$rechecked=$q;
$rechecked['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
stemStudioRecordCheck($rechecked,'blind');
densityCheck(!stemStudioVerifiedArithmetic($rechecked),'Even a fresh whole-table seal cannot approve the row weights');
densityCheck(count(stemStudioDraftRubricOverrides($q,true)['parts'])===3,'Each written field has its own editable rubric');
$q['approved']=true;
$compiled=stemStudioCompileQuestion($q,true);
$render=stemStudioRender($DBH,$compiled,7,true,false);
densityCheck(empty($render['errors']) && substr_count($render['html'],'block-diagram.png')===1 &&
    substr_count($render['html'],'<textarea')===3 && !str_contains($render['html'],'75.0') &&
    !str_contains($render['html'],'56.0') && !isset($render['jsparams']['ans']),'Three private-keyed written fields, one illustration');
densityCheck(count($render['weights'])===3 && abs(array_sum($render['weights'])-1)<1e-8 &&
    max($render['weights'])-min($render['weights'])<.010001,'Distribute cents while preserving the total');
$large=['prompt'=>str_replace("\n","\r\n",$text.str_repeat("\n".implode("\n",$rows),3)),
    'referenceKey'=>str_replace("\n","\r\n",str_repeat($key."\n\n",4))]+$base;
densityCheck(stemStudioRecoverDensity($large) && count($large['parts'])===12,'Accept twelve complete rows and CRLF');
$paper=['prompt'=>"Place an X in the column if the substance will sink or float in water.\n".$text]+$base;
densityCheck(stemStudioRecoverDensity($paper) && !str_contains($paper['prompt'],'Place an X') &&
    str_contains($paper['prompt'],'either Sink or Float') && str_contains($paper['prompt'],$intro),
    'Replace the paper mark with an explicit written response without dropping the lesson');
foreach ([
    ['referenceKey'=>null],['referenceKey'=>str_replace('75.0','75.1',$key)],
    ['referenceKey'=>str_replace('m/D','D/m',$key)],['referenceKey'=>str_replace('56.0 g','56.0 cm³',$key)],
    ['referenceKey'=>str_replace("\n\nX","\nX\n",$key)],['referenceKey'=>str_replace("\n\n","\n",$key)],
    ['referenceKey'=>$key."\nX"],['prompt'=>str_replace('9.8 g','10 g',$text)],
    ['prompt'=>str_replace('9.8 g','___',$text)],['prompt'=>str_replace('10 cm³','10 mL',$text)],
    ['prompt'=>str_replace('Sink? | Float?','Float? | Sink?',$text)],['prompt'=>"Choose two.\n".$text],
    ['prompt'=>"Use the rounded density to decide whether it sinks.\n".$text],
    ['prompt'=>"Answer only the first row.\n".$text],['prompt'=>"Complete the first two.\n".$text],
    ['prompt'=>"After rounding, decide whether the sample sinks.\n".$text],
    ['prompt'=>"Answer any two rows.\n".$text],['prompt'=>"Explain the motion.\n".$text],
    ['prompt'=>$text."\nExplain."],['prompt'=>str_replace('tenths','hundredths',$text)],
    ['prompt'=>str_replace('= 1 g','= 2 g',$text)],['prompt'=>$text.str_repeat("\n".$rows[0],10)],
] as $changes) {
    $input=$changes+$base;
    $out=stemStudioRecoverWorksheetFields(['questions'=>[$input]])['questions'][0];
    densityCheck($out['type']==='essay' && $out['prompt']===$input['prompt'] && $out['referenceKey']===$input['referenceKey'] &&
        !$out['verified'] && !$out['answerVerified'] &&
        str_contains(stemStudioCheckDraft($DBH,['questions'=>[$out]],true)[0]['error']??'','approve') &&
        str_contains($out['sourceWarning'],'still one response') &&
        !stemStudioRecoverDensity($out) && substr_count($out['sourceWarning'],'still one response')===1,
        'Ambiguous or unsupported grid retains its original text, key and one warning');
}
foreach ([['approved'=>true],['worksheetImport'=>false],['parts'=>[['type'=>'essay']]],
    ['rubric'=>'Show work | 1'],['bestOf'=>2],['variants'=>'a,1'],['pin'=>['x'=>45,'y'=>50]]] as $changes) {
    $input=$changes+$base;
    densityCheck(!stemStudioRecoverDensity($input) && $input===$changes+$base,'Leave existing grading choices untouched');
}
echo "Density recovery passed $checks checks.\n";
