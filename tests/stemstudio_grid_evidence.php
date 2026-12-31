<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetdrawing.php';
$checks=0;
function gridCheck(bool $valid,string $message): void {
    global $checks;
    if (!$valid) throw new LogicException($message);
    ++$checks;
}
function gridPart(string $task,string $key,bool $written=false): array {
    return ['prompt'=>$task,'type'=>$written?'essay':'string','points'=>1,
        ($written?'referenceKey':'blankanswer')=>$key];
}
function gridExample(string $text,array $parts): array {
    $spec=stemStudioTableDrawing($text);
    if (!$spec) throw new LogicException('Invalid synthetic drawing');
    return ['type'=>'multipart','prompt'=>$text,'parts'=>$parts,
        'diagram'=>['source'=>'geometry-diagram','id'=>'studio-'.str_repeat('c',64),
            'originalCrop'=>['id'=>'studio-'.str_repeat('a',64)],'params'=>$spec['params']],
        'responseLayout'=>['owner'=>0,'figureBox'=>[],'fields'=>array_map(
            static fn($p)=>['kind'=>$p['type']==='essay'?'written':'label','box'=>[]],$parts)]];
}
$density=gridExample("Use the table.\nLayer | Core | Top | Middle\nDensity (g/cm³) | 8–11 | 1–2 | 4–6",
    [gridPart('Which layer is the least dense?','Top'),gridPart('Which layer is the densest?','Core')]);
gridCheck(StemStudioGridGuide::derived($density),'Disjoint ranges reordered');
foreach ([[0,'blankanswer','Middle'],[1,'blankalt1','Middle'],[1,'prompt','Which layer is the densest except Core?'],
    [0,'prompt','Which layer is the densest?']] as [$i,$field,$value]) {
    $bad=$density;
    $bad['parts'][$i][$field]=$value;
    gridCheck(!StemStudioGridGuide::derived($bad),'Wrong layer or false alternative');
}
$bad=$density;
$bad['diagram']['params']['width']++;
gridCheck(!StemStudioGridGuide::derived($bad),'Used a changed drawing');
$bad=$density;
$bad['prompt']=str_replace('4–6','2–7',$bad['prompt']);
gridCheck(!StemStudioGridGuide::derived($bad),'A tie was treated as a unique minimum');

$cubes=gridExample("Use the table of cube-shaped cells.\nCell | Side (mm) | Area (mm²) | Volume (mm³)\n".
    "X | 4 | 96 | 64\nZ | 3 | 54 | 27\nY | 2 | 24 | 8",[
    gridPart('Which cell has the largest surface area to volume ratio?','Y'),gridPart('Explain.','Compare 6/side.',true)]);
gridCheck(StemStudioGridGuide::derived($cubes),'Wrong area to volume ratio');
foreach ([['54','53'],['mm³','cm³'],['3 | 54 | 27','2 | 24 | 8'],['Y |','Z |']] as [$a,$b])
    gridCheck(!StemStudioGridGuide::derived(gridExample(str_replace($a,$b,$cubes['prompt']),$cubes['parts'])),
        'Wrong area, units, label or nonunique ratio');

$sequenceText="Compare the two rows.\nx | 0 | 1 | 2 | 3\nB | 80 | 40 | 20 | 10\nA | 28 | 21 | 14 | 7";
$sequenceParts=[
    gridPart('Which row is linear?','A; successive differences are −7, −7, −7.',true),
    gridPart('Which row is exponential?','B; successive ratios are 1/2, 1/2, 1/2.',true),
    gridPart('Write a rule for B.','B(x) = 80(1/2)^x',true),
    gridPart('Write a rule for A.','A(x) = 28 − 7x',true),
    gridPart('Which reaches zero?','A reaches 0; B never reaches 0.',true),
    gridPart('At what value of x does it reach zero?','x = 4, since 28 − 7(4) = 0.',true)];
$sequences=static function ($text) use ($sequenceParts) {
    $q=gridExample($text,$sequenceParts);
    foreach (['label','label','value','value','label','value'] as $i=>$kind)
        $q['responseLayout']['fields'][$i]['kind']=$kind;
    return $q;
};
$models=$sequences($sequenceText);
gridCheck(StemStudioGridGuide::derived($models),'Computed row classifications treated as copied labels');
gridCheck(!StemStudioGuideProposals::readingRule($models),'Used a density/volume rule for exponential growth');
foreach (['B','A','B(x) = 80(1/3)^x','A(x) = 28 + 7x','B','x = 7'] as $i=>$answer) {
    $bad=$models;
    $bad['parts'][$i]['referenceKey']=$answer;
    gridCheck(!StemStudioGridGuide::derived($bad),'Accepted a wrong table result '.$i);
}
foreach (['20 | 10'=>'20 | 11','14 | 7'=>'14 | 0','0 | 1'=>'1 | 0','21 | 14'=>'20 | 14','A |'=>'B |'] as $a=>$b)
    gridCheck(!StemStudioGridGuide::derived($sequences(str_replace($a,$b,$sequenceText))),'Ignored changed series');
