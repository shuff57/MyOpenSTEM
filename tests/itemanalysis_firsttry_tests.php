<?php
// Verification of the Item Analysis full-credit rates (course/gb-itemanalysis2.php)
//(c) 2026 IMathAS
//
// Run it from the command line.  It needs no config, database server, or course:
//   php tests/itemanalysis_firsttry_tests.php
//
// 1. ItemAnalysisFuncs::isFirstTryFullCredit() and isFinalFullCredit() on
//    stored-record fixtures: parts, retries, regenerated versions, overrides
// 2. The Item Analysis page itself, run on synthetic records in a stubbed
//    course: the counting, denominators, group row, filters, and table shape

if (PHP_SAPI !== 'cli') {
	exit('This script only runs from the command line.');
}
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
	throw new ErrorException($str, 0, $no, $file, $line);
});
define('STUB_DIR', sys_get_temp_dir() . '/itemanalysis_test_' . getmypid());
define('PAGE_MARKER', '@@RESULT@@');

$checks = 0;
$fails = 0;

/**
 * Record one check
 * @param string $label
 * @param mixed $got
 * @param mixed $expected
 */
function check($label, $got, $expected) {
	global $checks, $fails;
	$checks++;
	if ($got !== $expected) {
		$fails++;
		echo 'FAIL ' . $label . ': got ' . var_export($got, true) . ', expected ' . var_export($expected, true) . "\n";
	}
}

/**
 * Build a question version as AssessRecord stores it.
 * @param int    $qid     imas_questions.id
 * @param array  $tries   part => list of raw scores, one per try
 * @param array|bool $weights  answer weight per part; true for 1 per part, false to leave unrecorded
 * @param array  $extra    fields to add or replace, e.g. scoreoverride
 * @return array
 */
function qver($qid, array $tries, $weights = true, array $extra = []) {
	$nparts = max(1, count($tries), is_array($weights) ? count($weights) : 0);
	$out = ['qid' => $qid, 'seed' => 1, 'tries' => []];
	if ($weights !== false) {
		$out['answeights'] = is_array($weights) ? array_values($weights) : array_fill(0, $nparts, 1);
	}
	$scored = [];
	for ($pn = 0; $pn < $nparts; $pn++) {
		$raws = array_values($tries[$pn] ?? []);
		$scored[$pn] = -1;
		if (count($raws) === 0) {
			continue;
		}
		$out['tries'][$pn] = array_map(function ($raw) {
			return ['sub' => 0, 'time' => 4, 'stuans' => 'ans', 'raw' => $raw];
		}, $raws);
		// the try the score is kept from, as reTotalAssess records it:
		// the last of the best-scoring tries, or the last try if none scored
		$best = -1;
		foreach ($raws as $i => $raw) {
			if ($best < 0 || ($raw > 0 && $raws[$best] <= $raw)) {
				$best = $i;
			}
		}
		$scored[$pn] = $best;
	}
	$out['scored_try'] = $scored;
	return array_replace($out, $extra);
}

/**
 * Build a question in an assessment version.
 * @param array $versions    question versions, in the order they were generated
 * @param float $rawscore    final awarded raw score, as reTotalAssess stores it
 * @param int   $scoredver   question version kept for the score
 * @param array $extra       fields to add or replace
 * @return array
 */
function qdata(array $versions, $rawscore, $scoredver = 0, array $extra = []) {
	// only the kept version carries scored_try
	foreach ($versions as $i => &$ver) {
		if ($i != $scoredver) {
			unset($ver['scored_try']);
		}
	}
	unset($ver);
	return array_replace([
		'score' => round($rawscore, 2), 'rawscore' => round($rawscore, 4), 'time' => 0,
		'scored_version' => $scoredver, 'question_versions' => $versions
	], $extra);
}

/**
 * Single-part question with the given raw scores on its tries
 * @param int   $qid        imas_questions.id (default 101)
 * @param array $qextra     fields to add or replace on the question
 * @param array $verextra   fields to add or replace on its version
 */
