<?php
if (PHP_SAPI !== 'cli') exit(2);
//Runs inside the app container, after the pack has been imported (see sim_pack_import.py). Reads what the importer
//stored in the real database, and renders every imported question from its database row through the real question
//engine. Prints one JSON object per line:
//  {libraries:[{id,name,parent,userights,deleted}]}              all libraries with a pack UID (>= 9e15)
//  {sim, row:{...}, libs:[names]}                                 the stored question and the libraries holding it
//  {sim, seed, errors, scripts, deferred, box}                    one render of it, for 3 spread seeds
//  {noise}                                                        anything the engine echoed
chdir('/var/www/html');
require '/var/www/html/config.php';          //the real MySQL handle, $DBH
$mysql = $DBH;
define('SIM_NAME', 'projectile');           //sim_engine.php boots the engine and loads this one library
require __DIR__ . '/sim_engine.php';        //(it replaces $DBH with an in-memory stub; the engine itself needs no database)
$sims = array_slice($argv, 1);   //question keys: a sim name (its sample question) or <sim>:predict (its predict-first variant)
foreach ($sims as $s) { require_once '/var/www/html/assessment/libs/' . explode(':', $s)[0] . '.php'; }

echo json_encode(array('libraries' => $mysql->query('SELECT id,name,parent,userights,deleted FROM imas_libraries WHERE uniqueid >= 9000000000000000 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC))) . "\n";

$q = $mysql->prepare('SELECT * FROM imas_questionset WHERE uniqueid=?');
$li = $mysql->prepare('SELECT l.name FROM imas_library_items li JOIN imas_libraries l ON l.id=li.libid WHERE li.qsetid=? AND li.deleted=0');
foreach ($sims as $s) {
	$q->execute(array((string) (9000000000000000 + crc32('q:' . $s))));   //the uid is made from the key, as util/makesimpack.php does
	$row = $q->fetch(PDO::FETCH_ASSOC);
	if (!$row) { echo json_encode(array('sim' => $s, 'missing' => true)) . "\n"; continue; }
	$li->execute(array($row['id']));
	echo json_encode(array('sim' => $s, 'libs' => $li->fetchAll(PDO::FETCH_COLUMN),
		'row' => array_intersect_key($row, array_flip(array('description', 'qtype', 'control', 'qtext', 'author', 'userights', 'deleted', 'license'))))) . "\n";
	foreach (engineSeeds(3) as $seed) {
		$d = engineShow($row, $seed);
		$scripts = engineScripts($d);
		$html = engineFiltered($d);
		echo json_encode(array('sim' => $s, 'seed' => $seed, 'errors' => $d['errors'], 'scripts' => count($scripts),
			'deferred' => isset($scripts[0]) && strpos($scripts[0], 'initstack.push(function(){') === 0,
			//one answer box for a sample question; a predict-first variant has part 1 (qn1000) and part 2 (qn1001)
			'box' => strpos($s, ':predict') === false ? strpos($html, 'id="qn0"') !== false
				: (strpos($html, 'id="qn1000"') !== false && strpos($html, 'id="qn1001"') !== false))) . "\n";
	}
}
echo json_encode(array('noise' => $engineNoise)) . "\n";
