<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/pendulum.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/pendulum.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/pendulum.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-6) { return abs($a - $b) <= $eps; }
//the formula written out again, so a mistake in the library's own helpers cannot hide itself
function Tof($L, $g) { return 2 * M_PI * sqrt($L / $g); }

foreach (array('pendulumsetup', 'pendulumscore', 'pendulumperiod', 'pendulumlength', 'pendulumslider') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}
//every function this file declares carries the library prefix (two libraries loaded together must not clash)
$bad = array();
foreach (get_defined_functions()['user'] as $f) {
	if (!in_array($f, array('_', 'ok', 'near', 'tof', 'cfg', 'fmtlen')) && strpos($f, 'pendulum') !== 0) { $bad[] = $f; }
}
ok(!$bad, 'every library function is prefixed with pendulum' . ($bad ? ': ' . implode(',', $bad) : ''));

//physics, hand-computed: T = 2 pi sqrt(L/g)
ok(near(pendulumperiod(1.0, 9.8), 2.0071, 5e-5), 'L=1.0 on g=9.8 gives T=2.0071 s: ' . pendulumperiod(1.0, 9.8));
ok(near(pendulumperiod(0.25, 9.8), 1.0035, 5e-5), 'L=0.25 on g=9.8 gives T=1.0035 s: ' . pendulumperiod(0.25, 9.8));
ok(near(pendulumperiod(1.0, 1.6), 4.9673, 5e-5), 'L=1.0 on g=1.6 (Moon) gives T=4.9673 s: ' . pendulumperiod(1.0, 1.6));
ok(near(pendulumperiod(1.0, 3.7), 3.2665, 5e-5), 'L=1.0 on g=3.7 (Mars) gives T=3.2665 s: ' . pendulumperiod(1.0, 3.7));
ok(near(pendulumperiod(1.0, 24.8), 1.2617, 5e-5), 'L=1.0 on g=24.8 (Jupiter) gives T=1.2617 s: ' . pendulumperiod(1.0, 24.8));
ok(near(pendulumperiod(1.0), pendulumperiod(1.0, 9.8)), 'g defaults to 9.8');
ok(near(pendulumperiod(4.0, 9.8), 2 * pendulumperiod(1.0, 9.8)), 'four times the length doubles the period');
ok(near(pendulumperiod(1.0, 4 * 9.8), pendulumperiod(1.0, 9.8) / 2), 'four times g halves the period');
ok(pendulumperiod(0, 9.8) === 0 || pendulumperiod(0, 9.8) == 0, 'L=0 gives period 0');
ok(pendulumperiod(-1, 9.8) == 0 && pendulumperiod(1, 0) == 0 && pendulumperiod(1, -9.8) == 0, 'negative length or g<=0 give 0, no NaN or division by zero');
ok(near(pendulumlength(2.0071, 9.8), 1.0, 1e-3), 'inverse: T=2.0071 on g=9.8 needs L=1.0 m: ' . pendulumlength(2.0071, 9.8));
foreach (array(array(0.37, 1.6), array(2.2, 9.8), array(5.1, 24.8)) as $p) {
	ok(near(pendulumlength(pendulumperiod($p[0], $p[1]), $p[1]), $p[0], 1e-9), "length and period are inverses ({$p[0]} m, g={$p[1]})");
}
ok(pendulumlength(0, 9.8) == 0 && pendulumlength(-2, 9.8) == 0 && pendulumlength(2, 0) == 0, 'length of a non-positive period or g is 0');

