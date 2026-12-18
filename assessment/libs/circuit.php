<?php
//Series and parallel circuit simulation
//
//An interactive, gradable simulation. The student has a battery and a handful of resistors and
//wires them up by toggling each resistor between the series chain and the parallel bank. An
//ammeter shows the current. The goal is a target current. The browser only draws. The server
//decides the score, with circuitscore(), from the wiring stored in the answer box.
//
//The answer box holds the wiring as text, for example   S:10,22|P:47,100
//S lists the resistors in the series chain, P the ones in the parallel bank. Either list may be
//empty (S:10,22,47|P:). The order inside a list does not matter and spaces are ignored. Every
//resistor has to appear exactly once.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("circuit")
//$prob = circuitproblem(rand(1,1000000))
//$V = $prob[0]
//$R = $prob[1]
//$target = $prob[2]
//$tol = $prob[3]
//$stua = $stuanswers[$thisq]
//$sim = circuitsetup($stua,$thisq,null,array("V"=>$V,"R"=>$R,"target"=>$target,"tol"=>$tol))
//$answer = circuitscore($stua,$V,$R,$target,$tol)
//$showanswer = "For example ".circuitexample($V,$R,$target,$tol)
//
//Grading is by outcome: any wiring that gives the target current within the tolerance scores,
//not one stored arrangement. The hidden wiring that the target was made from is never sent to
//the browser. The page only gets the battery, the resistor values, the target and the tolerance,
//which the student sees anyway.

global $allowedmacros;
array_push($allowedmacros, "circuitsetup", "circuitscore", "circuitcurrent", "circuitproblem", "circuitparse", "circuitexample");

//circuitcurrent(V, series, parallel)
//The current (amps) a battery of V volts drives through the series resistors (an array of ohm
//values) in line with the parallel bank (another array). R = sum(series) + 1/sum(1/r) for the
//bank, I = V/R. Returns 0 for a nonpositive value or an empty circuit.
function circuitcurrent($V, $S, $P) {
	$V = floatval($V);
	if (!is_array($S)) { $S = array(); }
	if (!is_array($P)) { $P = array(); }
	$r = 0.0;
	foreach ($S as $x) {
		$x = floatval($x);
		if ($x <= 0) { return 0; }
		$r += $x;
	}
	if (count($P) > 0) {
		$g = 0.0;
		foreach ($P as $x) {
			$x = floatval($x);
			if ($x <= 0) { return 0; }
			$g += 1 / $x;
		}
		$r += 1 / $g;
	}
	if ($r <= 0 || $V <= 0) { return 0; }
	return $V / $r;
}

//A resistor value token: digits with at most one decimal point, positive. Mirrors the browser.
function circuitnum($t) {
	if (!preg_match('/^[0-9]+(\.[0-9]+)?$/D', $t)) { return null; }
	$v = floatval($t);
	return $v > 0 ? $v : null;
}

