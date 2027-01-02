<?php

//IMathAS:  Alt main page
//(c) 2010 David Lippman

/*** master includes ***/
require_once "./init.php";
require_once "./includes/instructorrequests.php";
$canReviewEducatorRequests = canReviewInstructorRequests($userid ?? 0, $myrights ?? 0, $myspecialrights ?? 0);
$lhdAccess = LeftHandDevAuth::accessRequestsEnabled($CFG) && LeftHandDevAuth::userIsLinked($DBH, (int)($userid ?? 0));
$joinCoursePath = $lhdAccess ? 'requeststudent.php' : 'forms.php?action=enroll';
$now = time();

if (isset($_GET['unsetbackupdb']) && $myrights == 100) {
	unset($_SESSION['usebackupserver']);
	header('Location: ' . $imasroot . '/index.php');
	exit;
}

//0: classes you're teaching
//1: classes you're tutoring
//2: classes you're taking
//10: messages widget
//11: forum posts widget

//pagelayout:  array of arrays.  pagelayout[0] = fullwidth header, [1] = left bar 25%, [2] = rigth bar 75%
//[3]: 0 for newmsg note next to courses, 1 for newpost note next to courses
$stm = $DBH->prepare("SELECT homelayout,hideonpostswidget,jsondata,email FROM imas_users WHERE id=:id");
$stm->execute(array(':id'=>$userid));
list($homelayout,$hideonpostswidget,$jsondata,$myemail) = $stm->fetch(PDO::FETCH_NUM);
$jsondata = json_decode($jsondata, true);
$courseListOrder = isset($jsondata['courseListOrder'])?$jsondata['courseListOrder']:null;

if ($hideonpostswidget!='') {
	$hideonpostswidget = explode(',',$hideonpostswidget);
} else {
	$hideonpostswidget = array();
}

$pagelayout = explode('|',$homelayout);
foreach($pagelayout as $k=>$v) {
	if ($v=='') {
		$pagelayout[$k] = array();
	} else {
		$pagelayout[$k] = explode(',',$v);
	}
}
//$pagelayout = array(array(),array(0,1,2),array(10,11),array());

$shownewmsgnote = in_array(0,$pagelayout[3]);
$shownewpostnote = in_array(1,$pagelayout[3]);

$showmessagesgadget = (in_array(10,$pagelayout[1]) || in_array(10,$pagelayout[0]) || in_array(10,$pagelayout[2]));
$showpostsgadget = (in_array(11,$pagelayout[1]) || in_array(11,$pagelayout[0]) || in_array(11,$pagelayout[2]));

$twocolumn = (count($pagelayout[1])>0 && count($pagelayout[2])>0);

$placeinhead = '
  <style type="text/css">
   div.pagetitle h2 {
  	margin-top: 0px;
   }
   div.sysnotice {
   	border: 1px solid #faa;
   	background-color: #fff3f3;
   	padding: 5px;
   	margin-bottom: 5px;
   	clear: both;
   }
   #homefullwidth { clear: both;}
  </style>';
$stemHomeContrast = in_array($coursetheme ?? '', ['highcontrast.css', 'highcontrast_dark.css'], true);
if (!$stemHomeContrast) {
    $placeinhead .= "<link rel=\"stylesheet\" href=\"$staticroot/myopenstem-home.css?v=010204\">\n";
}
$placeinhead .= "<link rel=\"stylesheet\" href=\"$staticroot/onboarding/tour.css?v=4\">\n";
$placeinhead .= "<script defer src=\"$staticroot/javascript/onboarding.js?v=4\"></script>\n";
$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/tablesorter.js?v=20261230\"></script>\n";
if ($showpostsgadget) {
	$placeinhead .= "<script type=\"text/javascript\" src=\"$staticroot/javascript/forumthreadcache.js?v=122926\"></script>\n";
}
if ($myrights>15) {
	$placeinhead .= '<script type="text/javascript">$(function() {
  var html = \'<div class="coursedd dropdown"><a role="button" tabindex=0 class="dropdown-toggle stem-button stem-course-options" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">'.stemMoreDots(_('More for').' STEMNAME').'</a>\';
  html += \'<ul role="menu" class="dropdown-menu dropdown-menu-right">\';
  // the dots say in words which class they are for
  function named(menu, el) { return $(menu).find(".sr-only").text(function(n, words) { return words.replace("STEMNAME", function() { return $(el).find(".stem-class-name").first().text(); }); }).end(); }
  $(".courselist-teach li[data-cid]:not(.coursegroup)").css("clear","both").each(function (i,el) {
  	var cid = $(el).attr("data-cid");
  	var places = \' <li><a href="course/listusers.php?cid=\'+cid+\'">'._('Students').'</a></li> <li><a href="course/gradebook.php?cid=\'+cid+\'">'._('Gradebook').'</a></li>\';
  	if ($(el).attr("data-isowner")=="true" && '.($myrights>39?'true':'false').') {
  		var thishtml = html + places + \' <li><a href="admin/forms.php?from=home&action=modify&id=\'+cid+\'">'._('Settings').'</a></li>\';
  		thishtml += \' <li><a href="#" onclick="hidefromcourselist(this,\'+cid+\',\\\'teach\\\');return false;">'._('Hide from class list').'</a></li>\';
  		thishtml += \' <li><a href="admin/addremoveteachers.php?from=home&id=\'+cid+\'">'._('Add/remove teachers').'</a></li>\';
  		thishtml += \' <li><a href="admin/transfercourse.php?from=home&id=\'+cid+\'">'._('Transfer ownership').'</a></li>\';
  		thishtml += \' <li><a href="admin/teacherauditlog.php?from=home&cid=\'+cid+\'">'._('What teachers changed').'</a></li>\';	
		thishtml += \' <li><a href="admin/forms.php?from=home&action=addcourse&ctc=\'+cid+\'">'._('Copy class').'</a></li>\';	
  		thishtml += \' <li><a href="admin/forms.php?from=home&action=delete&id=\'+cid+\'">'._('Delete').'</a></li>\';
  		thishtml += \'</ul></div>\';
  		$(el).append(named(thishtml, el));
  	} else if ($(el).attr("data-isowner")!="true") {
  		var thishtml = html + places + \' <li><a href="#" onclick="hidefromcourselist(this,\'+cid+\',\\\'teach\\\');return false;">'._('Hide from class list').'</a></li>\';
  		thishtml += \' <li><a href="#" onclick="removeSelfAsCoteacher(this,\'+cid+\');return false;">'._('Remove yourself as a co-teacher').'</a></li>\';
  		thishtml += \'</ul></div>\';
  		$(el).append(named(thishtml, el));
  	}
  });
  $(".dropdown-toggle").dropdown();
  });
  function dismisssysnotice(t,el) {
  	var noticediv = $(el).closest(".sysnotice");
  	$.ajax({
  		url: imasroot+"/admin/dismisssysnotice.php?n="+t
  	}).done(function(msg) {
  		if (msg=="OK") {
  			noticediv.slideUp();
  		}
  	});
  }
  </script>';
}
$nologo = true;


