<?php
//Simple pendulum simulation
//
//An interactive, gradable simulation. A pendulum hangs on a named planet with a known g. The student
//chooses the string length (slider, or by typing it in the answer box) so that the period equals a
//target. A Swing button animates the pendulum at its true period and times 10 swings with a stopwatch.
//The browser only draws and animates. The server decides the score, using pendulumperiod(), from the
//length stored in the answer box.
//
//Everything uses the small-angle formula T = 2*pi*sqrt(L/g). The sim swings through about 8 degrees
//each side, where that formula and the true pendulum agree to about 0.1 percent.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("pendulum")
//$names = array("Earth","the Moon","Mars","Jupiter")
//$gs = array(9.8,1.6,3.7,24.8)
//$k = rand(0,3)
//$planet = $names[$k]
//$g = $gs[$k]
//$L0 = round(rand(30,200)*$g/980,3)                (a hidden length that guarantees the target is reachable)
//$target = round(round(pendulumperiod($L0,$g)*20,0)/20,2)
//$tol = 0.05
//$stua = $stuanswers[$thisq]
//$sim = pendulumsetup($stua,$thisq,null,array("g"=>$g,"target"=>$target,"tol"=>$tol,"planet"=>$planet))
//$answer = pendulumscore($stua,$g,$target,$tol)
//
//Question text: put $sim and $answerbox where you want them.
//
//Anti-cheat: the correct length is never sent to the browser. The page only gets g, the target
//period, the tolerance and the slider range, which the student sees anyway.

global $allowedmacros;
array_push($allowedmacros, "pendulumsetup", "pendulumscore", "pendulumperiod", "pendulumlength", "pendulumslider");

//pendulumperiod(L, [g])
//Period (s) of a simple pendulum with string length L (m) where gravity is g (m/s^2), small-angle
//formula T = 2*pi*sqrt(L/g). A length or g that is zero or negative has no pendulum: returns 0.
function pendulumperiod($L, $g = 9.8) {
	$L = floatval($L); $g = floatval($g);
	if ($L <= 0 || $g <= 0) { return 0; }
	return 2 * M_PI * sqrt($L / $g);
}

//pendulumlength(T, [g])
//The string length (m) whose period is T (s): L = g*(T/(2*pi))^2. Returns 0 for T or g not above zero.
function pendulumlength($T, $g = 9.8) {
	$T = floatval($T); $g = floatval($g);
	if ($T <= 0 || $g <= 0) { return 0; }
	return $g * pow($T / (2 * M_PI), 2);
}

//True when a string of length L (m) gives a period within tol of the target.
function pendulumhit($L, $g, $target, $tol) {
	$L = floatval($L);
	if (!is_finite($L) || $L <= 0) { return false; }
	return abs(pendulumperiod($L, $g) - floatval($target)) <= floatval($tol) + 1e-9;
}

