<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudiofigurereview.php';
require_once __DIR__.'/../includes/stemstudiousage.php';
function checkReview($test) {
    if (!$test) throw new RuntimeException('Failed at line '.debug_backtrace()[0]['line']);
}
$root = sys_get_temp_dir().'/review-'.bin2hex(random_bytes(8));
$meter = new StemStudioUsage($root,'test');
$id = basename($meter->path,'.jsonl');
$file = "$root/figure-reviews/$id.json";
try {
    $cost = file_get_contents($meter->path);
    $image = ['image'=>['file'=>'private.png']];
    $figure = $image+['figure'=>['id'=>'spring']];
    $page = ['page'=>4,'questions'=>[['stem'=>'Draw a graph.'],$figure],
        'figure_runs'=>[['question_index'=>1,'accepted'=>true]]];
    stemStudioLogFigureIssues($meter,['pages'=>[$page]]);
    checkReview(!file_exists($file));
    checkReview(stemStudioFigureIssues(['pages'=>[$page]],$root)[0]['reason']==='attachment');
    $page['items']=[['index'=>1,'question_index'=>1,'figure'=>'attached_needs_review']];
    checkReview(stemStudioFigureIssues(['pages'=>[$page]])[0]['reason']==='scope');
    $spec = ['id'=>'scatterplot','params'=>['axes_mode'=>'Manual','x_from'=>'0','x_to'=>'24']];
    checkReview(stemStudioInactiveAxes($spec));
    $correct = $spec;
    $correct['params']+=['xmin'=>0,'xmax'=>24];
    checkReview(!stemStudioInactiveAxes($correct));
    $correct['params']['axes_mode']='Automatic';
    unset($correct['params']['xmin']);
    checkReview(!stemStudioInactiveAxes($correct));
    $part = ['kind'=>['Mc'=>['answers'=>[$image]]]];
    $page['questions'] = [$image,$image,[],['stem'=>'See the graph below. private'],[],
        $image+['figure'=>$spec],['kind'=>['Multipart'=>['parts'=>[$part,$part]]]],$image];
    $page['items'] = [['index'=>6,'question_index'=>2,'figure'=>'attached'],
        ['index'=>10,'figure'=>'attached'],['index'=>11,'figure'=>'attached','status'=>'merged_into_previous_page']];
    $page['figure_runs'] = [
        ['question_index'=>0,'accepted'=>false,'spec'=>['id'=>'spring','params'=>['picture'=>'Before and after']],
            'error'=>'Check the original spring measurements and labels.','failure'=>['kind'=>'added_question_text']],
        ['question_index'=>1,'accepted'=>false,'failure'=>['kind'=>'comparison_rejected','generator'=>'geometry-diagram','detail'=>'private']],
        ['question_index'=>4,'accepted'=>false,'failure'=>['generator_registered'=>false,'generator'=>'private']],
        ['question_index'=>6,'choice'=>['part'=>0,'choice'=>0]]];
    stemStudioLogFigureIssues($meter,['pages'=>[$page]]);
    $rows = stemStudioReadFigureIssues($file);
    checkReview(array_column($rows,'reason')===['attachment','spring','mismatch','attachment','reference','unknown','axes','choice','choice','crop']);
    checkReview(array_column($rows,'part')===[1,2]);
    checkReview($rows[1]['generator']==='spring' && $rows[2]['generator']==='geometry-diagram' && $rows[3]['item']===7);
    checkReview(!str_contains(file_get_contents($file),'private'));
    checkReview(!stemStudioClassifyFigure($root,"../$id",1,'gap'));
    checkReview(!stemStudioClassifyFigure($root,$id,100,'gap'));
    checkReview(!stemStudioClassifyFigure($root,$id,1,'bogus'));
    checkReview(stemStudioClassifyFigure($root,$id,1,'template'));
    checkReview(stemStudioClassifyFigure($root,$id,2,'conversion'));
    $rows[1]['decision']='template';
    $rows[2]['decision']='conversion';
    checkReview(stemStudioReadFigureIssues($file)===$rows);
    checkReview(stemStudioClassifyFigure($root,$id,2,'open'));
    checkReview(stemStudioReadFigureIssues($file)[2]['decision']==='open');
    checkReview(file_get_contents($meter->path)===$cost);
    echo "Figure review checks passed\n";
} finally {
    if (file_exists($file)) unlink($file);
    if (is_dir(dirname($file))) rmdir(dirname($file));
    unlink($meter->path);
    rmdir($root);
}
checkReview(stemStudioFigureTriage('axes')!==stemStudioFigureTriage('unknown'));
checkReview(stemStudioFigureTriage('provider')!==stemStudioFigureTriage('scope'));