//check for new posts - do for each type if there are courses
$newpostscnt = array();
$postcheckcids = array();
$postcheckstucids = array();
$page_coursenames = array(0=>_('None'));
$page_newpostlist = array();

$newmsgcnt = array();
if ($showmessagesgadget) {
	$page_newmessagelist = array();
	$query = "SELECT imas_msgs.id,imas_msgs.msgfrom,imas_msgs.title,imas_msgs.senddate,imas_users.LastName,imas_users.FirstName,imas_msgs.courseid ";
	$query .= "FROM imas_msgs LEFT JOIN imas_users ON imas_users.id=imas_msgs.msgfrom WHERE ";
	$query .= "imas_msgs.msgto=:msgto AND imas_msgs.viewed=0 AND deleted<2 ";
	$query .= "ORDER BY senddate DESC ";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':msgto'=>$userid));
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		if (!isset($newmsgcnt[$line['courseid']])) {
			$newmsgcnt[$line['courseid']] = 1;
		} else {
			$newmsgcnt[$line['courseid']]++;
		}
		$page_newmessagelist[] = $line;
	}
} else {
	//check for new messages
	$stm = $DBH->prepare("SELECT courseid,COUNT(id) FROM imas_msgs WHERE msgto=:msgto AND viewed=0 AND deleted<2 GROUP BY courseid");
	$stm->execute(array(':msgto'=>$userid));
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$newmsgcnt[$row[0]] = Sanitize::onlyInt($row[1]);
	}
}

$page_studentCourseData = array();

// check to see if the user is enrolled as a student
$query = "SELECT imas_courses.name,imas_courses.id,imas_courses.startdate,imas_courses.enddate,imas_students.hidefromcourselist,imas_students.locked,";
$query .= "IF(UNIX_TIMESTAMP()<imas_courses.startdate OR UNIX_TIMESTAMP()>imas_courses.enddate,0,1) as active ";
$query .= "FROM imas_students,imas_courses ";
$query .= "WHERE imas_students.courseid=imas_courses.id AND imas_students.userid=:userid ";
$query .= "AND (imas_courses.available=0 OR imas_courses.available=2) ORDER BY active DESC,imas_courses.name";
$stm = $DBH->prepare($query);
$stm->execute(array(':userid'=>$userid));
$stuhashiddencourses = false;
if ($stm->rowCount()==0) {
	$noclass = true;
} else {
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		if ($line['hidefromcourselist']==1) {
			$stuhashiddencourses = true;
		} else {
			$noclass = false;
			if (!empty($courseListOrder) && isset($courseListOrder['take'])) {
				$page_studentCourseData[$line['id']] = $line;
			} else {
				$page_studentCourseData[] = $line;
			}
			$page_coursenames[$line['id']] = $line['name'];
			if (!in_array($line['id'],$hideonpostswidget)) {
				$postcheckstucids[] = $line['id'];
			}
		}
	}
}

$page_teacherCourseData = array();
if ($myrights>10) {
	// check to see if the user is enrolled as a teacher
	$query = "SELECT imas_courses.name,imas_courses.id,imas_courses.available,imas_courses.startdate,imas_courses.enddate,imas_courses.cleanupdate,imas_courses.lockaid,imas_courses.ownerid,imas_teachers.hidefromcourselist,";
	$query .= "IF(UNIX_TIMESTAMP()<imas_courses.startdate OR UNIX_TIMESTAMP()>imas_courses.enddate,0,1) as active ";
	$query .= "FROM imas_teachers,imas_courses ";
	$query .= "WHERE imas_teachers.courseid=imas_courses.id AND imas_teachers.userid=:userid ";
    $query .= "AND (imas_courses.available=0 OR imas_courses.available=1";
    if ($myrights > 20) {
        $query .= " OR (imas_courses.available=4 AND imas_courses.ownerid=:ownerid)";
    }
    $query .= ") ORDER BY active DESC,imas_courses.name";
    $stm = $DBH->prepare($query);
    if ($myrights > 20) {
        $stm->execute(array(':userid'=>$userid, ':ownerid'=>$userid));
    } else {
        $stm->execute(array(':userid'=>$userid));
    }
	$teachhashiddencourses = false;
	if ($stm->rowCount()==0) {
		$noclass = true;
	} else {
		while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
			if ($line['hidefromcourselist']==1 || $line['available'] == 4) {
                $teachhashiddencourses = true;
			} else {
				$noclass = false;
				if (!empty($courseListOrder) && isset($courseListOrder['teach'])) {
					$page_teacherCourseData[$line['id']] = $line;
				} else {
					$page_teacherCourseData[] = $line;
				}

				$page_coursenames[$line['id']] = $line['name'];
				if (!in_array($line['id'],$hideonpostswidget)) {
					$postcheckcids[] = $line['id'];
				}
			}
		}
	}
}

$page_tutorCourseData = array();
// check to see if the user is enrolled as a tutor
$query = "SELECT imas_courses.name,imas_courses.id,imas_courses.available,imas_courses.startdate,imas_courses.enddate,imas_courses.lockaid,imas_tutors.hidefromcourselist,";
$query .= "IF(UNIX_TIMESTAMP()<imas_courses.startdate OR UNIX_TIMESTAMP()>imas_courses.enddate,0,1) as active ";
$query .= "FROM imas_tutors,imas_courses ";
$query .= "WHERE imas_tutors.courseid=imas_courses.id AND imas_tutors.userid=:userid ";
$query .= "AND (imas_courses.available=0 OR imas_courses.available=1) ORDER BY active DESC,imas_courses.name";
$stm = $DBH->prepare($query);
$stm->execute(array(':userid'=>$userid));
$tutorhashiddencourses = false;
if ($stm->rowCount()==0) {
	$noclass = true;
} else {
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		if ($line['hidefromcourselist']==1) {
			$tutorhashiddencourses = true;
		} else {
			$noclass = false;
			if (!empty($courseListOrder) && isset($courseListOrder['tutor'])) {
				$page_tutorCourseData[$line['id']] = $line;
			} else {
				$page_tutorCourseData[] = $line;
			}
			$page_coursenames[$line['id']] = $line['name'];
			if (!in_array($line['id'],$hideonpostswidget)) {
				$postcheckstucids[] = $line['id'];
			}
		}
	}
}

