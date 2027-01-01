<?php
// IMathAS: Assess2 gradebook details page
// (c) 2019 David Lippman

$init_csrfp_scope = 'question';
require_once '../init.php';
$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
if ($cid <= 0 || $aid <= 0) {
  echoSimplePage(_('Error - need to specify course ID and assessment ID in URL'), _('Error'));
  exit;
}
if (!isset($teacherid) && !isset($tutorid) && !isset($studentid)) {
  echoSimplePage(_('Error - you do not have access to this course'), _('Error'));
  exit;
}
$stu = Sanitize::onlyInt($_GET['stu'] ?? 0);

$from = $_GET['from'] ?? '';
$roundSize = filter_input(INPUT_GET, 'of', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$waitingPath = "/course/report-ungraded.php?cid=$cid" . ($roundSize ? "&of=$roundSize" : '');
if ($from=='waiting') {
  $exitUrl = $GLOBALS['basesiteurl'] . $waitingPath;
} else if ($from=='isolate') {
  $exitUrl =  $GLOBALS['basesiteurl'] . "/course/isolateassessgrade.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='gisolate') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/isolateassessbygroup.php?stu=$stu&cid=$cid&aid=$aid";
} else if ($from=='stugrp') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/managestugrps.php?cid=$cid&aid=$aid";
} else if ($from=='gbtesting') {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gb-testing.php?stu=$stu&cid=$cid";
} else {
  $exitUrl = $GLOBALS['basesiteurl'] . "/course/gradebook.php?stu=$stu&cid=$cid";
}

$isltilimited = (isset($_SESSION['ltiitemtype']) && $_SESSION['ltiitemtype']==0);
$inTreeReader = (strpos($_SERVER['HTTP_REFERER'] ?? '','treereader') !== false);
$isdiag = isset($_SESSION['isdiag']);
if ($isdiag) {
  $diagid = Sanitize::onlyInt($_SESSION['isdiag']);
  $hideAllHeaderNav = true;
}

if ($isltilimited || $inTreeReader) {
  $flexwidth = true;
  $hideAllHeaderNav = true;
}

$placeinhead = '<script type="text/javascript">var APIbase = "'.$GLOBALS['basesiteurl'].'/assess2/";</script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/vue/css/style.css?v=CJH1o65l" />';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/assess2/print.css?v='.$lastvueupdate.'" media="print">';
$placeinhead .= '<script src="'.$staticroot.'/mathquill/mathquill.min.js?v=070726" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/assess2_min.js?v='.$lastvueupdate.'" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/rubric_min.js?v=120926" type="text/javascript"></script>';
$placeinhead .= '<script src="'.$staticroot.'/javascript/gb-scoretools.js?v=122926" type="text/javascript"></script>';
$placeinhead .= '<link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mathquill-basic.css?v=112226">
  <link rel="stylesheet" type="text/css" href="'.$staticroot.'/mathquill/mqeditor.css?v='.$lastvueupdate.'">';
