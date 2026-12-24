<?php
// Exercise the real writer, field verifier, compiler and student scorer using
// only synthetic source rows and an in-process model double. No site config.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
$failures=$calls=[];
$independent='';

// The normal bootstrap also loads the live model gateway. These are the
// only gateway and bootstrap functions needed by the synthetic exercise.
class StemStudioModelRetry extends RuntimeException {public bool $throttled=true;}
function stemStudioText($value,int $max,bool $required=false): string {
    if (!is_string($value) || mb_strlen($value)>$max || ($required && trim($value)===''))
        throw new InvalidArgumentException('Invalid synthetic text');
    return trim($value);
}
function stemStudioModelReady(string $task): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>['draft'=>['provider'=>'claude','model'=>'draft-test'],
        'hint'=>['provider'=>'claude','model'=>'solver-test']]];
}
function stemStudioModel($instructions,$input,$task,$schema,$images): array {
    global $calls,$independent;
    $calls[]=array_key_first($input);
    if (isset($input['questions'])) {
        if (isset($input['questions'][0]['cellOrder'])) {
            $answers=count($calls)===1 ? [] : [[2,2,'He'],[1,2,'Co']];
            return ['keys'=>[['index'=>0,'type'=>'table','answer'=>json_encode($answers)]]];
        }
        // Deliberately returns a numeric answer for written fields. The
        // source contract takes priority over the writer's choice of type.
        return ['keys'=>[['index'=>0,'type'=>'number','answer'=>'5']]];
    }
    // An overconfident comparison must never overrule a known conflict.
    $fields=[];
    $problem=$input['problems'][0]??$input['pairs'][0];
    foreach ($problem['requestedFields'] as $slot) {
        $id=$slot['field'];
        $fields[]=['field'=>$id]+(isset($input['problems']) ?
            ['solution'=>is_array($independent)?$independent[$id-1]:$independent] :
            ['verdict'=>'agree','check'=>'The given facts support this response for the requested field.']);
    }
    return ['results'=>[['index'=>$problem['index'],'fields'=>array_reverse($fields)]]];
}
function safeguard(bool $ok,string $message): void {
    global $checks,$failures;
    $checks++;
    if (!$ok) $failures[]=$message;
}
function safeguardQuestion(string $prompt,array $parts=[],string $kind='value'): array {
    $row=['label'=>'1','directions'=>'','prompt'=>$prompt,'parts'=>$parts,'kind'=>'none',
        'box'=>[],'settings'=>'','owner'=>0,
        'responses'=>array_fill(0,max(1,count($parts)),['kind'=>$kind,'box'=>[]])];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    if (!$q) throw new LogicException('Invalid synthetic inventory');
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    return $q;
}
function safeguardWrite(array $q): array {
    global $calls;
    $calls=[];
    $draft=['questions'=>[$q],'reviewNotes'=>''];
    stemStudioCompleteKeys($draft);
    return $draft['questions'][0];
}
function safeguardScore(array $q,array $responses): array {
    global $DBH;
    $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
    $_POST=$responses;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    if (!empty($result['errors'])) throw new LogicException('The native grader rejected a synthetic answer');
    return array_map('floatval',$result['raw']);
}

// A standalone integer follows the same exact contract as a keyed part.
// The engine's default relative tolerance would accept 2001 for 2000.
$grid='The coordinate grid is marked in steps of 1.';
foreach (['The axis is graduated in steps of 0.5.',$grid,'The scale increases in steps of 2.'] as $scale) {
    $point=stemStudioKeyedPart(['type'=>'essay','prompt'=>'Write x = ___','points'=>1],'value','number','3',['prompt'=>$scale]);
    safeguard($point['type']==='number' && $point['number']==='3' && $point['prompt']==='Write x = ___',
        'Scale intervals are not a reasoning request');
}
foreach (['Show your steps.','Describe the steps in your calculation.','Show all steps of your derivation.'] as $reason) {
    $point=stemStudioKeyedPart(['type'=>'essay','prompt'=>'Write x = ___','points'=>1],'value','number','3',
        ['prompt'=>$grid.' '.$reason]);
    safeguard($point['type']==='essay','Preserve requests to explain work alongside a scale');
}
$sum=safeguardWrite(safeguardQuestion('Calculate. 1000 + 1000'));
safeguard($sum['type']==='number' && ($sum['number']??null)==='2000' && !$calls,'Exact arithmetic left the local route');
safeguard(!empty($sum['verified']) && stemStudioVerifiedArithmetic($sum),'Exact local sum lost verification');
safeguard(safeguardScore($sum,['qn0'=>'2000'])===[1.],'The correct integer did not earn credit');
safeguard(safeguardScore($sum,['qn0'=>'2001'])===[0.],'An adjacent integer earned credit for an exact local sum');
$legacy=safeguardQuestion('Calculate. 1000 + 1000');
unset($legacy['responseLayout']);
$oldPath=safeguardWrite($legacy);
safeguard(!empty($oldPath['verified']) && safeguardScore($oldPath,['qn0'=>'2001'])===[0.],
    'A legacy exact integer without a response layout inherited relative tolerance');
