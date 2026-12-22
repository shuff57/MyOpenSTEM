<?php
// php tests/stemstudio_unseen_layouts.php
// Original deterministic fixtures. Exercise the reader boundary, recovery,
// rendered inputs and real scoring without a document, API key or model call.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);

// Locked before processing any examples. These are learner submissions in
// printed order, independent of the simulated writer and checker replies.
const LAYOUT_EXPECTED = [
    'angles'=>['133','47','133'],          // two obtuse and one acute
    'algebra'=>['11','2','17'],           // f(0), f(x) = 5, f(-2)
    'motion'=>['-3','18','-1'],           // -12/4, 12+6, (-12+6)/6
    'leaders'=>['chloroplast','nucleus','cell wall'],
    'neutralization'=>['1','1','2'],      // the printed 2 HCl is a given
    'precipitation'=>['2','3','1','6'],   // two phosphates and three calcium ions
];

$checks=0;
$failures=[];
function layoutAssert(bool $ok,string $what): void {
    global $checks;
    ++$checks;
    if (!$ok) throw new RuntimeException($what);
}
function layoutCase(string $name,callable $run): void {
    global $failures;
    try {
        $run();
        echo "PASS $name\n";
    } catch (Throwable $e) {
        $failures[]=$name;
        echo "FAIL $name — ".$e->getMessage()."\n";
    }
}

function layoutUnapproved(array $q): void {
    layoutAssert(empty($q['approved']) && empty($q['verified']),'unreviewed item marked as approved');
    try {
        stemStudioCompileQuestion($q,true);
    } catch (InvalidArgumentException $e) {
        layoutAssert(str_contains($e->getMessage(),'approve'),'incomplete import bypassed the review gate');
        return;
    }
    throw new RuntimeException('compiled before review');
}

function layoutRecover(array $q): array {
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$q]]);
    layoutAssert(count($draft['questions'])===1,'the source exercise changed cardinality');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR));
    layoutAssert(stemStudioRecoverWorksheetFields($saved)===$saved,'reopening changed the mapped fields');
    return $saved['questions'][0];
}

function layoutScore(array $compiled,array $values,array $expected,array $points): void {
    global $DBH;
    $_POST=[];
    foreach ($values as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    try {
        $result=stemStudioStandalone($DBH,$compiled,99,true)->scoreQuestion(0);
        layoutAssert(empty($result['errors']),'native scorer reported an error');
        $scores=array_map('floatval',$result['raw']??[]);
        layoutAssert($scores===array_map('floatval',$expected),'scores for '.json_encode($values).' were '.json_encode($scores));
        // Every source exercise is worth one point, including the chemistry
        // question with a printed coefficient that must earn no credit.
        foreach ($points as $i=>$weight) {
            layoutAssert(isset($result['scores'][$i]) && abs($result['scores'][$i]-$expected[$i]*$weight)<1e-8,
                'native credit no longer matches the assigned weight for field '.($i+1));
        }
    } finally { $_POST=[]; }
}

function layoutRender(array $q,string $example): string {
    global $DBH;
    $answers=LAYOUT_EXPECTED[$example];
    $count=count($answers);
    layoutUnapproved($q);
    layoutAssert(($q['type']??'')==='multipart' && count($q['parts'])===$count,"expected $count separately scored responses, got ".($q['type']??'none'));
    layoutAssert($q['points']===1 && abs(array_sum(array_column($q['parts'],'points'))-1)<1e-9,'changed source point total');
    $q['approved']=true;// simulate the explicit teacher review
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,99,true,false);
    layoutAssert(empty($render['errors']) && !isset($render['jsparams']['ans']),'renderer error or private answer in learner state');
    $html=$render['html'];
    preg_match_all('/<input\b[^>]*\bname="qn(\d+)"/i',$html,$matches);
    layoutAssert(array_map('intval',$matches[1])===range(1000,999+$count),'missing, shifted or repeated native inputs');
    layoutAssert(count($render['weights'])===$count,'extra ungraded field or extra graded given');
    $all=array_fill(0,$count,1);
    $points=array_column($q['parts'],'points');
    layoutScore($compiled,$answers,$all,$points);
    // A wrong response in any one position must affect only that position.
    foreach (array_keys($answers) as $i) {
        $wrong=$answers;
        $wrong[$i]=$example==='leaders'?'root':'999';
        $scores=$all;
        $scores[$i]=0;
        layoutScore($compiled,$wrong,$scores,$points);
    }
    if ($example==='angles') layoutScore($compiled,['133°','47 °','133'],$all,$points);
    return $html;
}