//get new posts
//check for new posts in courses being taught.
//TODO:  changed since wasn't being hit before. Check it works right.
//  is the cost of calling this more correct version more than the benefit of
//  getting notified of group posts correctly?
$postcidlist = implode(',',$postcheckcids);
$postthreads = array();
if ($showpostsgadget && count($postcheckcids)>0) {
	$query = "SELECT imas_forums.name,imas_forums.id,imas_forum_threads.id as threadid,imas_forum_threads.lastposttime,imas_forums.courseid FROM imas_forum_threads ";
	$query .= "JOIN imas_forums ON imas_forum_threads.forumid=imas_forums.id ";
	$query .= "AND imas_forums.courseid IN ($postcidlist) ";  //is int's from DB - safe
	$query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
	$query .= "WHERE (imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) AND imas_forum_threads.lastposttime<:now ";
	$query .= "AND imas_forum_threads.lastposttime>:old ORDER BY imas_forum_threads.lastposttime DESC";

	$stm = $DBH->prepare($query);
	$stm->execute(array(':userid'=>$userid, ':now'=>$now, ':old'=>$now - 365*24*60*60));
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		if (!isset($newpostcnt[$line['courseid']])) {
			$newpostcnt[$line['courseid']] = 1;
		} else {
			$newpostcnt[$line['courseid']]++;
		}
		if ($newpostcnt[$line['courseid']]<10) {
			$page_newpostlist[] = $line;
			$postthreads[] = $line['threadid'];
		}
	}
} else if (count($postcheckcids)>0) {
	$now = time();
	$query = "SELECT imas_forums.courseid, COUNT(imas_forum_threads.id) FROM imas_forum_threads ";
	$query .= "JOIN imas_forums ON imas_forum_threads.forumid=imas_forums.id ";
	$query .= "AND imas_forums.courseid IN ($postcidlist) ";    //is int's from DB - safe
	$query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
	$query .= "WHERE (imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) AND imas_forum_threads.lastposttime<:now ";
	$query .= "AND imas_forum_threads.lastposttime>:old GROUP BY imas_forums.courseid";
	$stm2 = $DBH->prepare($query);
	$stm2->execute(array(':userid'=>$userid, ':now'=>$now, ':old'=>$now - 365*24*60*60));
	while ($row = $stm2->fetch(PDO::FETCH_NUM)) {
		$newpostcnt[$row[0]] = $row[1];
	}
}
//check for new posts in courses being taken
$poststucidlist = implode(',',$postcheckstucids);
if ($showpostsgadget && count($postcheckstucids)>0) {
	$now = time();
	$query = "SELECT imas_forums.name,imas_forums.id,imas_forum_threads.id as threadid,imas_forum_threads.lastposttime,imas_forums.courseid FROM imas_forum_threads ";
	$query .= "JOIN imas_forums ON imas_forum_threads.forumid=imas_forums.id ";
	$query .= "AND (imas_forums.avail=2 OR (imas_forums.avail=1 AND imas_forums.startdate<$now && imas_forums.enddate>$now)) ";
	$query .= "AND imas_forums.courseid IN ($poststucidlist) "; //is int's from DB - safe
	$query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
	$query .= "WHERE (imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) ";
	$query .= "AND imas_forum_threads.lastposttime<:now AND imas_forum_threads.lastposttime>:old ";
	$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:useridB)) ";
	$query .= "ORDER BY imas_forum_threads.lastposttime DESC";
	$stm = $DBH->prepare($query);
	$stm->execute(array(':userid'=>$userid, ':useridB'=>$userid, ':now'=>$now, ':old'=>$now - 365*24*60*60));
	while ($line = $stm->fetch(PDO::FETCH_ASSOC)) {
		if (!isset($newpostcnt[$line['courseid']])) {
			$newpostcnt[$line['courseid']] = 1;
		} else {
			$newpostcnt[$line['courseid']]++;
		}
		if ($newpostcnt[$line['courseid']]<10) {
			$page_newpostlist[] = $line;
			$postthreads[] = $line['threadid'];
		}
	}
} else if (count($postcheckstucids)>0) {
	$now = time();
	$query = "SELECT imas_forums.courseid, COUNT(imas_forum_threads.id) FROM imas_forum_threads ";
	$query .= "JOIN imas_forums ON imas_forum_threads.forumid=imas_forums.id ";
	$query .= "AND (imas_forums.avail=2 OR (imas_forums.avail=1 AND imas_forums.startdate<$now && imas_forums.enddate>$now)) ";
	$query .= "AND imas_forums.courseid IN ($poststucidlist) "; //int's from DB - safe
	$query .= "LEFT JOIN imas_forum_views as mfv ON mfv.threadid=imas_forum_threads.id AND mfv.userid=:userid ";
	$query .= "WHERE (imas_forum_threads.lastposttime>mfv.lastview OR (mfv.lastview IS NULL)) ";
	$query .= "AND imas_forum_threads.lastposttime<:now AND imas_forum_threads.lastposttime>:old ";
	$query .= "AND (imas_forum_threads.stugroupid=0 OR imas_forum_threads.stugroupid IN (SELECT stugroupid FROM imas_stugroupmembers WHERE userid=:useridB)) ";
	$query .= "GROUP BY imas_forums.courseid";
	$stm2 = $DBH->prepare($query);
	$stm2->execute(array(':userid'=>$userid, ':useridB'=>$userid, ':now'=>$now, ':old'=>$now - 365*24*60*60));
	while ($row = $stm2->fetch(PDO::FETCH_NUM)) {
		$newpostcnt[$row[0]] = $row[1];
	}
}

if ($showmessagesgadget) {
	$topullcoursenames = array_values(array_diff(array_keys($newmsgcnt), array_keys($page_coursenames)));
	if (count($topullcoursenames)>0) {
		$ph = Sanitize::generateQueryPlaceholders($topullcoursenames);
		$stm = $DBH->prepare("SELECT id,name FROM imas_courses WHERE id IN ($ph)");
		$stm->execute($topullcoursenames);
		while ($row = $stm->fetch(PDO::FETCH_NUM)) {
			$page_coursenames[$row[0]] = $row[1];
		}
	}
}

if ($myrights==100) {
	$brokencnt = array();
	$stm = $DBH->query("SELECT userights,COUNT(id) FROM imas_questionset WHERE broken=1 AND deleted=0 GROUP BY userights");
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$brokencnt[$row[0]] = $row[1];
	}
}
if (!empty($CFG['logquestionerrors']) && $myrights >= 20) {
    $stm = $DBH->prepare('SELECT count(DISTINCT qsetid) FROM imas_questionerrorlog WHERE ownerid=?');
    $stm->execute([$userid]);
    $qerrcnt = $stm->fetchColumn(0);
}
/*** done pulling stuff.  Time to display something ***/
// a teacher who takes no class finds "Join class" in the Menu, not an empty card
$hidTakeList = !isset($CFG['GEN']['homelinkbox']) && $myrights > 10 && count($page_studentCourseData) == 0 && !$stuhashiddencourses
	&& count($page_teacherCourseData) > 0 && substr($username, 0, 4) !== 'lti-';
