<?php
// Private Studio sources belong to the publishing teacher, never to the
// player or to a question set shared through a library. Both unsigned IDs
// fit in seven base-36 digits each, including the full 32-bit range.
function stemStudioPublishedKind(int $qid, int $qset): string {
    if ($qid < 1 || $qset < 1 || max($qid, $qset) > 4294967295) {
        throw new InvalidArgumentException(_('Invalid assigned question.'));
    }
    return 'p' . base_convert((string)$qid, 10, 36) . '-' . base_convert((string)$qset, 10, 36);
}

// Start a fresh review, retaining the actual editable answers, references,
// diagrams and grading rules. Never use a compiled preview as draft input.
function stemStudioPublishedSource(array $item): array {
    // Preserve the printed page for the teacher. The copy did not originate
    // in the current upload, even if a deleted card had identical contents.
    if (!empty($item['worksheetImport']) && isset($item['sourcePage'])) $item['sourceDetached'] = true;
    foreach (['qid', 'qset', 'questionSetId', 'questionsetid', 'published', 'publish', 'approved',
        'verified', 'answerVerified', 'verification', 'sourceCheck', 'answerCheck', 'answerSeal',
        'check', 'checks', 'seal', 'html', 'preview', 'qtext', 'control', 'qcontrol'] as $field) {
        unset($item[$field]);
    }
    if (is_array($item['parts'] ?? null)) {
        foreach ($item['parts'] as $index => $part) {
            if (is_array($part)) $item['parts'][$index] = stemStudioPublishedSource($part);
        }
    }
    return $item;
}

// One bounded insert, in the same transaction as the assigned questions.
// Never replace an existing source if an ID has unexpectedly been reused.
function stemStudioSavePublished(PDO $db, int $aid, int $owner, array $sources): void {
    if (!$db->inTransaction() || $aid < 1 || $owner < 1 || !$sources || count($sources) > 100) {
        throw new LogicException('Invalid Studio publication batch.');
    }
    $values = [];
    $now = time();
    $bytes = 0;
    foreach ($sources as [$qid, $qset, $item]) {
        $json = json_encode(stemStudioPublishedSource($item), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR, 64);
        $bytes += strlen($json);
        if ($bytes > 2500000) throw new InvalidArgumentException(_('This document exceeds the size limit.'));
        array_push($values, $aid, $owner, stemStudioPublishedKind($qid, $qset), 1, $json, $now);
    }
    $stmt = $db->prepare('INSERT INTO imas_stemstudio (assessmentid,ownerid,kind,revision,document,modified) VALUES '
        . Sanitize::generateQueryPlaceholdersGrouped($values, 6));
    if (!$stmt->execute($values) || $stmt->rowCount() !== count($sources)) {
        throw new RuntimeException(_('The editable questions could not be saved.'));
    }
}

// The studio keeps one draft for each assessment. Saving anything else over an
// added draft destroys the only editable copy of a question that has no source
// of its own, and older publications saved none. Give each added question one
// first. This only adds rows, and locks the draft so two saves cannot both add.
function stemStudioKeepPublished(PDO $db, int $aid, int $owner): void {
    if (!$db->inTransaction()) throw new LogicException('Keep added questions inside a transaction.');
    $stmt = $db->prepare("SELECT document FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind='draft' FOR UPDATE");
    $stmt->execute([$aid, $owner]);
    $draft = json_decode((string)$stmt->fetchColumn(), true, 64);
    $ids = $draft['published'] ?? null;
    $items = $draft['questions'] ?? null;
    if (!is_array($ids) || !$ids || !is_array($items) || count($ids) !== count($items)) return;
    $items = array_values($items);
    $stmt = $db->prepare('SELECT id,questionsetid FROM imas_questions WHERE assessmentid=? AND id IN ('
        . Sanitize::generateQueryPlaceholders($ids) . ')');
    $stmt->execute([$aid, ...array_values($ids)]);
    $sets = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $missing = [];
    foreach (array_values($ids) as $i => $qid) {
        if (!empty($sets[$qid]) && is_array($items[$i])) {
            $missing[stemStudioPublishedKind((int)$qid, (int)$sets[$qid])] = [(int)$qid, (int)$sets[$qid], $items[$i]];
        }
    }
    if (!$missing) return;
    $stmt = $db->prepare('SELECT kind FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind IN ('
        . Sanitize::generateQueryPlaceholders(array_keys($missing)) . ')');
    $stmt->execute([$aid, $owner, ...array_keys($missing)]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $kind) unset($missing[$kind]);
    // One at a time: the size limit is for a new batch, and must never refuse
    // to keep questions that were already stored together in one draft.
    foreach ($missing as $source) stemStudioSavePublished($db, $aid, $owner, [$source]);
}

