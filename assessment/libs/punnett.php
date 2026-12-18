<?php
//Punnett square (monohybrid cross) simulation
//
//An interactive, gradable simulation. The student picks the genotype of two parents for one gene that has a
//dominant and a recessive allele, and a live Punnett square shows the gametes, the four offspring genotypes, the
//genotype tally and the phenotype percentages. The goal is to choose parents so that a named phenotype
//(dominant or recessive) shows up in a target percentage of the offspring. The browser only draws. The server
//decides the score, from the cross stored in the answer box, using exact integer counts out of 4.
//
//Use with the String question type. Typical question code:
//
//loadlibrary("punnett")
//$tr = punnetttrait(rand(0,5))                   (trait, dominant name, recessive name, allele letter)
//$p1 = rand(0,2)                                 (a hidden cross that guarantees the target is reachable:
//$p2 = rand(0,2)                                  0 = homozygous dominant, 1 = heterozygous, 2 = homozygous recessive)
//$asks = array("dominant","recessive")
//$ask = $asks[rand(0,1)]
//$target = punnettpercent($p1,$p2,$ask)
//$stua = $stuanswers[$thisq]
//$sim = punnettsetup($stua,$thisq,null,array("letter"=>$tr[3],"dom"=>$tr[1],"rec"=>$tr[2],"trait"=>$tr[0],"ask"=>$ask,"target"=>$target))
//$answer = punnettscore($stua,$tr[3],$ask,$target)
//$showanswer = "Any of: ".joinarray(punnettcrosses($tr[3],$ask,$target)," or ")
//
//Question text: put $sim and $answerbox where you want them.
//
//Reachability: for one gene the dominant phenotype can only show up in 0, 50, 75 or 100 percent of offspring and
//the recessive phenotype in 0, 25, 50 or 100 percent. 25 percent dominant is impossible. So the target must come
//from a hidden cross (as above) or from punnettreachable(), never from an arbitrary percentage.
//
//Every cross that gives the target scores, in either parent order, because grading is by outcome.
//
//Anti-cheat: the hidden cross is never sent to the browser. The page only gets the allele letter, the phenotype
//names, which phenotype is asked and the target percentage, which the student sees in the question anyway.

global $allowedmacros;
array_push($allowedmacros, "punnettsetup", "punnettscore", "punnettparse", "punnettquarters", "punnettpercent",
	"punnettgeno", "punnettcrosses", "punnettreachable", "punnetttrait");

//punnetttrait(k)
//A trait for a sample question. Returns array(trait, dominant phenotype, recessive phenotype, allele letter).
//k is taken modulo the number of traits (6). No letter is X, which the answer box uses as the cross sign.
function punnetttrait($k) {
	$t = array(
		array('plant height', 'tall', 'short', 'T'),
		array('seed shape', 'round', 'wrinkled', 'R'),
		array('eye color', 'brown eyes', 'blue eyes', 'B'),
		array('flower color', 'purple', 'white', 'P'),
		array('seed color', 'yellow', 'green', 'Y'),
		array('hair type', 'curly hair', 'straight hair', 'C'),
	);
	return $t[((intval($k) % 6) + 6) % 6];
}

//The allele letter as an upper case ASCII letter, or '' if unusable. X is refused because it is the cross sign.
function punnettletter($letter) {
	$letter = is_scalar($letter) ? strtoupper(trim((string) $letter)) : '';
	return (preg_match('/^[A-WYZ]\z/', $letter) === 1) ? $letter : '';
}

//Text that is safe to emit: no dollar signs or backticks (question text goes through interpolation and
//AsciiMath processing), no control characters, bounded length.
function punnettclean($s, $default = '') {
	$s = is_scalar($s) ? (string) $s : '';
	$s = trim(preg_replace('/[\x00-\x1F\x7F$`]+/', ' ', $s));
	return $s === '' ? $default : substr($s, 0, 60);
}

//The phenotype asked: 'dominant', 'recessive', or null for anything else.
function punnettphen($phen) {
	$phen = is_scalar($phen) ? strtolower(trim((string) $phen)) : '';
	return ($phen === 'dominant' || $phen === 'recessive') ? $phen : null;
}

