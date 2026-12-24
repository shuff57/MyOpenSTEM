<?php
// Split only a confirmed list of written tasks and exercise actual native answer fields.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('t',32)];
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;
function mergedCheck(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    ++$checks;
}
function mergedExample(array $input,int $count,string $intro,string $private): array {
    global $DBH;
    stemStudioRecordCheck($input,'blind');
    mergedCheck(!empty($input['verified']) && isset($input['answerSeal']),'Fixture must have a prior check');
    $draft=stemStudioFinishTables(['title'=>'Paper','questions'=>[$input]]);
    mergedCheck($draft===stemStudioFinishTables($draft),'Do not change the draft a second time');
    $q=$draft['questions'][0];
    mergedCheck($q['type']==='multipart' && count($q['parts'])===$count,'One field per printed task');
    mergedCheck($q['prompt']===$intro && $input['prompt']===$q['prompt']."\n".implode("\n",array_column($q['parts'],'prompt')),
        'All original instructions and labels');
    mergedCheck($q['referenceKey']===$input['referenceKey'] &&
        $q['referenceKey']===implode("\n",array_column($q['parts'],'referenceKey')),'All teacher references exactly once per part');
    mergedCheck($q['sourcePage']===$input['sourcePage'] && $q['title']===$input['title'] &&
        ($q['diagram']??null)===($input['diagram']??null),'Shared illustration and source');
    mergedCheck(!$q['verified'] && !$q['answerVerified'] && empty($q['approved']) && $q['verification']==='' &&
        !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
        str_contains($q['sourceWarning'],'point value'),'Do not carry forward an earlier approval');
    $normalized=stemStudioNormalizeDraft(json_decode(json_encode($draft),true));
    mergedCheck(!$normalized['questions'][0]['verified'] && isset(stemStudioCheckDraft($DBH,$normalized,true)[0]['error']),
        'Reload and assignment require manual review');
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,7,true,false);
    mergedCheck(empty($render['errors']) && stemStudioWrittenParts($render)===range(0,$count-1),'Native written response boxes');
    mergedCheck($compiled['points']===$input['points'] && count($render['weights'])===$count &&
        abs(array_sum($render['weights'])-$input['points'])<1e-8 &&
        min($render['weights'])>0 && max($render['weights'])-min($render['weights'])<=.010001,
        'Preserve the point total with an even split to the cent');
    mergedCheck(!str_contains(json_encode($render),$private) && !str_contains(json_encode($compiled),$private),
        'Student version contains no teacher references');
    if (isset($q['diagram'])) mergedCheck(substr_count($render['html'],'cell-diagram.png')===1,'Shared image shown once');
    return $q;
}
$base=['type'=>'essay','points'=>1,'parts'=>null,'worksheetImport'=>true,'title'=>'Page 1 · 7','sourcePage'=>1];
$heading="Directions: Answer the questions with the proper information using your notes, book, and the\nperiodic table.\n\nGive me an atom with the following characteristics.";
$chemistry=$base+['prompt'=>$heading."\na. Halogen\nc. Alkali metal\nd. Boron\ne. Noble gas\nf. Transition metal\ng. Metalloid\nh. Nonmetal",
    'referenceKey'=>"a. Chlorine (Cl)\nc. Sodium (Na)\nd. Boron (B)\ne. Neon (Ne)\nf. Iron (Fe)\ng. Silicon (Si)\nh. Oxygen (O)"];
$parts=mergedExample($chemistry,7,$heading,'Chlorine');
mergedCheck($parts['parts'][2]['prompt']==='d. Boron' && $parts['parts'][2]['referenceKey']==='d. Boron (B)' &&
    $parts['parts'][2]['type']==='essay' && str_contains($parts['sourceWarning'],'wording of d.'),
    'A repeated sample answer stays written and requires explicit review');
mergedCheck($parts['parts'][1]['prompt']==='c. Alkali metal' && str_contains($parts['sourceWarning'],'skip a letter') &&
    str_contains($parts['sourceWarning'],'other valid examples'),'Preserve gaps and call out sample keys');

