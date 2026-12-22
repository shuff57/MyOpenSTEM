<?php
// Round-trip an offline browser's autosave through the native record and
// question engine. The record is in memory only, with no user or web session.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../assess2/AssessRecord.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';

$input=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$q=stemStudioCompileQuestion($input['item'],true);
$row=['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
    'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
    'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
$checkboxes=$input['item']['type']==='multans';
// AssessStandalone renders with assessment id zero. Generate the real
// shuffled choice map before accepting any browser checkbox indices.
if ($checkboxes) engineShow($row,7);
$record=new AssessRecord($DBH,new class {
    public function getSetting($key) { return $key==='id'?0:null; }
});
$record->setRecord(['userid'=>1,'starttime'=>100,'scoreddata'=>'']);
foreach ($input['batches'] as $i=>$batch) {
    parse_str(http_build_query($batch),$_POST);
    $parts=json_decode($_POST['autosave-tosaveqn'],true,8,JSON_THROW_ON_ERROR);
    if ($parts!==[[0]] || (!$checkboxes && !isset($_POST['qn0']))) throw new RuntimeException('Expected one dirty answer.');
    if ($record->setAutoSave(110+$i,1000,0,0)!=='') throw new RuntimeException('Autosave failed.');
}
$saved=$record->getAutoSaves(0);
if (count($input['batches']) && !isset($saved['stuans'][0])) throw new RuntimeException('Missing autosaved answer.');
$value=$saved['stuans'][0]??null;
$disp=engineShow($row,7,$value);
$score=$saved?engineScore($row,7,$saved['post']):null;
$output=['html'=>engineFiltered($disp),'js'=>engineScripts($disp),'params'=>$disp['jsparams'][0],
    'value'=>$value,'credit'=>$score];
if (!empty($disp['errors']) || preg_match('/Caught error|Warning|Notice/',$engineNoise))
    throw new RuntimeException('Error rendering or scoring the autosaved answer.');
echo json_encode($output,JSON_THROW_ON_ERROR);
