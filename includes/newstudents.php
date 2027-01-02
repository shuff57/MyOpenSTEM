<?php
// Making student accounts from a list of names (course/addstudents.php) and new passwords (course/newsignins.php).

require_once __DIR__ . '/setSectionGroups.php';
require_once __DIR__ . '/scopeheaders.php';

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

// The teacher may already be sharing the screen when the one-time list first arrives.
function stemHideSignInsOption()
{
    return '<label class="stem-card-privacy"><input type="checkbox" name="hidecards" value="1" autocomplete="off"'
        . (($_POST['hidecards'] ?? '') === '1' ? ' checked' : '') . '> ' . _('Hide sign-in details on screen') . '</label>';
}

/**
 * New sign-ins to hand out: the only time the passwords can be seen. On screen a table to copy; on paper
 * one card for each student, so nobody sees another's password. javascript/stem-signins.js does the buttons.
 * @param array $students list of ['first'=>, 'last'=>, 'username'=>, 'password'=>]
 * @param array  $next  [href, words] for the way on, the main button once the passwords are kept
 * @param string $setup HTML after the cards: how far the class is
 * @param string $more  help for correcting a student's name
 * @param string $note  HTML above the buttons: who was not added
 */
function stemSignInsHtml($students, $className, $next, $setup = '', $more = '', $note = '')
{
    global $staticroot;
    $e = function ($s) { return Sanitize::encodeStringForDisplay($s); };
    $site = preg_replace('#^https?://#', '', $GLOBALS['basesiteurl']);
    $rows = $cards = '';
    foreach ($students as $s) {
        $name = $e($s['first'] . ' ' . $s['last']);
        $rows .= '<tr><th scope="row" class="pii-full-name">' . $name . '</th><td class="pii-username" data-label="' . _('Username')
            . '">' . $e($s['username']) . '</td><td class="pii-security" data-label="' . _('Password') . '">'
            . $e($s['password']) . '</td></tr>';
        $cards .= '<li><p>' . $e($className) . '</p><h2>' . $name . '</h2><dl><dt>' . _('Go to') . '</dt><dd>' . $e($site) . '</dd><dt>'
            . _('Username') . '</dt><dd>' . $e($s['username']) . '</dd><dt>' . _('Temporary password') . '</dt><dd>' . $e($s['password'])
            . '</dd></dl><p>' . _('You choose your own password after you sign in.') . '</p></li>';
    }
    return '<div class="stem-signins stem-added" data-ask="' . $e(_('Leave without the passwords?'))
        . '" data-why="' . $e(_('You have not printed or copied them, and they are not shown again.'))
        . '" data-check="' . $e(_('Do you have the printed cards?'))
        . '" data-print-why="' . $e(_('If printing was cancelled, stay and print or copy the list. The passwords won’t be shown again.'))
        . '" data-go="' . $e(_('Continue'))
        . '" data-stay="' . $e(_('Stay on this page')) . '" data-leave="' . $e(_('Leave without them'))
        . '" data-site="' . $e(sprintf(_('Sign in at %s'), $GLOBALS['basesiteurl'])) . '">'
        . '<p class="stem-signins-keep stem-why" role="status" data-copied="' . $e(_('Copied, with the address students sign in at. You can leave this page once the list is somewhere safe.'))
        . '" data-printed="' . $e(_('If the cards printed, you can continue. Otherwise, print again or copy the list.')) . '" data-again="' . $e(_('Print again')) . '">'
        . _('Print or copy now. Passwords appear only once.') . ' '
        . '<span class="stem-wide-only">' . _('To replace one, open Students, select the student and choose New sign-in cards.') . '</span>'
        . '<span class="stem-phone-only">' . _('On Students, open ⋯ then Select students. To replace a card, select the student and choose New sign-in cards.') . '</span></p>'
        . $note . '<div class="stem-added-actions"><button type="button" class="primary stem-signins-print">' . _('Print sign-in cards') . '</button>'
        . '<button type="button" class="stem-signins-copy">' . _('Copy this list') . '</button>'
        . stemHideSignInsOption() . '</div>'
        . '<div id="stem-signin-list"' . (($_POST['hidecards'] ?? '') === '1' ? ' hidden' : '')
        . (count($students) > 5 ? ' class="stem-long-list" tabindex="0" role="region" aria-label="' . _('Student sign-in cards') . '"' : '') . '>'
        . '<table><thead><tr><th scope="col">' . _('Name') . '</th><th scope="col">' . _('Username') . '</th><th scope="col">'
        . _('Temporary password') . '</th></tr></thead><tbody translate="no">' . $rows . '</tbody></table>'
        . '</div>'
        . '<p class="stem-quiet">' . _('Students set a new password at first sign-in.') . '</p>'
        . '<details class="stem-card-help"><summary>' . ($more === '' ? _('Lost a card?') : _('Lost a card or need to fix a name?')) . '</summary><p>'
        . _('On Students, select the student and choose New sign-in cards. On a phone, start with Select students in the page menu (⋯).')
        . ($more === '' ? '' : ' ' . $more) . '</p></details>'
        . $setup . '<a class="abutton stem-signins-next" href="' . $e($next[0]) . '">' . $next[1] . '</a>'
        . '<ul class="stem-cards" aria-hidden="true">' . $cards . '</ul></div>'
        . '<script src="' . $staticroot . '/javascript/stem-save-bar.js?v=122910" defer></script>'
        . '<script src="' . $staticroot . '/javascript/stem-signins.js?v=7" defer></script>';
}

