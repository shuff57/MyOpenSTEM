<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$url = parse_url($argv[1] ?? '');
if (empty($url['host'])) {
    fwrite(STDERR, "Pass the MyOpenSTEM base URL as the first argument.\n");
    exit(1);
}

chdir(__DIR__);
$_SERVER['HTTP_HOST'] = $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
$_SERVER['HTTPS'] = ($url['scheme'] ?? '') === 'https' ? 'on' : 'off';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once '../init_without_validate.php';

// Supply display preferences for the question renderer without opening a web session.
$display = ['mathdisp' => 9, 'graphdisp' => 1, 'drawentry' => 1, 'useed' => 1, 'useeqed' => 1, 'livepreview' => 0];
$_SESSION = ['userprefs' => $display] + $display;
require_once '../includes/stemstudio.php';
require_once '../includes/stemgradequeue.php';

$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
try {
    $job = stemGradeQueueClaim($DBH);
    if ($job === null) {
        exit(2);
    }
    $userid = (int)$job['studentid']; // setseed('userid') uses the submitting student's seed.
    stemGradeQueueProcess($DBH, $job);
} catch (Throwable $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    error_log('MyOpenSTEM grade worker failed: ' . get_class($error) . ' (' . $error->getCode() . ')');
    exit(1);
}
