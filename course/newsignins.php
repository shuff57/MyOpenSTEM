<?php
// New sign-in cards for students already in the class, from the roster's ticked students. Passwords are kept
// only as hashes, so a card can't be printed again: it takes a new temporary password, made here and shown once.

require_once "../init.php";
require_once "../includes/newstudents.php";

$cid = Sanitize::courseId($_GET['cid'] ?? 0);
if (!isset($teacherid)) {
    require_once "../header.php";
    echo '<p>' . _('You need to log in as a teacher to access this page') . '</p>';
    require_once "../footer.php";
    exit;
}
$ticked = is_array($_POST['checked'] ?? null) ? array_filter($_POST['checked'], 'is_scalar') : [];
if (count($ticked) == 0) {
    header('Location: ' . $GLOBALS['basesiteurl'] . "/course/listusers.php?cid=$cid&r=" . Sanitize::randomQueryStringParam());
    exit;
}

// the session cookie is sent with cross-site requests, so the change carries its own token. It works once:
// loading the page again asks again instead of making yet another set of passwords.
$make = isset($_SESSION['stemsignintoken']) && hash_equals($_SESSION['stemsignintoken'], (string) ($_POST['token'] ?? ''));
$_SESSION['stemsignintoken'] = bin2hex(random_bytes(16));
$result = stemNewPasswords($cid, $ticked, $make);
$count = count($result['made']);
header('Cache-Control: no-store'); // the page shows passwords

$done = $make && $count > 0;
$pagetitle = $done ? sprintf(ngettext('New password for %d student', 'New passwords for %d students', $count), $count) : _('New sign-in cards');
require_once "../header.php";
echo '<div class="breadcrumb">' . $breadcrumbbase . '<a href="course.php?cid=' . $cid . '">' . Sanitize::encodeStringForDisplay($coursename)
    . '</a> &gt; <a href="listusers.php?cid=' . $cid . '">' . _('Students') . '</a> &gt; ' . _('New sign-in cards') . '</div>';
echo '<div class="pagetitle"><h1' . ($done ? ' class="stem-added-count"><span aria-hidden="true">&#10003; </span>' : '>') . $pagetitle . '</h1>'
    . ($done ? '<p class="subtitle">' . Sanitize::encodeStringForDisplay($coursename) . '</p>' : '') . '</div>';
if (count($result['not']) > 0) {
    echo '<p class="noticetext">' . sprintf(_('Left as they are, because you can’t change the password of these accounts: %s'),
        Sanitize::encodeStringForDisplay(implode(', ', $result['not']))) . '</p>';
}
if ($done) {
    echo stemSignInsHtml($result['made'], $coursename, ['listusers.php?cid=' . $cid, _('Back to your students')]);
} else if ($count == 0) {
    echo '<p><a class="abutton" href="listusers.php?cid=' . $cid . '">' . _('Back to your students') . '</a></p>';
} else {
    echo '<form method="post" action="newsignins.php?cid=' . $cid . '" class="stem-new-signins"><input type="hidden" name="token" value="' . $_SESSION['stemsignintoken'] . '">';
    echo '<p>' . ngettext('This student gets a new temporary password to hand out. The one they use now stops working right away.',
        'These students get new temporary passwords to hand out. The ones they use now stop working right away.', $count) . '</p><ul>';
    foreach ($result['made'] as $s) {
        echo '<li><input type="hidden" name="checked[]" value="' . intval($s['id']) . '"><span class="pii-full-name">'
            . Sanitize::encodeStringForDisplay($s['first'] . ' ' . $s['last']) . '</span></li>';
    }
    echo '</ul><p>' . _('They choose their own password after they sign in. Their work and scores stay as they are.') . '</p>';
    echo '<p class="stem-stack stem-add-do"><button type="submit" class="primary">' . ngettext('Make a new password', 'Make new passwords', $count)
        . '</button> <a href="listusers.php?cid=' . $cid . '">' . _('Cancel') . '</a></p></form>';
}
require_once "../footer.php";
