<?php
// Original synthetic two-column pages. No account, network, or model service.
if (PHP_SAPI!=='cli') exit(2);
function stemStudioText($s,$n,$required=false) {return $s;}
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true,
    'filesigsecret'=>[random_bytes(32)]];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=6;
$imasroot='';
$checks=0;
function pageCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new LogicException($reason);
    ++$checks;
}

$examples=[
    'Use the diagram on page 7.'=>true,
    "Read the chart on\npage 7."=>true,
    "Refer to the previous\npage."=>true,
    "See page 8, then see page 9."=>true,
    'Refer back to p. 12.'=>true,
    'Use the data from page #7.'=>true,
    'Read Figure B on page 12.'=>true,
    'Use Figure 1 (page 1).'=>true,
    'See Fig. 1 on p. 1.'=>true,
    'Read Figure 3b, pg. #5.'=>true,
    'Use the graph overleaf.'=>true,
    'See overleaf.'=>true,
    'Use the graph on the facing page.'=>true,
    'Use the diagram on the opposite page.'=>true,
    "Read the chart on\u{2028}page 7."=>true,
    'Use the diagram on page 8.'=>true,
    'Use the graph printed on this page.'=>true,
    'Using the triangle on page 1, what is the measure of angle C in degrees?'=>true,
    'From the triangle diagram, find angle C.'=>true,
    'Use the triangle shown to answer both questions.'=>true,
    'Read the right triangle pictured above.'=>true,
    "Read the circle shown on\npage 2."=>true,
    'Use the rectangle on page 8.'=>true,
    'Use the circuit diagram to find the current.'=>true,
    'In the printed chart on the right, which value was highest?'=>true,
    'Use the given graph at left to determine the slope.'=>true,
    "From the drawing to the\nright, read the pressure."=>true,
    'On the supplied plot shown on the left, find x.'=>true,
    'In the right triangle, the base is 3 and height 4. Find the area.'=>false,
    'Draw a bar chart. In the chart on the right, label your bars.'=>false,
    'Use the graph on the right that you just sketched.'=>false,
    'On the graph paper provided, draw a line.'=>false,
    'Draw a triangle. Use the triangle shown to explain your answer.'=>false,
    'Use the triangle inequality to compare the sides.'=>false,
    'The rectangle has area 25. Find its width if its length is 5.'=>false,
    'Read the chart on the same page.'=>true,
    'Read the data shown on page 7.'=>true,
    'Use the graph above.'=>true,
    'Use the graph.'=>true,
    'Refer to the diagram.'=>true,
    'Read the positions from the graph.'=>true,
    'Look at the figure and determine the acceleration.'=>true,
    'From the chart, find the largest value.'=>true,
    'See the picture to find where the force acts.'=>true,
    'Sketch a graph. Use the graph to explain the slope.'=>false,
    'Make a diagram, then refer to the diagram.'=>false,
    'Use the graph to plot the points.'=>false,
    'Calculate a value from the graph of f(x) = 3x + 1.'=>false,
    'Use the same graph.'=>true,
    'See Fig. 1.'=>true,
    'Use Figure 1.'=>true,
    "Refer to the diagram shown\u{2028}below."=>true,
    'Look at chart 2b.'=>true,
    'Read the value from the plot above.'=>true,
    'Draw a triangle using Figure 1.'=>true,
    'Draw a graph using the graph above.'=>true,
    'Draw a graph at scale 0.5 using the graph above.'=>true,
    'Draw Figure 2. Use Figure 1 to check your work.'=>true,
    'Draw Figure 1. See Fig. 1 on p. 3.'=>true,
    'Draw a graph. Then use the diagram above.'=>true,
    'Draw a line graph using the points (1,2) and (3,6).'=>false,
    'Draw a figure below. Label the vertex.'=>false,
    'Sketch Figure 1, a square. Use Figure 1 to find the area.'=>false,
    'Plot the points (1,1) and (3,2). Use the graph above to find the slope.'=>false,
    'Create a bar chart, then use the same chart to show the second set.'=>false,
    'Use the graph above that you drew to estimate the slope.'=>false,
    'Use Figure 2 that you just sketched to label the parts.'=>false,
    'Use the graph of y = 2x + 1 to read off the intercept.'=>false,
    'Draw graphs 1 and 2 on the same grid.'=>false,
    'Use the plot you made to identify the outlier.'=>false,
    'Use your own graph to read off the intercept.'=>false,
    'Use the same graph paper for each plot.'=>false,
    'Use the same graph to plot both curves.'=>false,
    'Figure 1 is a 5 by 3 rectangle. Compute its area.'=>false,
    'See page 8.'=>false,
    'Use this page for your drawing.'=>false,
    'Use Overleaf to typeset the equation.'=>false,
    'The graph has a slope of 8. Find the rise for a run of 2.'=>false,
    '8. Read the number on the tile.'=>false,
    'I read from page 7 to page 11. How many pages did I read?'=>false,
    'On page 7 a book has 20 words. Count the letters in each word.'=>false,
    'The map scale is 1 to 7.'=>false,
];
if (($argv[1]??'')==='--examples') {echo json_encode($examples,JSON_THROW_ON_ERROR);exit;}
foreach ($examples as $prompt=>$required) {
    $item=['worksheetImport'=>true,'sourcePage'=>8,'prompt'=>$prompt];
    pageCheck(stemStudioExternalPageReference($item)===$required,$prompt);
    $multi=['worksheetImport'=>true,'sourcePage'=>8,'prompt'=>'Complete each part.',
        'type'=>'multipart','parts'=>[['prompt'=>'Read the tile.'],['prompt'=>$prompt]]];
    pageCheck(stemStudioExternalPageReference($multi)===$required,'Part: '.$prompt);
    unset($item['worksheetImport']);
    pageCheck(!stemStudioExternalPageReference($item),'A teacher-authored question changed.');
}

