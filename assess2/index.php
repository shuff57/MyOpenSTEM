<?php
// IMathAS: Main launch page for assess2 assessment player
// (c) 2019 David Lippman

$init_csrfp_scope = 'question';
require_once '../init.php';
$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if ($cid <= 0 || $aid <= 0) {
  echoSimplePage(_('Error - need to specify course ID and assessment ID in URL'), _('Error'));
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid) && !isset($instrPreviewId)) { // loaded by a NON-teacher
  echoSimplePage("You are not enrolled in this course.  Please return to the <a href=\"../index.php\">Home Page</a> and enroll.", _('Error'));
  exit;
}

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false);
$isdiag = isset($_SESSION['isdiag']);
$usePaperTheme = !in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

$placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";';
$placeinhead .= 'var inTreeReader = ' . ($inTreeReader ? 1 : 0) . ';';
$placeinhead .= '</script>';
require_once '../includes/stemstudio.php';
$studioOwnPreview = stemStudioIsOwnAssessmentPreview();
if (!$isdiag && ($studioOwnPreview || (isset($studentid) && !isset($_SESSION['stuview'])))) {
  $hintReady = stemStudioModelReady('hint');
  $gradePreviewReady = $studioOwnPreview && stemStudioCanGradeWithAi();
  if ($hintReady || $gradePreviewReady) {
    $studioInfo = $DBH->prepare('SELECT submitby, displaymethod, timelimit, password FROM imas_assessments WHERE id=? AND courseid=? AND ver>=2');
    $studioInfo->execute([$aid, $cid]);
    $studioAssessment = $studioInfo->fetch(PDO::FETCH_ASSOC);
    if ($studioAssessment) {
      $studioSettings = stemStudioSettings($DBH, $aid)['document'];
      if ($hintReady && $studioSettings['hints'] !== 'off' && stemStudioAllowsHints($studioAssessment['submitby'],
          $studioAssessment['displaymethod'], (int)$studioAssessment['timelimit'], (string)$studioAssessment['password'] !== '')) {
        $placeinhead .= '<script>window.stemStudioHint=' . json_encode([
          'token' => $_SESSION['stem_hint_token'] ??= bin2hex(random_bytes(32)),
          'url' => $imasroot . '/assess2/stemhint.php?cid=' . $cid . '&aid=' . $aid,
        ], JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
      }
      if ($gradePreviewReady && $studioSettings['grading'] && $studioAssessment['submitby'] === 'by_question') {
        $placeinhead .= '<script>window.stemStudioGradePreview=' . json_encode([
          'token' => $_SESSION['stem_grade_preview_token'] ??= bin2hex(random_bytes(32)),
          'url' => $imasroot . '/assess2/stemgradepreview.php?cid=' . $cid . '&aid=' . $aid,
        ], JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
      }
    }
  }
}
// after a miss a student can write to the teacher, where the class lets students write
if (!$isdiag && isset($studentid) && !isset($_SESSION['stuview']) && !isset($_SESSION['ltiitemtype']) && empty($lockaid)
    && isset($coursemsgset) && $coursemsgset < 2) {
  $placeinhead .= '<script>window.stemAskTeacher=' . json_encode("$imasroot/msgs/msglist.php?cid=$cid&add=new&to=instr",
    JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
}
// the finish screen names what is due next, unless this session or course keeps the student on this assignment
if (!$isdiag && isset($studentid) && !isset($_SESSION['stuview']) && !isset($_SESSION['ltiitemtype']) && empty($lockaid)) {
  if (!$inTreeReader && !$isltilimited && isset($coursetoolset) && ($coursetoolset & 4) == 0) {
    $placeinhead .= '<script>window.stemGradesUrl=' . json_encode("$imasroot/course/gradebook.php?cid=$cid", JSON_HEX_TAG) . ';</script>';
  }
  require_once '../includes/stemstatus.php';
  $next = array_values(array_filter(stemOpenWork($cid, $userid), function ($w) use ($aid) {
    return $w['aid'] != $aid;
  }));
  usort($next, function ($a, $b) {
    return [$a['enddate'], $a['name']] <=> [$b['enddate'], $b['name']];
  });
  if ($next && empty($next[0]['timed'])) { // an older timed one starts its clock on load, so it is not one click away
    $placeinhead .= '<script>window.stemNextDue=' . json_encode([
      'name' => $next[0]['name'],
      'due' => stemOneLine(stemDueWords($next[0]['enddate'], time())), // its button may wrap, but not there
      'url' => $imasroot . '/' . $next[0]['url'],
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
  }
}
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=BdWtHWm_" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else if ($isdiag) {
  $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/diag/index.php?id='.$diagid.'";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "'.$GLOBALS['basesiteurl'].'/course/course.php?cid='.$cid.'";</script>';
}
$nologo = true;
$stemBrandShell = true;
$useeditor = "noinit";
$editorassessctx = $aid; // assessment id; editor uploads go to a locked folder, see header.php
$pagetitle = _('Assignment');
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  // the branded header's Menu holds the account
  if ($stemHeaderBrand === null && (!isset($usernameinheader) || $usernameinheader==false) && $userfullname != ' ') {
    echo '<span class="floatright hideinmobile">';
    if ($isltilimited && (isset($tutorid) || isset($teacherid))) {
      // is teacher. See if they have new messages 
      $stm = $DBH->prepare("SELECT COUNT(id) FROM imas_msgs WHERE msgto=:msgto AND viewed=0 AND deleted<2");
      $stm->execute(array(':msgto'=>$userid));
      $msgcnt = $stm->fetchColumn(0);
      if ($msgcnt > 0) {
        echo '<a href="../msgs/newmsglist.php?cid=0" class="noticetext" target="_blank">', sprintf(_('New Messages (%d)'), Sanitize::onlyFloat($msgcnt)), '</a> ';
      }
    }
    echo "<span id=\"myname\">".Sanitize::encodeStringForDisplay($userfullname)."</span> ";
    echo '</span>';
  }
  if ($isltilimited) {
    echo "$breadcrumbbase ", _('Assignment'),"</div>";
  } else {
    echo $breadcrumbbase . ' <a href="../course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    // the app puts the name here once the server has let this student load it
    echo '</a> &gt; <span id="stem-crumb">', _('Assignment'), '</span></div>';
  }
}
?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app" data-paper-theme="<?= $usePaperTheme ? 'on' : 'off' ?>"></div>

<?php
$isOldChrome = false;

if (preg_match('/Chrome\/(\d+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $matches)) {
    $chromeVersion = (int)$matches[1];
    $isOldChrome = $chromeVersion < 105;
}
if ($isOldChrome) {
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/index-legacy.js?v=pYoluUzW"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/index.js?v=aYfU8oIu"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/index-legacy.js?v=pYoluUzW"></script>
<?php
}
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('More about typing answers').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
