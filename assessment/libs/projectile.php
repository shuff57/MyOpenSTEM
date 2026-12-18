<?php
//Projectile launcher simulation
//
//An interactive, gradable simulation. The student sets a launch angle (slider,
//or by typing in the answer box), watches the projectile fly, and tries to hit
//a target. The browser only draws and animates. The server decides the score,
//using projrange(), from the angle stored in the answer box.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("projectile")
//$v0 = nonzerorand(15,25)       (launch speed, m/s)
//$th = rand(20,70)              (a hidden angle that guarantees the target is reachable)
//$target = round(projrange($v0,$th),0)
//$tol = max(1,round($target*.03,1))
//$stua = $stuanswers[$thisq]
//$sim = projsetup($stua,$thisq,null,array("v0"=>$v0,"target"=>$target,"tol"=>$tol))
//$answer = projscore($stua,$v0,$target,$tol)
//$showanswer = "Either ".implode(" or ",projangles($v0,$target))." degrees"
//
//Question text: put $sim and $answerbox where you want them.
//
//Both angles that reach a target (theta and 90-theta when the launcher is at
//ground level) score, because grading is by outcome, not by matching one angle.
//
//Anti-cheat: the correct angle is never sent to the browser. The page only gets
//v0, target, tolerance, height and g, which the student sees anyway.

global $allowedmacros;
array_push($allowedmacros, "projsetup", "projrange", "projangles", "projscore");

//projrange(v0, angle, [h, g])
//Horizontal distance (m) at which a projectile launched at angle (degrees) with
//speed v0 (m/s) from height h (m) lands on the ground. No air resistance.
function projrange($v0, $theta, $h = 0, $g = 9.8) {
	$v0 = floatval($v0); $h = floatval($h); $g = floatval($g);
	if ($g <= 0 || $v0 < 0 || $h < 0) { return 0; }
	$t = deg2rad(floatval($theta));
	$vy = $v0 * sin($t);
	return $v0 * cos($t) * ($vy + sqrt($vy * $vy + 2 * $g * $h)) / $g;
}