function layoutInventory(string $name,string $prompt,array $parts,array $extra=[],$image=null): array {
    $fields=array_fill(0,max(1,count($parts)),['kind'=>'value','box'=>[]]);
    $row=$extra+['label'=>$name,'directions'=>'','prompt'=>$prompt,'kind'=>'none','owner'=>0,
        'parts'=>$parts,'responses'=>$fields,'box'=>[],'settings'=>''];
    $q=stemStudioInventoryQuestion($row,4,'Practice booklet',$image);
    layoutAssert($q!==null,'inventory rejected a complete exercise');
    $draft=['questions'=>[$q]];
    stemStudioPlanWorksheet($draft);
    return $draft['questions'][0];
}

function layoutWriter(array &$q,array $entries): void {
    $request=stemStudioKeyRequest($q,8);
    layoutAssert(!empty($request['requestedFields']),'no response fields requested');
    $fields=[];
    foreach ($entries as [$id,$type,$answer]) $fields[]=['field'=>$id,'type'=>$type,'answer'=>$answer];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>$fields],$request['requestedFields']);
}

function layoutAngles(string $suffix,string $key): array {
    return layoutRecover(['type'=>'essay','worksheetImport'=>true,'points'=>1,'title'=>'Parallel tracks',
        'diagram'=>['id'=>'parallel-lines','alt'=>'Horizontal lines m and n cut by transversal t rising to the right.'],
        'prompt'=>"Find the missing angles in degrees. Lines m and n are parallel. The acute angle is 47°.\n".
            "Label 31 is above m on the left of t, 5 is below m on the left, and 42 is below n on the right.\n".
            "m∠31 = ___$suffix     m∠5 = ___$suffix\nm∠42 = ___$suffix",
        'referenceKey'=>$key]);
}
foreach (['','°'] as $suffix) layoutCase('geometry, reordered labels '.($suffix?'with printed degrees':'without suffix'),function () use ($suffix) {
    $q=layoutAngles($suffix,'m∠42 = 133°, m∠5 = 47°, m∠31 = 133°');
    $html=layoutRender($q,'angles');
    layoutAssert(str_contains($html,'parallel-lines.png'),'lost shared figure');
    foreach ([31,5,42] as $i=>$number) layoutAssert(str_contains($q['parts'][$i]['prompt'],(string)$number),'wrong printed angle number');
});
layoutCase('geometry, duplicate printed key',function () {
    $q=layoutAngles('','m∠42 = 133°, m∠5 = 47°, m∠5 = 133°');
    layoutUnapproved($q);
    layoutAssert(empty($q['answerVerified']) && !isset($q['answerSeal']),'conflicting label certified');
});

function layoutAlgebra(): array {
    return layoutInventory('C7','Let f(x) = 11 − 3x. Enter the missing numbers.',
        ['c) f(0) = ___','a) When f(x) = 5, x = ___','b) f(−2) = ___']);
}
layoutCase('algebra, writer order differs from both printed letters and field order',function () {
    $q=layoutAlgebra();
    layoutWriter($q,[[2,'number','2'],[3,'number','17'],[1,'number','11']]);
    $html=layoutRender(layoutRecover($q),'algebra');
    layoutAssert(str_contains($html,'f(−2)') && str_contains($html,'f(0)'),'function arguments missing');
});
layoutCase('algebra, duplicate ID and precise retry',function () {
    $q=layoutAlgebra();
    layoutWriter($q,[[3,'number','17'],[1,'number','11'],[2,'number','2'],[2,'number','5']]);
    layoutUnapproved($q);
    $retry=stemStudioKeyRequest($q,8);
    layoutAssert(array_column($retry['requestedFields']??[],'field')===[2],'retry changed field identity or accepted duplicate');
    layoutAssert(!str_contains(json_encode($retry),'"17"'),'retry disclosed another answer');
    $before=$q;
    layoutWriter($q,[[1,'number','999'],[2,'number','2']]);
    layoutAssert($q===$before,'stale retry overwrote accepted data');
    layoutWriter($q,[[2,'number','2']]);
    layoutRender(layoutRecover($q),'algebra');
});

