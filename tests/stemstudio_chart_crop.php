<?php
// Run with GD in a disposable Studio image store. The two scripted passes
// always accept the crop, even when the chart is elsewhere on the page.
if (PHP_SAPI!=='cli') exit(2);
function stemStudioText($s,$length,$required=false) {return $s;}
require_once __DIR__.'/../includes/stemstudioconversion.php';

$tests=0;
function cropCheck(bool $ok,string $what): void {
    global $tests;
    ++$tests;
    if (!$ok) throw new LogicException($what);
}
function blankChartPage(int $w,int $h,int $color=0xffffff): GdImage {
    $page=imagecreatetruecolor($w,$h);
    imagefill($page,0,0,$color);
    return $page;
}
function chartCard(string $prompt,array $rect=[0,0,1000,1000],string $kind='value'): array {
    return ['worksheetImport'=>true,'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)],
        'verified'=>false,'answerVerified'=>false,'type'=>'essay','prompt'=>$prompt,
        'diagram'=>['id'=>'studio-'.str_repeat('a',64)],
        'responseLayout'=>['owner'=>0,'figureBox'=>$rect,'fields'=>[['kind'=>$kind,'box'=>[]]]]];
}
function stemStudioModel($prompt,$input,$role,$schema,$images) {
    global $calls,$boxes;
    $calls[]=$role;
    $rows=[];
    foreach ($boxes as $i=>$box) {
        if (isset($input['page'])) {
            $rows[]=['index'=>$i,'label'=>(string)($i+1),'directions'=>'','kind'=>'line-graph','box'=>$box,
                'settings'=>'','parts'=>[],'owner'=>0,'responses'=>[['kind'=>'value','box'=>[]]],
                'credit'=>['total'=>'','parts'=>[]],'prompt'=>'Use the graph to find the highest speed.'];
        } else {
            cropCheck(isset($input['cards'][$i]) && $input['cards'][$i]['figureBox']===$box,'Wrong audit image');
            $rows[]=['index'=>$i,'clean'=>true,'supported'=>true,'matches'=>true,'responseCount'=>1,
                'evidence'=>'I checked the graph and confirm that all plotted speeds are visible.',
                'credit'=>['total'=>'','parts'=>[]]];
        }
    }
    return ['results'=>$rows];
}

$prompt='Use the graph to find the highest speed.';
$valid=chartCard($prompt);
$blank=blankChartPage(320,180);
foreach (['Use the chart to read the current at 4 s.', 'From the table, give the maximum force.',
    'What value does the plot show for the amplitude?', $prompt] as $text) {
    $questions=[chartCard($text)];
    stemStudioReviewChartCrops($questions,$blank);
    cropCheck(!isset($questions[0]['sourceCheck']) && !empty($questions[0]['sourceWarning'])
        && !$questions[0]['verified'] && !$questions[0]['answerVerified'],'Blank chart received a source check');
}
$other=[
    chartCard('Use the picture to count the shaded circles.'),
    chartCard('Use the graph to explain the trend.',kind:'written'),
    chartCard('Draw the graph of y = x + 2.',kind:'drawing'),
    chartCard("Fruit | Mass\nApple | 2\nPear | 3\nUse the table to find the mass for Pear."),
    ['approved'=>true]+$valid, ['verified'=>true]+$valid, ['answerSeal'=>'prior']+$valid,
    ['worksheetImport'=>false]+$valid, ['qid'=>17]+$valid, ['diagram'=>['id'=>'waves']]+$valid,
    ['sourceCheck'=>null]+$valid,
];
$before=$other;
stemStudioReviewChartCrops($other,$blank);
foreach ($other as $i=>$card) cropCheck($before[$i]===$card,'Changed an unrelated or reviewed question '.$i);

