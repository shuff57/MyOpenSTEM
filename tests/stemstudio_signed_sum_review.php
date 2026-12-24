<?php
// New worksheet only. Script the blind solution, comparison and page check separately.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$checks=0;
function sumCheck(bool $ok,string $why): void {
    if (!$ok) throw new RuntimeException($why);
    ++$GLOBALS['checks'];
}
function stemStudioModelReady($task): bool {return true;}
function stemStudioModelSettings(): array {
    return ['document'=>['hint'=>['provider'=>'claude','model'=>'a'],'draft'=>['provider'=>'claude','model'=>'b']]];
}
function stemStudioModel($prompt,$input,$task,$schema,$images): array {
    global $solution,$mode,$calls;
    $op=array_key_first($input);
    $calls[]=$op;
    if ($op==='problems') {
        sumCheck(!isset($input[$op][0]['proposed']),'Blind solver received the proposed answer');
        return ['results'=>[['index'=>0,'solution'=>$mode==='missing'?'':$solution]]];
    }
    if ($op==='pairs') {
        $pair=$input[$op][0];
        sumCheck(($pair['independent']??$pair['second']??null)===$solution,'Independent work changed');
        return ['results'=>[['index'=>0,'verdict'=>$mode==='dissent'?'disagree':'agree',
            'check'=>$mode==='wrong-check'?'The correct result is 13.':'The signed operands give the proposed sum.']]];
    }
    sumCheck($op==='exercises' && !empty($images),'Missing original page');
    return ['results'=>[['index'=>0,'matches'=>$mode!=='bad-page','supported'=>true,'clean'=>true,
        'evidence'=>'The printed addends and both signs match this card.']]];
}

$q=['type'=>'number','worksheetImport'=>true,'points'=>1,'title'=>'Page 1 · 1','sourcePage'=>1,
    'prompt'=>"Find the sum.\n\n\\((-27) + (-6) =\\) [blank]",'number'=>'-33',
    'sourceWarning'=>'No answer was supplied. Verify the prompt and add a key or use manual grading.'];
$trace=['pages'=>[['page'=>1,'items'=>[['label'=>'1','index'=>0,'question_index'=>0,'status'=>'saved','figure'=>'none']],
    'questions'=>[[]]]]];
$solution='\((-27) + (-6) = -33\)';
foreach (['pass','bad-page','no-page','dissent','missing','wrong-check'] as $mode) {
    $draft=['questions'=>[$q]];
    $calls=[];
    $pages=$mode==='no-page'?[]:[1=>__FILE__];
    stemStudioCheckImportedAnswers($draft,$trace,$pages);
    sumCheck(empty($draft['questions'][0]['verified']),"Verified without page proof, $mode");
    stemStudioCheckSources($draft,$trace,$pages);
    $item=$draft['questions'][0];
    sumCheck(!empty($item['verified'])===($mode==='pass'),"Unexpected release outcome, $mode");
    if ($mode==='pass') sumCheck($calls===['problems','pairs','exercises'] && $item['answerCheck']==='blind' &&
        $item['sourceCheck']['pageHash']===hash_file('sha256',__FILE__),'Incomplete source or comparison evidence');
}

foreach (['\((-27) + (-6) = -33\)','\[−27 + (−6) = −33\]','Final answer: $-27 + -6 = -33$',
    '(-27) + (-6) = -33','\((-6) + (-27) = -33\).','-33'] as $value)
    sumCheck(!stemStudioScalarNeedsReview($q,$value),'Correct report held: '.$value);
foreach (['\((-27) + (-6) = 33\)','(-25) + (-8) = -33','(-27) + 6 = -33',
    '\((-27) + (-6) = -33\) or -34','\((-27) + (-6) = -33 cm\)','\((-27) + (-6) =\)',''] as $value)
    sumCheck(stemStudioScalarNeedsReview($q,$value),'Contradictory or incomplete report: '.$value);
sumCheck(stemStudioScalarNeedsReview($q,'-33','\((-27) + (-6) = -21\)'),'Wrong reviewer arithmetic');
sumCheck(stemStudioScalarNeedsReview(['number'=>'-21']+$q,'-21'),'Wrong key agreed by solver');
foreach (['approved'=>true,'sourceDetached'=>true,'sourceWarning'=>stemStudioScalarNotice(),'units'=>'kg',
    'sourceCheck'=>['version'=>1],'answerCheck'=>'blind','sigfigs'=>2,'tolerance'=>'1','responseLayout'=>[],
    'prompt'=>'Show your work. '.$q['prompt'],'worksheetImport'=>false] as $field=>$value)
    sumCheck(stemStudioScalarNeedsReview([$field=>$value]+$q,$solution),'Unexpected expansion for '.$field);
$other=['prompt'=>'Find the sum. \(3 + (-25) =\) [blank]','number'=>'-22']+$q;
sumCheck(!stemStudioScalarNeedsReview($other,'\(3 + (-25) = -22\)'),'Single negative addend');
sumCheck(stemStudioScalarNeedsReview($other,'\(3 + (-25) = 22\)'),'Sign changed');
$div=['prompt'=>'Find each quotient. \((-42) \div 7 =\) [blank]','number'=>'-6']+$q;
$solution='\((-42) \div 7 = -6\)'."\nFinal answer: \\(-6\\)";
foreach (['pass','bad-page','no-page','dissent','missing','wrong-check'] as $mode) {
    $draft=['questions'=>[$div]];
    $calls=[];
    $pages=$mode==='no-page'?[]:[1=>__FILE__];
    stemStudioCheckImportedAnswers($draft,$trace,$pages);
    sumCheck(empty($draft['questions'][0]['verified']),"Unchecked quotient, $mode");
    stemStudioCheckSources($draft,$trace,$pages);
    sumCheck(!empty($draft['questions'][0]['verified'])===($mode==='pass'),"Quotient audit $mode");
    if ($mode==='pass') sumCheck($calls===['problems','pairs','exercises'],'Missing quotient comparison');
}
foreach ([$solution,'\[-42 \div 7 = -6\]','\(\frac{-42}{7}=-6\)','−42 / 7 = −6',
    '-42 ÷ 7 = -6'."\nFinal answer: -6"] as $work)
    sumCheck(!stemStudioScalarNeedsReview($div,$work),'Correct division held '.$work);
foreach (['\(42 \div (-7) = -6\)','\(-42 \div 7 = 6\)','-36 / 6 = -6','-42 ÷ 0 = -6',
    '-42 ÷ 7 = -6'."\nFinal answer: 6",'-42 ÷ 7 = 6'."\nFinal answer: -6",
    '42 ÷ (-7) = -6'."\nFinal answer: -6","No idea.\nFinal answer: -6",'7 ÷ (-42) = -6',
    '-42 ÷ 7 = -6 or 6','\(\frac{-42}{-7}=-6\)','-42 ÷ 7 =',''] as $work)
    sumCheck(stemStudioScalarNeedsReview($div,$work),'Wrong division accepted '.$work);
sumCheck(stemStudioScalarNeedsReview($div,$solution,'\(-42 \div 7 = 6\)'),'Wrong division in review');
sumCheck(stemStudioScalarNeedsReview(['number'=>'6']+$div,'6'),'Wrong division key');
echo "$checks signed sum and quotient checks passed\n";
