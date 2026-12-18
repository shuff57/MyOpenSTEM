<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/titration-sim.md through the real question engine.
//  SIM=titration podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/titration_question.php
define('SIM_NAME', 'titration');
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

//the config object the page script was built from
function simConfig($disp) {
	$s = engineScripts($disp);
	if (!$s || !preg_match('/\}\)\((\{.*\})\);\}\);$/s', $s[0], $m)) { return null; }
	return json_decode($m[1], true);
}
//the equivalence volume computed on whole numbers (hundredths of mol/L times mL, over hundredths of mol/L), not with the library
function veqIndependent($c) { return round($c['ca'] * 100) * $c['va'] / (round($c['cb'] * 100)); }
//a slider position as the browser writes it into the box
function stepStr($i) { return (string) (round($i * 0.05, 2) + 0); }

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="titsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Volume of NaOH added (mL):') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');
ok(preg_match('/A flask holds \d+ mL of 0\.\d+ M hydrochloric acid \(HCl\)\. It is titrated with 0\.\d+ M sodium hydroxide/', $html) === 1, 'the problem text shows the givens');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = $disp['jsparams']['scripts'] ?? array();
ok(count($scripts) === 1 && $scripts[0][0] === 'code', 'one inline script delivered to the client');
$cfg = simConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0][1], 'initstack.push(function(){') === 0 && strpos($scripts[0][1], 'getContext("2d")') !== false,
	'script defers its setup through initstack');
ok($scripts[0][1] === 'initstack.push(function(){' . titrationsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
ok(strpos($html, 'min="0" max="60" step="0.05"') !== false && strpos($html, 'data-role="volume"') !== false && strpos($html, 'data-role="ph"') !== false,
	'controls and meter survive filter()');

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
ok(strpos($wire, 'About ') === false && strpos($wire, 'titrationscore') === false && strpos($wire, 'titrationeq') === false, 'worked answer and grading call are not in what the student is sent');
ok(!preg_match('/"(answer|eq|veq|equivalence)"\s*:/i', $wire), 'no answer field in what the student is sent');
$veq = veqIndependent($cfg);
ok(!preg_match('/(?<![\d.])' . preg_quote((string) $veq, '/') . '(?![\d.])\s*mL of NaOH/', $wire), "the equivalence volume ($veq mL) is not stated in what the student is sent");
$withAns = engineShow($row, $seed, null, true);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), 'About ' . $veq) !== false, 'the teacher/after-submit view does carry the answer');

//a few stored answers through the real scorer, on this seed
foreach (array((string) $veq, stepStr(round($veq / 0.05) - 1), stepStr(round($veq / 0.05) + 1)) as $v) {
	ok(engineScore($row, $seed, $v) == 1, "volume $v scores full marks through the real scorer");
}
foreach (array('', 'wrong', 'abc', '-5', '61', '60.05', '1e400', '25; DROP', '24.9 mL', 'NaN', '0x19') as $junk) {
	ok(engineScore($row, $seed, $junk) == 0, 'junk or out-of-range answer ' . json_encode($junk) . ' scores 0');
}
ok(engineScore($row, $seed, (string) ($veq + 0.2)) == 0 && engineScore($row, $seed, (string) ($veq - 0.2)) == 0, 'a volume 0.2 mL away scores 0');

$cfg2 = simConfig(engineShow($row, $seed, '24.95'));
ok(($cfg2['init'] ?? null) == 24.95, 'saved stuanswer 24.95 restores into the sim');
$cfg3 = simConfig(engineShow($row, $seed, '61'));
ok(is_array($cfg3) && array_key_exists('init', $cfg3) && $cfg3['init'] === null, 'a saved volume above the maximum is not restored');

//across the seeds real questions use
$seen = array(); $allowedCa = array(0.05, 0.1, 0.2); $allowedVa = array(20, 25, 30);
$seeds = engineSeeds();
foreach ($seeds as $s) {
	$d = engineShow($row, $s);
	$k = simConfig($d);
	$seen[$k['ca'] . '/' . $k['va'] . '/' . $k['cb']] = 1;
	$ve = veqIndependent($k);
	ok(in_array($k['ca'], $allowedCa) && in_array($k['va'], $allowedVa) && in_array($k['cb'], $allowedCa) && $ve >= 10 && $ve <= 45,
		"seed $s: ca={$k['ca']} va={$k['va']} cb={$k['cb']} gives Veq=$ve mL, inside 10 to 45");
	ok($k['vmax'] == 60 && $k['step'] == 0.05 && $k['tol'] >= 0.1, "seed $s: burette 60 mL, step 0.05, tol {$k['tol']} (at least 0.1)");
	//scan every slider position through the real scorer: exactly the steps within tol score, and some always do
	$scoring = array();
	for ($i = 0; $i <= 1200; $i++) {
		$v = stepStr($i);
		if (engineScore($row, $s, $v) == 1) { $scoring[] = round($i * 0.05, 2); }
	}
	$expected = array();
	for ($i = 0; $i <= 1200; $i++) { if (abs(round($i * 0.05, 2) - $ve) <= $k['tol'] + 1e-9) { $expected[] = round($i * 0.05, 2); } }
	ok(count($scoring) >= 3 && in_array(round($ve, 2), $scoring), "seed $s: " . count($scoring) . ' slider steps score, including Veq itself (' . $ve . ')');
	ok($scoring === $expected, "seed $s: the scoring steps are exactly the ones within tol of Veq (" . min($scoring ?: array(0)) . ' to ' . max($scoring ?: array(0)) . ')');
	//typed volumes that are not slider steps, either side of the band edge, and the app's other spellings
	ok(engineScore($row, $s, (string) ($ve + 0.07)) == 1 && engineScore($row, $s, (string) ($ve - 0.07)) == 1, "seed $s: a typed volume 0.07 mL either side scores");
	ok(engineScore($row, $s, (string) ($ve + 0.13)) == 0 && engineScore($row, $s, (string) ($ve - 0.13)) == 0, "seed $s: a typed volume 0.13 mL either side scores 0");
	ok(engineScore($row, $s, sprintf('%.2f', $ve)) == 1 && engineScore($row, $s, 'wrong') == 0 && engineScore($row, $s, '') == 0, "seed $s: Veq written with decimals scores, wrong and blank do not");
}
ok(count($seen) >= 6, 'seeds vary the problem: ' . count($seen) . ' distinct of ' . count($seeds));

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
