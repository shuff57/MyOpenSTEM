<?php
// The one link a teacher gives a class: join.php?cid=2&ekey=maple57. It only fills in the class ID and key on
// the page where a student joins; joining still takes a press of the button there.

function stemJoinUrl($cid, $key)
{
    return $GLOBALS['basesiteurl'] . '/join.php?cid=' . intval($cid) . ($key === '' ? '' : '&ekey=' . rawurlencode($key));
}

/**
 * The class someone is on the way to joining, read from the address of the page they are on.
 * @return array ['cid'=>int, 0 when there is none, 'key'=>string]
 */
function stemJoining($from = null)
{
    $from ??= $_GET;
    $cid = $from['joinid'] ?? 0;
    $key = $from['ekey'] ?? '';
    return ['cid' => is_numeric($cid) && $cid > 0 ? (int) $cid : 0, 'key' => is_string($key) ? mb_substr(trim($key), 0, 100) : ''];
}

/** The class as the end of an address, "&joinid=2&ekey=maple57", or nothing */
function stemJoinQuery($joining)
{
    return $joining['cid'] === 0 ? '' : '&joinid=' . $joining['cid']
        . ($joining['key'] === '' ? '' : '&ekey=' . rawurlencode($joining['key']));
}

/**
 * The keys that let a student in: one, or one for each section with ";" between them. A blank one between or after
 * them lets nobody in.
 * @return array [''] when the class needs no key; none at all when it is only ";"
 */
function stemJoinKeys($enrollkey)
{
    if ($enrollkey === '') {
        return [''];
    }
    return array_values(array_unique(array_filter(array_map('trim', explode(';', $enrollkey)), 'strlen')));
}

/** The name of a class taking new students, once the key given for it is right; otherwise null */
function stemJoinName($joining)
{
    global $DBH;
    $stm = $DBH->prepare('SELECT name,enrollkey,allowunenroll FROM imas_courses WHERE id=? AND (available=0 OR available=2)');
    $stm->execute([$joining['cid']]);
    $class = $stm->fetch(PDO::FETCH_ASSOC);
    if ($class === false || ($class['allowunenroll'] & 2) == 2) {
        return null;
    }
    $keys = array_map('strtolower', stemJoinKeys($class['enrollkey']));
    return in_array(strtolower($joining['key']), $keys, true) ? $class['name'] : null;
}

/**
 * What a student joins a class with, on forms.php and on the home page of a student in no class: one box, for the
 * class ID or the link, and the class key behind a line of its own, open once there is a key or it is asked for.
 * What is wrong is said under the box it is about.
 * @param string $why   what went wrong, as actions.php names it; '' for nothing
 */
function stemJoinFields($cid = '', $key = '', $why = '')
{
    global $staticroot;
    $cid = Sanitize::encodeStringForDisplay($cid);
    $said = [
        'nocid' => _('The class ID is a number. Check it for typos. Still not working? Ask your teacher.'),
        'notfound' => _('No class has that ID. Check it for typos. Still not working? Ask your teacher.'),
        'closed' => _('That class is not taking new students. Ask your teacher to add you.'),
        'nokey' => _('That class needs a class key. Ask your teacher for it.'),
        'badkey' => _('That class key is not right for this class ID. Check both for typos. Still not working? Ask your teacher.'),
    ][$why] ?? '';
    $atKey = in_array($why, ['nokey', 'badkey'], true);
    $wrong = '<p class="enrollment-wrong" id="join-problem" role="alert">' . $said . '</p>';
    $mark = function ($id, $here) {
        return $here ? ' autofocus onfocus="this.select()" aria-invalid="true" aria-describedby="join-problem ' . $id . '"'
            : ' aria-describedby="' . $id . '"';
    };
    return '<div class="enrollment-field"><label for="cid">' . _('Class ID or link') . '</label>'
        . '<span class="enrollment-hint" id="cid-note">' . _('A number like 12, or the link your teacher sent') . '</span>'
        . '<input type="text" name="cid" id="cid" autocomplete="off" autocapitalize="none" spellcheck="false" required value="' . $cid . '"'
        . $mark('cid-note', $said !== '' && !$atKey) . '>' . ($said !== '' && !$atKey ? $wrong : '') . '</div>'
        . '<details class="enrollment-key noborder"' . ($atKey || $key !== '' ? ' open' : '') . '><summary>' . _('I was given a class key') . '</summary>'
        . '<div class="enrollment-field"><label for="ekey">' . _('Class key') . '</label>'
        . '<input type="text" name="ekey" id="ekey" autocomplete="off" autocapitalize="none" spellcheck="false" value="'
        . Sanitize::encodeStringForDisplay($key) . '"' . ($atKey ? ' autofocus onfocus="this.select()" aria-invalid="true" aria-describedby="join-problem"' : '')
        . '>' . ($atKey ? $wrong : '') . '</div></details>'
        . '<p class="enrollment-help">' . _('No class ID? Ask your teacher.') . '</p>'
        . '<script src="' . $staticroot . '/javascript/stem-join.js?v=2" defer></script>';
}

