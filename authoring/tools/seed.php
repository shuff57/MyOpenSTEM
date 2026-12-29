<?php
// Loads the written questions into a local review stack: libraries, a course, and for each section one
// assignment for the problem set and one for the examples and Try It Now items.
// Safe to run again after editing a question (same unique id, updated in place). Run by seed.sh:
//   php seed.php <work dir>   (review teacher's password on stdin)
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/parse.php';
$work = rtrim($argv[1], '/');
seedRequirePreflight($work);
$book = seedBook($work);
$managed = isset($book['text_gate']);
if ($managed && (!in_array(parse_url((string)getenv('IMATHAS_URL'), PHP_URL_HOST), ['127.0.0.1', 'localhost', '[::1]'], true)
    || getenv('STEM_REVIEW_BINDING') !== $book['text_gate']['binding'])) {
    throw new RuntimeException('HOLD: use a private local review environment for this revision');
}
$questions = seedQuestions($work);
if (!$questions) throw new RuntimeException('No questions to seed');
chdir('/var/www/html');
if ($managed) {
    // Do not bootstrap an arbitrary application's configured data source. The
    // host verified this private DB container, network, data volume and address.
    $address = (string)getenv('STEM_REVIEW_DB_ADDRESS');
    $hostname = (string)getenv('STEM_REVIEW_DB_HOSTNAME');
    if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !preg_match('/^stem-review-[0-9a-f]{24}-db$/D', $hostname)
            || gethostbyname('db') !== $address) {
        throw new RuntimeException('HOLD: isolated database address mismatch');
    }
    $DBH = new PDO("mysql:host=$address;dbname=imathas;charset=utf8mb4", 'imathas',
        getenv('IMATHAS_DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($DBH->query('SELECT @@hostname')->fetchColumn() !== $hostname) {
        throw new RuntimeException('HOLD: unexpected review database identity');
    }
} else {
    require '/var/www/html/config.php';
}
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

// A partial rerun must never make an earlier assignment or question invisible.
// Preserve a teacher's ordering. An edited block structure needs manual review.
function reviewOrder(array $wanted, $previous, array $existing): array {
    if (!is_array($previous)) {
        throw new RuntimeException('HOLD: invalid or edited review order');
    }
    $old = [];
    foreach ($previous as $id) {
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string)$id) || (int)$id <= 0) {
            throw new RuntimeException('HOLD: cannot overwrite an edited review block');
        }
        $old[] = (int)$id;
    }
    if (array_diff($old, $wanted) || count($old) !== count(array_unique($old))) {
        throw new RuntimeException('HOLD: would hide an existing review item, supply the complete set or start a fresh stack');
    }
    if (array_diff($existing, $old)) {
        throw new RuntimeException('HOLD: cannot restore an item removed by a teacher');
    }
    if ($old === array_values(array_intersect($wanted, $old))) {
        return $wanted;
    }
    return array_merge($old, array_diff($wanted, $old));
}

