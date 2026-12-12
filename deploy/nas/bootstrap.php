<?php

$password = trim(stream_get_contents(STDIN));
if (strlen($password) < 12) {
    fwrite(STDERR, "Provide the initial admin password on stdin (12 characters minimum).\n");
    exit(1);
}

chdir('/var/www/html');
$_SERVER['HTTP_HOST'] = parse_url(getenv('IMATHAS_URL'), PHP_URL_HOST);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_POST = [
    'username' => 'pilotadmin',
    'password' => $password,
    'firstname' => 'Pilot',
    'lastname' => 'Administrator',
    'email' => 'imathas@example.invalid',
];

require 'setupdb.php';
