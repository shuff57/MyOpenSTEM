<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/freefall.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/freefall.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/freefall.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-9) { return abs($a - $b) <= $eps; }

foreach (array('freefallsetup', 'freefallscore', 'freefalltime', 'freefallheight', 'freefallwindow', 'freefallmaxheight', 'freefallstep') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}
//every function the library declares carries the library prefix (two libraries loaded together must not clash)
$mine = array_filter(get_defined_functions()['user'], function ($f) { return strpos($f, 'freefall') !== 0 && $f !== '_' && !preg_match('/^(ok|near|gridscores|cfg)$/', $f); });
ok(!$mine, 'no unprefixed function declared by the library' . ($mine ? ': ' . implode(',', $mine) : ''));

//physics, hand-computed: t = sqrt(2h/g)
ok(near(freefalltime(19.6, 9.8), 2.0), 'h=19.6 on g=9.8 falls for 2.0 s');
ok(near(freefalltime(3.2, 1.6), 2.0), 'h=3.2 on g=1.6 (Moon) falls for 2.0 s');
ok(near(freefalltime(4.9, 9.8), 1.0), 'h=4.9 on g=9.8 falls for 1.0 s');
ok(near(freefalltime(7.4, 3.7), 2.0), 'h=7.4 on g=3.7 (Mars) falls for 2.0 s');
ok(near(freefalltime(49.6, 24.8), 2.0), 'h=49.6 on g=24.8 (Jupiter) falls for 2.0 s');
ok(freefalltime(0, 9.8) === 0 || freefalltime(0, 9.8) == 0, 'h=0 gives 0');
ok(freefalltime(-5, 9.8) == 0, 'a negative height gives 0');
ok(freefalltime(10, 0) == 0 && freefalltime(10, -3) == 0, 'zero or negative g does not divide by zero');
ok(near(freefalltime(78.4), 4.0), 'default g is 9.8');
ok(near(freefallheight(2, 9.8), 19.6) && near(freefallheight(2, 1.6), 3.2), 'freefallheight inverts freefalltime');
ok(freefallheight(-1, 9.8) == 0, 'negative time gives height 0');
foreach (array(9.8, 1.6, 3.7, 24.8) as $g) {
	ok(near(freefalltime(freefallheight(2.7, $g), $g), 2.7, 1e-9), "round trip at g=$g");
}
//dt/dh = 1/(g t): the same height difference changes t most on a low-g planet
ok(freefalltime(2, 1.6) - freefalltime(1, 1.6) > freefalltime(2, 24.8) - freefalltime(1, 24.8), 'a metre of height matters more on the Moon than on Jupiter');

//window and range
$w = freefallwindow(2.0, 0.1, 9.8);
ok(near($w[0], 4.9 * 1.9 * 1.9) && near($w[1], 4.9 * 2.1 * 2.1), 'window on Earth for 2.0 s +/- 0.1 s: ' . json_encode($w));
ok(freefallwindow(0.05, 0.1, 9.8)[0] == 0, 'a window reaching below zero seconds starts at height 0');
ok(freefallmaxheight(1.6, 3, 0.1) == 20 && freefallmaxheight(9.8, 3, 0.1) == 123 && freefallmaxheight(3.7, 3, 0.1) == 47 && freefallmaxheight(24.8, 3, 0.1) == 310,
	'slider top: 5 s of fall, whole meters (Moon 20, Earth 123, Mars 47, Jupiter 310)');
ok(freefallmaxheight(9.8, 8, 0.1) == ceil(4.9 * 8.1 * 8.1), 'a target beyond 5 s extends the range so it stays reachable');