function q1(array $tries, $rawscore, $qid = 101, array $qextra = [], array $verextra = []) {
	return qdata([qver($qid, [0 => $tries], true, $verextra)], $rawscore, 0, $qextra);
}

// ---------------------------------------------------------------------------------------------
// 1. Classification of one student's question
// ---------------------------------------------------------------------------------------------

// The page checks in part 2 re-run this script with --render-page.  That child
// process builds a stub course around a copy of the real page and runs it;
// whatever the page prints, or exits with, follows the marker.
if (($argv[1] ?? '') === '--render-page') {
	ob_start();
	register_shutdown_function(function () {
		$html = ob_get_clean();
		chdir('/');
		remove_dir(STUB_DIR);
		echo "\n" . PAGE_MARKER . json_encode(['html' => $html]);
	});
	$page = build_stub_course($argv[2] ?? 'sectionA');
	// The web server runs the page with its own directory as the working
	// directory; its ../ includes are resolved from there.
	chdir(dirname($page));
	require $page;
	exit;
}

require_once __DIR__ . '/../includes/itemanalysisfuncs.php';

// the score is kept from the last try when scores aren't shown during the attempt
$lastTryKept = ['scored_try' => [1]];
$cases = [
	['right on the first try', q1([1], 1), true, true],
	['wrong, then right', q1([0, 1], 1), false, true],
	['partial credit on the first try', q1([0.5], 0.5), false, false],
	['three tries', q1([0, 0.5, 1], 1), false, true],
	['right first try, changed to wrong on the last try', q1([1, 0], 0, 101, [], $lastTryKept), true, false],
	['nothing submitted', q1([], 0), false, false],
	['regenerated after a wrong try',
		qdata([qver(101, [0 => [0]]), qver(101, [0 => [1]])], 1, 1), false, true],
	['regenerated before submitting anything',
		qdata([qver(101, []), qver(101, [0 => [1]])], 1, 1), false, true],
	['regenerated twice: right first, wrong second version, right third',
		qdata([qver(101, [0 => [1]]), qver(101, [0 => [0]]), qver(101, [0 => [1]])], 1, 0), true, true],
	['the kept version selected a different question from the group',
		qdata([qver(101, [0 => [1]]), qver(102, [0 => [1]])], 1, 1), false, true],
	['multipart: every part right on the first try',
		qdata([qver(101, [0 => [1], 1 => [1]])], 1), true, true],
	['multipart: one part wrong on the first try',
		qdata([qver(101, [0 => [1], 1 => [0, 1]])], 1), false, true],
	['multipart: a part never tried',
		qdata([qver(101, [0 => [1]], [1, 1])], 0.5), false, false],
	['multipart: weighted parts, all right',
		qdata([qver(101, [0 => [1], 1 => [1]], [1, 2])], 1), true, true],
	['multipart: weighted parts, one at 99%',
		qdata([qver(101, [0 => [1], 1 => [0.99]], [1, 2])], 0.9933), false, false],
	['multipart: a low-weight part still needs full credit',
		qdata([qver(101, [0 => [1], 1 => [0]], [10000, 1])], 0.9999), false, false],
	['multipart: wrong part with weight 0 is ignored',
		qdata([qver(101, [0 => [1], 1 => [1], 2 => [0]], [1, 1, 0])], 1), true, true],
	['multipart: part with weight 0 never tried',
		qdata([qver(101, [0 => [1], 1 => [1]], [1, 1, 0])], 1), true, true],
	['multipart: "don\'t count" first try (-1) is ignored',
		qdata([qver(101, [0 => [-1], 1 => [1]])], 1), true, true],
	['multipart: every first try "don\'t count" (-1)',
		qdata([qver(101, [0 => [-1], 1 => [-1]])], 0), false, false],
	['manual grading item (-2), overridden to full', q1([-2], 1, 101, [], ['scoreoverride' => [1]]), false, true],
	['manual grading item (-2), not graded', q1([-2], 0), false, false],
	['part override turned a wrong first try into full credit',
		q1([0], 1, 101, [], ['scoreoverride' => [1]]), false, true],
	['whole-question override turned a wrong first try into full credit',
		q1([0], 1, 101, [], ['scoreoverride' => 1]), false, true],
	['override lowered a right first try', q1([1], 0, 101, [], ['scoreoverride' => [0]]), true, false],
	['withdrawn for full credit without ever being shown',
		qdata([qver(101, [])], 1, 0, ['withdrawn' => 1]), false, true],
	['withdrawn for zero points', qdata([qver(101, [])], 0, 0, ['withdrawn' => 1]), false, false],
	['answer weights never recorded', qdata([qver(101, [0 => [1]], false)], 1), true, true],
	['final score rounds up to full credit', q1([1], 0.99996), true, true],
	['final score just under full credit', q1([0.99], 0.9999), false, false],
	['final score below full credit', q1([0.995], 0.995), false, false],
	['no final score recorded', q1([1], 0, 101, ['rawscore' => null]), true, false],
	['not an array', null, false, false],
	['no question versions', ['rawscore' => 1], false, true],
	['corrupt first version', ['rawscore' => 1, 'question_versions' => ['x']], false, true],
];
foreach ($cases as $case) {
	list($label, $q, $first, $final) = $case;
	check('first try: ' . $label, ItemAnalysisFuncs::isFirstTryFullCredit($q), $first);
	check('final score: ' . $label, ItemAnalysisFuncs::isFinalFullCredit($q), $final);
}
check('pct: 2 of 3', ItemAnalysisFuncs::pct(2, 3), '67%');
check('pct: 0 of 5', ItemAnalysisFuncs::pct(0, 5), '0%');
check('pct: nothing to base it on', ItemAnalysisFuncs::pct(0, 0), 'N/A');

