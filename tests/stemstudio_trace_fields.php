<?php
// Offline synthetic verSHion trace. Run with a disposable assessment/qimages.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudiorubrics.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$checks=0;

function traceExpect(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function traceBlank(string $stem,array $accept): array {
    return ['stem'=>$stem,'kind'=>['Blank'=>compact('accept')]];
}
function traceGroup(string $stem,array ...$parts): array {
    return ['stem'=>$stem,'kind'=>['Multipart'=>compact('parts')]];
}
function traceRead(array $question,string $dir=__DIR__): array {
    $trace=['pages'=>[['page'=>1,'questions'=>[$question],'warnings'=>[]]]];
    $before=json_encode($trace,JSON_THROW_ON_ERROR);
    $draft=stemStudioConvertTrace($dir,$trace,'Synthetic worksheet');
    traceExpect(count($draft['questions'])===1 && json_encode($trace,JSON_THROW_ON_ERROR)===$before,
        'The source question and page index must remain intact');
    return $draft['questions'][0];
}
function traceStudent(array $q): array {
    global $DBH;
    $draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
    $draft=stemStudioRecoverWorksheetFields($draft);
    traceExpect($draft===stemStudioRecoverWorksheetFields($draft),'A second reopen changed the responses');
    $saved=$draft['questions'][0];
    if (!empty($q['sourceWarning'])) {
        traceExpect(empty($saved['approved']) && !empty(stemStudioCheckDraft($DBH,$draft,true)[0]['error']),
            'A held import bypassed teacher review');
    }
    $saved['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    traceExpect(empty($check['error']),$check['error']??'Approved question failed validation');
    $compiled=stemStudioCompileQuestion($saved,true);
    $view=stemStudioRender($DBH,$compiled,7,true,false);
    traceExpect(empty($view['errors']) && !isset($view['jsparams']['ans']) &&
        !preg_match('/private-|teacher-only|media\//i',json_encode($view,JSON_UNESCAPED_SLASHES)),
        'A student received private answer, warning or file data');
    return [$compiled,$view['html']];
}
function traceScore(array $q,array $responses,array $expected): void {
    global $DBH;
    [$compiled]=traceStudent($q);
    $_POST=[];
    foreach ($responses as $i=>$value) $_POST['qn'.(count($responses)>1?1000+$i:0)]=$value;
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    traceExpect(empty($score['errors']) && array_map('floatval',$score['raw'])===$expected,
        'The native scorer no longer accepts the intended spellings independently');
}

$one=traceBlank('First value ___',[['private-one','private-alt','private-other']]);
$two=traceBlank("For the next pair, use capitals.\nSecond ____\nThird [blank]",[['private-two'],['  ','0','0']]);
$three=traceRead(traceGroup('Complete these entries.',$one,$two));
traceExpect($three['type']==='multipart' && array_column($three['parts'],'type')===['string','string','string'] &&
    array_column($three['parts'],'points')===[.5,.25,.25] && str_contains($three['parts'][1]['prompt'],'use capitals') &&
    $three['parts'][2]['blankanswer']==='0' && $three['parts'][2]['blankalt1']==='',
    'A nested blank lost its directions, zero key, or parent credit');
traceScore($three,['private-alt','private-two','0'],[1.,1.,1.]);
traceScore($three,['private-other','incorrect','0'],[1.,0.,1.]);

$partial=traceRead(traceGroup('Answer the following.',
    traceGroup('Study both entries.',$one,traceBlank('Missing ___',[[]]))+['sourceWarning'=>'Teacher-only reminder.'],
    traceBlank("Third ___\nFourth ___\nFifth ___",[['private-third'],['   '],['private-last']])));
traceExpect(array_column($partial['parts'],'type')===['string','essay','string','essay','string'] &&
    $partial['parts'][4]['blankanswer']==='private-last' &&
    str_contains($partial['parts'][0]['prompt'],'Study both entries.') &&
    str_contains($partial['sourceWarning'],'Teacher-only reminder.'),'Nested fields shifted across absent keys');
traceExpect(stemStudioImportSummary(['questions'=>[$partial]])===['questions'=>1,'fields'=>5,'keyed'=>3],
    'Fields and missing responses must count independently');
$pending=stemStudioPendingFields($partial);
traceExpect(array_column($pending,'field')===[2,4] && !str_contains(json_encode(stemStudioKeyRequest($partial,0)),'private-'),
    'A key request exposed a supplied answer or requested the wrong position');
traceStudent($partial);
$fixed=$partial;
stemStudioApplyFieldKeys($fixed,['type'=>'multipart','answer'=>'','fields'=>[
    ['field'=>4,'type'=>'essay','answer'=>'private-replacement'],
    ['field'=>2,'type'=>'review','answer'=>'']
]],$pending);
traceExpect(array_column(stemStudioPendingFields($fixed),'field')===[2] &&
    $fixed['parts'][3]['referenceKey']==='private-replacement' && $fixed['parts'][0]===$partial['parts'][0] &&
    $fixed['parts'][4]===$partial['parts'][4] && empty($fixed['approved']),'Completing one response displaced another');
traceStudent($fixed);

$inline=traceRead(traceBlank('Between ___ and ___ is [blank].',[['private-start'],[],['private-end']]));
traceExpect($inline['prompt']==='Between [1] and [2] is [3].' && array_column(stemStudioPendingFields($inline),'field')===[2] &&
    $inline['parts'][2]['blankanswer']==='private-end','Inline blanks lost their sentence or changed order');
traceStudent($inline);
foreach ([[],[[]],[['  ']],[['?']],[['unknown']],[['[blank]']]] as $empty) {
    $held=traceRead(traceBlank('A name ___',$empty));
    traceExpect($held['type']==='essay' && stemStudioNeedsReference($held) && !empty($held['sourceWarning']) &&
        !isset($held['blankanswer']),'An empty or placeholder key became gradable');
    traceStudent($held);
}
$missing=traceRead(['stem'=>"A ___\nB ___",'kind'=>['Blank'=>[]]]);
traceExpect(array_column(stemStudioPendingFields($missing),'field')===[1,2],'Omitted accept vector lost printed fields');
traceStudent($missing);
$noMarkers=traceRead(traceBlank('Enter the two names.',[['private-name'],[]]));
traceExpect(array_column(stemStudioPendingFields($noMarkers),'field')===[2] &&
    $noMarkers['parts'][0]['blankanswer']==='private-name' && !empty($noMarkers['sourceWarning']),
    'A missing printed marker hid an explicit unkeyed response');
traceStudent($noMarkers);
$noText=traceRead(traceGroup('Answer both.',traceBlank('',[['private-one']]),$two));
traceExpect(!empty($noText['sourceWarning']) && $noText['parts'][0]['blankanswer']==='private-one',
    'Missing child text must retain its original answer and be held for review');
traceStudent($noText);

function traceUnassigned(array $q): void {
    global $DBH;
    $draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]],JSON_THROW_ON_ERROR),true));
    $saved=stemStudioRecoverWorksheetFields($draft)['questions'][0];
    traceExpect(!empty($saved['sourceWarning']) && empty($saved['approved']) && stemStudioUnassignedPrompt($saved),
        'A nested response in shared instructions must survive saving as an unresolved blank');
    $saved['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true)[0];
    traceExpect(str_contains($check['error']??'','shared prompt'),'Approval bypassed a missing shared field');
    try {
        stemStudioCompileQuestion($saved,true);
        traceExpect(false,'Compiled an unassigned blank as part of another response');
    } catch (InvalidArgumentException $e) {
        traceExpect(str_contains($e->getMessage(),'shared prompt'),'Wrong reason for holding the imported group');
    }
}
$redundant=traceRead(traceGroup('Answer these.',traceGroup('First pair ___',$one,$one),$two));
// Three similarly named fields across groups cannot satisfy a nested group
// merely because their total matches its three blanks.
$scoped=traceRead(traceGroup('Answer these.',traceGroup('First pair ___',$one,$one),$one));
traceExpect(count($scoped['parts'])===3,'Expected two nested fields and one sibling');
$scoped['prompt']="Parts 1–2\nMass: [blank] g, volume: [blank] mL and density: [blank] g/mL";
foreach ($scoped['parts'] as $idx=>$field) $scoped['parts'][$idx]['prompt']='Blank '.($idx+1).' ___';
traceUnassigned($scoped);
$scoped['prompt']='From ___ to ___ in ___ hours.';
traceExpect(!stemStudioUnassignedPrompt($scoped),'Numbered responses in prose lost their mappings');
$scoped['prompt']='Mass: (Response A) g';
traceExpect(!stemStudioUnassignedPrompt($scoped),'Plain worksheet text treated like a link');
$scoped['sharedResponses']=['Response A'];
traceUnassigned($scoped);
$scoped['parts'][1]['prompt']='Response A. Mass?';
traceExpect(!stemStudioUnassignedPrompt($scoped),'The repaired response link was not recognized');
$scoped['parts'][2]['prompt']='Response A. Different question';
traceUnassigned($scoped);
traceUnassigned($redundant);
traceExpect($redundant['prompt']==="Answer these.\nParts 1–2\nFirst pair [blank]" &&
    $redundant['parts'][0]['prompt']==='First value ___','Group directions changed the first response');
