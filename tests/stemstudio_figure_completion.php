<?php
// Offline assessment and embed paths. PHP CLI with PDO SQLite, mbstring and gettext.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figuretriangle');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../assess2/AssessRecord.php';
$isstudent = false; // No writes to first-attempt analytics.
$checks = 0;
function completionCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function completionRow(array $item): array {
    // The views fixture needs no uploaded files. Use the native macros and
    // synthetic IDs directly, so the test never writes into assessment/qimages.
    $q = isset($item['control']) ? $item : stemStudioCompileQuestion(
        $item + ['prompt'=>'Answer using the drawing.', 'points'=>100, 'title'=>'Figure'], true);
    return ['id'=>1, 'qtype'=>'string', 'qtext'=>$q['text'], 'control'=>$q['control'],
        'answer'=>'', 'qcontrol'=>'', 'solution'=>'', 'solutionopts'=>0, 'extref'=>'', 'hasimg'=>0,
        'ownerid'=>1, 'license'=>1, 'userights'=>0, 'deleted'=>0, 'a11yalt'=>0, 'a11yalttype'=>0,
        'avgtime'=>0, 'broken'=>0, 'lastmoddate'=>0];
}

function completionEmbed(array $row, string $answer, string $full, float $earned, bool $figure): void {
    global $DBH;
    $a = new AssessStandalone($DBH);
    $a->setQuestionData(1, $row);
    $a->setState(engineState(7) + ['maxtries'=>4, 'showansafter'=>3]);
    $_POST = ['qn0'=>$answer];
    $score = $a->scoreQuestion(0);
    completionCheck(empty($score['errors']) && $score['raw'][0]==$earned, 'Changed score for '.$answer);
    $first = $a->displayQuestion(0);
    completionCheck(empty($first['errors']) && !isset($first['jsparams']['ans']), 'Unexpected answers or errors');
    completionCheck($a->getState()['scoreiscorrect'][1] === (int)!$figure, 'Embedded completion flag');
    completionCheck(str_contains($first['html'], $figure ? 'ansyel' : 'ansgrn'), 'Embedded score marker');
    completionCheck(str_contains($first['html'], 'autoshowans') === !$figure, 'Answer release on first try');
    completionCheck(empty($first['jsparams']['disabled']), 'Retry should be available');
    $once = $a->getState();
    $_POST = ['qn0'=>$full];
    completionCheck($a->scoreQuestion(0)['raw'][0]==1, 'Full-credit retry');
    $done = $a->displayQuestion(0);
    completionCheck($a->getState()['scoreiscorrect'][1]===1 && str_contains($done['html'],'ansgrn') &&
        str_contains($done['html'],'autoshowans'), 'Full credit should permit configured answer release');
    if (!$figure) return;
    // A teacher may still release the key after three attempts, or never.
    $a->setState($once);
    $_POST = ['qn0'=>$answer];
    $a->scoreQuestion(0);
    completionCheck(!str_contains($a->displayQuestion(0)['html'],'autoshowans'), 'Second incomplete attempt');
    $a->scoreQuestion(0);
    completionCheck(str_contains($a->displayQuestion(0)['html'],'autoshowans'), 'Release at the chosen attempt');
    completionCheck(!str_contains($a->displayQuestion(0, ['showansafter'=>0])['html'],'autoshowans'), 'Never release');
    $a->scoreQuestion(0);
    completionCheck($a->displayQuestion(0)['jsparams']['disabled']===[0], 'Enforce the attempt limit');
}

// Provide only course settings and one unattempted question. AssessRecord
// owns scoring, version state, retry eligibility, metadata and rendering.
function completionRecord(array $row, string $answer, string $full, float $earned, bool $figure): void {
    global $DBH;
    $info = new class($row) {
        public function __construct(public array $row) {}
        public function getSetting($key) {
            return ['id'=>10, 'submitby'=>'by_question', 'showscores'=>'during', 'scoresingb'=>'immediately',
                'original_enddate'=>2000000000, 'earlybonus'=>[0,0], 'retake_penalty'=>['penalty'=>0,'n'=>1],
                'displaymethod'=>'full', 'ansingb'=>'never'][$key] ?? false;
        }
        public function getQuestionSettings($id) {
            return ['questionsetid'=>1, 'tries_max'=>4, 'showans'=>'after_n', 'showans_aftern'=>3,
                'withdrawn'=>0, 'points_possible'=>100, 'retry_penalty'=>0, 'retry_penalty_after'=>1];
        }
        public function getQuestionSetting($id, $key) { return $this->getQuestionSettings($id)[$key] ?? 0; }
        public function getQuestionSetData($id) { return $this->row; }
        public function getLatePenaltyParams() { return []; }
    };
    $record = new AssessRecord($DBH, $info);
    $version = ['qid'=>1,'seed'=>7,'answeights'=>[1],'tries'=>[]];
    $question = ['question_versions'=>[$version],'score'=>0,'rawscore'=>0,'scored_version'=>0];
    $data = ['submissions'=>[1,2],'autosaves'=>[],
        'assess_versions'=>[['status'=>0,'questions'=>[$question]]]];
    (new ReflectionProperty(AssessRecord::class,'data'))->setValue($record, $data);
    (new ReflectionProperty(AssessRecord::class,'assessRecord'))->setValue($record, ['starttime'=>100]);
    $_POST = ['qn0'=>$answer];
    $record->scoreQuestion(0, 1000, 0);
    $result = $record->getQuestionObject(0, true, true, true);
    completionCheck(($result['exact_completion'] ?? false) === $figure, 'Question policy');
    $display=round($earned,4);
    completionCheck($result['rawscore']==$display && $result['parts'][0]['rawscore']==$display &&
        $record->getLastRawResult(0)['raw'][0]==$earned, 'Question, part and live poll raw scores');
    completionCheck($result['status']===($figure ? 'partial' : 'correct') &&
        $record->getScoreIsCorrect()[1][1]===(int)!$figure, 'Attempt status');
    completionCheck(str_contains($result['html'], $figure ? 'ansyel' : 'ansgrn') &&
        !str_contains($result['html'],'autoshowans') && !isset($result['jsparams']['ans']), 'Assessment feedback');
    completionCheck($result['try'] < $result['tries_max'], 'Retry count');
    $gb = $record->getGbQuestionVersionData(0, false, 0);
    completionCheck(($gb['exact_completion'] ?? false)===$figure && $gb['status']===$result['status'],
        'Gradebook version without HTML');
    if ($figure) {
        // Saved attempts from before this change have no completion flag.
        $storage = new ReflectionProperty(AssessRecord::class,'data');
        $older = $storage->getValue($record);
        unset($older['assess_versions'][0]['questions'][0]['question_versions'][0]['exact_completion']);
        $storage->setValue($record, $older);
        $restored = $record->getQuestionObject(0, true, true, false);
        completionCheck($restored['exact_completion'] && $restored['status']==='partial' &&
            $record->getScoreIsCorrect()[1][1]===0, 'Restored attempt must remain partial');
    }
    $_POST = ['qn0'=>$full];
    $record->scoreQuestion(0, 1000, 1);
    $done = $record->getQuestionObject(0, true, true, true);
    completionCheck($done['status']==='correct' && $done['rawscore']==1 && $done['try']===2 &&
        str_contains($done['html'],'ansgrn') && str_contains($done['html'],'autoshowans'), 'Correct retry');
}