//scoring: a length scores when its period is within tol of the target
ok(pendulumscore('1.0', 9.8, 2.0, 0.05) === '1.0', 'L=1.0 on g=9.8 (T=2.0071) scores for target 2.0 +/- 0.05');
ok(pendulumscore('0.25', 9.8, 1.0, 0.01) === '0.25', 'L=0.25 on g=9.8 (T=1.0035) scores for target 1.0 +/- 0.01');
ok(pendulumscore('1.0', 1.6, 4.95, 0.05) === '1.0', 'L=1.0 on the Moon (T=4.9673) scores for target 4.95 +/- 0.05');
ok(pendulumscore('1.0', 9.8, 2.5, 0.05) !== '1.0', 'a miss does not equal the student answer');
ok(pendulumscore('1.0', 1.6, 2.0, 0.05) !== '1.0', 'the right length for Earth misses on the Moon (g matters)');
ok(pendulumscore(' 1.0 ', 9.8, 2.0, 0.05) === '1.0', 'surrounding spaces are trimmed');
ok(pendulumscore('1e0', 9.8, 2.0, 0.05) === '1e0', 'scientific notation is a number');
//edge of the band: target built from the true period of L=1.0, so the distance is exactly tol
$T1 = Tof(1.0, 9.8);
ok(pendulumscore('1', 9.8, $T1 + 0.05, 0.05) === '1', 'exactly on the upper band edge scores');
ok(pendulumscore('1', 9.8, $T1 - 0.05, 0.05) === '1', 'exactly on the lower band edge scores');
ok(pendulumscore('1', 9.8, $T1 + 0.0502, 0.05) !== '1', 'just outside the upper edge misses');
ok(pendulumscore('1', 9.8, $T1 - 0.0502, 0.05) !== '1', 'just outside the lower edge misses');
//every length inside the window scores, every length outside misses (both sides)
$lo = pendulumlength(2.0 - 0.05, 9.8); $hi = pendulumlength(2.0 + 0.05, 9.8);
ok(pendulumscore((string) round($lo + 0.001, 4), 9.8, 2.0, 0.05) !== 'wrong' . round($lo + 0.001, 4), 'a hair above the short end of the window scores');
ok(pendulumscore((string) round($hi - 0.001, 4), 9.8, 2.0, 0.05) !== 'wrong' . round($hi - 0.001, 4), 'a hair below the long end of the window scores');
ok(pendulumscore((string) round($lo - 0.002, 4), 9.8, 2.0, 0.05) === 'wrong' . round($lo - 0.002, 4), 'a bit below the short end misses');
ok(pendulumscore((string) round($hi + 0.002, 4), 9.8, 2.0, 0.05) === 'wrong' . round($hi + 0.002, 4), 'a bit above the long end misses');

