<?php

$init_session_start = true;
require_once __DIR__ . '/init_without_validate.php';
require_once __DIR__ . '/includes/lefthanddevauth.php';

$home = $GLOBALS['basesiteurl'] . '/index.php';
$accessRole = LeftHandDevAuth::accessRequestsEnabled($CFG) &&
    LeftHandDevAuth::accessRequestPath($_GET['request'] ?? null) !== null ? $_GET['request'] : null;
if (!LeftHandDevAuth::enabled($CFG) || !empty($_SESSION['userid'])) {
    header('Location: ' . ($accessRole === null ? $home : $GLOBALS['basesiteurl'] . LeftHandDevAuth::accessRequestPath($accessRole)));
    exit;
}

header('Cache-Control: no-store');
header('Location: ' . LeftHandDevAuth::start(
    $CFG['LEFTHANDDEV']['client_id'],
    $GLOBALS['basesiteurl'] . '/lefthanddevcallback.php',
    ($_GET['link'] ?? null) === '1',
    $accessRole
));