function layoutMotion(): array {
    return layoutInventory('D3','A cart starts at x = 11 m at t = 2 s. It travels west to x = −1 m at 6 s, then east to x = 5 m at 8 s. East is positive. Enter numbers in the indicated units.',
        ['(iv) Average velocity from 2 s to 6 s = ___ m/s','(v) Total distance traveled = ___ m','(vi) Average velocity for the entire trip = ___ m/s']);
}
layoutCase('physics, signed velocity and distance with adjacent units',function () {
    $q=layoutMotion();
    layoutWriter($q,[[3,'number','-1'],[2,'number','18'],[1,'number','-3']]);
    $html=layoutRender(layoutRecover($q),'motion');
    layoutAssert(substr_count($html,'m/s')===2 && str_contains($html,'−1 m'),'lost units or negative coordinate');
});
layoutCase('physics, one uncertain field cannot certify the group',function () {
    $q=layoutMotion();
    layoutWriter($q,[[3,'number','-1'],[2,'review',''],[1,'number','-3']]);
    layoutUnapproved($q);
    layoutAssert(array_column(stemStudioPendingFields($q),'field')===[2] && !stemStudioCheckableFields($q),'unresolved displacement treated as a key');
    layoutWriter($q,[[2,'number','18']]);
    layoutAssert(count(stemStudioCheckableFields($q)??[])===3,'complete motion fields missing from independent check');
    $batch=[stemStudioBlindProblem($q,0)+['requestedFields'=>stemStudioResponsePlan($q)]];
    $solutions=[['field'=>2,'solution'=>'12 + 6 = 18 m'],['field'=>3,'solution'=>'−6 / 6 = −1 m/s'],['field'=>1,'solution'=>'−12 / 4 = −3 m/s']];
    $review=[['field'=>3,'verdict'=>'agree','check'=>'Signed displacement is −6 m over six seconds.'],
        ['field'=>1,'verdict'=>'agree','check'=>'The first leg has a slope of −3 m/s.'],
        ['field'=>2,'verdict'=>'uncertain','check'=>'The turn is hard to read.']];
    $reply=static fn($entries)=>['results'=>[['index'=>0,'fields'=>$entries]]];
    $blind=stemStudioFieldResults($reply($solutions),$batch,false);
    layoutAssert(($blind[0][3]??'')==='−6 / 6 = −1 m/s','independent fields matched by arrival order');
    $questions=[$q];
    $replies=[$blind,stemStudioFieldResults($reply($review),$batch,true)];
    stemStudioCheckFieldGroups($questions,$batch,[],static function (callable $unused) use (&$replies) {
        // Never invoke the network operation. Only return synthetic evidence.
        return array_shift($replies);
    });
    layoutAssert(!$replies && !isset($questions[0]['answerSeal']) && empty($questions[0]['answerVerified']),'partial independent success certified the motion problem');
    layoutUnapproved($questions[0]);
});

