<?php
//IMathAS:  Course Recent Report
//(c) 2016 David Cooper, David Lippman

/*** master php includes *******/
require_once "../init.php";


/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = "Course Reports";

if (!isset($teacherid) && !isset($tutorid)) { // loaded by a NON-teacher
	$overwriteBody=1;
	$body = _("You are not authorized to view this page");
} else { // PERMISSIONS ARE OK, PROCEED WITH PROCESSING
	$cid = Sanitize::courseId($_GET['cid'] ?? 0);
}

/******* begin html output ********/
require_once "../header.php";

/**** post-html data manipulation ******/
// this page has no post-html data manipulation

/***** page body *****/
/***** php display blocks are interspersed throughout the html as needed ****/
if ($overwriteBody==1) {
	echo $body;
} else {

	$curBreadcrumb = "$breadcrumbbase <a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
	echo '<div class="breadcrumb">'.$curBreadcrumb.' &gt; '._('Course Reports').'</div>';
	echo '<div class="pagetitle"><h1>'._('Course Reports').'</h1></div>';
	$reportGroups = [
		[
			_('Activity'),
			[
				['report-weeklylab.php', _('Activity Report - Lab Style Courses')],
				['report-commonstu.php', _('Activity Report - Sort Students by Activity')],
				['logingrid.php', _('Login Grid')],
				['report-engagement.php', _('Instructor Engagement Report')],
			],
		],
		[
			_('Grading'),
			[
				['outcomereport.php', _('Outcome Report')],
				['report-recentchg.php', _('Recent Submissions Report')],
				['report-missingwork.php', _('Assessments Missing Work Report')],
				['report-ungraded.php', _('Assessments To Grade Report')],
			],
		],
		[
			_('Question quality'),
			[
				['report-brokenq.php', _('Broken Questions Report')],
				['report-withdrawnq.php', _('Withdrawn Questions Report')],
				['report-a11y.php', _('Accessibility Report')],
			],
		],
	];
	echo '<div class="report-directory">';
	foreach ($reportGroups as $index => [$label, $reports]) {
		$heading = 'report-group-' . $index;
		echo '<section class="report-group" aria-labelledby="'.$heading.'">';
		echo '<h2 id="'.$heading.'">'.Sanitize::encodeStringForDisplay($label).'</h2><ul>';
		foreach ($reports as [$page, $title]) {
			echo '<li><a href="'.$page.'?cid='.$cid.'">'.Sanitize::encodeStringForDisplay($title).'</a></li>';
		}
		echo '</ul></section>';
	}
	echo '</div>';

	echo '<p>'._('Individual student login logs and detailed activity logs can be accessed from the Gradebook report for an individual student').'.</p>';
}

require_once "../footer.php";

?>
