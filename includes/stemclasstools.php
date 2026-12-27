<?php
// "Class tools", the one control on a class page's title row that holds the class's rarely used links.
// (Students, Gradebook, Messages, Forums and Calendar are the header's tabs.)
if (!isset($imasroot)) {exit;}

/** Is there more than one thing in the class to put in order? Counted over the whole class, not one folder. */
function stemCanReorder(int $cid): bool {
	global $DBH;
	$stm = $DBH->prepare('SELECT COUNT(*) FROM imas_items WHERE courseid=?');
	$stm->execute([$cid]);
	return $stm->fetchColumn() > 1;
}

/** The links a teacher gets, as [heading => [[href, label], ...]]. */
function stemClassTools(int $cid, bool $canImport, bool $newPlayer): array {
	global $CFG, $myrights;
	$tools = $CFG['CPS']['leftnavtools'] ?? true;
	$q = '?cid=' . $cid;
	$groups = [];
	$groups[_('Class')] = [['../admin/forms.php?action=modify&id=' . $cid . '&cid=' . $cid, _('Class settings')]];
	if ($tools !== false && $tools !== 'limited') {
		$groups[_('Class')][] = ['coursemap.php' . $q, _('Class map')];
	}
	$groups[_('Class')][] = ['course.php' . $q . '&quickview=off&stuview=on', _('Student view')];
	if (stemCanReorder($cid)) {
		$groups[_('Class')][] = ['course.php' . $q . '&quickview=on&teachview=1', _('Reorder class')];
	}
	if ($CFG['GEN']['allowinstraddtutors'] ?? true) {
		$groups[_('Class')][] = ['managetutors.php' . $q, _('Tutors')];
	}
	$groups[_('Class')][] = ['../help.php?section=coursemanagement', _('Class help')];
	if ($tools === 'limited') {
		$groups[_('Tools')] = [['managestugrps.php' . $q, _('Groups')], ['addoutcomes.php' . $q, _('Outcomes')]];
	} else if ($tools !== false) {
		$groups[_('Tools')] = [
			['coursereports.php' . $q, _('Reports')],
			['managestugrps.php' . $q, _('Groups')],
			['addoutcomes.php' . $q, _('Outcomes')],
			['addrubric.php' . $q, _('Rubrics')],
			['mergeassess2.php' . $q, _('Combine assignments')],
		];
	}
	$groups[_('Questions')] = [['manageqset.php' . $q, _('Manage questions')], ['managelibs.php' . $q, _('Libraries')]];
	if ($canImport) {
		$groups[_('Questions')][] = ['../admin/exportlib.php' . $q, _('Export libraries')];
		$groups[_('Questions')][] = ['../admin/importlib.php' . $q, _('Import libraries')];
	}
	$groups[_('Things in the class')] = [['copyitems.php' . $q, _('Copy from another class')], ['../admin/ccexport.php' . $q, _('Export')]];
	if (!isset($CFG['GEN']['noimathasimportfornonadmins']) || $myrights >= 100) {
		$groups[_('Things in the class')][] = ['../admin/importitems2.php' . $q, _('Import')];
	}
	$groups[_('Change many at once')] = [
		[($newPlayer ? 'chgassessments2.php' : 'chgassessments.php') . $q, _('Assignments')],
		['chgforums.php' . $q, _('Forum settings')],
		['chgblocks.php' . $q, _('Folders')],
		['masschgdates.php' . $q, _('Dates')],
		['timeshift.php' . $q, _('Move all dates')],
	];
	return $groups;
}

/** A button that opens a panel of links. The page's own menu, last on the title row, is three dots and $label says what they
    are for; one that is not "the rest" is $named: $label stands on the button. */
function stemToolPanel(string $label, array $groups, string $class = 'stem-class-tools', bool $named = false): string {
	$out = '<details class="stem-menu-button noborder ' . $class . '"><summary>' . ($named ? $label : stemMoreDots($label)) . '</summary>'
		. '<nav class="stem-tool-panel" aria-label="' . $label . '">';
	foreach ($groups as $heading => $links) {
		$out .= '<div>' . (count($groups) > 1 ? '<h2>' . $heading . '</h2>' : '') . '<ul>';
		foreach ($links as $where => [$href, $text]) { // a link's name is the class it gets, such as stem-phone-only
			$out .= '<li' . (is_string($where) ? ' class="' . $where . '"' : '') . '><a href="' . Sanitize::encodeStringForDisplay($href) . '">' . $text . '</a></li>';
		}
		$out .= '</ul></div>';
	}
	return $out . '</nav></details>';
}