$canJoin = $myrights > 5 && substr($username, 0, 4) !== 'lti-';
// anyone in a class already finds "Join class" in the Menu too
$joinInMenu = !isset($CFG['GEN']['homelinkbox']) && $canJoin && ($hidTakeList || count($page_studentCourseData) > 0);
// a student in no class has one thing to do, so the two boxes for it are right here
$stemJoinHere = $canJoin && !$lhdAccess && $myrights <= 10 && count($page_studentCourseData) == 0 && !$stuhashiddencourses;
// then that is the page's title too, unless a list of classes they tutor shares the page
$stemJoinTitled = $stemJoinHere && count($page_tutorCourseData) === 0;
// one list of classes needs no heading of its own: the page is named after it
$stemTeachOnly = $hidTakeList && count($page_tutorCourseData) === 0 && !$tutorhashiddencourses && !isset($CFG['GEN']['hometitle']);
$stemTakeTitle = $myrights <= 10 && count($page_tutorCourseData) === 0 ? _('My classes') : _('Classes you’re taking');
$pendingEducator = false;
if ((int)$myrights === 5) {
	$stmt = $DBH->prepare('SELECT rights FROM imas_users WHERE id=?');
	$stmt->execute([$userid]);
	$pendingEducator = (int)$stmt->fetchColumn() === 12;
}
$homeSteps = [];
if ($pendingEducator) {
	$homeSteps[] = [
		'title' => _('Check your teacher request'),
		'body' => _('Open Messages to check for a decision. Once your access is approved, your teaching classes will appear here.'),
		'action' => [_('Open Messages'), 'msgs/msglist.php?cid=0'],
	];
} else if ($myrights > 10) {
	if (count($page_teacherCourseData) > 0) {
		$homeSteps[] = [
			'title' => _('Open your teaching class'),
			'body' => _('Choose a class on this page. Open Class tour there to see how to add an assignment or find work to grade.'),
		];
		if (count($page_teacherCourseData) === 1) {
			$courseId = (int) reset($page_teacherCourseData)['id'];
			$homeSteps[0]['action'] = [_('Open class'), "course/course.php?cid=$courseId"];
		}
	} else if (!empty($teachhashiddencourses)) {
		$homeSteps[] = [
			'title' => _('Find a hidden class'),
			'body' => _('Choose View hidden classes to find or restore a class you teach.'),
			'action' => [_('View hidden classes'), 'admin/unhidefromcourselist.php?type=teach'],
		];
	} else if ($myrights > 39) {
		$homeSteps[] = [
			'title' => _('Set up your first class'),
			'body' => _('Choose Add class to create a class. Your class will appear on this page.'),
			'action' => [_('Add class'), 'admin/addcourse.php'],
		];
	} else {
		$homeSteps[] = [
			'title' => _('Find your teaching class'),
			'body' => _('Ask your class organizer to add you as a teacher. Your class will appear on this page.'),
		];
	}
}
if (!$pendingEducator && ($myrights <= 10 || count($page_studentCourseData) > 0)) {
	if (count($page_studentCourseData) > 0) {
		$homeSteps[] = [
			'title' => _('Find your class'),
			'body' => sprintf(_('Choose your class under %s. If it starts later, check the start date beside the name. Open Class tour inside the class to find assignments and grades.'), $stemTakeTitle),
		];
		if (count($page_studentCourseData) === 1) {
			$course = reset($page_studentCourseData);
			if (empty($course['locked']) && time() > $course['startdate']) {
				$courseId = (int)$course['id'];
				$homeSteps[array_key_last($homeSteps)]['action'] = [_('Open class'), "course/course.php?cid=$courseId"];
			}
		}
	} else if ($stuhashiddencourses) {
		$homeSteps[] = [
			'title' => _('Find a hidden class'),
			'body' => _('Choose View hidden classes to find or restore a class you’re taking.'),
			'action' => [_('View hidden classes'), 'admin/unhidefromcourselist.php?type=take'],
		];
	} else if ($stemJoinHere) {
		// the page itself is that step
	} else if ($canJoin) {
		$homeSteps[] = [
			'title' => _('Join your class'),
			'body' => _('Use the link from your teacher, or choose Join class and enter the class ID and class key they gave you.'),
			'action' => [_('Join class'), $joinCoursePath],
			'media' => 'student-join-course',
		];
	} else if (str_starts_with($username, 'lti-')) {
		$homeSteps[] = ['title' => _('Find your class'), 'body' => _('Open your class from your school’s learning site.')];
	}
}
// The account and site links, shown in the header's Menu (or on the page, where the header has no Menu).
require_once __DIR__ . '/includes/issuereports.php';
require_once __DIR__ . '/includes/stemstudio.php';
$msgtotal = array_sum($newmsgcnt);
$homeTools = [['msgs/msglist.php?cid=0', _('Messages')]];
if (stemIssuesAvailable($installname, (int)$myrights)) {
	$homeTools[] = ['issues.php', _('Issues')];
}
if ($joinInMenu) {
	$homeTools[] = [$joinCoursePath, _('Join class')];
}
if ($lhdAccess && $myrights <= 19) {
	$homeTools[] = ['requestteacher.php', _('Teacher access request')];
}
if (!isset($CFG['GEN']['hidedefindexmenu']) && $myrights>5) {
	$homeTools[] = ['forms.php?action=chguserinfo', _('Account settings')];
	$homeTools[] = ['forms.php?action=chgpwd', _('Change password')];
}
if ($myrights > 9) {
	$homeTools[] = ['help.php?section=usingimas', _('Help')];
}
if ($homeSteps) {
	$homeTools[] = ['#getting-started', _('Getting started')];
}
if ($myrights >=75) {
	$homeTools[] = ['admin/admin2.php', _('Admin Page')];
} else if (($myspecialrights&4)==4) {
	$homeTools[] = ['admin/listdiag.php', _('Diagnostics')];
} else if (!empty($userHasAdminMFA)) {
	$homeTools[] = ['admin/forms.php?action=entermfa', _('Enable Admin Features')];
}
if (stemStudioCanManageModels($userid ?? 0, $myrights ?? 0)) {
	$homeTools[] = ['admin/stemmodels.php', _('AI model settings')];
}
if ($canReviewEducatorRequests) {
	$homeTools[] = ['admin/approvepending2.php?from=home', _('Teacher requests')];
}
if ((($myspecialrights&32)==32) || $myrights == 100) {
	$homeTools[] = ['admin/userreports.php', _('User Reports')];
}
if (!isset($CFG['GEN']['hidedefindexmenu'])) {
	$homeTools[] = ['actions.php?action=logout', _('Sign out')];
}
if (!isset($CFG['GEN']['homelinkbox'])) {
	$stemMenuItems = $homeTools;
	$stemUnread = $msgtotal;
}
$stemBrandShell = true;
//one "To do" list across the classes this person takes, due next first
$stemTodoClasses = [];
$stemTodo = [];
$stemMissed = [];
$stemHomeDays = 14;
$stemComments = [];
$stemProgressIn = []; // class => how far this student is in it
foreach ($page_studentCourseData as $course) {
	if (empty($course['locked']) && $course['active'] == 1) {
		$stemTodoClasses[$course['id']] = $course['name'];
	}
}
if ($stemTodoClasses) {
	require_once __DIR__ . '/includes/stemstatus.php';
	foreach (array_keys($stemTodoClasses) as $todoCid) {
		$stemProgressIn[$todoCid] = [];
		$stemTodo = array_merge($stemTodo, stemOpenWork($todoCid, $userid, false, $stemMissed, $stemComments, $stemHomeDays, $stemProgressIn[$todoCid]));
	}
}
//with one class to go to, its tabs are in the bar above, as they are inside it
if ($myrights <= 10 && count($page_studentCourseData) === 1 && count($page_tutorCourseData) === 0 && count($stemTodoClasses) === 1) {
	$stm = $DBH->prepare('SELECT id,name,msgset,toolset FROM imas_courses WHERE id=?');
	$stm->execute([array_key_first($stemTodoClasses)]);
	$stemHomeClass = $stm->fetch(PDO::FETCH_ASSOC);
}
require_once "header.php";
echo '<div class="stem-home' . ($myrights <= 10 ? ' stem-home-student' : '') . '">';
$leftHandDevMessage = $_SESSION['lefthanddev_message'] ?? '';
if ($leftHandDevMessage === 'linked') {
    echo '<p role="status">' . _('Your LeftHandDev account is connected.') . '</p>';
} else if ($leftHandDevMessage === 'link_error') {
    echo '<p class="noticetext" role="alert">' . _('This LeftHandDev identity or MyOpenSTEM account is already connected. Review your sign-in options in Account settings.') . '</p>';
}
unset($_SESSION['lefthanddev_message']);
echo '<div class="stem-home-top">';
if ($stemHeaderBrand === null && !isset($CFG['GEN']['homelinkbox'])) {
	echo '<nav id="homelinkbox" aria-label="'._('Account and site tools').'"><ul class="stem-home-tools">';
	if ($msgtotal>0) {
		echo '<li><a href="msgs/newmsglist.php?cid=0" class="noticetext">', sprintf(_('%d unread messages'), Sanitize::onlyFloat($msgtotal)), '</a></li>';
	}
	foreach ($homeTools as [$href, $label]) {
		echo '<li><a href="', Sanitize::encodeStringForDisplay($href), '">', $label, '</a></li>';
	}
	echo '</ul></nav>';
}

