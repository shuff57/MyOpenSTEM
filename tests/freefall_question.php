<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/freefall-sim.md through the real question engine (tests/sim_engine.php).
//  podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/freefall_question.php
if (!getenv('SIM') && !defined('SIM_NAME')) { define('SIM_NAME', 'freefall'); }
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

$row = sampleQuestionRow();
ok($row['qtype'] === 'string', 'the sample question is a String question');
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="freefallsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Release height (meters):') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');
ok(preg_match('/where the gravitational acceleration is [\d.]+ m\/s<sup>2<\/sup>/', $html) === 1 && strpos($html, '$') === false, 'the question text variables were all interpolated');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = engineScripts($disp);
ok(count($disp['jsparams']['scripts'] ?? array()) === 1 && count($scripts) === 1, 'one inline script delivered to the client');
$cfg = engineJsonConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0], 'initstack.push(function(){') === 0 && strpos($scripts[0], 'getContext("2d")') !== false, 'script defers its setup through initstack');
ok($scripts[0] === 'initstack.push(function(){' . freefallsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
//the sim's markup, which does go through AsciiMath, must keep its attributes
ok(strpos($html, 'min="' . $cfg['min'] . '" max="' . $cfg['max'] . '" step="' . $cfg['step'] . '"') !== false && strpos($html, 'data-role="drop"') !== false,
	'controls survive filter()');

//a script that survives the filter() does not prove the markup is intact on every seed: check both below
$g = $cfg['g']; $T = $cfg['target']; $tol = $cfg['tol'];
ok(in_array($g, array(9.8, 1.6, 3.7, 24.8), true) && $T > 0 && $tol == 0.1, "seed $seed: {$cfg['planet']} g=$g T=$T tol=$tol");

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
$win = freefallwindow($T, $tol, $g);
ok(strpos($wire, 'Release height about') === false && strpos($wire, 'freefallscore') === false && strpos($wire, 'freefallwindow') === false, 'worked answer and grading call are not in what the student is sent');
ok(!preg_match('/"(answer|height|h0|solution|correct)s?"\s*:/', $wire), 'no answer field in what the student is sent');
ok(strpos($wire, (string) round($win[0], 2)) === false && strpos($wire, (string) round($win[1], 2)) === false && strpos($wire, (string) round(freefallheight($T, $g), 2)) === false,
	'neither the correct height nor the ends of the window appear in what the student is sent');
$withAns = engineShow($row, $seed, null, true);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), 'Release height about') !== false || strpos(json_encode($withAns), 'Release height about') !== false, 'the teacher/after-submit view does carry the worked answer');

//scoring through the real scorer
$mid = round(freefallheight($T, $g), 2);
ok(engineScore($row, $seed, (string) $mid) == 1, "the middle of the window ($mid m) scores full marks through the real scorer");
ok(engineScore($row, $seed, (string) round($win[0] + 0.01, 2)) == 1 && engineScore($row, $seed, (string) round($win[1] - 0.01, 2)) == 1, 'heights just inside either end of the window score');
ok(engineScore($row, $seed, (string) round($win[0] - 0.05 * ($win[1] - $win[0]), 2)) == 0 && engineScore($row, $seed, (string) round($win[1] + 0.05 * ($win[1] - $win[0]), 2)) == 0, 'heights just outside either end do not');
foreach (array('' => 'a blank answer', 'wrong' => 'the literal word "wrong"', '0' => 'height 0', '0.0' => 'height 0.0', '-' . $mid => 'a negative height',
	'abc' => 'text', $mid . ' m' => 'the right number with a unit', '1e400' => 'an infinite height', '45; DROP' => 'junk', '99999' => 'a height far above the slider', 'NAN' => 'NaN') as $given => $what) {
	ok(engineScore($row, $seed, (string) $given) == 0, "$what scores 0");
}
ok(engineScore($row, $seed, (string) ($cfg['max'] + 1)) == 0, 'a height above the slider top scores 0');

