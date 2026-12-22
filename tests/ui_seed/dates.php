<?php
if (PHP_SAPI !== 'cli') exit(2);
//Runs inside the app container as www-data (see reset.sh). Keeps the seeded story true relative to today.
//  SEED_MODE=finalize  after seed.py: move each attempt, which was just made, back to the day it "happened"
//  SEED_MODE=restore   after loading the snapshot: move every record forward by the days since SEED_ANCHOR
//Both modes set the assignment dates from the table below. Prints today's date (the anchor for a new snapshot).
chdir('/var/www/html');
require '/var/www/html/config.php';
ini_set('display_errors', 'stderr'); //config.php hides errors, which would make a failure here silent
$DBH->exec("SET SESSION sql_mode=''");
$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
date_default_timezone_set('America/Los_Angeles'); //the school's zone; seed.py's browser uses it too

//name => [opens: days from today, time], [due: days from today, time], day its attempts were made
$PLAN = array(
	'Linear equations practice' => array('open' => array(-14, '08:00'), 'due' => array(-4, '23:59'), 'worked' => -6),
	'Explain your reasoning'    => array('open' => array(-7, '08:00'),  'due' => array(-1, '23:59'), 'worked' => -2),
	'Slope and intercept quiz'  => array('open' => array(-5, '08:00'),  'due' => array(2, '23:59'),  'worked' => -1),
	'Inequalities homework'     => array('open' => array(-2, '08:00'),  'due' => array(5, '23:59'),  'worked' => null),
	'Graphing lines'            => array('open' => array(7, '08:00'),   'due' => array(14, '23:59'), 'worked' => null),
);

function at($days, $time) {
	return (new DateTime('today'))->modify(sprintf('%+d days', $days))->modify($time)->getTimestamp();
}

$mode = getenv('SEED_MODE');
if ($mode !== 'finalize' && $mode !== 'restore') { fwrite(STDERR, "SEED_MODE must be finalize or restore\n"); exit(1); }
// This rewrites record times and clears logs, so refuse any database that isn't the seeded one.
if (!$DBH->query("SELECT 1 FROM imas_users WHERE SID='rrivera' AND email LIKE '%@example.invalid'")->fetchColumn()) {
	fwrite(STDERR, "not the UI seed data; nothing changed\n");
	exit(1);
}

$set = $DBH->prepare('UPDATE imas_assessments SET startdate=?, enddate=?, reviewdate=2000000000 WHERE name=?');
foreach ($PLAN as $name => $p) {
	$set->execute(array(at(...$p['open']), at(...$p['due']), $name));
}

//Rewrites the absolute times inside a record's scoreddata (submissions, autosaves and worktime are offsets from
//starttime). It decodes to objects so an empty {} stays {} and a list stays a list.
function shift_json($json, $delta) {
	$walk = function ($v) use (&$walk, $delta) {
		if (is_object($v)) {
			foreach (get_object_vars($v) as $k => $x) {
				if (is_object($x) || is_array($x)) {
					$v->$k = $walk($x);
				} else if (in_array($k, array('starttime', 'lastchange', 'subat', 'timelimit_end'), true) && $x > 1000000000) {
					$v->$k = $x + $delta;
				}
			}
		} else {
			foreach ($v as $k => $x) {
				if (is_object($x) || is_array($x)) $v[$k] = $walk($x);
			}
		}
		return $v;
	};
	return json_encode($walk(json_decode($json)), JSON_INVALID_UTF8_IGNORE);
}

