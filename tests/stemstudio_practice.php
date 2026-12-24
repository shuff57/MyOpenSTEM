<?php
// Native seed, score and restore checks for worksheet practice questions.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$CFG['GEN']['filesigsecret']=random_bytes(32);
$checks=0;
function practiceCheck($ok,$why) {
    global $checks;
    if (!$ok) throw new LogicException($why);
    $checks++;
}
function practiceReady(array $item): array {
    global $DBH;
    stemStudioOfferPractice($item);
    $saved=stemStudioNormalizeDraft(['questions'=>[$item]])['questions'][0];
    $saved['approved']=true;
    $check=stemStudioCheckDraft($DBH,['questions'=>[$saved]],true,true)[0];
    practiceCheck(($check['scoredParts']??null)===1,$check['error']??'Missing automatic credit');
    $native=stemStudioCompileQuestion($saved,true);
    practiceCheck(($native['isrand']??null)===1,'Fixed exercise');
    return [$saved,$native];
}
function practiceScore($item,$answer): float {
    global $DBH;
    return stemStudioTrial($DBH,$item,['qn0'=>$answer],true)['parts'][0]['credit'];
}
$base=['worksheetImport'=>true,'points'=>2,'sourcePage'=>1];
foreach ([
    ['Find each quotient. 35 ÷ -5','-7'],
    ["Find the difference.\n(−13) − (−5) = ___",'-8'],
    ["Find the difference.\n(−10) − (−10) = ___",'0'],
    ['Solve the given equations. -p + 2 = 4','-2'],
    ['Solve each equation. -19x = 0','0'],
    ['Solve for x. 2x + 3 = 15','6'],
    ['Find the product. (-3) × (-5)','15'],
    ['Solve for x. x/3 = -4','-12'],
    ["Integers: S12\n\nSolve each equation.\n\n\(q + 6 = 10\)\n\(q = [blank]\)",'4'],
    ["Integers: A23\nSolve each equation.\n\(14 = 14 + u\)\n\(u = [blank]\)",'0']
] as [$prompt,$number]) {
    $source=$base+compact('prompt','number')+['type'=>'number','tolerance'=>'0'];
    [$q,$native]=practiceReady($source);
    practiceCheck($q['numericPractice'] && $q['prompt']===$prompt && $q['number']===$number,'Lost source exercise');
    $family=stemStudioNumericFamily($q);
    $versions=explode("\n",$family['variants']);
    foreach ($versions as $index=>$pair) {
        [$given,$key]=explode(',',$pair);
        $v=$native;
        $v['control']=str_replace('$pick = rand(0,'.(count($versions)-1).')','$pick = '.$index,$v['control']);
        $html=stemStudioRender($DBH,$v,7,true,false)['html'];
        practiceCheck(str_contains($html,$given) && !str_contains($html,'{{value}}') && !str_contains($html,'___'),'Wrong blank or operand');
        if (str_starts_with($prompt,'Integers:')) {
            practiceCheck(str_contains($html,strtok($prompt,"\n")) && !str_contains($html,'[blank]'),'Changed heading or duplicate blank');
        }
        foreach ([$key=>1,((int)$key+1)=>0,''=>0] as $response=>$expected) {
            $_POST=['qn0'=>(string)$response];
            $result=stemStudioStandalone($DBH,$v,7,true)->scoreQuestion(0);
            practiceCheck((float)$result['raw'][0]===$expected*1.0,'Wrong version key');
        }
        $_POST=[];
    }
    $q['numericPractice']=false;
    practiceCheck(empty(stemStudioCompileQuestion($q,true)['isrand']),'Toggle kept variants');
}
foreach (["Integers: S3\nSolve each equation.\n\(t - 1 = 2\)\n\(p = [blank]\)",
    "Explain your answer.\nSolve each equation.\n\(t - 1 = 2\)\n\(t = [blank]\)",'Solve for x. 2x = 7','Show work. Solve for x. 2x = 6','Find the product. 2 × 4',
    'Find the sum. 2 + 1. Describe your method.','Find the sum. 2 + 1 and 2 + 3'] as $prompt)
    practiceCheck(!stemStudioNumericFamily($base+['type'=>'number','prompt'=>$prompt,'number'=>'3']),'Unsafe version');
