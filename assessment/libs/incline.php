<?php
//Inclined plane simulation
//
//An interactive, gradable simulation. A block rests on an adjustable ramp. The student sets the
//ramp angle (slider, or by typing in the answer box), presses Release, and watches the block slide
//with a running clock; afterwards the measured acceleration is shown. The goal is an angle at which
//the block accelerates down the ramp at a target value. The browser only draws and animates. The
//server decides the score, using inclineaccel(), from the angle stored in the answer box.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("incline")
//$mu = round(rand(2,9)/20,2)                        (coefficient of kinetic friction, 0.10 to 0.45)
//$g = 9.8
//$lo = max(15,ceil(inclineangle(1,$mu,$g)))         (smallest angle that gives 1 m/s^2 or more)
//$th = rand($lo,50)                                 (a hidden angle that guarantees the target is reachable)
//$target = round(inclineaccel($th,$mu,$g),1)
//$tol = 0.1
//$stua = $stuanswers[$thisq]
//$sim = inclinesetup($stua,$thisq,null,array("mu"=>$mu,"g"=>$g,"target"=>$target,"tol"=>$tol))
//$answer = inclinescore($stua,$mu,$target,$tol,$g)
//
//Question text: put $sim and $answerbox where you want them.
//
//Physics: a block on a ramp at angle theta, with kinetic friction coefficient mu, accelerates down
//the ramp at a = g*(sin(theta) - mu*cos(theta)) when that is positive. Otherwise it does not move
//and a = 0. On 0 to 90 degrees a rises with theta, so exactly one band of angles reaches a target.
//The slider moves in 0.1 degree steps, and da/dtheta never exceeds g*sqrt(1+mu^2)*pi/180, about
//0.19 m/s^2 per degree, so one step changes a by at most 0.02. With tol 0.1 the passing band is at
//least 1 degree wide, at least nine slider steps once on the 0.1 grid, on every seed.
//
//Anti-cheat: the correct angle is never sent to the browser. The page only gets mu, g, target and
//tolerance, which the student sees anyway.

global $allowedmacros;
array_push($allowedmacros, "inclinesetup", "inclineaccel", "inclineangle", "inclineband", "inclinescore");

//The ramp angle range of the sim, in degrees, and the slider step. The answer box accepts the same range.
function inclinemaxangle() { return 60; }
function inclineslidestep() { return 0.1; }

//inclineaccel(theta, mu, [g])
//Acceleration (m/s^2) of a block sliding down a ramp at theta degrees, kinetic friction coefficient mu.
//0 when the block does not move (tan(theta) <= mu). Meant for theta from 0 to 90.
function inclineaccel($theta, $mu, $g = 9.8) {
	$theta = floatval($theta); $mu = floatval($mu); $g = floatval($g);
	if ($g <= 0 || $mu < 0 || !is_finite($theta)) { return 0; }
	$t = deg2rad($theta);
	$a = $g * (sin($t) - $mu * cos($t));
	return $a > 1e-9 ? $a : 0;
}

//inclineangle(a, mu, [g])
//The ramp angle (degrees, not rounded) at which the block accelerates at a (m/s^2). Anything at or
//below 0 gives the sliding threshold, atan(mu); anything at or above g gives 90.
function inclineangle($a, $mu, $g = 9.8) {
	$a = floatval($a); $mu = floatval($mu); $g = floatval($g);
	if ($g <= 0 || $mu < 0) { return 0; }
	$lo = rad2deg(atan($mu)); $hi = 90.0;
	if ($a <= 0) { return $lo; }
	if ($a >= $g) { return 90.0; }
	for ($i = 0; $i < 80; $i++) {
		$m = ($lo + $hi) / 2;
		if ($g * (sin(deg2rad($m)) - $mu * cos(deg2rad($m))) < $a) { $lo = $m; } else { $hi = $m; }
	}
	return ($lo + $hi) / 2;
}

