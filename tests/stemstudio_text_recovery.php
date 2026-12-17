<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/stemstudioconversion.php';
function stemStudioModel($instruction,$content,$task,$schema,$images) {
    global $fault,$calls;
    $calls++;
    if ($task==='draft') {
        if ($images || !isset($content['pageText'])) throw new Exception('Expected extracted text only');
        $entries=[['index'=>0,'prompt'=>'Find x.','supported'=>true],['index'=>1,'prompt'=>'Find y.','supported'=>true]];
        if ($fault==='bad') $entries[0]['supported']=false;
        if ($fault==='blank') $entries[0]['prompt']=' ';
        if ($fault==='duplicate') $entries[1]['index']=0;
        if ($fault==='missing') array_pop($entries);
    } else {
        if ($task!=='hint' || !isset($images['source']['data']) || isset($content['pageText']))
            throw new Exception('Missing separate source read');
        $entries=[];
        foreach ([1,0] as $i) $entries[]=['index'=>$i,'clean'=>$fault!=='key','supported'=>$fault!=='figure',
            'matches'=>$fault!=='changed','evidence'=>$fault==='short'?'Yes':'Both directions and free response blanks are visible.'];
        if ($fault==='incomplete') array_pop($entries);
    }
    return ['results'=>$entries];
}
$input="1. Find x.\n2. Find y.";
$read=fn($text)=>stemStudioRecoverTextPage($text,__FILE__,4,'Public test');
$calls=0;
StemStudioWorksheetModels::$active=false;
if ($read($input)) throw new Exception('Disabled route');
StemStudioWorksheetModels::$active=true;
foreach (['',"1. Find x.\n3. Find z.","2. Wrong start","1. Text\n1. Repeat"] as $text)
    if ($read($text)) throw new Exception('Invalid numbering');
if ($calls) throw new Exception('Unnecessary calls');
foreach (['bad','blank','duplicate','missing','key','figure','changed','short','incomplete','good'] as $fault) {
    $result=$read($input);
    if (($result!==null)!==($fault==='good')) throw new Exception($fault);
}
if (array_column($result['questions'],'prompt')!==['Find x.','Find y.']) throw new Exception('Question order');
foreach ($result['questions'] as $q)
    if ($q['sourcePage']!==4 || $q['sourceCheck']['pageHash']!==hash_file('sha256',__FILE__) ||
        !empty($q['verified']) || !empty($q['approved']) || isset($q['answerSeal'])) throw new Exception('Unsafe recovery');
echo "Empty conversion recovery and rejection checks passed\n";