$redundant['prompt']=str_replace('[blank]','(ungraded workspace)',$redundant['prompt']);
[, $html]=traceStudent($redundant);
traceExpect(str_contains($html,'First pair (ungraded workspace)') && substr_count($html,'name="qn10')===4,
    'Marking the shared blank as workspace lost a field or the original directions');
traceScore($redundant,['private-one','private-alt','private-two','0'],[1.,1.,1.,1.]);

// A Short has no inline marker of its own. It must never be graded where
// the worksheet asked for a different quantity in the group instructions.
$force=traceBlank('Force: ___ N',[['1']]);
$volume=['stem'=>'What is the volume in mL?','kind'=>['Short'=>['sample'=>'20']]];
$density=traceBlank('Density: ___ g/mL',[['3']]);
$measures=traceRead(traceGroup('Complete each item.',$force,traceGroup('Mass: ___ g',$volume,$density)));
traceUnassigned($measures);
traceExpect($measures['prompt']==="Complete each item.\nParts 2–3\nMass: [blank] g" &&
    $measures['parts'][1]['prompt']===$volume['stem'] && $measures['parts'][1]['number']==='20' &&
    array_column($measures['parts'],'points')===[.5,.25,.25],'The mass blank inherited the volume answer or credit');
$measures['prompt']=str_replace('[blank]','(Response A)',$measures['prompt']);
$measures['parts'][]=['type'=>'number','prompt'=>'Response A. Enter the missing value.','number'=>'60','points'=>1];
$measures['points']++;
[, $html]=traceStudent($measures);
traceExpect(str_contains($html,'Mass: (Response A) g') && substr_count($html,'name="qn10')===4 &&
    strpos($html,$volume['stem'])!==false && strpos($html,$volume['stem'])<strpos($html,'name="qn1001"') &&
    strpos($html,'Response A. Enter the missing value.')!==false &&
    strpos($html,'Response A. Enter the missing value.')<strpos($html,'name="qn1003"'),
    'The new mass field replaced the independent input for volume');