$setup='A free body diagram representing an 15 kg object being pulled across a table at a constant speed';
$physics=$base+['prompt'=>$setup."\n(A) What is the net force acting on the object?\n(B) Is it accelerating? Explain.\n(C) What is its weight?\n(D) What is the normal force?\n(E) What is the friction force?",
    'referenceKey'=>"(A) 0 N.\n(B) No; its velocity is constant.\n(C) Weight = mg = 15 kg × 9.8 m/s² = 147 N downward.\n(D) Normal force = 147 N upward.\n(E) Friction force = 63 N to the left.",
    'diagram'=>['id'=>'cell-diagram','alt'=>'Source illustration'],'sourceWarning'=>'Check the diagram.',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$parts=mergedExample($physics,5,$setup,'147 N');
mergedCheck(str_starts_with($parts['sourceWarning'],'Check the diagram.') &&
    !str_contains($parts['sourceWarning'],'skip a letter'),'Retain earlier warnings');
$eight=$physics;
$eight['points']=7;
foreach (['F','G','H'] as $n) {
    $eight['prompt'].="\n($n) What is the direction of $n?";
    $eight['referenceKey'].="\n($n) To the left.";
}
$boundary=mergedExample($eight,8,$setup,'147 N');
unset($boundary['worksheetImport'],$boundary['approved']);
$boundary=stemStudioNormalizeDraft(['questions'=>[$boundary]])['questions'][0];
mergedCheck(count($boundary['parts'])===8 && stemStudioCompileQuestion($boundary,true)['type']==='multipart',
    'An ordinary eight-part draft compiles');
// Written parts allow one field per printed blank, up to 12.
foreach (['I','J','K','L'] as $n) {
    $boundary['parts'][]=['type'=>'essay','prompt'=>"($n) Another?",'points'=>1];
    $boundary['points']++;
}
mergedCheck(stemStudioCompileQuestion($boundary,true)['type']==='multipart','Twelve written parts compile');
$boundary['parts'][]=['type'=>'essay','prompt'=>'(M) Another?','points'=>1];
$boundary['points']++;
try {
    stemStudioCompileQuestion($boundary,true);
    throw new RuntimeException('Thirteen parts must not compile');
} catch (InvalidArgumentException $error) {
    mergedCheck(str_contains($error->getMessage(),'12 parts'),'Reject a thirteenth field even with a valid point sum');
}
foreach ([
    ['approved'=>true],['worksheetImport'=>false],['type'=>'choices'],['correct'=>'A'],['wrong1'=>'B'],
    ['parts'=>[['type'=>'essay']]],['pin'=>['x'=>50,'y'=>20]],['variants'=>'1,2'],['rubric'=>'Reason | 1'],
    ['tableCells'=>[]],['bestOf'=>2],['points'=>0],['points'=>1.5],['points'=>10000],
    ['referenceKey'=>null],['referenceKey'=>'(C) Weight'],['referenceKey'=>$physics['referenceKey']."\n(F) Missing"],
    ['referenceKey'=>str_replace('(C)','(B)',$physics['referenceKey'])],
    ['referenceKey'=>str_replace('(C)','C.',$physics['referenceKey'])],
    ['referenceKey'=>str_replace('(A) 0 N.','(A) [blank]',$physics['referenceKey'])],
    ['prompt'=>str_replace('weight?','weight.',$physics['prompt'])],
    ['prompt'=>str_replace('(A)','(B)',$physics['prompt'])],
    ['prompt'=>str_repeat('a',2001)."\n".$physics['prompt']],
    ['prompt'=>"Choose any two of the following.\n".$physics['prompt']],
    ['prompt'=>"Complete only three parts.\n".$physics['prompt']],
    ['prompt'=>"Select all that apply.\n".$physics['prompt']],
    ['prompt'=>"Which of the following is correct?\n".$physics['prompt']],
    ['prompt'=>"Multiple choice.\n".$physics['prompt']],
    ['prompt'=>"Answer any\ntwo questions.\n".$physics['prompt']],
    ['prompt'=>"Write the letter of the best response.\n".$physics['prompt']],
    ['prompt'=>"What is the most accurate question?\n".$physics['prompt']],
    ['prompt'=>"Fill in the ___ and answer below.\n".$physics['prompt']],
    ['prompt'=>"Optional credit.\n".$physics['prompt']],
    ['prompt'=>str_replace('(B)','(B) 5 points',$physics['prompt'])],
    ['prompt'=>str_replace('(B)','(B) [blank]'."\n",$physics['prompt'])],
    ['prompt'=>$eight['prompt']."\n(I) Another?",'referenceKey'=>$eight['referenceKey']."\n(I) Another."],
    ['prompt'=>str_replace($heading,'What best describes this sample?',$chemistry['prompt']),'referenceKey'=>$chemistry['referenceKey']],
    ['prompt'=>$chemistry['prompt'],'referenceKey'=>str_replace('c.','b.',$chemistry['referenceKey'])],
    ['prompt'=>$chemistry['prompt'],'referenceKey'=>str_replace('Chlorine (Cl)','Correct',$chemistry['referenceKey'])],
    ['prompt'=>str_replace('c.','a.',$chemistry['prompt']),'referenceKey'=>str_replace('c.','a.',$chemistry['referenceKey'])]
] as $patch) {
    $original=$patch+$physics;
    $copy=$original;
    stemStudioRecoverMergedParts($copy);
    mergedCheck($copy===$original,'Do not split ambiguous responses '.json_encode($patch));
}
// Lettered items need no question mark when the directions cover each one
// and the key has a distinct label for every row.
$figures=['type'=>'essay','points'=>3,'worksheetImport'=>true,'sourcePage'=>1,'title'=>'Figures',
    'prompt'=>"How many significant figures are in each of the following:\na) \\(921\\)\nb) \\(92100\\)\nc) \\(0.00021\\)",
    'referenceKey'=>"a) 3\nb) 3\nc) 2"];
$copy=$figures;
stemStudioRecoverMergedParts($copy);
mergedCheck($copy['type']==='multipart' && array_column($copy['parts'],'referenceKey')===['a) 3','b) 3','c) 2'] &&
    array_column($copy['parts'],'type')===['essay','essay','essay'] && empty($copy['verified']) &&
    array_sum(array_column($copy['parts'],'points'))==3,'Split each lettered item');
$copy['approved']=true;
$compiled=stemStudioCompileQuestion($copy,true);
foreach ([['9','9','9'],['','',''],['c) 2','a) 3','b) 3']] as $responses) {
    foreach ($responses as $i=>$response) $_POST['qn'.(1000+$i)]=$response;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    mergedCheck(empty($score['errors']) && !array_filter($score['raw'],fn($v)=>$v>0),'No automatic credit');
}
foreach ([
    ['referenceKey'=>"a) 3\nc) 3\nb) 2"],['referenceKey'=>"a) 3\nb) 3"],
    ['prompt'=>str_replace('How many significant figures are in each of the following:','Which of the following has three significant figures:',$figures['prompt'])],
    ['prompt'=>str_replace('How many significant figures are in each of the following:','Rank each of the following from least to greatest precision:',$figures['prompt'])],
    ['prompt'=>str_replace('How many significant figures are in each of the following:','Circle each of the following that is exact:',$figures['prompt'])],
    ['prompt'=>str_replace('How many significant figures are in each of the following:','The following values were measured.',$figures['prompt'])],
    ['prompt'=>str_replace('c)','d)',$figures['prompt']),'referenceKey'=>"a) 3\nb) 3\nd) 2"],
] as $patch) {
    $original=$patch+$figures; $copy=$original;
    stemStudioRecoverMergedParts($copy);
    mergedCheck($copy===$original,'Do not split ambiguous items '.json_encode($patch));
}
echo "$checks merged lettered response checks passed\n";