//punnettgeno(index, letter)
//The genotype with that many recessive alleles: 0 is homozygous dominant (TT), 1 is heterozygous (Tt), 2 is
//homozygous recessive (tt). Returns '' for a bad index or letter.
function punnettgeno($index, $letter) {
	$L = punnettletter($letter);
	if ($L === '' || !is_numeric($index) || floatval($index) != intval($index) || intval($index) < 0 || intval($index) > 2) { return ''; }
	$l = strtolower($L);
	$n = intval($index);
	return $n === 0 ? $L . $L : ($n === 1 ? $L . $l : $l . $l);
}

//punnettparse(text, letter)
//Reads a cross such as "Tt x tt". Returns array(i, j), the number of recessive alleles in each parent (0 to 2),
//in the order written, or null if the text is not a cross of two legal genotypes for that letter.
//Whitespace is ignored, the sign is x or X, and the letters are case sensitive (tT counts as Tt).
function punnettparse($text, $letter) {
	$L = punnettletter($letter);
	if ($L === '' || !is_scalar($text)) { return null; }
	$s = preg_replace('/[ \t\n\x0B\f\r]+/', '', (string) $text);
	if (strlen($s) !== 5 || ($s[2] !== 'x' && $s[2] !== 'X')) { return null; }
	$l = strtolower($L);
	$n = array();
	foreach (array($s[0], $s[1], $s[3], $s[4]) as $ch) {
		if ($ch !== $L && $ch !== $l) { return null; }
		$n[] = ($ch === $l) ? 1 : 0;
	}
	return array($n[0] + $n[1], $n[2] + $n[3]);
}

//punnettquarters(i, j, phenotype)
//How many of the four offspring squares show the phenotype ('dominant' or 'recessive'), 0 to 4, for parents
//with i and j recessive alleles. Counted square by square, so the result is exact. Null for bad input.
function punnettquarters($i, $j, $phen) {
	$phen = punnettphen($phen);
	foreach (array($i, $j) as $g) {
		if (!is_numeric($g) || floatval($g) != intval($g) || intval($g) < 0 || intval($g) > 2) { return null; }
	}
	if ($phen === null) { return null; }
	$gam = array(array(0, 0), array(0, 1), array(1, 1)); //a 1 is a recessive allele in that gamete
	$a = $gam[intval($i)]; $b = $gam[intval($j)];
	$rec = 0;
	foreach ($a as $x) { foreach ($b as $y) { if ($x === 1 && $y === 1) { $rec++; } } }
	return $phen === 'recessive' ? $rec : 4 - $rec;
}

//punnettpercent(i, j, phenotype)
//The percent of offspring showing the phenotype: punnettquarters * 25, an integer. Null for bad input.
function punnettpercent($i, $j, $phen) {
	$q = punnettquarters($i, $j, $phen);
	return $q === null ? null : $q * 25;
}

//punnettreachable(phenotype)
//The percentages one gene can give for the phenotype, smallest first: 0, 50, 75, 100 for dominant and
//0, 25, 50, 100 for recessive.
function punnettreachable($phen) {
	$out = array();
	for ($i = 0; $i <= 2; $i++) { for ($j = 0; $j <= 2; $j++) {
		$p = punnettpercent($i, $j, $phen);
		if ($p !== null) { $out[$p] = $p; }
	} }
	sort($out);
	return array_values($out);
}

//punnettcrosses(letter, phenotype, target)
//Every cross that gives the target, each written once (parent order does not matter), most dominant
//parent first, for example array("TT x TT", "TT x Tt", "TT x tt"). Empty if the target cannot be reached.
function punnettcrosses($letter, $phen, $target) {
	$out = array();
	if (punnettletter($letter) === '' || !is_numeric($target)) { return $out; }
	for ($i = 0; $i <= 2; $i++) { for ($j = $i; $j <= 2; $j++) {
		$p = punnettpercent($i, $j, $phen);
		if ($p !== null && $p == floatval($target)) { $out[] = punnettgeno($i, $letter) . ' x ' . punnettgeno($j, $letter); }
	} }
	return $out;
}

//The saved answer as a string. A multipart question's $stuanswers[$thisq] is an array indexed by part, so an
//array is only usable when told which part; guessing (taking the first element) would silently grade or
//restore the wrong part.
function punnettpickanswer($stua, $part) {
	if (is_array($stua)) {
		$stua = ($part !== null && isset($stua[$part])) ? $stua[$part] : '';
	}
	return is_scalar($stua) ? (string) $stua : '';
}