/**
 * The box a teacher types or pastes names into, on course/addstudents.php and on the Students page of an empty class.
 * @param string $cancel HTML that stands beside the button
 */
function stemNamesForm($cid, $typed = '', $cancel = '', $alreadyHere = false)
{
    global $staticroot;
    // the session cookie is sent with cross-site requests, so this form carries its own token
    if (empty($_SESSION['stemaddtoken'])) {
        $_SESSION['stemaddtoken'] = bin2hex(random_bytes(16));
    }
    $add = _('Add students');
    return '<form method="post" action="addstudents.php?cid=' . intval($cid) . '" class="stem-add-students"' . ($alreadyHere ? ' data-already-here' : '') . '>'
        . '<input type="hidden" name="token" value="' . $_SESSION['stemaddtoken'] . '">'
        . '<label for="names">' . _('Type or paste your students’ names') . '</label>'
        . '<p id="nameshelp">' . _('First and last names, one student per line. Use a comma if the last name comes first.') . '</p>'
        . '<p class="noticetext stem-names-unread" role="alert" data-type="' . _('That file can’t be read here. In your spreadsheet, choose Save as or Download and pick CSV, then use that file.')
        . '" data-columns="' . _('That file has several columns, and none is named First name or Last name. Name two of them First name and Last name, then use it again.')
        . '" data-large="' . _('That file is too large for a class list.') . '" hidden></p>'
        . '<p class="stem-why stem-names-order" role="status" hidden><span>' . _('Nothing says which column is which, so the first is read as the first name.')
        . ' <button type="button" class="linkbutton">' . _('Swap first and last names') . '</button></span></p>'
        . '<div class="stem-add-box"><div class="stem-names-in"><textarea id="names" name="names" rows="4" aria-describedby="nameshelp" placeholder="Taylor Reed&#10;Alex Singh" autocomplete="off" spellcheck="false" required>'
        . Sanitize::encodeStringForDisplay($typed) . '</textarea>'
        // The browser reads the file into the same box. Nothing is uploaded.
        . '<div class="stem-names-how"><span class="stem-names-drop" hidden>' . _('You can drop a spreadsheet here or') . '</span>'
        . ' <span class="stem-names-file" hidden><button type="button" class="linkbutton" data-choose="' . _('choose a file') . '">' . _('Use a spreadsheet file') . '</button>'
        . '<input type="file" accept=".xlsx,.csv,.txt,.tsv,.xls,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" aria-label="' . _('A spreadsheet file of names') . '" hidden></span></div></div>'
        // shows how each line will be split, the way stemParseNames reads it, before any account exists
        . '<div class="stem-name-preview" hidden><p role="status" data-one="' . _('1 student') . '" data-many="' . _('%d students')
        . '" data-bad="' . _('needs a first and a last name') . '"></p>'
        . '<p class="stem-why stem-names-doubt" role="status" data-one="' . _('Check 1 line: it may be a heading or a total, not a student.')
        . '" data-many="' . _('Check %d lines: they may be headings or totals, not students.') . '" data-ask="' . _('A student?')
        . '" data-out="' . _('Leave out') . '" hidden></p><table><thead><tr><th scope="col">'
        . _('First name') . '</th><th scope="col">' . _('Last name') . '</th></tr></thead><tbody></tbody></table></div></div>'
        . stemHideSignInsOption()
        . '<div class="stem-add-do stem-bottom-bar">' . $cancel . '<button type="submit" class="primary" data-one="' . _('Add 1 student')
        . '" data-many="' . _('Add %d students') . '" data-none="' . $add . '">' . $add . '</button></div>'
        . '<p class="stem-add-next">' . _('Next, print or copy their sign-in cards.') . '</p></form>'
        . '<script src="' . $staticroot . '/javascript/stem-save-bar.js?v=122910"></script>'
        . '<script src="' . $staticroot . '/javascript/stem-name-preview.js?v=7"></script>';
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
 * New temporary passwords for students already in the class. "Reset password" on one student's page changes one
 * account the teacher is looking at; this changes many at once, so it keeps to accounts that are only this
 * teacher's students. The change is written in the account's log.
 * @param bool $make false only says who can get one
 * @return array ['made'=>list for stemSignInsHtml (password empty unless made), 'not'=>[why => list of
 *   ['id'=>, 'name'=>]]], why being 'elsewhere' (signs in another way), 'staff' or 'shared' (another teacher's class)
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
    // available=4 is a deleted class
    $stm = $DBH->prepare("SELECT u.id,u.SID,u.FirstName,u.LastName,u.rights,u.jsondata,
        EXISTS (SELECT 1 FROM imas_lefthanddev_logins AS l WHERE l.userid=u.id) AS lefthanddev,
        EXISTS (SELECT 1 FROM imas_teachers AS t WHERE t.userid=u.id)
            OR EXISTS (SELECT 1 FROM imas_tutors AS t WHERE t.userid=u.id) AS staff,
        EXISTS (SELECT 1 FROM imas_students AS o JOIN imas_courses AS c ON c.id=o.courseid
            WHERE o.userid=u.id AND o.courseid<>s.courseid AND c.available<>4
            AND NOT EXISTS (SELECT 1 FROM imas_teachers AS t WHERE t.courseid=o.courseid AND t.userid=?)) AS shared
        FROM imas_students AS s JOIN imas_users AS u ON u.id=s.userid
        WHERE s.courseid=? AND u.id IN ($ph) ORDER BY u.LastName,u.FirstName");
    $stm->execute(array_merge([$userid, $cid], array_values($uids)));
    $save = $DBH->prepare('UPDATE imas_users SET password=?,forcepwreset=1,jsondata=? WHERE id=? AND rights<=10 AND rights<?');
    foreach ($stm->fetchAll(PDO::FETCH_ASSOC) as $user) {
        $password = '';
        $why = '';
        if ($user['rights'] > 10 || $user['rights'] >= $myrights || $user['staff']) {
            $why = 'staff';
        } else if ($user['lefthanddev'] || preg_match('/^(lti|lhd)-/', $user['SID'])) {
            $why = 'elsewhere'; // having to choose a new password would lock them out
        } else if ($user['shared']) {
            $why = 'shared';
        } else if ($make) {
            $password = stemTempPassword();
            $data = json_decode($user['jsondata'] ?? '', true);
            $data = is_array($data) ? $data : [];
            $data['chglog'][time()] = ['resetpw' => 1, 'by' => $userid];
            $save->execute([password_hash($password, PASSWORD_DEFAULT), json_encode($data), $user['id'], $myrights]);
            $why = $save->rowCount() == 1 ? '' : 'staff'; // their rights changed since the list was read
        }
        if ($why === '') {
            $out['made'][] = ['id' => $user['id'], 'first' => $user['FirstName'], 'last' => $user['LastName'],
                'username' => $user['SID'], 'password' => $password];
        } else {
            $out['not'][$why][] = ['id' => $user['id'], 'name' => $user['FirstName'] . ' ' . $user['LastName']];
        }
    }
    return $out;
}

/** Who stemNewPasswords left as they are, and why */
function stemNoNewPasswordHtml($cid, $not)
{
    $say = [
        'elsewhere' => _('They sign in with LeftHandDev or a learning management system, so a card is no use to them: %s.'),
        'staff' => _('A teacher’s or tutor’s password can’t be changed here: %s.'),
        'shared' => _('They are also in another teacher’s class, where the new password would count too: %s. To change one anyway, open the student and choose Reset password.'),
    ];
    $out = '';
    foreach (array_intersect_key($say, $not) as $why => $words) {
        $names = [];
        foreach ($not[$why] as $s) {
            $name = '<span class="pii-full-name">' . Sanitize::encodeStringForDisplay($s['name']) . '</span>';
            $names[] = $why !== 'shared' ? $name
                : '<a href="listusers.php?cid=' . intval($cid) . '&amp;chgstuinfo=true&amp;uid=' . intval($s['id']) . '">' . $name . '</a>';
        }
        $out .= '<li>' . sprintf($words, implode(', ', $names)) . '</li>';
    }
    return $out === '' ? '' : '<div class="stem-no-new"><p>' . _('No new password for these:') . '</p><ul>' . $out . '</ul></div>';
}

/**
 * Keeps a page that makes or shows passwords out of other sites' frames, where a click could be stolen, and out of
 * our own, where script in a question could read it.
 * @return bool whether it is being opened in a frame: then the page is stemOwnTabHtml and nothing else
 */
function stemInFrame()
{
    if (in_array($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '', ['iframe', 'frame', 'embed', 'object'], true)) {
        return true;
    }
    sendAdminScopeHeaders(); // a browser that does not say what it is loading for is refused in a frame
    return false;
}

/** For a class opened inside a learning management system: a button that opens the page in a tab of its own */
function stemOwnTabHtml($action, $ticked = [])
{
    $out = '<p>' . _('This page shows passwords, so it opens in a tab of its own.') . '</p><form method="post" target="_blank" action="'
        . Sanitize::encodeStringForDisplay($action) . '">';
    foreach ($ticked as $id) {
        $out .= '<input type="hidden" name="checked[]" value="' . intval($id) . '">';
    }
    return $out . '<button type="submit" class="primary">' . _('Open in a new tab') . '</button></form>';
}
