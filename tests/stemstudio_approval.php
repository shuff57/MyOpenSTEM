<?php
// No network, provider keys or database required.
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
function stemStudioModelReady($task) {return true;}
function stemStudioModelSettings() {
    return ['document'=>['hint'=>['provider'=>'claude','model'=>'a'],'draft'=>['provider'=>'claude','model'=>'b']]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images) {
    global $mode,$approvalStatement;
    if ($mode==='zeroLabel') {
        checkApproval($task==='hint' && $images===null && count($input['pairs'])===1 &&
            $input['pairs'][0]['proposed']==='0','Wrong key reached the source comparison');
        return ['results'=>[['index'=>0,'verdict'=>'agree']]];
    }
    if ($task==='hint') {
        checkApproval(count($input['exercises'])===1 && !isset($input['exercises'][0]['teacherReference']),'Recheck saw teacher evidence');
        if ($mode==='missingSecond') return [];
    }
    if ($mode==='timeout') throw new RuntimeException();
    $row=['index'=>0,'matches'=>true,'supported'=>true,'clean'=>true,'evidence'=>'The exact prompt appears above a blank answer line.'];
    if (isset($approvalStatement)) $row['evidence']=$approvalStatement;
    if (isset($schema['properties']['results']['items']['properties']['detailsMatch'])) {
        $row+=['sourceDetails'=>'The rider is near the left end.','studentDetails'=>'The rider is near the left end.',
            'detailsMatch'=>true,'scaleStatus'=>'measured','sourceReadings'=>[3.5,22],'studentReadings'=>[3.5,22.0]];
        $row['sourceCounts']=$row['studentCounts']=[1,1,12,3,5,0,5,3,1];
        $row['distinctions']=$mode==='matchedPanels'?'preserved':'single';
        if ($mode==='lostBoundary') $row['distinctions']='changed';
        if ($mode==='unclearTexture') $row['distinctions']='uncertain';
        if ($mode==='noComparison') unset($row['distinctions']);
        if ($mode==='invalidComparison') $row['distinctions']=true;
        if ($mode==='missingTable') $row['studentCounts']=[0,1,5,0,5,3,1];
        if ($mode==='extraTick') $row['studentCounts']=[1,1,12,3,5,0,6,3,3];
        if ($mode==='missingCounts') unset($row['sourceCounts']);
        if ($mode==='changedReading') $row['studentReadings'][1]=22.65;
        if ($mode==='missingReading') unset($row['sourceReadings']);
        if ($mode==='uncertainReading') $row['scaleStatus']='uncertain';
        if ($mode==='noInventory') unset($row['studentDetails']);
        if ($mode==='blankInventory') $row['sourceDetails']='   ';
        if ($mode==='untypedInventory') $row['detailsMatch']='true';
    }
    if (($mode==='rejectSecond' && $task==='hint') || ($mode==='rejectFirst' && $task==='draft')) $row['matches']=false;
    if (in_array($mode,['omittedRow','negativeRow','duplicateRow'],true)) {
        if ($task==='review') {
            checkApproval($mode==='omittedRow' && array_column($input['exercises'],'index')===[1],'Retry only absent row');
            return ['results'=>[['index'=>1]+$row]];
        }
        $negative=['index'=>1,'matches'=>false]+$row;
        return ['results'=>match ($mode) {
            'omittedRow'=>[$row], 'negativeRow'=>[$row,$negative], default=>[$row,$negative,$negative]
        }];
    }
    if ($mode==='duplicate') return ['results'=>[$row,$row]];
    if ($mode==='foreign') $row['index']=9;
    if ($mode==='empty') $row['evidence']='';
    if ($mode==='malformed') $row['clean']='true';
    if (isset($row[$mode])) $row[$mode]=false;
    return ['results'=>[$row]];
}
function checkApproval($ok,$why) {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    $checks++;
}
$checks=0;
$mode='zeroLabel';
$zeroLabel=['type'=>'essay','prompt'=>'Read the value indicated on the dial.','referenceKey'=>'0'];
$observation=[['distinct'=>true,'solution'=>'The pointer lies exactly on the zero mark.']];
checkApproval((stemStudioCompareLabels([$zeroLabel],$observation)[0]['verdict']??null)==='agree',
    'A zero reference disappeared when comparing the observed label');
$zeroLabel['referenceKey']='';
checkApproval(stemStudioCompareLabels([$zeroLabel],$observation)===[],'Do not submit a blank key for comparison');
$base=['type'=>'essay','prompt'=>'Identify this element.','worksheetImport'=>true,'sourcePage'=>1,
    'title'=>'Page 1 · 1','referenceKey'=>'Gold','sourceWarning'=>'No answer was supplied. Verify the prompt and add a key or use manual grading.'];
$source=['label'=>'1','index'=>0,'question_index'=>0,'status'=>'saved','figure'=>'none'];
$page=['page'=>1,'items'=>[$source],'questions'=>[[]]];
function checkImport($item,$page,$pages=[1=>__FILE__]) {
    $draft=['questions'=>[$item]];
    stemStudioCheckSources($draft,['pages'=>[$page]],$pages);
    return $draft['questions'][0];
}
$mode='pass';
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),'No answer check');
stemStudioRecordCheck($base,'blind');
foreach (['timeout','duplicate','foreign','empty','malformed','matches','supported','clean'] as $mode) {
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),$mode);
}
$mode='pass';
// Start with a real independent answer seal and positive source flags. A
// contradictory comparison must not release the outstanding source hold.
foreach (['I could not match this graph to the source image.',
    'I cannot decide which point the arrow names.',
    'The render does not match the worksheet.',
    'The proposed answer is not correct for mean.',
    'My independent solution differs from the proposed answer.',
    'The second field is wrong in the answer key.',
    'The labels are wrong, although the points look fine.',
    'We couldn’t reliably compare the curves on the graph.',
    "The rendering doesn’t\nmatch the image on page 1.",
    'The proposed result isn’t consistent with the given mass.',
    'The corrected page has the right heading but field 2 is still incorrect.',
    'The earlier diagram was fixed. The current graph does not match the source.'] as $approvalStatement) {
    $blocked=checkImport($base,$page);
    checkApproval(empty($blocked['verified']) && !isset($blocked['sourceCheck']) &&
        stemStudioNeedsDetail(['verdict'=>'agree','check'=>$approvalStatement]),'Accepted contradiction: '.$approvalStatement);
}
foreach (['The previous graph was wrong. The corrected graph now matches the source.',
    'The page asks which field is wrong. The revised prompt matches.',
    'The question says “Explain why the labels are wrong.” Both printed labels are preserved.',
    'The student’s proposed solution is incorrect; the key correctly explains the sign error.',
    'The measurement uncertainty is 0.2 g and the scale marks agree.',
    'The two measured means differ from one another by 3 minutes.',
    'Cannot determine a unique slope because two distinct lines pass through the point.'] as $approvalStatement) {
    checkApproval(stemStudioVerifiedArithmetic(checkImport($base,$page)) &&
        !stemStudioNeedsDetail(['verdict'=>'agree','check'=>$approvalStatement]),'Held valid explanation: '.$approvalStatement);
}
unset($approvalStatement);
$ok=checkImport($base,$page);
checkApproval($ok['verified'] && stemStudioVerifiedArithmetic($ok) && $ok['sourceWarning']===$base['sourceWarning'],'Signed source');
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page,[])),'Missing scan');
$savedConfig=$CFG;
$CFG['GEN']+=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=1;
$pair=$page;
$pair['items'][]=['label'=>'2','index'=>1,'question_index'=>1]+$source;
$pair['questions'][]=[];
foreach (['omittedRow','negativeRow','duplicateRow'] as $mode) {
    $draft=['questions'=>[$base,['title'=>'Page 1 · 2']+$base]];
    stemStudioRecordCheck($draft["questions"][1],"blind");
    stemStudioCheckSources($draft,['pages'=>[$pair]],[1=>__FILE__]);
    checkApproval(stemStudioVerifiedArithmetic($draft['questions'][0]),'Keep original confirmation');
    checkApproval(stemStudioVerifiedArithmetic($draft['questions'][1])===($mode==='omittedRow'),'Require unique positive audit '.$mode);
}
$CFG=$savedConfig;
StemStudioWorksheetModels::$active=false;
StemStudioWorksheetModels::$reviewsLeft=0;
$mode='pass';
foreach (['sourceCheck','answerSeal','referenceKey','diagram','prompt','sourcePage','sourceWarning'] as $field) {
    $changed=$ok;
    $changed[$field]='edit';
    checkApproval(!stemStudioVerifiedArithmetic($changed),$field);
}
foreach ([['reason'=>'lost'],['figure_review'=>['cropped']],['label'=>'2'],['status'=>'skipped'],['figure'=>'attached']] as $change) {
    $bad=$page;
    $bad['items']=[$change+$source];
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$bad)),'Unreliable source');
}
$page['items'][]=['status'=>'skipped'];
checkApproval(!stemStudioVerifiedArithmetic(checkImport($base,$page)),'Missing exercise');
array_pop($page['items']);
foreach (['Unknown warning','Missing source exercises. Check this page before approving.',
    'This question refers to an earlier image. Attach the correct figure before assigning.'] as $warning) {
    $bad=$base;
    $bad['sourceWarning'].=' '.$warning;
    stemStudioRecordCheck($bad,'blind');
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($bad,$page)),'Unresolved warning');
}
$shape=['start'=>[0,0],'segments'=>[[[1,0],[2,1],[2,2]],[[1,2],[0,1],[0,0]],
    [[0,-1],[-1,-2],[-2,-2]],[[-2,-1],[-1,0],[0,0]]]];
