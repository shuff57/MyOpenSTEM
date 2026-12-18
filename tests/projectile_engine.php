<?php
if (PHP_SAPI !== 'cli') exit(2);
//Shared bootstrap for the projectile engine tests: runs a question through the
//real question engine (AssessStandalone: interpreter, macro whitelist, displayq2
//rendering and scorepart) with no web session or database. Needs the project's
//PHP extensions (gettext, pdo), so run it in the app image:
//  podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/<script>.php
$_SERVER['REQUEST_METHOD'] = 'POST';
$imasroot = ''; $CFG = array(); $myrights = 100; $userid = 1; $courseUIver = 2; $assessUIver = 2; $assessver = 2;
$GLOBALS['myrights'] = 100; $GLOBALS['userid'] = 1; $GLOBALS['imasroot'] = '';
//mathdisp 2 = AsciiMath processing of `backticks`, the case most likely to mangle output
$_SESSION = array('graphdisp' => 1, 'mathdisp' => 2, 'userprefs' => array('graphdisp' => 1, 'drawentry' => 1, 'mathdisp' => 2));
$DBH = new PDO('sqlite::memory:');
require_once __DIR__ . '/../includes/sanitize.php';
//interpret5 seeds $allowedmacros with the core math functions; macros.php and libraries then add to it
require_once __DIR__ . '/../assessment/interpret5.php';
require_once __DIR__ . '/../assessment/macros.php';
require_once __DIR__ . '/../assess2/AssessStandalone.php';
require_once __DIR__ . '/../assessment/libs/projectile.php';

//The sample question from docs/projectile-sim.md, exactly as a teacher would paste it.
function sampleQuestionRow() {
	$doc = file_get_contents(__DIR__ . '/../docs/projectile-sim.md');
	preg_match('/```control\n(.*?)```/s', $doc, $c);
	preg_match('/```qtext\n(.*?)```/s', $doc, $q);
	if (empty($c[1]) || empty($q[1])) { throw new RuntimeException('sample question not found in docs/projectile-sim.md'); }
	return array('id' => 1, 'qtype' => 'string', 'control' => $c[1], 'qcontrol' => '', 'qtext' => $q[1],
		'answer' => '', 'solution' => '', 'solutionopts' => 0, 'extref' => '', 'hasimg' => 0, 'ownerid' => 1,
		'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0, 'avgtime' => 0,
		'broken' => 0, 'lastmoddate' => 0);
}

function engineState($seed, $stua = null) {
	return array('seeds' => array(0 => $seed), 'qsid' => array(0 => 1),
		'stuanswers' => $stua === null ? array() : array(1 => $stua),
		'stuanswersval' => array(), 'scorenonzero' => array(1 => false),
		'scoreiscorrect' => array(1 => false), 'partattemptn' => array(0 => array()),
		'rawscores' => array(0 => array()));
}

//The engine reports problems as echoed text, not exceptions, so every call is captured.
$engineNoise = '';
function quiet($fn) {
	global $engineNoise;
	ob_start();
	$r = $fn();
	$engineNoise .= ob_get_clean();
	return $r;
}

//What a student is sent: $disp['html'], $disp['jsparams']['scripts'], $disp['errors'].
function engineShow($row, $seed, $stua = null, $showans = false) {
	global $DBH;
	return quiet(function () use ($row, $seed, $stua, $showans, $DBH) {
		$a = new AssessStandalone($DBH);
		$a->setQuestionData(1, $row);
		$a->setState(engineState($seed, $stua));
		return $a->displayQuestion(0, array('showans' => $showans, 'includeans' => $showans));
	});
}

//Score one submitted answer. Returns the part score (0 or 1).
function engineScore($row, $seed, $given) {
	global $DBH;
	return quiet(function () use ($row, $seed, $given, $DBH) {
		$_POST = array('qn0' => $given);
		$a = new AssessStandalone($DBH);
		$a->setQuestionData(1, $row);
		$a->setState(engineState($seed));
		return $a->scoreQuestion(0)['scores'][0];
	});
}

//The sim's config object, from the script the engine extracted.
function engineSimConfig($disp) {
	foreach ($disp['jsparams']['scripts'] ?? array() as $s) {
		if ($s[0] === 'code' && preg_match('/\}\)\((\{[^}]*\})\);\}\);$/', $s[1], $m)) { return json_decode($m[1], true); }
	}
	return null;
}