//pendulumslider(g, target, tol, [tmax])
//The slider the sim uses for this problem, as array("min","max","step","dec","default").
//step: the largest of 1, 0.5, 0.2, 0.1, 0.05, ... 0.0001 m that is at most a third of the scoring window in
//  length, so at least three slider positions score. dT/dL = pi/sqrt(g*L) is largest for short strings on
//  low-g planets, so the step has to follow the problem: a fixed step would miss some targets.
//min: one step. max: the string length that gives a period of tmax seconds (default 3.2) on this planet,
//  or 25 percent past the top of the scoring window if that is longer, rounded up to a step.
//dec: decimals a slider position needs. default: a slider position near the middle that does not score.
function pendulumslider($g, $target, $tol, $tmax = 3.2) {
	$g = max(0.1, floatval($g)); $target = max(0, floatval($target)); $tol = max(0, floatval($tol));
	$lo = pendulumlength(max(0, $target - $tol), $g);
	$hi = pendulumlength($target + $tol, $g);
	$step = 0.0001;
	foreach (array(1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01, 0.005, 0.002, 0.001, 0.0005, 0.0002, 0.0001) as $s) {
		if ($s <= ($hi - $lo) / 3 + 1e-12) { $step = $s; break; }
	}
	$dec = 0;
	while ($dec < 6 && abs(round($step, $dec) - $step) > 1e-12) { $dec++; }
	$max = round(ceil(max(pendulumlength($tmax, $g), 1.25 * $hi) / $step - 1e-9) * $step, $dec);
	$default = $step;
	foreach (array(0.5, 0.35, 0.65, 0.8, 0.2, 0.9) as $f) {
		$d = round(max(1, round($f * $max / $step)) * $step, $dec);
		if ($d <= $max && !pendulumhit($d, $g, $target, $tol)) { $default = $d; break; }
	}
	return array('min' => $step, 'max' => $max, 'step' => $step, 'dec' => $dec, 'default' => $default);
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an
//array indexed by part, so an array is only usable when told which part; guessing
//(taking the first element) would silently grade or restore the wrong part.
function pendulumpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//pendulumscore(stuans, g, target, tol, [lmax, part])
//Use as the $answer of a String question. Returns the student's own answer when the string length in it
//gives a period within tol seconds of target, so the string compare passes. Otherwise returns a value that
//can never equal the student's answer.
//A length must be a finite number above 0 (zero is rejected as a length, not graded as period 0) and at most
//lmax. lmax defaults to the slider maximum from pendulumslider(). Because the period only grows with length,
//the default can never change a result; pass a smaller lmax to cap the lengths you accept.
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass the whole
//$stuanswers[$thisq] array and the part number.
function pendulumscore($stua, $g, $target, $tol, $lmax = null, $part = null) {
	$stua = pendulumpickanswer($stua, $part);
	if ($stua !== '' && is_numeric($stua)) {
		if ($lmax === null) { $sl = pendulumslider($g, $target, $tol); $lmax = $sl['max']; }
		$len = floatval($stua);
		if (is_finite($len) && $len > 0 && $len <= floatval($lmax) + 1e-9 && pendulumhit($len, $g, $target, $tol)) {
			return $stua;
		}
	}
	return 'wrong' . $stua;
}

//pendulumsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): g (m/s^2, default 9.8), target (period in s), tol (s, half-width of the accepted band),
//  planet (name shown on the picture), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole
//array also works when part is given), so the sim reopens at the student's saved length.
function pendulumsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = pendulumpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }
	$g = max(0.1, floatval($ops['g'] ?? 9.8));
	$target = max(0, floatval($ops['target'] ?? 2));
	$tol = max(0, floatval($ops['tol'] ?? 0.05));
	$sl = pendulumslider($g, $target, $tol);
	$init = null;
	if ($stua !== '' && is_numeric($stua)) {
		$v = floatval($stua);
		if (is_finite($v) && $v >= $sl['min'] - 1e-9 && $v <= $sl['max'] + 1e-9) { $init = $v; }
	}
	$planet = isset($ops['planet']) ? (string) $ops['planet'] : 'a planet';

	$cfg = array(
		'id' => 'p' . uniqid(),
		'qn' => $qn,
		'g' => $g,
		'target' => $target,
		'tol' => $tol,
		'min' => $sl['min'],
		'max' => $sl['max'],
		'step' => $sl['step'],
		'dec' => $sl['dec'],
		'dflt' => $sl['default'],
		'init' => $init,
		'planet' => $planet,
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Simple pendulum on %s, where g is %s meters per second squared. Choose the string length, from %s to %s meters, so that the period equals %s seconds, give or take %s seconds. Use the small-angle formula: the period equals 2 pi times the square root of the length over g. The bob swings through about 8 degrees each side. Set the length in meters in the answer box or with the slider, then press Swing to time ten swings with the stopwatch.',
		$planet, $cfg['g'], $cfg['min'], $cfg['max'], $cfg['target'], $cfg['tol']);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="pendsim" id="pendsim_' . $id . '" style="max-width:640px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="640" height="380" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.75em;align-items:center;margin:.5em 0">';
	$out .= '<label for="pendlen_' . $id . '">' . $e(_('String length')) . '</label>';
	$out .= '<input type="range" id="pendlen_' . $id . '" min="' . $e((string) $cfg['min']) . '" max="' . $e((string) $cfg['max']) . '" step="' . $e((string) $cfg['step']) . '" value="' . $e((string) $cfg['dflt']) . '" style="flex:1 1 10em;min-width:8em"/>';
	$out .= '<output data-role="length" style="min-width:5em;font-variant-numeric:tabular-nums"></output>';
	$out .= '<button type="button" data-role="swing">' . $e(_('Swing')) . '</button>';
	$out .= '<button type="button" data-role="skip">' . $e(_('Show result now')) . '</button>';
	$out .= '</div>';
	$out .= '<div data-role="watch" style="font-variant-numeric:tabular-nums;min-height:1.4em"></div>';
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:1.4em"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . pendulumsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function pendulumsimjs($json) {
	return '(function(c){