function polarTest($shape) {
    return stemStudioPolarLobes(['diagram'=>['source'=>'polar-grid','params'=>['rmax'=>4,
        'curve_beziers'=>json_encode(['paths'=>[$shape]])]]]);
}
checkApproval(polarTest($shape)['quadrants']==='I and III','Symmetric lobes');
$shape['segments'][0][1]=[3,1];
checkApproval(polarTest($shape)===null,'Asymmetric controls');
$shape['segments'][0][1]=[-2,1];
$shape['segments'][3][0]=[2,-1];
checkApproval(polarTest($shape)===null,'Crossed quadrants');
echo "$checks approval checks passed\n";

$first=['title'=>'Page 1 · 2','prompt'=>'A runner travels 50 m in 10 s. Find the speed.','type'=>'essay','referenceKey'=>'PRIVATE'];
$next=['title'=>'Page 1 · 4','prompt'=>'In problem 2, what if the time doubles?','type'=>'essay'];
$items=[$first,$next];
stemStudioLinkExercises($items);
checkApproval(str_contains($items[1]['prompt'],'50 m') && !str_contains($items[1]['prompt'],'PRIVATE'),'Standalone reference without key');
checkApproval(!stemStudioDependsOnProblem($items[1]+['worksheetImport'=>true]) &&
    str_contains($items[1]['prompt'],'In the context above'),'Local reference survives reordering');
