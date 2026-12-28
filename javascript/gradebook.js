function chgfilter() {
	var cat = document.getElementById("filtersel").value;
	var toopen = basesite+"?cid="+cid+"&stu="+stu+"&catfilter=" + encodeURIComponent(cat);
	window.location = toopen;
}
function chgsecfilter() {
	var sec = document.getElementById("secfiltersel").value;
	var toopen = basesite+"?cid="+cid+"&stu="+stu+"&secfilter=" + encodeURIComponent(sec);
	window.location = toopen;
}
function chgnewflag() {
	var toopen = basesite+"?cid="+cid+"&stu="+stu+"&togglenewflag=true";
	basicahah(toopen,"newflag",_('Recording...'));
}
function chgstu(el) {
	$('#updatingicon').show();
	var from = new URLSearchParams(window.location.search).get("from"); // the way back stays the one they came by
	var toopen = basesite+"?cid="+cid+"&stu="+el.value+(from ? "&from="+encodeURIComponent(from) : "");
	window.location = toopen;
}
function stepstu(dir) {
	var sel = document.getElementById("userselect");
	var newidx = sel.selectedIndex + dir;
	if (newidx < 0 || newidx >= sel.options.length) { return; }
	sel.selectedIndex = newidx;
	chgstu(sel);
}
// gbmode is a bitfield; gbfields (defined by the page) maps field name to [shift, mask]
function gbSetField(gbmode, field, val) {
	var f = gbfields[field];
	return (gbmode & ~(f[1] << f[0])) | ((val & f[1]) << f[0]);
}
function chggbfilters() {
	var gbmode = gbSetField(gbmodebase, "hidenc", $("#hidenc").val());
	gbmode = gbSetField(gbmode, "availshow", $("#availshow").val());
	window.location = basesite+"?cid="+cid+"&stu="+stu+"&gbmode="+gbmode;
}
function chglockedtoggle() {
	var gbmode = gbSetField(gbmodebase, "hidelocked", $("#lockedtoggle").val());
	window.location = basesite+"?cid="+cid+"&stu="+stu+"&gbmode="+gbmode;
}
function chglinktoggle() {
	var gbmode = gbSetField(gbmodebase, "links", $("#linktoggle").val());
	window.location = basesite+"?cid="+cid+"&stu="+stu+"&gbmode="+gbmode;
}
function setupGBpercents() {
  var colpts = [];
  $("thead tr:first-child th").each(function(i,el) {
	let col = el.cellIndex;
  	if (el.className.match(/nocolorize/)) {
  		colpts[col] = -1;
  	} else if (el.hasAttribute('data-pts')) {
  		colpts[col] = 1*el.getAttribute('data-pts');
  	} else {
  		colpts[col] = 100;
  	}
  });
  $("tbody td").each(function(i,el) {
	let col = el.cellIndex;
    if (el.innerHTML.match(/data-tip/) || colpts[col]==-1) {return;}
  	var a = $(el).find("a");
  	if (a.length>0) {
  	  el = a[0];
  	} else {
  		a = $(el).find("div");
  		if (a.length>0) {
  			el = a[0];
  		}
  	}
    // "40 of 50", in any language, or "40" in a column whose points are known. data-pct is not rounded.
    if (p = el.textContent.match(/^\s*(\d+\.?\d*)\s*[^\d\s.][^\d.]*\s(\d+\.?\d*)\s*$/)) {
      var pct = p[2]>0?Math.round(1e8*p[1]/p[2])/1e6:0;
			$(el).attr("data-ptv", p[0]).attr("data-pct", pct);
			if (gbmod.pts!=0) {
				$(el).text(stemWords.percent(pct, 100));
			}
    } else if (p = el.textContent.match(/^\s*(\d+(\.\d*)?)\s*$/)) {
      var pct = colpts[col]>0?Math.round(1e8*p[1]/colpts[col])/1e6:0;
			$(el).attr("data-ptv", p[0]).attr("data-pct", pct);
			if (gbmod.pts!=0) {
				$(el).text(stemWords.percent(pct, 100));
			}
    }
 });
};
$(function() {
	$("input[name=links]").on("change",function(e) {
		let val = $(this).val();
		var gbmode = gbSetField(gbmodebase, "links", val);
		$.ajax({
			url: basesite+"?cid="+cid+"&setgbmodeonly=true&gbmode="+gbmode,
			type: "GET"
		}).done(function( data ) {
			gbmod.links = val;
			gbmodebase = gbmode;
		});
	});
	$("input[name=pts]").on("change",function(e) {
		var val = 1*$(this).val();
		if (val != gbmod.pts) {
			var gbmode = gbSetField(gbmodebase, "showpercents", val);
			$(".stem-gb-points").prop("hidden", val != 0); // the Grade column keeps its percent beside them
			if (val == 0) { //show points
				$("*[data-ptv]").each(function() {
					$(this).text($(this).attr("data-ptv"));
				});
			} else { //show percents
				$("*[data-pct]").each(function() {
					$(this).text(stemWords.percent($(this).attr("data-pct"), 100));
				});
			}
			$.ajax({
				url: basesite+"?cid="+cid+"&setgbmodeonly=true&gbmode="+gbmode,
				type: "GET"
			}).done(function( data ) {
				gbmod.pts = val;
				gbmodebase = gbmode;
			});
		}
	});
	$("input[name=pics]").on("change",function(e) {
		let val = $(this).val();
		var gbmode = gbSetField(gbmodebase, "showpics", val);
		
		if (val == 0) {
			$(".pii-image").hide();
		} else {
			$(".pii-image").each(function() {
				let cursrc = $(this).attr('src');
				if (val == 1) {
					$(this).attr('src', cursrc.replace(/userimg_(?!sm)/,'userimg_sm'));
				} else if (val == 2) {
					$(this).attr('src', cursrc.replace(/userimg_sm/,'userimg_'));				
				}
			});
			$(".pii-image").show();
		}
		
		$.ajax({
			url: basesite+"?cid="+cid+"&setgbmodeonly=true&gbmode="+gbmode,
			type: "GET"
		}).done(function( data ) {
			gbmod.showpics = val;
			gbmodebase = gbmode;
		});
		//TODO: actually change pics display
	});
	$("input[name=newflag]").on("change",function(e) {
		chgnewflag();
	});
	$("input[name=hdrs]").on("change",function(e) {
		let val = $(this).val();
		var gbmode = gbSetField(gbmodebase, "headerunlocked", 1-val); // inverted
		if (val==0) {
			if ($("body").attr("class").match(/fw\d+/)) {
				$("body").attr("data-fw", $("body").attr("class").replace(/.*(fw\d+).*/,'$1'));
				$("body").removeClass("fw1000 fw1920").addClass("notfw");
			}
			$("#tblcontmyTable").removeClass("sticky-table");
			setCookie("skiplhdrwarn_"+cid, 0);
			$("#pgwgroup").hide();
		} else {
			$("#tblcontmyTable").addClass("sticky-table");
			$("#pgwgroup").show();
		}
		$.ajax({
			url: basesite+"?cid="+cid+"&setgbmodeonly=true&gbmode="+gbmode,
			type: "GET"
		}).done(function( data ) {
			gbmod.headerlockdef = 1-val;
			gbmodebase = gbmode;
		});
	});
	$("input[name=pgw]").on("change",function(e) {
		var val=$(this).val();
		setCookie("gbfullw-"+cid, val);

		if (val == 0) {
			if (!$("body").attr("class").match(/fw\d+/)) {
				$("body").removeClass("notfw").addClass($("body").attr("data-fw"));
			}
		} else {
			if ($("body").attr("class").match(/fw\d+/)) {
				$("body").attr("data-fw", $("body").attr("class").replace(/.*(fw\d+).*/,'$1'));
				$("body").removeClass("fw1000 fw1920").addClass("notfw");
			}
		}

		gbmod.fullwidth = val;
	});
});
$(function() {
	$("th a, th select").bind("click", function(e) { e.stopPropagation(); });
});
function makeofflineeditable(el) {
	var anchors = document.getElementsByTagName("a");
	for (var i=0;i<anchors.length;i++) {
		if (anchors[i].closest("#myTable td") && (bits=anchors[i].href.match(/addgrades.*gbitem=(\d+)/))) {
			if (!anchors[i].textContent.match(/\d/)) { // "No score yet"
			    type = "newscore";
			} else {
			    type = "score";
			}
			anchors[i].style.display = "none";
			var newinp = document.createElement("input");
			newinp.size = 4;
			if (type=="newscore") {
			    newinp.name = "newscore["+bits[1]+"]";
			} else {
			    newinp.name = "score["+bits[1]+"]";
			    newinp.value = anchors[i].textContent.match(/-?[\d.]+/)[0]; // from "8 of 10 (80%)"
			}
			anchors[i].parentNode.appendChild(newinp);
		}
	}
	document.getElementById("savechgbtn").style.display = "";
	el.onclick = null;
	// the menu would cover the first box
	el.closest("details").open = false;
	var first = document.querySelector('#myTable td input[name*="score["]');
	if (first) { first.focus(); }
}
// a cell's score without the words that go with it, such as "3 of 5 answered"
function stemScoreText(td) {
	var copy = td.cloneNode(true);
	copy.querySelectorAll(".stem-note, .stem-feedback-sign, .stem-zero, .sr-only").forEach(function (el) { el.remove(); });
	return copy.textContent;
}
function conditionalColor(table,type,low,high) {
	var tbl = document.getElementById(table);
	if (type==0) {  //instr gb view
		var poss = [];
		var startat = 2;
		var ths = tbl.getElementsByTagName("thead")[0].getElementsByTagName("th");
		for (var i=0;i<ths.length;i++) {
			let idx = ths[i].cellIndex;
			if (ths[i].hasAttribute("data-pts")) {
				poss[idx] = parseFloat(ths[i].getAttribute("data-pts"));
				if (poss[idx]==0) {poss[idx]=.0000001;}
			} else {
				poss[i] = 100;
				if(ths[i].className.match(/nocolorize/)) {
					startat++;
				}
			}
		}

		var trs = tbl.getElementsByTagName("tbody")[0].getElementsByTagName("tr");
		var v, perc;
		for (var j=0;j<trs.length;j++) {
			var tds = trs[j].getElementsByTagName("td");
			for (var i=0;i<tds.length;i++) {
				let idx = tds[i].cellIndex;
				if (idx < startat) { continue; }
				if (low==-1) {
					if (tds[i].className.match("isact")) {
						tds[i].style.backgroundColor = "#99ff99";
					} else {
						tds[i].style.backgroundColor = "#ffffff";
					}
				} else {
					v = stemScoreText(tds[i]);

                    if (low==-2) {
                        if (v.match(/\d/) && !tds[i].querySelector(".stem-nc")) {
                            tds[i].style.backgroundColor = "#99ff99";
                        } else if (v.match(/\d/)) {
                            tds[i].style.backgroundColor = "#ff9999";
                        } else {
                            tds[i].style.backgroundColor = "#ffffff";
                        }
                        continue;
                    }
					if (tds[i].querySelector("[data-pct]")) {
						perc = parseFloat(tds[i].querySelector("[data-pct]").getAttribute("data-pct"));
					} else if (k = v.match(/([\d\.]+)%/)) {
						perc = parseFloat(k[1]);
					} else if (k = v.match(/(\d+\.?\d*)\s+[^\d\s.][^\d.]*\s(\d+\.?\d*)/)) {
						if (k[2]==0) { perc = 0;} else { perc = Math.round(1e8*parseFloat(k[1])/parseFloat(k[2]))/1e6;}
					} else if (tds[i].querySelector(".stem-missing, .stem-none, .stem-zero")) {
						perc = 0;
					} else {
						v = v.replace(/[^\d\.]/g,"");
						if (v=="") {
							continue;
						} else {
							perc = Math.round(1e8*parseFloat(v)/poss[idx])/1e6;
						}
					}

					if (perc<low) {
						tds[i].style.backgroundColor = "#ff9999";

					} else if (perc>=high) {
						tds[i].style.backgroundColor = "#99ff99";
					} else {
						tds[i].style.backgroundColor = "#ffffff";
					}
				}
			}
		}
	} else {
		var trs = tbl.getElementsByTagName("tbody")[0].getElementsByTagName("tr");
		for (var j=0;j<trs.length;j++) {
			var tds = trs[j].getElementsByTagName("td");
			var poss = stemScoreText(tds[1]).replace(/[^\d\.]/g,"");
			var v = stemScoreText(tds[2]).replace(/[^\d\.]/g,"");
			if (v/poss<low/100) {
				tds[2].style.backgroundColor = "#ff6666";

			} else if (v/poss>high/100) {
				tds[2].style.backgroundColor = "#66ff66";
			} else {
				tds[2].style.backgroundColor = "#ffffff";

			}

		}
	}
}
function updateColors(el) {
	if (el.value==0) {
		var tds=document.getElementById("myTable").getElementsByTagName("td");
		for (var i=0;i<tds.length;i++) {
			tds[i].style.backgroundColor = "";
		}
	} else {
		var s = el.value.split(/:/);
		conditionalColor("myTable",0,s[0],s[1]);
	}
	setCookie("colorize-"+cid, el.value);
}
function copyemails() {
	var ids = [];
	$("#myTable input:checkbox:checked").each(function(i) {
		ids.push(this.value);
	});
	GB_show("Emails","viewemails.php?cid="+cid+"&ids="+ids.join("-"),500,500);
}

