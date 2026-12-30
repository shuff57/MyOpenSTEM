<?php
// Add students by name: the teacher types or pastes a list, and gets each student's sign-in to hand out.

require_once "../init.php";
require_once "../includes/newstudents.php";
require_once "../includes/stemroster.php";
require_once "../includes/joinlink.php";
require_once "../includes/lefthanddevauth.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (!isset($teacherid) || empty($CFG['GEN']['stem_add_students_by_name'])) {
    require_once "../header.php";
    echo '<p>' . _('You can\'t add students to this class here.') . '</p>';
    require_once "../footer.php";
    exit;
}
if (stemInFrame()) {
    require_once "../header.php";
    echo stemOwnTabHtml('addstudents.php?cid=' . $cid);
    require_once "../footer.php";
    exit;
}

$typed = '';
$result = null;
if (isset($_POST['names']) && is_string($_POST['names'])
    && !empty($_SESSION['stemaddtoken']) && hash_equals($_SESSION['stemaddtoken'], (string) ($_POST['token'] ?? ''))) {
    $typed = $_POST['names'];
    $parsed = stemParseNames($typed);
    if (count($parsed['unread']) > 0 || count($parsed['people']) > STEM_MAX_NEW_STUDENTS) {
        // add everyone or no one: a second try would replace a page of passwords
        $result = ['added' => [], 'here' => [], 'failed' => [], 'unread' => $parsed['unread'],
            'toomany' => count($parsed['people']) > STEM_MAX_NEW_STUDENTS];
    } else {
        $result = stemCreateStudents($cid, $parsed['people']);
        $result['unread'] = [];
        $result['toomany'] = false;
    }
    header('Cache-Control: no-store'); // the page shows passwords
}

$stm = $DBH->prepare('SELECT enrollkey,available,allowunenroll FROM imas_courses WHERE id=?');
$stm->execute([$cid]);
$course = $stm->fetch(PDO::FETCH_ASSOC);

$added = $result === null ? 0 : count($result['added']);
$pagetitle = $added > 0 ? sprintf(ngettext('Added %d student', 'Added %d students', $added), $added) : _('Add students');
$curBreadcrumb = $breadcrumbbase . '<a href="course.php?cid=' . $cid . '">' . Sanitize::encodeStringForDisplay($coursename)
    . '</a> &gt; <a href="listusers.php?cid=' . $cid . '">' . _('Students') . '</a> ';
require_once "../header.php";
echo '<div class="breadcrumb">' . $curBreadcrumb . '&gt; ' . _('Add students') . '</div>';
if ($added > 0) {
    // done is the title, so it does not read as one more step
    echo '<div class="pagetitle"><h1 class="stem-added-count"><span aria-hidden="true">&#10003; </span>' . $pagetitle . '</h1></div>';
    // a class that is still being set up has one next step, and the class page counts them the same way
    $stm = $DBH->prepare('SELECT COUNT(*) FROM imas_assessments WHERE courseid=?');
    $stm->execute([$cid]);
    $settingUp = $stm->fetchColumn(0) == 0;
    $next = $settingUp ? ['addassessment.php?cid=' . $cid . '&block=0&tb=b', _('Next: new assignment')] : ['course.php?cid=' . $cid, _('Go to the class')];
    echo stemSignInsHtml($result['added'], $coursename, $next, $settingUp ? stemSetupSaid([true, false, false]) : '',
        _('To fix a name, open the menu (⋯) beside the student and choose Reset password or edit details.'), stemNotAddedHtml($result));
    require_once "../footer.php";
    exit;
}
echo '<div class="pagetitle"><h1>' . $pagetitle . '</h1></div>';
if ($result !== null) {
    echo stemNotAddedHtml($result);
}

// When everybody was already here, the list is just a starting point in case two students share a name.
$alreadyHere = !empty($result['here']) && empty($result['failed']);
echo stemNamesForm($cid, $typed, '<a class="stem-cancel" href="listusers.php?cid=' . $cid . '">' . _('Cancel') . '</a>', $alreadyHere);

// folded until it is wanted; the link to join with is first and here in full, the other ways have pages of their own
echo '<details class="stem-other-ways"><summary><h2>' . _('Other ways to add students') . '</h2></summary>'
    . stemJoinSection($cid, $coursename, $course, LeftHandDevAuth::accessRequestsEnabled($CFG))
    . stemWaysHtml(array_slice(stemOtherWaysToAdd($cid), 1)) . '</details>'
    . '<script src="' . $staticroot . '/javascript/stem-signins.js?v=6" defer></script>';
require_once "../footer.php";
