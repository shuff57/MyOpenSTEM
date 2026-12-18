<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/circuit.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/circuit.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/circuit.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-9) { return abs($a - $b) <= $eps; }

foreach (array('circuitsetup', 'circuitscore', 'circuitcurrent', 'circuitproblem', 'circuitparse', 'circuitexample') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}
//every function the library defines carries the library prefix, so two libraries cannot collide
$src = file_get_contents(__DIR__ . '/../assessment/libs/circuit.php');
$names = array(); $toks = token_get_all($src);
foreach ($toks as $i => $t) {
	if (is_array($t) && $t[0] === T_FUNCTION) {
		for ($j = $i + 1; $j < count($toks); $j++) { //skip whitespace and a by-reference marker; an anonymous function has "(" next
			if (is_array($toks[$j]) && $toks[$j][0] === T_STRING) { $names[] = $toks[$j][1]; break; }
			if ($toks[$j] === '(') { break; }
		}
	}
}
ok(count($names) > 8 && count(array_filter($names, function ($n) { return strpos($n, 'circuit') !== 0; })) === 0, 'every PHP function is prefixed circuit: ' . implode(' ', $names));

//circuit math, hand-computed
ok(near(circuitcurrent(12, array(10, 20), array()), 0.4), 'series only: 12 V over 30 ohm = 0.4 A');
ok(near(circuitcurrent(12, array(), array(30, 30)), 0.8), 'two 30 ohm in parallel are 15 ohm: 12 V gives 0.8 A');
ok(near(circuitcurrent(9, array(), array(10, 10, 10, 10)), 3.6), 'four 10 ohm in parallel are 2.5 ohm: 9 V gives 3.6 A');
ok(near(circuitcurrent(12, array(10, 22), array(47, 100)), 12 / (32 + 1 / (1 / 47 + 1 / 100))), 'mixed: 32 ohm in series plus the 47 and 100 bank');
ok(near(1 / (1 / 47 + 1 / 100), 4700 / 147), 'the 47 and 100 bank is 4700/147 ohm');
ok(near(circuitcurrent(12, array(10), array(40)), circuitcurrent(12, array(10, 40), array())), 'a single resistor in the bank behaves like series');
ok(circuitcurrent(12, array(), array()) === 0, 'no resistors: 0, not a division by zero');
ok(circuitcurrent(12, array(10, 0), array()) === 0 && circuitcurrent(12, array(), array(-5)) === 0, 'a zero or negative resistor gives 0');
ok(circuitcurrent(0, array(10), array()) === 0 && circuitcurrent(-3, array(10), array()) === 0, 'no battery voltage gives 0');
ok(circuitcurrent(12, 'x', null) === 0, 'non-array groups are treated as empty');
ok(near(circuitcurrent('12', array('10', '22'), array('47')), 12 / 79), 'numeric strings are cast');

