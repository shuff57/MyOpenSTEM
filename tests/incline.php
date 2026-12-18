<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/incline.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/incline.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/incline.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-6) { return abs($a - $b) <= $eps; }

foreach (array('inclinesetup', 'inclineaccel', 'inclineangle', 'inclineband', 'inclinescore') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}

//physics, hand-computed. (The brief gave 3.2023 for the first one; 9.8*(0.5-0.2*0.8660254)=3.20259.)
ok(near(inclineaccel(30, 0.20), 9.8 * (0.5 - 0.2 * 0.8660254037844386)), 'mu 0.20, 30 deg: formula');
ok(near(inclineaccel(30, 0.20), 3.2026, 5e-5), 'mu 0.20, 30 deg: 3.2026 m/s^2 (hand calculation)');
ok(near(inclineaccel(45, 0.30), 9.8 * 0.7071067811865476 * 0.7), 'mu 0.30, 45 deg: g sin45 (1 - mu)');
ok(near(inclineaccel(45, 0.30), 4.8508, 5e-5), 'mu 0.30, 45 deg: 4.8508 m/s^2 (hand calculation)');
ok(near(inclineaccel(90, 0.30), 9.8), 'vertical: free fall, a = g');
ok(near(inclineaccel(30, 0), 4.9), 'frictionless 30 deg: g/2');
ok(near(inclineaccel(60, 0.1, 3.7), 3.7 * (sin(deg2rad(60)) - 0.1 * 0.5)), 'other g is used');
ok(inclineaccel(0, 0.30) === 0 || inclineaccel(0, 0.30) === 0.0, 'flat ramp: no motion');
ok(inclineaccel(16, 0.30) == 0, 'mu 0.30, 16 deg (tan 16 = 0.287 <= 0.30): block does not move, a = 0');
ok(inclineaccel(16.69, 0.30) == 0, 'just below the threshold atan(0.30) = 16.699: a = 0');
ok(inclineaccel(16.71, 0.30) > 0 && inclineaccel(16.71, 0.30) < 0.01, 'just above the threshold: tiny positive a');
ok(inclineaccel(rad2deg(atan(0.25)), 0.25) == 0, 'exactly at the threshold: a = 0, never negative');
foreach (array(0.10, 0.25, 0.45) as $mu) {
	$prev = -1; $mono = true;
	for ($i = 0; $i <= 900; $i++) { $v = inclineaccel($i / 10, $mu); if ($v < $prev - 1e-12) { $mono = false; } $prev = $v; }
	ok($mono, "a never decreases with the angle on 0..90 degrees (mu $mu)");
}
ok(inclineaccel(30, 0.2, 0) == 0 && inclineaccel(30, -0.1) == 0, 'bad g or negative mu gives 0, no error');
ok(inclineaccel(NAN, 0.2) == 0, 'NaN angle gives 0');

//inverse
ok(near(inclineangle(0, 0.30), rad2deg(atan(0.30)), 1e-9), 'inverse of a = 0 is the sliding threshold');
ok(near(inclineangle(inclineaccel(33.3, 0.15), 0.15), 33.3, 1e-6), 'inverse round trip, mu 0.15, 33.3 deg');
ok(near(inclineangle(inclineaccel(48, 0.45), 0.45), 48, 1e-6), 'inverse round trip, mu 0.45, 48 deg');
ok(near(inclineangle(3.2026, 0.20), 30, 0.01), 'inverse of 3.2026 at mu 0.20 is 30 deg');
ok(inclineangle(20, 0.2) == 90.0, 'a >= g gives 90');

//the band
list($lo, $hi) = inclineband(3.2, 0.1, 0.20);
ok($lo < 30 && $hi > 30, "band for target 3.2 mu 0.20 brackets 30 deg: $lo to $hi");
ok(near($lo * 10, round($lo * 10), 1e-9) && near($hi * 10, round($hi * 10), 1e-9), 'band ends are on the 0.1 degree grid');
ok(abs(inclineaccel($lo, 0.20) - 3.2) <= 0.1 + 1e-9 && abs(inclineaccel($hi, 0.20) - 3.2) <= 0.1 + 1e-9, 'both band ends are inside the tolerance');
ok(abs(inclineaccel($lo - 0.1, 0.20) - 3.2) > 0.1 && abs(inclineaccel($hi + 0.1, 0.20) - 3.2) > 0.1, 'one step outside either end is a miss');
ok($hi - $lo >= 1.0, 'the band is at least a degree wide');