//projangles(v0, distance, [h, g])
//The launch angles (degrees, 0 to 90, rounded to 0.1) that land at distance.
//Returns an array of 0, 1 or 2 angles, smallest first. Empty if out of reach.
function projangles($v0, $dist, $h = 0, $g = 9.8) {
	$dist = floatval($dist);
	//range(theta) rises to a single maximum, then falls: find it, then bisect each side
	$lo = 0.0; $hi = 90.0;
	for ($i = 0; $i < 80; $i++) {
		$m1 = $lo + ($hi - $lo) / 3; $m2 = $hi - ($hi - $lo) / 3;
		if (projrange($v0, $m1, $h, $g) < projrange($v0, $m2, $h, $g)) { $lo = $m1; } else { $hi = $m2; }
	}
	$peak = ($lo + $hi) / 2;
	$maxr = projrange($v0, $peak, $h, $g);
	if ($dist > $maxr + 1e-9 || $dist < 0) { return array(); }
	$sides = array(array(0.0, $peak, true), array($peak, 90.0, false));
	$out = array();
	foreach ($sides as $s) {
		list($a, $b, $rising) = $s;
		$ra = projrange($v0, $a, $h, $g); $rb = projrange($v0, $b, $h, $g);
		if ($dist < min($ra, $rb) - 1e-9 || $dist > max($ra, $rb) + 1e-9) { continue; }
		for ($i = 0; $i < 80; $i++) {
			$m = ($a + $b) / 2;
			$above = projrange($v0, $m, $h, $g) > $dist;
			if ($above == $rising) { $b = $m; } else { $a = $m; }
		}
		$out[] = round(($a + $b) / 2, 1);
	}
	$out = array_values(array_unique($out));
	sort($out);
	return $out;
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an
//array indexed by part, so an array is only usable when told which part; guessing
//(taking the first element) would silently grade or restore the wrong part.
function projpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//projscore(stuans, v0, target, tol, [h, g, part])
//Use as the $answer of a String question. Returns the student's own answer when
//the angle in it lands within tol meters of target, so the string compare passes.
//Otherwise returns a value that can never equal the student's answer.
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass
//the whole $stuanswers[$thisq] array and the part number.
function projscore($stua, $v0, $target, $tol, $h = 0, $g = 9.8, $part = null) {
	$stua = projpickanswer($stua, $part);
	if ($stua !== '' && is_numeric($stua)) {
		$ang = floatval($stua);
		if ($ang >= 0 && $ang <= 90 && abs(projrange($v0, $ang, $h, $g) - floatval($target)) <= floatval($tol) + 1e-9) {
			return $stua;
		}
	}
	return 'wrong' . $stua;
}

//projsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): v0 (m/s), target (m from launcher), tol (m, half-width of the target zone),
//  h (launcher height, m, default 0), g (default 9.8), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole
//array also works when part is given), so the sim reopens at the student's saved angle.
function projsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = projpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }
	$init = null;
	if ($stua !== '' && is_numeric($stua) && floatval($stua) >= 0 && floatval($stua) <= 90) { $init = floatval($stua); }

	$cfg = array(
		'id' => 'p' . uniqid(),
		'qn' => $qn,
		'v0' => max(0.1, floatval($ops['v0'] ?? 20)),
		'h' => max(0, floatval($ops['h'] ?? 0)),
		'g' => max(0.1, floatval($ops['g'] ?? 9.8)),
		'target' => max(0, floatval($ops['target'] ?? 20)),
		'tol' => max(0, floatval($ops['tol'] ?? 1)),
		'init' => $init,
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Projectile launcher. Launch speed %s meters per second from a height of %s meters. The target is %s meters away, give or take %s meters. Set the launch angle in degrees, from 0 to 90, in the answer box or with the slider, then press Launch to see where it lands.',
		$cfg['v0'], $cfg['h'], $cfg['target'], $cfg['tol']);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="projsim" id="projsim_' . $id . '" style="max-width:640px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="640" height="280" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.75em;align-items:center;margin:.5em 0">';
	$out .= '<label for="projang_' . $id . '">' . $e(_('Launch angle')) . '</label>';
	$out .= '<input type="range" id="projang_' . $id . '" min="0" max="90" step="0.5" value="45" style="flex:1 1 10em;min-width:8em"/>';
	$out .= '<output data-role="angle" style="min-width:4.5em;font-variant-numeric:tabular-nums">45&deg;</output>';
	$out .= '<button type="button" data-role="launch">' . $e(_('Launch')) . '</button>';
	$out .= '</div>';
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:1.4em"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . projsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function projsimjs($json) {
	return '(function(c){
