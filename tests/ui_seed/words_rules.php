<?php
// How a date, a percent and a score are written (includes/stemwords.php). Run by check.py inside the app
// container. It reads and changes no data. The site is loaded as it is for someone who is not signed in, so this
// fails if those pages (a forgotten username, a public class) lose the words a date needs.
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
require_once '/var/www/html/init_without_validate.php';
date_default_timezone_set('America/Los_Angeles');

$failed = 0;
$expect = function ($case, $want, $got) use (&$failed) {
    $got = str_replace("\u{A0}", ' ', $got);
    echo $want === $got ? "ok   $case\n" : "FAIL $case: wanted $want, got $got\n";
    $failed += $want === $got ? 0 : 1;
};

$now = strtotime('2026-12-23 09:00');
$expect('turn in as a whole', 'Quiz', stemWorkKind(['ver' => 2, 'submitby' => 'by_assessment']));
$expect('turn in by question', 'Homework', stemWorkKind(['ver' => 2, 'submitby' => 'by_question']));
$expect('drill keeps its own name', 'Drill', stemWorkKind(['ver' => 2, 'displaymethod' => 'drill', 'submitby' => 'by_question']));
$expect('do not guess an older type', '', stemWorkKind(['ver' => 1, 'submitby' => 'by_question']));
$expect('the end of a day has its time too', 'Fri, Dec 25, 11:59 PM', stemDate(strtotime('2026-12-25 23:59'), $now));
$expect('another time is said', 'Fri, Dec 25, 10:00 AM', stemDate(strtotime('2026-12-25 10:00'), $now));
$expect('the same school year needs no year', 'Wed, Jan 6, 11:59 PM', stemDate(strtotime('2027-01-06 23:59'), $now));
$expect('another school year is said', 'Wed, Aug 4, 2027, 10:00 AM', stemDate(strtotime('2027-08-04 10:00'), $now));
$expect('today', 'Wed, Dec 23, 11:59 PM (today)', stemDateSoon(strtotime('2026-12-23 23:59'), $now));
$expect('tomorrow', 'Thu, Dec 24, 11:59 PM (tomorrow)', stemDateSoon(strtotime('2026-12-24 23:59'), $now));
$expect('later this week', 'Fri, Dec 25, 11:59 PM (in 2 days)', stemDateSoon(strtotime('2026-12-25 23:59'), $now));
$expect('a week away is only a date', 'Wed, Dec 30, 11:59 PM', stemDateSoon(strtotime('2026-12-30 23:59'), $now));
$expect('a date that has passed is only a date', 'Wed, Dec 23, 8:00 AM', stemDateSoon(strtotime('2026-12-23 08:00'), $now));
$expect('in a row the end of a day needs no time', 'Fri, Dec 25 (in 2 days)', stemDateSoon(strtotime('2026-12-25 23:59'), $now, true));
$expect('in a row another time is said', 'Fri, Dec 25, 10:00 AM (in 2 days)', stemDateSoon(strtotime('2026-12-25 10:00'), $now, true));
$expect('in a row a date that has passed', 'Fri, Dec 18', stemDateShort(strtotime('2026-12-18 23:59'), $now));

// points, points possible, pass marks in percent, words. check.py asks the browser's copy the same.
$cases = [
    [40, 50, [], '40 of 50 (80%)'],
    [40, 60, [], '40 of 60 (67%)'],
    [10, 60, [], '10 of 60 (17%)'],
    [59.6, 100, [], '59.6 of 100 (59%)'], // not a pass
    [39.9, 40, [], '39.9 of 40 (99%)'], // not all of it
    [72.7, 100, [73], '72.7 of 100 (72%)'], // not this assignment's pass mark
    [72.7, 100, [], '72.7 of 100 (73%)'],
    [60, 100, [60], '60 of 100 (60%)'],
    [28, 40, [70], '28 of 40 (70%)'],
    [0, 10, [], '0 of 10 (0%)'],
    [12, 10, [], '12 of 10 (120%)'],
    [9.899999999999999, 10, [], '9.9 of 10 (99%)'], // what 3.3 three times adds up to
    [10 / 3, 10, [], '3.333 of 10 (33%)'],
    [19.8, 29.700000000000003, [], '19.8 of 29.7 (67%)'],
    [59.9999, 100, [], '60 of 100 (59%)'],
];
foreach ($cases as list($got, $possible, $marks, $want)) {
    $expect("$got of $possible", $want, stemScore($got, $possible, $marks));
}
echo 'cases ', json_encode($cases), "\n";

// One word per thing: check.py looks for the old ones in the titles, buttons, links and labels of the pages.
echo 'old words ', json_encode('\b(Roster|Login|Exceptions?|Mass Change|Courses?|Blocks?|Assessments?|Nevermind|Regens|[Ee]nrollment [Kk]ey)\b'), "\n";
$expect('every score is written', 'done', 'done');

exit($failed ? 1 : 0);
