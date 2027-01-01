<?php
if (!isset($imasroot)) {exit;}
require_once __DIR__ . '/includes/branding.php';
require_once __DIR__ . '/includes/issuereports.php';
?>
<!DOCTYPE html>
<?php if (isset($CFG['locale'])) {
	echo '<html lang="'.$CFG['locale'].'">';
} else {
	echo '<html lang="en">';
}
if (!isset($myrights)) { 
    $myrights = 0; // avoid errors in headercontent if not defined
}
$stemIssuesEnabled = stemIssuesAvailable($installname, (int)$myrights) && empty($ispublic) && !isset($hideAllHeaderNav) && !isset($flexwidth);
//Look to see if a hook file is defined, and include if it is
if (isset($CFG['hooks']['header'])) {
    require_once $CFG['hooks']['header'];
}
?>
<head>
<title><?php echo $installname; if (isset($pagetitle)) { echo " - $pagetitle";}?></title>
<meta http-equiv="Content-Type" content="text/html;charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1<?php
	echo empty($stemKeyboardPage) ? '' : ', interactive-widget=resizes-content'; // a bar at the foot stays above the keyboard ?>">
<?php
if (!empty($CFG['GEN']['uselocaljs'])) {
	echo '<script src="'.$staticroot.'/javascript/jquery.min.js"></script>';
} else {
    echo '<script src="https://cdn.jsdelivr.net/npm/jquery@3.6.1/dist/jquery.min.js" integrity="sha256-o88AwQnZB+VDvE9tvIXrMQaPlFFSUTR+nldQm1LuPXQ=" crossorigin="anonymous"></script>';
	echo '<script>window.jQuery || document.write(\'<script src="'.$staticroot.'/javascript/jquery.min.js"><\/script>\')</script>';
}
if (empty($_SESSION['tzoffset']) && !empty($CFG['static_server'])) {
    echo '<script src="'.$CFG['static_server'].'/javascript/staticcheck.js"></script>';
}
?>
<link rel="stylesheet" href="<?php echo $staticroot . "/imascore.css?ver=122323r10";?>" type="text/css">
<link rel="stylesheet" href="<?php echo $staticroot . "/myopenstem-theme.css?v=123002";?>">
<script src="<?= $staticroot ?>/javascript/stemstudio-labels.js?v=2" defer></script>
<?php if ($stemIssuesEnabled) { ?>
<link rel="stylesheet" href="<?= $staticroot ?>/myopenstem-issues.css?v=122323r10">
<script src="<?= $staticroot ?>/javascript/stem-issues.js?v=4" defer></script>
<?php } ?>
<?php
$isfw = false;
if (isset($coursetheme)) {
	if (strpos($coursetheme,'_fw1920')!==false) {
		$isfw = 1920;
		$coursetheme = str_replace('_fw1920','',$coursetheme);
	} else if (strpos($coursetheme,'_fw')!==false) {
		$isfw = 1000;
		$coursetheme = str_replace(array('_fw1000','_fw'),'',$coursetheme);
	}
} 
$stemReporting = !in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true) &&
    in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), [
        'gradebook.php', 'gbsettings.php', 'gbcomments.php', 'gbviewassess.php',
        'gb-itemanalysis.php', 'gb-itemanalysis2.php', 'gb-itemanalysisdetail.php',
        'gb-itemanalysisdetail2.php', 'gb-itemresults2.php',
        'isolateassessgrade.php', 'isolateassessbygroup.php', 'coursereports.php',
        'outcomereport.php', 'logingrid.php', 'report-weeklylab.php',
        'report-commonstu.php', 'report-engagement.php', 'report-recentchg.php',
        'report-brokenq.php', 'report-withdrawnq.php', 'report-a11y.php',
        'report-missingwork.php', 'report-ungraded.php',
        'listusers.php', 'managetutors.php', 'managestugrps.php', 'managecalitems.php',
    ], true);
if ($stemReporting) {
    echo '<link rel="stylesheet" media="screen" href="' . $staticroot . '/course/stem-reporting.css?v=010127">';
}
$stemEnrollment = (!empty($stemJoinHere) || (($_GET['action'] ?? null) === 'enroll' &&
    in_array($_SERVER['SCRIPT_NAME'] ?? '', [$imasroot . '/forms.php', $imasroot . '/actions.php'], true))) &&
    !in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true);
