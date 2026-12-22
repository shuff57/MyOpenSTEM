<?php
// Offline checks for the two independent readings and native autosave.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$tests=0;
function printedCheck(bool $ok,string $message): void {
    global $tests;
    if (!$ok) throw new LogicException($message);
    ++$tests;
}
function printedRead(string $total,array $parts=[]): array {
    return ['credit'=>compact('total','parts')];
}
function printedQuestion(int $count): array {
    $q=['type'=>'multipart','prompt'=>'Calculate each.','worksheetImport'=>true,'points'=>1,'sourcePage'=>2,
        'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('d',64)]];
    $q['parts']=stemStudioPlanWrittenParts(array_map(fn($i)=>$i.') '.($i+2).' + 3 = ___',range(1,$count)),1);
    $q['responseLayout']=['owner'=>0,'figureBox'=>[],'fields'=>array_fill(0,$count,['kind'=>'value','box'=>[]])];
    return $q;
}
function printedSave(array $q): array {
    $draft=stemStudioNormalizeDraft(['questions'=>[$q]]);
    $saved=stemStudioNormalizeDraft(json_decode(json_encode($draft,JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR));
    printedCheck($saved==$draft,'The second save changed credit or readiness');
    return $saved['questions'][0];
}
foreach ([2,3,5,7,8,11,12,19,26] as $count) foreach ([1,3,11,9998] as $total) {
    $q=printedQuestion($count);
    stemStudioApplyPrintedCredit($q,printedRead((string)$total),printedRead($total.'.00'));
    $shares=array_column($q['parts'],'points');
    printedCheck(parseQuestionPartPoints($shares)[1]===$total && max($shares)-min($shares)<.010001 &&
        $q['points']===$total && empty($q['sourcePointsReview']),'A cent or whole point was lost in distribution');
}

$zero=printedRead('');
$weighted=printedRead('4',['0.25','1.25','2.5']);
$q=printedQuestion(3);
stemStudioApplyPrintedCredit($q,$weighted,printedRead('',['.25','1.25','2.50']));
printedCheck(stemStudioFillArithmeticFields($q) && !empty($q['verified']),'A confirmed point split prevented a local answer');
$saved=printedSave($q);
printedCheck($saved['points']===4 && array_column($saved['parts'],'points')===[.25,1.25,2.5] &&
    array_column($saved['parts'],'number')===['6','7','8'] && !empty($saved['verified']),'The printed order or key changed');
$compiled=stemStudioCompileQuestion($saved,true);
printedCheck($compiled['points']===4 && str_contains($compiled['control'],'[0.25,1.25,2.5]'),
    'Native scoring did not receive the intended distribution');

// A bad reading cannot displace the other exercises, trigger another
// writer call, or borrow approval from an otherwise valid source check.
foreach ([[],['credit'=>null],['credit'=>false],['credit'=>['total'=>'4']],
    ['credit'=>['total'=>4,'parts'=>[]]],['credit'=>['total'=>'4','parts'=>[],'extra'=>true]],
    printedRead('?'),printedRead('0'),printedRead('4.5'),printedRead('9999'),printedRead('4e0'),
    printedRead('4',['0.125','3.875']),printedRead('4',['1','2']),printedRead('4',['2','2']),
    printedRead('4',['0.25','2.5','1.25']),printedRead('4',array_fill(0,27,'1')),
    printedRead('4',[true,'2','1']),printedRead('4',['1',null,'3']),printedRead('4',['1','0','3']),
    printedRead('4',[1=>'1',2=>'1',3=>'2']),printedRead('4',['1e0','1','2']),printedRead('4',['1',[],'3']),
    printedRead('4',['1','?','2']),printedRead('3',['1','1','1']),$zero] as $bad) {
    foreach ([[$weighted,$bad],[$bad,$weighted]] as [$read,$check]) {
        $q=printedQuestion(3);
        stemStudioApplyPrintedCredit($q,$read,$check);
        printedCheck(!empty($q['sourcePointsReview']) && !stemStudioSourceReady($q) &&
            stemStudioValidDraftCredit($q),'A malformed or contradictory reading escaped review');
        printedCheck(stemStudioFillArithmeticFields($q) && !$q['verified'] && $q['answerVerified'],
            'A mismatched point split approved a question or discarded local arithmetic');
        $held=printedSave($q);
        printedCheck(!$held['verified'] && $held['answerVerified'] && !empty($held['sourceWarning']),
            'Save or reload promoted a question held for its printed credit');
        try { stemStudioCompileQuestion($held,true); printedCheck(false,'Unconfirmed credit passed compilation'); }
        catch (InvalidArgumentException $e) { printedCheck(str_contains($e->getMessage(),'approve'),'Unexpected rejection'); }
        $held['approved']=true;
        printedCheck(stemStudioCompileQuestion(printedSave($held),true)['points']===$q['points'],
            'Explicit approval of corrected credit did not survive');
    }
}
$q=printedQuestion(3);
stemStudioApplyPrintedCredit($q,printedRead('5',['1','?','2']),printedRead('5',['1','2','2']));
printedCheck($q['points']===5 && !empty($q['sourcePointsReview']),'A disputed part erased a confirmed grade total');
$q['sourceWarning'].=' Check a faint symbol.';
printedCheck(!stemStudioFillArithmeticFields($q),'Other source warnings can still make local solving unsafe');
foreach (['Plot 3 points.'=>false,'[1 point] Find x.'=>true,'Draw a line worth 2 marks.'=>true,
    'Two points lie on the line.'=>false,'Find x. (0.5 pts)'=>true] as $text=>$held) {
    $q=printedQuestion(2);
    $q['prompt']=$text;
    stemStudioApplyPrintedCredit($q,$zero,$zero);
    printedCheck(!empty($q['sourcePointsReview'])===$held,'A printed annotation was confused with a graph point');
}
$q=printedQuestion(2);
$q['parts'][0]['prompt'].=' (0.25 pt)';
$half=printedRead('1',['.5','.5']);
stemStudioApplyPrintedCredit($q,$half,$half);
printedCheck(!empty($q['sourcePointsReview']),'Independent reports overruled a conflicting printed value');

// Malformed edits should remain editable and unapproved after autosave.
foreach ([true,false,null,0,-1,.0001,.333,1.1,'','0.01','2','broken',[]] as $bad) {
    foreach (['whole','part'] as $which) {
        $q=$saved;
        $q['approved']=true;
        if ($which==='part') $q['parts'][0]['points']=$bad;
        else $q['points']=$bad;
        $again=printedSave($q);
        printedCheck(!$again['verified'] && !$again['approved'] && $again['parts']===$q['parts'] &&
            $again['points']===$q['points'],'Invalid points silently rounded or kept approval');
    }
}
$optional=['bestOf'=>2,'approved'=>true]+$saved;
foreach ($optional['parts'] as &$part) unset($part['points']);
unset($part);
printedCheck(printedSave($optional)['approved'],'An inactive part value blocked pooled credit');
echo "$tests independent credit, review, source and autosave checks passed\n";
