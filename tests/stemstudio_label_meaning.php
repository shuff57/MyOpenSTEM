<?php
// Word labels on figures share the word-cell wording and meaning checks.
// Synthetic data, an in-memory verdict store and scripted models only.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetmeaning.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$CFG['GEN']['stem_cell_meaning']=false;
$CFG['hooks']['assess2/questions/score_engine']=__DIR__.'/fixtures/stemstudio/ai-checks-hook.php';

class LabelMeaningFixture extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $query), $options);
    }
}
$DBH=new LabelMeaningFixture('sqlite::memory:');
function labelStore(): void {
    $GLOBALS['DBH']->exec('CREATE TABLE imas_stem_cell_meaning (
        questionsetid, response_hash, verdict, created, UNIQUE(questionsetid,response_hash))');
}
labelStore();
$checks=0;
function labelAssert(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
    ++$GLOBALS['checks'];
}
function labelScore(array $question,array $attempt,bool $live): array {
    $GLOBALS['stemStudioLiveScoring']=$live;
    $_POST=[];
    foreach ($attempt as $i=>$value) $_POST['qn'.(1000+$i)]=$value;
    try {
        $result=stemStudioStandalone($GLOBALS['DBH'],$question,7,true)->scoreQuestion(0);
        labelAssert(empty($result['errors']),'Native scoring errors');
        return stemTestOffered(array_map('floatval',$result['raw']));
    } finally {
        unset($GLOBALS['stemStudioLiveScoring']);
        $_POST=[];
    }
}

$im=imagecreatetruecolor(600,400);
imagefill($im,0,0,0xffffff);
imagesetpixel($im,300,200,random_int(1,0xfffffe));
ob_start();
imagepng($im);
$figure=stemStudioSaveImage(ob_get_clean());
$file=__DIR__.'/../assessment/qimages/'.$figure.'.png';
register_shutdown_function(static function() use ($file) {if (is_file($file)) unlink($file);});

function labelItem(array $answers,string $prompt='Microscope Parts Worksheet'): array {
    $parts=[];
    foreach ($answers as $i=>$answer) $parts[]=['type'=>'string','prompt'=>'Left blank '.($i+1).': ___',
        'blankanswer'=>$answer,'points'=>1,'pin'=>['x'=>10,'y'=>10+8*$i,'width'=>15]];
    return ['type'=>'multipart','title'=>'Page 1','worksheetImport'=>true,'prompt'=>$prompt,'points'=>count($answers),
        'diagram'=>['id'=>$GLOBALS['figure'],'alt'=>'Synthetic drawing'],'parts'=>$parts];
}

// Only plain words get the meaning check.
$mixed=labelItem(['Ocular lens','Stage','NaOH','DNA','Na','x-axis','45','Arm']);
$mixed['parts'][7]['casesensitive']=true;
labelAssert(array_keys(stemStudioWordLabelParts($mixed))===[0,1],'Symbol, formula, number or case-sensitive label judged');
$symbols=labelItem(['Sodium','Iron'],'Write the symbol shown by each marker.');
labelAssert(stemStudioWordLabelParts($symbols)===[],'A notation instruction must keep exact grading');
$noFigure=labelItem(['Stage','Arm']);
unset($noFigure['diagram']);
labelAssert(stemStudioWordLabelParts($noFigure)===[],'A blank without a figure is not a label');
$unplaced=labelItem(['Stage','Arm']);
unset($unplaced['parts'][0]['pin'],$unplaced['parts'][1]['pin']);
labelAssert(stemStudioWordLabelParts($unplaced)===[],'An unplaced blank is not a label');
$unplaced['responseLayout']=['fields'=>[['kind'=>'label'],['kind'=>'value']]];
labelAssert(array_keys(stemStudioWordLabelParts($unplaced))===[0],'A boxed label field was missed');

$item=labelItem(['Ocular lens','Stage','Condenser']);
$item['approved']=true;
$question=stemStudioCompileQuestion($item,true);
labelAssert(substr_count($question['control'],'$stemmeaning[')===3 && !str_contains($question['text'],'Ocular'),
    'Compiled opt-in or exposed answer');