//parsing
$R = array(10, 22, 47, 100);
$w = circuitparse('S:10,22|P:47,100', $R);
ok($w === array('S' => array(10.0, 22.0), 'P' => array(47.0, 100.0)), 'parses the documented example');
ok(circuitparse('S:10,22,47,100|P:', $R) === array('S' => array(10.0, 22.0, 47.0, 100.0), 'P' => array()), 'empty P is allowed');
ok(circuitparse('S:|P:10,22,47,100', $R) === array('S' => array(), 'P' => array(10.0, 22.0, 47.0, 100.0)), 'empty S is allowed');
ok(circuitparse('  s : 100 , 10 | p : 22 ,47  ', $R) !== null, 'spaces and lower case are tolerated, order inside a list is free');
ok(circuitparse('P:47,100|S:10,22', $R) !== null, 'P first then S also parses');
ok(circuitparse('S:10,22|P:47,100', null) !== null && circuitparse('S:1|P:2,3', null) !== null, 'without a resistor list only the syntax is checked');
foreach (array('', ' ', 'wrong', 'S:10,22', 'S:10,22|', '|P:47', 'S:10|S:22,47,100', 'P:10|P:22,47,100', 'S:10,22|P:47,100|', 'S:10,,22|P:47,100',
	'S:10,22,|P:47,100', 'S:,10,22|P:47,100', 'S 10,22|P:47,100', 'SP:10,22|P:47,100', 'S:10;22|P:47,100', 'S:10,22|P:47.100.1', 'S:1e1,22|P:47,100', 'S:-10,22|P:47,100',
	'S:+10,22|P:47,100', 'S:.5,22|P:47,100', 'S:10.,22|P:47,100', "S:10,22\n|P:47,100", "S:10,22\t|P:47,100", 'X:10,22|P:47,100', 'S:10,22|Q:47,100', 'S: 1 0,22|P:47,100') as $bad) {
	ok(circuitparse($bad, $R) === null, 'rejects ' . json_encode($bad));
}
ok(circuitparse(str_repeat(' ', 300) . 'S:10,22|P:47,100', $R) !== null, 'leading spaces trimmed (under the length cap once trimmed)');
ok(circuitparse('S:' . str_repeat('1,', 150) . '1|P:', null) === null, 'an overlong string is rejected');
ok(circuitparse(array('S:10'), $R) === null && circuitparse(null, $R) === null, 'non-strings are rejected');
//the multiset has to match exactly
ok(circuitparse('S:10,22,47|P:', $R) === null, 'a dropped resistor is rejected');
ok(circuitparse('S:10,22,47,100,100|P:', $R) === null, 'an extra resistor is rejected');
ok(circuitparse('S:10,22,47|P:101', $R) === null, 'an invented value is rejected');
ok(circuitparse('S:10,10,22,47|P:', $R) === null, 'a duplicated value is rejected');
ok(circuitparse('S:10,22|P:47,47', $R) === null, 'a value used twice is rejected');
ok(circuitparse('S:0,10,22,47,100|P:', $R) === null && circuitparse('S:0|P:10,22,47,100', $R) === null, 'a zero is rejected');
ok(circuitparse('S:10,22|P:47,100', array(10, 22, 47)) === null, 'a resistor list that is not exactly the given one is rejected');
ok(circuitparse('S:10,22|P:47,100', 'x') === null, 'a non-array resistor list gives null');
//repeated values
$Rd = array(10, 10, 22);
ok(circuitparse('S:10|P:10,22', $Rd) !== null && circuitparse('S:10,10|P:22', $Rd) !== null, 'duplicate values can be placed in either group');
ok(circuitparse('S:10,10,10|P:22', $Rd) === null, 'but not used more often than they exist');
ok(circuitparse('S:10.0,22|P:10', $Rd) !== null, '10.0 is the same value as 10');
ok(circuitparse('S:4.7,10|P:22', array(4.7, 10, 22)) !== null, 'decimal resistor values work');

