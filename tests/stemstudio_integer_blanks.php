<?php
// Script the page audit independently of key completion, using actual
// legacy trace and inventory imports. No model or private worksheet needed.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require_once __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)],'stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_parallel'=>false];
StemStudioWorksheetModels::$active=true;
$checks=0;
function stemStudioText($text,int $max,bool $required=false): string {return trim($text);}
function stemStudioModelReady($task='draft'): bool {return true;}
function stemStudioModelSettings(): array {return ['document'=>StemStudioWorksheetModels::models()];}
function stemStudioModel($instruction,$input,$role,$schema,$images): array {
    global $mode;
    if (array_key_first($input)!=='exercises' || !$images || isset($input['exercises'][0]['teacherReference']))
        throw new LogicException('Expected an independent page comparison');
    return ['results'=>[['index'=>0,'matches'=>$mode==='pass','supported'=>true,'clean'=>true,
        'evidence'=>'Checked the printed operator and signed operands.']]];
}
function integerCheck(bool $ok,string $why): void {
    ++$GLOBALS['checks'];
    if (!$ok) throw new LogicException($why);
}
function integerScore(array $item,string $key): void {
    global $DBH;
    $q=stemStudioCompileQuestion($item,true);
    integerCheck(substr_count($q['text'],'$answerbox')===1,'Response count');
    foreach ([[$key,1],[$key.'.0',1],[str_replace('-','−',$key),1],[(string)((int)$key+1),0],['',0]] as [$value,$expected]) {
        try {
            $_POST=['qn0'=>$value];
            $grade=quiet(fn()=>stemStudioStandalone($DBH,$q,7,true)->scoreQuestion(0));
        } finally {$_POST=[];}
        integerCheck(empty($grade['errors']) && (float)$grade['raw'][0]===(float)$expected,'Credit for '.$value);
    }
}
$trace=['pages'=>[['page'=>1,'items'=>[['label'=>'1','index'=>0,'question_index'=>0,'status'=>'saved','figure'=>'none']],
    'warnings'=>[],'questions'=>[['label'=>'1','stem'=>"Find the sum.\n\n\\(6 + (-17) =\\) ___",'kind'=>['Blank'=>['accept'=>[[]]]]]]]]];
