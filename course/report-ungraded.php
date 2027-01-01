<?php

require_once "../init.php";

if (!isset($teacherid)) {
  echo "Not for you";
  exit;
}

if (isset($_POST['cat'])) {
    $cat = intval($_POST['cat']);
    $feature = Sanitize::simpleString($_POST['feature']);
    $avail = intval($_POST['avail']);
    //zero: score=0 and lastchange > 0
    //nofb: status&8 = 0
    //mg: need to decode scoreddata, look for questions with raw = -2 with 
    //    no override and no feedback 
    $qarr = [$cid];
    $query = 'SELECT ia.id,ia.name,istu.userid,iar.score,iar.lastchange,iar.status,iar.status2,iu.FirstName,iu.LastName,ia.submitby,ia.scoresingb';
    if ($feature == 'mg' || $feature == 'work' || $feature == 'qwork') {
        $query .= ',iar.scoreddata';
    }
    $query .= ' FROM imas_assessments AS ia 
        JOIN imas_assessment_records AS iar ON iar.assessmentid=ia.id
        JOIN imas_users AS iu ON iar.userid=iu.id
        JOIN imas_students AS istu ON iar.userid=istu.userid AND ia.courseid=istu.courseid
        WHERE ia.courseid=? AND (ia.submitby="by_question" OR iar.status&64=64)';
    if ($_POST['cat'] !== "all") {
        $query .= ' AND ia.gbcategory=?';
        $qarr[] = $cat;
    }
    if ($avail == 0) {
        $query .= ' AND ia.enddate < ?';
        $qarr[] = time();
    }
    $query .= ' ORDER BY ia.name,iu.LastName';
    $stm = $DBH->prepare($query);
    $stm->execute($qarr);
    $foundlist = [];
    function addtolist($d, $addtxt = '') {
        global $cid, $foundlist;
        $out = '<li><a href="../assess2/gbviewassess.php?cid='.$cid.'&amp;aid='.$d['id'].'&amp;uid='.$d['userid'].'&amp;from=waiting" target="_blank" rel="noopener">';
        $out .= Sanitize::encodeStringForDisplay(sprintf(_('%s for %s'), $d['name'], $d['FirstName'] . ' ' . $d['LastName']));
        $out .= '</a> '.Sanitize::encodeStringForDisplay($addtxt).'</li>';
        $foundlist[] = $out;
    }
    while ($row = $stm->fetch(PDO::FETCH_ASSOC)) {
        if ($feature == 'zero') {
            if ($row['score'] == 0 && $row['lastchange'] > 0) {
                addtolist($row);
            }
        } else if ($feature == 'nofb') {
            if (($row['status']&8) == 0 && $row['lastchange'] > 0) {
                addtolist($row);
            }
        } else if ($feature == 'work' && ($row['status']&8) == 8) {
            // has feedback somewhere, so doesn't meet the "no feedback" condition
            continue;
        } else if ($feature == 'manual') {
            if ($row['scoresingb'] == 'manual' && ($row['status2']&1)==0) {
                addtolist($row);
            }
        } else {
            if ($row['lastchange'] > 0) {
                
                $data = json_decode(Sanitize::gzexpand($row['scoreddata']), true);
                if ($data !== null) {
                    // which versions to consider?
                    // for now: all versions of full assessment, latest question version
                    // last try only
                    $addtxt = '';
                    // work: looking for any work field with no feedback
                    // qwork: looking for a work field with no question-level feedback
                    foreach ($data['assess_versions'] as $an=>$aver) {
                        foreach ($aver['questions'] as $qn=>$q) {
                            $lastver = count($q['question_versions']) - 1;
                            $qver = $q['question_versions'][$lastver];
                            if ($feature == 'work') {
                                if (!empty($qver['work'])) {
                                    // found some work, we already know no feedback, so report it out
                                    addtolist($row);
                                    continue 3; // continue to next row
                                }
                            } else if ($feature == 'qwork') {
                                if (!empty($qver['work']) && empty($qver['feedback'])) {
                                    if ($row['submitby'] == 'by_assessment') {
                                        $addtxt .= sprintf(_('(Question %d of Attempt %d)'), $qn+1, $an+1);
                                    } else {
                                        $addtxt .= sprintf(_('(Question %d)'), $qn+1, $an+1);
                                    }
                                }
                            } else if ($feature == 'mg') {
                                if (!isset($qver['tries'])) { continue; }
                                foreach ($qver['tries'] as $pn=>$part) {
                                    $lasttry = count($part) - 1;
                                    if (($part[$lasttry]['raw'] ?? 0) == -2 && 
                                        !isset($qver['scoreoverride'][$pn]) &&
                                        empty($qver['feedback'])
                                    ) {
                                        if ($row['submitby'] == 'by_assessment') {
                                            $addtxt .= sprintf(_('(Question %d of Attempt %d)'), $qn+1, $an+1);
                                        } else {
                                            $addtxt .= sprintf(_('(Question %d)'), $qn+1, $an+1);
                                        }
                                    }
                                }
                            }
                        }
                    }
                    if ($addtxt !== '') {
                        addtolist($row, $addtxt);
                    }
                }
            }
        }
    }
    echo implode('', $foundlist);
    exit;
}

