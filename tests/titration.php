<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/titration.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/titration.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/titration.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-6) { return abs($a - $b) <= $eps; }

foreach (array('titrationsetup', 'titrationscore', 'titrationph', 'titrationeq') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}

//every function the library declares starts with the library name (two libraries loaded together must not clash)
$bad = array();
foreach (get_defined_functions()['user'] as $f) {
	$r = new ReflectionFunction($f);
	if ($r->getFileName() === realpath(__DIR__ . '/../assessment/libs/titration.php') && strpos($f, 'titration') !== 0) { $bad[] = $f; }
}
ok($bad === array(), 'every function in the library is prefixed titration' . ($bad ? ': ' . implode(',', $bad) : ''));

//equivalence volume, hand-computed
ok(near(titrationeq(0.1, 25, 0.1), 25.0), '25 mL of 0.1 M HCl needs 25 mL of 0.1 M NaOH');
ok(near(titrationeq(0.2, 30, 0.1), 60.0), '0.2 M x 30 mL / 0.1 M = 60 mL');
ok(near(titrationeq(0.05, 25, 0.1), 12.5), '0.05 M x 25 mL / 0.1 M = 12.5 mL');
ok(near(titrationeq(0.1, 30, 0.2), 15.0), '0.1 M x 30 mL / 0.2 M = 15 mL');
ok(titrationeq(0.1, 25, 0) === null, 'a base of zero concentration has no equivalence volume');

//pH, hand-computed: 25.00 mL of 0.100 M HCl titrated with 0.100 M NaOH
//excess H+ at 24.90 mL = 0.010 mmol in 49.90 mL = 2.004e-4 M, pH 3.70; at 25.10 mL the excess OH- gives pOH 3.70, pH 10.30.
//(the textbook 4.30 and 9.70 are the points 0.1 percent short of and past equivalence: 24.975 and 25.025 mL.)
foreach (array(array(0, 1.00), array(24.90, 3.70), array(24.975, 4.30), array(25.00, 7.00), array(25.025, 9.70), array(25.10, 10.30), array(50.00, 12.52)) as $c) {
	ok(near(titrationph(0.1, 25, 0.1, $c[0]), $c[1], 0.006), "pH at Vb=" . $c[0] . ' is ' . sprintf('%.4f', titrationph(0.1, 25, 0.1, $c[0])) . ', expected about ' . $c[1]);
}
ok(near(titrationph(0.1, 25, 0.1, 25), 7.0, 1e-9), 'pH at equivalence is exactly 7 (water autoionization, not 0/0)');
ok(near(titrationph(0.1, 25, 0.1, 0), 1.0, 1e-9), 'pH of 0.1 M HCl is 1');
ok(near(titrationph(0.1, 25, 0.1, 24.90), -log10(0.01 / 49.9), 1e-6) , 'pH at 24.90 mL = -log10(0.010 mmol / 49.90 mL)');
ok(near(titrationph(0.1, 25, 0.1, 50), 14 + log10(2.5 / 75), 1e-6), 'pH at 50 mL = 14 + log10([OH-]) with [OH-] = 2.5 mmol / 75 mL');
//the water term matters only near equivalence: far from it the answer is the plain stoichiometric value
ok(near(titrationph(0.1, 25, 0.1, 10), -log10(1.5 / 35), 1e-6), 'pH at 10 mL = -log10(1.5 mmol / 35 mL)');
//a very dilute acid (1e-8 M HCl) is just above 7 because of water, not 8
ok(titrationph(1e-8, 25, 0.1, 0) > 6.9 && titrationph(1e-8, 25, 0.1, 0) < 7.0, '1e-8 M HCl has pH just below 7 (water autoionization)');
//monotonic increasing in Vb
$mono = true; $prev = -1;
for ($i = 0; $i <= 1200; $i++) { $p = titrationph(0.1, 25, 0.1, $i * 0.05); if ($p < $prev - 1e-12) { $mono = false; } $prev = $p; }
ok($mono, 'pH rises with every added 0.05 mL of base');
ok(near(titrationph(0.1, 0, 0.1, 0), 7.0), 'no liquid at all returns 7, not a division by zero');
//(json_encode writes 60.0 as 60, so a decoded whole number is an int)
//the axis is fixed 0 to 14: every problem the sample question can draw stays inside it at both ends of the burette
$worstLo = 14; $worstHi = 0; $combos = 0;
foreach (array(0.05, 0.10, 0.20) as $ca) { foreach (array(20, 25, 30) as $va) { foreach (array(0.05, 0.10, 0.20) as $cb) {
	$combos++;
	foreach (array(0, 60) as $vb) {
		$p = titrationph($ca, $va, $cb, $vb);
		$worstLo = min($worstLo, $p); $worstHi = max($worstHi, $p);
		if (!($p > 0 && $p < 14)) { ok(false, "pH inside the 0 to 14 axis for ca=$ca va=$va cb=$cb vb=$vb (got $p)"); }
	}
} } }
ok($combos === 27 && $worstLo > 0.5 && $worstHi < 13.5, "all 27 problems stay inside the 0 to 14 axis at 0 and 60 mL (range " . sprintf('%.2f to %.2f', $worstLo, $worstHi) . ')');

