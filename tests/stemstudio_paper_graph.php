<?php
// Real in-memory assignment, native question macros, response tables, versions and worksheet validation.
// Optionally pipe node tests/stemstudio_templates.mjs into this script with --starters.
// Use --table-json to emit a synthetic 80-cell worksheet for local print tests.
// --starter-batch-json reads one small starter batch for the verSHion package round trip.
if (PHP_SAPI!=='cli') exit(2);
define('SIM_NAME','figuregrid');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../assessment/libs/figurepoints.php';
require_once __DIR__.'/../assessment/libs/figuretriangle.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioworksheet.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../filter/filter.php';
$courseenddate=2000000000;
$checks=0;
function paperCheck(bool $condition,string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    ++$checks;
}

// Only the columns needed by AssessInfo and the standalone question engine.
$DBH->exec("CREATE TABLE imas_assessments (
    id INT, courseid INT, name TEXT, ver INT, eqnhelper INT, showtips INT, enddate INT, defattempts INT,
    defpenalty TEXT, defregenpenalty TEXT, displaymethod TEXT, submitby TEXT, defregens INT, showans TEXT,
    minscore INT, timelimit INT, overtime_grace INT, noprint INT, intro TEXT, extrefs TEXT, msgtoinstr INT,
    posttoforum INT, ptsposs INT, reviewdate INT, password TEXT, allowlate INT, LPcutoff INT, showwork INT,
    avail INT, shuffle INT, itemorder TEXT)");
$DBH->exec("CREATE TABLE imas_questions (
    id INT, assessmentid INT, questionsetid INT, points INT, attempts INT, penalty TEXT, regen INT,
    showans TEXT, showhints INT, showwork INT, partpoints TEXT)");
$DBH->exec("CREATE TABLE imas_questionset (
    id INT, description TEXT, qtype TEXT, qtext TEXT, control TEXT, qcontrol TEXT, answer TEXT, solution TEXT,
    solnopts INT, hasimg INT, a11yalttype INT, a11yalt INT, solutionopts INT, lastmoddate INT)");

function paperLoad(array $items): void {
    global $DBH;
    $DBH->exec('DELETE FROM imas_assessments; DELETE FROM imas_questions; DELETE FROM imas_questionset');
    $DBH->prepare("INSERT INTO imas_assessments VALUES (
        1,1,'Graph practice',2,0,0,2000000000,1,'0','0','full','by_question',1,'never',0,0,0,0,
        'Draw in pencil.','',0,0,10,0,'',0,0,0,0,6,?)")->execute([json_encode(range(1,count($items)))]);
    foreach ($items as $i=>$item) {
        $q=stemStudioCompileQuestion($item,true);
        $DBH->prepare("INSERT INTO imas_questions VALUES (?,1,?,?,1,'0',1,'N',0,0,NULL)")
            ->execute([$i+1,$i+1,$item['points']]);
        $DBH->prepare("INSERT INTO imas_questionset VALUES (?,?,?,?,?,'','','',0,0,0,0,0,0)")
            ->execute([$i+1,$q['description'],$q['type'],$q['text'],$q['control']]);
    }
}

function paperTableFixture(): array {
    $rows=[['No.','Sample','Phase','Code','Start (°C)','End (°C)','Change (°C)','Mass','Volume','Density','Material','Evidence']];
    $options=['Solid','Liquid','Gas'];
    for ($r=1;$r<=8;$r++) {
        $rows[]=[(string)$r,'Trial '.chr(64+$r),['options'=>$options,'answer'=>$options[$r%3]],
            ['grading'=>'text','answer'=>sprintf('%03d',$r)],['answer'=>(string)($r-4)],['answer'=>(string)($r+9)],
            ['answer'=>'13.00','grading'=>'number','tolerance'=>'0'],['answer'=>($r*5).' g'],['answer'=>'2.5 mL'],
            ['answer'=>($r*2).' g/cm³'],['answer'=>'Alloy '.chr(64+$r),'grading'=>'text'],
            ['grading'=>'written','answer'=>$r===8?'':'Supports the private prediction from trial '.$r.'.']];
    }
    return ['type'=>'table','prompt'=>'Complete the table and explain each classification.',
        'table'=>['rows'=>$rows],'points'=>3,'approved'=>true];
}

if (in_array('--table-json',$argv,true)) {
    paperLoad([paperTableFixture()]);
    echo json_encode(stemStudioWorksheetSeed($DBH,1,1,0),JSON_THROW_ON_ERROR);
    exit;
}

