<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/circuit-sim.md through the real question engine and scorer.
//  SIM=circuit podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/circuit_question.php
define('SIM_NAME', 'circuit');
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

//The config the sim was set up with, read from the script the engine hands the client.
function circuitSimConfig($disp) {
	foreach (engineScripts($disp) as $s) {
		if (preg_match('/\}\)\((\{[^\n]*\})\);\}\);\s*$/', $s, $m)) { return json_decode($m[1], true); }
	}
	return null;
}
//The restore value in the config: null (present but empty), a string, or false if there is no config at all.
function circuitInit($disp) {
	$c = circuitSimConfig($disp);
	return is_array($c) && array_key_exists('init', $c) ? $c['init'] : false;
}
//The wiring for a bit mask (bit i set: resistor i in the parallel bank) as answer box text.
function circuitMaskText($R, $mask) {
	list($S, $P) = circuitsplit($R, $mask);
	return circuitwrite($S, $P);
}
function circuitMaskPasses($cfg, $mask) {
	list($S, $P) = circuitsplit($cfg['R'], $mask);
	return abs(circuitcurrent($cfg['V'], $S, $P) - $cfg['target']) <= $cfg['tol'] + 1e-9;
}

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="circsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Your wiring, written as') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = $disp['jsparams']['scripts'] ?? array();
ok(count($scripts) === 1 && $scripts[0][0] === 'code', 'one inline script delivered to the client');
$cfg = circuitSimConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0][1], 'initstack.push(function(){') === 0 && strpos($scripts[0][1], 'getContext("2d")') !== false,
	'script defers its setup through initstack');