traceScore($measures,['1','20','3','60'],[1.,1.,1.,1.]);
traceScore($measures,['1','60','3','20'],[1.,0.,1.,0.]);

$volume['stem']='Volume: [blank] mL';
$own=traceRead(traceGroup('Complete each item.',traceGroup('For the sample.',$volume,$density),$force));
traceExpect(!stemStudioUnassignedPrompt($own) && $own['parts'][0]['prompt']==="For the sample.\nVolume: [blank] mL",
    'The child’s own blank was mistaken for a shared response');
[, $html]=traceStudent($own);
traceExpect(preg_match('~Volume: (?:<span>)?<input [^>]*name="qn1000"[^>]*>(?:</?span\b[^>]*>)* mL\b~',$html)===1,
    'A numeric part lost its own inline field or printed suffix');
traceScore($own,['20','3','1'],[1.,1.,1.]);

// The leading sibling expands to two controls. The first nested row then
// adds another before the group containing the repeated volume prompt.
$deep=traceRead(traceGroup('Answer all parts.',$two,traceGroup('Measurements.',$force,
    traceGroup('Volume: ___ mL',$volume,$density))));
traceUnassigned($deep);
traceExpect($deep['prompt']==="Answer all parts.\nParts 3–5\nMeasurements.\nParts 4–5\nVolume: [blank] mL" &&
    $deep['parts'][3]['prompt']==='Volume: [blank] mL','Nested headings restarted their numbering at Part 1');
