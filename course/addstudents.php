<?php
// Add students by name: the teacher types or pastes a list, and gets each student's sign-in to hand out.

require_once "../init.php";
require_once "../includes/newstudents.php";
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

// the session cookie is sent with cross-site requests, so this form carries its own token
if (empty($_SESSION['stemaddtoken'])) {
    $_SESSION['stemaddtoken'] = bin2hex(random_bytes(16));
}
$typed = '';
$result = null;
if (isset($_POST['names']) && is_string($_POST['names'])
    && hash_equals($_SESSION['stemaddtoken'], (string) ($_POST['token'] ?? ''))) {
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
    echo '<div class="pagetitle"><h1 class="stem-added-count"><span aria-hidden="true">&#10003; </span>' . $pagetitle . '</h1><p class="subtitle">'
        . Sanitize::encodeStringForDisplay($coursename) . '</p></div>';
    echo stemNotAddedHtml($result);
    echo stemSignInsHtml($result['added'], $coursename, ['course.php?cid=' . $cid, _('Next: make an assignment')]);
    require_once "../footer.php";
    exit;
}
echo '<div class="pagetitle"><h1>' . $pagetitle . '</h1></div>';
if ($result !== null) {
    echo stemNotAddedHtml($result);
}

echo '<form method="post" action="addstudents.php?cid=' . $cid . '" class="stem-add-students">';
echo '<input type="hidden" name="token" value="' . $_SESSION['stemaddtoken'] . '">';
echo '<div class="stem-add-box"><div><label for="names">' . _('Type or paste your students’ names') . '</label>';
echo '<p id="nameshelp">' . _('One student per line. Pasting from a spreadsheet works too.') . '</p>';
echo '<textarea id="names" name="names" rows="9" aria-describedby="nameshelp" placeholder="Ana Lopez&#10;Ben Carter" autocomplete="off" spellcheck="false" required>'
    . Sanitize::encodeStringForDisplay($typed) . '</textarea></div>';
// shows how each line will be split, the way stemParseNames reads it, before any account exists
echo '<div class="stem-name-preview"><p role="status" data-none="' . _('Names will appear here') . '" data-one="' . _('1 name, read as') . '" data-many="' . _('%d names, read as')
    . '" data-bad="' . _('needs a first and a last name') . '">' . _('Names will appear here') . '</p><table hidden><thead><tr><th scope="col">'
    . _('First name') . '</th><th scope="col">' . _('Last name') . '</th></tr></thead><tbody></tbody></table></div></div>';
echo '<p>' . _('We make a username and password for each student. You print them next.') . '</p>';
echo '<p class="stem-stack stem-add-do"><button type="submit" class="primary">' . _('Add students') . '</button> <a href="listusers.php?cid=' . $cid . '">'
    . _('Cancel') . '</a></p></form>';
echo '<script src="' . $staticroot . '/javascript/stem-name-preview.js?v=122424"></script>';

echo stemJoinSection($cid, $coursename, $course, LeftHandDevAuth::accessRequestsEnabled($CFG));
echo '<script src="' . $staticroot . '/javascript/stem-signins.js?v=1" defer></script>';
require_once "../footer.php";
