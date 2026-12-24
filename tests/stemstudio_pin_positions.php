<?php
// Exercise real draft normalization, projection and scoring with no course or API.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$cases=[
    [[32,20],[32,20],true],
    [['32.000',20],['32.004','20.001'],true],
    [[' 32.0 ','2e1'],[32,20],true],
    [['-0.00',0],[0,0],true],
    [[100,100],[99.995,'100'],true],
    [[1.005,30],['1.01',30],true],
    [[1.0049,30],['1.005',30],false],
    [[32,20],[32.01,20],false],
    [[32,20],[32,'20.01'],false],
    [[32.0049,20],[32.005,20],false],
];
$fixture=[];
foreach ($cases as [$a,$b,$collision]) {
    $q=['type'=>'multipart','worksheetImport'=>true,'approved'=>true,'points'=>3,'prompt'=>'Read the figure.',
        'diagram'=>['id'=>'rectangle','alt'=>'Rectangle','allowPartialPins'=>true],
        'parts'=>[
            ['type'=>'number','points'=>1,'prompt'=>'Height','number'=>'4','pin'=>['x'=>$a[0],'y'=>$a[1]]],
            ['type'=>'number','points'=>1,'prompt'=>'Area','number'=>'20'],
            ['type'=>'string','points'=>1,'prompt'=>'Shape ___','blankanswer'=>'rectangle',
                'pin'=>['x'=>$b[0],'y'=>$b[1],'width'=>12]],
        ]];
    // A collision must leave the draft repairable and preserve the answer keys.
    $draft=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$q]]),true));
    if ($draft['questions'][0]['parts']!==$q['parts']) throw new RuntimeException('A pin or key changed on save');
    $fixture[]=[$q,$collision];
    try {
        $compiled=stemStudioCompileQuestion($draft['questions'][0],true);
    } catch (InvalidArgumentException $e) {
        if (!$collision || !str_contains($e->getMessage(),'parts 1 and 3')) throw $e;
        continue;
    }
    if ($collision) throw new RuntimeException('Two answer boxes occupy the same anchor');
    if (substr_count($compiled['text'],'studio-answer-pin')!==2)
        throw new RuntimeException('Distinct nearby positions were not retained');
    $_POST=['qn1000'=>'4','qn1001'=>'20','qn1002'=>'rectangle'];
    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
    if (!empty($score['errors']) || array_map('floatval',$score['raw'])!==[1.,1.,1.])
        throw new RuntimeException('The native part order changed');
}
echo ($argv[1]??'')==='--json' ? json_encode($fixture,JSON_THROW_ON_ERROR) :
    count($cases)." native pin positions, mixed layouts and scoring checks passed\n";
