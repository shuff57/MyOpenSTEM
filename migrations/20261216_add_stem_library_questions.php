<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_library_questions (
    libraryid INT UNSIGNED NOT NULL,
    fingerprint CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    questionsetid INT UNSIGNED NOT NULL,
    points SMALLINT UNSIGNED NOT NULL,
    needs_homework TINYINT UNSIGNED NOT NULL DEFAULT 0,
    rubrics MEDIUMTEXT NOT NULL,
    PRIMARY KEY (libraryid, fingerprint),
    UNIQUE KEY (questionsetid)
) ENGINE=InnoDB") !== false;
