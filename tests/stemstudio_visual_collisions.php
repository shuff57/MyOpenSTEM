<?php
// Synthetic source captions only. Run in CLI or pass --examples to reuse
// the cases in the JS parity test. No saved assessments or model calls.
if (PHP_SAPI!=='cli') exit(2);
$examples=[];
$add=static function(string $rows,string $label,bool $review,string $quantity='depth') use (&$examples): void {
    $prompt=$rows."\nFrom the chart, find the $quantity at $label.";
    $examples[]=[$prompt,$review];
};
$site="Site | Depth (m)\nNorth Bay | 7\nSouth Bay | 12";
$add($site,'North Bay',false);
$examples[]=[$site."\nFind the depth at North Bay using the chart.",false];
$examples[]=[$site."\nFind the depth at West Bay using the chart.",true];
$examples[]=[$site."\nFind the sum of the depths at North Bay and South Bay from the table.",false,'19'];
$examples[]=[$site."\nFind the sum of the depths at North Bay and East Bay from the table.",true];
$examples[]=["Region | Mass (g)\nR | 12\nS | 7\nUse the chart to find the sum of the masses at R and S.",false,'19'];
$add("Time [s] | Depth (m)\n1 | 3\n1.0 s | 4",'1',true);
foreach (['(unrecorded)','(before stirring)','(estimated)','[predicted]'] as $qualifier)
    $add(str_replace('(m)',$qualifier,$site),'North Bay',true);
foreach (['(cm)','(metres)','[m]'] as $qualifier)
    $add(str_replace('(m)',$qualifier,$site),'North Bay',false);
$add(str_replace('North Bay','North   Bay',$site),'North Bay',false);
foreach (["  ","\t","\u{00a0}","\u{2009}","\u{200b} "] as $space)
    $add(str_replace('South Bay',"North{$space}Bay",$site),'North Bay',true);
$add("Site | Water depth (m) | Water   depth (m)\nNorth Bay | 7 | 22\nSouth Bay | 12 | 24",'North Bay',true,'water depth');
$add("Site | Water depth (m) | Snow depth (m)\nNorth Bay | 7 | 22\nSouth Bay | 12 | 24",'North Bay',false,'water depth');
$add("Depth (ft) | Depth (m)\n3 | 7\n4 | 12",'3',true);
$add("Gas | Volume (mL)\nNO | 7\nNo | 12",'NO',false,'volume');
$add("Sample code | Depth (m)\n03 | 7\n3 | 12",'03',false);
$add("Sample (ID) | Depth (m)\n03 | 7\n3 | 12",'03',false);
$add("Site (code) | Depth (m)\n3M North | 7\n4V East | 12",'3M North',false);
$add("Site | Depth (m)\n\u{feff}North Bay | 7\nSouth Bay | 12",'North Bay',true);
$add("Elapsed time (s) | Probe depth (m)\n1 | 7\n2 | 12",'1 s',false,'probe depth');
$add("Time (s) | Depth (m)\n1 s | 7\n2 s | 12",'1 s',false);
$add("Time (s) | Depth (m)\n1.00000000000000001 | 7\n1 | 12",'1.00000000000000001 s',false);
$add("Time (s) | Depth (m)\n0.010 | 7\n1.01e-2 | 12",'0.010 s',false);
$add("Time (s) | Depth (m)\n0.010 | 7\n1.00e-2 | 12",'0.010 s',true);
$add("Time (s) | Depth (m)\n1 | 7\n1.0 | 12",'1 s',true);
foreach (['1.0','1 s','1.0s','01','+1','10e-1','1 h'] as $other)
    $add("Time (s) | Depth (m)\n1 | 7\n$other | 12",'1',true);
