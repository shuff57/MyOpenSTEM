<?php

class StemStudioConflict extends RuntimeException {}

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
        'hints' => 'off', 'grading' => false, 'rubric' => '', 'hintNotes' => '',
    ];
    return $saved;
}

function stemStudioModelReady(bool $grading = false): bool {
    global $CFG;
    return !empty($CFG['GEN']['stem_ai_url']) &&
        (!empty($CFG['GEN']['stem_ai_model']) || ($grading && !empty($CFG['GEN']['stem_ai_grading_model'])));
}

function stemStudioCanGradeWithAi(): bool {
    global $CFG;
    return stemStudioModelReady(true) && !empty($CFG['GEN']['stem_ai_response_text']);
}

function stemStudioAllowsHints(string $submitBy, string $display, int $timeLimit, bool $hasPassword): bool {
    return $submitBy === 'by_question' && in_array($display, ['full', 'fullpaged', 'skip'], true)
        && $timeLimit === 0 && !$hasPassword;
}

// All three workflows use this adapter. The request never chooses the provider or credentials.
function stemStudioModel(string $instruction, array $content, bool $grading = false, ?array $schema = null): array {
    global $CFG;
    if (!stemStudioModelReady($grading)) {
        throw new RuntimeException(_('The site administrator has not configured an AI model.'));
    }
    $url = rtrim($CFG['GEN']['stem_ai_url'], '/') . '/api/chat';
    $payload = [
        'model' => $grading && !empty($CFG['GEN']['stem_ai_grading_model'])
            ? $CFG['GEN']['stem_ai_grading_model'] : $CFG['GEN']['stem_ai_model'],
        'stream' => false,
        'think' => false,
        'options' => ['temperature' => 0.15],
        'messages' => [
            ['role' => 'system', 'content' => $instruction],
            ['role' => 'user', 'content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)],
        ],
    ];
    if (!preg_match('/(?:[:\-]cloud)$/i', $payload['model'])) {
        $payload['format'] = $schema ?? 'json';
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 70,
    ]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if ($status !== 200 || !is_string($response) || strlen($response) > 200000) {
        throw new RuntimeException(_('The AI model did not complete the request. Try again in a moment.'));
    }
    $reply = json_decode($response, true);
    $message = trim($reply['message']['content'] ?? '');
    $message = preg_replace('/^\`\`\`(?:json)?\s*|\s*\`\`\`$/i', '', $message);
    $decoded = json_decode($message, true, 32);
    if (!is_array($decoded) || array_is_list($decoded)) {
        throw new RuntimeException(_('The AI model returned an invalid result. Try again.'));
    }
    return $decoded;
}

// Session budgets keep duplicate clicks and repeated help requests bounded.
function stemStudioUseModelBudget(string $use, int $limit): void {
    $slot = intdiv(time(), 900);
    $count = (int)($_SESSION['stem_model_calls'][$use][$slot] ?? 0);
    if ($count >= $limit) {
        throw new RuntimeException(_('The AI request limit has been reached. Try again in a few minutes.'));
    }
    $_SESSION['stem_model_calls'][$use] = [$slot => $count + 1];
}

function stemStudioJson(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
}