// Replace the stored draft without losing an added question.
function stemStudioReplaceDraft(PDO $db, int $aid, int $owner, int $revision, array $draft): array {
    $db->beginTransaction();
    try {
        stemStudioKeepPublished($db, $aid, $owner);
        $saved = stemStudioSave($db, $aid, $owner, 'draft', $revision, $draft);
        $db->commit();
        return $saved;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

// Start from current membership rather than scanning private documents.
// A row may remain in imas_questions after removal from itemorder. Include
// every pool member once, skipping the nonnumeric "n|replace|label" header.
function stemStudioPublishedMembers(PDO $db, int $aid, int $owner, ?int $only = null): array {
    if ($aid < 1 || $owner < 1 || ($only !== null && $only < 1)) return [];
    $stmt = $db->prepare('SELECT itemorder,defpoints,ver FROM imas_assessments WHERE id=?');
    $stmt->execute([$aid]);
    $assessment = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$assessment || (int)$assessment['ver'] < 2) return [];
    $order = stemStudioEditableItemOrder((string)$assessment['itemorder']);
    $members = [];
    foreach (explode(',', $order) as $group) {
        foreach (explode('~', $group) as $part) {
            if (ctype_digit($part) && (int)$part > 0 && ($only === null || (int)$part === $only)) {
                $members[(int)$part] = null;
            }
        }
    }
    foreach (array_chunk(array_keys($members), 500) as $batch) {
        $stmt = $db->prepare('SELECT q.id, q.questionsetid, q.points, s.description FROM imas_questions q
            JOIN imas_questionset s ON s.id=q.questionsetid
            WHERE q.assessmentid=? AND s.ownerid=? AND s.deleted=0 AND s.replaceby=0 AND q.id IN ('
            . Sanitize::generateQueryPlaceholders($batch) . ')');
        $stmt->execute([$aid, $owner, ...$batch]);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $qid = (int)$row['id'];
            $title = trim(Sanitize::stripHtmlTags($row['description']));
            $members[$qid] = [
                'kind' => stemStudioPublishedKind($qid, (int)$row['questionsetid']),
                'id' => $qid, 'title' => $title === '' ? sprintf(_('Question %d'), $qid) : mb_substr($title, 0, 254),
                // The native editor can switch assigned credit to the default.
                // The private source keeps its original, balanced part weights.
                'points' => (int)$row['points'] < 9999 ? (int)$row['points'] : (int)$assessment['defpoints'],
            ];
        }
    }
    return array_filter($members);
}

function stemStudioPublishedList(PDO $db, int $aid, int $owner): array {
    $members = stemStudioPublishedMembers($db, $aid, $owner);
    $present = [];
    // Do not fetch large documents, answer keys, or private recipes for a menu.
    foreach (array_chunk(array_column($members, 'kind'), 500) as $kinds) {
        $stmt = $db->prepare('SELECT kind FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind IN ('
            . Sanitize::generateQueryPlaceholders($kinds) . ')');
        $stmt->execute([$aid, $owner, ...$kinds]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $kind) $present[$kind] = true;
    }
    $list = [];
    foreach ($members as $member) {
        if (!isset($present[$member['kind']])) continue;
        unset($member['kind']);
        $list[] = $member;
    }
    return $list;
}

function stemStudioPublishedCopy(PDO $db, int $aid, int $owner, int $id): array {
    $member = stemStudioPublishedMembers($db, $aid, $owner, $id)[$id] ?? null;
    if ($member) {
        $item = stemStudioLoad($db, $aid, $owner, $member['kind'])['document'];
        if (is_array($item) && is_string($item['type'] ?? null)) return stemStudioPublishedSource($item);
    }
    throw new InvalidArgumentException(_('This editable question is no longer available. Reload the assigned questions.'));
}
