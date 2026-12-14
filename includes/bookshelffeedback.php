<?php

const BOOKSHELF_FEEDBACK_LIMIT = 24;

function bookshelfFeedbackSubject(string $body, string $signature, string $secret, int $now): ?string {
    if (strlen($secret) < 32 || strlen($body) > 256 || !preg_match('/\A[a-f0-9]{64}\z/', $signature)) {
        return null;
    }
    $expected = hash_hmac('sha256', "bookshelf-myopenstem-feedback-v1\n" . $body, $secret);
    if (!hash_equals($expected, $signature)) {
        return null;
    }
    $request = json_decode($body, true, 4);
    if (($request['v'] ?? null) !== 1 || !is_int($request['issuedAt'] ?? null) ||
        abs($request['issuedAt'] - $now) > 90 || !is_string($request['subjectHash'] ?? null) ||
        !preg_match('/\A[a-f0-9]{64}\z/', $request['subjectHash'])) {
        return null;
    }
    return $request['subjectHash'];
}

// A single submission may contain several wrong parts. Count it once.
function bookshelfQuestionFeedback(array $version): ?array {
    $weights = $version['answeights'] ?? [1];
    $misses = [];
    $correct = true;
    $hasCorrectPart = false;
    foreach ($weights as $part => $weight) {
        if ($weight <= 0) {
            continue;
        }
        $latest = null;
        foreach ($version['tries'][$part] ?? [] as $try) {
            $raw = $try['raw'] ?? null;
            $latest = $raw;
            if (is_numeric($raw) && $raw >= 0 && $raw < 1 && is_int($try['sub'] ?? null)) {
                $misses[$try['sub']] = true;
            }
        }
        // A score of -1 denotes a part that does not count.
        if (!is_numeric($latest) || ($latest != -1 && $latest < 1)) {
            $correct = false;
        } elseif ($latest >= 1) {
            $hasCorrectPart = true;
        }
    }
    $correct = $correct && $hasCorrectPart;
    if (!$misses && !$correct) {
        return null;
    }
    return ['outcome' => $correct ? 'improved' : 'missed', 'wrongAttempts' => count($misses)];
}

function bookshelfPracticeQuestions(string $compressed): array {
    $json = @gzuncompress($compressed, 1024 * 1024);
    $data = $json === false ? null : json_decode($json, true);
    $questions = [];
    foreach ($data['assess_versions'] ?? [] as $assessment) {
        foreach ($assessment['questions'] ?? [] as $question) {
            foreach ($question['question_versions'] ?? [] as $version) {
                $qid = $version['qid'] ?? null;
                if ((!is_int($qid) && !ctype_digit((string)$qid)) || $qid < 1 || !($version['tries'] ?? [])) {
                    continue;
                }
                $feedback = bookshelfQuestionFeedback($version);
                if (!$feedback) {
                    continue;
                }
                $feedback['wrongAttempts'] = min(1000, $feedback['wrongAttempts'] + ($questions[$qid]['wrongAttempts'] ?? 0));
                $questions[$qid] = $feedback;
            }
        }
    }
    return array_filter($questions, static fn(array $item) => $item['wrongAttempts'] > 0);
}

function bookshelfPracticeFeedback(PDO $db, string $subjectHash): array {
    $records = $db->prepare('SELECT r.assessmentid, r.practicedata, r.lastchange
        FROM imas_lefthanddev_logins l
        JOIN imas_users u ON u.id=l.userid
        JOIN imas_assessment_records r ON r.userid=l.userid
        WHERE l.bookshelf_subject_hash=UNHEX(?) AND u.rights=10
            AND r.agroupid=0 AND r.ver=2 AND LENGTH(r.practicedata) BETWEEN 1 AND 262144
        ORDER BY r.lastchange DESC, r.assessmentid DESC LIMIT 12');
    $records->execute([$subjectHash]);
    $mapped = $db->prepare("SELECT q.id, s.name AS section
        FROM imas_questions q
        JOIN imas_stem_library_questions k ON k.questionsetid=q.questionsetid
        JOIN imas_libraries s ON s.id=k.libraryid AND s.deleted=0
        JOIN imas_libraries c ON c.id=s.parent AND c.deleted=0
        JOIN imas_libraries b ON b.id=c.parent AND b.deleted=0
        JOIN imas_libraries l ON l.id=b.parent AND l.deleted=0
        WHERE q.assessmentid=? AND q.withdrawn='0'
            AND l.parent=0 AND l.userights=4 AND l.name='bookSHelf Question Libraries'
            AND b.name='Integrated Math 1'
        ORDER BY q.id DESC");
    $results = [];
    while ($record = $records->fetch(PDO::FETCH_ASSOC)) {
        $questions = bookshelfPracticeQuestions($record['practicedata']);
        if (!$questions) {
            continue;
        }
        $mapped->execute([$record['assessmentid']]);
        foreach ($mapped->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!isset($questions[$row['id']]) || !preg_match('/\A(\d{1,2}(?:\.\d{1,2}){1,2})(?:\s|$)/', $row['section'], $match)) {
                continue;
            }
            $results[] = [
                'book' => 'integrated-math-1',
                'section' => $match[1],
                'updatedAt' => (int)$record['lastchange'],
            ] + $questions[$row['id']];
            if (count($results) === BOOKSHELF_FEEDBACK_LIMIT) {
                return $results;
            }
        }
    }
    return $results;
}