$dependent=['prompt'=>'Use the answer in question 2 to find the acceleration.']+$next;
$items=[$first,$dependent];
stemStudioLinkExercises($items);
checkApproval(stemStudioDependsOnProblem($items[1]+['worksheetImport'=>true]),'Prior answer still required');
foreach ([[$next],[$first,$first,$next],[$first+['diagram'=>['id'=>'demo']],$next],
    [$first+['sourceWarning'=>'Check'],$next],[$next,$first]] as $items) {
    stemStudioLinkExercises($items);
    $question=$items[array_search($next['title'],array_column($items,'title'),true)];
    checkApproval(!empty($question['sourceWarning']) && $question['prompt']===$next['prompt'],'Ambiguous reference');
}
$radical=stemStudioRadicalReference('Simplify. \sqrt{12x^{2}y}');
checkApproval(str_contains($radical,'x = 0') && str_contains($radical,'|2x|√(3y)'),'Zero multiplier and absolute value');
checkApproval(stemStudioRadicalReference('Simplify. \sqrt{18a^{4}}')==='3a^2√(2)','Even power');
foreach (['12x^{2}+y','12x^{2}x','10i','12x^0','0x','12xy} + 2','3x^{-2}'] as $bad)
    checkApproval(stemStudioRadicalReference('Simplify. \sqrt{'.$bad.'}')===null,'Unrecognized radical');
echo "$checks checks including standalone references and radical domains passed\n";

