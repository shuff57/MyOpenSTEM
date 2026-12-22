<?php
// Offline native rendering, manual scoring and restoration for Studio sketches.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudiosketch.php';
$DBH=new PDO('sqlite::memory:');
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$free=['mode'=>'freehand'];
$line=['mode'=>'line','xmin'=>-4,'xmax'=>4,'ymin'=>-4,'ymax'=>4];
$essay=['type'=>'essay','prompt'=>'Draw the outline.','points'=>2,'sketch'=>$free];
$math=['type'=>'multipart','prompt'=>'Consider points A and B.','points'=>6,'parts'=>[
    ['type'=>'essay','prompt'=>'Draw the line.','points'=>3,'sketch'=>$line,'rubric'=>'Private line criterion | 2'],
    ['type'=>'number','prompt'=>'How many points were given?','points'=>1,'number'=>'2'],
    ['type'=>'essay','prompt'=>'Explain your reasoning.','points'=>2,'rubric'=>'Private reasoning criterion | 1']
]];
function sketchRender(array $q,$saved=null,bool $print=true): array {
    global $DBH;
    $engine=stemStudioStandalone($DBH,$q,7,true);
    if ($saved!==null) $engine->setState(['seeds'=>[7],'qsid'=>[0],'stuanswers'=>[1=>$saved]]);
    $r=$engine->displayQuestion(0,['printformat'=>$print,'hideans'=>true,'includeans'=>false,'showallparts'=>true]);
    $r['weights']=$engine->getQuestion()->getAnswerPartWeights();
    return $r;
}
if (($argv[1]??'')==='--preview') {
    $input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
    $_SESSION['userprefs']['drawentry']=empty($input['keyboard'])?1:0;
    $check=stemStudioCheckDraft($DBH,['questions'=>[['approved'=>true]+($input['item']??$input)]],true)[0];
    echo json_encode(['check'=>$check],JSON_THROW_ON_ERROR);
    exit;
}
if (($argv[1]??'')==='--item') {
    $input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
    $_SESSION['userprefs']['drawentry']=empty($input['keyboard'])?1:0;
    $q=stemStudioCompileQuestion($input['item']??$input,true);
    $r=sketchRender($q,$input['saved']??null,$input['print']??true);
    echo json_encode(array_intersect_key($r,array_flip(['html','jsparams','errors','weights'])),JSON_THROW_ON_ERROR);
    exit;
}
function sketchSubmit(array $q,array $post): array {
    global $DBH;
    $old=$_POST;
    try {
        $_POST=$post;
        $engine=stemStudioStandalone($DBH,$q,7,true);
        $result=$engine->scoreQuestion(0);
        $result['saved']=$engine->getState()['stuanswers'][1]??null;
        return $result;
    } finally {
        $_POST=$old;
    }
}
if (($argv[1]??'')==='--score') {
    $input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
    $q=stemStudioCompileQuestion($input['item'],true);
    $out=sketchSubmit($q,$input['post']);
    try {$out['trial']=stemStudioTrial($DBH,$input['item'],$input['post'],true);}
    catch (InvalidArgumentException $e) {$out['trialError']=$e->getMessage();}
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

$checks=0;
function checkSketch(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function rejectSketch(callable $call): void {
    try {$call();}
    catch (InvalidArgumentException $e) {
        checkSketch(strlen($e->getMessage())>15,'Rejection did not explain how to fix the drawing.');
        return;
    }
    throw new RuntimeException('Unexpected sketch acceptance.');
}
function sketchBox(string $html,int $qn): DOMElement {
    $d=new DOMDocument();
    @$d->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET);
    $path=new DOMXPath($d);
    $fields=$path->query('//*[@data-studio-sketch-root]//*[@name="qn'.$qn.'"]');
    checkSketch($fields->length===1 && $fields[0]->getAttribute('type')==='hidden','Missing unique native answer field.');
    return $fields[0];
}

// Do not accept extra controls, student-provided code, or a stale pasted
// drawing mode on an automatically graded or attached answer.
foreach ([null,false,'freehand',[],['mode'=>'line'],['mode'=>'custom'],['mode'=>'freehand','grid'=>'override'],
    ['target'=>3]+$line,['xmin'=>0]+$line,['xmax'=>13]+$line,['ymin'=>'-4']+$line,['ymax'=>false]+$line,
    ['xmin'=>-4.5]+$line,['mode'=>'line','grid'=>[],'xmin'=>-4,'xmax'=>4,'ymin'=>-4]] as $bad) {
    rejectSketch(fn()=>stemStudioCompileQuestion(['sketch'=>$bad]+$essay,true));
}
foreach ([['type'=>'number','number'=>'12']+$essay,['sketch'=>$free]+$math,['bestOf'=>2]+$math,
    ['pin'=>['x'=>34,'y'=>20]]+$essay,['worksheetImport'=>true,'verified'=>true]+$essay] as $bad) {
    rejectSketch(fn()=>stemStudioCompileQuestion($bad,true));
}
$freeform=stemStudioCompileQuestion($essay,true);
$multipart=stemStudioCompileQuestion($math,true);
$text=$essay;
unset($text['sketch']);
checkSketch(stemStudioHasSketch($essay) && stemStudioHasSketch($math) && !stemStudioHasSketch($text),
    'Repair needs to protect both a question and a drawing response within one.');
checkSketch(!stemStudioHasSketch(stemStudioDraftModelItem($math)) && !stemStudioHasSketch(stemStudioDraftModelItem($essay)),
    'Generated question fields may not turn on a sketch or send its controls to a model.');
rejectSketch(fn()=>stemStudioNativeSketch('freehand','-1,1,-1,1,1,1,250,250'));
rejectSketch(fn()=>stemStudioNativeSketch('twopoint,line','-1,1,-1,1,2:1,1,250,250'));
checkSketch(stemStudioCompileQuestion($text+['responseLayout'=>['fields'=>[['kind'=>'drawing']]]],true)['type']==='essay',
    'An import suggestion must not silently opt a teacher into the drawing board.');
checkSketch(buildQuickQuestionPart(['studioSketch'=>$free]+$text)['type']==='essay','Quick form exposed the Studio option.');
checkSketch(stemStudioDraftRubricOverrides($math,true)['parts']===[0=>'Private line criterion | 2',2=>'Private reasoning criterion | 1'],
    'Lost one of two teacher-controlled rubrics.');
$reopened=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$math,$essay]]),true));
checkSketch($reopened['questions']===[$math,$essay],'Changed drawing controls on save.');
$checked=stemStudioCheckDraft($DBH,$reopened,true);
checkSketch(array_column($checked,'scoredParts')===[1,0],'Drawings cannot count toward the automatic score.');
foreach ([0=>[1000,'line'],1=>[0,'freehand']] as $i=>[$qn,$mode]) {
    $html=$checked[$i]['html'];
    $box=sketchBox($html,$qn);
    checkSketch($box->getAttribute('data-studio-sketch')===$mode && $box->getAttribute('data-sketch-bytes')==='49152' &&
        $box->getAttribute('data-sketch-strokes')==='128' && $box->getAttribute('data-sketch-points')==='1500',
        'Sanitization stripped drawing limits or mode.');
}
$stroke='(29,197),(77,149);(0,250),(250,0);;;;;;;;';
$keys=$stroke.';;[0.7,"(1,2),(3,4)"],[0.7,"(-0.21,-0.21),(10.21,10.21)"]';
$drawLine=';;;;;;(5,65,35,185,155);;';
$lineKeys=$drawLine.';;[5,"(-2,3),(2,-1)"]';
$closeLine=';;;;;;(5,125,125,125.6,123.5);;;;[5,"(0,0),(.02,.05)"]';
$twoLines=';;;;;;(5,125,125,125.0003,124.9994),(5,125.6,123.5,185,155);;;;[5,"(0,0),(.00001,.00002)"],[5,"(.02,.05),(2,-1)"]';
$long=implode(',',array_fill(0,750,'(29,197),(77,149)')).';;;;;;;;;;[0.7,"'.
    implode(',',array_fill(0,750,'(1.00000,2.00000),(3.00000,4.00000)')).'"]';