//scoring
$g = 9.8; $T = 2.0; $tol = 0.1;
ok(freefallscore('19.6', $g, $T, $tol) === '19.6', 'the exact height scores');
ok(freefallscore('17.7', $g, $T, $tol) === '17.7' && freefallscore('21.6', $g, $T, $tol) === '21.6', 'heights inside the window at both ends score');
ok(freefallscore('17.0', $g, $T, $tol) !== '17.0' && freefallscore('22.5', $g, $T, $tol) !== '22.5', 'heights just outside the window do not');
ok(freefallscore((string) $w[0], $g, $T, $tol) === (string) $w[0] && freefallscore((string) $w[1], $g, $T, $tol) === (string) $w[1], 'exactly on either window edge scores');
ok(freefallscore('19.6', 1.6, 2.0, 0.1) !== '19.6', 'the same height is wrong on another planet (Moon: 19.6 m takes 4.95 s)');
ok(freefallscore('3.2', 1.6, 2.0, 0.1) === '3.2', 'the Moon height 3.2 m scores for 2.0 s on g=1.6');
ok(freefallscore(' 19.6 ', $g, $T, $tol) === '19.6', 'surrounding spaces are trimmed');
ok(freefallscore('1.96e1', $g, $T, $tol) === '1.96e1', 'a number in exponent form is still a number');
ok(freefallscore('', $g, $T, $tol) !== '', 'blank does not score');
ok(freefallscore('wrong', $g, $T, $tol) !== 'wrong', 'typing the word wrong does not score');
ok(freefallscore('abc', $g, $T, $tol) !== 'abc' && freefallscore('19.6 m', $g, $T, $tol) !== '19.6 m', 'non-numeric text (even with a unit) does not score');
ok(freefallscore('0', $g, $T, $tol) !== '0', 'height 0 does not score');
ok(freefallscore('-19.6', $g, $T, $tol) !== '-19.6', 'a negative height does not score');
ok(freefallscore('0', $g, 0, 0.1) !== '0' && freefallscore('0.0', $g, 0.05, 0.1) !== '0.0', 'height 0 does not score even for a target near 0 s');
ok(freefallscore('1e400', $g, $T, $tol) !== '1e400' && freefallscore('INF', $g, $T, $tol) !== 'INF' && freefallscore('NAN', $g, $T, $tol) !== 'NAN', 'infinite and NaN do not score');
ok(freefallscore('0x1F', $g, $T, $tol) !== '0x1F', 'hex is not a number');
ok(freefallscore('19.6', 0, $T, $tol) !== '19.6' && freefallscore('19.6', -9.8, $T, $tol) !== '19.6', 'a non-positive g scores nothing');
//above range: a height past the slider top never scores, even if its fall time would match (here a target of 9 s)
$top = freefallmaxheight($g, 2.0, 0.1);
ok(freefallscore((string) ($top + 1), $g, 2.0, 0.1) !== (string) ($top + 1), 'a height above the slider range scores 0');
$bigT = 8.0; $bigtop = freefallmaxheight($g, $bigT, 0.1);
ok(freefallscore((string) freefallheight(8.0, $g), $g, $bigT, 0.1) === (string) freefallheight(8.0, $g) && freefallheight(8.0, $g) <= $bigtop, 'a long-fall target is still reachable inside the range');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => '5', 1 => '19.6', 2 => '');
ok(freefallscore($parts, $g, $T, $tol, 1) === '19.6', 'array answer with part 1 grades part 1 (19.6), not part 0 (5)');
ok(freefallscore($parts, $g, $T, $tol, 0) !== '19.6' && freefallscore($parts, $g, $T, $tol, 0) !== '5', 'array answer with part 0 grades part 0 (5, a miss)');
ok(freefallscore($parts, $g, $T, $tol) !== '19.6' && freefallscore($parts, $g, $T, $tol) !== '5', 'array answer with no part is ambiguous: no credit, no guess');
ok(freefallscore($parts, $g, $T, $tol, 7) !== '19.6', 'array answer with a missing part gets no credit');
ok(freefallscore('19.6', $g, $T, $tol, 1) === '19.6', 'scalar answer still works when part is given');