function shift_record($r, $delta) {
	global $DBH;
	$blob = $r['scoreddata'] === '' ? '' : gzcompress(shift_json(gzuncompress($r['scoreddata']), $delta));
	$stm = $DBH->prepare('UPDATE imas_assessment_records SET starttime=IF(starttime>0,starttime+:d1,0),
		lastchange=IF(lastchange>0,lastchange+:d2,0), timelimitexp=IF(timelimitexp>0,timelimitexp+:d3,0), scoreddata=:sd
		WHERE userid=:uid AND assessmentid=:aid');
	$stm->execute(array(':d1' => $delta, ':d2' => $delta, ':d3' => $delta, ':sd' => $blob,
		':uid' => $r['userid'], ':aid' => $r['assessmentid']));
}

$records = $DBH->query('SELECT iar.userid, iar.assessmentid, iar.starttime, iar.status, iar.scoreddata, ia.name
	FROM imas_assessment_records AS iar JOIN imas_assessments AS ia ON ia.id=iar.assessmentid')->fetchAll(PDO::FETCH_ASSOC);

if ($mode === 'finalize') {
	foreach ($records as $r) {
		//only an unsubmitted attempt (status bit 1) should hold autosaved answers
		$data = json_decode(gzuncompress($r['scoreddata']), true);
		if (!empty($data['autosaves']) && ($r['status'] & 1) == 0) {
			fwrite(STDERR, "warning: user {$r['userid']} has a stray autosave on {$r['name']}; rebuild if it matters\n");
		}
		$day = $PLAN[$r['name']]['worked'];
		//each student works at their own time of the afternoon
		$when = at($day, '15:00') + ($r['userid'] * 17 % 180) * 60;
		shift_record($r, $when - $r['starttime']);
	}

	$setup = at(-21, '09:00');
	$DBH->prepare('UPDATE imas_questionset SET adddate=?, lastmoddate=?')->execute(array($setup, $setup));
	$DBH->prepare('UPDATE imas_libraries SET adddate=?, lastmoddate=?')->execute(array($setup, $setup));
	$DBH->prepare('UPDATE imas_library_items SET lastmoddate=?')->execute(array($setup));
	foreach (array('imas_users', 'imas_courses') as $t) {
		$DBH->prepare("UPDATE $t SET created_on=FROM_UNIXTIME(?)")->execute(array($setup));
	}
	$DBH->prepare('UPDATE imas_students SET created_on=FROM_UNIXTIME(?)')->execute(array(at(-18, '09:00')));

	//last sign-in: the student's latest work; Sam signed in once and did nothing; Kai never has
	foreach ($DBH->query('SELECT id, SID, rights FROM imas_users')->fetchAll(PDO::FETCH_ASSOC) as $u) {
		$stm = $DBH->prepare('SELECT MAX(GREATEST(starttime,lastchange)) FROM imas_assessment_records WHERE userid=?');
		$stm->execute(array($u['id']));
		$last = intval($stm->fetchColumn());
		if ($u['SID'] === 'swhitfield') $last = at(-9, '19:10');
		else if ($u['rights'] > 10) $last = at(-1, '18:00');
		$DBH->prepare('UPDATE imas_users SET lastaccess=? WHERE id=?')->execute(array($last, $u['id']));
		$DBH->prepare('UPDATE imas_students SET lastaccess=? WHERE userid=?')->execute(array($last, $u['id']));
	}

	//what seeding itself logged would carry the build time; keep one plain sign-in per student instead
	foreach (array('php_sessions', 'imas_login_log', 'imas_content_track', 'imas_teacher_audit_log') as $t) {
		$DBH->exec("DELETE FROM $t");
	}
	$DBH->exec('INSERT INTO imas_login_log (userid, courseid, logintime, lastaction)
		SELECT userid, courseid, lastaccess, lastaccess+600 FROM imas_students WHERE lastaccess>0');
} else {
	$anchor = DateTime::createFromFormat('!Y-m-d', (string) getenv('SEED_ANCHOR'));
	if ($anchor === false) { fwrite(STDERR, "SEED_ANCHOR must be YYYY-MM-DD\n"); exit(1); }
	$days = intval($anchor->diff(new DateTime('today'))->format('%r%a'));
	$delta = $days * 86400;
	if ($delta !== 0) {
		foreach ($records as $r) {
			shift_record($r, $delta);
		}
		foreach (array('imas_users' => array('lastaccess'), 'imas_students' => array('lastaccess'),
			'imas_login_log' => array('logintime', 'lastaction'), 'imas_questionset' => array('adddate', 'lastmoddate'),
			'imas_libraries' => array('adddate', 'lastmoddate'), 'imas_library_items' => array('lastmoddate')) as $t => $cols) {
			foreach ($cols as $c) {
				$DBH->exec("UPDATE $t SET $c=$c+$delta WHERE $c>0");
			}
		}
		foreach (array('imas_users', 'imas_students', 'imas_courses') as $t) {
			$DBH->exec("UPDATE $t SET created_on=created_on + INTERVAL $days DAY");
		}
	}
	fwrite(STDERR, "shifted records by $days day(s)\n");
}
echo date('Y-m-d'), "\n";
