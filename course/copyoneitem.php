<?php
//IMathAS:  Copy One Course Item
//(c) 2006 David Lippman

/*** master php includes *******/
require_once "../init.php";
require_once "../includes/copyiteminc.php";
require_once "../includes/htmlutil.php";

if (!isset($teacherid)) {
	echo "You need to log in as a teacher to access this page";
	exit;
}

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['copyid']) || !is_string($_POST['copyid'])) { // an address alone copies nothing
	header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid");
	exit;
}
$tocopy = $_POST['copyid'];
if (isset($_POST['noappend'])) {
	$_POST['append'] = "";
} else {
	$_POST['append'] = " (Copy)";
}
$_POST['ctc'] = $cid;
$sourcecid = $cid;

$gbcats = array();
$stm = $DBH->prepare("SELECT id FROM imas_gbcats WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$gbcats[$row[0]] = $row[0];
}
$outcomes = array();
$stm = $DBH->prepare("SELECT id FROM imas_outcomes WHERE courseid=:courseid");
$stm->execute(array(':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	$outcomes[$row[0]] = $row[0];
}


$stemcopied = null; // what was made, and where it stands in the class
function copysubone(&$items,$parent,$copyinside,&$addtoarr) {
	global $blockcnt,$tocopy, $gbcats, $outcomes, $blockidmap, $stemcopied;
	foreach ($items as $k=>$item) {
		if (is_array($item)) {
			if (($parent.'-'.($k+1)==$tocopy) || $copyinside) { //copy block
				$newblock = array();
				$newblock['name'] = $item['name'].$_POST['append'];
				$newblock['id'] = $blockcnt;
				$blockcnt++;
				$blockidmap[$item['id']] = $newblock['id'];
				$newblock['startdate'] = $item['startdate'];
				$newblock['enddate'] = $item['enddate'];
				$newblock['avail'] = $item['avail'];
				$newblock['SH'] = $item['SH'];
				$newblock['colors'] = $item['colors'];
				$newblock['fixedheight'] = $item['fixedheight'];
				$newblock['grouplimit'] = $item['grouplimit'];
				$newblock['items'] = array();
				if (count($item['items'])>0) {
					copysubone($items[$k]['items'],$parent.'-'.($k+1),true,$newblock['items']);
				}
				if (!$copyinside) {
					array_splice($items,$k+1,0,array($newblock));
					$stemcopied = ['cid'=>$GLOBALS['cid'], 'block'=>$newblock['id'], 'loc'=>$parent.'-'.($k+2)];
					$stemcopied = ['cid'=>$GLOBALS['cid'], 'block'=>$newblock['id'], 'loc'=>$parent.'-'.($k+2)];
					return 0;
				} else {
					$addtoarr[] = $newblock;
				}
			} else {
				if (count($item['items'])>0) {
					$nothin = array();
					copysubone($items[$k]['items'],$parent.'-'.($k+1),false,$nothin);
				}
			}
		} else {
			if ($item==$tocopy || $copyinside) {
				$newitem = copyitem($item,$gbcats,isset($_POST['hidden']));
				if (!$copyinside) {
					array_splice($items,$k+1,0,$newitem);
					$stemcopied = ['cid'=>$GLOBALS['cid'], 'item'=>$newitem, 'loc'=>$parent];
					$stemcopied = ['cid'=>$GLOBALS['cid'], 'item'=>$newitem, 'loc'=>$parent];
					return 0;
				} else {
					$addtoarr[] = $newitem;
				}
			}
		}
	}
}
$stm = $DBH->prepare("SELECT blockcnt,itemorder,dates_by_lti FROM imas_courses WHERE id=:id");
$stm->execute(array(':id'=>$cid));
list($blockcnt, $itemorder, $datesbylti) = $stm->fetch(PDO::FETCH_NUM);
$items = unserialize($itemorder);
$DBH->beginTransaction();

$notimportant = array();
copysubone($items,'0',false,$notimportant);
applyCourseLinkRemap($sourcecid);
copyrubrics();
$itemorder = serialize($items);
$stm = $DBH->prepare("UPDATE imas_courses SET itemorder=:itemorder,blockcnt=:blockcnt WHERE id=:id");
$stm->execute(array(':itemorder'=>$itemorder, ':blockcnt'=>$blockcnt, ':id'=>$cid));
$DBH->commit();

if ($stemcopied !== null) {
	$_SESSION['stemcopied'] = $stemcopied; // said once, on the class page
}
$btf = isset($_GET['btf']) ? '&folder=' . Sanitize::encodeUrlParam($_GET['btf']) : '';
header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid$btf");
?>