$attached=['worksheetImport'=>true,'sourcePage'=>8,'prompt'=>'Read the graph printed on this page.',
    'diagram'=>['id'=>'local']];
pageCheck(!stemStudioExternalPageReference($attached),'A reprinted graph was held.');
foreach (['Use the same graph as in Question 2.','Read the same diagram from problem #3.'] as $prompt) {
    $prior=['worksheetImport'=>true,'prompt'=>$prompt,'approved'=>true];
    pageCheck(stemStudioDependsOnProblem($prior) && !stemStudioSourceReady($prior) &&
        !stemStudioExternalPageReference($prior),'A problem dependency lost its specific correction tool.');
    $prior['prompt'].=' See Fig. 3.';
    pageCheck(stemStudioExternalPageReference($prior),'A problem reference hid a second missing graphic.');
}
$attached['prompt']='Use the graph above.';
pageCheck(!stemStudioExternalPageReference($attached),'The question has its own graph.');
$editable=['type'=>'table','worksheetImport'=>true,'sourcePage'=>3,
    'table'=>['rows'=>[['Day','Length'],['1',['answer'=>'4']],['2',['answer'=>'6']]]]];
foreach (['Fill in the table.',"4. Fill in the missing entries in\nthe table.",'Enter each value in the table:',
    'Fill every blank cell in the table.','Write one sum in each empty box in the table.'] as $direction) {
    pageCheck(!stemStudioExternalPageReference(['prompt'=>$direction]+$editable),'The native answer grid was mistaken for a missing attachment');
    pageCheck(stemStudioExternalPageReference(['prompt'=>$direction,'type'=>'essay']+$editable),'A missing grid was excused');
    pageCheck(stemStudioExternalPageReference(['prompt'=>$direction,'table'=>['rows'=>[['Day','Length'],['1','4']]]]+$editable),
        'A filled reference became an answer grid');
    foreach (['Use the graph above.'=>'local','Use the table on page 4.'=>'external','Look at the figure.'=>'local'] as $extra=>$kind)
        pageCheck(stemStudioPageReferenceKind(['prompt'=>$direction.' '.$extra]+$editable)===$kind,'A second reference was hidden');
}
foreach (['Read the table.','Fill in the table above.','Write the answer in the table on the previous page.'] as $citation)
    pageCheck(stemStudioExternalPageReference(['prompt'=>$citation]+$editable),'A citation was taken as a fill-in direction');