$stemTeachOnly = $stemTeachOnly && $stemHeaderBrand !== null;
echo '<div class="pagetitle stem-title-row" id="headerhome" role="banner">';
$homeLogo = isset($CFG['GEN']['hometitle']) ? null : myOpenStemLogo($installname, $imasroot, 260, $coursetheme ?? '');
if ($homeLogo !== null && $stemHeaderBrand === null) {
	echo $homeLogo;
}
$stemTodoTitled = !isset($CFG['GEN']['hometitle']) && $myrights <= 10 && $stemTodoClasses && $stemHeaderBrand !== null; // the name is in the Menu
$stemJoinTitled = $stemJoinTitled && !isset($CFG['GEN']['hometitle']) && $stemHeaderBrand !== null;
echo '<h1 id="stem-home-title">';
if (isset($CFG['GEN']['hometitle'])) {
	echo $CFG['GEN']['hometitle'];
} else if ($stemTodoTitled) {
	echo _('To do');
} else if ($stemJoinTitled) {
	echo _('Join your class');
} else if ($myrights > 10 && $stemHeaderBrand !== null) {
	echo _('My classes');
} else if ($homeLogo !== null) {
	printf(_('Welcome, %s'), '<span class="pii-full-name">' . Sanitize::encodeStringForDisplay($userfullname) . '</span>');
} else {
	echo _('Welcome to'), " $installname, ";
    printf('<span class="pii-full-name">%s</span>', Sanitize::encodeStringForDisplay($userfullname));
}
echo '</h1>';
if ($stemTodoTitled) {
	$missingSummary = stemMissingSummary($stemMissed, $stemHomeDays);
	echo '<p class="stem-home-count"><span class="stem-state">', stemTodoCount($stemTodo, time()), '</span>';
	if ($missingSummary !== '') {
		echo ' <span class="stem-missing-total">', $missingSummary, '</span>';
	}
	echo '</p>';
}
echo $stemTeachOnly && $myrights > 39 ? '<div class="stem-title-actions"><a class="abutton" href="admin/addcourse.php">' . _('Add class') . '</a></div>' : '', '</div></div>';
require_once __DIR__ . '/includes/onboarding.php';
if (isset($_SESSION['emulateuseroriginaluser'])) {
	echo '<form method="post" action="util/utils.php"><p>Currenting emulating this user. ';
	echo '<button type="submit" class="linkbutton" name="unemulateuser" value="1">Stop emulating user</button></p></form>';
}

