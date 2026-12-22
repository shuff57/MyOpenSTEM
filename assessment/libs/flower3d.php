<?php
require_once __DIR__.'/plantpartmodel.php';
global $allowedmacros;
array_push($allowedmacros,'flower3dsetup','flower3dscore','flower3dpartial','flower3dweighted','flower3dkey');

function flower3dparts() { return plantpartdata(true); }
function flower3dtargets($targets) { return plantparttargets(true,$targets); }
function flower3dinput($value,$part) { return plantpartinput(true,$value,$part); }
function flower3dnumbers($text) { return plantpartnumbers(true,$text); }
function flower3dfraction($text,$targets) { return plantpartfraction(true,$text,$targets); }
function flower3dscore($stua,$targets,$part=null) { return plantpartscore(true,$stua,$targets,$part); }
function flower3dpartial($stua,$targets,$part=null) { return plantpartpartial(true,$stua,$targets,$part); }
function flower3dweighted($stua,$targets,$shares,$part=null) { return plantpartweighted(true,$stua,$targets,$shares,$part); }
function flower3dkey($targets) { return plantpartkey(true,$targets); }
function flower3dsetup($stua,$qn,$count=1,$part=null) { return plantpartsetup(true,$stua,$qn,$count,$part); }
