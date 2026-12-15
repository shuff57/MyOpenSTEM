<?php

return $DBH->exec('ALTER TABLE imas_courses ADD COLUMN stem_book_reference MEDIUMTEXT NULL') !== false;
