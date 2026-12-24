<?php
// Add students by name: the teacher types or pastes a list, and gets each student's sign-in to hand out.

require_once "../init.php";
require_once "../includes/newstudents.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (!isset($teacherid) || empty($CFG['GEN']['stem_add_students_by_name'])) {
    require_once "../header.php";
    echo '<p>' . _('You can\'t add students to this class here.') . '</p>';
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
        $typed = '';
    }
    header('Cache-Control: no-store'); // the page shows passwords
}

$stm = $DBH->prepare('SELECT enrollkey,available FROM imas_courses WHERE id=?');
$stm->execute([$cid]);
$course = $stm->fetch(PDO::FETCH_ASSOC);

$pagetitle = _('Add students');
$curBreadcrumb = $breadcrumbbase . '<a href="course.php?cid=' . $cid . '">' . Sanitize::encodeStringForDisplay($coursename)
    . '</a> &gt; <a href="listusers.php?cid=' . $cid . '">' . _('Students') . '</a> ';
require_once "../header.php";
echo '<div class="breadcrumb">' . $curBreadcrumb . '&gt; ' . $pagetitle . '</div>';
echo '<div class="pagetitle"><h1>' . $pagetitle . '</h1></div>';

if ($result !== null) {
    echo stemNewStudentsHtml($result, $GLOBALS['basesiteurl'], $cid, $coursename);
}

if ($result === null || count($result['unread']) > 0 || $result['toomany']) {
    echo '<form method="post" action="addstudents.php?cid=' . $cid . '" class="stem-add-students">';
    echo '<input type="hidden" name="token" value="' . $_SESSION['stemaddtoken'] . '">';
    echo '<label for="names">' . _('Type or paste your students\' names, one on each line') . '</label>';
    echo '<p id="nameshelp">' . _('First name, then last name. You can also type Lopez, Ana, or paste first and last name columns from a spreadsheet. As you type, you see how each name will be read, before any account is made.') . '</p>';
    echo '<textarea id="names" name="names" rows="8" aria-describedby="nameshelp" placeholder="Ana Lopez&#10;Ben Carter" required>'
        . Sanitize::encodeStringForDisplay($typed) . '</textarea>';
    // shows how each line will be split, the way stemParseNames reads it, before any account exists
    echo '<div class="stem-name-preview" hidden><p role="status" data-one="' . _('1 name, read as') . '" data-many="' . _('%d names, read as')
        . '" data-bad="' . _('needs a first and a last name') . '" data-first="' . _('First name') . '" data-last="' . _('Last name')
        . '"></p><table><thead><tr><th scope="col">' . _('First name') . '</th><th scope="col">' . _('Last name')
        . '</th></tr></thead><tbody></tbody></table></div>';
    echo '<p><button type="submit" class="primary">' . _('Add students') . '</button></p></form>';
    echo '<script src="' . $staticroot . '/javascript/stem-name-preview.js?v=122323"></script>';
}

if ($result === null) {
    echo '<section class="stem-join-own"><h2>' . _('Or let students join on their own') . '</h2>';
    if ($course['available'] == 0 || $course['available'] == 2) {
        $key = trim(explode(';', $course['enrollkey'])[0]);
        echo '<p>' . _('Students make their own account and join. Give them these:') . '</p><dl>';
        echo '<dt>' . _('Web address') . '</dt><dd>' . Sanitize::encodeStringForDisplay($GLOBALS['basesiteurl']);
        require_once __DIR__ . '/../includes/lefthanddevauth.php';
        // the same test as the sign-in page: does it offer "Create a student account" or another way in
        $lhd = !empty($CFG['LEFTHANDDEV']) && LeftHandDevAuth::enabled($CFG) && LeftHandDevAuth::accessRequestsEnabled($CFG);
        if (!$lhd) { // a short address and the link to press is easier to copy down
            echo '</dd><dt>' . _('Then press') . '</dt><dd>' . _('Create a student account') . '</dd>';
        } else {
            echo '/forms.php?action=newuser</dd>';
        }
        echo '<dt>' . _('Class ID') . '</dt><dd>' . $cid . '</dd>';
        echo '<dt>' . _('Class key') . '</dt><dd>'
            . ($key === '' ? _('None needed') : Sanitize::encodeStringForDisplay($key)) . '</dd></dl>';
    } else {
        echo '<p>' . _('This class is closed to new students. You can open it in Course Settings.') . '</p>';
    }
    echo '</section>';
}
require_once "../footer.php";
