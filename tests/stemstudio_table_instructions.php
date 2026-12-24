<?php
// Synthetic transcriptions, addressed replies and an in-memory native scorer.
// The supplied blind and comparison replies agree on every source key. A
// correct key alone cannot certify a different representation or tolerance.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudioimportstatus.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function instructionCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function instructionImport(string $prompt,array $keys): array {
    $source=['stem'=>"Complete the table. ".$prompt,'kind'=>['Short'=>['sample'=>'']]];
    $page=['page'=>1,'warnings'=>[],'questions'=>[$source]];
    $draft=stemStudioConvertTrace('/unused',['pages'=>[$page]],'Table instructions');
    stemStudioPlanWorksheet($draft);
    $q=&$draft['questions'][0];
    $request=stemStudioKeyRequest($q,0);
    instructionCheck(count($request['cellOrder']??[])===count($keys),'Changed response count');
    $answers=$blind=$comparison=[];
    foreach ($request['cellOrder'] as $i=>[$r,$c]) {
        $answers[]=[$r,$c,$keys[$i]];
        $blind[]=['field'=>$i+1,'solution'=>$keys[$i]];
        $comparison[]=['field'=>$i+1,'verdict'=>'agree','check'=>'The value and spelling match this source row and column.'];
    }
    stemStudioApplyCellKeys($q,$request,json_encode(array_reverse($answers),JSON_THROW_ON_ERROR));
    $plan=[stemStudioBlindProblem($q,0)+['requestedFields'=>stemStudioFieldRequests($q)]];
    $calls=0;
    // Supply the two replies in process. Never invoke the gateway callback.
    stemStudioCheckFieldGroups($draft['questions'],$plan,[],static function($unused) use (&$calls,$plan,$blind,$comparison) {
        $compare=++$calls===2;
        $reply=['results'=>[['index'=>0,'fields'=>array_reverse($compare?$comparison:$blind)]]];
        return stemStudioFieldResults($reply,$plan,$compare);
    });
    instructionCheck($calls===2 && ($q['answerCheck']??null)==='fields','Missing independent field checks');
    unset($q);
    $draft=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft));
    $copy=json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true);
    instructionCheck(stemStudioRecoverWorksheetFields($copy)===$draft,'Reopening changed the table');
    $item=$draft['questions'][0];
    $raw=array_filter(array_merge(...array_slice($item['table']['rows'],1)),'is_array');
    instructionCheck($item['type']==='table' && empty($item['approved']) && array_column($raw,'answer')===$keys &&
        !array_column($raw,'grading'),'Changed private keys, teacher rules or approval');
    return $item;
}
function instructionEligible(array $q,int $count): void {
    global $DBH;
    $report=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    instructionCheck($q['verified'] && $q['answerVerified'] && stemStudioVerifiedArithmetic($q) &&
        ($report['scoredParts']??null)===$count,'Expected a valid automatic check for '.$q['prompt'].' '.($report['error']??''));
}
function instructionHold(array $q): void {
    global $DBH;
    $report=stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0];
    instructionCheck(empty($q['verified']) && empty($q['answerVerified']) && !stemStudioVerifiedArithmetic($q) &&
        !empty($q['sourceWarning']) && str_contains($report['error']??'','approve'),'Missing table review gate for '.$q['prompt']);
}
function instructionScore(array $q,array $inputs,array $expected): void {
    global $DBH;
    $post=[];
    foreach ($inputs as $i=>$value) $post['qn'.(1000+$i)]=$value;
    $trial=stemStudioTrial($DBH,$q,$post,true);
    $compiled=stemStudioCompileQuestion($q,true);
    $_POST=$post;
    $result=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    $_POST=[];
    instructionCheck(empty($result['errors']) && count($result['raw'])===count($expected),'Native answer count changed');
    foreach ($expected as $i=>$credit) {
        $teacher=$trial['parts'][$i]['credit'];
        instructionCheck(($credit===null ? $teacher===null : $teacher===(float)$credit) &&
            (float)$result['raw'][$i]===(float)($credit??-2),'Unexpected native credit for field '.($i+1).' '.json_encode($inputs));
    }
}

$fixed=instructionImport("Round to exactly two decimal places.\nReading | Result\n12.338 | ___\n2.698 | ___",['12.34','2.70']);
instructionEligible($fixed,2);
instructionScore($fixed,['12.34','2.70'],[1,1]);
instructionScore($fixed,['12.3','2.7'],[0,0]);
instructionScore($fixed,['12.304','2.700'],[0,0]);
instructionScore($fixed,['12.338','2.70'],[0,1]);
instructionScore($fixed,['1.234e1',''],[0,0]);
foreach (['Round to exactly 2 decimals.','Round to precisely two decimal digits.','Use two digits after the decimal point.',
    'Show 2 places after the decimal.'] as $precision) {
    $spelling=instructionImport($precision."\nReading | Result\n12.338 | ___\n2.698 | ___",['12.34','2.70']);
    instructionEligible($spelling,2);
    instructionScore($spelling,['12.34','2.70'],[1,1]);
    instructionScore($spelling,['12.3','2.7'],[0,0]);
}