if (in_array('--starter-batch-json',$argv,true)) {
    foreach (['figuretarget','figureangle','plantcell','flower3d','figuremolecule'] as $library) {
        require_once __DIR__.'/../assessment/libs/'.$library.'.php';
    }
    $batch=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    paperCheck(stemStudioNormalizeDraft(['questions'=>$batch])['questions']===$batch,'Starter changed on load');
    paperLoad($batch);
    $DBH->exec("UPDATE imas_questionset SET description='PRIVATE_STARTER_TITLE', solution='PRIVATE_STARTER_SOLUTION'");
    // The legacy drawing filter writes grid backgrounds to its cache. Give
    // this fixture a private, temporary cache even on a read-only checkout.
    require_once __DIR__.'/../filter/graph/asciisvgimg.php';
    $AS=new AStoIMG;
    $filterdir=sys_get_temp_dir().'/studio-paper-'.bin2hex(random_bytes(8));
    mkdir($filterdir.'/graph/imgs',0700,true);
    try {
        $prefs=[$_SESSION['mathdisp'],$_SESSION['graphdisp'],$_SESSION['userprefs']];
        mt_srand(4521);
        $worksheet=stemStudioValidateWorksheet(stemStudioWorksheetSeed($DBH,1,1,0));
        paperCheck($prefs===[$_SESSION['mathdisp'],$_SESSION['graphdisp'],$_SESSION['userprefs']],
            'Worksheet export changed teacher display preferences');
        $worksheet=stemStudioWorksheetWithTex($worksheet,true);
        $graphs=[];
        foreach (glob($filterdir.'/graph/imgs/*.png') as $path) {
            $graphs['/filter/graph/imgs/'.basename($path)]=base64_encode(file_get_contents($path));
        }
    } finally {
        foreach (glob($filterdir.'/graph/imgs/*.png') as $path) unlink($path);
        rmdir($filterdir.'/graph/imgs');
        rmdir($filterdir.'/graph');
        rmdir($filterdir);
    }
    paperCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,300));
    echo json_encode(['worksheet'=>$worksheet,'graphs'=>$graphs],JSON_THROW_ON_ERROR);
    exit;
}

$plant=['type'=>'figurepoints','prompt'=>'Plot the heights for the plant.','labels'=>'ABCD','points'=>1,
    'graph'=>[
        'x'=>['label'=>'Time (weeks)','min'=>0,'max'=>4,'step'=>1,'divisions'=>1],
        'y'=>['label'=>'Height (cm)','min'=>0,'max'=>10,'step'=>2,'divisions'=>2],
        'locks'=>[[0,4],[1,null],[2,null],[3,null]]
    ], 'targets'=>[[0,4,1],[1,6,1],[2,8,1],[3,8,1]],'scoring'=>'point'];
$points=['type'=>'figurepoints','prompt'=>'Plot both points.','labels'=>'AB','min'=>-8,'max'=>8,
    'targets'=>[[-3,1,1],[6,-7,1]],'points'=>1,'scoring'=>'point'];
$outline=['type'=>'figuregrid','prompt'=>'Reshape the outline.','grid'=>[4,11,9,4],'solution'=>[4,10,8,4],
    'points'=>3,'partial'=>true,'showMeasurements'=>false,'criteria'=>[['measure'=>'area','weight'=>1,'tolerance'=>0]]];