function reviewRowDigest(int $id): string {
    global $DBH;
    // The application timestamps edits to the second. Compare the actual saved
    // fields too, under the same row lock used by the pending transaction.
    $stmt = $DBH->prepare('SELECT description,qtype,control,qcontrol,qtext,answer,solution,solutionopts,extref,
        ownerid,license,otherattribution,deleted FROM imas_questionset WHERE id=? FOR UPDATE');
    $stmt->execute([$id]);
    return hash('sha256', serialize($stmt->fetch(PDO::FETCH_NUM)));
}

$chapterLabel = seedChapterLabel($book);
$courseName = "{$book['book']} - $chapterLabel review";
$pw = trim((string)fgets(STDIN));
if (strlen($pw) < 12) {
    fwrite(STDERR, "Pass the review teacher's password on stdin.\n");
    exit(1);
}
if ($managed) $DBH->beginTransaction();
$now = time();
$owner = (int)one('SELECT id FROM imas_users WHERE SID=?', ['reviewer']);
if (!$owner) {
    $owner = ins('imas_users', ['SID' => 'reviewer', 'password' => password_hash($pw, PASSWORD_DEFAULT), 'rights' => 40,
        'FirstName' => 'Review', 'LastName' => 'Teacher', 'email' => 'reviewer@example.invalid']);
} elseif ($managed && !password_verify($pw, (string)one('SELECT password FROM imas_users WHERE id=?', [$owner]))) {
    throw new RuntimeException('HOLD: reviewer account does not belong to this private stack');
}
$cid = (int)one('SELECT id FROM imas_courses WHERE name=? AND ownerid=?', [$courseName, $owner]);
if (!$cid) {
    $cid = ins('imas_courses', ['name' => $courseName, 'ownerid' => $owner, 'enrollkey' => bin2hex(random_bytes(6)),
        'available' => 0, 'itemorder' => serialize([]), 'blockcnt' => 1, 'theme' => 'modern.css', 'deftime' => 600, 'latepasshrs' => 24,
        'startdate' => 0, 'enddate' => 2000000000, 'outcomes' => '', 'ancestors' => '', 'ltisecret' => bin2hex(random_bytes(4)),
        'jsondata' => '', 'level' => '', 'UIver' => 2]);
    ins('imas_teachers', ['userid' => $owner, 'courseid' => $cid]);
    ins('imas_gbscheme', ['courseid' => $cid, 'useweights' => 0, 'orderby' => 0, 'defgbmode' => gbmodeDefault(), 'usersort' => 0]);
} elseif ($managed && one('SELECT available FROM imas_courses WHERE id=? FOR UPDATE', [$cid])) {
    throw new RuntimeException('HOLD: existing course is not private');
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

$sets = $kept = $helps = $existingQuestions = [];
$previous = $book['text_gate']['previous'] ?? [];
$digests = [];
foreach ($questions as $id => $q) {
    $credit = $managed ? ($book['text_gate']['credits'][$id] ?? []) : $book;
    if ($managed && (!is_int($credit['license'] ?? null) || $credit['license'] < 0 || $credit['license'] > 5
            || !is_string($credit['attribution'] ?? null) || trim($credit['attribution']) === '')) {
        throw new RuntimeException('HOLD: missing per-question attribution or license');
    }
    $row = ['description' => $q['TITLE'], 'qtype' => $q['TYPE'], 'control' => $q['CONTROL'], 'qtext' => $q['QTEXT'],
        'solution' => $q['SOLUTION'], 'solutionopts' => $q['solutionopts'], 'extref' => $q['extref']];
    $qsid = (int)one('SELECT id FROM imas_questionset WHERE uniqueid=?', [seedUid($book, $id)]);
    if ($managed && !$qsid && isset($previous[$id])) {
        throw new RuntimeException('HOLD: cannot restore a deleted question');
    }
    if ($managed && $qsid) $existingQuestions[$qsid] = true;
    $changed = $managed && $qsid && !hash_equals((string)($previous[$id] ?? ''), reviewRowDigest($qsid));
    $keep = $qsid && ($changed || one('SELECT lastmoddate>adddate FROM imas_questionset WHERE id=?', [$qsid]));
    if ($keep) {
        $kept[] = $id;
    } else if ($qsid) {
        $DBH->prepare('UPDATE imas_questionset SET description=?,qtype=?,control=?,qtext=?,solution=?,solutionopts=?,extref=?,license=?,otherattribution=?,adddate=?,lastmoddate=?,deleted=0 WHERE id=?')
            ->execute([...array_values($row), $credit['license'] ?? 3, $credit['attribution'], $now, $now, $qsid]);
    } else {
        $qsid = ins('imas_questionset', $row + ['uniqueid' => seedUid($book, $id), 'adddate' => $now, 'lastmoddate' => $now, 'ownerid' => $owner,
            'author' => 'MyOpenSTEM', 'userights' => 0, 'license' => $credit['license'] ?? 3, 'qcontrol' => '', 'answer' => '',
            'ancestors' => '', 'ancestorauthors' => '', 'otherattribution' => $credit['attribution'], 'isrand' => 1, 'deleted' => 0]);
    }
    if ($managed && (!$keep || isset($previous[$id]))) {
        $digests[$id] = $keep ? $previous[$id] : reviewRowDigest($qsid);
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

$items = $existingItems = [];
foreach ($sets as $name => $qsids) {
    $aid = (int)one('SELECT id FROM imas_assessments WHERE courseid=? AND name=?', [$cid, $name]);
    $existing = $aid !== 0;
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
    $order = $existingMembers = [];
    foreach ($qsids as $qsid) {
        $member = (int)one('SELECT id FROM imas_questions WHERE assessmentid=? AND questionsetid=?'
            . ($managed ? ' FOR UPDATE' : ''), [$aid, $qsid]);
        if ($managed && isset($existingQuestions[$qsid])) {
            if (!$member) throw new RuntimeException('HOLD: cannot restore a removed question membership');
            $existingMembers[] = $member;
        }
        $order[] = $member ?: ins('imas_questions', ['assessmentid' => $aid, 'questionsetid' => $qsid,
            'category' => '0', 'showhints' => -1]);
    }
    $points = 10 * count($order);
    if ($managed) {
        $saved = (string)one('SELECT itemorder FROM imas_assessments WHERE id=? FOR UPDATE', [$aid]);
        $prior = $saved === '' ? [] : explode(',', $saved);
        $order = reviewOrder($order, $prior, $existingMembers);
        $points = (float)one('SELECT ptsposs FROM imas_assessments WHERE id=? FOR UPDATE', [$aid])
            + (count($order) - count($prior)) * (float)one('SELECT defpoints FROM imas_assessments WHERE id=? FOR UPDATE', [$aid]);
    }
    $DBH->prepare('UPDATE imas_assessments SET itemorder=?, ptsposs=? WHERE id=?')
        ->execute([implode(',', $order), $points, $aid]);
    $item = (int)one("SELECT id FROM imas_items WHERE courseid=? AND itemtype='Assessment' AND typeid=?"
        . ($managed ? ' FOR UPDATE' : ''), [$cid, $aid]);
    if ($managed && !$item) throw new RuntimeException('HOLD: missing review course item');
    if ($existing) $existingItems[] = $item;
    $items[] = $item;
}
if ($managed) {
    $prior = unserialize((string)one('SELECT itemorder FROM imas_courses WHERE id=? FOR UPDATE', [$cid]),
        ['allowed_classes' => false]);
    $items = reviewOrder($items, $prior, $existingItems);
}
$DBH->prepare('UPDATE imas_courses SET itemorder=? WHERE id=?')->execute([serialize($items), $cid]);
if ($managed) {
    // The host rechecks the independent evidence and every staged input before
    // this disposable database commits. EOF, failure or a changed file rolls back.
    echo "RECHECK\n";
    flush();
    if (!hash_equals((string)getenv('STEM_PREFLIGHT_INPUT'), trim((string)fgets(STDIN)))) {
        $DBH->rollBack();
        fwrite(STDERR, "HOLD: review inputs changed, transaction rolled back\n");
        exit(1);
    }
    $DBH->commit();
}
$result = ['cid' => $cid, 'questions' => count($questions), 'assignments' => array_map('count', $sets),
    'keptYourEdits' => $kept];
if ($managed) $result['rowDigests'] = (object)$digests;
echo json_encode($result), "\n";