function lockcol() {
	$("#tblcontmyTable").toggleClass("sticky-table");
	setCookie('gblhdr-'+cid, 1);
}
function cancellockcol() {
	setCookie('gblhdr-'+cid, 0);
}
function highlightrow(el) {
	$(el).addClass("highlight");
}
function unhighlightrow(el) {
	$(el).removeClass("highlight");
}
function postGBform(val) {
	$("#qform").append($("<input>", {name:"posted", value:val, type:"hidden"})).submit();
}

// two-row sticky header: offset the second row by the height of the first
function gbSetHdrOffset() {
	var t = document.getElementById("myTable");
	if (!t || !t.tHead || t.tHead.rows.length < 2) { return; }
	var set = function () {
		t.style.setProperty("--hdr1h", t.tHead.rows[0].getBoundingClientRect().height + "px");
	};
	set();
	window.addEventListener("resize", set);
	if (window.ResizeObserver) { new ResizeObserver(set).observe(t.tHead.rows[0]); }
}

// "Select ..." in a page's More menu: tick boxes by the rows and a bar with what can be done for the ticked ones
function stemSelecting(form, selector) {
	var bar = document.getElementById("stem-gb-bulk");
	var start = form.ownerDocument.querySelector('a[href="#stem-gb-bulk"]');
	if (!bar || !start) { return; } // teachers only
	function boxes() { return Array.from(form.querySelectorAll(selector)); }
	function selecting(on) {
		form.classList.toggle("stem-selecting", on);
		form.querySelectorAll(".stem-tick").forEach(function (cell) { cell.hidden = !on; });
		bar.hidden = !on;
		if (!on) { boxes().forEach(function (box) { box.checked = false; }); }
		count();
	}
	function count() {
		boxes().forEach(function (box) { if (box.closest("tr").hidden) { box.checked = false; } }); // "Select all" means the ones on the page
		var ticked = boxes().filter(function (box) { return box.checked; }).length;
		bar.querySelector(".stem-ticked").textContent = ticked;
		bar.querySelectorAll(".stem-needs-tick").forEach(function (button) { button.disabled = ticked === 0; });
		if (ticked > 0 && bar.hidden) { selecting(true); }
	}
	// "Select all" and "Clear" tick the boxes in their own click handlers, so count after those have run
	form.addEventListener("click", function () { setTimeout(count, 0); });
	form.addEventListener("change", count);
	start.addEventListener("click", function (event) {
		event.preventDefault();
		start.closest("details").open = false;
		selecting(true);
		(boxes()[0] || bar).focus();
	});
	bar.querySelector(".stem-gb-done").addEventListener("click", function () {
		selecting(false);
		start.closest("details").querySelector("summary").focus();
	});
	count(); // coming back with Back: the browser keeps the ticks
}