$deep['prompt']=str_replace('[blank]','(Response A)',$deep['prompt']);
$deep['parts'][3]['prompt']='Response A. '.$deep['parts'][3]['prompt'];
[, $html]=traceStudent($deep);
traceExpect(str_contains($html,'Volume: (Response A) mL') &&
    preg_match('~Response A\. Volume: (?:<span>)?<input [^>]*name="qn1003"[^>]*>(?:</?span\b[^>]*>)* mL\b~',$html)===1 &&
    substr_count($html,'name="qn10')===5,
    'Linking the volume blank duplicated or moved a control after a leading group');
traceScore($deep,['private-two','0','1','20','3'],[1.,1.,1.,1.,1.]);

$grid="Fill the grid.\nRow | Item\nA | ___\nB | ___";
$gridItem=traceRead(traceBlank($grid,[]));
traceExpect($gridItem['type']==='essay' && $gridItem['prompt']===$grid &&
    array_column(stemStudioResponsePlan($gridItem),'kind')===['cell','cell'] && stemStudioNeedsReference($gridItem),
    'An explicit Blank replaced the source table and lost the original row and column addresses');
$sourceKeys=[['private-top'],['private-bottom','private-alt']];
$gridKeys=traceRead(traceBlank($grid,$sourceKeys));
traceExpect(json_decode($gridKeys['referenceKey'],true)===$sourceKeys && !empty($gridKeys['sourceWarning']) &&
    !isset($gridKeys['tableCells']),'Synthetic list numbers were presented as printed row labels');
traceStudent($gridKeys);
$mismatch=traceRead(traceBlank("A ___\nB ___\nC ___",[['private-first'],['private-misaligned']]));
traceExpect(array_column(stemStudioPendingFields($mismatch),'field')===[1,2,3] &&
    str_contains($mismatch['referenceKey'],'private-misaligned') && !empty($mismatch['sourceWarning']),
    'A short vector was silently aligned or discarded');
traceStudent($mismatch);
$extra=traceRead(traceBlank('A ___',[['private-first'],[]]));
traceExpect(array_column(stemStudioPendingFields($extra),'field')===[1,2] &&
    str_contains($extra['referenceKey'],'private-first') && !empty($extra['sourceWarning']),
    'An overlong vector hid an omitted answer or assigned it to an uncertain position');
traceStudent($extra);
$numbered=traceRead(traceBlank("1. First ___\n2. Second ___",[['private-A'],['private-B'],[]]));
$reopened=stemStudioRecoverWorksheetFields(['questions'=>[$numbered]])['questions'][0];
traceExpect(array_column(stemStudioPendingFields($reopened),'field')===[1,2,3] &&
    !preg_match('/^\d+[.)]/m',$reopened['referenceKey']),
    'Unmatched lists must not become a labelled key on the next open');
foreach ([['private-a','private-b','private-c','private-d'],['private-a *or* private-b'],['private-'.str_repeat('x',120)]] as $unsupported) {
    $held=traceRead(traceGroup('Answer both.',$one,traceBlank('Special response ___',[$unsupported])));
    traceExpect($held['parts'][1]['type']==='essay' && str_contains($held['parts'][1]['referenceKey'],end($unsupported)) &&
        !empty($held['sourceWarning']) && $held['parts'][0]['blankalt2']==='private-other',
        'The importer truncated an unsupported spelling or lost a sibling key');
    traceStudent($held);
}

$single=traceRead(traceGroup('Enter one value.',$one));
traceExpect($single['type']==='string' && str_contains($single['prompt'],'Enter one value.'),'A single wrapper lost its key');
traceScore($single,['private-alt'],[1.]);
$weighted=traceRead(traceGroup('Use the stated weights.',
    traceGroup('First group.',$one+['points'=>.4],$two+['points'=>1.1])+['points'=>1.5],
    traceBlank('Final ___',[['private-last']])+['points'=>2.5])+['points'=>4]);
traceExpect(array_column($weighted['parts'],'points')===[.4,.55,.55,2.5] &&
    parseQuestionPartPoints(array_column($weighted['parts'],'points'))[1]===4,
    'A nested group was given the wrong share of the original points');
traceStudent($weighted);
$invalid=traceRead(traceGroup('Check the weights.',$one+['points'=>2],$two+['points'=>1])+['points'=>1]);
traceExpect(str_contains($invalid['sourceWarning'],'points') && array_column($invalid['parts'],'points')===[.5,.25,.25],
    'An invalid printed total must be held with an exact fallback weight');