//scoring: any arrangement reaching the target scores
$V = 12; $target = round(circuitcurrent(12, array(10, 22), array(47, 100)), 2); $tol = max(0.01, round(0.02 * $target, 3));
ok($target == 0.19 && $tol == 0.01, "hand check: 12 / (32 + 4700/147) = 0.1876, so target $target, tol $tol");
ok(circuitscore('S:10,22|P:47,100', $V, $R, $target, $tol) === 'S:10,22|P:47,100', 'the hidden wiring scores');
ok(circuitscore('S:22,10|P:100,47', $V, $R, $target, $tol) === 'S:22,10|P:100,47', 'the same wiring in another order scores');
ok(circuitscore(' s: 22 , 10 | p: 100 , 47 ', $V, $R, $target, $tol) === 's: 22 , 10 | p: 100 , 47', 'spaced lower-case input scores (the trimmed answer comes back, so the string compare passes)');
ok(circuitscore('S:100,47|P:10,22', $V, $R, 12 / (147 + 1 / (1 / 10 + 1 / 22)), 0.001) === 'S:100,47|P:10,22', 'the swapped groups score when they are the target');
$got = array();
for ($mask = 0; $mask < 16; $mask++) {
	list($S, $P) = circuitsplit($R, $mask);
	$str = circuitwrite($S, $P);
	$I = circuitcurrent($V, $S, $P);
	$exp = abs($I - $target) <= $tol + 1e-9;
	$sc = circuitscore($str, $V, $R, $target, $tol) === $str;
	if ($sc !== $exp) { ok(false, "mask $mask $str scores $sc, expected $exp"); }
	$got[] = $sc;
}
ok(count(array_filter($got)) >= 1 && count(array_filter($got)) < 16, 'some of the 16 wirings score and some do not: ' . count(array_filter($got)));
ok(circuitscore('S:10,22|P:100,47', $V, $R, $target, $tol) === 'S:10,22|P:100,47', 'several spellings of one wiring all score');
ok(circuitscore('S:10,22,47,100|P:', $V, $R, $target, $tol) !== 'S:10,22,47,100|P:', 'all in series misses this target');
ok(circuitscore('S:|P:10,22,47,100', $V, $R, $target, $tol) !== 'S:|P:10,22,47,100', 'all in parallel misses it');
//a different wiring that reaches the same current also passes: choose it from the resistors
$R2 = array(10, 10, 20, 20);
$t2 = round(circuitcurrent(10, array(10, 20), array(10, 20)), 2);
$s1 = circuitscore('S:10,20|P:10,20', 10, $R2, $t2, 0.01); $s2 = circuitscore('S:10,20|P:20,10', 10, $R2, $t2, 0.01);
ok($s1 === 'S:10,20|P:10,20' && $s2 === 'S:10,20|P:20,10', 'a repeated-value wiring scores in either spelling');
//the tolerance band
$e = circuitcurrent(12, array(10, 22), array(47, 100));
ok(circuitscore('S:10,22|P:47,100', 12, $R, $e + 0.05, 0.05) === 'S:10,22|P:47,100', 'exactly on the band edge scores');
ok(circuitscore('S:10,22|P:47,100', 12, $R, $e + 0.06, 0.05) !== 'S:10,22|P:47,100', 'just outside the band misses');
//junk and guesses
foreach (array('', ' ', 'wrong', 'Wrong', 'S:10,22|P:47', 'S:10,22,47,100,5|P:', 'S:-10,22|P:47,100', 'S:0,22|P:47,100', 'S:10,22|P:47,100|P:1', 'abc', '0.28', '1e400', 'S:10,22|P:47,100;', 'S:10 22|P:47,100') as $j) {
	ok(circuitscore($j, $V, $R, $target, $tol) !== $j, 'scores 0: ' . json_encode($j));
}
ok(circuitscore('S:10,22|P:47,100', $V, 'notanarray', $target, $tol) !== 'S:10,22|P:47,100', 'a broken resistor list scores nothing');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => 'S:10,22|P:47', 1 => 'S:10,22|P:47,100', 2 => '');
ok(circuitscore($parts, $V, $R, $target, $tol, 1) === 'S:10,22|P:47,100', 'array answer with part 1 grades part 1');
ok(circuitscore($parts, $V, $R, $target, $tol, 0) !== 'S:10,22|P:47,100' && circuitscore($parts, $V, $R, $target, $tol, 0) !== 'S:10,22|P:47', 'array answer with part 0 grades part 0 (a bad multiset)');
ok(circuitscore($parts, $V, $R, $target, $tol) !== 'S:10,22|P:47,100', 'array answer with no part is ambiguous: no credit, no guess');
ok(circuitscore($parts, $V, $R, $target, $tol, 9) !== 'S:10,22|P:47,100', 'array answer with a missing part gets no credit');
ok(circuitscore('S:10,22|P:47,100', $V, $R, $target, $tol, 1) === 'S:10,22|P:47,100', 'scalar answer still works when part is given');

//example answer
$ex = circuitexample($V, $R, $target, $tol);
ok($ex !== '' && circuitscore($ex, $V, $R, $target, $tol) === $ex, "circuitexample returns a wiring that scores: $ex");
ok(circuitexample(12, array(10, 22), 99, 0.01) === '', 'circuitexample is empty when nothing reaches the target');

