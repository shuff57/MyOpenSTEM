<?php
// The one menu in the branded header: account actions, "Report an issue" and, on phones, the class tabs that
// don't fit. header.php includes it. A page with its own list (the home page) sets $stemMenuItems to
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
echo '<details class="stem-menu stem-menu-button"><summary>' . _('Menu') . '</summary><ul>';
foreach ($stemMoreLinks ?? [] as [$stemActive, $stemHref, $stemLabel]) {
	echo '<li class="stem-menu-phone"><a ' . $stemActive . ' href="' . $stemHref . '">' . $stemLabel . '</a></li>';
}
// class pages add their own entries, above the account ones
foreach ($stemClassMenu ?? [] as [$stemHref, $stemLabel]) {
	echo '<li><a href="' . Sanitize::encodeStringForDisplay($stemHref) . '">' . $stemLabel . '</a></li>';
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
echo '<script src="' . $staticroot . '/javascript/stem-menu.js?v=4" defer></script>';