foreach ([0xffffff,0x111111,0xACD7C8] as $paper) {
    foreach (['empty','line','block','outline','isolated','spot','pair'] as $shape) {
        $page=blankChartPage(480,360,$paper);
        $ink=$paper===0x111111?0xffffff:0x253746;
        match ($shape) {
            'empty'=>null,
            'line'=>imageline($page,40,22,419,22,$ink),
            'block'=>imagefilledrectangle($page,10,10,200,80,$ink),
            'outline'=>imagerectangle($page,21,15,200,301,$ink),
            'spot'=>imagefilledellipse($page,120,85,92,72,$ink),
            'pair'=>imagefilledellipse($page,75,76,55,46,$ink) && imagefilledellipse($page,282,96,70,73,$ink),
            'isolated'=>array_map(fn($n)=>imagesetpixel($page,64*$n,22*$n,$ink),range(1,5))
        };
        $questions=[$valid];
        stemStudioReviewChartCrops($questions,$page);
        cropCheck(!isset($questions[0]['sourceCheck']),$shape.' on '.$paper.' held');
    }
}
$charts='bar-chart boltzmann-distribution bond-energy-curve box-plot buffer-curves chi-square-table climate-graph '.
    'cost-curves derivative-graphs discrete-distribution dot-plot energy-bar-chart enzyme-kinetics equilibrium-graphs '.
    'frequency-table gas-law-graphs half-life-graph heating-cooling-curve histogram motion-graphs normal-curve periodic-table '.
    'pie-chart population-pyramid rc-curve reaction-rate-graph residual-plot sampling-distribution scatterplot '.
    'solubility-curves table-of-values titration-curve trace-table two-way-table';
foreach (explode(' ',$charts) as $name) {
    $page=imagecreatefrompng(__DIR__.'/../img/studio/'.$name.'.png');
    foreach ([0,144] as $scale) {
        if ($scale) {
            $ratio=$scale/max(imagesx($page),imagesy($page));
            $page=imagescale($page,(int)round(imagesx($page)*$ratio),(int)round(imagesy($page)*$ratio));
        }
        $questions=[$valid];
        stemStudioReviewChartCrops($questions,$page);
        cropCheck($questions===[$valid],$name.' at '.$scale.' incorrectly held');
    }
}

// The second and third tasks use the same complete graph. A real picture
// elsewhere on the same page cannot rescue the unrelated solid object.
$page=blankChartPage(800,350);
imagefilledellipse($page,140,111,205,83,0xc46213);
imageline($page,452,24,452,295,0);
imageline($page,452,295,789,295,0);
foreach ([1,2,3,4,5] as $n) {
    imagestring($page,4,427,287-$n*50,(string)$n,0);
    imageline($page,444,295-$n*50,459,295-$n*50,0);
    imagefilledrectangle($page,465+54*($n-1),295-$n*50,499+54*($n-1),295,0x416cb3);
    imagestring($page,4,472+54*($n-1),302,(string)$n,0);
}
$boxes=[[10,20,490,950],[510,20,995,950],[510,20,995,950]];
$calls=[];
$CFG['GEN']=['stem_worksheet_cheaper_key_file'=>'unused','stem_worksheet_sonnet'=>true];
StemStudioWorksheetModels::$active=true;
StemStudioWorksheetModels::$reviewsLeft=2;
$path=tempnam(sys_get_temp_dir(),'chart');
try {
    imagepng($page,$path);
    $draft=stemStudioInventoryPage($path,1,'Three questions');
} finally {
    unlink($path);
}
cropCheck($calls===['hint','review'] && count($draft['questions']??[])===3,'Inventory passes');
[$unrelated,$one,$two]=$draft['questions'];
cropCheck(!empty($unrelated['sourceWarning']) && !isset($unrelated['sourceCheck']),'Affirmative review overrode a bad crop');
cropCheck(isset($one['sourceCheck'],$two['sourceCheck']) && $one['diagram']['id']===$two['diagram']['id'],
    'Shared graph flagged');
cropCheck($one['diagram']['id']!==$unrelated['diagram']['id'],'Crops confused');

// Stop at the resampling budget. Already inspected charts may still reuse
// their result. Further uninspected charts go to a teacher.
$big=imagescale($page,2000,1200);
$batch=[];
for ($i=0;$i<10;++$i) $batch[]=chartCard($prompt,[$i,0,1000,1000]);
$batch[]=$batch[0];
stemStudioReviewChartCrops($batch,$big);
cropCheck(isset($batch[0]['sourceCheck']) && !isset($batch[9]['sourceCheck']) && $batch[10]===$batch[0],
    'Work limit or repeat crop lost');
echo "$tests checks for chart evidence, isolation and shared artwork passed.\n";
