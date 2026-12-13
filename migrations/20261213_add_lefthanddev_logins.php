<?php

return $DBH->exec('CREATE TABLE IF NOT EXISTS imas_lefthanddev_logins (
    subject VARBINARY(255) NOT NULL PRIMARY KEY,
    userid INT UNSIGNED NOT NULL UNIQUE,
    FOREIGN KEY (userid) REFERENCES imas_users (id) ON DELETE CASCADE
) ENGINE=InnoDB') !== false;
