<?php
// Synthetic diagrams stand in for the source pixels. This test checks the
// answer fields, grading and review hold, not visual alignment.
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
$prismChecks=0;
function prismCheck(bool $ok,string $label): void {
    global $prismChecks;
    if (!$ok) throw new RuntimeException($label);
    ++$prismChecks;
}

function prismGeometry(array $proposal,array $shape): void {
    $right=$shape['right'];
    $drawing=json_decode($proposal['params']['diagram'],true,flags:JSON_THROW_ON_ERROR);
    prismCheck($proposal['source']==='geometry-diagram' && !array_diff(array_keys($proposal),['source','params','alt']) &&
        !array_diff(array_keys($proposal['params']),['width','height','font','diagram']) &&
        !array_diff(array_keys($drawing),['nodes','segments','angles']) &&
        !preg_match('/reference|answer|volume|surface area|solution|worked|key|response/i',json_encode($proposal)),
        'Send geometry, accessible description and display options only');
    $nodes=$drawing['nodes'];
    $lines=[];
    foreach ($drawing['segments'] as $segment) $lines[$segment['from'].$segment['to']]=$segment;
    $expected=['AB','CA','BC','BE','FE','CF','AD','DF','DE'];
    if (!$right) $expected[]='CH';
    prismCheck(count($nodes)===($right?6:7) && count($drawing['segments'])===count($expected) &&
        !array_diff($expected,array_keys($lines)),'Two triangular faces, three joining edges and the optional altitude');
    $shift=static fn($a,$b)=>[$nodes[$b][0]-$nodes[$a][0],$nodes[$b][1]-$nodes[$a][1]];
    prismCheck($shift('A','D')===$shift('B','E') && $shift('A','D')===$shift('C','F'),
        'The far face must be a translation of the near face');
    $dashed=array_keys(array_filter($lines,static fn($s)=>($s['style']??'')==='dashed'));
    sort($dashed);
    prismCheck($dashed===($right?['AD','DE','DF']:['AD','CH','DE','DF']),
        'Distinguish hidden edges and the interior construction line');
    $foot=$right?'A':'H';
    $angle=$drawing['angles'][0];
    prismCheck(count($drawing['angles'])===1 && $angle['right'] && $angle['vertex']===$foot &&
        $angle['from']==='C' && $angle['to']==='B' && $nodes['C'][0]===$nodes[$foot][0] &&
        $nodes['A'][1]===$nodes['B'][1] && $nodes[$foot][1]===$nodes['A'][1] &&
        $nodes['C'][1]<$nodes[$foot][1] && $nodes[$foot][0]<$nodes['B'][0] &&
        ($right || $nodes[$foot][0]>$nodes['A'][0]),'Mark the perpendicular at the foot of the altitude');
    $dimensions=['AB'=>'base','CA'=>'left','BE'=>'length','FE'=>'rightSide'];
    if (!$right) $dimensions['CH']='height';
    foreach ($dimensions as $edge=>$field) {
        prismCheck($lines[$edge]['label']===$shape[$field].' '.$shape['unit'],'Label the intended edge '.$edge);
    }
}

