<?php
// Raw teacher input arrives without the student's preSubmitString conversion.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$fields=['qn1000'=>'numfunc','qn1001'=>'string','qn1002'=>'essay','qn1003'=>'number','qn1004'=>'chemeqn'];
$values=array_fill_keys(array_keys($fields),'2×x ✕ 3');
$expected=$values;
$expected['qn1000']='2*x * 3';
if (stemStudioTrialInput($values,$fields,[])!==$expected)
    throw new RuntimeException('Only an expression may translate multiplication signs.');
if (stemStudioTrialInput(['qn0'=>'xx'],['qn0'=>'numfunc'],[])!==['qn0'=>'xx'])
    throw new RuntimeException('Adjacent variables were rewritten.');
foreach ([str_repeat('×',2001),str_repeat('✕',1334)] as $large) {
    try {stemStudioTrialInput(['qn0'=>$large],['qn0'=>'numfunc'],[]);}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Check the size before shortening the original response.');
}

$item=['type'=>'numfunc','points'=>2,'prompt'=>'Expand (x-3)^2. Combine like terms and use powers.',
    'variables'=>'x','expression'=>'x^2-6x+9','worksheetImport'=>true,'approved'=>true];
foreach (['×','✕','·','⋅','*'] as $op) {
    foreach (["x²−6{$op}x+9"=>1,"9+x^(2)+(-6){$op}x"=>1,"x²+6{$op}x+9"=>0,
        "(x-3){$op}(x-3)"=>0,"x{$op}x-6x+9"=>0] as $answer=>$want) {
        $score=stemStudioTrial($DBH,$item,['qn0'=>$answer],true);
        if (($score['parts'][0]['credit']??null)!==(float)$want)
            throw new RuntimeException("Wrong trial score for $answer");
    }
}
echo "Trial expression symbols, literal fields, original size checks and 25 expansion responses passed.\n";
