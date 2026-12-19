<?php
//Builds docs/sim-starter-pack.imas, an importable question library holding the sample question of every sim,
//straight from the ```control / ```qtext / ```qtype blocks in docs/<name>-sim.md, and the predict-first variant of each sim
//that has one (```predict-control / ```predict-qtext / ```predict-qtype / ```predict-title).
//
//  php util/makesimpack.php            write the pack
//  php util/makesimpack.php --check    exit 1 if the committed pack is not what the docs would produce
//
//Import it as an administrator at admin/importlib.php (see docs/sim-starter-pack.md).
//
//The file is read by admin/importlib.php, which matches section headers as whole lines and reads with a 4096
//byte limit, so this script refuses to write a line that parser would mangle. Question and library UIDs are
//fixed (derived from the sim name) so that importing again updates instead of duplicating. A question's LASTMOD
//is kept from the existing pack unless that question's content changed, because the importer only updates a
//question whose LASTMOD is newer than the one it has.
if (PHP_SAPI !== 'cli') exit(2);

$root = dirname(__DIR__);
$out = $root . '/docs/sim-starter-pack.imas';
$check = in_array('--check', $argv, true);
$installname = 'MyOpenSTEM';
$packdesc = 'MyOpenSTEM interactive sims starter pack';
$ownerid = 1;

//subject library, and the description teachers see in the question list
$meta = array(
	'projectile' => array('Physics', 'Projectile launcher: set the launch angle to land on the target'),
	'freefall' => array('Physics', 'Free fall: choose the release height for a target fall time'),
	'incline' => array('Physics', 'Inclined plane: set the ramp angle for a target acceleration'),
	'spring' => array('Physics', 'Hooke law: hang the right mass to stretch the spring to the marked line'),
	'pendulum' => array('Physics', 'Pendulum: choose the string length for a target period'),
	'circuit' => array('Physics', 'Circuit builder: wire the resistors to read a target current'),
	'titration' => array('Chemistry', 'Acid-base titration: stop adding base at the equivalence point'),
	'punnett' => array('Biology', 'Punnett square: choose the parents for a target offspring percentage'),
);
$parentname = 'Interactive sims starter pack';

//fields the importer reacts to when they stand alone on a line
$reserved = array('DESCRIPTION', 'QID', 'UQID', 'LASTMOD', 'AUTHOR', 'OWNERID', 'USERIGHTS', 'CONTROL', 'QCONTROL', 'QTYPE', 'QTEXT',
	'ANSWER', 'SOLUTION', 'SOLUTIONOPTS', 'EXTREF', 'LICENSE', 'ANCESTORAUTHORS', 'OTHERATTRIBUTION', 'QIMGS', 'START QUESTION',
	'PACKAGE DESCRIPTION', 'INSTALLNAME', 'START LIBRARY', 'ID', 'UID', 'LASTMODDATE', 'NAME', 'PARENT', 'START LIBRARY ITEMS', 'LIBID', 'QSETIDS');

function fail($msg) { fwrite(STDERR, "makesimpack: $msg\n"); exit(1); }

//what the importer does to a value: every line right-trimmed, the whole thing right-trimmed
function norm($s) {
	$lines = preg_split('/\r\n|\r|\n/', (string) $s);
	return rtrim(implode("\n", array_map('rtrim', $lines)));
}

//A UID is fixed per name: 9,000,000,000,000,000 plus a crc32. Current timestamp based UIDs are near 1.8e15, so these cannot collide.
function uid($name) { return 9000000000000000 + crc32($name); }

