<?php
// Used only by stemstudio_score_visibility_v2.py. One synthetic SQLite class
// per policy, real student and teacher endpoints in separate CLI processes.
if (PHP_SAPI!=='cli' || !in_array($argv[1]??null,['none','never','','total','at_end','during'],true)
    || !in_array($argv[2]??null,['2','10'],true) || !in_array($argv[3]??null,['manual','after_take'],true)) exit(2);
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
$DBH->prepare("UPDATE imas_assessments SET submitby='by_assessment',showscores=?,showwork=?,scoresingb=?")
    ->execute(array_slice($argv,1));
$DBH->exec('UPDATE imas_questions SET showwork=-1');
while (($line=fgets(STDIN))!==false) {
    [$actor,$endpoint,$query,$data]=json_decode($line,true,32,JSON_THROW_ON_ERROR);
    if ($actor===80 && in_array($endpoint,['hold','release'],true)) {
        $marks=['scores'=>json_encode(['0-0-0-0'=>.5,'0-1-0-0'=>1]),'feedback'=>'{}',
            'releasescore'=>$endpoint==='release'?1:0];
        $response=gradebookRequest('gbsave',80,200,$marks);
    } else {
        $allowed=$actor===80?['gbloadassess']:['loadassess','startassess','scorequestion','savework','autosave','getscores','gbloadassess'];
        if (!in_array($actor,[80,200],true) || !in_array($endpoint,$allowed,true)
            || ($query['cid']??'')!=='3' || ($query['aid']??'')!=='44') exit(2);
        // jQuery serializes work as work[0], work[1] or work[gen].
        if ($endpoint==='savework') parse_str(http_build_query($data),$data);
        $response=json_decode(gradebookWire($endpoint,$actor,$query,$data),false,64,JSON_THROW_ON_ERROR);
    }
    echo json_encode($response,JSON_THROW_ON_ERROR),"\n";
    fflush(STDOUT);
}
