<?php
//IMathAS:  Course Recent Report
//(c) 2016 David Cooper, David Lippman

/*** master php includes *******/
require_once "../init.php";


/*** pre-html data manipulation, including function code *******/

//set some page specific variables and counters
$overwriteBody = 0;
$body = "";
$pagetitle = _('Course Reports');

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
	        _('Grading'),
	        [
	            ['report-ungraded.php', _('Find work to grade')],
	            ['report-missingwork.php', _('Missing assignments')],
	            ['report-recentchg.php', _('Recent submissions')],
	            ['outcomereport.php', _('Learning outcomes')],
	        ],
	    ],
	    [
	        _('Participation'),
	        [
	            ['report-commonstu.php', _('Student activity')],
	            ['report-weeklylab.php', _('Lab activity by week')],
	            ['logingrid.php', _('Login grid')],
	            ['report-engagement.php', _('Instructor engagement')],
	        ],
	    ],
	    [
	        _('Question quality'),
	        [
	            ['report-brokenq.php', _('Questions reported broken')],
	            ['report-withdrawnq.php', _('Withdrawn questions')],
	            ['report-a11y.php', _('Question accessibility')],
	        ],
	    ],
	];
	if (!isset($teacherid)) {
	    $reportGroups = [[_('Participation'), [['report-weeklylab.php', _('Lab activity by week')]]]];
	}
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

}

require_once "../footer.php";

?>
