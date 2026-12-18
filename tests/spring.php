<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/spring.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/spring.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/spring.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
function near($a, $b, $eps = 1e-9) { return abs($a - $b) <= $eps; }

foreach (array('springsetup', 'springscore', 'springstretch', 'springmass', 'springmassrange', 'springbreakdown') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
	ok(function_exists($f), "$f is defined");
}
//every function the library defines carries the library prefix (two libraries loaded together must not collide)
$libfile = realpath(__DIR__ . '/../assessment/libs/spring.php');
$all = array_values(array_filter(get_defined_functions()['user'], function ($f) use ($libfile) { return (new ReflectionFunction($f))->getFileName() === $libfile; }));
$mine = array_values(array_filter($all, function ($f) { return strpos($f, 'spring') === 0; }));
ok(count($all) >= 9 && count($mine) === count($all), 'all ' . count($all) . ' functions the library defines are spring-prefixed: ' . implode(',', $all));

//physics, hand-computed: x = m*g/k with m in kg, shown in cm
ok(near(springstretch(200, 20, 9.8), 9.8), '200 g on k=20: 0.2*9.8/20 = 0.098 m = 9.8 cm');
ok(near(springstretch(500, 50, 9.8), 9.8), '500 g on k=50: 0.5*9.8/50 = 0.098 m = 9.8 cm');
ok(near(springstretch(1000, 10, 9.8), 98), '1000 g on k=10: 98 cm (the worst case for the canvas)');
ok(near(springstretch(0, 10, 9.8), 0), '0 g stretches nothing');
ok(near(springstretch(1000, 50, 9.8), 19.6), '1000 g on k=50: 19.6 cm');
ok(near(springstretch(50, 10, 9.8), 4.9) && near(springstretch(50, 25, 9.8), 1.96) && near(springstretch(50, 50, 9.8), 0.98), 'one 50 g step: 4.9 cm at k=10, 1.96 at k=25, 0.98 at k=50');
ok(near(springstretch(100, 20), springstretch(100, 20, 9.8)), 'g defaults to 9.8');
ok(near(springstretch(100, 20, 1.62), 0.1 * 1.62 / 20 * 100), 'another g (1.62) is used');
ok(springstretch(100, 0) == 0 && springstretch(100, -5) == 0 && springstretch(100, 20, 0) == 0, 'k or g of zero or less does not divide by zero');
ok(near(springmass(9.8, 20, 9.8), 200), 'springmass inverts springstretch: 9.8 cm on k=20 is 200 g');
ok(near(springmass(springstretch(350, 40), 40), 350), 'round trip 350 g');
$band = springmassrange(9.8, 0.2, 20, 9.8);
ok(near($band[0], 195.9, 0.05) && near($band[1], 204.1, 0.05), 'band for 9.8 +/- 0.2 cm at k=20 is 195.9 to 204.1 g: ' . json_encode($band));
$band = springmassrange(0.5, 1, 20, 9.8);
ok($band[0] == 0, 'the band is limited below by 0 g');
$band = springmassrange(98, 5, 10, 9.8);
ok($band[1] == 1000, 'the band is limited above by the 1000 g cap');
ok(springbreakdown(350) === '200 g + 100 g + 50 g', 'breakdown of 350: ' . springbreakdown(350));
ok(springbreakdown(1000) === '200 g + 200 g + 200 g + 200 g + 200 g', 'breakdown of 1000: five 200 g');
ok(springbreakdown(0) === '0 g', 'breakdown of 0');
ok(springbreakdown(123.4) === '100 g + 23.4 g extra', 'breakdown of 123.4 keeps the remainder as extra mass: ' . springbreakdown(123.4));
ok(springbreakdown(50) === '50 g' && springbreakdown(150) === '100 g + 50 g' && springbreakdown(49) === '49 g extra', 'small totals');

//parsing: only a plain number from 0 to 1000 is a total
ok(springparse('350') === 350.0 && springparse(' 350 ') === 350.0 && springparse('123.4') === 123.4, 'plain numbers parse');
ok(springparse('0') === 0.0 && springparse('1000') === 1000.0 && springparse('1e3') === 1000.0 && springparse('.5') === 0.5, 'edges and exponent form parse');
foreach (array('', 'abc', '350abc', 'abc350', '-1', '-0.1', '1000.1', '1001', '1e400', '-1e400', 'INF', 'NAN', '0x15E', '3 50', '350;', '1e', '--5', '.', '5,5') as $bad) {
	ok(springparse($bad) === null, "'$bad' is not a total");
}
ok(springparse(array('350')) === null && springparse(null) === null, 'non-string input is not a total');