//circuitparse(text, [resistors])
//Reads a wiring string such as "S:10,22|P:47,100" into array('S' => array(10, 22), 'P' => array(47, 100)).
//Returns null for anything malformed. Given the array of resistor values, it also returns null
//unless the listed values are exactly those resistors, each used once. Case and spaces are ignored.
//Only the characters digits . , : | space S P are accepted.
function circuitparse($str, $R = null) {
	if (!is_string($str)) { return null; }
	$s = trim($str, ' ');
	if (strlen($s) > 200) { return null; }
	if (!preg_match('/^[0-9.,:| SsPp]*$/D', $s)) { return null; }
	$parts = explode('|', $s);
	if (count($parts) != 2) { return null; }
	$lists = array();
	foreach ($parts as $p) {
		$p = trim($p, ' ');
		$tag = strtoupper(substr($p, 0, 1));
		if (($tag !== 'S' && $tag !== 'P') || isset($lists[$tag])) { return null; }
		$rest = trim(substr($p, 1), ' ');
		if (substr($rest, 0, 1) !== ':') { return null; }
		$rest = trim(substr($rest, 1), ' ');
		$vals = array();
		if ($rest !== '') {
			foreach (explode(',', $rest) as $t) {
				$v = circuitnum(trim($t, ' '));
				if ($v === null) { return null; }
				$vals[] = $v;
			}
		}
		$lists[$tag] = $vals;
	}
	if ($R !== null) {
		if (!is_array($R)) { return null; }
		$pool = array_map('floatval', array_values($R));
		foreach (array_merge($lists['S'], $lists['P']) as $v) {
			$found = false;
			foreach ($pool as $j => $r) {
				if (abs($r - $v) <= 1e-9 * max(1, abs($r))) { unset($pool[$j]); $found = true; break; }
			}
			if (!$found) { return null; }
		}
		if (count($pool) > 0) { return null; }
	}
	return $lists;
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an array
//indexed by part, so an array is only usable when told which part (never guess the first element).
function circuitpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//circuitscore(stuans, V, resistors, target, tol, [part])
//Use as the $answer of a String question. Returns the student's own answer when it uses every
//resistor exactly once and the resulting current is within tol amps of target, so the string
//compare passes. Otherwise returns a value that can never equal the student's answer.
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass the whole
//$stuanswers[$thisq] array and the part number.
function circuitscore($stua, $V, $R, $target, $tol, $part = null) {
	$stua = circuitpickanswer($stua, $part);
	if ($stua !== '' && is_array($R)) {
		$w = circuitparse($stua, $R);
		if ($w !== null) {
			$i = circuitcurrent($V, $w['S'], $w['P']);
			if ($i > 0 && abs($i - floatval($target)) <= floatval($tol) + 1e-9) {
				return $stua;
			}
		}
	}
	return 'wrong' . $stua;
}

//Splits the resistors by a bit mask: bit i set puts resistor i in the parallel bank.
function circuitsplit($R, $mask) {
	$S = array(); $P = array();
	$R = array_values($R);
	foreach ($R as $i => $r) {
		if (($mask >> $i) & 1) { $P[] = $r; } else { $S[] = $r; }
	}
	return array($S, $P);
}

//How many of the 2^n wirings (by resistor, so equal values count separately) reach the target.
function circuitcount($V, $R, $target, $tol) {
	$n = count($R); $c = 0;
	for ($m = 0; $m < (1 << $n); $m++) {
		list($S, $P) = circuitsplit($R, $m);
		if (abs(circuitcurrent($V, $S, $P) - floatval($target)) <= floatval($tol) + 1e-9) { $c++; }
	}
	return $c;
}

//Formats the wiring as the answer box text. Values print the way the browser prints them.
function circuitwrite($S, $P) {
	$f = function ($x) { return rtrim(rtrim(sprintf('%.6F', floatval($x)), '0'), '.'); };
	return 'S:' . implode(',', array_map($f, $S)) . '|P:' . implode(',', array_map($f, $P));
}

//circuitexample(V, resistors, target, tol)
//One wiring that reaches the target, as answer box text. For $showanswer. Deterministic.
function circuitexample($V, $R, $target, $tol) {
	$n = count($R);
	for ($m = 0; $m < (1 << $n); $m++) {
		list($S, $P) = circuitsplit($R, $m);
		if (abs(circuitcurrent($V, $S, $P) - floatval($target)) <= floatval($tol) + 1e-9) { return circuitwrite($S, $P); }
	}
	return '';
}

//A small private generator, so the problem depends on the one integer the question engine drew
//and on nothing else (the control code runs again when the answer is scored).
function circuitnext(&$s, $m) {
	$s = ($s * 1103515245 + 12345) & 0x7fffffff;
	return ($s >> 8) % $m;
}

//circuitproblem(seed)
//Draws a problem from one integer, for example circuitproblem(rand(1,1000000)).
//Returns array(volts, resistors, target, tol): a battery of 6, 9 or 12 V, 3 or 4 resistors drawn
//from 10, 15, 22, 33, 47, 68, 100 ohms (sorted, so the order gives nothing away), and a target
//current rounded to 0.01 A made from a hidden random wiring, so a solution always exists.
//tol = max(0.01, 2% of the target). The draw is repeated until the problem is a real puzzle:
//the resistors are not all equal, the starting all-series wiring does not already reach the
//target, and no more than half of the wirings do.
function circuitproblem($seed) {
	$s = intval(abs(intval($seed)) % 2147483647);
	circuitnext($s, 2); circuitnext($s, 2); circuitnext($s, 2);
	$pool = array(10, 15, 22, 33, 47, 68, 100);
	$volts = array(6, 9, 12);
	for ($try = 0; $try < 300; $try++) {
		$V = $volts[circuitnext($s, 3)];
		$n = 3 + circuitnext($s, 2);
		$R = array();
		for ($i = 0; $i < $n; $i++) { $R[] = $pool[circuitnext($s, count($pool))]; }
		if (count(array_unique($R)) < 2) { continue; }
		sort($R);
		$np = ($n == 3) ? 2 : 2 + circuitnext($s, 2);
		$perm = range(0, $n - 1);
		for ($i = $n - 1; $i >= 1; $i--) {
			$j = circuitnext($s, $i + 1);
			$t = $perm[$i]; $perm[$i] = $perm[$j]; $perm[$j] = $t;
		}
		$S = array(); $P = array();
		for ($i = 0; $i < $n; $i++) {
			if ($i < $np) { $P[] = $R[$perm[$i]]; } else { $S[] = $R[$perm[$i]]; }
		}
		$target = round(circuitcurrent($V, $S, $P), 2);
		if ($target < 0.01) { continue; }
		$tol = max(0.01, round(0.02 * $target, 3));
		if (abs(circuitcurrent($V, $R, array()) - $target) <= $tol + 1e-9) { continue; }
		if (2 * circuitcount($V, $R, $target, $tol) > (1 << $n)) { continue; }
		return array($V, $R, $target, $tol);
	}
	$R = array(10, 22, 47, 100);
	$target = round(circuitcurrent(12, array(10, 22), array(47, 100)), 2);
	return array(12, $R, $target, max(0.01, round(0.02 * $target, 3)));
}

//A number for the page text: no trailing zeros, no locale commas.
function circuitfmt($x) {
	return rtrim(rtrim(sprintf('%.4F', floatval($x)), '0'), '.');
}

//circuitsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): V (battery volts), R (array of resistor ohm values, 1 to 8 of them),
//  target (amps), tol (amps, half-width of the target band), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole
//array also works when part is given), so the sim reopens at the student's saved wiring.
function circuitsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = circuitpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }

	$R = array();
	if (isset($ops['R']) && is_array($ops['R'])) {
		foreach (array_slice(array_values($ops['R']), 0, 8) as $r) {
			if (floatval($r) > 0) { $R[] = floatval($r); }
		}
	}
	if (count($R) == 0) { $R = array(10.0, 22.0, 47.0); }
	$init = (circuitparse($stua, $R) !== null) ? $stua : null;

	$cfg = array(
		'id' => 'c' . uniqid(),
		'qn' => $qn,
		'V' => max(0.1, floatval($ops['V'] ?? 9)),
		'R' => $R,
		'target' => max(0, floatval($ops['target'] ?? 0.1)),
		'tol' => max(0, floatval($ops['tol'] ?? 0.01)),
		'init' => $init,
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Circuit puzzle. Battery: %s volts. Resistors (ohms): %s. Target current: %s amps, give or take %s amps. Wire every resistor exactly once, either in the series chain or in the parallel bank, so that the ammeter reads the target current. Use the resistor buttons to move a resistor between series and parallel, or type the wiring in the answer box as S: the series resistors, then a bar, then P: the parallel resistors, with the resistor values in ohms separated by commas, like S:r1,r2|P:r3.',
		circuitfmt($cfg['V']), implode(', ', array_map('circuitfmt', $R)), circuitfmt($cfg['target']), circuitfmt($cfg['tol']));

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="circsim" id="circsim_' . $id . '" style="max-width:640px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="640" height="300" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div role="group" aria-label="' . $e(_('Resistors')) . '" style="display:flex;flex-wrap:wrap;gap:.5em;margin:.5em 0">';
	foreach ($R as $i => $r) {
		$v = circuitfmt($r);
		$out .= '<button type="button" data-role="res" data-i="' . intval($i) . '" data-group="S" aria-pressed="false"'
			. ' aria-label="' . $e(sprintf(_('%s ohm resistor, in the parallel bank'), $v)) . '"'
			. ' style="min-width:6em;padding:.4em .7em;border:2px solid #2a4bd7;border-radius:6px;background:#e8f0ff;color:#111;cursor:pointer">'
			. $e($v) . ' &Omega;<br/><small data-role="where">' . $e(_('series')) . '</small></button>';
	}
	$out .= '</div>';
	$out .= '<div style="margin:.25em 0">' . $e(_('Ammeter')) . ': <output data-role="ammeter" style="font-variant-numeric:tabular-nums;font-weight:bold">0 A</output></div>';
	$out .= '<div data-role="status" role="status" aria-live="polite" class="sr-only"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . circuitjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and double-slash comments, because question text goes