//inclineband(target, tol, mu, [g])
//The band of angles that score: array(low, high), degrees to 0.1, rounded inward so that both ends score.
function inclineband($target, $tol, $mu, $g = 9.8) {
	$lo = inclineangle(floatval($target) - floatval($tol), $mu, $g);
	$hi = inclineangle(floatval($target) + floatval($tol), $mu, $g);
	return array(ceil($lo * 10 - 1e-7) / 10, floor($hi * 10 + 1e-7) / 10);
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an
//array indexed by part, so an array is only usable when told which part; guessing
//(taking the first element) would silently grade or restore the wrong part.
function inclinepickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//inclinescore(stuans, mu, target, tol, [g, part])
//Use as the $answer of a String question. Returns the student's own answer when the block's
//acceleration at the angle in it is within tol of target, so the string compare passes.
//Otherwise returns a value that can never equal the student's answer.
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass the whole
//$stuanswers[$thisq] array and the part number.
function inclinescore($stua, $mu, $target, $tol, $g = 9.8, $part = null) {
	$stua = inclinepickanswer($stua, $part);
	if ($stua !== '' && is_numeric($stua)) {
		$ang = floatval($stua);
		if ($ang >= 0 && $ang <= inclinemaxangle() && abs(inclineaccel($ang, $mu, $g) - floatval($target)) <= floatval($tol) + 1e-9) {
			return $stua;
		}
	}
	return 'wrong' . $stua;
}

//inclinesetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): mu (kinetic friction coefficient), g (default 9.8), target (m/s^2), tol (m/s^2, half-width),
//  title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole
//array also works when part is given), so the sim reopens at the student's saved angle.
function inclinesetup($stua, $qn, $part = null, $ops = array()) {
	$stua = inclinepickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }
	$max = inclinemaxangle();
	$init = null;
	if ($stua !== '' && is_numeric($stua) && floatval($stua) >= 0 && floatval($stua) <= $max) { $init = floatval($stua); }

	$cfg = array(
		'id' => 'i' . uniqid(),
		'qn' => $qn,
		'mu' => max(0, floatval($ops['mu'] ?? 0.2)),
		'g' => max(0.1, floatval($ops['g'] ?? 9.8)),
		'target' => max(0, floatval($ops['target'] ?? 3)),
		'tol' => max(0, floatval($ops['tol'] ?? 0.15)),
		'max' => $max,
		'init' => $init,
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Block on an adjustable ramp. The coefficient of kinetic friction is %s and g is %s meters per second squared. Set the ramp angle, from 0 to %s degrees, so that the block accelerates down the ramp at %s meters per second squared, give or take %s. Use the slider or type the angle in the answer box, then press Release to watch the block slide and see its measured acceleration. If the ramp is too shallow the block does not move.',
		$cfg['mu'], $cfg['g'], $cfg['max'], $cfg['target'], $cfg['tol']);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="inclinesim" id="inclinesim_' . $id . '" style="max-width:640px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="640" height="340" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.75em;align-items:center;margin:.5em 0">';
	$out .= '<label for="inclineang_' . $id . '">' . $e(_('Ramp angle')) . '</label>';
	$out .= '<input type="range" id="inclineang_' . $id . '" min="0" max="' . $max . '" step="' . inclineslidestep() . '" value="0" style="flex:1 1 10em;min-width:8em"/>';
	$out .= '<output data-role="angle" aria-live="off" style="min-width:4.5em;font-variant-numeric:tabular-nums">0&deg;</output>';
	$out .= '<button type="button" data-role="release">' . $e(_('Release')) . '</button>';
	$out .= '<output data-role="clock" aria-live="off" style="min-width:5.5em;font-variant-numeric:tabular-nums">t = 0.00 s</output>';
	$out .= '</div>';
	//Reserve three lines, with a fixed line height: the result sentence is written when the block stops, and on a phone-width
	//window it takes two or three lines. A one-line box grew then, moving the Submit button under a student who was reaching for it.
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:4.2em;line-height:1.4"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . inclinesimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
//Geometry: the ramp is hinged at the lower left and rises to the right. The block starts near the top
//and slides D metres. The scale is fitted to the worst case over every angle the slider allows, so
//nothing is ever clipped.
function inclinesimjs($json) {
	return '(function(c){
var root=document.getElementById("inclinesim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var sl=root.querySelector("input[type=range]");
var btn=root.querySelector("[data-role=release]");
var out=root.querySelector("[data-role=angle]");
var clk=root.querySelector("[data-role=clock]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,PAD=16,PADB=28;
var LR=4,BW=0.5,BH=0.35,GAP=0.1;
var S0=LR-GAP-BW,S1=GAP,D=S0-S1;
function rad(a){return a*Math.PI/180;}
function P(th,s,n){var t=rad(th);return [s*Math.cos(t)-n*Math.sin(t),s*Math.sin(t)+n*Math.cos(t)];}
var bx0=0,bx1=0,by1=0,k,a0,q,ss,nn,pp,sc,ox,oy;
for(a0=0;a0<=c.max;a0+=0.5){
var keys=[[0,0],[LR,0],[S1,0],[S1+BW,0],[S1,BH],[S1+BW,BH],[S0,0],[S0+BW,0],[S0,BH],[S0+BW,BH]];
for(k=0;k<keys.length;k++){pp=P(a0,keys[k][0],keys[k][1]);bx0=Math.min(bx0,pp[0]);bx1=Math.max(bx1,pp[0]);by1=Math.max(by1,pp[1]);}
bx1=Math.max(bx1,LR*Math.cos(rad(a0)));
}
sc=Math.min((W-2*PAD)/(bx1-bx0),(H-PAD-PADB)/by1);
ox=(W-sc*(bx1-bx0))/2-sc*bx0;oy=H-PADB;
function X(x){return ox+x*sc;}
function Y(y){return oy-y*sc;}
function accel(th){var v=c.g*(Math.sin(rad(th))-c.mu*Math.cos(rad(th)));return v>1e-9?v:0;}
function fmt(a){return String(Math.round(a*10)/10);}
function f2(v){return (Math.round(v*100)/100).toFixed(2);}
function num(v){var t=String(v).trim();if(t===""){return null;}if(t.search(/[^0-9.eE+\-]/)>=0){return null;}var n=Number(t);return isFinite(n)?n:null;}
function inrange(n){return n!==null&&n>=0&&n<=c.max;}
var past=[],anim=null,angle=0,syncing=false;
function poly(pts){var i;ctx.beginPath();ctx.moveTo(X(pts[0][0]),Y(pts[0][1]));for(i=1;i<pts.length;i++){ctx.lineTo(X(pts[i][0]),Y(pts[i][1]));}ctx.closePath();}
function blockAt(th,s){return [P(th,s,0),P(th,s+BW,0),P(th,s+BW,BH),P(th,s,BH)];}
function scene(th,s){
var i,j,p,e,b;
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.fillStyle="#e3e6ea";poly([P(th,0,0),P(th,LR,0),[LR*Math.cos(rad(th)),0]]);ctx.fill();
ctx.strokeStyle="#555";ctx.lineWidth=3;ctx.beginPath();ctx.moveTo(X(bx0),Y(0));ctx.lineTo(X(bx1),Y(0));ctx.stroke();
for(i=0;i<past.length;i++){
p=past[i];
ctx.strokeStyle="rgba(60,80,200,.22)";ctx.lineWidth=2;ctx.beginPath();e=P(p,0,0);ctx.moveTo(X(e[0]),Y(e[1]));e=P(p,LR,0);ctx.lineTo(X(e[0]),Y(e[1]));ctx.stroke();
for(j=0;j<=4;j++){b=blockAt(p,S0-D*j/4);ctx.fillStyle="rgba(217,119,6,.10)";ctx.strokeStyle="rgba(217,119,6,.30)";ctx.lineWidth=1;poly(b);ctx.fill();ctx.stroke();}
}
ctx.strokeStyle="#222";ctx.lineWidth=4;ctx.lineCap="round";ctx.beginPath();e=P(th,0,0);ctx.moveTo(X(e[0]),Y(e[1]));e=P(th,LR,0);ctx.lineTo(X(e[0]),Y(e[1]));ctx.stroke();ctx.lineCap="butt";
if(th>0.2){ctx.strokeStyle="#2a4bd7";ctx.lineWidth=2;ctx.beginPath();ctx.arc(X(0),Y(0),48,0,-rad(th),true);ctx.stroke();}
ctx.fillStyle="rgb(217,119,6)";ctx.strokeStyle="#5a3000";ctx.lineWidth=2;poly(blockAt(th,s));ctx.fill();ctx.stroke();
ctx.fillStyle="#222";ctx.font="14px sans-serif";ctx.textAlign="right";ctx.fillText("Angle "+fmt(th)+"\u00b0",W-PAD,PAD+8);
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(a){if(!box){return;}var cur=num(box.value);if(cur!==null&&cur===a){return;}syncing=true;box.value=fmt(a);fire(box,"input");fire(box,"change");syncing=false;}
function stop(){if(anim){cancelAnimationFrame(anim);anim=null;}}
function setAngle(a,write){stop();angle=Math.min(c.max,Math.max(0,a));sl.value=angle;out.textContent=fmt(angle)+"\u00b0";clk.textContent="t = 0.00 s";stat.textContent="";if(write){writeBox(angle);}scene(angle,S0);}
function release(){
stop();
var th=angle,a=accel(th);
writeBox(th);
if(a<=0){clk.textContent="t = 0.00 s";scene(th,S0);stat.textContent="At "+fmt(th)+"\u00b0 the block does not move: the ramp is too shallow for gravity to overcome friction, so its acceleration is 0 m/s\u00b2. Try a steeper ramp.";return;}
var ts=Math.sqrt(2*D/a),dur=Math.min(3.5,Math.max(1.5,ts))*1000,t0=null;
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
stat.textContent="";
function done(){anim=null;scene(th,S1);clk.textContent="t = "+f2(ts)+" s";past.push(th);if(past.length>5){past.shift();}root.setAttribute("data-trails",String(past.length));
stat.textContent="Released at "+fmt(th)+"\u00b0: the block slid "+f2(D)+" m in "+f2(ts)+" s. Measured acceleration: "+f2(2*D/(ts*ts))+" m/s\u00b2.";}
if(still){done();return;}
function frame(ts2){if(t0===null){t0=ts2;}var f=Math.min(1,(ts2-t0)/dur),t=f*ts;scene(th,S0-0.5*a*t*t);clk.textContent="t = "+f2(t)+" s";if(f<1){anim=requestAnimationFrame(frame);}else{done();}}
anim=requestAnimationFrame(frame);
}
sl.addEventListener("input",function(){setAngle(parseFloat(sl.value),true);});
btn.addEventListener("click",release);
if(box){var onbox=function(){if(syncing){return;}var v=num(box.value);if(inrange(v)){setAngle(v,false);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var start=null,bv=box?num(box.value):null;
if(inrange(bv)){start=bv;}else if(c.init!==null&&inrange(c.init)){start=c.init;}
setAngle(start!==null?start:0,false);
})(' . $json . ');';
}
