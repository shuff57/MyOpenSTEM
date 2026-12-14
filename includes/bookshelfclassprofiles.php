<?php

require_once __DIR__ . '/bookshelffeedback.php';

function bookshelfTeacher(PDO $db, string $subjectHash): ?int {
    $stmt = $db->prepare('SELECT u.id FROM imas_lefthanddev_logins l JOIN imas_users u ON u.id=l.userid
        WHERE l.bookshelf_subject_hash=UNHEX(?) AND u.rights>=20');
    $stmt->execute([$subjectHash]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}

function bookshelfTeacherClasses(PDO $db, int $teacherId, ?int $courseId = null): array {
    // Site administrator rights alone grant no roster access through the bridge.
    $query = 'SELECT c.id, c.name FROM imas_courses c WHERE c.available<4
        AND (c.ownerid=? OR EXISTS (SELECT 1 FROM imas_teachers t WHERE t.courseid=c.id AND t.userid=?))';
    $stmt = $db->prepare($query . ($courseId === null ? ' ORDER BY c.name, c.id' : ' AND c.id=?'));
    $stmt->execute($courseId === null ? [$teacherId, $teacherId] : [$teacherId, $teacherId, $courseId]);
    return array_map(static fn(array $course) => ['id' => (int)$course['id'], 'name' => $course['name']], $stmt->fetchAll(PDO::FETCH_ASSOC));
}

function bookshelfTeacherRoster(PDO $db, int $courseId, ?int $studentId = null): array {
    $query = 'SELECT DISTINCT u.id, u.FirstName, u.LastName, LOWER(HEX(l.bookshelf_subject_hash)) AS subjectHash
        FROM imas_students s JOIN imas_users u ON u.id=s.userid AND u.rights=10
        LEFT JOIN imas_lefthanddev_logins l ON l.userid=u.id WHERE s.courseid=?';
    $stmt = $db->prepare($query . ($studentId === null ? ' ORDER BY u.LastName, u.FirstName, u.id' : ' AND u.id=?'));
    $stmt->execute($studentId === null ? [$courseId] : [$courseId, $studentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function bookshelfRosterStudent(array $row): array {
    return [
        'id' => (int)$row['id'],
        'name' => trim($row['FirstName'] . ' ' . $row['LastName']),
        'linked' => $row['subjectHash'] !== null,
    ];
}

function bookshelfClassSections(PDO $db, int $courseId): array {
    $stmt = $db->prepare('SELECT DISTINCT s.name FROM imas_questions q
        JOIN imas_assessments a ON a.id=q.assessmentid ' . BOOKSHELF_LIBRARY_JOINS .
        ' WHERE a.courseid=? AND a.avail=1 AND a.startdate<=UNIX_TIMESTAMP() AND ' . BOOKSHELF_LIBRARY_FILTER);
    $stmt->execute([$courseId]);
    $names = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_filter(array_map('bookshelfSection', $names))));
}

/** Resolve the teacher and course on every call before reading enrolled students. */
function bookshelfClassResponse(PDO $db, array $request): array {
    $teacher = bookshelfTeacher($db, $request['subjectHash']);
    if ($teacher === null) {
        return [403, []];
    }
    if ($request['action'] === 'classes') {
        return [200, ['v' => 2, 'classes' => bookshelfTeacherClasses($db, $teacher)]];
    }
    $courseId = $request['courseId'];
    $course = bookshelfTeacherClasses($db, $teacher, $courseId)[0] ?? null;
    if (!$course) {
        return [404, []];
    }
    if ($request['action'] === 'roster') {
        return [200, ['v' => 2, 'course' => $course, 'students' => array_map('bookshelfRosterStudent', bookshelfTeacherRoster($db, $courseId))]];
    }
    $row = bookshelfTeacherRoster($db, $courseId, $request['studentId'])[0] ?? null;
    if (!$row) {
        return [404, []];
    }
    $sections = bookshelfClassSections($db, $courseId);
    $subject = $row['subjectHash'];
    return [200, [
        'v' => 2, 'course' => $course, 'student' => bookshelfRosterStudent($row),
        'subjectHash' => $subject, 'sections' => $sections,
        'practice' => $subject === null ? [] : bookshelfPracticeFeedback($db, $subject, $courseId),
    ]];
}