$scope=['worksheetImport'=>true,'sourcePage'=>2,'type'=>'multipart','diagram'=>['id'=>'local'],
    'prompt'=>'Complete the two parts.','parts'=>[['prompt'=>'Double 24.'],
        ['prompt'=>'From the triangle diagram, what is the measure of angle C in degrees?']]];
foreach ([0,1,2] as $owner) {
    $scope['responseLayout']=['owner'=>$owner];
    pageCheck(stemStudioPageReferenceKind($scope)===($owner===1?'local':null),'Mismatched part caption');
    $both=$scope;
    $both['prompt']='Use the triangle shown to answer both questions.';
    pageCheck(stemStudioPageReferenceKind($both)===($owner?'local':null),'Shared direction and narrow caption');
    $both['prompt']='Use the diagram for both parts.';
    pageCheck(stemStudioPageReferenceKind($both)===($owner?'local':null),'Explicit shared diagram');
    $other=$scope;
    $other['parts'][1]['prompt']='Using the triangle on page 1, give the measure of angle C.';
    pageCheck(stemStudioPageReferenceKind($other)==='external','A local image hid a reference to another page');
    $other['parts'][1]['prompt']='Using the triangle on page 2, give the measure of angle C.';
    pageCheck(stemStudioPageReferenceKind($other)===($owner===1?'local':null),'A local triangle lost its scope');
}
$native=['type'=>'figurepoints','worksheetImport'=>true,'prompt'=>'Use the graph above.'];
pageCheck(!stemStudioExternalPageReference($native),'An embedded activity was held.');
$native['prompt']='Use the graph above from the previous page.';
pageCheck(stemStudioExternalPageReference($native),'An activity hid an external reference.');
$draw=['type'=>'multipart','worksheetImport'=>true,'parts'=>[
    ['prompt'=>'Draw a line graph.'],['prompt'=>'Use the same graph to find the slope.']]];
pageCheck(!stemStudioExternalPageReference($draw),'The student creates the graph on this same card.');
pageCheck(stemStudioExternalPageReference(array_replace($draw,['parts'=>array_reverse($draw['parts'])])),
    'A later instruction excused a missing graph.');
$attached['prompt']='Use Figure 1 (page 8), then Fig. 2 on p. 9.';
pageCheck(stemStudioExternalPageReference($attached),'The first graphic hid the external reference.');
$table=['worksheetImport'=>true,'sourcePage'=>8,'type'=>'table','table'=>['rows'=>[['Time','Reading'],['1','3']]],
    'prompt'=>'Use the table on this page.'];
pageCheck(!stemStudioExternalPageReference($table),'A local data table was held.');
$table['prompt']='Read the graph on page 8.';
pageCheck(stemStudioExternalPageReference($table),'Table rows counted as a missing graph.');

