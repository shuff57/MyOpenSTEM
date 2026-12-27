<?php
// Writes the written questions as an importable library pack (Import Libraries, or Import Questions):
//   php pack.php <work dir> > pack.imas        (pack.sh runs this in a container)
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/parse.php';
$work = rtrim($argv[1], '/');
$book = seedBook($work);
$questions = seedQuestions($work);
if (!$questions || str_starts_with($book['attribution'], 'FILL IN')) {
    fwrite(STDERR, $questions ? "Set the attribution in book.json\n" : "No question files\n");
    exit(1);
}
$stamp = max(array_map('filemtime', glob("$work/q/*.q")));
$top = $book['book'];
$chapter = seedChapterLabel($book);

$o = "PACKAGE DESCRIPTION\n$top, $chapter questions\nINSTALLNAME\nMyOpenSTEM\n";
$libs = [$top => [1, 0], $chapter => [2, 1]];
foreach ($questions as $q) {
    $libs[$q['section']] ??= [count($libs) + 1, 2];
}
foreach ($libs as $name => [$id, $parent]) {
    $label = seedLibraryLabel($name);
    $o .= "\nSTART LIBRARY\nID\n$id\nUID\n" . seedUid($book, "lib/$name") . "\nLASTMODDATE\n$stamp\nOWNERID\n1\nUSERIGHTS\n0\nNAME\n$label\nPARENT\n$parent\n";
}
$qid = 0;
$items = [];
foreach ($questions as $q) {
    $items[$libs[$q['section']][0]][] = $qid++;
}
foreach ($items as $lib => $list) {
    $o .= "\nSTART LIBRARY ITEMS\nLIBID\n$lib\nQSETIDS\n" . implode(',', $list) . "\n";
}
$qid = 0;
foreach ($questions as $id => $q) {
    $o .= "\nSTART QUESTION\nQID\n" . $qid++ . "\n\nUQID\n" . seedUid($book, $id) . "\n\nLASTMOD\n$stamp\n\nDESCRIPTION\n{$q['TITLE']}\n\nAUTHOR\nMyOpenSTEM\n\nOWNERID\n1\n\nUSERIGHTS\n0\n"
        . "\nCONTROL\n{$q['CONTROL']}\n\nQCONTROL\n\n\nQTYPE\n{$q['TYPE']}\n\nQTEXT\n{$q['QTEXT']}\n\nANSWER\n\n\nSOLUTION\n{$q['SOLUTION']}\n\nSOLUTIONOPTS\n{$q['solutionopts']}\n\nEXTREF\n{$q['extref']}\n\nLICENSE\n3\n\nANCESTORAUTHORS\n\n\nOTHERATTRIBUTION\n{$book['attribution']}\n";
}
// A question line that equals a section header would cut the question short on import.
foreach ($questions as $id => $q) {
    foreach (preg_split('/\n/', $q['CONTROL'] . "\n" . $q['QTEXT'] . "\n" . $q['SOLUTION']) as $line) {
        if (preg_match('/^(DESCRIPTION|QID|UQID|LASTMOD|AUTHOR|OWNERID|USERIGHTS|CONTROL|QCONTROL|QTEXT|QTYPE|ANSWER|SOLUTION|SOLUTIONOPTS|EXTREF|LICENSE|ANCESTORAUTHORS|OTHERATTRIBUTION|QIMGS|START QUESTION)$/', rtrim($line))) {
            fwrite(STDERR, "$id has a line that reads as a pack header: $line\n");
            exit(1);
        }
    }
}
echo $o;
