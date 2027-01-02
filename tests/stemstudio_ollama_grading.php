<?php
// Check the provider request without sending a question or contacting a model.
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../includes/stemstudiomodels.php';
require_once __DIR__ . '/../includes/stemstudiochecklistgrading.php';

$instruction = stemStudioChecklistInstruction();
$user = ['role' => 'user', 'content' => '{"response":"sample"}'];
foreach ([1, 3] as $count) {
    $schema = stemStudioChecklistSchema($count);
    foreach (['fixture:cloud', 'fixture-cloud'] as $model) {
        $request = stemStudioOllamaPayload($model, $instruction, $user, 'grade', $schema);
        if (array_key_exists('format', $request) || $request['messages'][1] !== $user ||
            !str_starts_with($request['messages'][0]['content'], $instruction) ||
            !str_contains($request['messages'][0]['content'], json_encode($schema, JSON_THROW_ON_ERROR))) {
            throw new RuntimeException('Cloud graders need the full checklist shape in the system instruction');
        }
    }
    $local = stemStudioOllamaPayload('fixture', $instruction, $user, 'grade', $schema);
    if ($local['format'] !== $schema || $local['messages'][0]['content'] !== $instruction) {
        throw new RuntimeException('Local graders should keep their structured output and prompt');
    }
}
foreach ([['hint', $schema], ['grade', null]] as [$task, $format]) {
    $request = stemStudioOllamaPayload('fixture:cloud', $instruction, $user, $task, $format);
    if (array_key_exists('format', $request) || $request['messages'][0]['content'] !== $instruction) {
        throw new RuntimeException('Requests outside structured grading should keep their original prompt');
    }
}
echo "Ollama grading payload checks passed\n";