$teacher=['approved'=>true,'tolerance'=>'2']+$sum;
safeguard(safeguardScore($teacher,['qn0'=>'2001'])===[1.] && safeguardScore($teacher,['qn0'=>'2003'])===[0.],
    'Reset the absolute tolerance explicitly chosen by a teacher');
$subscripts=safeguardWrite(safeguardQuestion('Evaluate. 1₂ + 3'));
safeguard(empty($subscripts['verified']) && ($subscripts['number']??null)!=='15',
    'Subscript digits were treated as ordinary operands');

// Only a verified imported arithmetic fraction should acquire exact scoring.
// A normal template or a teacher's edited expression retains its own rules.
foreach (['1/2 + 1/2'=>['1','2/2','1.001'],'1/2 + 1/3'=>['5/6','10/12','0.833']] as $prompt=>$inputs) {
    foreach ([true,false] as $planned) {
        $fraction=safeguardQuestion($prompt);
        if (!$planned) unset($fraction['responseLayout']);
        $fraction=safeguardWrite($fraction);
        safeguard(!empty($fraction['verified']) && $fraction['type']==='numfunc',
            'Exact fractional arithmetic was not independently verified');
        foreach ($inputs as $i=>$input) {
            safeguard(safeguardScore($fraction,['qn0'=>$input])===[$i<2?1.:0.],
                'Incorrect exact-fraction score for '.$input.' in '.($planned?'inventory':'legacy').' mode');
        }
    }
}
$template=['type'=>'numfunc','points'=>1,'prompt'=>'1/2 + 1/2','expression'=>'1/1','variables'=>'x'];
$revised=['worksheetImport'=>true,'approved'=>true,'expression'=>'x + 1']+$template;
foreach ([$template,$revised] as $example) {
    safeguard(!str_contains(stemStudioCompileQuestion($example,true)['control'],'$abstolerance = 0'),
        'An unrelated expression inherited an imported arithmetic tolerance');
}
$revised=['worksheetImport'=>true,'approved'=>true,'tolerance'=>'0.01']+$template;
safeguard(safeguardScore($revised,['qn0'=>'1.001'])===[1.],
    'An explicit teacher tolerance was replaced with exact fraction grading');
foreach (['written','drawing','label'] as $kind) {
    foreach (['Calculate. 2 + 3','1/2 + 1/3'] as $prompt) {
        $q=safeguardWrite(safeguardQuestion($prompt,[],$kind));
        safeguard($q['type']==='essay' && empty($q['verified']) && !isset($q['number']) && !isset($q['expression']),
            'A local expression overrode the '.$kind.' response kind for '.$prompt);
    }
}

// Numeric and variable factors can resemble printed labels. Inverse checks
// on the remaining text cannot validate the operand that was stripped off.
foreach (['(5) -3 + 2','(2) 3 × 4','(x) 4 + 2'] as $line) {
    $q=$before=safeguardQuestion('Calculate.',[$line,'9 + 2']);
    safeguard(!stemStudioFillArithmeticFields($q) && $q===$before,
        'An ambiguous prefix was erased and its shortened expression approved for '.$line);
}
safeguard(!stemStudioLocalFieldConflict('(5) -3 + 2','4'),'The correct result was vetoed after losing an operand');
$pair=safeguardWrite(safeguardQuestion('Calculate each.',['a. 7 + 5 = ___','b. -3 × 4 = ___']));
safeguard(!$calls && !empty($pair['verified']) && array_column($pair['parts'],'number')===['12','-12'],
    'Unambiguous labelled arithmetic lost its local route');