$cfg2 = engineJsonConfig(engineShow($row, $seed, '12.5'));
ok(($cfg2['init'] ?? null) == 12.5, 'saved stuanswer 12.5 restores into the sim');
ok(engineJsonConfig(engineShow($row, $seed, 'abc'))['init'] === null && engineJsonConfig(engineShow($row, $seed, '-3'))['init'] === null && engineJsonConfig(engineShow($row, $seed))['init'] === null,
	'a junk, negative or missing saved answer restores nothing');

//the whole seed range: every planet, every seed solvable, every step considered
$seen = array(); $planets = array(); $minSteps = 1e9; $minAt = '';
$seeds = engineSeeds(24);
foreach ($seeds as $s) {
	$d = engineShow($row, $s);
	if (!empty($d['errors'])) { ok(false, "seed $s: errors " . json_encode($d['errors'])); continue; }
	$k = engineJsonConfig($d);
	$seen[$k['planet'] . '/' . $k['target']] = 1;
	$planets[$k['planet']] = ($planets[$k['planet']] ?? 0) + 1;
	$w = freefallwindow($k['target'], $k['tol'], $k['g']); //this test's own copy of the physics
	$lo = 0.5 * $k['g'] * pow($k['target'] - $k['tol'], 2); $hi = 0.5 * $k['g'] * pow($k['target'] + $k['tol'], 2);
	ok(abs($w[0] - $lo) < 1e-9 && abs($w[1] - $hi) < 1e-9, "seed $s: {$k['planet']} g={$k['g']} T={$k['target']}: window $lo to $hi m agrees with g (T +/- tol)^2 / 2");
	//the box restore path in the sim must be given this seed's own range
	ok($k['min'] == $k['step'] && $k['max'] >= $hi && $k['max'] == ceil(0.5 * $k['g'] * pow(max(5, $k['target'] + $k['tol']), 2) - 1e-9), "seed $s: slider {$k['min']} to {$k['max']} step {$k['step']} holds the whole window");
	//the step trap: every slider position through the real scorer; at least two must score
	$n = 0; $first = null;
	for ($i = 1; $i * $k['step'] <= $k['max'] + 1e-9; $i++) {
		$v = (string) round($i * $k['step'], 3);
		if (engineScore($row, $s, $v) == 1) { $n++; if ($first === null) { $first = $v; } }
	}
	if ($n < $minSteps) { $minSteps = $n; $minAt = "seed $s {$k['planet']} T={$k['target']} step={$k['step']}"; }
	ok($n >= 2, "seed $s: $n slider positions (step {$k['step']} m, {$k['min']} to {$k['max']} m) score through the real scorer, first at $first");
	//every valid answer scores: points across the window, and the hidden-height surrogate (the rounded-time height)
	$good = true;
	for ($j = 0; $j <= 10; $j++) {
		$h = round($w[0] + 0.02 + ($w[1] - $w[0] - 0.04) * $j / 10, 3);
		$good = $good && engineScore($row, $s, (string) $h) == 1;
	}
	ok($good, "seed $s: 11 heights across the window all score");
	//and what scores is exactly what the physics says: nothing a step below or above the window does
	$below = round($w[0] - max(0.02, 0.1 * ($w[1] - $w[0])), 3); $above = round($w[1] + max(0.02, 0.1 * ($w[1] - $w[0])), 3);
	ok(engineScore($row, $s, (string) $below) == 0 && engineScore($row, $s, (string) $above) == 0, "seed $s: just below ($below) and just above ($above) the window score 0");
	ok(engineScore($row, $s, 'wrong') == 0 && engineScore($row, $s, '') == 0, "seed $s: wrong and blank score 0");
}
echo "      fewest scoring slider positions over " . count($seeds) . " seeds: $minSteps ($minAt)\n";
ok(count($planets) === 4, 'all four planets appear across the seeds: ' . json_encode($planets));
ok(count($seen) >= 12, 'seeds vary the problem: ' . count($seen) . ' distinct of ' . count($seeds));
ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
