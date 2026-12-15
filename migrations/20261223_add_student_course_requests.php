<?php

return $DBH->exec('CREATE TABLE IF NOT EXISTS imas_student_course_requests (
    courseid INT UNSIGNED NOT NULL,
    userid INT UNSIGNED NOT NULL,
    auth_subject_hash BINARY(32) NOT NULL,
    status TINYINT UNSIGNED NOT NULL DEFAULT 0,
    requested_at INT UNSIGNED NOT NULL,
    reviewed_at INT UNSIGNED NULL,
    reviewerid INT UNSIGNED NULL,
    PRIMARY KEY (courseid, userid),
    KEY (userid, requested_at),
    FOREIGN KEY (courseid) REFERENCES imas_courses (id) ON DELETE CASCADE,
    FOREIGN KEY (userid) REFERENCES imas_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4') !== false;
