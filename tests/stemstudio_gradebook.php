<?php
// Run with php tests/stemstudio_gradebook.php (PDO SQLite, GD, mbstring,
// symlinks and proc_open). The real V2 endpoints run in fresh CLI processes.
// Login and CSRF are outside this fixture. Each request starts with synthetic
// session roles and a disposable SQLite database, never an install config.
if (PHP_SAPI!=='cli') exit(2);
$root=dirname(__DIR__);
set_error_handler(static function($errno,$message,$file,$line) {
    if (!(error_reporting()&$errno)) return false;
    throw new ErrorException($message,0,$errno,$file,$line);
});
$imasroot='';
$CFG=[];
$courseUIver=$assessUIver=2;
$latepasshrs=24;
$courseenddate=2000000000;
$_SERVER['HTTP_HOST']='localhost';
$_SERVER['REMOTE_ADDR']='127.0.0.1';
$_SERVER['REQUEST_METHOD']='POST';
$_SESSION=['graphdisp'=>1,'mathdisp'=>2,'userprefs'=>['graphdisp'=>1,'mathdisp'=>2,'drawentry'=>1]];
require_once "$root/includes/sanitize.php";
require_once "$root/assessment/interpret5.php";
require_once "$root/assessment/macros.php";
require_once "$root/assess2/AssessInfo.php";
require_once "$root/assess2/AssessRecord.php";

