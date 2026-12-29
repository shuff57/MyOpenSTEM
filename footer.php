<div class="clear"></div>
</div>
<div class="footerwrapper"><?php
	$curdir = rtrim(dirname(__FILE__), '/\\');
	if (file_exists("$curdir/footercontent.php")) {
		require_once "$curdir/footercontent.php";
	}
?>
</div>
</div>
<?php
if (isset($CFG['GEN']['translatewidgetID'])) {
	echo '<div id="google_translate_element" style="visibility:hidden"></div><script type="text/javascript">
	function googleTranslateElementInit() {
	  new google.translate.TranslateElement({pageLanguage: "en", layout: google.translate.TranslateElement.InlineLayout.HORIZONTAL}, "google_translate_element");
	}
	</script><script type="text/javascript" src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>';
}
if (isset($useeditor) && !empty($_SESSION['useed'])) {
	//echo "<script type=\"text/javascript\">initEditor();</script>\n";
}
if (!isset($courseUIver)) { $courseUIver = 1;}
if (($courseUIver == 1 || isset($useOldassessUI)) && isset($useeqnhelper)
	&& ($useeqnhelper==1 || $useeqnhelper==2)) {
	$curdir = rtrim(dirname(__FILE__), '/\\');
	require_once "$curdir/assessment/eqnhelper.html";
} else if (($courseUIver == 1 || isset($useOldassessUI)) && isset($useeqnhelper)
	&& ($useeqnhelper==3 || $useeqnhelper==4)) {
	$curdir = rtrim(dirname(__FILE__), '/\\');
	require_once "$curdir/assessment/mathquilled.html";
	require_once "$curdir/assessment/eqnhelperbasic.html";
}

if ((isset($testsettings) && $testsettings['showtips']==2) ||
	(($courseUIver == 1 || isset($useOldassessUI)) && isset($showtips) && $showtips==2)
) {
	echo '<div id="ehdd" class="ehdd"><span id="ehddtext"></span> <span onclick="showeh(curehdd);" style="cursor:pointer;">' . _('[more..]') . '</span></div>';
	echo '<div id="eh" class="eh"></div>';
}
if (isset($placeinfooter)) {
	echo $placeinfooter;
}

$curdir = rtrim(dirname(__FILE__), '/\\');
if (isset($CFG['GEN']['footerscriptinclude'])) {
	require_once "$curdir/{$CFG['GEN']['footerscriptinclude']}";
}
if (!empty($stemIssuesEnabled) && ($stemIssueDialog ?? true)) {
    $stemIssueUseDialog = true;
    $stemIssueForm = ['key' => bin2hex(random_bytes(16)), 'kind' => 'bug', 'title' => '', 'description' => ''] +
        stemIssueContext($_SERVER['SCRIPT_NAME'] ?? '', $cid ?? 0);
    // in a template, so that its form stays its own even where the page's form is still open here
    ?>
    <template id="stem-issue-template">
    <dialog id="stem-issue-dialog" class="stem-issue-dialog" aria-labelledby="stem-issue-dialog-title"
        data-send-error="<?= Sanitize::encodeStringForDisplay(_('The report couldn’t be saved. Try again.')) ?>">
        <div class="stem-issues-heading">
            <h2 id="stem-issue-dialog-title" tabindex="-1" autofocus><?= _('Report an issue') ?></h2>
            <a href="<?= Sanitize::encodeStringForDisplay($imasroot . '/issues.php') ?>"><?= _('View issues') ?></a>
        </div>
        <?php require __DIR__ . '/includes/issuereportform.php'; ?>
        <div data-stem-issue-sent hidden>
            <p tabindex="-1"><?= _('Report sent. You can check its status in Issues.') ?></p>
            <div class="stem-issue-actions">
                <button type="button" data-stem-issue-close><?= _('Close') ?></button>
                <a class="stem-issue-primary" data-stem-issue-view><?= _('View report') ?></a>
            </div>
        </div>
    </dialog>
    </template>
    <?php
}
?>
<span class="sr-only" id=statusmsg aria-live=polite aria-atomic=true></span>
</body>
</html>
<?php
if (isset($DBH)) {
	$DBH = null;
}
/*
$end_time = microtime(true);
$exectime = $end_time - $start_time;
echo "Executed in $exectime sec";
*/
?>
