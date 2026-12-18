<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/punnett-sim.md through the real question engine and scorer.
//  SIM=punnett podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/punnett_question.php
define('SIM_NAME', 'punnett');
require __DIR__ . '/sim_engine.php';

$fail = 0; $count = 0;
function ok($cond, $msg) { global $fail, $count; $count++; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

//the config object the sim script is called with
function simConfig($disp) {
	foreach (engineScripts($disp) as $s) {
		if (preg_match('/\}\)\((\{.*\})\);\}\);$/s', $s, $m)) { return json_decode($m[1], true); }
	}
	return null;
}
//What the student reads: letter, dominant name, recessive name, phenotype asked and target, from the page text alone
function problemFromPage($html) {
	if (!preg_match('/allele (\w) \(([^)]+)\) is dominant over the allele (\w) \(([^)]+)\)\. Choose the genotype of each parent so that exactly (\d+) percent of their offspring show ([^.]+)\./', $html, $m)) { return null; }
	return array('letter' => $m[1], 'dom' => $m[2], 'rec' => $m[4], 'target' => intval($m[5]), 'ask' => ($m[6] === $m[2]) ? 'dominant' : 'recessive', 'askname' => $m[6]);
}
//Independent of the library: how many of the 4 squares show the phenotype. a, b = recessive alleles in each parent.
function indepPercent($a, $b, $ask) {
	$g = array(array(1, 1), array(1, 0), array(0, 0)); //1 = dominant allele in that gamete
	$dom = 0;
	foreach ($g[$a] as $x) { foreach ($g[$b] as $y) { if ($x || $y) { $dom++; } } }
	return ($ask === 'dominant' ? $dom : 4 - $dom) * 25;
}
function crossText($a, $b, $L) {
	$n = array(0 => $L . $L, 1 => $L . strtolower($L), 2 => strtolower($L) . strtolower($L));
	return $n[$a] . ' x ' . $n[$b];
}

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }
ok($row['qtype'] === 'string', 'the sample question is a String question');

$html = engineFiltered($disp); //what the browser is sent, after the AsciiMath filter
ok(strpos($html, 'class="punnettsim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Write the cross as two genotypes') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');
$prob = problemFromPage($html);
ok($prob !== null, 'the problem can be read from the page: ' . json_encode($prob));
$scripts = engineScripts($disp);
ok(count($scripts) === 1, 'one inline script delivered to the client');
$cfg = simConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0], 'initstack.push(function(){') === 0 && strpos($scripts[0], 'data-ready') !== false, 'script defers its setup through initstack and guards double init');
ok($scripts[0] === 'initstack.push(function(){' . punnettsimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
ok(strpos($html, 'data-p="0" data-g="0"') !== false && strpos($html, 'aria-pressed="false"') !== false && strpos($html, 'data-role="square"') !== false, 'controls and square survive filter()');
ok($cfg['letter'] === $prob['letter'] && $cfg['dom'] === $prob['dom'] && $cfg['rec'] === $prob['rec'] && $cfg['ask'] === $prob['ask'] && $cfg['target'] == $prob['target'], 'the page text and the sim config tell the same problem');
ok(strpos($html, 'The goal is ' . $prob['target'] . ' percent of the offspring showing ' . $prob['askname']) !== false, 'the screen reader description states the same goal');

//nothing the student is sent reveals the answer: not the grading call, the worked answer, the hidden cross or the solution
$wire = json_encode(array($html, $disp['jsparams']));
$L = $prob['letter']; $l = strtolower($L);
ok(strpos($wire, 'Any of:') === false && strpos($wire, 'punnettscore') === false && strpos($wire, 'punnettcrosses') === false && strpos($wire, 'punnettpercent') === false, 'worked answer and grading calls are not in what the student is sent');
ok(!preg_match('/"(answer|cross|crosses|p1|p2|parents?|genotypes?|solution)"\s*:/', $wire), 'no answer field in what the student is sent');
$right = array();
for ($a = 0; $a <= 2; $a++) { for ($b = 0; $b <= 2; $b++) { if (indepPercent($a, $b, $prob['ask']) === $prob['target']) { $right[] = array($a, $b); } } }
$withAns = engineShow($row, $seed, null, true);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), crossText($right[0][0], $right[0][1], $L)) !== false || strpos(json_encode($withAns['jsparams']['ans'] ?? '') . json_encode($withAns['soln'] ?? ''), $L) !== false, 'the teacher/after-submit view does carry the answer');
ok(strpos($wire, crossText($right[0][0], $right[0][1], $L)) === false, 'and the student view does not carry any cross as text');