ok($scripts[0][1] === 'initstack.push(function(){' . circuitjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
$n = count($cfg['R']);
ok(substr_count($html, 'data-role="res"') === $n && strpos($html, 'aria-pressed="false"') !== false && strpos($html, 'data-role="ammeter"') !== false,
	'resistor buttons and the ammeter survive filter()');
ok(strpos($html, '&Omega;') !== false || strpos($html, "\u{03A9}") !== false, 'the ohm sign survives filter()');
ok(strpos($html, 'aria-label="Resistors"') !== false && strpos($html, 'role="status"') !== false, 'accessibility attributes survive filter()');

$V = $cfg['V']; $R = $cfg['R']; $target = $cfg['target']; $tol = $cfg['tol'];
ok(in_array($V, array(6, 9, 12)) && ($n == 3 || $n == 4) && $target >= 0.01 && $tol >= 0.01, "seed $seed: V=$V R=" . implode(',', $R) . " target=$target tol=$tol");
$passing = array();
for ($m = 0; $m < (1 << $n); $m++) { if (circuitMaskPasses($cfg, $m)) { $passing[] = circuitMaskText($R, $m); } }
ok(count($passing) >= 1, 'target is reachable: ' . implode('  ', $passing));

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
ok(strpos($wire, 'Any wiring that reads') === false && strpos($wire, 'For example') === false && strpos($wire, 'circuitscore') === false && strpos($wire, 'circuitexample') === false,
	'worked answer and grading call are not in what the student is sent');
$leaked = false;
foreach ($passing as $p) { if (strpos($wire, $p) !== false || strpos($wire, str_replace('|', '\/', $p)) !== false) { $leaked = true; } }
ok(!$leaked, 'no passing wiring is spelled out in what the student is sent');
ok(array_keys($cfg) === array('id', 'qn', 'V', 'R', 'target', 'tol', 'init'), 'the config holds only the problem: ' . implode(',', array_keys($cfg)));
$withAns = engineShow($row, $seed, null, true);
$ansText = json_encode($withAns['jsparams']['ans'] ?? '');
ok(strpos($ansText, 'S:') !== false && strpos($ansText, 'P:') !== false, 'the teacher/after-submit view does carry a worked answer: ' . $ansText);

//every arrangement, through the real scorer
for ($m = 0; $m < (1 << $n); $m++) {
	$txt = circuitMaskText($R, $m);
	$exp = circuitMaskPasses($cfg, $m) ? 1 : 0;
	ok(engineScore($row, $seed, $txt) == $exp, "seed $seed: $txt scores " . ($exp ? 'full marks' : '0'));
}
//other spellings of a passing wiring
$p = $passing[0];
list($sp, $pp) = explode('|', $p);
$sv = $sp === 'S:' ? array() : explode(',', substr($sp, 2)); $pv = $pp === 'P:' ? array() : explode(',', substr($pp, 2));
$rev = 'S:' . implode(',', array_reverse($sv)) . '|P:' . implode(',', array_reverse($pv));
ok(engineScore($row, $seed, $rev) == 1, "reordered inside the lists scores: $rev");
$spaced = ' s : ' . implode(' , ', $sv) . ' | p : ' . implode(' , ', $pv) . ' ';
ok(engineScore($row, $seed, $spaced) == 1, 'spaces and lower case score: ' . json_encode($spaced));
$flip = 'P:' . implode(',', $pv) . '|S:' . implode(',', $sv);
ok(engineScore($row, $seed, $flip) == 1, "P section first scores: $flip");
//junk and tampering
$all = 'S:' . implode(',', $R) . '|P:';
ok(engineScore($row, $seed, $all) == 0, 'the all-series wiring (the starting state) scores 0');
ok(engineScore($row, $seed, '') == 0, 'a blank answer scores 0');
ok(engineScore($row, $seed, 'wrong') == 0, 'the literal word "wrong" scores 0');
ok(engineScore($row, $seed, '1e400') == 0 && engineScore($row, $seed, 'S:1e1|P:') == 0 && engineScore($row, $seed, "S:45; DROP|P:") == 0, 'junk input scores 0');
ok(engineScore($row, $seed, 'S:' . implode(',', array_slice($R, 1)) . '|P:') == 0, 'a dropped resistor scores 0');
ok(engineScore($row, $seed, 'S:' . implode(',', $R) . ',10|P:') == 0, 'an extra resistor scores 0');
ok(engineScore($row, $seed, 'S:' . implode(',', $R) . '|P:' . $R[0]) == 0, 'a resistor used twice scores 0');
ok(engineScore($row, $seed, 'S:' . implode(',', array_slice($R, 1)) . ',-' . $R[0] . '|P:') == 0, 'a negative value scores 0');
ok(engineScore($row, $seed, 'S:0,' . implode(',', array_slice($R, 1)) . '|P:') == 0, 'a zero value scores 0');
ok(engineScore($row, $seed, "S:" . implode(',', $R) . "\n|P:") == 0, 'a newline in the answer scores 0');
ok(engineScore($row, $seed, array('qn0' => $passing[0])) == 1, 'the same answer as a POST field array scores');

//restore: a saved wiring goes back into the sim only if it is exactly these resistors
$cfg2 = circuitSimConfig(engineShow($row, $seed, $passing[0]));
ok(($cfg2['init'] ?? null) === $passing[0], 'a saved stuanswer restores into the sim');
ok(circuitInit(engineShow($row, $seed, 'S:1,2,3|P:')) === null, 'a saved wiring of other resistors is not restored');
ok(circuitInit(engineShow($row, $seed, 'wrong')) === null, 'a saved "wrong" is not restored');
ok(circuitInit(engineShow($row, $seed)) === null, 'no saved answer gives no restore value');

//many seeds: the problem is a real puzzle and every wiring is graded by its current
$seen = array(); $volts = array(); $counts = array();
foreach (engineSeeds(12) as $s) {
	$d = engineShow($row, $s);
	$k = circuitSimConfig($d);
	if (!empty($d['errors']) || !is_array($k)) { ok(false, "seed $s renders: " . json_encode($d['errors'] ?? null)); continue; }
	$seen[$k['V'] . '/' . implode(',', $k['R']) . '/' . $k['target']] = 1; $volts[$k['V']] = 1; $counts[count($k['R'])] = 1;
	$nn = count($k['R']);
	$good = in_array($k['V'], array(6, 9, 12)) && ($nn == 3 || $nn == 4) && count(array_unique($k['R'])) >= 2;
	$sorted = $k['R']; sort($sorted); $good = $good && $sorted === $k['R'];
	$good = $good && abs($k['tol'] - max(0.01, round(0.02 * $k['target'], 3))) < 1e-9;
	$pass = 0; $failing = 0; $match = true;
	for ($m = 0; $m < (1 << $nn); $m++) {
		$got = engineScore($row, $s, circuitMaskText($k['R'], $m)) == 1;
		if ($got) { $pass++; } else { $failing++; }
		if ($got !== circuitMaskPasses($k, $m)) { $match = false; }
	}
	ok($good, "seed $s: V={$k['V']} R=" . implode(',', $k['R']) . " target={$k['target']} tol={$k['tol']} is a valid problem");
	ok($match, "seed $s: all " . (1 << $nn) . " wirings score exactly when their current is within tol");
	ok($pass >= 1 && $failing >= 1, "seed $s: $pass wirings pass and $failing fail (solvable, and wrong answers exist)");
	ok(engineScore($row, $s, 'S:' . implode(',', $k['R']) . '|P:') == 0, "seed $s: the starting all-series wiring scores 0");
}
ok(count($seen) >= 8, 'seeds vary the problem: ' . count($seen) . ' distinct of 12');
ok(count($volts) >= 2 && count($counts) >= 2, 'voltages seen: ' . implode(',', array_keys($volts)) . '; resistor counts seen: ' . implode(',', array_keys($counts)));

//the problem is the same every time the control code runs for one seed (render and score must agree)
$a = circuitSimConfig(engineShow($row, 4321)); $b = circuitSimConfig(engineShow($row, 4321)); unset($a['id'], $b['id']);
ok($a === $b, 'rendering one seed twice gives the same V, R, target and tol');

//Resistor validation, through the real scorer. A tampered wiring must be refused because it is not these
//resistors, NOT merely because its current misses the target. So each case below is built so the tampered
//wiring WOULD hit the target if validation were missing (asserted as a precondition), and a library that
//stops validating fails here. (The random sample problem cannot do this: a dropped resistor changes the
//current, so it scores 0 for the wrong reason.)
function circuitFixedRow($row, $target, $tol) {
	$row['control'] = 'loadlibrary("circuit")' . "\n" . '$V = 9' . "\n" . '$R = array(10,22,47)' . "\n" . '$target = ' . $target . "\n" . '$tol = ' . $tol . "\n"
		. '$stua = $stuanswers[$thisq]' . "\n"
		. '$sim = circuitsetup($stua,$thisq,null,array("V"=>$V,"R"=>$R,"target"=>$target,"tol"=>$tol))' . "\n"
		. '$answer = circuitscore($stua,$V,$R,$target,$tol)';
	return $row;
}
//dropped the 47: S:10,22 reads 9/32 = 0.28125 A
$fx = circuitFixedRow($row, 0.28, 0.01);
ok(abs(circuitcurrent(9, array(10, 22), array()) - 0.28) <= 0.01, 'precondition: with the 47 dropped the current would hit the target');
ok(engineScore($fx, 5, 'S:10,22|P:') == 0, 'a wiring with a resistor dropped scores 0 even though its current hits the target');
//used the 22 twice and dropped the 47: S:10,22,22 reads 9/54 = 0.16667 A
$fy = circuitFixedRow($row, 0.1667, 0.005);
ok(abs(circuitcurrent(9, array(10, 22, 22), array()) - 0.1667) <= 0.005, 'precondition: with a resistor repeated the current would hit the target');
ok(engineScore($fy, 5, 'S:10,22,22|P:') == 0, 'a wiring that repeats a resistor scores 0 even though its current hits the target');
//an invented extra resistor (10,22,47 plus a 100 in parallel): S:10,22,47 || 100 reads 9/(79+... no: use 100 in P
$extra = 9 / (10 + 22 + 47 + 100);
$fz = circuitFixedRow($row, round($extra, 4), 0.002);
ok(abs(circuitcurrent(9, array(10, 22, 47, 100), array()) - $extra) < 1e-9 && engineScore($fz, 5, 'S:10,22,47,100|P:') == 0, 'a wiring with an invented resistor scores 0 even though its current hits the target');
//and the same fixed rows accept the real wirings, in any order or spelling
$fr = circuitFixedRow($row, round(9 / 79, 4), 0.005);
ok(engineScore($fr, 5, 'S:10,22,47|P:') == 1 && engineScore($fr, 5, ' p: | s : 47 , 22 , 10 ') == 1, 'the genuine wiring scores in either order and spelling');

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false && strpos($engineNoise, 'Deprecated') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