$calls=[];
$stemCellMeaningTestJudge=static function(array $cells) use (&$calls) {
    $calls[]=$cells;
    return array_map(static fn($c)=>match(mb_strtolower($c['response'])) {
        'eyepiece'=>'same','platform'=>'uncertain',default=>'different'},$cells);
};
labelAssert(labelScore($question,['Ocular lens','Stage','Condenser'],true)===[1.0,1.0,1.0] && !$calls,'Exact answers');
labelAssert(labelScore($question,['','',''],true)===[0.0,0.0,0.0] && !$calls,'Blank earned credit');
labelAssert(labelScore($question,['Stage','Condenser','Ocular lens'],true)===[0.0,0.0,0.0] && !$calls,
    'A swapped label reached the judge or earned credit');
labelAssert(labelScore($question,['Objective lens','platform','Diaphragm'],true)===[0.0,0.0,0.0] && count($calls)===1,
    'Wrong or uncertain wording earned credit');
labelAssert(labelScore($question,['eyepiece','Stage','Condenser'],false)===[0.0,1.0,1.0],'Unrecorded wording applied offline');
$calls=[];
labelAssert(labelScore($question,['eyepiece','Stage','Condenser'],true)===[1.0,1.0,1.0] && count($calls)===1 &&
    str_contains($calls[0][0]['context'],'Diagram label. Microscope Parts Worksheet Left blank 1'),'Synonym or context');
$calls=[];
labelAssert(labelScore($question,['Eyepiece','Stage','Condenser'],false)===[1.0,1.0,1.0] && !$calls,'Cached verdict not replayed');
labelAssert(labelScore($question,['Ocular lens','eyepiece','Condenser'],false)===[1.0,0.0,1.0],'Verdict moved to another label');
$trial=stemStudioTrial($DBH,$item,['qn1000'=>'eyepiece','qn1001'=>'Stage','qn1002'=>'Condenser'],true);
labelAssert(array_column($trial['parts'],'credit')==[0,1,1] && !$calls,'A preview used a cached or live judgement');
$stemCellMeaningTestJudge=static function() {throw new RuntimeException('down');};
labelAssert(labelScore($question,['viewing lens','Stage','Condenser'],true)===[0.0,1.0,1.0],'Judge failure earned credit');
$DBH->exec('DROP TABLE imas_stem_cell_meaning');
$stemCellMeaningTestJudge=static fn(array $cells)=>array_map(static fn()=>'same',$cells);
labelAssert(labelScore($question,['glass','Stage','Condenser'],true)===[0.0,1.0,1.0],'Unrecorded verdict earned credit');
labelStore();
unset($stemCellMeaningTestJudge);

// Import proposals are confirmed one by one and never widen onto a neighbour.
$held=labelItem(['Ocular lens','Stage','Stage clips','Illuminator','Objective lens']);
$held['sourceWarning']='Check the answer positions on the figure before assigning.';
$asked=[];
$fake=static function($instruction,$content,$task,$schema) use (&$asked) {
    $asked[]=$content;
    if (isset($content['cells'])) return ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>match($c['answer']) {
        'Ocular lens'=>['NaCl','stage','Stage clip','lens','eyepiece','ocular'],
        'Stage'=>['platform'],
        'Stage clips'=>['slide holder','specimen holder','stage holder'],
        'Illuminator'=>['mirror','lamp'],
        'Objective lens'=>['lens','objective','Objective lenses','viewing lens'],
        default=>[]}],$content['cells'])];
    return ['results'=>array_map(static fn($p)=>['index'=>$p['index'],
        'verdict'=>in_array($p['candidate'],['platform','mirror'],true)?'different':'same'],$content['pairs'])];
};
$draft=['questions'=>[$held]];
stemStudioExpandTableAccepts($draft,$fake);
$parts=$draft['questions'][0]['parts'];
$alternates=array_map(static fn($p)=>array_values(array_filter([$p['blankalt1']??'',$p['blankalt2']??''])),$parts);
labelAssert(count($asked)===2 && count($asked[0]['cells'])===5 &&
    str_contains($asked[0]['cells'][0]['givenInRow'],'Stage clips'),'One proposal and one confirmation with neighbours named');
labelAssert($alternates===[['eyepiece','ocular'],[],['slide holder','specimen holder'],['lamp'],
    ['objective','Objective lenses']],'Wrong alternates: '.json_encode($alternates));
labelAssert(empty($draft['questions'][0]['verified']) && empty($draft['questions'][0]['approved']) &&
    !isset($draft['questions'][0]['answerCheck']) &&
    str_contains($draft['questions'][0]['sourceWarning'],'Alternate names added.'),'A widened held item lost its hold');
