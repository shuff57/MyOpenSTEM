<?php
//Free-fall drop simulation
//
//An interactive, gradable simulation. An object is dropped from rest on a named planet with a known
//gravitational acceleration g. The student chooses the release height (slider, or by typing it in the
//answer box) so that the fall takes a target time T. The browser only draws and animates. The server
//decides the score, using freefalltime(), from the height stored in the answer box.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("freefall")
//$names = array("Earth","the Moon","Mars","Jupiter")
//$gs = array(9.8,1.6,3.7,24.8)
//$pl = rand(0,3)
//$g = $gs[$pl]
//$h0 = rand(round(1.2*$g,0),round(8*$g,0))     (a hidden height that guarantees the target is reachable)
//$T = round(freefalltime($h0,$g),1)
//$tol = 0.1
//$stua = $stuanswers[$thisq]
//$sim = freefallsetup($stua,$thisq,null,array("planet"=>$names[$pl],"g"=>$g,"target"=>$T,"tol"=>$tol))
//$answer = freefallscore($stua,$g,$T,$tol)
//
//Question text: put $sim and $answerbox where you want them.
//
//Grading is by outcome: any height whose fall time is within tol seconds of T scores. The slider step and
//the slider range are derived from g, T and tol (freefallstep, freefallmaxheight) so that at least two
//slider positions always score. The page gets g, T, tol and the slider range, which the student sees
//anyway. The hidden height is never sent to the browser.

global $allowedmacros;
array_push($allowedmacros, "freefallsetup", "freefallscore", "freefalltime", "freefallheight",
	"freefallwindow", "freefallmaxheight", "freefallstep");

//freefalltime(h, [g])
//Seconds for an object dropped from rest at height h (m) to reach the ground, no air resistance.
//t = sqrt(2h/g). Zero for a zero or negative height or a non-positive g.
function freefalltime($h, $g = 9.8) {
	$h = floatval($h); $g = floatval($g);
	if ($h <= 0 || $g <= 0) { return 0; }
	return sqrt(2 * $h / $g);
}

//freefallheight(t, [g])
//The height (m) from which a drop takes t seconds: h = g t^2 / 2.
function freefallheight($t, $g = 9.8) {
	$t = floatval($t); $g = floatval($g);
	if ($t <= 0 || $g <= 0) { return 0; }
	return 0.5 * $g * $t * $t;
}

//freefallwindow(T, tol, [g])
//array(lowest, highest) release height (m) whose fall time is within tol seconds of T.
function freefallwindow($T, $tol, $g = 9.8) {
	$T = floatval($T); $tol = max(0, floatval($tol));
	return array(freefallheight(max(0, $T - $tol), $g), freefallheight($T + $tol, $g));
}

//freefallmaxheight(g, T, tol)
//The top of the slider range, in whole meters. Room for a fall of up to 5 s (more if the target needs it),
//so it depends on the problem's givens and never on the hidden height. The sim draws the scale for this
//height, and the server rejects anything above it.
function freefallmaxheight($g, $T, $tol) {
	$tmax = max(5, floatval($T) + max(0, floatval($tol)));
	return max(1, ceil(freefallheight($tmax, $g) - 1e-9));
}

