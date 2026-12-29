/*
* IMathAS equation entry hint popover
*/

var ehcurel = null;
var ehclosetimer = 0;
var ehddclosetimer = 0;
var curehdd = null;
var eecurel = null; //so will be defined if eqnhelper isn't being used

//show expanded eqn tip
function showeh(eln) {
	if (eecurel!=null || !eln) {
		return;
	}
	unhideeh(0);

	var el = document.getElementById(eln);
	var eh = document.getElementById('eh');
	if (!el) return;
	if (eln != ehcurel) {
		ehcurel = eln;
		eh.style.display = "block";
		document.getElementById("ehdd").style.display = "none";
		updateehpos();
	} else {
		eh.style.display = "none";
		ehcurel = null;
	}
    if (eln.match(/mqinput/)) {
        MQ(el).focus();
    } else {
        el.focus();
    }
}

function reshrinkeh(eln) {
	if (eecurel!=null) {
		return;
	}
	if (eln==ehcurel) {
		document.getElementById("ehdd").style.display = "block";
		document.getElementById('eh').style.display = "none";
		ehcurel = null;
		curehdd = eln;
		updateehpos();
		unhideeh(0);
	}
}

function unhideeh(t) {
	ehcancelclosetimer();
}
function hideeh(t) {
	if (ehcurel==null) {
		ehddclosetimer = window.setTimeout(function() {curehdd = null; document.getElementById("ehdd").style.display = "none";},250);
	} else {
		ehclosetimer = window.setTimeout(reallyhideeh,250);
	}
}
function reallyhideeh() {
	var eh = document.getElementById('eh');
	eh.style.display = "none";
	ehcurel = null;
}
function ehcancelclosetimer() {
	if (ehclosetimer) {
		window.clearTimeout(ehclosetimer);
		ehclosetimer = null;
	}
}
function hideAllEhTips() {
	if (ehclosetimer) {
		window.clearTimeout(ehclosetimer);
		ehclosetimer = null;
	}
	if (ehddclosetimer) {
		window.clearTimeout(ehddclosetimer);
		ehddclosetimer = null;
	}
	curehdd = null;
	ehcurel = null;
	document.getElementById("ehdd").style.display = "none";
	document.getElementById('eh').style.display = "none";
}
// Make tip text safe to insert as HTML: escape everything except <br> line breaks
function entryTipToHtml(tip) {
	return String(tip).split(/<br *\/?>/i).map(function(part) {
		return part.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
	}).join('<br/>');
}
//show eqn tip dropdown (shorttipe)
function showehdd(eln,shorttip,qn) {
	if (eecurel!=null && eecurel==eln) {
		return;
	}
	if (document.getElementById("tips"+qn)==null) {
		return;
	}
	// A second field can take focus before the previous expanded tip finishes closing.
	if (ehcurel && ehcurel != eln) {
		hideAllEhTips();
	}
	if (ehddclosetimer && eln!=curehdd) {
		window.clearTimeout(ehddclosetimer);
		ehddclosetimer = null;
	}
	if (eln!=ehcurel) { //if new el, change position and content
		var ehdd = document.getElementById("ehdd");
		document.getElementById("ehddtext").innerHTML = entryTipToHtml(shorttip);
		document.getElementById("eh").innerHTML = document.getElementById("tips"+qn).innerHTML;
		ehdd.style.display = "block";
	}
	curehdd = eln;
	updateehpos();
}

function updateehpos() {
	if (!curehdd && !ehcurel) return;
	var tip = document.getElementById(ehcurel ? "eh" : "ehdd");
	if (!tip || tip.style.display != "block") return;
	var el = document.getElementById(ehcurel || curehdd);
	if (!el || !el.getClientRects().length) {
		hideAllEhTips();
		return;
	}

	// Measure at the left edge so an old position can't squeeze the tip into a column.
	tip.style.width = "auto";
	tip.style.left = "0px";
	tip.style.overflowWrap = "anywhere";
	var rect = el.getBoundingClientRect();
	var limit = document.documentElement.clientWidth - tip.getBoundingClientRect().width;
	var left = Math.max(0, Math.min(rect.left, limit));
	// A document offset beyond the viewport would otherwise shrink an auto-width tip.
	if (window.pageXOffset) tip.style.width = window.getComputedStyle(tip).width;
	tip.style.left = (window.pageXOffset + left) + "px";
	tip.style.top = (window.pageYOffset + rect.bottom) + "px";
}
window.addEventListener("resize", updateehpos);