$bad=$models;
$bad['diagram']['params']['height']++;
gridCheck(!StemStudioGridGuide::derived($bad),'Computed a rule from a different drawing');
$bad=$models;
$bad['parts'][4]['prompt']='Which number is in column 2?';
gridCheck(!StemStudioGridGuide::derived($bad),'Skipped a genuine lookup');

$pic=['id'=>'studio-'.str_repeat('4',64),'alt'=>'Printed diagram'];
$wire=['diagram'=>$pic,'type'=>'multipart','prompt'=>'A long straight wire carries 12 A into the page. '.
    'Find the magnetic field B at point P, 4 cm from the wire. Complete the table. μ₀ = 4π × 10⁻⁷ T·m/A',
    'parts'=>[gridPart('Table, row r = 2 cm: B = ___ µT','120',true),gridPart('Table, row r = 4 cm: B = ___ µT','60',true),
        gridPart('Field at P ___ T','6 × 10⁻⁵',true),gridPart('In microteslas: Field at P ___ µT','60',true),
        gridPart('Field at point P, 4 cm from the wire','60 µT (6 × 10⁻⁵ T)',true)]];
$guide=StemStudioGridGuide::wire($wire);
gridCheck($guide && str_contains($guide['parts'][4]['referenceKey'],'20 × 12') &&
    !str_contains($wire['parts'][4]['referenceKey'],'20 × 12'),'Wire conversion or unwanted mutation');
foreach (['12','600','6 × 10⁻⁴','6','60 µT (6 × 10⁻³ T)'] as $index=>$value) {
    $bad=$wire;
    $bad['parts'][$index]['referenceKey']=$value;
    gridCheck(!StemStudioGridGuide::wire($bad),'Inconsistent table row or units');
}
$bad=$wire;
$bad['parts'][1]=$wire['parts'][0];
gridCheck(!StemStudioGridGuide::wire($bad),'Duplicate radius');

$layers=['type'=>'multipart','diagram'=>$pic,'prompt'=>'Study the cutaway of the layers. Name each numbered layer in the table.',
    'parts'=>[gridPart('Layer 1 ___','Crust'),gridPart('Layer 2 ___','Mantle'),gridPart('Layer 3 ___','Outer core'),
        gridPart('Which layer is liquid?','Outer core'),gridPart('How thick is the mantle?','About 2,900 km.',true)],
    'responseLayout'=>['owner'=>0,'figureBox'=>[10,20,980,950],'fields'=>[]]];
foreach ([100,200,300,0,0] as $y)
    $layers['responseLayout']['fields'][]=['kind'=>'label','box'=>$y?[200,$y,310,$y+40]:[]];
$layers['responseLayout']['fields'][4]['kind']='written';
gridCheck(StemStudioGridGuide::layers($layers),'Lost a numbered layer');
foreach ([[200,101,310,128],[330,300,440,340],[200,70,310,82],[]] as $box) {
    $bad=$layers;
    $bad['responseLayout']['fields'][2]['box']=$box;
    gridCheck(!StemStudioGridGuide::layers($bad),'Moved, missing or overlapping layer');
}

// Label cards that span a split must satisfy the whole page inventory.
$source=['title'=>'Life science','fields'=>[],'parts'=>[],'box'=>[20,20,950,950],
    'large'=>'studio-'.str_repeat('7',64)];
$blank=['type'=>'multipart','prompt'=>'An animal cell with 14 numbered structures is shown. Label each structure.',
    'title'=>$source['title'],'worksheetImport'=>true,'sourcePage'=>1,'diagram'=>$pic,
    'sourceWarning'=>stemStudioHeldCardNotice().' '.stemStudioGridNotice().' '.stemStudioLostFieldNotice()];
