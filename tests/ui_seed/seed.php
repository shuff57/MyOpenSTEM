<?php
if (PHP_SAPI !== 'cli') exit(2);
//Runs inside the app container as www-data (see reset.sh), on a freshly bootstrapped database. Creates the fictional
//users, courses, question library and assignments for UI work. It makes no student attempts: seed.py does that in a
//real browser. ROLEPW is the password every user here shares. Prints the ids seed.py needs as JSON.
chdir('/var/www/html');
require '/var/www/html/config.php';
ini_set('display_errors', 'stderr'); //config.php hides errors, which would make a failure here silent
require_once '/var/www/html/includes/gbmode.php';
$DBH->exec("SET SESSION sql_mode=''");
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pw = getenv('ROLEPW');
if (strlen((string) $pw) < 12) { fwrite(STDERR, "ROLEPW must be set (12+ characters)\n"); exit(1); }
if ($DBH->query("SELECT COUNT(*) FROM imas_courses")->fetchColumn() > 0) {
	fwrite(STDERR, "The database already has courses. Run reset.sh build, which starts from an empty one.\n");
	exit(1);
}

function ins($table, $row) {
	global $DBH;
	$keys = implode(',', array_keys($row));
	$ph = implode(',', array_fill(0, count($row), '?'));
	$DBH->prepare("INSERT INTO $table ($keys) VALUES ($ph)")->execute(array_values($row));
	return intval($DBH->lastInsertId());
}

$now = time();
$hash = password_hash($pw, PASSWORD_DEFAULT);

$users = array();
foreach (array(
	array('rrivera', 40, 'Rosa', 'Rivera'),
	array('nalvarez', 40, 'Nico', 'Alvarez'),
	array('jprice', 10, 'Jordan', 'Price'),
	array('mchen', 10, 'Maya', 'Chen'),
	array('dbrooks', 10, 'Devon', 'Brooks'),
	array('pnair', 10, 'Priya', 'Nair'),
	array('swhitfield', 10, 'Sam', 'Whitfield'),
	array('lortega', 10, 'Lucas', 'Ortega'),
	array('abello', 10, 'Aisha', 'Bello'),
	array('nkim', 10, 'Noah', 'Kim'),
	array('kmorgan', 10, 'Kai', 'Morgan'),
) as $u) {
	$users[$u[0]] = ins('imas_users', array('SID' => $u[0], 'password' => $hash, 'rights' => $u[1],
		'FirstName' => $u[2], 'LastName' => $u[3], 'email' => $u[0] . '@example.invalid'));
}

//the rows the app's own "add course" makes (admin/actions.php), with its defaults
function course($name, $owner, $key) {
	$cid = ins('imas_courses', array('name' => $name, 'ownerid' => $owner, 'enrollkey' => $key, 'available' => 0,
		'itemorder' => serialize(array()), 'blockcnt' => 1, 'theme' => 'modern.css', 'deftime' => 600, 'latepasshrs' => 24,
		'startdate' => 0, 'enddate' => 2000000000, 'outcomes' => '', 'ancestors' => '',
		'ltisecret' => substr(bin2hex(random_bytes(8)), 0, 8), 'jsondata' => '', 'level' => '', 'UIver' => 2));
	ins('imas_teachers', array('userid' => $owner, 'courseid' => $cid));
	ins('imas_gbscheme', array('courseid' => $cid, 'useweights' => 0, 'orderby' => 0, 'defgbmode' => gbmodeDefault(), 'usersort' => 0));
	return $cid;
}
$cid = course('Algebra 1 - Period 3', $users['rrivera'], 'river42');
$emptycid = course('Algebra 1 - Period 5', $users['nalvarez'], 'maple57');

foreach (array('jprice', 'mchen', 'dbrooks', 'pnair', 'swhitfield', 'lortega', 'abello', 'nkim') as $sid) {
	ins('imas_students', array('userid' => $users[$sid], 'courseid' => $cid, 'gbcomment' => '', 'gbinstrcomment' => '', 'custominfo' => ''));
}

