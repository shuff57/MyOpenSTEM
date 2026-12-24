<?php
// Exercise the Studio compiler, native interpreter, public display and scorer
// offline. --item reads an item or {item,saved}. --parse and --score read
// {item,answers} and return parsed responses or actual native scores.
if (PHP_SAPI!=='cli') exit(2);
$base=['type'=>'figuremolecule','title'=>'Geometry','points'=>6,'prompt'=>'Rotate the model and answer the questions.',
    'molecule'=>'NH3','partial'=>true,'showLonePairs'=>false,
    'criteria'=>[['check'=>'shape','weight'=>2],['check'=>'geometry','weight'=>1],
        ['check'=>'lone','weight'=>1],['check'=>'angle','weight'=>2,'tolerance'=>0.1]]];
$zero=['molecule'=>'CH4','points'=>2,'criteria'=>[['check'=>'lone','weight'=>1]]]+$base;
$pair=['molecule'=>'SF4','points'=>3,'criteria'=>[['check'=>'pair','weight'=>1,'target'=>102]]]+$base;

// Optional V2 requests need proc_open and an isolated SQLite database.
if (($argv[1]??'')==='--published') {
    define('GRADEBOOK_FIXTURE_ITEMS',[$base,$zero,$pair]);
    require __DIR__.'/stemstudio_gradebook.php';
    $DBH->exec("UPDATE imas_assessments SET showscores='none', showans='never'");
    $start=gradebookRequest('startassess',200,200);
    gradebookCheck(count($start['questions'])===3 && !empty($start['has_active_attempt']),'Could not open the published assessment');
    $texts=['4,3,-,1,-,-','-,-,0,-,-,-','-,-,-,1,1,-'];
    $form=['autosave-tosaveqn'=>'[[0],[0],[0]]','autosave-timeactive'=>'[100,100,100]',
        'autosave-lastloaded'=>json_encode(array_fill(0,3,(time()-1)*1000)),
        'autosave-verification'=>json_encode(array_fill(0,3,['regen'=>0,'tries'=>[0]]))];
    foreach ($texts as $n=>$text) $form['qn'.$n]=$text;
    $saved=gradebookRequest('autosave',200,200,$form);
    gradebookCheck(($saved['autosave']??'')==='done' && empty($saved['warning']),'Could not save partial or malformed text');
    $resume=gradebookRequest('startassess',200,200);
    $submitted=gradebookSubmit(200,$texts);
    gradebookCheck(empty($submitted['error']) && empty($submitted['scoreerrors']) &&
        $submitted['showscores']==='none' && !isset($submitted['score']),'Published total disclosed');
    foreach ($texts as $n=>$text) {
        foreach ([$resume['questions'][$n],$submitted['questions'][$n],gradebookRequest('gbloadquestionver',200,200,[],$n)] as $q) {
            gradebookCheck(str_contains($q['html'],'name="qn'.$n.'"') && str_contains($q['html'],'value="'.$text.'"') &&
                empty($q['errors']) && $q['exact_completion']===true,'Lost the native response on reload');
            gradebookCheck(!isset($q['score']) && !isset($q['rawscore']) && !isset($q['parts'][0]['rawscore']) &&
                !isset($q['jsparams']['ans']) && !preg_match('/figuremolecule(?:credit|key|partial)|autoshowans|ansgrn|ansred|ansyel/',
                json_encode($q,JSON_THROW_ON_ERROR)),'Withheld grade or feedback exposed');
        }
        $teacher=gradebookRequest('gbloadquestionver',80,200,[],$n);
        gradebookCheck($teacher['other_tries']===[[$text]] && (float)$teacher['score']===[3.,2.,0.][$n],
            'Lost teacher history, partial credit, valid zero or rejection of repeated atoms');
    }
    echo "$checks published molecule checks passed\n";
    exit;
}
define('SIM_NAME','figuremolecule');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';

