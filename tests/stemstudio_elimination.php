<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioverify.php';
require_once __DIR__.'/../includes/worksheetelimination.php';
foreach ([
    '\(5x + 3y = 17\), \(2x − 3y = −3\)'=>'(2, 7/3)',
    'x + y = 5, x - y = 5'=>'(5, 0)',
    '-x - y = 5; 2x - y = -1'=>'(-2, -3)',
    'x+y=1, 2x+2y=2'=>null,
    'x+y=1, 2x+2y=3'=>null,
    'x+y=1, 2x-y=8. Round.'=>null,
    'x+y=1, 2x-z=8'=>null,
] as $input=>$expected) {
    $result=stemStudioEliminationKey("Solve each system by elimination.\n\n$input");
    if ($expected===null ? $result!==null : !str_ends_with($result??'',$expected.'.')) throw new Exception($input);
}
echo "Worked elimination solutions passed\n";
