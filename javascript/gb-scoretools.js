function hidecorrect() {
	var butn = $("#hctoggle");
	if (!butn.hasClass("hchidden")) {
		butn.html(_("Show Questions with Perfect Scores"));
		butn.addClass("hchidden");
	} else {
		butn.html(_("Hide Questions with Perfect Scores"));
		butn.removeClass("hchidden");
	}
	$(".iscorrect").toggle();
}
function hidenonzero() {
	var butn = $("#nztoggle");
	if (!butn.hasClass("nzhidden")) {
		if (!$("#hctoggle").hasClass("hchidden")) { hidecorrect();}
		butn.html(_("Show Nonzero Score Questions"));
		butn.addClass("nzhidden");
	} else {
		if ($("#hctoggle").hasClass("hchidden")) { hidecorrect();}
		butn.html(_("Hide Nonzero Score Questions"));
		butn.removeClass("nzhidden");
	}
	$(".isnonzero").toggle();
}
function hideperfect() {
	var butn = $("#hptoggle");
	if (!butn.hasClass("hphidden")) {
		butn.html(_("Show Perfect Questions"));
		butn.addClass("hphidden");
		$(".isperfect").hide();
	} else {
		butn.html(_("Hide Perfect Questions"));
		butn.removeClass("hphidden");
		$(".isperfect").show();
	}
}
function hideNA() {
	var butn = $("#hnatoggle");
	if (!butn.hasClass("hnahidden")) {
		butn.html(_("Show Unanswered Questions"));
		butn.addClass("hnahidden");
	} else {
		butn.html(_("Hide Unanswered Questions"));
		butn.removeClass("hnahidden");
	}
	$(".notanswered").toggle();
}
function showallans(el) {
    if (el) { el.disabled = true; }
	$("span[id^='ans']").show();
    // Legacy pages retire the individual buttons, so clear their hidden state too.
    $("input.sabtn + span[id^='ans']").removeAttr("aria-hidden");
    $(".sabtn").replaceWith("<span>Answer: </span>");
    toggleshowallans(true);
}
function toggleshowallans(state, base) {
    if (typeof base === 'undefined') { base = 'body'; }
    $(base).find("span[id^='ans']").toggleClass("hidden", !state);
    $(base).find("div[id^=dsbox]").toggleClass("hidden", !state).attr("aria-hidden", !state);
    $(base).find("button[aria-controls^=ans],input[aria-controls^=dsbox]").attr('aria-expanded', state);
}
function previewall() {
	$('input[value="Preview"]').trigger('click').remove();
}
function previewallfiles(el) {
    if (el) { el.disabled = true; }
	$("span.clickable").trigger("click");
	togglepreviewallfiles(true);
}
function togglepreviewallfiles(state, base) {
    if (typeof base === 'undefined') { base = 'body'; }
    $(base).find(".question span[id^=fileembedbtn], .sidepreview span[id^=fileembedbtn], .viewworkwrap span[id^=fileembedbtn]").each(function(i,el) {
        togglefileembed(el.id,state);
    });
    if ($(base).hasClass("viewworkwrap")) {
        $(base).find("span[id^=fileembedbtn]").each(function(i,el) {
            togglefileembed(el.id,state);
        });
    }
}
function showallwork(el) {
    if (el) { el.disabled = true; }
    toggleshowallwork(true);
}
function toggleshowallwork(state) {
    $(".viewworkwrap > button").each(function(i,el) {
        toggleWork(el,state);
    });
}
function allvisfullcred() {
    if (confirm(_('Are you sure you want to give all students full credit?'))) {
	    $(".fullcredlink").not(function() {return !$(this).closest(".bigquestionwrap").is(":visible")}).trigger("click");
    }
}
function allmanualfullcred() {
    if (confirm(_('Are you sure you want to give all students full credit on manually-graded parts?'))) {
	    $(".fullcredmanuallink").not(function() {return !$(this).closest(".bigquestionwrap").is(":visible")}).trigger("click");
    }
}
function allvisnocred() {
    if (confirm(_('Are you sure you want to give all students zero credit?'))) {
    	$("input[name^=ud]").not(function() {return !$(this).closest(".bigquestionwrap").is(":visible")}).val("0");
    }
}
function updatefilters() {
    $(".bigquestionwrap").show();
    var filters = ['unans','zero','nonzero','perfect','fb','nowork', 'work', '100'];
    for (var i=0; i<filters.length; i++) {
        if (document.getElementById('filter-' + filters[i]).checked) {
            $(".bigquestionwrap.qfilter-" + filters[i]).hide();
        }
    }
    $(".bigquestionwrap .headerpane,.scoredetails .person").toggle(!document.getElementById('filter-names').checked);
}
function toggleWork(el, state) {
	var next = $(el).next();
	if (next.is(':hidden') && state !== false) {
		el.innerText = _('Hide Work');
        next.show();
	} else if (state !== true) {
		el.innerText = _('Show Work');
		next.hide();
	}
}
function preprint() {
	$("span[id^='ans']").show().removeClass("hidden");
	$("input.sabtn + span[id^='ans']").removeAttr("aria-hidden");
	$(".sabtn,.keybtn").replaceWith("<span>Answer: </span>");
	$('input[value="Preview"]').trigger('click').remove();
	document.getElementById("preprint").style.display = "none";
}
// Grade all. Everything goes to the server as the page has it, but for what this page itself has made out of date.
var storedNotes = new Map(); // each note as it is stored, by its box's id; none while a save's answer never came
var givenToAll = new Set(); // the notes a save from this page has given to a whole group
var maybeStored = {}; // by score: what was sent in saves whose answer never came
function noteOf(box) {
	var editor = window.tinymce ? tinymce.get(box.id) : null;
	return editor ? editor.getContent() : box.value;
}
function noteChanged(box) { return noteOf(box) !== storedNotes.get(box.id); }
function noteBoxes() { // fb-version-question-student, and in older assignments fb-question-student
	return $("#mainform .fbbox").filter(function() { return /^fb-\d+-\d+(-\d+)?$/.test(this.id); }).get();
}
// A group shares its note (in older assignments only what is written with one per group), so a box still showing what it
// opened with must not write that over a partner's newer one.
function noteIsShared(box) { return /^fb-\d+-\d+-\d+$/.test(box.id) || oneForAll(); }
function noteIsOld(box) {
	if (noteChanged(box)) { return false; }
	var card = box.closest("[data-group]"), question = box.id.replace(/\d+$/, "");
	return card !== null && noteBoxes().some(function(other) {
		var its = other.closest("[data-group]");
		return other !== box && its !== null && its.getAttribute("data-group") === card.getAttribute("data-group") &&
			other.id.replace(/\d+$/, "") === question && (givenToAll.has(other.id) || (noteIsShared(other) && noteChanged(other)));
	});
}
// while one per group is graded, the server passes over the students whose cards are hidden
function oneForAll() {
	var one = document.querySelector("#mainform input[name=onepergroup]");
	return one !== null && one.checked;
}
function notSaved(box) { return oneForAll() && box.closest(".groupdup") !== null; }
// what a save says beside the form's own fields, and which of those it leaves out
function savedWith() {
	var notes = noteBoxes(), more = [], scores = $("#mainform input[name^='ud-']").get();
	var left = notes.filter(function(box) {
		return notSaved(box) || noteIsOld(box) || (box.tagName === "TEXTAREA" && /^fb-\d+-\d+-\d+$/.test(box.id) && !noteChanged(box));
	}).map(function(box) { return box.id; });
	more.push({name: "newnotes", value: notes.filter(function(box) { return !notSaved(box) && noteChanged(box); })
		.map(function(box) { return box.id; }).join(",")});
	scores.forEach(function(box) {
		var key = box.name.substring(3), was = box.form.elements["os-" + key];
		if (!was || notSaved(box)) { return; }
		if (maybeStored[key]) { more.push({name: "om-" + key, value: maybeStored[key].join("|")}); }
		if (box.value === "N/A" && box.defaultValue === "N/A") { more.push({name: "on-" + key, value: "1"}); }
	});
	return {left: left, more: more};
}
$(function() {
	var form = document.getElementById("mainform");
	if (form === null) { return; }
	$(form).find("textarea.fbbox").each(function() { storedNotes.set(this.id, this.defaultValue); });
	function watchNote(editor) {
		function opened() {
			storedNotes.set(editor.id, editor.getContent());
			editor.on("SetContent", function() { // quick feedback and rubrics write here without a key being pressed
				if (editor.getContent() !== storedNotes.get(editor.id)) { editor.dispatch("change"); }
			});
		}
		if (editor.initialized) { opened(); } else { editor.on("init", opened); }
	}
	if (window.tinymce) {
		tinymce.get().forEach(watchNote);
		tinymce.on("AddEditor", function(made) { watchNote(made.editor); });
	}
	form.addEventListener("formdata", function(event) { // the buttons that save the whole page
		var its = savedWith();
		its.left.forEach(function(name) { event.formData.delete(name); });
		its.more.forEach(function(one) { event.formData.append(one.name, one.value); });
	});
});
function quicksave() {
	var bar = document.getElementById("quicksavebtn").parentNode, partners = [];
	stemSaveBar.send(bar, function() {
		// an editor on a hidden card is not written out, so its text still counts as a change afterwards
		if (window.tinymce) {
			tinymce.get().forEach(function(editor) { if (!notSaved(editor.getElement())) { editor.save(); } });
		}
		var its = savedWith(), together = oneForAll();
		var notes = noteBoxes().filter(function(box) { return !notSaved(box) && noteChanged(box); }).map(function(box) {
			return {id: box.id, sent: noteOf(box), shared: noteIsShared(box)};
		});
		// the server passes over a score equal to the one beside it (os-), which has to be the one stored now
		var scores = $("#mainform input[name^='ud-']").filter(function() { return !notSaved(this); }).map(function() {
			return {box: this, key: this.name.substring(3), was: this.form.elements["os-" + this.name.substring(3)], sent: this.value};
		}).get();
		scores.forEach(function(one) { // an older assignment sends every score each time
			if (!one.was && together) { partners = partners.concat(showPartners(one.box)); }
		});
		function stored(answer) {
			var saved = answer === "saved"; // with no word from the server either may be stored
			if (!saved) { partners.forEach(function(one) { one.box.value = one.box.defaultValue = one.was; }); }
			scores.forEach(function(one) {
				if (!one.was) { // no score beside it to compare with: its own default is the one stored
					if (saved) { one.box.defaultValue = one.sent; }
				} else if (saved) {
					one.was.value = one.sent;
					delete maybeStored[one.key];
				} else if (one.was.value !== one.sent) {
					maybeStored[one.key] = (maybeStored[one.key] || []).concat(one.sent);
				}
			});
			notes.forEach(function(one) {
				if (one.shared) { givenToAll.add(one.id); }
				if (saved) { storedNotes.set(one.id, one.sent); } else { storedNotes.delete(one.id); }
			});
		}
		return $.ajax({
			url: $("#mainform").attr("action")+"&quick=true",
			type: "POST",
			data: $.param($("#mainform").serializeArray().filter(function(field) {
				return its.left.indexOf(field.name) === -1;
			}).concat(its.more))
		}).done(stored).fail(stored);
	}, function() {
		return {
			box: function(box) { return notSaved(box) && !partners.some(function(one) { return one.box === box; }); },
			typed: noteBoxes().some(function(box) { return notSaved(box) && noteChanged(box); }),
			words: document.getElementById("quicksavebtn").getAttribute("data-hidden")
		};
	});
}
// the score a group is given stands in its other members' boxes too, or the next save would take it from them again
function showPartners(box) {
	var card = box.closest("[data-group]"), part = box.name.replace(/^ud-\d+/, "");
	return card === null ? [] : $("#mainform [data-group='" + card.getAttribute("data-group") + "'] input[name^='ud-']").filter(function() {
		return this !== box && this.name.replace(/^ud-\d+/, "") === part && this.value === this.defaultValue && this.value !== box.value;
	}).map(function() {
		var was = this.value;
		this.value = this.defaultValue = box.value;
		return {box: this, was: was};
	}).get();
}
function hidegroupdup(el) {  //el.checked = one per group
	 var divs = document.getElementsByTagName("div");
	 for (var i=0;i<divs.length;i++) {
		 if (divs[i].className.match(/groupdup/)) {
				 if (el.checked) {
							 divs[i].style.display = "none";
				 } else { divs[i].style.display = "block"; }
		 }
		}
		var paras = document.getElementsByTagName("p");
		for (var i=0;i<paras.length;i++) {
			 if (paras[i].className=="person") {
				paras[i].style.display = el.checked?"none":"";
			 } else if (paras[i].className=="group") {
				paras[i].style.display = el.checked?"":"none";
			 }
		}
		var spans = document.getElementsByTagName("span");
		for (var i=0;i<spans.length;i++) {
			 if (spans[i].className=="person") {
				spans[i].style.display = el.checked?"none":"";
			 } else if (spans[i].className=="group") {
				spans[i].style.display = el.checked?"":"none";
			 }
		}
}
function sortByLastChange() {
    var wrap = document.getElementById("qlistwrap");
    [].map.call( wrap.children, Object ).sort( function ( a, b ) {
        return Date.parse(b.getAttribute('data-lastchange')) - Date.parse(a.getAttribute('data-lastchange'));
    }).forEach( function ( elem ) {
        wrap.appendChild( elem );
    });
}
function sortByName() {
    var wrap = document.getElementById("qlistwrap");
    [].map.call( wrap.children, Object ).sort( function ( a, b ) {
        return $(a).children(".headerpane").text().localeCompare($(b).children(".headerpane").text());
    }).forEach( function ( elem ) {
        wrap.appendChild( elem );
    });
}
function sortByRand() {
    var wrap = document.getElementById("qlistwrap");
    [].map.call( wrap.children, Object ).sort( function ( a, b ) {
        return 0.5 - Math.random();
    }).forEach( function ( elem ) {
        wrap.appendChild( elem );
    });
}
function emptyNote(el) {
	var box = $(el);
	if (box.is("textarea") ? el.value === "" : box.is(":empty")) { return; }
	if (box.is("textarea")) { el.value = ""; } else { box.empty(); }
	el.dispatchEvent(new Event("input", {bubbles: true})); // so the save bar knows
}
function clearfeedback() {
	$("textarea[id*=feedback], .fbbox").each(function() { emptyNote(this); });
}
function cleardeffeedback() {
	var els=document.getElementsByTagName("textarea");
	for (var i=0;i<els.length;i++) {
		if (els[i].value==GBdeffbtext) {
			emptyNote(els[i]);
		}
	}
    $("div.fbbox").each(function(i,el) {
        if (el.innerHTML==GBdeffbtext) {
            emptyNote(el);
        }
    });
}