$checks=0;
function fmCheck(bool $ok,string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function fmRow(array $item): array {
    $q=stemStudioCompileQuestion($item,true);
    return ['id'=>1,'qtype'=>$q['type'],'control'=>$q['control'],'qtext'=>$q['text'],'answer'=>'','qcontrol'=>'',
        'solution'=>'','solutionopts'=>0,'extref'=>'','hasimg'=>0,'ownerid'=>1,'license'=>1,'userights'=>0,
        'deleted'=>0,'a11yalt'=>0,'a11yalttype'=>0,'avgtime'=>0,'broken'=>0,'lastmoddate'=>0];
}
function fmReject(array $item): void {
    try { fmRow($item); }
    catch (InvalidArgumentException $e) { fmCheck(trim($e->getMessage())!=='','Empty rejection reason'); return; }
    throw new RuntimeException('Accepted invalid item '.json_encode($item));
}
function fmDisplay(array $row,?string $saved=null,int $seed=19): array {
    $disp=engineShow($row,$seed,$saved);
    fmCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']),'Early answer release or rendering error');
    fmCheck(count(engineScripts($disp))===1,'Missing native player');
    $params=$disp['jsparams'][0];
    fmCheck($params['qtype']==='string' && $params['calcformat']==='figuremolecule','Wrong response format');
    return ['html'=>engineFiltered($disp),'js'=>engineScripts($disp),'params'=>$params];
}
function fmConfig(array $display): array {
    fmCheck(preg_match('/window\.FigureMolecule\.start\((\{.*\})\);\}\);$/D',$display['js'][0],$m)===1,'Missing player setup');
    $config=json_decode($m[1],true,10,JSON_THROW_ON_ERROR);
    fmCheck(preg_match('/^figuremolecule_[a-f0-9]+$/D',$config['id']) &&
        str_contains($display['html'],'id="'.$config['id'].'"') && $config['qn']===0 &&
        substr_count($display['html'],'name="qn0"')===1,'Player missing its native answer field');
    unset($config['id'],$config['qn']);
    return $config;
}
if (in_array($argv[1]??'',['--item','--parse','--score'],true)) {
    $input=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
    $item=$input['item']??$input;
    $row=fmRow($item);
    $out=match ($argv[1]) {
        '--item'=>fmDisplay($row,$input['saved']??null),
        '--parse'=>array_map(fn($v)=>figuremoleculeparse($v,figuremoleculemodel($item['molecule']),
            array_column($item['criteria'],'check')),$input['answers']),
        '--score'=>array_map(fn($v)=>engineScore($row,19,$v),$input['answers']),
    };
    echo json_encode($out,JSON_THROW_ON_ERROR);
    exit;
}

function fmScore(array $row,string $text,float $fraction): void {
    $score=engineScore($row,19,$text);
    fmCheck(abs($score-$fraction)<1e-12,'Wrong native credit '.json_encode([$text,$score,$fraction]));
}
function fmLearner(array $row,?string $saved,int $seed): string {
    $disp=engineShow($row,$seed,$saved);
    fmCheck(empty($disp['errors']) && !isset($disp['jsparams']['ans']),'Learner received a key');
    $out=engineFiltered($disp).json_encode($disp['jsparams'],JSON_THROW_ON_ERROR);
    fmCheck(!preg_match('/figuremolecule(?:key|credit|partial|score)|"criteria"|"weights?"|"tolerance"/',$out),
        'Scoring settings leaked before release');
    return preg_replace('/figuremolecule_[a-f0-9]+/','figuremolecule_ID',$out);
}
function fmCheckItem(array $item): array {
    global $DBH;
    $row=fmRow($item);
    fmCheck(AssessUtils::isGradedFigure($row),'Widget did not opt into literal scoring and exact completion');
    $compiled=stemStudioCompileQuestion($item,true);
    fmCheck(stemStudioCheckScoring($DBH,$item,$compiled)===1,'Studio native preflight failed');
    $round=stemStudioNormalizeDraft(json_decode(json_encode(['questions'=>[$item]],JSON_THROW_ON_ERROR),true));
    fmCheck($round['questions'][0]===$item && fmRow($round['questions'][0])===$row,'Round-trip changed grading');
    $key=stemStudioMoleculeAnswer($item);
    fmScore($row,$key,1);
    fmScore($row,'',0);
    fmScore($row,'-,-,-,-,-,-',0);
    fmCheck(stemStudioTrial($DBH,$item,['qn0'=>$key],true)['parts']===[['credit'=>1.,'points'=>$item['points']]],
        'Trial disagrees with a full-credit answer');
    $m=figuremoleculemodel($item['molecule']);
    $expected=['model'=>['name'=>$m['name'],'open'=>$m['open'],'atoms'=>$m['atoms'],
        'lone'=>$item['showLonePairs']?$m['lone']:[]],'checks'=>array_column($item['criteria'],'check')];
    foreach ($item['criteria'] as $rule) if ($rule['check']==='pair') $expected['target']=$rule['target'];
    fmCheck(fmConfig(fmDisplay($row))===$expected,'Unexpected model, key, weights or angle table in public payload');
    return $row;
}

foreach ([6,9998] as $points) {
    $third=['points'=>$points]+$base;
    $trial=stemStudioTrial($DBH,$third,['qn0'=>'4,-,-,-,-,-'],true)['parts'][0];
    fmCheck(abs($trial['credit']*$trial['points']-$points/3)<1e-10,'Rounded the fraction before applying points');
}
// Independently check option ordinals, zero counts, and the angles of
// every unordered pair from the coordinates delivered to students.
$models=['BeCl2'=>[1,1,0],'BF3'=>[2,2,0],'CH4'=>[3,3,0],'NH3'=>[4,3,1],'H2O'=>[5,3,2],
    'PCl5'=>[6,4,0],'SF6'=>[7,5,0],'XeF4'=>[8,5,2],'SF4'=>[9,4,1]];
foreach ($models as $name=>$slots) {
    $item=['molecule'=>$name]+$base;
    $row=fmCheckItem($item);
    $m=figuremoleculemodel($name);
    $shown=fmConfig(fmDisplay(fmRow(['showLonePairs'=>true]+$item)));
    fmCheck(count($shown['model']['lone'])===$slots[2],'Wrong visible lone pairs');
    $prefix=implode(',',$slots).',';
    $angles=[];
    foreach ($m['pairs'] as [$i,$j,$reference]) {
        $atoms=$shown['model']['atoms'];
        $u=$atoms[$i]['pos'];
        $v=$atoms[$j]['pos'];
        $dot=static fn($a,$b)=>$a[0]*$b[0]+$a[1]*$b[1]+$a[2]*$b[2];
        $cos=$dot($u,$v)/sqrt($dot($u,$u)*$dot($v,$v));
        $degrees=round(rad2deg(acos(max(-1,min(1,$cos)))),1);
        fmCheck($degrees==$reference,'Reference angle disagrees with displayed vertices');
        $angles[(string)$degrees]=[$i,$j];
        fmScore($row,$prefix."$i,$j,$degrees",1);
        fmScore($row,$prefix."$j,$i,".number_format($degrees-.1,3,'.',''),1);
        fmScore($row,$prefix."$j,$i,".number_format($degrees-.101,3,'.',''),4/6);
    }
    foreach ($angles as $target=>$_) {
        $question=['criteria'=>[['check'=>'pair','target'=>$target,'weight'=>100]]]+$item;
        if (count($angles)===1) {
            fmReject($question);
            continue;
        }
        $pairRow=fmCheckItem($question);
        foreach ($m['pairs'] as [$i,$j,$degrees]) {
            fmScore($pairRow,"-,-,-,$j,$i,-",(int)($target==$degrees));
        }
    }
}

$row=fmRow($base);
fmCheck(!AssessUtils::isGradedFigure(['control'=>'loadlibrary("figuremolecule")'."\n".'$answer = "custom"']+$row),
    'Loading the library by itself changed an unrelated score');
$import=['worksheetImport'=>true,'approved'=>false,'sourcePage'=>1,'sourceLabel'=>'Worksheet']+$base;
fmReject($import);
fmCheck(fmRow(['approved'=>true]+$import)===$row,'Approval changed the question');
fmCheck(stemStudioTrial($DBH,$import,['qn0'=>'4,3,-,1,-,107'],true)['parts']===[['credit'=>.5,'points'=>6]],
    'Teacher trial did not preserve incomplete positions and weights');
$checked=stemStudioCheckDraft($DBH,['questions'=>[$base]],true)[0];
fmCheck(($checked['scoredParts']??0)===1,'Studio draft check '.($checked['error']??''));

$all=fmRow(['partial'=>false]+$base);
$full='4,3,1,1,2,107';
foreach ([
    [$full,1],["\t4 , 3 , 1 , 3 , 2 , 107.100\r\n",1],['4,3,1,1,2,106.900',1],
    ['4,3,1,1,2,107.101',4/6],['4,3,1,1,2,106.899',4/6],['4,3,1,1,2,0',4/6],
    ['4,3,1,1,2,180',4/6],['4,3,1,2,1,-',4/6],['4,3,1,-,2,107',4/6],
    ['4,3,1,1,-,-',4/6],['4,3,1,-,-,107',4/6],['-,-,-,3,2,107',2/6],
    ['4,-,-,-,-,-',2/6],['-,3,-,-,-,-',1/6],['-,-,1,-,-,-',1/6],
    ['3,4,0,3,2,0',0],['-,-,-,-,-,-',0],['',0],['  ',0],
] as [$response,$fraction]) {
    fmScore($row,$response,$fraction);
    fmScore($all,$response,(int)($fraction==1));
}
$max=substr(str_pad($full,129),0,128);
fmScore($row,$max,1);
$m=figuremoleculemodel('NH3');
$checksAsked=array_column($base['criteria'],'check');
fmCheck(figuremoleculeparse('',$m,$checksAsked)===array_fill(0,6,null),'Blank slots not preserved');
foreach ([null,0,false,[],[$full],$max.' ','wrong','incorrect','WRONG','1','4,3,1,1,2',$full.',-',
    '4,3,1,2,2,107','4,3,1,1,0,107','4,3,1,4,1,107','4,3,5,2,1,107','4,6,1,2,1,107',
    '0,3,1,1,2,107','9,0,1,1,2,107','04,3,1,2,1,107','4,3,01,1,2,107','4,3,1,01,2,107',
    '4,3,1,1,,107','4,3,1,2,1,','4,3,1,1,2,180.001','4,3,1,1,2,-1','4,3,1,1,2,+107',
    '4,3,1,1,2,.1','4,3,1,1,2,1.07e2','4,3,1,1,2,0107','4,3,1,1,2,107.0000',
    '4,3,1,1,2,107.','4,3,1,1,2,107°','4,3,1,1,2,１０７','4,3,1,1,2,10 7',"4,3,1,1,2,10\t7",
    $full."\0",$full."\u{a0}",$full.' or wrong',$full.'<i>',$full.'|0'] as $bad) {
    fmCheck(figuremoleculeparse($bad,$m,$checksAsked)===null,'Accepted malformed wire format');
    if (is_string($bad)) fmScore($row,$bad,0);
}

$onlyZero=fmCheckItem($zero);
fmScore($onlyZero,'-,-,0,-,-,-',1);
fmScore($onlyZero,'-,-,1,-,-,-',0);
fmScore($onlyZero,'3,-,0,-,-,-',0);
fmScore($onlyZero,'-,-,0,1,-,-',0);
fmScore($onlyZero,'-,-,0,-,-,0',0);
$pairRow=fmRow($pair);
fmScore($pairRow,'-,-,-,2,1,-',1);
fmScore($pairRow,'-,-,-,2,1,102',0);
fmScore($pairRow,'-,-,-,4,1,-',0);
fmScore($pairRow,'-,-,-,1,-,-',0);
fmScore($pairRow,'-,-,-,1,1,-',0);
$combo=['criteria'=>[['check'=>'pair','target'=>90,'weight'=>3],['check'=>'shape','weight'=>1]]]+$pair;
$both=fmCheckItem($combo);
fmScore($both,'9,-,-,2,3,-',1);
fmScore($both,'9,-,-,2,1,-',.25);
fmScore($both,'9,-,-,2,-,-',.25);
fmScore($both,'9,-,-,2,1,90',0);
fmScore($both,'9,4,-,2,3,-',0);
fmScore($both,'9,-,-,2,2,-',0);
fmScore($both,'9,-,-,5,4,-',0);
fmScore(fmRow(['molecule'=>'H2O']+$base),$full,1/6);
fmScore(fmRow(['molecule'=>'PCl5']+$combo),'9,-,-,2,3,-',0);
fmScore(fmRow(['partial'=>false]+$combo),'9,-,-,2,1,-',0);

$epsilon=['criteria'=>[['check'=>'angle','weight'=>100,'tolerance'=>0],['check'=>'shape','weight'=>1]]]+$base;
fmScore(fmRow($epsilon),'4,-,-,2,1,107.001',1/101);
fmScore(fmRow($epsilon),'4,-,-,2,1,107.000',1);
$epsilon['criteria'][0]['tolerance']=10;
fmScore(fmRow($epsilon),'4,-,-,2,1,117',1);
fmScore(fmRow($epsilon),'4,-,-,2,1,117.001',1/101);

// An edit to private grading must leave the complete learner-facing payload
// unchanged, including the HTML, extracted scripts, tooltips and hidden fields.
$private=$base;
$private['criteria'][0]['weight']=99;
$private['criteria'][3]['tolerance']=9.8;
$private['partial']=false;
$changed=fmRow($private);
foreach (engineSeeds(2) as $seed) {
    foreach ([null,'',$full,'4,3,1,-,2,107.100','4,-,-,-,-,-','4,3,1,1,1,107','wrong'] as $saved) {
        fmCheck(fmLearner($row,$saved,$seed)===fmLearner($changed,$saved,$seed),'Private rule visible before release');
        $display=fmDisplay($row,$saved,$seed);
        fmCheck(str_contains($display['html'],'value="'.($saved??'').'"'),'Native student response changed on reload');
        fmCheck(fmConfig($display)['model']['lone']===[],'Hidden lone pairs reappeared on reload');
    }
}
fmScore($row,'4,3,1,1,2,110',4/6);
fmScore($changed,'4,3,1,1,2,110',1);
$answer=engineShow(fmRow(['molecule'=>'PCl5']+$base),19,'-,-,-,5,4,125',true)['jsparams']['ans'][0]??'';
fmCheck(str_contains($answer,'Atoms 5 and 4 form 180°') && !str_contains($answer,'125°'),
    'Released explanation did not follow the selected pair');
$answer=engineShow($pairRow,19,null,true)['jsparams']['ans'][0]??'';
fmCheck(str_contains($answer,'102°') && str_contains($answer,'1 and 2'),'Missing correct example for the pair');
$personal=['prompt'=>'Find the angle. "$answer" <script>teacher()</script>']+$base;
fmCheck(fmRow($personal)['control']===$row['control'] && !str_contains(fmDisplay(fmRow($personal))['html'],'<script>'),
    'Prompt text reached interpreted code');

foreach (['molecule','partial','showLonePairs','points','prompt','criteria'] as $field) {
    $bad=$base;
    unset($bad[$field]);
    fmReject($bad);
}
foreach ([['molecule'=>false],['molecule'=>'nh3'],['molecule'=>'NH3 '],['molecule'=>'../NH3'],['molecule'=>[]],
    ['partial'=>0],['showLonePairs'=>1],['showLonePairs'=>null],['criteria'=>[]],['criteria'=>false],
    ['points'=>0],['points'=>9999],['points'=>true],['prompt'=>' '],['prompt'=>"\u{a0}"],['prompt'=>str_repeat('x',2001)],
    ['title'=>[]],['title'=>str_repeat('x',255)],['pair'=>[1,2]],['target'=>107],['tolerance'=>1],
    ['shape'=>4],['atoms'=>[]],['diagram'=>[]],['variants'=>''],['format'=>'figure-activity-12'],['pin'=>[1,2]],
    ['number'=>'3'],['parts'=>[]],['solution'=>'anything']] as $changes) fmReject($changes+$base);
foreach ([false,null,[],['weight'=>1],['check'=>'shape'],['check'=>'Shape','weight'=>1],
    ['check'=>['shape'],'weight'=>1],['check'=>'shape','weight'=>1,'target'=>1],
    ['check'=>'lone','weight'=>1,'tolerance'=>0],['check'=>'angle','weight'=>1],
    ['check'=>'angle','weight'=>1,'target'=>107],['check'=>'pair','weight'=>1],
    ['check'=>'pair','weight'=>1,'target'=>107],['check'=>'angle','weight'=>1,'target'=>107,'tolerance'=>0]]
    as $rule) fmReject(['criteria'=>[$rule]]+$base);
foreach ([-1,0,false,true,1.2,1.,'2',null,101] as $weight)
    fmReject(['criteria'=>[['check'=>'shape','weight'=>$weight]]]+$base);
foreach ([-1,10.1,1.01,0.001,INF,NAN,[],true,null,'0.1'] as $tolerance)
    fmReject(['criteria'=>[['check'=>'angle','weight'=>1,'tolerance'=>$tolerance]]]+$base);
foreach ([false,'102',89.9,0,180.1,INF,NAN,[]] as $target)
    fmReject(['criteria'=>[['check'=>'pair','weight'=>1,'target'=>$target]]]+$pair);
$angle=$base['criteria'][3];
$pick=$pair['criteria'][0];
foreach ([['named'=>$angle],[$angle,$angle],[$pick,$pick],[$pick,$angle],[$angle,$pick],
    [...$base['criteria'],$pick]] as $rules) fmReject(['criteria'=>$rules]+$pair);
foreach ([['angle','pair'],['pair','pair'],['hidden'],[],['shape','geometry','lone','pair','angle']] as $bad) {
    fmCheck(figuremoleculesetup(1,'SF4',0,$bad,90)==='','Invalid public setup');
}
fmCheck(figuremoleculesetup(1,'SF4',0,['angle'],90)==='' && figuremoleculesetup(1,'NH3',0,['pair'],107)==='',
    'Private or trivial angle target appeared in the model');
foreach (['bad!',str_repeat('a',1025),null,[],base64_encode('[{"check":"angle","weight":1}]')] as $bad) {
    fmCheck(figuremoleculecredit($full,'NH3',$bad,1)===0 && figuremoleculekey('NH3',$bad)==='',
        'Malformed native rules awarded credit');
}
fmCheck($engineNoise==='','Unexpected native output: '.substr($engineNoise,0,500));
echo "$checks molecule checks passed\n";