//the step trap: for every planet, target 0.5 to 6 s in 0.1 s steps and several tolerances, scan every slider step
//through the real scorer. At least two must score.
function gridscores($g, $T, $tol) {
	$step = freefallstep($g, $T, $tol); $max = freefallmaxheight($g, $T, $tol);
	$n = 0; $dec = 3;
	for ($k = 1; $k * $step <= $max + 1e-9; $k++) {
		$v = (string) round($k * $step, $dec);
		if (freefallscore($v, $g, $T, $tol) === $v) { $n++; }
	}
	return $n;
}
$worst = array(1e9, '');
$bad = array();
foreach (array(9.8, 1.6, 3.7, 24.8) as $g2) {
	foreach (array(0.05, 0.1, 0.2) as $tl) {
		for ($Tt = 5; $Tt <= 60; $Tt++) {
			$T2 = $Tt / 10;
			$n = gridscores($g2, $T2, $tl);
			if ($n < 2) { $bad[] = "g=$g2 T=$T2 tol=$tl ($n)"; }
			if ($n < $worst[0]) { $worst = array($n, "g=$g2 T=$T2 tol=$tl step=" . freefallstep($g2, $T2, $tl)); }
		}
	}
}
ok(!$bad, 'every planet x T 0.5..6.0 s x tol 0.05/0.1/0.2: at least two slider steps score' . ($bad ? ' (misses: ' . implode('; ', array_slice($bad, 0, 5)) . ')' : ''));
echo "      fewest scoring steps in that sweep: {$worst[0]} at {$worst[1]}\n";
ok(freefallstep(1.6, 1.5, 0.1) == 0.1 && freefallstep(9.8, 2, 0.1) == 1 && freefallstep(24.8, 3, 0.1) == 1, 'steps: Moon 1.5 s is 0.1 m, Earth is 1 m, Jupiter caps at 1 m');
ok(freefallstep(1.6, 0.1, 0.05) == 0.01, 'a hopelessly narrow window falls back to 0.01, never smaller');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('planet' => 'Mars', 'g' => 3.7, 'target' => 2.5, 'tol' => 0.1);
$html = freefallsetup('', 3, null, $ops);
$c = cfg($html);
ok($c['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(freefallsetup('', 3, 1, $ops))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(freefallsetup('', 3, 0, $ops))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok($c['g'] == 3.7 && $c['target'] == 2.5 && $c['tol'] == 0.1 && $c['planet'] === 'Mars', 'the givens reach the page');
ok($c['max'] == freefallmaxheight(3.7, 2.5, 0.1) && $c['step'] == freefallstep(3.7, 2.5, 0.1) && $c['min'] == $c['step'], 'slider range and step come from the same helpers the scorer uses');
ok(strpos($html, 'min="' . $c['min'] . '" max="' . $c['max'] . '" step="' . $c['step'] . '"') !== false, 'the slider markup carries that range and step');
ok(cfg(freefallsetup('12.5', 1, null, $ops))['init'] === 12.5, 'saved height comes back as the restore value');
ok(cfg(freefallsetup('', 1, null, $ops))['init'] === null, 'no saved height gives no restore value');
ok(cfg(freefallsetup('<b>', 1, null, $ops))['init'] === null, 'garbage saved height is dropped');
ok(cfg(freefallsetup('0', 1, null, $ops))['init'] === null && cfg(freefallsetup('-4', 1, null, $ops))['init'] === null, 'zero and negative saved heights are dropped');
ok(cfg(freefallsetup('9999', 1, null, $ops))['init'] === null, 'above-range saved height is dropped');
ok(cfg(freefallsetup(array(0 => '10', 1 => '20'), 4, 1, $ops))['init'] == 20, 'whole stuanswers array plus part 1 restores part 1 (20), not part 0');
ok(cfg(freefallsetup(array(0 => '10', 1 => '20'), 4, 1, $ops))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(freefallsetup(array(0 => '10', 1 => '20'), 4, null, $ops))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(freefallsetup(array(0 => '10'), 4, 3, $ops))['init'] === null, 'array missing the requested part restores nothing');
$a = freefallsetup('', 1); $b = freefallsetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(preg_match('/id="ffsim_([^"]+)"/', $a, $m) && $m[1] === cfg($a)['id'] && strpos($a, 'for="ffh_' . $m[1] . '"') !== false, 'the DOM ids are built from the per-sim id, and the label points at the slider');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, 'data-ready') !== false, 'double init is guarded by data-ready');
ok(strpos($html, 'role="status" aria-live="polite"') !== false && strpos($html, 'aria-hidden="true"') !== false && strpos($html, 'class="sr-only"') !== false, 'accessibility: live status, hidden drawing, screen reader description');
ok(strpos($html, 'prefers-reduced-motion') !== false, 'reduced motion is honored');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', freefallsimjs('{}'))), 'no // comments in the script');
ok(strpos($html, 'http') === false && stripos($html, 'src=') === false, 'inline only: no CDN or external src');
//the box events: written values fire input and change, restoring does not (read from the script itself)
$js = freefallsimjs('{}');
ok(strpos($js, 'fire(box,"input");fire(box,"change")') !== false, 'writing the box fires input and change');
ok(substr_count($js, 'fire(box') === 2 && strpos(substr($js, strpos($js, 'var bv=')), 'fire(') === false, 'the restore path at the end of the script fires nothing');
//injection: hostile options and answers must not break out of the script or markup
$bad = freefallsetup('', 1, null, array('g' => '</script><script>alert(1)</script>', 'target' => '1;alert(2)', 'tol' => 'x"', 'planet' => '</script><script>alert(4)</script>', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options and planet are cleaned, no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
ok(cfg($bad)['planet'] === 'scriptscriptalert4script', 'a hostile planet name is reduced to harmless characters');
$bad2 = freefallsetup('"><script>alert(5)</script>', 1, null, $ops);
ok(strpos($bad2, '<script>alert(5)') === false && cfg($bad2)['init'] === null, 'a hostile saved answer cannot reach the markup');
//the default description is built from givens only
$plain = freefallsetup('', 1, null, $ops);
ok(strpos($plain, 'Free fall on Mars. Gravitational acceleration is 3.7 meters per second squared.') !== false && strpos($plain, 'after 2.5 seconds, give or take 0.1 seconds') !== false, 'screen reader description states the problem');
//no answer leaks into the page
$page = freefallsetup('', 1, null, $ops);
$win = freefallwindow(2.5, 0.1, 3.7);
ok(!preg_match('/"(answer|height|h0|solution|correct)s?"\s*:/', $page), 'no answer field sent to the browser');
ok(strpos($page, 'freefallscore') === false && strpos($page, (string) round($win[0], 2)) === false && strpos($page, (string) round($win[1], 2)) === false
	&& strpos($page, (string) round(freefallheight(2.5, 3.7), 2)) === false, 'neither the grading call nor the correct heights appear in the markup');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
