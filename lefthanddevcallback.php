<?php

$init_session_start = true;
require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/lefthanddevauth.php';

$home = $GLOBALS['basesiteurl'] . '/index.php';
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if (!LeftHandDevAuth::enabled($CFG) || !empty($_SESSION['userid'])) {
    header('Location: ' . $home);
    exit;
}

$request = LeftHandDevAuth::consumeRequest($_GET['state'] ?? null);
$code = $_GET['code'] ?? null;
try {
    if ($request === null || !is_string($code) || $code === '' || isset($_GET['error'])) {
        throw new RuntimeException('Missing or expired LeftHandDev authorization');
    }
    [$subject, $accessToken] = LeftHandDevAuth::exchangeCode(
        $CFG['LEFTHANDDEV'], $GLOBALS['basesiteurl'] . '/lefthanddevcallback.php', $code, $request
    );
    $linkedUser = LeftHandDevAuth::linkedUser($DBH, $subject);
    if ($linkedUser === null && ($request['link_existing'] ?? true) === false &&
        LeftHandDevAuth::studentSignupEnabled($CFG)
    ) {
        [$firstName, $lastName] = LeftHandDevAuth::studentNames($subject, $accessToken);
        $linkedUser = LeftHandDevAuth::provisionStudent(
            $DBH, $subject, $firstName, $lastName, $CFG['GEN']['homelayout'] ?? '|0,1,2||0,1'
        );
    }
} catch (Throwable $error) {
    $_SESSION['lefthanddev_message'] = 'error';
    header('Location: ' . $home);
    exit;
}

$accessRole = LeftHandDevAuth::accessRequestsEnabled($CFG) ? ($request['access_role'] ?? null) : null;
if ($linkedUser === null) {
    LeftHandDevAuth::issuePending('link', $subject, null, $accessRole);
    header('Location: ' . $home . '?lefthanddevlink=1');
    exit;
}

$token = LeftHandDevAuth::issuePending('login', $subject, $linkedUser, $accessRole);
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title><?= _('Continue to MyOpenSTEM') ?></title>
</head>
<body>
    <form id="lefthanddev-login" method="post" action="<?= Sanitize::encodeStringForDisplay($home) ?>">
        <input type="hidden" name="lefthanddevLoginToken" value="<?= Sanitize::encodeStringForDisplay($token) ?>">
        <input type="hidden" name="tzoffset" value="0">
        <input type="hidden" name="tzname" value="">
        <button type="submit"><?= _('Continue to MyOpenSTEM') ?></button>
    </form>
    <script>
        const form = document.getElementById('lefthanddev-login');
        form.elements.tzoffset.value = new Date().getTimezoneOffset();
        form.elements.tzname.value = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
        form.submit();
    </script>
</body>
</html>