//through interpolation and AsciiMath processing.
function circuitjs($json) {
	return '(function(c){
var root=document.getElementById("circsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var btns=root.querySelectorAll("[data-role=res]");
var amm=root.querySelector("[data-role=ammeter]");
var stat=root.querySelector("[data-role=status]");
var box=document.getElementById("qn"+c.qn);
var n=c.R.length,grp=[],syncing=false,i;
function num(v){return String(Math.round(v*1000000)/1000000);}
function trim(s){var a=0,b=s.length;while(a<b&&s.charAt(a)===" "){a++;}while(b>a&&s.charAt(b-1)===" "){b--;}return s.substring(a,b);}
function isnum(t){var d=0,k,ch;if(!t.length){return false;}for(k=0;k<t.length;k++){ch=t.charAt(k);if(ch==="."){d++;}else if(ch<"0"||ch>"9"){return false;}}return d<=1&&t.charAt(0)!=="."&&t.charAt(t.length-1)!=="."&&parseFloat(t)>0;}
function same(a,b){return Math.abs(a-b)<=1e-9*Math.max(1,Math.abs(b));}
function parse(str){
var s=trim(String(str)),k,t,p,tag,rest,toks,lists={},parts,g=[],used=[],placed=0,j;
if(s.length>200){return null;}
for(k=0;k<s.length;k++){if("0123456789.,:| SsPp".indexOf(s.charAt(k))<0){return null;}}
parts=s.split("|");
if(parts.length!==2){return null;}
for(k=0;k<2;k++){
p=trim(parts[k]);tag=p.charAt(0).toUpperCase();
if((tag!=="S"&&tag!=="P")||lists[tag]){return null;}
rest=trim(p.substring(1));
if(rest.charAt(0)!==":"){return null;}
rest=trim(rest.substring(1));
toks=rest===""?[]:rest.split(",");
for(t=0;t<toks.length;t++){toks[t]=trim(toks[t]);if(!isnum(toks[t])){return null;}}
lists[tag]=toks;
}
for(k=0;k<n;k++){g.push(0);used.push(false);}
function place(list,val){
var a,b,v;
for(a=0;a<list.length;a++){
v=parseFloat(list[a]);
for(b=0;b<n;b++){if(!used[b]&&same(c.R[b],v)){used[b]=true;g[b]=val;placed++;break;}}
if(b===n){return false;}
}
return true;
}
if(!place(lists.S,0)||!place(lists.P,1)||placed!==n){return null;}
return g;
}
function current(){var sm=0,gs=0,np=0,k,r;for(k=0;k<n;k++){if(grp[k]){gs+=1/c.R[k];np++;}else{sm+=c.R[k];}}r=sm+(np?1/gs:0);return r>0?c.V/r:0;}
function groups(){var a=[],b=[],k;for(k=0;k<n;k++){(grp[k]?b:a).push(num(c.R[k]));}return [a,b];}
function toStr(){var l=groups();return "S:"+l[0].join(",")+"|P:"+l[1].join(",");}
var OHM="\u03a9";
function zig(x0,y0,x1,y1){
var dx=x1-x0,dy=y1-y0,len=Math.sqrt(dx*dx+dy*dy),ux=dx/len,uy=dy/len,px=-uy,py=ux,k,sgn,pts=[[x0,y0]];
for(k=0;k<6;k++){sgn=(k%2===0)?1:-1;pts.push([x0+ux*len*(k+0.5)/6+px*9*sgn,y0+uy*len*(k+0.5)/6+py*9*sgn]);}
pts.push([x1,y1]);
ctx.beginPath();ctx.moveTo(pts[0][0],pts[0][1]);for(k=1;k<pts.length;k++){ctx.lineTo(pts[k][0],pts[k][1]);}ctx.stroke();
}
function wire(x0,y0,x1,y1){ctx.beginPath();ctx.moveTo(x0,y0);ctx.lineTo(x1,y1);ctx.stroke();}
function dot(x,y){ctx.beginPath();ctx.arc(x,y,3.5,0,6.2832);ctx.fill();}
function draw(){
var W=cv.width,H=cv.height,ser=[],par=[],k;
for(k=0;k<n;k++){(grp[k]?par:ser).push(k);}
ctx.clearRect(0,0,W,H);ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
ctx.strokeStyle="#222";ctx.fillStyle="#222";ctx.lineWidth=2;ctx.lineJoin="round";ctx.font="14px sans-serif";
var yt=84,yb=244,xl=60,x0=110,slot=Math.min(130,500/Math.max(1,n));
var sw=ser.length*slot,pw=par.length*slot,xe=x0+sw+pw,cx,ym=(yt+yb)/2;
wire(xl,yt,xe,yt);wire(xl,yb,xe,yb);wire(xe,yt,xe,yb);
wire(xl,yt,xl,108);wire(xl,130,xl,173);wire(xl,207,xl,yb);
ctx.lineWidth=3;wire(xl-18,114,xl+18,114);ctx.lineWidth=6;wire(xl-10,124,xl+10,124);ctx.lineWidth=2;
ctx.textAlign="left";ctx.fillText("+",xl+22,112);ctx.fillText(num(c.V)+" V",xl+22,134);
ctx.fillStyle="#fff";ctx.beginPath();ctx.arc(xl,190,17,0,6.2832);ctx.fill();ctx.stroke();
ctx.fillStyle="#222";ctx.textAlign="center";ctx.fillText("A",xl,195);
ctx.textAlign="left";ctx.fillText(current().toFixed(3)+" A",xl+24,195);
for(k=0;k<ser.length;k++){
cx=x0+(k+0.5)*slot;
ctx.fillStyle="#fff";ctx.fillRect(cx-35,yt-12,70,24);
ctx.strokeStyle="#2a4bd7";zig(cx-35,yt,cx+35,yt);ctx.strokeStyle="#222";
ctx.fillStyle="#2a4bd7";ctx.textAlign="center";ctx.fillText(num(c.R[ser[k]])+" "+OHM,cx,yt-18);
}
for(k=0;k<par.length;k++){
cx=x0+sw+(k+0.5)*slot;
wire(cx,yt,cx,yb);
ctx.fillStyle="#fff";ctx.fillRect(cx-12,ym-35,24,70);
ctx.strokeStyle="#c25a00";zig(cx,ym-35,cx,ym+35);ctx.strokeStyle="#222";
ctx.fillStyle="#c25a00";ctx.textAlign="left";ctx.fillText(num(c.R[par[k]])+" "+OHM,cx+14,ym+5);
ctx.fillStyle="#222";dot(cx,yt);dot(cx,yb);
}
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(s){if(!box){return;}syncing=true;box.value=s;fire(box,"input");fire(box,"change");syncing=false;}
function sync(write){
var k,I=current(),l=groups(),b,w;
for(k=0;k<n;k++){
b=btns[k];w=b.querySelector("[data-role=where]");
b.setAttribute("aria-pressed",grp[k]?"true":"false");
b.setAttribute("data-group",grp[k]?"P":"S");
w.textContent=grp[k]?"parallel":"series";
b.style.background=grp[k]?"#fff1e0":"#e8f0ff";
b.style.borderColor=grp[k]?"#c25a00":"#2a4bd7";
}
amm.textContent=I.toFixed(3)+" A";
stat.textContent="Ammeter reads "+I.toFixed(3)+" amps. Series: "+(l[0].length?l[0].join(", "):"none")+". Parallel: "+(l[1].length?l[1].join(", "):"none")+".";
draw();
if(write){writeBox(toStr());}
}
for(i=0;i<n;i++){(function(k){btns[k].addEventListener("click",function(){grp[k]=grp[k]?0:1;sync(true);});})(i);}
if(box){var onbox=function(){if(syncing){return;}var g=parse(box.value);if(g){grp=g;sync(false);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var start=null;
if(box&&box.value!==""){start=parse(box.value);}
if(!start&&c.init){start=parse(c.init);}
if(start){grp=start;}else{for(i=0;i<n;i++){grp.push(0);}}
sync(false);
})(' . $json . ');';
}