// ---------------------------------------------------------------------------------------------
// 2. The Item Analysis page
// ---------------------------------------------------------------------------------------------

/**
 * Remove the stub course directory
 * @param string $dir
 */
function remove_dir($dir) {
	foreach (glob($dir . '/*') as $entry) {
		is_dir($entry) ? remove_dir($entry) : unlink($entry);
	}
	rmdir($dir);
}

/**
 * Parse the rendered table.
 * @param string $html
 * @return array  header cell count, then for each body row
 *                ['cells' => texts, a colspan counting as that many cells, 'spans' => column count]
 */
function parse_table($html) {
	preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
	preg_match_all('/<th[ >]/', $m[1] ?? '', $ths);
	// the page leaves <tbody> and the group row unclosed, so cut the body off
	// at the sorting script that follows it and split rows at their <tr>
	$body = strstr($html, '<tbody>');
	$body = ($body === false) ? '' : strstr($body . '<script', '<script', true);
	$out = [];
	foreach (preg_split('/<tr[^>]*>/', $body, -1, PREG_SPLIT_NO_EMPTY) as $segment) {
		$row = strstr($segment . '</tr>', '</tr>', true);
		preg_match_all('/<t([dh])([^>]*)>(.*?)<\/t\1>/s', $row, $cells, PREG_SET_ORDER);
		$r = ['cells' => [], 'spans' => 0];
		foreach ($cells as $cell) {
			$span = preg_match('/colspan="?(\d+)/', $cell[2], $sm) ? (int) $sm[1] : 1;
			$text = html_entity_decode(preg_replace('/<[^>]*>/', '', $cell[3]), ENT_QUOTES | ENT_HTML401);
			$r['cells'] = array_merge($r['cells'], array_pad([trim($text)], $span, ''));
			$r['spans'] += $span;
		}
		if (count($cells) > 0) {
			$out[] = $r;
		}
	}
	return [count($ths[0] ?? []), $out];
}

