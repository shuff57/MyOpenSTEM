<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_issue_reports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    userid INT UNSIGNED NOT NULL,
    submission_key BINARY(16) NOT NULL,
    kind ENUM('bug', 'quirk', 'improve') NOT NULL,
    title VARCHAR(120) NOT NULL,
    description TEXT NOT NULL,
    page_path VARCHAR(200) NOT NULL DEFAULT '',
    courseid INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
    review_note VARCHAR(1000) NOT NULL DEFAULT '',
    created_at INT UNSIGNED NOT NULL,
    updated_at INT UNSIGNED NOT NULL,
    UNIQUE KEY (userid, submission_key),
    KEY (userid, id),
    KEY (status, id),
    FOREIGN KEY (userid) REFERENCES imas_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") !== false;