//Reads a pack the way admin/importlib.php does (per line rtrim, 4096 byte reads), so this can be used to check a file.
function parsepack($file) {
	$h = fopen($file, 'r');
	if (!$h) { return null; }
	$libs = array(); $items = array(); $qs = array(); $head = array();
	$sect = ''; $field = ''; $cur = null; $libid = -1; $itemlib = -1; $inq = false;
	while (!feof($h)) {
		$raw = fgets($h, 4096);
		if ($raw === false) { break; }
		$line = rtrim($raw);
		if (!$inq) {
			if ($line == 'PACKAGE DESCRIPTION') { $head['desc'] = rtrim(fgets($h, 4096)); }
			else if ($line == 'INSTALLNAME') { $head['install'] = rtrim(fgets($h, 4096)); }
			else if ($line == 'START LIBRARY') { $libid = -1; }
			else if ($line == 'ID') { $libid = rtrim(fgets($h, 4096)); }
			else if (in_array($line, array('UID', 'LASTMODDATE', 'OWNERID', 'USERIGHTS', 'NAME', 'PARENT'), true)) { $libs[$libid][strtolower($line)] = rtrim(fgets($h, 4096)); }
			else if ($line == 'START LIBRARY ITEMS') { $itemlib = -1; }
			else if ($line == 'LIBID') { $itemlib = rtrim(fgets($h, 4096)); }
			else if ($line == 'QSETIDS') { $items[$itemlib] = rtrim(fgets($h, 32768)); }
			else if ($line == 'START QUESTION') { $inq = true; $cur = array(); $field = ''; $qs[] = &$cur; unset($cur); $cur = &$qs[count($qs) - 1]; }
			continue;
		}
		if ($line == 'START QUESTION') { unset($cur); $qs[] = array(); $cur = &$qs[count($qs) - 1]; $field = ''; continue; }
		$map = array('DESCRIPTION' => 'description', 'QID' => 'qid', 'UQID' => 'uqid', 'LASTMOD' => 'lastmod', 'AUTHOR' => 'author', 'OWNERID' => 'ownerid',
			'USERIGHTS' => 'userights', 'CONTROL' => 'control', 'QCONTROL' => 'qcontrol', 'QTYPE' => 'qtype', 'QTEXT' => 'qtext', 'ANSWER' => 'answer',
			'SOLUTION' => 'solution', 'SOLUTIONOPTS' => 'solutionopts', 'EXTREF' => 'extref', 'LICENSE' => 'license', 'ANCESTORAUTHORS' => 'ancestorauthors',
			'OTHERATTRIBUTION' => 'otherattribution', 'QIMGS' => 'qimgs');
		if (isset($map[$line])) { $field = $map[$line]; if (!isset($cur[$field])) { $cur[$field] = ''; } continue; }
		if ($field === 'qtype') { $cur['qtype'] .= $line; } else if ($field !== '') { $cur[$field] .= $line . "\n"; }
	}
	fclose($h);
	foreach ($qs as $i => $q) { foreach ($q as $k => $v) { $qs[$i][$k] = rtrim($v); } }
	return array('head' => $head, 'libs' => $libs, 'items' => $items, 'questions' => $qs);
}

//the question blocks of a doc: the sample question ($prefix ''), or its predict-first variant ($prefix 'predict-'), whose fences
//are ```predict-control, ```predict-qtext, ```predict-qtype and ```predict-title (a one-line description for the question list)
function sampleblocks($file, $prefix = '') {
	$doc = file_get_contents($file);
	preg_match('/```' . $prefix . 'control\n(.*?)```/s', $doc, $c);
	preg_match('/```' . $prefix . 'qtext\n(.*?)```/s', $doc, $q);
	preg_match('/```' . $prefix . 'qtype\n(.*?)```/s', $doc, $t);
	preg_match('/```' . $prefix . 'title\n(.*?)```/s', $doc, $d);
	if (empty($c[1]) || empty($q[1])) { fail("$file has no ```{$prefix}control and ```{$prefix}qtext blocks"); }
	if ($prefix !== '' && empty(trim($d[1] ?? ''))) { fail("$file has a predict-first variant but no ```{$prefix}title block"); }
	return array(norm($c[1]), norm($q[1]), trim($t[1] ?? ($prefix === '' ? 'string' : 'multipart')), trim($d[1] ?? ''));
}

//does the doc have a predict-first variant?
function haspredict($file) { return strpos(file_get_contents($file), "```predict-control\n") !== false; }

//1. gather
$sims = array();
foreach (glob($root . '/docs/*-sim.md') as $f) { $sims[] = basename($f, '-sim.md'); }
sort($sims);
if (!$sims) { fail('no docs/*-sim.md found'); }
foreach ($sims as $s) { if (!isset($meta[$s])) { fail("$s has a doc but no entry in \$meta (subject and description) in util/makesimpack.php"); } }
foreach (array_keys($meta) as $s) { if (!in_array($s, $sims, true)) { fail("\$meta lists $s but docs/$s-sim.md does not exist"); } }

$existing = is_file($out) ? parsepack($out) : null;
$oldByUid = array();
if ($existing) { foreach ($existing['questions'] as $q) { $oldByUid[$q['uqid']] = $q; } }
$oldLibByUid = array();
if ($existing) { foreach ($existing['libs'] as $l) { $oldLibByUid[$l['uid']] = $l; } }
$now = time();

//2. libraries: a parent, then one child per subject (in first-seen order)
$subjects = array();
foreach ($sims as $s) { if (!in_array($meta[$s][0], $subjects, true)) { $subjects[] = $meta[$s][0]; } }
$libs = array(1 => array('name' => $parentname, 'parent' => 0));
foreach ($subjects as $i => $sub) { $libs[$i + 2] = array('name' => $sub, 'parent' => 1); }
foreach ($libs as $id => $l) {
	$libs[$id]['uid'] = uid('lib:' . $l['name']);
	$libs[$id]['userights'] = 8;            //open to all, so every teacher can use the questions
	$old = $oldLibByUid[$libs[$id]['uid']] ?? null;
	$same = $old && $old['name'] === $l['name'] && (string) $old['parent'] === (string) $l['parent'];
	$libs[$id]['lastmoddate'] = $same ? $old['lastmoddate'] : $now;
}

