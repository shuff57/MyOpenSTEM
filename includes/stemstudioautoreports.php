<?php

require_once __DIR__ . '/stemgradequeue.php';

/** Assignments configured for automatic suggestions have a shared teacher review queue. */
function stemStudioReportQueueOwner(PDO $db, int $cid, array $settings, int $fallback = 0): int {
    if (!array_key_exists('autoGradeLabReports', $settings['document'])) {
        return $fallback;
    }
    $statement = $db->prepare('SELECT ownerid FROM imas_courses WHERE id=?');
    $statement->execute([$cid]);
    $owner = (int)$statement->fetchColumn();
    return $owner > 0 && stemGradeQueueOwnerCanGrade($db, $owner, $cid) ? $owner : $fallback;
}

/** Save jobs only for submitted written answers. The grade worker handles model calls. */
function stemStudioQueueSubmittedReports(PDO $db, AssessInfo $info, int $uid, array $qns): void {
    $aid = $info->getAssessmentId();
    try {
        $settings = stemStudioSettings($db, $aid);
        if (($settings['document']['autoGradeLabReports'] ?? false) !== true ||
            !$settings['document']['grading'] || !stemStudioCanGradeWithAi()) {
            return;
        }
        $owner = stemStudioReportQueueOwner($db, $info->getCourseId(), $settings);
        if ($owner === 0) {
            return;
        }

        // Re-read under a row lock so a later submission cannot be replaced by an older request.
        $record = stemStudioRecord($db, $info, $uid, true);
        $revision = $settings['revision'];
        stemStudioLockRubric($db, $aid, $revision);
        $insert = $db->prepare('INSERT IGNORE INTO imas_stem_grade_queue
            (assessmentid,ownerid,studentid,questionnum,partnum,rubric_revision,response_hash,run_after) VALUES (?,?,?,?,0,?,?,?)');
        $refresh = $db->prepare("UPDATE imas_stem_grade_queue SET state='queued', rubric_revision=?,response_hash=?,
            run_after=?,claim=NULL,retries=0,suggestion=NULL,error=NULL
            WHERE assessmentid=? AND ownerid=? AND studentid=? AND questionnum=? AND partnum=0
            AND (rubric_revision<>? OR response_hash<>?)");
        $now = time();
        foreach ($qns as $qn) {
            $context = stemStudioManualContext($info, $record, $qn, 0);
            if (!$context || $context['question']['qtype'] !== 'essay' || $context['response'] === '') {
                continue;
            }
            $hash = $context['hash'];
            $insert->execute([$aid, $owner, $uid, $qn, $revision, $hash, $now]);
            if ($insert->rowCount() === 0) {
                $refresh->execute([$revision, $hash, $now, $aid, $owner, $uid, $qn, $revision, $hash]);
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        // The student's submission was saved before this separate transaction.
        error_log('MyOpenSTEM could not queue a report suggestion: ' . get_class($error) . ' (' . $error->getCode() . ')');
    }
}