$cleanup=$pages=$records=$hashes=$ids=[];
register_shutdown_function(static function () use (&$cleanup) {
    foreach ($cleanup as $path) if (is_file($path)) unlink($path);
});
function makePage(int $page,bool $crossPage=false): void {
    global $cleanup,$pages,$records,$hashes,$ids;
    $im=imagecreatetruecolor(1000,1000);
    imagefill($im,0,0,0xffffff);
    foreach (['Left 1','Left 2','Right 1','Right 2'] as $i=>$label) {
        $x=20+intdiv($i,2)*500;
        $y=90+($i%2)*480;
        $box=[$x,$y,$x+315,$y+210];
        $n=$page*4+$i;
        $owner=1+$i%2;
        $prompt="Station $n.";
        $parts=['a. Read the number on the tile.',"b. Add 5 to $n."];
        if ($owner===2) $parts=["a. Add 5 to $n.","b. Read the diagram on page $page."];
        if ($crossPage && $i===1) $parts[0]='a. Use the diagram on page 7. Add 4 to the initial count of 28.';
        $credit=['total'=>(string)($i+2),'parts'=>['1',(string)($i+1)]];
        $responses=array_fill(0,2,['kind'=>'value','box'=>[]]);
        $records[$page][$i]=compact('label','prompt','parts','responses','credit','owner','box')+
            ['index'=>$i,'directions'=>'','kind'=>'schematic','settings'=>''];
        imagestring($im,4,$x,$y-70,"$label. $prompt",0);
        imagestring($im,3,$x,$y-50,$parts[0],0);
        imagestring($im,3,$x,$y-30,$parts[1],0);
        imagefilledrectangle($im,$x,$y,$x+314,$y+209,random_int(1,0x555555));
        imagestring($im,5,$x+150,$y+95,(string)$n,0xffffff);
        $tile=imagecreatefromstring(stemStudioTaskCrop($im,$box));
        imagesavealpha($tile,true);
        ob_start();
        imagepng($tile);
        $id=$ids[$page][$i]='studio-'.hash('sha256',ob_get_clean());
        $path=__DIR__."/../assessment/qimages/$id.png";
        if (!is_file($path)) $cleanup[]=$path;
    }
    $pages[$page]=$cleanup[]=tempnam(sys_get_temp_dir(),'studio-pair-');
    imagepng($im,$pages[$page]);
    $hashes[$page]=hash_file('sha256',$pages[$page]);
}

// Both columns use labels 1 and 2. The reader initially gives the wrong
// owner and crop. Repairs and audit rows arrive in reverse index order.
function stemStudioModel($prompt,$input,$role,$schema,$images) {
    global $records,$hashes,$ids;
    static $page;
    if (isset($input['page'])) {
        $page=$input['page'];
        $rows=$records[$page];
        $rows[0]['owner']=2;
        $rows[2]['box']=$rows[0]['box'];
        return ['results'=>$rows];
    }
    if (isset($input['repairs'])) {
        $indices=array_column(array_column($input['repairs'],'entry'),'index');
        pageCheck($indices===[0,2],'A repair targeted a different card.');
        return ['results'=>[$records[$page][2],$records[$page][0]]];
    }
    pageCheck(isset($input['cards']) && hash('sha256',base64_decode($images[0]['source']['data']))===$hashes[$page],
        'The original page changed during audit.');
    $imagesByIndex=[];
    for ($j=2;$j<count($images);$j+=2) {
        $indices=explode(', ',preg_replace('/^.*indices /','',$images[$j]['text']));
        $id='studio-'.hash('sha256',base64_decode($images[$j+1]['source']['data']));
        foreach ($indices as $i) $imagesByIndex[$i]=$id;
    }
    $results=[];
    foreach ($input['cards'] as $card) {
        $i=$card['index'];
        $ref=$records[$page][$i];
        $matches=$card['owner']===$ref['owner'] && $card['parts']===$ref['parts'] &&
            $card['prompt']===$ref['prompt'] && $imagesByIndex[$i]===$ids[$page][$i];
        $results[]=['index'=>$i,'credit'=>$ref['credit'],'matches'=>$matches,'clean'=>true,'supported'=>true,
            'evidence'=>$matches?'The station, instructions and local tile match.':'The picture or owner differs from this station.',
            'responseCount'=>2];
    }
    return ['results'=>array_reverse($results)];
}