$tf=['Tf'=>['correct'=>false]];
$mc=['Mc'=>['answers'=>[['text'=>'True','correct'=>false],['text'=>'False','correct'=>true]]]];
foreach ([$tf,$mc] as $kind) {
    checkApproval(stemStudioConvertKind('Correct each false statement. A cube has five faces.',$kind,1)['type']==='essay','Correction needs a written answer');
    checkApproval(stemStudioConvertKind('True or false? A cube has five faces.',$kind,1)['type']==='choices','Plain binary choice changed');
}
$overlap='Question A figure box overlaps question 1 by 100.0% of the smaller box';
$crop=['status'=>'saved_figure_box_unresolved','figure'=>'attached_needs_review','figure_source'=>['origin'=>'question'],
    'figure_review'=>[$overlap],'index'=>0,'reason'=>$overlap];
$review=['issues_after'=>[['kind'=>'overlap','message'=>$overlap,'indices'=>[0,1]]]];
$figure=['diagram'=>['id'=>'studio-'.str_repeat('0',64)]];
checkApproval(stemStudioReviewableCrop($crop,$review,$figure),'Nested graph comparison lost');
foreach (['figure'=>'dropped','reason'=>'wrong owner','status'=>'saved_figure_ownership_unresolved'] as $name=>$value)
    checkApproval(!stemStudioReviewableCrop([$name=>$value]+$crop,$review,$figure),'Unsafe crop');
$review['issues_after'][0]['message']=str_replace('100.0%','54.0%',$overlap);
checkApproval(!stemStudioReviewableCrop($crop,$review,$figure),'Partial overlap');
echo "$checks approval checks including crop scope and response types passed\n";

