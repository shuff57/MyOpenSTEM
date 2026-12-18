<?php
if (PHP_SAPI !== 'cli') exit(2);
//The sample question in docs/incline-sim.md through the real question engine and scorer.
//  SIM=incline podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/incline_question.php
if (getenv('SIM') === false) { putenv('SIM=incline'); }
define('SIM_NAME', 'incline');
require __DIR__ . '/sim_engine.php';

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }
//independent of the library: the physics again, written out here
function refaccel($deg, $mu, $g) { $a = $g * (sin(deg2rad($deg)) - $mu * cos(deg2rad($deg))); return $a > 1e-9 ? $a : 0; }

$row = sampleQuestionRow();
$seed = 1234;
$disp = engineShow($row, $seed);
ok(empty($disp['errors']), 'question code ran without interpreter errors' . (empty($disp['errors']) ? '' : ': ' . json_encode($disp['errors'])));
if (!empty($disp['errors'])) { echo "\nStopping: nothing below can be trusted.\n"; exit(1); }

$html = engineFiltered($disp); //what the browser is sent
ok(strpos($html, 'class="inclinesim"') !== false, 'real engine renders the simulation markup');
ok(strpos($html, 'id="qn0"') !== false, 'answer box qn0 rendered next to the sim');
ok(strpos($html, 'Ramp angle (degrees):') !== false, 'question text interpolated around it');
ok(strpos($html, '<script') === false, 'the engine moves scripts out of the markup (the client runs them from jsparams)');

