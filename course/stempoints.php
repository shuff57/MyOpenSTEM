<?php
// "Change points" on the question page of an assignment students have started: saves the new points and
// re-totals every student's score, the same way a question's own settings do (modquestion2.php).

require_once "../init.php";
require_once "../includes/TeacherAuditLog.php";
require_once "../includes/updateptsposs.php";
require_once "../assess2/AssessHelpers.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if (!isset($teacherid) || empty($_SESSION['stemaddtoken'])
    || !hash_equals($_SESSION['stemaddtoken'], (string) ($_POST['token'] ?? ''))) {
    echo _('You can\'t change these points.');
    exit;
}

$given = is_array($_POST['pts'] ?? null) ? $_POST['pts'] : [];
$back = $GLOBALS['basesiteurl'] . "/course/addquestions2.php?cid=$cid&aid=$aid";

$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$DBH->beginTransaction();
try {
    $stm = $DBH->prepare('SELECT itemorder,defpoints FROM imas_assessments WHERE id=? AND courseid=? AND ver>1 FOR UPDATE');
    $stm->execute([$aid, $cid]);
    $assignment = $stm->fetch(PDO::FETCH_ASSOC);
    if ($assignment === false) {
        $DBH->rollBack();
        echo _('You can\'t change these points.');
        exit;
    }
    $default = (int) $assignment['defpoints'];
    $stm = $DBH->prepare('SELECT id,points FROM imas_questions WHERE assessmentid=? AND withdrawn=0');
    $stm->execute([$aid]);
    $old = $stm->fetchAll(PDO::FETCH_KEY_PAIR);

    $changed = false;
    $save = $DBH->prepare('UPDATE imas_questions SET points=? WHERE id=?');
    foreach (explode(',', (string) $assignment['itemorder']) as $item) {
        $members = explode('~', $item);
        $uses = strpos($members[0], '|') === false ? 1 : (int) array_shift($members);
        // the questions of a group that uses only some of them are all worth the same, so one box speaks for them;
        // in a group that uses them all, each has its own (modquestion2.php does the same)
        $shared = $uses < count($members);
        foreach (array_intersect($members, array_map('strval', array_keys($given))) as $said) {
            $points = $given[$said];
            if (!is_string($points) || !preg_match('/^\d{1,4}$/', $points) || (int) $points > 9998) {
                $DBH->rollBack();
                header('Location: ' . $back . '&stempoints=wrong');
                exit;
            }
            $stored = (int) $points === $default ? 9999 : (int) $points;
            foreach ($shared ? $members : [$said] as $qid) {
                if (!isset($old[$qid]) || ((int) $old[$qid] === 9999 ? $default : (int) $old[$qid]) === (int) $points) {
                    continue;
                }
                $save->execute([$stored, $qid]);
                TeacherAuditLog::addTracking($cid, "Question Settings Change", $qid,
                    ['aid' => $aid, 'points' => ['old' => $old[$qid], 'new' => $stored]]);
                $changed = true;
            }
            if ($shared) {
                break;
            }
        }
    }
    if ($changed) {
        updatePointsPossible($aid, $assignment['itemorder'], $default);
        // a teacher's or tutor's own try-out holds the old points
        foreach (['imas_teachers', 'imas_tutors'] as $staff) {
            $DBH->prepare("DELETE iar FROM imas_assessment_records AS iar JOIN $staff AS usr
                ON usr.userid=iar.userid AND usr.courseid=? WHERE iar.assessmentid=?")->execute([$cid, $aid]);
        }
        AssessHelpers::retotalAll($cid, $aid, true, false, '', false);
    }
    $DBH->commit();
} catch (PDOException $e) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    error_log($e->getMessage());
    header('Location: ' . $back . '&stempoints=failed');
    exit;
}
header('Location: ' . $back . ($changed ? '&stempoints=saved' : ''));
exit;