// A newly drawn fixture with three leader lines. The crop is offset from
// the page origin so using page percentages directly would misplace fields.
function layoutBiology(): array {
    $image=imagecreatetruecolor(1000,1000);
    imagefill($image,0,0,0xffffff);
    imagefilledrectangle($image,370,290,630,710,0x3d7742);
    imagefilledrectangle($image,382,302,618,698,0xe5f1dc);
    imagefilledellipse($image,540,500,98,98,0x8d6ea6);
    imagefilledellipse($image,548,488,30,30,0x4a3866);
    foreach ([350,420,584] as $y) {
        imagefilledellipse($image,432,$y,54,36,0x48a551);
        foreach ([-9,0,9] as $dx) imageline($image,432+$dx,$y-12,432+$dx,$y+12,0x174525);
    }
    imagesetthickness($image,3);
    imageline($image,306,350,430,350,0x101010);
    imageline($image,694,500,566,500,0x101010);
    imageline($image,306,650,375,650,0x101010);
    $box=[100,200,900,800];
    $bytes=stemStudioTaskCrop($image,$box);
    // The standard static crop path uses a content-addressed image. Remove
    // only this run's exclusive fixture and preserve any existing file.
    $decoded=imagecreatefromstring($bytes);
    imagesavealpha($decoded,true);
    ob_start();
    imagepng($decoded);
    $png=ob_get_clean();
    $file=__DIR__.'/../assessment/qimages/studio-'.hash('sha256',$png).'.png';
    if (!file_exists($file)) {
        $handle=fopen($file,'xb');
        if (!$handle) throw new RuntimeException('Cannot stage static crop');
        register_shutdown_function(static function () use ($file,$png) {
            if (is_file($file) && file_get_contents($file)===$png) unlink($file);
        });
        fwrite($handle,$png);
        fclose($handle);
    }
    $fields=[];
    foreach ([[140,320,300,380],[700,470,860,530],[140,620,300,680]] as $space) {
        $fields[]=['kind'=>'label','box'=>$space];
    }
    return layoutInventory('B6','Label the plant cell. Use the word bank once each. Word bank: nucleus, cell wall, chloroplast.',
        ['14. Upper left leader ___','7. Right leader ___','22. Lower left leader ___'],
        ['responses'=>$fields,'box'=>$box,'kind'=>'schematic'],$image);
}
layoutCase('biology, shared crop and nonconsecutive printed leaders',function () {
    $q=layoutBiology();
    layoutWriter($q,[[2,'label','nucleus'],[3,'label','cell wall'],[1,'label','chloroplast']]);
    $q=layoutRecover($q);
    $html=layoutRender($q,'leaders');
    layoutAssert(substr_count($html,'studio-answer-pin')===3 && substr_count($html,'<img ')===1,'lost answer positions or duplicated artwork');
    foreach ([[15,25],[85,50],[15,75]] as $i=>[$x,$y]) {
        $pin=$q['parts'][$i]['pin']??[];
        layoutAssert(($pin['x']??null)==$x && ($pin['y']??null)==$y,'leader moved relative to the crop');
    }
});
layoutCase('biology, uncertainty stays with its leader',function () {
    $q=layoutBiology();
    layoutWriter($q,[[2,'label','nucleus or nucleolus'],[1,'label','chloroplast'],[3,'label','cell wall']]);
    layoutUnapproved($q);
    layoutAssert($q['parts'][1]['type']==='essay' && empty($q['answerVerified']),'ambiguous term became an exact label');
    layoutAssert(!array_column($q['parts'],'pin'),'incomplete automatic placement');
});