traceStudent($invalid);
$ordinary=[];
foreach (range(1,6) as $i) $ordinary[]=['stem'=>"Task $i",'kind'=>['Short'=>['sample'=>'']]];
$untouched=traceRead(traceGroup('Ordinary group.',...$ordinary));
traceExpect(array_column($untouched['parts'],'points')===[.2,.16,.16,.16,.16,.16],
    'Changed the legacy point signature for unedited short-answer groups');

$symbols=traceRead(traceGroup('Give the chemical symbols for these elements.',
    traceGroup('First pair.',traceBlank("Cobalt ___\nNobelium ___",[['Co','CO'],['No','NO']])),
    traceBlank('Oxygen ___',[['O']])));
traceExpect(!empty($symbols['sourceWarning']) && $symbols['parts'][0]['blankalt1']==='' &&
    $symbols['parts'][1]['blankalt1']==='','A chemical spelling conflict escaped the parent review');
traceScore($symbols,['CO','NO','O'],[0.,0.,1.]);
traceScore($symbols,['Co','No','O'],[1.,1.,1.]);

function traceLabels(int $count): array {
    $parts=[];
    for ($i=1;$i<=$count;$i++) $parts[]=traceBlank("Entry $i ___",[["private-key-$i","private-alias-$i"]]);
    return traceGroup('Identify the entries.',...$parts);
}
$twelve=traceRead(traceLabels(12));
traceExpect(count($twelve['parts'])===12 && parseQuestionPartPoints(array_column($twelve['parts'],'points'))[1]===1,
    'Twelve independent text fields must fit without a drawing');
$credits=array_column($twelve['parts'],'points');
traceExpect(round(max($credits)-min($credits),2)<=.01,'Rounding gave one field a disproportionate share of credit');
traceStudent($twelve);
$overflow=traceRead(traceLabels(13));
traceExpect($overflow['type']==='essay' && str_contains($overflow['prompt'],'Entry 13') &&
    str_contains($overflow['referenceKey'],'private-alias-13') && !empty($overflow['sourceWarning']),
    'An over-limit group lost child prompts or accepted spellings');
traceStudent($overflow);
$large=traceRead(traceGroup('Long group.',...array_fill(0,13,traceBlank(str_repeat('Word ',32).' ___',[['private-a']]))));
traceExpect($large['type']==='multipart' && count($large['parts'])<=12 &&
    substr_count(implode("\n",array_column($large['parts'],'prompt')),'Word')===13*32 &&
    substr_count(implode("\n",array_column($large['parts'],'referenceKey')),'private-a')===13,
    'A written fallback exceeded the prompt length limit or dropped a response');
traceStudent($large);
$some=traceBlank("One ___\nTwo ___",[['private-a'],[]]);
$half=traceRead(traceGroup('Partly completed group.',...array_fill(0,7,$some)));
traceExpect(count(stemStudioPendingFields($half))===7 && substr_count($half['referenceKey'],'private-a')===7 &&
    !empty($half['sourceWarning']),'A partially keyed overflow was marked complete');
traceStudent($half);
$mixed=traceLabels(8);
$mixed['kind']['Multipart']['parts'][]=['stem'=>'Count the objects.','kind'=>['Short'=>['sample'=>'2']]];
$mixed['kind']['Multipart']['parts'][]=['stem'=>'Select the color.','kind'=>['Mc'=>['answers'=>[
    ['text'=>'Red','correct'=>true],['text'=>'Blue','correct'=>false]
]]]];
$overEight=traceRead($mixed);
traceExpect(count($overEight['parts'])===10 && $overEight['parts'][7]['blankalt1']==='private-alias-8' &&
    $overEight['parts'][8]['referenceKey']==='2' && $overEight['parts'][9]['referenceKey']==='Red' &&
    str_contains($overEight['parts'][9]['prompt'],'Blue, Red') && !empty($overEight['sourceWarning']),
    'The mixed question limit discarded valid fill-ins, choices or answer references');
traceStudent($overEight);

