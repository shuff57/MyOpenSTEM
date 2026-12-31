<?php
// CLI only. An import check can unlock preview, never publication. Exercise
// both writers with a disposable database and no provider credentials.
if (PHP_SAPI !== 'cli') exit(2);
define('SIM_NAME', 'figurepoints');
require __DIR__.'/sim_engine.php';
require_once __DIR__.'/../includes/stemstudioconversion.php';
require_once __DIR__.'/../includes/stemstudiotrial.php';
require_once __DIR__.'/../includes/stemstudiolibrary.php';

$DBH = new class('sqlite::memory:') extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        return parent::prepare(preg_replace('/ FOR UPDATE$/', '', $query), $options);
    }
};
$DBH->exec('CREATE TABLE imas_assessments (id,courseid,itemorder,viddata,defpoints,submitby,displaymethod,ver)');
$DBH->exec("INSERT INTO imas_assessments VALUES ('1','2','','',1,'by_question','skip',2)");
$DBH->exec('CREATE TABLE imas_stemstudio (assessmentid,ownerid,kind,revision,document)');
$CFG['GEN']['filesigsecret'] = [random_bytes(32)];
$checks = 0;
function expectApproval(bool $condition, string $case): void {
    global $checks;
    if (!$condition) throw new RuntimeException($case);
    ++$checks;
}

$sum = ['type'=>'number', 'points'=>1, 'worksheetImport'=>true,
    'prompt'=>'What is 2 + 2?', 'number'=>'4'];
stemStudioRecordCheck($sum, 'blind');
expectApproval($sum['verified'] && stemStudioVerifiedArithmetic($sum), 'Expected a checked sum');
stemStudioCompileQuestion($sum, true);
foreach (['4'=>1.0, '5'=>0.0] as $answer=>$credit) {
    $trial = stemStudioTrial($DBH, $sum, ['qn0'=>(string)$answer], true);
    expectApproval(array_column($trial['parts'], 'credit') === [$credit], 'Trial before approval');
}
$typed = ['type'=>'string', 'points'=>1, 'worksheetImport'=>true, 'approved'=>true,
    'prompt'=>'Name the element Fe. ___', 'blankanswer'=>'iron'];
$draft = static fn(array ...$items) => ['title'=>'Review',
    'library'=>['book'=>'Book', 'chapter'=>'1', 'section'=>'1.1'], 'questions'=>$items];
foreach ([[$sum], [$typed, $sum], [['approved'=>1]+$sum], [['approved'=>'true']+$sum]] as $items) {
    $raw = $draft(...$items);
    $normal = stemStudioNormalizeDraft($raw);
    $writes = $DBH->query('SELECT total_changes()')->fetchColumn();
    foreach ([
        static fn() => stemStudioPublishDraft($DBH, 2, 1, 3, 0, $normal),
        static fn() => stemStudioPublishDraft($DBH, 2, 1, 3, 0, $raw),
        static fn() => stemStudioLibraryEntries($DBH, $normal, true),
    ] as $request) {
        try {
            $request();
            throw new RuntimeException('An unapproved question reached an assignment or library');
        } catch (InvalidArgumentException $e) {
            expectApproval(str_contains($e->getMessage(), 'approval') &&
                str_contains($e->getMessage(), (string)count($items)), 'Identify the unapproved question');
        }
        expectApproval(!$DBH->inTransaction() && $writes === $DBH->query('SELECT total_changes()')->fetchColumn(),
            'A rejected request must leave no writes or open transaction');
    }
}
$manual = $sum;
unset($manual['worksheetImport'], $manual['verified'], $manual['answerSeal'], $manual['answerCheck']);
$allowed = stemStudioNormalizeDraft($draft($manual, ['approved'=>true]+$sum, $typed));
expectApproval(count(stemStudioLibraryEntries($DBH, $allowed, true)) === 3, 'Approved and hand-written questions');
$invalid = $draft($manual, ['points'=>-1, 'approved'=>true]+$sum);
$saved = stemStudioNormalizeDraft($invalid);
$issues = stemStudioApprovalIssues($invalid, $saved);
expectApproval($saved['questions'][1]['approved'] === false && count($issues) === 1 &&
    $issues[0]['index'] === 1, 'Identify a withdrawn approval when saving');
echo "$checks teacher approval checks passed.\n";
