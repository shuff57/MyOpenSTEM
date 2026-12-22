<?php
// Same CLI context as the benchmark worker. No provider, site config or files.
if (PHP_SAPI!=='cli') exit(2);
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/sanitize.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/stemstudio_first_native.php';
$imasroot='';
$myrights=40;
$CFG['GEN']['filesigsecret']=[random_bytes(32)];
$DBH=new PDO('sqlite::memory:');
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$source=['worksheetImport'=>true,'points'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>str_repeat('a',64)]];
$arithmetic=['type'=>'number','prompt'=>'Calculate. 1000 + 1000','number'=>'2000','tolerance'=>'0']+$source;
$expression=['type'=>'numfunc','prompt'=>'Expand (x + 3)^2','variables'=>'x','expression'=>'x^2+6x+9']+$source;
$draft=stemStudioNormalizeDraft(['title'=>'Private fixture','questions'=>[
    $arithmetic,['prompt'=>$expression['prompt'].'. Combine like terms and use powers.']+$expression,
    $expression,['number'=>'2001']+$arithmetic,['points'=>0]+$arithmetic,
    ['type'=>'multipart','prompt'=>'Answer both.','parts'=>[
        ['points'=>0.5]+$arithmetic,$expression,
    ]]+$source,
]]);
$json=json_encode($draft,JSON_THROW_ON_ERROR);
$digest=hash('sha256',$json);
$proof=stemStudioFirstNative($DBH,stemStudioNormalizeDraft(json_decode($json,true,80,JSON_THROW_ON_ERROR)),$digest);
$success=['status'=>'ready','seeds'=>[7,99,4242],'points'=>1,'scoredParts'=>1];
if ($proof!==['version'=>1,'draft'=>$digest,'outputs'=>[
    $success,$success,['status'=>'held'],['status'=>'held'],['status'=>'failed'],['status'=>'failed'],
]])
    throw new RuntimeException('Native benchmark checks lost a verdict or retained private information.');
if (json_encode($draft,JSON_THROW_ON_ERROR)!==$json)
    throw new RuntimeException('The benchmark changed the original draft.');
echo "Native first-upload reports matched local arithmetic, expressions, holds and invalid points.\n";