//scoring
$mu = 0.20; $target = 3.2; $tol = 0.1;
ok(inclinescore('30', $mu, $target, $tol) === '30', 'the hidden angle scores');
ok(inclinescore((string) $lo, $mu, $target, $tol) === (string) $lo, 'low band edge scores');
ok(inclinescore((string) $hi, $mu, $target, $tol) === (string) $hi, 'high band edge scores');
ok(inclinescore('29.5', $mu, $target, $tol) === '29.5', 'a decimal angle scores');
ok(inclinescore(' 30 ', $mu, $target, $tol) === '30', 'surrounding spaces are trimmed');
ok(inclinescore('45', $mu, $target, $tol) !== '45', 'a steeper ramp misses');
ok(inclinescore('20', $mu, $target, $tol) !== '20', 'a shallower ramp misses');
ok(inclinescore('0', $mu, $target, $tol) !== '0', 'flat (block does not move) misses a positive target');
ok(inclinescore('', $mu, $target, $tol) !== '', 'blank does not score');
ok(inclinescore('wrong', $mu, $target, $tol) !== 'wrong', 'typing the word wrong does not score');
ok(inclinescore('abc', $mu, $target, $tol) !== 'abc', 'non-numeric does not score');
ok(inclinescore('-30', $mu, $target, $tol) !== '-30', 'negative angle does not score');
ok(inclinescore('61', 0.1, inclineaccel(61, 0.1), 0.1) !== '61', 'above the 60 degree range does not score even when it would match');
ok(inclinescore('90', 0.1, 9.8, 0.1) !== '90', '90 degrees does not score (out of range)');
ok(inclinescore('1e400', $mu, $target, $tol) !== '1e400' && inclinescore('30; DROP', $mu, $target, $tol) !== '30; DROP', 'junk does not score');
ok(inclinescore('NAN', $mu, $target, $tol) !== 'NAN' && inclinescore('INF', $mu, $target, $tol) !== 'INF', 'NAN and INF do not score');
ok(inclinescore('30', $mu, 0, 0.1) !== '30', 'a target of 0 is not matched by an angle that moves the block');
ok(inclinescore('10', $mu, 0, 0.1) === '10', '...but it is by one that does not (shows why the sample keeps target at 1 or more)');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => '45', 1 => '30', 2 => '');
ok(inclinescore($parts, $mu, $target, $tol, 9.8, 1) === '30', 'array answer with part 1 grades part 1 (30), not part 0 (45)');
ok(inclinescore($parts, $mu, $target, $tol, 9.8, 0) !== '30' && inclinescore($parts, $mu, $target, $tol, 9.8, 0) !== '45', 'array answer with part 0 grades part 0 (45, a miss)');
ok(inclinescore($parts, $mu, $target, $tol) !== '30' && inclinescore($parts, $mu, $target, $tol) !== '45', 'array answer with no part is ambiguous: no credit, no guess');
ok(inclinescore($parts, $mu, $target, $tol, 9.8, 5) !== '30', 'array answer with a missing part gets no credit');
ok(inclinescore('30', $mu, $target, $tol, 9.8, 1) === '30', 'scalar answer still works when part is given');
//edge of the tolerance
$a30 = inclineaccel(30, 0.2);
ok(inclinescore('30', 0.2, $a30 + 0.1, 0.1) === '30', 'exactly on the tolerance edge scores');
ok(inclinescore('30', 0.2, $a30 + 0.11, 0.1) !== '30', 'just outside the tolerance misses');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('mu' => 0.2, 'target' => 3.2, 'tol' => 0.1);
$html = inclinesetup('', 3, null, $ops);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(inclinesetup('', 3, 1, array()))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(inclinesetup('', 3, 0, array()))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok(cfg(inclinesetup('42.5', 1))['init'] === 42.5, 'saved angle comes back as the restore value');
ok(cfg(inclinesetup('0', 1))['init'] !== null && cfg(inclinesetup('0', 1))['init'] == 0,'a saved 0 is a value, not "nothing saved"');
ok(cfg(inclinesetup('', 1))['init'] === null, 'no saved angle gives no restore value');
ok(cfg(inclinesetup('<b>', 1))['init'] === null, 'garbage saved angle is dropped');
ok(cfg(inclinesetup('61', 1))['init'] === null && cfg(inclinesetup('-1', 1))['init'] === null, 'out of range saved angle is dropped');
ok(cfg(inclinesetup(array(0 => '10', 1 => '20'), 4, 1))['init'] == 20, 'whole stuanswers array plus part 1 restores part 1 (20), not part 0');
ok(cfg(inclinesetup(array(0 => '10', 1 => '20'), 4, 1))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(inclinesetup(array(0 => '10', 1 => '20'), 4))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(inclinesetup(array(0 => '10'), 4, 3))['init'] === null, 'array missing the requested part restores nothing');
$a = inclinesetup('', 1); $b = inclinesetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, 'min="0" max="60" step="0.1" value="0"') !== false, 'slider runs 0 to 60 in 0.1 steps and starts flat');
ok(strpos($html, 'data-role="release"') !== false && strpos($html, 'role="status" aria-live="polite"') !== false, 'release button and live status region');
ok(strpos($html, '<label for="inclineang_') !== false && strpos($html, 'aria-hidden="true"') !== false, 'labelled slider, drawing hidden from assistive tech');
ok(strpos($html, 'sr-only') !== false && strpos($html, '0.2') !== false && strpos($html, '3.2') !== false, 'sr-only description carries the problem');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', inclinesimjs('{}'))), 'no // comments in the script');
ok(strpos(inclinesimjs('{}'), 'prefers-reduced-motion') !== false, 'reduced motion is honoured');
//injection: hostile options and answers must not break out of the script or markup
$bad = inclinesetup('', 1, null, array('mu' => '</script><script>alert(1)</script>', 'target' => '1;alert(2)', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options are cast, no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
$bad2 = inclinesetup('"></script><script>alert(4)</script>', 1, null, $ops);
ok(strpos($bad2, 'alert(4)') === false && cfg($bad2)['init'] === null, 'a hostile saved answer is dropped, not echoed');
//no answer leaks into the page
$page = inclinesetup('', 1, null, $ops);
ok(!preg_match('/"(answer|theta|angle|th)s?"\s*:/', $page), 'no answer field sent to the browser');
$cfgkeys = array_keys(cfg($page));
sort($cfgkeys);
ok($cfgkeys == array('g', 'id', 'init', 'max', 'mu', 'qn', 'target', 'tol'), 'the page config holds only the problem: ' . implode(',', $cfgkeys));
ok(strpos($page, 'inclinescore') === false && strpos($page, 'inclineband') === false && strpos($page, 'inclineangle') === false, 'no grading call in the page');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
