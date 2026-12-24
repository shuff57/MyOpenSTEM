<?php
// Stand-in judge for gradebook requests, chosen by STEM_TEST_JUDGE. No model
// is ever called. Each judged response is appended to STEM_TEST_JUDGE_LOG.
$mode = getenv('STEM_TEST_JUDGE');
if ($mode === 'off') {
    $CFG['GEN']['stem_cell_meaning'] = false;
} else {
    $GLOBALS['stemCellMeaningTestJudge'] = static function (array $cells) use ($mode): array {
        foreach ($cells as $cell) file_put_contents(getenv('STEM_TEST_JUDGE_LOG'), $cell['response'] . "\n", FILE_APPEND);
        if ($mode === 'throw') throw new RuntimeException('timed out');
        return array_map(static fn($cell) => $mode === 'mixed' && $cell['response'] === 'chloroplast'
            ? 'different' : 'same', $cells);
    };
}