if ($stemEnrollment) {
    echo '<link rel="stylesheet" media="screen" href="' . $staticroot . '/myopenstem-enrollment.css?v=010201">';
}

echo siteFaviconLinks($installname, $imasroot, $CFG['GEN'] ?? []);
if (isset($CFG['GEN']['96icon'])) {
	echo '<link rel="icon" sizes="96x96" href="'.$CFG['GEN']['96icon'].'">';
} 
if (isset($CFG['GEN']['appleicon'])) {
	echo '<link rel="apple-touch-icon" href="'.$CFG['GEN']['appleicon'].'">';
}

if (isset($CFG['GEN']['webmanifest'])) {
	echo '<link rel="manifest" href="'.$CFG['GEN']['webmanifest'].'">';
}
if (!empty($CFG['use_csrfp']) && class_exists('csrfProtector')) {
	echo csrfProtector::output_header_code();
}
?>

<style media="print">
div.breadcrumb { display:none;}
#headerlogo { display:none;}
.stem-shading { display:none;}
</style>
<script>
var imasroot = '<?php echo $imasroot; ?>'; var cid = <?php echo (isset($cid) && is_numeric($cid))?$cid:0; ?>;
var staticroot = '<?php echo $staticroot; ?>';
var uselocaljs = <?php echo !empty($CFG['GEN']['uselocaljs']) ? 'true' : 'false'; ?>;
var usertype = <?php if (isset($teacherid)) { echo 2; } else if (isset($tutorid)) { echo 1; } else { echo 0; }?>;
<?php if (!empty($CFG['nocommathousandsseparator'])) { echo 'var commasep = false;'; } ?>
<?php if (isset($CFG['S3']['altendpoint'])) { echo 'var altfilesendpoint = "'.Sanitize::encodeStringForDisplay($CFG['S3']['altendpoint']).'";';} ?>
</script>
<script src="<?php echo $staticroot;?>/javascript/general.js?v=122323r10"></script>
<?php
// override allowedImgDomains if set in config
if (isset($CFG['GEN']['allowedImgDomains'])) {
	echo '<script>allowedImgDomains = ' . $CFG['GEN']['allowedImgDomains'] . ';</script>';
}
//$_SESSION['mathdisp'] = 3;
//
if (isset($CFG['locale'])) {
	$lang = substr($CFG['locale'],0,2);
	if (file_exists(rtrim(dirname(__FILE__), '/\\').'/i18n/locale/'.$lang.'/messages.js')) {
		echo '<script src="'.$staticroot.'/i18n/locale/'.$lang.'/messages.js"></script>';
	}
}
if (isset($coursetheme) && strpos($coursetheme,'_dark')!==false) {$mathdarkbg = true;} else {$mathdarkbg = false;}
if (isset($ispublic) && $ispublic && !isset($_SESSION['mathdisp'])) {
	$_SESSION['mathdisp'] = 1;
	$_SESSION['graphdisp'] = 1;
}

