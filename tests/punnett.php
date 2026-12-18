<?php
if (PHP_SAPI !== 'cli') exit(2);
//Tests for assessment/libs/punnett.php. Run from the repo root:
//  podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/punnett.php
if (!function_exists('_')) { function _($s) { return $s; } }
$allowedmacros = array();
require __DIR__ . '/../assessment/libs/punnett.php';

$fail = 0; $count = 0;
function ok($cond, $msg) { global $fail, $count; $count++; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

foreach (array('punnettsetup', 'punnettscore', 'punnettparse', 'punnettquarters', 'punnettpercent', 'punnettgeno', 'punnettcrosses', 'punnettreachable', 'punnetttrait') as $f) {
	ok(in_array($f, $allowedmacros), "$f registered as a question macro");
}
//every function the library declares carries the prefix (two libraries loaded together must not collide)
$libfile = realpath(__DIR__ . '/../assessment/libs/punnett.php');
$declared = array_values(array_filter(get_defined_functions()['user'], function ($f) use ($libfile) { return (new ReflectionFunction($f))->getFileName() === $libfile; }));
ok(count($declared) > 8 && count(array_filter($declared, function ($f) { return strpos($f, 'punnett') !== 0; })) === 0, 'every PHP function the library declares is prefixed punnett: ' . count($declared) . ' functions');

//genetics, hand-computed. Argument = number of recessive alleles in the parent: 0 TT, 1 Tt, 2 tt
//TT x TT: 4 TT -> 100% dominant. Tt x Tt: 1 TT, 2 Tt, 1 tt -> 75% dominant. Tt x tt: 2 Tt, 2 tt -> 50%. tt x tt: 100% recessive.
$table = array(
	array(0, 0, 4, 0), array(0, 1, 4, 0), array(0, 2, 4, 0),
	array(1, 0, 4, 0), array(1, 1, 3, 1), array(1, 2, 2, 2),
	array(2, 0, 4, 0), array(2, 1, 2, 2), array(2, 2, 0, 4),
);
foreach ($table as $r) {
	ok(punnettquarters($r[0], $r[1], 'dominant') === $r[2] && punnettquarters($r[0], $r[1], 'recessive') === $r[3],
		"parents with {$r[0]} and {$r[1]} recessive alleles: {$r[2]} dominant and {$r[3]} recessive squares of 4");
}
ok(punnettpercent(1, 1, 'dominant') === 75 && punnettpercent(1, 1, 'recessive') === 25, 'Tt x Tt is 75 percent dominant, 25 percent recessive, as integers');
ok(punnettpercent(2, 2, 'dominant') === 0 && punnettpercent(0, 2, 'recessive') === 0, 'no recessive alleles anywhere means 0 percent recessive');
ok(punnettquarters(3, 0, 'dominant') === null && punnettquarters(-1, 0, 'dominant') === null && punnettquarters(0.5, 0, 'dominant') === null && punnettquarters(0, 0, 'purple') === null && punnettquarters('a', 0, 'dominant') === null, 'bad indexes and phenotypes give null');
ok(punnettpercent(1, 1, 'DOMINANT') === 75 && punnettpercent(1, 1, ' recessive ') === 25, 'phenotype name ignores case and spaces');

//reachability: this is the point of the sim
ok(punnettreachable('dominant') === array(0, 50, 75, 100), 'dominant can only be 0, 50, 75, 100: ' . json_encode(punnettreachable('dominant')));
ok(punnettreachable('recessive') === array(0, 25, 50, 100), 'recessive can only be 0, 25, 50, 100: ' . json_encode(punnettreachable('recessive')));
ok(punnettcrosses('T', 'dominant', 25) === array(), '25 percent dominant is impossible: no cross');
ok(punnettcrosses('T', 'recessive', 75) === array(), '75 percent recessive is impossible: no cross');
ok(punnettcrosses('T', 'dominant', 75) === array('Tt x Tt'), '75 percent dominant has exactly one cross');
ok(punnettcrosses('T', 'dominant', 100) === array('TT x TT', 'TT x Tt', 'TT x tt'), '100 percent dominant: TT with anything: ' . json_encode(punnettcrosses('T', 'dominant', 100)));
ok(punnettcrosses('R', 'recessive', 50) === array('Rr x rr'), '50 percent recessive: Rr x rr');
ok(punnettcrosses('R', 'dominant', 50) === array('Rr x rr'), '50 percent dominant: Rr x rr (same cross, other phenotype)');
ok(punnettcrosses('R', 'recessive', 0) === array('RR x RR', 'RR x Rr', 'RR x rr'), '0 percent recessive: same crosses as 100 percent dominant');
ok(punnettcrosses('R', 'recessive', 100) === array('rr x rr'), '100 percent recessive: only rr x rr');
ok(punnettcrosses('R', 'recessive', 25) === array('Rr x Rr'), '25 percent recessive: only Rr x Rr');
ok(punnettcrosses('X', 'dominant', 50) === array() && punnettcrosses('', 'dominant', 50) === array() && punnettcrosses('T', 'dominant', 'abc') === array(), 'bad letter or target gives no crosses');
ok(punnettgeno(0, 'T') === 'TT' && punnettgeno(1, 'T') === 'Tt' && punnettgeno(2, 'T') === 'tt' && punnettgeno(1, 'b') === 'Bb', 'genotype names, letter in either case');
ok(punnettgeno(3, 'T') === '' && punnettgeno(1, 'X') === '' && punnettgeno(1, 'TT') === '' && punnettgeno('x', 'T') === '', 'bad index or letter gives an empty genotype');
$seenLetters = array();
foreach (range(0, 5) as $k) { $t = punnetttrait($k); $seenLetters[$t[3]] = 1; ok(count($t) === 4 && $t[3] !== 'X' && strlen($t[3]) === 1 && $t[1] !== $t[2], "trait $k: {$t[0]} {$t[1]}/{$t[2]} letter {$t[3]}"); }
ok(count($seenLetters) === 6 && punnetttrait(6) === punnetttrait(0) && punnetttrait(-1) === punnetttrait(5), 'six distinct letters, index wraps in both directions');

//parsing the answer box: letters are case sensitive, spaces optional, x or X, either order
ok(punnettparse('Tt x tt', 'T') === array(1, 2), 'Tt x tt parses');
ok(punnettparse('TtXtt', 'T') === array(1, 2) && punnettparse('Tt X tt', 'T') === array(1, 2) && punnettparse('  Tt   x   tt  ', 'T') === array(1, 2), 'spacing and X are free');
ok(punnettparse("Tt\tx\ntt", 'T') === array(1, 2), 'tabs and newlines count as spaces');
ok(punnettparse('T t x t t', 'T') === array(1, 2), 'spaces are optional anywhere, even inside a genotype');
ok(punnettparse('tT x tt', 'T') === array(1, 2), 'tT is the heterozygote too');
ok(punnettparse('tt x Tt', 'T') === array(2, 1), 'the other order parses in that order');
ok(punnettparse('TT x TT', 'T') === array(0, 0) && punnettparse('tt x tt', 'T') === array(2, 2), 'both pure crosses parse');
ok(punnettparse('Tt x tt', 't') === array(1, 2), 'the letter option may be given in lower case');
ok(punnettparse('tt x tt', 'T') !== null && punnettparse('Tt x tt', 'R') === null, 'the wrong letter does not parse');
foreach (array('', ' ', 'wrong', 'Tt', 'Tt x', 'x tt', 'Tt x t', 'Tt x ttt', 'TTt x tt', 'Tt x tt x Tt', 'Tt * tt', 'Tt , tt', 'Tt-tt', 'T x t', 'Tx t', 'Tt x tT t', 'Tt x Rr', 'TT x Tt x', 'T t x t', "Tt x tt\0", 'Tt x t\u0074', '1 x 2', 'Tt \u00d7 tt', 'Tt xx tt') as $junk) {
	ok(punnettparse($junk, 'T') === null, 'junk is not a cross: ' . json_encode($junk));
}
ok(punnettparse(array('Tt x tt'), 'T') === null && punnettparse(null, 'T') === null && punnettparse('Tt x tt', 'X') === null && punnettparse('Tt x tt', '') === null && punnettparse('Tt x tt', 'Tt') === null, 'non-string answers and bad letters do not parse');
ok(punnettparse('Xx x Xx', 'X') === null, 'X can not be an allele letter, it is the cross sign');

//scoring through punnettscore: the student's own answer comes back when the cross gives the target
function pass($stua, $letter, $phen, $target, $part = null) { return punnettscore($stua, $letter, $phen, $target, $part) === $stua && $stua !== ''; }
ok(pass('Tt x tt', 'T', 'dominant', 50) && pass('tt x Tt', 'T', 'dominant', 50) && pass('tt x tT', 'T', 'dominant', 50) && pass('TtXtt', 'T', 'dominant', 50) && pass('Tt X tt', 'T', 'dominant', 50), 'Tt x tt is 50 percent dominant, in either order and any spacing');
ok(pass('Tt x tt', 'T', 'recessive', 50) && pass('tt x Tt', 'T', 'recessive', 50), 'and 50 percent recessive');
ok(pass('Tt x Tt', 'T', 'dominant', 75) && !pass('Tt x tt', 'T', 'dominant', 75) && !pass('TT x TT', 'T', 'dominant', 75), '75 percent dominant: only Tt x Tt');
ok(pass('TT x TT', 'T', 'dominant', 100) && pass('TT x Tt', 'T', 'dominant', 100) && pass('tt x TT', 'T', 'dominant', 100) && pass('Tt x TT', 'T', 'dominant', 100), '100 percent dominant: every cross with a TT parent');
ok(!pass('Tt x Tt', 'T', 'dominant', 100) && !pass('Tt x tt', 'T', 'dominant', 100) && !pass('tt x tt', 'T', 'dominant', 100), '100 percent dominant: nothing else');
ok(pass('tt x tt', 'T', 'recessive', 100) && !pass('Tt x tt', 'T', 'recessive', 100), '100 percent recessive: only tt x tt');
ok(pass('tt x tt', 'T', 'dominant', 0) && !pass('Tt x tt', 'T', 'dominant', 0), '0 percent dominant: only tt x tt');
ok(!pass('Tt x Tt', 'T', 'dominant', 25) && !pass('TT x TT', 'T', 'dominant', 25) && !pass('Tt x tt', 'T', 'dominant', 25) && !pass('tt x tt', 'T', 'dominant', 25), 'an impossible target (25 percent dominant) scores for no cross at all');
//the exhaustive truth: for every ordered pair and every (phenotype, target) it scores exactly when the integer count matches
$cases = 0; $bad = 0;
for ($i = 0; $i <= 2; $i++) { for ($j = 0; $j <= 2; $j++) {
	foreach (array('dominant', 'recessive') as $ph) { foreach (array(0, 25, 50, 75, 100) as $tg) {
		$txt = punnettgeno($i, 'T') . ' x ' . punnettgeno($j, 'T');
		$gam = array(array('T', 'T'), array('T', 't'), array('t', 't'));
		$domsq = 0; foreach ($gam[$i] as $a) { foreach ($gam[$j] as $b) { if ($a === 'T' || $b === 'T') { $domsq++; } } }
		$want = (($ph === 'dominant' ? $domsq : 4 - $domsq) * 25 === $tg);
		$cases++; if (pass($txt, 'T', $ph, $tg) !== $want) { $bad++; echo "   mismatch $txt $ph $tg\n"; }
	} }
} }
ok($bad === 0, "all $cases (cross, phenotype, target) combinations score exactly when the independent count matches");
//a target that is not a whole quarter never matches (no float rounding)
ok(!pass('Tt x Tt', 'T', 'dominant', 74.9999) && !pass('Tt x Tt', 'T', 'dominant', 75.0001) && pass('Tt x Tt', 'T', 'dominant', 75.0) && pass('Tt x Tt', 'T', 'dominant', '75'), 'targets compare exactly, 75 and "75" match and 74.9999 does not');
ok(!pass('Tt x Tt', 'T', 'dominant', 'abc') && !pass('Tt x Tt', 'T', 'dominant', null) && !pass('Tt x Tt', 'T', 'purple', 75), 'a bad target or phenotype scores nothing');
//junk and wrong forms always score 0
foreach (array('', 'wrong', 'WRONG', 'Tt', 'Tt x', 'Tt x t', 'Tt x ttt', 'TTt x tt', 'Rr x rr', 'rr x Rr', 'tt x', 'T x t', 'Tt, tt', 'abc', '50', '<b>', "Tt x tt\n; DROP") as $junk) {
	ok(punnettscore($junk, 'T', 'dominant', 50) !== $junk && punnettscore($junk, 'T', 'recessive', 50) !== $junk, 'scores 0: ' . json_encode($junk));
}
ok(punnettscore('wrong', 'T', 'dominant', 50) === 'wrongwrong', 'typing the word wrong can not equal the score value');
ok(punnettscore('', 'T', 'dominant', 50) === 'wrong', 'blank scores wrong, not an empty string');
ok(!pass('Tt x tt', 'R', 'dominant', 50) && pass('Rr x rr', 'R', 'dominant', 50), 'the question letter decides which genotypes are legal');
ok(!pass('Tt x tt', 'X', 'dominant', 50) && !pass('Tt x tt', '', 'dominant', 50), 'a bad question letter scores nothing');
//multipart: $stuanswers[$thisq] is an array indexed by part. Never guess which part.
$parts = array(0 => 'tt x tt', 1 => 'Tt x tt', 2 => '');
ok(punnettscore($parts, 'T', 'dominant', 50, 1) === 'Tt x tt', 'array answer with part 1 grades part 1, not part 0');
ok(punnettscore($parts, 'T', 'dominant', 50, 0) !== 'Tt x tt' && punnettscore($parts, 'T', 'dominant', 50, 0) !== 'tt x tt', 'array answer with part 0 grades part 0 (a miss)');
ok(punnettscore($parts, 'T', 'dominant', 50) !== 'Tt x tt' && punnettscore($parts, 'T', 'dominant', 50) !== 'tt x tt', 'array answer with no part is ambiguous: no credit, no guess');
ok(punnettscore($parts, 'T', 'dominant', 50, 5) !== 'Tt x tt', 'array answer with a missing part gets no credit');
ok(punnettscore('Tt x tt', 'T', 'dominant', 50, 1) === 'Tt x tt', 'scalar answer still works when part is given');

//markup: box index follows virtmanip (qn-1 for single part, 1000*qn+part for multipart)
function cfg($html) {
	preg_match('/\}\)\((\{.*\})\);\}\);<\/script>/s', $html, $m);
	return json_decode($m[1], true);
}
$ops = array('letter' => 'T', 'dom' => 'tall', 'rec' => 'short', 'trait' => 'plant height', 'ask' => 'dominant', 'target' => 75);
$html = punnettsetup('', 3, null, $ops);
ok(cfg($html)['qn'] === 2, 'single-part question 3 uses box qn2');
ok(cfg(punnettsetup('', 3, 1, $ops))['qn'] === 3001, 'multipart question 3 part 1 uses box qn3001');
ok(cfg(punnettsetup('', 3, 0, $ops))['qn'] === 3000, 'part 0 is a part, not "no part"');
$c = cfg($html);
ok($c['letter'] === 'T' && $c['dom'] === 'tall' && $c['rec'] === 'short' && $c['ask'] === 'dominant' && $c['target'] == 75, 'the config carries the problem the student sees: ' . json_encode($c));
ok(cfg(punnettsetup('Tt x tt', 1, null, $ops))['init'] === array(1, 2), 'a saved cross comes back as the restore value');
ok(cfg(punnettsetup('tT X TT', 1, null, $ops))['init'] === array(1, 0), 'a saved cross in any spacing and case of the x restores');
ok(cfg(punnettsetup('', 1, null, $ops))['init'] === null, 'no saved cross gives no restore value');
ok(cfg(punnettsetup('<b>', 1, null, $ops))['init'] === null && cfg(punnettsetup('Rr x rr', 1, null, $ops))['init'] === null && cfg(punnettsetup('TTt x tt', 1, null, $ops))['init'] === null, 'garbage or wrong-letter saved answer is dropped');
ok(cfg(punnettsetup(array(0 => 'tt x tt', 1 => 'Tt x tt'), 4, 1, $ops))['init'] === array(1, 2), 'whole stuanswers array plus part 1 restores part 1, not part 0');
ok(cfg(punnettsetup(array(0 => 'tt x tt', 1 => 'Tt x tt'), 4, 1, $ops))['qn'] === 4001, 'and writes to that part\'s box');
ok(cfg(punnettsetup(array(0 => 'tt x tt'), 4, null, $ops))['init'] === null, 'array with no part restores nothing rather than guessing');
ok(cfg(punnettsetup(array(0 => 'tt x tt'), 4, 3, $ops))['init'] === null, 'array missing the requested part restores nothing');
$a = punnettsetup('', 1, null, $ops); $b = punnettsetup('', 1, null, $ops);
ok(cfg($a)['id'] !== cfg($b)['id'], 'two sims on one page get different ids');
ok(preg_match_all('/id="punnettsim_(\w+)"/', $a . $b, $mm) === 2 && $mm[1][0] !== $mm[1][1], 'and different element ids');
ok(strpos($html, 'initstack.push') !== false, 'init deferred through initstack');
ok(strpos($html, '$') === false, 'no dollar signs in output (question text interpolation)');
ok(strpos($html, '`') === false, 'no backticks in output (AsciiMath)');
ok(!preg_match('~(^|[^:"\'])//~m', preg_replace('~"[^"]*"~', '""', punnettsimjs('{}'))), 'no // comments in the script');
ok(strpos(punnettsimjs('{}'), '/*') === false, 'no block comments in the script');
//the controls: three genotype buttons for each of two parents, with real labels
ok(preg_match_all('/<button type="button" data-p="[01]" data-g="[012]"/', $html) === 6, 'six genotype buttons, three per parent');
foreach (array('TT', 'Tt', 'tt') as $gt) { ok(substr_count($html, '>' . $gt . '</button>') === 2, "genotype button $gt appears once per parent"); }
ok(strpos($html, 'homozygous dominant') !== false && strpos($html, 'heterozygous') !== false && strpos($html, 'homozygous recessive') !== false, 'buttons are labelled in words too');
ok(substr_count($html, 'aria-pressed="false"') === 6, 'buttons carry aria-pressed');
ok(strpos($html, 'class="sr-only"') !== false && strpos($html, 'The goal is 75 percent of the offspring showing tall.') !== false, 'screen reader description states the goal');
ok(strpos($html, 'role="status" aria-live="polite"') !== false && strpos($html, 'data-role="square" ') !== false, 'live status region, and the square is a plain DOM grid');
ok(preg_match('/data-role="square"[^>]*aria-hidden/', $html) === 0 && preg_match('/aria-hidden="true" data-role="square"/', $html) === 1, 'the drawing is hidden from screen readers (the status carries the result)');
ok(strpos(punnettsimjs('{}'), 'prefers-reduced-motion') !== false, 'honours reduced motion');
//layout containment, so nothing can clip at narrow widths
ok(strpos($html, 'overflow:hidden') !== false && strpos($html, 'minmax(0,1fr)') !== false && strpos($html, 'flex-wrap:wrap') !== false && strpos($html, 'overflow-wrap:anywhere') !== false, 'the layout wraps, shrinks and breaks long words instead of overflowing');
//injection: hostile options and answers must not break out of the script or markup
$bad = punnettsetup('</script><script>alert(0)</script>', 1, null, array('letter' => 'T', 'dom' => '</script><script>alert(1)</script>', 'rec' => '"><img src=x onerror=alert(2)>', 'trait' => '$x `y`', 'ask' => '"; alert(3); "', 'target' => '1;alert(4)', 'title' => '"><img src=x onerror=alert(5)>'));
ok(strpos($bad, '</script><script>alert') === false && strpos($bad, '<img src=x') === false, 'names, title and answer are escaped');
ok(strpos($bad, 'alert(3)') === false && cfg($bad)['ask'] === 'dominant' && cfg($bad)['target'] == 1, 'ask is whitelisted and target is cast to a number');
ok(strpos($bad, '$') === false && strpos($bad, '`') === false, 'dollar signs and backticks are stripped from hostile text');
ok(strpos(punnettsetup('', 1, null, array('letter' => 'x')), 'letter option') !== false && strpos(punnettsetup('', 1, null, array('letter' => 'TT')), 'letter option') !== false, 'a bad letter shows a message instead of a broken sim');
ok(cfg(punnettsetup('', 1, null, array('letter' => 't')))['letter'] === 'T', 'a lower case letter option is normalised');
ok(cfg(punnettsetup('', 1, null, array('letter' => 'T', 'target' => 500)))['target'] == 100 && cfg(punnettsetup('', 1, null, array('letter' => 'T', 'target' => -5)))['target'] == 0, 'target is clamped to 0..100');
//no answer leaks into the page
$page = punnettsetup('', 1, null, $ops);
ok(!preg_match('/"(answer|cross|parents?|genotypes?|p1|p2|solution)s?"\s*:/', $page) && strpos($page, 'punnettscore') === false && strpos($page, 'punnettcrosses') === false, 'no answer field and no grading call sent to the browser');
ok(strpos($page, 'Tt x tt') === false && strpos($page, 'TT x TT') === false, 'no worked answer in the markup');

echo "\n$count checks. ";
echo $fail ? "$fail FAILED\n" : "All passed\n";
exit($fail ? 1 : 0);
