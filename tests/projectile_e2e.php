<?php
if (PHP_SAPI !== 'cli') exit(2);
//Server half of projectile_e2e.py. Two commands, JSON on stdout:
//  render SEED        what a student is sent for the sample question, plus the roots the test checks against
//  score SEED VALUE   the part score the real scorer gives the answer left in the box
require __DIR__ . '/projectile_engine.php';

$row = sampleQuestionRow();
$cmd = $argv[1] ?? '';
$seed = intval($argv[2] ?? 0);
if ($cmd === 'render') {
	$disp = engineShow($row, $seed);
	$cfg = engineSimConfig($disp);
	echo json_encode(array(
		'errors' => $disp['errors'],
		'html' => quiet(function () use ($disp) { return filter($disp['html']); }),
		'scripts' => $disp['jsparams']['scripts'] ?? array(),
		'cfg' => $cfg,
		'roots' => projangles($cfg['v0'], $cfg['target'], $cfg['h']),
	));
} else if ($cmd === 'score') {
	echo json_encode(array('score' => engineScore($row, $seed, $argv[3] ?? ''), 'noise' => $engineNoise));
} else {
	fwrite(STDERR, "usage: render SEED | score SEED VALUE\n");
	exit(2);
}