//invalid answers score 0. Each junk input is paired with a precondition showing the input WOULD score if it
//were not rejected, so these prove the validation, not just a miss.
//(1) length 0: period 0 sits inside a target-0 band, so only the length check rejects it
ok(pendulumperiod(0, 9.8) == 0 && abs(pendulumperiod(0, 9.8) - 0.0) <= 0.05, 'precondition: L=0 would score against target 0 if not rejected as a length');
ok(pendulumscore('0', 9.8, 0.0, 0.05) === 'wrong0', 'L=0 is rejected as a length (not graded as period 0)');
ok(pendulumscore('0.0', 9.8, 0.0, 0.05) === 'wrong0.0', 'L=0.0 is rejected as a length');
ok(pendulumscore('-0', 9.8, 0.0, 0.05) !== '-0', 'L=-0 is rejected');
//(2) negative length: pendulumperiod() returns 0 for it, which sits inside the target-0 band
ok(pendulumperiod(-1, 9.8) == 0 && abs(pendulumperiod(-1, 9.8) - 0.0) <= 0.05, 'precondition: L=-1 would score against target 0 if not rejected as a length');
ok(pendulumscore('-1', 9.8, 0.0, 0.05) === 'wrong-1', 'a negative length is rejected');
//(3) trailing junk: floatval reads the leading number, so without is_numeric these would score
ok(floatval('1.0abc') == 1.0 && pendulumscore('1.0', 9.8, 2.0, 0.05) === '1.0', 'precondition: floatval reads 1.0abc as 1.0, which scores');
ok(pendulumscore('1.0abc', 9.8, 2.0, 0.05) === 'wrong1.0abc', 'a number with trailing junk does not score');
ok(pendulumscore('1.0 m', 9.8, 2.0, 0.05) === 'wrong1.0 m', 'a number with units does not score (the box holds a plain number)');
ok(pendulumscore('1,0', 9.8, 2.0, 0.05) === 'wrong1,0', 'a decimal comma does not score');
ok(pendulumscore('0x1', 9.8, 2.0, 0.05) === 'wrong0x1', 'hex does not score');
//(4) above the range cap: with an explicit lmax below the window, a length that does score is refused
ok(pendulumscore('1.0', 9.8, 2.0, 0.05, 5) === '1.0', 'precondition: L=1.0 scores when the cap allows it');
ok(pendulumscore('1.0', 9.8, 2.0, 0.05, 0.9) === 'wrong1.0', 'a length above lmax is refused even though its period is right');
ok(pendulumscore('0.9', 9.8, Tof(0.9, 9.8), 0.01, 0.9) === '0.9', 'a length equal to lmax is allowed');
//(5) not finite
ok(is_numeric('1e400') && !is_finite(floatval('1e400')), 'precondition: 1e400 is numeric but not finite');
ok(pendulumscore('1e400', 9.8, 2.0, 0.05) === 'wrong1e400', 'infinity does not score');
ok(pendulumscore('1e400', 9.8, INF, 0.05) === 'wrong1e400', 'infinity does not score even against an infinite target');
ok(pendulumscore('nan', 9.8, 2.0, 0.05) === 'wrongnan' && pendulumscore('INF', 9.8, 2.0, 0.05) === 'wrongINF', 'nan and INF as text do not score');
//(6) plain junk
ok(pendulumscore('', 9.8, 2.0, 0.05) !== '', 'blank does not score');
ok(pendulumscore('   ', 9.8, 2.0, 0.05) !== '', 'spaces do not score');
ok(pendulumscore('wrong', 9.8, 2.0, 0.05) !== 'wrong', 'typing the word wrong does not score');
ok(pendulumscore('abc', 9.8, 2.0, 0.05) !== 'abc', 'non-numeric does not score');
ok(pendulumscore('1; DROP TABLE', 9.8, 2.0, 0.05) !== '1; DROP TABLE', 'injection text does not score');
ok(pendulumscore(null, 9.8, 2.0, 0.05) !== '' && pendulumscore(array(), 9.8, 2.0, 0.05) !== '', 'null and an empty array do not score and do not warn');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => '5', 1 => '1.0', 2 => '');
ok(pendulumscore($parts, 9.8, 2.0, 0.05, null, 1) === '1.0', 'array answer with part 1 grades part 1 (1.0), not part 0 (5)');
ok(pendulumscore($parts, 9.8, 2.0, 0.05, null, 0) !== '1.0' && pendulumscore($parts, 9.8, 2.0, 0.05, null, 0) !== '5', 'array answer with part 0 grades part 0 (5, a miss)');
ok(pendulumscore($parts, 9.8, 2.0, 0.05) !== '1.0', 'array answer with no part is ambiguous: no credit, no guess');
ok(pendulumscore($parts, 9.8, 2.0, 0.05, null, 5) !== '1.0', 'array answer with a missing part gets no credit');
ok(pendulumscore('1.0', 9.8, 2.0, 0.05, null, 1) === '1.0', 'scalar answer still works when part is given');