$grid=stemStudioBlankGridSpec(['allBlankUnitGrids'=>true,'numbered'=>true,'xHalf'=>8,'yHalf'=>6]);
$line=$base+['type'=>'essay','prompt'=>'Graph the line. Plot the y-intercept and at least one other point. y = 2x + 1',
    'diagram'=>['source'=>$grid['id'],'id'=>stemStudioRenderFigure($grid),'params'=>$grid['params'],'alt'=>'Grid']];
[$q,$native]=practiceReady($line);
$family=stemStudioLinearFamily($q);
$seen=[];
foreach ([7,13,19,33,57,83] as $seed) {
    $render=stemStudioRender($DBH,$native,$seed,true,false);
    $html=$render['html'];
    practiceCheck(!str_contains($html,'Example points') && !str_contains($html,'$pick') &&
        preg_match('/y = (\d+)x \+ (\d+)/',$html,$m),'Missing line or private solution leak');
    $seen[$m[0]]=true;
    $a=(int)$m[1]; $b=(int)$m[2];
    $x=$a+$b<=6?1:-1;
    $point=$x.','.($a*$x+$b);
    if ($seed===7) {
        practiceCheck(practiceScore($q,$point.';0,'.$b)===1.0,'Intercept in reverse order');
        practiceCheck(practiceScore($q,'0,'.$b.';0,'.$b)===0.0,'Duplicate point');
        practiceCheck(practiceScore($q,'0,'.$b.';1,'.($a+$b+1))===0.0,'Wrong slope');
        practiceCheck(practiceScore($q,'-1,'.($b-$a).';-2,'.($b-2*$a))===0.0,'Missing required intercept');
        practiceCheck(practiceScore($q,'')===0.0,'Blank scored');
    }
}
practiceCheck(count($seen)>1,'Every seed got the same equation');
$q['lineVersions']['examples']=['y = 0'];
practiceCheck(stemStudioCompileQuestion($q,true)===$native,'Teacher copy supplied a key');
$q['prompt'].=' Now find the slope.';
try { stemStudioCompileQuestion($q,true); throw new LogicException('Stale graph practice accepted'); }
catch (InvalidArgumentException $e) {}
foreach (['Graph each linear equation. y = +5','Graph each line. Label the y-intercept. y = 11/4x - 2'] as $i=>$prompt) {
    [$q,$native]=practiceReady(['prompt'=>$prompt]+$line);
    $family=stemStudioLinearFamily($q);
    practiceCheck(($q['lineVersions']['subdivisions']??1)===$i+1,'Teacher grid precision');
    practiceCheck((stemStudioCheckDraft($DBH,['questions'=>[$q]],true)[0]['scoredParts']??0)===1,'Native checks for every version');
    foreach ($family['rows'] as $row) {
        $pair=stemStudioLineExample($row,$family['ymax']);
        $reference='Plot ('.str_replace(';',') and (',$pair).'). Draw a straight line through them.';
        practiceCheck(stemStudioPracticeLineReference($reference,['rows'=>[$row]]+$family),'Unusable points');
        if ($i) practiceCheck(str_contains($pair,'.5'),'Steep example lost midpoint');
        else practiceCheck($row['m']===0 && $row['b']>0 && str_starts_with($row['equation'],'y = +'),'Changed horizontal form');
    }
    if ($i) {
        foreach (['(0,-2) and (2,3)','(0,-2) and (2,3.50)','(0,-2) and (1,0.75)','(0,-2) and (2,-3.5)'] as $wrong)
            practiceCheck(!stemStudioPracticeLineReference($wrong,$family),'Malformed half-point key');
    }
}
echo "$checks native practice checks passed\n";
