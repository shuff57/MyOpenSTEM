<?php

// Cached meaning verdicts for word cells in imported response tables. The
// hash covers the question, part, accepted answers and response.
return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stem_cell_meaning (
    questionsetid INT UNSIGNED NOT NULL,
    response_hash CHAR(64) NOT NULL,
    verdict ENUM('same','different','uncertain') NOT NULL,
    created INT UNSIGNED NOT NULL,
    PRIMARY KEY (questionsetid, response_hash)
) ENGINE=InnoDB") !== false;