$scripts = engineScripts($disp);
ok(count($scripts) === 1, 'one inline script delivered to the client');
$cfg = engineJsonConfig($disp);
ok(is_array($cfg) && $cfg['qn'] === 0, 'config reaches the browser intact');
ok(strpos($scripts[0], 'initstack.push(function(){') === 0 && strpos($scripts[0], 'getContext("2d")') !== false, 'script defers its setup through initstack');
ok($scripts[0] === 'initstack.push(function(){' . inclinesimjs(json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . '});',
	'script is byte-identical to the library output after the engine (no interpolation damage)');
ok(strpos($html, 'min="0" max="60" step="0.1" value="0"') !== false && strpos($html, 'data-role="release"') !== false, 'controls survive filter()');

preg_match('/<input type="range"[^>]*min="([\d.]+)" max="([\d.]+)" step="([\d.]+)" value="([\d.]+)"/', $html, $sm);
ok(count($sm) === 5, 'slider attributes found in the rendered markup');
list(, $smin, $smax, $sstep, $sval) = $sm;
$nsteps = intval(round(($smax - $smin) / $sstep));

$mu = $cfg['mu']; $target = $cfg['target']; $tol = $cfg['tol']; $g = $cfg['g'];
ok($mu >= 0.1 && $mu <= 0.45 && $g == 9.8 && $tol == 0.1, "seed $seed: mu=$mu g=$g target=$target tol=$tol");
ok($target >= 0.5 && abs($target * 10 - round($target * 10)) < 1e-9, 'target is at least 0.5 and rounded to 0.1');
ok(isset($cfg['max']) && $cfg['max'] == $smax && $cfg['init'] === null, 'config carries the slider range and nothing saved yet');

//nothing the student is sent reveals the answer
$wire = json_encode(array($html, $disp['jsparams']));
ok(strpos($wire, 'Any ramp angle') === false && strpos($wire, 'inclinescore') === false && strpos($wire, 'inclineband') === false && strpos($wire, 'inclineangle') === false,
	'worked answer and grading call are not in what the student is sent');
ok(!preg_match('/"(answer|theta|angle|th|band|lo)"\s*:/', $wire), 'no answer field in what the student is sent');
$withAns = engineShow($row, $seed, null, true);
$band = inclineband($target, $tol, $mu, $g);
ok(strpos(json_encode($withAns['jsparams']['ans'] ?? ''), (string) $band[0]) !== false, 'the teacher/after-submit view does carry the answer band');

//grading through the real scorer
$mid = round(($band[0] + $band[1]) / 2, 1);
ok(engineScore($row, $seed, (string) $band[0]) == 1 && engineScore($row, $seed, (string) $band[1]) == 1 && engineScore($row, $seed, (string) $mid) == 1,
	"band {$band[0]} to {$band[1]}: both edges and the middle score full marks");
ok(engineScore($row, $seed, (string) round($band[0] - 0.1, 1)) == 0 && engineScore($row, $seed, (string) round($band[1] + 0.1, 1)) == 0, 'one step outside either end scores 0');
ok(engineScore($row, $seed, '0') == 0, 'flat ramp (the default) scores 0');
ok(engineScore($row, $seed, '') == 0, 'a blank answer scores 0');
ok(engineScore($row, $seed, 'wrong') == 0, 'the literal word "wrong" scores 0');
ok(engineScore($row, $seed, '-5') == 0 && engineScore($row, $seed, '61') == 0 && engineScore($row, $seed, '90') == 0, 'negative and above-range angles score 0');
ok(engineScore($row, $seed, '1e400') == 0 && engineScore($row, $seed, '30; DROP') == 0 && engineScore($row, $seed, 'abc') == 0, 'junk input scores 0');

$cfg2 = engineJsonConfig(engineShow($row, $seed, '41.5'));
ok(($cfg2['init'] ?? null) == 41.5, 'saved stuanswer 41.5 restores into the sim');
$cfg3 = engineJsonConfig(engineShow($row, $seed, '0'));
ok(array_key_exists('init', $cfg3) && $cfg3['init'] !== null, 'saved stuanswer 0 restores (it is a value)');

//every seed: solvable, reachable, and the slider can score
$seen = array(); $minband = 1e9; $sliderTotal = 0;
foreach (engineSeeds(12) as $s) {
	$d = engineShow($row, $s);
	$k = engineJsonConfig($d);
	$m = $k['mu']; $t = $k['target']; $tl = $k['tol']; $gg = $k['g'];
	$seen[$m . '/' . $t] = 1;
	$problems = array();
	if (!empty($d['errors'])) { $problems[] = 'interpreter errors'; }
	if ($t < 0.5) { $problems[] = "target $t below 0.5"; }
	if (abs($t * 10 - round($t * 10)) > 1e-9) { $problems[] = 'target not rounded to 0.1'; }
	//scan EVERY slider step through the real scorer, and compare each with an independent computation
	$pass = array(); $disagree = 0;
	for ($i = 0; $i <= $nsteps; $i++) {
		$str = (string) round($smin + $i * $sstep, 1); //the string the browser writes into the box
		$real = engineScore($row, $s, $str) == 1;
		$ref = abs(refaccel(floatval($str), $m, $gg) - $t) <= $tl + 1e-9;
		if ($real !== $ref) { $disagree++; }
		if ($real) { $pass[] = $i; }
	}
	$contig = count($pass) > 0 && ($pass[count($pass) - 1] - $pass[0] + 1) == count($pass);
	if ($disagree) { $problems[] = "$disagree slider steps where the scorer and the independent physics disagree"; }
	if (count($pass) < 2) { $problems[] = 'fewer than two slider steps score'; }
	if (!$contig) { $problems[] = 'passing steps are not one contiguous band'; }
	if (in_array(0, $pass)) { $problems[] = 'the default (flat) already scores'; }
	$bd = inclineband($t, $tl, $m, $gg);
	if (!($bd[0] <= $bd[1])) { $problems[] = 'empty band'; }
	if ($pass && (abs($pass[0] * $sstep - $bd[0]) > 1e-6 || abs($pass[count($pass) - 1] * $sstep - $bd[1]) > 1e-6)) { $problems[] = 'inclineband disagrees with the scan'; }
	//a full-range scan at a finer grid: scoring is monotone in angle, so the band has no second window
	$minband = min($minband, count($pass));
	$sliderTotal += count($pass);
	ok(!$problems, "seed $s: mu=$m target=$t, " . count($pass) . ' slider steps score (' . ($pass ? ($pass[0] * $sstep) . ' to ' . ($pass[count($pass) - 1] * $sstep) : 'none') . ' deg), default misses' . ($problems ? ': ' . implode('; ', $problems) : ''));
	//the hidden angle is recoverable from the target and scores, so a student who solves it exactly is right
	$exact = inclineangle($t, $m, $gg);
	ok(engineScore($row, $s, (string) round($exact, 1)) == 1, "seed $s: the exact solution " . round($exact, 1) . ' deg scores');
	ok(empty($d['errors']), "seed $s: no interpreter errors");
}
ok($minband >= 2, "every seed has at least two scoring slider steps (the fewest is $minband)");
ok(count($seen) >= 8, 'seeds vary the problem: ' . count($seen) . ' distinct of ' . count(engineSeeds(12)));

//the target range over many seeds, for the reachability and never-zero guarantees, without the slow scan
$minT = 99; $maxT = 0; $mus = array();
for ($s = 1; $s <= 9999; $s += 37) {
	$k = engineJsonConfig(engineShow($row, $s));
	$minT = min($minT, $k['target']); $maxT = max($maxT, $k['target']); $mus[(string) $k['mu']] = 1;
	$bd = inclineband($k['target'], $k['tol'], $k['mu'], $k['g']);
	if ($k['target'] < 0.5 || $bd[1] - $bd[0] < 0.79 || $bd[1] > 60 || refaccel(0, $k['mu'], $k['g']) != 0) { $fail++; echo "FAIL: seed $s: target {$k['target']} band {$bd[0]}-{$bd[1]}\n"; }
}
ok($minT >= 0.5, "270 seeds: the smallest target is $minT (never the 'does not move' answer); the largest is $maxT");
ok(count($mus) == 8, 'mu takes all eight values 0.10 to 0.45: ' . implode(',', array_keys($mus)));

//The 60 degree range cap, through the real scorer. The random sample problem can never test it (its hidden
//angle is at most 50 degrees), and an angle above the cap that merely misses the target proves nothing. So
//build a question whose target is the acceleration at 70 degrees (past the cap): 70 degrees WOULD hit it
//without the cap and must score 0. A target at the cap itself still scores at 60 degrees.
function inclineFixedRow($row, $mu, $target, $tol) {
	$row['control'] = 'loadlibrary("incline")' . "\n" . '$mu = ' . $mu . "\n" . '$g = 9.8' . "\n" . '$target = ' . $target . "\n" . '$tol = ' . $tol . "\n"
		. '$stua = $stuanswers[$thisq]' . "\n"
		. '$sim = inclinesetup($stua,$thisq,null,array("mu"=>$mu,"g"=>$g,"target"=>$target,"tol"=>$tol))' . "\n"
		. '$answer = inclinescore($stua,$mu,$target,$tol,$g)';
	return $row;
}
$past = round(inclineaccel(70, 0.2, 9.8), 1);     //past the cap: only about 70 degrees reaches it
$fcap = inclineFixedRow($row, 0.2, $past, 0.1);
ok(abs(inclineaccel(70, 0.2, 9.8) - $past) <= 0.1, 'precondition: 70 degrees at mu 0.2 would hit a target of ' . $past . ' m/s^2 if there were no cap');
ok(engineScore($fcap, 5, '70') == 0, 'an angle above the 60 degree cap scores 0 through the real scorer even though it would hit the target');
$atcap = round(inclineaccel(60, 0.2, 9.8), 1);
ok(engineScore(inclineFixedRow($row, 0.2, $atcap, 0.1), 5, '60') == 1, 'the cap itself (60 degrees) still scores when it is the answer');

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
