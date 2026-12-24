<?php
// Grade with the native scorer. The local image fixture stands in for the rendered PNG.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$imasroot='';
$count=0;
foreach (['C','F'] as $unit) {
    $drawing=['labels'=>[['text'=>'°'.$unit]],'scales'=>[['id'=>'worksheetThermometer','minor'=>1,'level'=>-23]]];
    $q=['type'=>'number','title'=>'Reading','worksheetImport'=>true,'approved'=>true,'number'=>'-23',
        'prompt'=>"Write the temperature shown on each thermometer.\n___ °$unit",'points'=>2,
        'diagram'=>['id'=>'block-diagram','alt'=>'A liquid thermometer','source'=>'geometry-diagram',
            'params'=>['diagram'=>json_encode($drawing)]]];
    foreach (['','deg'.$unit] as $units) {
        $compiled=stemStudioCompileQuestion(['units'=>$units]+$q,true);
        $student=stemStudioRender($DBH,$compiled,7,true,false);
        if (!empty($student['errors']) || isset($student['jsparams']['ans']) ||
            preg_match('/-23|worksheetThermometer|scales/',$student['html'])) throw new Exception('Reading or metadata leaked');
        ++$count;
        foreach ([-23,-22,23] as $answer) {
            $_POST=['qn0'=>trim("$answer $units")];
            $scored=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
            if (!empty($scored['errors']) || (float)$scored['raw'][0]!==($answer===-23?1.0:0.0))
                throw new Exception('Unexpected score '.json_encode([$answer,$units,$scored['raw']]));
            ++$count;
        }
        $_POST=[];
    }
    // Adjacent ticks on a fine scale can fall inside the ordinary relative tolerance.
    foreach ([-90.1,90.1,0] as $level) {
        $fine=$q;
        $fine['number']=(string)$level;
        $scale=$drawing;
        $scale['scales'][0]['minor']=0.1;
        $scale['scales'][0]['level']=$level;
        $fine['diagram']['params']['diagram']=json_encode($scale);
        foreach (['','deg'.$unit] as $units) {
            foreach (['','0','0.11'] as $tolerance) {
                $compiled=stemStudioCompileQuestion(['units'=>$units,'tolerance'=>$tolerance]+$fine,true);
                foreach ([-2,-1,0,1,2] as $offset) {
                    $reading=number_format($level+$offset/10,2,'.','');
                    $_POST=['qn0'=>trim("$reading $units")];
                    $score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0);
                    $expected=abs($offset)<=($tolerance==='0.11'?1:0);
                    if (!empty($score['errors']) || (float)$score['raw'][0]!==($expected?1.0:0.0))
                        throw new Exception('Tick score '.json_encode([$level,$reading,$units,$tolerance,$score['raw']]));
                    ++$count;
                }
                $_POST=[];
            }
        }
    }
    foreach ([['worksheetImport'=>false],['prompt'=>'Convert to kelvin.'],['diagram'=>null]] as $diff) {
        $ordinary=stemStudioCompileQuestion($diff+$q,true);
        // Hand-written questions keep the engine default. An imported
        // reading that is not a fine scale is exact, with no allowance.
        if (array_key_exists('worksheetImport',$diff) ? str_contains($ordinary['control'],'$abstolerance')
            : !preg_match('/^\$abstolerance = 0$/m',$ordinary['control'])) throw new Exception('Changed an unrelated tolerance');
        ++$count;
    }
    $bad=$q['diagram'];
    $bad['params']['diagram']=str_replace('°'.$unit,'°K',json_encode($drawing,JSON_UNESCAPED_UNICODE));
    foreach ([['number'=>'23'],['variants'=>'1,-23'],['units'=>$unit],['units'=>'degK'],['diagram'=>$bad]] as $diff) {
        try { stemStudioCompileQuestion($diff+$q,true); }
        catch (InvalidArgumentException $e) { ++$count;continue; }
        throw new Exception('Mismatch accepted '.json_encode($diff));
    }
    stemStudioCheckThermometer(['prompt'=>'Convert the reading to another unit.','number'=>'1']+$q);
    ++$count;
}
echo "$count thermometer checks passed\n";
