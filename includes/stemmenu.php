<?php
// The one menu in the branded header, under a person and their first name: the class's rare pages, account actions
// and "Report an issue". header.php includes it. A page with its own list (the home page) sets $stemMenuItems to
// [[href, label], ...] before including header.php.
if (!isset($imasroot)) {exit;}

if (!isset($stemMenuItems)) {
	$stemMenuItems = [];
	if (!empty($userid) && !isset($_SESSION['ltiitemtype'])) {
		if ($myrights > 5 && !isset($CFG['GEN']['hidedefindexmenu'])) {
			$stemMenuItems[] = [$imasroot . '/forms.php?action=chguserinfo', _('Account settings')];
			$stemMenuItems[] = [$imasroot . '/forms.php?action=chgpwd', _('Change password')];
		}
		if ($myrights > 9) {
			$stemMenuItems[] = [$imasroot . '/help.php?section=usingimas', _('Help')];
		}
	}
	if (!isset($haslogout)) {
		$stemMenuItems[] = [$imasroot . '/actions.php?action=logout', _('Sign out')];
	}
}
// "Report an issue" goes just above the last entry, which is Sign out.
$stemMenuLast = count($stemMenuItems) - 1;

if (!empty($stemUnread)) {
	echo '<a class="stem-unread noticetext" href="' . $imasroot . '/msgs/newmsglist.php?cid=0">'
		. sprintf(_('%d unread messages'), (int)$stemUnread) . '</a>';
}
// what is new in here: forums
$stemNewPosts = (int) filter_var($stemNavBadges['forum'] ?? '', FILTER_SANITIZE_NUMBER_INT);
$stemWho = isset($_SESSION['ltiitemtype']) ? '' : trim($GLOBALS['userfirstname'] ?? '');
echo '<details class="stem-menu stem-menu-button"><summary title="' . _('Menu') . '">'
	. '<svg class="stem-person" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-5 3.5-7.5 8-7.5s8 2.5 8 7.5"/></svg>'
	. ($stemWho === '' ? '<span>' . _('Account') . '</span>'
		: '<span class="stem-menu-who pii-first-name">' . Sanitize::encodeStringForDisplay($stemWho) . '</span>')
	. '<span class="sr-only"> ' . _('menu') . '</span>'
	. ($stemNewPosts > 0 ? '<span class="stem-badge">' . $stemNewPosts . '<span class="sr-only"> ' . _('new') . '</span></span>' : '')
	. '</summary><ul>';
// the class's rare tabs, and what a class page adds, stand apart from the account
$stemHere = '';
foreach (array_diff_key($stemMoreLinks ?? [], ['msg' => 1]) as [$stemActive, $stemHref, $stemLabel]) {
	$stemHere .= '<li><a ' . $stemActive . ' href="' . $stemHref . '">' . $stemLabel . '</a></li>';
}
foreach ($stemClassMenu ?? [] as [$stemHref, $stemLabel]) {
	$stemHere .= '<li><a href="' . Sanitize::encodeStringForDisplay($stemHref) . '">' . $stemLabel . '</a></li>';
}
if ($stemHere !== '') {
	echo '<li class="stem-menu-head">' . _('This class') . '</li>' . $stemHere;
}
if (!empty($GLOBALS['userfullname']) && !isset($_SESSION['ltiitemtype'])) {
	echo '<li class="stem-menu-head pii-full-name">' . Sanitize::encodeStringForDisplay($GLOBALS['userfullname']) . '</li>';
}
foreach ($stemMenuItems as $stemIndex => [$stemHref, $stemLabel]) {
	if ($stemIndex === $stemMenuLast && $stemIssueLink !== '') {
		echo '<li>' . $stemIssueLink . '</li>';
		$stemIssueLink = '';
	}
	echo '<li><a href="' . Sanitize::encodeStringForDisplay($stemHref) . '">' . $stemLabel . '</a></li>';
}
if ($stemIssueLink !== '') {
	echo '<li>' . $stemIssueLink . '</li>';
}
echo '</ul></details>';
echo '<script src="' . $staticroot . '/javascript/stem-menu.js?v=5" defer></script>';
