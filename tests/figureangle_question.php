<?php
// Offline Studio compiler, IMathAS native engine and private teacher trial.
// --item reads an item (or {item, saved}) and returns the actual learner render.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figureangle');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks=0;
function faCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}
function faRow(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}
function faReject(array $item): void {
    try { faRow($item); }
    catch (InvalidArgumentException $e) { faCheck(trim($e->getMessage())!=='','Missing rejection reason'); return; }
    throw new RuntimeException('Malformed question accepted '.json_encode($item));
}
function faDisplay(array $item,?string $saved=null,int $seed=7): array {
    $disp=engineShow(faRow($item),$seed,$saved);
    faCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']),'Unexpected learner key or render errors');
    faCheck(count(engineScripts($disp))===1,'Missing native protractor player');
    $params=$disp['jsparams'][0];
    faCheck($params['qtype']==='string' && $params['calcformat']==='figureangle','Angle lost literal response format');
    return ['html'=>engineFiltered($disp),'js'=>engineScripts($disp),'params'=>$params];
}
function faPublic(array $display): array {
    faCheck(preg_match('/window\.FigureAngle\.start\((\{.*\})\);\}\);$/D',$display['js'][0],$m)===1,'Missing player setup');
    $config=json_decode($m[1],true,8,JSON_THROW_ON_ERROR);
    faCheck(preg_match('/^figureangle_[a-f0-9]+$/D',$config['id']) &&
        str_contains($display['html'],'id="'.$config['id'].'"') && $config['qn']===0 &&
        substr_count($display['html'],'name="qn0"')===1,'Player must bind to its own question');
    faCheck(!str_contains($display['html'],'<script') && !str_contains($display['js'][0],'</script>'),
        'Image description changed the question markup');
    unset($config['id'],$config['qn']);
    return $config;
}

$draw=['type'=>'figureangle','title'=>'Use a protractor','prompt'=>'Draw the requested angle.','points'=>7,
    'angle'=>['mode'=>'draw','start'=>30,'side'=>'right','scale'=>'double','step'=>5,'readout'=>true],
    'target'=>125,'tolerance'=>5,'near'=>['tolerance'=>10,'percent'=>99]];
$measure=['type'=>'figureangle','title'=>'Measure an angle','prompt'=>'Measure angle BAC to the nearest whole degree.','points'=>4,
    'angle'=>['mode'=>'measure','start'=>0,'side'=>'right','scale'=>'single','step'=>1,'readout'=>false],
    'targetImage'=>['id'=>'triangle-centres','alt'=>'Blue triangle with A at (1, 1), B at (9, 2) and C at (3, 8).'],
    'target'=>67,'tolerance'=>1,'near'=>['tolerance'=>3,'percent'=>25]];
if (in_array('--item',$argv,true)) {
    $input=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
    echo json_encode(faDisplay($input['item']??$input,$input['saved']??null),JSON_THROW_ON_ERROR);
    exit;
}
if (in_array('--browser',$argv,true)) {
    echo json_encode(['draw'=>faDisplay($draw),'measure'=>faDisplay($measure),'zero'=>faDisplay($draw,'0'),
        'saved'=>faDisplay($draw,'125 °'),'near'=>faDisplay($measure,'64°')],JSON_THROW_ON_ERROR);
    exit;
}