function prismRoundTrip(array $input,string $volume,string $surface,string $unit,bool $right): void {
    global $DBH;
    $measures=stemStudioPrismMeasures($input['prompt'],$input['referenceKey']);
    prismCheck(($measures['right']??null)===$right && $measures['unit']===$unit,
        'Distinguish a right triangle from a separately measured altitude');
    $proposal=stemStudioPrismDrawing($input['prompt'],$input['referenceKey']);
    prismGeometry($proposal,$measures);
    $diagram=json_decode($proposal['params']['diagram'],true,flags:JSON_THROW_ON_ERROR);
    $labels=array_column($diagram['segments'],'label');
    $printed=array_slice(explode("\n",$input['prompt']),1);
    sort($labels);
    sort($printed);
    prismCheck($labels===$printed && !str_contains($proposal['alt'],$volume) &&
        !str_contains($proposal['alt'],$surface) && !isset($proposal['key']),
        'Propose only the printed measurements, without worked answers or grading data');
    $draft=stemStudioRecoverWorksheetFields(['questions'=>[$input]]);
    prismCheck($draft===stemStudioRecoverWorksheetFields($draft),'Repeated recovery changed the draft');
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true));
    $q=$saved['questions'][0];
    prismCheck($q['type']==='multipart' && array_column($q['parts'],'type')===['number','number'] &&
        array_column($q['parts'],'number')===[$volume,$surface],'Expected separate volume and surface area keys');
    prismCheck($q['prompt']===$input['prompt'] && $q['referenceKey']===$input['referenceKey'] &&
        $q['sourcePage']===$input['sourcePage'] && $q['diagram']===$input['diagram'],
        'Preserve shared measurements, source diagram and private reference');
    prismCheck(str_contains($q['parts'][0]['prompt'],'Volume') && str_contains($q['parts'][0]['prompt'],$unit.'³') &&
        str_contains($q['parts'][1]['prompt'],'Surface area') && str_contains($q['parts'][1]['prompt'],$unit.'²'),
        'State the expected units next to each field');
    prismCheck(!$q['verified'] && !$q['answerVerified'] && empty($q['approved']) &&
        !isset($q['answerSeal']) && !isset($q['answerCheck']) && !isset($q['sourceCheck']) &&
        str_contains($q['sourceWarning'],'diagram') && str_contains($q['sourceWarning'],'tolerance'),
        'Review the original drawing and grading rules after restructuring');
    prismCheck(str_contains(stemStudioCheckDraft($DBH,$saved,true)[0]['error']??'','approve'),
        'Block assignment until approved');
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    $student=stemStudioRender($DBH,$compiled,7,true,false);
    $html=$student['html'];
    prismCheck(empty($student['errors']) && substr_count($html,'block-diagram.png')===1 &&
        substr_count($html,'id="qn1000"')===1 && substr_count($html,'id="qn1001"')===1,
        'Render the illustration once and exactly two answer fields');
    $text=stemStudioPlain($html);
    prismCheck(!isset($student['jsparams']['ans']) && !str_contains($text,$volume) &&
        !str_contains($text,$surface) && !str_contains($text,'Base area:') && !str_contains($text,'Given:'),
        'Do not reveal the worked steps or expected results');
    prismCheck($compiled['points']===$input['points'] && count($student['weights'])===2 &&
        $student['weights'][0]==$input['points']/2 && $student['weights'][1]==$input['points']/2,
        'Split the existing point total equally, including odd totals');
    prismCheck(stemStudioCheckScoring($DBH,$q,$compiled)===2,'Check full and blank submissions');
    $post=$_POST;
    try {
        foreach ([
            [$volume,'',[1,0]],['',$surface,[0,1]],[$surface,$volume,[0,0]],
            // These keys are exact results of the printed lengths.
            [$volume+.004,$surface-.004,[0,0]],[$volume-.006,$surface+.006,[0,0]],
            [$volume.(str_contains($volume,'.')?'0':'.0'),$surface.(str_contains($surface,'.')?'0':'.00'),[1,1]]
        ] as [$v,$a,$expected]) {
            $_POST=['qn1000'=>(string)$v,'qn1001'=>(string)$a];
            $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            prismCheck(empty($score['errors']) && $score['raw']==$expected,
                'Grade both exact quantities independently');
        }
    } finally {
        $_POST=$post;
    }
}

