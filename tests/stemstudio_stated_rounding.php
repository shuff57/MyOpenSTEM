<?php
// A single stated rounding can be graded as a number. Anything more cannot.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/worksheetrounding.php';
$checks=0;
function roundingCheck(bool $ok,string $what): void {
    global $checks;
    if (!$ok) throw new RuntimeException($what);
    ++$checks;
}
$heading="Using Pythagorean Theorem\nFind the value of 'C' round your answer to the nearest hundredth.";
foreach ([[10,4,'10.77'],[5,3,'5.83'],[8,10,'12.81'],[10,8,'12.81'],[1,7,'7.07'],[4,8,'8.94'],[10,10,'14.14'],
    [7,8,'10.63'],[8,4,'8.94'],[7,1,'7.07'],[3,5,'5.83'],[7,5,'8.60']] as [$a,$b,$key]) {
    $prompt="$heading\nRight triangle with legs $a and $b and hypotenuse C.";
    roundingCheck(stemStudioStatedRoundingPlaces($prompt,$key)===2,"Legs $a and $b were not accepted");
}
foreach (['Find x. Round to the nearest tenth.'=>['3.4',1],'Find x. Round your answer to the nearest whole number.'=>['12',0],
    'Solve for x (round to the nearest thousandth).'=>['1.414',3]] as $prompt=>[$key,$places])
    roundingCheck(stemStudioStatedRoundingPlaces($prompt,$key)===$places,$prompt);
foreach (['Find x. Do not round to the nearest tenth.','Find x. Don\'t round your answer to the nearest tenth.',
    'Find x. If needed, round to the nearest tenth.','Find x to the nearest tenth.',
    'Find x. Round to the nearest tenth. Then round to the nearest hundredth.',
    'Find x. Round each intermediate value to the nearest tenth.','Find x and y. Round to the nearest tenth.',
    'Find both roots. Round to the nearest tenth.','Show your work. Round your answer to the nearest tenth.',
    'Explain. Round your answer to the nearest tenth.','Find x. Round to the nearest tenth and include units.',
    'Find x. Round to the nearest tenth of a meter.','Find x in scientific notation. Round to the nearest tenth.',
    'Find x to 3 significant figures. Round to the nearest tenth.','Find the percent. Round to the nearest tenth.',
    'Give the exact value, then round to the nearest tenth.','Find x. Round to the nearest ten.',
    'Name | Value'."\n".'x | ___'."\n".'Round to the nearest tenth.'] as $prompt)
    roundingCheck(stemStudioStatedRoundingPlaces($prompt,'3.4')===null,"Accepted: $prompt");
roundingCheck(stemStudioStatedRoundingPlaces('Find x. Round to the nearest tenth.','3.44')===null &&
    stemStudioStatedRoundingPlaces('Find x. Round to the nearest tenth.','sqrt(12)')===null &&
    stemStudioStatedRoundingPlaces('Find x.','3.4')===null,'Key or prompt without the rounding was accepted');
roundingCheck(stemStudioStatedRoundingPlaces('Round to the nearest tenth.','3.4')===null,
    'A rounding rule with no question was accepted');

// The independent reader shows unrounded work, then states one final line.
$work="c = sqrt(74) = 8.6023252670426\n";
foreach (['8.60'=>'8.60','Final answer: 8.60'=>'8.60',$work.'Final answer: 8.60'=>'8.60',
    $work.'**Final answer:** 8.60.'=>'8.60',$work.'Final answer: c = 8.60'=>'8.60',$work.'Final answer: c ≈ 8.60'=>'8.60']
    as $report=>$result) roundingCheck(stemStudioRoundedReport($report)===$result,"Not read: $report");
foreach ([$work.'So c is 8.60',"Final answer: 8.60\nor about 8.61","Final answer: 8.61\n".$work.'Final answer: 8.60',
    'Final answer: 8.61, not the final answer 8.60'] as $report)
    roundingCheck(stemStudioExactDecimal(stemStudioRoundedReport($report))===null,"Read a result from: $report");

// The same reading through the field check, on the rounding form that is
// already numeric: a worked report verifies it, a different one does not.
function roundingVerify(string $solution): bool {
    $row=['label'=>'7','prompt'=>'The scale reads 8.346. Round this reading to the nearest tenth.','parts'=>[],
        'directions'=>'','kind'=>'none','box'=>[],'owner'=>0,'settings'=>'',
        'responses'=>[['kind'=>'value','box'=>[]]],'credit'=>['total'=>'1','parts'=>[]]];
    $q=stemStudioInventoryQuestion($row,1,'Synthetic readings',null);
    stemStudioApplyPrintedCredit($q,$row,$row);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('d',64)];
    stemStudioApplySingleResponse($q,'number','8.3');
    $plan=stemStudioBlindProblem($q,0);
    $plan['requestedFields']=stemStudioFieldRequests($q);
    $calls=0;
    $reply=static function(callable $unused) use ($plan,$solution,&$calls): array {
        $compare=++$calls>1;
        $fields=[['field'=>1]+($compare?['verdict'=>'agree','check'=>'The next digit confirms this rounded value.']
            :['solution'=>$solution])];
        return stemStudioFieldResults(['results'=>[['index'=>0,'fields'=>$fields]]],[$plan],$compare);
    };
    $questions=[$q];
    stemStudioCheckFieldGroups($questions,[$plan],[],$reply);
    return !empty($questions[0]['answerVerified']);
}
$GLOBALS['CFG']['GEN']['filesigsecret']=[str_repeat('r',32)];
foreach (['8.3',"The next digit is 4, so it stays 3.\nFinal answer: 8.3"] as $solution)
    roundingCheck(roundingVerify($solution),"Held: $solution");
foreach (["The reading is 8.346.\nFinal answer: 8.346","The next digit is 4.\nFinal answer: 8.4",
    "Final answer: 8.3\nAlternatively 8.4",'About 8.3'] as $solution)
    roundingCheck(!roundingVerify($solution),"Verified: $solution");
// A printed value to round stays with the rules that check its arithmetic.
foreach ([['The value is 1.2500000000000001. Round the value to nearest tenth.','1.2'],
    ['The value is 1.25. Round the value to the nearest tenth.','1.2'],
    ['The value is 1.25. Round the value to the nearest tenth.','1.3'],
    ['The value is 1.25. Round to the nearest tenth.','1.3'],
    ['Round to the nearest tenth: 8.34','8.4'],['A meter shows 1.249. Round to the nearest tenth.','1.3']]
    as [$prompt,$key])
    roundingCheck(stemStudioStatedRoundingPlaces($prompt,$key)===null,"Accepted: $prompt $key");
echo "PASS: $checks stated rounding checks\n";