/**
 * Run the page in a child process
 * @param string $scenario  sectionA, all, othercourse, or tutor
 * @return array  [the page's output, or null if it did not finish; anything else the process printed]
 */
function render_page($scenario) {
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) .
		' --render-page ' . escapeshellarg($scenario) . ' 2>&1');
	$pos = strrpos($out, PAGE_MARKER);
	if ($pos === false) {
		return [null, $out];
	}
	$result = json_decode(substr($out, $pos + strlen(PAGE_MARKER)), true);
	return [$result['html'], trim(substr($out, 0, $pos))];
}

/**
 * What each student's record holds: section, locked flag, and the questions.
 * Questions are 101 (one part), 102 (essay), 103 and 104 (a group), 105 (two parts).
 */
function scenarios() {
	$right = function ($qid) { return q1([1], 1, $qid); };
	$retried = function ($qid) { return q1([0, 1], 1, $qid); };
	$essay = function ($override, $rawscore) {
		$extra = $override === null ? [] : ['scoreoverride' => [$override]];
		return qdata([qver(102, [0 => [-2]], true, $extra)], $rawscore);
	};
	$part = function ($a, $b, $rawscore) {
		return qdata([qver(105, [0 => $a, 1 => $b])], $rawscore);
	};
	$none = function ($qid) {
		return qdata([qver($qid, [])], 0);
	};
	return [
		11 => ['A', 0, [$right(101), $essay(1, 1), $right(103), $retried(104), $part([1], [1], 1)]],
		12 => ['A', 0, [$retried(101), $essay(0.5, 0.5), $retried(103), $retried(104), $part([0, 1], [1], 1)]],
		13 => ['A', 0, [q1([1, 0], 0, 101, [], ['scored_try' => [1]]), $essay(null, 0), q1([0, 0], 0, 103),
			$right(104), $part([1], [0.5], 0.75)]],
		14 => ['A', 0, [
			qdata([qver(101, []), qver(101, [0 => [1]])], 1, 1), $none(102), $right(103), $right(104),
			qdata([qver(105, [0 => [1]], [1, 1]), qver(105, [0 => [1], 1 => [1]])], 1, 1),
		]],
		15 => ['A', 0, [$none(101), $none(102), $none(103), $none(104), $none(105)]],
		16 => ['B', 0, [$right(101), $essay(1, 1), $right(103), $right(104), $part([1], [1], 1)]],
		17 => ['A', 1, [$right(101), $essay(1, 1), $right(103), $right(104), $part([1], [1], 1)]],
	];
}

/**
 * Create a directory holding a copy of the real Item Analysis page, wired to
 * the real ItemAnalysisFuncs and Sanitize, with empty stand-ins for the rest
 * of what the page includes.  Sets up the course in an in-memory database and
 * the globals init.php and header.php provide.
 * @param string $scenario
 * @return string  path of the page to run
 */
