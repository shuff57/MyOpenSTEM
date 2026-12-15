<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_course_pdfs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    courseid INT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    pages INT UNSIGNED NOT NULL,
    digest BINARY(32) NOT NULL,
    content LONGBLOB NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY (courseid, digest),
    FOREIGN KEY (courseid) REFERENCES imas_courses (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") !== false;