// Exercise both source readers on a synthetic, uniquely named student image.
$img=imagecreatetruecolor(80,40);
imagestring($img,2,0,0,bin2hex(random_bytes(5)),0xffffff);
ob_start();
imagepng($img);
$id=stemStudioSaveImage(ob_get_clean());
$path=dirname(__DIR__).stemStudioFigurePath($id);
try {
    $item=$base;
    $item['diagram']=['id'=>$id];
    $editable=['diagram'=>['id'=>$id,'source'=>'geometry-diagram']];
    foreach (['pass','matchedPanels','lostBoundary','unclearTexture','noComparison','invalidComparison','missingTable','extraTick','missingCounts','noInventory','blankInventory','detailsMatch','untypedInventory','changedReading','missingReading','uncertainReading'] as $mode) {
        $rows=stemStudioCompareSource([$editable],[['index'=>0,'hasFigure'=>true]],$path);
        checkApproval(isset($rows[0])===in_array($mode,['pass','matchedPanels'],true),'Figure evidence '.$mode);
    }
    $item['sourceWarning']='Check the figure and instructions against the source. This image is a source crop. Check for visible answers.';
    stemStudioRecordCheck($item,'blind');
    $review['issues_after'][0]['message']=$overlap;
    $scene=['page'=>1,'items'=>[$crop+$source],'questions'=>[['image'=>['file'=>'crop.png']]],'source_box_review'=>$review];
    foreach (['pass','rejectFirst','rejectSecond','missingSecond'] as $mode) {
        $result=checkImport($item,$scene,[1=>$path]);
        checkApproval(stemStudioVerifiedArithmetic($result)===($mode==='pass'),'Nested comparison '.$mode);
    }
    $mode='pass';
    $scene['items'][0]['reason']='Unresolved ownership';
    checkApproval(!stemStudioVerifiedArithmetic(checkImport($item,$scene,[1=>$path])),'Mixed review reasons');
    $cell=['worksheetImport'=>true,'sourcePage'=>1,'title'=>'Page 1 · 1','type'=>'multipart','points'=>4,
        'diagram'=>['id'=>$id],'sourceWarning'=>'This image is a source crop. Check for visible answers.',
        'prompt'=>"Label the parts of the animal cell.\nNucleus\nVacuole\nCell membrane\nCytoplasm",
        'parts'=>array_map(static fn($position,$name)=>['type'=>'essay','points'=>1,'prompt'=>$position.' label line: ___',
            'referenceKey'=>$name],['Top left','Top right','Bottom left','Bottom right'],['Vacuole','Cytoplasm','Cell membrane','Nucleus'])];
    stemStudioRecordCheck($cell,'fields');
    $scene['source_box_review']=['applied'=>true,'declared_complete'=>true,'issues_after'=>[],'confirmed_indices'=>[0]];
    $scene['items'][0]=['figure'=>'attached']+$source;
    foreach (['reason','figure_review'] as $issue) {
        $unresolved=$scene;
        $unresolved['items'][0][$issue]='Incomplete crop';
        checkApproval(!stemStudioSourceGroups([$cell],['pages'=>[$unresolved]]),'Unresolved label crop accepted');
    }
    foreach (['pass','rejectFirst','rejectSecond','missingSecond','timeout','duplicate','foreign','empty','malformed'] as $mode) {
        $draft=['questions'=>[$cell]];
        stemStudioCheckSources($draft,['pages'=>[$scene]],[1=>$path]);
        $checked=$draft['questions'][0];
        if ($mode==='pass') checkApproval(($checked['sourceCheck']['labelCrop']??null)===$id &&
            $checked['sourceWarning']==='This image is a source crop. Check for visible answers.' &&
            $checked['answerSeal']===stemStudioAnswerSeal($checked),'Missing exact reviewed image before pointer checks');
        else checkApproval($checked===$cell,'Label crop lost its hold on '.$mode);
    }
} finally {
    unlink($path);
}
echo "$checks approval checks passed including independent crop review\n";
$expanded=$next;
$expanded['prompt'].="\n(Problem 2: ".$first['prompt'].')';
$items=[$first,$expanded];
stemStudioLinkExercises($items);
checkApproval($items[1]===$expanded,'Repeated context');
echo "$checks checks including expanded references passed\n";
$grid=['diagram'=>['id'=>'plot'],'type'=>'essay'];
$measurements=$grid+['prompt'=>"Mass | Force | Extension\n0 | | 0\n50 | | 19\n100 | | 42",'referenceKey'=>'PRIVATE'];
$follow=$grid+['prompt'=>'Using your force-extension graph, find the gradient.'];
$items=[$measurements,$measurements,$follow];
stemStudioLinkMeasurements($items);
checkApproval(substr_count($items[2]['prompt'],'50 | | 19')===1 && !str_contains($items[2]['prompt'],'PRIVATE'),'Shared table not copied safely');
$items=[$measurements,['prompt'=>"Mass | Force | Extension\n0 | | 0\n100 | | 90"]+$grid,$follow];
stemStudioLinkMeasurements($items);
checkApproval(!empty($items[2]['sourceWarning']) && $items[2]['prompt']===$follow['prompt'],'Multiple tables');
$items=[$measurements,['diagram'=>['id'=>'unrelated']]+$follow];
stemStudioLinkMeasurements($items);
checkApproval($items[1]['prompt']===$follow['prompt'],'Unrelated grid');
$items=[$measurements,['prompt'=>$follow['prompt'].str_repeat('x',1880)]+$grid];
stemStudioLinkMeasurements($items);
checkApproval(!empty($items[1]['sourceWarning']),'Oversize context');
echo "$checks approval checks including measurement tables passed\n";
$lookup=['prompt'=>'Match your density to the closest value in the table.'];
$metals=['prompt'=>"Block | Volume\nA | ___\nMetal | Typical density (g/cm³)\nAluminum | 2.70\nIron | 7.87\nEnd",'referenceKey'=>'PRIVATE'];
$items=[$lookup,$metals,$metals];
stemStudioLinkDensityTables($items);
stemStudioLinkDensityTables($items);
checkApproval($items[0]['prompt']===$lookup['prompt']."\n\nMetal | Typical density (g/cm³)\nAluminum | 2.70\nIron | 7.87",'Reference table only once');
foreach ([[[0,0],true],[[0,1,5,0,5,3,1],true],[[1,0,12,3],true],
    [[1,0,0,3],false],[[0,1,5,0,5,2,3],false],[[0,1,5,0,5,3,4],false],
    [[0,1,5,0,5,3],false],[[0,0,1],false],[[false,0],false],[[0,-1],false]] as [$counts,$expected]) {
    checkApproval(stemStudioFigureCountsMatch(['sourceCounts'=>$counts,'studentCounts'=>$counts])===$expected,
        'Validate figure counts '.json_encode($counts));
}
foreach ([[],[$metals,['prompt'=>str_replace('7.87','9.00',$metals['prompt'])]],[$metals+['sourceWarning'=>'bad']]] as $sources) {
    $items=array_merge([$lookup],$sources);
    stemStudioLinkDensityTables($items);
    checkApproval(!empty($items[0]['sourceWarning']) && $items[0]['prompt']===$lookup['prompt'],'Missing or conflicting density data');
}
echo "$checks approval checks passed\n";
$items=[$lookup,['prompt'=>$metals['prompt']."\nMetal | Density\nTin | 7.31\nLead | 11.34\nGold | ___"]];
stemStudioLinkDensityTables($items);
checkApproval(!str_contains($items[0]['prompt'],'Tin'),'Partial reference table');
$items=[$lookup,['prompt'=>"Metal | Density\nTin | 7.31\nLead | 11.34\nGold | ___"]];
stemStudioLinkDensityTables($items);
checkApproval(!empty($items[0]['sourceWarning']),'Incomplete reference table');
echo "$checks checks including incomplete reference tables passed\n";

