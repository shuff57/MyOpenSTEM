<?php
// Who counts as finished, started, not started or waiting to be graded (includes/stemprogress.php).
// Run by check.py inside the app container, on the seeded data. Every change is made inside a transaction and
// rolled back, so the data is left as it was.
require_once '/var/www/html/config.php';
require_once '/var/www/html/includes/stemprogress.php';

$one = function ($sql, $args) use ($DBH) {
    $stm = $DBH->prepare($sql);
    $stm->execute($args);
    return $stm->fetchColumn(0);
};
$run = function ($sql, $args) use ($DBH) {
    $DBH->prepare($sql)->execute($args);
};
$cid = 1;
$uid = [];
foreach (['nkim', 'swhitfield', 'pnair', 'mchen', 'dbrooks'] as $name) {
    $uid[$name] = (int) $one('SELECT id FROM imas_users WHERE SID=?', [$name]);
}
$aid = [];
foreach (['linear' => 'Linear equations practice', 'explain' => 'Explain your reasoning',
          'slope' => 'Slope and intercept quiz'] as $key => $name) {
    $aid[$key] = (int) $one('SELECT id FROM imas_assessments WHERE courseid=? AND name=?', [$cid, $name]);
}

$failed = 0;
$expect = function ($case, $want, $got) use (&$failed) {
    if ($want === $got) {
        echo "ok   $case\n";
    } else {
        $failed++;
        echo "FAIL $case: wanted ", json_encode($want), " got ", json_encode($got), "\n";
    }
};
$counts = function ($key) use ($cid, $aid) {
    $g = stemGroups($cid, [$aid[$key]], stemRoster($cid))[$aid[$key]];
    return [count($g['finished']), count($g['started']), count($g['none']), count($g['grade'])];
};
$case = function ($name, $key, $want, $change) use ($DBH, $expect, $counts) {
    $DBH->beginTransaction();
    $change();
    $expect($name, $want, $counts($key));
    $DBH->rollBack();
};
$nothing = function () {
};
// finished, started, not started, to grade
$case('by-question homework', 'linear', [6, 1, 1, 0], $nothing);
$case('a recorded paper score finishes unopened work', 'linear', [7, 1, 0, 0], function () use ($run, $uid, $aid) {
    $run("INSERT INTO imas_assessment_records (assessmentid,userid,status,lastchange,score,scoreddata)
          VALUES (?,?,0,0,15,'')", [$aid['linear'], $uid['swhitfield']]);
});
$case('points on an open first try do not finish it', 'linear', [6, 1, 1, 0], function () use ($run, $uid, $aid) {
    $run('UPDATE imas_assessment_records SET score=15 WHERE assessmentid=? AND userid=?', [$aid['linear'], $uid['nkim']]);
});
$case('written answers wait for grading', 'explain', [5, 0, 3, 4], $nothing);
$case('quiz with one unsubmitted attempt', 'slope', [4, 1, 3, 0], $nothing);
$DBH->beginTransaction();
$quizWork = json_decode(Sanitize::gzexpand($one('SELECT scoreddata FROM imas_assessment_records
    WHERE assessmentid=? AND userid=?', [$aid['slope'], $uid['pnair']])), true);
foreach ($quizWork['assess_versions'][0]['questions'] as $qn => $q) {
    $quizWork['autosaves'][$qn] = ['answer' => '4'];
}
$run('UPDATE imas_assessment_records SET scoreddata=? WHERE assessmentid=? AND userid=?',
    [gzcompress(json_encode($quizWork)), $aid['slope'], $uid['pnair']]);
$expect('a quiz with every answer saved is still open', 'Not turned in',
    stemUnfinished($cid)[$aid['slope']][$uid['pnair']] ?? '');
$DBH->rollBack();
$case('an excused student is not counted', 'linear', [6, 1, 0, 0], function () use ($run, $uid, $cid, $aid) {
    $run("INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) VALUES (?,?,'A',?,?)",
        [$uid['swhitfield'], $cid, $aid['linear'], time()]);
});
$case('a locked student is not counted', 'linear', [6, 0, 1, 0], function () use ($run, $uid, $cid) {
    $run('UPDATE imas_students SET locked=1 WHERE userid=? AND courseid=?', [$uid['nkim'], $cid]);
});
$case('a written answer in unfinished work still needs grading', 'explain', [4, 1, 3, 4],
    function () use ($run, $uid, $aid) {
        $run("UPDATE imas_assessments SET submitby='by_question' WHERE id=?", [$aid['explain']]);
        $run('UPDATE imas_assessment_records SET status=2 WHERE userid=? AND assessmentid=?',
            [$uid['nkim'], $aid['explain']]);
    });
$case('a second try after turning in still counts as finished', 'slope', [4, 1, 3, 0],
    function () use ($run, $uid, $aid) {
        $run('UPDATE imas_assessment_records SET status=65 WHERE userid=? AND assessmentid=?',
            [$uid['mchen'], $aid['slope']]);
    });

$DBH->beginTransaction();
$run("UPDATE imas_students SET section='9' WHERE userid=? AND courseid=?", [$uid['dbrooks'], $cid]);
$item = (int) $one("SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=?", [$aid['slope']]);
$order = unserialize($one('SELECT itemorder FROM imas_courses WHERE id=?', [$cid]));
$items = [];
foreach ($order as $it) {
    $items[] = $it === $item ? ['name' => 'Unit', 'id' => 9, 'startdate' => 0, 'enddate' => 2000000000, 'avail' => 2,
        'SH' => 'HO', 'colors' => '', 'public' => 0, 'fixedheight' => 0, 'grouplimit' => ['s-9'], 'items' => [$it]] : $it;
}
$run('UPDATE imas_courses SET itemorder=? WHERE id=?', [serialize($items), $cid]);
$expect('a section-limited assignment counts only that section', [1, 0, 0, 0], $counts('slope'));
$DBH->rollBack();

$DBH->beginTransaction();
$run("UPDATE imas_questionset SET qtype='conditional',control=? WHERE qtype='essay'", ['$answer = "manual"']);
$expect('a manual conditional question waits for grading', [5, 0, 3, 4], $counts('explain'));
$DBH->rollBack();

$DBH->beginTransaction();
$run("UPDATE imas_students SET section='9' WHERE userid=? AND courseid=?", [$uid['dbrooks'], $cid]);
$item = (int) $one("SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=?", [$aid['explain']]);
$items = [];
foreach (unserialize($one('SELECT itemorder FROM imas_courses WHERE id=?', [$cid])) as $it) {
    $items[] = $it === $item ? ['name' => 'Unit', 'id' => 9, 'startdate' => 0, 'enddate' => 2000000000, 'avail' => 2,
        'SH' => 'HO', 'colors' => '', 'public' => 0, 'fixedheight' => 0, 'grouplimit' => ['s-9'], 'items' => [$it]] : $it;
}
$run('UPDATE imas_courses SET itemorder=? WHERE id=?', [serialize($items), $cid]);
$expect('handed-in work still waits after a section change', [0, 0, 1, 4], $counts('explain'));
$DBH->rollBack();

$expect('the words', '5 of 8 finished · 4 to grade',
    stemCountWords(stemGroups($cid, [$aid['explain']], stemRoster($cid))[$aid['explain']]));

// who may need help
$help = function () use ($cid) {
    return array_column(stemNeedsHelp($cid), 'name');
};
$helpCase = function ($name, $want, $change) use ($DBH, $expect, $help) {
    $DBH->beginTransaction();
    $change();
    $expect($name, $want, $help());
    $DBH->rollBack();
};
$sam = 'Sam Whitfield';
$devon = 'Devon Brooks';
$helpCase('two missing, or a low average', [$sam, $devon], $nothing);
$finished = stemTally($cid);
$expect('no finished assignments', 0, $finished[$uid['swhitfield']]['finished'] ?? 0);
$expect('a finished answer awaiting grading still counts as finished', 1,
    $finished[$uid['pnair']]['finished'] - ($finished[$uid['pnair']]['scored'] ?? 0));
$helpCase('one past-due assignment and nothing graded', [$devon, $sam], function () use ($run, $aid) {
    $run('UPDATE imas_assessments SET enddate=? WHERE id=?', [time() + 86400, $aid['linear']]);
});
$helpCase('extensions mean the work is not missing yet', [$devon], function () use ($run, $uid, $aid) {
    foreach (['linear', 'explain'] as $key) {
        $run("INSERT INTO imas_exceptions (userid,assessmentid,itemtype,startdate,enddate) VALUES (?,?,'A',0,?)",
            [$uid['swhitfield'], $aid[$key], time() + 86400]);
    }
});
$helpCase('excused work is not missing', [$devon], function () use ($run, $uid, $cid, $aid) {
    foreach (['linear', 'explain'] as $key) {
        $run("INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) VALUES (?,?,'A',?,?)",
            [$uid['swhitfield'], $cid, $aid[$key], time()]);
    }
});
$helpCase('work not yet due is not missing', [$devon], function () use ($run, $aid) {
    foreach (['linear', 'explain'] as $key) {
        $run('UPDATE imas_assessments SET enddate=? WHERE id=?', [time() + 86400, $aid[$key]]);
    }
});
$helpCase('work that does not count lists nobody', [], function () use ($run, $cid) {
    $run('UPDATE imas_assessments SET cntingb=3 WHERE courseid=?', [$cid]);
});
$helpCase('work in a hidden gradebook category lists nobody', [], function () use ($run, $cid) {
    $run("UPDATE imas_gbscheme SET defaultcat='0,0,0,0,0,1,0' WHERE courseid=?", [$cid]);
});
$DBH->beginTransaction();
$run('UPDATE imas_assessments SET reqscorejson=? WHERE id=?', [json_encode([$aid['linear'], 1, 1]), $aid['slope']]);
$devonRow = array_values(array_filter(stemNeedsHelp($cid), function ($row) use ($devon) {
    return $row['name'] === $devon;
}));
$expect('finished work behind a prerequisite still counts', 2, $devonRow[0]['scored'] ?? 0);
$DBH->rollBack();
$helpCase('a score typed in for work done on paper is not missing', [$devon], function () use ($run, $uid, $aid) {
    foreach (['linear', 'explain'] as $key) {
        $run("INSERT INTO imas_assessment_records (assessmentid,userid,status,lastchange,score,scoreddata)
              SELECT id,?,0,0,ptsposs,'' FROM imas_assessments WHERE id=?", [$uid['swhitfield'], $aid[$key]]);
    }
});

// The first option is stored as zero. Neither its position nor a blank answer is student-facing text.
$DBH->beginTransaction();
$quizWork = json_decode(Sanitize::gzexpand($one('SELECT scoreddata FROM imas_assessment_records
    WHERE assessmentid=? AND userid=?', [$aid['slope'], $uid['dbrooks']])), true);
$questions = &$quizWork['assess_versions'][0]['questions'];
foreach (['NA', '', null] as $blank) {
    $questions[2]['question_versions'][0]['tries'][0][0]['stuans'] = $blank;
    $questions[3]['question_versions'][0]['tries'][0][0]['stuans'] = '0';
    $run('UPDATE imas_assessment_records SET scoreddata=? WHERE assessmentid=? AND userid=?',
        [gzcompress(json_encode($quizWork)), $aid['slope'], $uid['dbrooks']]);
    $choices = [];
    foreach (stemMissedQuestions($cid, $uid['dbrooks']) as $q) {
        if ($q['aid'] === $aid['slope'] && $q['n'] >= 3) {
            $choices[$q['n']] = [$q['choice'] ?? null, $q['answer']];
        }
    }
    ksort($choices);
    $expect('blank choice and first option have distinct states without exposing indexes', [3 => [false, ''], 4 => [true, '']], $choices);
}
unset($questions[2]['question_versions'][0]['tries'][0][0]['stuans']);
$questions[3]['question_versions'][0]['tries'][1] = [['stuans' => 'NA']];
unset($questions);
$run('UPDATE imas_assessment_records SET scoreddata=? WHERE assessmentid=? AND userid=?',
    [gzcompress(json_encode($quizWork)), $aid['slope'], $uid['dbrooks']]);
$unknown = [];
foreach (stemMissedQuestions($cid, $uid['dbrooks']) as $q) {
    if ($q['aid'] === $aid['slope'] && $q['n'] >= 3) {
        $unknown[] = isset($q['choice']);
    }
}
$expect('missing or multipart response data is not called a blank choice', [false, false], $unknown);
$DBH->rollBack();

// stemMissedQuestions supplies the lowest scores first. A stronger answer in the first
// assignment must not push a weaker one from a different assignment behind the fold.
$trouble = [];
foreach ([[1, 7], [2, 1], [1, 4], [1, 5], [1, 6], [1, 1], [2, 3]] as [$assignment, $number]) {
    $trouble[] = ['aid' => $assignment, 'n' => $number, 'assignment' => 'Practice', 'name' => "Question $number"];
}
[$visible, $more] = explode('<details>', stemTroubleList($trouble, 'work.php?cid=1'));
$expect('same name, different assignments', 2, substr_count($visible, '<h3 '));
$expect('the hardest five stay visible', [true, true, false], [
    str_contains($visible, 'aid=2#qwrap1'), str_contains($visible, 'aid=1#qwrap7'), str_contains($visible, 'aid=1#qwrap1')
]);
$expect('no repeated question number for an unnamed problem', 5, substr_count($visible, '>View question</a>'));
$expect('links to unnamed problems include the number for screen readers', 5, substr_count($visible, 'aria-label="View question '));
$expect('both assignments are named again under more', 2, substr_count($more, '<h3 '));

exit($failed ? 1 : 0);