var root=document.getElementById("pendsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var sl=root.querySelector("input[type=range]");
var btn=root.querySelector("[data-role=swing]");
var skp=root.querySelector("[data-role=skip]");
var out=root.querySelector("[data-role=length]");
var wat=root.querySelector("[data-role=watch]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,PX=W/2+30,PY=40,BR=10,AMP=8*Math.PI/180,NS=10;
var s=(H-PY-BR-10)/c.max;
var len=c.dflt,anim=null,syncing=false;
function per(L){return 2*Math.PI*Math.sqrt(L/c.g);}
function fmt(v){return String(Number(v.toFixed(4)));}
function num(x){var t=String(x).trim(),i;if(t===""){return NaN;}for(i=0;i<t.length;i++){if("0123456789.+-eE".indexOf(t.charAt(i))<0){return NaN;}}return Number(t);}
function valid(v){return isFinite(v)&&v>=c.min-1e-9&&v<=c.max+1e-9;}
function tickstep(){var raw=c.max/5,p=Math.pow(10,Math.floor(Math.log(raw)/Math.LN10)),m=raw/p;return (m<1.5?1:m<3.5?2:m<7.5?5:10)*p;}
function watchShow(t,n){wat.textContent="Stopwatch: "+t.toFixed(2)+" s    Swings: "+n+" of "+NS;}
function scene(th){
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.strokeStyle="#333";ctx.fillStyle="#333";ctx.lineWidth=1;ctx.font="12px sans-serif";
ctx.textAlign="left";ctx.fillText(c.planet+", g = "+c.g+" m/s\u00b2",10,18);
ctx.textAlign="right";
var st=tickstep(),y;
ctx.beginPath();ctx.moveTo(64,PY);ctx.lineTo(64,PY+c.max*s);ctx.stroke();
for(y=0;y<=c.max+1e-9;y+=st){ctx.beginPath();ctx.moveTo(64,PY+y*s);ctx.lineTo(70,PY+y*s);ctx.stroke();ctx.fillText(String(Math.round(y*1000)/1000),58,PY+y*s+4);}
ctx.fillText("m",58,PY+c.max*s+14);
var Ls=len*s,i,a;
ctx.fillStyle="#555";ctx.fillRect(PX-40,PY-6,80,6);
ctx.strokeStyle="rgba(0,0,0,.25)";ctx.lineWidth=1;
if(ctx.setLineDash){ctx.setLineDash([4,4]);}
ctx.beginPath();ctx.moveTo(PX,PY);ctx.lineTo(PX,PY+Ls);ctx.stroke();
ctx.beginPath();ctx.arc(PX,PY,Ls,Math.PI/2-AMP,Math.PI/2+AMP);ctx.stroke();
if(ctx.setLineDash){ctx.setLineDash([]);}
ctx.fillStyle="rgba(0,0,0,.12)";
for(i=-1;i<=1;i+=2){a=i*AMP;ctx.beginPath();ctx.arc(PX+Ls*Math.sin(a),PY+Ls*Math.cos(a),BR,0,6.2832);ctx.fill();}
var bx=PX+Ls*Math.sin(th),by=PY+Ls*Math.cos(th);
ctx.strokeStyle="#222";ctx.lineWidth=1.5;ctx.beginPath();ctx.moveTo(PX,PY);ctx.lineTo(bx,by);ctx.stroke();
ctx.fillStyle="#d7261e";ctx.beginPath();ctx.arc(bx,by,BR,0,6.2832);ctx.fill();
ctx.strokeStyle="#222";ctx.lineWidth=1;ctx.beginPath();ctx.arc(bx,by,BR,0,6.2832);ctx.stroke();
ctx.fillStyle="#222";ctx.beginPath();ctx.arc(PX,PY,2.5,0,6.2832);ctx.fill();
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(v){if(!box){return;}syncing=true;box.value=fmt(v);fire(box,"input");fire(box,"change");syncing=false;}
function stop(){if(anim){cancelAnimationFrame(anim);anim=null;}}
function setLen(v,write){
len=Math.min(c.max,Math.max(c.min,v));
sl.value=len;
out.textContent=fmt(len)+" m";
sl.setAttribute("aria-valuetext",fmt(len)+" meters");
stop();stat.textContent="";watchShow(0,0);scene(AMP);
if(write){writeBox(len);}
}
function finish(){anim=null;scene(AMP);var T=per(len);watchShow(NS*T,NS);stat.textContent="Length "+fmt(len)+" m: "+NS+" swings took "+(NS*T).toFixed(2)+" s, so the period is "+T.toFixed(3)+" s.";}
function swing(instant){
stop();
var L=len,T=per(L),t0=null;
if(box&&!(Math.abs(num(box.value)-L)<=1e-9)){writeBox(L);}
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
if(instant||still){finish();return;}
stat.textContent="Swinging...";
function frame(ts){if(t0===null){t0=ts;}var t=(ts-t0)/1000;if(t>=NS*T){finish();return;}scene(AMP*Math.cos(2*Math.PI*t/T));watchShow(t,Math.floor(t/T));anim=requestAnimationFrame(frame);}
anim=requestAnimationFrame(frame);
}
sl.addEventListener("input",function(){setLen(Number(parseFloat(sl.value).toFixed(c.dec)),true);});
btn.addEventListener("click",function(){swing(false);});
skp.addEventListener("click",function(){swing(true);});
if(box){var onbox=function(){if(syncing){return;}var v=num(box.value);if(valid(v)){setLen(v,false);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var bv=box?num(box.value):NaN,start=c.dflt;
if(valid(bv)){start=bv;}else if(c.init!==null&&valid(c.init)){start=c.init;}
setLen(start,false);
})(' . $json . ');';
}
