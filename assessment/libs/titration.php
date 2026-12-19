<?php
//Acid-base titration simulation
//
//An interactive, gradable simulation. A strong acid (HCl) of known concentration and volume sits in a flask.
//The student adds a strong base (NaOH) from a burette with a slider (or by typing the volume in the answer
//box), watches the pH meter, the indicator color in the flask and the titration curve, and stops at the
//equivalence point. The browser only draws. The server decides the score, using titrationeq(), from the
//volume stored in the answer box.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("titration")
//$cas = array(0.05,0.10,0.20)           (acid concentrations, mol/L)
//$vas = array(20,25,30)                 (acid volumes, mL)
//$cbs = array(0.05,0.10,0.20)           (base concentrations, mol/L)
//$eq = 0
//while ($eq < 10 || $eq > 45) {         (re-draw until the equivalence volume fits the burette)
//  $ca = $cas[rand(0,2)]
//  $va = $vas[rand(0,2)]
//  $cb = $cbs[rand(0,2)]
//  $eq = titrationeq($ca,$va,$cb)
//}
//$vmax = 60
//$tol = 0.1                            (mL; never below 0.1, so one 0.05 mL slider step always scores)
//$stua = $stuanswers[$thisq]
//$sim = titrationsetup($stua,$thisq,null,array("ca"=>$ca,"va"=>$va,"cb"=>$cb,"tol"=>$tol,"vmax"=>$vmax))
//$answer = titrationscore($stua,$ca,$va,$cb,$tol,$vmax)
//$showanswer = "About ".$eq." mL of NaOH (any volume within ".$tol." mL of that)"
//
//Question text: put $sim and $answerbox where you want them.
//
//Grading is by outcome: the student's volume Vb scores when |Vb - Veq| <= tol, where Veq = Ca*Va/Cb.
//Every volume inside that band scores, not one stored string.
//
//Anti-cheat: the equivalence volume is never sent to the browser. The page only gets the concentrations,
//the acid volume, the tolerance and the burette size, which the student sees anyway. The pH display is
//computed in the browser from those givens, and a student can find the steep jump in the curve from it.

global $allowedmacros;
array_push($allowedmacros, "titrationsetup", "titrationscore", "titrationph", "titrationeq");

//The slider moves in this many mL. titrationtol() keeps the tolerance at or above twice this so that a
//slider position always lands in the scoring band, whatever tolerance a teacher asks for.
if (!defined('TITRATION_STEP')) { define('TITRATION_STEP', 0.05); }
if (!defined('TITRATION_MINTOL')) { define('TITRATION_MINTOL', 0.1); }

//titrationeq(ca, va, cb)
//Equivalence volume (mL) of base: Ca*Va/Cb for a strong acid with a strong base (1:1), rounded to 0.0001
//to remove floating point noise. Returns null when it cannot exist (no base concentration).
function titrationeq($ca, $va, $cb) {
	$ca = floatval($ca); $va = floatval($va); $cb = floatval($cb);
	if ($cb <= 0 || $ca < 0 || $va < 0) { return null; }
	return round($ca * $va / $cb, 4);
}

//titrationph(ca, va, cb, vb)
//Exact pH of va mL of strong acid (ca mol/L) after vb mL of strong base (cb mol/L) is added, including the
//autoionization of water (Kw = 1e-14). With the net excess D = (ca*va - cb*vb)/(va + vb) in mol/L the
//charge balance [H+] - [OH-] = D with [H+][OH-] = Kw gives [H+] = (D + sqrt(D^2 + 4Kw))/2. For D below 0 the
//equivalent form 2Kw/(sqrt(D^2 + 4Kw) - D) avoids subtracting two nearly equal numbers.
function titrationph($ca, $va, $cb, $vb) {
	$ca = max(0, floatval($ca)); $va = max(0, floatval($va)); $cb = max(0, floatval($cb)); $vb = max(0, floatval($vb));
	$kw = 1e-14;
	if ($va + $vb <= 0) { return 7.0; }
	$d = ($ca * $va - $cb * $vb) / ($va + $vb);
	$r = sqrt($d * $d + 4 * $kw);
	$h = $d >= 0 ? ($d + $r) / 2 : 2 * $kw / ($r - $d);
	return -log10($h);
}

