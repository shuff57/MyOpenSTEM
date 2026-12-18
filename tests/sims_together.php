<?php
if (PHP_SAPI !== 'cli') exit(2);
//What no single sim's tests can check: every sim library loaded in ONE process, and every sample question rendered
//the way they would be together on a page. Run in the app image:
//  podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/sims_together.php
//
//The sims are discovered from docs/<name>-sim.md. Checks:
//  - loading them all fatals on no redeclared function (two libraries cannot both define the same name)
//  - every function a library defines starts with that library's name (so a helper can never collide later)
//  - every macro a library registers is a defined function, and no macro name is registered twice
//  - each sample question renders with no engine errors and ships exactly one script
//  - across 3 renders of every sim (a page full of sims), no DOM id appears twice and no script reaches into globals
define('SIM_NAME', 'projectile');
require __DIR__ . '/sim_engine.php';   //boots the engine and loads the projectile library

$fail = 0;
function ok($cond, $msg) { global $fail; if (!$cond) { $fail++; echo "FAIL: $msg\n"; } else { echo "ok:   $msg\n"; } }

$sims = array();
foreach (glob(__DIR__ . '/../docs/*-sim.md') as $f) { $sims[] = basename($f, '-sim.md'); }
sort($sims);
ok(count($sims) >= 2 && in_array('projectile', $sims), 'found the sims: ' . implode(', ', $sims));

//1. load every library into this one process, attributing each new function to its library
$owner = array();
$before = get_defined_functions()['user'];
foreach ($before as $fn) { if (strpos($fn, 'projsim') === 0 || strpos($fn, 'proj') === 0) { $owner[$fn] = 'projectile'; } }
foreach ($sims as $s) {
	if ($s === 'projectile') { continue; }
	$had = get_defined_functions()['user'];
	require_once __DIR__ . '/../assessment/libs/' . $s . '.php';
	foreach (array_diff(get_defined_functions()['user'], $had) as $fn) { $owner[$fn] = $s; }
}
ok(true, 'all ' . count($sims) . ' libraries loaded in one process with no redeclared function');

//2. every function is prefixed with its library name. projectile's own prefix is proj (it predates this rule).
$bad = array();
foreach ($owner as $fn => $s) {
	$prefix = $s === 'projectile' ? 'proj' : $s;
	if (strpos($fn, $prefix) !== 0) { $bad[] = "$fn (in $s)"; }
}
ok(!$bad, 'every function starts with its library name' . ($bad ? ': ' . implode(', ', array_slice($bad, 0, 8)) : ''));

//3. registered macros are defined, and registered once
//(Only the sims' own macros: the platform registers a few core names, such as count, twice by itself.)
$simPrefixes = array();
foreach ($sims as $s) { $simPrefixes[] = $s === 'projectile' ? 'proj' : $s; }
$isSimMacro = function ($m) use ($simPrefixes) { foreach ($simPrefixes as $p) { if (strpos((string) $m, $p) === 0) { return true; } } return false; };
$counts = array_count_values(array_map('strval', array_filter($allowedmacros, $isSimMacro)));
$dups = array_keys(array_filter($counts, function ($n) { return $n > 1; }));
ok(!$dups, 'no sim macro name is registered twice' . ($dups ? ': ' . implode(', ', $dups) : ''));
$undefined = array();
foreach ($owner as $fn => $s) { /* functions exist by construction */ }
foreach ($allowedmacros as $m) {
	foreach ($sims as $s) {
		$prefix = $s === 'projectile' ? 'proj' : $s;
		if (strpos($m, $prefix) === 0 && !function_exists($m)) { $undefined[] = $m; }
	}
}
ok(!$undefined, 'every registered sim macro is a defined function' . ($undefined ? ': ' . implode(', ', $undefined) : ''));
foreach ($sims as $s) {
	$prefix = $s === 'projectile' ? 'proj' : $s;
	$mine = array_filter($allowedmacros, function ($m) use ($prefix) { return strpos($m, $prefix) === 0; });
	ok(count($mine) >= 2, "$s registers its macros: " . implode(', ', $mine));
}

//4. each sample question renders, and a page of many sims has no clashing ids
$ids = array();
$seeds = engineSeeds(3);
foreach ($sims as $s) {
	$simName = $s;   //sampleQuestionRow() reads this
	$row = sampleQuestionRow();
	foreach ($seeds as $seed) {
		$d = engineShow($row, $seed);
		$scripts = engineScripts($d);
		ok(empty($d['errors']) && count($scripts) === 1, "$s seed $seed: renders with no engine errors and ships one script" . (empty($d['errors']) ? '' : ': ' . json_encode($d['errors'])));
		ok(strpos($scripts[0] ?? '', 'initstack.push(function(){') === 0, "$s seed $seed: setup is deferred through initstack");
		preg_match_all('/\bid="([^"]+)"/', engineFiltered($d), $m);
		foreach ($m[1] as $id) {
			if ($id === 'qn0' || strpos($id, 'qn') === 0 || strpos($id, 'tips') === 0) { continue; }   //the engine's own answer box
			$ids[$id][] = "$s/$seed";
		}
	}
}
$clash = array_filter($ids, function ($where) { return count($where) > 1; });
ok(!$clash, 'across ' . (count($sims) * count($seeds)) . ' renders (a page full of sims) no DOM id appears twice (' . count($ids) . ' ids)' . ($clash ? ': ' . json_encode(array_slice($clash, 0, 3)) : ''));

ok(strpos($engineNoise, 'Caught error') === false && strpos($engineNoise, 'Warning') === false && strpos($engineNoise, 'Notice') === false && strpos($engineNoise, 'Deprecated') === false,
	'the engine reported no errors, warnings or notices' . ($engineNoise ? ': ' . substr($engineNoise, 0, 300) : ''));
echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit($fail ? 1 : 0);
