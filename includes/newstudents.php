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

/** What happened, with the sign-ins to hand out */
function stemNewStudentsHtml($result, $site, $cid, $className)
{
    $out = '<div class="stem-added" data-ask="' . Sanitize::encodeStringForDisplay(_('You have not printed or copied the passwords, and they are not shown again. Leave anyway?')) . '">';
    $count = count($result['added']);
    if ($count > 0) {
        $out .= '<p class="stem-added-count" role="status">'
            . sprintf(ngettext('Added %1$d student to %2$s', 'Added %1$d students to %2$s', $count), $count,
                Sanitize::encodeStringForDisplay($className))
            . '</p><p><strong>' . _('Print or copy this now. The passwords are not shown again.') . '</strong> '
            . sprintf(_('Students sign in at %s and then choose their own password.'), Sanitize::encodeStringForDisplay($site))
            . '</p><table><thead><tr><th scope="col">' . _('Name') . '</th><th scope="col">' . _('Username')
            . '</th><th scope="col">' . _('Temporary password') . '</th></tr></thead><tbody>';
        foreach ($result['added'] as $s) {
            $out .= '<tr><th scope="row" class="pii-full-name">' . Sanitize::encodeStringForDisplay($s['first'] . ' ' . $s['last'])
                . '</th><td class="pii-username" data-label="' . _('Username') . '">' . Sanitize::encodeStringForDisplay($s['username'])
                . '</td><td class="pii-security" data-label="' . _('Temporary password') . '">'
                . Sanitize::encodeStringForDisplay($s['password']) . '</td></tr>';
        }
        $out .= '</tbody></table><p>'
            . _('If a student loses a password, open Students and choose Reset password in the ⋯ menu beside their name.')
            . '</p>';
    }
    if (count($result['here']) > 0) {
        $out .= '<p>' . sprintf(_('Already in this class, so not added again: %s'),
            Sanitize::encodeStringForDisplay(implode(', ', $result['here']))) . ' '
            . _('For a different student with the same name, add a middle initial.') . '</p>';
    }
    if (count($result['failed']) > 0) {
        $out .= '<p class="noticetext" role="alert">' . sprintf(_('Could not be added, try again: %s'),
            Sanitize::encodeStringForDisplay(implode(', ', $result['failed']))) . '</p>';
    }
    if (count($result['unread']) > 0) {
        $out .= '<p class="noticetext" role="alert">'
            . sprintf(_('Nobody was added yet. These need a first name and a last name: %s. Fix them below, then add the list again.'),
                Sanitize::encodeStringForDisplay(implode(', ', $result['unread']))) . '</p>';
    }
    if ($result['toomany']) {
        $out .= '<p class="noticetext" role="alert">'
            . sprintf(_('Nobody was added yet. Add at most %d students at a time.'), STEM_MAX_NEW_STUDENTS) . '</p>';
    }
    $out .= '<p class="stem-added-actions">';
    if ($count > 0) {
        $out .= '<button type="button" class="primary stem-added-print" onclick="window.print();stemListKept()">' . _('Print this list') . '</button> '
            . '<button type="button" data-done="' . _('Copied') . '" onclick="var b=this,t=Array.prototype.map.call('
            . 'document.querySelectorAll(\'.stem-added tbody tr\'),function(r){return Array.prototype.map.call(r.cells,'
            . 'function(c){return c.textContent}).join(String.fromCharCode(9))}).join(String.fromCharCode(10));'
            . 'navigator.clipboard.writeText(t).then(function(){b.textContent=b.dataset.done;stemListKept()})">'
            . _('Copy this list') . '</button> ';
    }
    if ($count > 0) {
        $out .= '</p><p class="stem-added-actions"><a class="abutton stem-added-next" href="course.php?cid=' . intval($cid) . '">' . _('Next: make an assignment') . '</a> '
            . '<a href="listusers.php?cid=' . intval($cid) . '">' . _('Go to your students') . '</a></p></div>'
            // The passwords cannot be shown again, so leaving without them asks first: a link here asks in our words,
            // anything else (Back, reload, closing the tab) gets the browser's own question.
            . '<script>(function(){var box=document.querySelector(".stem-added"),kept=false;'
            . 'window.stemListKept=function(){kept=true;box.querySelector(".stem-added-print").classList.remove("primary");'
            . 'box.querySelector(".stem-added-next").classList.add("primary")};'
            . 'document.addEventListener("click",function(e){var a=e.target.closest("a[href]");'
            . 'if(kept||e.defaultPrevented||!a||a.target==="_blank"||e.ctrlKey||e.metaKey||e.shiftKey||/^(#|javascript:)/.test(a.getAttribute("href"))){return}'
            . 'if(confirm(box.dataset.ask)){kept=true;setTimeout(function(){kept=false},3000)}else{e.preventDefault()}});'
            . 'window.addEventListener("beforeunload",function(e){if(!kept){e.preventDefault();e.returnValue=""}})})()</script>';
        return $out;
    }
    return $out . '<a class="abutton" href="listusers.php?cid=' . intval($cid) . '">' . _('Go to your students') . '</a></p></div>';
}