if ((isset($useeditor) && $_SESSION['useed']==1) || // using editor
	(isset($_SESSION['mathdisp']) && $_SESSION['mathdisp']==6) // katex
) {
	echo '<script>var AMTcgiloc = "'.$mathimgurl.'";';
	if (!empty($CFG['GEN']['mathcgisvg'])) {
		echo 'var AMTcgilocUseSVG = true;';
	}
	if (isset($_SESSION['mathdisp']) && $_SESSION['mathdisp']==2 && $mathdarkbg) {
		echo 'var mathbg = "dark";';
	}
	echo '</script>';
	echo "<script src=\"$staticroot/javascript/ASCIIMathTeXImg_min.js?ver=061426\"></script>\n";
}
if (!isset($_SESSION['mathdisp'])) {
	echo '<script>var AMnoMathML = true;var ASnoSVG = true;var AMisGecko = 0;var AMnoTeX = false;var mathRenderer="none";</script>';
} else if ($_SESSION['mathdisp']==6) { // Katex
	echo '<script src="'.$staticroot.'/katex/katex.min.js"></script>';
	echo '<link rel="stylesheet" href="'.$staticroot.'/katex/katex.min.css">';
	echo '<script src="'.$staticroot.'/katex/auto-render.js?v=111025"></script>';
	echo '<script>setupKatexAutoRender();</script>';
	echo '<script>noMathRender = false; var usingASCIIMath = true; var AMnoMathML = true; var MathJaxCompatible = true; var mathRenderer = "Katex";</script>';
	//echo '<style>span.AM { font-size: 105%;}</style>';
} else if ($_SESSION['mathdisp']==2) {
	echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"Image\";function rendermathnode(el,callback) {AMprocessNode(el);} if(typeof callback=='function'){callback();}</script>";
} else if ($_SESSION['mathdisp'] == 8) { // mathjax 3
	echo '<script>var mathjaxdisp = 8;</script>'; 
    echo "<script src=\"$staticroot/javascript/mathjaxconfig.js?ver=111926\"></script>\n";
    echo '<script src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script"></script>';
	echo '<style>span.AM { font-size: 105%;} </style>';
} else if ($_SESSION['mathdisp'] > 0) { // mathjax
	echo '<script>var mathjaxdisp = 9;</script>'; // default MJ 4
	echo '<script nomodule>mathjaxdisp = 8;</script>'; // fallback to MJ 3 for old browsers
    echo "<script src=\"$staticroot/javascript/mathjaxconfig.js?ver=061426\"></script>\n";
	if (!empty($CFG['GEN']['uselocaljs'])) {
    	echo '<script type="module" src="'.$staticroot.'/javascript/mathjax4/startup.js?ver=020426" id="MathJax-script"></script>';
	} else {
		echo '<script type="module" src="https://cdn.jsdelivr.net/npm/mathjax@4/startup.js" id="MathJax-script"></script>';
	}
	echo '<script nomodule src="https://cdn.jsdelivr.net/npm/mathjax@3/es5/startup.js" id="MathJax-script-fb"></script>';
	echo '<style>span.AM { font-size: 105%;} </style>';
} else if ($_SESSION['mathdisp']==0) { // none
	echo "<script>var usingASCIIMath = false; var AMnoMathML=true; var MathJaxCompatible = false; var mathRenderer=\"none\";function rendermathnode(el,callback) {if(typeof callback=='function'){callback();}}</script>";
}
echo "<script src=\"$staticroot/javascript/mathparser_min.js?v=031126\"></script>\n";
if (isset($_SESSION['graphdisp']) && ($_SESSION['graphdisp']==1 || $_SESSION['graphdisp']==3)) {
	echo "<script src=\"$staticroot/javascript/ASCIIsvg_min.js?v=120926\"></script>\n";
	echo "<script>var usingASCIISvg = true;</script>";
	//echo "<script src=\"$imasroot/course/editor/plugins/AsciiSvg/ASCIIsvgAddon.js\"></script>\n";
} else if (isset($_SESSION['graphdisp'])) {
	echo "<script>var usingASCIISvg = false; var ASnoSVG=true;</script>";
}