//scoring. Every rejection test below uses an answer that WOULD pass if the check were missing.
$k = 20; $g = 9.8; $tol = 0.2;
$target = round(springstretch(350, $k, $g), 1);   //17.15 -> 17.2
ok(near($target, 17.2), "target for a hidden 350 g at k=20 is $target");
ok(springscore('350', $k, $target, $tol, $g) === '350', 'the hidden total scores');
ok(springscore('350.0', $k, $target, $tol, $g) === '350.0', 'the same total typed as 350.0 scores');
ok(springscore(' 350 ', $k, $target, $tol, $g) === '350', 'surrounding spaces are trimmed');
ok(springscore('351.5', $k, $target, $tol, $g) === '351.5', 'a non-multiple of 50 inside the band scores');
ok(springscore('348.3', $k, $target, $tol, $g) === '348.3', 'a non-multiple below it, inside the band, scores');
ok(springscore('300', $k, $target, $tol, $g) !== '300' && springscore('400', $k, $target, $tol, $g) !== '400', 'a step either side misses');
ok(springscore('0', $k, $target, $tol, $g) !== '0', 'the default 0 g does not already score');
//edge of the band, by outcome (x is 17.2 +/- 0.2 -> masses 340.8 to 359.2 g... computed from the stretch)
$edge = springmass($target + $tol, $k, $g);
ok(springscore((string) round($edge - 0.01, 3), $k, $target, $tol, $g) === (string) round($edge - 0.01, 3), 'just inside the top of the band scores');
ok(springscore((string) round($edge + 0.1, 3), $k, $target, $tol, $g) !== (string) round($edge + 0.1, 3), 'just above the band misses');
//every rejection: make sure the bad answer is one that would score if it were parsed loosely
$m350 = 350;
ok(near(springstretch(floatval('350abc'), $k, $g), $target, $tol), 'precondition: floatval("350abc") would hit the target');
ok(springscore('350abc', $k, $target, $tol, $g) !== '350abc', 'text after the number does not score');
ok(near(springstretch(floatval('350;'), $k, $g), $target, $tol) && springscore('350;', $k, $target, $tol, $g) !== '350;', 'a trailing semicolon does not score (it would parse as 350)');
ok(near(springstretch(floatval(''), $k, $g), 0) && springscore('', $k, 0, $tol, $g) !== '', 'blank does not score even when a target of 0 cm would accept 0 g');
ok(springscore('0', $k, 0, $tol, $g) === '0', 'while a typed 0 does score a target of 0 (blank and 0 are different)');
ok(springscore('wrong', $k, 0, $tol, $g) !== 'wrong', 'typing the word wrong does not score');
//negative: a negative target is where a negative mass would otherwise pass
$negtarget = springstretch(-100, $k, $g);
ok(abs(springstretch(floatval('-100'), $k, $g) - $negtarget) <= $tol, 'precondition: -100 g would hit a target of ' . $negtarget . ' cm if negatives were allowed');
ok(springscore('-100', $k, $negtarget, $tol, $g) !== '-100', 'a negative mass does not score even when it would hit a negative target');
//above the cap: a target out past 1000 g is where an over-cap mass would otherwise pass
$bigtarget = springstretch(1100, 10, $g);
ok(abs(springstretch(floatval('1100'), 10, $g) - $bigtarget) <= $tol && $bigtarget > springstretch(1000, 10, $g), 'precondition: 1100 g would hit a target of ' . $bigtarget . ' cm if the cap were not enforced');
ok(springscore('1100', 10, $bigtarget, $tol, $g) !== '1100', 'a total above 1000 g does not score even when it would hit the target');
ok(springscore('1000', 10, springstretch(1000, 10, $g), $tol, $g) === '1000', 'exactly 1000 g (the cap) can score');
ok(springscore('NAN', $k, $target, 1e308, $g) !== 'NAN' && springscore('INF', $k, $target, 1e308, $g) !== 'INF', 'NAN and INF do not score');
ok(springscore('350', 0, 0, $tol, $g) !== '350' && springscore('350', $k, $target, $tol, 0) !== '350', 'a broken k or g in the question never scores');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => '100', 1 => '350', 2 => '');
ok(springscore($parts, $k, $target, $tol, $g, 1) === '350', 'array answer with part 1 grades part 1 (350), not part 0 (100)');
ok(springscore($parts, $k, $target, $tol, $g, 0) === 'wrong100', 'array answer with part 0 grades part 0 (100, a miss)');
ok(springscore($parts, $k, $target, $tol, $g) !== '350' && springscore($parts, $k, $target, $tol, $g) !== '100', 'array answer with no part is ambiguous: no credit, no guess');
ok(springscore($parts, $k, $target, $tol, $g, 5) !== '350', 'array answer with a missing part gets no credit');
ok(springscore('350', $k, $target, $tol, $g, 1) === '350', 'scalar answer still works when part is given');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('k' => 20, 'target' => 17.2, 'tol' => 0.2);
$html = springsetup('', 3, null, $ops);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(springsetup('', 3, 1, array()))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(springsetup('', 3, 0, array()))['qn'] === 3000, 'part 0 is a part, not "no part"');
$c = cfg($html);
ok($c['k'] == 20 && $c['g'] === 9.8 && $c['target'] === 17.2 && $c['tol'] === 0.2 && $c['cap'] === 1000, 'the problem reaches the browser as given: ' . json_encode($c));
ok(cfg(springsetup('350', 1))['init'] == 350, 'saved total comes back as the restore value');
ok(cfg(springsetup('123.4', 1))['init'] === 123.4, 'saved non-multiple comes back');
ok(cfg(springsetup('0', 1))['init'] !== null && cfg(springsetup('0', 1))['init'] == 0, 'a saved 0 is a restore value, not "none"');
ok(cfg(springsetup('', 1))['init'] === null, 'no saved total gives no restore value');
foreach (array('<b>', '350abc', '-5', '1200', 'wrong', 'INF') as $bad) {
	ok(cfg(springsetup($bad, 1))['init'] === null, "garbage saved answer '$bad' is dropped");
}
ok(cfg(springsetup(array(0 => '100', 1 => '200'), 4, 1))['init'] == 200, 'whole stuanswers array plus part 1 restores part 1 (200), not part 0');
ok(cfg(springsetup(array(0 => '100', 1 => '200'), 4, 1))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(springsetup(array(0 => '100', 1 => '200'), 4))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(springsetup(array(0 => '100'), 4, 3))['init'] === null, 'array missing the requested part restores nothing');
$a = springsetup('', 1); $b = springsetup('', 1);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(substr_count($html, 'data-add="') === 3 && strpos($html, 'data-add="50"') !== false && strpos($html, 'data-add="100"') !== false && strpos($html, 'data-add="200"') !== false, 'three token buttons: 50, 100 and 200 g');
ok(strpos($html, 'data-role="undo"') !== false && strpos($html, 'data-role="clear"') !== false, 'Remove last and Clear buttons');
ok(strpos($html, 'role="status"') !== false && strpos($html, 'aria-live="polite"') !== false, 'results are announced through an aria-live status');
ok(strpos($html, 'class="sr-only"') !== false && strpos($html, 'aria-hidden="true"') !== false, 'screen-reader description, drawing hidden from assistive tech');
ok(strpos($html, 'target line is at a stretch of 17.2 centimeters') !== false, 'the description carries the problem');
ok(strpos($html, 'prefers-reduced-motion') !== false, 'reduced motion is honored');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', springsimjs('{}'))), 'no // comments in the script');
//injection: hostile options and answers must not break out of the script or markup
$bad = springsetup('</script><script>alert(0)</script>', 1, null, array('k' => '</script><script>alert(1)</script>', 'target' => '1;alert(2)', 'title' => '"><img src=x onerror=alert(3)>'));
ok(strpos($bad, '</script><script>alert') === false, 'numeric options and the saved answer are cast, no script injection');
ok(strpos($bad, '<img src=x') === false, 'title is escaped');
//no answer leaks into the page
$page = springsetup('', 1, null, $ops);
ok(!preg_match('/"(answer|mass|hidden|total|grams|tokens)s?"\s*:/', $page), 'no answer field sent to the browser');
ok(strpos($page, 'springscore') === false && strpos($page, 'showanswer') === false && strpos($page, 'springbreakdown') === false, 'no grading call or worked answer in the page');

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