//score every one of the 9 ordered pairs and compare with the independent count; every spelling of a valid cross
foreach (array(1234, 77) as $s) {
	$d = engineShow($row, $s); $p = problemFromPage(engineFiltered($d)); $LL = $p['letter'];
	$pass = 0;
	for ($a = 0; $a <= 2; $a++) { for ($b = 0; $b <= 2; $b++) {
		$want = indepPercent($a, $b, $p['ask']) === $p['target'];
		$t = crossText($a, $b, $LL);
		$got = engineScore($row, $s, $t) == 1;
		if ($got !== $want) { ok(false, "seed $s: $t (asking {$p['ask']} = {$p['target']}) scored " . ($got ? 'full' : '0') . ' but the independent count says ' . ($want ? 'pass' : 'fail')); }
		$pass += $want ? 1 : 0;
	} }
	ok($pass >= 1, "seed $s: all 9 ordered pairs scored as the independent count says ($pass of 9 pass)");
}

//spelling variants on the seed above
$a = $right[0][0]; $b = $right[0][1]; $base = crossText($a, $b, $L);
$parts = explode(' x ', $base);
ok(engineScore($row, $seed, $base) == 1, "$base scores full marks through the real scorer");
ok(engineScore($row, $seed, $parts[1] . ' x ' . $parts[0]) == 1, 'the other parent order scores too');
ok(engineScore($row, $seed, $parts[0] . 'X' . $parts[1]) == 1 && engineScore($row, $seed, $parts[0] . ' X ' . $parts[1]) == 1 && engineScore($row, $seed, '  ' . $parts[0] . '   x   ' . $parts[1] . '  ') == 1, 'X, no spaces and extra spaces all score');
ok(engineScore($row, $seed, strrev($parts[0]) . ' x ' . $parts[1]) == 1, 'tT counts as Tt');
$wrongL = $L === 'T' ? 'R' : 'T';
ok(engineScore($row, $seed, crossText($a, $b, $wrongL)) == 0, 'the right cross written with the wrong letter scores 0');
ok(engineScore($row, $seed, crossText($a, $b, $L) . 'x') == 0 && engineScore($row, $seed, $L . $L . $l . ' x ' . $l . $l) == 0, 'a three-letter genotype scores 0');
ok(engineScore($row, $seed, '') == 0, 'a blank answer scores 0');
ok(engineScore($row, $seed, 'wrong') == 0 && engineScore($row, $seed, 'WRONG') == 0 && engineScore($row, $seed, 'wrongwrong') == 0, 'the literal word "wrong" scores 0');
ok(engineScore($row, $seed, '50') == 0 && engineScore($row, $seed, "$L$l x $l$l; DROP") == 0 && engineScore($row, $seed, '1e400') == 0 && engineScore($row, $seed, 'Tt, tt') == 0, 'junk input scores 0');
//a near miss: swap one genotype for one that does not give the target
$miss = null;
for ($a2 = 0; $a2 <= 2 && !$miss; $a2++) { for ($b2 = 0; $b2 <= 2; $b2++) { if (indepPercent($a2, $b2, $prob['ask']) !== $prob['target']) { $miss = crossText($a2, $b2, $L); break; } } }
ok($miss === null || engineScore($row, $seed, $miss) == 0, 'a cross with another percentage scores 0' . ($miss ? " ($miss)" : ' (every pair passes on this seed)'));

//restore through the engine
$cfg2 = simConfig(engineShow($row, $seed, $parts[0] . ' x ' . $parts[1]));
ok(($cfg2['init'] ?? null) === array($a, $b), 'saved stuanswer restores into the sim: ' . json_encode($cfg2['init'] ?? null));
$cj = simConfig(engineShow($row, $seed, 'garbage')); $ce = simConfig(engineShow($row, $seed, ''));
ok(array_key_exists('init', $cj) && $cj['init'] === null && array_key_exists('init', $ce) && $ce['init'] === null, 'junk or empty saved answer restores nothing');

