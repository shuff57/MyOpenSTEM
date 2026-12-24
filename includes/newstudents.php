<?php
// Making student accounts from a list of names, for course/addstudents.php.

require_once __DIR__ . '/setSectionGroups.php';

const STEM_MAX_NEW_STUDENTS = 60;

/**
 * Reads "First Last", "Last, First" or a spreadsheet's two columns (first, then last), one person per line.
 * @return array ['people'=>list of [first,last], 'unread'=>lines that don't name a first and a last name]
 */
function stemParseNames($text)
{
    $people = [];
    $unread = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = Sanitize::stripHtmlTags($line);
        // columns copied from a spreadsheet say where the last name starts, even "De La Cruz"
        $columns = array_values(array_filter(array_map(function ($c) {
            return trim(preg_replace('/\s+/u', ' ', $c));
        }, explode("\t", $line)), 'strlen'));
        if (count($columns) == 2) {
            $first = rtrim($columns[0], ',');
            $last = rtrim($columns[1], ',');
            if (preg_match('/^first( name)?$/i', $first) && preg_match('/^last( name)?$/i', $last)) {
                continue; // the column headings
            }
            if (strpos($first, ',') === false && strpos($last, ',') === false && mb_strlen($first) <= 50 && mb_strlen($last) <= 50) {
                $people[] = [$first, $last];
                continue;
            }
        }
        $line = trim(preg_replace('/\s+/u', ' ', $line));
        if ($line === '') {
            continue;
        }
        $suffix = '';
        if (preg_match('/^(.*?),?\s+(Jr\.?|Sr\.?|II|III|IV)$/i', $line, $m)) {
            list(, $line, $suffix) = $m;
        }
        if (strpos($line, ',') !== false) {
            list($last, $first) = array_map('trim', explode(',', $line, 2));
        } else {
            $words = explode(' ', $line);
            $last = count($words) > 1 ? array_pop($words) : '';
            $first = implode(' ', $words);
        }
        if ($suffix !== '') {
            $line .= ' ' . $suffix;
            $last = $last === '' ? '' : $last . ' ' . $suffix;
        }
        if ($first === '' || $last === '' || mb_strlen($first) > 50 || mb_strlen($last) > 50) {
            $unread[] = $line;
        } else {
            $people[] = [$first, $last];
        }
    }
    return ['people' => $people, 'unread' => $unread];
}

/** First initial and last name, with a number when someone already has it */
function stemNewUsername($first, $last)
{
    global $DBH;
    $plain = function ($s) {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        return preg_replace('/[^a-z0-9]/', '', strtolower($ascii === false ? $s : $ascii));
    };
    $base = substr($plain($first), 0, 1) . substr($plain(preg_replace('/\s+(Jr\.?|Sr\.?|II|III|IV)$/i', '', $last)), 0, 20);
    if (strlen($base) < 2) {
        $base = 'student';
    }
    $stm = $DBH->prepare('SELECT id FROM imas_users WHERE SID=?');
    for ($n = 1; ; $n++) {
        $name = $n == 1 ? $base : $base . $n;
        $stm->execute([$name]);
        if ($stm->fetchColumn(0) === false) {
            return $name;
        }
    }
}

/** A temporary password a student can copy by hand; they choose their own at first sign-in */
function stemTempPassword()
{
    $words = explode(' ', 'apple autumn beach bridge bright brook cabin candle canyon cedar cherry cloud clover '
        . 'comet copper coral cricket daisy delta desert dragon eagle ember falcon feather fern field forest '
        . 'fossil garden glacier granite harbor hazel heron honey island jasper juniper kettle lantern lemon '
        . 'lily maple marble meadow mango mint mirror mosaic mountain nectar night ocean olive orange orchard '
        . 'otter paper pebble pepper pine planet plum pocket prairie puzzle quartz rabbit rain raven ridge '
        . 'river robin rocket saddle sailor shadow silver sketch sky snow spruce star stone summer sunset '
        . 'swan thunder tiger timber trail tulip turtle valley velvet violet walnut water willow window winter');
    $pick = function () use ($words) {
        return $words[random_int(0, count($words) - 1)];
    };
    $first = $pick();
    do {
        $second = $pick();
    } while ($second === $first);
    return $first . '-' . $second . '-' . random_int(1000, 9999);
}