//scoring
$ca = 0.1; $va = 25; $cb = 0.1; $tol = 0.1;
ok(titrationscore('25', $ca, $va, $cb, $tol) === '25', 'the exact equivalence volume scores');
ok(titrationscore('25.00', $ca, $va, $cb, $tol) === '25.00', 'the same volume written with decimals scores');
ok(titrationscore('24.95', $ca, $va, $cb, $tol) === '24.95' && titrationscore('25.05', $ca, $va, $cb, $tol) === '25.05', 'one slider step either side scores');
ok(titrationscore('24.9', $ca, $va, $cb, $tol) === '24.9' && titrationscore('25.1', $ca, $va, $cb, $tol) === '25.1', 'exactly on the band edge scores (float noise tolerated)');
ok(titrationscore('24.85', $ca, $va, $cb, $tol) !== '24.85' && titrationscore('25.15', $ca, $va, $cb, $tol) !== '25.15', 'just outside the band misses');
ok(titrationscore('20', $ca, $va, $cb, $tol) !== '20', 'a clearly wrong volume does not equal the student answer');
ok(titrationscore('', $ca, $va, $cb, $tol) !== '', 'blank does not score');
ok(titrationscore('wrong', $ca, $va, $cb, $tol) !== 'wrong', 'typing the word wrong does not score');
ok(titrationscore('abc', $ca, $va, $cb, $tol) !== 'abc', 'non-numeric does not score');
ok(titrationscore('-25', $ca, $va, $cb, $tol) !== '-25', 'negative volume does not score');
ok(titrationscore('25 mL', $ca, $va, $cb, $tol) !== '25 mL', 'a number with units is not a plain number and does not score');
ok(titrationscore('1e400', $ca, $va, $cb, $tol) !== '1e400' && titrationscore('NaN', $ca, $va, $cb, $tol) !== 'NaN', 'overflow and NaN do not score');
//above the burette: Veq = 64 mL is above vmax 60, and the exact value still must not score
ok(titrationscore('64', 0.2, 32, 0.1, $tol) !== '64' && titrationscore('60', 0.2, 32, 0.1, $tol) !== '60', 'a volume above the maximum never scores, even if it equals the equivalence volume');
ok(titrationscore('60.05', 0.1, 60, 0.1, $tol, 60) !== '60.05', 'one step above the maximum is out of range');
ok(titrationscore('60', 0.1, 60, 0.1, $tol, 60) === '60', 'the maximum itself is in range');
ok(titrationscore('25', $ca, $va, 0, $tol) !== '25', 'no base concentration: no equivalence, no credit');
//the tolerance never drops below 0.1 mL, so a 0.05 mL slider step can always score
ok(titrationscore('24.95', $ca, $va, $cb, 0.0) === '24.95', 'a tolerance of 0 is raised to 0.1');
ok(titrationscore('25.05', $ca, $va, $cb, 0.01) === '25.05', 'a tolerance of 0.01 is raised to 0.1');
ok(titrationscore('25.5', $ca, $va, $cb, 1.0) === '25.5' && titrationscore('26.1', $ca, $va, $cb, 1.0) !== '26.1', 'a larger tolerance is honored');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => '10', 1 => '25', 2 => '');
ok(titrationscore($parts, $ca, $va, $cb, $tol, 60, 1) === '25', 'array answer with part 1 grades part 1 (25), not part 0 (10)');
ok(titrationscore($parts, $ca, $va, $cb, $tol, 60, 0) !== '25' && titrationscore($parts, $ca, $va, $cb, $tol, 60, 0) !== '10', 'array answer with part 0 grades part 0 (10, a miss)');
ok(titrationscore($parts, $ca, $va, $cb, $tol) !== '25' && titrationscore($parts, $ca, $va, $cb, $tol) !== '10', 'array answer with no part is ambiguous: no credit, no guess');
ok(titrationscore($parts, $ca, $va, $cb, $tol, 60, 5) !== '25', 'array answer with a missing part gets no credit');
ok(titrationscore('25', $ca, $va, $cb, $tol, 60, 1) === '25', 'scalar answer still works when part is given');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('ca' => 0.1, 'va' => 25, 'cb' => 0.1, 'tol' => 0.1, 'vmax' => 60);
$html = titrationsetup('', 3, null, $ops);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(titrationsetup('', 3, 1, array()))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(titrationsetup('', 3, 0, array()))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok(cfg(titrationsetup('24.95', 1, null, $ops))['init'] === 24.95, 'saved volume comes back as the restore value');
ok(cfg(titrationsetup('0', 1, null, $ops))['init'] === 0, 'a saved 0 is a real value, not "nothing saved"');
ok(cfg(titrationsetup('', 1, null, $ops))['init'] === null, 'no saved volume gives no restore value');
ok(cfg(titrationsetup('<b>', 1, null, $ops))['init'] === null, 'garbage saved volume is dropped');
ok(cfg(titrationsetup('500', 1, null, $ops))['init'] === null, 'a saved volume above the maximum is dropped');
ok(cfg(titrationsetup('60.05', 1, null, $ops))['init'] === null && cfg(titrationsetup('60', 1, null, $ops))['init'] === 60, 'the restore limit is the maximum volume exactly');
ok(cfg(titrationsetup('-3', 1, null, $ops))['init'] === null, 'a negative saved volume is dropped');
ok(cfg(titrationsetup(array(0 => '10', 1 => '20'), 4, 1, $ops))['init'] == 20, 'whole stuanswers array plus part 1 restores part 1 (20), not part 0');
ok(cfg(titrationsetup(array(0 => '10', 1 => '20'), 4, 1, $ops))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(titrationsetup(array(0 => '10', 1 => '20'), 4, null, $ops))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(titrationsetup(array(0 => '10'), 4, 3, $ops))['init'] === null, 'array missing the requested part restores nothing');
$c = cfg($html);
ok($c['vmax'] == 60 && $c['step'] == 0.05 && $c['tol'] == 0.1 && $c['ca'] == 0.1 && $c['va'] == 25 && $c['cb'] == 0.1, 'config carries the givens only: ' . json_encode($c));
ok(cfg(titrationsetup('', 1, null, array('tol' => 0.01)))['tol'] === 0.1, 'the sim never shows a tolerance below 0.1 either');
ok(preg_match('/<input type="range"[^>]* min="0" max="60" step="0.05"/', $html) === 1, 'slider runs 0 to 60 mL in 0.05 steps');
ok(preg_match('/<label for="titvol_(\w+)">/', $html, $m) && strpos($html, 'id="titvol_' . $m[1] . '"') !== false, 'the slider has a label that points at it');
ok(strpos($html, 'class="sr-only"') !== false && strpos($html, 'aria-hidden="true"') !== false && strpos($html, 'aria-live="polite"') !== false, 'screen reader description, hidden drawing and a live status region');
ok(strpos($html, '25 milliliters of 0.1 molar hydrochloric acid') !== false && strpos($html, 'to within 0.1 milliliters') !== false, 'the description states the givens and the tolerance');
$a = titrationsetup('', 1); $b = titrationsetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', titrationsimjs('{}'))), 'no // comments in the script');
ok(strpos(titrationsimjs('{}'), 'data-ready') !== false, 'guards against double init');
//the box is written with 2 decimals at most and fires input and change; restoring fires nothing
$js = titrationsimjs('{}');
ok(strpos($js, 'Math.round(v*100)/100') !== false && strpos($js, 'fire(box,"input")') !== false && strpos($js, 'fire(box,"change")') !== false, 'the script writes a 2-decimal volume and fires input and change');
ok(strpos($js, 'setVol(start===null?0:start,false)') !== false, 'restore goes through setVol with write=false (no events), defaulting to 0');
//injection: hostile options and answers must not break out of the script or markup
$bad = titrationsetup('', 1, null, array('ca' => '</script><script>alert(1)</script>', 'va' => '1;alert(2)', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options are cast, no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
$bad2 = titrationsetup('"><script>alert(4)</script>', 1, null, $ops);
ok(strpos($bad2, '<script>alert(4)') === false && cfg($bad2)['init'] === null, 'a hostile saved answer is dropped');
//no answer leaks into the page
$page = titrationsetup('', 1, null, $ops);
ok(!preg_match('/"(answer|eq|veq|equivalence|volume_eq)"\s*:/i', $page), 'no answer field sent to the browser');
ok(strpos($page, 'titrationscore') === false && strpos($page, 'titrationeq') === false, 'no grading call in the page');
$keys = array_keys(cfg($page)); sort($keys);
ok($keys === array('ca', 'cb', 'id', 'init', 'qn', 'step', 'tol', 'va', 'vmax'), 'the config holds exactly the givens, no key that could carry the answer: ' . implode(',', $keys));

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