class GradebookFixtureDB extends PDO {
    public function exec(string $statement): int|false {
        if ($statement==='SET TRANSACTION ISOLATION LEVEL READ COMMITTED') return 0;
        return parent::exec($statement);
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {
        // SQLite has no row locks. This test runs one request at a time.
        $query=preg_replace('/ (FOR UPDATE|LOCK IN SHARE MODE)$/D','',$query);
        $query=strtr($query,['IF('=>'iif(','INSERT IGNORE INTO'=>'INSERT OR IGNORE INTO',
            'DEFAULT(license)'=>'1','CONCAT(LastName, ",", FirstName)'=>"LastName || ',' || FirstName"]);
        return parent::prepare($query,$options);
    }
}
// validate.php normally supplies course roles and the user's date formatter.
function tzdate($format,$time) { return gmdate($format,$time); }
if (($argv[1]??'')==='--request') {
    [$dir,$endpoint,$userid,$_GET,$_POST]=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
    if (!in_array($endpoint,['loadassess','startassess','autosave','scorequestion','endassess','getscores','savework','gbclearattempt','gbloadassess','gbloadassessver','gbloadquestionver','gbsave'],true)) exit(2);
    if (!preg_match('~^'.preg_quote(sys_get_temp_dir(),'~').'/gradebook-[a-f0-9]{18}$~D',$dir)) exit(2);
    $DBH=new GradebookFixtureDB("sqlite:$dir/attempts.db");
    if ($userid===80) {
        $myrights=40;
        $teacherid=$userid;
    } elseif ($userid===81) {
        $myrights=20;
        $tutorid=$userid;
    } elseif (in_array($userid,[200,201],true)) {
        $myrights=10;
        $studentid=$userid;
        $userfullname='Student '.$userid;
        $studentinfo=['latepasses'=>0,'timelimitmult'=>1];
    } else $myrights=0;
    $coursemsgset=0;
    $_SERVER['REQUEST_URI']="/assess2/$endpoint.php";
    $_SERVER['REQUEST_METHOD']=in_array($endpoint,['loadassess','getscores','gbloadassess','gbloadassessver','gbloadquestionver'])?'GET':'POST';
    if (getenv('STEM_TEST_JUDGE')!==false) require "$root/tests/fixtures/stemstudio/ai-judge.php";
    chdir("$dir/assess2");
    if (realpath('../init.php')!==realpath($dir).'/init.php' || filesize('../init.php')!==0) exit(2);
    require "$root/assess2/$endpoint.php";
    exit;
}
function gradebookRequest(string $endpoint,int $actor,int $requested,array $post=[],int $qn=0): array {
    global $aid,$cid;
    $query=['aid'=>$aid,'cid'=>$cid,'uid'=>$requested,'qn'=>$qn,'ver'=>0,'practice'=>0];
    return json_decode(gradebookWire($endpoint,$actor,$query,$post),true,64,JSON_THROW_ON_ERROR);
}
// Preserve the actual JSON object/array shapes for the compiled V2 app.
function gradebookWire(string $endpoint,int $actor,array $query,array $post): string {
    global $dir;
    $proc=proc_open([PHP_BINARY,'-d','extension_dir='.ini_get('extension_dir'),'-d','allow_url_fopen=0',__FILE__,'--request'],
        [['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
    fwrite($pipes[0],json_encode([$dir,$endpoint,$actor,$query,$post],JSON_THROW_ON_ERROR));
    fclose($pipes[0]);
    $body=stream_get_contents($pipes[1]);
    $errors=stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($proc)!==0 || $errors!=='') throw new RuntimeException($errors.substr($body,0,900));
    return $body;
}
$dir=sys_get_temp_dir().'/gradebook-'.bin2hex(random_bytes(9));
mkdir($dir,0700);
register_shutdown_function(static function () use ($dir) {
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isLink() || !$file->isDir()) unlink($file->getPathname());
        else rmdir($file->getPathname());
    }
    rmdir($dir);
});
mkdir("$dir/assess2");
touch("$dir/init.php");
foreach (['common_start','AssessInfo','AssessRecord','AssessUtils','AssessClaim','AssessStandalone'] as $name)
    symlink("$root/assess2/$name.php","$dir/assess2/$name.php");
$DBH=new GradebookFixtureDB("sqlite:$dir/attempts.db");
$DBH->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$userid=$teacherid=80;
$myrights=40;
$cid=3;
$aid=44;
// Exercise the real upload path without writing to the app's qimages folder.
mkdir("$dir/assessment/qimages",0700,true);
symlink("$root/assessment/DecimalComparison.php","$dir/assessment/DecimalComparison.php");
mkdir("$dir/includes");
symlink("$root/img","$dir/img");
foreach (['stemstudioauthor','stemstudiofigures','stemstudiorubrics','stemstudiotablepicture'] as $name)
    copy("$root/includes/$name.php","$dir/includes/$name.php");
foreach (['quickassessmentquestions','stemstudioactivities','stemstudiotarget','stemstudioangle','stemstudiomolecule','stemstudiotriangle','stemstudiogrid','stemstudiopoints','stemstudioplot','stemstudiooptional','stemstudiobalancefields','worksheetparts','worksheetlabelcontext','worksheetfigurecontext','worksheetprintednames','worksheetcredit','worksheetresponseplan','worksheetprecision','worksheetroundingrules','worksheetmoneyrules','stemstudioverify',
    'worksheetproofdisplay','worksheetpractice','stemstudioangleredraw','stemstudiosketch','TeacherAuditLog','stemstudio','stemstudiopublished','updateptsposs','viddatautil'] as $name)
    symlink("$root/includes/$name.php","$dir/includes/$name.php");
require_once "$dir/includes/stemstudioauthor.php";
$views=[];
foreach (['sphere','cone','cylinder'] as $i=>$name) {
    $id=stemStudioSaveImage(file_get_contents("$root/img/studio/$name.png"));
    $views[]=['id'=>$id,'alt'=>$name,'credit'=>[0,40,100][$i]];
}
$triangle=['type'=>'figuretriangle','points'=>4,'prompt'=>'Construct the requested triangle.',
    'triangle'=>['base'=>10,'offset'=>5,'height'=>7],'solution'=>['offset'=>-1.25,'height'=>4.75],
    'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'offset','weight'=>1,'tolerance'=>0.1]]];
$grid=['type'=>'figuregrid','points'=>4,'prompt'=>'Adjust the outline to meet both measurements.',
    'grid'=>[2,7,9,14,14,2],'solution'=>[3,8,8,13,13,3],
    'criteria'=>[['measure'=>'area','weight'=>3,'tolerance'=>0],['measure'=>'perimeter','weight'=>1,'tolerance'=>0]]];
$plot=['type'=>'figurepoints','prompt'=>'Plot the locations from your worksheet.','points'=>8,
    'labels'=>'ABC','min'=>-6,'max'=>6,'targets'=>[[-2,3,1],[4,-6,2],[0,0,1]]];
$extreme=['type'=>'figurepoints','prompt'=>'Plot all twelve locations.','points'=>1,
    'labels'=>'ABCDEFGHIJKL','min'=>0,'max'=>6,'scoring'=>'axis',
    'targets'=>array_map(static fn($i)=>[intdiv($i,6),$i%6,$i===0?1:100],range(0,11))];
$graph=['type'=>'figurepoints','prompt'=>'Plot the readings in letter order.','points'=>8,'labels'=>'ABCD',
    'graph'=>['x'=>['label'=>'Time (s)','min'=>-1.5,'max'=>6.5,'step'=>0.5,'divisions'=>2],
        'y'=>['label'=>'Temperature (°C)','min'=>-3,'max'=>3,'step'=>1,'divisions'=>4],
        'locks'=>[[0,null],[null,null],[null,-0.25],[1.5,1.75]]],
    'targets'=>[[0,0.25,1],[3.25,-0.5,2],[-1.25,-0.25,1],[1.5,1.75,100]]];
$items=[
    ['type'=>'plantcell','prompt'=>'Select the requested structures.','targets'=>['wall','nucleus','membrane','chloroplast'],
        'partial'=>true,'partWeights'=>['wall'=>4,'nucleus'=>2,'membrane'=>1,'chloroplast'=>3],'points'=>10],
    ['type'=>'figuretarget','prompt'=>'Mark the structure.','targetImage'=>['id'=>'cell-diagram','alt'=>'Cell'],
        'zones'=>[['shape'=>'rectangle','x'=>50,'y'=>20,'rx'=>8,'ry'=>10,'credit'=>100],
            ['shape'=>'rectangle','x'=>74,'y'=>85,'rx'=>4,'ry'=>3,'credit'=>25]],'points'=>4],
    ['type'=>'figureviews','prompt'=>'Select the requested solid.','views'=>$views,'points'=>5],
    ['partial'=>true]+$triangle,
    ['partial'=>false,'showMeasurements'=>false]+$triangle,
    ['partial'=>true,'showMeasurements'=>true]+$grid,
    ['partial'=>false,'showMeasurements'=>false]+$grid,
    ['scoring'=>'point']+$plot,
    ['scoring'=>'axis']+$plot,
    ['scoring'=>'all']+$plot,
    $extreme,
    ['scoring'=>'axis']+$graph,
    ['scoring'=>'point']+$graph,
    ['type'=>'flower3d','prompt'=>'Find the three requested structures.','points'=>10,
        'targets'=>['stalk','stigma','anther'],'partial'=>true,'partWeights'=>['anther'=>5,'stalk'=>2,'stigma'=>3]],
    ['type'=>'figureangle','prompt'=>'Draw the requested angle.','points'=>10,
        'angle'=>['mode'=>'draw','start'=>30,'side'=>'left','scale'=>'double','step'=>5,'readout'=>true],
        'target'=>125,'tolerance'=>0,'near'=>['tolerance'=>5,'percent'=>70]],
    ['type'=>'figureangle','prompt'=>'Measure angle BAC.','points'=>4,
        'angle'=>['mode'=>'measure','start'=>0,'side'=>'right','scale'=>'ticks','step'=>1,'readout'=>false],
        'targetImage'=>['id'=>'triangle-centres','alt'=>'Blue triangle ABC.'],
        'target'=>67,'tolerance'=>1,'near'=>['tolerance'=>3,'percent'=>25]],
];
function gradebookRow(PDO $db,string $table,array $data): void {
    $keys=implode(',',array_keys($data));
    $db->exec("CREATE TABLE IF NOT EXISTS $table ($keys)");
    $db->prepare("INSERT INTO $table VALUES (".implode(',',array_fill(0,count($data),'?')).")")->execute(array_values($data));
}
gradebookRow($DBH,'imas_assessments',[
    'id'=>$aid,'courseid'=>$cid,'name'=>'Figure lab','itemorder'=>'','viddata'=>'','ver'=>2,'avail'=>1,
    'startdate'=>1,'enddate'=>2000000000,'reviewdate'=>0,'defattempts'=>1,'defregens'=>1,
    'defpenalty'=>'0','defregenpenalty'=>'0','defpoints'=>1,'shuffle'=>0,'password'=>'','showtips'=>1,
    'displaymethod'=>'full','submitby'=>'by_question','showans'=>'never','showscores'=>'never',
    'scoresingb'=>'manual','ansingb'=>'manual','viewingb'=>'immediately','minscore'=>0,'timelimit'=>0,'overtime_grace'=>0,
    'eqnhelper'=>0,'noprint'=>0,'intro'=>'','summary'=>'','extrefs'=>'','msgtoinstr'=>0,'posttoforum'=>0,
    'ptsposs'=>0,'allowlate'=>0,'LPcutoff'=>0,'showwork'=>0,'showhints'=>0,'isgroup'=>0,
    'endmsg'=>'','istutorial'=>0,'retakewait'=>0,'reqscorejson'=>'','tutoredit'=>2
]);
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid,ownerid,kind,revision INTEGER,document,modified,
    PRIMARY KEY(assessmentid,ownerid,kind))');
$DBH->exec('CREATE TABLE imas_library_items (libid,qsetid,ownerid,lastmoddate)');
$DBH->exec("CREATE TABLE imas_questions (id INTEGER PRIMARY KEY,assessmentid,questionsetid,points REAL,showhints,
    attempts DEFAULT 9999, penalty TEXT DEFAULT '0', regen DEFAULT 1, showans TEXT DEFAULT '0',
    showwork DEFAULT 0,withdrawn DEFAULT 0,category DEFAULT '',rubric DEFAULT 0,extracredit DEFAULT 0)");
$DBH->exec('CREATE TABLE imas_questionset (id INTEGER PRIMARY KEY,uniqueid,adddate,lastmoddate,
    description,ownerid,author,userights,qtype,control,qtext,qcontrol,answer,solution,extref,ancestors,
    ancestorauthors,otherattribution,isrand,license DEFAULT 1,solutionopts DEFAULT 0,hasimg DEFAULT 0,
    deleted DEFAULT 0,replaceby DEFAULT 0,a11yalt DEFAULT 0,a11yalttype DEFAULT 0,avgtime DEFAULT 0,broken DEFAULT 0,
    meanscoren DEFAULT 1,varscore DEFAULT 1,meanscore DEFAULT 0,meantimen DEFAULT 1,meantime DEFAULT 1,vartime DEFAULT 1)');
$DBH->exec('CREATE TABLE imas_assessment_records (userid,assessmentid,agroupid INTEGER,lti_sourcedid,starttime INTEGER,
    ver INTEGER,status INTEGER,status2 INTEGER,scoreddata BLOB,practicedata BLOB,timeontask INTEGER DEFAULT 0,
    lastchange INTEGER DEFAULT 0,score REAL DEFAULT 0,timelimitexp INTEGER DEFAULT 0,PRIMARY KEY(userid,assessmentid))');
$DBH->exec('CREATE TABLE imas_assess_claims (userid,assessmentid,sessionid,lastseen)');
$DBH->exec('CREATE TABLE imas_content_track (userid,courseid,type,typeid,viewtime,info)');
$DBH->exec('CREATE TABLE imas_exceptions (userid,assessmentid,itemtype,startdate,enddate,islatepass,is_lti,
    exceptionpenalty,exceptionpenaltyinterval,exceptionpenaltyscope,manualexceptionend,waivereqscore,timeext,attemptext)');
$DBH->exec('CREATE TABLE imas_firstscores (courseid,qsetid,score,scoredet,timespent)');
$DBH->exec('CREATE TABLE imas_teacher_audit_log (userid,courseid,action,itemid,metadata)');
$DBH->exec('CREATE TABLE imas_rubrics (id,rubrictype,rubric)');
$DBH->exec('CREATE TABLE imas_excused (id,userid,type,typeid)');
gradebookRow($DBH,'imas_gbscheme',['courseid'=>$cid,'defgbmode'=>0,'usersort'=>0]);
foreach ([200,201] as $learner) {
    gradebookRow($DBH,'imas_users',['id'=>$learner,'FirstName'=>'Student','LastName'=>(string)$learner]);
    gradebookRow($DBH,'imas_students',['userid'=>$learner,'courseid'=>$cid,'latepass'=>0,'timelimitmult'=>1,'section'=>'','locked'=>0]);
}
$checks=0;
gradebookRow($DBH,'imas_users',['id'=>$teacherid,'FirstName'=>'Test','LastName'=>'Teacher']);
// Focused session tests can reuse these isolated V2 requests and the
// disposable database with their own questions and grading assertions.
if (defined('GRADEBOOK_FIXTURE_ITEMS')) {
    $items=GRADEBOOK_FIXTURE_ITEMS;
    if (is_callable($items)) $items=$items();
}
$draft=stemStudioNormalizeDraft(['title'=>'Figure lab','questions'=>$items]);
$stored=stemStudioSave($DBH,$aid,$teacherid,'draft',0,$draft);
$published=stemStudioPublishDraft($DBH,$cid,$aid,$teacherid,$stored['revision']);
gradebookCheck($published['saved']['document']['published']===range(1,count($items)) &&
    stemStudioLoad($DBH,$aid,$teacherid,'draft')['document']['questions']===$items,'Teacher draft changed on assignment');
if (defined('GRADEBOOK_FIXTURE_ITEMS')) return;
// Retry two legacy plots, a decimal graph, a weighted flower and a drawing.
$DBH->exec('UPDATE imas_questions SET attempts=2 WHERE id IN (8,11,12,14,15)');
function gradebookCheck(bool $ok,string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function checkFigureView(array $question,int $number,string $answer,?float $points,bool $reveal): void {
    global $dir,$items;
    $plotKey='A (-2, 3), B (4, -6), C (0, 0)';
    $graphKey='A (0, 0.25), B (3.25, -0.5), C (-1.25, -0.25), D (1.5, 1.75)';
    $flowerParts=plantpartdata(true);
    $flowerKey=implode(', ',array_map(static fn($i)=>'Part '.$i.' ('.$flowerParts[$i-1]['name'].')',[10,5,3]));
    $keys=['Part 7 (Cell wall), Part 3 (Nucleus), Part 6 (Cell membrane), Part 2 (Chloroplast)',
        '50% across, 20% down','Figure 3','One example for B is (-1.25, 4.75).','One example for B is (-1.25, 4.75).',
        'One example in side order is 3, 8, 8, 13, 13, 3.','One example in side order is 3, 8, 8, 13, 13, 3.',
        $plotKey,$plotKey,$plotKey,
        'A (0, 0), B (0, 1), C (0, 2), D (0, 3), E (0, 4), F (0, 5), G (1, 0), H (1, 1), I (1, 2), J (1, 3), K (1, 4), L (1, 5)',
        $graphKey,$graphKey,$flowerKey,'125°','67° (66° to 68°)'];
    $html=$question['html']??'';
    $payload=json_encode($question,JSON_THROW_ON_ERROR);
    gradebookCheck(empty($question['errors']) && str_contains($html,'name="qn'.$number.'"') &&
        str_contains($html,'value="'.$answer.'"'),'Missing answer or render error on question '.$number);
    // A plain answer box alone can still score if its diagram or script is
    // missing. Verify that each response includes a matching widget mount.
    $kind=$items[$number]['type'];
    $scripts=$question['jsparams']['scripts']??[];
    gradebookCheck(preg_match('/id="('.$kind.'_[a-f0-9]+)"/',$html,$id) &&
        count($scripts)===1 && $scripts[0][0]==='code' && str_contains($scripts[0][1],$id[1]),
        'Missing figure or mismatched initialization script on question '.$number);
    if ($number===2) {
        preg_match_all('~/assessment/qimages/studio-([a-f0-9]{64})\.png~',$html,$images);
        gradebookCheck(count(array_unique($images[0]))===3,'Wrong number of view choices');
        foreach ($images[0] as $i=>$file) {
            gradebookCheck(hash_file('sha256',$dir.$file)===$images[1][$i],'Missing or changed choice image');
        }
    }
    if ($kind==='flower3d' || $kind==='plantcell') {
        $flower=$kind==='flower3d';
        gradebookCheck(preg_match('/plantcellStart\((\{.*\})\);\}\);$/D',$scripts[0][1],$match)===1,
            'Missing 3D identification player');
        $config=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
        $parts=[];
        foreach (plantpartdata($flower) as $i=>$p)
            $parts[]=['id'=>'p'.($i+1),'color'=>$p['color'],'clue'=>$p['clue']];
        $wanted=count($items[$number]['targets']);
        gradebookCheck($config['id']===$id[1] && $config['qn']===$number && $config['count']===$wanted &&
            ($config['flower']??false)===$flower && $config['parts']===$parts &&
            in_array($config['saved'],[[],array_map('intval',explode(',',$answer))],true),
            'A specimen, answer or 3D mount changed across requests');
        gradebookCheck(($question['exact_completion']??false)===true &&
            !preg_match('/partWeights|(?:flower3d|plantcell)(?:weighted|partial|key|score)|\$targets/',$payload)
            && ($reveal || !str_contains($payload,$keys[$number])),'Plant identification policy or key leaked');
    }
    if ($kind==='figureangle') {
        gradebookCheck(preg_match('/window\.FigureAngle\.start\((\{.*\})\);\}\);$/D',$scripts[0][1],$match)===1,
            'Missing native protractor script');
        $config=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
        $expected=['id'=>$id[1],'qn'=>$number,'saved'=>$config['saved'],'angle'=>$items[$number]['angle']];
        if (isset($items[$number]['targetImage'])) {
            $expected['image']=['src'=>'/img/studio/triangle-centres.png','alt'=>'Blue triangle ABC.'];
        }
        gradebookCheck($config===$expected && in_array($config['saved'],['',$answer],true) &&
            ($question['exact_completion']??false)===true,'Protractor config, saved answer or completion policy changed');
        gradebookCheck(!preg_match('/figureangle(?:score|key|partial|credit)|"tolerance"|"near"|"target"/',$payload),
            'Protractor grading data in the learner response');
    }
    if ($kind==='figuretriangle') {
        // The native field can be newer than the saved answer supplied to
        // the widget after an autosave. Check the actual box value above.
        gradebookCheck(preg_match('/window\.figuretriangleStart\.apply\(null,(\[.*\])\);/',$scripts[0][1],$match)===1,
            'Missing native triangle script');
        $args=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
        gradebookCheck(count($args)===4 && $args[0]===$id[1] && $args[1]===$number &&
            in_array($args[2],['',$answer],true) &&
            $args[3]===['base'=>10,'offset'=>5,'height'=>7,'showMeasurements'=>$number===3],
            'Wrong question number, restored point, or public geometry');
        gradebookCheck(!preg_match('/figuretriangle(?:credit|partial|score|key)|\$rules|\$goal|"criteria"/',$payload) &&
            ($reveal || !str_contains($payload,'-1.25')),'Triangle scoring data escaped into a learner view');
    }
    if ($kind==='figuregrid') {
        gradebookCheck(preg_match('/window\.figuregridStart\.apply\(null,(\[.*\])\);/',$scripts[0][1],$match)===1,
            'Missing native grid script');
        $args=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
        gradebookCheck($args===[$id[1],$number,[2,7,9,14,14,2],$number===5],
            'Wrong grid mount, question number, initial shape or measurement visibility');
        gradebookCheck(!preg_match('/figuregrid(?:credit|partial|score|key)|\$rules|\$goal|"criteria"/',$payload) &&
            ($reveal || !preg_match('/3,\s*8,\s*8,\s*13,\s*13,\s*3/',$payload)),
            'Grid scoring data or hidden example escaped into the response');
    }
    if ($kind==='figurepoints') {
        gradebookCheck(preg_match('/window\.figurepointsStart\.apply\(null,(\[.*\])\);/',$scripts[0][1],$match)===1,
            'Missing native plotting script');
        $args=json_decode($match[1],true,8,JSON_THROW_ON_ERROR);
        if (isset($items[$number]['graph'])) {
            gradebookCheck($args===[$id[1],$number,'ABCD',null,null,$items[$number]['graph']] &&
                str_contains($html,'A (0, y), B (x, y), C (x, -0.25), D (1.5, 1.75)'),
                'Lost a public axis, given or partial coordinate on reload');
            gradebookCheck(!preg_match('/figurepointsgraph(?:credit|setup)|\[3\.25,-0\.5,2\]|\[1\.5,1\.75,100\]/',$payload) &&
                ($reveal || !preg_match('/A \(0, 0\.25\)|B \(3\.25, -0\.5\)|C \(-1\.25, -0\.25\)/',$payload)),
                'Graph key or weights escaped before release');
        } else {
            gradebookCheck($args===[$id[1],$number,$items[$number]['labels'],$items[$number]['min'],6],
                'The plot should receive only the field number, mount, letters and bounds');
        }
        gradebookCheck(!preg_match('/figurepoints(?:credit|partial|score|key)|\$goal|"targets"|"scoring"|\[-2,3,1\]|\[1,5,100\]/',$payload) &&
            ($reveal || !str_contains($payload,$keys[$number])),'Point key or scoring policy leaked before release');
        gradebookCheck(($question['exact_completion']??false)===true,'Plot lost its exact completion policy');
        if ($points===null) {
            gradebookCheck(in_array($question['status'],['unattempted','attempted'],true),
                'Plot revealed correctness while scores were withheld');
        }
    }
    preg_match('/<span id="ans\d+" class="hidden">([^<]+)</',$html,$solution);
    gradebookCheck(str_contains($html,'class="autoshowans"')===$reveal &&
        trim($solution[1]??'')===($reveal?$keys[$number]:''),'Incorrect answer release for question '.$number);
    gradebookCheck(!isset($question['jsparams']['ans']) && !preg_match('/plantcellweighted|figuretargetpartial|figureviewspartial|\\$regions|\\$credits/',$payload),
        'Private scoring controls in the learner payload');
    if ($points===null) {
        gradebookCheck(!array_intersect_key($question,array_flip(['score','rawscore','gbscore','gbrawscore'])) &&
            !isset($question['parts'][0]['score']) && !isset($question['parts'][0]['rawscore']) &&
            !preg_match('/\b(?:ansyel|ansred|ansgrn)\b/',$html),'Attempt revealed a hidden score');
    } else {
        // Course points round to cents, but partial credit must stay distinguishable from full credit.
        $raw=$number===10 && str_starts_with($answer,'0,1;')?round(2201/2202,4):$points/$question['points_possible'];
        if (in_array($kind,['figurepoints','plantcell','flower3d','figureangle'],true)) {
            $status=$raw==1?'correct':($raw>0?'partial':'incorrect');
            gradebookCheck($question['status']===$status && (float)$question['rawscore']===(float)$raw,
                'Figure status disagrees with raw credit on question '.$number);
        }
        gradebookCheck((float)$question['gbscore']===$points && (float)$question['score']===$points &&
            (float)$question['gbrawscore']===(float)$raw && (float)$question['parts'][0]['rawscore']===(float)$raw,
            'Wrong question or part grade for question '.$number.' '.json_encode([$question['gbscore'],$question['score'],
                $question['gbrawscore'],$question['parts'][0]['rawscore']]));
    }
}

function gradebookSubmit(int $learner,array $answers,array $previousTries=[]): array {
    $count=count($answers);
    $verification=[];
    foreach ($answers as $qn=>$answer) $verification[$qn]=['regen'=>0,'tries'=>[$previousTries[$qn]??0]];
    $post=['toscoreqn'=>json_encode(array_fill_keys(array_keys($answers),[0])),
        'verification'=>json_encode($verification),
        'lastloaded'=>implode(',',array_fill(0,$count,(time()-2)*1000)),
        'timeactive'=>implode(',',array_fill(0,$count,1500))];
    foreach ($answers as $i=>$answer) $post['qn'.$i]=$answer;
    // A requested student ID is ignored unless the current actor is a teacher.
    return gradebookRequest('scorequestion',$learner,$learner===200?201:200,$post);
}
function checkGradebook(int $actor,int $owner,array $answers,?array $points,bool $reveal): void {
    global $firstAttempts;
    $teacher=$actor===80;
    $requested=$teacher?$owner:($owner===200?201:200);
    $gradebook=gradebookRequest('gbloadassess',$actor,$requested);
    $version=$gradebook['assess_versions'][0];
    $total=$points===null?'N/A':array_sum($points);
    gradebookCheck($gradebook['gbscore']===$total && $version['score']===$total &&
        $gradebook['can_edit_scores']===$teacher,'Wrong total or gradebook permissions for '.$actor);
    foreach ($answers as $number=>$answer) {
        // Both the full gradebook and the separately loaded version must use
        // the same permissions, saved response, first try and score.
        foreach ([$version['questions'][$number][0],gradebookRequest('gbloadquestionver',$actor,$requested,[],$number)] as $q) {
            $tries=isset($firstAttempts[$number])?[$firstAttempts[$number],$answer]:[$answer];
            gradebookCheck($q['other_tries']===[$tries] && $q['try']===count($tries),'Wrong attempt or owner on reload');
            checkFigureView($q,$number,$answer,$points[$number]??null,$reveal);
        }
    }
}

// Two students submit different selections. Both rectangular answers are
// corners, outside the ellipses a legacy key with the same bounds would use.
// Each learner submits the same coordinates to the weighted and strict
// triangles. One offset just misses and one hits the tolerance boundary.
// Student 200 preserves just the perimeter of the L. Student 201 translates
// the entire solution, matching both measures without submitting the key.
// Same answer under all three policies. A is right, B only has x right, C is blank.
// On the twelve-letter plot learner 200 misses one axis of the lightest point.
$partial='-2,3;4,1;-';
$complete='-2,3;4,-6;0,0';
$tail=';0,1;0,2;0,3;0,4;0,5;1,0;1,1;1,2;1,3;1,4;1,5';
// D is entirely given. It earns nothing, even with a high assigned weight.
// A earns its full weight from one axis. B earns half only in axis mode.
$graphPartial='0,0.25;3.25,-0.75;-;1.5,1.75';
$graphComplete='0,0.25;3.25,-0.5;-1.25,-0.25;-';
// Both learners initially pair a correct flower part with a distractor.
// Their retry earns weighted partial and full credit, respectively.
$firstAttempts=[7=>'-2,-3;4,1;-',10=>'1,0'.$tail,11=>'-;-;-;1.5,1.75',13=>'5,8',14=>'124°'];
$attempts=[200=>['7,2','78,88','2','-1.14,4.75','-1.14,4.75','3,7,8,13,13,3','3,7,8,13,13,3',
        $partial,$partial,$partial,'0,1'.$tail,$graphPartial,'','10, 3','120°','64 °'],
    201=>['7,3,6,2','58,30','3','-1.15,4.75','-1.15,4.75','4,9,9,14,14,4','4,9,9,14,14,4',
        $complete,$complete,$complete,'0,0'.$tail,$graphComplete,$graphPartial,'5,10,3','125 °','68°']];
$earned=[200=>[7,1,2,3,0,1,0,2,4,0,1,4,0,7,7,1],201=>[10,4,5,4,4,4,4,8,8,8,1,8,2,10,10,4]];
foreach ($attempts as $learner=>$answers) {
    $start=gradebookRequest('startassess',$learner,$learner);
    gradebookCheck($start['points_possible']===100 && count($start['questions'])===count($items),'Failed to start a real attempt');
    foreach ($start['questions'] as $number=>$q) checkFigureView($q,$number,'',null,false);
    // Autosave incomplete edits, reload in a fresh request, then change
    // every response. A stale autosave must not replace a submitted answer.
    $edits=$learner===200?['1','15,16','1','0,0','-2.5,4.25','1,7,9,14,14,2','2,6,9,14,14,2']:
        ['3','10,10','2','-3,5.75','20,20','2,7,8,14,14,2','2,7,9,15,14,2'];
    array_push($edits,'-;4,1;-','-2,3;-;-','-;-;0,1','2,3'.str_repeat(';-',11),
        '-;1.25,-2.5;-;1.5,1.75','0,-1.25;-;4.5,-0.25;-','10, 5','0','58°');
    $form=[
        'autosave-tosaveqn'=>json_encode(array_fill(0,count($edits),[0])),
        'autosave-lastloaded'=>json_encode(array_fill(0,count($edits),(time()-1)*1000)),
        'autosave-verification'=>json_encode(array_fill(0,count($edits),['regen'=>0,'tries'=>[0]])),
        'autosave-timeactive'=>json_encode(array_fill(0,count($edits),1000))
    ];
    foreach ($edits as $i=>$value) $form['qn'.$i]=$value;
    $autosave=gradebookRequest('autosave',$learner,$learner,$form);
    gradebookCheck(($autosave['autosave']??'')==='done' && empty($autosave['warning']),'Failed to autosave changes');
    $reopen=gradebookRequest('startassess',$learner,$learner);
    foreach ($edits as $i=>$value) {
        checkFigureView($reopen['questions'][$i],$i,$value,null,false);
        gradebookCheck($reopen['questions'][$i]['try']===0,'Autosave counted as a try');
    }
    $first=gradebookSubmit($learner,[0=>$answers[0]]+$firstAttempts);
    checkFigureView($first['questions'][0],0,$answers[0],null,false);
    foreach ($firstAttempts as $i=>$answer) {
        checkFigureView($first['questions'][$i],$i,$answer,null,false);
        gradebookCheck($first['questions'][$i]['try']===1 && $first['questions'][$i]['tries_max']===2,
            'Figure did not keep a retry available');
    }
    $resume=gradebookRequest('startassess',$learner,$learner);
    checkFigureView($resume['questions'][0],0,$answers[0],null,false);
    $remaining=array_slice($answers,1,null,true);
    foreach ($remaining as $i=>$answer) checkFigureView($resume['questions'][$i],$i,$firstAttempts[$i]??$edits[$i],null,false);
    gradebookCheck($resume['questions'][0]['seed']===$start['questions'][0]['seed'],'Reload regenerated the question');
    $stale=gradebookSubmit($learner,[0=>'1']);
    gradebookCheck(($stale['error']??null)==='already_submitted','Stale submission changed the recorded answer');
    $stalePlot=gradebookSubmit($learner,[7=>$edits[7]]);
    gradebookCheck(($stalePlot['error']??null)==='already_submitted','Stale plot used a retry');
    $rest=gradebookSubmit($learner,$remaining,array_fill_keys(array_keys($firstAttempts),1));
    foreach ($remaining as $i=>$answer) checkFigureView($rest['questions'][$i],$i,$answer,null,false);

    $read=$DBH->prepare('SELECT score,scoreddata FROM imas_assessment_records WHERE assessmentid=? AND userid=?');
    $read->execute([$aid,$learner]);
    [$score,$bytes]=$read->fetch(PDO::FETCH_NUM);
    $saved=json_decode(gzuncompress($bytes),true,64,JSON_THROW_ON_ERROR);
    gradebookCheck((float)$score===(float)array_sum($earned[$learner]) && count($saved['submissions'])===2,
        'Unexpected persisted total or submission count');
    foreach ($saved['assess_versions'][0]['questions'] as $number=>$q) {
        $tries=$q['question_versions'][0]['tries'][0];
        $expected=isset($firstAttempts[$number])?[$firstAttempts[$number],$answers[$number]]:[$answers[$number]];
        gradebookCheck(array_column($tries,'stuans')===$expected &&
            $q['score']===$earned[$learner][$number],'Wrong response or credit in compressed record for '.$number);
        if ($number===10) {
            $near=2201/2202;
            $actual=$learner===200?$near:1;
            gradebookCheck($tries[0]['raw']===$near && $tries[1]['raw']===$actual && $q['rawscore']==round($actual,4),
                'Lost weighted precision '.json_encode([$tries[0]['raw'],$tries[1]['raw'],$q['rawscore']]));
        }
        if ($number===11) {
            gradebookCheck($tries[0]['raw']===0 && $tries[1]['raw']===($learner===200?0.5:1),
                'Given coordinates earned credit or free axes lost credit after a retry');
        }
        if ($number===13) {
            gradebookCheck($tries[0]['raw']===0 && $tries[1]['raw']===($learner===200?0.7:1),
                'A flower distractor earned credit or a weighted selection changed on reload');
        }
        if ($number===14) {
            gradebookCheck($tries[0]['raw']===0 && $tries[1]['raw']===($learner===200?0.7:1),
                'An off-tick drawing earned partial credit or the degree sign changed the retry');
        }
    }
    $read->closeCursor();
}

$firstScores=$DBH->query('SELECT score FROM imas_firstscores ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
// First scores are recorded as whole percentages, independent of retry credit.
gradebookCheck(array_map('intval',$firstScores)===[70,0,100,0,0,0,25,40,75,0,25,0,50,0,0,25,
    100,0,100,0,0,0,100,100,100,100,100,100,100,100,25,100],
    'Autosaves or retries distorted first-attempt statistics');
// Once students have started, their assignment and recorded keys are fixed.
try {
    stemStudioPublishDraft($DBH,$cid,$aid,$teacherid,$published['saved']['revision'],$draft);
    throw new RuntimeException('Changed an assignment after attempts began');
} catch (StemStudioConflict $e) {
    gradebookCheck(str_contains($e->getMessage(),'already started') && !$DBH->inTransaction(),
        'Assignment change failed for the wrong reason or left a transaction open');
}
$release=['scores'=>'{}','feedback'=>'{}','releasescore'=>1];
gradebookCheck(gradebookRequest('gbloadquestionver',0,200)===['error'=>'no_access'],'Missing course role accepted');
foreach (['gbloadassess','gbloadassessver','gbloadquestionver','gbsave'] as $endpoint) {
    gradebookCheck(gradebookRequest($endpoint,81,200,$endpoint==='gbsave'?$release:[])===['error'=>'no_access'],
        'Restricted tutor gained gradebook access');
}
gradebookCheck(gradebookRequest('gbsave',200,200,$release)===['error'=>'no_access'],'Student could release own score');
gradebookCheck(gradebookRequest('gbsave',201,200,$release)===['error'=>'no_access'],'Student could release another score');
foreach ($attempts as $learner=>$answers) {
    checkGradebook($learner,$learner,$answers,null,false);
    checkGradebook(80,$learner,$answers,$earned[$learner],true);
}
$released=gradebookRequest('gbsave',80,200,$release);
gradebookCheck($released['gbscore']===array_sum($earned[200]),'Release changed earned points');
checkGradebook(200,200,$attempts[200],$earned[200],true);
checkGradebook(201,201,$attempts[201],null,false);
// Teachers may release scores while withholding the answer key.
$DBH->exec("UPDATE imas_assessments SET ansingb='never'");
checkGradebook(200,200,$attempts[200],$earned[200],false);
gradebookRequest('gbsave',80,200,['releasescore'=>0]+$release);
checkGradebook(200,200,$attempts[200],null,false);
$audit=$DBH->query('SELECT * FROM imas_teacher_audit_log ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
gradebookCheck(count($audit)===2,'Unexpected number of recorded changes');
foreach ($audit as $i=>$event) {
    $details=json_decode($event['metadata'],true,16,JSON_THROW_ON_ERROR);
    gradebookCheck((int)$event['userid']===80 && (int)$event['courseid']===$cid && (int)$event['itemid']===$aid &&
        $event['action']==='Change Grades' && (int)$details['stu']===200 && $details['overrides']['manually_released']===1-$i,
        'Wrong release audit trail');
}
echo "$checks persisted figure attempt, gradebook and answer-release checks passed\n";