$angle = ['type'=>'figureangle','angle'=>['mode'=>'draw','start'=>0,'side'=>'left','scale'=>'double','step'=>5,'readout'=>false],
    'target'=>125,'tolerance'=>0,'near'=>['tolerance'=>5,'percent'=>99]];
$grid = ['type'=>'figuregrid','grid'=>[3,7,8,13,13,3],'solution'=>[3,8,8,13,13,3],
    'partial'=>true,'showMeasurements'=>false,
    'criteria'=>[['measure'=>'perimeter','tolerance'=>0,'weight'=>99],['measure'=>'area','tolerance'=>0,'weight'=>1]]];
$triangle = ['type'=>'figuretriangle', 'triangle'=>['base'=>10,'offset'=>5,'height'=>7],
    'solution'=>['offset'=>-3,'height'=>4], 'partial'=>true,
    'criteria'=>[['measure'=>'height','tolerance'=>0,'weight'=>100],['measure'=>'offset','tolerance'=>0,'weight'=>1]]];
$plant = ['type'=>'plantcell', 'targets'=>['wall','nucleus','chloroplast'], 'partial'=>true,
    'partWeights'=>['wall'=>100,'nucleus'=>100,'chloroplast'=>1]];
$numbers = stemStudioPlantTargets($plant);
$flower = ['type'=>'flower3d','targets'=>['stalk','sepal','stigma'],'partial'=>true,
    'partWeights'=>['stalk'=>100,'sepal'=>100,'stigma'=>1]];
$target = ['type'=>'figuretarget','targetImage'=>['id'=>'cell-diagram','alt'=>'Cell'],
    'zones'=>[['x'=>50,'y'=>20,'rx'=>8,'ry'=>10,'credit'=>100],['x'=>74,'y'=>85,'rx'=>4,'ry'=>3,'credit'=>99]]];
$views = ['text'=>'Choose a figure. $sim $answerbox', 'control'=>implode("\n",[
    'loadlibrary("figureviews")', '$credits = array(99,100)',
    '$images = array("studio-'.str_repeat('a',64).'","studio-'.str_repeat('b',64).'")',
    '$stua = $stuanswers[$thisq]', '$sim = figureviewssetup($stua,$thisq,$images,array("A","B"))',
    '$answer = figureviewsscore($stua,$credits)', '$partialcredit = figureviewspartial($stua,$credits)',
    '$showanswer = figureviewskey($credits)'])];
// Importing a figure library does not convert a custom string rubric into
// a Studio rubric. Preserve the existing thresholds for that control.
$ordinary = ['text'=>'Type a word. $answerbox','control'=>implode("\n",[
    'loadlibrary("figuretriangle")', '$answer = "yellow"', '$partialcredit = array("gold",0.99539)'])];
foreach ([
    [$grid,'3,7,8,13,13,3','3,8,8,13,13,3',.99,true],
    [$triangle,'3,4','-3,4',100/101,true],
    [$plant,$numbers[0].','.$numbers[1],implode(',',$numbers),200/201,true],
    [$plant,(string)$numbers[2],implode(',',$numbers),1/201,true],
    [$flower,'10,2','2,5,10',200/201,true],
    [$flower,'5','10,5,2',1/201,true],
    [$target,'74,85','50,20',.99,true],
    [$angle,'120°','125 °',.99,true],
    [$views,'1','2',.99,true],
    [$ordinary,'gold','yellow',.995,false],
] as [$item,$answer,$full,$earned,$figure]) {
    $row = completionRow($item);
    completionCheck(AssessUtils::embeddedScore([$earned],$row)===($figure?$earned:round($earned,2)),
        'Embedded figure precision must match the reported attempt');
    completionEmbed($row, $answer, $full, $earned, $figure);
    completionRecord($row, $answer, $full, $earned, $figure);
}
echo "$checks figure completion, retry and answer release checks passed\n";
