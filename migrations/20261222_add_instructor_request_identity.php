<?php

return $DBH->exec('ALTER TABLE imas_instr_acct_reqs ADD COLUMN auth_subject_hash BINARY(32) NULL') !== false;