//3. questions: every sim's sample first, so their numbers do not change when a variant is added, then the predict-first variants
$questions = array(); $libitems = array();
function addquestion($s, $name, $description, $blocks) {
	global $questions, $libitems, $meta, $subjects, $installname, $ownerid, $oldByUid, $now, $reserved;
	list($control, $qtext, $qtype) = $blocks;
	$n = count($questions);
	$q = array('qid' => $n, 'uqid' => uid('q:' . $name), 'description' => $description, 'author' => $installname, 'ownerid' => $ownerid, 'userights' => 2,
		'control' => $control, 'qcontrol' => '', 'qtype' => $qtype, 'qtext' => $qtext, 'answer' => '', 'solution' => '', 'solutionopts' => 0,
		'extref' => '', 'license' => 1, 'ancestorauthors' => '', 'otherattribution' => '');
	//keep LASTMOD unless this question's content changed
	$old = $oldByUid[$q['uqid']] ?? null;
	$same = $old;
	if ($old) { foreach ($q as $k => $v) { if ((string) ($old[$k] ?? '') !== (string) $v) { $same = false; break; } } }
	$q['lastmod'] = $same ? $old['lastmod'] : $now;
	//refuse anything the importer would mangle
	foreach (array('description', 'control', 'qtext') as $f) {
		foreach (explode("\n", $q[$f]) as $ln => $line) {
			if (in_array($line, $reserved, true)) { fail("$name $f line " . ($ln + 1) . " is exactly '$line', which the importer would take as a section header"); }
			if (strlen($line) > 4000) { fail("$name $f line " . ($ln + 1) . ' is ' . strlen($line) . ' bytes; the importer reads 4096 at a time and would split it'); }
		}
	}
	$questions[] = $q;
	$lib = array_search($meta[$s][0], $subjects, true) + 2;
	$libitems[$lib][] = $n;
}
foreach ($sims as $s) {
	$b = sampleblocks($root . "/docs/$s-sim.md");
	addquestion($s, $s, $meta[$s][1], $b);
}
foreach ($sims as $s) {
	if (!haspredict($root . "/docs/$s-sim.md")) { continue; }
	$b = sampleblocks($root . "/docs/$s-sim.md", 'predict-');
	addquestion($s, $s . ':predict', $b[3], $b);
}

//4. write, in the same layout as admin/exportlib.php
$o = "PACKAGE DESCRIPTION\n" . $packdesc . "\nINSTALLNAME\n" . $installname . "\n";
foreach ($libs as $id => $l) {
	$o .= "\nSTART LIBRARY\nID\n$id\nUID\n{$l['uid']}\nLASTMODDATE\n{$l['lastmoddate']}\nOWNERID\n$ownerid\nUSERIGHTS\n{$l['userights']}\nNAME\n{$l['name']}\nPARENT\n{$l['parent']}\n";
}
foreach ($libitems as $id => $list) { $o .= "\nSTART LIBRARY ITEMS\nLIBID\n$id\nQSETIDS\n" . implode(',', $list) . "\n"; }
foreach ($questions as $q) {
	$o .= "\nSTART QUESTION\nQID\n{$q['qid']}\n";
	foreach (array('uqid' => 'UQID', 'lastmod' => 'LASTMOD', 'description' => 'DESCRIPTION', 'author' => 'AUTHOR', 'ownerid' => 'OWNERID', 'userights' => 'USERIGHTS',
		'control' => 'CONTROL', 'qcontrol' => 'QCONTROL', 'qtype' => 'QTYPE', 'qtext' => 'QTEXT', 'answer' => 'ANSWER', 'solution' => 'SOLUTION',
		'solutionopts' => 'SOLUTIONOPTS', 'extref' => 'EXTREF', 'license' => 'LICENSE', 'ancestorauthors' => 'ANCESTORAUTHORS',
		'otherattribution' => 'OTHERATTRIBUTION') as $k => $name) {
		$o .= "\n$name\n" . $q[$k] . "\n";
	}
}

if ($check) {
	if (!is_file($out)) { fwrite(STDERR, "makesimpack: $out does not exist; run php util/makesimpack.php\n"); exit(1); }
	if (file_get_contents($out) !== $o) { fwrite(STDERR, "makesimpack: docs/sim-starter-pack.imas is out of date; run php util/makesimpack.php and commit it\n"); exit(1); }
	echo "docs/sim-starter-pack.imas is up to date (" . count($questions) . " questions, " . count($libs) . " libraries)\n";
	exit(0);
}
file_put_contents($out, $o);
echo "wrote docs/sim-starter-pack.imas: " . count($questions) . " questions in " . count($libs) . " libraries, " . strlen($o) . " bytes\n";
