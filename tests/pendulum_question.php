<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/pendulum-sim.md through the real question engine and scorer.
//  SIM=pendulum podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/pendulum_question.php
define('SIM_NAME', 'pendulum');
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
//the formula written out again here, independent of the library
function Tof($L, $g) { return 2 * M_PI * sqrt($L / $g); }
//what the browser writes into the answer box for a slider position (JS: String(Number(v.toFixed(4))))
function boxstr($v) { return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'); }

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="pendsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'String length (meters):') !== false, 'question text interpolated around it');
ok(strpos($html, 'small-angle formula') !== false && strpos($html, '&radic;') !== false, 'the small-angle assumption is stated in the question text');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = engineScripts($disp);
ok(count($disp['jsparams']['scripts'] ?? array()) === 1 && count($scripts) === 1, 'one inline script delivered to the client');
$cfg = engineJsonConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0], 'initstack.push(function(){') === 0 && strpos($scripts[0], 'getContext("2d")') !== false, 'script defers its setup through initstack');
ok($scripts[0] === 'initstack.push(function(){' . pendulumsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
ok(strpos($html, 'data-role="swing"') !== false && strpos($html, 'data-role="skip"') !== false && preg_match('/<input type="range"[^>]*step="[\d.]+"/', $html) === 1, 'controls survive filter()');
ok(strpos($html, 'min="' . $cfg['min'] . '" max="' . $cfg['max'] . '" step="' . $cfg['step'] . '"') !== false, 'the slider attributes survive filter() and match the config');

//the seeds: spread over 1..9999, enough to meet all four planets
$seeds = engineSeeds(16);
$seen = array(); $minHits = 99; $worst = '';
foreach ($seeds as $s) {
	$d = engineShow($row, $s);
	$k = engineJsonConfig($d);
	if (!empty($d['errors']) || !is_array($k)) { ok(false, "seed $s: renders"); continue; }
	$g = $k['g']; $target = $k['target']; $tol = $k['tol']; $planet = $k['planet'];
	$seen[$planet] = 1;
	//the problem is the page's own numbers; the correct window follows from the formula
	$lo = $g * pow(($target - $tol) / (2 * M_PI), 2); $hi = $g * pow(($target + $tol) / (2 * M_PI), 2);
	//scan every slider position through the REAL scorer
	$n = intval(round(($k['max'] - $k['min']) / $k['step']));
	$hits = array(); $agree = true;
	for ($i = 0; $i <= $n; $i++) {
		$v = round($k['min'] + $i * $k['step'], $k['dec']);
		$score = engineScore($row, $s, boxstr($v));
		$expect = abs(Tof($v, $g) - $target) <= $tol + 1e-9;
		if (($score == 1) !== $expect) { $agree = false; echo "   seed $s: L=$v engine score $score but formula says " . ($expect ? 'hit' : 'miss') . "\n"; }
		if ($score == 1) { $hits[] = $v; }
	}
	if (count($hits) < $minHits) { $minHits = count($hits); $worst = "seed $s $planet T=$target"; }
	ok(count($hits) >= 2, "seed $s ($planet, g=$g, T=$target +/- $tol): " . count($hits) . " of " . ($n + 1) . " slider positions (step {$k['step']}, max {$k['max']}) score through the real scorer");
	ok($agree, "seed $s: the real scorer agrees with the formula at every slider position");
	//the default slider position (and an untouched box) do not already score
	ok(engineScore($row, $s, boxstr($k['dflt'])) == 0 && $k['dflt'] >= $k['min'] && $k['dflt'] <= $k['max'], "seed $s: the default slider position {$k['dflt']} does not score");
	ok(engineScore($row, $s, '') == 0, "seed $s: an untouched (blank) box scores 0");
	//every valid answer scores: the exact length, both ends of the window (typed, not on the slider grid), and the hits
	$Lc = round($g * pow($target / (2 * M_PI), 2), 4);
	ok(engineScore($row, $s, (string) $Lc) == 1, "seed $s: the exact length $Lc scores");
	ok(engineScore($row, $s, (string) round($lo + 0.0005, 4)) == 1 && engineScore($row, $s, (string) round($hi - 0.0005, 4)) == 1, "seed $s: a typed length just inside each end of the window ({$lo}..{$hi}) scores");
	ok(engineScore($row, $s, (string) round($lo - 0.0015, 4)) == 0 && engineScore($row, $s, (string) round($hi + 0.0015, 4)) == 0, "seed $s: a typed length just outside each end misses");
	//validation, each with a precondition that the input WOULD score if it were not rejected
	$junk = $Lc . 'abc';
	ok(floatval($junk) == $Lc && engineScore($row, $s, (string) $Lc) == 1, "seed $s: precondition: floatval reads '$junk' as the scoring length");
	ok(engineScore($row, $s, $junk) == 0, "seed $s: the scoring length with trailing junk '$junk' scores 0");
	ok(engineScore($row, $s, $Lc . ' m') == 0, "seed $s: the scoring length with units scores 0");
	ok(engineScore($row, $s, 'wrong') == 0 && engineScore($row, $s, '-' . $Lc) == 0 && engineScore($row, $s, '0') == 0 && engineScore($row, $s, '1e400') == 0, "seed $s: wrong, a negative length, zero and 1e400 score 0");
	ok(engineScore($row, $s, (string) round($k['max'] * 3, 3)) == 0, "seed $s: a length far above the range scores 0");
	//nothing the student is sent reveals the answer
	$hid = engineFiltered($d);
	$wire = json_encode(array($hid, $d['jsparams']));
	ok(strpos($wire, 'A string length of about') === false && strpos($wire, 'pendulumscore') === false && strpos($wire, 'pendulumlength') === false, "seed $s: worked answer and grading call are not in what the student is sent");
	$L3 = (string) round($Lc, 3);
	ok(strpos($wire, $L3) === false, "seed $s: the correct length $L3 is not in what the student is sent");
}
ok(count($seen) === 4, 'the seeds cover all four planets: ' . implode(', ', array_keys($seen)) . ' over ' . count($seeds) . ' seeds');
ok($minHits >= 2, "across all seeds the tightest problem still has $minHits scoring slider positions ($worst)");

//no answer field, and the teacher/after-submit view does carry the answer
ok(!preg_match('/"(answer|length|correct|solution|hidden|L0)s?"\s*:/', json_encode($disp['jsparams'])), 'no answer field in the student payload');
$Lc = round($cfg['g'] * pow($cfg['target'] / (2 * M_PI), 2), 3);
$withAns = engineShow($row, $seed, null, true);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), (string) $Lc) !== false || strpos(json_encode($withAns['jsparams']['ans'] ?? ''), (string) round($Lc, 3)) !== false, "the teacher/after-submit view does carry the answer ($Lc m)");

