<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioverify.php';
require_once __DIR__.'/../includes/worksheetfunction.php';
foreach ([
    'Evaluate each function. \(w(n)=-2\cdot 2^{2n}+1\); Find \(w(-1)\)'=>'0.5',
    'f(x)=3×5^{-x+2}-1; Find f(4)'=>'-0.88',
    'f(x)=1×3^{x}; Find f(-1)'=>null,
    'f(x)=1×3^{x}; Find f(2)'=>'9',
    'f(x)=1×3^{x}; Find g(2)'=>null,
    'f(x)=1×3^{x}; Find f(2). Explain.'=>null,
    'f(x)=1×3^{y}; Find f(2)'=>null,
    'f(x)=1×3^{x}; Find f(99)'=>null
] as $prompt=>$expected) {
    if (stemStudioExponentialValue(stemStudioPlainProblem($prompt))!==$expected) throw new Exception($prompt);
}
echo "Exponential substitution passed\n";
