<?php

function sendPersonalInboxMessage(PDO $db, int $recipient, string $subject, string $message, int $sender = 0): void {
    $statement = $db->prepare(
        'INSERT INTO imas_msgs (courseid,title,message,msgto,msgfrom,senddate,deleted) VALUES (0,?,?,?,?,?,?)'
    );
    if (!$statement->execute([$subject, $message, $recipient, $sender, time(), $sender === 0 ? 1 : 0])) {
        throw new RuntimeException('Unable to save inbox message');
    }
}