makePage(7);
makePage(8);
$saved=[];
$save=static function ($stage,$d) use (&$saved) {$saved[]=[$stage,count($d['questions'])];};
$draft=stemStudioInventoryDocument(array_values($pages),7,'Pairs',$save);
pageCheck($saved===[['answers',8]] && array_is_list($draft['questions']),'Missing or partial checkpoint.');
foreach ($draft['questions'] as $index=>$q) {
    $page=7+intdiv($index,4);
    $i=$index%4;
    $original=$records[$page][$i];
    $writer=stemStudioKeyRequest($q,$index);
    pageCheck($q['sourcePage']===$page && $q['sourceCheck']['pageHash']===$hashes[$page] &&
        $q['diagram']['id']===$ids[$page][$i] && $q['points']===$i+2 &&
        $writer['figureOwner']===$original['owner'] && $writer['parts']===$original['parts'] &&
        $writer['prompt']===$original['prompt'],'A repair changed page, credit, task or owner.');
}

// Shuffle across both columns and pages. The same addresses must reach the
// writer, the checker, and the actual compiled student caption.
$shuffled=array_map(static fn($i)=>$draft['questions'][$i],[5,2,4,1]);
$batch=[];
foreach ($shuffled as $index=>$item) $batch[]=stemStudioKeyRequest($item,$index);
$images=stemStudioKeyImages($shuffled,$batch);
foreach ($shuffled as $index=>$item) {
    $id='studio-'.hash('sha256',base64_decode($images[2*$index+1]['source']['data']));
    pageCheck($id===$item['diagram']['id'] && $images[2*$index]['text']==='Figure for question indices '.$index,
        'A shuffled question inherited a different tile.');
}
$local=$shuffled[0];
$fields=[['field'=>2,'type'=>'number','answer'=>'33'],['field'=>1,'type'=>'number','answer'=>'38']];
stemStudioApplyFieldKeys($local,['type'=>'multipart','answer'=>'','fields'=>$fields],stemStudioPendingFields($local));
stemStudioRecordCheck($local,'fields');
pageCheck($local['verified'] && array_column($local['parts'],'number')===['38','33'] &&
    str_contains(stemStudioCompileQuestion($local,true)['text'],'Figure for Part 2'),'A local picture failed verification.');
pageCheck(!stemStudioExternalPageReference($local),'The second part lost its diagram after shuffling.');
$moved=$local;
$moved['responseLayout']['owner']=1;
pageCheck(stemStudioExternalPageReference($moved),'A different part’s picture counted as the local diagram.');
$moved['responseLayout']['owner']=0;
pageCheck(!stemStudioExternalPageReference($moved),'Shared question artwork did not reach both parts.');
unset($moved['diagram']);
pageCheck(stemStudioExternalPageReference($moved),'Removing the same-page graphic did not trigger review.');
$directed=$local;
$directed['parts'][1]['prompt']='Use the diagram above. Count the tiles.';
unset($directed['diagram']);
stemStudioUpdateVerification($directed);
stemStudioRecordCheck($directed,'fields');
pageCheck(!$directed['verified'] && !stemStudioSourceReady($directed) &&
    str_contains($directed['sourceWarning'],'Attach the figure') && !str_contains($directed['sourceWarning'],'another page'),
    'A checked key concealed a detached diagram or misidentified its location.');
try {
    stemStudioCompileQuestion($directed,true);
    throw new LogicException('Approved without an attached diagram or review.');
} catch (InvalidArgumentException $e) {}
$directed['sourceWarning'].=' Verify the scale.';
$directed['parts'][0]['prompt']='Read the table on page 6.';
stemStudioUpdateVerification($directed);
pageCheck(str_contains($directed['sourceWarning'],'another page') &&
    !str_contains($directed['sourceWarning'],'Attach the figure'),'A local warning hid the external citation.');
$directed['parts'][0]['prompt']=$local['parts'][0]['prompt'];
stemStudioUpdateVerification($directed);
stemStudioUpdateVerification($directed);
pageCheck(substr_count($directed['sourceWarning'],'Attach the figure')===1 &&
    !str_contains($directed['sourceWarning'],'another page'),'Changing the citation kept a stale or duplicate warning.');