if ($myrights==100 && count($brokencnt)>0) {
	echo '<div><span class="noticetext">'.Sanitize::onlyFloat(array_sum($brokencnt)).'</span> questions, '.(array_sum($brokencnt)-$brokencnt[0]).' public, reported broken systemwide</div>';
}
if (!empty($CFG['logquestionerrors']) && $myrights>=20 && $qerrcnt>0) {
    echo '<div><span class="noticetext">'.Sanitize::onlyInt($qerrcnt).'</span> ' . _('of your questions have logged errors') . '. <a target="_blank" href="util/questionerrors.php">' . _('View errors') . '</a></div>';
}
if ($myrights<75 && ($myspecialrights&(16+32))!=0) {
	echo '<div>';
	if (($myspecialrights&(16+32))!=0) {
		echo '<a href="admin/forms.php?from=home&action=newadmin">'._('Add New User').'</a> ';
	}
	echo '</div>';
}
if ($canReviewEducatorRequests) {
	$stm = $DBH->query('SELECT ir.status, COUNT(ir.userid) FROM imas_instr_acct_reqs ir
		JOIN imas_users iu ON iu.id=ir.userid WHERE ' . pendingInstructorRequestCondition() . ' GROUP BY ir.status ORDER BY ir.status');
	$newreqs = array();
	while ($row = $stm->fetch(PDO::FETCH_NUM)) {
		$newreqs[$row[0]] = $row[1];
	}
	if (count($newreqs)>0) {
		echo '<div> There are <span class=noticetext>'.(isset($newreqs[0])?$newreqs[0]:0).'</span> new account requests';
		unset($newreqs[0]); // don't count below
        if (count($newreqs)>0) {
			echo ' and <span class=noticetext>'.array_sum($newreqs).'</span> pending requests';
		}
		echo '. <a href="admin/approvepending2.php?from=home">'._('Approve pending teacher accounts').'</a>';
	}
}
if ($myrights == 100 && !empty($_SESSION['usebackupserver'])) {
	echo '<div class="sysnotice"><b>Using backup database:</b> ';
	echo Sanitize::encodeStringForDisplay($_SESSION['usebackupserver']) . '. ';
	echo '<a href="index.php?unsetbackupdb=1">Switch back to the normal database</a></div>';
}
if (isset($tzname) && isset($_SESSION['logintzname']) && $tzname!=$_SESSION['logintzname']) {
	echo '<div class="sysnotice">'.sprintf(_('Notice: You have requested that times be displayed based on the <b>%s</b> time zone, and your computer is reporting you are currently in a different time zone. Be aware that times will display based on the %s timezone as requested, not your local time'),$tzname,$tzname).'</div>';
}
if (substr($myemail,0,7)==='BOUNCED') {
	echo '<div class="sysnotice">';
	echo _('We have been unable to send emails to the address you have listed. Please update the email address in your profile.').' ';
	echo '<a href="forms.php?action=chguserinfo">'._('Edit Now').'</a>.';
	echo '</div>';
}

if ($stemTodoClasses) {
	$stemNamed = count($stemTodoClasses) > 1 ? $stemTodoClasses : [];
	echo stemTodoList($stemTodo, '', $stemNamed, $stemMissed, $stemTodoTitled ? 'stem-home-title' : ''), stemCommentList($stemComments, '', $stemNamed);
}

for ($i=0; $i<3; $i++) {
	if ($i==0) {
		echo '<div id="homefullwidth">';
	}
	if ($twocolumn) {
		if ($i==1) {
			echo '<div id="leftcolumn">';
		} else if ($i==2) {
			echo '<div id="rightcolumn">';
		}
	}
	for ($j=0; $j<count($pagelayout[$i]); $j++) {
		switch ($pagelayout[$i][$j]) {
			case 0:
				if ($myrights>10) {
					printCourses($page_teacherCourseData,_('Classes you’re teaching'),'teach',$teachhashiddencourses);
				}
				break;
			case 1:
				printCourses($page_tutorCourseData,_('Classes you’re tutoring'),'tutor',$tutorhashiddencourses);
				break;
			case 2:
				if (!$hidTakeList) {
					printCourses($page_studentCourseData,$stemTakeTitle,'take',$stuhashiddencourses);
				}
				break;
			case 10:
				printMessagesGadget();
				break;
			case 11:
				printPostsGadget();
				break;
		}
	}
	if ($i==2 || $twocolumn) {
		echo '</div>';
	}
}

if ($homeSteps) {
	stemOnboarding(_('Getting started'), _('Welcome to MyOpenSTEM'), $homeSteps, $staticroot, isset($CFG['GEN']['homelinkbox']) ? '' : 'getting-started');
}

echo '</div>';
require_once 'footer.php';

function printCourses($data,$title,$type=null,$hashiddencourses=false) {
	global $myrights, $shownewmsgnote, $shownewpostnote, $imasroot, $userid, $username, $courseListOrder, $myspecialrights;
	global $joinCoursePath, $canJoin, $joinInMenu, $stemJoinHere, $stemTeachOnly;
	if ($type === 'take' && $stemJoinHere) {
		stemPrintJoinCard();
		return;
	}
	if (count($data)==0 && $type=='tutor' && !$hashiddencourses) {return;}

	echo '<div role="navigation" aria-label="'.$title.'">';
	if ($type !== 'teach' || !$stemTeachOnly) {
		echo '<div class="block stem-course-list-heading"><h2>'.$title.'</h2>';
		if ($type === 'teach' && $myrights > 39) {
			echo '<a class="abutton" href="admin/addcourse.php">', _('Add class'), '</a>';
		} else if ($type === 'take' && $canJoin && !$joinInMenu) {
			echo '<a class="abutton" href="', Sanitize::encodeStringForDisplay($joinCoursePath), '">', _('Join class'), '</a>';
		}
		echo '</div>';
	}
	echo '<div class="blockitems"><ul class="courselist courselist-'.$type.'">';
	if (!empty($courseListOrder) && isset($courseListOrder[$type])) {
		$printed = array();
		printCourseOrder($courseListOrder[$type], $data, $type, $printed);
		$notlisted = array_diff(array_keys($data), $printed);
		foreach ($notlisted as $i) {
			if (isset($data[$i])) {
				printCourseLine($data[$i], $type);
			}
		}
	} else {
		for ($i=0; $i<count($data); $i++) {
			printCourseLine($data[$i], $type);
		}
	}
	if ($type=='teach' && $myrights>39 && count($data)==0) {
		echo '<li>', _('Add a class to start creating assignments.'), '</li>';
	} else if ($type=='teach' && $myrights<13 && $myrights>10 && count($data)==0) {
		echo '<li>', _('Your teacher account is pending review. Check Messages for a decision.'), '</li>';
	} else if ($type === 'take' && count($data) === 0) {
		echo '<li>', $canJoin && $myrights <= 10
			? _('Use the class ID or class link from your teacher to join a class.')
			: _('You are not enrolled in any student classes.');
		echo '</li>';
	}
	echo '</ul>';

	if ($type=='teach') {
		$hasCleanup = false;
		foreach ($data as $v) {
			if ($v['cleanupdate']>1) {
				$hasCleanup = true;
				break;
			}
		}
		if ($hasCleanup) {
			echo '<p class="small info"><span class="warn">**</span> ';
			echo _('class is scheduled for cleanup').'</p>';
		}
	}
    echo '<div class="stem-course-links">';
    if (count($data)>1) {
        echo '<a href="admin/modcourseorder.php?type='.$type.'">',_('Change Class Order'),'</a> ';
    }
    //echo '</div><div class="center">';
    echo '<span id="unhidelink'.$type.'" '.($hashiddencourses?'':'style="display:none"').'><a href="admin/unhidefromcourselist.php?type='.$type.'">',_('View hidden classes'),'</a></span> ';
    if ($type=='teach') {
		// one class has its own Students tab, and a teacher with no linked LMS account has nothing to manage
		if (count($data)>1 || (count($data)>0 && $hashiddencourses)) { // the search covers hidden classes too
        	echo '<a href="admin/forms.php?action=findstudent&from=home">',_('Find Student'),'</a> ';
		}
		global $DBH;
		$stm = $DBH->prepare('SELECT 1 FROM imas_ltiusers WHERE userid=?
			UNION SELECT 1 FROM imas_lti_courses AS c JOIN imas_teachers AS t ON t.courseid=c.courseid WHERE t.userid=? LIMIT 1');
		$stm->execute(array($userid, $userid));
		if ($myrights>=75 || $stm->fetchColumn()) {
			echo '<a href="admin/userlti.php">',_('LTI Connections'),'</a> ';
		}
    }
    echo '</div>';
    if ($type=='teach' && ($myrights>=75 || ($myspecialrights&4)==4)) {
        echo '<div class="center"><a class="abutton" href="admin/admin2.php">', _('Admin Page'), '</a></div>';
    }

    echo '</div>';
    echo '</div>';
}

/** Joining, for a student in no class yet: the form of forms.php?action=enroll, which it posts like */
function stemPrintJoinCard() {
	global $DBH, $stemJoinTitled;
	require_once __DIR__ . '/includes/joinlink.php';
	echo '<section class="stem-join-here" aria-labelledby="', $stemJoinTitled ? 'stem-home-title">' : 'join-here"><h2 id="join-here">' . _('Join your class') . '</h2>';
	echo '<div class="enrollment-card">';
	echo '<form method="post" action="actions.php?action=enroll"><input type="hidden" name="courseselect" value="0">';
	echo stemJoinFields(), '</form>';
	if ($DBH->query('SELECT 1 FROM imas_courses WHERE istemplate>0 AND (istemplate&4)=4 AND available<4 LIMIT 1')->fetchColumn()) {
		echo '<p><a href="forms.php?action=enroll">', _('Choose a self-study class instead'), '</a></p>';
	}
	echo '</div></section>';
}

function printCourseOrder($order, $data, $type, &$printed) {
	foreach ($order as $item) {
		if (is_array($item)) {
			echo '<li class="coursegroup"><b>'.Sanitize::encodeStringForDisplay($item['name']).'</b>';
			echo '<ul class="courselist">';
			printCourseOrder($item['courses'], $data, $type, $printed);
			echo '</ul></li>';
		} else if (isset($data[$item])) {
			printCourseLine($data[$item], $type);
			$printed[] = $item;
		}
	}
}

function printCourseLine($data, $type=null) {
	global $stemHomeContrast;
	global $shownewmsgnote, $shownewpostnote, $userid;
	global $myrights, $newmsgcnt, $newpostcnt;
	$now = time();

	echo '<li';
	if ($type=='teach' && $myrights>19) {
		echo ' data-isowner="'.($data['ownerid']==$userid?'true':'false').'"';
		echo ' data-cid="'.$data['id'].'"';
	}
	echo '>';
	if ($type!='take' || $now>$data['startdate']) {
		echo '<a class="stem-class-open" href="course/course.php?folder=0&cid='.$data['id'].'">';
		echo '<span class="stem-class-name">', Sanitize::encodeStringForDisplay($data['name']), '</span>';
		if ($type === 'teach') {
			echo ' <span class="stem-open-cue" aria-hidden="true">', $stemHomeContrast ? '(' . _('Open') . ')' : _('Open'), '</span>';
		}
		echo '</a>';
	} else {
		echo Sanitize::encodeStringForDisplay($data['name']);
	}
	if ($type=='teach' && $data['cleanupdate']>1) {
		echo ' <span style="color:orange;" title="'._('class is scheduled for cleanup').'">**</span>';
	}
	if (isset($data['available']) && (($data['available']&1)==1)) {
		echo ' <em style="color:green;" class=small>', _('Unavailable'), '</em>';
	}
	if (isset($data['startdate']) && $now<$data['startdate']) {
		echo ' <em style="color:green;" class=small>';
		echo _('Starts ').stemDay($data['startdate']);
		echo '</em>';
	} else if (isset($data['enddate']) && $now>$data['enddate']) {
		echo ' <em style="color:green;" class=small>';
		echo _('Ended ').stemDay($data['enddate']);
		echo '</em>';
	}

	if ($type=='teach') {
		stemPrintClassStatus($data, $now);
	} else if (!empty($GLOBALS['stemProgressIn'][$data['id']])) {
		echo stemProgressWords($GLOBALS['stemProgressIn'][$data['id']]);
	}
	if (isset($data['lockaid']) && $data['lockaid']>0) {
		echo ' <em style="color:green;">', _('Lockdown'), '</em>';
	}
	if ($shownewmsgnote && isset($newmsgcnt[$data['id']]) && $newmsgcnt[$data['id']]>0) {
        if ($type == 'take' && $data['locked'] > 0) {
		    echo ' <a class="noticetext" href="msgs/msglist.php?page=-1&cid=0&filtercid='.$data['id'].'">', sprintf(_('Messages (%d)'), $newmsgcnt[$data['id']]), '</a>';
        } else {
		    echo ' <a class="noticetext" href="msgs/msglist.php?page=-1&cid='.$data['id'].'">', sprintf(_('Messages (%d)'), $newmsgcnt[$data['id']]), '</a>';
        }
	}
	if ($shownewpostnote && isset($newpostcnt[$data['id']]) && $newpostcnt[$data['id']]>0) {
		printf(' <a class="noticetext" href="forums/newthreads.php?from=home&cid=%d">%s</a>',$data['id'],
			_('Posts ('.Sanitize::onlyInt($newpostcnt[$data['id']]).')'));
		// echo ' <a class="noticetext" href="forums/newthreads.php?from=home&cid='.Sanitize::encodeUrlParam($data['id']).'">', sprintf(_('Posts (%d)'), $newpostcnt[$data['id']]), '</a>';
	}
	// a student in one running class has nothing to tidy away
	$onlyClass = $type === 'take' && $myrights <= 10 && count($GLOBALS['page_studentCourseData']) === 1 &&
		(!isset($data['enddate']) || $now <= $data['enddate']);
	if ($type != 'teach' ? !$onlyClass : (($data['ownerid']==$userid && $myrights<40) || $myrights<20)) {
		$hide = '<button type="button" class="stem-hide-class%s" onclick="hidefromcourselist(this,'.$data['id'].',\''.$type.'\');">'._('Hide from class list').'</button>';
		echo '<details class="delx stem-delx stem-menu-button noborder stem-class-options"><summary>'.stemMoreDots(sprintf(_('More for %s'), $data['name'])).'</summary>';
		if ($type == 'teach') { // the teachers the menu made at the top of this file leaves out
			echo '<div class="stem-tool-panel"><ul><li><a href="course/listusers.php?cid='.$data['id'].'">'._('Students').'</a></li><li><a href="course/gradebook.php?cid='.$data['id'].'">'._('Gradebook').'</a></li><li>'
				.sprintf($hide, ' linkbutton').'</li></ul></div>';
		} else {
			echo sprintf($hide, '');
		}
		echo '</details>';
	}
	echo '</li>';

}

// what is waiting in a class, under its name on the teacher's home page
function stemPrintClassStatus($data, $now) {
	global $CFG;
	static $checked = 0;
	static $askedForStudents = false; // the first class that is not ready has had its steps
	static $filled = false; // the page has its one filled button
	// a few queries per class, so only for the classes a teacher is likely to be running now
	if ($checked >= 12 || (isset($data['enddate']) && $now > $data['enddate']) ||
		(isset($data['startdate']) && $now < $data['startdate'])) {
		return;
	}
	$checked++;
	require_once __DIR__ . '/includes/stemprogress.php';
	$cid = Sanitize::onlyInt($data['id']);
	$roster = stemRoster($cid);
	$steps = empty($CFG['GEN']['stem_add_students_by_name']) ? []
		: stemSetupSteps($cid, count($roster), 'addassessment2.php?cid='.$cid.'&block=0&tb=t');
	$left = array_filter($steps, function ($step) { return !$step['done']; });
	$ungraded = stemWaiting($cid); // decoded once, used for every count
	$waiting = stemWaitingList($cid, $ungraded);
	$parts = [];
	if ($waiting) {
		$parts[] = stemGradeButton($waiting, $cid, '', $filled ? 'abutton' : 'abutton primary');
		$filled = true;
	}
	$help = count(stemNeedsHelp($cid, $ungraded));
	if ($help > 0) {
		$parts[] = '<a class="abutton" href="course/course.php?folder=0&cid='.$cid.'#need-help">'.stemHelpCount($help).'</a>';
	}
	if ($left) {
		echo '<p class="stem-class-now">'.sprintf(_('Set up this class: %1$d of %2$d done'), count($steps) - count($left), count($steps)).'</p>'
			.stemSetupBar(count($steps) - count($left), count($steps));
		if ($askedForStudents) { // one list of steps on the page, on the first class that is not ready
			$next = reset($left);
			$parts[] = '<a class="abutton" href="course/'.Sanitize::encodeStringForDisplay($next['url']).'">'.$next['button'].'</a>';
		} else {
			echo stemSetupRows($steps, 'course/', $filled ? '' : ' primary');
			$askedForStudents = $filled = true;
		}
	} else {
		stemPrintClassWork($cid, $now, $roster, $ungraded);
	}
	if ($parts) {
		echo '<div class="stem-class-status">'.implode(' ', $parts).'</div>';
	}
}

// "Next due: Slope and intercept quiz · Fri, Dec 25 · 4 of 8 finished"
function stemPrintClassWork($cid, $now, $roster, $ungraded) {
	$work = stemClassWork($cid, $now);
	$said = [];
	if ($work['due'] !== null) {
		$aid = $work['due']['id'];
		$groups = stemGroups($cid, [$aid], $roster, $ungraded)[$aid];
		$said[] = sprintf(_('Next due: %s'), $work['due']['name']);
		$said[] = stemDate($work['due']['enddate']);
		if (stemGroupSize($groups) > 0) {
			$said[] = stemFinishedWords($groups);
		}
	} else if ($work['opens'] !== null) {
		$said[] = sprintf(_('Opens next: %s'), $work['opens']['name']);
		$said[] = stemDate($work['opens']['startdate']);
	} else {
		$said[] = _('Nothing due next');
	}
	if ($work['drafts'] > 0) {
		$said[] = sprintf(_('%d not assigned yet'), $work['drafts']);
	}
	echo '<p class="stem-class-now">'.stemBits($said).'</p>';
}

function printMessagesGadget() {
	global $page_newmessagelist, $page_coursenames;
	echo '<div role="complementary" aria-label="'._('New messages').'">';
	echo '<div class="block"><h2>', _('New messages'), '</h2></div>';
	echo '<div class="blockitems">';
	if (count($page_newmessagelist)==0) {
		echo '<p>', _('No new messages'), '</p>';
		echo '</div></div>';
		return;
	}
	echo '<table class="gb narrowcards" id="newmsglist"><thead><tr><th class="cardtitle">', _('Message'), '</th><th>', _('From'), '</th><th>', _('Class'), '</th><th>' ,_('Sent'), '</th></tr></thead>';
	echo '<tbody>';
	foreach ($page_newmessagelist as $line) {
		echo '<tr>';
		if (trim($line['title'])=='') {
			$line['title'] = '['._('No Subject').']';
		}
		$n = 0;
		while (strpos($line['title'],'Re: ')===0) {
			$line['title'] = substr($line['title'],4);
			$n++;
		}
		if ($n==1) {
			$line['title'] = 'Re: '.Sanitize::encodeStringForDisplay($line['title']);
		} else if ($n>1) {
			$line['title'] = "Re<sup>$n</sup>: ".Sanitize::encodeStringForDisplay($line['title']);
		}
		echo "<td><a href=\"msgs/viewmsg.php?cid={$line['courseid']}&type=new&msgid={$line['id']}\">";
		echo $line['title'];
		echo '</a></td>';
		if ($line['LastName']==null) {
			if ($line['msgfrom']==0) {
				$line['fullname'] = _("[System Message]");
			} else {
				$line['fullname'] = _("[Deleted]");
			}
		} else {
			$line['fullname'] = $line['FirstName'] . ' ' . $line['LastName'];
		}
		echo '<td data-sort="'.Sanitize::encodeStringForDisplay($line['LastName'] ?? $line['fullname']).'"><span class="pii-full-name">'.Sanitize::encodeStringForDisplay($line['fullname']).'</span></td>';
		echo '<td>'.Sanitize::encodeStringForDisplay($page_coursenames[$line['courseid']] ?? '').'</td>';
		echo '<td data-sort="'.Sanitize::onlyInt($line['senddate']).'">'.stemDate($line['senddate']).'</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
	echo '<script type="text/javascript">initSortTable("newmsglist",Array("S","S","S","D"),false);</script>';
	echo '</div>';
	echo '</div>';

}
function printPostsGadget() {
	global $DBH,$page_newpostlist, $page_coursenames, $postthreads,$imasroot,$staticroot;
	echo '<div role="complementary" aria-label="'._('New forum posts').'">';
	echo '<div class="block">';
	//echo "<span class=\"floatright\"><a href=\"#\" onclick=\"GB_show('Forum Widget Settings','$imasroot/forms.php?action=forumwidgetsettings&greybox=true',800,'auto')\" title=\"Forum Widget Settings\"><img style=\"vertical-align:top\" src=\"$imasroot/img/gears.svg\"/></a></span>";
	echo "<span class=\"floatright\"><a href=\"forms.php?action=forumwidgetsettings\"><img style=\"vertical-align:top\" src=\"$staticroot/img/gears.svg\" alt=\"Settings\"/></a></span>";

	echo '<h2>', _('New forum posts'), '</h2></div>';
	echo '<div class="blockitems">';
	if (count($page_newpostlist)==0) {
		echo '<p>', _('No new posts'), '</p>';
		echo '</div></div>';
		return;
	}
	$threadlist = implode(',', array_map('intval', $postthreads));
	$threaddata = array();
	$query = "SELECT imas_forum_posts.*,imas_users.LastName,imas_users.FirstName FROM imas_forum_posts,imas_users ";
	$query .= "WHERE imas_forum_posts.userid=imas_users.id AND imas_forum_posts.id IN ($threadlist)";  //int vals from DB - safe
	$stm = $DBH->query($query);
	while ($tline = $stm->fetch(PDO::FETCH_ASSOC)) {
		$threaddata[$tline['id']] = $tline;
	}

	echo '<table class="gb narrowcards" id="newpostlist"><thead><tr><th class="cardtitle">', _('Thread'), '</th><th>', _('Started By'), '</th><th>', _('Class'), '</th><th>', _('Last Post'), '</th></tr></thead>';
	echo '<tbody>';
	foreach ($page_newpostlist as $line) {
		if (!isset($threaddata[$line['threadid']])) { 
			// might happen if user was deleted?
			continue; 
		}
		echo '<tr>';
		$subject = $threaddata[$line['threadid']]['subject'];
		if (trim($subject)=='') {
			$subject = '['._('No Subject').']';
		}
		$n = 0;
		while (strpos($subject,'Re: ')===0) {
			$subject = substr($subject,4);
			$n++;
		}
		if ($n==1) {
			$subject = 'Re: '.Sanitize::encodeStringForDisplay($subject);
		} else if ($n>1) {
			$subject = "Re<sup>$n</sup>: ".Sanitize::encodeStringForDisplay($subject);
		}
		echo "<td><a class=\"threadlink\" href=\"forums/posts.php?type=allnew&cid={$line['courseid']}&forum={$line['id']}&thread={$line['threadid']}&page=1\">";
		echo $subject;
		echo '</a></td>';
		if ($threaddata[$line['threadid']]['isanon']==1) {
			echo '<td>', _('Anonymous'), '</td>';
		} else {
			echo '<td><span class="pii-full-name">'.Sanitize::encodeStringForDisplay(stemFirstLast($threaddata[$line['threadid']]['LastName'].', '.$threaddata[$line['threadid']]['FirstName'])).'</span></td>';
		}
		echo '<td>'.Sanitize::encodeStringForDisplay($page_coursenames[$line['courseid']]).'</td>';
		echo '<td data-sort="'.Sanitize::onlyInt($line['lastposttime']).'">'.stemDate($line['lastposttime']).'</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
	echo '<script type="text/javascript">initSortTable("newpostlist",Array("S","S","S","D"),false);</script>';
	echo '<script>ForumThreadCache.seedFromPage({type: "allnew", tagfilter: "", numpages: 1});</script>';

	echo '</div>';
	echo '</div>';
}
