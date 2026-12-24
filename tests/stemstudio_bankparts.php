<?php
// Synthetic word-bank layouts exercise the cached import and native scorer offline.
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
function bankCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function bankRoundTrip(array $input,string $intro,array $expected): array {
    global $DBH;
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    $q=$draft['questions'][0];
    bankCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeated recovery must be stable');
    bankCheck($q['type']==='multipart' && $q['prompt']===$intro && $input['diagram']===$q['diagram'] &&
        $input['referenceKey']===$q['referenceKey'] && $q['sourcePage']===$input['sourcePage'],
        'Preserve the context, shared illustration, source and original teacher key');
    $count=count($expected);
    bankCheck(array_column($q['parts'],'blankanswer','prompt')===$expected && count($q['parts'])===$count,
        'Match each field by letter, and complete only the missing part of the cell type');
    bankCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
        !isset($q['answerCheck']) && !isset($q['sourceCheck']) && str_contains($q['sourceWarning'],'diagram'),
        'Remove stale checks and require alignment review');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    bankCheck(isset(stemStudioCheckDraft($DBH,$saved,true)[0]['error']),'Assignment requires approval after reload');
    $q=$saved['questions'][0];
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    bankCheck(empty($render['errors']) && substr_count($render['html'],'cell-diagram.png')===1 &&
        !isset($render['jsparams']['ans']) && !str_contains($render['html'],'A. '.$q['parts'][1]['blankanswer']),
        'Render one image and keep the teacher mapping private');
    bankCheck(count($render['weights'])===$count && abs(array_sum($render['weights'])-$input['points'])<1e-8 &&
        max($render['weights'])-min($render['weights'])<.010001 && min($render['weights'])>0,
        'Preserve the point total with positive shares rounded to cents');
    bankCheck(stemStudioCheckScoring($DBH,$q,$compiled)===$count,'All correct and all blank responses');
    $fields=[];
    foreach (array_values($expected) as $i=>$answer) {
        $field='qn'.(1000+$i);
        bankCheck(substr_count($render['html'],'id="'.$field.'"')===1,'One native field per blank');
        $fields[$field]=$answer;
    }
    $previous=$_POST;
    try {
        $_POST=$fields;
        $_POST['qn1001']=$fields['qn1000'];
        $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        bankCheck(empty($score['errors']) && (float)$score['raw'][1]===0.0 &&
            array_sum($score['raw'])==$count-1,'A wrong answer loses only its own credit');
    } finally {
        $_POST=$previous;
    }
    return $q;
}

$intro="Use the word bank to label the cell.\nWord Bank:\nVesicle  Nuclear envelope  Ribosome\n".
    "Lysosome  Chromatin  Centrosome  Golgi apparatus\nAnimal  Plant";
$base=['title'=>'Synthetic diagram','type'=>'essay','points'=>1,'sourcePage'=>2,'worksheetImport'=>true,
    'diagram'=>['id'=>'cell-diagram','alt'=>'Substitute illustration for a layout test'],
    'prompt'=>$intro."\n\n___ Cell\nA. ___\nB. ___\nC. ___\nD. ___\nE. ___\nF. ___\nG. ___",
    'referenceKey'=>"Animal Cell\nD. Golgi apparatus\nB. Vesicle\nF. Nuclear envelope\nG. Chromatin\n".
        "C. Centrosome\nA. Ribosome\nE. Lysosome",
    'sourceWarning'=>'Earlier warning.','sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
stemStudioRecordCheck($base,'blind');
bankCheck(stemStudioVerification($base)===null,'A single solution check cannot certify a merged response');
$recovered=bankRoundTrip($base,$intro,['___ Cell'=>'Animal','A. ___'=>'Ribosome','B. ___'=>'Vesicle',
    'C. ___'=>'Centrosome','D. ___'=>'Golgi apparatus','E. ___'=>'Lysosome','F. ___'=>'Nuclear envelope','G. ___'=>'Chromatin']);
bankCheck(str_starts_with($recovered['sourceWarning'],'Earlier warning.'),'Retain earlier warnings');
$simple="Directions: Using the word bank provided,\ncorrectly label the diagram.\nWord Bank\nPetal, Sepal, Root";
bankRoundTrip(['points'=>5,'prompt'=>str_replace("\n","\r\n",$simple."\nA) ____\nB) [blank]\nC) ___"),
    'referenceKey'=>"B) Petal\nC) Sepal\nA) Root"]+$base,$simple,['A) ___'=>'Root','B) ___'=>'Petal','C) ___'=>'Sepal']);

foreach ([
    ['worksheetImport'=>false],['type'=>'string'],['approved'=>true],['parts'=>[['type'=>'essay']]],
    ['pin'=>['x'=>12,'y'=>8]],['diagram'=>null],['diagram'=>['id'=>'x','source'=>'geometry-diagram']],
    ['rubric'=>'Correct | 1'],['variants'=>'a,1'],['points'=>0],['points'=>2.5],['correct'=>'A'],
    ['referenceKey'=>null],['referenceKey'=>str_replace('A. Ribosome','B. Ribosome',$base['referenceKey'])],
    ['referenceKey'=>str_replace('A. Ribosome','A. Vesicle',$base['referenceKey'])],
    ['referenceKey'=>str_replace('E. Lysosome','E. Missing',$base['referenceKey'])],
    ['referenceKey'=>str_replace('Animal Cell','Unknown Cell',$base['referenceKey'])],
    ['referenceKey'=>$base['referenceKey']."\nH. Extra"],
    ['prompt'=>str_replace('D. ___','H. ___',$base['prompt'])],
    ['prompt'=>str_replace('Vesicle  Nuclear','Vesicle Nuclear',$base['prompt'])],
    ['prompt'=>str_replace('Animal  Plant','Animal  Animal',$base['prompt'])],
    ['prompt'=>str_replace('___ Cell','___ Cell  ___',$base['prompt'])],
    ['prompt'=>str_replace('label the cell.','label the cell. Choose any two.',$base['prompt'])],
    ['prompt'=>$base['prompt']."\nWrite a sentence."],
] as $change) {
    $item=$before=$change+$base;
    bankCheck(!stemStudioRecoverBankParts($item) && $item===$before,'Decline ambiguous or already configured fields');
}
$missing=['referenceKey'=>'Animal Cell']+$base;
bankCheck(stemStudioBankPartsNeedsReview($missing) && stemStudioVerification($missing)===null,
    'A missing key must not release a merged essay');
bankCheck(!stemStudioBankPartsNeedsReview(['prompt'=>"Word Bank\nA. ___\nB. ___"]+$base),
    'Leave unrelated essays alone');
echo "$checks word-bank field recovery checks passed\n";