//---- question library ----
//key => [description, qtype, question text, correct answer (number, choice index, or null), wrong answer, choices]
$questions = array(
	'lin1' => array('Solve a two-step equation', 'number', 'Solve for x: `3x + 4 = 19`', 5, 7),
	'lin2' => array('Solve an equation with x on both sides', 'number', 'Solve for x: `5x - 7 = 2x + 11`', 6, 4),
	'lin3' => array('Word problem: movie tickets and popcorn', 'number',
		'You have $32. You buy one popcorn for $5 and spend the rest on movie tickets that cost $9 each. How many tickets can you buy?', 3, 4),
	'lin4' => array('Which value makes the equation true?', 'choices', 'Which value of x makes `2(x - 3) = 10` true?', 2, 0,
		array('2', '5', '8', '16')),
	'lin5' => array('Write an equation: gym membership cost', 'choices',
		'A gym charges a $20 sign-up fee and $15 per month. Which equation gives the total cost C after m months?', 1, 0,
		array('C = 20m + 15', 'C = 15m + 20', 'C = 35m', 'C = 15m - 20')),
	'slp1' => array('Slope between two points', 'number', 'What is the slope of the line through the points (1, 2) and (4, 11)?', 3, 9),
	'slp2' => array('Find the y-intercept', 'number', 'What is the y-intercept of the line `y = -2x + 7`?', 7, -2),
	'slp3' => array('Match slope and y-intercept to an equation', 'choices',
		'Which equation has a slope of one half and a y-intercept of -3?', 0, 1,
		array('`y = 1/2 x - 3`', '`y = -3x + 1/2`', '`y = 2x - 3`', '`y = 1/2 x + 3`')),
	'slp4' => array('Sign of the slope from a picture in words', 'choices',
		'A line goes down as you move from left to right. What must be true about its slope?', 1, 0,
		array('The slope is positive.', 'The slope is negative.', 'The slope is zero.', 'The line has no slope.')),
	'why1' => array('Explain your reasoning: how many solutions?', 'essay',
		'Maria says the equation `4x + 8 = 4(x + 2)` has no solution. Is Maria correct? Explain your reasoning in complete sentences.', null, null),
	'ineq1' => array('Solve a one-step inequality', 'number', 'The solutions of `x + 6 > 10` are `x > k`. What is k?', 4, 16),
	'ineq2' => array('Smallest whole number solution', 'number', 'What is the smallest whole number that makes `3x > 12` true?', 5, 4),
	'ineq3' => array('Which number is a solution?', 'choices', 'Which number is a solution of `2x - 1 < 5`?', 0, 3,
		array('2', '3', '4', '5')),
	'gr1' => array('Find a point on a line', 'number', 'For the line `y = 2x - 1`, what is y when x = 4?', 7, 9),
	'gr2' => array('Which point is on the line?', 'choices', 'Which point is on the line `y = x + 3`?', 2, 0,
		array('(3, 0)', '(5, 2)', '(2, 5)', '(1, 3)')),
);

$libid = ins('imas_libraries', array('uniqueid' => $now . '900', 'adddate' => $now, 'lastmoddate' => $now,
	'name' => 'Algebra 1 - Starter Questions', 'ownerid' => $users['rrivera'], 'userights' => 8, 'parent' => 0, 'groupid' => 0));

function ctl_string($s) { return "'" . str_replace("'", "\\'", $s) . "'"; }
$qsids = array();
$i = 0;
foreach ($questions as $key => $q) {
	list($desc, $qtype, $qtext, $answer) = $q;
	$qtext = str_replace('$', '\\$', $qtext); //a bare $ would be read as a variable
	if ($qtype === 'number') {
		$control = "\$answer = $answer";
	} else if ($qtype === 'choices') {
		$control = '$questions = array(' . implode(', ', array_map('ctl_string', $q[5])) . ")\n\$answer = $answer\n\$noshuffle = \"all\"";
	} else {
		$control = '$answerboxsize = "6, 70"';
	}
	$qsids[$key] = ins('imas_questionset', array('uniqueid' => $now . (100 + $i++), 'adddate' => $now, 'lastmoddate' => $now,
		'ownerid' => $users['rrivera'], 'author' => 'Rivera,Rosa', 'userights' => 2, 'license' => 1, 'description' => $desc,
		'qtype' => $qtype, 'control' => $control, 'qcontrol' => '', 'qtext' => $qtext, 'answer' => '', 'solution' => '',
		'extref' => '', 'ancestors' => '', 'ancestorauthors' => '', 'otherattribution' => '', 'isrand' => 0, 'deleted' => 0));
	ins('imas_library_items', array('libid' => $libid, 'qsetid' => $qsids[$key], 'ownerid' => $users['rrivera'], 'lastmoddate' => $now));
}

