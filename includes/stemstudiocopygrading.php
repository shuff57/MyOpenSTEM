<?php

require_once __DIR__ . '/stemstudio.php';

/**
 * Carry a shared lab's rubric into its copy. Grade suggestions, model examples,
 * and other Studio documents belong only to the original assignment.
 */
function stemStudioCopyLabGrading(PDO $db, int $sourceAid, int $newAid, int $firstNewQid,
    array $sourceOffsets, array $copiedQuestionSets): void {
    $source = stemStudioSettings($db, $sourceAid)['document'];
    if (($source['copyLabGrading'] ?? false) !== true) {
        return;
    }

    $overrides = [];
    foreach ($source['rubricOverrides'] as $qid => $override) {
        if (isset($sourceOffsets[$qid], $copiedQuestionSets[$qid]) &&
            $copiedQuestionSets[$qid] === ($override['questionSetId'] ?? null)) {
            $overrides[$firstNewQid + $sourceOffsets[$qid]] = $override;
        }
    }
    $rubric = $source['rubric'];
    if ($rubric === '' && !$overrides) {
        return;
    }

    // A changed or removed question must not inherit an override for its predecessor.
    $hasCompleteRubric = $rubric !== '' || count($overrides) === count($source['rubricOverrides']);
    $document = [
        'copyLabGrading' => true,
        'grading' => $source['grading'] === true && $hasCompleteRubric,
        'attemptFloor' => ($source['attemptFloor'] ?? false) === true,
        'rubric' => $rubric,
        'rubricOverrides' => $overrides,
    ];
    if (array_key_exists('autoGradeLabReports', $source)) {
        $document['autoGradeLabReports'] = $document['grading'] && $source['autoGradeLabReports'] === true;
    }
    stemStudioSave($db, $newAid, 0, 'settings', 0, $document);
}