stemStudioWorkspace(function(string $dir) use ($one,$two) {
    mkdir("$dir/media");
    foreach (['red'=>0xff0000,'blue'=>0x0000ff] as $name=>$color) {
        $image=imagecreatetruecolor(90,50);
        imagefill($image,0,0,$color);
        imagepng($image,"$dir/media/$name.png");
    }
    $red=['image'=>['file'=>'media/red.png']];
    $blue=['image'=>['file'=>'media/blue.png']];
    $oneImage=traceRead(traceGroup('Use the illustration.',$one+$red,$two),$dir);
    $diagram=$oneImage['diagram'];
    traceExpect(!empty($oneImage['sourceWarning']) && !isset($diagram['source']) &&
        $diagram['id']===stemStudioSaveImage(file_get_contents("$dir/media/red.png")),'A nested diagram went missing');
    [, $html]=traceStudent($oneImage);
    traceExpect(substr_count($html,$diagram['id'].'.png')===1,'Students must see a shared diagram exactly once');
    $duplicate=traceRead(traceGroup('Use the illustration.',$one+$red,$two+$red)+$red,$dir);
    traceExpect($duplicate['diagram']===$diagram,'Duplicate figure attachments became separate drawings');

    $multiple=traceRead(traceGroup('Compare both diagrams.',$one+$red,$two+$blue),$dir);
    $sheet=imagecreatefrompng(dirname(__DIR__).stemStudioFigurePath($multiple['diagram']['id']));
    $x=intdiv(imagesx($sheet),2);
    traceExpect(imagecolorat($sheet,$x,50)===0xff0000 && imagecolorat($sheet,$x,imagesy($sheet)-10)===0x0000ff &&
        str_contains($multiple['parts'][0]['prompt'],'Figure 1.') && str_contains($multiple['parts'][1]['prompt'],'Figure 2.') &&
        str_contains($multiple['sourceWarning'],'static image') && !isset($multiple['diagram']['source']),
        'Multiple figures must remain identifiable and be flagged as static');
    traceStudent($multiple);
    $editable=['id'=>'leaf-cross-section','params'=>['stomata'=>'Open','show_answers'=>false]];
    $withControls=traceRead(traceGroup('Use the plant.',$one,$two+$red+['figure'=>$editable]),$dir);
    traceExpect($withControls['diagram']['source']===$editable['id'] && $withControls['diagram']['params']===$editable['params'] &&
        $withControls['diagram']['id']===stemStudioRenderFigure($editable),'Editable nested diagram lost its controls');
    traceStudent($withControls);
    $noCrop=traceRead(traceGroup('Use the plant.',$one,$two+['figure'=>$editable]),$dir);
    traceExpect($noCrop['diagram']===$withControls['diagram'],'A nested illustration without a crop lost its editable generator');
    traceStudent($noCrop);

    file_put_contents("$dir/media/corrupt.png",'invalid');
    copy("$dir/media/red.png","$dir/outside.png");
    foreach ([['missingImage'=>true],['image'=>['file'=>'media/missing.png']],['image'=>['file'=>'media/../outside.png']],
        ['image'=>['file'=>'media/corrupt.png']]] as $broken) {
        $held=traceRead(traceGroup('Complete the group.',$one+$broken,$two),$dir);
        traceExpect(!isset($held['diagram']) && str_contains($held['sourceWarning'],'Missing figure') &&
            count($held['parts'])===3,'A missing or invalid child figure dropped the question or loaded an unsafe path');
        traceStudent($held);
    }
    $labels=traceRead(traceLabels(26)+$red,$dir);
    traceExpect(count($labels['parts'])===26,'A full set of 26 keyed figure labels should fit');
    traceStudent($labels);
    $over=traceRead(traceLabels(27)+$red,$dir);
    traceExpect($over['type']==='essay' && isset($over['diagram']) && str_contains($over['prompt'],'Entry 27') &&
        str_contains($over['referenceKey'],'private-alias-27'),'The diagram limit dropped the last answer');
    traceStudent($over);

    $page=['page'=>1,'warnings'=>[],'questions'=>[$one+$red,traceBlank('___',[[]])],
        'items'=>[['question_index'=>1,'label'=>'B']]];
    $shared=stemStudioConvertTrace($dir,['pages'=>[$page]],'Synthetic')['questions'][1];
    traceExpect($shared['diagram']===$diagram && str_contains($shared['prompt'],'B.') &&
        stemStudioNeedsReference($shared) && str_contains($shared['sourceWarning'],'No answer'),
        'Unkeyed standalone marker lost its label or the shared figure');
    traceStudent($shared);
});
echo "$checks verSHion response checks passed\n";
