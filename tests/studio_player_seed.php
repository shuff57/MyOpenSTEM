<?php
// Read on stdin by stemstudio_player.py only inside its newly initialized instance.
if (PHP_SAPI !== 'cli' || getenv('STEM_STUDIO_DISPOSABLE_TEST') !== '1' ||
    !preg_match('#^http://127\.0\.0\.1:[0-9]+$#', (string)getenv('IMATHAS_URL')) ||
    !is_file('/opt/imathas/bootstrap.php')) exit(2);
chdir('/var/www/html');
require 'config.php';
if ($DBH->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql' ||
    !str_starts_with($DBH->getAttribute(PDO::ATTR_CONNECTION_STATUS),'db via') ||
    $DBH->query('SELECT DATABASE()')->fetchColumn()!=='imathas' ||
    $DBH->query('SELECT COUNT(*) FROM imas_courses')->fetchColumn()!=0) exit(3);
$DBH->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
function seedRow(string $sql, array $values): int {
    global $DBH;
    $DBH->prepare($sql)->execute($values);
    return (int)$DBH->lastInsertId();
}
$DBH->beginTransaction();
foreach (['teacher'=>40,'student'=>10] as $role=>$rights) {
    $name='studio'.bin2hex(random_bytes(6));
    $password=bin2hex(random_bytes(16)).'9Aa!';
    $id=seedRow("INSERT INTO imas_users (SID,password,rights,FirstName,LastName,email,hideonpostswidget,jsondata,mfa)
        VALUES (?,?,?,'Synthetic','Fixture','','','{}','')", [$name,password_hash($password,PASSWORD_DEFAULT),$rights]);
    $users[$role]=[$name,$password,$id];
}
$cid=seedRow("INSERT INTO imas_courses (name,ownerid,enrollkey,itemorder,outcomes,ancestors,ltisecret,jsondata,available,UIver,enddate)
    VALUES ('Studio practice',?,'','a:0:{}','','','','{}',0,2,?)", [$users['teacher'][2],time()+86400]);
seedRow('INSERT INTO imas_teachers (courseid,userid) VALUES (?,?)', [$cid,$users['teacher'][2]]);
seedRow("INSERT INTO imas_students (courseid,userid,gbcomment,gbinstrcomment,custominfo) VALUES (?,?,'','','')",
    [$cid,$users['student'][2]]);
$aid=seedRow("INSERT INTO imas_assessments (courseid,name,summary,intro,displaymethod,deffeedback,itemorder,password,ltisecret,
    endmsg,viddata,ancestors,extrefs,reqscorejson,drilljson,ver,submitby,startdate,enddate,reviewdate,avail,
    showscores,showans,defregens,defregenpenalty,defpoints,defattempts,defpenalty,showtips,eqnhelper,showhints)
    VALUES (?,'Studio practice','','','skip','','','','','','','','','','',2,'by_question',?,?,?,1,
    'during','after_lastattempt',1,0,1,3,0,2,2,3)", [$cid,time()-3600,time()+3600,time()+86400]);
$DBH->commit();
echo json_encode(compact('users','cid','aid'), JSON_THROW_ON_ERROR);