//punnettscore(stuans, letter, phenotype, target, [part])
//Use as the $answer of a String question. Returns the student's own answer when the cross in it gives the target
//percentage of the phenotype, so the string compare passes. Otherwise returns a value that can never equal the
//student's answer. In a multipart question pass $stuanswers[$thisq][$part] and leave part off, or pass the whole
//$stuanswers[$thisq] array and the part number.
function punnettscore($stua, $letter, $phen, $target, $part = null) {
	$stua = punnettpickanswer($stua, $part);
	$cross = punnettparse($stua, $letter);
	if ($cross !== null && is_numeric($target)) {
		$q = punnettquarters($cross[0], $cross[1], $phen);
		if ($q !== null && $q * 25 == floatval($target)) { return $stua; }
	}
	return 'wrong' . $stua;
}

//punnettsetup(stuans, qn, [part, options])
//Returns the simulation HTML. Place it in the question text next to $answerbox.
//Options (array): letter (the dominant allele letter, A to Z except X), dom (name of the dominant phenotype),
//  rec (name of the recessive phenotype), trait (what the gene controls), ask ('dominant' or 'recessive'),
//  target (percent of offspring showing the asked phenotype), title (accessible description)
//stuans is $stuanswers[$thisq] (or $stuanswers[$thisq][$part] in multipart; passing the whole array also works
//when part is given), so the sim reopens at the student's saved cross.
function punnettsetup($stua, $qn, $part = null, $ops = array()) {
	$stua = punnettpickanswer($stua, $part);
	if ($part !== null) { $qn = 1000 * intval($qn) + intval($part); } else { $qn = intval($qn) - 1; }
	$L = punnettletter($ops['letter'] ?? 'T');
	if ($L === '') { return '<p><strong>punnett: the letter option must be a single letter from A to Z, other than X.</strong></p>'; }
	$l = strtolower($L);
	$ask = punnettphen($ops['ask'] ?? 'dominant') ?? 'dominant';
	$dom = punnettclean($ops['dom'] ?? '', 'dominant phenotype');
	$rec = punnettclean($ops['rec'] ?? '', 'recessive phenotype');
	$trait = punnettclean($ops['trait'] ?? '', 'the trait');
	$target = max(0, min(100, floatval($ops['target'] ?? 50)));
	$init = punnettparse($stua, $L);

	$cfg = array(
		'id' => 'p' . uniqid(),
		'qn' => $qn,
		'letter' => $L,
		'dom' => $dom,
		'rec' => $rec,
		'ask' => $ask,
		'target' => $target,
		'init' => $init,
	);
	$askname = $ask === 'dominant' ? $dom : $rec;
	$desc = isset($ops['title']) ? punnettclean($ops['title']) : sprintf(
		'Punnett square simulation for %s. The allele %s (%s) is dominant over the allele %s (%s). Choose a genotype for each of the two parents with the buttons, or type the cross in the answer box as two genotypes with an x between them. The square shows the offspring. The goal is %s percent of the offspring showing %s.',
		$trait, $L, $dom, $l, $rec, $target, $askname);

	$id = $cfg['id'];
	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
	$e = function ($s) { return htmlspecialchars($s, ENT_QUOTES); };
	$names = array(0 => 'homozygous dominant', 1 => 'heterozygous', 2 => 'homozygous recessive');

	$out = '<div class="punnettsim" id="punnettsim_' . $id . '" style="max-width:640px;box-sizing:border-box;overflow:hidden;color:#1b1b1b">';
	$out .= '<div class="sr-only" data-role="desc">' . $e($desc) . '</div>';
	$out .= '<div style="display:flex;flex-wrap:wrap;gap:.6em 1.6em;margin:0 0 .6em">';
	for ($p = 0; $p < 2; $p++) {
		$lid = 'punnettlbl_' . $id . '_' . $p;
		$out .= '<div role="group" aria-labelledby="' . $lid . '" style="display:flex;flex-wrap:wrap;gap:.4em;align-items:center;min-width:0">';
		$out .= '<span id="' . $lid . '" style="font-weight:bold">' . $e(sprintf(_('Parent %d'), $p + 1)) . '</span>';
		for ($g = 0; $g < 3; $g++) {
			$geno = punnettgeno($g, $L);
			$out .= '<button type="button" data-p="' . $p . '" data-g="' . $g . '" aria-pressed="false" aria-label="' . $e(sprintf(_('Parent %d: %s, %s'), $p + 1, $geno, $names[$g])) . '" title="' . $e($names[$g]) . '" style="min-width:2.75em;min-height:2.5em;padding:.2em .6em;font:inherit;font-weight:bold;border:2px solid #555;border-radius:6px;background:#fff;color:#111;cursor:pointer">' . $e($geno) . '</button>';
		}
		$out .= '</div>';
	}
	$out .= '</div>';

	//The drawing: a 3 by 3 grid (corner, two column gametes, then a row gamete and two squares, twice).
	$cellstyle = 'min-width:0;box-sizing:border-box;padding:.35em .2em;text-align:center;overflow-wrap:anywhere;line-height:1.25';
	$out .= '<div aria-hidden="true" data-role="square" style="display:grid;grid-template-columns:minmax(0,3.2em) minmax(0,1fr) minmax(0,1fr);gap:4px;max-width:26em;margin:.2em 0 .6em">';
	$out .= '<div style="' . $cellstyle . '"></div>';
	$out .= '<div data-role="top0" style="' . $cellstyle . ';font-weight:bold;font-size:1.2em"></div><div data-role="top1" style="' . $cellstyle . ';font-weight:bold;font-size:1.2em"></div>';
	for ($r = 0; $r < 2; $r++) {
		$out .= '<div data-role="left' . $r . '" style="' . $cellstyle . ';font-weight:bold;font-size:1.2em;align-self:center"></div>';
		for ($k = 0; $k < 2; $k++) {
			$out .= '<div data-role="cell' . $r . $k . '" style="' . $cellstyle . ';border:2px solid #666;border-radius:6px;min-height:3.6em"><div data-role="geno" style="font-weight:bold;font-size:1.3em"></div><div data-role="phen" style="font-size:.8em"></div></div>';
		}
	}
	$out .= '</div>';
	$out .= '<div aria-hidden="true" data-role="tally" style="display:flex;flex-wrap:wrap;gap:.2em 1.2em;margin:0 0 .5em;font-variant-numeric:tabular-nums"></div>';
	$out .= '<div aria-hidden="true" data-role="bars" style="max-width:26em">';
	for ($b = 0; $b < 2; $b++) {
		$out .= '<div data-role="barrow' . $b . '" style="display:flex;align-items:center;gap:.5em;margin:.15em 0"><span data-role="barlabel' . $b . '" style="flex:0 1 9em;min-width:0;overflow-wrap:anywhere"></span><span style="flex:1 1 4em;min-width:0;height:.8em;background:#e6e6e6;border-radius:4px;overflow:hidden"><span data-role="barfill' . $b . '" style="display:block;height:100%;width:0;background:#2a4bd7"></span></span><span data-role="barpct' . $b . '" style="flex:0 0 3.2em;text-align:right;font-variant-numeric:tabular-nums"></span></div>';
	}
	$out .= '</div>';
	$out .= '<div data-role="status" role="status" aria-live="polite" style="min-height:1.4em;margin-top:.4em"></div>';
	$out .= '</div>';
	$out .= '<script type="text/javascript">initstack.push(function(){' . punnettsimjs($json) . '});</script>';
	return $out;
}