if (isset($useeditor) && $_SESSION['useed']==1) {
    // stored HTML loaded into editors (e.g. in textareas) holds pre-signed private file
    // URLs; sign them for this viewer so images preview while editing. Saving converts back.
    require_once __DIR__ . '/includes/filehandler.php';
    ob_start(function ($buf) { return signfileurls($buf); });
    echo '<script src="'.$staticroot.'/tinymce8/tinymce.min.js?v=060225" referrerpolicy="origin" crossorigin="anonymous"></script>';

	echo "\n";
	echo '<script>';
	echo 'var coursetheme = "'.$coursetheme.'";';
	echo 'var tinymceUseSnippets = '.($myrights>10?1:0).';';
	if ((!empty($editorpublicids) && !empty($teacherid) && !empty($cid) && !empty($userid)) ||
		(!empty($editorquestionids) && !empty($userid) && $myrights >= 20) ||
		(!empty($editorassessctx) && !empty($userid))
	) {
		// Server grants "store publicly" to course-page text editors and question editors via
		// signed, scoped tokens. The upload handler re-checks rights (teacher of the course /
		// question author) at upload time.
		require_once __DIR__ . '/includes/filehandler.php';
		try {
			$editorctxmap = array();
			if (!empty($editorpublicids) && !empty($teacherid) && !empty($cid) && !empty($userid)) {
				$editorctxtoken = filesig_makectxtoken('coursepage', intval($cid), intval($userid));
				foreach (explode(',', $editorpublicids) as $editorctxid) {
					$editorctxmap[trim($editorctxid)] = $editorctxtoken;
				}
			}
			if (!empty($editorquestionids) && !empty($userid) && $myrights >= 20) {
				$editorctxtoken = filesig_makectxtoken('question', 0, intval($userid));
				foreach (explode(',', $editorquestionids) as $editorctxid) {
					$editorctxmap[trim($editorctxid)] = $editorctxtoken;
				}
			}
			if (!empty($editorassessctx) && !empty($userid)) {
				// editors inside assessments aren't known in advance: '*' applies to all of them.
				// $editorassessctx is the assessment id.
				// Uploads go to a locked, non-overwritable folder.
				$editorctxmap['*'] = filesig_makectxtoken('assess', intval($editorassessctx), intval($userid));
			}
			echo 'var editorUploadCtx = '.json_encode($editorctxmap).';';
			echo 'var editorPublicNotice = '.json_encode(_('Files uploaded in course documents and questions are not secured, and can be accessed by anyone who can guess the address.  Do not upload files with private information.')).';';
		} catch (RuntimeException $e) {
			// signing not configured: uploads stay private
		}
	}
	if (!isset($CFG['GEN']['noFileBrowser'])) {
		echo 'var filePickerCallBackFunc = filePickerCallBack;';
	} else {
		echo 'var filePickerCallBackFunc = null;';
	}
	if ($useeditor!="noinit" && $useeditor != "review" && $useeditor != "reviewifneeded") {
		echo 'initeditor("exact","'.$useeditor.'");';
	}
	echo '</script>';
}
if (isset($loadiconfont)) {
	echo '<link rel="stylesheet" href="'.$staticroot . '/iconfonts/imathasfont.css?v=013118" type="text/css">';
}
if (isset($placeinhead)) {
	echo $placeinhead;
}
// modern tables, matching and drop-down choices on every page that shows questions; high contrast keeps the plain ones
if (strpos($placeinhead ?? '', 'assess2_min.js') !== false
	&& !in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true)) {
	echo '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/stemwidgets.css?v='.filemtime(__DIR__.'/assess2/stemwidgets.css').'">';
	echo '<script type="text/javascript" src="'.$staticroot.'/javascript/stemwidgets.js?v='.filemtime(__DIR__.'/javascript/stemwidgets.js').'"'
        .' data-chem-js="'.$staticroot.'/javascript/stemchemistry.js?v='.filemtime(__DIR__.'/javascript/stemchemistry.js').'"'
        .' data-chem-css="'.$staticroot.'/assess2/stemchemistry.css?v='.filemtime(__DIR__.'/assess2/stemchemistry.css').'"></script>';
}
$curdir = rtrim(dirname(__FILE__), '/\\');
if (isset($CFG['GEN']['headerscriptinclude'])) {
	require_once "$curdir/{$CFG['GEN']['headerscriptinclude']}";
}
if (function_exists('insertIntoHead')) {
    insertIntoHead();
}
if (isset($coursetheme)) {
	echo '<link rel="stylesheet" href="'. $staticroot . "/themes/$coursetheme?v=120926\" type=\"text/css\">";
}
echo '<link rel="stylesheet" href="'. $staticroot . '/handheld.css?v=071320" media="only screen and (max-width:480px)">';
$stemPaperShell = in_array($coursetheme ?? '', ['', 'modern.css', 'default.css'], true);
$stemHeaderBrand = null;
if ($stemPaperShell && (!empty($cid) || (!empty($userid) && empty($ispublic))) &&
    !isset($flexwidth) && !isset($hideAllHeaderNav) && (!isset($nologo) || !empty($stemBrandShell)) &&
    empty($CFG['GEN']['headerinclude']) && ($smallheaderlogo ?? null) === $installname) {
    $stemHeaderBrand = myOpenStemLogo($installname, $imasroot, 164, $coursetheme ?? '');
}
$stemAccountPage = in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), [
    'newinstructor.php', 'requestteacher.php', 'requeststudent.php', 'studentaccess.php', 'teacher-signup-complete.php',
], true) ||
    (in_array($_SERVER['SCRIPT_NAME'] ?? '', [$imasroot . '/forms.php', $imasroot . '/actions.php'], true) &&
    in_array($_GET['action'] ?? null, [
        'newuser', 'resetpw', 'lookupusername', 'googlelink', 'chgpwd', 'forcechgpwd',
        'chguserinfo', 'addpasskey', 'unenroll', 'adminmfanotice',
    ], true));
