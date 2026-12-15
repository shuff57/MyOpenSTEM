<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_course_book_drafts (
    courseid INT UNSIGNED NOT NULL,
    ownerid INT UNSIGNED NOT NULL,
    bookkey BINARY(32) NOT NULL,
    document MEDIUMTEXT NOT NULL,
    PRIMARY KEY (courseid, ownerid, bookkey),
    FOREIGN KEY (courseid) REFERENCES imas_courses (id) ON DELETE CASCADE,
    FOREIGN KEY (ownerid) REFERENCES imas_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") !== false;
