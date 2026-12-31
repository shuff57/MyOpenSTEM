<?php
// A link may only be signed with a real password hash, never an empty or placeholder password.
// Run: php tests/calendar_feed_key.php
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__ . '/../includes/JWT.php';

$DBH = new class {
    public $password;
    public $args;
    public function prepare($sql) { return $this; }
    public function execute($args) { $this->args = $args; return true; }
    public function fetchColumn($column) { return $this->password; }
};

function opens($payload, $password, $signWith) {
    $GLOBALS['DBH']->password = $password;
    try {
        JWT::decode(JWT::encode($payload, $signWith));
        return true;
    } catch (Exception $e) {
        return false;
    }
}

$hash = password_hash('a-real-password', PASSWORD_DEFAULT);
$failed = 0;
foreach ([['uid' => 1], ['auth' => 'someone', 'uid' => 1]] as $payload) {
    foreach ([['', '', false], ['pass', 'pass', false], [false, '', false], [$hash, $hash, true]] as [$stored, $key, $want]) {
        if (opens($payload, $stored, $key) !== $want) {
            echo 'FAIL ', implode('+', array_keys($payload)), ' stored=', var_export($stored, true), "\n";
            $failed++;
        }
    }
}
// Plain text that happens to be long, as an anonymised account stores, is not a calendar key
$plain = 'anon_0123456789012345678901234567';
if (opens(['uid' => 1], $plain, $plain)) {
    echo "FAIL long plain-text password\n";
    $failed++;
}
// The key is looked up for the same whole-number account the feed shows
opens(['uid' => 5.9], $hash, $hash);
if ($DBH->args[':uid'] !== 5) {
    echo "FAIL signer lookup uses a different account number\n";
    $failed++;
}
echo $failed ? "$failed failed\n" : "all signing-key checks passed\n";
exit($failed ? 1 : 0);