if ($stemPaperShell) {
    echo '<link rel="stylesheet" media="screen" href="' . $staticroot . '/myopenstem-paper.css?v=010201">';
    echo '<link rel="stylesheet" media="screen" href="' . $staticroot . '/myopenstem-frame.css?v=123004">';
}
if (isset($CFG['GEN']['translatewidgetID'])) {
	echo '<meta name="google-translate-customization" content="'.$CFG['GEN']['translatewidgetID'].'">';
}
if (isset($_SESSION['ltiitemtype'])) {
	echo '<script>
	if (typeof mathRenderer != "undefined" && mathRenderer == "Katex") {
		window.katexDoneCallback = sendLTIresizemsg;
	} else {
		jQuery(sendLTIresizemsg);
	}
	</script>';
}
echo "</head>\n";
$stemCourseClass = !empty($cid) && is_numeric($cid) && ($coursetheme ?? '') === 'modern.css' ? ' stem-course-shell' : '';
$stemCourseClass .= $stemReporting ? ' stem-reporting' : '';
$stemCourseClass .= $stemEnrollment ? ' stem-enrollment' : '';
$stemCourseClass .= $stemPaperShell ? ' stem-paper-shell' : '';
$stemCourseClass .= $stemHeaderBrand !== null ? ' stem-workspace' : '';
$stemCourseClass .= $stemHeaderBrand !== null && !empty($cid) && basename($_SERVER['SCRIPT_NAME'] ?? '') === 'course.php'
    ? ' stem-course-page' : '';
$stemCourseClass .= !empty($stemTabPage) ? ' stem-tab-page' : ''; // the tab that is lit says where this is
$stemCourseClass .= $stemPaperShell && $stemAccountPage ? ' stem-account-page' : '';
if ($isfw!==false) {
	if (!empty($flexwidth) || !empty($usefullwidth)) {
		echo "<body data-fw=\"fw$isfw\" class=\"notfw$stemCourseClass\">\n";
	} else {
		echo "<body class=\"fw$isfw$stemCourseClass\">\n";
	}
} else {
	echo "<body class=\"notfw$stemCourseClass\">\n";
}
echo '<div class="mainbody">';
if (empty($noskipnavlink)) {
	echo '<a href="#" id="pageskipnav" class="sr-only">'._('Skip Navigation').'</a>';
}