//the problem generator
$seen = array(); $vs = array(); $ns = array(); $total = 0; $badseeds = 0;
foreach (array_merge(range(1, 400), array(0, -5, 999999, 1000000, 2147483646, 2147483647, 2147483648, 4294967296)) as $seed) {
	$p = circuitproblem($seed);
	list($PV, $PR, $PT, $PTol) = $p;
	$n = count($PR);
	$good = in_array($PV, array(6, 9, 12), true) && ($n == 3 || $n == 4);
	foreach ($PR as $r) { $good = $good && in_array($r, array(10, 15, 22, 33, 47, 68, 100), true); }
	$sorted = $PR; sort($sorted);
	$good = $good && $sorted === $PR && count(array_unique($PR)) >= 2;
	$good = $good && near($PT, round($PT, 2)) && $PT >= 0.01 && near($PTol, max(0.01, round(0.02 * $PT, 3)));
	$cnt = circuitcount($PV, $PR, $PT, $PTol);
	$good = $good && $cnt >= 1 && 2 * $cnt <= (1 << $n);
	$good = $good && abs(circuitcurrent($PV, $PR, array()) - $PT) > $PTol + 1e-9;
	$good = $good && circuitexample($PV, $PR, $PT, $PTol) !== '';
	if (!$good) { $badseeds++; ok(false, "seed $seed gives a valid problem: " . json_encode($p)); }
	$seen[json_encode($p)] = 1; $vs[$PV] = 1; $ns[$n] = 1; $total++;
}
ok($badseeds == 0,"$total seeds, including odd ones, all give valid, solvable, non-trivial problems");
ok(count($seen) > 300, 'seeds vary the problem: ' . count($seen) . ' distinct of ' . $total);
ok(count($vs) == 3 && count($ns) == 2, 'all three voltages and both resistor counts occur');
ok(circuitproblem(1234) === circuitproblem(1234), 'the same seed always gives the same problem (the control code runs again to score)');
ok(circuitproblem('1234') === circuitproblem(1234) && circuitproblem(1234.9) === circuitproblem(1234), 'the seed is cast to an integer');
//the rounding rule leaves wrong answers on every problem: the all-series start never reads the target
$bad = 0;
foreach (range(1, 400) as $seed) {
	list($PV, $PR, $PT, $PTol) = circuitproblem($seed * 7);
	if (circuitscore(circuitwrite($PR, array()), $PV, $PR, $PT, $PTol) === circuitwrite($PR, array())) { $bad++; }
}
ok($bad == 0, 'the default all-series wiring never scores');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{[^\n]*\})\);\}\);<\/script>/', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('V' => 12, 'R' => array(10, 22, 47, 100), 'target' => 0.28, 'tol' => 0.01);
$html = circuitsetup('', 3, null, $ops);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(circuitsetup('', 3, 1, $ops))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(circuitsetup('', 3, 0, $ops))['qn'] === 3000, 'part 0 is a part, not "no part"');
ok(cfg($html)['V'] == 12 && cfg($html)['R'] == array(10, 22, 47, 100) && cfg($html)['target'] == 0.28 && cfg($html)['tol'] == 0.01, 'the problem reaches the config');
ok(cfg(circuitsetup('S:10,22|P:47,100', 1, null, $ops))['init'] === 'S:10,22|P:47,100', 'a saved wiring comes back as the restore value');
ok(cfg(circuitsetup('', 1, null, $ops))['init'] === null, 'no saved wiring gives no restore value');
ok(cfg(circuitsetup('<b>', 1, null, $ops))['init'] === null, 'garbage saved wiring is dropped');
ok(cfg(circuitsetup('S:10|P:22', 1, null, $ops))['init'] === null, 'a saved wiring that is not exactly these resistors is dropped');
ok(cfg(circuitsetup('wrong', 1, null, $ops))['init'] === null, 'the word wrong is dropped');
ok(cfg(circuitsetup(array(0 => 'S:10,22|P:47', 1 => 'S:10,22|P:47,100'), 4, 1, $ops))['init'] === 'S:10,22|P:47,100', 'whole stuanswers array plus part 1 restores part 1, not part 0');
ok(cfg(circuitsetup(array(0 => 'S:10,22|P:47', 1 => 'S:10,22|P:47,100'), 4, 1, $ops))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(circuitsetup(array(0 => 'S:10,22|P:47,100'), 4, null, $ops))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(circuitsetup(array(0 => 'S:10,22|P:47,100'), 4, 3, $ops))['init'] === null, 'array missing the requested part restores nothing');
$a = circuitsetup('', 1, null, $ops); $b = circuitsetup('', 1, null, $ops);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(substr_count($html, 'data-role="res"') === 4, 'one button per resistor');
ok(preg_match('/data-i="0".*data-i="1".*data-i="2".*data-i="3"/s', $html) === 1, 'buttons are indexed in order');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', circuitjs('{}'))), 'no // comments in the script');
ok(strpos($html, 'aria-live="polite"') !== false && strpos($html, 'aria-pressed') !== false && strpos($html, 'class="sr-only"') !== false && strpos($html, 'aria-hidden="true"') !== false, 'sr-only description, live status, pressed state, hidden drawing');
ok(preg_match('/<button type="button"/', $html) === 1, 'resistors are real buttons');
ok(strpos($html, '12 volts') !== false && strpos($html, '0.28 amps') !== false && strpos($html, '10, 22, 47, 100') !== false, 'the screen reader description states the problem');
//one resistor, odd inputs
$one = circuitsetup('', 1, null, array('V' => 5, 'R' => array(33)));
ok(substr_count($one, 'data-role="res"') === 1, 'a single resistor works');
$dflt = circuitsetup('', 1);
ok(substr_count($dflt, 'data-role="res"') === 3 && cfg($dflt)['V'] == 9, 'no options gives a default problem');
ok(substr_count(circuitsetup('', 1, null, array('R' => array(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12))), 'data-role="res"') === 8, 'at most 8 resistors');
ok(substr_count(circuitsetup('', 1, null, array('R' => array(10, 0, -3, 'x', 22))), 'data-role="res"') === 2, 'zero, negative and junk resistor values are dropped');
//injection: hostile options and answers must not break out of the script or markup
$badh = circuitsetup('', 1, null, array('V' => '</script><script>alert(1)</script>', 'R' => array('</script>', 10, '1;alert(2)'), 'target' => '1;alert(2)', 'tol' => '<b>', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($badh, '</script><script>alert') === false, 'numeric options are cast, no script injection');
ok(strpos($badh, '<img src=x') === false, 'title is escaped');
$bads = circuitsetup('S:10"></script><script>alert(4)</script>', 1, null, $ops);
ok(strpos($bads, 'alert(4)') === false, 'a hostile saved answer is not echoed');
$badp = circuitsetup(array('x' => "\"><script>alert(5)</script>"), 1, 'x', $ops);
ok(strpos($badp, 'alert(5)') === false, 'a hostile multipart answer is not echoed');
//no answer leaks into the page
$page = circuitsetup('', 1, null, $ops);
ok(array_keys(cfg($page)) === array('id', 'qn', 'V', 'R', 'target', 'tol', 'init'), 'the config sent to the browser holds only the problem: ' . implode(',', array_keys(cfg($page))));
ok(strpos($page, 'circuitscore') === false && strpos($page, 'circuitexample') === false && strpos($page, 'circuitcount') === false, 'no grading call or worked answer in the markup');
//no wiring that scores is spelled out anywhere in the page, whatever the problem
$leak = false;
foreach (array(1, 2, 3, 4, 5, 6, 7, 8) as $seed) {
	list($PV, $PR, $PT, $PTol) = circuitproblem($seed * 131);
	$pg = circuitsetup('', 1, null, array('V' => $PV, 'R' => $PR, 'target' => $PT, 'tol' => $PTol));
	for ($mask = 0; $mask < (1 << count($PR)); $mask++) {
		list($S, $P) = circuitsplit($PR, $mask);
		if (abs(circuitcurrent($PV, $S, $P) - $PT) <= $PTol + 1e-9 && strpos($pg, circuitwrite($S, $P)) !== false) { $leak = true; }
	}
}
ok(!$leak, 'no passing wiring appears in the page text (the format example uses placeholders, not resistor values)');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
