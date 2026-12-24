<?php
// Local verSHion rendering only. Keep even the re-encoded question images in
// a disposable directory. No worksheet reader, model, database or network.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
$dir=sys_get_temp_dir().'/studio-trace-original-'.bin2hex(random_bytes(10));
if (!mkdir($dir,0700)) throw new RuntimeException('Could not create fixture.');
register_shutdown_function(static function() use ($dir) {
    $walk=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($walk as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($dir);
});
mkdir("$dir/media",0700);
mkdir("$dir/assessment/qimages",0700,true);
mkdir("$dir/includes/vendor/vershion",0700,true);
symlink("$root/img","$dir/img");
symlink("$root/assessment/libs","$dir/assessment/libs");
symlink("$root/assess2","$dir/assess2");
copy("$root/includes/vendor/vershion/worksheet-package.php","$dir/includes/vendor/vershion/worksheet-package.php");
foreach (glob("$root/includes/*.php") as $file) {
    $name=basename($file);
    $to="$dir/includes/$name";
    if ($name==='stemstudioconversion.php') {
        $code=file_get_contents($file);
        if ($engine=getenv('VERSHION_BIN')) {
            $code=str_replace("'/opt/vershion/vershion'",var_export($engine,true),$code);
        }
        file_put_contents($to,$code);
    } elseif (in_array($name,['stemstudioworksheet.php','stemstudioauthor.php','stemstudiofigures.php','stemstudioverify.php'],true)) {
        copy($file,$to);
    } else symlink($file,$to);
}
require_once "$dir/includes/sanitize.php";
require_once "$dir/includes/stemstudio.php";
require_once "$dir/includes/stemstudioconversion.php";
require_once "$dir/includes/worksheetlinegraph.php";
$imasroot='';
$checks=0;
function originalCheck(bool $ok,string $why): void {
    global $checks;
    if (!$ok) throw new RuntimeException($why);
    ++$checks;
}
function originalMedia(GdImage $image): array {
    global $dir;
    ob_start();
    imagewebp($image,null,IMG_WEBP_LOSSLESS);
    $bytes=ob_get_clean();
    $file='media/'.hash('sha256',$bytes).'.webp';
    file_put_contents("$dir/$file",$bytes);
    return ['file'=>$file,'width'=>imagesx($image),'height'=>imagesy($image)];
}
$page=imagecreatetruecolor(300,190);
imagefill($page,0,0,0xffffff);
imagestring($page,5,4,1,'Private page heading',0x121212);
imageline($page,31,109,89,51,0x193f91);
imageline($page,89,51,143,51,0x193f91);
imagestring($page,5,164,44,'Unrelated',0x222222);
$piece=static fn(int $x)=>imagecrop($page,['x'=>$x,'y'=>32,'width'=>120,'height'=>80]);
$original=originalMedia($piece(28));
$unrelated=originalMedia($piece(153));
$source=['page'=>originalMedia($page),'rect'=>[28,32,148,112],'crop'=>$original['file']];
$axis=['min'=>0,'max'=>2,'step'=>1,'divisions'=>1];
$spec=stemStudioInventoryLineGraph(['x'=>['label'=>'Column']+$axis,'y'=>['label'=>'Row']+$axis,
    'markers'=>false,'grid'=>false,'points'=>[['x'=>0,'y'=>0],['x'=>1,'y'=>2],['x'=>2,'y'=>2]]]);
$picture=originalMedia(imagecreatefromstring(stemStudioRenderPng($spec)));
$qid='00af001ca57140';
$second='00bf001ca57140';
$q=['id'=>$qid,'stem'=>'Describe the graph.','kind'=>['Short'=>['sample'=>'']],
    'points'=>3,'figure'=>$spec,'image'=>$picture];
$item=['index'=>0,'question_index'=>0,'figure'=>'attached','figure_source'=>['origin'=>'question','path'=>'/figure'],
    'status'=>'saved','label'=>'1','figure_review'=>[]];
$trace=['pages'=>[['page'=>1,'questions'=>[$q],'items'=>[$item],'warnings'=>[]]]];
$read=static fn($t)=>stemStudioConvertTrace($dir,$t,'Practice')['questions'];
$base=$read($trace)[0];
originalCheck(isset($base['diagram']['source']) && !isset($base['diagram']['originalCrop']),'Older trace changed');
$before=glob("$dir/assessment/qimages/*");
$write=static function(array $originals,array $sources) use ($dir): void {
    file_put_contents("$dir/originals.json",json_encode($originals,JSON_THROW_ON_ERROR));
    file_put_contents("$dir/crop_sources.json",json_encode($sources,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
};
$absent=static function(array $t,string $why) use ($dir,$qid,$before) {
    $refs=stemStudioTraceOriginals($dir,$t);
    $cache=[];
    originalCheck(!isset($refs[$qid]) || stemStudioTraceOriginal($dir,$refs[$qid],$cache)===null,$why);
    originalCheck(glob("$dir/assessment/qimages/*")===$before,'An unused image was saved');
};
$write([$qid=>$original],[$qid=>$source]);
foreach (['duplicate owner','duplicate question','different part','unresolved','missing owner','static image',
    'coerced index','wrong slot','replacement','page as drawing'] as $bad) {
    $t=$trace;
    $p=&$t['pages'][0];
    switch ($bad) {
        case 'duplicate owner': $p['items'][]=$item; break;
        case 'duplicate question': $t['pages'][]=['page'=>2]+$p; break;
        case 'different part': $p['items'][0]['figure_source']['origin']='multipart_part'; break;
        case 'unresolved': $p['items'][0]['figure_review'][]='Check ownership'; break;
        case 'missing owner': $p['items']=[]; break;
        case 'static image': unset($p['questions'][0]['figure']); break;
        case 'coerced index': $p['items'][]=['question_index'=>'0']+$item; break;
        case 'wrong slot': $p['items'][0]['figure_source']['path']='/parts/0/figure'; break;
        case 'replacement': $p['questions'][0]['recoveredCrop']=true; break;
        case 'page as drawing': $p['questions'][0]['image']=$source['page']; break;
    }
    unset($p);
    $absent($t,$bad);
}
$whole=['page'=>$source['page'],'crop'=>$source['page']['file'],'rect'=>[0,0,300,190]];
foreach ([
    [$original,['crop'=>$unrelated['file']]+$source],
    [$unrelated,['crop'=>$unrelated['file']]+$source],
    [$original,['rect'=>[153,32,273,112]]+$source],
    [$original,['rect'=>[28,32,148,111]]+$source],
    [$original,['rect'=>[28,32,148,'112']]+$source],
    [['width'=>false]+$original,$source],
    [$source['page'],$whole],
    [$picture,['crop'=>$picture['file']]+$source],
    [['file'=>'media/../other.webp']+$original,['crop'=>'media/../other.webp']+$source],
    [$original,['page'=>['file'=>'../page.webp']+$source['page']]+$source]
] as $i=>[$o,$s]) {
    $write([$qid=>$o],[$qid=>$s]);
    $absent($trace,"Incorrect media or rectangle $i");
}
$write([$qid=>$original],[$qid=>$source]);
$originalPath="$dir/".$original['file'];
rename($originalPath,"$dir/outside.webp");
symlink("$dir/outside.webp",$originalPath);
$absent($trace,'Linked media file');
unlink($originalPath);
copy("$dir/".$unrelated['file'],$originalPath);
$absent($trace,'Filename does not match content');
rename("$dir/outside.webp",$originalPath);
rename("$dir/originals.json","$dir/other.json");
symlink("$dir/other.json","$dir/originals.json");
$absent($trace,'Linked side table');
unlink("$dir/originals.json");
$entry=json_encode($qid).':'.json_encode($original);
foreach (['{bad','{'.$entry.','.$entry.'}',str_repeat(' ',524289)] as $bad) {
    file_put_contents("$dir/originals.json",$bad);
    $absent($trace,'Broken, repeated or oversized side table');
}
$write([$qid=>$original,$second=>$original,'unused'=>$unrelated],
    [$qid=>$source,$second=>$source,'unused'=>['crop'=>$unrelated['file'],'rect'=>[153,32,273,112]]+$source]);
// A failed render is still a static image. A duplicated picture on two
// levels of a question is not proof of which slot owned the original.
$links=stemStudioTraceOriginals($dir,$trace);
foreach ([
    ['figure'=>['id'=>'missing-generator','params'=>[]]]+$q,
    ['kind'=>['Multipart'=>['parts'=>[['image'=>$picture,'stem'=>'Part','kind'=>$q['kind']]]]]]+$q
] as $test) {
    $notes=$cache=[];
    $figure=stemStudioTraceFigures($dir,$test,'Synthetic',$notes,$links[$qid],$cache);
    originalCheck(!isset($figure['originalCrop']) && !$cache,'A failed or ambiguous render retained a private image');
}
$before=glob("$dir/assessment/qimages/*");
$trace['pages'][0]['questions'][]=['id'=>$second]+$q;
$trace['pages'][0]['items'][]=['index'=>1,'question_index'=>1,'label'=>'2']+$item;
$pair=$read($trace);
$crop=$pair[0]['diagram']['originalCrop']??null;
originalCheck($crop && array_keys($crop)===['id','alt'] && $crop['id']!==$base['diagram']['id'] &&
    $pair[1]['diagram']['originalCrop']===$crop,'Two related questions must preserve the same original');
originalCheck(count(glob("$dir/assessment/qimages/*"))===count($before)+1,'Saved a page or an unused crop');
$kept=imagecreatefrompng($dir.stemStudioFigurePath($crop['id']));
originalCheck(imagesx($kept)===120 && imagesy($kept)===80 && imagecolorat($kept,3,77)===0x193f91,'Wrong original pixels');
$copy=$pair[0];
unset($copy['diagram']['originalCrop']);
originalCheck($copy===$base,'An answer, warning, point value or verification state changed');
$saved=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>$pair]),true));
originalCheck($saved['questions'][0]['diagram']['originalCrop']===$crop,'Original lost on save and reopen');
$compiled=stemStudioCompileQuestion(['approved'=>true]+$saved['questions'][0],true);
$DBH=new PDO('sqlite::memory:');
$myrights=40;
$_SESSION=['graphdisp'=>1,'mathdisp'=>9,'userprefs'=>['graphdisp'=>1,'drawentry'=>1]];
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$view=stemStudioRender($DBH,$compiled,7,true,false);
originalCheck(empty($view['errors']) && str_contains($view['html'],$base['diagram']['id']),'The student image failed');
$public=json_encode([$compiled,$view],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
originalCheck(str_contains($public,$base['diagram']['id']) && !str_contains($public,$crop['id']) &&
    !str_contains($public,'originalCrop') && !str_contains($public,'media/') && !str_contains($public,$qid),
    'Student output exposed the original, a local filename, or a trace identifier');
echo "$checks trace original checks passed\n";