//The browser side. Display only: nothing here decides a score.
//Kept free of dollar signs, backticks and // comments, because question text goes
//through interpolation and AsciiMath processing.
function punnettsimjs($json) {
	return '(function(c){
var root=document.getElementById("punnettsim_"+c.id);
if(!root||root.getAttribute("data-ready")){return;}
root.setAttribute("data-ready","1");
var D=c.letter,R=c.letter.toLowerCase();
var box=document.getElementById("qn"+c.qn);
var btns=root.querySelectorAll("button[data-p]");
var stat=root.querySelector("[data-role=status]");
function q(role){return root.querySelector("[data-role="+role+"]");}
var sel=[-1,-1],syncing=false;
var still=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
var askrec=(c.ask==="recessive");
var PH=[c.dom,c.rec];
function gstr(g){return g===0?D+D:(g===1?D+R:R+R);}
function gam(g){return g===0?[D,D]:(g===1?[D,R]:[R,R]);}
function nrec(a,b){return (a===R?1:0)+(b===R?1:0);}
function isws(ch){return " \t\n\u000b\f\r".indexOf(ch)>=0;}
function gidx(a,b){if((a!==D&&a!==R)||(b!==D&&b!==R)){return -1;}return (a===R?1:0)+(b===R?1:0);}
function parse(v){
var s="",i,ch;
v=String(v);
for(i=0;i<v.length;i++){ch=v.charAt(i);if(!isws(ch)){s+=ch;}}
if(s.length!==5||(s.charAt(2)!=="x"&&s.charAt(2)!=="X")){return null;}
var a=gidx(s.charAt(0),s.charAt(1)),b=gidx(s.charAt(3),s.charAt(4));
if(a<0||b<0){return null;}
return [a,b];
}
function fire(el,type){var ev;if(typeof Event==="function"){ev=new Event(type,{bubbles:true});}else{ev=document.createEvent("Event");ev.initEvent(type,true,true);}el.dispatchEvent(ev);}
function writeBox(){if(!box){return;}syncing=true;box.value=gstr(sel[0])+" x "+gstr(sel[1]);fire(box,"input");fire(box,"change");syncing=false;}
function setText(role,t){q(role).textContent=t;}
function paint(el,dom){el.style.background=dom?"#dbe7ff":"#ffe6c2";el.style.borderStyle=dom?"solid":"dashed";}
function render(){
var i,j,k,ready=sel[0]>=0&&sel[1]>=0;
for(i=0;i<btns.length;i++){
var on=(sel[parseInt(btns[i].getAttribute("data-p"),10)]===parseInt(btns[i].getAttribute("data-g"),10));
btns[i].setAttribute("aria-pressed",on?"true":"false");
btns[i].style.background=on?"#2a4bd7":"#fff";
btns[i].style.color=on?"#fff":"#111";
}
var g1=sel[0]>=0?gam(sel[0]):["?","?"],g2=sel[1]>=0?gam(sel[1]):["?","?"];
setText("top0",g2[0]);setText("top1",g2[1]);setText("left0",g1[0]);setText("left1",g1[1]);
var cnt=[0,0,0],dq=0;
for(i=0;i<2;i++){for(j=0;j<2;j++){
var cell=q("cell"+i+j),ge=cell.querySelector("[data-role=geno]"),ph=cell.querySelector("[data-role=phen]");
if(ready){
k=nrec(g1[i],g2[j]);cnt[k]++;
var dom=(k<2);if(dom){dq++;}
ge.textContent=gstr(k);ph.textContent=PH[dom?0:1];paint(cell,dom);
}else{
ge.textContent="?";ph.textContent="";cell.style.background="#f2f2f2";cell.style.borderStyle="solid";
}
}}
var tally=q("tally");
while(tally.firstChild){tally.removeChild(tally.firstChild);}
var pct=[dq*25,(4-dq)*25];
for(k=0;k<3;k++){
var sp=document.createElement("span");
sp.textContent=ready?(gstr(k)+": "+cnt[k]):(gstr(k)+": -");
tally.appendChild(sp);
}
for(k=0;k<2;k++){
setText("barlabel"+k,PH[k]);
setText("barpct"+k,ready?(pct[k]+"%"):"-");
var fill=q("barfill"+k);
if(!still){fill.style.transition="width .25s";}
fill.style.width=ready?(pct[k]+"%"):"0";
fill.style.background=k===0?"#2a4bd7":"#c26a00";
}
if(ready){
stat.textContent=gstr(sel[0])+" crossed with "+gstr(sel[1])+": "+cnt[0]+" "+gstr(0)+", "+cnt[1]+" "+gstr(1)+", "+cnt[2]+" "+gstr(2)+". "+pct[0]+" percent "+PH[0]+", "+pct[1]+" percent "+PH[1]+".";
}else{
stat.textContent="Choose a genotype for each parent.";
}
}
for(var b=0;b<btns.length;b++){
btns[b].addEventListener("click",function(ev){
var el=ev.currentTarget;
sel[parseInt(el.getAttribute("data-p"),10)]=parseInt(el.getAttribute("data-g"),10);
render();
if(sel[0]>=0&&sel[1]>=0){writeBox();}
});
}
if(box){var onbox=function(){if(syncing){return;}var p=parse(box.value);if(p){sel=p;render();}};box.addEventListener("input",onbox);box.addEventListener("change",onbox);}
var start=null;
if(box&&box.value!==""){start=parse(box.value);}
if(!start&&c.init&&c.init.length===2){start=[parseInt(c.init[0],10),parseInt(c.init[1],10)];}
if(start&&start[0]>=0&&start[0]<=2&&start[1]>=0&&start[1]<=2){sel=start;}
render();
})(' . $json . ');';
}
