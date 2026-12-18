<?php
if (PHP_SAPI !== 'cli') exit(2);
//Shared bootstrap for sim engine tests. Runs a sim's sample question (docs/<SIM>-sim.md) through the real
//question engine (AssessStandalone: interpreter, macro whitelist, displayq2 rendering, filter(), scorepart)
//with no web session or database. Needs the app image's PHP extensions (gettext, pdo):
//
//  SIM=freefall podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/freefall_question.php
//
//A test does `require __DIR__ . '/sim_engine.php';` and then uses the helpers below. SIM is read from the
//environment, or define('SIM_NAME', 'freefall') before the require.
$_SERVER['REQUEST_METHOD'] = 'POST';
$simName = defined('SIM_NAME') ? SIM_NAME : getenv('SIM');
if (!is_string($simName) || !preg_match('/^[A-Za-z0-9_]+$/', $simName)) { fwrite(STDERR, "Set SIM=<library name> (letters, digits, underscore)\n"); exit(2); }
$imasroot = ''; $CFG = array(); $myrights = 100; $userid = 1; $courseUIver = 2; $assessUIver = 2; $assessver = 2;
$GLOBALS['myrights'] = 100; $GLOBALS['userid'] = 1; $GLOBALS['imasroot'] = '';
//mathdisp 2 = AsciiMath processing of `backticks`, the case most likely to mangle emitted JS
$_SESSION = array('graphdisp' => 1, 'mathdisp' => 2, 'userprefs' => array('graphdisp' => 1, 'drawentry' => 1, 'mathdisp' => 2));
$DBH = new PDO('sqlite::memory:');
require_once __DIR__ . '/../includes/sanitize.php';
//interpret5 seeds $allowedmacros with the core math functions; macros.php and libraries then add to it.
//(Requiring macros.php first leaves $allowedmacros null; setting it to an empty array removes floor/round/etc.)
require_once __DIR__ . '/../assessment/interpret5.php';
require_once __DIR__ . '/../assessment/macros.php';
require_once __DIR__ . '/../assess2/AssessStandalone.php';
require_once __DIR__ . '/../assessment/libs/' . $simName . '.php';

//The sample question from docs/<SIM>-sim.md, exactly as a teacher would paste it. The doc holds fenced blocks:
//```control, ```qtext, and optionally ```qtype (default: string).
function sampleQuestionRow() {
	global $simName;
	$doc = file_get_contents(__DIR__ . '/../docs/' . $simName . '-sim.md');
	preg_match('/```control\n(.*?)```/s', $doc, $c);
	preg_match('/```qtext\n(.*?)```/s', $doc, $q);
	preg_match('/```qtype\n(.*?)```/s', $doc, $t);
	if (empty($c[1]) || empty($q[1])) { throw new RuntimeException("sample question not found in docs/$simName-sim.md (needs ```control and ```qtext blocks)"); }
	return array('id' => 1, 'qtype' => trim($t[1] ?? 'string'), 'control' => $c[1], 'qcontrol' => '', 'qtext' => $q[1],
		'answer' => '', 'solution' => '', 'solutionopts' => 0, 'extref' => '', 'hasimg' => 0, 'ownerid' => 1,
		'license' => 1, 'userights' => 0, 'deleted' => 0, 'a11yalt' => 0, 'a11yalttype' => 0, 'avgtime' => 0,
		'broken' => 0, 'lastmoddate' => 0);
}

//$stua: null, the saved answer string, or (multipart) an array indexed by part.
function engineState($seed, $stua = null) {
	return array('seeds' => array(0 => $seed), 'qsid' => array(0 => 1),
		'stuanswers' => $stua === null ? array() : array(1 => $stua),
		'stuanswersval' => array(), 'scorenonzero' => array(1 => false),
		'scoreiscorrect' => array(1 => false), 'partattemptn' => array(0 => array()),
		'rawscores' => array(0 => array()));
}

//The engine reports problems as echoed text, not exceptions, so every call is captured. Assert
//$engineNoise has no 'Caught error', 'Warning' or 'Notice' at the end of a test.
$engineNoise = '';
function quiet($fn) {
	global $engineNoise;
	ob_start();
	$r = $fn();
	$engineNoise .= ob_get_clean();
	return $r;
}

//What a student is sent: $disp['html'], $disp['jsparams']['scripts'], $disp['errors']. With $showans the
//teacher/after-submit view: $disp['jsparams']['ans'], $disp['soln'].
function engineShow($row, $seed, $stua = null, $showans = false) {
	global $DBH;
	return quiet(function () use ($row, $seed, $stua, $showans, $DBH) {
		$a = new AssessStandalone($DBH);
		$a->setQuestionData(1, $row);
		$a->setState(engineState($seed, $stua));
		return $a->displayQuestion(0, array('showans' => $showans, 'includeans' => $showans));
	});
}

//Score a submission and return all part scores (array, one entry per part). $given is one string for a
//single answer box (qn0), or an array of POST fields such as array('qn1000' => 'a', 'qn1001' => 'b').
function engineScoreAll($row, $seed, $given) {
	global $DBH;
	return quiet(function () use ($row, $seed, $given, $DBH) {
		$_POST = is_array($given) ? $given : array('qn0' => $given);
		$a = new AssessStandalone($DBH);
		$a->setQuestionData(1, $row);
		$a->setState(engineState($seed));
		return $a->scoreQuestion(0)['scores'];
	});
}

//Single-part convenience: the score of part 0 (0 to 1).
function engineScore($row, $seed, $given) {
	return engineScoreAll($row, $seed, $given)[0];
}

//The inline scripts the engine extracted for the client, as code strings. The client runs each with
//window.eval, then drains initstack, so a sim's setup belongs in initstack.push(function(){...}).
function engineScripts($disp) {
	$out = array();
	foreach ($disp['jsparams']['scripts'] ?? array() as $s) { if ($s[0] === 'code') { $out[] = $s[1]; } }
	return $out;
}

//The sim's config object, when the script follows the projectile pattern: initstack.push(function(){(function(c){...})({json});});
//The JSON must be flat (no nested objects), as projectile's is. Returns null if the pattern is not found, in which
//case write a regex for your own script.
function engineJsonConfig($disp) {
	foreach (engineScripts($disp) as $code) {
		if (preg_match('/\}\)\((\{[^}]*\})\);\}\);$/', $code, $m)) { return json_decode($m[1], true); }
	}
	return null;
}

//What the browser is sent as markup, after the AsciiMath filter, which is where backticks get eaten.
function engineFiltered($disp) {
	return quiet(function () use ($disp) { return filter($disp['html']); });
}

//Real question seeds are rand(1,9999) (assess2/AssessInfo.php). The PRNG correlates tiny consecutive
//seeds, so spread test seeds over the range instead of using 1,2,3...
function engineSeeds($n = 12) {
	$out = array();
	for ($i = 1; $i <= $n; $i++) { $out[] = intval(($i * 9973 / $n) + 7 * $i) % 9999 + 1; }
	return array_values(array_unique($out));
}