//the slider: every problem the sample question can make keeps >= 2 scoring slider positions
//Same problems as the sample question: 4 planets, hidden length rand(30,200)*g/980, target = T rounded to 0.05
$planets = array('Earth' => 9.8, 'Moon' => 1.6, 'Mars' => 3.7, 'Jupiter' => 24.8);
function fmtlen($v) { return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.'); } //what the browser writes into the box
$minHits = 99; $problems = 0; $defaultsOk = true; $hiddenOk = true; $stepsOk = true; $rangeOk = true; $worst = null;
$maxByPlanet = array(); $stepsSeen = array();
foreach ($planets as $name => $g) {
	for ($r = 30; $r <= 200; $r++) {
		$L0 = round($r * $g / 980, 3);
		$target = round(round(Tof($L0, $g) * 20, 0) / 20, 2);
		$tol = 0.05;
		$sl = pendulumslider($g, $target, $tol);
		$problems++;
		$hits = 0; $n = intval(round(($sl['max'] - $sl['min']) / $sl['step']));
		for ($k = 0; $k <= $n; $k++) {
			$v = round($sl['min'] + $k * $sl['step'], $sl['dec']);
			$hit = pendulumscore(fmtlen($v), $g, $target, $tol) === fmtlen($v);
			//cross-check the scorer against the formula written out in this file
			$expect = abs(Tof($v, $g) - $target) <= $tol + 1e-9;
			if ($hit !== $expect) { $stepsOk = false; echo "   disagreement g=$g target=$target L=$v hit=" . var_export($hit, true) . "\n"; }
			if ($hit) { $hits++; }
		}
		if ($hits < $minHits) { $minHits = $hits; $worst = "$name L0=$L0 target=$target step={$sl['step']} hits=$hits"; }
		if (pendulumscore(fmtlen($L0), $g, $target, $tol) !== fmtlen($L0)) { $hiddenOk = false; echo "   hidden length does not score: $name $L0 $target\n"; }
		$d = $sl['default'];
		if (pendulumscore(fmtlen($d), $g, $target, $tol) === fmtlen($d) || $d < $sl['min'] || $d > $sl['max']) { $defaultsOk = false; echo "   default scores or is out of range: $name $L0 $target default $d\n"; }
		if (abs($sl['step'] - round($sl['step'], $sl['dec'])) > 1e-12 || abs($sl['max'] / $sl['step'] - round($sl['max'] / $sl['step'])) > 1e-6) { $rangeOk = false; }
		$maxByPlanet[$name] = max($maxByPlanet[$name] ?? 0, $sl['max']);
		$stepsSeen[(string) $sl['step']] = 1;
	}
}
ok($problems == 4 * 171, "swept $problems problems (4 planets x every hidden length of the sample question)");
ok($minHits >= 2, "every problem has at least 2 scoring slider positions; the tightest has $minHits ($worst)");
ok($stepsOk, 'the scorer agrees with the formula at every slider position of every problem');
ok($hiddenOk, 'the hidden length itself always scores (target rounding never pushes it out of the band)');
ok($defaultsOk, 'the default slider position is on the slider and never already scores');
ok($rangeOk, 'slider positions fall on step multiples and the maximum is a whole number of steps');
ok(count($stepsSeen) >= 3, 'the step follows the problem: ' . implode(', ', array_keys($stepsSeen)));
//the canvas scales to this maximum: lengths up to a couple of meters on Earth, and the same period range elsewhere
ok($maxByPlanet['Earth'] >= 2.0 && $maxByPlanet['Earth'] <= 3.2, 'Earth slider tops out at ' . $maxByPlanet['Earth'] . ' m (a couple of meters)');
ok($maxByPlanet['Moon'] < 0.5 && $maxByPlanet['Jupiter'] <= 7.0, 'Moon max ' . $maxByPlanet['Moon'] . ' m, Jupiter max ' . $maxByPlanet['Jupiter'] . ' m: the same period range');
//the old trap: a fixed coarse step (0.1 m) would have missed targets on the Moon
$miss = 0;
foreach (array(1.6) as $g) { for ($r = 30; $r <= 200; $r++) { $L0 = round($r * $g / 980, 3); $target = round(round(Tof($L0, $g) * 20, 0) / 20, 2);
	$any = false; for ($v = 0.1; $v <= 2; $v += 0.1) { if (abs(Tof($v, $g) - $target) <= 0.05) { $any = true; } } if (!$any) { $miss++; } } }
ok($miss > 100, "the trap is real: a fixed 0.1 m step cannot reach $miss of 171 Moon targets, which is why the step follows the problem");
$sl = pendulumslider(9.8, 2.0, 0.05);
ok($sl['step'] == 0.02 && $sl['dec'] == 2 && near($sl['min'], 0.02) && $sl['max'] >= 2.5 && $sl['max'] <= 2.6, 'Earth, T=2.0 +/- 0.05: window 0.099 m, a third is 0.033, so step 0.02: ' . json_encode($sl));
$sl = pendulumslider(1.6, 1.1, 0.05);
ok($sl['step'] == 0.002 && $sl['dec'] == 3, 'Moon, T=1.1 +/- 0.05: step 0.002 (window 0.0089 m): ' . json_encode($sl));
$sl = pendulumslider(24.8, 1.0, 0.0);
ok($sl['step'] == 0.0001 || $sl['step'] <= 0.0002, 'a zero tolerance falls back to the finest step instead of failing: ' . json_encode($sl));

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$base = array('g' => 9.8, 'target' => 2.0, 'tol' => 0.05, 'planet' => 'Earth');
$html = pendulumsetup('', 3, null, $base);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(pendulumsetup('', 3, 1, $base))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(pendulumsetup('', 3, 0, $base))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok(cfg(pendulumsetup('1.25', 1, null, $base))['init'] === 1.25, 'saved length comes back as the restore value');
ok(cfg(pendulumsetup('', 1, null, $base))['init'] === null, 'no saved length gives no restore value');
ok(cfg(pendulumsetup('<b>', 1, null, $base))['init'] === null, 'garbage saved length is dropped');
ok(cfg(pendulumsetup('1.2abc', 1, null, $base))['init'] === null, 'a saved length with trailing junk is dropped');
ok(cfg(pendulumsetup('500', 1, null, $base))['init'] === null, 'out of range saved length is dropped');
ok(cfg(pendulumsetup('0', 1, null, $base))['init'] === null && cfg(pendulumsetup('-1', 1, null, $base))['init'] === null, 'zero and negative saved lengths are dropped');
ok(cfg(pendulumsetup('1e400', 1, null, $base))['init'] === null, 'an infinite saved length is dropped');
ok(cfg(pendulumsetup(array(0 => '1', 1 => '2'), 4, 1, $base))['init'] == 2, 'whole stuanswers array plus part 1 restores part 1 (2), not part 0');
ok(cfg(pendulumsetup(array(0 => '1', 1 => '2'), 4, 1, $base))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(pendulumsetup(array(0 => '1', 1 => '2'), 4, null, $base))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(pendulumsetup(array(0 => '1'), 4, 3, $base))['init'] === null, 'array missing the requested part restores nothing');
$a = pendulumsetup('', 1); $b = pendulumsetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
$c = cfg($html);
$s = pendulumslider(9.8, 2.0, 0.05);
ok($c['min'] == $s['min'] && $c['max'] == $s['max'] && $c['step'] == $s['step'] && $c['dflt'] == $s['default'], 'config carries the slider from pendulumslider()');
ok(preg_match('/<input type="range"[^>]*min="0.02" max="[\d.]+" step="0.02" value="[\d.]+"/', $html) === 1, 'the range input has the same min, max, step');
ok(strpos($html, 'for="pendlen_' . $c['id'] . '"') !== false && strpos($html, 'id="pendlen_' . $c['id'] . '"') !== false, 'the slider has a label bound to it');
ok(strpos($html, 'role="status" aria-live="polite"') !== false, 'results are announced through an aria-live status');
ok(strpos($html, 'class="sr-only"') !== false && strpos($html, 'aria-hidden="true"') !== false, 'screen-reader description present and the drawing is aria-hidden');
ok(preg_match('/class="sr-only">[^<]*2 seconds, give or take 0.05 seconds/', $html) === 1 && strpos($html, 'small-angle') !== false, 'the description states the target, the tolerance and the small-angle assumption');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, 'matchMedia("(prefers-reduced-motion: reduce)")') !== false, 'reduced motion is honored');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', pendulumsimjs('{}'))), 'no // comments in the script');
//injection: hostile options and answers must not break out of the script or markup
$bad = pendulumsetup('', 1, null, array('g' => '</script><script>alert(1)</script>', 'target' => '1;alert(2)', 'planet' => '</script><script>alert(4)</script>', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options are cast and the planet is JSON-escaped: no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
$bad2 = pendulumsetup('', 1, null, array('planet' => '<img src=x onerror=alert(5)>'));
ok(strpos($bad2, '<img src=x') === false, 'planet in the description is escaped');
ok(cfg($bad2)['planet'] === '<img src=x onerror=alert(5)>', 'and survives the JSON round trip as plain text for fillText');
//no answer leaks into the page: only the problem and the slider
$page = pendulumsetup('', 1, null, $base);
ok(!preg_match('/"(answer|length|correct|solution|hidden|L0)s?"\s*:/', $page), 'no answer field sent to the browser');
ok(array_keys(cfg($page)) == array('id', 'qn', 'g', 'target', 'tol', 'min', 'max', 'step', 'dec', 'dflt', 'init', 'planet'), 'the config holds only the problem, the slider and the restore value');
ok(strpos($page, 'pendulumscore') === false && strpos($page, 'pendulumlength') === false, 'no grading or inverse call in the page');
$Lc = pendulumlength(2.0, 9.8);
ok(strpos($page, (string) round($Lc, 3)) === false && strpos($page, (string) round($Lc, 2)) === false, 'the correct length ' . round($Lc, 3) . ' does not appear in the page');
ok(strpos(pendulumsimjs('{}'), 'Math.sqrt(L/c.g)') !== false && strpos(pendulumsimjs('{}'), 'c.target') === false, 'the browser code computes the period for display and never reads the target');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
