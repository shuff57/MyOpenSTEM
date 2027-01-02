<?php
// Which assignments reach a student's "To do" list, and which status words they get (includes/stemstatus.php).
// Run by check.py inside the app container, on the seeded data. Every change is made inside a transaction and
// rolled back, so the data is left as it was.
require_once '/var/www/html/config.php';
require_once '/var/www/html/includes/stemstatus.php';

$one = function ($sql, $args) use ($DBH) {
    $stm = $DBH->prepare($sql);
    $stm->execute($args);
    return $stm->fetchColumn(0);
};
$run = function ($sql, $args) use ($DBH) {
    $DBH->prepare($sql)->execute($args);
};
$cid = 1;
$uid = (int) $one('SELECT id FROM imas_users WHERE SID=?', ['jprice']);
$userid = $uid; // the prerequisite check reads this global
$aid = [];
$item = [];
foreach (['linear' => 'Linear equations practice', 'explain' => 'Explain your reasoning',
          'slope' => 'Slope and intercept quiz', 'ineq' => 'Inequalities homework'] as $key => $name) {
    $aid[$key] = (int) $one('SELECT id FROM imas_assessments WHERE courseid=? AND name=?', [$cid, $name]);
    $item[$key] = (int) $one("SELECT id FROM imas_items WHERE itemtype='Assessment' AND typeid=?", [$aid[$key]]);
}
$order = unserialize($one('SELECT itemorder FROM imas_courses WHERE id=?', [$cid]));
$inBlock = function ($key, $block) use ($order, $item, $cid, $run) {
    $items = [];
    foreach ($order as $it) {
        $items[] = $it === $item[$key]
            ? $block + ['name' => 'Unit', 'id' => 9, 'startdate' => 0, 'enddate' => 2000000000, 'avail' => 2,
                        'SH' => 'HO', 'colors' => '', 'public' => 0, 'fixedheight' => 0, 'grouplimit' => [],
                        'items' => [$it]]
            : $it;
    }
    $run('UPDATE imas_courses SET itemorder=? WHERE id=?', [serialize($items), $cid]);
};
$except = function ($key, $islate, $waive) use ($run, $uid, $aid) {
    $run("INSERT INTO imas_exceptions (userid,assessmentid,itemtype,startdate,enddate,islatepass,waivereqscore)
          VALUES (?,?,'A',0,?,?,?)", [$uid, $aid[$key], time() + 86400, $islate, $waive]);
};
$prereq = function ($need, $of) use ($run, $aid) {
    $run('UPDATE imas_assessments SET reqscorejson=?,reqscoretype=1 WHERE id=?',
        [json_encode([$aid[$of], 100, 1]), $aid[$need]]);
};

$failed = 0;
$expect = function ($case, $want, $got) use (&$failed) {
    if ($want === $got) {
        echo "ok   $case\n";
    } else {
        $failed++;
        echo "FAIL $case: wanted ", json_encode($want), " got ", json_encode($got), "\n";
    }
};
$todo = function ($who = null, $preview = false) use ($cid, $uid) {
    $work = stemOpenWork($cid, $who ?? $uid, $preview);
    usort($work, function ($a, $b) {
        return $a['enddate'] <=> $b['enddate'];
    });
    return array_column($work, 'name');
};
$case = function ($name, $want, $change) use ($DBH, $expect, $todo) {
    $DBH->beginTransaction();
    $change();
    $expect($name, $want, $todo());
    $DBH->rollBack();
};

$quiz = 'Slope and intercept quiz';
$homework = 'Inequalities homework';
$essay = 'Explain your reasoning';
$case('open and unfinished, due next first', [$quiz, $homework], function () {
});
$case('block for another section', [$quiz], function () use ($inBlock) {
    $inBlock('ineq', ['grouplimit' => ['s-9']]);
});
$case('block that has not opened', [$quiz], function () use ($inBlock) {
    $inBlock('ineq', ['avail' => 1, 'startdate' => time() + 86400]);
});
$case('open block', [$quiz, $homework], function () use ($inBlock) {
    $inBlock('ineq', ['avail' => 1]);
});
$case('assignment that has not opened', [$quiz], function () use ($run, $aid) {
    $run('UPDATE imas_assessments SET startdate=? WHERE id=?', [time() + 86400, $aid['ineq']]);
});
$case('hidden assignment', [$quiz], function () use ($run, $aid) {
    $run('UPDATE imas_assessments SET avail=0 WHERE id=?', [$aid['ineq']]);
});
$case('prerequisite not met', [$quiz], function () use ($prereq) {
    $prereq('ineq', 'slope');
});
$case('prerequisite waived', [$essay, $quiz, $homework], function () use ($prereq, $except) {
    $prereq('explain', 'slope');
    $except('explain', 0, 1);
});
$case('excused', [$quiz], function () use ($run, $uid, $cid, $aid) {
    $run("INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) VALUES (?,?,'A',?,?)",
        [$uid, $cid, $aid['ineq'], time()]);
});
$case('extension reopens past work', [$essay, $quiz, $homework], function () use ($except) {
    $except('explain', 0, 0);
});
$case('LatePass reopens past work', [$essay, $quiz, $homework], function () use ($except) {
    $except('explain', 1, 0);
});
$case('extended, inside a closed block', [$essay, $quiz, $homework], function () use ($inBlock, $except) {
    $inBlock('explain', ['avail' => 1, 'enddate' => time() - 86400]);
    $except('explain', 0, 0);
});
// jprice answered all of linear and got one question wrong with tries left
$case('reopened homework with a wrong answer comes back', ['Linear equations practice', $quiz, $homework], function () use ($except) {
    $except('linear', 0, 0);
});
$case('finished work with no tries left drops off, even with an extension', [$quiz, $homework], function () use ($except, $run, $aid) {
    $run('UPDATE imas_assessments SET defattempts=1 WHERE id=?', [$aid['linear']]);
    $except('linear', 0, 0);
});

// how much of what has opened is done, whatever its age
$count = function ($name, $want, $change) use ($DBH, $expect, $cid, $uid) {
    $DBH->beginTransaction();
    $change();
    $missed = $comments = $progress = null;
    stemOpenWork($cid, $uid, false, $missed, $comments, 14, $progress);
    $expect($name, $want, [$progress['done'], $progress['total']]);
    $DBH->rollBack();
};
$age = function ($key) use ($run, $aid) {
    $run('UPDATE imas_assessments SET startdate=1,enddate=? WHERE id=?', [time() - 30 * 86400, $aid[$key]]);
};
// The heading describes the recent list. Class progress still includes older work.
$DBH->beginTransaction();
$age('explain');
$missed = $comments = $progress = [];
stemOpenWork($cid, $uid, false, $missed, $comments, 14, $progress);
$expect('older work stays outside the recent list', [], $missed);
$expect('older work contributes only to class progress', [1, 4, ''],
    [$progress['done'], $progress['total'], stemMissingSummary($missed, 14)]);
$another = ['cid' => $cid + 1, 'enddate' => time() - 3600];
$expect('empty list plus recent work in another class', '1 missing in the last 14 days',
    stemMissingSummary(array_merge($missed, [$another]), 14));
$_SESSION['stemjoinedat'][$cid] = time();
stemOpenWork($cid, $uid, false, $missed, $comments, 14, $progress);
$expect('older work before joining is not called missing', [1, 3, ''],
    [$progress['done'], $progress['total'], stemMissingSummary($missed, 14)]);
$prior = ['cid' => $cid, 'enddate' => time() - 3600];
$expect('joining affects only the new class', '1 missing in the last 14 days',
    stemMissingSummary([$prior, $another], 14));
unset($_SESSION['stemjoinedat'][$cid]);
$expect('all recent rows without a joining marker', '2 missing in the last 14 days',
    stemMissingSummary([$prior, $another], 14));
$DBH->rollBack();

$count('done so far', [1, 4], function () {
});
$count('done long ago still counts', [1, 4], function () use ($age) {
    $age('linear');
});
$count('missed long ago is not done', [1, 4], function () use ($age) {
    $age('explain');
});
$count('a zero entered on paper is still recorded work', [2, 4], function () use ($run, $aid, $uid) {
    $run('INSERT INTO imas_assessment_records (assessmentid,userid,score,scoreddata) VALUES (?,?,0,?)',
        [$aid['explain'], $uid, gzcompress(json_encode(['scoreoverride' => 0]))]);
});
$count('a score typed in for old work done on paper', [2, 4], function () use ($age, $run, $aid, $uid) {
    $age('explain');
    $run("INSERT INTO imas_assessment_records (assessmentid,userid,score,scoreddata) VALUES (?,?,8,'')", [$aid['explain'], $uid]);
});
$count('work that has not opened is not counted', [1, 3], function () use ($run, $aid) {
    $run('UPDATE imas_assessments SET startdate=? WHERE id=?', [time() + 86400, $aid['ineq']]);
});
$count('excused work is not counted', [1, 3], function () use ($run, $uid, $cid, $aid) {
    $run("INSERT INTO imas_excused (userid,courseid,type,typeid,dateset) VALUES (?,?,'A',?,?)",
        [$uid, $cid, $aid['ineq'], time()]);
});
$count('what was due before a student joined is not counted', [1, 3], function () use ($cid) {
    $_SESSION['stemjoinedat'][$cid] = time();
});
$count('nor is what was due long before', [1, 3], function () use ($age) {
    $age('explain');
});
unset($_SESSION['stemjoinedat']);

// the line under "To do" counts all of it, and says how much comes soon
$due = function (...$days) {
    return array_map(function ($d) { return ['enddate' => time() + $d * 86400]; }, $days);
};
foreach ([['Nothing due right now.', []], ['1 assignment, due in the next 7 days', [2]], ['2 assignments, all due in the next 7 days', [2, 5]],
    ['3 assignments, 2 due in the next 7 days', [2, 5, 9]], ['1 assignment, not due in the next 7 days', [9]],
    ['2 assignments, none due in the next 7 days', [9, 12]]] as [$words, $days]) {
    $expect($words, $words, stemTodoCount($due(...$days), time()));
}

// a score reaches the lists only when the class page may show it
$score = function ($more) {
    return stemScoreShown($more + ['ver' => 2, 'scoresingb' => 'immediately', 'enddate' => time() - 3600, 'allowlate' => 0, 'LPcutoff' => 0,
        'manualreleased' => 0], time(), 24, 2000000000);
};
$expect('a score shown at once', true, $score([]));
$expect('a score never shown', false, $score(['scoresingb' => 'never']));
$expect('a score after the due date, before it', false, $score(['scoresingb' => 'after_due', 'enddate' => time() + 3600]));
$expect('a score after the due date, after it', true, $score(['scoresingb' => 'after_due']));
$expect('a score the teacher has not released', false, $score(['scoresingb' => 'manual']));
$expect('a score the teacher has released', true, $score(['scoresingb' => 'manual', 'manualreleased' => 1]));
$expect('a score that waits for a LatePass', false, $score(['scoresingb' => 'after_lp', 'allowlate' => 2]));
$expect('a score that waits for a LatePass until its cutoff', true, $score(['scoresingb' => 'after_lp', 'allowlate' => 2, 'LPcutoff' => time() - 60]));

$expect('questions in a list with a pool of two', 4, stemQuestionCount('3,2|0~5~6~7,8'));
$expect('questions in the newer list', 3, stemQuestionCount('[4,{"type":"pool","n":2,"qids":[5,6,7]}]'));
$expect('one question', 1, stemQuestionCount('12'));
$expect('no questions', 0, stemQuestionCount(''));

$teacher = (int) $one('SELECT id FROM imas_users WHERE SID=?', ['rrivera']);
$expect('someone not in the class', [], $todo($teacher));
$expect('a teacher previewing Student view', [$quiz, $homework], $todo($teacher, true));

// homework answered in full but partly wrong: still to do while tries are left
$answers = function ($tries, $raw) {
    return ['rawscore' => $raw, 'question_versions' => [['qid' => 7, 'tries' => [array_fill(0, $tries, ['raw' => $raw])]]]];
};
$expect('a wrong answer with tries left', 1, stemRetryCount([$answers(1, 0)], [7 => 3]));
$expect('a wrong answer with no tries left', 0, stemRetryCount([$answers(3, 0)], [7 => 3]));
$expect('a wrong answer, unlimited tries', 1, stemRetryCount([$answers(9, 0)], [7 => 0]));
$expect('a right answer', 0, stemRetryCount([$answers(1, 1)], [7 => 3]));
$expect('a withdrawn question', 0, stemRetryCount([$answers(1, 0)], []));
$expect('waiting for the teacher', 0, stemRetryCount([$answers(1, -2)], [7 => 3]));
$with = function ($more, $q = null) use ($answers) {
    $q = $q ?? $answers(1, 0);
    $q['question_versions'][0] = $more + $q['question_versions'][0];
    return $q;
};
$right = $answers(1, 1);
$right['rawscore'] = 0.5;
$expect('a part never answered', 1, stemRetryCount([$with(['answeights' => [0.5, 0.5]], $right)], [7 => 3]));
$expect('the answer was shown', 0, stemRetryCount([$with(['jumptoans' => true])], [7 => 3]));
$expect('the teacher set the score', 0, stemRetryCount([$with(['scoreoverride' => 0.8])], [7 => 3]));
$expect('the teacher set the only part', 0, stemRetryCount([$with(['scoreoverride' => [0 => 1]])], [7 => 3]));
$similar = $answers(3, 0);
$similar['question_versions'][] = ['qid' => 7, 'tries' => []];
$expect('a similar question not answered yet', 1, stemRetryCount([$similar], [7 => 3]));
$stored = function ($data, $over = []) {
    return stemRecordState($over + ['status' => 0, 'lastchange' => 1, 'timelimitexp' => 0,
        'scoreddata' => gzencode(json_encode($data)), 'maxtries' => [7 => 3]], time());
};
$essay_and_wrong = ['assess_versions' => [['questions' => [$answers(1, -2), $answers(1, 0)]]]];
$expect('an essay beside a wrong answer', ['grading', 1],
    [$stored($essay_and_wrong)['state'], $stored($essay_and_wrong)['retry'] ?? 0]);
$expect('score set for the whole assignment', 0, $stored(['scoreoverride' => 5] + $essay_and_wrong)['retry'] ?? 0);
$expect('time limit ran out on homework', 0, $stored($essay_and_wrong, ['timelimitexp' => time() - 60])['retry'] ?? 0);

$rec = ['status' => 0, 'lastchange' => 0, 'timelimitexp' => 0, 'scoreddata' => ''];
$now = time();
$state = function ($over) use ($rec, $now) {
    return stemRecordState($over + $rec, $now)['state'];
};
$expect('no record', 'none', stemRecordState(null, $now)['state']);
$expect('practice only', 'none', $state(['status' => 16]));
$expect('open attempt', 'started', $state(['status' => 1]));
$expect('a second try after turning in', 'retake', $state(['status' => 65]));
$expect('time limit ran out', 'timeup', $state(['status' => 1, 'timelimitexp' => $now - 60]));
$expect('turned in', 'done', $state(['status' => 64, 'lastchange' => $now]));
$expect('time ran out, extra time given', 'started',
    $state(['status' => 1, 'timelimitexp' => $now - 60, 'extratime' => 1]));
$expect('turned in, extra time given', 'started',
    $state(['status' => 64, 'lastchange' => $now, 'extratime' => 1]));

$DBH->beginTransaction();
$run('UPDATE imas_assessments SET timelimit=600 WHERE id=?', [$aid['slope']]);
$run('INSERT INTO imas_assessment_records (assessmentid,userid,status,lastchange,starttime,timelimitexp,scoreddata)
      VALUES (?,?,1,?,?,?,?)', [$aid['slope'], $uid, $now, $now - 900, $now - 60, '']);
$expect('a quiz whose time ran out is off the list', [$homework], $todo());
$run("INSERT INTO imas_exceptions (userid,assessmentid,itemtype,startdate,enddate,timeext) VALUES (?,?,'A',0,?,15)",
    [$uid, $aid['slope'], $now + 2 * 86400]);
$expect('extra time puts it back', [$quiz, $homework], $todo());
$DBH->rollBack();

exit($failed ? 1 : 0);
