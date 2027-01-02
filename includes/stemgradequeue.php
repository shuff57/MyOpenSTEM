<?php

require_once __DIR__ . '/stemstudiograding.php';
require_once __DIR__ . '/inbox.php';

function stemGradeQueueStart(PDO $db, int $aid, int $owner, int $revision, array $items, bool $refresh = false): void {
    if (!$items) {
        return;
    }
    $insert = $db->prepare('INSERT IGNORE INTO imas_stem_grade_queue
        (assessmentid,ownerid,studentid,questionnum,partnum,rubric_revision,response_hash,run_after) VALUES (?,?,?,?,?,?,?,?)');
    $update = $db->prepare("UPDATE imas_stem_grade_queue SET state='queued', rubric_revision=?, response_hash=?, run_after=?,
        claim=NULL, retries=0, suggestion=NULL, error=NULL
        WHERE assessmentid=? AND ownerid=? AND studentid=? AND questionnum=? AND partnum=?
        AND (rubric_revision<>? OR response_hash<>? OR state IN ('paused','failed')
            OR (state='stopping' AND run_after<=?) OR (state='ready' AND ?=1))");
    $now = time();
    $db->beginTransaction();
    stemStudioLockRubric($db, $aid, $revision);
    foreach ($items as $item) {
        $key = [$aid, $owner, $item['uid'], $item['question'], $item['part']];
        $hash = $item['responseHash'];
        $insert->execute([...$key, $revision, $hash, $now]);
        if ($insert->rowCount() === 0) {
            $update->execute([$revision, $hash, $now, ...$key, $revision, $hash, $now, (int)$refresh]);
        }
    }
    if (!$refresh) {
        $pending = $db->prepare("SELECT 1 FROM imas_stem_grade_queue WHERE assessmentid=? AND ownerid=? AND rubric_revision=?
            AND state IN ('queued','running') LIMIT 1");
        $pending->execute([$aid, $owner, $revision]);
        if ($pending->fetchColumn()) {
            $notice = stemStudioLoad($db, $aid, $owner, 'gradeNotice');
            if (($notice['document']['rubricRevision'] ?? null) !== $revision) {
                stemStudioSave($db, $aid, $owner, 'gradeNotice', $notice['revision'], ['rubricRevision' => $revision]);
            }
        }
    }
    $db->commit();
}

function stemGradeQueueClearNotice(PDO $db, int $aid, int $owner): void {
    $delete = $db->prepare("DELETE FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind='gradeNotice'");
    $delete->execute([$aid, $owner]);
}

function stemGradeQueuePause(PDO $db, int $aid, int $owner): void {
    $db->beginTransaction();
    stemStudioLockRubric($db, $aid);
    $stmt = $db->prepare("UPDATE imas_stem_grade_queue
        SET state=IF(state='running' AND run_after>?, 'stopping', 'paused')
        WHERE assessmentid=? AND ownerid=? AND state IN ('queued','running')");
    $stmt->execute([time(), $aid, $owner]);
    stemGradeQueueClearNotice($db, $aid, $owner);
    $db->commit();
}

function stemGradeQueueStatus(PDO $db, int $aid, int $owner, int $revision): array {
    $stmt = $db->prepare("SELECT studentid,questionnum,partnum,response_hash,run_after,
        IF(state='stopping' AND run_after<=?, 'paused', state) AS state, claim, suggestion, error
        FROM imas_stem_grade_queue WHERE assessmentid=? AND ownerid=? AND rubric_revision=? ORDER BY id");
    $stmt->execute([time(), $aid, $owner, $revision]);
    $items = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $item = ['uid' => (int)$row['studentid'], 'question' => (int)$row['questionnum'], 'part' => (int)$row['partnum'],
            'responseHash' => $row['response_hash'], 'state' => $row['state'], 'error' => $row['error']];
        if ($row['state'] === 'ready') {
            $item['suggestion'] = json_decode($row['suggestion'], true, 16, JSON_THROW_ON_ERROR) + ['token' => $row['claim']];
        } else if ($row['state'] === 'queued' && $row['run_after'] > time()) {
            $item['retryAt'] = (int)$row['run_after'];
        }
        $items[] = $item;
    }
    return $items;
}

function stemGradeQueueApply(PDO $db, AssessInfo $info, array $settings, int $owner, string $token, $points, string $feedback): void {
    $stmt = $db->prepare("SELECT id, studentid AS uid, questionnum AS qn, partnum AS part,
        rubric_revision AS settings, response_hash AS hash FROM imas_stem_grade_queue
        WHERE assessmentid=? AND ownerid=? AND state='ready' AND claim=?");
    $stmt->execute([$info->getAssessmentId(), $owner, $token]);
    $proposal = $stmt->fetch(PDO::FETCH_ASSOC);
    $stale = _('This saved suggestion changed. Reload the response before applying a score.');
    if (!$proposal) {
        throw new StemStudioConflict($stale);
    }
    foreach (['uid', 'qn', 'part', 'settings'] as $field) {
        $proposal[$field] = (int)$proposal[$field];
    }
    stemStudioApplyProposal($db, $info, $settings, $proposal, $points, $feedback, function () use ($db, $proposal, $token, $stale) {
        // Consume the saved suggestion in the same transaction as the grade change.
        $delete = $db->prepare("DELETE FROM imas_stem_grade_queue WHERE id=? AND claim=? AND state='ready'");
        $delete->execute([$proposal['id'], $token]);
        if ($delete->rowCount() !== 1) {
            throw new StemStudioConflict($stale);
        }
    });
}

function stemGradeQueueClaim(PDO $db): array {
    $db->beginTransaction();
    $now = time();
    $stmt = $db->prepare("SELECT q.*, a.courseid FROM imas_stem_grade_queue q JOIN imas_assessments a ON a.id=q.assessmentid
        WHERE q.state IN ('queued','running') AND q.run_after<=? ORDER BY q.run_after,q.id LIMIT 1 FOR UPDATE");
    $stmt->execute([$now]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        $db->commit();
        return [];
    }
    $limit = STEM_STUDIO_CHECKLIST_BATCH_SIZE - 1;
    $siblings = $db->prepare("SELECT q.*, a.courseid FROM imas_stem_grade_queue q JOIN imas_assessments a ON a.id=q.assessmentid
        WHERE q.assessmentid=? AND q.ownerid=? AND q.questionnum=? AND q.partnum=? AND q.rubric_revision=?
        AND q.state IN ('queued','running') AND q.run_after<=? AND q.id<>?
        ORDER BY q.run_after,q.id LIMIT $limit FOR UPDATE");
    $siblings->execute([$item['assessmentid'], $item['ownerid'], $item['questionnum'], $item['partnum'],
        $item['rubric_revision'], $now, $item['id']]);
    $jobs = [$item, ...$siblings->fetchAll(PDO::FETCH_ASSOC)];
    $update = $db->prepare("UPDATE imas_stem_grade_queue SET state='running', run_after=?, claim=?, retries=?, error=NULL WHERE id=?");
    foreach ($jobs as &$job) {
        $job['claim'] = bin2hex(random_bytes(20));
        $job['retries'] = (int)$job['retries'] + (int)($job['state'] === 'running');
        $update->execute([$now + 420, $job['claim'], $job['retries'], $job['id']]);
    }
    unset($job);
    $db->commit();
    return $jobs;
}

function stemGradeQueueOwnerCanGrade(PDO $db, int $owner, int $cid): bool {
    $stmt = $db->prepare('SELECT 1 FROM imas_courses c JOIN imas_users u ON u.id=?
        LEFT JOIN imas_users course_owner ON course_owner.id=c.ownerid WHERE c.id=?
        AND NOT EXISTS (SELECT 1 FROM imas_students s WHERE s.userid=u.id AND s.courseid=c.id)
        AND (u.rights=100 OR (u.rights>19 AND EXISTS (SELECT 1 FROM imas_teachers t WHERE t.userid=u.id AND t.courseid=c.id))
            OR (u.rights=75 AND course_owner.groupid=u.groupid
                AND NOT EXISTS (SELECT 1 FROM imas_tutors t WHERE t.userid=u.id AND t.courseid=c.id)))');
    $stmt->execute([$owner, $cid]);
    return (bool)$stmt->fetchColumn();
}

// The caller holds the rubric lock and commits the message with the final queue update.
function stemGradeQueueNotify(PDO $db, int $aid, int $cid, int $owner, int $revision): void {
    $notice = stemStudioLoad($db, $aid, $owner, 'gradeNotice')['document'];
    if ($notice === null) {
        return;
    }
    if ($notice['rubricRevision'] !== $revision) {
        stemGradeQueueClearNotice($db, $aid, $owner);
        return;
    }
    $stmt = $db->prepare('SELECT state, COUNT(*) FROM imas_stem_grade_queue
        WHERE assessmentid=? AND ownerid=? AND rubric_revision=? GROUP BY state');
    $stmt->execute([$aid, $owner, $revision]);
    $counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!empty($counts['queued']) || !empty($counts['running'])) {
        return;
    }
    stemGradeQueueClearNotice($db, $aid, $owner);
    if ((empty($counts['ready']) && empty($counts['failed'])) || !stemGradeQueueOwnerCanGrade($db, $owner, $cid)) {
        return;
    }
    $stmt = $db->prepare('SELECT name FROM imas_assessments WHERE id=? AND courseid=?');
    $stmt->execute([$aid, $cid]);
    $name = $stmt->fetchColumn();
    if ($name === false) {
        return;
    }
    $title = empty($counts['ready']) ? _('AI grading needs attention') : _('AI grade suggestions ready to review');
    $body = '<p>' . Sanitize::encodeStringForDisplay(sprintf(_('AI grading finished for %s.'), $name)) . '</p>';
    if (!empty($counts['failed'])) {
        $body .= '<p>' . _('Some responses need attention. See their details on the review page.') . '</p>';
    }
    $base = rtrim($GLOBALS['basesiteurl'] ?? $GLOBALS['imasroot'] ?? '', '/');
    $url = Sanitize::encodeStringForDisplay($base . "/course/stemstudio.php?cid=$cid&aid=$aid&tab=ai#studio-grade-review");
    $body .= '<p><a href="' . $url . '">' . _('Open AI grade review') . '</a></p>';
    sendPersonalInboxMessage($db, $owner, $title, $body, courseId: $cid);
}

function stemGradeQueueProcess(PDO $db, array $jobs): void {
    $first = reset($jobs);
    $aid = (int)$first['assessmentid'];
    $owner = (int)$first['ownerid'];
    $cid = (int)$first['courseid'];
    $part = (int)$first['partnum'];
    $revision = (int)$first['rubric_revision'];
    try {
        if (!stemGradeQueueOwnerCanGrade($db, $owner, $cid)) {
            throw new StemStudioConflict(_('Teacher access to this assessment is required.'));
        }
        $settings = stemStudioSettings($db, $aid);
        if (!$settings['document']['grading'] || $settings['revision'] !== $revision) {
            throw new StemStudioConflict(_('The rubric or grading settings changed. Request a fresh suggestion.'));
        }
        if (!stemStudioCanGradeWithAi()) {
            throw new StemStudioConflict(_('The site administrator can check the grading model settings.'));
        }
        $info = new AssessInfo($db, $aid, $cid, 'all');
    } catch (PDOException $failure) {
        throw $failure;
    } catch (RuntimeException | InvalidArgumentException $failure) {
        foreach ($jobs as $job) {
            stemGradeQueueFinish($db, $job, null, $failure);
        }
        return;
    }

    $groups = [];
    $active = [];
    foreach ($jobs as $job) {
        try {
            if ($job['retries'] > 4) {
                throw new StemStudioConflict(_('Generation was interrupted repeatedly. Request a fresh suggestion.'));
            }
            $context = stemStudioGradeContext($db, $info, (int)$job['studentid'], (int)$job['questionnum'], $part, $job['response_hash']);
            $prepared = stemGradeQueuePrepare($db, $settings, $context, $part, (int)$job['studentid']);
            $key = json_encode(stemStudioChecklistPolicy($prepared['input']), JSON_THROW_ON_ERROR);
            $id = (int)$job['id'];
            $groups[$key][$id] = $prepared;
            $active[$id] = $job;
        } catch (PDOException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            stemGradeQueueFinish($db, $job, null, $failure);
        }
    }
    $batches = [];
    foreach ($groups as $cases) {
        $limit = stemStudioChecklistBatchLimit(reset($cases)['input']['rubric']);
        foreach (array_chunk($cases, $limit, true) as $batch) {
            $batches[] = $batch;
        }
    }
    $extend = $db->prepare("UPDATE imas_stem_grade_queue SET run_after=? WHERE id=? AND claim=? AND state IN ('running','stopping')");
    foreach ($batches as $cases) {
        foreach ($active as $id => $job) {
            $extend->execute([time() + 420, $id, $job['claim']]);
        }
        $failure = null;
        $results = [];
        try {
            $results = stemStudioChecklistBatchGrade($cases, !empty($settings['document']['attemptFloor']));
        } catch (PDOException $failure) {
            throw $failure;
        } catch (Throwable $failure) {
            // All rows in this request share its transport result.
        }
        foreach (array_keys($cases) as $id) {
            $result = $results[$id] ?? null;
            $problem = $result === null
                ? ($failure ?? new StemStudioBadReply(_('The grading model did not return a complete checklist with feedback. Try again.')))
                : null;
            stemGradeQueueFinish($db, $active[$id], $result, $problem);
            unset($active[$id]);
        }
    }
}

function stemGradeQueuePrepare(PDO $db, array $settings, array $context, int $part, int $student): array {
    // setseed('userid') must render the same data the submitting student saw.
    $viewer = $GLOBALS['userid'] ?? null;
    $GLOBALS['userid'] = $student;
    try {
        return stemStudioPrepareResponseGrade($db, $settings, $context, $part);
    } finally {
        if ($viewer === null) {
            unset($GLOBALS['userid']);
        } else {
            $GLOBALS['userid'] = $viewer;
        }
    }
}

function stemGradeQueueReviewConsistency(PDO $db, AssessInfo $info, array $settings, int $owner,
    int $question, int $part, int $after): array {
    $aid = $info->getAssessmentId();
    $limit = STEM_STUDIO_CHECKLIST_REVIEW_SIZE;
    // Carry four earlier comparisons into later pages so that a short last
    // page can still be checked against enough responses for this part.
    $overlap = $after > 0 ? 4 : 0;
    $pageSize = $limit - $overlap;
    $nextLimit = $pageSize + 1;
    $select = $db->prepare("SELECT id, studentid, response_hash, suggestion, claim FROM imas_stem_grade_queue
        WHERE assessmentid=? AND ownerid=? AND rubric_revision=? AND questionnum=? AND partnum=?
        AND state='ready' AND id>? ORDER BY id LIMIT $nextLimit");
    $select->execute([$aid, $owner, $settings['revision'], $question, $part, $after]);
    $rows = $select->fetchAll(PDO::FETCH_ASSOC);
    $batch = array_slice($rows, 0, $pageSize);
    $next = count($rows) > $pageSize ? (int)end($batch)['id'] : null;
    if ($batch && $overlap) {
        $prior = $db->prepare("SELECT id, studentid, response_hash, suggestion, claim FROM imas_stem_grade_queue
            WHERE assessmentid=? AND ownerid=? AND rubric_revision=? AND questionnum=? AND partnum=?
            AND state='ready' AND id<=? ORDER BY id DESC LIMIT $overlap");
        $prior->execute([$aid, $owner, $settings['revision'], $question, $part, $after]);
        $batch = [...array_reverse($prior->fetchAll(PDO::FETCH_ASSOC)), ...$batch];
    }
    $groups = [];
    $originals = [];
    $tokens = [];
    foreach ($batch as $row) {
        try {
            $context = stemStudioGradeContext($db, $info, (int)$row['studentid'], $question, $part, $row['response_hash']);
            $prepared = stemGradeQueuePrepare($db, $settings, $context, $part, (int)$row['studentid']);
        } catch (StemStudioConflict | InvalidArgumentException) {
            continue;
        }
        $id = (int)$row['id'];
        $key = json_encode(stemStudioChecklistPolicy($prepared['input']), JSON_THROW_ON_ERROR);
        $groups[$key][$id] = $prepared;
        $originals[$id] = json_decode($row['suggestion'], true, 16, JSON_THROW_ON_ERROR);
        $tokens[$id] = $row['claim'];
    }
    $checked = 0;
    $changes = [];
    foreach ($groups as $cases) {
        if (count($cases) >= 5) {
            $checked += count($cases);
            $changes += stemStudioChecklistConsistency($cases, $originals, !empty($settings['document']['attemptFloor']), true);
        }
    }
    $saved = 0;
    $db->beginTransaction();
    stemStudioLockRubric($db, $aid, $settings['revision']);
    $update = $db->prepare("UPDATE imas_stem_grade_queue SET suggestion=? WHERE id=? AND state='ready' AND claim=?");
    foreach ($changes as $id => $suggestion) {
        $original = $originals[$id];
        $original['consistency'] = $suggestion;
        $update->execute([json_encode($original, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), $id, $tokens[$id]]);
        $saved += $update->rowCount();
    }
    $db->commit();
    return ['checked' => $checked, 'suggestions' => $saved, 'next' => $next];
}

function stemGradeQueueFinish(PDO $db, array $job, ?array $result, ?Throwable $failure): void {
    $suggestion = null;
    $error = null;
    $nextState = 'ready';
    $runAfter = time();
    $retries = (int)$job['retries'];
    if ($failure === null) {
        $suggestion = json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    } else {
        if ($failure instanceof RuntimeException || $failure instanceof InvalidArgumentException) {
            $error = mb_substr($failure->getMessage(), 0, 512);
        } else {
            error_log('MyOpenSTEM grade suggestion failed: ' . get_class($failure));
            $error = _('The grading worker could not generate a suggestion.');
        }
        $nextState = 'failed';
        if ($failure instanceof StemStudioModelRetry && $retries < 4) {
            $nextState = 'queued';
            $runAfter = time() + $failure->retryAfter;
            $retries++;
            if ($failure->throttled) {
                $delay = $db->prepare("UPDATE imas_stem_grade_queue SET run_after=GREATEST(run_after, ?) WHERE state='queued'");
                $delay->execute([$runAfter]);
            }
        }
    }
    $db->beginTransaction();
    $revision = stemStudioLockRubric($db, (int)$job['assessmentid']);
    $update = $db->prepare("UPDATE imas_stem_grade_queue SET state=IF(state='stopping' AND ?='queued','paused',?),
        run_after=?, retries=?, suggestion=?, error=? WHERE id=? AND claim=? AND state IN ('running','stopping')");
    $update->execute([$nextState, $nextState, $runAfter, $retries, $suggestion, $error, $job['id'], $job['claim']]);
    if ($update->rowCount() === 1 && $nextState !== 'queued') {
        stemGradeQueueNotify($db, (int)$job['assessmentid'], (int)$job['courseid'], (int)$job['ownerid'], $revision);
    }
    $db->commit();
}
