<?php
// The link a teacher gives a class: join.php?cid=2&ekey=maple57. It goes on to the page where a student joins,
// with the class ID and key filled in there. It never adds anyone to a class.
$init_session_start = true;
require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/lefthanddevauth.php';
require_once __DIR__ . '/includes/joinlink.php';

$joining = stemJoining(['joinid' => $_GET['cid'] ?? 0, 'ekey' => $_GET['ekey'] ?? '']);
if (LeftHandDevAuth::accessRequestsEnabled($CFG)) {
    // signing in there goes by way of another site, so the class waits in the session
    $_SESSION['stemjoining'] = $joining;
    header('Location: ' . $GLOBALS['basesiteurl'] . '/requeststudent.php', true, 303);
} else {
    header('Location: ' . $GLOBALS['basesiteurl'] . '/forms.php?action=enroll' . stemJoinQuery($joining), true, 303);
}