$again=$draft;
stemStudioExpandTableAccepts($again,static fn($i,$content)=>isset($content['cells'])?['results'=>[]]:[]);
labelAssert($again===$draft,'A second pass changed the item');
$approved=$held;
$approved['approved']=true;
$stale=$held;
$stale['answerCheck']='blind';
$stale['answerSeal']=str_repeat('0',64);
$quiet=['questions'=>[$approved,$stale]];
$before=$quiet;
stemStudioExpandTableAccepts($quiet,static function() {throw new LogicException('Asked about an approved or stale item');});
labelAssert($quiet===$before,'Approved or stale item changed');
$failed=['questions'=>[$held]];
stemStudioExpandTableAccepts($failed,static function() {throw new RuntimeException('down');});
labelAssert($failed['questions'][0]===$held,'A failed model changed the item');
$recovered=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'][0];
labelAssert(array_column($recovered['parts'],'blankalt1')===array_column($parts,'blankalt1') && empty($recovered['verified']),
    'Reopening dropped alternates or released the hold');
$teacher=$draft['questions'][0];
$teacher['approved']=true;
$compiled=stemStudioCompileQuestion($teacher,true);
labelAssert(labelScore($compiled,['eyepiece','Stage','slide holder','lamp','objective'],false)===[1.0,1.0,1.0,1.0,1.0],
    'Confirmed wording rejected');
labelAssert(labelScore($compiled,['objective','Stage clips','Stage','Ocular lens',''],false)===[0.0,0.0,0.0,0.0,0.0],
    'Swapped or blank answer earned credit');
labelAssert(labelScore($compiled,['lens','platform','stage holder','mirror','lens'],false)===[0.0,0.0,0.0,0.0,0.0],
    'Ambiguous, rejected or unconfirmed wording earned credit');

// A judge that accepts everything still cannot reach a neighbour's plural.
$twins=labelItem(['Ocular lenses','Eyepiece tube']);
$twins['parts'][0]['blankalt1']='eyepieces';
$twins['approved']=true;
$paired=stemStudioCompileQuestion($twins,true);
$stemCellMeaningTestJudge=static function(array $cells) use (&$calls) {
    $calls[]=$cells;
    return array_map(static fn()=>'same',$cells);
};
$calls=[];
labelAssert(labelScore($paired,['eyepiece tubes','eyepiece'],true)===[0.0,0.0] && !$calls,
    'A neighbouring answer in the other number reached the judge');
labelAssert(labelScore($paired,['viewing lens','viewing tube'],true)===[1.0,1.0],'Ordinary wording no longer judged');
unset($stemCellMeaningTestJudge);

// A checked label question stays checked when its confirmed words are added.
$checked=labelItem(['Ocular lens','Stage']);
unset($checked['parts'][0]['pin'],$checked['parts'][1]['pin']);
$checked['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>[['kind'=>'label','box'=>[]],['kind'=>'label','box'=>[]]]];
stemStudioRecordCheck($checked,'fields');
labelAssert(!empty($checked['verified']) && stemStudioVerification($checked)!==null,'Fixture is not checked');
$propose=static fn($i,$content)=>isset($content['cells'])?
    ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>$c['answer']==='Ocular lens'?['eyepiece']:[]],$content['cells'])]:
    ['results'=>array_map(static fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$content['pairs'])];
$sealed=['questions'=>[$checked]];
stemStudioExpandTableAccepts($sealed,$propose);
$renewed=$sealed['questions'][0];
labelAssert(($renewed['parts'][0]['blankalt1']??'')==='eyepiece' && !empty($renewed['verified']) &&
    stemStudioVerification($renewed)!==null && empty($renewed['approved']),'The renewed check does not cover the new wording');
$reopened=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($sealed))['questions'][0];
labelAssert(!empty($reopened['verified']) && ($reopened['parts'][0]['blankalt1']??'')==='eyepiece','Reopening lost the check');
$edited=$renewed;
$edited['parts'][0]['blankalt1']='condenser';
labelAssert(stemStudioVerification($edited)===null,'An edited alternate kept the check');
$ready=stemStudioCompileQuestion($renewed,true);
labelAssert(labelScore($ready,['eyepiece','Stage'],false)===[1.0,1.0],'Confirmed wording rejected');
labelAssert(labelScore($ready,['Stage','eyepiece'],false)===[0.0,0.0] && labelScore($ready,['',''],false)===[0.0,0.0] &&
    labelScore($ready,['condenser','platform'],false)===[0.0,0.0],'Swapped, blank or wrong answer earned credit');

