<?php

return $DBH->exec('ALTER TABLE imas_stem_course_pdfs ADD COLUMN chapters MEDIUMTEXT NULL') !== false;