$signs=instructionImport("Use exactly 2 d.p.\nTrial | Length\nA | ___\nB | ___\nC | ___",['−.50 μm','-0.00 µm','+.20 μm']);
instructionEligible($signs,3);
foreach ([['−.50','-.00','+.20'],['-0.50','−0.00','0.20'],['-.50','0.00','+0.20'],['−0.50','+.00','.20']] as $answers)
    instructionScore($signs,$answers,[1,1,1]);
instructionScore($signs,['0.50','0','-.20'],[0,0,0]);
instructionScore($signs,['-.500','-0.0','0.2'],[0,0,0]);
$view=stemStudioRender($DBH,stemStudioCompileQuestion($signs,true),7,true,false);
instructionCheck(substr_count($view['html'],'μm')===2 && substr_count($view['html'],'µm')===1 &&
    !preg_match('/\.50|\.20|\.00/',$view['html']),'Missing printed units or visible private value');

// Exact values allow equivalent spellings, never a coarser second answer.
$sums=instructionImport("Calculate exact sums.\nAmount | Plus 0.05\n20.24 | ___\n40.07 | ___",['20.29','40.12']);
instructionEligible($sums,2);
instructionScore($sums,['20.290','4.012E1'],[1,1]);
instructionScore($sums,['20.3','40.1'],[0,0]);
instructionScore($sums,['20.2900000000000001','40.1199999999999999'],[0,0]);
$round=instructionImport("Round to the nearest tenth.\nGiven | Result\n0.003 | ___\n-2.72 | ___",['0.0','-2.7']);
instructionEligible($round,2);
instructionScore($round,['-0','−2.70'],[1,1]);
instructionScore($round,['1e-30','-2.71'],[0,0]);

// Body cells, labels, and different columns do not supply one another's rules.
$mixed=instructionImport("Use the units shown in the headings.\nTrial | Code | Length (μm) | Reading (exactly 2 decimal places)\n".
    "A | ___ | ___ | ___\nB | ___ | ___ | ___",['007','4.5','4.50','12A','3','3.00']);
// Nothing printed says whether the 4.5 length is exact, so a teacher decides.
instructionHold($mixed);
instructionScore(['approved'=>true]+$mixed,['007','4.50','4.50','12A','3.0','3.00'],array_fill(0,6,1));
instructionScore(['approved'=>true]+$mixed,['7','4.50','4.5','12','3','3'],[0,1,0,0,1,0]);
instructionCheck(!str_contains(stemStudioCompileQuestion(['approved'=>true]+$mixed,true)['text'],'$answerbox[3] A'),'Leaked part of a code as a unit');
foreach (['Record each code.','Enter each identifier.','Enter exactly three digits.'] as $label) {
    $codes=instructionImport($label."\nTrial | Response\nA | ___\nB | ___",['007','012']);
    instructionEligible($codes,2);
    instructionScore($codes,['007','012'],[1,1]);
    instructionScore($codes,['7','12'],[0,0]);
}
$case=instructionImport("Enter all identifiers exactly as shown. Match capitalization.\nTrial | Response\nA | ___\nB | ___",['Alpha','Beta']);
instructionEligible($case,2);
instructionScore($case,['Alpha','Beta'],[1,1]);
instructionScore($case,['alpha','beta'],[0,0]);
$percent=instructionImport("Do not include the percent symbol.\nTrial | Result (%)\nA | ___\nB | ___",['25','60']);
instructionEligible($percent,2);
instructionScore($percent,['25.0','60'],[1,1]);
$rows=instructionImport("Follow each row.\nGiven | Format | Result\n2.7 | Exactly 2 decimal places | ___\n".
    "2.7 | Exact value | ___\n2.7 | Exactly 3 d.p. | ___",['2.70','2.70','2.700']);
instructionEligible($rows,3);
instructionScore($rows,['2.70','2.7','2.700'],[1,1,1]);
instructionScore($rows,['2.7','2.700','2.70'],[0,1,0]);
$partial=instructionImport("Keep the columns separate.\nTrial | Length (include units) | Time (s)\n".
    "A | ___ | ___\nB | ___ | ___",['2 m','5','3 m','7']);
instructionHold($partial);
instructionScore(['approved'=>true]+$partial,['2','5','3 m','7'],[null,1,null,1]);
$approved=['approved'=>true]+$partial;
instructionCheck(!stemStudioVerifiedArithmetic($approved) && stemStudioImportSummary(['questions'=>[$approved]])===
    ['questions'=>1,'fields'=>4,'keyed'=>2,'writtenTableCells'=>2],'Approval turned two written responses into automatic checks');