$source=stemStudioConvertTrace('/unused',$trace,'Synthetic');
foreach (['missing','reject','pass'] as $mode) {
    $draft=$source;
    $pages=$mode==='missing'?[]:[1=>__FILE__];
    stemStudioCompleteKeys($draft);
    stemStudioCheckImportedAnswers($draft,$trace,$pages);
    $q=$draft['questions'][0];
    integerCheck($q['number']==='-11' && $q['answerVerified'] && !$q['verified'] &&
        $q['answerCheck']==='arithmetic-fields' && !isset($q['sourceCheck']),'Premature approval');
    stemStudioCheckSources($draft,$trace,$pages);
    $q=stemStudioNormalizeDraft(stemStudioRecoverWorksheetFields($draft))['questions'][0];
    integerCheck(!empty($q['verified'])===($mode==='pass') && empty($q['approved']),'Audit '.$mode);
    if ($mode==='pass') {
        integerCheck($q['sourceCheck']['pageHash']===hash_file('sha256',__FILE__),'Source identity');
        integerScore($q,'-11');
        $q['number']='-10';
        $q['answerSeal']=stemStudioAnswerSeal($q);
        integerCheck(stemStudioNumericConflict($q) && !stemStudioVerifiedArithmetic($q),'Conflicting answer');
    }
}
// A blank Short task has no missing-blank warning. It still needs a
// real source comparison, even if a written equation key was available.
$short=$trace;
$short['pages'][0]['questions'][0]=['label'=>'1','stem'=>'Solve each equation. \(-12 + n = -3\)','kind'=>['Short'=>['sample'=>'']]];
foreach (['missing','reject','pass'] as $mode) {
    $draft=stemStudioConvertTrace('/unused',$short,'Synthetic');
    stemStudioCompleteKeys($draft);
    $q=$draft['questions'][0];
    integerCheck($q['type']==='number' && $q['number']==='9' && !$q['verified'],'Unreviewed Short');
    stemStudioCheckSources($draft,$short,$mode==='missing'?[]:[1=>__FILE__]);
    $q=stemStudioNormalizeDraft($draft)['questions'][0];
    integerCheck(!empty($q['verified'])===($mode==='pass'),'Short source '.$mode);
    if ($mode==='pass') integerScore($q,'9');
}
// The document path can also omit a printed answer rule entirely.
foreach (["**Find each sum.**\n\n\\((-6) + 5 + 7\\)"=>'6',
    'Find each difference. -3 - (-2)'=>'-1','Solve for n. 21 = -7n'=>'-3'] as $text=>$key) {
    $q=['prompt'=>$text]+$source['questions'][0];
    integerCheck(stemStudioFillProvenValue($q) && $q['number']===$key && !$q['verified'],'Early release');
    $q['number']=(string)((int)$key+1);
    $q['answerSeal']=stemStudioAnswerSeal($q);
    integerCheck(stemStudioNumericConflict($q),'Wrong unruled answer');
}
foreach (['Solve for x. 12 = 3x. Explain.','Add. 6 + 7 and 9 + 8','Find each sum. 5 + 4 = ___ and ___',
    'Solve for y. 3x = 12','Calculate. 5 + 9 = ___ m'] as $text) {
    $q=['prompt'=>$text]+$source['questions'][0];
    integerCheck(!stemStudioFillProvenValue($q),'Unsupported document prompt');
}
foreach (['approved'=>true,'sourceWarning'=>'Check the sign','referenceKey'=>'4','answerCheck'=>'blind',
    'sourceCheck'=>[],'responseLayout'=>null,'sourceDetached'=>true,'qid'=>1,'units'=>'s','parts'=>[]] as $field=>$value) {
    $q=$before=[$field=>$value]+$source['questions'][0];
    integerCheck(!stemStudioFillProvenValue($q) && $q===$before,'Changed '.$field);
}
$slot=stemStudioInventoryQuestion(['prompt'=>'Example','label'=>'1','directions'=>'','parts'=>[],'kind'=>'none',
    'box'=>[],'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]],1,'Synthetic',null);
$slot['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('c',64)];
foreach (['Add. \(6 + (-4)\) = ___'=>'2','Find each sum. 5 + (-2) + (8 - 4) ='=>'7',
    'Find each difference. 52 - (6 + 1) - (-12) ='=>'57',
    'Find the differences. (8 + 2) − (−1) − (4 − 6) = ___'=>'13',
    'Find each sum. (4 − (−7)) + (−2) + (−3 + 5) = ___'=>'11',
    'Find each product. (+5)(−2)(+7)'=>'-70','Multiply. +3 × (+6) × −2 = ___'=>'-36',
    'Find the sums. 3 + (−7) + 11 + 4 = ___'=>'11',
    'Find the following quotients. \(\frac{-32}{-4} =\) [blank]'=>'8',
    'Find the quotients. (−32)/8'=>'-4','Divide the integers. 45 / (−9) = [blank]'=>'-5',
    'Find the differences. 4 − (−12) = ___'=>'16','Find the products. 4 × (−2) × 3 = ___'=>'-24',
    "Add these integers. Watch your signs!\n(−2) + (−7) + 4 + 1 + (−2) + 5 = ___"=>'-1',
    "Find the sum. 5 + (−6) =\n___"=>'-1','Find the quotient. 10 ÷ 2'=>'5','Find each product. (−4)(−2)(−5)'=>'-40','Find the product. 3 × (−7) × 0 = ___'=>'0',
    'Find each quotient. (−18) ÷ (−2) ='=>'9','Find the difference. −6 − (−3) = [blank]'=>'-3',
    'Find the sum. \((-6) + (-4) =\) [blank]'=>'-10','Add. 4 + (−3) ='=>'1',
    'Multiply. \(5 \times (-2) \cdot 4 =\) ___'=>'-40','Calculate. (−3) · (−7) = ___'=>'21'] as $prompt=>$key) {
    $q=['prompt'=>$prompt]+$slot;
    integerCheck(stemStudioFillProvenValue($q) && $q['verified'] && $q['number']===$key && $q['prompt']===$prompt,$prompt);
    integerScore($q,$key);
    $q['number']=(string)((int)$key+1);
    integerCheck(stemStudioNumericConflict($q),'Altered key '.$prompt);
}
foreach (['Add. \(2 + 4 =\) = ___','Add. 2 + 4 == ___','Find each difference. 12 - 3 - (2) = ___','Subtract. 12 - (3) - 2 = ___',
    'Find the sums. (−3 + 1) - (−1) = ___','Multiply. (+5) x (−2) = ___','Multiply. (+5)(++3) = ___',
    'Find each sum. (2 - 3) (4 + 5) = ___','Add. 3 + (4 -- 3) = ___','Add. 3 + (2 × 3) = ___',
    'Find the products. 8 + 4 + 3 = ___','Find the sums. 8 + 4 − 3 = ___',
    'Find the sums. 5 + 1 + = ___','Find the sums. 6 2 + 4 = ___','Add. 8 + 2 + -3 = ___',
    'Find the differences. 12 - 3 - 2 = ___','Divide. 12 ÷ 6 ÷ 2 = ___','Divide. 12/(-0) = ___',
    'Find the quotients. \(2\frac{3}{1} =\) [blank]','Divide. \(\frac{-11}{2} =\) [blank]',
    'Divide. (−12)/(-3) + 2 = ___','Multiply the integers. Watch the signs. 2 + 4 = ___',
    'Add. Show your work. 1 + 3 + 4 = ___','Find the sums. Watch your signs! 3 + 4 = ___ or ___',
    'Find each sum. 8 - 4 = ___','Divide. 2 ÷ 3 = ___','Subtract. 3 --2 = ___','Add. 3 + -4 = ___',
    'Multiply. 1 2 × 3 = ___','Find each product. (-1)(2)(3)(4)','Multiply. 2(3) ×','Multiply. 2 × 3 + 4 = ___',
    'Find the sum. \(8\)\(9 + 3 =\) [blank]','Calculate. 8 ÷ 0 = ___','Evaluate. 3 + 2 ___',
    'Find the sum. 7 + 1 = ___ kg','Add. 6 + 2 = ___ Explain.','Calculate. 1 + 3 = ___ ___',
    'Find the sum. \((-5) + (−7) = ___','Multiply. 3 x 4 = ___','Find the sum. 2 + 3 × 4 = ___'] as $prompt) {
    $q=$before=['prompt'=>$prompt]+$slot;
    integerCheck(!stemStudioFillProvenValue($q) && $q===$before,'Unexpected calculation '.$prompt);
}
// Compute expected values directly. Include every sign permutation and
// zero in each position. A malformed partial expression must never match.
for ($a=-4;$a<=4;$a++) for ($b=-4;$b<=4;$b++) for ($c=-4;$c<=4;$c++) {
    $sum="Find the sums. ($a) + ($b) + ($c) = ___";
    $quotient='Divide. \(\frac{'.($a*$b).'}{'.$b.'} =\) [blank]';
    integerCheck((stemStudioIntegerBlankProof($sum)['numerator']??null)===$a+$b+$c,$sum);
    integerCheck((stemStudioIntegerBlankProof($quotient)['numerator']??null)===($b===0?null:$a),$quotient);
    $grouped="Subtract. ($a) - ($b - ($c)) - ($c) = ___";
    integerCheck((stemStudioIntegerBlankProof($grouped)['numerator']??null)===$a-$b,$grouped);
    integerCheck(!stemStudioIntegerBlankProof("Add. ($a) + ($b) ($c) = ___"),'Missing operator');
}
echo "$checks integer blank and source checks passed.\n";
