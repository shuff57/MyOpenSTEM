<?php
// Offline, synthetic only. These checks establish a result for one entire
// prompt. They do not create a receipt or assert student scoring policy.
require_once __DIR__.'/../includes/worksheetnumericproof.php';

$checked=0;
$check=static function (array $item,?array $expected,string $case) use (&$checked): void {
    $before=$item;
    $actual=stemStudioNumericProof($item);
    if ($actual!==$expected || $before!==$item) throw new RuntimeException("Numeric proof failed: ".$case);
    ++$checked;
};
$number=static fn($prompt,$answer)=>['type'=>'number','prompt'=>$prompt,'number'=>$answer];
$linear='Linear equation';
$function='Polynomial function evaluation';
$cases=[
    ["Solve each equation.\n3x + 2 = 14",'4',$linear,4,1,false],
    ["Section B\nSolve the following equations (answers as fractions or decimals).\n4z - 7 = 2",'2.25',$linear,9,4,true],
    ["Section H:\nSolve the following equations. Some questions will have negative, fraction or decimal answers.\n".
        '\(2(3b + 2) = 2b − 1\)','-1.250',$linear,-5,4,true],
    ["Solve the following equations. Some of the problems will have negative, fraction or decimal answers.\n".
        '3(2k - 1) = 4k + 7','5',$linear,5,1,true],
    ["**Solve each equation.**\r\n−(3x+2) = 2x − 2",'-0.00',$linear,0,1,false],
    ['Solve the equation: 7c - 4 = 3(c + 2)','2.5',$linear,5,2,false],
    ['Solve each equation. \(5 - (z)/(8) = 6\)','-8',$linear,-8,1,false],
    ['Solve each equation. \(6 = (z)/(8) - 5\)','88',$linear,88,1,false],
    ['Solve each equation. \(2 = -3 + (k)/(6)\)','30',$linear,30,1,false],
    ['Solve each equation. \((n+7)/(3) = -1\)','-10',$linear,-10,1,false],
    ['Solve the following equations (answers as fractions or decimals). \((-2t-3)/(3) = 0\)','-1.5',$linear,-3,2,true],
    ['Solve the equation: -(2x+3)/(4) = 1','-3.5',$linear,-7,2,false],
    ['Solve the equation: (x+3)/(2) - 1 = 2','3',$linear,3,1,false],
    ["Evaluate each function.\ng(t) = 2t^2 - 3; find g(-4)",'29',$function,29,1,false],
    ['**Evaluate each function.** \(h(x) = 2x^{3} − x + 5\), evaluate \(h(-2)\).','-9',$function,-9,1,false],
    ["Evaluate each function:\ny(a) = 3a² - a³; calculate y(3)",'0',$function,0,1,false],
    ['Evaluate each function. f(s) = -2*s^4+s+5; find f(2)?','-25.0',$function,-25,1,false],
    ['Evaluate each function. g(t) = 2^t; find g(3)','8','Function evaluation',8,1,false],
    ['Evaluate each function. \(h(x)=-3\cdot 5^{-x+2}-1\); find \(h(4)\)','-1.12','Function evaluation',-28,25,false],
    ['Evaluate each function. f(x) = |x-5|-4; find f(7)','-2','Function evaluation',-2,1,false],
    ['Solve each proportion. (r)/(4) = (1)/(8)','0.5','Proportion',1,2,false],
    ['Solve the proportion. \(\frac{2}{-5}=\frac{3}{x}\)','-7.5','Proportion',-15,2,false],
    ['Solve each equation. \(7-\frac{4k-3}{6}=9\)','-2.25',$linear,-9,4,false],
    ['Solve for z: 2z+3=-2','-2.5',$linear,-5,2,false],
    ['Calculate. −2² + 3³','23','Integer arithmetic',23,1,false],
];
foreach ($cases as $i=>[$prompt,$answer,$kind,$numerator,$denominator,$allowFraction]) {
    $item=$number($prompt,$answer);
    $proof=compact('kind','numerator','denominator','allowFraction');
    $check($item,$proof,"positive $i");
    $check($item+['worksheetImport'=>true,'tolerance'=>'0'],$proof,"exact setting $i");
    $check($number($prompt,$numerator?'0':'-1')+['verified'=>true,'answerVerified'=>true,'answerSeal'=>str_repeat('a',64)],
        null,"mismatched prior result $i");
    if ($numerator!==0) $check($number($prompt,str_starts_with($answer,'-')?substr($answer,1):'-'.$answer),
        null,"reversed sign $i");
    $check($number($prompt."\nExplain your reasoning.",$answer),null,"another task $i");
}

