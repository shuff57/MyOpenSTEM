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

$DBH->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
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
    if (isset($teacherid)) {
        // Match the assessment player's availability for the instructor's own preview.
        $info->overrideAvailable('yes', false);
    }
    if (!$settings['document']['grading'] || $info->getSetting('available') !== 'yes') {
        stemStudioJson(['error' => _('The AI grading preview is unavailable for this assessment.')], 403);
        exit;
    }

    $body = json_decode(file_get_contents('php://input', false, null, 0, 16384), true);
    $action = $body['action'] ?? 'suggest';
    if (!is_array($body) || !in_array($action, ['suggest', 'apply'], true)) {
        throw new InvalidArgumentException(_('Choose a grading preview action.'));
    }
    $apply = $action === 'apply';
    if ($apply) {
        $approval = stemStudioText($body['approval'] ?? '', 40, true);
        $proposal = $_SESSION['stemstudio_preview_proposals'][$approval] ?? null;
        if (!$proposal || $proposal['aid'] !== $aid || $proposal['uid'] !== (int)$userid ||
            $proposal['settings'] !== $settings['revision'] || $proposal['expires'] < time()) {
            throw new StemStudioConflict(_('This preview suggestion expired or its rubric changed. Request a fresh suggestion.'));
        }
        $points = array_key_exists('points', $body) ? $body['points'] : $proposal['points'];
        $feedback = array_key_exists('feedback', $body)
            ? stemStudioText($body['feedback'], 2000, true)
            : $proposal['feedback'];
        $body = $proposal;
    }
    $qn = filter_var($body['question'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $part = filter_var($body['part'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $seed = filter_var($body['seed'] ?? null, FILTER_VALIDATE_INT);
    $tries = filter_var($body['tries'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($qn === false || $part === false || $seed === false || $tries === false) {
        throw new InvalidArgumentException(_('Choose a submitted written response to preview.'));
    }
    $record = new AssessRecord($DBH, $info, false);
    // Both instructor preview modes use the instructor's own assessment record.
    $record->loadRecord($userid, $apply);
    if (!$record->hasActiveAttempt() || !$record->hasUnsubmittedAttempt()) {
        throw new InvalidArgumentException(_('Open your active preview attempt first.'));
    }
    if ($apply) {
        $enrollment = $DBH->prepare('SELECT 1 FROM imas_students WHERE courseid=? AND userid=? FOR UPDATE');
        $enrollment->execute([$cid, $userid]);
        if ($enrollment->fetchColumn()) {
            throw new StemStudioConflict(_('Apply preview scores from your instructor account.'));
        }
        stemStudioLockRubric($DBH, $aid, $proposal['settings']);
    }
    $stored = $record->getStudioQuestionVersion($qn, false);
    $version = $stored['version'] ?? null;
    if (!$version || (int)$version['seed'] !== $seed || count($version['tries'][$part] ?? []) !== $tries ||
        ($apply && $stored['startTime'] !== $proposal['startTime'])) {
        throw new StemStudioConflict(_('The submission changed. Reload the question to preview its current response.'));
    }
    $info->loadQuestionSettings($apply ? 'all' : [$version['qid']], false, false);
    $context = stemStudioManualContext($info, $record, $qn, $part, false);
    if ($apply) {
        if (!$context || !hash_equals($proposal['hash'], $context['hash'])) {
            throw new StemStudioConflict(_('The response or grade changed. Request a fresh suggestion.'));
        }
        stemStudioSaveRubricGrade($record, $context, $part, $points, $feedback);
        unset($_SESSION['stemstudio_preview_proposals'][$approval]);
        stemStudioJson(['applied' => true]);
        exit;
    }
    if (!$context) {
        throw new InvalidArgumentException(_('Submit a written response for this part first.'));
    }
    $suggestion = stemStudioEvaluateResponse($DBH, $settings, $context, $part);
    $approval = bin2hex(random_bytes(20));
    $proposals = $_SESSION['stemstudio_preview_proposals'] ?? [];
    $proposals[$approval] = ['uid' => (int)$userid, 'aid' => $aid, 'question' => $qn, 'part' => $part,
        'seed' => $seed, 'tries' => $tries, 'startTime' => $stored['startTime'],
        'hash' => $context['hash'], 'settings' => $settings['revision'],
        'points' => $suggestion['points'], 'feedback' => $suggestion['feedback'], 'expires' => time() + 3600];
    $_SESSION['stemstudio_preview_proposals'] = array_slice($proposals, -30, null, true);
    stemStudioJson(['suggestion' => $suggestion + ['approval' => $approval]]);
} catch (StemStudioConflict $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    stemStudioJson(['error' => $error->getMessage()], 409);
} catch (InvalidArgumentException | RuntimeException $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    if ($error instanceof PDOException) {
        error_log('MyOpenSTEM grading preview database operation failed');
        stemStudioJson(['error' => _('The grading preview is temporarily unavailable.')], 500);
    } else {
        stemStudioJson(['error' => $error->getMessage()], 422);
    }
} catch (Throwable $error) {
    if ($DBH->inTransaction()) {
        $DBH->rollBack();
    }
    error_log('MyOpenSTEM grading preview failed: ' . get_class($error));
    stemStudioJson(['error' => _('The grading preview is temporarily unavailable.')], 500);
}