var root=document.getElementById("projsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var sl=root.querySelector("input[type=range]");
var btn=root.querySelector("[data-role=launch]");
var out=root.querySelector("[data-role=angle]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,L=44,R=14,T=14,B=30;
var rmax=(c.v0/c.g)*Math.sqrt(c.v0*c.v0+2*c.g*c.h);
var xmax=Math.max(rmax,c.target+c.tol)*1.06;
var ymax=Math.max(c.h+c.v0*c.v0/(2*c.g),1)*1.06;
var s=Math.min((W-L-R)/xmax,(H-T-B)/ymax);
function px(x){return L+x*s;}
function py(y){return H-B-y*s;}
function rad(a){return a*Math.PI/180;}
function flight(a){var vy=c.v0*Math.sin(rad(a));return (vy+Math.sqrt(vy*vy+2*c.g*c.h))/c.g;}
function pos(a,t){return [c.v0*Math.cos(rad(a))*t,c.h+c.v0*Math.sin(rad(a))*t-0.5*c.g*t*t];}
function path(a){var T2=flight(a),n=80,p=[],i;for(i=0;i<=n;i++){p.push(pos(a,T2*i/n));}return p;}
function fmt(a){return String(Math.round(a*10)/10);}
function tickstep(){var raw=xmax/6,p=Math.pow(10,Math.floor(Math.log(raw)/Math.LN10)),m=raw/p;return (m<1.5?1:m<3.5?2:m<7.5?5:10)*p;}
var past=[],cur=null,anim=null,angle=45,syncing=false;
function scene(a,upto){
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.strokeStyle="#333";ctx.fillStyle="#333";ctx.lineWidth=1;ctx.font="12px sans-serif";ctx.textAlign="center";
var st=tickstep(),x;
for(x=0;x<=xmax;x+=st){ctx.beginPath();ctx.moveTo(px(x),py(0));ctx.lineTo(px(x),py(0)+5);ctx.stroke();ctx.fillText(String(Math.round(x*100)/100),px(x),py(0)+18);}
ctx.textAlign="right";ctx.fillText("m",W-R,H-4);
ctx.fillStyle="rgba(60,170,90,.35)";
var tx0=Math.max(0,c.target-c.tol);
ctx.fillRect(px(tx0),py(0)-8,(c.target+c.tol-tx0)*s,8);
ctx.fillStyle="#1a7f37";ctx.fillRect(px(c.target)-1,py(0)-16,2,16);
ctx.strokeStyle="#333";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(L-8,py(0));ctx.lineTo(W-R,py(0));ctx.stroke();
if(c.h>0){ctx.fillStyle="#999";ctx.fillRect(px(0)-14,py(c.h),14,c.h*s);}
var i,p;
ctx.lineWidth=1.5;
for(i=0;i<past.length;i++){p=past[i];ctx.strokeStyle="rgba(80,80,200,.25)";ctx.beginPath();ctx.moveTo(px(p[0][0]),py(p[0][1]));for(var j=1;j<p.length;j++){ctx.lineTo(px(p[j][0]),py(p[j][1]));}ctx.stroke();}
if(cur){ctx.strokeStyle="#2a4bd7";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(px(cur[0][0]),py(cur[0][1]));for(i=1;i<=upto&&i<cur.length;i++){ctx.lineTo(px(cur[i][0]),py(cur[i][1]));}ctx.stroke();
var q=cur[Math.min(upto,cur.length-1)];ctx.fillStyle="#d7261e";ctx.beginPath();ctx.arc(px(q[0]),py(q[1]),5,0,6.2832);ctx.fill();}
var bx=px(0),by=py(c.h);
ctx.strokeStyle="#222";ctx.lineWidth=6;ctx.lineCap="round";ctx.beginPath();ctx.moveTo(bx,by);ctx.lineTo(bx+30*Math.cos(rad(a)),by-30*Math.sin(rad(a)));ctx.stroke();ctx.lineCap="butt";
ctx.fillStyle="#222";ctx.beginPath();ctx.arc(bx,by,7,0,6.2832);ctx.fill();
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(a){if(!box){return;}syncing=true;box.value=fmt(a);fire(box,"input");fire(box,"change");syncing=false;}
function setAngle(a,write){angle=Math.min(90,Math.max(0,a));sl.value=angle;out.textContent=fmt(angle)+"\u00b0";if(write){writeBox(angle);}if(!anim){cur=null;scene(angle,0);}}
function stop(){if(anim){cancelAnimationFrame(anim);anim=null;}}
function launch(){
stop();
var a=angle,p=path(a),Tf=flight(a),dur=Math.min(3.5,Math.max(1.5,Tf))*1000,t0=null;
var land=pos(a,Tf)[0];
writeBox(a);
cur=p;
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
function done(){anim=null;past.push(p);if(past.length>5){past.shift();}
cur=p;scene(angle,p.length);cur=null;
stat.textContent="Launched at "+fmt(a)+"\u00b0: landed "+fmt(land)+" m from the launcher.";}
if(still){done();return;}
stat.textContent="";
function frame(ts){if(t0===null){t0=ts;}var f=Math.min(1,(ts-t0)/dur);scene(a,Math.floor(f*(p.length-1)));if(f<1){anim=requestAnimationFrame(frame);}else{done();}}
anim=requestAnimationFrame(frame);
}
sl.addEventListener("input",function(){stat.textContent="";setAngle(parseFloat(sl.value),true);});
btn.addEventListener("click",launch);
if(box){var onbox=function(){if(syncing){return;}var v=parseFloat(box.value);if(isFinite(v)&&v>=0&&v<=90){setAngle(v,false);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var start=null;
if(box&&box.value!==""&&isFinite(parseFloat(box.value))){start=parseFloat(box.value);}else if(c.init!==null){start=c.init;}
if(start!==null&&start>=0&&start<=90){setAngle(start,false);}else{setAngle(45,false);}
})(' . $json . ');';
}
