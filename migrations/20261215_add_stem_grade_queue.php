<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_grade_queue (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    assessmentid INT UNSIGNED NOT NULL,
    ownerid INT UNSIGNED NOT NULL,
    studentid INT UNSIGNED NOT NULL,
    questionnum INT UNSIGNED NOT NULL,
    partnum INT UNSIGNED NOT NULL,
    rubric_revision INT UNSIGNED NOT NULL,
    response_hash CHAR(64) NOT NULL,
    state ENUM('queued','running','stopping','paused','ready','failed') NOT NULL DEFAULT 'queued',
    run_after INT UNSIGNED NOT NULL,
    claim CHAR(40) DEFAULT NULL,
    retries TINYINT UNSIGNED NOT NULL DEFAULT 0,
    suggestion MEDIUMTEXT DEFAULT NULL,
    error VARCHAR(512) DEFAULT NULL,
    UNIQUE KEY submission (assessmentid, ownerid, studentid, questionnum, partnum),
    KEY due (state, run_after, id),
    FOREIGN KEY (assessmentid) REFERENCES imas_assessments (id) ON DELETE CASCADE,
    FOREIGN KEY (ownerid) REFERENCES imas_users (id) ON DELETE CASCADE,
    FOREIGN KEY (studentid) REFERENCES imas_users (id) ON DELETE CASCADE
) ENGINE=InnoDB") !== false;