safeguard(safeguardScore($pair,['qn1000'=>'12','qn1001'=>'12'])===[1.,0.],'Mixed arithmetic credit was not independent');

// Recover a collapsed list before an independent page check. Once that
// check is present, exercise the normal writer and native multipart scorer.
foreach ([['a)','b)'],['a.','b.'],['1)','2)']] as [$first,$second]) {
    $prompts=[$first.' 7 + 5',$second.' -3 × 4'];
    $row=stemStudioPlanInventoryRequests(['label'=>'1','directions'=>'Calculate each.',
        'prompt'=>implode("\n",$prompts),'parts'=>[],'kind'=>'none','box'=>[],'settings'=>'',
        'owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]]);
    $joined=stemStudioInventoryQuestion($row,1,'Synthetic',null);
    safeguard($joined['type']==='multipart' && array_column($joined['parts'],'prompt')===$prompts &&
        !stemStudioFillArithmeticFields($joined),'A regrouped task was solved before its page check.');
    $joined['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    $solved=safeguardWrite($joined);
    safeguard(!$calls && !empty($solved['verified']) && $solved['answerCheck']==='arithmetic-fields' &&
        array_column($solved['parts'],'number')===['12','-12'],'Regrouping lost a locally checkable expression.');
    foreach ([['12','-12',1.,1.],['12','12',1.,0.],['-12','-12',0.,1.],['-12','12',0.,0.]] as [$a,$b,$x,$y]) {
        safeguard(safeguardScore($solved,['qn1000'=>$a,'qn1001'=>$b])===[$x,$y],
            'Regrouped expressions did not score in their original positions.');
    }
}

// The format extracted for the writer must survive its proposed key.
foreach (['Give the result to 3 sf.','Give the result to two dp.','Provide units.',
    'Show all calculations.','Accept answers within 0.5 cm.'] as $direction) {
    $q=safeguardQuestion($direction.' Result ___');
    stemStudioApplySingleResponse($q,'number','2.50');
    safeguard($q['type']==='essay' && ($q['referenceKey']??null)==='2.50',
        'Single number bypassed the printed requirement for '.$direction);
    $q=safeguardQuestion($direction,['First ___','Second ___']);
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>'2.50']
    ]],stemStudioPendingFields($q));
    safeguard($q['parts'][1]['type']==='essay' && ($q['parts'][1]['referenceKey']??null)==='2.50',
        'Part number bypassed a shared requirement for '.$direction);
}
$safe=safeguardQuestion('Speed ___ m/s. Do not include units.');
stemStudioApplySingleResponse($safe,'number','12');
safeguard($safe['type']==='number' && safeguardScore($safe,['qn0'=>'12.001'])===[0.],
    'A printed unit with no unit entry should still use exact numerical scoring');
foreach (['Speed ___ m/s.','Volume ___ cm³.','Temperature ___ °C.'] as $line) {
    $safe=safeguardQuestion('Enter only the number in the indicated units. '.$line);
    stemStudioApplySingleResponse($safe,'number','12');
    safeguard($safe['type']==='number' && ($safe['tolerance']??null)==='0',
        'An indicated printed unit became a second input requirement for '.$line);
}
$both=safeguardQuestion('Include the units with your answer. Speed ___ m/s.');
stemStudioApplySingleResponse($both,'number','12');
safeguard($both['type']==='essay','A nearby unit erased an explicit direction to include it');

// The exact string below and the adjacent integer have the same PHP float.
// A numeric field would silently compile an answer of 999999999.
$precision='999999999.00000001';
$q=safeguardQuestion('Report the quantity ___');
stemStudioApplySingleResponse($q,'number',$precision);
safeguard($q['type']!=='number' && ($q['referenceKey']??$q['blankanswer']??null)===$precision,
    'A high-precision key cannot survive native number compilation');
