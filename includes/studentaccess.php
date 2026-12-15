<?php

require_once __DIR__ . '/accessrequests.php';
require_once __DIR__ . '/setSectionGroups.php';
require_once __DIR__ . '/inbox.php';

function lockStudentAccessAccount(PDO $db, int $userId): void {
    $account = $db->prepare('SELECT rights FROM imas_users WHERE id=? FOR UPDATE');
    $account->execute([$userId]);
    if ((int)$account->fetchColumn() < 6 || accessRequestIdentity($db, $userId) === null) {
        throw new DomainException(_('A linked LeftHandDev account is required.'));
    }
}

function lockStudentAccessCourse(PDO $db, int $courseId): array {
    $stmt = $db->prepare('SELECT name,enrollkey,allowunenroll,deflatepass,msgset,startdate
        FROM imas_courses WHERE id=? AND available IN (0,2) FOR UPDATE');
    $stmt->execute([$courseId]);
    $course = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$course) {
        throw new DomainException(_('That course is unavailable. Ask your teacher to confirm the course ID.'));
    }
    return $course;
}

function studentAccessEnrollment(PDO $db, int $uid, int $cid): bool {
    $staff = $db->prepare('SELECT 1 FROM imas_teachers WHERE userid=? AND courseid=?
        UNION ALL SELECT 1 FROM imas_tutors WHERE userid=? AND courseid=?');
    $staff->execute([$uid,$cid,$uid,$cid]);
    if ($staff->fetchColumn() !== false) {
        throw new DomainException(_('You already have staff access to this course.'));
    }
    $enrolled = $db->prepare('SELECT 1 FROM imas_students WHERE userid=? AND courseid=?');
    $enrolled->execute([$uid,$cid]);
    return $enrolled->fetchColumn() !== false;
}

function studentUserRequests(PDO $db, int $uid): array {
    $stmt = $db->prepare('SELECT c.id,c.name,c.available,c.startdate,r.status,s.id AS studentid
        FROM imas_student_course_requests r
        JOIN imas_courses c ON c.id=r.courseid
        LEFT JOIN imas_students s ON s.userid=r.userid AND s.courseid=r.courseid
        WHERE r.userid=? AND r.auth_subject_hash=UNHEX(?) ORDER BY r.requested_at DESC');
    $stmt->execute([$uid,accessRequestIdentity($db, $uid)]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function studentCourseAccess(PDO $db, int $uid, int $cid, ?string $key): string {
    $db->beginTransaction();
    try {
        lockStudentAccessAccount($db, $uid);
        $course = lockStudentAccessCourse($db, $cid);
        $result = 'joined';
        if (studentAccessEnrollment($db, $uid, $cid)) {
            $result = 'already';
        } else if ($key !== null) {
            if ((int)$course['allowunenroll'] & 2) {
                throw new DomainException(_('This course requires teacher approval. Choose Request teacher approval.'));
            }
            $keys = array_map('trim', explode(';', $course['enrollkey']));
            $match = array_search(strtolower(trim($key)), array_map('strtolower', $keys), true);
            if ($match === false) {
                throw new DomainException(_('The enrollment key doesn’t match. Check the key or request teacher approval.'));
            }
            enrollStudentInCourse($uid, $cid, $course, count($keys) > 1 ? $keys[$match] : '');
            $stmt = $db->prepare('UPDATE imas_student_course_requests SET status=1,reviewed_at=?,reviewerid=NULL
                WHERE userid=? AND courseid=? AND auth_subject_hash=UNHEX(?)');
            $stmt->execute([time(),$uid,$cid,accessRequestIdentity($db, $uid)]);
        } else {
            $hash = accessRequestIdentity($db, $uid);
            $existing = $db->prepare('SELECT status,auth_subject_hash FROM imas_student_course_requests WHERE courseid=? AND userid=?');
            $existing->execute([$cid,$uid]);
            $row = $existing->fetch(PDO::FETCH_ASSOC);
            $result = 'pending';
            if ($row && hash_equals(bin2hex($row['auth_subject_hash']), $hash)) {
                if ((int)$row['status'] !== 0) {
                    $result = 'reviewed';
                }
            } else {
                $count = $db->prepare('SELECT COUNT(*) FROM imas_student_course_requests WHERE userid=? AND requested_at>=?');
                $count->execute([$uid,time() - 86400]);
                if ((int)$count->fetchColumn() >= 5) {
                    throw new DomainException(_('You have sent five course requests today. Check My courses for replies.'));
                }
                $staff = $db->prepare('SELECT DISTINCT t.userid FROM imas_teachers t JOIN imas_users u ON u.id=t.userid
                    WHERE t.courseid=? AND u.rights>19');
                $staff->execute([$cid]);
                $teachers = $staff->fetchAll(PDO::FETCH_COLUMN);
                if (!$teachers) {
                    throw new DomainException(_('This course has no teacher available to review your request.'));
                }
                if ($row) {
                    $insert = $db->prepare('UPDATE imas_student_course_requests SET auth_subject_hash=UNHEX(?),requested_at=?,
                        status=0,reviewed_at=NULL,reviewerid=NULL WHERE courseid=? AND userid=?');
                } else {
                    $insert = $db->prepare('INSERT INTO imas_student_course_requests (auth_subject_hash,requested_at,courseid,userid)
                        VALUES (UNHEX(?),?,?,?)');
                }
                $insert->execute([$hash,time(),$cid,$uid]);
                $url = Sanitize::encodeStringForDisplay($GLOBALS['basesiteurl'] . '/course/studentaccess.php?cid=' . $cid);
                foreach ($teachers as $teacher) {
                    sendPersonalInboxMessage($db, (int)$teacher, _('New student course request'),
                        '<p>' . _('A student has requested access to your course.') .
                        '</p><p><a href="' . $url . '">' . _('Review the course request') . '</a></p>');
                }
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    if ($result === 'joined' && function_exists('onEnroll')) {
        onEnroll($cid);
    }
    return $result;
}

function reviewStudentCourseAccess(PDO $db, int $cid, int $uid, int $reviewer, bool $approve): void {
    $db->beginTransaction();
    try {
        lockStudentAccessAccount($db, $uid);
        $course = lockStudentAccessCourse($db, $cid);
        $stmt = $db->prepare('UPDATE imas_student_course_requests SET status=?,reviewed_at=?,reviewerid=?
            WHERE courseid=? AND userid=? AND status=0 AND auth_subject_hash=UNHEX(?)');
        $stmt->execute([$approve ? 1 : 2,time(),$reviewer,$cid,$uid,accessRequestIdentity($db, $uid)]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException(_('This request was already reviewed or the account link changed.'));
        }
        $enroll = $approve && !studentAccessEnrollment($db, $uid, $cid);
        if ($enroll) {
            enrollStudentInCourse($uid, $cid, $course);
        }
        $name = Sanitize::encodeStringForDisplay($course['name']);
        $url = Sanitize::encodeStringForDisplay($GLOBALS['basesiteurl'] . '/course/course.php?cid=' . $cid);
        $title = $approve ? _('Course access approved') : _('Course access request reviewed');
        $message = $approve
            ? '<a href="' . $url . '">' . $name . '</a>'
            : sprintf(_('Your course access request for %s was declined.'), $name);
        sendPersonalInboxMessage($db, $uid, $title, '<p>' . $message . '</p>', $reviewer);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    if ($enroll && function_exists('onEnroll')) {
        onEnroll($cid);
    }
}