//---- assignments ----
//Dates are set by dates.php, which keeps them relative to today.
$assessments = array(
	'linear' => array('Linear equations practice', 'by_question', array('lin1', 'lin2', 'lin3', 'lin4', 'lin5'),
		'Solve each equation or answer the question. You have three tries on each one.'),
	'explain' => array('Explain your reasoning', 'by_assessment', array('why1'),
		'Write your answer in complete sentences. Your teacher will read and score it.'),
	'slope' => array('Slope and intercept quiz', 'by_assessment', array('slp1', 'slp2', 'slp3', 'slp4'),
		'Answer all four questions, then turn in the quiz. You can turn it in once.'),
	'ineq' => array('Inequalities homework', 'by_question', array('ineq1', 'ineq2', 'ineq3'),
		'Answer each question. You have three tries on each one.'),
	'graphing' => array('Graphing lines', 'by_question', array('gr1', 'gr2'),
		'Practice reading points from the equation of a line.'),
);
$out = array();
$items = array();
foreach ($assessments as $akey => $a) {
	list($name, $submitby, $qkeys, $summary) = $a;
	$quiz = ($submitby === 'by_assessment');
	$aid = ins('imas_assessments', array('name' => $name, 'courseid' => $cid, 'summary' => '<p>' . $summary . '</p>', 'intro' => '',
		'startdate' => 0, 'enddate' => 2000000000, 'reviewdate' => 2000000000, 'avail' => 1, 'ver' => 2,
		'displaymethod' => 'skip', 'submitby' => $submitby, 'keepscore' => 'best', 'defpoints' => 10,
		'defattempts' => $quiz ? 1 : 3, 'defpenalty' => 0, 'defregens' => 1, 'defregenpenalty' => 0,
		'showscores' => $quiz ? 'at_end' : 'during', 'showans' => $quiz ? 'never' : 'after_lastattempt',
		'viewingb' => 'immediately', 'scoresingb' => 'immediately', 'ansingb' => 'after_due',
		'eqnhelper' => 2, 'showtips' => 2, 'showhints' => 3, 'allowlate' => 1, 'caltag' => '?', 'calrtag' => 'R',
		'deffeedback' => '', 'itemorder' => '', 'password' => '', 'ltisecret' => '', 'endmsg' => '', 'viddata' => '',
		'ancestors' => '', 'extrefs' => '', 'reqscorejson' => '', 'drilljson' => '', 'ptsposs' => 10 * count($qkeys)));
	$qids = array();
	foreach ($qkeys as $k) {
		$qids[] = ins('imas_questions', array('assessmentid' => $aid, 'questionsetid' => $qsids[$k], 'category' => '0'));
	}
	//points/attempts/penalty 9999 and showhints -1 mean "use the assignment's default"
	$DBH->prepare('UPDATE imas_questions SET showhints=-1 WHERE assessmentid=?')->execute(array($aid));
	$DBH->prepare('UPDATE imas_assessments SET itemorder=? WHERE id=?')->execute(array(implode(',', $qids), $aid));
	$items[$akey] = ins('imas_items', array('courseid' => $cid, 'itemtype' => 'Assessment', 'typeid' => $aid));
	$out[$akey] = array('aid' => $aid, 'name' => $name, 'submitby' => $submitby, 'questions' => array_map(function ($k) use ($questions) {
		return array('key' => $k, 'qtype' => $questions[$k][1], 'right' => $questions[$k][3], 'wrong' => $questions[$k][4]);
	}, $qkeys));
}
//course page order: by due date
$DBH->prepare('UPDATE imas_courses SET itemorder=? WHERE id=?')->execute(array(
	serialize(array($items['linear'], $items['explain'], $items['slope'], $items['ineq'], $items['graphing'])), $cid));

echo json_encode(array('cid' => $cid, 'emptycid' => $emptycid, 'libid' => $libid, 'users' => $users, 'assessments' => $out)), "\n";
