<?php

$no_session_handler = 'json_error';
$init_csrfp_scope = 'question';
require_once '../init.php';
require_once '../includes/stemstudio.php';
require_once '../includes/stemstudiograding.php';

$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
$token = $_SERVER['HTTP_X_STEM_STUDIO'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !stemStudioIsOwnAssessmentPreview() ||
    $cid < 1 || $aid < 1 || !stemStudioCanGradeWithAi() || empty($_SESSION['stem_grade_preview_token']) ||
    !hash_equals($_SESSION['stem_grade_preview_token'], $token)) {
    stemStudioJson(['error' => _('The grading preview is available in your own instructor preview.')], 403);
    exit;
}

try {
    $assessment = $DBH->prepare('SELECT 1 FROM imas_assessments WHERE id=? AND courseid=? AND ver>=2 AND submitby=?');
    $assessment->execute([$aid, $cid, 'by_question']);
    if (!$assessment->fetchColumn()) {
        stemStudioJson(['error' => _('Assessment not found.')], 404);
        exit;
    }
    $settings = stemStudioSettings($DBH, $aid);
    $info = new AssessInfo($DBH, $aid, $cid);
    $info->loadException($userid, isset($studentid), 0, $latepasshrs, $courseenddate);
    if (isset($studentid)) {
        $info->checkPrereq($userid);
    }
    if (!$settings['document']['grading'] || $info->getSetting('available') !== 'yes') {
        stemStudioJson(['error' => _('The AI grading preview is unavailable for this assessment.')], 403);
        exit;
    }

    $body = json_decode(file_get_contents('php://input', false, null, 0, 4096), true);
    $qn = filter_var($body['question'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $part = filter_var($body['part'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $seed = filter_var($body['seed'] ?? null, FILTER_VALIDATE_INT);
    $tries = filter_var($body['tries'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($qn === false || $part === false || $seed === false || $tries === false) {
        throw new InvalidArgumentException(_('Choose a submitted written response to preview.'));
    }
    $record = new AssessRecord($DBH, $info, false);
    // Both instructor preview modes use the instructor's own assessment record.
    $record->loadRecord($userid, false);
    if (!$record->hasActiveAttempt() || !$record->hasUnsubmittedAttempt()) {
        throw new InvalidArgumentException(_('Open your active preview attempt first.'));
    }
    $version = $record->getStudioQuestionVersion($qn, false)['version'] ?? null;
    if (!$version || (int)$version['seed'] !== $seed || count($version['tries'][$part] ?? []) !== $tries) {
        throw new StemStudioConflict(_('The submission changed. Reload the question to preview its current response.'));
    }
    $info->loadQuestionSettings([$version['qid']], false, false);
    $context = stemStudioManualContext($info, $record, $qn, $part, false);
    if (!$context) {
        throw new InvalidArgumentException(_('Submit a written response for this part first.'));
    }
    stemStudioJson(['suggestion' => stemStudioEvaluateResponse($DBH, $settings, $context, $part)]);
} catch (StemStudioConflict $error) {
    stemStudioJson(['error' => $error->getMessage()], 409);
} catch (InvalidArgumentException | RuntimeException $error) {
    if ($error instanceof PDOException) {
        error_log('MyOpenSTEM grading preview database operation failed');
        stemStudioJson(['error' => _('The grading preview is temporarily unavailable.')], 500);
    } else {
        stemStudioJson(['error' => $error->getMessage()], 422);
    }
} catch (Throwable $error) {
    error_log('MyOpenSTEM grading preview failed: ' . get_class($error));
    stemStudioJson(['error' => _('The grading preview is temporarily unavailable.')], 500);
}
