<?php
// Legacy imports and reopened Studio controls can express the same unused
// precision setting by omitting the key or by storing an empty string.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'units');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks = 0;
function importedPrecision(array $item, array $answers, bool $automatic = true): void {
    global $checks, $DBH;
    $draft = stemStudioNormalizeDraft(['questions'=>[$item]]);
    $question = $draft['questions'][0];
    if ($automatic && (empty($question['verified']) || !empty($question['approved']))) {
        throw new RuntimeException('Expected automatic verification for '.$item['prompt']);
    }
    $check = stemStudioCheckDraft($DBH, $draft, true)[0];
    if (($check['scoredParts']??0) !== 1) throw new RuntimeException($check['error']??'No native answer');
    $compiled = stemStudioCompileQuestion($question, true);
    if (array_key_exists('tolerance',$question) !== array_key_exists('tolerance',$item) ||
        ($question['tolerance']??null) !== ($item['tolerance']??null)) {
        throw new RuntimeException('A draft precision setting changed during normalization');
    }
    foreach ($answers as $answer=>$expected) {
        $_POST = $post = ['qn0'=>(string)$answer];
        $native = stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
        $_POST = [];
        if (!empty($native['errors']) || (float)($native['raw'][0]??-1)!==(float)$expected) {
            throw new RuntimeException('Unexpected native score for '.json_encode([$item,$answer,$expected]));
        }
        // Algebraic-expression questions do not yet have a Studio trial.
        if ($item['type']==='number') {
            $trial = stemStudioTrial($DBH,$question,$post,true);
            if ((float)($trial['parts'][0]['credit']??-1)!==(float)$expected) {
                throw new RuntimeException('Unexpected trial score for '.json_encode([$item,$answer,$expected]));
            }
        }
        ++$checks;
    }
}

$number = ['worksheetImport'=>true,'type'=>'number','points'=>1];
$sum = $number + ['prompt'=>'Calculate. 1000 + 1000','number'=>'2000'];
foreach ([[],['tolerance'=>''],['sigfigs'=>''],['units'=>''],['domainmin'=>'','domainmax'=>''],
          ['units'=>'','sigfigs'=>'','tolerance'=>''],['tolerance'=>'0']] as $settings) {
    importedPrecision($sum+$settings, ['2000'=>1,'2000.00'=>1,'2001'=>0,'1999'=>0]);
}
foreach ([
    ['Write each as a percent. Round to the nearest tenth of a percent. 0.999','99.9','99.8'],
    ['Find the median of 1000, 1001','1000.5','1001'],
    ['Find the area of a rectangle with length 1000.0 and width 2','2000','2001'],
    ['Find the hypotenuse of a right triangle with legs 3000 and 4000','5000','5001'],
    ['1/2 + 1/4','0.75','0.751']
] as [$prompt,$answer,$near]) {
    importedPrecision($number+['prompt'=>$prompt,'number'=>$answer], [$answer=>1,$near=>0]);
}
importedPrecision($number+['prompt'=>'Convert 2 m to mm.','number'=>'2000','units'=>'mm'],
    ['2 m'=>1,'2000 mm'=>1,'2001 mm'=>0,'2000'=>0]);
$fraction = ['type'=>'numfunc','worksheetImport'=>true,'prompt'=>'1/2 + 1/3','points'=>1,
    'variables'=>'x','expression'=>'5/6'];
importedPrecision($fraction+['units'=>'','sigfigs'=>'','tolerance'=>''], ['5/6'=>1,'10/12'=>1,'0.833'=>0]);

// Explicit grading policies, author templates and unresolved manual tasks
// must not inherit the verified arithmetic default.
importedPrecision($sum+['approved'=>true,'tolerance'=>'2'], ['2001'=>1,'2003'=>0], false);
importedPrecision($number+['approved'=>true,'prompt'=>'Calculate. 10 + 10','number'=>'20.0','sigfigs'=>'3'],
    ['20.0'=>1,'20'=>0], false);
importedPrecision($fraction+['approved'=>true,'tolerance'=>'0.01'], ['0.833'=>1,'0.81'=>0], false);
// An imported number with no stated tolerance takes no margin, whatever its
// prompt says; only the hand-written card keeps the engine default.
importedPrecision(['approved'=>true,'number'=>'2001','tolerance'=>'']+$sum, ['2001'=>1,'2002'=>0], false);
importedPrecision(['approved'=>true,'prompt'=>'Estimate the number of seeds.']+$sum, ['2000'=>1,'2001'=>0], false);
importedPrecision(['worksheetImport'=>false]+$sum, ['2001'=>1], false);
echo "$checks native arithmetic precision checks passed, including teacher trials for numbers.\n";
