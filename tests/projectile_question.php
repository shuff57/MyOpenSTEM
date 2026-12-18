<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/projectile-sim.md through the real question engine.
//  podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/projectile_question.php
require __DIR__ . '/projectile_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = quiet(function () use ($disp) { return filter($disp['html']); }); //what the browser is sent
ok(strpos($html, 'class="projsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Launch angle (degrees):') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = $disp['jsparams']['scripts'] ?? array();
ok(count($scripts) === 1 && $scripts[0][0] === 'code', 'one inline script delivered to the client');
$cfg = engineSimConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0][1], 'initstack.push(function(){') === 0 && strpos($scripts[0][1], 'getContext("2d")') !== false,
	'script defers its setup through initstack');
ok($scripts[0][1] === 'initstack.push(function(){' . projsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
//the sim's markup, which does go through AsciiMath, must keep its attributes
ok(strpos($html, 'min="0" max="90" step="0.5"') !== false && strpos($html, 'data-role="launch"') !== false,
	'controls survive filter()');

$v0 = $cfg['v0']; $target = $cfg['target']; $tol = $cfg['tol'];
ok($v0 >= 15 && $v0 <= 25 && $target > 0 && $tol >= 1, "seed $seed: v0=$v0 target=$target tol=$tol");
$roots = projangles($v0, $target);
ok(count($roots) >= 1, 'target is reachable: roots ' . json_encode($roots));

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
ok(strpos($wire, 'Launch at ') === false && strpos($wire, 'projscore') === false, 'worked answer and grading call are not in what the student is sent');
ok(!preg_match('/"(answer|theta|angle|th)"\s*:/', $wire), 'no answer field in what the student is sent');
$withAns = engineShow($row, $seed, null, true);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), (string) $roots[0]) !== false, 'the teacher/after-submit view does carry the answer');

foreach ($roots as $r) {
	ok(engineScore($row, $seed, (string) $r) == 1, "angle $r scores full marks through the real scorer");
}
ok(engineScore($row, $seed, '5') == 0, 'a clearly wrong angle scores 0');
ok(engineScore($row, $seed, '') == 0, 'a blank answer scores 0');
ok(engineScore($row, $seed, 'wrong') == 0, 'the literal word "wrong" scores 0');
ok(engineScore($row, $seed, '1e400') == 0 && engineScore($row, $seed, '45; DROP') == 0, 'junk input scores 0');

$cfg2 = engineSimConfig(engineShow($row, $seed, '41.5'));
ok(($cfg2['init'] ?? null) == 41.5, 'saved stuanswer 41.5 restores into the sim');

$seen = array();
foreach (range(1, 12) as $i) {
	$s = 800 * $i + 11 * $i; //spread over 1..9999, the range assess2 draws real seeds from (AssessInfo: rand(1,9999))
	$k = engineSimConfig(engineShow($row, $s));
	$seen[$k['v0'] . '/' . $k['target']] = 1;
	$rr = projangles($k['v0'], $k['target'], $k['h']);
	$good = count($rr) > 0;
	foreach ($rr as $r) { $good = $good && engineScore($row, $s, (string) $r) == 1; }
	ok($good, "seed $s: v0={$k['v0']} target={$k['target']} solvable, every root scores");
	//the slider moves in 0.5 degree steps: someone using only the slider must still be able to score
	$slider = false;
	for ($a = 0; $a <= 90; $a += 0.5) { if (engineScore($row, $s, (string) $a) == 1) { $slider = true; break; } }
	ok($slider, "seed $s: some slider position (0.5 step) lands inside the target zone");
}
ok(count($seen) >= 8, 'seeds vary the problem: ' . count($seen) . ' distinct of 12');

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