$unsafe=['type'=>'number','number'=>$precision,'tolerance'=>'0']+safeguardQuestion('Report the quantity ___');
safeguard(stemStudioCheckableFields($unsafe)===null,'An existing unrepresentable decimal was eligible for verification');

foreach (['.7'=>false,'-.5'=>false,'0.7'=>false,'7e-1'=>false,'.5'=>true,'+.5'=>true,'5e-1'=>true,'0.50'=>true] as $independent=>$agrees) {
    $calls=[];
    $q=safeguardQuestion('Report the ratio ___');
    stemStudioApplySingleResponse($q,'number','0.5');
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    safeguard(!empty($draft['questions'][0]['verified'])===$agrees && count($calls)===($agrees?2:1),
        'Independent decimal conflict was mishandled for '.$independent);
}

// A shared prompt may hide a task that the inventory forgot to represent.
// Even a positive comparison covering every listed child cannot certify it.
$row=['label'=>'2','directions'=>'','prompt'=>'Fill these. First ___','kind'=>'none',
    'parts'=>['Second ___','Third ___'],'responses'=>array_fill(0,2,['kind'=>'value','box'=>[]]),
    'settings'=>'','box'=>[],'owner'=>0];
$q=stemStudioInventoryQuestion($row,1,'Synthetic',null);
if ($q && count(stemStudioResponsePlan($q))===2) {
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('b',64)];
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>1,'type'=>'number','answer'=>'4'],['field'=>2,'type'=>'number','answer'=>'9']
    ]],stemStudioPendingFields($q));
    $independent=['4','9'];
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    $q=$draft['questions'][0];
}
safeguard(!$q || count(stemStudioResponsePlan($q))===3 || empty($q['verified']),
    'The third printed blank was missing from a verified two-part card');

// A legacy multipart task can bypass the inventory reader entirely.
$orphan=['worksheetImport'=>true,'type'=>'multipart','points'=>2,
    'prompt'=>'Find the length of AC: ___ cm. Give the shorter sides.',
    'parts'=>[['prompt'=>'AB','type'=>'number','points'=>1,'number'=>'5','tolerance'=>'0'],
        ['prompt'=>'BC','type'=>'number','points'=>1,'number'=>'12','tolerance'=>'0']]];
foreach ([$orphan,['prompt'=>'AC [blank] cm. Give the shorter sides.']+$orphan] as $source) {
    $calls=[];
    $draft=['questions'=>[$source]];
    stemStudioPlanWorksheet($draft);
    $planned=$draft['questions'][0];
    safeguard(stemStudioParentBlank($planned) && !stemStudioCheckableFields($planned) &&
        $planned['parts']===$source['parts'] && str_contains($planned['sourceWarning'],'shared prompt'),
        'A legacy parent response was absorbed by two complete children');
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    safeguard(!$calls && !$draft['questions'][0]['verified'],'An incomplete field plan was sent for approval');
    stemStudioRecordCheck($source,'blind');
    safeguard(!$source['verified'] && !stemStudioVerifiedArithmetic($source),'Prior signature covered a free blank');
    try {
        stemStudioCompileQuestion($source,true);
        safeguard(false,'Published a hidden parent response');
    } catch (InvalidArgumentException $error) {
        // Approval cannot add an answer box, so the blank is named instead.
        safeguard(str_contains($error->getMessage(),'blank without an answer field') &&
            !str_contains($error->getMessage(),'approve'),'Unexpected parent rejection');
    }
}
safeguard(!stemStudioParentBlank(['prompt'=>"Show your work.\nFormula | Answer\n___ | ___"]+$orphan) &&
    stemStudioParentBlank(['prompt'=>"AC ___\nFormula | Answer\n___ | ___"]+$orphan),
    'Scratch space and graded parent blanks conflated');

// An empty first reply is not a teacher key. A complete retry can fill it,
// in either order, without swapping the cells or concealing a disagreement.
$grid=['type'=>'essay','worksheetImport'=>true,'points'=>1,'sourcePage'=>1,
    'prompt'=>"Complete the table.\nElement | Symbol\nCobalt | ___\nHelium | ___"];
$recovered=safeguardWrite($grid);
safeguard(count($calls)===2 && ($recovered['tableCells']??null)===['Co','He'],
    'An empty first response blocked the valid addressed retry');
