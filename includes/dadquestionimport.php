<?php

require_once __DIR__ . '/vendor/dad/momformat.php';

function loadDadQuestionFile(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
        !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException(_('Choose a DAD question file.'));
    }
    $source = file_get_contents($file['tmp_name'], false, null, 0, 65537);
    if ($source === false || strlen($source) > 65536 || !mb_check_encoding($source, 'UTF-8') || str_contains($source, "\0")) {
        throw new InvalidArgumentException(_('Choose a UTF-8 DAD question file of up to 64 KB.'));
    }
    return dadQuestionEditorFields($source);
}

function dadQuestionEditorFields(string $source): array {
    $source = preg_replace('/^\xEF\xBB\xBF/', '', $source);
    if (!preg_match('/^\/\/ === COMMON CONTROL[^\r\n]*===\h*$/mi', $source)) {
        throw new InvalidArgumentException(_('This file is missing the DAD Common Control section.'));
    }
    $question = dad_parse_mom($source);
    $types = ['number', 'calculated', 'complex', 'calccomplex', 'choices', 'multans', 'matching', 'numfunc',
        'string', 'essay', 'file', 'draw', 'ntuple', 'calcntuple', 'complexntuple', 'calccomplexntuple',
        'algntuple', 'matrix', 'calcmatrix', 'complexmatrix', 'calccomplexmatrix', 'algmatrix', 'interval',
        'calcinterval', 'chemeqn', 'molecule', 'multipart', 'conditional'];
    $type = strtolower($question['qtype']);
    if (!in_array($type, $types, true) || $question['qtext'] === '') {
        throw new InvalidArgumentException(_('The DAD file needs a supported question type and question text.'));
    }
    preg_match('/^\/\/ === NAME - DESCRIPTION:\h*(.*?)\h*===\h*$/mi', $source, $match);
    $description = trim($match[1] ?? '');
    $solution = $question['solution'];
    if ($solution === '' && preg_match('/^\h*\$solutionguide\h*(?:\.=|=)/m', $question['control'])) {
        $solution = '$solutionguide';
    }
    return ['description' => $description === '' ? _('Imported DAD question') : mb_substr($description, 0, 254),
        'qtype' => $type, 'control' => $question['control'], 'qtext' => $question['qtext'], 'solution' => $solution];
}