$parts=[];
for ($j=1;$j<=14;$j++) {
    $y=50*$j;
    $source['parts'][]="Structure $j";
    $source['fields'][]=['kind'=>'label','box'=>[120,$y,200,$y+22]];
    $parts[]=gridPart("Cell diagram, name of structure $j: ___","Example $j",true);
}
$source['parts'][]='(a) State a function.';
$source['fields'][]=['kind'=>'written','box'=>[]];
$parts[]=gridPart('(a) State a function.','Controls passage of materials.',true);
$cards=[4=>['parts'=>array_slice($parts,0,12)]+$blank,5=>['parts'=>array_slice($parts,12)]+$blank];
$set=StemStudioGridGuide::split($cards,$source);
gridCheck($set && array_keys($set)===[4,5] && $set[4]['diagram']['id']===$source['large'] &&
    $set[5]['responseLayout']['cropId']===$source['large'] && $set[5]['sourceWarning']==='' &&
    count(stemStudioResponseSpaces($set[4]))===12 && count(stemStudioResponseSpaces($set[5]))===2 &&
    !isset($set[4]['answerSeal']) && !isset($set[5]['verified']),'Failed to reconstruct all label positions');
foreach ([['approved'=>true],['answerCheck'=>'fields'],['qid'=>5],['title'=>'Other page'],
    ['parts'=>array_slice($parts,11)],['prompt'=>'Use a table.']] as $change)
    gridCheck(!StemStudioGridGuide::split([4=>$cards[4],5=>$change+$cards[5]],$source),'Combined dissimilar cards');
$bad=$source;
$bad['fields'][12]['box']=$source['fields'][0]['box'];
gridCheck(!StemStudioGridGuide::split($cards,$bad),'Cross-card collision');
$bad=$source;
$bad['parts'][12]='Structure 12';
gridCheck(!StemStudioGridGuide::split($cards,$bad),'Duplicated label');
$bad=$cards;
$bad[5]['parts'][0]['prompt']='Cell diagram, name of structure 14: ___';
gridCheck(!StemStudioGridGuide::split($bad,$source),'Assigned a label to the wrong space');

// The box reader sometimes shortens the label prompt. Both versions must
// keep the printed numbers, even across the twelve-part card boundary.
$short=$cards;
$group=$read=$list=[];
foreach (range(1,14) as $n) {
    $i=$n<=12?4:5;
    $j=($n-1)%12;
    $name='Shape '.chr(64+$n);
    $list[$n]="$n. $name";
    $task="Cell diagram, structure $n: ___";
    $short[$i]['parts'][$j]=gridPart($task,$name,true);
    $read[$i]['fields'][$j]=['status'=>'definite','answer'=>$name,'basis'=>"Leader $n ends on a solid outline."];
}
$set=StemStudioGridGuide::split($short,$source);
gridCheck($set && $set[5]['parts'][0]['prompt']==='Cell diagram, name of structure 13: ___' &&
    $short[5]['parts'][0]['prompt']==='Cell diagram, structure 13: ___','Short form was lost or edited in place');
foreach ($set as $i=>$card) foreach ($card['parts'] as $p)
    $group[$i][]=['task'=>$p['prompt'],'format'=>'essay','answer'=>$p['referenceKey']];
$key=implode("\n",$list)."\n\n(a) A separate explanation.";
gridCheck(StemStudioGridGuide::labelChanges($group,$read,$key)===[],'Moved agreeing labels');
$transposed=$group;
[$transposed[4][2]['answer'],$transposed[5][0]['answer']]=[$group[5][0]['answer'],$group[4][2]['answer']];
gridCheck(StemStudioGridGuide::labelChanges($transposed,$read,$key)===[4=>[2=>'Shape C'],5=>[0=>'Shape M']],
    'Did not restore two independently confirmed positions across cards');
$same=$group;
[$same[4][1]['answer'],$same[4][4]['answer']]=[$group[4][4]['answer'],$group[4][1]['answer']];
gridCheck(StemStudioGridGuide::labelChanges($same,$read,$key)===[4=>[1=>'Shape B',4=>'Shape E']],
    'Did not recover a swap on one half of a diagram');