foreach ([
    ['none',[],[],true],
    ['none',[0],[0],false],
    ['uncertain',[],[],false],
    ['measured',[],[],false],
    ['measured',[0,-1.2],[0.0,-1.2],true],
    ['measured',[2.83,4],[2.81,2],false],
    ['measured',[3.5,22],[3.5,23],false],
    ['measured',[3.5,22],[22,3.5],false],
    ['measured',[3.5,22],[3.5],false],
    ['measured',[3.5,22],[3.5,'22'],false],
    ['measured',[INF],[INF],false],
    ['measured',['a'=>2],['a'=>2],false],
] as [$scaleStatus,$sourceReadings,$studentReadings,$expected]) {
    checkApproval(stemStudioScaleReadingsMatch(compact('scaleStatus','sourceReadings','studentReadings'))===$expected,
        'Scale comparison '.$scaleStatus);
}
echo "$checks approval checks including instrument readings passed\n";

$instructions="Calculate density. Circle FLOAT or SINK.\n\n";
$head=$instructions."Object | Mass | Volume | Density | Result\n";
$apple=['type'=>'essay','title'=>'Page 1 · 1','prompt'=>$head.'Apple | 25 g | 30 cm³ | ___ | ___','referenceKey'=>'PRIVATE'];
$stone=['type'=>'essay','title'=>'Page 1 · 2','prompt'=>$head.'Stone | 12 g | 5 mL | ___ | ___'];
$sort=['type'=>'essay','prompt'=>$instructions."FLOATS\nSINKS"];
$items=[$apple,$stone,$sort];
stemStudioLinkSortingRows($items);
$prompt=$items[2]['prompt'];
checkApproval(str_contains($prompt,'Apple | 25 g | 30 cm³') && str_contains($prompt,'Stone | 12 g | 5 mL')
    && !str_contains($prompt,'PRIVATE') && !isset($items[2]['referenceKey']),'Carry sorting inputs without answers');
stemStudioLinkSortingRows($items);
checkApproval($prompt===$items[2]['prompt'],'Sorting context added twice');
foreach ([$stone+['sourceWarning'=>'Check'],array_replace($stone,['title'=>'Page 1 · 3']),
    array_replace($stone,['prompt'=>$head.'Apple | 12 g | 5 mL | ___ | ___']),
    array_replace($stone,['prompt'=>$head.'Stone | 12 g | 5 mL | 2.4 | SINK'])] as $bad) {
    $items=[$apple,$bad,$sort];
    stemStudioLinkSortingRows($items);
    checkApproval(!empty($items[2]['sourceWarning']) && $items[2]['prompt']===$sort['prompt'],'Reject uncertain sorting data');
}
$unlabeled=['stem'=>'Question','kind'=>['Essay'=>[]]];
$trace=['pages'=>[['page'=>1,'questions'=>[$unlabeled,$unlabeled],'warnings'=>[]],
    ['page'=>2,'questions'=>[$unlabeled,$unlabeled],'warnings'=>[]]]];
checkApproval(array_column(stemStudioConvertTrace('', $trace,'Test')['questions'],'title')===
    ['Page 1 · 1','Page 1 · 2','Page 2 · 3','Page 2 · 4'],'Distinct fallback numbering');
