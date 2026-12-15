<?php

const QUESTION_LICENSE_CC_BY_SA_30 = 5;

function questionLicenseChoices(): array {
    return [
        0 => _('Copyrighted'),
        1 => _('IMathAS / WAMAP / MyOpenMath Community License'),
        2 => _('Public Domain'),
        3 => _('Creative Commons Attribution-NonCommercial-ShareAlike 4.0'),
        4 => _('Creative Commons Attribution-ShareAlike 4.0'),
        QUESTION_LICENSE_CC_BY_SA_30 => _('Creative Commons Attribution-ShareAlike 3.0 Unported'),
    ];
}