foreach ([[['He','Co'],false],[['CO','He'],false],[['Co','He'],true]] as [$independent,$agrees]) {
    $calls=[];
    $q=$grid;
    stemStudioApplyCellKeys($q,stemStudioKeyRequest($q,0),'[[2,2,"He"],[1,2,"Co"]]');
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[]);
    safeguard(!empty($draft['questions'][0]['verified'])===$agrees && count($calls)===($agrees?2:1),
        'A comparison overruled conflicting cell positions or chemical capitalization');
}

// Blank coordinates describe writing space on the current source crop, not
// a measurement. A part that does not own the figure cannot inherit them.
$independent=['41371','92432'];
foreach (['shared','wrong-owner','owner-only','overlap','outside','missing','redrawn','partial'] as $scenario) {
    $q=safeguardQuestion('Use the diagram.',['First ___','Second ___']);
    $q['diagram']=['id'=>'rectangle','alt'=>'Shared rectangle'];
    $q['responseLayout']['figureBox']=[100,100,900,900];
    $q['responseLayout']['fields'][0]['box']=[180,220,340,300];
    $q['responseLayout']['fields'][1]['box']=[580,660,740,740];
    if (in_array($scenario,['owner-only','wrong-owner'],true)) $q['responseLayout']['owner']=2;
    if ($scenario==='owner-only' || $scenario==='partial') $q['responseLayout']['fields'][0]['box']=[];
    if ($scenario==='outside') $q['responseLayout']['fields'][0]['box']=[10,20,90,80];
    if ($scenario==='overlap') $q['responseLayout']['fields'][1]['box']=[190,230,350,310];
    if ($scenario==='missing') {
        unset($q['diagram']);
        $q['responseLayout']['figureBox']=[];
    }
    if ($scenario==='redrawn') $q['diagram']['source']='geometry-diagram';
    $request=stemStudioKeyRequest($q,0);
    if ($scenario==='wrong-owner') safeguard(!isset($request['requestedFields'][0]['figureBlank']),
        'Projected a blank for the part that does not own the diagram');
    if ($scenario==='owner-only') safeguard(($request['figureOwner']??null)===2 &&
        ($request['requestedFields'][1]['figureBlank']??null)===[600,700,800,800],
        'Lost a valid per-part figure owner or its relative position');
    if (in_array($scenario,['missing','redrawn'],true))
        safeguard(!array_column($request['requestedFields'],'figureBlank'),'Projected a position onto a different or missing image');
    stemStudioApplyFieldKeys($q,['type'=>'multipart','answer'=>'','fields'=>[
        ['field'=>2,'type'=>'number','answer'=>$independent[1]],['field'=>1,'type'=>'number','answer'=>$independent[0]]
    ]],$request['requestedFields']);
    $draft=['questions'=>[$q]];
    stemStudioCheckImportedAnswers($draft,['pages'=>[]],[1=>__DIR__.'/../img/studio/rectangle.png']);
    $q=$draft['questions'][0];
    $pins=array_column($q['parts'],'pin');
    safeguard(!$pins || ($scenario==='shared' && count($pins)===2),'Automatic placement on an incomplete or conflicting figure for '.$scenario);
    safeguard(empty($q['verified']) && !stemStudioCheckableFields($q),
        'The answer check overrode the required placement review for '.$scenario);
    if ($scenario==='shared') {
        safeguard(count($pins)===2 && !empty($q['sourceWarning']),'A complete shared set of positions disappeared');
        $compiled=stemStudioCompileQuestion(['approved'=>true]+$q,true);
        $view=stemStudioRender($DBH,$compiled,7,true,false);
        safeguard(substr_count($view['html'],'studio-answer-pin')===2 && !isset($view['jsparams']['ans']) &&
            !preg_match('/41371|92432/',json_encode($view)),'A student received a private figure key or lost a field');
        safeguard(safeguardScore($q,['qn1000'=>'41371','qn1001'=>'41371'])===[1.,0.],
            'The two pinned fields share a key or were reordered');
    }
}
if ($failures) throw new LogicException(count($failures)." failed out of $checks\n".implode("\n",$failures));
echo "$checks field safeguard checks passed\n";