/**
 * Creates and enrolls the people not already in the class.
 * @return array ['added'=>list of [first,last,username,password], 'here'=>names already in the class,
 *               'failed'=>names that couldn't be saved]
 */
function stemCreateStudents($cid, $people)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT u.FirstName,u.LastName FROM imas_students AS s JOIN imas_users AS u ON u.id=s.userid
        WHERE s.courseid=?');
    $stm->execute([$cid]);
    $enrolled = [];
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        $enrolled[mb_strtolower($row['FirstName'] . '|' . $row['LastName'])] = true;
    }
    $stm = $DBH->prepare('SELECT deflatepass FROM imas_courses WHERE id=?');
    $stm->execute([$cid]);
    $latepass = $stm->fetchColumn(0);

    $newUser = $DBH->prepare('INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,msgnotify,forcepwreset)
        VALUES (?,?,10,?,?,?,0,1)');
    $enroll = $DBH->prepare('INSERT INTO imas_students (userid,courseid,latepass) VALUES (?,?,?)');
    $out = ['added' => [], 'here' => [], 'failed' => []];
    foreach ($people as list($first, $last)) {
        $key = mb_strtolower($first . '|' . $last);
        if (isset($enrolled[$key])) {
            $out['here'][] = $first . ' ' . $last;
            continue;
        }
        $enrolled[$key] = true;
        $username = stemNewUsername($first, $last);
        $password = stemTempPassword();
        // the database only warns on failure, so check each step
        if (!$newUser->execute([$username, password_hash($password, PASSWORD_DEFAULT), $first, $last, ''])) {
            $out['failed'][] = $first . ' ' . $last;
            continue;
        }
        $uid = $DBH->lastInsertId();
        if (!$enroll->execute([$uid, $cid, $latepass])) {
            $DBH->prepare('DELETE FROM imas_users WHERE id=?')->execute([$uid]);
            $out['failed'][] = $first . ' ' . $last;
            continue;
        }
        setSectionGroups($uid, $cid, '');
        $out['added'][] = ['first' => $first, 'last' => $last, 'username' => $username, 'password' => $password];
    }
    return $out;
}

/**
 * New sign-ins to hand out: the only time the passwords can be seen. On screen a table to copy; on paper
 * one card for each student, so nobody sees another's password. javascript/stem-signins.js does the buttons.
 * @param array $students list of ['first'=>, 'last'=>, 'username'=>, 'password'=>]
 * @param array $next [href, words] for the way on
 */
function stemSignInsHtml($students, $className, $next)
{
    global $staticroot;
    $e = function ($s) { return Sanitize::encodeStringForDisplay($s); };
    $site = preg_replace('#^https?://#', '', $GLOBALS['basesiteurl']);
    $rows = $cards = '';
    foreach ($students as $s) {
        $name = $e($s['first'] . ' ' . $s['last']);
        $rows .= '<tr><th scope="row" class="pii-full-name">' . $name . '</th><td class="pii-username" data-label="' . _('Username')
            . '">' . $e($s['username']) . '</td><td class="pii-security" data-label="' . _('Temporary password') . '">'
            . $e($s['password']) . '</td></tr>';
        $cards .= '<li><p>' . $e($className) . '</p><h2>' . $name . '</h2><dl><dt>' . _('Go to') . '</dt><dd>' . $e($site) . '</dd><dt>'
            . _('Username') . '</dt><dd>' . $e($s['username']) . '</dd><dt>' . _('Temporary password') . '</dt><dd>' . $e($s['password'])
            . '</dd></dl><p>' . _('You choose your own password after you sign in.') . '</p></li>';
    }
    return '<div class="stem-signins stem-added" data-ask="' . $e(_('You have not printed or copied the passwords, and they are not shown again. Leave anyway?')) . '">'
        . '<p class="stem-signins-keep stem-why" role="status" data-copied="' . $e(_('Copied. You can leave this page once the list is somewhere safe.'))
        . '" data-printed="' . $e(_('Sent to your printer. If nothing came out, print or copy again before you leave this page.')) . '">'
        . _('Print or copy these now. You won’t see these passwords again.') . '</p>'
        . '<table><thead><tr><th scope="col">' . _('Name') . '</th><th scope="col">' . _('Username') . '</th><th scope="col">'
        . _('Temporary password') . '</th></tr></thead><tbody translate="no">' . $rows . '</tbody></table>'
        . '<div class="stem-added-actions"><button type="button" class="primary stem-signins-print">' . _('Print sign-in cards') . '</button>'
        . '<button type="button" class="stem-signins-copy">' . _('Copy this list') . '</button></div>'
        . '<p class="stem-quiet">' . sprintf(_('Students sign in at %s, then choose their own password.'), $e($site)) . ' '
        . _('If one gets lost, tick the student on the Students page and choose New sign-in cards.') . '</p>'
        . '<p><a class="stem-signins-next" href="' . $e($next[0]) . '">' . $next[1] . '</a></p>'
        . '<ul class="stem-cards" aria-hidden="true">' . $cards . '</ul></div>'
        . '<script src="' . $staticroot . '/javascript/stem-signins.js?v=1" defer></script>';
}