if ($isltilimited || $inTreeReader) {
  $placeinhead .= '<script>var exiturl = "";</script>';
} else {
  $placeinhead .= '<script>var exiturl = "' . $exitUrl . '";</script>';
}
$placeinhead .= '<script src="'.$staticroot.'/javascript/stem-save-bar.js?v=122910" type="text/javascript"></script>';
if (isset($teacherid) && preg_match('/^(\d{1,10})-(\d{1,10})(-\d+)*$/', is_string($_GET['was'] ?? null) ? $_GET['was'] : '', $was)) {
  // whose score "Save and next" has just saved, on the page before this one: read back from the record
  $stm = $DBH->prepare("SELECT iu.FirstName,iu.LastName,iar.score,ia.ptsposs FROM imas_assessment_records AS iar
    JOIN imas_assessments AS ia ON ia.id=iar.assessmentid JOIN imas_students AS istu ON istu.userid=iar.userid AND istu.courseid=ia.courseid
    JOIN imas_users AS iu ON iu.id=iar.userid WHERE ia.courseid=? AND ia.id=? AND iar.userid=?");
  $stm->execute([$cid, $was[1], $was[2]]);
  if (($row = $stm->fetch(PDO::FETCH_ASSOC)) && $row['ptsposs'] > 0) {
    $placeinhead .= '<script>var stemJustGraded = ' . json_encode(['aid' => (int) $was[1], 'uid' => (int) $was[2],
      'name' => $row['FirstName'] . ' ' . $row['LastName'], 'score' => (float) $row['score'], 'points' => (float) $row['ptsposs']],
      JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
  }
}
if (($from=='waiting' || $from=='') && isset($teacherid)) {
  // where "Save and next" goes: the entry after this one on the list, wrapping to the start
  require_once '../includes/stemprogress.php';
  $list = stemWaitingList($cid);
  $here = Sanitize::onlyInt($_GET['uid'] ?? 0);
  $at = -1;
  foreach ($list as $i => $item) {
    if ($item['aid'] == $aid && $item['uid'] == $here) {
      $at = $i;
    }
  }
  // opened from somewhere else, the queue only takes over if the work on screen is itself waiting:
  // with several attempts the one that waits may not be the one shown
  if ($from=='' && ($at < 0 || $list[$at]['attempts'] > 1)) {
    $list = [];
  }
  foreach (array_merge(array_slice($list, $at + 1), array_slice($list, 0, max($at, 0))) as $item) {
    $placeinhead .= '<script>var stemNextWaiting = ' . json_encode([
      'url' => $GLOBALS['basesiteurl'] . '/' . stemWaitingUrl($cid, $item),
      'name' => $item['student'],
      // everyone still waiting, so nobody passed over is out of reach
      'waiting' => array_map(function ($other) use ($cid, $aid, $here, $item) {
        return ['name' => $other['student'], 'assignment' => $other['aid'] != $aid ? $other['assignment'] : '',
          'url' => $GLOBALS['basesiteurl'] . '/' . stemWaitingUrl($cid, $other),
          'here' => $other['aid'] == $aid && $other['uid'] == $here,
          'next' => $other['aid'] == $item['aid'] && $other['uid'] == $item['uid']];
      }, $list),
      'left' => count(array_filter($list, function ($other) use ($aid, $here) {
        return $other['aid'] != $aid || $other['uid'] != $here;
      }))], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
    break;
  }
}
$nologo = true;
$stemBrandShell = true;
$useeditor = "noinit";
$ownWork = !isset($teacherid) && !isset($tutorid);
if ($ownWork) {
  $placeinhead .= '<script>var stemOwnWork = true;</script>';
}
$stemKeyboardPage = !$ownWork; // the save bar stays over a phone's keys while a score is typed
$pagetitle = $ownWork ? _('Your work') : _('Student work');
require_once '../header.php';

if ((!$isltilimited || $_SESSION['ltirole']!='learner') && !$inTreeReader && !$isdiag) {
  echo "<div class=breadcrumb>";
  if ($isltilimited) {
    echo "$breadcrumbbase ";
  } else {
    echo $breadcrumbbase . ' <a href="'.$imasroot.'/course/course.php?cid='.$cid.'">';
    echo Sanitize::encodeStringForDisplay($coursename);
    echo '</a> &gt; ';
  }
  if ($from=='waiting' || !empty($list)) {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo '&gt; <a id="gb-waiting-list" href="' . Sanitize::encodeStringForDisplay($imasroot . $waitingPath) . '">' . _('Grade work') . '</a> &gt; ';
  } else if ($stu>0) {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$imasroot/course/gradebook.php?stu=$stu&cid=$cid\">"._('Student Detail')."</a> &gt; ";
  } else if ($from=="isolate" && !$ownWork) {
    echo " <a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    // the link reads as the title of the page it goes back to
    $stm = $DBH->prepare("SELECT name FROM imas_assessments WHERE id=? AND courseid=?");
    $stm->execute(array(Sanitize::onlyInt($aid), $cid));
    echo "&gt; <a href=\"$imasroot/course/isolateassessgrade.php?cid=$cid&aid=$aid\">"
      .Sanitize::encodeStringForDisplay(sprintf(_('Results for %s'), $stm->fetchColumn(0)))."</a> &gt; ";
  } else if ($from=="gisolate") {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">"._('Gradebook')."</a> ";
    echo "&gt; <a href=\"$imasroot/course/isolateassessbygroup.php?cid=$cid&aid=$aid\">"._('Results by group')."</a> &gt; ";
  } else if ($from=='stugrp') {
    echo "<a href=\"$imasroot/course/managestugrps.php?cid=$cid&aid=$aid\">"._('Student Groups')."</a> &gt; ";
  } else if ($from=='gbtesting') {
    echo "<a href=\"$imasroot/course/gb-testing.php?stu=0&cid=$cid\">"._('Diagnostic Gradebook')."</a> &gt; ";
  } else {
    echo "<a href=\"$imasroot/course/gradebook.php?stu=0&cid=$cid\">".($ownWork ? _('Grades') : _('Gradebook'))."</a> &gt; ";
  }
  echo '<span id="stem-crumb"', ($ownWork ? '' : ' class="pii-full-name"'), '>', $pagetitle, '</span>';
  echo '</div>';
}
?>
<noscript>
  <strong>We're sorry but <?php echo $installname; ?> doesn't work properly without JavaScript enabled. Please enable it to continue.</strong>
</noscript>
<div id="app"<?= $ownWork ? ' data-own="1"' : '' ?>></div>

<?php
$isOldChrome = false;

if (preg_match('/Chrome\/(\d+)/', $_SERVER['HTTP_USER_AGENT'] ?? '', $matches)) {
    $chromeVersion = (int)$matches[1];
    $isOldChrome = $chromeVersion < 105;
}
if ($isOldChrome) {
  echo '<script defer="defer" src="'.$staticroot.'/assess2/vue/js/gbviewassess-legacy.js?v=BUpyidsQ"></script>';
} else {
?>
<script defer="defer" type="module" src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess.js?v=DYsWEl7A"></script>
<script defer="defer" nomodule src="<?php echo $staticroot;?>/assess2/vue/js/gbviewassess-legacy.js?v=BUpyidsQ"></script>
<?php
}
$placeinfooter = '<div id="ehdd" class="ehdd" style="display:none;">
  <span id="ehddtext"></span>
  <span onclick="showeh(curehdd);" style="cursor:pointer;">'._('[more..]').'</span>
</div>
<div id="eh" class="eh"></div>';
require_once '../footer.php';
