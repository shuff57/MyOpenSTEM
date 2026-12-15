<?php

require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/teachersignup.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
$key = teacherSignupKey($CFG);
if ($key === null || !validTeacherSignupReceipt($key, $_GET['receipt'] ?? null)) {
    header('Location: lefthanddev.php?request=teacher', true, 303);
    exit;
}
$pagetitle = _('Teacher request submitted');
require __DIR__ . '/header.php';
?>
<div class="pagetitle"><h1><?= $pagetitle ?></h1></div>
<p><?= _('Your teacher request is pending review. You can sign in later and check MyOpenSTEM Messages for the decision.') ?></p>
<p><a class="abutton" href="lefthanddev.php?request=teacher"><?= _('Sign in to MyOpenSTEM') ?></a></p>
<?php require __DIR__ . '/footer.php'; ?>