function build_stub_course($scenario) {
	foreach (['assessment', 'includes', 'course'] as $sub) {
		mkdir(STUB_DIR . '/' . $sub, 0700, true);
	}
	foreach (['init.php', 'header.php', 'footer.php', 'includes/gbmode.php', 'assessment/catscores.php'] as $stub) {
		file_put_contents(STUB_DIR . '/' . $stub, "<?php\n");
	}
	copy(__DIR__ . '/../course/gb-itemanalysis2.php', STUB_DIR . '/course/gb-itemanalysis2.php');
	// the page finds the real ItemAnalysisFuncs where it expects its include
	file_put_contents(STUB_DIR . '/includes/itemanalysisfuncs.php', "<?php\nrequire_once " .
		var_export(realpath(__DIR__ . '/../includes/itemanalysisfuncs.php'), true) . ";\n");

	if (!function_exists('_')) {
		function _($text) { return $text; }
	}
	function loadGbMode($cid, $useGet = true, $store = false, $defgbmode = null) { return 0; }
	function gbmodeGet($gbmode, $field) { return 0; }

	require_once __DIR__ . '/../includes/sanitize.php';
	$DBH = new PDO('sqlite::memory:');
	$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$DBH->exec('CREATE TABLE imas_assessments (id INTEGER PRIMARY KEY, defpoints INT, name TEXT,
		itemorder TEXT, defoutcome INT, showhints INT, courseid INT, tutoredit INT, submitby TEXT, showwork INT)');
	$DBH->exec('CREATE TABLE imas_students (id INTEGER PRIMARY KEY, userid INT, courseid INT, locked INT, section TEXT)');
	$DBH->exec('CREATE TABLE imas_assessment_records (userid INT, assessmentid INT, scoreddata BLOB)');
	$DBH->exec('CREATE TABLE imas_content_track (userid INT, courseid INT, type TEXT, typeid INT)');
	$DBH->exec('CREATE TABLE imas_questionset (id INTEGER PRIMARY KEY, description TEXT, qtype TEXT,
		control TEXT, extref TEXT)');
	$DBH->exec('CREATE TABLE imas_questions (id INTEGER PRIMARY KEY, questionsetid INT, assessmentid INT,
		points INT, withdrawn INT, showhints INT, showwork INT, extracredit INT, category INT)');
	$stm = $DBH->prepare('INSERT INTO imas_assessments VALUES (7, 1, ?, ?, 0, ?, ?, ?, ?, ?)');
	$stm->execute(['Quiz', '101,102,103~104,105', $scenario === 'hints' ? 2 : 0,
		$scenario === 'othercourse' ? 4 : 3, $scenario === 'tutor' ? 2 : 0, 'by_question', 0]);
	$rec = $DBH->prepare('INSERT INTO imas_assessment_records VALUES (?, 7, ?)');
	foreach (scenarios() as $uid => $stu) {
		$DBH->prepare('INSERT INTO imas_students (userid, courseid, locked, section) VALUES (?, 3, ?, ?)')->execute([$uid, $stu[1], $stu[0]]);
		$scoreddata = ['scored_version' => 0, 'submissions' => [0], 'autosaves' => [],
			'assess_versions' => [['starttime' => 100, 'lastchange' => 100, 'status' => 0, 'score' => 0,
				'questions' => array_values($stu[2])]]];
		$rec->bindValue(1, $uid);
		$rec->bindValue(2, gzcompress(json_encode($scoreddata)), PDO::PARAM_LOB);
		$rec->execute();
	}
	$qset = $DBH->prepare('INSERT INTO imas_questionset VALUES (?, ?, ?, ?, ?)');
	$question = $DBH->prepare('INSERT INTO imas_questions VALUES (?, ?, 7, 1, 0, 0, 0, 0, 0)');
	foreach ([101, 102, 103, 104, 105] as $qid) {
		$qset->execute([1000 + $qid, 'Question ' . $qid, $qid == 102 ? 'essay' : 'numfunc', '', '']);
		$question->execute([$qid, 1000 + $qid]);
	}

	// globals init.php and header.php provide
	$GLOBALS['DBH'] = $DBH;
	$GLOBALS['imasroot'] = '/imas';
	$GLOBALS['staticroot'] = '/static';
	$GLOBALS['coursename'] = 'Course';
	$GLOBALS['breadcrumbbase'] = '';
	$GLOBALS[$scenario === 'tutor' ? 'tutorid' : 'teacherid'] = 1;
	$_SESSION = [];
	$_COOKIE = [];
	$_GET = ['cid' => 3, 'aid' => 7, 'partdetails' => 'true'];
	if ($scenario === 'sectionA') {
		$_GET['secfilter'] = 'A';
	}
	return STUB_DIR . '/course/gb-itemanalysis2.php';
}

/**
 * Cells of the body row whose first cell is $first
 */
function find_row(array $rows, $first) {
	foreach ($rows as $row) {
		if ($row['cells'][0] === (string) $first) {
			return $row['cells'];
		}
	}
	return [];
}