foreach ([$draw,$measure] as $item) {
    $row=faRow($item);
    $step=$item['angle']['step'];
    $compiled=stemStudioCompileQuestion($item,true);
    faCheck(AssessUtils::isGradedFigure($row),'Incomplete angles must allow a retry even at 99%');
    faCheck(!AssessUtils::isGradedFigure(['control'=>'loadlibrary("figureangle")'."\n".'$answer = "custom"']+$row),
        'Loading a library alone must not convert a custom rubric');
    faCheck(stemStudioCheckScoring($DBH,$item,$compiled)===1,'Native answer and blank checks');
    $round=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true));
    faCheck($round['questions'][0]===$item && faRow($round['questions'][0])===$row,'Lost a setting on draft round trip');
    $import=['worksheetImport'=>true,'approved'=>false,'sourceLabel'=>'Worksheet','sourceWarning'=>'Check the source.']+$item;
    faReject($import);
    $approved=stemStudioNormalizeDraft(['questions'=>[['approved'=>true]+$import]])['questions'][0];
    faCheck(faRow($approved)===$row,'Approval changed the native question');
    faCheck(stemStudioTrial($DBH,$import,['qn0'=>(string)$item['target']],true)['parts']===[['credit'=>1.0,'points'=>$item['points']]],
        'Trial must allow an unapproved draft without approving it');
    $preview=stemStudioCheckDraft($DBH,['questions'=>[$item]],true)[0];
    faCheck(($preview['scoredParts']??0)===1,'Studio draft check '.($preview['error']??''));
    for ($degrees=0;$degrees<=180;$degrees++) {
        $distance=abs($degrees-$item['target']);
        $fraction=$degrees%$step ? 0 : ($distance<=$item['tolerance'] ? 1 :
            ($distance<=$item['near']['tolerance'] ? $item['near']['percent']/100 : 0));
        foreach ([(string)$degrees,$degrees.'°'] as $answer) {
            faCheck(engineScore($row,7,$answer)==$fraction,'Native grade for '.$answer);
            faCheck(stemStudioTrial($DBH,$item,['qn0'=>$answer],true)['parts'][0]['credit']==$fraction,
                'Trial grade for '.$answer);
        }
    }
    $full=(string)$item['target'];
    $near=(string)($item['target']-$item['near']['tolerance']);
    $bad=['', ' ', '-1', '-0', '181','999','٠','１２５','wrong','WRONG',' incorrect ', '0x7d','125deg','125°°',
        '°'.$full, $full.'° °', $full.'degree', $full.' degrees','0'.$full,'+'.$full,$full.'.0',$full.'e0',
        substr($full,0,1).' '.substr($full,1),substr($full,0,1)."\t".substr($full,1),$full.' or 0',$full.' or '.$near];
    foreach ($bad as $text) {
        faCheck(engineScore($row,7,$text)==0,'Malformed response '.json_encode($text));
        faCheck(stemStudioTrial($DBH,$item,['qn0'=>$text],true)['parts'][0]['credit']==0,'Trial accepted '.json_encode($text));
    }
    foreach ([" ","\t","\n","\u{a0}","\u{2009}","\u{202f}","\u{3000}","\u{feff}"] as $space) {
        foreach ([[$full,1],[$near,$item['near']['percent']/100]] as [$number,$fraction]) {
            $text=$space.$number.$space.'°'.$space;
            faCheck(engineScore($row,8,$text)==$fraction,'Spacing changed native grade '.json_encode($text));
            faCheck(stemStudioTrial($DBH,$item,['qn0'=>$text],true)['parts'][0]['credit']==$fraction,
                'Spacing changed trial '.json_encode($text));
        }
    }
}

foreach ([0,180] as $goal) {
    $item=['target'=>$goal,'tolerance'=>0,'near'=>['tolerance'=>180,'percent'=>1]]+$draw;
    $row=faRow($item);
    faCheck(stemStudioCheckScoring($DBH,$item,stemStudioCompileQuestion($item,true))===1,'Endpoint preflight');
    faCheck(engineScore($row,7,'')==0,'Blank cannot satisfy a zero target');
    faCheck(engineScore($row,7,(string)$goal)==1 && engineScore($row,7,$goal.'°')==1,'Endpoint target');
    faCheck(engineScore($row,7,(string)(180-$goal))==.01,'180° outer boundary');
    faCheck(engineScore($row,7,'1')==0,'Off-tick answer in an all-enclosing partial band');
    $exact=$item;
    unset($exact['near']);
    faCheck(engineScore(faRow($exact),7,(string)(180-$goal))==0,'Unexpected partial credit when disabled');
    $wide=['tolerance'=>179]+$exact;
    faCheck(engineScore(faRow($wide),7,'90')==1 && engineScore(faRow($wide),7,(string)(180-$goal))==0,'Large tolerance');
}
faCheck(figureanglekey(0,1,2)==='0° (0° to 2°)' && figureanglekey(180,5,9)==='180° (175° to 180°, in 5° steps)' &&
    figureanglekey(85,5,4)==='85°','Show only achievable answers');
