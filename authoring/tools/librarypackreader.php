<?php

// The importer is a web page. Isolate just its two readers from the trusted
// checkout so init.php, request handling and database access never run.
function importerFunction(string $source, array $tokens, string $name): string {
    foreach ($tokens as $i => $token) {
        if ($token->id !== T_FUNCTION || $tokens[$i + 2]->text !== $name) {
            continue;
        }
        $depth = 0;
        for ($j = $i; $j < count($tokens); $j++) {
            $part = $tokens[$j];
            if ($part->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif ($part->is('}') && --$depth === 0) {
                return substr($source, $token->pos, $part->pos + 1 - $token->pos);
            }
        }
    }
    throw new RuntimeException('import parser has changed');
}

function loadImportParser(): void {
    $source = file_get_contents(dirname(__DIR__, 2) . '/admin/importlib.php');
    $tokens = PhpToken::tokenize($source);
    $libs = importerFunction($source, $tokens, 'parselibs');
    $questions = importerFunction($source, $tokens, 'parseqs');
    $writer = importerFunction($source, $tokens, 'writeq');
    // Return each row at the database boundary. No question or workspace
    // bytes enter the PHP source, only function definitions from importlib.php.
    $questions = str_replace($writer, '', $questions, $count);
    if ($count !== 1 || str_contains($libs . $questions, '$DBH')) {
        throw new RuntimeException('cannot isolate the offline import parser');
    }
    $questions = str_replace('writeq(', 'captureLibraryQuestion(', $questions);
    eval($libs . "\n" . $questions);
}

function captureLibraryQuestion(array $question, $rights, $number): array {
    return $question;
}