foreach ([
    'neutralization'=>'2 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O',
    'precipitation'=>'___ Na₃PO₄ + ___ CaCl₂ → ___ Ca₃(PO₄)₂ + ___ NaCl',
] as $example=>$line) layoutCase("chemistry, $example",function () use ($example,$line) {
    $draft=['questions'=>[['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>'Balance the equation: '.$line]]];
    stemStudioPlanWorksheet($draft);
    $html=layoutRender(layoutRecover($draft['questions'][0]),$example);
    layoutAssert(substr_count($html,'studio-coefficient-line')===1 && !str_contains($html,'___'),'lost inline coefficient positions');
    if ($example==='neutralization') layoutAssert(substr_count(stemStudioPlain($html),'2 HCl')===1,'printed coefficient became editable or disappeared');
});
layoutCase('chemistry, conflicting given or ambiguous missing marker',function () {
    foreach (['3 HCl + ___ Mg(OH)₂ → ___ MgCl₂ + ___ H₂O','2 HCl + ___ Mg(OH)₂ → MgCl₂ + ___ H₂O'] as $line) {
        $draft=['questions'=>[['type'=>'essay','points'=>1,'worksheetImport'=>true,'prompt'=>'Balance the equation: '.$line]]];
        stemStudioPlanWorksheet($draft);
        $q=layoutRecover($draft['questions'][0]);
        layoutUnapproved($q);
        layoutAssert($q['type']==='essay' && empty($q['answerVerified']) && !isset($q['answerSeal']),'inferred a key across inconsistent or unmarked species');
    }
});

// Additional safety probes. A reader may report uncertainty in the answer
// itself despite having been asked to use the dedicated review type.
layoutCase('biology, explicit uncertainty is never an organelle',function () {
    $base=layoutBiology();
    $bad=[];
    foreach (['unreadable','uncertain','cannot determine','not visible'] as $placeholder) {
        $q=$base;
        layoutWriter($q,[[2,'label',$placeholder],[1,'label','chloroplast'],[3,'label','cell wall']]);
        layoutUnapproved($q);
        if (array_column(stemStudioPendingFields($q),'field')!==[2] || stemStudioCheckableFields($q) ||
            isset($q['parts'][1]['blankanswer']) || array_column($q['parts'],'pin')) $bad[]=$placeholder;
    }
    layoutAssert(!$bad,'accepted placeholders instead of requesting a replacement key for field 2 — '.implode(', ',$bad));
});
layoutCase('geometry, degree sign separated by a space',function () {
    layoutRender(layoutAngles(' °','m∠5 = 47°, m∠42 = 133°, m∠31 = 133°'),'angles');
});

// A supplied numeric value is not sufficient for instructions that require
// notation. Also probe saved numeric parts created by older importers.
function layoutMeasurement(string $instruction,bool $onePart): array {
    $q=layoutInventory('K9','Two bikes travel 9 m and 18 m respectively in 6 s.',
        ['Speed of bike A = ___'.($onePart?' '.$instruction:''),'Speed of bike B = ___'.($onePart?' m/s':'')],
        ['directions'=>$onePart?'':$instruction]);
    layoutWriter($q,[[2,'number','3.00'],[1,'number','1.50']]);
    return layoutRecover($q);
}
$notation=[
    ['Show units with both results.',false],
    ['Include the SI unit in your answer.',true],
    ['Report both speeds to two decimal places.',false],
    ['Write this answer to 2 d.p.',true],
    ['Use three significant figures.',false],
    ['Round this result to the nearest hundredth.',true],
];
layoutCase('physics, required notation in directions or one part',function () use ($notation) {
    $issues=[];
    foreach ($notation as [$instruction,$onePart]) {
        $q=layoutMeasurement($instruction,$onePart);
        layoutUnapproved($q);
        $text=$onePart?$q['parts'][0]['prompt']:$q['prompt'];
        layoutAssert(str_contains($text,$instruction),'lost measurement directions');
        if ($onePart) layoutAssert($q['parts'][1]['type']==='number' && (float)$q['parts'][1]['number']===3.0,
            'an unrelated field with units already printed lost its native number grade');
        foreach ($onePart?[0]:[0,1] as $i) {
            $part=$q['parts'][$i];
            if ($part['type']==='number' && empty($part['units']) && empty($part['sigfigs'])) {
                $issues[]=$instruction;
                break;
            }
        }
    }
    layoutAssert(!$issues,'an unqualified number would earn full credit despite '.implode(' / ',$issues));
});
layoutCase('physics, saved unqualified numbers cannot pass independent review',function () use ($notation) {
    $issues=[];
    foreach ($notation as [$instruction,$onePart]) {
        $q=layoutMeasurement($instruction,$onePart);
        foreach (['1.5','3'] as $i=>$bare) {
            $part=$q['parts'][$i];
            $q['parts'][$i]=['type'=>'number','points'=>$part['points'],'prompt'=>$part['prompt'],'number'=>$bare,'tolerance'=>'0'];
        }
        if (stemStudioCheckableFields($q)) $issues[]=$instruction;
    }
    layoutAssert(!$issues,'bare numeric key admitted to verification despite '.implode(' / ',$issues));
});
layoutCase('geometry, assumptions must be visible to students',function () {
    $q=layoutAngles('°','m∠31 = 133°, m∠5 = 47°, m∠42 = 133°');
    $text=stemStudioPlain(layoutRender($q,'angles'));
    foreach (['Lines m and n are parallel.','The acute angle is 47°.','Label 31 is above m on the left of t'] as $given)
        layoutAssert(str_contains($text,$given),'student prompt lost the assumption “'.$given.'”');
});
layoutCase('geometry, explicit degree symbols are required',function () {
    $statement='Write a degree symbol after every answer.';
    $q=layoutRecover(['type'=>'essay','worksheetImport'=>true,'points'=>1,
        'diagram'=>['id'=>'parallel-lines','alt'=>'A transversal cuts parallel lines m and n.'],
        'prompt'=>"Find the missing angles. $statement Lines m and n are parallel. The acute angle measures 47°. ".
            "Angle 5 is acute and angle 42 is obtuse.\nm∠5 = ___     m∠42 = ___",
        'referenceKey'=>'m∠42 = 133°, m∠5 = 47°']);
    layoutUnapproved($q);
    layoutAssert(str_contains($q['prompt'],$statement) && !str_contains($q['prompt'],'sign is optional'),
        'student directions contradicted the source symbol requirement');
    if ($q['type']==='essay') return; // teacher must confirm notation manually
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $points=array_column($q['parts'],'points');
    layoutScore($compiled,['47°','133°'],[1,1],$points);
    layoutScore($compiled,['47','133'],[0,0],$points);
});

// A bare crop with parallel arrows, no measurements and no marked angle
// cannot establish a numeric quantity, even if a prior checker agreed.
layoutCase('geometry, a cropped heading cannot be supplied by an old answer check',function () {
    $unsafe=[];
    foreach (['Find angle x.','Find the size of angle x.','What is the measure of ∠P?',
              'Calculate m∠Q.','Determine angle y in degrees.','Find ∠ABC.','Calculate m∠RTS.'] as $prompt) {
        $q=layoutInventory('G8',$prompt,[]);
        $q['diagram']=['id'=>'parallel-lines','alt'=>'Two parallel lines and a transversal.'];
        $q['referenceKey']='52°';
        $q['sourceCheck']=['version'=>1,'pageHash'=>hash('sha256','practice page')];
        stemStudioRecordCheck($q,'blind');
        $q=layoutRecover($q);
        if (!empty($q['verified']) || !empty($q['answerVerified']) || empty($q['sourceWarning'])) $unsafe[]=$prompt;
        else layoutUnapproved($q);
    }
    layoutAssert(!$unsafe,'unsupported crop certified or no warning for '.implode(' / ',$unsafe));
});
layoutCase('geometry, direction supplied by the heading reaches the native scorer',function () {
    global $DBH;
    $heading='Lines m and n are parallel. The angle above m to the right of t measures 52°.';
    $q=layoutInventory('G9','Let x be the corresponding angle above n to the right of t. Find x in degrees.',[],['directions'=>$heading]);
    $q['diagram']=['id'=>'parallel-lines','alt'=>'Two parallel lines and a transversal.'];
    $q['type']='number';
    $q['number']='52';
    $q=layoutRecover($q);
    $q['approved']=true;
    $compiled=stemStudioCompileQuestion($q,true);
    $render=stemStudioRender($DBH,$compiled,99,true,false);
    layoutAssert(str_contains(stemStudioPlain($render['html']),$heading),'the learner did not receive the angle given');
    foreach ([52=>1,128=>0] as $answer=>$expected) {
        $_POST=['qn0'=>(string)$answer];
        try {
            $result=stemStudioStandalone($DBH,$compiled,99,true)->scoreQuestion(0);
            layoutAssert(empty($result['errors']) && (float)$result['raw'][0]===(float)$expected,'incorrect corresponding angle score');
        } finally { $_POST=[]; }
    }
});

echo "$checks checks, ".count($failures)." failed cases\n";
exit($failures?1:0);
