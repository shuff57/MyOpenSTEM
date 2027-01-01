<?php
// Offline assessment and embed paths. PHP CLI with PDO SQLite, mbstring and gettext.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudio.php';
require_once __DIR__.'/../includes/stemstudioauthor.php';
require_once __DIR__.'/../assess2/AssessRecord.php';
require_once __DIR__.'/../includes/stemstatus.php';
$isstudent = false; // No writes to first-attempt analytics.
$checks = 0;
function completionCheck(bool $ok, string $message): void {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    ++$checks;
}

function completionRow(array $item): array {
    // These fixtures do not use uploaded files. Use the native macros and
    // synthetic IDs directly, so the test never writes into assessment/qimages.
    $q = isset($item['control']) ? $item : stemStudioCompileQuestion(
        $item + ['prompt'=>'Answer using the drawing.', 'points'=>100, 'title'=>'Figure'], true);
    return ['id'=>1, 'qtype'=>$q['type'] ?? 'string', 'qtext'=>$q['text'], 'control'=>$q['control'],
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
    $score = $a->scoreEmbeddedQuestion(0);
    completionCheck($score['exact_completion']===$figure &&
        $score['score']===($figure?$earned:round($earned,2)), 'Embedded or teacher preview credit changed');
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
function completionFixture(array $row, int $points=100, array $weights=[1], ?array $accessibleRow=null): AssessRecord {
    global $DBH;
    $info = new class($row,$points,$accessibleRow) {
        public function __construct(public array $row, public int $points, public ?array $accessibleRow) {}
        public function getSetting($key) {
            return ['id'=>10, 'submitby'=>'by_question', 'showscores'=>'during', 'scoresingb'=>'immediately',
                'original_enddate'=>2000000000, 'earlybonus'=>[0,0], 'retake_penalty'=>['penalty'=>0,'n'=>1],
                'displaymethod'=>'full', 'ansingb'=>'never'][$key] ?? false;
        }
        public function getQuestionSettings($id) {
            return ['questionsetid'=>1, 'tries_max'=>4, 'showans'=>'after_n', 'showans_aftern'=>3,
                'withdrawn'=>0, 'points_possible'=>$this->points, 'retry_penalty'=>0, 'retry_penalty_after'=>1];
        }
        public function getQuestionSetting($id, $key) { return $this->getQuestionSettings($id)[$key] ?? 0; }
        public function getQuestionSetData($id) { return $id === 1 ? $this->row : $this->accessibleRow; }
        public function getLatePenaltyParams() { return []; }
    };
    $record = new AssessRecord($DBH, $info);
    $version = ['qid'=>1,'seed'=>7,'answeights'=>$weights,'tries'=>[]];
    $question = ['question_versions'=>[$version],'score'=>0,'rawscore'=>0,'scored_version'=>0];
    $data = ['submissions'=>[1,2],'autosaves'=>[],
        'assess_versions'=>[['status'=>0,'questions'=>[$question]]]];
    (new ReflectionProperty(AssessRecord::class,'data'))->setValue($record, $data);
    (new ReflectionProperty(AssessRecord::class,'assessRecord'))->setValue($record, ['starttime'=>100]);
    return $record;
}

function completionRecord(array $row, string $answer, string $full, float $earned, bool $figure): void {
    $record = completionFixture($row);
    $_POST = ['qn0'=>$answer];
    $record->scoreQuestion(0, 1000, 0);
    $result = $record->getQuestionObject(0, true, true, true);
    completionCheck(($result['exact_completion'] ?? false) === $figure, 'Question policy');
    $data=(new ReflectionProperty(AssessRecord::class,'data'))->getValue($record);
    $data['assess_versions'][0]['questions'][0]['rawscore']=$result['rawscore'];
    $summary=['status'=>0,'lastchange'=>100,'timelimitexp'=>0,'maxtries'=>[1=>4],
        'scoreddata'=>gzcompress(json_encode($data,JSON_THROW_ON_ERROR))];
    completionCheck((stemRecordState($summary,101)['retry']??0)===(int)$figure,
        'The course list must retain a retry for an incomplete weighted plot');
    $summary['maxtries']=[1=>1];
    completionCheck(empty(stemRecordState($summary,101)['retry']), 'Attempt limit still applies');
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

$plot = ['type'=>'plot','plotMode'=>'dot','coordinates'=>'-5,-3;1,-4',
    'plotGrading'=>['scoring'=>'mark','tolerance'=>0,'weights'=>[100,1]]];
$three = ['type'=>'plot','plotMode'=>'dot','coordinates'=>'-5,-3;1,-4;0,0',
    'plotGrading'=>['scoring'=>'mark','tolerance'=>0,'weights'=>[100,100,1]]];
// Importing the same library in a custom string rubric does not opt into
// stricter completion. Keep the pre-existing thresholds for that question.
$ordinary = ['text'=>'Type a word. $answerbox','control'=>implode("\n",[
    'loadlibrary("figurepoints")', '$answer = "yellow"', '$partialcredit = array("gold",0.99539)'])];
foreach ([
    [$plot,';;(115,291);;;;;;',';;(115,291),(247,313);;;;;;',100/101,true],
    [$plot,';;(247,313);;;;;;',';;(115,291),(247,313);;;;;;',1/101,true],
    [$three,';;(115,291),(247,313);;;;;;',';;(115,291),(247,313),(225,225);;;;;;',200/201,true],
    [$three,';;(225,225);;;;;;',';;(115,291),(247,313),(225,225);;;;;;',1/201,true],
    [$ordinary,'gold','yellow',.995,false],
] as [$item,$answer,$full,$earned,$figure]) {
    $row = completionRow($item);
    completionCheck(AssessUtils::embeddedScore([$earned],$row)===($figure?$earned:round($earned,2)),
        'Embedded figure precision must match the reported attempt');
    completionEmbed($row, $answer, $full, $earned, $figure);
    completionRecord($row, $answer, $full, $earned, $figure);
}
// One point for each of six observations, plus a manually scored line of fit.
$targets = array_map(static fn($n)=>[$n,$n,1],range(1,6));
$axis = stemStudioScatterAxis(range(1000,6000,1000),'X');
$scatter = stemStudioScatterQuestion(['prompt'=>'Plot the pairs.', 'parts'=>[
    ['points'=>6],['points'=>1,'prompt'=>'Give the line of fit.']]],
    ['line'=>'y=x','heading'=>'Plot the pairs.', 'labels'=>'ABCDEF', 'targets'=>$targets,
        'graph'=>['x'=>$axis,'y'=>$axis,'locks'=>array_fill(0,6,[null,null]),'scatter'=>true,'connect'=>false]],7);
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid INTEGER, ownerid INTEGER, kind TEXT, revision INTEGER, document TEXT)');
foreach (range(1,6) as $n) {
    $answer = implode(';',array_map(static fn($i)=>$i<=$n ? "$i,$i" : '-',range(1,6)));
    $record = completionFixture(completionRow($scatter),7,[6,1]);
    $_POST = ['qn1000'=>$answer,'qn1001'=>'y=x'];
    $record->scoreQuestion(0,1000,0);
    $result = $record->getQuestionObject(0,true,true);
    completionCheck($record->getLastRawResult(0)['raw'][0]==$n/6 &&
        $result['parts'][0]['score']==$n && $result['parts'][1]['req_manual'],
        "Expected $n of six plot points with the line awaiting review");
}

$original = completionRow(['type' => 'number', 'prompt' => 'Read the graph.', 'number' => '4']);
$original['a11yalt'] = 2;
$original['a11yalttype'] = 1;
$alternate = completionRow(['type' => 'essay', 'prompt' => 'Explain using the graph description.']);
$alternate['id'] = 2;
$saveSettings = $DBH->prepare('INSERT INTO imas_stemstudio VALUES (10, 0, ?, 1, ?)');
$saveSettings->execute(['settings', json_encode(['rubricOverrides' => [1 => [
    'questionSetId' => 1, 'checklist' => 'Use a detail from the description.', 'rubric' => 'Private key | 2',
]]], JSON_THROW_ON_ERROR)]);
$_SESSION['userprefs']['graphdisp'] = 0;
$GLOBALS['useeditor'] = 'noinit';
$record = completionFixture($original, 2, [], $alternate);
$render = $record->getQuestionHtml(0);
completionCheck($render['useda11yalt'] && str_contains($render['html'], 'Use a detail from the description.') &&
    !str_contains($render['html'], 'Private key'), 'The accessible response uses the assigned question’s public checklist');

echo "$checks figure completion, retry and answer release checks passed\n";
