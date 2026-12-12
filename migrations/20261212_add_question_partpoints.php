<?php

return $DBH->exec('ALTER TABLE imas_questions ADD COLUMN partpoints TEXT NULL') !== false;
