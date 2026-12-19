<?php
if (PHP_SAPI !== 'cli') exit(2);
//Runs inside the app container (see sim_live.sh). Seeds a throwaway database with one student, one course and
//one assessment holding the sim's sample question from docs/<SIM>-sim.md (copied to /tmp/sim.md), verbatim
//(or its predict-first variant when SIM_VARIANT=predict).
//Prints the new ids as JSON.
chdir('/var/www/html');
require '/var/www/html/config.php';
$DBH->exec("SET SESSION sql_mode=''");
$stupw = getenv('STUPW');
if (strlen((string) $stupw) < 12) { fwrite(STDERR, "STUPW must be set (12+ characters)\n"); exit(1); }

//SIM_VARIANT=predict seeds the doc's predict-first variant (```predict-control, ```predict-qtext, ```predict-qtype) instead
$variant = getenv('SIM_VARIANT') === 'predict' ? 'predict-' : '';
$doc = file_get_contents('/tmp/sim.md');
preg_match('/```' . $variant . 'control\n(.*?)```/s', $doc, $c);
preg_match('/```' . $variant . 'qtext\n(.*?)```/s', $doc, $q);
preg_match('/```' . $variant . 'qtype\n(.*?)```/s', $doc, $t);
if (empty($c[1]) || empty($q[1])) { fwrite(STDERR, "sample question not found (needs ```{$variant}control and ```{$variant}qtext blocks)\n"); exit(1); }
$qtype = trim($t[1] ?? ($variant === '' ? 'string' : 'multipart'));

function ins($table, $row) {
	global $DBH;
	$keys = implode(',', array_keys($row));
	$ph = implode(',', array_fill(0, count($row), '?'));
	$DBH->prepare("INSERT INTO $table ($keys) VALUES ($ph)")->execute(array_values($row));
	return intval($DBH->lastInsertId());
}

$now = time();
$adminid = intval($DBH->query("SELECT id FROM imas_users WHERE rights=100 ORDER BY id LIMIT 1")->fetchColumn());
$stuid = ins('imas_users', array('SID' => 'projstu', 'password' => password_hash($stupw, PASSWORD_DEFAULT), 'rights' => 10,
	'FirstName' => 'Pat', 'LastName' => 'Student', 'email' => 'projstu@example.invalid'));
$cid = ins('imas_courses', array('name' => 'Sim verification', 'ownerid' => $adminid, 'enrollkey' => '', 'available' => 0,
	'itemorder' => '', 'outcomes' => '', 'ancestors' => '', 'ltisecret' => '', 'jsondata' => '', 'UIver' => 2));
ins('imas_teachers', array('userid' => $adminid, 'courseid' => $cid));
ins('imas_students', array('userid' => $stuid, 'courseid' => $cid));

$qsid = ins('imas_questionset', array('uniqueid' => $now . '1', 'adddate' => $now, 'lastmoddate' => $now, 'ownerid' => $adminid,
	'author' => 'verify', 'userights' => 2, 'description' => 'Sim (verification)', 'qtype' => $qtype,
	'control' => $c[1], 'qcontrol' => '', 'qtext' => $q[1], 'answer' => '', 'solution' => '', 'extref' => '',
	'ancestors' => '', 'ancestorauthors' => '', 'otherattribution' => '', 'isrand' => 1, 'license' => 1, 'deleted' => 0));

$aid = ins('imas_assessments', array('name' => 'Sim verification', 'courseid' => $cid, 'summary' => '', 'intro' => '',
	'startdate' => $now - 86400, 'enddate' => $now + 86400 * 7, 'reviewdate' => 2000000000, 'avail' => 1,
	'displaymethod' => 'skip', 'deffeedback' => '', 'itemorder' => '', 'password' => '', 'ltisecret' => '', 'endmsg' => '',
	'viddata' => '', 'ancestors' => '', 'extrefs' => '', 'reqscorejson' => '', 'drilljson' => '',
	'ptsposs' => 10, 'submitby' => 'by_question', 'showscores' => 'during', 'showans' => 'after_lastattempt',
	'defregens' => 1, 'defregenpenalty' => 0, 'defpoints' => 10, 'defattempts' => 3, 'defpenalty' => 0,
	'showtips' => 2, 'eqnhelper' => 2, 'showhints' => 3, 'ver' => 2));
$qid = ins('imas_questions', array('assessmentid' => $aid, 'questionsetid' => $qsid, 'category' => '0', 'showhints' => -1));
$DBH->prepare('UPDATE imas_assessments SET itemorder=? WHERE id=?')->execute(array((string) $qid, $aid));
$itemid = ins('imas_items', array('courseid' => $cid, 'itemtype' => 'Assessment', 'typeid' => $aid));
$DBH->prepare('UPDATE imas_courses SET itemorder=?, UIver=2 WHERE id=?')->execute(array(serialize(array($itemid)), $cid));

echo json_encode(array('cid' => $cid, 'aid' => $aid, 'qsid' => $qsid, 'qid' => $qid, 'stuid' => $stuid));