// One student's grades: the row menus and choosing several assignments
function stemStudentGrades() {
	var form = document.getElementById("qform");
	if (!form) { return; }
	stemSelecting(form, 'input[name$="chk[]"]');
	form.querySelectorAll("button[data-confirm]").forEach(function (button) {
		button.addEventListener("click", function () {
			if (!confirm(button.dataset.confirm)) { return; }
			// this row alone, whatever else is ticked
			form.querySelectorAll('input[name$="chk[]"]').forEach(function (box) {
				box.checked = box.closest("tr") === button.closest("tr");
			});
			postGBform(button.value);
		});
	});
}

// The class gradebook: choosing students, and the list of students a phone gets in place of the wide table.
function stemGradebook() {
	var form = document.getElementById("qform");
	var table = document.getElementById("myTable");
	var pick = document.getElementById("stem-gb-pick");
	var sort = document.getElementById("stem-gb-sort");
	if (!form || !table) { return; }
	stemSelecting(form, 'input[name="checked[]"]');

	// one assignment at a time: its scores stand where the percent stood
	var works = Array.from(pick.options).map(function (option) { return option.value; });
	function show() {
		var col = pick.value;
		table.classList.toggle("stem-gb-one", col !== "");
		document.querySelectorAll(".stem-gb-ways").forEach(function (ways) { ways.hidden = ways.dataset.col !== col; });
		Array.from(table.tHead.rows).concat(Array.from(table.tBodies[0].rows)).forEach(function (row) {
			Array.from(row.cells).forEach(function (cell) {
				var at = String(cell.cellIndex);
				cell.classList.toggle("stem-picked", col !== "" && at === col);
				cell.classList.toggle("stem-unpicked", col !== "" && at !== col && works.indexOf(at) > -1);
			});
		});
	}
	// the Sort list presses the column's own button, in the heading, which a phone does not show
	function order() {
		var cells = Array.from(table.tHead.rows[0].cells);
		var cell = cells[0];
		if (sort.value === "low") {
			cell = pick.value !== "" ? cells[pick.value]
				: cells.find(function (c) { return c.classList.contains("stem-gb-total"); }) || cell;
		}
		var button = cell.querySelector("button.tsortbtn");
		if (!button) { return; }
		cell.removeAttribute("aria-sort");
		cell.direction = "descending"; // turned round by the press
		button.click();
	}
	// on a phone the filters open from "More"; their own button is there only while one is on, to say so
	var filter = document.getElementById("stem-gb-filter"), said = filter.querySelector("summary");
	var open = document.querySelector('a[href="#stem-gb-filter"]');
	function count() { filter.classList.toggle("stem-filter-on", said.textContent !== _("Filter")); }
	if (open) {
		open.addEventListener("click", function (event) {
			event.preventDefault();
			event.stopPropagation(); // or the press counts as one outside the filters, and closes them
			open.closest("details").open = false;
			filter.open = true;
			filter.querySelector("select").focus();
		});
		// closed again with its button out of sight: the keyboard goes back to the dots it came from
		filter.addEventListener("toggle", function () {
			var at = document.activeElement;
			if (!filter.open && getComputedStyle(said).visibility === "hidden" && (at === document.body || filter.contains(at))) {
				open.closest("details").querySelector("summary").focus({preventScroll: true});
			}
		});
	}
	count();
	// only the students who may need help, and the button says a filter is on
	var help = document.getElementById("stem-gb-help");
	if (help) {
		var plain = said.textContent;
		var narrow = function () {
			Array.from(table.tBodies[0].rows).forEach(function (row) {
				row.hidden = help.value !== "" && !row.querySelector(".stem-help-mark") && !row.classList.contains("stem-gb-average");
			});
			said.textContent = help.value === "" ? plain : _("Filter (on)");
			count();
		};
		help.addEventListener("change", narrow);
		narrow(); // coming back with Back: the browser keeps the choice
	}
	pick.addEventListener("change", function () {
		show();
		if (sort.value === "low") { order(); }
	});
	sort.addEventListener("change", order);
	// a heading sorts too, and the Sort list says how the table stands
	table.tHead.addEventListener("click", function () {
		setTimeout(function () {
			var cells = Array.from(table.tHead.rows[0].cells);
			var up = cells.find(function (cell) { return cell.getAttribute("aria-sort") === "ascending"; });
			var low = pick.value !== "" ? cells[pick.value] : cells.find(function (cell) { return cell.classList.contains("stem-gb-total"); });
			sort.value = !up ? "" : (up === cells[0] ? "name" : (up === low ? "low" : ""));
		}, 0);
	});
	show();
	if (sort.value === "low") { order(); }
	else if (sort.value === "") { sort.value = "name"; }
}