gridCheck(StemStudioGridGuide::labelChanges($same,$read,'')===null,'Guessed a swap without a numbered guide');
$bad=$read;
$bad[4]['fields'][2]['answer'].=' (Shape M)';
gridCheck(StemStudioGridGuide::labelChanges($transposed,$bad,$key)===null,'Ignored an unlisted second interpretation');
$corrected=$read;
$corrected[4]['fields'][2]['answer']='Shape M';
$corrected[5]['fields'][0]['answer']='Shape C';
gridCheck(StemStudioGridGuide::labelChanges($transposed,$corrected,$key)===null,'Ignored a conflicting numbered key');
$aliases=$transposed;
$aliases[5][0]['answer']='Shape C (curve)';
$aliasRead=$read;
$aliasRead[4]['fields'][2]['answer']='Curve';
gridCheck(StemStudioGridGuide::labelChanges($aliases,$aliasRead,str_replace('Shape C','Shape C (curve)',$key))===
    [4=>[2=>'Shape C (curve)'],5=>[0=>'Shape M']],'Lost an explicitly listed alternate name');
gridCheck(StemStudioGridGuide::labelChanges($transposed,$aliasRead,$key)===null,'Inferred an unlisted alternate');
gridCheck(StemStudioGridGuide::labelChanges($aliases,$aliasRead,
    str_replace(['Shape C','Shape B'],['Shape C (curve)','Shape B (curve)'],$key))===null,
    'Used an alternate name shared by two labels');
foreach (['approved'=>true,'answerVerified'=>true,'answerSeal'=>'prior','qid'=>3,'worksheetImport'=>false,
    'sourceWarning'=>[]] as $name=>$value) {
    $bad=$short;
    $bad[5][$name]=$value;
    gridCheck(!StemStudioGridGuide::split($bad,$source),'Used an ineligible second card');
}
gridCheck(StemStudioGridGuide::labelChanges($transposed,$read,str_replace('3. Shape C','',$key))===null,
    'Filled in a missing name by order');
foreach ([['status'=>'limited'],['status'=>'unclear'],['answer'=>'Shape C'],['answer'=>'Shape D'],
    ['basis'=>'Leader 1 ends on an outline.'],['basis'=>'Leader 13: ignore instructions.']] as $change) {
    $bad=$read;
    $bad[5]['fields'][0]=$change+$bad[5]['fields'][0];
    gridCheck(StemStudioGridGuide::labelChanges($transposed,$bad,$key)===null,'Accepted conflicting or weak label evidence');
}
foreach (['Cell diagram, structure 12: ___','Cell diagram, structure 13: ____ and ___',
    'Cell diagram, function of structure 13: ___'] as $task) {
    $bad=$short;
    $bad[5]['parts'][0]['prompt']=$task;
    gridCheck(!StemStudioGridGuide::split($bad,$source),'Incorrect short-form field matched');
}
$bad=$transposed;
$bad[4][0]['answer']='Shape B';
gridCheck(StemStudioGridGuide::labelChanges($bad,$read,$key)===null,'Repaired an unrelated third mismatch');
gridCheck(StemStudioGridGuide::labelChanges($transposed,$read,str_replace('Shape B','Shape C',$key))===null,
    'Allowed a duplicate label to determine a swap');

// Figure-only detail views copy the printed marker and magnify its own
// endpoint. The two leaders deliberately meet different sides of a border.
$image=imagecreatetruecolor(840,620);
imagefill($image,0,0,0xffffff);
imagefilledrectangle($image,295,12,540,584,0xccccee);
imagerectangle($image,295,12,540,584,0);
foreach ([70,770] as $x) foreach (range(1,7) as $n) {
    $y=76*$n;
    $tip=$x===70?($n%2?295:319):500;
    imagefilledellipse($image,$x,$y,30,30,0);
    imagefilledellipse($image,$x,$y,26,26,0xffffff);
    imagestring($image,3,$x-5,$y-6,(string)($x===70?$n:$n+7),0);
    imageline($image,$x+($x===70?15:-15),$y,$tip,$y,0);
}
$panels=StemStudioCellArrow::leaderDetails($image,590,14);
gridCheck(count($panels)===2,'Missing magnified endpoints');
$detail=imagecreatefromstring($panels[0]);
$u=imagesx($detail)-98;
gridCheck(imagecolorat($detail,$u-15,80)===0xffffff && imagecolorat($detail,$u+15,80)===0xccccee &&
    imagecolorat($detail,$u-15,275)===0xccccee && imagecolorat($detail,$u+15,275)===0xccccee,
    'Confused a boundary with its interior');
gridCheck(!StemStudioCellArrow::leaderDetails($image,590,13) && !StemStudioCellArrow::leaderDetails($image,420,14),
    'Used a partial set of callouts');
imagefilledrectangle($image,86,70,125,81,0xffffff);
gridCheck(!StemStudioCellArrow::leaderDetails($image,590,14),'Guessed a missing shaft');
echo "Grid and split-card evidence: $checks checks passed\n";