//freefallstep(g, T, tol)
//The slider step (m). The height that scores spans 2*g*T*tol meters and dt/dh = 1/(g*t), so a low g and a
//short fall give the narrowest window. The step is the largest of 1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01 that
//is at most a third of the window, so at least two slider positions score. (Never below 0.01.)
function freefallstep($g, $T, $tol) {
	$w = freefallwindow($T, $tol, $g);
	$w = $w[1] - $w[0];
	foreach (array(1, 0.5, 0.2, 0.1, 0.05, 0.02) as $s) {
		if ($s <= $w / 3 + 1e-12) { return $s; }
	}
	return 0.01;
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an array indexed by
//part, so an array is only usable when told which part; guessing would silently grade the wrong part.
function freefallpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//The answer-box text as a height in meters, or null unless it is a plain number above 0 and at most max.
function freefallparse($text, $max) {
	$text = trim((string) $text);
	if ($text === '' || !is_numeric($text)) { return null; }
	$h = floatval($text);
	if (!is_finite($h) || $h <= 0 || $h > $max + 1e-9) { return null; }
	return $h;
}

//freefallscore(stuans, g, T, tol, [part])
//Use as the $answer of a String question. Returns the student's own answer when the fall time from that
//height is within tol seconds of T, so the string compare passes. Otherwise returns a value that can never
//equal the student's answer. Blank, non-numeric, zero, negative and above-range heights score nothing.
function freefallscore($stua, $g, $T, $tol, $part = null) {
	$stua = freefallpickanswer($stua, $part);
	$g = floatval($g);
	if ($g > 0) {
		$h = freefallparse($stua, freefallmaxheight($g, $T, $tol));
		if ($h !== null && abs(freefalltime($h, $g) - floatval($T)) <= max(0, floatval($tol)) + 1e-9) {
			return $stua;
		}
	}
	return 'wrong' . $stua;
}

//freefallsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): planet (name shown), g (m/s^2, default 9.8), target (T, seconds), tol (seconds),
//  title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole array also
//works when part is given), so the sim reopens at the student's saved height.
function freefallsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = freefallpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }

	$g = max(0.1, floatval($ops['g'] ?? 9.8));
	$T = max(0.1, floatval($ops['target'] ?? 2));
	$tol = max(0, floatval($ops['tol'] ?? 0.1));
	$step = freefallstep($g, $T, $tol);
	$max = freefallmaxheight($g, $T, $tol);
	$planet = trim(preg_replace('/[^A-Za-z0-9 .\-]/', '', (string) ($ops['planet'] ?? 'a planet')));
	if ($planet === '') { $planet = 'a planet'; }

	$cfg = array(
		'id' => 'f' . uniqid(),
		'qn' => $qn,
		'planet' => $planet,
		'g' => $g,
		'target' => $T,
		'tol' => $tol,
		'min' => $step,
		'max' => $max,
		'step' => $step,
		'init' => freefallparse($stua, $max),
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Free fall on %s. Gravitational acceleration is %s meters per second squared. An object is dropped from rest. Choose a release height from %s to %s meters so that it reaches the ground after %s seconds, give or take %s seconds. Set the height in the answer box or with the slider, then press Drop to watch it fall and see the fall time.',
		$planet, $g, $step, $max, $T, $tol);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="freefallsim" id="ffsim_' . $id . '" style="max-width:380px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="360" height="560" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.75em;align-items:center;margin:.5em 0">';
	$out .= '<label for="ffh_' . $id . '">' . $e(_('Release height')) . '</label>';
	$out .= '<input type="range" id="ffh_' . $id . '" min="' . $step . '" max="' . $max . '" step="' . $step . '" value="' . $step . '" style="flex:1 1 10em;min-width:8em"/>';
	$out .= '<output data-role="height" style="min-width:5em;font-variant-numeric:tabular-nums"></output>';
	$out .= '<button type="button" data-role="drop">' . $e(_('Drop')) . '</button>';
	$out .= '<span>' . $e(_('Clock')) . ' <output data-role="clock" style="font-variant-numeric:tabular-nums">0.00 s</output></span>';
	$out .= '</div>';
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:2.8em"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . freefallsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function freefallsimjs($json) {
	return '(function(c){