foreach ([null,true,false,[],[125],125,125.5,"12\x005",'$answer'] as $bad) {
    faCheck(figureanglevalue($bad,1)===null && figureanglecredit($bad,125,1,0,180,99)===0,'Non-angle response accepted');
}
foreach ([['prompt'=>' '],['points'=>0],['target'=>null],['target'=>-1],['target'=>181],['target'=>true],['target'=>'125'],
    ['target'=>126],['target'=>125.0],['target'=>90,'tolerance'=>90],['target'=>125,'tolerance'=>125],
    ['tolerance'=>-1],['tolerance'=>'5'],['tolerance'=>true],['tolerance'=>180],['tolerance'=>null],
    ['targetImage'=>null],['targetImage'=>$measure['targetImage']],['diagram'=>null],['pin'=>false],['variants'=>''],
    ['figure'=>'wave'],['criteria'=>[]],['scoring'=>'all'],['mode'=>'measure'],['parts'=>[]],['graph'=>[]],
    ['angle'=>'draw'],['angle'=>null],['angle'=>[]],['near'=>null],['near'=>[]],['near'=>false]] as $bad) faReject($bad+$draw);
foreach (['angle','target','tolerance','prompt'] as $name) faReject(array_diff_key($draw,[$name=>true]));
foreach ($draw['angle'] as $name=>$unused) faReject(['angle'=>array_diff_key($draw['angle'],[$name=>true])]+$draw);
foreach ([['scale'=>'both'],['side'=>'up'],['readout'=>1],['readout'=>null],['step'=>0],['step'=>2],['step'=>'5'],
    ['mode'=>'other'],['start'=>-1],['start'=>181],['start'=>1],['start'=>'30'],['start'=>true],['target'=>125],['extra'=>null]]
    as $bad) faReject(['angle'=>$bad+$draw['angle']]+$draw);
foreach ([['tolerance'=>5],['tolerance'=>4],['tolerance'=>181],['tolerance'=>10.0],['tolerance'=>'10'],['tolerance'=>false],
    ['percent'=>'99'],['percent'=>true],['percent'=>0],['percent'=>100],['percent'=>-1],['percent'=>1.2],
    ['tolerance'=>0,'percent'=>0],['other'=>false]] as $bad) faReject(['near'=>$bad+$draw['near']]+$draw);
faReject(['near'=>['percent'=>99]]+$draw);
faReject(['near'=>['tolerance'=>10]]+$draw);
faReject(array_diff_key($measure,['targetImage'=>true]));
faReject(['angle'=>['step'=>5]+$measure['angle'],'target'=>90]+$measure);
foreach ([['alt'=>' '],['alt'=>"\u{a0}"],['alt'=>"\0bad"],['alt'=>"bad\0"],['alt'=>str_repeat('a',501)],['alt'=>[]],['alt'=>42],['src'=>'/image'],
    ['id'=>false],['id'=>'../triangle'],['id'=>'studio-'.str_repeat('f',64)],['id'=>[]],['hash'=>'a']] as $bad)
    faReject(['targetImage'=>$bad+$measure['targetImage']]+$measure);
foreach (['angle','near','targetImage'] as $name) {
    foreach (['target'=>99,'pin'=>[1,2]] as $field=>$value)
        faReject([$name=>[$field=>$value]+$measure[$name]]+$measure);
}

