<?php
require_once __DIR__.'/plantpartmodel.php';
global $allowedmacros;
array_push($allowedmacros,'plantcellsetup','plantcellscore','plantcellpartial','plantcellweighted','plantcellkey');

function plantcellparts() { return plantpartdata(false); }
function plantcelltargets($targets) { return plantparttargets(false,$targets); }
function plantcellinput($value,$part) { return plantpartinput(false,$value,$part); }
function plantcellnumbers($text) { return plantpartnumbers(false,$text); }
function plantcellfraction($text,$targets) { return plantpartfraction(false,$text,$targets); }
function plantcellscore($stua,$targets,$part=null) { return plantpartscore(false,$stua,$targets,$part); }
function plantcellpartial($stua,$targets,$part=null) { return plantpartpartial(false,$stua,$targets,$part); }
function plantcellweighted($stua,$targets,$shares,$part=null) { return plantpartweighted(false,$stua,$targets,$shares,$part); }
function plantcellkey($targets) { return plantpartkey(false,$targets); }
function plantcellsetup($stua,$qn,$count=1,$part=null) { return plantpartsetup(false,$stua,$qn,$count,$part); }
