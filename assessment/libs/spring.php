<?php
//Hanging spring simulation
//
//An interactive, gradable simulation. A spring hangs beside a ruler (in cm). The student hangs mass
//tokens (50 g, 100 g, 200 g) on it, watches it stretch and bounce to rest, and tries to bring the
//hook to a marked target line. The browser only draws and animates. The server decides the score,
//using springstretch(), from the total mass in grams stored in the answer box.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("spring")
//$k = randfrom("10,20,25,40,50")      (spring constant, N/m)
//$g = 9.8
//$hidden = 50*rand(1,16)              (a hidden total, a multiple of 50 g, so the buttons can always reach the target)
//$target = round(springstretch($hidden,$k,$g),1)
//$tol = 0.2
//$stua = $stuanswers[$thisq]
//$sim = springsetup($stua,$thisq,null,array("k"=>$k,"g"=>$g,"target"=>$target,"tol"=>$tol))
//$answer = springscore($stua,$k,$target,$tol,$g)
//$showanswer = "Hang ".$hidden." g (".springbreakdown($hidden).")"
//
//Question text: put $sim and $answerbox where you want them.
//
//Grading is by outcome: any total mass whose stretch lands within tol cm of the target scores, however
//it was made from tokens. The correct total is never sent to the browser. The page only gets k, g,
//the target line and the tolerance, which the student sees anyway.

global $allowedmacros;
array_push($allowedmacros, "springsetup", "springscore", "springstretch", "springmass", "springmassrange", "springbreakdown");

//The most mass the hook can hold, in grams.
function springcap() {
	return 1000;
}

//springstretch(m_grams, k, [g])
//Equilibrium stretch in cm of a spring with constant k (N/m) holding m grams: x = m*g/k, with m in kg,
//reported in cm. Returns 0 for a non-positive k or g.
function springstretch($m, $k, $g = 9.8) {
	$m = floatval($m); $k = floatval($k); $g = floatval($g);
	if ($k <= 0 || $g <= 0) { return 0; }
	return ($m / 1000) * $g / $k * 100;
}

//springmass(x_cm, k, [g])
//The mass in grams that stretches the spring x_cm. The inverse of springstretch.
function springmass($x, $k, $g = 9.8) {
	$k = floatval($k); $g = floatval($g);
	if ($k <= 0 || $g <= 0) { return 0; }
	return (floatval($x) / 100) * $k / $g * 1000;
}

//springmassrange(target_cm, tol_cm, k, [g])
//array(lo, hi): the totals in grams, limited to 0 to 1000, that stretch the spring within tol of the target.
function springmassrange($target, $tol, $k, $g = 9.8) {
	$lo = springmass(floatval($target) - floatval($tol), $k, $g);
	$hi = springmass(floatval($target) + floatval($tol), $k, $g);
	return array(max(0, round($lo, 1)), min(springcap(), round($hi, 1)));
}

//springbreakdown(m_grams)
//The tokens the sim shows for a total, as text: 200s, then 100s, then 50s, then any remainder as extra mass.
//For example 350 gives "200 g + 100 g + 50 g" and 123.4 gives "100 g + 23.4 g extra".
function springbreakdown($m) {
	$m = floatval($m);
	if ($m <= 0) { return '0 g'; }
	$parts = array();
	foreach (array(200, 100, 50) as $t) {
		$n = floor($m / $t + 1e-9);
		for ($i = 0; $i < $n; $i++) { $parts[] = $t . ' g'; }
		$m -= $n * $t;
	}
	$m = round($m, 3);
	if ($m > 0) { $parts[] = $m . ' g extra'; }
	return implode(' + ', $parts);
}

//The saved answer as a trimmed string. A multipart question's $stuanswers[$thisq] is an
//array indexed by part, so an array is only usable when told which part; guessing
//(taking the first element) would silently grade or restore the wrong part.
function springpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? trim((string) $stua) : '';
}

//The total mass in grams a typed or saved answer means, or null if it is not a plain number from 0 to the cap.
//Letters other than an exponent, a sign or a decimal point are rejected, so "350abc", "0x15E" and "INF" are junk.
function springparse($s) {
	$s = springpickanswer($s, null);
	if ($s === '' || !preg_match('/^[0-9eE.+\-]+$/', $s) || !is_numeric($s)) { return null; }
	$m = floatval($s);
	if (!is_finite($m) || $m < 0 || $m > springcap()) { return null; }
	return $m;
}