var root=document.getElementById("ffsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
root.setAttribute("data-drops","0");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var sl=root.querySelector("input[type=range]");
var btn=root.querySelector("[data-role=drop]");
var out=root.querySelector("[data-role=height]");
var clk=root.querySelector("[data-role=clock]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,L=62,TOP=34,BOT=34,CX=170,R=9;
var s=(H-TOP-BOT)/c.max;
function py(y){return H-BOT-y*s;}
function fmt(v){return String(Math.round(v*1000)/1000);}
function fall(h){return Math.sqrt(2*h/c.g);}
function num(t){t=String(t).trim();if(t===""||/[^0-9eE.+-]/.test(t)){return NaN;}return Number(t);}
function valid(v){return isFinite(v)&&v>0&&v<=c.max;}
function tickstep(){var raw=c.max/8,p=Math.pow(10,Math.floor(Math.log(raw)/Math.LN10)),m=raw/p;return (m<1.5?1:m<3.5?2:m<7.5?5:10)*p;}
var past=[],anim=null,height=c.max/2,syncing=false;
function scene(h,t){
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.font="12px sans-serif";ctx.lineWidth=1;
var st=tickstep(),y,i,p;
ctx.strokeStyle="#333";ctx.fillStyle="#333";ctx.textAlign="right";
ctx.beginPath();ctx.moveTo(L,py(0));ctx.lineTo(L,py(c.max));ctx.stroke();
for(y=0;y<=c.max+1e-9;y+=st){ctx.beginPath();ctx.moveTo(L-5,py(y));ctx.lineTo(L,py(y));ctx.stroke();ctx.fillText(String(Math.round(y*100)/100),L-8,py(y)+4);}
ctx.textAlign="left";ctx.fillText("height (m)",4,16);
ctx.textAlign="right";ctx.fillText("target "+fmt(c.target)+" s",W-8,16);ctx.fillText("clock "+t.toFixed(2)+" s",W-8,32);
ctx.strokeStyle="rgba(0,0,0,.15)";ctx.beginPath();ctx.moveTo(CX,py(0));ctx.lineTo(CX,py(c.max));ctx.stroke();
ctx.fillStyle="#7a5a30";ctx.fillRect(L,py(0),W-L-6,10);
ctx.strokeStyle="#333";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(L,py(0));ctx.lineTo(W-6,py(0));ctx.stroke();
ctx.lineWidth=1;ctx.font="11px sans-serif";ctx.textAlign="left";
for(i=0;i<past.length;i++){p=past[i];ctx.strokeStyle="rgba(80,80,200,.3)";ctx.fillStyle="rgba(80,80,200,.5)";ctx.beginPath();ctx.arc(CX+34,py(p.h)-4,4,0,6.2832);ctx.stroke();ctx.fillText(fmt(p.h)+" m, "+p.t.toFixed(2)+" s",CX+44,py(p.h));}
var by=py(h)-R;
ctx.fillStyle="#d7261e";ctx.beginPath();ctx.arc(CX,by,R,0,6.2832);ctx.fill();
cv.setAttribute("data-ball",(Math.round(CX*10)/10)+","+(Math.round(by*10)/10)+","+R);
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(h){if(!box){return;}syncing=true;box.value=fmt(h);fire(box,"input");fire(box,"change");syncing=false;}
function stop(){if(anim){cancelAnimationFrame(anim);anim=null;}}
function setHeight(h,write){
stop();
height=Math.min(c.max,Math.max(0,h));
sl.value=height;
out.textContent=fmt(height)+" m";
root.setAttribute("data-height",fmt(height));
clk.textContent="0.00 s";
if(write){writeBox(height);}
scene(height,0);
}
function drop(){
stop();
var h=height,Tf=fall(h),t0=null;
if(box&&fmt(num(box.value))!==fmt(h)){writeBox(h);}
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
function done(){anim=null;past.push({h:h,t:Tf});if(past.length>6){past.shift();}
root.setAttribute("data-drops",String(past.length));
scene(0,Tf);clk.textContent=Tf.toFixed(2)+" s";
stat.textContent="Dropped from "+fmt(h)+" m on "+c.planet+": it fell for "+Tf.toFixed(2)+" s. The target time is "+fmt(c.target)+" s, give or take "+fmt(c.tol)+" s.";}
stat.textContent="";
if(still){done();return;}
function frame(ts){if(t0===null){t0=ts;}var t=Math.min(Tf,(ts-t0)/1000);
scene(Math.max(0,h-0.5*c.g*t*t),t);clk.textContent=t.toFixed(2)+" s";
if(t<Tf){anim=requestAnimationFrame(frame);}else{done();}}
anim=requestAnimationFrame(frame);
}
sl.addEventListener("input",function(){stat.textContent="";setHeight(parseFloat(sl.value),true);});
btn.addEventListener("click",drop);
if(box){var onbox=function(){if(syncing){return;}var v=num(box.value);if(valid(v)){setHeight(v,false);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var bv=box?num(box.value):NaN,start;
if(valid(bv)){start=bv;}else if(c.init!==null&&valid(c.init)){start=c.init;}else{start=Math.round(c.max/2/c.step)*c.step;}
setHeight(start,false);
})(' . $json . ');';
}