$stm = $DBH->prepare('SELECT id,name FROM imas_gbcats WHERE courseid=? ORDER BY name');
$stm->execute([$cid]);
$gbcats = $stm->fetchAll(PDO::FETCH_KEY_PAIR);

require_once "../includes/stemprogress.php";

$pagetitle = _('Grade work');

$curBreadcrumb = $breadcrumbbase;
$curBreadcrumb .= "<a href=\"course.php?cid=$cid\">".Sanitize::encodeStringForDisplay($coursename)."</a> ";
$curBreadcrumb .= "&gt; <a href=\"gradebook.php?cid=$cid\">" . _('Gradebook') . "</a> ";


require_once "../header.php";
?>
<script>
    $(function () {
        const form = document.getElementById('grade-search');
        const searchButton = form.querySelector('button[type=submit]');
        const results = document.getElementById('grade-search-results');
        const resultsStatus = document.getElementById('grade-search-status');
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            searchButton.disabled = true;
            results.replaceChildren();
            results.setAttribute('aria-busy', 'true');
            resultsStatus.textContent = <?= json_encode(_('Looking…'), JSON_HEX_TAG) ?>;
            $.post(window.location.href, $(form).serialize(), function (data) {
                if (data.trim() === '') {
                    resultsStatus.textContent = <?= json_encode(_('No work like that.'), JSON_HEX_TAG) ?>;
                    return;
                }
                results.innerHTML = '<ul>' + data + '</ul>';
                resultsStatus.textContent = <?= json_encode(_('The work is listed below.'), JSON_HEX_TAG) ?>;
            }, 'html').fail(function () {
                resultsStatus.textContent = <?= json_encode(_('The search did not go through. Check your connection, then try again.'), JSON_HEX_TAG) ?>;
            }).always(function () {
                searchButton.disabled = false;
                results.setAttribute('aria-busy', 'false');
            });
        });
    });
</script>
<?php
echo '<div class="breadcrumb">'. $curBreadcrumb . '&gt; '.$pagetitle.'</div>';
echo '<div class="pagetitle"><h1>'.$pagetitle.'</h1></div>';

$waiting = stemWaitingList($cid);
// Carry the round size when a teacher chooses another student partway through grading.
$roundSize = filter_input(INPUT_GET, 'of', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
echo stemWaitingHtml($waiting, $cid, $roundSize);

echo '<details class="stem-grade-more"><summary>'._('Change a score already given').'</summary>';
echo '<p>' . _('In the gradebook, choose a student, then open their assignment.') . '</p>';
if ($waiting) { // An empty queue already offers Back to Gradebook just above.
    echo '<a class="abutton" href="gradebook.php?cid=' . intval($cid) . '">' . _('Open gradebook') . '</a>';
}
echo '<h2>' . _('Or search for work') . '</h2>';
echo '<form id="grade-search" class="stem-grade-search" method="post">';
echo '<div class="stem-gradebook-filters">';
echo '<label>'._('Category');
echo ' <select name="cat">';
echo ' <option value="all" selected>' . _('All categories') . '</option>';
echo ' <option value="0">' . _('Default') . '</option>';
foreach ($gbcats as $id=>$cat) {
    echo '<option value="'.intval($id).'">'.Sanitize::encodeStringForDisplay($cat).'</option>';
}
echo '</select></label><label>' . _('Dates');
echo ' <select name="avail">';
echo ' <option value="0">' . _('Past due') . '</option>';
echo ' <option value="1" selected>' . _('All dates') . '</option>';
echo '</select></label></div>';
echo '<fieldset><legend>'._('Find work with').'</legend>';
echo '<label><input type="radio" name="feature" value="mg" checked> ' . _('A question to grade') . '</label>';
echo '<label><input type="radio" name="feature" value="zero"> ' . _('A score of 0') . '</label>';
echo '<label><input type="radio" name="feature" value="nofb"> ' . _('No comment from you') . '</label>';
echo '<label><input type="radio" name="feature" value="work"> ' . _('Work shown, and no comment on the assignment') . '</label>';
echo '<label><input type="radio" name="feature" value="qwork"> ' . _('Work shown, and no comment on that question') . '</label>';
echo '<label><input type="radio" name="feature" value="manual"> ' . _('A score students cannot see yet') . '</label>';
echo '</fieldset>';
echo '<button class="primary" type="submit">'._('Find work').'</button></form>';
echo '<div id="grade-search-status" role="status"></div>';
echo '<div id="grade-search-results"></div>';
echo '</details>';

require_once '../footer.php';