$repaired=$partial;
foreach ([1,2] as $r) $repaired['table']['rows'][$r][1]['grading']='text';
$resaved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$repaired]]))['questions'][0];
instructionCheck(!$resaved['verified'] && $resaved['table']===$repaired['table'] && !stemStudioTableInstructionNotice($resaved),
    'A deliberate repair was overwritten or approved automatically');
instructionScore(['approved'=>true]+$resaved,['2 m','5','3 m','7'],[1,1,1,1]);
instructionScore(['approved'=>true]+$resaved,['2','7','3','5'],[0,0,0,0]);
$modes=stemStudioTableModes(['questions'=>[$mixed,$partial,$rows]]);
instructionCheck($modes===[
    ['1.1'=>'code','1.2'=>'unsure','1.3'=>'places','2.1'=>'code','2.2'=>'exact','2.3'=>'places'],
    ['1.1'=>'review','1.2'=>'exact','2.1'=>'review','2.2'=>'exact'],
    ['1.2'=>'places','2.2'=>'exact','3.2'=>'places']
],'Teacher controls disagree with the trial or disclose private keys');
$edge=instructionImport("Do not round.\nSample | Exact reading\nA | ___\nB | ___",['−0.00000000000001','0.00000000000001']);
instructionEligible($edge,2);
instructionScore($edge,['-1e-14','1E-14'],[1,1]);
instructionScore($edge,['-0','0.00000000000001000001'],[0,0]);

foreach ([
    ['Include units with every answer.','Length (m)',['2.50 m','1.25 m']],
    ['Write μm immediately after each answer.','Length',['2.50 μm','1.25 μm']],
    ['Units are optional.','Distance',['2.50 m','1.25 m']],
    ['Include the % sign.','Rate',['25%','60%']],
    ['Include the percent sign.','Rate',['25%','60%']],
    ['Use at least two decimal places.','Answer',['2.70','1.250']],
    ['Use 0 d.p.','Answer',['3','1']],
    ['Use three significant figures.','Mass (g)',['2.50','1.25']],
    ['Write the answers in scientific notation.','Reading',['2.50e2','1.25e3']],
    ['Enter exactly three digits with leading zeros.','Code',['7','012']],
    ['Use exactly two decimal places.','Answer',['2.7','1.250']],
    ['Use exactly two decimal places.','Result (3 d.p.)',['2.70','1.25']],
] as [$instructions,$heading,$keys]) {
    $q=instructionImport($instructions."\nTrial | $heading\nA | ___\nB | ___",$keys);
    instructionHold($q);
    $held=$heading==='Code'?[null,1]:[null,null];
    instructionScore(['approved'=>true]+$q,$keys,$held);
    instructionScore(['approved'=>true]+$q,['2.5','1'],[$held[0],$held[1]===null?null:0]);
    // A signed native table from before these rules must also be blocked
    // on direct assignment before any recovery or browser round trip.
    unset($q['sourceWarning']);
    $q['verified']=$q['answerVerified']=true;
    $q['answerCheck']='fields';
    $q['answerSeal']=stemStudioAnswerSeal($q);
    instructionCheck(!stemStudioVerifiedArithmetic($q),'An old signature revived an unsupported rule');
    $job=['state'=>'ready','draft'=>['questions'=>[$q]]];
    $recovered=stemStudioLatestImport($job,null)['conversion']['draft']['questions'][0];
    instructionHold($recovered);
    instructionCheck($recovered['table']===$q['table'] && !isset($recovered['answerSeal']),'Changed cached answers or retained approval');
}

// A deliberate rule, alternative or point share takes precedence. A later
// edit cannot inherit an earlier signature, even for an otherwise safe key.
$edited=$fixed;
$edited['table']['rows'][1][1]=['answer'=>'12.34','grading'=>'number','tolerance'=>'0.1','weight'=>2];
$edited['table']['rows'][2][1]=['answer'=>'2.70','grading'=>'text','accept'=>['2.7']];
$saved=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields(['questions'=>[$edited]]))['questions'][0];
instructionCheck(!$saved['verified'] && $saved['table']===$edited['table'],'Changed authored rules or retained a stale verification');
instructionCheck(stemStudioTableModes(['questions'=>[$saved]])===[],'A suggestion replaced a deliberate grading rule');
instructionScore(['approved'=>true]+$saved,['12.3','2.7'],[1,1]);
instructionScore(['approved'=>true]+$saved,['12.23','2.700'],[0,0]);
echo "$checks imported table instruction, approval, trial and native scoring checks passed.\n";
