<?php
// Loads the written questions into a local review stack: libraries, a course, and for each section one
// assignment for the problem set and one for the examples and Try It Now items.
// Safe to run again after editing a question (same unique id, updated in place). Run by seed.sh:
//   php seed.php <work dir>   (review teacher's password on stdin)
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/parse.php';
chdir('/var/www/html');
require '/var/www/html/config.php';
ini_set('display_errors', 'stderr');
require_once '/var/www/html/includes/gbmode.php';
$DBH->exec("SET SESSION sql_mode=''");
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function one(string $sql, array $args) {
    global $DBH;
    $stm = $DBH->prepare($sql);
    $stm->execute($args);
    return $stm->fetchColumn();
}
function ins(string $table, array $row): int {
    global $DBH;
    $DBH->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ') VALUES (' .
        implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    return (int)$DBH->lastInsertId();
}

$work = rtrim($argv[1], '/');
$book = seedBook($work);
$questions = seedQuestions($work);
$chapterLabel = seedChapterLabel($book);
$courseName = "{$book['book']} - $chapterLabel review";
$pw = trim((string)stream_get_contents(STDIN));
if (strlen($pw) < 12) {
    fwrite(STDERR, "Pass the review teacher's password on stdin.\n");
    exit(1);
}
$now = time();
$owner = (int)one('SELECT id FROM imas_users WHERE SID=?', ['reviewer']);
if (!$owner) {
    $owner = ins('imas_users', ['SID' => 'reviewer', 'password' => password_hash($pw, PASSWORD_DEFAULT), 'rights' => 40,
        'FirstName' => 'Review', 'LastName' => 'Teacher', 'email' => 'reviewer@example.invalid']);
}
$cid = (int)one('SELECT id FROM imas_courses WHERE name=? AND ownerid=?', [$courseName, $owner]);
if (!$cid) {
    $cid = ins('imas_courses', ['name' => $courseName, 'ownerid' => $owner, 'enrollkey' => bin2hex(random_bytes(6)),
        'available' => 0, 'itemorder' => serialize([]), 'blockcnt' => 1, 'theme' => 'modern.css', 'deftime' => 600, 'latepasshrs' => 24,
        'startdate' => 0, 'enddate' => 2000000000, 'outcomes' => '', 'ancestors' => '', 'ltisecret' => bin2hex(random_bytes(4)),
        'jsondata' => '', 'level' => '', 'UIver' => 2]);
    ins('imas_teachers', ['userid' => $owner, 'courseid' => $cid]);
    ins('imas_gbscheme', ['courseid' => $cid, 'useweights' => 0, 'orderby' => 0, 'defgbmode' => gbmodeDefault(), 'usersort' => 0]);
}

function library(string $name, int $parent, int $owner): int {
    global $now, $book;
    $id = (int)one('SELECT id FROM imas_libraries WHERE uniqueid=?', [seedUid($book, "lib/$name")]);
    return $id ?: ins('imas_libraries', ['uniqueid' => seedUid($book, "lib/$name"), 'adddate' => $now, 'lastmoddate' => $now,
        'name' => seedLibraryLabel($name), 'ownerid' => $owner, 'userights' => 0,
        'parent' => $parent, 'groupid' => 0]);
}
$chapter = library($chapterLabel, library($book['book'], 0, $owner), $owner);

// Taken from the manifest, not from what is written so far, so a name stays the same as a chapter fills in.
$kinds = [];
foreach (seedManifest($work) as $id => $row) {
    if (preg_match('/-(ex|tin)\d+$/', $id, $m)) {
        $kinds[$row['section']][$m[1]] = true;
    }
}