//springscore(stuans, k, target, tol, [g, part])
//Use as the $answer of a String question. Returns the student's own answer when the total mass in it
//stretches the spring to within tol cm of the target, so the string compare passes. Otherwise returns a
//value that can never equal the student's answer.
//In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass
//the whole $stuanswers[$thisq] array and the part number.
function springscore($stua, $k, $target, $tol, $g = 9.8, $part = null) {
	$stua = springpickanswer($stua, $part);
	$m = springparse($stua);
	if ($m !== null && floatval($k) > 0 && floatval($g) > 0
		&& abs(springstretch($m, $k, $g) - floatval($target)) <= floatval($tol) + 1e-9) {
		return $stua;
	}
	return 'wrong' . $stua;
}

//springsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): k (spring constant, N/m), g (default 9.8), target (stretch in cm of the target line),
//  tol (cm, half-width of the target zone), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole
//array also works when part is given), so the sim reopens at the student's saved total.
function springsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = springpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }

	$cfg = array(
		'id' => 's' . uniqid(),
		'qn' => $qn,
		'k' => max(0.1, floatval($ops['k'] ?? 20)),
		'g' => max(0.1, floatval($ops['g'] ?? 9.8)),
		'target' => max(0, floatval($ops['target'] ?? 10)),
		'tol' => max(0, floatval($ops['tol'] ?? 0.2)),
		'cap' => springcap(),
		'init' => springparse($stua),
	);
	$desc = isset($ops['title']) ? (string) $ops['title'] : sprintf(
		'Hanging spring. The spring constant is %s newtons per meter and g is %s meters per second squared. The target line is at a stretch of %s centimeters, give or take %s centimeters, on the ruler. Hang mass tokens of 50, 100 or 200 grams on the hook, up to %s grams in all, or type the total mass in grams in the answer box. The ruler reading shows how far the spring has stretched.',
		$cfg['k'], $cfg['g'], $cfg['target'], $cfg['tol'], $cfg['cap']);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };

	$out = '<div class="springsim" id="springsim_' . $id . '" style="max-width:520px">';
	$out .= '<div class="sr-only">' . $e($desc) . '</div>';
	$out .= '<canvas width="520" height="600" aria-hidden="true" style="width:100%;height:auto;background:#fff;border:1px solid #888;border-radius:4px;display:block"></canvas>';
	$out .= '<div role="group" aria-label="' . $e(_('Mass tokens')) . '" style="display:flex;flex-wrap:wrap;gap:.5em;align-items:center;margin:.5em 0">';
	foreach (array(50, 100, 200) as $w) {
		$out .= '<button type="button" data-add="' . $w . '" aria-label="' . $e(sprintf(_('Add a %d gram token'), $w)) . '">+' . $w . ' g</button>';
	}
	$out .= '<button type="button" data-role="undo">' . $e(_('Remove last')) . '</button>';
	$out .= '<button type="button" data-role="clear">' . $e(_('Clear')) . '</button>';
	$out .= '</div>';
	$out .= '<div style="margin:.25em 0">' . $e(_('Total mass:')) . ' <output data-role="mass" style="font-variant-numeric:tabular-nums">0 g</output>';
	$out .= ' <span data-role="breakdown" style="color:#444"></span></div>';
	$out .= '<div style="margin:.25em 0">' . $e(_('Ruler reading:')) . ' <output data-role="reading" style="font-variant-numeric:tabular-nums">0.00 cm</output></div>';
	//Reserve three lines, with a fixed line height: the sentence is written when the bounce ends, and on a phone-width window
	//a full hook (or a full hook with a remainder) wraps to three lines. A one-line box grew by two rows then, moving the
	//Submit button under a student who was reaching for it.
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:4.2em;line-height:1.4"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . springsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function springsimjs($json) {
	return '(function(c){
