<?php

return $DBH->exec("CREATE TABLE IF NOT EXISTS imas_stemstudio (
    assessmentid INT UNSIGNED NOT NULL,
    ownerid INT UNSIGNED NOT NULL,
    kind VARCHAR(16) NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    document MEDIUMTEXT NOT NULL,
    modified INT UNSIGNED NOT NULL,
    PRIMARY KEY (assessmentid, ownerid, kind)
) ENGINE=InnoDB") !== false;