$directed['diagram']=$local['diagram'];
$directed['approved']=true;
stemStudioUpdateVerification($directed);
pageCheck(!stemStudioExternalPageReference($directed) && str_contains($directed['sourceWarning'],'Verify the scale.') &&
    !str_contains($directed['sourceWarning'],'Attach the figure') &&
    str_contains(stemStudioCompileQuestion($directed,true)['text'],'Figure for Part 2'),
    'Attaching the correct diagram did not restore the teacher’s approval path.');
foreach (['owner','page','picture'] as $edit) {
    $stale=$local;
    if ($edit==='owner') $stale['responseLayout']['owner']=1;
    if ($edit==='page') $stale['sourcePage']=7;
    if ($edit==='picture') $stale['diagram']=$shuffled[1]['diagram'];
    pageCheck(!stemStudioVerifiedArithmetic($stale),"A change to the $edit retained an old positive check.");
}

makePage(8,true);
$prefix=[];
$draft=stemStudioInventoryDocument(array_values($pages),7,'Pairs',$save,
    static function ($range,$d) use (&$prefix) {$prefix[]=array_column($d['questions'],'sourcePage');});
pageCheck(!$draft && $prefix===[[],[7,7,7,7]] && count($saved)===1,'A page needing an external diagram was saved.');
pageCheck(!stemStudioInventoryPage($pages[8],8,'Selected page'),'The one-page selection kept an external dependency.');

// The document fallback may independently recover a numeric key. Keep the
// source hold even then, until the teacher supplies the required context.
$trace=['pages'=>[['page'=>8,'warnings'=>[],'questions'=>[
    ['stem'=>$records[8][1]['parts'][0],'kind'=>['Short'=>['sample'=>'32']]]]]]];
$fallback=stemStudioConvertTrace(__DIR__,$trace,'Pairs')['questions'][0];
$fallback['sourceCheck']=['version'=>1,'pageHash'=>$hashes[8]];
stemStudioRecordCheck($fallback,'blind');
pageCheck($fallback['type']==='number' && $fallback['number']==='32' && !$fallback['verified'] &&
    !stemStudioVerifiedArithmetic($fallback),'The document fallback bypassed the external page hold.');
$fallback['prompt']='See Fig. 1. Count the tiles.';
unset($fallback['sourceWarning'],$fallback['responseLayout'],$fallback['missingImage'],$fallback['diagram']);
stemStudioRecordCheck($fallback,'blind');
pageCheck(!$fallback['verified'] && !stemStudioSourceReady($fallback),
    'A confident reader with no record of a crop cleared a directed citation.');

// Even a correct answer to both fields and an accurate page-level check
// cannot prove the page-7 diagram will be present after a student shuffle.
$source=$records[8][1];
$q=stemStudioInventoryQuestion($source,8,'Pairs',imagecreatefrompng($pages[8]));
$q['sourceCheck']=['version'=>1,'pageHash'=>$hashes[8]];
$fields=[['field'=>2,'type'=>'number','answer'=>'33'],['field'=>1,'type'=>'number','answer'=>'32']];
stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>$fields],stemStudioPendingFields($q));
stemStudioUpdateVerification($q);
stemStudioRecordCheck($q,'fields');
pageCheck($q['answerVerified'] && !$q['verified'] && !stemStudioSourceReady($q) &&
    str_contains($q['sourceWarning'],'another page'),'A local picture incorrectly verified both fields.');
try {
    stemStudioCompileQuestion($q,true);
    throw new LogicException('An unresolved external page was auto-approved.');
} catch (InvalidArgumentException $e) {}
$q['parts'][0]['prompt']='a. A tray has 28 tiles. Add 4.';
$q['approved']=true;
stemStudioUpdateVerification($q);
$compiled=stemStudioCompileQuestion($q,true);
pageCheck(!str_contains($q['sourceWarning']??'','another page') && str_contains($compiled['text'],'Figure for Part 2'),
    'Correcting the first part lost the second part’s diagram or blocked teacher approval.');
echo "$checks page reference and ownership checks passed.\n";
