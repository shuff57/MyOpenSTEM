<?php
// "Assign to students" on the question page: shows a hidden assignment to the class with a due date.

require_once "../init.php";
require_once "../includes/parsedatetime.php";
require_once "../includes/TeacherAuditLog.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if (!isset($teacherid) || empty($_SESSION['stemaddtoken'])
    || !hash_equals($_SESSION['stemaddtoken'], (string) ($_POST['token'] ?? ''))) {
    echo _('You can\'t assign this.');
    exit;
}
$stm = $DBH->prepare('SELECT itemorder,date_by_lti FROM imas_assessments WHERE id=? AND courseid=?');
$stm->execute([$aid, $cid]);
$row = $stm->fetch(PDO::FETCH_ASSOC);
if ($row === false || $row['date_by_lti'] > 0) {
    echo _('You can\'t assign this.');
    exit;
}

$back = $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid";
if (trim((string) $row['itemorder']) === '') {
    header('Location: ' . $back . '&stemassign=noquestions');
    exit;
}
$date = (string) ($_POST['duedate'] ?? '');
$time = (string) ($_POST['duetime'] ?? '');
$due = preg_match('/^\d{4}-\d\d-\d\d$/', $date) && preg_match('/^\d\d:\d\d$/', $time) ? parsedatetime($date, $time) : 0;
if ($due <= time()) {
    header('Location: ' . $back . '&stemassign=date');
    exit;
}

$DBH->prepare('UPDATE imas_assessments SET avail=1,startdate=0,enddate=? WHERE id=?')->execute([$due, $aid]);
TeacherAuditLog::addTracking($cid, "Assessment Settings Change", $aid, ['avail' => 1, 'startdate' => 0, 'enddate' => $due]);
header('Location: ' . $GLOBALS['basesiteurl'] . "/course/course.php?cid=$cid&folder=0&stemassigned=$aid");
exit;
