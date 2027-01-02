<?php

require_once __DIR__ . '/stemstudiomodels.php';

class StemStudioConflict extends RuntimeException {}
class StemStudioImportDraftConflict extends StemStudioConflict {}

class StemStudioModelBudgetExceeded extends RuntimeException {
    public function __construct(public readonly int $retryAfter) {
        parent::__construct(_('The AI request limit has been reached. Try again in a few minutes.'));
    }
}

function stemStudioLoad(PDO $db, int $aid, int $owner, string $kind): array {
    $stmt = $db->prepare('SELECT revision, document FROM imas_stemstudio WHERE assessmentid=? AND ownerid=? AND kind=?');
    $stmt->execute([$aid, $owner, $kind]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? ['revision' => (int)$row['revision'], 'document' => json_decode($row['document'], true, 64, JSON_THROW_ON_ERROR)] :
        ['revision' => 0, 'document' => null];
}

function stemStudioSave(PDO $db, int $aid, int $owner, string $kind, int $revision, array $data): array {
    $json = json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    if (strlen($json) > 2500000) {
        throw new InvalidArgumentException(_('This document exceeds the size limit.'));
    }
    if ($revision === 0) {
        $stmt = $db->prepare('INSERT IGNORE INTO imas_stemstudio (assessmentid,ownerid,kind,revision,document,modified) VALUES (?,?,?,1,?,?)');
        $stmt->execute([$aid, $owner, $kind, $json, time()]);
    } else {
        $stmt = $db->prepare('UPDATE imas_stemstudio SET revision=revision+1, document=?, modified=? WHERE assessmentid=? AND ownerid=? AND kind=? AND revision=?');
        $stmt->execute([$json, time(), $aid, $owner, $kind, $revision]);
    }
    if ($stmt->rowCount() !== 1) {
        throw new StemStudioConflict(_('This document changed in another tab. Reload before saving again.'));
    }
    return ['revision' => $revision + 1, 'document' => $data];
}

function stemStudioText($value, int $max, bool $required = false): string {
    if (!is_string($value) || mb_strlen($value) > $max || ($required && trim($value) === '')) {
        throw new InvalidArgumentException(sprintf(_('Enter text of up to %d characters.'), $max));
    }
    return trim($value);
}

function stemStudioSettings(PDO $db, int $aid): array {
    $saved = stemStudioLoad($db, $aid, 0, 'settings');
    $saved['document'] = ($saved['document'] ?? []) + [
        'hints' => 'off', 'grading' => false, 'attemptFloor' => false, 'rubric' => '', 'rubricOverrides' => [],
        'hintNotes' => '', 'gradingExamples' => '',
    ];
    return $saved;
}

function stemStudioSaveQuestionRubrics(PDO $db, int $aid, array $rubrics): ?array {
    if (!$rubrics) {
        return null;
    }
    $settings = stemStudioSettings($db, $aid);
    $document = $settings['document'];
    $document['rubricOverrides'] = $rubrics + $document['rubricOverrides'];
    return stemStudioSave($db, $aid, 0, 'settings', $settings['revision'], $document);
}

function stemStudioAllowsHints(string $submitBy, string $display, int $timeLimit, bool $hasPassword): bool {
    return $submitBy === 'by_question' && in_array($display, ['full', 'fullpaged', 'skip'], true)
        && $timeLimit === 0 && !$hasPassword;
}

function stemStudioIsOwnAssessmentPreview(): bool {
    global $teacherid, $inInstrStuView, $instrPreviewId;
    return !isset($_GET['uid']) && !isset($_SESSION['isdiag']) && !isset($instrPreviewId) &&
        (isset($teacherid) || !empty($inInstrStuView));
}

// Session budgets keep duplicate clicks and repeated help requests bounded.
function stemStudioUseModelBudget(string $use, int $limit): void {
    $now = time();
    $slot = intdiv($now, 900);
    $count = (int)($_SESSION['stem_model_calls'][$use][$slot] ?? 0);
    if ($count >= $limit) {
        throw new StemStudioModelBudgetExceeded(($slot + 1) * 900 - $now);
    }
    $_SESSION['stem_model_calls'][$use] = [$slot => $count + 1];
}

function stemStudioJson(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
}