echo "$checks approval checks including sorting and numbering passed\n";
$written=['type'=>'essay','points'=>1,'prompt'=>'a. Identify the element'];
$multi=['type'=>'multipart','worksheetImport'=>true,'sourcePage'=>1,'title'=>'Page 1 · 1',
    'sourceWarning'=>'No answer was supplied. Verify the prompt and add a key or use manual grading.',
    'prompt'=>'Use the periodic table.','referenceKey'=>'a. Gold b. 79',
    'parts'=>[$written,['prompt'=>'b. Give the atomic number']+$written]];
$plainTrace=['pages'=>[['page'=>1,'items'=>[['label'=>'1','index'=>0,'question_index'=>0,'status'=>'saved','figure'=>'none']],'questions'=>[[]]]]];
checkApproval(!stemStudioSourceGroups([$multi],$plainTrace),'Unverified multipart');
stemStudioRecordCheck($multi,'blind');
checkApproval(!stemStudioSourceGroups([$multi],$plainTrace),'A shared key cannot verify unkeyed written parts');
$multi['parts'][0]['referenceKey']='Gold';
$multi['parts'][1]['referenceKey']='79';
stemStudioRecordCheck($multi,'blind');
checkApproval((stemStudioSourceGroups([$multi],$plainTrace)[1][0]['parts']??[])===array_column($multi['parts'],'prompt'),'Compare all written parts');
foreach (['parts','diagram','choices','variants'] as $extra) {
    $dirty=$multi;
    $dirty['parts'][0][$extra]=['extra'];
    checkApproval(!stemStudioSourceGroups([$dirty],$plainTrace),'Unsupported nested content');
}
echo "Multipart source handling passed\n";
$sketch=['type'=>'essay','worksheetImport'=>true,'prompt'=>'Draw and label a picture of a cell in metaphase.',
    'referenceKey'=>'Draw X-shaped chromosomes. Label the poles and spindle.'];
stemStudioRecordCheck($sketch,'blind');
checkApproval(!stemStudioVerifiedArithmetic($sketch) && stemStudioProposedKey($sketch)===null,'Sketch rubric blocked');
$sketch['referenceKey']="Metaphase\n( *---X---* )\n* poles, X chromosome";
checkApproval(!stemStudioMissingSketch($sketch) && !stemStudioVerifiedArithmetic($sketch),'Sketch requires independent checks');
checkApproval(!stemStudioMissingSketch(['prompt'=>'Draw a conclusion from the data.']+$sketch),'Prose is not a drawing');
echo "Drawing reference checks passed\n";
$directions="Directions: Write answers next to the question. Draw pictures on the back of this page, in order.\n\n";
$written=['prompt'=>$directions.'What is mitosis?', 'referenceKey'=>'Division of the nucleus.']+$sketch;
checkApproval(!stemStudioMissingSketch($written),'Ignore page-wide drawing placement');
$actual=['prompt'=>$directions.'Draw and label a picture of telophase.', 'referenceKey'=>'Draw newly forming nuclei.']+$sketch;
checkApproval(stemStudioMissingSketch($actual),'Keep drawing requirement after page instructions');
$actual['referenceKey']="Telophase I\n[ (X) ]   [ (x) ]\nX and x are homologs.";
checkApproval(!stemStudioMissingSketch($actual),'Allow bracketed schematic');
$objective=['worksheetImport'=>true,'type'=>'essay','prompt'=>'Objective: Identify stages of cell respiration.',
    'referenceKey'=>'Review the diagram.'];
stemStudioRecordCheck($objective,'blind');
stemStudioUpdateVerification($objective);
stemStudioUpdateVerification($objective);
checkApproval(!$objective['verified'] && substr_count($objective['sourceWarning'],'lesson objective')===1,'Objective needs one review notice');
foreach (['Objective: ___','Objective: [blank]',"Objective: Read the text.\nWrite two sentences.",'Objective: What did you learn?'] as $prompt)
    checkApproval(!stemStudioObjectiveOnly(['prompt'=>$prompt]+$objective),'Do not treat an explicit task as a heading');
checkApproval(!stemStudioObjectiveOnly(['worksheetImport'=>false]+$objective),'Keep authored prompts intact');
