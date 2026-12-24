<?php
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$CFG['GEN']['filesigsecret']=random_bytes(32);

function headingCheck(bool $ok,string $message): void {
    if (!$ok) throw new LogicException($message);
}

$base=['type'=>'number','worksheetImport'=>true,'approved'=>true,'numericPractice'=>true,'points'=>1,'tolerance'=>'0'];
$cases=[
    ["Integers: S14\r\n\r\n",'Directions: Solve each equation for q.', '\(14 = q + 6\)', '\(q = ___\)',8],
    ["One‑Step Equations — Addition & Subtraction: A203\n",'Solve for n. Add or subtract both sides.',
        '\(n − (−7) = 13\)', '\(n = [blank]\)',6],
    ["**1-Step Equations with Integers: B28**\n",'Find the unknown variable. Check by substitution.',
        '\(t + 28 = 28\)', 't = ____',0],
    ["Integer Addition and Subtraction — S15\n",'Find the difference.', '(−15) − (−6) =', '___',-9],
    ["One-Step Equations | Addition and Subtraction\n",'Solve for a.', '\(a + 12 = 17\)', '\(a = ___\)',5],
    ["One-Step Equations | Addition and Subtraction\nIntegers: S2\n",'Solve each equation.',
        '\(r − 2 = 12\)', '\(r = [blank]\)',14],
    ["Integers: S2\nOne-Step Equations | Addition and Subtraction\n",'Solve each equation.',
        '\(18 = s + 2\)', '\(s = ___\)',16],
    ['', 'Solve the given equations.', '\(k + 15 = 23\)', '\(k =\) [blank]',8],
];
foreach ($cases as [$heading,$direction,$equation,$line,$expected]) {
    $prompt=$heading.$direction."\n\n".$equation."\n".$line;
    $item=$base+['prompt'=>$prompt,'number'=>(string)$expected];
    $family=stemStudioNumericFamily($item);
    headingCheck($family!==null && $family['count']>1 && $family['examples'][0]===$prompt,$prompt);
    headingCheck(str_starts_with($family['prompt'],$heading.$direction."\n\n"), 'Changed heading or directions');
    headingCheck(str_ends_with($family['prompt'],"\n".$line),'Changed printed answer line');
    $compiled=stemStudioCompileQuestion($item,true);
    headingCheck(($compiled['isrand']??null)===1 && substr_count($compiled['text'],'$answerbox')===1,'Expected one randomized input');
    $native=html_entity_decode($compiled['text'],ENT_QUOTES,'UTF-8');
    headingCheck(!str_contains($native,'___') && !str_contains($native,'[blank]'),'Printed marker remained in the compiler output');
    if (preg_match('/([a-z]) =/',$line,$label)) {
        headingCheck((bool)preg_match('/'.preg_quote($label[0],'/').'[^<]*<span>\$answerbox<\/span>/',$native),
            'Answer box moved away from its variable');
    }
    foreach (explode("\n",$family['variants']) as $index=>$row) {
        [$operand,$key]=explode(',',$row);
        $variant=$compiled;
        $selector='$pick = rand(0,'.($family['count']-1).')';
        $variant['control']=str_replace($selector,'$pick = '.$index,$variant['control'],$count);
        headingCheck($count===1,'Expected one version selector');
        $render=stemStudioRender($DBH,$variant,7,true,false);
        $html=html_entity_decode($render['html'],ENT_QUOTES,'UTF-8');
        $expectedPrompt=str_replace('{{value}}',$operand,$family['prompt']);
        $versionEquation=explode("\n",substr($expectedPrompt,strlen($heading.$direction."\n\n")))[0];
        $atDirection=strpos($html,$direction);
        $atEquation=strpos($html,$versionEquation,$atDirection===false?0:$atDirection+strlen($direction));
        headingCheck($atDirection!==false && $atEquation!==false,'Directions or equation changed order or typography');
        if ($heading!=='') {
            $afterHeading=0;
            foreach (preg_split('/\R+/',trim($heading)) as $headingLine) {
                $atHeading=strpos($html,$headingLine,$afterHeading);
                headingCheck($atHeading!==false && $atHeading<$atDirection,'Sheet title or code changed');
                $afterHeading=$atHeading+strlen($headingLine);
            }
        }
        foreach ([[$key,1],[(string)((int)$key+1),0],['',0]] as [$response,$credit]) {
            $_POST=['qn0'=>$response];
            $scored=stemStudioStandalone($DBH,$variant,7,true)->scoreQuestion(0);
            headingCheck(empty($scored['errors']) && (float)$scored['raw'][0]===(float)$credit,'Wrong version score');
        }
        $_POST=[];
    }
    headingCheck($item['prompt']===$prompt && $item['number']===(string)$expected,'Changed source draft');
}

$heading="One-Step Equations: Addition and Subtraction — A16\n";
foreach ([
    "Solve each equation.\n\\(x + 6 = 14\\)\n\\(y = ___\\)",
    "Solve for y.\n\\(x + 6 = 14\\)\n\\(x = [blank]\\)",
    "Solve each equation. Show your work.\n\\(x + 6 = 14\\)\n\\(x = ___\\)",
    "Solve each equation.\n\\(x + 6 = 14\\)\n\\(x = ___\\) cm",
    "Solve each equation.\n\\(x + 6 = 14\\)\n\\(x = ___\\)\nThen solve y − 5 = 3.",
    "Solve each equation.\n\\(x + 6 = 14\\)\n\\(x = ___",
    "Solve each equation.\n\\(x + 6 = 14\\)\n\\(x = ___ [blank]\\)",
    "Solve each equation. Divide or multiply both sides.\n\\(x + 6 = 14\\)\n\\(x = ___\\)",
] as $task) {
    headingCheck(stemStudioNumericFamily($base+['prompt'=>$heading.$task,'number'=>'8'])===null,'Accepted '.$task);
}
$task="Solve each equation.\n\\(x + 6 = 14\\)\n\\(x = ___\\)";
headingCheck(stemStudioNumericFamily($base+['prompt'=>$heading.$task,'number'=>'9'])===null,'Accepted a mismatched key');
headingCheck(stemStudioNumericFamily($base+['prompt'=>$heading.$task,'number'=>'8','units'=>'cm'])===null,'Accepted units');
headingCheck(stemStudioNumericFamily($base+['prompt'=>"Integers: A16 and show your work\n".$task,'number'=>'8'])===null,
    'Accepted a task hidden in the title');
echo "Practice headings, source text, native variants and scoring passed.\n";