function showgraphtip(el, la, init) {
	var initpts = init;
	if (typeof init == 'string') {
		init = init.replace(/"|'/g,'').split(",");
	}
	for (var j=1;j<Math.max(initpts.length,11);j++) {
		initpts[j] *= 1;  //convert to number
	}
	var drawwidth = initpts[6];
	var drawheight = initpts[7];
	la = la.replace(/\(/g,"[").replace(/\)/g,"]").split(";;")
	if  (la[0]!='') {
		la[0] = '['+la[0].replace(/;/g,"],[")+"]";
	}
	la = '[['+la.join('],[')+']]';
	var id = randID();
	canvases["GBR"+id] = initpts.slice();
	canvases["GBR"+id].unshift("GBR"+id);
	drawla["GBR"+id] = JSON.parse(la);
	var out = '<canvas class="drawcanvas" id="canvasGBR'+id+'" width='+drawwidth+' height='+drawheight+'></canvas>';
	out += '<input type="hidden" id="qnGBR'+id+'"/>';
	tipshow(el, out);
	imathasDraw.initCanvases("GBR"+id);
}

var focuscolorlock = false;
$(initAnswerboxHighlights);
function initAnswerboxHighlights() {
	$("input[id*='-']").each(function(i, el) {
		var partname = $(el).attr("id").replace(/scorebox/,'');
		var idparts = partname.split("-");
		var qn = (idparts[0]*1+1)*1000+idparts[1]*1;
		$(el).off("mouseover.ansbox").on("mouseover.ansbox", function () {
			if (!focuscolorlock) {$("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", #scorebox"+partname+", #ptpos"+partname).css("background-color","#FFC")};
		}).off("mouseout.ansbox").on("mouseout.ansbox", function () {
			if (!focuscolorlock) {$("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", #scorebox"+partname+", #ptpos"+partname).css("background-color","")};
		}).off("focus.ansbox").on("focus.ansbox", function () {
			focuscolorlock = true;
			$("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", #scorebox"+partname+", #ptpos"+partname).css("background-color","#FFC");
		}).off("blur.ansbox").on("blur.ansbox", function () {
			focuscolorlock = false;
			$("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", #scorebox"+partname+", #ptpos"+partname).css("background-color","");
		});
	});

	$("input[id^='showansbtn']").each(function(i, el) {
		var partname = $(el).attr("id").substring(10);
		var idparts = partname.split("-");
		if (idparts.length>1) {
			var qn = (idparts[0]*1+1)*1000+idparts[1]*1;
			$(el).off("mouseover.ansbox").on("mouseover.ansbox", function (e) {
				if (!focuscolorlock) {$(e.target).closest('.bigquestionwrap').parent()
					.find("#qn"+qn+", #tc"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", input[id^=scorebox][id$="+partname+"], #ptpos"+partname).css("background-color","#FFC");
				};
			}).off("mouseout.ansbox").on("mouseout.ansbox", function (e) {
				if (!focuscolorlock) {$(e.target).closest('.bigquestionwrap').parent()
					.find("#qn"+qn+", #tc"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", input[id^=scorebox][id$="+partname+"], #ptpos"+partname).css("background-color","")};
			});
		}
	});
	$("input[id^='qn'], input[id^='tc'], select[id^='qn'], div[id^='qnwrap'], span[id^='qnwrap'], span[id^='mqinput-qn']").each(function(i,el) {
		var qn = $(el).attr("id");
		if (qn.length>6 && qn.substring(0,6)=="qnwrap") {
			qn = qn.substring(6)*1;
		} else if (qn.length>6 && qn.substring(0,10)=="mqinput-qn") {
			qn = qn.substring(10)*1;
		} else {
			qn = qn.substring(2)*1;
		}
		if (qn>999) {
			var partname = (Math.floor(qn/1000)-1)+"-"+(qn%1000);
			$(el).on("mouseover.ansbox focus.ansbox").on("mouseover.ansbox focus.ansbox", function (e) {
				if (!focuscolorlock) {$(e.target).closest('.bigquestionwrap').parent()
					.find("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", input[id^=scorebox][id$="+partname+"], #ptpos"+partname).css("background-color","#FFC")};
			}).on("mouseout.ansbox blur.ansbox").on("mouseout.ansbox blur.ansbox", function (e) {
				if (!focuscolorlock) {$(e.target).closest('.bigquestionwrap').parent()
					.find("#qn"+qn+", #tc"+qn+", #mqinput-qn"+qn+", #qnwrap"+qn+", #showansbtn"+partname+", input[id^=scorebox][id$="+partname+"], #ptpos"+partname).css("background-color","")};
			});
		}
	});
};

var sidebysideenabled = false;
function sidebysidegrading(state) {
    if (typeof state === 'undefined') {
        sidebysideenabled = !sidebysideenabled;
    } else {
        if (state == sidebysideenabled) { return; }
        sidebysideenabled = state;
    }
    if (sidebysideenabled) {
        if ($("body").hasClass("fw1000")) { $("body").data("origfw", "fw1000");}
        if ($("body").hasClass("fw1920")) { $("body").data("origfw", "fw1920");}
        $("body").removeClass("fw1000").removeClass("fw1920");
    } else {
        if ($("body").data("origfw")) { $("body").addClass($("body").data("origfw")); }
    }
	if (sidebysideenabled && $(".sidebyside").length == 0) {
        $(".scrollpane").wrap('<div class="sidebyside">');
        $(".sidebyside").append('<div class="sidepreview">');
        $(".sidebyside").css('display','flex').css('flex-wrap','nowrap');
    }
    if (sidebysideenabled) {
        $(".sidepreview").css('border-left','1px solid #ccc').css('padding','10px');
	    $(".scrollpane,.sidepreview").css('width','50%');
    } else {
        $(".sidepreview").css('border-left','').css('padding','0px');
	    $(".scrollpane").css('width','100%');
        $(".sidepreview").css('width','0%');
    }
    sidebysidemoveels(sidebysideenabled);
    if (sidebysideenabled) {
        $(".scrollpane .viewworkwrap").each(function(i,el) {
            $(el).css('margin','0');
            $(el).closest(".sidebyside").find('.sidepreview').append(el);
        });
    } else {
        $(".sidepreview .viewworkwrap").each(function(i,el) {
            $(el).css('margin','');
            $(el).closest(".sidebyside").find('.scrollpane').append(el);
        });
    }
}

function sidebysidemoveels(state,base) {
    if (typeof base === 'undefined') { base = 'body'; }
    if (state) {
		$(base).closest(".sidebyside").find(".sidepreviewtarget").empty();
        $(base).find(".question div.introtext").each(function(i,el) {
            $(el).find(".keywrap.inwrap").insertAfter($(el));
            var tgt = $(el).closest(".sidebyside").find('.sidepreview');
            if (tgt.find(".sidepreviewtarget").length > 0) {
                tgt = tgt.find(".sidepreviewtarget");
            }
            $(el).after('<div class="subdued" id="it_s'+i+'">('+(i+1)+')</div>');
            tgt.append('<div class="subdued" id="it_d'+i+'">('+(i+1)+') </div>').append(el);
        });
        $(base).find(".question .lastfilesub").each(function(i,el) {
            var tgt = $(el).closest(".sidebyside").find('.sidepreview');
            if (tgt.find(".sidepreviewtarget").length > 0) {
                tgt = tgt.find(".sidepreviewtarget");
            }
            $(el).after('<span class="subdued" id="lf_s'+i+'">('+(i+1)+')</span>');
            tgt.append('<span class="subdued" id="lf_d'+i+'">('+(i+1)+') </span>').append(el);
        });
    } else {
        $(base).find("div[id^=it_s").each(function(i,el) {
            let n = el.id.substr(4);
            let srcnum = $('#it_d'+n);
            let tomove = srcnum.next();
            el.replaceWith(tomove[0]);
            srcnum.remove();
        });
        $(base).find("span[id^=lf_s").each(function(i,el) {
            let n = el.id.substr(4);
            let srcnum = $('#lf_d'+n);
            let tomove = srcnum.next();
            el.replaceWith(tomove[0]);
            srcnum.remove();
        });
    }
}

var scrollingscoreboxes = false;
function toggleScrollingScoreboxes(el) {
    if (scrollingscoreboxes) {
        if (el) {el.innerText = _('Floating Scoreboxes')}
    } else {
        if (el) {el.innerText = _('Fixed Scoreboxes')}
    }
    scrollingscoreboxes = !scrollingscoreboxes;
    toggleScrollingScoreboxState(scrollingscoreboxes);
}

var scrollingscoreboxesstate = false;
function toggleScrollingScoreboxState(state) {
    if (state == scrollingscoreboxesstate) { return; }
    scrollingscoreboxesstate = state;
    if (!state) {
        $(window).off('scroll.scoreboxes');
        $(".scoredetails").removeClass("hoverbox").css("position","static").css("width","auto").css("margin-left",0);
        $(".bigquestionwrap .scrollpane").css("margin-bottom","0");
    } else {
        $(window).on('scroll.scoreboxes', updatescoreboxscroll);
        updatescoreboxscroll();
    }
}

function updatescoreboxscroll() {
    var scroll = window.scrollY || window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop || 0;
    var viewbot = scroll + document.documentElement.clientHeight;
    var wraps = document.getElementsByClassName("bigquestionwrap");
    var objtop, scoredet, objbot;
    for (var i=0; i<wraps.length; i++) {
        if (wraps[i].style.display == "none") { continue; }
		if (!wraps[i].querySelector(".scrollpane")) { continue; }
        var rect = wraps[i].querySelector(".scrollpane").getBoundingClientRect();
        objtop = rect.top + scroll; 
        scoredet = wraps[i].querySelector(".scoredetails");
        objbot = objtop + wraps[i].querySelector(".scrollpane").offsetHeight + scoredet.offsetHeight ;
        if (viewbot > objtop + scoredet.offsetHeight + 20 && 
            viewbot < objbot && 
            scoredet.offsetHeight < .5*document.documentElement.clientHeight 
        ) {
            if (scoredet.style.position == "static") { 
                scoredet.style.width = $(scoredet).width() + "px";
                wraps[i].querySelector(".scrollpane").style.marginBottom = scoredet.offsetHeight + "px";
                scoredet.style.position = "fixed";
                scoredet.style.bottom = 0;
                scoredet.style.marginLeft = '5px';
                scoredet.classList.add("hoverbox");
            }
        } else {
            scoredet.style.position = "static";
            scoredet.style.width = 'auto';
            scoredet.style.marginLeft = '0';
            wraps[i].querySelector(".scrollpane").style.marginBottom = 0;
            scoredet.classList.remove("hoverbox");
        }
    };
}
