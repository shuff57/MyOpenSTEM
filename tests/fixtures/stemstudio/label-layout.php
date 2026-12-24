<?php
// Offline companion to stemstudio_pinned_text.mjs. Reposition only the
// requested answers on each reloaded draft, retaining the same SQLite row.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME','figuregrid');
require dirname(__DIR__,2).'/sim_engine.php';
require_once dirname(__DIR__,3).'/includes/stemstudio.php';
require_once dirname(__DIR__,3).'/includes/stemstudioworksheet.php';
require_once dirname(__DIR__,3).'/includes/stemstudiotrial.php';

$input=json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
$item=$input['item'];
$multi=$item['type']==='multipart';
$initial=$item['parts']??[$item];
$DBH->exec("CREATE TABLE imas_stemstudio (
    assessmentid INTEGER, ownerid INTEGER, kind TEXT, revision INTEGER, document TEXT, modified INTEGER);
    INSERT INTO imas_stemstudio VALUES (3,5,'draft',1,'{}',0)");
$output=[];
foreach ($input['layouts'] as $step=>$below) {
    $parts=$item['parts']??[$item];
    foreach ($initial as $i=>$part) {
        if (in_array($i,$below,true)) unset($parts[$i]['pin']);
        elseif (isset($part['pin'])) $parts[$i]['pin']=$part['pin'];
    }
    if ($multi) $item['parts']=$parts;
    else $item=$parts[0];
    if ($below && count($below)<count($parts)) $item['diagram']['allowPartialPins']=true;
    else unset($item['diagram']['allowPartialPins']);
    $draft=stemStudioNormalizeDraft(['questions'=>[$item]]);
    stemStudioSave($DBH,3,5,'draft',$step+1,$draft);
    $loaded=stemStudioLoad($DBH,3,5,'draft');
    if ($loaded['revision']!==$step+2 || $loaded['document']!==$draft) throw new RuntimeException('Draft changed on reload');
    $item=$loaded['document']['questions'][0];
    if (!empty($item['worksheetImport']) && !isset(stemStudioCheckDraft($DBH,$draft,true)[0]['error']))
        throw new RuntimeException('An unreviewed import passed preflight');
    $check=stemStudioCheckDraft($DBH,['questions'=>[stemStudioPrivatePreviewItem($item)]],true)[0];
    if (($check['scoredParts']??0)!==count($parts)) throw new RuntimeException($check['error']??'Missing preview field');
    $approved=$item;
    if (!empty($item['worksheetImport'])) $approved['approved']=true;
    $question=stemStudioCompileQuestion($approved,true);
    $view=stemStudioRender($DBH,$question,7,true,false);
    if (!empty($view['errors']) || isset($view['jsparams']['ans'])) throw new RuntimeException('Unexpected student data');
    $doc=new DOMDocument();
    $doc->loadHTML($view['html'],LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xp=new DOMXPath($doc);
    $row=['params'=>[],'native'=>[],'trial'=>[]];
    $names=[];
    foreach ($parts as $i=>$part) {
        $id=$multi?1000+$i:0;
        $names[]=$name='qn'.$id;
        $fields=$xp->query('//input[@name="'.$name.'"]');
        $pin=$xp->query('ancestor::*[contains(@class,"studio-answer-pin")]',$fields->item(0));
        if ($fields->length!==1 || ($pin->length>0)!==isset($part['pin'])) throw new RuntimeException('Wrong answer placement');
        $row['params'][$id]=array_intersect_key($view['jsparams'][$id],['qtype'=>true,'calcformat'=>true,'vars'=>true]);
    }
    foreach ($input['attempts'][$step]??[] as $values) {
        $responses=array_combine($names,$values);
        $row['trial'][]=array_column(stemStudioTrial($DBH,$item,$responses,true)['parts'],'credit');
        $_POST=$responses;
        $score=stemStudioStandalone($DBH,$question,7,true)->scoreQuestion(0);
        $_POST=[];
        if (!empty($score['errors'])) throw new RuntimeException('Native scoring failed');
        $row['native'][]=array_values($score['raw']);
    }
    $output[]=$row;
}
echo json_encode($output,JSON_THROW_ON_ERROR);