/** What a student does, for the teacher to paste into a message */
function stemJoinInstructions($className, $cid, $key, $lhd)
{
    $lines = [
        sprintf(_('Join %s'), $className),
        sprintf(_('1. Open this link: %s'), stemJoinUrl($cid, $key)),
        $lhd ? _('2. Sign in with LeftHandDev.') : _('2. Sign in, or press “Create a student account” if you don’t have one.'),
        _('3. The class ID and key are filled in for you. Press the button at the bottom.'),
        '',
        $key === '' ? sprintf(_('If you are asked for them: class ID %d (no class key needed).'), $cid)
            : sprintf(_('If you are asked for them: class ID %1$d, class key %2$s.'), $cid, $key),
    ];
    return implode("\n", $lines);
}

/** "Let students join with a link" on course/addstudents.php, folded until it is wanted */
function stemJoinSection($cid, $className, $class, $lhd)
{
    global $staticroot;
    $e = function ($s) { return Sanitize::encodeStringForDisplay($s); };
    $out = '<details class="stem-join-own" id="join"><summary><h2>' . _('Let students join with a link') . '</h2></summary>';
    $keys = stemJoinKeys($class['enrollkey']);
    if (!in_array((int) $class['available'], [0, 2], true) || ($class['allowunenroll'] & 2) == 2 || count($keys) === 0) {
        return $out . '<p>' . _('This class is closed to new students.') . ' <a href="../admin/forms.php?action=modify&amp;id=' . intval($cid)
            . '&amp;cid=' . intval($cid) . '">' . _('Open it in Class settings') . '</a></p></details>';
    }
    $ways = [];
    foreach ($keys as $key) {
        $ways[] = ['key' => $key, 'link' => stemJoinUrl($cid, $key), 'say' => stemJoinInstructions($className, $cid, $key, $lhd)];
    }
    $first = $ways[0];
    $out .= '<p>' . _('Give students this link. It fills in the class for them.') . '</p>';
    if (count($ways) > 1) { // one key for each section
        $out .= '<p><label for="stem-join-key">' . _('Class key for the section') . '</label> <select id="stem-join-key">';
        foreach ($ways as $n => $way) {
            $out .= '<option value="' . $n . '">' . $e($way['key']) . '</option>';
        }
        $out .= '</select></p>';
    }
    $out .= '<p class="stem-join-link" translate="no">' . $e($first['link']) . '</p>'
        . '<div class="stem-stack stem-join-do"><button type="button" class="stem-join-copy" data-copy="' . $e($first['link']) . '">' . _('Copy link') . '</button>'
        . '<button type="button" class="stem-join-copy-all" data-copy="' . $e($first['say']) . '">' . _('Copy instructions') . '</button>'
        . '<button type="button" class="stem-join-show">' . _('Show on screen') . '</button></div>'
        . '<p class="stem-join-typed">' . sprintf(_('To type it in instead: class ID (a number) <strong>%1$d</strong>, %2$s.'), $cid,
            $first['key'] === '' ? _('no class key needed') : sprintf(_('class key %s'), '<strong class="stem-join-word" translate="no">' . $e($first['key']) . '</strong>')) . '</p>'
        . '<ol class="stem-join-steps"><li>' . _('The student opens the link.') . '</li><li>'
        . ($lhd ? _('They sign in with LeftHandDev.') : _('They sign in, or press “Create a student account”.')) . '</li><li>'
        . _('The class ID and key are already filled in, so they press the button and they are in.') . '</li></ol>'
        // for a projector: large enough to read from the back of the room
        . '<dialog class="stem-join-screen" aria-labelledby="stem-join-title"><h2 id="stem-join-title">' . sprintf(_('Join %s'), $e($className)) . '</h2>'
        . '<div class="stem-join-board"><ol><li>' . _('Go to') . ' <strong translate="no">' . $e(preg_replace('#^https?://#', '', $GLOBALS['basesiteurl'])) . '</strong></li><li>'
        . ($lhd ? _('Press <strong>Join as a student</strong>') : _('Press <strong>Create a student account</strong>, or sign in and choose <strong>Join class</strong>'))
        . '</li><li>' . _('Type class ID') . ' <strong>' . intval($cid) . '</strong>'
        . ($first['key'] === '' ? '' : ' ' . _('and class key') . ' <strong class="stem-join-word" translate="no">' . $e($first['key']) . '</strong>')
        . '</li></ol><figure><div class="stem-join-code" role="img" aria-label="' . _('A code that opens the class link') . '"></div><figcaption>'
        . _('Or scan this') . '</figcaption></figure></div>'
        . '<form method="dialog"><button>' . _('Close') . '</button></form></dialog>'
        . '<script type="application/json" class="stem-join-ways">' . json_encode($ways, JSON_HEX_TAG | JSON_HEX_AMP) . '</script></details>'
        . '<script src="' . $staticroot . '/javascript/jquery.qrcode.min.js"></script>';
    return $out;
}
