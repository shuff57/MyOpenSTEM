<?php
// php tests/stemstudio_published.php — use the real V2 publisher, student
// endpoint and disposable SQLite + image store from the gradebook fixture.
if (PHP_SAPI !== 'cli') exit(2);
define('GRADEBOOK_FIXTURE_ITEMS', [
    ['type'=>'string', 'title'=>'Elements', 'points'=>1, 'prompt'=>'Name the element Fe. ___',
        'blankanswer'=>'iron', 'blankalt1'=>'Iron'],
    ['type'=>'number', 'title'=>'Hydrate mass', 'points'=>2, 'prompt'=>'The sample dries to 16.90 g. How many grams were lost?',
        'number'=>'7.92', 'tolerance'=>'0', 'diagram'=>['id'=>'book-chem-11-definition-measurement',
        'alt'=>'A hydrate rests on a balance. The reading is 24.82 g.']],
]);
require __DIR__.'/stemstudio_gradebook.php';

function publishedIds(int $owner = 80): array {
    global $DBH, $aid;
    return array_column(stemStudioPublishedList($DBH, $aid, $owner), 'id');
}
function unavailableCopy(int $id, int $owner = 80, int $assessment = 44): void {
    global $DBH;
    try {
        stemStudioPublishedCopy($DBH, $assessment, $owner, $id);
        gradebookCheck(false, "Released unavailable source $assessment/$owner/$id");
    } catch (InvalidArgumentException $e) {
        gradebookCheck(!str_contains($e->getMessage(), 'Private'), 'Private details in a copy error');
    }
}
function publishedState(): array {
    global $DBH;
    $state = [];
    foreach (['imas_assessments','imas_questions','imas_questionset','imas_library_items',
        'imas_stemstudio','imas_assessment_records'] as $table) {
        $state[$table] = $DBH->query("SELECT * FROM $table ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $state;
}

gradebookCheck(stemStudioPublishedList($DBH, $aid, $teacherid) === [
    ['id'=>1, 'title'=>'Elements', 'points'=>1], ['id'=>2, 'title'=>'Hydrate mass', 'points'=>2],
], 'List should contain only lightweight teacher choices');
$edit = stemStudioPublishedCopy($DBH, $aid, $teacherid, 1);
$edit['prompt'] = 'Name the element Cu. ___';
$edit['blankanswer'] = 'copper';
$edit['blankalt1'] = 'Copper';
$autosave = stemStudioSave($DBH, $aid, $teacherid, 'draft', $published['saved']['revision'],
    stemStudioNormalizeDraft(['questions'=>[$edit]]));
gradebookCheck(publishedIds() === [1,2] && stemStudioPublishedCopy($DBH, $aid, $teacherid, 1) === $items[0] &&
    stemStudioPublishedCopy($DBH, $aid, $teacherid, 2) === $items[1], 'Autosave changed or displaced earlier siblings');

// Use the real PNG importer. The saved drawing and the source recipe are
// deliberately separate: the latter must never enter the student response.
$slug = 'meteorite-neon-spectrum';
$image = stemStudioSaveImage(file_get_contents("$root/img/studio/book-chem-11-$slug.png"));
$spectrum = [
    'type'=>'multipart', 'title'=>'Neon ions', 'points'=>3, 'worksheetImport'=>true,
    'referenceKey'=>'Private teacher note', 'sourceLabel'=>'Private chemistry lesson',
    'prompt'=>'Model 20,000 singly charged ions. Use the printed percentages as exact values.',
    'diagram'=>['id'=>$image, 'alt'=>'Abundances for masses 20, 21 and 22 are 91.84%, 0.47% and 7.69%.',
        'bookRecipe'=>['book'=>'chem-11','slug'=>$slug,'revision'=>'c4f4890232a8e7edb40eda2216151428d6b1316f',
            'params'=>['source'=>'Custom isotopes','custom'=>'20:91.84,21:0.47,22:7.69','custom_name'=>'Meteorite neon',
                'show_name'=>false,'label_size'=>'Large','xtitle'=>'Nominal m/z']]],
    'parts'=>[
        ['type'=>'number','prompt'=>'Number of ions with mass number 21','number'=>'94','points'=>1,
            'pin'=>['x'=>72,'y'=>15,'width'=>37]],
        ['type'=>'number','prompt'=>'Combined percentage at masses 20 and 21','number'=>'92.31','points'=>2,
            'pin'=>['x'=>72,'y'=>35,'width'=>37]],
    ],
];
$reviewed = $spectrum + ['approved'=>true, 'answerVerified'=>true, 'verification'=>'Private check',
    'verified'=>true, 'answerCheck'=>'model', 'answerSeal'=>'Private seal', 'sourceCheck'=>['version'=>1],
    'checks'=>[['html'=>'<b>Unsafe cached preview</b>']], 'qid'=>987, 'published'=>[987], 'html'=>'<img onerror=alert(1)>'];
$reviewed['parts'][0] += ['check'=>'stale', 'seal'=>'stale', 'approved'=>true, 'questionSetId'=>999];
$second = stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $autosave['revision'],
    stemStudioNormalizeDraft(['questions'=>[$edit, $reviewed]]));
gradebookCheck($second['saved']['document']['published'] === [3,4] && publishedIds() === [1,2,3,4],
    'Second publication should append sources, including repeated titles');
$copy = stemStudioPublishedCopy($DBH, $aid, $teacherid, 4);
gradebookCheck($copy === $spectrum && stemStudioPublishedCopy($DBH, $aid, $teacherid, 3) === $edit,
    'Lost edited settings, part weights, pins or answers, or retained a stale approval');
$fresh = stemStudioNormalizeDraft(['questions'=>[$copy]]);
gradebookCheck(isset(stemStudioCheckDraft($DBH, $fresh, true)[0]['error']), 'Imported copy skipped teacher review');
$copy['parts'][0]['pin']['y'] = 62;
$copy['diagram']['bookRecipe']['params']['label_size'] = 'Small';
stemStudioSave($DBH, $aid, $teacherid, 'draft', $second['saved']['revision'], stemStudioNormalizeDraft(['questions'=>[$copy]]));
gradebookCheck(stemStudioPublishedCopy($DBH, $aid, $teacherid, 4) === $spectrum &&
    stemStudioPublishedCopy($DBH, $aid, $teacherid, 2) === $items[1], 'An edit modified an earlier published source');

gradebookRow($DBH, 'imas_users', ['id'=>82, 'FirstName'=>'Other', 'LastName'=>'Teacher']);
// An unrelated library question makes the next assignment ID differ
// from the native question set. Both identifiers must reach the archive.
$DBH->exec("INSERT INTO imas_questionset (ownerid) VALUES ('82')");
stemStudioPublishDraft($DBH, $cid, $aid, 82, 0, stemStudioNormalizeDraft(['questions'=>[$items[1]]]));
gradebookCheck(stemStudioPublishedCopy($DBH, $aid, 82, 5) === $items[1], 'Set ID mistaken for assignment question ID');
gradebookCheck(publishedIds() === [1,2,3,4] && publishedIds(82) === [5] && publishedIds(200) === [] &&
    stemStudioPublishedList($DBH, $aid+1, $teacherid) === [], 'Cross-owner or cross-assignment listing');
unavailableCopy(1, 82);
unavailableCopy(5);
unavailableCopy(4, 200);
unavailableCopy(4, $teacherid, $aid+1);
unavailableCopy(0);
unavailableCopy(999);

// Order comes from active assignment slots, including all choices in a pool.
// Repeating a slot or a pool choice must not repeat a menu entry.
$DBH->beginTransaction();
$order = $DBH->prepare('UPDATE imas_assessments SET itemorder=?');
$order->execute([json_encode([4, ['type'=>'pool','grouplabel'=>'Group 1','n'=>1,'qids'=>[3,2,3]], 4, 5])]);
gradebookCheck(publishedIds() === [4,3,2], 'JSON pool membership, duplicates or order');
unavailableCopy(1);
$order->execute(['1|0|First group~4~2,3~4,5']);
gradebookCheck(publishedIds() === [4,2,3], 'Legacy pool membership or order');
unavailableCopy(1);
$order->execute(['4']);
$DBH->exec("UPDATE imas_questionset SET description='<b>Neon</b><img src=x onerror=alert(1)>' WHERE id=4");
gradebookCheck(stemStudioPublishedList($DBH, $aid, $teacherid) === [['id'=>4, 'title'=>'Neon', 'points'=>3]],
    'Single slot or unsafe description in menu');
$DBH->exec('UPDATE imas_questions SET points=9999 WHERE id=4');
gradebookCheck(stemStudioPublishedList($DBH, $aid, $teacherid)[0]['points'] === 1 &&
    stemStudioPublishedCopy($DBH, $aid, $teacherid, 4) === $spectrum, 'Default credit replaced the original part weights');
$order->execute(['']);
gradebookCheck(publishedIds() === [], 'Orphan question in an empty assignment');
unavailableCopy(4);
$DBH->rollBack();
foreach (['UPDATE imas_assessments SET ver=1','DELETE FROM imas_assessments'] as $remove) {
    $DBH->beginTransaction();
    $DBH->exec($remove);
    gradebookCheck(publishedIds() === [], 'Listed a removed or unsupported assessment');
    unavailableCopy(4);
    $DBH->rollBack();
}
foreach ([
    'UPDATE imas_questions SET questionsetid=1 WHERE id=4',
    'UPDATE imas_questions SET assessmentid=45 WHERE id=4',
    'UPDATE imas_questionset SET deleted=1 WHERE id=4',
    'UPDATE imas_questionset SET replaceby=2 WHERE id=4',
    "UPDATE imas_questionset SET ownerid='82' WHERE id=4",
    'DELETE FROM imas_questions WHERE id=4',
    'DELETE FROM imas_questionset WHERE id=4',
    "DELETE FROM imas_stemstudio WHERE kind='p4-4'",
] as $remove) {
    $DBH->beginTransaction();
    $DBH->exec($remove);
    gradebookCheck(publishedIds() === [1,2,3] && publishedIds(82) === [5], "Stale source after $remove");
    unavailableCopy(4);
    unavailableCopy(4, 82);
    $DBH->rollBack();
}

// A duplicate private key must not overwrite another source. Also fail
// after the entire private batch was inserted but before publication commits.
$revision = stemStudioLoad($DBH, $aid, $teacherid, 'draft')['revision'];
foreach (['collision','late'] as $failure) {
    if ($failure === 'collision') {
        $DBH->prepare("INSERT INTO imas_stemstudio VALUES (?,?,'p7-8',1,'{}',0)")->execute([$aid,$teacherid]);
    } else {
        $DBH->exec("CREATE TRIGGER refuse_publish BEFORE UPDATE OF itemorder ON imas_assessments
            BEGIN SELECT RAISE(ABORT, 'forced assignment error'); END");
    }
    $before = publishedState();
    try {
        stemStudioPublishDraft($DBH, $cid, $aid, $teacherid, $revision, $draft);
        gradebookCheck(false, "Publication continued after $failure");
    } catch (PDOException $e) {
        gradebookCheck(str_contains($e->getMessage(), $failure === 'collision' ? 'UNIQUE constraint' : 'forced assignment error'),
            'Unexpected publication failure: '.$e->getMessage());
    }
    gradebookCheck(!$DBH->inTransaction() && publishedState() === $before, "Partial writes after $failure");
    if ($failure === 'collision') $DBH->exec("DELETE FROM imas_stemstudio WHERE kind='p7-8'");
    else $DBH->exec('DROP TRIGGER refuse_publish');
}

// Exercise both query chunks and full 100-question insert batches without
// constructing hundreds of equivalent student questions. Roll them back
// before checking the actual V2 player on the two teachers' five questions.
$DBH->beginTransaction();
$many = range(601,101);
$assign = $DBH->prepare('INSERT INTO imas_questions (id,assessmentid,questionsetid,points) VALUES (?,?,1,1)');
foreach (array_chunk($many, 100) as $chunk) {
    $rows = [];
    foreach ($chunk as $id) {
        $assign->execute([$id,$aid]);
        $rows[] = [$id, 1, $items[0]];
    }
    stemStudioSavePublished($DBH, $aid, $teacherid, $rows);
}
$order->execute([implode(',', $many)]);
gradebookCheck(publishedIds() === $many && stemStudioPublishedCopy($DBH,$aid,$teacherid,101) === $items[0],
    'Listing cut off or reordered a later batch');
gradebookCheck(strlen(stemStudioPublishedKind(4294967295,4294967295)) === 16, 'Kind exceeds the existing schema');
$large = $items[0] + ['referenceKey'=>''];
$large['referenceKey'] = str_repeat('x', 2500000 - strlen(json_encode(['questions'=>[$large], 'published'=>[602]])));
stemStudioSavePublished($DBH, $aid, $teacherid, [[602,1,$large]]);
gradebookCheck(stemStudioLoad($DBH,$aid,$teacherid,stemStudioPublishedKind(602,1))['document'] === $large,
    'A source that fits in a draft did not fit in private storage');
try {
    stemStudioSavePublished($DBH, $aid, $teacherid, [[603,1,$large],[604,1,$items[0]]]);
    gradebookCheck(false, 'An oversized batch was accepted');
} catch (InvalidArgumentException $e) {
    gradebookCheck(stemStudioLoad($DBH,$aid,$teacherid,stemStudioPublishedKind(603,1))['revision'] === 0,
        'Partial oversized batch');
}
$DBH->rollBack();

$attempt = gradebookRequest('startassess', 200, 200);
$student = json_encode($attempt, JSON_THROW_ON_ERROR);
gradebookCheck(count($attempt['questions'] ?? []) === 5 && substr_count($student,'studio-answer-pin') === 2 &&
    str_contains($student, $image), 'Assigned questions or pins missing from the V2 player');
gradebookCheck(!preg_match('/bookRecipe|c4f4890232|Private|92\.31|Unsafe cached preview|answerSeal/', $student),
    'Private sources or hidden answers in a student response');
$before = publishedState();
gradebookCheck(publishedIds() === [1,2,3,4] && stemStudioPublishedCopy($DBH,$aid,$teacherid,4) === $spectrum &&
    publishedState() === $before, 'Retrieving a source mutated a draft, publication or student attempt');
echo "$checks private published-source lifecycle, membership, player and rollback checks passed\n";