/**
 * Run one scenario and check cells of its table.
 * @param string $scenario
 * @param array $expect     row => column => expected text
 * @param int   $wantcols   columns the header should have
 */
function page_checks($scenario, array $expect, $wantcols) {
	global $checks, $fails;
	list($html, $other) = render_page($scenario);
	$checks++;
	if ($html === null || $other !== '' || strpos($html, '<tbody>') === false) {
		$fails++;
		echo "FAIL page ($scenario) did not render its table:\n$other\n$html\n";
		return;
	}
	list($cols, $rows) = parse_table($html);
	// 0 #, 1 Question, 2 Grade, 3 Average Score, 4 Full Credit First Try, 5 Full Credit Final Score
	foreach ($expect as $num => $cells) {
		$row = find_row($rows, $num);
		foreach ($cells as $i => $expected) {
			check("page ($scenario) row $num cell $i", $row[$i] ?? null, $expected);
		}
	}
	$isPart = function ($r) {
		return in_array($r['cells'][1] ?? '', ['Part 1', 'Part 2']);
	};
	$spans = array_column($rows, 'spans');
	check("page ($scenario): column count", $cols, $wantcols);
	check("page ($scenario): all rows line up with the header",
		array_values(array_unique($spans)), [$cols]);
	check("page ($scenario): the part rows are there", count(array_filter($rows, $isPart)), 2);
	// numeric sorting for the # column, text for Question, none for Grade,
	// numeric again from Average Score through the time column, and for the
	// help column when the assessment has one
	$sort = "initSortTable('myTable',Array('N','S',false,'N','N','N','N','N','N'" .
		($wantcols == 11 ? ",'N'" : '') . ",false),true);";
	check("page ($scenario): sorting is set up for the new columns", strpos($html, $sort) !== false, true);
	if ($scenario === 'sectionA') {
		check('header describes the first try column',
			strpos($html, '<th scope="col" title="Full credit on the first recorded try of each scored part') !== false, true);
		check('header labels', strpos($html, 'First Try<br/>% Full Credit</th>') !== false &&
			strpos($html, 'Final Score<br/>% Full Credit</th>') !== false, true);
		check('the explanation is printed',
			strpos($html, 'First Try counts full credit on the first recorded submission') !== false, true);
	}
}

// Student 11 is right on the first try everywhere; 12 retried; 13 was right on
// the first try of the first question but wrong on its last try; 14
// regenerated that question before submitting anything and left the essay
// blank.  With the section A filter, student 15 started but attempted nothing,
// 16 is in section B, and 17 is locked.  So four students completed the first
// question: 11, 12, 13, and 14.
page_checks('sectionA', [
	1 => [3 => '75%', 4 => '50%', 5 => '75%'],
	2 => [4 => 'N/A', 5 => '33%'],      // essay: first-try success isn't graded automatically
	3 => [4 => '50%', 5 => '88%'],     // group average row: pooled over both questions
	'3-1' => [4 => '50%', 5 => '75%'],
	'3-2' => [4 => '50%', 5 => '100%'],
	4 => [4 => '25%', 5 => '75%'],
], 10);
// Without the filter student 16 counts too; the locked student 17 still doesn't.
page_checks('all', [1 => [4 => '60%', 5 => '80%']], 10);
// With help links the table has one column more.
page_checks('hints', [1 => [4 => '60%', 5 => '80%']], 11);

// The page exits with a message, before its table, in these two cases
foreach (['othercourse' => 'Invalid assessment ID',
	'tutor' => 'You not have access to view scores for this assessment'] as $scenario => $message) {
	list($html, $other) = render_page($scenario);
	check("page ($scenario) is refused", $other === '' && strpos((string) $html, $message) !== false &&
		strpos((string) $html, '<tbody>') === false, true);
}

echo $checks . ' checks, ' . $fails . " failed\n";
exit($fails > 0 ? 1 : 0);
