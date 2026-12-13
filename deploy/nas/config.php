<?php

$installname = 'MyOpenSTEM';
$imasroot = '';
$GLOBALS['basesiteurl'] = rtrim(getenv('IMATHAS_URL'), '/');
$loginprompt = 'Username';
$longloginprompt = 'Use letters, numbers, underscores, or hyphens.';
$loginformat = '/^[\w-]+$/';
$emailconfirmation = false;
$sendfrom = 'imathas@example.invalid';
$mathimgurl = '/cgi-bin/mimetex.cgi';
$colorshift = true;
$smallheaderlogo = $installname;
$allownongrouplibs = false;
$allowcourseimport = true;
$allowmacroinstall = false;
$enablebasiclti = false;

$CFG['MySQL_ver'] = 8.4;
$CFG['acct']['passwordMinlength'] = 12;
$CFG['GEN']['domainlevel'] = 0;
$CFG['GEN']['filepresecret'] = getenv('IMATHAS_FILE_PRESECRET');
$CFG['GEN']['filesigsecret'] = [getenv('IMATHAS_FILE_SIGSECRET')];
$CFG['LEFTHANDDEV'] = [
    'client_id' => getenv('IMATHAS_LHD_CLIENT_ID'),
    'client_secret' => getenv('IMATHAS_LHD_CLIENT_SECRET'),
    'student_signup' => true,
];

ini_set('display_errors', '0');
$DBH = new PDO(
    'mysql:host=db;dbname=imathas;charset=utf8mb4',
    'imathas',
    getenv('IMATHAS_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_WARNING]
);
$DBH->exec("SET SESSION sql_mode=''");
$GLOBALS['DBH'] = $DBH;
