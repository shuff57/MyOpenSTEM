<?php

require_once __DIR__ . '/stemstudio.php';
require_once __DIR__ . '/stemstudiorubrics.php';

function stemStudioGradeCategories(PDO $db, int $cid): array {
    $stmt = $db->prepare('SELECT id, name FROM imas_gbcats WHERE courseid=? ORDER BY name, id');
    $stmt->execute([$cid]);
    return [0 => _('Default')] + $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

function stemStudioGradePresets(PDO $db, int $cid): array {
    // Course documents use assessment ID zero and the course ID in the owner slot.
    $saved = stemStudioLoad($db, 0, $cid, 'gradePresets');
    $saved['document'] = array_intersect_key($saved['document'] ?? [], stemStudioGradeCategories($db, $cid));
    return $saved;
}

function stemStudioSaveGradePreset(PDO $db, int $cid, int $revision, array $input): array {
    $category = $input['category'] ?? null;
    $mode = $input['mode'] ?? null;
    $categories = stemStudioGradeCategories($db, $cid);
    if (!is_int($category) || !array_key_exists($category, $categories) ||
        !in_array($mode, ['none', 'off', 'on-request', 'automatic'], true)) {
        throw new InvalidArgumentException(_('Choose a course category and a valid grading mode.'));
    }

    $presets = stemStudioLoad($db, 0, $cid, 'gradePresets');
    if ($revision !== $presets['revision']) {
        throw new StemStudioConflict(_('The course presets changed. Reload before editing them again.'));
    }

    $document = array_intersect_key($presets['document'] ?? [], $categories);
    if ($mode === 'none') {
        unset($document[$category]);
    } else {
        $rubric = stemStudioNormalizeRubricText($input['rubric'] ?? '');
        if ($mode !== 'off' || $rubric !== '') {
            stemStudioRubric($rubric);
        }
        $document[$category] = [
            'mode' => $mode,
            'rubric' => $rubric,
            'attemptFloor' => ($input['attemptFloor'] ?? false) === true,
        ];
    }
    return stemStudioSave($db, 0, $cid, 'gradePresets', $revision, $document);
}

function stemStudioSupportsAutomaticReports(array $assessment): bool {
    return $assessment['submitby'] === 'by_question' && $assessment['displaymethod'] !== 'drill'
        && (int)$assessment['isgroup'] === 0;
}

function stemStudioUseNewAssignmentGradePreset(PDO $db, int $cid, int $aid, array $assessment): void {
    $category = (int)($assessment['gbcategory'] ?? 0);
    $saved = stemStudioLoad($db, 0, $cid, 'gradePresets');
    $preset = $saved['document'][$category] ?? null;
    if ($preset === null || !array_key_exists($category, stemStudioGradeCategories($db, $cid))) {
        return;
    }
    $document = [
        'grading' => $preset['mode'] !== 'off',
        'rubric' => $preset['rubric'],
        'attemptFloor' => $preset['attemptFloor'],
    ];
    if ($preset['mode'] === 'automatic' && stemStudioSupportsAutomaticReports($assessment)) {
        $document['autoGradeLabReports'] = true;
    }
    stemStudioSave($db, $aid, 0, 'settings', 0, $document);
}
