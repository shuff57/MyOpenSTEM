<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/studio_statistics.inc.php';

function stepSlot(string $prompt): array {
    $row=['prompt'=>$prompt,'label'=>'1','directions'=>'','parts'=>[],'kind'=>'none','box'=>[],
        'settings'=>'','owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]]];
    $q=stemStudioInventoryQuestion($row,1,'Linear equations',null);
    $q['sourceCheck']=['version'=>1,'pageHash'=>str_repeat('a',64)];
    return $q;
}
$checks=0;
foreach ([
    "Solve. Check your answer. (-7)z = 56\nz = ___"=>-8,
    "Solve for k. k ÷ (−7) = 13\nk = ___"=>-91,
    "Solve each equation. 14 = h/(+4)\nh = [blank]"=>56,
    "Solve for the letter. Check your solution by substitution.\nq × (−9) = -36\nq = ___"=>4,
    "Solve. (-8) · r = 56, r = ___"=>-7,
    '**Directions:** Solve each equation for k. \((k)/(13) = -8\)'=>-104,
    'Find the unknown variables. \(6 = (a)/(4)\)'=>24,
    'Directions: Solve each equation for k. 9 = k ÷ 4 ___'=>36,
    'Find the unknown variables. \(\frac{t}{-8} = -7\)'=>56,
    'Find each variable. \(9 = \frac{z}{6}\)'=>54,
    'Solve for the variable. Divide or multiply both sides. 8t = 56 ___'=>7,
    'Solve. Add or subtract both sides. z + 7 = 8 ___'=>1,
    "Solve for m. 54 = 9 * m; m = ___"=>6,
    "Solve each equation. Check by substitution. \\(p \\div (-9) = -12\\)\n\\(p =\\) ___"=>108,
    "Solve. \\(8 \\times f = 40\\)\nf = [blank]"=>5,
    "Solve. \\(7 \\cdot a = -42\\)\na = ___"=>-6,
    "Solve the equation. Check by putting the solution back in.\nj + 16 = -11\nj = ___"=>-27,
    "Solve for the variable.\nw + 12 = -8\n___"=>-20,
    "Solve the following equations. 2 - n = 6\nn = ___"=>-4,
    "Solve. -3p = 21 [blank]"=>-7,
    "Solve each one-step equation. 7 = t/-6\n___"=>-42,
    "Solve for z: 8 = (-4) + z\nz = ___"=>12,
    "Solve x + (−3) = -5.\n___"=>-2,
    "Solve each equation. \\(6 = 2x\\)\nx = ___"=>3,
    "Solve for the variable. Watch your signs.\n-8j = 40\n___"=>-5,
    "Solve equations by undoing subtraction.\nSolve z - 3 = 2.\n___"=>5,
    "Solve for the variable. b ÷ 6 = -5\n___"=>-30,
    '**Directions:** Solve each equation for k. \((k)/(13) = -8\)'=>-104,
    'Find the unknown variables. \(6 = (a)/(4)\)'=>24,
    'Directions: Solve each equation for k. 9 = k ÷ 4 ___'=>36,
    'Find the unknown variables. \(\frac{t}{-8} = -7\)'=>56,
    'Find each variable. \(9 = \frac{z}{6}\)'=>54,
    'Solve for the variable. Divide or multiply both sides. 8t = 56 ___'=>7,
    'Solve. Add or subtract both sides. z + 7 = 8 ___'=>1,
    "Solve for m. m - 6 = -6\nm = ___"=>0
] as $prompt=>$expected) {
    $q=stepSlot($prompt);
    if (!stemStudioFillProvenValue($q) || !$q['verified'] || $q['number']!==(string)$expected ||
        $q['prompt']!==$prompt || stemStudioNumericConflict($q)) throw new LogicException($prompt);
    $compiled=stemStudioCompileQuestion($q,true);
    foreach ([(string)$expected,$expected.'.0',(string)($expected+1),''] as $i=>$answer) {
        $_POST=['qn0'=>$answer];
        $result=quiet(fn()=>stemStudioStandalone($DBH,$compiled,91,true)->scoreQuestion(0));
        if (!empty($result['errors']) || (float)$result['raw'][0]!==($i<2?1.0:0.0)) throw new LogicException('Score '.$prompt);
        ++$checks;
    }
    $q['number']=(string)($expected-1);
    if (!stemStudioNumericConflict($q) || stemStudioNumericProof($q)) throw new LogicException('Changed answer');
    ++$checks;
}
foreach ([
    'Solve for x. (y)/(8) = 2 ___','Find the unknown variables. (x)/(0) = 3',
    'Find each variable. \(2\frac{t}{6} = 5\)','Solve each equation for m. 6a = 12 ___',
    'Find each variable. \(\frac{t}{0} = -7\)','Find the unknowns. x + y = 6',
    'Solve. Multiply or divide both sides. n - 2 = 9 ___',
    'Solve. Subtract or add both sides. 8n = 16 ___',
    'Solve x ÷ (0) = 6 ___','Solve x ÷ (-0) = 0 ___','Solve x ÷ (-3+6) = 4 ___',
    'Solve p × -7 = 2 ___','Solve x * 0 = 0 ___','Solve x * (−3) = 9, y = ___',
    'Solve x * (-3) = 9 x = ___','Solve 2 * q = 36, q = ___, q = ___',
    'Solve 2 * q = 36, q = ___ and explain','Solve x ÷ (-4) = 1 2 ___',
    'Solve for the letter. Check by substitution and write your check. w + 3 = 4 ___',
    'Solve for the letter. Check by substitution. Show work. 3r = 18 ___',
    'Solve for the letter. Check by substitution. q × z = 27 ___',
    'Solve for the letter. Check by substitution. p × 4 = 16, p = ___ kg',
    'Solve. \(8 \timesf = 40\) ___','Solve. −6 × −x = 12 ___',
    'Solve equations by undoing multiplication. n ÷ (-7) = 14 ___',
    "Solve x + 5 = 7\ny = ___","Solve for z. x + 5 = 7\nx = ___","Solve x + 5 = 7 x = ___",
    'Solve for the variable. 2x = 3 ___','Solve 0x = 0 ___','Solve x + 2 = y ___','Solve 3x = 1 2 ___',
    'Solve x + 5 = 7 ___ kg','Solve x + 5 = 7 ___ ___','Solve i + 4 = 7 ___','Solve x/0 = 1 ___',
    'Solve x + 2 = 9. Show work. ___','Solve x + 2 = 9.5 ___','Solve x - -5 = 3 ___','Solve equations by undoing addition. Solve x - 2 = 7 ___'] as $prompt) {
    $q=$old=stepSlot($prompt);
    if (stemStudioFillProvenValue($q) || $q!==$old) throw new LogicException('Unsupported '.$prompt);
    ++$checks;
}
$direction='Solve for the variable. Multiply or divide both sides.';
$exercise="\n\\(a ÷ 7 = -8\\)";
$printed=$direction.' Answer key on page 3.'.$exercise;
foreach ([stepSlot($printed),stemStudioConvertResponse($printed,['Short'=>['sample'=>'']],1)] as $q) {
    if ($q['prompt']!==$direction.$exercise) throw new LogicException('Answer-key pointer leaked');
}
foreach (['Find the missing data. Answer key on page 5. x = 7',
    'Solve. Check your work against the answer key on page 3. x + 9 = 17',
    'Solve. Answer key on page 3. Show work. 4x = 8','Solve. Answer key on page 3. x + y = 8'] as $text) {
    if (stemStudioStandaloneEquationPrompt($text)!==$text) throw new LogicException('Lost directions');
}
$q=stepSlot('Solve 6x = 24 ___');
unset($q['sourceCheck']);
if (stemStudioFillProvenValue($q)) throw new LogicException('No source evidence');
echo "$checks equation, submission and hold checks plus source guard passed.\n";