$sets = $kept = $helps = [];
foreach ($questions as $id => $q) {
    $row = ['description' => $q['TITLE'], 'qtype' => $q['TYPE'], 'control' => $q['CONTROL'], 'qtext' => $q['QTEXT'],
        'solution' => $q['SOLUTION'], 'solutionopts' => $q['solutionopts'], 'extref' => $q['extref']];
    $qsid = (int)one('SELECT id FROM imas_questionset WHERE uniqueid=?', [seedUid($book, $id)]);
    // The app's editor moves lastmoddate but not adddate, so a later lastmoddate means edited by hand: keep it.
    if ($qsid && one('SELECT lastmoddate>adddate FROM imas_questionset WHERE id=?', [$qsid])) {
        $kept[] = $id;
    } else if ($qsid) {
        $DBH->prepare('UPDATE imas_questionset SET description=?,qtype=?,control=?,qtext=?,solution=?,solutionopts=?,extref=?,adddate=?,lastmoddate=?,deleted=0 WHERE id=?')
            ->execute([...array_values($row), $now, $now, $qsid]);
    } else {
        $qsid = ins('imas_questionset', $row + ['uniqueid' => seedUid($book, $id), 'adddate' => $now, 'lastmoddate' => $now, 'ownerid' => $owner,
            'author' => 'MyOpenSTEM', 'userights' => 0, 'license' => 3, 'qcontrol' => '', 'answer' => '',
            'ancestors' => '', 'ancestorauthors' => '', 'otherattribution' => $book['attribution'], 'isrand' => 1, 'deleted' => 0]);
    }
    $lib = library($q['section'], $chapter, $owner);
    if (!one('SELECT id FROM imas_library_items WHERE libid=? AND qsetid=?', [$lib, $qsid])) {
        ins('imas_library_items', ['libid' => $lib, 'qsetid' => $qsid, 'ownerid' => $owner, 'lastmoddate' => $now]);
    }
    $s = $q['section'];
    if ($s === 'Review') {
        $part = "$chapterLabel Review";
    } else if (preg_match('/-p\d+$/', $id)) {
        $part = "$s Problem Set";
    } else {
        $has = $kinds[$s] ?? [];
        $part = "$s " . (isset($has['ex'], $has['tin']) ? 'Examples and Try It Now' : (isset($has['ex']) ? 'Examples' : 'Try It Now'));
    }
    $sets[$part][] = $qsid;
    $helps[$part] = ($helps[$part] ?? 0) | $q['showhints'];
}
ksort($sets, SORT_NATURAL);

$items = [];
foreach ($sets as $name => $qsids) {
    $aid = (int)one('SELECT id FROM imas_assessments WHERE courseid=? AND name=?', [$cid, $name]);
    if (!$aid) {
        $aid = ins('imas_assessments', ['name' => $name, 'courseid' => $cid, 'summary' => '', 'intro' => '', 'startdate' => 0,
            'enddate' => 2000000000, 'reviewdate' => 2000000000, 'avail' => 1, 'ver' => 2, 'displaymethod' => 'skip',
            'submitby' => 'by_question', 'keepscore' => 'best', 'defpoints' => 10, 'defattempts' => 3, 'defpenalty' => 0,
            'defregens' => 100, 'defregenpenalty' => 0, 'showscores' => 'during', 'showans' => 'after_lastattempt',
            'viewingb' => 'immediately', 'scoresingb' => 'immediately', 'ansingb' => 'immediately', 'eqnhelper' => 2, 'showtips' => 2,
            'showhints' => $helps[$name], 'allowlate' => 1, 'caltag' => '?', 'calrtag' => 'R', 'deffeedback' => '', 'itemorder' => '',
            'password' => '', 'ltisecret' => '', 'endmsg' => '', 'viddata' => '', 'ancestors' => '', 'extrefs' => '',
            'reqscorejson' => '', 'drilljson' => '', 'ptsposs' => 0]);
        ins('imas_items', ['courseid' => $cid, 'itemtype' => 'Assessment', 'typeid' => $aid]);
    }
    $order = [];
    foreach ($qsids as $qsid) {
        $order[] = (int)one('SELECT id FROM imas_questions WHERE assessmentid=? AND questionsetid=?', [$aid, $qsid])
            ?: ins('imas_questions', ['assessmentid' => $aid, 'questionsetid' => $qsid, 'category' => '0', 'showhints' => -1]);
    }
    $DBH->prepare('UPDATE imas_assessments SET itemorder=?, ptsposs=? WHERE id=?')
        ->execute([implode(',', $order), 10 * count($order), $aid]);
    $items[] = (int)one("SELECT id FROM imas_items WHERE courseid=? AND itemtype='Assessment' AND typeid=?", [$cid, $aid]);
}
$DBH->prepare('UPDATE imas_courses SET itemorder=? WHERE id=?')->execute([serialize($items), $cid]);
echo json_encode(['cid' => $cid, 'questions' => count($questions), 'assignments' => array_map('count', $sets),
    'keptYourEdits' => $kept]), "\n";