$intro='Determine the volume and the surface area of this triangular prism.';
$base=['title'=>'Synthetic triangular prism','worksheetImport'=>true,'sourcePage'=>3,'type'=>'essay','points'=>3,
    'diagram'=>['id'=>'block-diagram','alt'=>'Stand-in illustration for native answer fields'],
    'prompt'=>$intro."\n3 cm\n4 cm\n5 cm\n7 cm",
    'referenceKey'=>'Volume: 42 cm³; surface area: 96 cm².',
    'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('b',64)]];
stemStudioRecordCheck($base,'blind');
prismCheck(stemStudioVerification($base)===null,'An old essay check cannot approve a merged answer');
prismRoundTrip($base,'42','96','cm',true);
prismRoundTrip(['points'=>1,'prompt'=>"Calculate the surface area and volume of the triangular prism:\n".
    "9 ft\n5 ft\n6 ft\n4 ft\n5 ft",'referenceKey'=>"Surface area: 168 ft^2\nVolume: 108 ft^3"]+$base,
    '108','168','ft',false);
$worked=['points'=>2,'prompt'=>$intro."\n9 ft\n5 ft\n6 ft\n4 ft\n5 ft",
    'referenceKey'=>"Given: triangular base sides 5 ft, 6 ft, and 5 ft; altitude to the 6 ft side is 4 ft; prism length 9 ft.\n".
        "Base area: B = ½(6)(4) = 12 ft²\nVolume: V = Bh = (12)(9) = 108 ft³\n".
        "Surface area: SA = 2B + Ph = 2(12) + (5 + 6 + 5)(9) = 168 ft²"]+$base;
prismRoundTrip($worked,'108','168','ft',false);
foreach (['prism length 9 ft'=>'prism length 4 ft','side is 4 ft'=>'side is 5 ft',
          '5 ft, 6 ft'=>'5 ft, 7 ft','12 ft²'=>'13 ft²','½(6)(4)'=>'½(3)(8)',
          '(12)(9)'=>'(9)(12)','(5 + 6 + 5)'=>'(4 + 6 + 6)','(9) = 168'=>'(8) = 168'] as $before=>$after) {
    $conflict=str_replace($before,$after,$worked['referenceKey']);
    prismCheck(stemStudioPrismMeasures($worked['prompt'],$conflict)===null &&
        stemStudioPrismDrawing($worked['prompt'],$conflict)===null,'Reject conflicting worked detail '.$before);
}
prismRoundTrip(['points'=>4,'prompt'=>$intro."\n4.5 m\n7.5 m\n2.3 m\n6 m",
    'referenceKey'=>"Given: triangular base sides 4.5 m, 6 m, and 7.5 m; prism length 2.3 m.\n".
        "Base area: B = ½(4.5)(6) = 13.5 m²\nVolume: V = Bh = (13.5)(2.3) = 31.05 m³\n".
        "Surface area: SA = 2B + Ph = 2(13.5) + (4.5 + 6 + 7.5)(2.3) = 68.4 m²"]+$base,
    '31.05','68.4','m',true);

foreach ([
    ['approved'=>true],['worksheetImport'=>false],['type'=>'number'],['parts'=>[['type'=>'essay']]],
    ['points'=>0],['points'=>1.5],['points'=>9999],['variants'=>'a,1'],['bestOf'=>1],['correct'=>'A'],
    ['wrong1'=>'B'],['pin'=>['x'=>25,'y'=>60]],['rubric'=>'Explain | 2'],['tableCells'=>[]],
    ['sigfigs'=>2],['tolerance'=>'0.1'],
] as $change) {
    $q=$before=$change+$base;
    stemStudioRecoverPrism($q);
    prismCheck($q===$before,'Leave existing grading choices and unsupported items untouched');
}
foreach ([
    'missing diagram'=>['diagram'=>null],
    'absent solution'=>['referenceKey'=>null],
    'only one response'=>['referenceKey'=>'Volume: 42 cm³'],
    'missing units'=>['referenceKey'=>'Volume: 42; surface area: 96'],
    'wrong power'=>['referenceKey'=>'Volume: 42 cm²; surface area: 96 cm³'],
    'unknown key line'=>['referenceKey'=>"Radius: 3 cm\n".$base['referenceKey']],
    'repeated key'=>['referenceKey'=>$base['referenceKey']."\nVolume: 42 cm³"],
    'wrong units'=>['referenceKey'=>'Volume: 42 m³; surface area: 96 m²'],
    'inconsistent volume'=>['referenceKey'=>'Volume: 42.01 cm³; surface area: 96 cm²'],
    'inconsistent area'=>['referenceKey'=>'Volume: 42 cm³; surface area: 96.01 cm²'],
    'mixed measurements'=>['prompt'=>str_replace('5 cm','5 mm',$base['prompt'])],
    'negative measurement'=>['prompt'=>str_replace('5 cm','-5 cm',$base['prompt'])],
    'too few measurements'=>['prompt'=>$intro."\n3 cm\n4 cm\n7 cm"],
    'work required'=>['prompt'=>$base['prompt']."\nShow your steps."],
    'impossible altitude'=>['prompt'=>$intro."\n1 cm\n2 cm\n3 cm\n9 cm\n8 cm"],
    'empty diagram'=>['diagram'=>[]],
    'conflicting field'=>['number'=>'78'],
    'second drawing'=>['figure'=>'wave'],
    'response unit'=>['units'=>'km'],
    'wrong unit case'=>['referenceKey'=>'Volume: 42 CM³; surface area: 96 CM²'],
    'contradictory given'=>['referenceKey'=>"Given: prism length 125 cm\n".$base['referenceKey']],
    'contradictory calculation'=>['referenceKey'=>"Base area: 5000 cm²\n".$base['referenceKey']],
    'wrong dimensions, same product'=>['referenceKey'=>"Base area: B = ½(2)(6) = 6 cm²\n".$base['referenceKey']],
    'wrong volume factors'=>['referenceKey'=>'Volume: V = Bh = (9)(5) = 42 cm³; surface area: 96 cm².'],
    'wrong surface length'=>['referenceKey'=>'Volume: 42 cm³; surface area: SA = 2B + Ph = 2(6) + (3 + 4 + 5)(17) = 96 cm².'],
    'non-right triangle'=>['prompt'=>$intro."\n3 cm\n4 cm\n4.5 cm\n7 cm",
        'referenceKey'=>'Volume: 42 cm³; surface area: 92.5 cm².'],
] as $reason=>$change) {
    $q=$change+$base;
    stemStudioRecoverPrism($q);
    prismCheck($q['type']==='essay' && empty($q['parts']) && stemStudioVerification($q)===null,
        'Hold for teacher review: '.$reason);
    if ($reason==='inconsistent volume') {
        prismCheck(!$q['verified'] && !$q['answerVerified'] && !isset($q['answerSeal']) &&
            !isset($q['sourceCheck']) && str_contains($q['sourceWarning'],'diagram') &&
            stemStudioPrismDrawing($q['prompt'],$q['referenceKey'])===null,
            'Reject stale verification and avoid offering a contradictory drawing');
        $copy=$q;
        stemStudioRecoverPrism($copy);
        prismCheck($copy===$q,'A second pass must not duplicate the review warning');
    }
}
echo "$prismChecks prism field recovery checks passed\n";