$many=implode(';',array_fill(0,128,'(5,5),(245,245)')).';;;;;;;;';
foreach ([$stroke,$keys,$long,$many] as $raw) {
    $result=sketchSubmit($freeform,['qn0'=>$raw]);
    checkSketch(empty($result['errors']) && (float)$result['raw'][0]===-2.0 && $result['saved']===$raw,
        'Changed or auto-scored a valid freehand response.');
    foreach ([0,1] as $entry) {
        $_SESSION['userprefs']['drawentry']=$entry;
        $r=sketchRender($freeform,$result['saved'],false);
        $box=sketchBox($r['html'],0);
        checkSketch(empty($r['errors']) && $box->getAttribute('value')===$raw &&
            !isset($r['jsparams']['ans']) && str_contains($r['html'],'id="studio-sketch-status0"') &&
            str_contains($r['html'],'id="a11ydrawnew0"')===($entry===0),'Bad keyboard or pointer restore.');
    }
    checkSketch(stemStudioTrial($DBH,$essay,['qn0'=>$raw],true)['parts'][0]['credit']===null,
        'Trial assigned automatic credit to a sketch.');
}
$twoSketches=['type'=>'multipart','prompt'=>'Compare two shapes.','parts'=>[$essay,$essay],'points'=>4];
$trial=stemStudioTrial($DBH,$twoSketches,['qn1000'=>$long,'qn1001'=>$stroke],true);
checkSketch(array_column($trial['parts'],'credit')===[null,null],'Several drawings lost their independent manual grades.');
rejectSketch(fn()=>stemStudioTrial($DBH,$twoSketches,['qn1000'=>$long,'qn1001'=>$long],true));
rejectSketch(fn()=>stemStudioTrial($DBH,$text,['qn0'=>str_repeat('a',4001)],true));
foreach ([$drawLine,$lineKeys,$closeLine,$twoLines,';;;;;;(5,0,250,250,0),(5,125,125,150,150);;',
    ';;;;;;(5,0.0000,0.0001,250.0000,249.9999);;',
    ';;;;;;(5,0,250,250,0);;;;[5,"(-4.16667,-4.16667),(4.16667,4.16667)"]',
    ';;;;;;(5,125,125,126,124);;;;[5,"(0,0),(.02,.05)"]'] as $raw) {
    $post=['qn1000'=>$raw,'qn1001'=>'2','qn1002'=>'Explain.'];
    $result=sketchSubmit($multipart,$post);
    checkSketch(empty($result['errors']) && array_map('floatval',$result['raw'])===[-2.0,1.0,-2.0] &&
        $result['saved']===array_values($post),'Line grading leaked to adjacent answers.');
    $r=sketchRender($multipart,$result['saved'],false);
    checkSketch(sketchBox($r['html'],1000)->getAttribute('value')===$raw && !str_contains($r['html'],'Private') &&
        stemStudioWrittenParts($r)===[0,2],'Line review, rubric slots or privacy changed.');
    $rubric=stemStudioRubricDraftExample($r,[0,2],[3,1,2],6);
    checkSketch(str_contains($rubric['question'],'Teacher-graded drawing for part 1') &&
        !str_contains($rubric['question'],$raw),'Encoded drawing appeared in rubric resourcing.');
    $trial=stemStudioTrial($DBH,$math,$post,true)['parts'];
    checkSketch(array_column($trial,'credit')===[null,1.0,null] && array_map('floatval',array_column($trial,'points'))===[3.0,1.0,2.0],
        'Trial must show manual grading only for the teacher-scored parts.');
}
foreach (['',';;;;;;;;',';;;;;;;;;;'] as $clear) {
    foreach ([[$freeform,'qn0'],[$multipart,'qn1000']] as [$native,$box]) {
        $r=sketchSubmit($native,[$box=>$clear]);
        checkSketch(!$r['errors'] && (float)$r['raw'][0]===0.0 && ($box==='qn0'?$r['saved']:$r['saved'][0])==='',
            'A cleared keyboard or pointer board cannot earn points or ask for manual grading.');
    }
}
// Every signed x range, paired with the reverse y range. On many grids
// even a snapped zero falls between pixels. Keep it at its exact value
// when reloading a keyboard answer.
for ($lo=-12;$lo<0;++$lo) for ($hi=1;$hi<=12;++$hi) {
    $axes=['mode'=>'line','xmin'=>$lo,'xmax'=>$hi,'ymin'=>-$hi,'ymax'=>-$lo];
    $q=stemStudioCompileQuestion(['sketch'=>$axes]+$essay,true);
    $origin=round(5-$lo*240/($hi-$lo),4);
    $raw=';;;;;;(5,'.$origin.','.$origin.',245,245);;;;[5,"(0,0),('.$hi.','.(-$hi).')"]';
    $result=sketchSubmit($q,['qn0'=>$raw]);
    $view=sketchRender($q,$result['saved'],false);
    $field=sketchBox($view['html'],0);
    checkSketch(empty($result['errors']) && empty($view['errors']) && (float)$result['raw'][0]===-2.0 &&
        $result['saved']===$raw && $field->getAttribute('value')===$raw &&
        $field->getAttribute('data-sketch-xmin')===(string)$lo && $field->getAttribute('data-sketch-ymin')===(string)(-$hi),
        "Coordinate scale $lo to $hi did not survive keyboard submission and reopening.");
}
foreach ([[$essay,$freeform,'qn0',[$drawLine,'(6,1);;;;;;;;','(5,5),(5,5);;;;;;;;','(0,0),(251,0);;;;;;;;','(1,2),(3,4);;;;;;;;junk',
    '(20.25,20),(40,50);;;;;;;;',[$stroke],['manual'=>true],
    '(10,20),(40,50);;;;;;;;;;[0.7,"(1,2),(3,4)"]','(29,197),(77,149);;;;;;;;;;[0.7,"(1,2),(3,4)<b>"]',
    str_repeat('x',49153),str_repeat('(10,20),(30,40);',128).'(14,14),(15,15);;;;;;;;',
    implode(',',array_fill(0,751,'(10,20),(40,50)')).';;;;;;;;']],
    [$math,$multipart,'qn1000',[$stroke,'(0,0),(1,1);;;;;;(5,2,3,4,5);;',';;;;;;(5,2,3,2,3);;',
        ';;;;;;(5,2,3,-2,3);;',';;;;;;(5.3,2,3,4,5);;',$drawLine.';;[5,"(1,2),(3,4)"]',
        ';;;;;;(5,0,250,250.0001,0);;',';;;;;;(5,0,250,-0.0001,0);;',';;;;;;(5,0.00001,250,250,0);;',
        ';;;;;;(5,0e0,250,250,0);;',';;;;;;(5,0,0,0.0000,0.0);;',';;;;;;(5,1.2000,3,1.2,3.00);;',
        ';;;;;;(5,125,125,125.6,123.5);;;;[5,"(0,0),(.03,.05)"]']]] as [$item,$native,$box,$badCases]) {
    foreach ($badCases as $bad) {
        $res=sketchSubmit($native,[$box=>$bad]);
        $marker=$box==='qn0'?$res['saved']:$res['saved'][0];
        checkSketch(!empty($res['errors']) && (float)$res['raw'][0]===0.0 && preg_match('/^!studiosketch:\d$/D',$marker),
            'Missing error, unsafe storage or credit on an invalid drawing.');
        rejectSketch(fn()=>stemStudioTrial($DBH,$item,[$box=>$bad],true));
        // A posted array is rejected before storage. The native history
        // field for a single answer can only contain a string.
        foreach ((is_string($bad)?[$bad,$marker]:[$marker]) as $invalid) {
            $r=sketchRender($native,$box==='qn0'?$invalid:[$invalid,'','']);
            checkSketch(str_contains($r['html'],'role="alert"') && sketchBox($r['html'],(int)substr($box,2))->getAttribute('value')==='',
                'An invalid submission must not redraw partially or disappear without explanation.');
        }
    }
}
$legacy=$freeform;
$legacy['control']=str_replace('studiosketch','takeanything',$legacy['control']);
checkSketch((float)sketchSubmit($legacy,['qn0'=>$stroke])['raw'][0]===1.0 && !str_contains(sketchRender($legacy)['html'],'data-studio-sketch'),
    'Unrelated native drawing grading changed.');

