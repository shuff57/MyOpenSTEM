<?php
if (PHP_SAPI !== 'cli') exit(2);
//Runs inside the app container (see sim_pack_roles.sh), after the pack has been imported. Creates what a school would
//already have before a teacher opens the question library: one teacher (rights 40), one student, and a course
//the teacher owns with the student enrolled. It makes NO assessment and NO question: the teacher does that in the
//browser, from the imported libraries. Prints the new ids as JSON.
chdir('/var/www/html');
require '/var/www/html/config.php';
$DBH->exec("SET SESSION sql_mode=''");
$pw = getenv('ROLEPW');
if (strlen((string) $pw) < 12) { fwrite(STDERR, "ROLEPW must be set (12+ characters)\n"); exit(1); }

function ins($table, $row) {
	global $DBH;
	$keys = implode(',', array_keys($row));
	$ph = implode(',', array_fill(0, count($row), '?'));
	$DBH->prepare("INSERT INTO $table ($keys) VALUES ($ph)")->execute(array_values($row));
	return intval($DBH->lastInsertId());
}

$hash = password_hash($pw, PASSWORD_DEFAULT);
$tid = ins('imas_users', array('SID' => 'projteach', 'password' => $hash, 'rights' => 40,
	'FirstName' => 'Tess', 'LastName' => 'Teacher', 'email' => 'projteach@example.invalid'));
$sid = ins('imas_users', array('SID' => 'projstu', 'password' => $hash, 'rights' => 10,
	'FirstName' => 'Pat', 'LastName' => 'Student', 'email' => 'projstu@example.invalid'));
$cid = ins('imas_courses', array('name' => 'Starter pack verification', 'ownerid' => $tid, 'enrollkey' => '', 'available' => 0,
	'itemorder' => 'a:0:{}', 'outcomes' => '', 'ancestors' => '', 'ltisecret' => '', 'jsondata' => '', 'UIver' => 2));
ins('imas_teachers', array('userid' => $tid, 'courseid' => $cid));
ins('imas_students', array('userid' => $sid, 'courseid' => $cid));
echo json_encode(array('cid' => $cid, 'teacher' => $tid, 'stuid' => $sid));
