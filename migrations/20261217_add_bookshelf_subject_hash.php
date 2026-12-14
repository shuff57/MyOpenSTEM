<?php

return $DBH->exec("ALTER TABLE imas_lefthanddev_logins
    ADD COLUMN bookshelf_subject_hash BINARY(32) GENERATED ALWAYS AS
        (UNHEX(SHA2(CONCAT('bookshelf-myopenstem-subject-v1:', subject), 256))) STORED,
    ADD UNIQUE KEY (bookshelf_subject_hash)") !== false;