$solve='Solve each equation. ';
$evaluate='Evaluate each function. ';
foreach ([
    [$solve.'2a = 1','0.50000001'], [$solve.'3x = 1','0.33333333'],
    [$solve.'-2x = 7','3.5'], [$solve.'x = x','1'], [$solve.'x + 1 = x','0'],
    [$solve.'0 = 0','0'], [$solve.'0x = 0','0'], [$solve.'0x = 1','0'], [$solve.'0(x+1) = 0','0'],
    [$solve.'2e = 6','3'], [$solve.'2i = 6','3'], [$solve.'2e-3 = 1','2'], [$solve.'2e3 = 2000','1'],
    [$solve.'2x + x = 3y','1'], [$solve.'2x + X = 3','1'], [$solve.'2x + = 8','4'],
    ['Solve the following equations. Some of the problems will have negative, fraction or decimal answers. 3t=1','0.33333333'],
    [$solve.'2x + y = 3','1'], [$solve.'x^2 = 4','2'], [$solve.'(x - 1)(x + 2) = 0','1'],
    [$solve.'2x = 1 2','6'], [$solve.'2x = 1₂','6'], [$solve.'2x = 2 = 2','1'],
    [$solve.'\(2x = 2','1'], [$solve.'2x = 8; y = 4','4'], [$solve.'2x = 8 cm','4'],
    ['Section A: round to tenths.'."\n".$solve.'2x=1','0.5'],
    ['Solve the following equations (answers as fractions only). 2x=1','0.5'],
    ['Solve each equation. Show all your work. 2x=1','0.5'],
    ['Solve the equation. 2x=1 if possible, otherwise write none.','0.5'],
    ['Solve each equation. **2x=8**','4'], ['Example: '.$solve.'2x=8','4'],
    [$evaluate.'g(t) = 3x + 1; find g(2)','7'], [$evaluate.'h(t) = 3t + 1; find f(2)','7'],
    [$evaluate.'f(t) = x + t; find f(3)','6'], [$evaluate.'h(x) = t + x; find h(2)','4'],
    [$evaluate.'x(x) = 2x; find x(3)','6'], [$evaluate.'f(e) = 2e+3; find f(2)','7'],
    [$evaluate.'f(i) = 2i; find f(3)','6'], [$evaluate.'f(t) = 2e3; find f(1)','2000'],
    [$evaluate.'h(t) = 3t + 1; find H(2)','7'], [$evaluate.'g(g) = 3g + 1; find g(2)','7'],
    [$evaluate.'g(t) = 3t + 1; find g(2) and g(3)','7'], [$evaluate.'g(t) = 3t + 1; find g(-2)','7'],
    [$evaluate.'g(t) = 2^t; find g(3)','-8'], [$evaluate.'g(t) = 2t^7; find g(1)','2'],
    ['Solve for z: 2x=8','4'], ['Solve each proportion. 0/4=0/x','4'],
    ['Solve each proportion. 1/2=0/x','0'], ['Solve each proportion. x/0=0/4','0'],
    ['Solve each proportion. x/3=2/x','2'], ['Solve each proportion. (a)/(3) = (3)/(b)','3'],
    ['Solve each proportion. 1/8=1/8','1'], ['Solve each proportion. 1/2=3/x=5/10','6'],
    ['Solve each proportion. 1/2=3/1 2','12'], ['Solve for x. 3\frac{x}{4}=12','16'],
    [$evaluate.'g(t) = 2 3t; find g(1)','23'], [$evaluate.'g(t) = 2t₃; find g(1)','2'],
    [$evaluate.'g(t) = t^6; find g(9999)','0'], [$evaluate.'g(t) = 1/(t-1); find g(1)','0'],
    [$evaluate.'g(t) = 2t; find g(1) or 2','2'], [$evaluate.'g(t) = 2t; find g(1) %','2'],
    [$evaluate.'g(t) = 2t; find g(1) + 1','3'], [$evaluate.'g(t) = 2t; find g(1 1)','22'],
] as $i=>[$prompt,$answer]) $check($number($prompt,$answer),null,"unsupported or wrong $i");

$item=$number($solve.'2x = 8','4');
foreach ([
    'number'=>['4.00000000000000001','4.00000001','4 cm','4/1','4e0','4 or 5','',4,[],null],
    'prompt'=>[[],null,str_repeat(' ',501).$item['prompt'],"\0".$item['prompt']],
    'type'=>['essay','multipart','choices'], 'approved'=>[true], 'sourcePointsReview'=>[true],
    'sourceWarning'=>['Check this source'], 'units'=>['cm'], 'exactUnit'=>['cm'],
    'sigfigs'=>[1], 'tolerance'=>['0.01','|0.1',null], 'bestOf'=>[1], 'variants'=>[[['number'=>'1']]],
    'diagram'=>[['id'=>'synthetic']], 'pin'=>[['x'=>0,'y'=>0]], 'parts'=>[[$item]],
    'responseLayout'=>[['fields'=>[['kind'=>'written']]]], 'referenceKey'=>['other'], 'qid'=>[1],
] as $field=>$values) foreach ($values as $i=>$value) $check([$field=>$value]+$item,null,"metadata $field $i");
$check([],null,'empty item');
foreach (['(x)/(0)=1','(x)/(y)=1','(2x)/(x)=2','(x)/(1 2)=1','(x)/(-1)=-1',
    '1(x)/(2)=1','(x)/(2)=(x)/(2)','(x)/2=1','(x)/(2)=1/2','(0x)/(4)=0','(x+1)/(2)=0 or 1',
    '(x)/(2)=(3)','(x)/(2+1)=1','(x)/(2)=1=2','(i)/(2)=1','(e)/(2)=1','(2x)/(2)=1'] as $case)
    $check($number('Solve each equation. '.$case,'2'),null,'ratio boundary '.$case);
echo "Numeric proof passed $checked checks.\n";
