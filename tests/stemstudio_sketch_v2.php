<?php
// JSON-lines bridge for stemstudio_sketch_v2.py. One isolated class, one
// synthetic learner, a fresh real V2 endpoint process for each browser request.
if (PHP_SAPI!=='cli' || !in_array($argv[1]??'', ['by_assessment','by_question','timed'],true)) exit(2);
define('GRADEBOOK_FIXTURE_ITEMS',[
    ['type'=>'essay','prompt'=>'Sketch an outline.','points'=>2,'sketch'=>['mode'=>'freehand'],
        'rubric'=>'Private outline criterion | 2'],
    ['type'=>'multipart','prompt'=>'Draw and count.','points'=>4,'parts'=>[
        ['type'=>'essay','prompt'=>'Draw a line.','points'=>3,
            'sketch'=>['mode'=>'line','xmin'=>-4,'xmax'=>4,'ymin'=>-4,'ymax'=>4],
            'rubric'=>'Private line criterion | 3'],
        ['type'=>'number','prompt'=>'Count.','number'=>'2','points'=>1],
    ]],
]);
require __DIR__.'/stemstudio_gradebook.php';
// Use the current V2 "No scores at all" setting from addassessment2form.
$timed=$argv[1]==='timed';
$DBH->prepare("UPDATE imas_assessments SET submitby=?,timelimit=?,showscores='none'")
    ->execute([$timed?'by_assessment':$argv[1],$timed?20:0]);
while (($line=fgets(STDIN))!==false) {
    [$endpoint,$query,$data]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if ($endpoint==='review') {
        // Never route a browser request to a teacher action.
        $response=[gradebookRequest('gbloadquestionver',80,200,[],0),
            gradebookRequest('gbloadquestionver',80,200,[],1)];
    } else {
        if (!in_array($endpoint,['loadassess','startassess','autosave','scorequestion','getscores'],true)
            || ($query['aid']??'')!=='44' || ($query['cid']??'')!=='3') exit(2);
        $response=json_decode(gradebookWire($endpoint,200,$query,$data),false,64,JSON_THROW_ON_ERROR);
    }
    echo json_encode($response,JSON_THROW_ON_ERROR),"\n";
    fflush(STDOUT);
}