/** What to know about the names that were not added */
function stemNotAddedHtml($result)
{
    $out = '';
    $names = function ($list) { return Sanitize::encodeStringForDisplay(implode(', ', $list)); };
    if (count($result['here']) > 0) {
        $out .= '<p>' . sprintf(_('Already in this class, so not added again: %s'), $names($result['here'])) . '. '
            . _('For a different student with the same name, add a middle initial.') . '</p>';
    }
    if (count($result['failed']) > 0) {
        $out .= '<p class="noticetext" role="alert">' . sprintf(_('Could not be added, try again: %s'), $names($result['failed'])) . '</p>';
    }
    if (count($result['unread']) > 0) {
        $out .= '<p class="noticetext" role="alert">'
            . sprintf(_('Nobody was added yet. These need a first name and a last name: %s. Fix them below, then add the list again.'),
                $names($result['unread'])) . '</p>';
    }
    if ($result['toomany']) {
        $out .= '<p class="noticetext" role="alert">'
            . sprintf(_('Nobody was added yet. Add at most %d students at a time.'), STEM_MAX_NEW_STUDENTS) . '</p>';
    }
    return $out;
}

/**
 * New temporary passwords for students already in the class, by the same rule as "Reset password" on one
 * student's page: only accounts with fewer rights than the teacher's, only students of this class, and the
 * change is written in the account's log.
 * @param bool $make false only says who can get one
 * @return array ['made'=>list for stemSignInsHtml (password empty unless made), 'not'=>names that can't have one]
 */
function stemNewPasswords($cid, $uids, $make)
{
    global $DBH, $myrights, $userid;
    $out = ['made' => [], 'not' => []];
    $uids = array_unique(array_filter(array_map('intval', $uids)));
    if (count($uids) == 0) {
        return $out;
    }
    $ph = Sanitize::generateQueryPlaceholders($uids);
    $stm = $DBH->prepare("SELECT u.id,u.SID,u.FirstName,u.LastName,u.rights,u.jsondata FROM imas_students AS s
        JOIN imas_users AS u ON u.id=s.userid WHERE s.courseid=? AND u.id IN ($ph) ORDER BY u.LastName,u.FirstName");
    $stm->execute(array_merge([$cid], array_values($uids)));
    $save = $DBH->prepare('UPDATE imas_users SET password=?,forcepwreset=1,jsondata=? WHERE id=? AND rights<?');
    foreach ($stm->fetchAll(PDO::FETCH_ASSOC) as $user) {
        $password = '';
        // an account made by a learning management system has no password to sign in with
        $can = $user['rights'] < $myrights && strncmp($user['SID'], 'lti-', 4) !== 0;
        if ($can && $make) {
            $password = stemTempPassword();
            $data = json_decode($user['jsondata'] ?? '', true);
            $data = is_array($data) ? $data : [];
            $data['chglog'][time()] = ['resetpw' => 1, 'by' => $userid];
            $can = $save->execute([password_hash($password, PASSWORD_DEFAULT), json_encode($data), $user['id'], $myrights])
                && $save->rowCount() == 1;
        }
        if ($can) {
            $out['made'][] = ['id' => $user['id'], 'first' => $user['FirstName'], 'last' => $user['LastName'],
                'username' => $user['SID'], 'password' => $password];
        } else {
            $out['not'][] = $user['FirstName'] . ' ' . $user['LastName'];
        }
    }
    return $out;
}
