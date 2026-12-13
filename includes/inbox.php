<?php

function sendPersonalInboxMessage(PDO $db, int $recipient, string $subject, string $message, int $sender = 0, int $courseId = 0): void {
    $statement = $db->prepare(
        'INSERT INTO imas_msgs (courseid,title,message,msgto,msgfrom,senddate,deleted) VALUES (?,?,?,?,?,?,?)'
    );
    if (!$statement->execute([$courseId, $subject, $message, $recipient, $sender, time(), $sender === 0 ? 1 : 0])) {
        throw new RuntimeException('Unable to save inbox message');
    }
}