// Checked table cells are asked before held labels.
$many=labelItem(['Ocular lens','Stage','Condenser','Illuminator']);
$cellsTable=['type'=>'table','worksheetImport'=>true,'title'=>'Page 2','prompt'=>'Name the organelle.','points'=>1,
    'table'=>['rows'=>[['Function','Organelle'],['makes ATP',['answer'=>'mitochondria']]]]];
stemStudioRecordCheck($cellsTable,'blind');
$order=[];
$mixedDraft=['questions'=>[$many,$cellsTable]];
stemStudioExpandTableAccepts($mixedDraft,static function($i,$content) use (&$order) {
    if (isset($content['cells'])) $order=array_column($content['cells'],'answer');
    return ['results'=>[]];
});
labelAssert($order===['mitochondria','Ocular lens','Stage','Condenser','Illuminator'],'Held labels went first: '.json_encode($order));

// The "?" answers for the empty cells of a two-row heading are not blanks.
$prompt="Complete the table.\nName | Symbol | Atomic number | Mass number | Number of |  | \n".
    " |  |  |  | protons | neutrons | electrons\nhydrogen | ___ | 1 | 1 | ___ | ___ | ___\n".
    "___ | ___ | 79 | 197 | ___ | ___ | ___";
$cells=['?','?','?','?','H','1','0','1','gold','Au','79','118','79'];
$printed=['rows'=>[['Name','Symbol','Atomic number','Mass number','Number of','',''],
    ['','','','','protons','neutrons','electrons'],['hydrogen','___','1','1','___','___','___'],
    ['___','___','79','197','___','___','___']],
    'blanks'=>[[1,0],[1,1],[1,2],[1,3],[2,1],[2,4],[2,5],[2,6],[3,0],[3,1],[3,4],[3,5],[3,6]]];
$essay=['type'=>'essay','worksheetImport'=>true,'title'=>'Page 1','points'=>1,'prompt'=>$prompt,
    'tableCells'=>$cells,'referenceKey'=>stemStudioTableReference($printed,$cells)];
$fixed=$essay;
stemStudioDropHeadingPlaceholders($fixed);
labelAssert($fixed['tableCells']===array_slice($cells,4) && stemStudioTableKeyed($fixed)!==null &&
    !str_contains($fixed['referenceKey'],'?'),'Placeholders kept');
$copy=$fixed;
stemStudioDropHeadingPlaceholders($copy);
labelAssert($copy===$fixed,'Non-idempotent');
foreach (['answer','reference','count','approved','sealed'] as $change) {
    $q=$essay;
    if ($change==='answer') $q['tableCells'][1]='Symbol';
    if ($change==='reference') $q['referenceKey'].="\nTeacher note";
    if ($change==='count') array_pop($q['tableCells']);
    if ($change==='approved') $q['approved']=true;
    if ($change==='sealed') $q['answerSeal']=str_repeat('0',64);
    $same=$q;
    stemStudioDropHeadingPlaceholders($q);
    labelAssert($q===$same,'Changed '.$change);
}
$table=['questions'=>[$essay]];
stemStudioApplyTableKeys($table);
$native=$table['questions'][0];
labelAssert($native['type']==='table' && count(stemStudioTableAnswerCells($native))===9 &&
    empty($native['verified']) && empty($native['approved']),'No native table, or an unchecked one was released');
// Blanks in a sentence take their other wordings the way figure labels do.
$blank=static fn(string $prompt,string $answer)=>['type'=>'string','prompt'=>$prompt,'blankanswer'=>$answer,
    'blankalt1'=>'','blankalt2'=>'','points'=>0.25];
$kinds=['type'=>'multipart','worksheetImport'=>true,'title'=>'Page 1','points'=>1,'prompt'=>'There are three kinds of pairs.',
    'sourceWarning'=>'Held for another reason.','parts'=>[$blank('Both members ___','benefit'),
    $blank('The host organism is ___','harmed'),$blank('The effect is ___','neutral'),$blank('Table salt is ___','sodium chloride')]];
$asked=[];
$fake=static function($instruction,$content,$task,$schema) use (&$asked) {
    $asked[]=$content;
    if (isset($content['cells'])) return ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>match($c['answer']) {
        'benefit'=>['harmed','Neutral','gains'],'harmed'=>['hurt','injured'],'neutral'=>['no effect','unaffected'],
        default=>['table salt']}],$content['cells'])];
    return ['results'=>array_map(static fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$content['pairs'])];
};
$draft=['questions'=>[$kinds]];
stemStudioExpandTableAccepts($draft,$fake);
$parts=$draft['questions'][0]['parts'];
$alternates=array_map(static fn($p)=>array_values(array_filter([$p['blankalt1']??'',$p['blankalt2']??''])),$parts);
labelAssert(count($asked)===2 && array_column($asked[0]['cells'],'answer')===['benefit','harmed','neutral'],
    'Sentence blanks were not proposed, or a chemical name was');