var root=document.getElementById("springsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var cv=root.querySelector("canvas"),ctx=cv.getContext("2d");
var outMass=root.querySelector("[data-role=mass]"),outBreak=root.querySelector("[data-role=breakdown]");
var outRead=root.querySelector("[data-role=reading]"),stat=root.querySelector("[data-role=status]");
var addBtns=root.querySelectorAll("[data-add]");
var undoBtn=root.querySelector("[data-role=undo]"),clearBtn=root.querySelector("[data-role=clear]");
var box=document.getElementById("qn"+c.qn);
var W=cv.width,H=cv.height,CX=150,TOP=16,BAR=10,LNAT=60,RX=300,PXG=0.14;
var Y0=TOP+BAR+LNAT;
var xfull=Math.max(c.cap*c.g/(10*c.k),c.target+c.tol);
var avail=H-12-Y0-12-PXG*c.cap;
var s=avail/(xfull*1.12);
var minx=-0.6*LNAT/s;
var COLORS={"50":"#7fb2e5","100":"#f2b14b","200":"#e0786b"};
var tokens=[],extra=0,shown=0,anim=null,syncing=false;
function total(){var t=extra,i;for(i=0;i<tokens.length;i++){t+=tokens[i];}return Math.round(t*1000)/1000;}
function stretch(m){return m/1000*c.g/c.k*100;}
function fmtm(m){return String(Math.round(m*1000)/1000);}
function py(x){return Y0+x*s;}
function parseTotal(str){
var t=String(str).trim();
if(t===""||/[^0-9eE.+\-]/.test(t)){return null;}
var n=Number(t);
if(!isFinite(n)||n<0||n>c.cap){return null;}
return n;
}
function breakdown(m){
var out={tokens:[],extra:0},list=[200,100,50],i,n;
for(i=0;i<list.length;i++){n=Math.floor(m/list[i]+1e-9);while(n>0){out.tokens.push(list[i]);n--;m-=list[i];}}
out.extra=Math.round(m*1000)/1000;
return out;
}
function describe(){
var parts=[],i;
for(i=0;i<tokens.length;i++){parts.push(tokens[i]+" g");}
if(extra>0){parts.push(fmtm(extra)+" g extra");}
return parts.length?parts.join(" + "):"no masses on the hook";
}
function scene(x){
ctx.clearRect(0,0,W,H);
ctx.fillStyle="#fff";ctx.fillRect(0,0,W,H);
var i,y;
ctx.fillStyle="#555";ctx.fillRect(CX-60,TOP,120,BAR);
ctx.strokeStyle="#555";ctx.lineWidth=1;
for(i=0;i<6;i++){ctx.beginPath();ctx.moveTo(CX-56+i*22,TOP);ctx.lineTo(CX-66+i*22,TOP-6);ctx.stroke();}
var rt=Y0+xfull*1.12*s;
ctx.fillStyle="#fbf3c8";ctx.strokeStyle="#8a7a2a";ctx.fillRect(RX,Y0,44,rt-Y0);ctx.strokeRect(RX,Y0,44,rt-Y0);
var steps=[1,2,5,10],minor={"1":0.5,"2":1,"5":1,"10":2},lab=10,v;
for(i=0;i<steps.length;i++){if(steps[i]*s>=26){lab=steps[i];break;}}
ctx.strokeStyle="#555";ctx.fillStyle="#222";ctx.font="11px sans-serif";ctx.textAlign="left";ctx.lineWidth=1;
for(v=0;v<=xfull*1.12+1e-9;v+=minor[String(lab)]){
var isl=Math.abs(v/lab-Math.round(v/lab))<1e-9;
ctx.beginPath();ctx.moveTo(RX,py(v));ctx.lineTo(RX+(isl?18:9),py(v));ctx.stroke();
if(isl){ctx.fillText(String(Math.round(v*100)/100),RX+22,py(v)+4);}
}
ctx.textAlign="right";ctx.fillText("cm",RX+42,Y0-6);
var tw=Math.max(3,2*c.tol*s);
ctx.fillStyle="rgba(60,170,90,.35)";ctx.fillRect(RX-30,py(c.target)-tw/2,104,tw);
ctx.fillStyle="#1a7f37";ctx.fillRect(RX-30,py(c.target)-1,104,2);
ctx.textAlign="left";ctx.font="bold 11px sans-serif";ctx.fillText("target",RX-30,py(c.target)-5-tw/2);
var hy=py(Math.max(x,minx));
ctx.strokeStyle="#c0392b";ctx.setLineDash([4,3]);ctx.beginPath();ctx.moveTo(CX,hy);ctx.lineTo(RX,hy);ctx.stroke();ctx.setLineDash([]);
ctx.fillStyle="#c0392b";ctx.beginPath();ctx.moveTo(RX,hy);ctx.lineTo(RX-9,hy-5);ctx.lineTo(RX-9,hy+5);ctx.closePath();ctx.fill();
ctx.strokeStyle="#333";ctx.lineWidth=2;ctx.beginPath();ctx.moveTo(CX,TOP+BAR);
var top=TOP+BAR,lead=8,coils=14,amp=15,span=hy-top-2*lead;
ctx.lineTo(CX,top+lead);
for(i=0;i<coils*2;i++){ctx.lineTo(CX+(i%2?-amp:amp),top+lead+span*(i+0.5)/(coils*2));}
ctx.lineTo(CX,top+lead+span);ctx.lineTo(CX,hy);ctx.stroke();
ctx.beginPath();ctx.arc(CX,hy+5,5,0,6.2832);ctx.stroke();
ctx.beginPath();ctx.moveTo(CX,hy+10);ctx.lineTo(CX,hy+14);ctx.stroke();
y=hy+14;
ctx.font="bold 11px sans-serif";ctx.textAlign="center";ctx.lineWidth=1;
for(i=0;i<tokens.length;i++){
var h=tokens[i]*PXG;
ctx.fillStyle=COLORS[String(tokens[i])];ctx.fillRect(CX-36,y,72,h);ctx.strokeStyle="#333";ctx.strokeRect(CX-36,y,72,h);
if(h>=12){ctx.fillStyle="#222";ctx.fillText(String(tokens[i]),CX,y+h/2+4);}
y+=h;
}
if(extra>0){var eh=Math.max(2,extra*PXG);ctx.fillStyle="#bbb";ctx.fillRect(CX-30,y,60,eh);ctx.strokeStyle="#333";ctx.strokeRect(CX-30,y,60,eh);y+=eh;}
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(){if(!box){return;}syncing=true;box.value=fmtm(total());fire(box,"input");fire(box,"change");syncing=false;}
function stopAnim(){if(anim){cancelAnimationFrame(anim);anim=null;}}
function settle(){
var m=total(),x=stretch(m);
stat.textContent="Mass "+fmtm(m)+" g ("+describe()+"): the spring stretches "+x.toFixed(2)+" cm.";
}
function refresh(){
var m=total(),i;
outMass.textContent=fmtm(m)+" g";
outBreak.textContent=m>0?"("+describe()+")":"(no masses on the hook)";
outRead.textContent=stretch(m).toFixed(2)+" cm";
for(i=0;i<addBtns.length;i++){addBtns[i].disabled=(m+parseInt(addBtns[i].getAttribute("data-add"),10)>c.cap+1e-9);}
undoBtn.disabled=(tokens.length===0&&extra===0);
clearBtn.disabled=undoBtn.disabled;
}
function move(animate){
stopAnim();
refresh();
var to=stretch(total()),from=shown;
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
if(!animate||still||Math.abs(to-from)<1e-9){shown=to;scene(shown);if(animate){settle();}return;}
stat.textContent="";
var t0=null;
function frame(ts){
if(t0===null){t0=ts;}
var t=(ts-t0)/1000;
if(t>=1.4){anim=null;shown=to;scene(shown);settle();return;}
shown=to+(from-to)*Math.exp(-7*t)*Math.cos(8.5*t);
scene(shown);
anim=requestAnimationFrame(frame);
}
anim=requestAnimationFrame(frame);
}
function addToken(w){
if(total()+w>c.cap+1e-9){stat.textContent="The hook holds at most "+c.cap+" g.";return;}
tokens.push(w);writeBox();move(true);
}
function removeLast(){
if(tokens.length){tokens.pop();}else if(extra>0){extra=0;}else{return;}
writeBox();move(true);
}
function clearAll(){
if(!tokens.length&&extra===0){return;}
tokens=[];extra=0;writeBox();move(true);
}
function setTotal(m,animate){
var b=breakdown(m);
tokens=b.tokens;extra=b.extra;
move(animate);
}
var i;
for(i=0;i<addBtns.length;i++){(function(b){b.addEventListener("click",function(){addToken(parseInt(b.getAttribute("data-add"),10));});})(addBtns[i]);}
undoBtn.addEventListener("click",removeLast);
clearBtn.addEventListener("click",clearAll);
if(box){var onbox=function(){if(syncing){return;}var v=parseTotal(box.value);if(v!==null&&Math.abs(v-total())>1e-9){setTotal(v,true);}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var start=0,v0=box?parseTotal(box.value):null;
if(v0!==null){start=v0;}else if(c.init!==null){start=c.init;}
shown=stretch(start);
setTotal(start,false);
})(' . $json . ');';
}
