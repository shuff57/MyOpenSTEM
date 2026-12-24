<?php
// Score-engine hook for tests: keeps the AI notes of the last multipart
// question, which standalone scoring does not return.
function onScorePartMultiPart(array $data, $result): array {
    $GLOBALS['stemTestAiChecks'] = $data['aiChecks'] ?? [];
    return $data;
}
// Marks every suggested part 1 so wording tests can assert what the judge
// would offer a teacher, after proving the suggestion earned nothing.
function stemTestOffered(array $raw): array {
    foreach ($GLOBALS['stemTestAiChecks'] ?? [] as $part => $check) {
        if ($check['state'] !== 'suggested') continue;
        if ((float)$raw[$part] !== 0.0) throw new LogicException('An AI suggestion earned credit');
        $raw[$part] = 1.0;
    }
    return $raw;
}