//The effective tolerance (mL): never below TITRATION_MINTOL, so a 0.05 mL slider step can always score.
function titrationtol($tol) {
	return max(TITRATION_MINTOL, floatval($tol));
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an array indexed by
//part, so an array is only usable when told which part; guessing (taking the first element) would silently
//grade or restore the wrong part.
function titrationpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//The volume (mL, float) in an answer string, or null unless it is a number from 0 to vmax.
function titrationvolume($stua, $vmax) {
	if ($stua === '' || !is_numeric($stua)) { return null; }
	$v = floatval($stua);
	return ($v >= 0 && $v <= floatval($vmax)) ? $v : null;
}

//titrationscore(stuans, ca, va, cb, tol, [vmax, part])
//Use as the $answer of a String question. Returns the student's own answer when the volume in it is within
//tol mL of the equivalence volume, so the string compare passes. Otherwise returns a value that can never
//equal the student's answer. The volume must be a number from 0 to vmax (default 60).
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass the whole
//$stuanswers[$thisq] array and the part number.
function titrationscore($stua, $ca, $va, $cb, $tol, $vmax = 60, $part = null) {
	$stua = titrationpickanswer($stua, $part);
	$v = titrationvolume($stua, $vmax);
	$eq = titrationeq($ca, $va, $cb);
	if ($v !== null && $eq !== null && abs($v - $eq) <= titrationtol($tol) + 1e-9) {
		return $stua;
	}
	return 'wrong' . $stua;
}

//titrationsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): ca (HCl, mol/L), va (HCl, mL), cb (NaOH, mol/L), tol (mL, same value as titrationscore),
//  vmax (burette size and slider maximum, mL, default 60), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole array also
//works when part is given), so the sim reopens at the student's saved volume.
function titrationsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = titrationpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }
	$vmax = max(1, floatval($ops['vmax'] ?? 60));
	$init = titrationvolume($stua, $vmax);

	$cfg = array(
		'id' => 't' . uniqid(),
		'qn' => $qn,
		'ca' => max(0, floatval($ops['ca'] ?? 0.1)),
		'va' => max(1, floatval($ops['va'] ?? 25)),
		'cb' => max(0.001, floatval($ops['cb'] ?? 0.1)),
		'tol' => titrationtol($ops['tol'] ?? 0.2),
		'vmax' => $vmax,
		'step' => TITRATION_STEP,
		'init' => $init,
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Acid-base titration. A flask holds %s milliliters of %s molar hydrochloric acid. It is titrated with %s molar sodium hydroxide from a burette that holds up to %s milliliters. Add base with the slider, or type the volume in the answer box, from 0 to %s. A live pH meter, an indicator color in the flask and a titration curve of pH against volume show what happens. Stop adding base at the equivalence point, to within %s milliliters.',
		$cfg['va'], $cfg['ca'], $cfg['cb'], $cfg['vmax'], $cfg['vmax'], $cfg['tol']);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="titsim" id="titsim_' . $id . '" style="max-width:640px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="640" height="312" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.75em;align-items:center;margin:.5em 0">';
	$out .= '<label for="titvol_' . $id . '">' . $e(_('Base added (mL)')) . '</label>';
	$out .= '<input type="range" id="titvol_' . $id . '" min="0" max="' . $e((string) $cfg['vmax']) . '" step="' . $e((string) TITRATION_STEP) . '" value="0" style="flex:1 1 10em;min-width:8em"/>';
	$out .= '</div>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.25em 1.5em;margin:.25em 0;font-variant-numeric:tabular-nums">';
	$out .= '<span>' . $e(_('Volume')) . ': <span data-role="volume">0.00 mL</span></span>';
	$out .= '<span>' . $e(_('pH')) . ': <span data-role="ph">1.00</span></span>';
	$out .= '<span>' . $e(_('Indicator')) . ': <span data-role="indicator">colorless</span></span>';
	$out .= '</div>';
	//Reserve two lines, with a fixed line height: the sentence is written when the volume changes (and so when the answer
	//box loses focus), and on a phone-width window it wraps to two lines. A one-line box grew by a line then, moving the
	//Submit button just as the student pressed it, so the first press did not submit.
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:2.8em;line-height:1.4"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . titrationsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function titrationsimjs($json) {
	return '(function(c){
