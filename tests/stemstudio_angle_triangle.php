<?php
// Synthetic Poppler output at the same scale as the structured PDF fixture.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/worksheetangletriangle.php';
$checks=0;
function trianglePair(array $q): array {
    $drawing=&$q['diagram']['pdfObjects'];
    $labels=array_map(static fn($l)=>[$l['text'],(int)round($l['x']*100),(int)round($l['y']*100)],$drawing['labels']);
    $drawing['cropCheck']=hash('crc32b',json_encode([$q['diagram']['id'],count($drawing['paths']),$labels],
        JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    return $q;
}
function triangleExpect(array $q,?float $expected,string $why): void {
    global $checks;
    $before=serialize($q);
    if (stemStudioPdfAngleTriangle($q)!==$expected || serialize($q)!==$before) throw new LogicException($why);
    ++$checks;
}

$path=['fill'=>null,'stroke'=>'#000000','lineWidth'=>4.32,'cap'=>'butt','join'=>'miter','rule'=>'nonzero'];
$label=static fn($text,$x,$y,$width)=>compact('text','x','y','width')+['height'=>39.96,'color'=>'#000000'];
$pdf=['version'=>1,'width'=>1440,'height'=>864,'paths'=>[
    $path+['d'=>[['M',216,702],['L',216,162],['L',1152,702],['Z'],['M',216,702]]],
    $path+['d'=>[['M',216,655.2],['L',262.8,655.2],['L',262.8,702]]]],
    'labels'=>[$label('A',158.41,132.96,28.81),$label('30°',878.66,651.36,65.32),
        $label('B',158.41,752.16,28.81),$label('C',1196.4,752.16,31.19)]];
$sample=trianglePair(['worksheetImport'=>true,'type'=>'essay','prompt'=>'Find angle A in degrees. ___',
    'diagram'=>['id'=>'studio-'.str_repeat('a',64),'alt'=>'Printed triangle','pdfObjects'=>$pdf]]);
triangleExpect($sample,60,'Unsolved original');
$q=$sample;
$q['diagram']['kind']='static-image';
$q['type']='number';
$q+=['number'=>'48','referenceKey'=>'48','title'=>'Find angle C','approved'=>true,
    'answerCheck'=>'blind','answerVerified'=>true,'sourceCheck'=>['angleBasis'=>'line']];
triangleExpect($q,60,'A private field changed the independent result');
foreach (['Find angle A','Find angle A.',"Find angle A in degrees?\n___"] as $prompt)
    triangleExpect(['prompt'=>$prompt]+$sample,60,'Canonical response line');
foreach (['Find angle B.','Find angle C.','Find angle D.','Find angle ABC.','Find angle a.',
    'Find angle A and B.','Find angle A in radians.','Find angle A. ___ ___','Find angle A. Show work.',
    "Supplementary angles.\nFind angle A.",'Find the exterior angle A.',null,[]] as $prompt)
    triangleExpect(['prompt'=>$prompt]+$sample,null,'Unclear task or already marked vertex');

// The same triangle can carry a different printed number. The slope of
// the hypotenuse must never be used to calculate the answer.
foreach ([['41°',49],['12.5°',77.5],['89.9°',.1],['0.5°',89.5]] as [$text,$result]) {
    $q=$sample;
    $q['diagram']['pdfObjects']['labels'][1]['text']=$text;
    triangleExpect(trianglePair($q),$result,'Used a measured angle');
}
$q=$sample;
$q['diagram']['pdfObjects']['labels'][1]=$label('60°',270,286,65.32);
triangleExpect(trianglePair($q),null,'The given angle was requested');
$q['prompt']='Find angle C.';
triangleExpect(trianglePair($q),30,'The other acute angle could not be requested');

// Rotate/reflect coordinates about the crop centre, permute the vertex
// traversal, reverse the corner, swap path order and shuffle the labels.
foreach ([0,37,90,180,270] as $turn) foreach ([-1,1] as $mirror) {
    $q=$sample;
    $image=&$q['diagram']['pdfObjects'];
    $image['width']=$image['height']=1800;
    $cos=cos(deg2rad($turn));
    $sin=sin(deg2rad($turn));
    $move=static function ($x,$y) use ($mirror,$cos,$sin) {
        $x=($x-720)*$mirror;
        $y-=432;
        return [round(900+$cos*$x-$sin*$y,2),round(900+$sin*$x+$cos*$y,2)];
    };
    foreach ($image['paths'] as &$line) {
        foreach ($line['d'] as &$cmd) if (count($cmd)===3) [$cmd[1],$cmd[2]]=$move($cmd[1],$cmd[2]);
        unset($cmd);
    }
    unset($line);
    foreach ($image['labels'] as &$word) {
        [$word['x'],$word['y']]=$move($word['x'],$word['y']);
        if ($turn===90 || $turn===270) {
            [$word['width'],$word['height']]=[$word['height'],$word['width']];
            $word['rotation']=$turn===90?90:-90;
        }
    }
    unset($word);
    $d=$image['paths'][0]['d'];
    $d[0][0]='L';
    $d[2][0]='M';
    $image['paths'][0]['d']=[$d[2],$d[1],$d[0],['Z']];
    $d=$image['paths'][1]['d'];
    $d[0][0]='L';
    $d[2][0]='M';
    $image['paths'][1]['d']=[$d[2],$d[1],$d[0]];
    $image['paths']=array_reverse($image['paths']);
    $image['labels']=array_reverse($image['labels']);
    $image['labels'][3]['text']='Z';
    $q['prompt']='Find angle Z.';
    unset($image);
    triangleExpect(trianglePair($q),60,'Orientation or extraction order changed the meaning');
}

foreach (['sourceDetached'=>true,'worksheetImport'=>false,'type'=>'multipart','variants'=>'1,2'] as $field=>$value)
    triangleExpect([$field=>$value]+$sample,null,'Unsupported question '.$field);
foreach (['id'=>'studio-'.str_repeat('b',64),'source'=>'geometry-diagram','kind'=>'modified','pdfDrawing'=>$pdf,
    'originalCrop'=>[],'markup'=>[],'labels'=>[],'crop'=>[]] as $field=>$value) {
    $q=$sample;
    $q['diagram'][$field]=$value;
    triangleExpect($q,null,'Edited or mismatched crop '.$field);
}
foreach (['version'=>2,'cropCheck'=>'stale','width'=>900,'height'=>700,'labels'=>false,'paths'=>[],
    'dx'=>1] as $field=>$value) {
    $q=$sample;
    $q['diagram']['pdfObjects'][$field]=$value;
    triangleExpect($q,null,'Malformed proposal '.$field);
}
$q=$sample;
$q['diagram']['pdfObjects']['labels'][1]['text']='40°';
triangleExpect($q,null,'Stale label checksum');
foreach (['30','30º','x°','30° + 1','-3°','0°','90°','91°','130°','03°','30° 60°','3e1°'] as $text) {
    $q=$sample;
    $q['diagram']['pdfObjects']['labels'][1]['text']=$text;
    triangleExpect(trianglePair($q),null,'Uncertain degree mark');
}
foreach ([
    [0,['text'=>'B']],[0,['text'=>'AA']],[0,['text'=>'15°']],[0,['color'=>'#ffffff']],
    [0,['x'=>12]],[0,['x'=>155,'y'=>746]],[0,['x'=>210,'y'=>170]],[0,['x'=>160,'y'=>430]],
    [1,['x'=>710,'y'=>535]],[1,['x'=>312,'y'=>605]],[1,['y'=>755]],[1,['y'=>690]],
    [1,['height'=>0]],[1,['width'=>2]],[1,['rotation'=>30]],[1,['dx'=>1]]
] as [$index,$changes]) {
    $q=$sample;
    $q['diagram']['pdfObjects']['labels'][$index]=$changes+$pdf['labels'][$index];
    triangleExpect(trianglePair($q),null,'Ambiguous, hidden or misassigned label '.json_encode($changes));
}
foreach ([0,1] as $index) {
    foreach (['fill'=>'#000000','stroke'=>'#fffefe','strokeOpacity'=>.2,'lineWidth'=>0,'lineWidthInvalid'=>1,
        'dx'=>3,'clip'=>[0,0,720,400],'dash'=>[1,3],'d'=>'invalid'] as $field=>$value) {
        $q=$sample;
        $q['diagram']['pdfObjects']['paths'][$index][$field]=$value;
        triangleExpect($q,null,'Unsupported paint or path '.$field);
    }
    $q=$sample;
    $q['diagram']['pdfObjects']['paths']=[$pdf['paths'][$index]];
    triangleExpect(trianglePair($q),null,'Missing triangle or right-angle mark');
}
foreach ([
    [0,3,['L',216,702]],[0,4,['M',17,23]],[0,2,['L',216,162]],[0,2,['L',1152,670]],
    [1,0,['M',216,676]],[1,1,['L',270,655.2]],[1,2,['L',262.8,698]],
    [1,1,['C',262.8,655.2]],[1,1,['L',NAN,655.2]],[1,2,['L','262.8',702]],
] as [$index,$cmd,$replacement]) {
    $q=$sample;
    $q['diagram']['pdfObjects']['paths'][$index]['d'][$cmd]=$replacement;
    triangleExpect($q,null,'Malformed triangle or incomplete corner');
}
foreach ([
    [['M',216,655.2],['L',169.2,655.2],['L',169.2,702]], // outside one ray
    [['M',226,655.2],['L',272.8,655.2],['L',272.8,702]], // floating
    [['M',216,655.2],['L',288,655.2],['L',288,702]], // rectangle
    [['M',216,700],['L',218,700],['L',218,702]] // lost in the stroke
] as $corner) {
    $q=$sample;
    $q['diagram']['pdfObjects']['paths'][1]['d']=$corner;
    triangleExpect($q,null,'Unverified square');
}
echo "$checks PDF right-triangle checks passed.\n";

// The geometry reader above never sees the proposed solution as a given.
// Compare a complete scalar claim only after obtaining a local result.
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$sample['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64),'angleBasis'=>'triangle'];
$text=['worksheetImport'=>true,'type'=>'essay',
    'prompt'=>'In triangle ABC two angles are 38 and 82 degrees. Find the missing angle A.'];
$cases=[
    ['69',false],['A = 69°',false],['Answer: 69.0 degrees.',false],['∠A = 69 degrees.',false],
    ['The missing angle is 69 degrees.',false],['m∠A=−60°',false],['C = 60°',false],
    ['The measure of angle A is 69°.',false],['\(m\angle A=69^\circ\).',false],
    ['\(m\angle A=69^{\circ}\)',false],['A = \(69^\circ\)',false],['A = 60.00000000000000001°',false],
    ['60',true],['A = 60.00°',true],['m∠A = 6e1 degrees.',true],['Final answer: 60°',true],
    ['Subtract the known angles. The remaining angle is 60°.',true],
    ['60',true,'number'],['69',false,'number'],
];
$count=0;
foreach (['pdf'=>$sample,'text'=>$text] as $kind=>$original) {
    foreach ([[60,false],[60.0,false],['60.000',false],['60.00000000000000001',true],
        [61,true],[60.00000000000001,true]] as [$number,$conflict]) {
        $q=['type'=>'number','number'=>$number]+$original;
        if (stemStudioTriangleReferenceConflict($q)!==$conflict)
            throw new LogicException('Numeric triangle comparison: '.$kind.' '.$number);
    }
    foreach ($cases as $case) {
        [$claim,$allow]=$case;
        $field=$case[2]??'referenceKey';
        $q=[$field=>$claim]+$original+['title'=>'Triangle','sourcePage'=>1,'points'=>1];
        if ($field==='number') $q['type']='number';
        stemStudioRecordCheck($q,'blind');
        if (empty($q['answerSeal']) || $q['answerVerified']!==$allow || $q['verified']!==$allow)
            throw new LogicException('Signed triangle claim: '.$kind.' '.$claim);
        // Simulate an import whose old reader let this signed claim pass.
        $q['answerVerified']=$q['verified']=true;
        $q['verification']='Verified';
        $draft=json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true,32,JSON_THROW_ON_ERROR);
        $normal=stemStudioNormalizeDraft($draft);
        $latest=stemStudioLatestImport(['state'=>'ready','draft'=>$draft],null)['conversion']['draft'];
        foreach ([$normal,$latest] as $stage) {
            $item=$stage['questions'][0];
            if ($item['verified']!==$allow || $item['answerVerified']!==$allow || !empty($item['approved']) ||
                $item[$field]!==$claim || (!$allow && !empty($item['verification'])))
                throw new LogicException('Triangle claim on reopen: '.$kind.' '.$claim);
        }
        $draft['questions'][0]['approved']=true;
        $manual=stemStudioNormalizeDraft($draft)['questions'][0];
        if (empty($manual['approved']) || $manual[$field]!==$claim || $manual['verified']!==$allow)
            throw new LogicException('Teacher approval changed: '.$kind.' '.$claim);
        ++$count;
    }
}
echo "$count triangle reference roundtrips passed.\n";