$add("Time (s) | Depth (m)\n−0 | 7\n0.00 s | 12",'−0 s',true);
$add("Time (s) | Depth (m)\n1 h | 7\n2 h | 12",'1 h',true);
$add("Time (s) | Depth (m)\n1.0 | 7\n2 | 12",'1 s',true); // No numeric alias without a literal row.
$add("Sample     Time (s)\nRed        7\nBlue       12",'Red',true,'time');
$add(str_replace('12','[   ]',$site),'North Bay',true);
if (in_array('--examples',$argv,true)) {echo json_encode($examples,JSON_THROW_ON_ERROR);exit;}

define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
$CFG['GEN']=['filesigsecret'=>[random_bytes(32)]];
$checks=0;
function collisionCheck(bool $ok,string $reason): void {
    global $checks,$prompt;
    if (!$ok) throw new LogicException($reason."\n".$prompt);
    ++$checks;
}
foreach ($examples as $example) {
    [$prompt,$review,$key]=$example+[2=>'7'];
    $q=['type'=>'number','number'=>$key,'prompt'=>$prompt,'points'=>1,'tolerance'=>'0','worksheetImport'=>true,
        'sourcePage'=>1,'sourceCheck'=>['version'=>1,'pageHash'=>hash('sha256',$prompt)],
        'responseLayout'=>['fields'=>[['kind'=>'value','box'=>[]]],'owner'=>0,'figureBox'=>[]]];
    $ref=$review?'local':null;
    collisionCheck(stemStudioPageReferenceKind($q)===$ref,'Wrong visible lookup');
    $break=strrpos($prompt,"\n");
    $data=substr($prompt,0,$break);
    $task=substr($prompt,$break+1);
    $multi=array_replace($q,['type'=>'multipart','prompt'=>$data,'parts'=>[['prompt'=>$task],['prompt'=>'Explain.']]]);
    collisionCheck(stemStudioPageReferenceKind($multi)===$ref,'Shared table lookup');
    if (str_contains($data,'|') && !preg_match('/\[\s*(?:blank\s*)?\]/iu',$data)) {
        $rows=array_map(fn($line)=>array_map('trim',explode('|',$line)),explode("\n",$data));
        $native=['type'=>'table','worksheetImport'=>true,'prompt'=>$task,'table'=>['rows'=>$rows]];
        collisionCheck(stemStudioPageReferenceKind($native)===$ref,'Native given row lookup');
    }
    // An independent key seal cannot supply missing visual ownership.
    stemStudioRecordCheck($q,'fields');
    collisionCheck(stemStudioSourceReady($q)===!$review && $q['verified']===!$review,'Wrong automatic release');
    try { $compiled=stemStudioCompileQuestion($q,true);$refused=false; }
    catch (InvalidArgumentException $e) { $refused=true; }
    collisionCheck($refused===$review,'Wrong compilation decision');
    if ($review) continue;
    $view=stemStudioRender($DBH,$compiled,7,true,false);
    collisionCheck(empty($view['errors']),'Render failure');
    $fold=static fn($s)=>trim(preg_replace('/\s+/u',' ',$s));
    foreach ([$view['html'],stemStudioWorksheetHtml($view['html'])] as $html) {
        $seen=[];
        foreach (stemStudioWorksheetDom($html)->getElementsByTagName('tr') as $row) {
            $cells=[];
            foreach ($row->childNodes as $cell) if ($cell instanceof DOMElement) $cells[]=$fold($cell->textContent);
            $seen[]=$cells;
        }
        collisionCheck($seen===array_map(fn($r)=>array_map($fold,$r),$rows),'Shown cells lost or moved');
    }
    foreach ([$key,'12',''] as $response) {
        $input=['qn0'=>$response];
        try { $_POST=$input;$score=stemStudioStandalone($DBH,$compiled,7,true)->scoreQuestion(0); }
        finally { $_POST=[]; }
        $trial=stemStudioTrial($DBH,$q,$input,true);
        $mark=(float)($response===$key);
        collisionCheck(empty($score['errors']) && $score['raw'][0]===$mark && $trial['parts'][0]['credit']===$mark,'Score mismatch');
    }
}
echo "$checks visible table lookup and native display checks passed.\n";
