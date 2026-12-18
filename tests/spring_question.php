<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/spring-sim.md through the real question engine and scorer.
//  SIM=spring podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/spring_question.php
define('SIM_NAME', 'spring');
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

$row = sampleQuestionRow();
ok($row['qtype'] === 'string', 'the sample is a String question');
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="springsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Total mass (grams):') !== false, 'question text interpolated around it');
ok(strpos($html, 'spring constant k = ') !== false && strpos($html, '$k') === false && strpos($html, '$target') === false, 'question variables were interpolated');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');

//the client runs each 'code' script with window.eval, then drains initstack
$scripts = $disp['jsparams']['scripts'] ?? array();
ok(count($scripts) === 1 && $scripts[0][0] === 'code', 'one inline script delivered to the client');
$cfg = engineJsonConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact: ' . json_encode($cfg));
ok(strpos($scripts[0][1], 'initstack.push(function(){') === 0 && strpos($scripts[0][1], 'getContext("2d")') !== false,
	'script defers its setup through initstack');
ok($scripts[0][1] === 'initstack.push(function(){' . springsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
ok(strpos($html, 'data-add="50"') !== false && strpos($html, 'data-add="100"') !== false && strpos($html, 'data-add="200"') !== false
	&& strpos($html, 'data-role="undo"') !== false && strpos($html, 'data-role="clear"') !== false, 'token buttons survive filter()');

$k = $cfg['k']; $g = $cfg['g']; $target = $cfg['target']; $tol = $cfg['tol'];
ok(in_array($k, array(10, 20, 25, 40, 50)) && $g == 9.8 && $tol == 0.2 && $target > 0, "seed $seed: k=$k g=$g target=$target tol=$tol");

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
ok(!preg_match('/Hang \d+ g/', $wire) && strpos($wire, 'springscore') === false && strpos($wire, 'springbreakdown') === false && strpos($wire, 'springmassrange') === false && strpos($wire, 'any total from') === false,
	'worked answer and grading calls are not in what the student is sent');
ok(!preg_match('/"(answer|mass|hidden|total|grams|tokens|band)s?"\s*:/', $wire), 'no answer field in what the student is sent');
$withAns = engineShow($row, $seed, null, true);
ok(preg_match('/Hang \d+ g/', json_encode($withAns['jsparams']['ans'] ?? '')) === 1, 'the teacher/after-submit view does carry the answer');

//junk and restore
foreach (array('' => 'a blank answer', 'wrong' => 'the literal word "wrong"', 'abc' => 'text', '-50' => 'a negative total', '1e400' => 'infinity',
	'1050' => 'a total over the cap', '350;DROP' => 'text after a number', '0' => 'the default 0 g') as $in => $what) {
	ok(engineScore($row, $seed, (string) $in) == 0, "$what scores 0 through the real scorer");
}
foreach (array('350' => 350, '123.4' => 123.4, '0' => 0, '1000' => 1000) as $saved => $want) {
	$c2 = engineJsonConfig(engineShow($row, $seed, (string) $saved));
	ok(array_key_exists('init', $c2) && $c2['init'] !== null && $c2['init'] == $want, "saved stuanswer $saved restores into the sim");
}
foreach (array('abc', '-5', '1200', '350abc', '') as $saved) {
	$c2 = engineJsonConfig(engineShow($row, $seed, $saved));
	ok($c2['init'] === null, "saved stuanswer '$saved' restores nothing (0 g default)");
}

//every seed: the hidden total is reachable and the only passing multiple of 50 g
$seen = array(); $ks = array(); $hiddens = array();
$seeds = engineSeeds(40);
foreach ($seeds as $s) {
	$c = engineJsonConfig(engineShow($row, $s));
	$kk = $c['k']; $gg = $c['g']; $tt = $c['target']; $ll = $c['tol'];
	$ks[$kk] = 1; $seen[$kk . '/' . $tt] = 1;
	//independent of the library: the stretch of m grams is m/1000*g/k in meters
	$expected = array(); $scored = array();
	for ($m = 0; $m <= 1000; $m += 50) {
		if (abs($m / 1000 * $gg / $kk * 100 - $tt) <= $ll + 1e-9) { $expected[] = $m; }
		if (engineScore($row, $s, (string) $m) == 1) { $scored[] = $m; }
	}
	$hiddens[] = $scored[0] ?? -1;
	ok($scored === $expected && count($scored) >= 1, "seed $s (k=$kk target=$tt): multiples of 50 g that score through the real scorer: " . json_encode($scored));
	ok(count($scored) === 1 && $scored[0] >= 50 && $scored[0] <= 800, "seed $s: exactly one multiple of 50 g scores, and it is a hidden total from 50 to 800 g");
	//the step trap: the neighbours one 50 g step away must miss
	$step = 50 * $gg / $kk / 10;
	$h = $scored[0] ?? 50;
	ok($step > 2 * $ll + 0.1, "seed $s: one 50 g step is $step cm, wider than the whole target zone (" . (2 * $ll) . " cm)");
	ok(engineScore($row, $s, (string) ($h - 50)) == 0 && engineScore($row, $s, (string) ($h + 50)) == 0, "seed $s: the totals one step either side of $h g score 0");
	ok(engineScore($row, $s, '0') == 0, "seed $s: the default 0 g does not already score");
	//typed non-multiples, by outcome: half a zone-width of mass either side still scores, two zone-widths does not
	$bw = $ll * 10 * $kk / $gg; //grams per tolerance
	$lo = round($h - 0.5 * $bw + 0.07, 2); $hi = round($h + 0.5 * $bw - 0.07, 2);
	ok(engineScore($row, $s, (string) $lo) == 1 && engineScore($row, $s, (string) $hi) == 1, "seed $s: typed non-multiples $lo and $hi score");
	ok(engineScore($row, $s, (string) round($h + 2 * $bw, 2)) == 0 && engineScore($row, $s, (string) round($h - 2 * $bw, 2)) == 0, "seed $s: typed totals two zone-widths away score 0");
}
ok(count($seeds) >= 30, count($seeds) . ' distinct seeds tried');
ok(count($ks) === 5 && count(array_diff(array_keys($ks), array(10, 20, 25, 40, 50))) === 0,'every spring constant 10, 20, 25, 40 and 50 turned up: ' . implode(',', array_keys($ks)));
ok(count($seen) >= 20, 'seeds vary the problem: ' . count($seen) . ' distinct of ' . count($seeds));
ok(min($hiddens) >= 50 && max($hiddens) <= 800, 'hidden totals stay inside 50 to 800 g: ' . min($hiddens) . ' to ' . max($hiddens));

//The 1000 g cap, through the real scorer. The random sample problem can never test it (its hidden total is at
//most 800 g), and an input above the cap that merely misses the target proves nothing. So build a question
//whose target is the stretch of 1100 g (past the cap): 1100 g WOULD hit it without the cap, and must score 0;
//1000 g and 1100 g are both checked against the same fixed question, and a total inside the cap still scores.
function springFixedRow($row, $k, $target, $tol) {
	$row['control'] = 'loadlibrary("spring")' . "\n" . '$k = ' . $k . "\n" . '$g = 9.8' . "\n" . '$target = ' . $target . "\n" . '$tol = ' . $tol . "\n"
		. '$stua = $stuanswers[$thisq]' . "\n"
		. '$sim = springsetup($stua,$thisq,null,array("k"=>$k,"g"=>$g,"target"=>$target,"tol"=>$tol))' . "\n"
		. '$answer = springscore($stua,$k,$target,$tol,$g)';
	return $row;
}
$past = round(springstretch(1100, 10, 9.8), 1);   //107.8 cm: only a total of about 1100 g reaches it
$fcap = springFixedRow($row, 10, $past, 0.2);
ok(abs(springstretch(1100, 10, 9.8) - $past) <= 0.2, 'precondition: 1100 g at k=10 would hit a target of ' . $past . ' cm if there were no cap');
ok(engineScore($fcap, 5, '1100') == 0, 'a total above the 1000 g cap scores 0 through the real scorer even though it would hit the target');
//a total inside the cap, with the target set to its stretch, still scores (so the cap is the only reason above)
$inside = round(springstretch(1000, 10, 9.8), 1);   //98.0 cm
$fin = springFixedRow($row, 10, $inside, 0.2);
ok(engineScore($fin, 5, '1000') == 1, 'the cap itself (1000 g) still scores when it is the answer');

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false && strpos($engineNoise, 'Deprecated') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