function faLearner(array $row,int $seed,?string $saved): string {
    $disp=engineShow($row,$seed,$saved);
    faCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']),'Early answer release');
    $payload=engineFiltered($disp).json_encode($disp['jsparams'],JSON_THROW_ON_ERROR);
    faCheck(!preg_match('/figureangle(?:credit|score|key|partial)|"target"|"near"|"tolerance"/',$payload),
        'Private rubric exposed before release');
    return preg_replace('/figureangle_[a-f0-9]+/','figureangle_ID',$payload);
}
foreach ([$draw,$measure] as $item) {
    $row=faRow($item);
    $other=['target'=>40,'tolerance'=>0]+$item;
    unset($other['near']);
    $different=faRow($other);
    $full=(string)$item['target'];
    $near=($item['target']+$item['near']['tolerance']).' °';
    foreach (engineSeeds(3) as $seed) {
        foreach ([null,'','0',$full,$near,'181','012','0.5','10°°'] as $text) {
            // Do not compare just the selected fields. Compare everything
            // visible in HTML and the learner scripts under different keys.
            faCheck(faLearner($row,$seed,$text)===faLearner($different,$seed,$text),
                'Changing private grading altered the learner response');
            $display=faDisplay($item,$text,$seed);
            $expected=['saved'=>in_array($text,['0',$full,$near],true)?$text:'','angle'=>$item['angle']];
            if (isset($item['targetImage'])) {
                $expected['image']=['src'=>'/img/studio/triangle-centres.png','alt'=>$item['targetImage']['alt']];
                faCheck(substr_count($display['html'],'<img ')===1,'Printable measurement image missing');
            }
            faCheck(faPublic($display)===$expected,'Unexpected student configuration '.json_encode(faPublic($display)));
            faCheck(str_contains($display['html'],'value="'.($text??'').'"'),'Raw response lost on reload');
        }
        $answer=engineShow($row,$seed,null,true)['jsparams']['ans'][0]??'';
        faCheck($answer===figureanglekey($item['target'],$item['angle']['step'],$item['tolerance']),
            'Review must show only the complete answer and full-credit range');
        faCheck(engineScore($different,$seed,$full)==0 && engineScore($different,$seed,'40°')==1,
            'Editing the private key must change scoring');
    }
}
foreach (['single','double','ticks'] as $scale) foreach (['left','right'] as $side)
    foreach ([true,false] as $readout) foreach ([1,5] as $step) {
        $angle=compact('scale','side','readout','step')+$draw['angle'];
        $config=faPublic(faDisplay(['angle'=>$angle]+$draw,'45°'));
        faCheck($config===['saved'=>'45°','angle'=>$angle],'Lost a public scale, side, step or readout setting');
    }
$alt='A & B, "diagram" <x> $answer [code] </script><script>bad()</script>';
$unsafe=['targetImage'=>['id'=>'native-wave','alt'=>$alt]]+$measure;
$config=faPublic(faDisplay($unsafe));
faCheck($config['image']===['src'=>'/img/quickscience/waves.png','alt'=>$alt],'Alternative text should stay literal');
$description=str_repeat('🌡',500);
$long=['targetImage'=>['id'=>'triangle','alt'=>$description]]+$measure;
faCheck(faPublic(faDisplay($long))['image']['alt']===$description,'A 500-character Unicode description must still mount');
$encoded=static fn($data)=>strtr(base64_encode(json_encode($data,JSON_THROW_ON_ERROR)),'+/','-_');
foreach ([['target'=>125],['answer'=>[]],['image'=>[]],['angle'=>['target'=>125]+$draw['angle']]] as $bad)
    faCheck(figureanglesetup('0',1,$encoded($bad+['angle'=>$draw['angle']]))==='','Bad public fields accepted');
foreach (['//host/img/studio/triangle.png','https://example.invalid/f.png','/img/studio/../x.png',
    '/img/studio/x.png?token=1','/assessment/qimages/x.png','data:image/png;base64,ab'] as $bad) {
    faCheck(figureanglesetup('0',1,$encoded(['angle'=>$measure['angle'],'image'=>['src'=>$bad,'alt'=>'A']]))==='',
        'Untrusted image source accepted');
}
faCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,400));
echo "$checks protractor compiler, learner privacy, trial, native scoring and restore checks passed\n";