//restore: the saved answer comes back as the sim's start value; garbage does not
$c2 = engineJsonConfig(engineShow($row, $seed, '0.5'));
ok(($c2['init'] ?? null) == 0.5 || $cfg['max'] < 0.5, 'saved stuanswer 0.5 restores into the sim');
$mid = round($cfg['max'] / 2, 2);
ok((engineJsonConfig(engineShow($row, $seed, (string) $mid))['init'] ?? null) == $mid, "saved stuanswer $mid restores into the sim");
function initOf($c) { return is_array($c) && array_key_exists('init', $c) ? $c['init'] : 'missing'; }
ok(initOf(engineJsonConfig(engineShow($row, $seed, '<b>x</b>'))) === null, 'a garbage saved answer is dropped');
ok(initOf(engineJsonConfig(engineShow($row, $seed, '-3'))) === null, 'a negative saved answer is dropped');
ok(initOf($cfg) === null, 'a fresh question has no restore value');

//the problem varies by seed
$distinct = array();
foreach (engineSeeds(16) as $s) { $k = engineJsonConfig(engineShow($row, $s)); $distinct[$k['planet'] . '/' . $k['target']] = 1; }
ok(count($distinct) >= 10, 'seeds vary the problem: ' . count($distinct) . ' distinct of 16');

//An explicit length cap (the lmax argument), through the real scorer. By default the cap is the slider maximum,
//which is never below the top of the scoring window, so it cannot change a result and the random sample question
//cannot test it. Build a fixed question that passes lmax = 0.9 m and whose target is the period of 1.2 m: 1.2 m
//WOULD hit it without the cap and must score 0, while a length inside the cap that hits a nearer target scores.
function pendulumFixedRow($row, $target, $tol, $lmax) {
	$row['control'] = 'loadlibrary("pendulum")' . "\n" . '$g = 9.8' . "\n" . '$target = ' . $target . "\n" . '$tol = ' . $tol . "\n"
		. '$stua = $stuanswers[$thisq]' . "\n"
		. '$sim = pendulumsetup($stua,$thisq,null,array("g"=>$g,"target"=>$target,"tol"=>$tol,"planet"=>"Earth"))' . "\n"
		. '$answer = pendulumscore($stua,$g,$target,$tol,' . $lmax . ')';
	return $row;
}
$tFar = round(pendulumperiod(1.2, 9.8), 2);          //2.2 s: only about 1.2 m reaches it
$fcap = pendulumFixedRow($row, $tFar, 0.05, 0.9);
ok(pendulumhit(1.2, 9.8, $tFar, 0.05), 'precondition: 1.2 m would hit a target of ' . $tFar . ' s if there were no cap');
ok(engineScore($fcap, 5, '1.2') == 0, 'a length above an explicit cap scores 0 through the real scorer even though it would hit the target');
$tNear = round(pendulumperiod(0.8, 9.8), 2);
ok(engineScore(pendulumFixedRow($row, $tNear, 0.05, 0.9), 5, '0.8') == 1, 'a length inside the cap that hits the target still scores');

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false && strpos($engineNoise, 'Deprecated') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