$insertinheaderwrapper = ' '; //"<h1>$coursename</h1>";
if (isset($insertinheaderwrapper)) {
	//echo '<div class="headerwrapper">'.$insertinheaderwrapper.'</div>';
}
if (!isset($flexwidth) && !isset($hideAllHeaderNav)) {
	echo '<div class="headerwrapper' . ($stemHeaderBrand !== null ? ' stem-workspace-bar' : '') . '">';
	if ($stemHeaderBrand !== null) {
		echo '<div class="stem-workspace-home">';
		$stemAtHome = ($_SERVER['SCRIPT_NAME'] ?? '') === $imasroot . '/index.php';
		$stemAtJoin = ($_SERVER['SCRIPT_NAME'] ?? '') === $imasroot . '/forms.php' && ($_GET['action'] ?? '') === 'enroll';
		echo '<a class="stem-workspace-brand" href="' . $imasroot . '/index.php"'
			. ($stemAtHome ? ' aria-current="page"' : ($stemAtJoin ? ' aria-current="location"' : '')) . '>' .
			$stemHeaderBrand . '<span class="stem-brand-word">' . stemHomeName() . '</span></a>';
		echo '</div>';
	}
}
if (isset($CFG['GEN']['headerinclude']) && !isset($flexwidth) && !isset($hideAllHeaderNav)) {
    $prepend = '/' == substr($CFG['GEN']['headerinclude'], 0, 1) ? '' : $curdir;
	require_once "$prepend/{$CFG['GEN']['headerinclude']}";
}
$didnavlist = false;  $essentialsnavcnt = 0;
function getactivetab() {
	$a = 'course';
	$path = $_SERVER['PHP_SELF'];
	if (strpos($path,'/msgs/')!==false) {
		$a = 'msg';
	} else if (strpos($path,'/forums/')!==false) {
		$a = 'forum';
	} else if (strpos($path,'showcalendar.php')!==false) {
		$a = 'cal';
	} else if (strpos($path,'isolateassessgrade')!==false || strpos($path,'/gb-itemanalysis')!==false) {
		$a = 'course'; // an assignment's results stand beside its questions and settings
	} else if (strpos($path,'grade')!==false || strpos($path,'/gb')!==false || strpos($path,'/exception.php')!==false ||
		(isset($_GET['from']) && $_GET['from'] === 'gb' && preg_match('~/(viewloginlog|viewactionlog)\.php~', $path)) || strpos($path,'/chgoffline.php')!==false) {
		$a = 'gb'; // where the line above their titles leads
	} else if (strpos($path,'listusers')!==false || strpos($path,'/latepass')!==false || strpos($path,'addstudents')!==false || strpos($path,'newsignins')!==false ||
		preg_match('~/(logingrid|managetutors|viewloginlog|viewactionlog|enrollfromothercourse|studentaccess|massexception|masssend|lockstu|unenroll)\.php~', $path)) {
		$a = 'roster';
	}
	return $a;
}
// a student's home page has the tabs of their class when they have just one; index.php sets $stemHomeClass
$stemNavCid = !empty($cid) ? $cid : (int) ($stemHomeClass['id'] ?? 0);
if ($stemNavCid && !isset($flexwidth) && !isset($hideAllHeaderNav) && !isset($nocoursenav)) {
	if (empty($cid)) {
		$coursemsgset = $stemHomeClass['msgset'] % 5;
		$coursetoolset = $stemHomeClass['toolset'];
	}
	// An unenrolled visitor can reach the shared header. Only name a class they can open.
	$stemMayOpenClass = isset($teacherid) || isset($tutorid) || isset($studentid) || isset($instrPreviewId);
	$stemNavName = empty($cid) ? ($stemHomeClass['name'] ?? '') : ($stemMayOpenClass ? ($coursename ?? '') : '');
	$stemNavLabel = $stemNavName === '' ? _('Class pages') : sprintf(_('Class pages for %s'), $stemNavName);
	echo '<div id="navlistcont" role="navigation" aria-label="'.Sanitize::encodeStringForDisplay($stemNavLabel).'">';
	echo '<ul id="navlist">';
	$stemNavBadges = $stemNavBadges ?? [];
	$a = array('course'=>'', 'msg'=>'', 'forum'=>'', 'cal'=>'', 'gb'=>'', 'roster'=>'');
	$c = empty($cid) ? '' : getactivetab();
	$a[$c] = 'class="activetab" aria-current="page"';

	// the branded bar keeps the everyday tabs in view, on a phone too: the rare ones are in its account menu
	$stemMoreLinks = [];
	$stemBadge = function ($tab) use ($stemNavBadges) {
		return empty($stemNavBadges[$tab]) ? '' : ' <span class="stem-badge">' . $stemNavBadges[$tab] . '</span>';
	};

	echo "<li><a {$a['course']} href=\"$imasroot/course/course.php?cid=$stemNavCid\">",$stemHeaderBrand !== null ? _('Assignments') : _('Class'),"</a></li> ";
	if (isset($teacherid)) {
		echo "<li><a {$a['roster']} href=\"$imasroot/course/listusers.php?cid=$stemNavCid\">",_('Students'),"</a></li>\n";
	}
    if (isset($teacherid) || (isset($coursetoolset) && ($coursetoolset&4)==0)) {
	    echo "<li><a {$a['gb']} href=\"$imasroot/course/gradebook.php?cid=$stemNavCid\">",isset($teacherid) || isset($tutorid) ? _('Gradebook') : _('Grades'),$stemBadge('gb'),"</a></li>";
    }
	// teachers keep every tool, whatever the course hides from students
	if (isset($teacherid) || (isset($coursemsgset) && $coursemsgset<4)) {
		$stemMoreLinks['msg'] = [$a['msg'], "$imasroot/msgs/msglist.php?cid=$stemNavCid", _('Messages') . $stemBadge('msg')];
	}
	if (isset($teacherid) || (isset($coursetoolset) && ($coursetoolset&2)==0)) {
		$stemMoreLinks['forum'] = [$a['forum'], "$imasroot/forums/forums.php?cid=$stemNavCid", _('Forums') . $stemBadge('forum')];
	}
	if (isset($teacherid) || (isset($coursetoolset) && ($coursetoolset&1)==0)) {
		$stemMoreLinks['cal'] = [$a['cal'], "$imasroot/course/showcalendar.php?cid=$stemNavCid", _('Calendar')];
	}
	foreach ($stemMoreLinks as $stemTab => [$stemActive, $stemHref, $stemLabel]) {
		if ($stemHeaderBrand === null || $stemTab === 'msg') {
			echo "<li><a $stemActive href=\"$stemHref\">$stemLabel</a></li>\n";
		}
	}

	if ($stemHeaderBrand === null && !isset($haslogout)) {
		echo "<li><a href=\"$imasroot/actions.php?action=logout\">",_('Sign out'),"</a></li>";
	}
	echo '</ul>';

	echo '<div class="clear"></div>';
	echo '</div>';
	$didnavlist = true;
}
if (!isset($flexwidth) && !isset($hideAllHeaderNav)) {
	$stemIssueLink = '';
	if ($stemIssuesEnabled && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'issues.php') {
		$stemIssueFrom = stemIssueContext($_SERVER['SCRIPT_NAME'] ?? '', $cid ?? 0);
		$stemIssueHref = $imasroot . '/issues.php?' . http_build_query(['report' => 1] + $stemIssueFrom);
		$stemIssueFlag = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 21V4m0 1c6-5 11 4 16 0v11c-5 4-10-5-16 0"/></svg>';
		$stemIssueLink = '<a class="stem-issues-launcher" data-stem-issue-open href="' . Sanitize::encodeStringForDisplay($stemIssueHref) . '">'
			. $stemIssueFlag . '<span>' . _('Report an issue') . '</span></a>';
	}
	if ($stemHeaderBrand !== null) {
		require __DIR__ . '/includes/stemmenu.php';
	} else {
		echo $stemIssueLink;
	}
	echo '</div>';
}
echo '<div class="midwrapper" role="main">';

//load filter
$curdir = rtrim(dirname(__FILE__), '/\\');
require_once "$curdir/filter/filter.php";

//CUSTOMIZE:  put a small (max 120px wide) logo on upper right of course pages

if ($stemHeaderBrand === null && !isset($nologo) && !empty($smallheaderlogo)) {
	$headerLogo = $smallheaderlogo;
	if ($smallheaderlogo === $installname) {
		$headerLogo = myOpenStemLogo($installname, $imasroot, 120, $coursetheme ?? '', withAttribution: false) ?? $smallheaderlogo;
	}
	echo '<div id="headerlogo" class="hideinmobile" ';
	if (isset($myrights) && $myrights>10 && !$ispublic && !isset($_SESSION['ltiitemtype'])) {
		echo 'onclick="GB_show(\''._('My Classes').'\',\''.$imasroot.'/gethomemenu.php\',800,\'auto\',true);"';
	}
	echo '>'.$headerLogo.'</div>';
}


?>