var root=document.getElementById("titsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var sl=root.querySelector("input[type=range]");
var outv=root.querySelector("[data-role=volume]");
var outp=root.querySelector("[data-role=ph]");
var outi=root.querySelector("[data-role=indicator]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,PL=236,PR=W-18,PT=14,PB=H-54;
var CX=86,FY=278;
root.setAttribute("data-plot",[PL,PT,PR,PB].join(","));
root.setAttribute("data-flaskpt",CX+","+FY);
function px(v){return PL+(v/c.vmax)*(PR-PL);}
function py(p){return PB-(Math.min(14,Math.max(0,p))/14)*(PB-PT);}
function ph(vb){var d=(c.ca*c.va-c.cb*vb)/(c.va+vb),r=Math.sqrt(d*d+4e-14),h=d>=0?(d+r)/2:2e-14/(r-d);return -Math.log(h)/Math.LN10;}
function frac(p){return p<8.2?0:(p<10?(p-8.2)/1.8:1);}
function iname(p){return p<8.2?"colorless":(p<10?"pale pink":"pink");}
function liquid(p){var f=frac(p);return "rgb("+Math.round(232+4*f)+","+Math.round(242-170*f)+","+Math.round(250-97*f)+")";}
function fmt(v){return String(Math.round(v*100)/100);}
function two(v){return (Math.round(v*100)/100).toFixed(2);}
var vol=0,seen=0,syncing=false;
function scene(vb,p){
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.lineWidth=1;ctx.strokeStyle="#333";ctx.fillStyle="#333";ctx.font="12px sans-serif";ctx.textAlign="center";
var bx=76,bw=22,bt=26,bb=150,bl=bb-bt,v,y;
ctx.fillText("NaOH "+c.cb+" M",bx+bw/2,14);
var ly=bt+bl*vb/c.vmax;
ctx.fillStyle="#cfe0ff";ctx.fillRect(bx+1,ly,bw-2,bb-ly);
ctx.fillStyle="#333";
ctx.strokeRect(bx,bt,bw,bl);
ctx.textAlign="right";
for(v=0;v<=c.vmax+1e-9;v+=10){y=bt+bl*v/c.vmax;ctx.beginPath();ctx.moveTo(bx-5,y);ctx.lineTo(bx,y);ctx.stroke();ctx.fillText(String(v),bx-7,y+4);}
ctx.fillStyle="#555";ctx.fillRect(bx+bw/2-7,bb,14,6);ctx.fillRect(bx+bw/2-2,bb+6,4,18);
ctx.strokeStyle="#333";
var fx=CX,top=184,sh=212,bot=286,hn=12,hb=54;
ctx.beginPath();ctx.moveTo(fx-hn,top);ctx.lineTo(fx+hn,top);ctx.lineTo(fx+hn,sh);ctx.lineTo(fx+hb,bot);ctx.lineTo(fx-hb,bot);ctx.lineTo(fx-hn,sh);ctx.closePath();
var fl=270-20*vb/c.vmax,hw=hn+(fl-sh)/(bot-sh)*(hb-hn);
ctx.save();
ctx.fillStyle="#fff";ctx.fill();
ctx.fillStyle=liquid(p);ctx.beginPath();ctx.moveTo(fx-hw,fl);ctx.lineTo(fx+hw,fl);ctx.lineTo(fx+hb,bot);ctx.lineTo(fx-hb,bot);ctx.closePath();ctx.fill();
ctx.restore();
ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(fx-hn,top);ctx.lineTo(fx+hn,top);ctx.lineTo(fx+hn,sh);ctx.lineTo(fx+hb,bot);ctx.lineTo(fx-hb,bot);ctx.lineTo(fx-hn,sh);ctx.closePath();ctx.stroke();
ctx.lineWidth=1;ctx.fillStyle="#333";ctx.textAlign="center";
ctx.fillText(c.va+" mL "+c.ca+" M HCl",fx,H-8);
ctx.strokeStyle="#ccc";
ctx.textAlign="right";
for(v=0;v<=14;v+=2){ctx.beginPath();ctx.moveTo(PL,py(v));ctx.lineTo(PR,py(v));ctx.stroke();ctx.fillStyle="#333";ctx.fillText(String(v),PL-6,py(v)+4);}
ctx.textAlign="center";
for(v=0;v<=c.vmax+1e-9;v+=10){ctx.beginPath();ctx.moveTo(px(v),PB);ctx.lineTo(px(v),PB+5);ctx.strokeStyle="#333";ctx.stroke();ctx.fillText(String(v),px(v),PB+18);}
ctx.strokeStyle="#333";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(PL,PT);ctx.lineTo(PL,PB);ctx.lineTo(PR,PB);ctx.stroke();
ctx.lineWidth=1;ctx.fillText("Volume of NaOH added (mL)",(PL+PR)/2,PB+38);
ctx.textAlign="left";ctx.fillText("pH",PL+6,PT+10);
ctx.save();ctx.beginPath();ctx.rect(PL,PT-1,PR-PL+3,PB-PT+2);ctx.clip();
ctx.strokeStyle="#1f5fd0";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(px(0),py(ph(0)));
var n=Math.round(seen/0.05),i;
for(i=1;i<=n;i++){v=i*0.05;ctx.lineTo(px(v),py(ph(v)));}
ctx.lineTo(px(seen),py(ph(seen)));ctx.stroke();
ctx.restore();
ctx.strokeStyle="#999";ctx.lineWidth=1;ctx.beginPath();ctx.moveTo(px(vb),py(p));ctx.lineTo(px(vb),PB);ctx.stroke();
ctx.fillStyle="#d7261e";ctx.beginPath();ctx.arc(px(vb),py(p),5,0,6.2832);ctx.fill();
}
function show(){
var p=ph(vol);
sl.value=vol;
sl.setAttribute("aria-valuetext",two(vol)+" milliliters, pH "+two(p));
outv.textContent=two(vol)+" mL";
outp.textContent=two(p);
outi.textContent=iname(p);
root.setAttribute("data-ph",two(p));
root.setAttribute("data-indicator",iname(p));
scene(vol,p);
}
function say(){var p=ph(vol);stat.textContent="Added "+two(vol)+" mL of base. pH "+two(p)+". Indicator: "+iname(p)+".";}
function setVol(v,write){vol=Math.round(Math.min(c.vmax,Math.max(0,v))*100)/100;if(vol>seen){seen=vol;}show();if(write){writeBox(vol);}}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(v){if(!box){return;}syncing=true;box.value=fmt(v);fire(box,"input");fire(box,"change");syncing=false;}
function parseVol(s){s=String(s).trim();if(s===""||/[^0-9eE.+ -]/.test(s)){return null;}var v=Number(s);return (isFinite(v)&&v>=0&&v<=c.vmax)?v:null;}
sl.addEventListener("input",function(){setVol(parseFloat(sl.value),true);});
sl.addEventListener("change",say);
if(box){
box.addEventListener("input",function(){if(syncing){return;}var v=parseVol(box.value);if(v!==null){setVol(v,false);}});
box.addEventListener("change",function(){if(syncing){return;}var v=parseVol(box.value);if(v!==null){setVol(v,false);say();}});
}
var start=null;
if(box){start=parseVol(box.value);}
if(start===null&&c.init!==null){start=c.init;}
setVol(start===null?0:start,false);
})(' . $json . ');';
}