$triangle=['type'=>'figuretriangle','prompt'=>'Draw the triangle.','triangle'=>['base'=>10,'offset'=>5,'height'=>7],
    'solution'=>['offset'=>3,'height'=>4],'points'=>4,'partial'=>true,'showMeasurements'=>false,
    'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'offset','weight'=>1,'tolerance'=>0]]];
$isolated=['type'=>'figurepoints','prompt'=>'Plot the reflected point.','labels'=>'PQ','points'=>1,
    'graph'=>[
        'x'=>['label'=>'x','min'=>-3,'max'=>3,'step'=>1,'divisions'=>4],
        'y'=>['label'=>'y','min'=>-2,'max'=>4,'step'=>1,'divisions'=>2],
        'locks'=>[[-0.25,1.5],[null,1.5]],'connect'=>false
    ], 'targets'=>[[-0.25,1.5,1],[0.25,1.5,1]],'scoring'=>'all'];
$items=[$plant,$points,$outline,$triangle,$isolated];

// Reopen the validated media and inspect the same bytes that go to paper.
function paperImage(array $sheet,int $index) {
    $html=$sheet['questions'][$index]['html'];
    paperCheck(substr_count($html,'<img')===1 &&
        preg_match('/<img src="#stem-worksheet-figure-([a-f0-9]{64})" alt="[^"]+"/',$html,$match),
        'Missing printable diagram for question '.($index+1));
    $asset=$sheet['figures'][$match[1]]??[];
    $bytes=base64_decode($asset['data']??'',true);
    paperCheck(($asset['mimeType']??null)==='image/png' && hash('sha256',$bytes)===$match[1],'Invalid PNG reference');
    $image=imagecreatefromstring($bytes);
    paperCheck($image && imagesx($image)>=640 && imagesy($image)>=560 &&
        imagesx($image)<=1100 && imagesy($image)<=800,'Unexpected plotting surface dimensions');
    return $image;
}

function paperInk($image,int $x,int $y): bool {
    $pixel=imagecolorsforindex($image,imagecolorat($image,$x,$y));
    return $pixel['red']<35 && $pixel['green']<60 && $pixel['blue']<80;
}

paperLoad($items);
$oldGraph=$_SESSION['graphdisp'];
$sheet=stemStudioWorksheetSeed($DBH,1,1);
$version=stemStudioWorksheetSeed($DBH,1,1,1);
paperCheck(!isset($GLOBALS['stemStudioPaperGraph']) && $_SESSION['graphdisp']===$oldGraph,'Worksheet scope leaked into native rendering');
paperCheck(count($sheet['questions'])===5 && count($sheet['figures']??[])===5,'Missing graph type');
paperCheck($sheet['figures']===$version['figures'] && array_column($sheet['questions'],'html')===array_column($version['questions'],'html'),
    'Fixed graphs changed between worksheet versions');
$reopened=stemStudioValidateWorksheet(json_decode(json_encode($sheet,JSON_THROW_ON_ERROR),true));
paperCheck($sheet['figures']===$reopened['figures'],'Embedded graphs lost on save/reopen');
$empty=$sheet;
$empty['questions']=[];
paperCheck(!isset(stemStudioValidateWorksheet($empty)['figures']),'Empty figure map became a JSON list');
$empty['questions'][]=array_replace($sheet['questions'][0],['html'=>'<p>See #stem-worksheet-figure-'.array_key_first($sheet['figures']).'</p>']);
paperCheck(!isset(stemStudioValidateWorksheet($empty)['figures']),'Plain text counted as an image');
$missing=$sheet;
unset($missing['figures']);
try {
    stemStudioValidateWorksheet($missing);
    throw new RuntimeException('A worksheet with missing image data passed validation');
} catch (InvalidArgumentException $error) {
    paperCheck(str_contains($error->getMessage(),'figure is missing'),'The missing image needs an actionable warning');
}
$images=[];
foreach ($items as $i=>$item) {
    $compiled=stemStudioCompileQuestion($item,true);
    $live=stemStudioRender($DBH,$compiled,7,true,false);
    paperCheck(empty($live['errors']) && !isset($live['jsparams']['ans']) &&
        str_contains(json_encode($live['jsparams']['scripts']),'window.'.$item['type'].'Start.apply') &&
        str_contains($live['html'],'<input') &&
        !str_contains($live['html'],'#stem-worksheet-figure-'),'Native controls were replaced outside the worksheet');
    $question=$sheet['questions'][$i];
    paperCheck(!preg_match('/<(script|canvas|iframe|input|select|button|object|embed)\b/i',$question['html']) &&
        !str_contains($question['html'],'initstack') && !str_contains($question['html'],'data:image') &&
        str_contains($question['html'],$item['prompt']),'Unwanted controls or missing prompt on paper');
    paperCheck(stemStudioWorksheetHtml($question['html'])===$reopened['questions'][$i]['html'],'Unstable worksheet cleanup');
    $images[]=paperImage($reopened,$i);
}
[$line,$plane,$grid,$tri,$single]=array_column($sheet['questions'],'html');
foreach (['Time (weeks)','Height (cm)','0 to 4 in steps of 1','0 to 10 in steps of 1','A (0, 4)',
    'B (1, ____)','C (2, ____)','D (3, ____)','Join consecutive points'] as $text)
    paperCheck(str_contains($line,$text),'Lost graph detail '.$text);
paperCheck(str_contains($plane,'-8 to 8') && str_contains($plane,'label A, B'),'Plain grid range or letters');
paperCheck(str_contains($grid,'0 to 16') && str_contains($grid,'4, 11, 9, 4') &&
    str_contains($grid,'Rows count down') && !str_contains($grid,'Starting area'),'Public row/column outline changed');
paperCheck(str_contains($tri,'B starts at (5, 7)') && str_contains($tri,'offset from -10 to 20') &&
    str_contains($tri,'height from 0 to 20') && !str_contains($tri,'Starting area'),'Triangle bounds or visibility changed');
paperCheck(str_contains($single,'-3 to 3 in steps of 0.25') && str_contains($single,'-2 to 4 in steps of 0.5') &&
    str_contains($single,'P (-0.25, 1.5)') && str_contains($single,'Q (____, 1.5)') &&
    str_contains($single,'unconnected') && !str_contains($single,'Join consecutive points'),'Isolated point was connected');
foreach (['B (1, 6)','A (-3, 1)','4, 10, 8, 4','(3, 4)','Q (0.25, 1.5)'] as $i=>$secret) {
    $q=$sheet['questions'][$i];
    paperCheck(str_contains($q['key'],$secret) && !str_contains($q['html'],$secret),'A key was lost or printed on the student page');
}

// Assert actual pixels, including the public marker, an unanswered point,
// the center axes, first side arrow, and fixed base of the triangle.
paperCheck(paperInk($images[0],48,386) && !paperInk($images[0],253,274) && !paperInk($images[0],458,162),
    'Plant graph drew a hidden point or omitted its given');
paperCheck(!paperInk($images[1],248,330) && !paperInk($images[1],608,650),'The blank grid contains a target');
paperCheck(paperInk($images[2],348,246) && !paperInk($images[2],448,406),'Wrong starting side or solution shown');
paperCheck(paperInk($images[3],328,610) && paperInk($images[3],608,610) && paperInk($images[3],468,414) &&
    !paperInk($images[3],412,498),'Triangle pixels changed or solution shown');
paperCheck(paperInk($images[4],370,317) && !paperInk($images[4],424,317),'The fixed point or reflected blank moved');

$updated=$items;
$updated[0]['targets'][1]=[1,9,77];
$updated[1]['targets'][0]=[-4,3,2];
$updated[2]['solution']=[3,12,8,2];
$updated[3]['solution']=['offset'=>8,'height'=>11];
$updated[4]['targets'][1]=[0.75,1.5,2];
paperLoad($updated);
$other=stemStudioWorksheetSeed($DBH,1,1,0);
paperCheck(array_column($other['questions'],'html')===array_column($sheet['questions'],'html') &&
    $other['figures']===$sheet['figures'],'A private solution or weight affected student content');
foreach ($other['questions'] as $i=>$q) paperCheck($q['key']!==$sheet['questions'][$i]['key'],'Unchanged teacher key '.$i);

// A preset sharing one figure should use a single embedded asset.
paperLoad([$plant,$plant]);
$duplicate=stemStudioWorksheetSeed($DBH,1,1);
paperCheck(count($duplicate['figures'])===1,'Identical diagrams should share embedded bytes');
$imagesBefore=$duplicate['figures'];
$native=$DBH->query('SELECT * FROM imas_questionset WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$render=stemStudioPaperRender($DBH,$native,7,$imagesBefore);
paperCheck(!isset($render['jsparams']['ans']) && !isset($render['jsparams']['scripts'][0]) &&
    $duplicate['figures']===$imagesBefore,'Paper pass included answer data or a live widget');
$limit=new StemStudioPaperGraph([['data'=>str_repeat('a',2000000)]]);
$plain=$limit->points('AB',0,8);
paperCheck(str_contains($plain,'separate sheet of graph paper') && str_contains($plain,'0 to 8') &&
    !str_contains($plain,'<img') && count($limit->figures)===1,'Sheet media allowance exceeded');
$full=new StemStudioPaperGraph(array_fill(0,150,['data'=>'']));
paperCheck(str_contains($full->outline([4,11,9,4],false),'separate sheet of graph paper') &&
    count($full->figures)===150,'Maximum figure count exceeded');

// A malformed graph cannot inject an image or expose hidden model fields.
$paper=new StemStudioPaperGraph([]);
$bad=$plant['graph'];
$bad['targets']=$plant['targets'];
paperCheck($paper->points('ABCD',null,null,$bad)==='' && $paper->points('AA',0,10)==='' &&
    $paper->points('AB',0,11)==='' && $paper->outline([0,1,2,3,4],true)==='' &&
    $paper->triangle(101,0,0,true)==='' && $paper->triangle(3,NAN,0,false)==='' && !$paper->figures,
    'Unvalidated public geometry was rendered');
$bad=$plant['graph'];
$bad['x']['label']='<img src=example>';
paperCheck($paper->points('ABCD',null,null,$bad)==='' && !$paper->figures,'Raw HTML accepted as label');
$special=$plant;
$special['graph']['x']['label']='Cost $goal & "fee"';
$special['graph']['y']['label']='ΔT (°C)';
$outline['showMeasurements']=$triangle['showMeasurements']=true;
paperLoad([$special,$outline,$triangle]);
$shown=stemStudioWorksheetSeed($DBH,1,1);
$visible=html_entity_decode(strip_tags($shown['questions'][0]['html']),ENT_QUOTES,'UTF-8');
paperCheck(str_contains($visible,'Cost $goal & "fee"') && str_contains($visible,'ΔT (°C)') &&
    !str_contains($visible,'Array') && !str_contains($visible,'B (1, 6)'),'Literal public labels changed');
foreach ([1,2] as $i) {
    $html=$shown['questions'][$i]['html'];
    paperCheck(str_contains($html,'Starting area 35 square units') && str_contains($html,'Starting perimeter'),
        'Public starting measurements are missing');
}

// In the graph player consecutive given points are already joined. Unknown
// points break the line. In isolated-point mode there are no segments.
$chain=$plant;
$chain['graph']['locks']=[[0,4],[1,6],[2,null],[3,8]];
$dots=$chain;
$dots['graph']['connect']=false;
paperLoad([$chain,$dots]);
$linked=stemStudioWorksheetSeed($DBH,1,1);
$joined=paperImage($linked,0);
$disjoint=paperImage($linked,1);
paperCheck(paperInk($joined,150,330) && !paperInk($disjoint,128,370) && !paperInk($joined,458,218),
    'The paper line skipped a missing vertex or joined isolated points');

if (in_array('--starters',$argv,true)) {
    $list=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    $starters=array_values(array_filter($list,static fn($q)=>in_array($q['type'],['figurepoints','figuregrid','figuretriangle'],true)));
    $growth=array_search('Line graph of plant growth',array_column($starters,'title'),true);
    paperCheck($growth!==false && count($starters)>=11,'Starter set is incomplete');
    paperLoad($starters);
    $generated=stemStudioValidateWorksheet(stemStudioWorksheetSeed($DBH,1,1,0));
    foreach ($starters as $i=>$item) {
        paperImage($generated,$i);
        paperCheck(trim($generated['questions'][$i]['key'])!=='' && !str_contains($generated['questions'][$i]['html'],'<input'),
            'Incomplete worksheet for '.$item['title']);
    }
    paperCheck($generated['questions'][$growth]['key']===$sheet['questions'][0]['key'] &&
        str_contains($generated['questions'][$growth]['html'],array_key_first($sheet['figures'])),
        'The actual plant starter differs from its verified paper graph');
    echo count($starters)." plotting and construction starters checked\n";
}

// A three-point, twelve-column table uses all eighty answer positions.
// Check native grading and the actual printed key against the same input.
$wide=paperTableFixture();
paperLoad([$wide]);
$check=stemStudioCheckDraft($DBH,['questions'=>[$wide]],true)[0];
paperCheck(($check['seeds']??null)===[7,99,4242] && ($check['scoredParts']??null)===72 &&
    substr_count($check['html'],'<textarea')===8,'Teacher preview lost automatic or written cells');
$responses=$keyLines=[];
foreach (stemStudioTableAnswerCells($wide) as $i=>$cell) {
    $kind=stemStudioTableCellKind($cell);
    $response=$display=$cell['answer'];
    if ($kind['kind']==='choice') {
        $choice=array_search($cell['answer'],$cell['options'],true);
        $response=(string)$choice;
        $display=chr(65+$choice).': '.$cell['answer'];
    } elseif ($kind['kind']==='number') {
        $response=$display=(string)$kind['value'];
    } elseif ($kind['kind']==='prose') {
        $response='I used the recorded evidence.';
        $display='Teacher review';
    }
    $responses['qn'.(1000+$i)]=$response;
    $keyLines[]='Part '.($i+1).'. '.$display;
}
foreach ([0=>[],1=>$responses] as $score=>$inputs) {
    $trial=stemStudioTrial($DBH,$wide,$inputs,true)['parts'];
    paperCheck(count($trial)===80 && abs(array_sum(array_column($trial,'points'))-3)<1e-10,'Trial points changed');
    foreach ($trial as $i=>$part) {
        paperCheck($part['credit']===($i%10===9?null:(float)$score) && $part['points']===0.0375,
            'Unexpected trial credit or share at cell '.($i+1));
    }
}
foreach ([null,0,1] as $edition) {
    $sheet=stemStudioWorksheetSeed($DBH,1,1,$edition);
    $reopened=stemStudioValidateWorksheet(json_decode(json_encode($sheet,JSON_THROW_ON_ERROR),true));
    paperCheck($reopened===$sheet && stemStudioValidateWorksheet($reopened)===$reopened,'Table changed on reopen');
    $question=$reopened['questions'][0];
    paperCheck($question['points']===3.0 && $question['parts']===array_fill(0,80,0.0375),'Changed 80 equal point shares');
    paperCheck(explode("\n",$question['key'])===$keyLines,'Paper key does not agree with native answer order');
    $html=$question['html'];
    paperCheck(!preg_match('/private prediction|Teacher review|Alloy [A-H]|<input|<select|<textarea/i',$html),
        'Private key or live control reached the student table');
    $doc=new DOMDocument();
    $doc->loadHTML('<meta charset="utf-8">'.$html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
    $xpath=new DOMXPath($doc);
    $marks=$xpath->query('//tbody/tr/td/small[@class="studio-paper-part"]');
    paperCheck($marks->length===80 && $xpath->query('//tbody/tr/td/span[@class="studio-paper-line"]')->length===72 &&
        $xpath->query('//thead/tr/th')->length===12 && $xpath->query('//tbody/tr/th[@scope="row"]')->length===8,
        'Paper table lost a field, header or given row label');
    foreach ($marks as $i=>$mark) {
        paperCheck(trim($mark->textContent)===($i+1).'.','Field number drift at cell '.($i+1));
        if ($i%10===0) {
            $options=$xpath->query('.//ol/li',$mark->parentNode);
            paperCheck(array_map(static fn($li)=>trim($li->textContent),iterator_to_array($options))===['Solid','Liquid','Gas'],
                'Dropdown choices changed in print');
        }
        if ($i%10===7) paperCheck(str_contains($mark->parentNode->textContent,'g/cm³'),'Density unit lost in print');
    }
}

// The maximum field count plus the printed part numbers can make a valid
// key longer than 10,000 characters. Long dropdowns expand the HTML too.
$longText=$longChoices=$wide;
$options=[
    'The result strongly supports the prediction because the response rose in every group.',
    'The result weakly supports the prediction because the response rose in most groups.',
    'The result is inconclusive because the measured difference is smaller than the uncertainty.',
    'The control and treatment groups have the same mean and the same spread of the measurements.',
    'The control group has the higher average response after the full observation period.',
    'The treatment group has the higher average response after the full observation period.'
];
for ($r=1;$r<=8;$r++) for ($c=2;$c<12;$c++) {
    $longText['table']['rows'][$r][$c]=['grading'=>'text','answer'=>str_pad("Code $r-$c ",119,'AGCT')];
    $longChoices['table']['rows'][$r][$c]=['options'=>$options,'answer'=>$options[($r+$c)%6]];
}
paperLoad([$longText,$longChoices]);
$longSheet=stemStudioWorksheetSeed($DBH,1,1);
[$textPage,$choicePage]=$longSheet['questions'];
paperCheck(mb_strlen($textPage['key'])>10000 && str_ends_with($textPage['key'],$longText['table']['rows'][8][11]['answer']),
    'Long table key lost the last answer');
paperCheck(mb_strlen($choicePage['html'])>60000 && substr_count($choicePage['html'],'<li>')===480 &&
    !str_contains($choicePage['html'],'for="qn'),'Long table choices are missing or refer to deleted inputs');
paperCheck(stemStudioValidateWorksheet(json_decode(json_encode($longSheet,JSON_THROW_ON_ERROR),true))===$longSheet,
    'Long table key or printable options failed the roundtrip');

// No partial asset publication and no paper scope leaking through the
// renderer, even when the underlying question fails mid-render.
$broken=$native;
$broken['qtext']=new stdClass();
$failed=false;
$cache=[];
try {
    stemStudioPaperRender($DBH,$broken,7,$cache);
} catch (TypeError $e) {
    $failed=true;
}
paperCheck($failed && !$cache && !isset($GLOBALS['stemStudioPaperGraph']),'Failed render leaked paper state');
paperCheck(!preg_match('/Caught error|Warning|Notice|Deprecated/',$engineNoise),substr($engineNoise,0,300));
echo "$checks native paper graph, table and version checks passed\n";