// "no effect" adds a negation, which the import guard never takes on its own.
labelAssert($alternates===[['gains'],['hurt','injured'],['unaffected'],[]],
    'Wrong sentence alternates: '.json_encode($alternates));
labelAssert(empty($draft['questions'][0]['verified']) && str_contains($draft['questions'][0]['sourceWarning'],
    'Alternate names added.') && !str_contains($draft['questions'][0]['sourceWarning'],'arrow'),'Sentence card hold notice');
$teacher=$draft['questions'][0];
$teacher['approved']=true;
$compiled=stemStudioCompileQuestion($teacher,true);
labelAssert(substr_count($compiled['control'],'$stemmeaning[')===3,'Sentence blanks lost the suggestion path');
labelAssert(labelScore($compiled,['gains','hurt','unaffected','sodium chloride'],false)===[1.0,1.0,1.0,1.0],
    'Confirmed sentence wording rejected');
labelAssert(labelScore($compiled,['harmed','benefit','no effect','table salt'],false)===[0.0,0.0,0.0,0.0],
    'Another blank or an unconfirmed wording earned credit');
$checked=['prompt'=>'There are three kinds of pairs.','parts'=>array_slice($kinds['parts'],0,3)]+$kinds;
unset($checked['sourceWarning']);
stemStudioRecordCheck($checked,'fields');
labelAssert(!empty($checked['verified']),'Sentence fixture is not checked');
$sealed=['questions'=>[$checked]];
stemStudioExpandTableAccepts($sealed,$fake);
labelAssert(($sealed['questions'][0]['parts'][1]['blankalt1']??'')==='hurt' && !empty($sealed['questions'][0]['verified']) &&
    stemStudioVerification($sealed['questions'][0])!==null,'The renewed check does not cover the sentence wording');
$approved=$kinds;
$approved['approved']=true;
$stale=['answerCheck'=>'blind','answerSeal'=>str_repeat('0',64)]+$kinds;
$quiet=['questions'=>[$approved,$stale]];
$before=$quiet;
stemStudioExpandTableAccepts($quiet,static function() {throw new LogicException('Asked about an approved or stale item');});
labelAssert($quiet===$before,'Approved or stale sentence card changed');

// Choices printed in the blank's own sentence are never another wording.
$choice=['parts'=>[$blank('The effect is (neutral / minimal) ___','neutral'),$blank('Both members ___','benefit')]]+$kinds;
$offer=static fn($i,$content)=>isset($content['cells'])?
    ['results'=>array_map(static fn($c)=>['index'=>$c['index'],'variants'=>$c['answer']==='neutral'?['minimal','unaffected']:[]],$content['cells'])]:
    ['results'=>array_map(static fn($p)=>['index'=>$p['index'],'verdict'=>'same'],$content['pairs'])];
$draft=['questions'=>[$choice]];
stemStudioExpandTableAccepts($draft,$offer);
$parts=$draft['questions'][0]['parts'];
labelAssert($parts[0]['blankalt1']==='unaffected' && $parts[0]['blankalt2']==='','A printed choice became an accepted answer');
// A multipart card held for a missing key is retried, or not, as before.
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$gap=['parts'=>[$blank('Both members ___','benefit'),['type'=>'essay','prompt'=>'The effect is ___','points'=>0.25]]]+$kinds;
unset($gap['sourceWarning']);
$job=static fn(array $item)=>['state'=>'ready','fingerprint'=>'f','draft'=>['questions'=>[$item]]];
$draft=['questions'=>[$gap]];
stemStudioExpandTableAccepts($draft,static fn($i,$content)=>isset($content['cells'])?
    ['results'=>[['index'=>0,'variants'=>['gains']]]]:['results'=>[['index'=>0,'verdict'=>'same']]]);
labelAssert($draft['questions'][0]['parts'][0]['blankalt1']==='gains' &&
    stemStudioImportRetryPlan($job($gap),'f')===stemStudioImportRetryPlan($job($draft['questions'][0]),'f'),
    'The wording step changed the missing-key retry');

echo "$checks label wording, meaning check and heading checks passed\n";