// A non-square handout needs equal units in both directions, exact labels,
// and enough information to complete the work if no images can be embedded.
require_once __DIR__.'/../includes/stemstudioworksheet.php';
$axes=['mode'=>'line','xmin'=>-5,'xmax'=>7,'ymin'=>-3,'ymax'=>3];
$spec=stemStudioSketchSpec($axes);
$paper=new StemStudioPaperGraph([]);
$printed=$paper->sketch($spec);
checkSketch(str_contains($printed,'x-axis runs from -5 to 7 and the y-axis from -3 to 3') &&
    str_contains($printed,'Each square is one unit.'),'Missing printed scale.');
if (function_exists('imagecreate') && function_exists('imagepng')) {
    $expected=new StemStudioPaperGrid([-5,7,1,1,'x'],[-3,3,1,1,'y'],720,360);
    $id=hash('sha256',$expected->png());
    checkSketch($paper->sketch($spec)===$printed && array_keys($paper->figures)===[$id] &&
        str_contains($printed,'#stem-worksheet-figure-'.$id) && str_contains($printed,'alt="Coordinate grid.'),
        'The printed blank grid, labels or aspect ratio changed.');
} else checkSketch(!str_contains($printed,'<img') && str_contains($printed,'graph paper'),'No-GD alternative missing.');
$full=new StemStudioPaperGraph([['data'=>str_repeat('a',2000000)]]);
$fallback=$full->sketch($spec);
checkSketch(str_contains($fallback,'graph paper') && !str_contains($fallback,'<img') &&
    str_contains($fallback,'x-axis runs from -5 to 7 and the y-axis from -3 to 3'),'Media limit erased graph bounds.');
echo "$checks drawing validation, trial, grading and paper checks passed.\n";
