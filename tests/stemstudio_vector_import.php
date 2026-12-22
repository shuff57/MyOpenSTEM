<?php
// Feed only the synthetic examples from tests/stemstudio_vector_import.py.
// The inventory, two actual Poppler scales, image crop and drawing reader are
// real. The model and image store are local doubles. No qimage files are made.
if (PHP_SAPI !== 'cli') exit(2);
require_once __DIR__.'/../includes/worksheetinventory.php';
require_once __DIR__.'/../includes/stemstudiostructured.php';
require_once __DIR__.'/../includes/stemstudiotemplatepage.php';
require_once __DIR__.'/../includes/stemstudiovector.php';
require_once __DIR__.'/../includes/stemstudioapproval.php';
require_once __DIR__.'/../includes/worksheetfieldkeys.php';

$CFG['GEN']['stem_worksheet_cheaper_key_file'] = 'unused';
StemStudioWorksheetModels::$active = true;
$files = $assets = $calls = [];
$checks = $writes = 0;
function vectorImportCheck(bool $ok, string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function vectorImportFile(string $bytes): string {
    global $files;
    $file = tmpfile();
    if (!$file || fwrite($file, $bytes) !== strlen($bytes)) throw new RuntimeException('Temporary file failed');
    fflush($file);
    $files[] = $file;
    return stream_get_meta_data($file)['uri'];
}

// Mirror the actual saved ID, including normalization of the crop's PNG.
function stemStudioSaveImage(string $bytes): string {
    global $assets, $writes;
    $im = imagecreatefromstring($bytes);
    imagesavealpha($im, true);
    ob_start();
    imagepng($im);
    $png = ob_get_clean();
    $id = 'studio-'.hash('sha256', $png);
    $assets[$id] = $png;
    ++$writes;
    return $id;
}
function stemStudioKeyImages(array $questions, array $cards): array {
    global $assets;
    $images = [];
    foreach ($cards as $card) {
        $id = $questions[$card['index']]['diagram']['id'];
        $images[$id] = ['type'=>'image','source'=>['type'=>'base64','media_type'=>'image/png',
            'data'=>base64_encode($assets[$id])]];
    }
    return array_values($images);
}
function stemStudioModel($instruction, $payload, $role, $schema, $images): array {
    global $rows, $calls;
    $calls[] = array_key_first($payload);
    if (isset($payload['page'])) return ['results'=>$rows];
    vectorImportCheck(isset($payload['cards']) && count($images)>=3, 'Missing visual audit');
    return ['results'=>array_map(fn($row)=>['index'=>$row['index'],'matches'=>true,'clean'=>true,'supported'=>true,
        'evidence'=>'The diagram and printed response are present in this position.','responseCount'=>1,
        'credit'=>['total'=>'','parts'=>[]]], $rows)];
}

function vectorInventory(string $pdf, int $page, array $boxes, array $answerBox=[]): array {
    global $rows, $calls;
    static $scans = [];
    $n = (string)$page;
    $path = $scans[$pdf][$page] ??= vectorImportFile(stemStudioPdfProcess(['/usr/bin/pdftoppm',
        '-f',$n,'-l',$n,'-scale-to','1800','-png','-singlefile',$pdf], 13000000));
    $rows = $calls = [];
    foreach ($boxes as $i=>$box) {
        $rows[] = ['index'=>$i,'label'=>(string)($i+1),'kind'=>'schematic','settings'=>'','parts'=>[],
            'owner'=>0,'responses'=>[['kind'=>$answerBox?'label':'written','box'=>$answerBox]],'directions'=>'',
            'prompt'=>$answerBox?'Write the letter at the right angle in the box.':'Describe feature '.($i+1).' of this drawing.',
            'box'=>$box,'credit'=>['total'=>'','parts'=>[]]];
    }
    $draft = stemStudioInventoryPage($path, $page, 'Observations', true);
    vectorImportCheck($draft && $calls===['page','cards'], 'Expected an audited inventory');
    return [$draft, [$page=>$path]];
}

function vectorExpect(string $name, ?array $drawing, ?array $expected, array $dimensions): void {
    if (!$expected) {
        vectorImportCheck($drawing===null, "$name incorrectly offered an editor");
        return;
    }
    [$count,$labels] = $expected;
    vectorImportCheck($drawing && $drawing['version']===1 && count($drawing['paths'])===$count &&
        array_column($drawing['labels'],'text')===$labels, "$name lost objects or imported hidden words");
    vectorImportCheck([$drawing['width'],$drawing['height']]===$dimensions, "$name changed crop dimensions");
    if (isset($expected[2])) {
        foreach ($drawing['labels'] as $label) {
            $angle=in_array($label['text'],['Speed','(m/s)'],true)?$expected[2]:null;
            vectorImportCheck(($label['rotation']??null)===$angle,"$name changed the reading direction");
        }
    }
}

function vectorPrepare(string $name, array $draft, string $pdf, array $scans, array $expect): array {
    global $assets, $calls, $writes;
    $before = $draft;
    $traffic = [$calls, $writes];
    stemStudioPreparePdfDrawings($draft, $pdf, $scans);
    $reopen = $unchanged = $draft;
    stemStudioPreparePdfDrawings($reopen, $pdf, $scans);
    vectorImportCheck($reopen===$draft && [$calls,$writes]===$traffic, "$name repeated work, model call or image write");
    foreach ($expect as $i=>$expected) {
        $q = $draft['questions'][$i];
        $diagram = $q['diagram'];
        $png = $assets[$before['questions'][$i]['diagram']['id']] ?? '';
        $dimensions = $png ? array_slice(getimagesizefromstring($png),0,2) : [];
        vectorExpect("$name automatic $i", $diagram['pdfObjects'] ?? null, $expected, $dimensions);
        if ($expected) {
            unset($unchanged['questions'][$i]['diagram']['pdfObjects']);
            $packets = static fn($item)=>[stemStudioKeyRequest($item, $i), stemStudioBlindProblem($item, $i),
                stemStudioFieldRequests($item)];
            vectorImportCheck($packets($q)===$packets($before['questions'][$i]),
                "$name changed the writer or solver request");
        }
    }
    vectorImportCheck($unchanged===$before, "$name changed image, key, response positions, review status or an unrelated field");
    return $draft;
}

$documents = json_decode(stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$pdf = array_map(static fn($encoded)=>vectorImportFile(base64_decode($encoded, true)), $documents);
$whole = [100,200,900,800];
$left = [0,200,500,800];
$right = [500,200,1000,800];
$triangle = [3,['A','B','C']];
$cell = [4,['1','2']];
$graphLabels = ['Speed','(m/s)','0','1','2','Time','(s)','3'];
$examples = [
    'V1'=>[1,$whole,$triangle], 'V2'=>[1,$whole,$cell],
    'axis-up'=>[1,$whole,[2,$graphLabels,-90]], 'axis-down'=>[1,$whole,[2,$graphLabels,90]],
    'axis-diagonal'=>[1,$whole,null], 'alternateUp'=>[1,$whole,null], 'alternateDown'=>[1,$whole,null],
    'odd'=>[1,[101,211,892,796],$triangle], 'second'=>[2,$whole,$cell],
    'curved'=>[1,$whole,[1,[]]], 'reverse'=>[1,$whole,[4,['A','SCALE','B','C']]],
    'thin'=>[1,$whole,[3,['A','x','B','C']]], 'underline'=>[1,$whole,null],
    'words'=>[1,$whole,[3,['A','Time','(s)','B','C']]],
    'sameText'=>[1,$whole,$triangle], 'offCrop'=>[1,$whole,$triangle],
    'substitute'=>[1,$whole,null], 'substituteDigit'=>[1,$whole,null],
    'substituteWord'=>[1,$whole,null], 'otherLabel'=>[1,$whole,null], 'swapped'=>[1,$whole,null],
    'scan'=>[1,$whole,null], 'shading'=>[1,$whole,null], 'covered'=>[1,$whole,null],
    'ocr'=>[1,$whole,null], 'complex'=>[1,$whole,null], 'otherPage'=>[2,$whole,null],
];
foreach ($examples as $name=>[$page,$box,$expected]) {
    $path = $pdf[$name];
    [$draft,$scans] = vectorInventory($path, $page, [$box]);
    $prepared = vectorPrepare($name, $draft, $path, $scans, [$expected]);
    // Use the manual API wrapper with the actual preview dimensions. The
    // inventory image is a different scale and must keep its original ID.
    $preview = base64_decode(stemStudioCropPreview($path, $page)['png'], true);
    [$width,$height] = getimagesizefromstring($preview);
    [$l,$t,$r,$b] = $box;
    $x = intdiv($width*$l, 1000);
    $y = intdiv($height*$t, 1000);
    $w = intdiv($width*$r+999, 1000)-$x;
    $h = intdiv($height*$b+999, 1000)-$y;
    try {
        $drawing = stemStudioPdfDrawing($path, $page, [$x,$y,$w,$h], [$width,$height]);
    } catch (InvalidArgumentException $error) {
        if ($expected) throw $error;
        $drawing = null;
    }
    vectorExpect("$name manual", $drawing, $expected, [$w,$h]);
    // Known endpoints measured from the upper left in PDF points. The odd
    // page exercises floor/ceil rounding of the four nonintegral crop edges.
    $starts = ['V1'=>[112,129,500], 'V2'=>[158,207,500], 'odd'=>[112,130,501]];
    if (isset($starts[$name])) {
        [$px,$py,$pageWidth] = $starts[$name];
        $objects = $prepared['questions'][0]['diagram']['pdfObjects'];
        [$sx,$sy] = $name==='odd' ? [181,304] : [180,288];
        foreach ([[$objects,1800,$sx,$sy],[$drawing,2000,$x,$y]] as [$art,$scale,$leftEdge,$topEdge]) {
            [$op,$u,$v] = $art['paths'][0]['d'][0];
            vectorImportCheck($op==='M' && abs($u-($px*$scale/$pageWidth-$leftEdge))<.05 &&
                abs($v-($py*$scale/$pageWidth-$topEdge))<.05, "$name moved a diagram endpoint at $scale");
        }
    }
}

// Valid repeated crops may share work, but each independent question owns
// its copy. A different region or page cannot borrow the first result by ID.
foreach (['shared','repeated','samePage','otherPage'] as $name) {
    $file = $pdf[$name==='shared'?'V1':$name];
    if ($name==='otherPage') {
        [$draft,$scans] = vectorInventory($file, 1, [$whole]);
        [$second,$more] = vectorInventory($file, 2, [$whole]);
        $draft['questions'][] = $second['questions'][0];
        $scans += $more;
    } else {
        [$draft,$scans] = vectorInventory($file, 1, $name==='shared'?[$whole,$whole]:[$left,$right]);
    }
    [$one,$two] = $draft['questions'];
    vectorImportCheck($one['diagram']['id']===$two['diagram']['id'], "$name needs identical raster bytes");
    $other = in_array($name,['shared','repeated'],true)?$triangle:null;
    $prepared = vectorPrepare($name, $draft, $file, $scans, [$triangle,$other]);
    if ($other) {
        $prepared['questions'][0]['diagram']['pdfObjects']['labels'][0]['text'] = 'X';
        vectorImportCheck($prepared['questions'][1]['diagram']['pdfObjects']['labels'][0]['text']==='A',
            "$name linked the two copies");
        $edited = $prepared;
        stemStudioPreparePdfDrawings($edited, $file, $scans);
        vectorImportCheck($edited===$prepared, "$name replaced existing teacher objects");
    }
    if ($name==='otherPage') {
        // Even a real audit of another page containing the identical PNG
        // cannot supply missing provenance for this copy.
        vectorImportCheck($one['sourceCheck']!==$two['sourceCheck'], 'Page hashes should differ');
        $stale = $draft;
        $stale['questions'][0]['sourceCheck'] = $two['sourceCheck'];
        vectorPrepare('borrowed source check', $stale, $file, $scans, [null,null]);
    }
    $draft['questions'] = [$two,$one];
    vectorPrepare("$name reversed", $draft, $file, $scans, [$other,$triangle]);
}

// The response box lies just inside the printed rectangle. Coordinates
// belong to the original bitmap even when the teacher can edit its lines.
$slot = [720,490,840,550];
[$withBox,$scans] = vectorInventory($pdf['answerBox'], 1, [$whole], $slot);
$q = $withBox['questions'][0];
vectorImportCheck(($q['responseLayout']['cropId']??'')===$q['diagram']['id'] &&
    stemStudioResponseSpaces($q)===[1=>$slot], 'Missing answer space in source fixture');
vectorPrepare('answer position', $withBox, $pdf['answerBox'], $scans, [[4,['A','B','C']]]);
$withBox['questions'][0]['responseLayout']['cropId'] = 'studio-'.str_repeat('7',64);
vectorPrepare('stale answer position', $withBox, $pdf['answerBox'], $scans, [null]);

[$base,$scans] = vectorInventory($pdf['V1'], 1, [$whole]);
[$clipped,$area] = vectorInventory($pdf['V1'], 1, [[183,200,900,800]]);
vectorPrepare('cut label', $clipped, $pdf['V1'], $area, [null]);
$seed = $base['questions'][0];
$changes = [
    'no check'=>['sourceCheck'=>null],
    'missing page hash'=>['sourceCheck'=>['pageHash'=>null]],
    'old check'=>['sourceCheck'=>['version'=>0]],
    'wrong check'=>['sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('f',64)]],
    'already approved'=>['approved'=>true],
    'verified'=>['verified'=>true],
    'answer verified'=>['answerVerified'=>true],
    'checked answer'=>['answerCheck'=>'independent'],
    'sealed answer'=>['answerSeal'=>'existing'],
    'detached'=>['sourceDetached'=>true],
    'not imported'=>['worksheetImport'=>false],
    'other page'=>['sourcePage'=>2],
    'missing source page'=>['sourcePage'=>null],
    'invalid page'=>['sourcePage'=>'1'],
    'changed crop'=>['diagram'=>['id'=>'studio-'.str_repeat('9',64)]],
    'different region'=>['responseLayout'=>['figureBox'=>[101,200,901,800]]],
    'off page'=>['responseLayout'=>['figureBox'=>[-1,200,900,800]]],
    'missing bounds'=>['responseLayout'=>['figureBox'=>null]],
    'fractional edge'=>['responseLayout'=>['figureBox'=>[100.25,200,900,800]]],
    'existing drawing'=>['diagram'=>['pdfDrawing'=>['version'=>1]]],
    'previous crop'=>['diagram'=>['originalCrop'=>$seed['diagram']]],
    'manual markup'=>['diagram'=>['markup'=>['layers'=>[]]]],
    'existing controls'=>['diagram'=>['source'=>'geometry-diagram','params'=>[]]],
    'book figure'=>['diagram'=>['bookRecipe'=>['version'=>1]]],
    'missing field'=>['responseLayout'=>['fields'=>null]],
];
foreach ($changes as $name=>$change) {
    $draft = $base;
    $draft['questions'][0] = array_replace_recursive($seed,$change);
    vectorPrepare($name, $draft, $pdf['V1'], $scans, [null]);
}
vectorPrepare('image upload', $base, $scans[1], $scans, [null]);
vectorPrepare('wrong page index', $base, $pdf['V1'], [2=>$scans[1]], [null]);

// A passing shared crop cannot stand in for the checks on its neighbors.
$mixed = $base;
$mixed['questions'] = [array_replace($seed, $changes['changed crop']), $seed,
    array_replace($seed, $changes['wrong check']), array_replace($seed, $changes['already approved'])];
vectorPrepare('mixed owners', $mixed, $pdf['V1'], $scans, [null,$triangle,null,null]);
[, $otherScans] = vectorInventory($pdf['V2'], 1, [$whole]);
vectorPrepare('page scan changed', $base, $pdf['V2'], $otherScans, [null]);

// Keep the document below PHP's 2.5 MB cap, with too little room to add
// any drawing. UTF-8 transfer bytes alone would miss the overflow.
$large = $base;
$large['questions'] = array_merge([$seed], array_fill(0, 90, [
    'type'=>'essay', 'prompt'=>str_repeat('α',1800), 'rubric'=>'', 'points'=>1, 'title'=>'Notes']));
$chars = intdiv(2500000-strlen(json_encode($large)), 90*6);
vectorImportCheck($chars>0 && $chars<=3000, 'Unexpected multilingual fixture bounds');
for ($i=1;$i<=90;++$i) $large['questions'][$i]['rubric'] = str_repeat('β',$chars);
$large['reviewNotes'] = str_repeat('x', max(0,2499900-strlen(json_encode($large))));
vectorImportCheck(strlen(json_encode($large))<2500000, 'Size fixture should already fit');
vectorPrepare('near limit', $large, $pdf['V1'], $scans, [null]);

foreach ($files as $file) fclose($file);
echo "$checks checks passed for PDF drawing import, privacy and manual extraction\n";