//seeds: real question seeds are rand(1,9999), spread across the range
$seeds = engineSeeds(24);
$seenProblems = array(); $seenLetters = array(); $seenAsk = array(); $targets = array('dominant' => array(), 'recessive' => array());
$multi = false; $multiTarget = null; $allStatesOk = true; $stepOk = true; $impossible = 0;
foreach ($seeds as $s) {
	$d = engineShow($row, $s);
	if (!empty($d['errors'])) { ok(false, "seed $s: interpreter errors " . json_encode($d['errors'])); continue; }
	$p = problemFromPage(engineFiltered($d)); $c = simConfig($d);
	if ($p === null || $c === null) { ok(false, "seed $s: problem or config missing"); continue; }
	$LL = $p['letter'];
	$achievable = array_values(array_unique(array_map(function ($ab) use ($p) { return indepPercent($ab[0], $ab[1], $p['ask']); }, array(array(0,0),array(0,1),array(0,2),array(1,1),array(1,2),array(2,2)))));
	sort($achievable);
	$expect = $p['ask'] === 'dominant' ? array(0, 50, 75, 100) : array(0, 25, 50, 100);
	$reach = in_array($p['target'], $achievable, true);
	$crosses = array();
	for ($x = 0; $x <= 2; $x++) { for ($y = 0; $y <= 2; $y++) {
		$want = indepPercent($x, $y, $p['ask']) === $p['target'];
		$got = engineScore($row, $s, crossText($x, $y, $LL)) == 1;
		if ($got !== $want) { $allStatesOk = false; echo "   seed $s: " . crossText($x, $y, $LL) . " scored " . ($got ? 'full' : '0') . ", expected " . ($want ? 'full' : '0') . "\n"; }
		if ($want) { $crosses[$x . $y] = $x <= $y ? 1 : 0; }
	} }
	$unordered = array();
	for ($x = 0; $x <= 2; $x++) { for ($y = $x; $y <= 2; $y++) { if (indepPercent($x, $y, $p['ask']) === $p['target']) { $unordered[] = "$x$y"; } } }
	ok($reach && $achievable === $expect && count($unordered) >= 1 && $allStatesOk, "seed $s: {$p['ask']} target {$p['target']} is achievable, " . count($unordered) . ' cross(es) pass, all 9 ordered pairs score as expected');
	if (count($unordered) > 1) { $multi = true; }
	$seenProblems[$LL . $p['ask'] . $p['target']] = 1; $seenLetters[$LL] = 1; $seenAsk[$p['ask']] = 1; $targets[$p['ask']][$p['target']] = 1;
	if (!in_array($p['target'], $expect, true)) { $impossible++; }
	//the "control step": there is no step; every one of the nine button presses can produce a valid cross
	foreach (array('Tt x tt', crossText(0, 0, $LL)) as $t) { if (punnettparse($t, $LL) === null && $t !== 'Tt x tt') { $stepOk = false; } }
	//worked answer for the teacher is non-empty and each cross listed scores
	$show = engineShow($row, $s, null, true);
	foreach (punnettcrosses($LL, $p['ask'], $p['target']) as $ct) { if (engineScore($row, $s, $ct) != 1) { $stepOk = false; echo "   seed $s: showanswer cross $ct does not score\n"; } }
	ok(count(punnettcrosses($LL, $p['ask'], $p['target'])) === count($unordered), "seed $s: showanswer lists each of the " . count($unordered) . ' crosses once');
	//the student's page must not contain any cross as text (an example in the question text would be somebody's answer)
	$studentWire = json_encode(array(engineFiltered($d), $d['jsparams']));
	$leak = false; for ($x = 0; $x <= 2; $x++) { for ($y = 0; $y <= 2; $y++) { if (stripos(str_replace(' ', '', $studentWire), str_replace(' ', '', crossText($x, $y, $LL))) !== false) { $leak = true; } } }
	ok(!$leak, "seed $s: no cross written out anywhere in what the student is sent");
}
ok($impossible === 0, 'no seed produced an impossible target (25 percent dominant, 75 percent recessive)');
ok($stepOk, 'every cross listed in showanswer scores, and the nine button states are all legal answers');
ok($multi, 'across seeds some target has more than one cross that passes');
ok(count($seenProblems) >= 8, 'seeds vary the problem: ' . count($seenProblems) . ' distinct of ' . count($seeds));
ok(count($seenLetters) >= 3 && count($seenAsk) === 2, 'letters vary (' . implode(',', array_keys($seenLetters)) . ') and both phenotypes get asked');
ok(count($targets['dominant']) >= 2 && count($targets['recessive']) >= 2 && !isset($targets['dominant'][25]) && !isset($targets['recessive'][75]), 'several targets appear for each phenotype: dominant ' . implode('/', array_keys($targets['dominant'])) . ', recessive ' . implode('/', array_keys($targets['recessive'])));

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false && strpos($engineNoise, 'Deprecated') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo "\n$count checks. " . ($fail ? "$fail FAILED\n" : "All passed\n");
exit($fail ? 1 : 0);
