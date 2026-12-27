<?php
//IMathAS:  View login record
//(c) 2011 David Lippman

require_once "../init.php";


$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
if (isset($studentid)) {
	$uid = $userid;
} else if (isset($teacherid) || isset($tutorid)) {
	$uid = Sanitize::onlyInt($_GET['uid'] ?? 0);
} else {
	exit;
}

$curBreadcrumb = $breadcrumbbase;
if (empty($_COOKIE['fromltimenu'])) {
    $curBreadcrumb .= " <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> &gt; ";
}
$from = '';
if (isset($teacherid)) {
	if (isset($_GET['from']) && $_GET['from']=='gb') {
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid&stu=0\">Gradebook</a> &gt; ";
		$curBreadcrumb .= " <a href=\"gradebook.php?cid=$cid&stu=$uid\">"._('Grades')."</a> &gt; ";
        $from = '&from=gb';
	} else {
		$curBreadcrumb .= " <a href=\"listusers.php?cid=$cid\">"._('Students')."</a> &gt; ";
	}
}
$curBreadcrumb .= _("Sign-in log")."\n";
$pagetitle = _("Sign-in log");
require_once "../header.php";
echo "<div class=\"breadcrumb\">$curBreadcrumb</div>";



echo '<div id="headerloginlog" class="pagetitle"><h1>'.$pagetitle. '</h1></div>';
echo '<div class="cpmid"><a href="viewactionlog.php?cid='.$cid.'&uid='.$uid.$from.'">'._('Activity log').'</a></div>';
$stm = $DBH->prepare("SELECT iu.LastName,iu.FirstName FROM imas_users AS iu
	JOIN imas_students AS istu ON istu.userid=iu.id WHERE iu.id=:id AND istu.courseid=:cid");
$stm->execute(array(':id'=>$uid, ':cid'=>$cid));
$row = $stm->fetch(PDO::FETCH_NUM);
if ($row === false) {
	echo 'Invalid uid';
	exit;
}
echo '<p class="stem-state">' . sprintf(_('For %s'), '<strong class="pii-full-name">' . Sanitize::encodeStringForDisplay($row[1] . ' ' . $row[0]) . '</strong>') . '</p>';
echo '<ul class="nomark">';
$stm = $DBH->prepare("SELECT logintime,lastaction FROM imas_login_log WHERE userid=:userid AND courseid=:courseid ORDER BY logintime DESC");
$stm->execute(array(':userid'=>$uid, ':courseid'=>$cid));
while ($row = $stm->fetch(PDO::FETCH_NUM)) {
	echo '<li>'.stemDate($row[0]);
	if ($row[1]>0) {
		echo ', '.sprintf(_('for about %d minutes'), round(($row[1]-$row[0])/60));
	}
	echo '</li>';
}

echo '</ul>';
require_once "../footer.php";

?>
