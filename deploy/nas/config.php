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
$CFG['acct']['passwordreqs'] = 'At least 12 characters. A few words together works well.';
$CFG['GEN']['domainlevel'] = 0;
// teachers can make new accounts for their own students by name (course/addstudents.php).
// Leave allowinstraddstus off: it also lets a teacher enroll any existing account and then reset its password.
$CFG['GEN']['stem_add_students_by_name'] = true;
$CFG['GEN']['filepresecret'] = getenv('IMATHAS_FILE_PRESECRET');
$CFG['GEN']['filesigsecret'] = [getenv('IMATHAS_FILE_SIGSECRET')];
// signs the embed pages' saved state and solution links; without it the app falls back to a fixed, public value
$CFG['GEN']['embedsecret'] = hash_hmac('sha256', 'embed', (string)getenv('IMATHAS_FILE_SIGSECRET'));
$CFG['GEN']['instructor_request_reviewer_id'] = (int) getenv('IMATHAS_INSTRUCTOR_REVIEWER_ID');
$CFG['GEN']['instructor_request_mail_url'] = getenv('IMATHAS_INSTRUCTOR_MAIL_URL') ?: '';
$CFG['GEN']['instructor_request_mail_token'] = getenv('IMATHAS_INSTRUCTOR_MAIL_TOKEN') ?: '';
$CFG['GEN']['stem_ai_url'] = getenv('IMATHAS_AI_OLLAMA_URL') ?: '';
$CFG['GEN']['stem_ai_model'] = getenv('IMATHAS_AI_MODEL') ?: '';
$CFG['GEN']['stem_ai_grading_model'] = getenv('IMATHAS_AI_GRADING_MODEL') ?: '';
$CFG['GEN']['stem_ai_response_text'] = getenv('IMATHAS_AI_ALLOW_RESPONSE_TEXT') === '1';
$CFG['GEN']['stem_ai_admin_id'] = (int)getenv('IMATHAS_AI_ADMIN_ID');
if (is_file('/run/secrets/worksheet_inference_key') && filesize('/run/secrets/worksheet_inference_key')>0) {
    $CFG['GEN']['stem_worksheet_gateway']=getenv('IMATHAS_WORKSHEET_GATEWAY')==='1';
    $CFG['GEN']['stem_worksheet_vision']=getenv('IMATHAS_WORKSHEET_VISION')?:'gpt-6.1-terra';
    $CFG['GEN']['stem_worksheet_terra_primary']=getenv('IMATHAS_WORKSHEET_TERRA_PRIMARY')!=='0';
    $CFG['GEN']['stem_worksheet_parallel']=getenv('IMATHAS_WORKSHEET_PARALLEL')!=='0';
    $CFG['GEN']['stem_worksheet_sonnet']=getenv('IMATHAS_WORKSHEET_SONNET')==='1';
    $CFG['GEN']['stem_worksheet_cheaper_key_file']='/run/secrets/worksheet_inference_key';
}
$CFG['GEN']['stem_ai_claude_key_file'] = '/run/secrets/claude_api_key';
$CFG['GEN']['stem_ai_openai_key_file'] = '/run/secrets/openai_api_key';
$CFG['GEN']['stem_redraw_cache_dir'] = '/var/www/html/privfilestore/worksheet-redraws';
$CFG['GEN']['stem_import_usage_dir'] = '/var/www/html/privfilestore/worksheet-usage';
$CFG['LEFTHANDDEV'] = [
    'client_id' => getenv('IMATHAS_LHD_CLIENT_ID'),
    'client_secret' => getenv('IMATHAS_LHD_CLIENT_SECRET'),
    'student_signup' => true,
    'access_requests' => true,
    'teacher_signup_key' => getenv('IMATHAS_LHD_TEACHER_SIGNUP_KEY') ?: '',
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
