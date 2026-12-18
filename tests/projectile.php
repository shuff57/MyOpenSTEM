<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/projectile.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/projectile.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/projectile.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-6) { return abs($a - $b) <= $eps; }

foreach (array('projsetup', 'projrange', 'projangles', 'projscore') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}

//physics, hand-computed
ok(near(projrange(20, 45), 400 / 9.8), 'range at 45 deg from the ground = v^2/g');
ok(near(projrange(20, 30), projrange(20, 60)), '30 and 60 deg land together');
ok(near(projrange(20, 0), 0) && near(projrange(20, 90), 0, 1e-6), 'flat and vertical shots land at the launcher');
ok(near(projrange(10, 0, 4.9, 9.8), 10.0), 'horizontal launch from 4.9 m: falls in 1 s, 10 m out');
ok(projrange(20, 30, 5) > projrange(20, 30, 0), 'launching from higher lands farther');
ok(projrange(20, 45, 0, 0) == 0, 'zero gravity does not divide by zero');

//root finding
$d = projrange(20, 30);
$a = projangles(20, $d);
ok(count($a) == 2 && near($a[0], 30, 0.1) && near($a[1], 60, 0.1), 'two roots, 30 and 60: ' . json_encode($a));
ok(count(projangles(20, 400 / 9.8)) == 1, 'single root at the 45 degree maximum');
ok(projangles(20, 41) === array(), 'target beyond max range has no angle');
$a = projangles(20, projrange(20, 25, 6), 6);
ok(count($a) == 2 && near($a[0], 25, 0.1), 'roots with launcher height: ' . json_encode($a));
foreach (projangles(18, 33.0, 3) as $ang) {
	ok(near(projrange(18, $ang, 3), 33.0, 0.2), "root $ang deg lands at 33 m from height 3");
}

//scoring
$v0 = 20; $t = round(projrange(20, 30), 0); $tol = 1.5;
$exact = projangles($v0, $t);
ok(projscore((string) $exact[0], $v0, $t, $tol) === (string) $exact[0], 'low root scores');
ok(projscore((string) $exact[1], $v0, $t, $tol) === (string) $exact[1], 'high root scores');
ok(projscore('45', $v0, $t, $tol) !== '45', 'a miss does not equal the student answer');
ok(projscore('', $v0, $t, $tol) !== '', 'blank does not score');
ok(projscore('wrong', $v0, $t, $tol) !== 'wrong', 'typing the word wrong does not score');
ok(projscore('abc', $v0, $t, $tol) !== 'abc', 'non-numeric does not score');
ok(projscore('-30', $v0, $t, $tol) !== '-30', 'negative angle does not score');
ok(projscore('120', $v0, 0, 5) !== '120', 'angle above 90 does not score even if it would land');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$r30 = projrange(20, 30);
$parts = array(0 => '45', 1 => '30', 2 => '');
ok(projscore($parts, 20, $r30, 0.01, 0, 9.8, 1) === '30', 'array answer with part 1 grades part 1 (30), not part 0 (45)');
ok(projscore($parts, 20, $r30, 0.01, 0, 9.8, 0) !== '30' && projscore($parts, 20, $r30, 0.01, 0, 9.8, 0) !== '45', 'array answer with part 0 grades part 0 (45, a miss)');
ok(projscore($parts, 20, $r30, 0.01) !== '30' && projscore($parts, 20, $r30, 0.01) !== '45', 'array answer with no part is ambiguous: no credit, no guess');
ok(projscore($parts, 20, $r30, 0.01, 0, 9.8, 5) !== '30', 'array answer with a missing part gets no credit');
ok(projscore('30', 20, $r30, 0.01, 0, 9.8, 1) === '30', 'scalar answer still works when part is given');
//edge of the tolerance band
$r = projrange(20, 30);
ok(projscore('30', 20, $r + 0.5, 0.5) === '30', 'exactly on the band edge scores');
ok(projscore('30', 20, $r + 0.6, 0.5) !== '30', 'just outside the band misses');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$html = projsetup('', 3, null, array('v0' => 20, 'target' => 35, 'tol' => 1));
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(projsetup('', 3, 1, array()))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(projsetup('', 3, 0, array()))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok(cfg(projsetup('42.5', 1))['init'] === 42.5, 'saved angle comes back as the restore value');
ok(cfg(projsetup('', 1))['init'] === null, 'no saved angle gives no restore value');
ok(cfg(projsetup('<b>', 1))['init'] === null, 'garbage saved angle is dropped');
ok(cfg(projsetup('500', 1))['init'] === null, 'out of range saved angle is dropped');
ok(cfg(projsetup(array(0 => '10', 1 => '20'), 4, 1))['init'] == 20, 'whole stuanswers array plus part 1 restores part 1 (20), not part 0');
ok(cfg(projsetup(array(0 => '10', 1 => '20'), 4, 1))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(projsetup(array(0 => '10', 1 => '20'), 4))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(projsetup(array(0 => '10'), 4, 3))['init'] === null, 'array missing the requested part restores nothing');
$a = projsetup('', 1); $b = projsetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', projsimjs('{}'))), 'no // comments in the script');
//injection: hostile options and answers must not break out of the script or markup
$bad = projsetup('', 1, null, array('v0' => '</script><script>alert(1)</script>', 'target' => '1;alert(2)', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options are cast, no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
//no answer leaks into the page
$page = projsetup('', 1, null, array('v0' => 20, 'target' => 35, 'tol' => 1));
ok(!preg_match('/"(answer|theta|angle)s?"\s*:/', $page), 'no answer field sent to the browser');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
