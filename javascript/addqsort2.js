//IMathAS: Utility JS for reordering addquestions existing questions
//(c) 2007 IMathAS/WAMAP Project
//Must be predefined:
//beentaken, defpoints
//itemarray: array
//	item: array ( questionid, questionsetid, description, type, points, canedit ,withdrawn )
//	group: array (pick n, without (0) or with (1) replacement, array of items)

//output submitted via AHAH is new assessment itemorder in form:
// item,item,n|w/wo~item~item,item

$(document).ready(function () {
    $(window).on("beforeunload", function () {
        if (unsent()) {
            return _("Changes not saved"); // the browser asks in its own words
        }
    });

    if (window.tinymce) { tinymce.on("AddEditor", keepActiveEditor); }

    //attach handler to Edit/Collapse buttons and all that are created in
    // future calls to generateTable()
    $(document).on("click", ".text-segment-button", function (e) {
        handleClickTextSegmentButton(e);
    });
    $(window).on("scroll", function () {
        $(".text-segment-button").each(function (index, element) {
            followButtonLocation("#" + element.id);
        });
    });
});

//find position for collapse button in the middle of the visible editor
// selector is the selector for the button
function followButtonLocation(selector) {
    var i = getIndexForSelector(selector);
    var type = getTypeForSelector(selector);
    //text segment which corresponds to this button
    var text_segment_id = "#textseg" + type + i;

    if ($(text_segment_id).hasClass("collapsingsemaphore")) {
        //don't start any animations that could complete after the
        // current collapsing animation completes (race condition)
        return;
    }

    //if the editor is collapsed or is a global button, don't do anything
    if (
        i === undefined ||
        type === "global" ||
        $(text_segment_id).hasClass("collapsed") ||
        $(text_segment_id).hasClass("collapsedheader")
    ) {
        return;
    }
    var button_div = $(selector).parent();
    var $window = $(window);
    var container = button_div.parent();
    var hasfocus = container.children(".mce-edit-focus").length > 0;
    var container_height = container.height();
    //If the editor uses a significant portion of the page, have
    // the collapse button stay in view
    //if (container_height >= 0.3 * $window.height() ) {
    var offset = button_div.position();
    var sidebar_height = button_div.height();
    var foffset = container.offset();
    if (!foffset) { return; } // the list was drawn again while the button was still moving
    var padding = 5;
    // find the middle of the visible portion of the editor
    //var top_limit = Math.max($window.scrollTop(),foffset.top);
    //var bottom_limit = Math.min($window.scrollTop() + $window.height(),
    //					foffset.top + container_height) - sidebar_height;
    //position the button_div by its top rather than bottom
    var initial_top = button_div.css("top");
    button_div.css("top", initial_top);
    button_div.css("bottom", "auto");
    button_div.stop().animate({
        top: Math.max(
            padding,
            //Math.min((bottom_limit + top_limit)/2 - foffset.top,
            //		container_height-sidebar_height - padding) )
            Math.min(
                $window.scrollTop() + (hasfocus ? 60 : 0) + padding - foffset.top,
                container_height - sidebar_height - padding
            )
        )
    });
    //}
}

//When the Edit/collapse button is clicked, call the appropriate function
// with the appropriate selector.
function handleClickTextSegmentButton(e) {
    var i = getIndexForSelector("#" + e.currentTarget.id);
    var type = getTypeForSelector("#" + e.currentTarget.id);

    if (type === "global") {
        var selector = ".textsegment";
    } else {
        var selector = "#textseg" + type + i;
    }

    //toggle expand/collapse based on title of button
    if (
        $("#" + e.currentTarget.id)
            .attr("title")
            .match("Collapse")
    ) {
        collapseAndStyleTextSegment(selector);
    } else {
        expandAndStyleTextSegment(selector, type === "global");
    }
}

var curqlastfocus = [];
function refreshTable() {
    takeEditors();
    var at = document.activeElement, box = boxInUse();
    // Nothing to assign until the assignment has a question.
    var stemAssignButton = document.querySelector(".stem-assign button");
    if (stemAssignButton) {
        stemAssignButton.disabled = itemarray.length === 0;
        var stemHint = document.getElementById("stem-assign-hint");
        if (itemarray.length === 0) {
            stemHint.textContent = _("Add at least one question first.");
            stemHint.hidden = false;
        } else {
            stemHint.hidden = true;
        }
    }
    var moved = rowsMoved(true), html = generateTable();
    box = drawAround(moved ? null : box, html);
    setupTooltips("#curqtbl");
    updateqgrpcookie();
    // an editor that somebody is in is there already
    initeditor("selector", "div.textsegment:not(.mce-content-body)", null, true /*inline*/, editorSetup);
    tinymce.init({
        selector: "h4.textsegment:not(.mce-content-body)",
        license_key: 'gpl',
        inline: true,
        menubar: false,
        statusbar: false,
        branding: false,
        plugins: ["charmap"],
        toolbar: "charmap saveclose",
        setup: editorSetup
    });
    $("textarea.textsegment,input.textsegment").off(".seg").on("focus.seg", function () {
        var i = this.id.match(/[0-9]+$/)[0];
        var type = getTypeForSelector("#" + this.id);
        //if the editor is collapsed, expand it

        if ($(this).hasClass("collapsed") || $(this).hasClass("collapsedheader")) {
            expandAndStyleTextSegment("#textseg" + type + i);
        }
    }).on("input.seg", function () {
        $(this).data('dirty', true);
        $(".savebtn").prop("disabled", false);
        saySaved();
    });
    // only do on new seg 
    // activateLastEditorIfBlank();
    $(".dropdown-toggle").dropdown();
    $("#curqtbl input")
        .off("keydown.doblur")
        .on("keydown.doblur", function (e) {
            if (e.which == 13) {
                e.preventDefault();
                if (this.name.match(/^pts\[/)) { stemSavePoints(); return; }
                // leaves the box and comes back: the browser tells of the change, and measures the next one against it
                this.blur();
                (document.getElementById(this.id) || this).focus();
            }
        });
    $("[id^=pts],[id^=grppts],#defpts")
        .off("change.pts")
        .on("change.pts", updatePts);
    // a box holds something new before it is left, which is when it is saved
    $("#curqtbl").off(".saved").on("input.saved focusout.saved", function (e) {
        setTimeout(function () {
            // left with something new in it that the browser did not call a change
            if (e.type === "focusout" && e.target.isConnected && e.target !== document.activeElement && boxDiffers(e.target)) {
                $(e.target).trigger("change");
            }
            saySaved();
        }, 0);
    });
    $("[id^=drilldispname]")
        .off("change.drilldispname")
        .on("change.drilldispname", updateDispNames);
    $("#curqtbl *").off("focus.tracker")
        .on("focus.tracker", function(e) {
            var col = $(this).closest("td,th").index();
            var row = $(this).closest("tr").index();
            var rtype = $(this).closest("tbody,thead")[0].nodeName;
            curqlastfocus = [rtype, row, col, (this.id || "").substring(0, 4)];
        });
    // back to where the cursor was, unless it never left or is in another part of the page by now
    if (!box && curqlastfocus.length > 0 && (!at || at === document.body || !at.isConnected)) {
        var focuscands = $("#curqtbl "+curqlastfocus[0]+ " tr").eq(curqlastfocus[1])
            .find("td,th").eq(curqlastfocus[2]).find("input,button,a,select");
        if (curqlastfocus[3] !== "") {
            // multiple inputs can share a cell (e.g. groups); match on id prefix
            var idmatch = focuscands.filter(function () {
                return this.id.substring(0, 4) === curqlastfocus[3];
            });
            if (idmatch.length > 0) {
                focuscands = idmatch;
            }
        }
        focuscands.first().focus();
    }
    // text that was taken in and not sent can still be saved with the button at its editor
    anyEditorDirtyVal = unsent();
    $(".savebtn").prop("disabled", !anyEditorDirtyVal);
    if (box && !anyEditorDirtyVal) {
        $(box).parent().removeClass("highlightborder").find("[id^=edit-button]").stop(true, true).show();
    }
    $("#noqs").toggle(itemarray.length == 0);
    $("#curqform").toggle(itemarray.length != 0);
    if (typeof stemArrange === "function") { stemArrange(itemarray); }
    if (usingASCIIMath) {
        if (box) { // what is new around it; what somebody is writing is left as it is typed
            $(box).parentsUntil("#curqtbl").addBack().siblings().each(function () { rendermathnode(this); });
        } else {
            rendermathnode(document.getElementById("curqtbl"));
        }
    }
}

/** The box of the list that the cursor is in: points, a name or instructions, also while a button or window of its editor is used */
function boxInUse() {
    var at = document.activeElement;
    if (at && at.closest(".tox") && tinymce.focusedEditor) { at = tinymce.focusedEditor.getElement(); }
    return at && at.closest("#curqtbl :is(input:not([type=checkbox]), .textsegment)");
}
/**
 * Puts the new table on the page, around the box somebody is in. That box is never taken off the page, so its words, cursor
 * and undo steps stay, and it still tells that it was changed once it is left. Returns the box, or null when all of it is new.
 */
function drawAround(box, html) {
    var table = document.getElementById("curqtbl"), drawn = document.createElement("div"), typed = {};
    drawn.innerHTML = html;
    var fresh = box && drawn.querySelector(box.id ? "#" + box.id : 'input[name="' + box.name + '"]');
    tinymce.get().forEach(function (editor) {
        if (!fresh || editor.id !== box.id) { editor.remove(); }
    });
    $(table).find("input[name^='pts[']").each(function () { typed[this.name] = this.value; });
    if (fresh) {
        if (box.defaultValue !== fresh.defaultValue) { box.defaultValue = fresh.defaultValue; }
        if (fresh.dataset.lastval !== undefined) { box.dataset.lastval = fresh.dataset.lastval; }
        // instructions keep what goes with their editor
        var old = box.matches(".textsegment") ? box.parentNode : box, now = fresh.matches(".textsegment") ? fresh.parentNode : fresh;
        for (; old !== table; old = old.parentNode, now = now.parentNode) {
            var row = Array.from(now.parentNode.childNodes), i = row.indexOf(now);
            Array.from(old.parentNode.childNodes).forEach(function (node) { if (node !== old) { $(node).remove(); } });
            old.before.apply(old, row.slice(0, i));
            old.after.apply(old, row.slice(i + 1));
        }
    } else {
        table.innerHTML = html;
    }
    // the numbers of "Change points" are only on the page
    $(table).find("input[name^='pts[']").each(function () {
        if (this !== box && this.name in typed) { this.value = typed[this.name]; }
    });
    return fresh ? box : null;
}

//Show the editor toolbar on a newly created text segment
var lastedifblankcnt = 0;
function activateLastEditorIfBlank(at) {
    // the editor takes a moment to load; somebody who has gone on to another box by then stays there
    at = at || document.activeElement;
    if (![at, document.body].includes(document.activeElement)) {
        lastedifblankcnt = 0;
        return;
    }
    for (let i=0; i < itemarray.length; i++) {
        if (itemarray[i][0] == 'text' && itemarray[i][1] == '') {
            if (useed) {
                let to_enable = tinymce.get('textseg' + i);
                if (!to_enable || !to_enable.initialized) {
                    lastedifblankcnt++;
                    if (lastedifblankcnt < 20) {
                        window.setTimeout(activateLastEditorIfBlank, 100, at);
                    }
                    return;
                }
                lastedifblankcnt = 0;
                tinyMCE.setActive(to_enable);
                to_enable.focus(); //dispatch("focus");
            } else {
                document.getElementById('textseg' + i).focus();
            }
        }
    }
}

// "dirty" comes only once, and more may be changed after it was saved: "stemedited" comes with every change (editorSetup)
var EDITS = "dirty undo redo stemedited";
/** An editor calls itself the active one when it is made, and when it is ready (editorSetup). That stays the one somebody is in: windows write to it */
function keepActiveEditor() {
    if (tinymce.focusedEditor) { tinymce.activeEditor = tinymce.focusedEditor; }
}
//this is called by tinycme during initialization
function editorSetup(editor) {
    var i = this.id.match(/[0-9]+$/)[0];
    editor.ui.registry.addButton("saveclose", {
        text: "Save All",
        title: "Save All",
        icon: "save",
        enabled: anyEditorDirtyVal,
        onAction: function (api) {
            highlightSaveButton(false);
            savetextseg(); //Save all text segments
            api.setEnabled(false);
        },
        onSetup: function (api) {
            function updateEnabledState() {
                if (api.isEnabled() != anyEditorDirtyVal) {
                    api.setEnabled(anyEditorDirtyVal);
                }
            }
            editor.on("NodeChange " + EDITS, updateEnabledState);
            updateSaveButtonDimming(editor);
        }
    });
    editor.on("init", function () { // no event of its own comes with all of them: typing, bold, a list, a link, cut, a drop
        var body = editor.getBody();
        new MutationObserver(function (changes) {
            // the marks on the box itself are ours
            if (changes.some(function (change) { return change.target !== body || change.type !== "attributes"; })) {
                editor.dispatch("stemedited");
            }
        }).observe(body, {childList: true, subtree: true, characterData: true, attributes: true});
    });
    editor.on("NodeChange", function (e) {
        // ready: this one made itself the active one, which also hid the toolbar of the one somebody is in
        if (e.initial && tinymce.focusedEditor) { tinymce.focusedEditor.focus(true); }
    });
    editor.on(EDITS, function () {
        updateSaveButtonDimming(editor);
        saySaved();
    });
    editor.on("focus", function (e) {
        var i = this.id.match(/[0-9]+$/)[0];
        var type = getTypeForSelector("#" + this.id);
        var max_height = $("#" + this.id).css("max-height");
        //if the editor is collapsed, expand it
        if (
            max_height !== undefined &&
            max_height !== "none" &&
            max_height !== ""
        ) {
            expandAndStyleTextSegment("#textseg" + type + i);
        }
        /*if (document.documentElement.clientWidth<450 && e.target.contentAreaContainer) {
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    $(e.target.editorContainer).css("left",0).css("width","100%");
                    $(".tox-editor-header").css("max-width","100%");
                    let editortop = $(e.target.contentAreaContainer).offset().top;
                    let height = $(e.target.editorContainer).height();
                    let pos = editortop - height;
                    $(e.target.editorContainer).css("top", pos + "px");
                });
            });
        }*/
    });
    $(".textsegment").on("mouseleave focusout", function (e) {
        highlightSaveButton(true);
    });
    $(".textsegment").on("mouseenter click", function (e) {
        //if rentering the active editor, un-highlight
        if (
            tinymce.activeEditor &&
            tinymce.activeEditor.id === e.currentTarget.id
        ) {
            highlightSaveButton(false);
        }
    });
}

//Highlight all Save All buttons when the mouse leaves an editor
function highlightSaveButton(leaving) {
    if (anyEditorIsDirty()) {
        if (leaving) {
            $("button[data-mce-name='saveclose']")
                .css("transition", "background-color 0s")
                .addClass("highlightbackground");
        } else {
            $("button[data-mce-name='saveclose']")
                .css("transition", "background-color 1s ease-out")
                .removeClass("highlightbackground");
        }
    }
}

//If any editor is dirty, undim the Save All button and
// highlight that editor
var anyEditorDirtyVal = false;
function updateSaveButtonDimming(editor) {
    if (editorIsChanged(editor)) {
        anyEditorDirtyVal = true;
        var editor_id = editor.id;
        $("#" + editor_id)
            .css("transition", "border 0s")
            .removeClass("intro")
            .parent()
            .addClass("highlightborder");
        $("#collapse-buttonglobal").fadeOut();
        var i = getIndexForSelector("#" + editor_id);
        var type = getTypeForSelector("#" + editor_id);
        $("#edit-button" + type + i).fadeOut();
    }
}

function expandAndStyleTextSegment(selector, isglobal) {
    var i = getIndexForSelector(selector);
    var type = getTypeForSelector(selector);

    $(selector).each(function (index, element) {
        expandTextSegment("#" + element.id, isglobal);
    });
    //$("#collapsedtextfade"+i).removeClass("collapsedtextfade");

    //change the exit/collapse button for the corresponding editor
    if (i === undefined || isglobal) {
        //expand all
        //$("#edit-buttonglobal").attr("title","Collapse All");
        //$("#edit-button-spanglobal").removeClass("icon-pencil")
        //							.addClass("icon-shrink2");
        $("span.text-segment-icon")
            .removeClass("icon-pencil")
            .addClass("icon-shrink2");
        $(".text-segment-button:not(.text-segment-button-global)").attr(
            "title",
            "Collapse"
        );
    } else {
        var editor = getEditorForSelector(selector);
        if (editor !== undefined && editor !== null && editor.isDirty()) {
            $("#edit-button" + type + i).fadeOut();
        }
        $("#edit-button" + type + i).attr("title", "Collapse");
        $("#edit-button-span" + type + i)
            .removeClass("icon-pencil")
            .addClass("icon-shrink2");
    }
}

function collapseAndStyleTextSegment(selector) {
    var i = getIndexForSelector(selector);
    var type = getTypeForSelector(selector);

    if (i !== undefined && useed) {
        //Deactivate the editor
        tinymce.get("textseg" + type + i).dispatch("focusout");
    }

    collapseTextSegment(selector);
    //$("#collapsedtextfade"+i).removeClass("collapsedtextfade");

    //toggle the button
    if (i === undefined || type === "global") {
        //collapse all
        //$(".text-segment-button").attr("title","Expand and Edit");
        //$("#edit-buttonglobal").attr("title","Expand All");
        //this is sudden but better than letting the button
        // float out of the editor (poss: use jQueryUI .removeClass(...,200) )
        $(".text-segment-button:not(.text-segment-button-global)")
            .parent()
            .css({ top: "", bottom: "" });
        $(".text-segment-button:not(.text-segment-button-global)").attr(
            "title",
            _("Expand and Edit")
        );

        $("span.text-segment-icon")
            .removeClass("icon-shrink2")
            .removeClass("icon-enlarge2")
            .addClass("icon-pencil");
        //$("#edit-button-spanglobal").removeClass("icon-shrink2")
        //							.removeClass("icon-pencil")
        //							.addClass("icon-enlarge2");
    } else {
        $("#edit-button" + type + i).attr("title", "Expand and Edit");
        $("#edit-button" + type + i)
            .parent()
            .css({ top: "", bottom: "" });
        $("#edit-button-span" + type + i)
            .removeClass("icon-shrink2")
            .addClass("icon-pencil");
    }
}

//adjust the height/width smoothly (could replace with jquery-ui)
function expandTextSegment(selector, isglobal) {
    var type = getTypeForSelector(selector);
    //copy max-height/max-width to height/width temporarily
    var max_height = $(selector).css("max-height");
    var max_width = parseInt($(selector).css("max-width"));

    //temporarily override the max-height/max-width from class style
    //Note: broswer doesn't reflow yet-- happens during .animate()
    $(selector).css("max-height", "none");
    $(selector).css("max-width", "none");

    //remove wrapping for correct height measurement
    $(selector).css("white-space", "normal");

    //Get the unconstrained height/width of the div
    var natural_height = parseInt($(selector).css("height"));
    var natural_width = parseInt($(selector).css("width"));
    $(selector).css("height", max_height);
    $(selector).css("width", max_width);

    //TODO while expanding, also gradually move collapse button to
    // middle height and avoid race condition

    //smoothly set the height to the natural height
    var at = document.activeElement;
    $(selector)
        .stop(true)
        .animate({ height: natural_height, width: natural_width }, 200, function () {
            // when complete...
            var i = getIndexForSelector(selector);
            var type = getTypeForSelector(selector);

            //when animation completes...
            // remove temporary width/max-width and other styles
            $(selector).css("height", "");
            $(selector).css("width", "");
            $(selector).css("max-width", "");
            $(selector).css("max-height", "");

            $(selector).removeClass("collapsed" + type);
            $(selector).css("white-space", "");

            //ensure the collapse button is visible
            followButtonLocation("#edit-button" + type + i);

            //If a single editor was expanded, activate the editor
            //TODO remember whether this was a global expand
            //     if available, also scroll to keep global button fixed
            
            // but not when somebody has gone on to another box by now
            if (!isglobal && [at, document.body].includes(document.activeElement)) {
                $("#textseg" + type + i).focus();
            }
        });
}

function collapseTextSegment(selector) {
    var i = getIndexForSelector(selector);
    var type = getTypeForSelector(selector);
    var collapsed_height = "1.7em"; //must match .collapsed style
    if (i === undefined || type === "global") {
        var button = $("#edit-buttonglobal");
    } else {
        var button = $("#edit-button" + type + i);
    }
    var initialdistfromtop = button.offset().top - $(window).scrollTop();
    $(selector).addClass("collapsingsemaphore");

    //smoothly set the height to the collapsed height
    $(selector)
        .stop(true)
        .animate({ height: collapsed_height }, 200, function () {
            //when animation completes, set max-height
            $(selector).css("max-height", collapsed_height);
            $(selector).css("height", "");
            $(selector)
                .removeClass("collapsingsemaphore")
                .addClass("collapsed" + type);
            //could this be gradual?
            $(window).scrollTop(button.offset().top - initialdistfromtop);

            if (i === undefined || type === "global") {
                $(".text-segment-button")
                    .parent()
                    .css({ top: "", bottom: "" });
                $(".text-segment-button").each(function (index, element) {
                    followButtonLocation("#" + element.id);
                });
            }
        });
}

/** The points in the list, in their boxes: the next change is measured against these, whether or not they are stored yet */
function showPoints() {
    $("[id^=pts-],[id^=grppts-],#defpts").each(function () {
        var row = this.id === "defpts" ? null : itemarray[this.id.split("-")[1]];
        if (row && row.length < 6 && !sharesPoints(row) && this.value === "" && this.defaultValue === "") {
            return; // its questions differ, and the box says so by being empty
        }
        var points = row === null ? defpoints : pointsOf(row.length < 6 ? row[2][0] : row);
        this.value = this.defaultValue = points;
        $(this).attr("data-lastval", points);
    });
}

function getIndexForSelector(selector) {
    var match = selector.match(/[0-9]+$/);
    if (match) {
        var i = match[0];
    }
    //return undefined if the selector doesn't end with a digit
    return i;
}

//returns "header" if the selector contains "header"
// can be used to find a corresponding class name
// e.g. textsegesheader3 -> edit-buttonheader3
function getTypeForSelector(selector) {
    if (selector.match("global")) {
        var type = "global";
    } else if (selector.match("header")) {
        var type = "header";
    } else {
        var type = "";
    }
    return type;
}

//translates a selector to the corresponding editor if possible
function getEditorForSelector(selector) {
    var i = getIndexForSelector(selector);
    var type = getTypeForSelector(selector);

    if (i !== undefined && i.length > 0) {
        var editor = tinymce.get("textseg" + type + i);
    }
    //return undefined if the selector didn't end in a digit
    return editor;
}

function anyEditorIsDirty() {
    return changedEditors().length > 0;
}

function generateMoveSelect2(num) {
    var thisistxt = itemarray[num][0] == "text";
    num++; //adjust indexing
    var sel = "<select id=" + num + ' onChange="moveitem2(' + num + ')" aria-label="' + _('Move question ') + num + '">';
    var qcnt = 1;
    var tcnt = 1;
    var curistxt = false;
    for (var i = 1; i <= itemarray.length; i++) {
        curistxt = itemarray[i - 1][0] == "text";
        sel += '<option value="' + i + '" ';
        if (i == num) {
            sel += "selected";
        }
        if (curistxt) {
            sel += ">Text" + tcnt + "</option>";
        } else if (itemarray[i - 1].length < 6 && itemarray[i - 1][0] > 1) {
            sel += ">Q" + qcnt + "-" + (qcnt + itemarray[i - 1][0] - 1) + "</option>";
        } else {
            sel += ">Q" + qcnt + "</option>";
        }

        if (!curistxt) {
            if (itemarray[i - 1].length < 6) {
                //is group
                qcnt += parseInt(itemarray[i - 1][0]);//itemarray[i-1][2].length;
            } else {
                qcnt++;
            }
        } else {
            tcnt++;
        }
		/*
		curistxt = (itemarray[i-1][0]=="text");
		if (thisistxt) { //moveselect for text item
			sel += "<option value=\""+i+"\" ";
			if (i==num) {
				sel += "selected";
			}
			if (curistxt) {
				sel += ">Text"+tcnt+"</option>";
			} else {
				if (i==itemarray.length) {
					sel += ">End</option>";
				} else {
					sel += ">Q"+qcnt+"</option>";
				}
			}
		} else if (!curistxt) { //if moveselect for question, skip text items
			sel += "<option value=\""+i+"\" ";
			if (i==num) {
				sel += "selected";
			}
			if (itemarray[i-1].length<5) {
				sel += ">Q"+qcnt+"-"+(qcnt+itemarray[i-1][2].length-1)+"</option>";
			} else {
				sel += ">Q"+qcnt+"</option>";
			}
		}
		if (!curistxt) {
			if (itemarray[i-1].length<5) { //is group
				qcnt += itemarray[i-1][2].length;
			} else {
				qcnt++;
			}
		} else {
			tcnt++;
		}
		*/
    }
    sel += "</select>";
    return sel;
}

function generateMoveSelect(num, itemarray) {
    num++; //adjust indexing
    var sel = "<select id=" + num + ' onChange="moveitem2(' + num + ')">';
    for (var i = 1; i <= cnt; i++) {
        sel += '<option value="' + i + '" ';
        if (i == num) {
            sel += "selected";
        }
        sel += ">" + i + "</option>";
    }
    sel += "</select>";
    return sel;
}

function generateShowforSelect(num) {
    var n = 0,
        i = num;
    if (i > 0 && itemarray[i - 1][0] == "text") {
        //no select unless first in list
        return "";
    }
    while (i < itemarray.length && itemarray[i][0] == "text") {
        i++;
    }
    while (i < itemarray.length && itemarray[i][0] != "text") {
        if (itemarray[i].length < 6) {
            //is group
            n += itemarray[i][0]; //pick n from group
        } else {
            n++;
        }
        i++;
    }
    if (!(5 in itemarray[num])) {
        itemarray[num][5] = 0;
    }
    if (n == 0) {
        return "";
    } else {
        out =
            '<label>' + _('Show for') + ' <select id="showforn' +
            num +
            '" onchange="updateTextShowN(' +
            num +
            "," +
            itemarray[num][2] +
            ')">';
        for (j = 1; j <= n; j++) {
            out += '<option value="' + j + '"';
            if (itemarray[num][2] == j) {
                out += " selected";
            }
            out += ">" + j + "</option>";
        }
        out += "</select></label>";
        if (itemarray[num][2] > 1) {
            out +=
                '<br/><select id="showforntype' +
                num +
                '" onchange="updateTextShowNType(' +
                num +
                "," +
                itemarray[num][5] +
                ')" aria-label="' + _('Show behavior') + '">';
            out += "<option value=0";
            if (itemarray[num][5] == 0) {
                out += " selected";
            }
            out += ">" + ("Closed after 1st") + "</option>";
            out += "<option value=1";
            if (itemarray[num][5] == 1) {
                out += " selected";
            }
            out += ">" + _("Expanded for all") + "</option></select>";
        }
        return out;
    }
}

function moveitem2(from) {
    takeEditors();
    var todo = 0;//document.getElementById("group").value;
    var to = document.getElementById(from).value;
    var tomove = itemarray.splice(from - 1, 1);
    if (todo == 0) {
        //rearrange
        itemarray.splice(to - 1, 0, tomove[0]);
    } else if (todo == 1) {
        //group
        if (from < to) {
            to--;
        }
        if (itemarray[to - 1].length < 6) {
            //to is already group
            if (tomove[0].length < 6) {
                //if grouping a group
                for (var j = 0; j < tomove[0][2].length; j++) {
                    itemarray[to - 1][2].push(tomove[0][2][j]);
                }
            } else {
                itemarray[to - 1][2].push(tomove[0]);
            }
        } else {
            //to is not group
            var existing = itemarray[to - 1];
            if (tomove[0].length < 6) {
                //if grouping a group
                tomove[0][2].push(existing);
                itemarray[to - 1] = tomove[0];
            } else {
                itemarray[to - 1] = [1, 0, [existing, tomove[0]], 1, ''];
            }
        }
    }
    submitChanges();
    return false;
}

function ungroupitem(from) {
    takeEditors();
    locparts = from.split("-");
    var tomove = itemarray[locparts[0]][2].splice(locparts[1], 1);
    if (itemarray[locparts[0]][2].length == 1) {
        itemarray[locparts[0]] = itemarray[locparts[0]][2][0];
    }
    itemarray.splice(++locparts[0], 0, tomove[0]);
    submitChanges();
    return false;
}
function removeitem(loc) {
    if (loc.indexOf("-") > -1 || itemarray[loc][0] != "text") {
        var msg = _("Are you sure you want to remove this question?");
    } else {
        var msg = _("Are you sure you want to remove this text segment?");
    }
    if (confirm(msg)) {
        takeEditors();
        doremoveitem(loc);
        submitChanges();
    }
    return false;
}

function removegrp(loc) {
    if (
        confirm(_("Are you sure you want to remove ALL questions in this group?"))
    ) {
        takeEditors();
        doremoveitem(loc);
        submitChanges();
    }
    return false;
}

function fullungroup(loc) {
    takeEditors();
    itemarray = itemarray.slice(0,loc).concat(itemarray[loc][2]).concat(itemarray.slice(loc+1));
    submitChanges();
    return false;
}

function selallgroup(loc) {
    $("#curqtbl input[name^=checked][value^="+loc+"-]").prop("checked", true);
}
function unselallgroup(loc) {
    $("#curqtbl input[name^=checked][value^="+loc+"-]").prop("checked", false);
}

function togglegroupEC(loc) {
    takeEditors();
    var newec = 1 - itemarray[loc][2][0][9];
    for (var i=0; i<itemarray[loc][2].length; i++) {
        itemarray[loc][2][i][9] = newec;
    } 
    submitChanges();
    return false;
}

function doremoveitem(loc) {
    if (loc.indexOf("-") > -1) {
        locparts = loc.split("-");
        if (itemarray[locparts[0]].length < 6) {
            //usual
            itemarray[locparts[0]][2].splice(locparts[1], 1);
            if (itemarray[locparts[0]][2].length == 1) {
                itemarray[locparts[0]] = itemarray[locparts[0]][2][0];
            }
        } else {
            //group already removed
            itemarray.splice(locparts[0], 1);
        }
    } else {
        itemarray.splice(loc, 1);
    }
}

function removeSelected() {
    if (confirm(_("Are you sure you want to remove these questions?"))) {
        takeEditors();
        var form = document.getElementById("curqform");
        var chgcnt = 0;
        for (var e = form.elements.length - 1; e > -1; e--) {
            var el = form.elements[e];
            if (
                el.type == "checkbox" &&
                el.checked &&
                el.value != "ignore" &&
                el.id.match("qc")
            ) {
                val = el.value.split(":");
                doremoveitem(val[0]);
                chgcnt++;
            }
        }
        if (chgcnt > 0) {
            submitChanges();
        }
    }
}

function groupSelected() {
    takeEditors();
    var grplist = new Array();
    var form = document.getElementById("curqform");
    var grppoints = 0;
    var grpextracredit = 0;
    var hasgroup = -1;
    for (var e = form.elements.length - 1; e > -1; e--) {
        var el = form.elements[e];
        if (
            el.type == "checkbox" &&
            el.checked &&
            el.value != "ignore" &&
            !el.value.match(":text") &&
            el.id.match("qc")
        ) { 
            val = el.value.split(":")[0];
            if (val.indexOf("-") > -1) {
                //is group
                val = val.split("-")[0];
                grppoints = itemarray[val][2][0][4]; //point values from first in group
                grpextracredit = itemarray[val][2][0][9];
                hasgroup = val;  // first group will be used
            } else {
            }
            isnew = true;
            for (i = 0; i < grplist.length; i++) {
                if (grplist[i] == val) {
                    isnew = false;
                }
            }
            if (isnew) {
                grplist.push(parseInt(val));
            }
        }
    }
    if (grplist.length < 2) {
        $("#curqtbl input[type=checkbox]").prop("checked", false);
        return;
    }
    // use existing group if found; otherwise use last
    var to = (hasgroup>-1) ? hasgroup : grplist[grplist.length - 1];
    var existingcnt = 0;
    if (itemarray[to].length < 6) {
        //moving to existing group
        existingcnt = itemarray[to][2].length;
        if (grppoints == 0) {
            grppoints = itemarray[to][2][0][4]; //point values from first in group
            grpextracredit = itemarray[to][2][0][9];
        }
    } else {
        var existing = itemarray[to];
        if (grppoints == 0) {
            grppoints = existing[4]; //point values from this question
            grpextracredit = existing[9];
        }
        itemarray[to] = [1, 0, [existing], 1, ''];
        existingcnt = 1;
    }
    for (i = 0; i < grplist.length; i++) {
        // don't move dest item
        if (grplist[i] == to) { continue; }
        //going from last in current to first in current
        tomove = itemarray.splice(grplist[i], 1);
        // adjust indexing if items is before dest
        if (grplist[i] < to) {
            to--;
        }
        if (tomove[0].length < 6) {
            //if grouping a group
            for (var j = 0; j < tomove[0][2].length; j++) {
                //itemarray[to][2].push(tomove[0][2][j]);
                itemarray[to][2].splice(existingcnt + j, 0, tomove[0][2][j]);
            }
        } else {
            //itemarray[to][2].push(tomove[0]);
            itemarray[to][2].splice(existingcnt, 0, tomove[0]);
        }
    }
    for (i = 0; i < itemarray[to][2].length; i++) {
        itemarray[to][2][i][4] = grppoints;
        itemarray[to][2][i][9] = grpextracredit;
    }
    submitChanges();
}

function updatePts() {
    takeEditors();
    var newdefpts = Math.ceil($("#defpts").val());
    $("#defpts").val(newdefpts);
    var olddefpts = $("#defpts").attr("data-lastval");
    var haschg = false;
    if (newdefpts == "" || newdefpts <= 0) {
        newdefpts = olddefpts;
        $("#defpts").val(olddefpts);
    }
    defpoints = 1 * newdefpts; // what is saved: the box may be typed in again by then
    var qparts, curval;
    $("[id^=pts-]").each(function () {
        qparts = $(this).attr("id").split("-");
        curval = $(this).val().replace(/\s/g, "");
        if (curval == "" || !curval.match(/^\d+$/) || 1.0 * curval < 0) {
            curval = $(this).attr("data-lastval");
        }
        if (newdefpts != olddefpts && curval == olddefpts) {
            //update pts to match new default
            curval = newdefpts;
            haschg = true;
        } else if (curval != $(this).attr("data-lastval")) {
            haschg = true;
        }
        itemarray[qparts[1]][4] = curval == newdefpts ? 9999 : curval;
    });
    $("[id^=grppts-]").each(function () {
        qparts = $(this).attr("id").split("-");
        curval = $(this).val().replace(/\s/g, "");
        if (curval == "" || !curval.match(/^\d+$/) || 1.0 * curval < 0) {
            curval = $(this).attr("data-lastval");
        }
        if (curval === "") { // the questions differ, and still do; those on the default follow it
            haschg = haschg || newdefpts != olddefpts;
            return;
        }
        if (newdefpts != olddefpts && curval == olddefpts) {
            //update pts to match new default
            curval = newdefpts;
            haschg = true;
        } else if (curval != $(this).attr("data-lastval")) {
            haschg = true;
        }
        for (var i = 0; i < itemarray[qparts[1]][2].length; i++) {
            itemarray[qparts[1]][2][i][4] = curval == newdefpts ? 9999 : curval;
        }
    });
    showPoints();
    if (haschg) {
        submitChanges();
    } else {
        saySaved();
    }
}

function updateDispNames() {
    var haschg = false;
    $("[id^=drilldispname]").each(function () {
        var qkey = "qn" + $(this).attr("data-qid");
        var newval = $(this).val();
        if (newval != $(this).attr("data-lastval")) {
            haschg = true;
            $(this).attr("data-lastval", newval);
        }
        this.defaultValue = newval;
        drillDispNames[qkey] = newval;
    });
    if (haschg) {
        takeEditors();
        submitChanges();
    }
}

function updateGrpN(num, old_num) {
    takeEditors();
    var nval = Math.floor(document.getElementById("grpn" + num).value * 1);
    if (nval < 1 || isNaN(nval)) {
        nval = 1;
    }
    var box = document.getElementById("grpn" + num);
    box.value = box.defaultValue = nval; // the next change is measured against what is in the list
    if (nval != itemarray[num][0]) {
        itemarray[num][0] = nval;
        submitChanges();
    }
}

function updateGrpT(num, old_type) {
    takeEditors();
    if (
        document.getElementById("grptype" + num).value != itemarray[num][1]
    ) {
        itemarray[num][1] = document.getElementById("grptype" + num).value;
        submitChanges();
    }
}

function updateGrpLabel(num) {
    var box = document.getElementById("grplabel-" + num), grplabelval = box.value.replace(/[|'"~,]/g,'');
    box.value = box.defaultValue = grplabelval;
    takeEditors();
    if (
        grplabelval != itemarray[num][4]
    ) {
        itemarray[num][4] = grplabelval;
        submitChanges();
    }
}

// the three dots of a question's menu, and in words what they open
function questionMenuDots(num) {
    return '<span class="stem-item-options" aria-hidden="true">⋯</span><span class="sr-only">' +
        _("More for question") + " " + num + "</span>";
}

function edittextseg(i) {
    tinyMCE.get("textseg" + i).setContent(itemarray[i][1]);

    if (itemarray[i][3] == 1) {
        tinyMCE.get("textsegheader" + i).setContent(itemarray[i][4]);
    }
}

function savetextseg() {
    takeEditors();
    anyEditorDirtyVal = false;
    if (unsent()) {
        submitChanges();
    }
}
function updateTextShowN(i, old_i) {
    takeEditors();
    itemarray[i][2] = 1.0 * $("#showforn" + i).val();
    submitChanges();
}
function updateTextShowNType(i, old_i) {
    takeEditors();
    itemarray[i][5] = $("#showforntype" + i).val() * 1;
    submitChanges();
}

function chgpagetitle(i) {
    takeEditors();
    if ($("#ispagetitle" + i).is(":checked")) {
        itemarray[i][3] = 1;
        if (itemarray[i][4] == "") {
            var words = strip_tags(itemarray[i][1]).split(/\s+/);
            if (words.length > 2) {
                itemarray[i][4] = words.slice(0, 3).join(" ");
            } else {
                itemarray[i][4] = "Page title (click to edit)";
            }
        }
    } else {
        itemarray[i][3] = 0;
    }
    submitChanges();
}
function strip_tags(txt) {
    //return $("<div/>").html(txt).text();
    return txt
        .replace(/<[^>]+>/gi, " ")
        .replace(/^\s+/, "")
        .replace(/\s+$/, "");
}
/*
function updateTextseg(i) {
	itemarray[i][1] = $("#textseg"+i).val();
}
*/

function generateOutput(items) {
    var itemarray = items || window.itemarray;
    var out = "";
    var text_segments = [];
    var pts = {};
    var extracredit = {};
    var qcnt = 0;
    for (var i = 0; i < itemarray.length; i++) {
        if (itemarray[i][0] == "text") {
            //is text item
            //itemarray[i] is ['text',text,displayforN]
            text_segments.push({
                displayBefore: qcnt,
                displayUntil: qcnt + itemarray[i][2] - 1,
                text: itemarray[i][1],
                ispage: itemarray[i][3],
                pagetitle: itemarray[i][4],
                forntype: itemarray[i][5]
            });
        } else if (itemarray[i].length < 6) {
            //is group
            if (itemarray[i][2].length > 0) { // skip if group is empty; shouldn't happen
                if (out.length > 0) {
                    out += ",";
                }
                out += itemarray[i][0] + "|" + itemarray[i][1] + "|" + (itemarray[i][4] ?? '').replace(/[|'"~,]/g,'');
                for (var j = 0; j < itemarray[i][2].length; j++) {
                    out += "~" + itemarray[i][2][j][0];
                    pts["qn" + itemarray[i][2][j][0]] = itemarray[i][2][j][4];
                    extracredit["qn" + itemarray[i][2][j][0]] = itemarray[i][2][j][9];
                }
                qcnt += itemarray[i][0];
            }
        } else {
            if (out.length > 0) {
                out += ",";
            }
            out += itemarray[i][0];
            pts["qn" + itemarray[i][0]] = itemarray[i][4];
            extracredit["qn" + itemarray[i][0]] = itemarray[i][9];
            qcnt++;
        }
    }
    return [out, text_segments, pts, extracredit];
}

function collapseqgrp(i) {
    var typed = takeEditors();
    itemarray[i][3] = 0;
    updateqgrpcookie();
    refreshTable();
    if (typed) { submitChanges(); }
}
function expandqgrp(i) {
    var typed = takeEditors();
    itemarray[i][3] = 1;
    updateqgrpcookie();
    refreshTable();
    if (typed) { submitChanges(); }
}
function updateqgrpcookie() {
    var closegrp = [];
    var qcnt = 0;
    for (var i = 0; i < itemarray.length; i++) {
        if (itemarray[i][0] == "text") {
            continue;
        }
        if (itemarray[i].length < 6) {
            //is group
            if (itemarray[i][3] == 0) {
                closegrp.push(qcnt);
            }
        }
        qcnt++;
    }
    setCookie("closeqgrp-" + curaid, closegrp.join(","));
}

// how many questions and points so far, wherever the page says it: some of it comes after the list's own script
var assignmentTotals = [0, 0];
function showTotals() {
    $("#pttotal").text(assignmentTotals[1]);
    $("[data-stem-picked]").text(assignmentTotals[0] ? "(" + assignmentTotals[0] + ")" : "");
}
$(showTotals);

// Students have started: points show as words until "Change points" is pressed, then as boxes. Saving them
// goes through stempoints.php, which also updates every score.
var changingPoints = false;
function lockedPoints(qid, points, namedBy) {
    return !changingPoints ? points : '<input type="number" min="0" max="9998" step="1" required name="pts[' + qid + ']" value="' + points + '" ' +
        (namedBy ? 'aria-labelledby="' + namedBy + '"' : 'aria-label="' + _('Points for questions in group') + '"') + '/>';
}
// A group that uses only some of its questions gives each the same points, since a student may get any of them.
// One that uses them all may give each its own (as modquestion2.php and updateptsposs.php have it).
function sharesPoints(item) {
    return item[0] < item[2].length;
}
function pointsOf(q) {
    return q[4] == 9999 ? defpoints : q[4];
}
function stemEditPoints(on) {
    var typed = takeEditors();
    changingPoints = on;
    redraw();
    if (typed) { submitChanges(); }
    document.querySelectorAll("[data-stem-points]").forEach(function (button) { button.hidden = !on; });
    $("#stem-points-edit, #stem-copy").prop("hidden", on);
    var first = document.querySelector("#curqtbl input[name^=pts]");
    if (on && first) {
        first.focus();
        first.select();
    } else {
        document.getElementById("stem-points-edit").focus();
    }
}
function stemSavePoints() {
    var form = document.getElementById("stem-points"), boxes = [].slice.call(document.querySelectorAll("#curqtbl input[name^=pts]"));
    if (!boxes.every(function (box) { return box.reportValidity(); }) ) { return; }
    // only what was changed: a box may stand for more than one question
    boxes = boxes.filter(function (box) { return Number(box.value) !== Number(box.defaultValue); });
    if (boxes.length === 0) { stemEditPoints(false); return; }
    saveFirst(function () {
        boxes.forEach(function (box) {
            var sent = form.appendChild(box.cloneNode());
            sent.type = "hidden";
            sent.value = box.value;
            box.defaultValue = box.value; // it is on its way, so leaving does not ask
        });
        form.submit();
    });
}

function generateTable() {
    if (lastStored === null) { lastStored = listAsText(); } // as the page came, or as it was just read again
    drawnItems = itemarray.slice();
    drawnRows = rowsOf(itemarray);
    itemcount = itemarray.length;
    var alt = 0;
    var ln = 0;
    var pttotal = 0;
    var html = "";
    var totalcols = 7; // the ID and Avg Time columns are hidden
    var tottime = 0;
    var totstdev = 0;
    var totcnt = 0;
    var totmissing = false;

    // said once when it is true of every question
    var samefor = itemarray.reduce(function (all, item) {
        return item[0] == "text" ? all : all.concat(item.length < 6 ? item[2] : [item]);
    }, []);
    var allsame = samefor.length > 1 && samefor.every(function (q) { return (q[7] & 256) == 256; });
    html += "<table cellpadding=5 class='gb questions-in-assessment" + (beentaken ? " stem-started" : "") + "'><thead><tr>";
    if (!beentaken) {
        html += "<th><span class='sr-only'>Select</span></th>";
    }
    html += "<th><span aria-hidden='true'>#</span><span class='sr-only'>" + _("Order") + "</span></th>";
    //return "<span onclick=\"toggleCollapseTextSegments();//refreshTable();\" style=\"color: grey; font-weight: normal;\" >[<span id=\"collapseexpandsymbol\">"+this.getCollapseExpandSymbol()+"</span>]</span>";
    html += "<th>" + _("Question");
    html +=
        "</th><th><span class=\"sr-only\">" +
        _("Features") +
        "</span></th><th class='stem-qid'>ID</th><th>" +
        _("Type") +
        "</th><th class='stem-qid'>" +
        _("Avg Time") +
        "</th>";
    html += "<th class='stem-qpts'><span class='stem-qpts-head'>" + _("Points") + "</span>";
    if (!beentaken) {
        html +=
            "<br/><span class=small><label>" +
            _("Default") + "<span class='stem-pts-word'> " + _("points") + "</span>" +
            ': <input id="defpts" type=number min=0 step=1 size=2 value="' +
            defpoints +
            '" data-lastval="' +
            defpoints +
            '"/></label></span>';
    }
    html += "</th>";
    html += "<th><span class='sr-only'>" + _("Actions") + "</span></th>";
    html += "</thead><tbody>";
    var text_segment_count = 0;
    var curqnum = 0;
    var curqitemloc = 0;
    var curgrppoints = 0;
    var badgrppoints = false;
    var badthisgrppoints = false;
    var grppoints = -1;
    var grpextracredit = -1;
    var ECmark = ' <span data-tip="' + _('Extra Credit') + '">' + _('EC') + '</span>';
    for (var i = 0; i < itemcount; i++) {
        curistext = 0;
        curisgroup = 0;
        if (itemarray[i][0] == "text") {
            var curitems = new Array();
            curitems[0] = itemarray[i];
            curistext = 1;
        } else if (itemarray[i].length < 6) {
            //is group
            curitems = itemarray[i][2];
            curisgroup = 1;
            var grptime = 0;
            var grpstdev = 0;
            var grpcnt = 0;
            for (var k=0; k<curitems.length; k++) {
                if (curitems[k][8][3] < 5) {
                    totmissing = true;
                } else {
                    grptime += curitems[k][8][0];
                    grpstdev += curitems[k][8][4];
                    grpcnt++;
                }
            }
            if (grpcnt>0) {
                tottime += grptime * itemarray[i][0]/grpcnt;
                totstdev += grpstdev * itemarray[i][0]/grpcnt;
                totcnt += itemarray[i][0];
            }
        } else {
            //not group
            var curitems = new Array();
            curitems[0] = itemarray[i];
            if (itemarray[i][8][3] < 5) {
                totmissing = true;
            } else {
                tottime += itemarray[i][8][0];
                totstdev += itemarray[i][8][4];
                totcnt++;
            }
        }
        curqitemloc = i - text_segment_count;
        //var ms = generateMoveSelect(i,itemcount);
        var ms = generateMoveSelect2(i);
        grppoints = -1;
        grpextracredit = -1;
        badthisgrppoints = false;
        for (var j = 0; j < curitems.length; j++) {
            if (alt == 0) {
                curclass = "even";
            } else {
                curclass = "odd";
            }
            if (curistext == 1) {
                curclass += " textsegmentrow skipmathrender";
            }
            html += "<tr class='" + curclass + "'>";
            if (curisgroup) {
                curgrppoints = pointsOf(curitems[0]);
                var ownpoints = !sharesPoints(itemarray[i]);
                var mixedpoints = ownpoints && curitems.some(function (q) { return pointsOf(q) != curgrppoints; });
            }
            if (beentaken) {
                if (curisgroup) {
                    if (j == 0) {
                        html +=
                            "<td>" +
                            (curqnum + 1) +
                            "</td><td colspan=" +
                            (totalcols - 4) +
                            "><b>" +
                            _("Group") +
                            "</b>, " +
                            _("choosing ") +
                            itemarray[i][0];
                        if (itemarray[i][1] == 0) {
                            html += _(" without");
                        } else if (itemarray[i][1] == 1) {
                            html += _(" with");
                        }
                        html += _(" replacement");
                        if (itemarray[i][4]) {
                            html += '. ';
                            if (displaymethod == 'drill') {
                                html += '<br/>' + _("Display name") + ': ';
                            } else {
                                html +=  _("Label") + ': ';
                            }
                            html += itemarray[i][4] ?? '';
                        }
                        html += "</td>";
                        //html += "<td class=\"c nowrap\"><input size=2 class=c id=\"grppts-"+i+"\" value=\""+curgrppoints+"\" data-lastval=\""+curgrppoints+"\"/>";
                        html += '<td class="nowrap">';
                        if (!ownpoints) { // otherwise each question says its own
                            html += lockedPoints(curitems[0][0], curgrppoints, '');
                            if (itemarray[i][0] > 1) {
                                html += "ea";
                            }
                            html += (curitems[0][9] > 0 ? ECmark : '');
                        }
                        html +=
                            '</td><td class="stem-qmenu"><div class="dropdown"><button tabindex=0 class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
                        html += questionMenuDots(curqnum + 1) + '</button><ul role="menu" class="dropdown-menu dropdown-menu-right">';
                        html += '<li><a href="#" onclick="return togglegroupEC(' + i + ');">' +
                            _("Turn extra credit on or off") +
                            "</a></li>";
                        html += '</ul></div></td>';
                        html += "</tr><tr class=" + curclass + ">";
                    }
                    html += "<td>&nbsp;" + (curqnum + 1) + "-" + (j + 1);
                } else if (curistext) {
                    //html += "<td>Text"+(text_segment_count+1);
                    html += "<td>" + ms;
                } else {
                    html += "<td>" + (curqnum + 1);
                }
                html +=
                    '<input type=hidden id="qc' +
                    ln +
                    '" name="checked[]" value="' +
                    (curisgroup ? i + "-" + j : i) +
                    ":" +
                    curitems[j][0] +
                    '"/>';
                html += "</td>";
            } else {
                html += "<td>";
                if (j == 0) {
                    if (!curisgroup) {
                        html +=
                            '<input type=checkbox id="qc' +
                            ln +
                            '" name="checked[]" value="' +
                            i +
                            ":" +
                            curitems[j][0] +
                            ":" +
                            curqnum +
                            '" ' + 
                            (curitems[j][0]=="text" ? 'aria-label="' + _('Text segment') + '"' : 'aria-labelledby="qsd' + ln + '"') +
                            '/></td><td>';
                    } else {
                        if (itemarray[i][3] == 1) {
                            html +=
                                '<img src="' +
                                staticroot +
                                '/img/collapse.gif" onclick="collapseqgrp(' +
                                i +
                                ')" alt="' +
                                _("Collapse") +
                                '"/>';
                        } else {
                            html +=
                                '<img src="' +
                                staticroot +
                                '/img/expand.gif" onclick="expandqgrp(' +
                                i +
                                ')" alt="' +
                                _("Expand") +
                                '"/>';
                        }
                        html += "</td><td>";
                    }
                    html += ms;
                    if (curisgroup) {
                        html +=
                            "</td><td colspan=" +
                            (totalcols - 4) +
                            "><b>" +
                            _("Group") +
                            "</b> ";
                        html +=
                            '<label>' + 
                            _("Select") +
                            " <input type='text' size='3' id='grpn" +
                            i +
                            "' value='" +
                            itemarray[i][0] +
                            "' onchange='updateGrpN(" +
                            i +
                            "," +
                            itemarray[i][0] +
                            ")'/> " +
                            _("from group of ") +
                            curitems.length + 
                            '</label>';
                        html +=
                            " <label><select id='grptype" +
                            i +
                            "' onchange='updateGrpT(" +
                            i +
                            "," +
                            itemarray[i][1] +
                            ")'><option value=0 ";
                        if (itemarray[i][1] == 0) {
                            html += "selected=1";
                        }
                        html += ">" + _("Without") + "</option><option value=1 ";
                        if (itemarray[i][1] == 1) {
                            html += "selected=1";
                        }
                        html += ">" + _("With") + "</option></select>" + _(" replacement") + '</label>';
                        if (displaymethod == 'drill') {
                            html += '<br/><label class="small">' + _("Display name") + ': ';
                            html += '<input size=18 type=text id="grplabel-' + i + '" ' +
                                    'value="' + (itemarray[i][4] ?? '') + '" ' +
                                    'onchange="updateGrpLabel(' + i + ')"/></label>';
                        } else {
                            html += '. <label class="nowrap">' + _("Label") + ': ';
                            html += '<input size=20 type=text id="grplabel-' + i + '" ' +
                                    'value="' + (itemarray[i][4] ?? '') + '" ' +
                                    'onchange="updateGrpLabel(' + i + ')"/></label>';
                        }
                        html += "</td>";
                        html +=
                            '<td class="nowrap c"><input size=2 type=number min=0 step=1 id="grppts-' +
                            i +
                            '" value="' +
                            (mixedpoints ? '' : curgrppoints) +
                            '" data-lastval="' +
                            (mixedpoints ? '' : curgrppoints) +
                            '" aria-label="' + _('Points for questions in group') + '"/>';
                        if (mixedpoints) {
                            html += '<span class="small">' + _('sets all') + '</span>';
                        } else if (itemarray[i][0] > 1) {
                            html += "ea";
                        }
                        html += (curitems[0][9] > 0 ? ECmark : '');

                        html +=
                            '</td><td class="stem-qmenu"><div class="dropdown"><button tabindex=0 class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
                        html += questionMenuDots(curqnum + 1) + '</button><ul role="menu" class="dropdown-menu dropdown-menu-right">';

                        html +=
                            '<li><a href="#" onclick="return removegrp(\'' +
                            i +
                            "');\">" +
                            _("Remove group and questions") +
                            "</a></li>";
                        html +=
                            '<li><a href="#" onclick="return fullungroup(' + i + ');">' +
                            _("Ungroup all questions") +
                            "</a></li>";
                        html +=
                            '<li><a href="#" onclick="return togglegroupEC(' + i + ');">' +
                            _("Turn extra credit on or off") +
                            "</a></li>";
                        html +=
                            '<li><a href="#" onclick="return selallgroup(' + i + ');">' +
                            _("Select all in group") +
                            "</a></li>";
                        html +=
                            '<li><a href="#" onclick="return unselallgroup(' + i + ');">' +
                            _("Un-select all in group") +
                            "</a></li>";
                        html += '</ul></div></td></tr>';

                        if (itemarray[i][3] == 0) {
                            //collapsed group
                            if (curitems[0][4] == 9999) {
                                //points
                                curpt = defpoints;
                            } else {
                                curpt = curitems[0][4];
                            }
                            break;
                        }
                        html += "<tr class=" + curclass + "><td>";
                    }
                }
                if (curisgroup) {
                    html +=
                        '<input type=checkbox id="qc' +
                        ln +
                        '" name="checked[]" value="' +
                        (i + "-" + j) +
                        ":" +
                        curitems[j][0] +
                        ":" +
                        (curqnum + "-" + j) +
                        '" ' +
                        (curitems[j][0]=="text" ? 'aria-label="' + _('Text segment') + '"' : 'aria-labelledby="qsd' + ln + '"') +
                        '/></td><td>';
                    html +=
                        '<button type="button" class="linkbutton" onclick="return ungroupitem(\'' +
                        i +
                        "-" +
                        j +
                        "');\">Ungroup</button>"; //FIX
                }
                html += "</td>";
            }
            if (curistext == 1) {
                text_segment_count++;
                //html += "<td colspan=7><input type=\"text\" id=\"textseg"+i+"\" onkeyup=\"updateTextseg("+i+")\" value=\""+curitems[j][1]+"\" size=40 /></td>"; //description
                //html += '<td>Show for <input type="text" id="showforn'+i+'" size="1" value="'+curitems[j][2]+'"/></td>';
                if (displaymethod == "Embed" || displaymethod == "full") {
                    html +=
                        "<td colspan=" +
                        (totalcols - 4) +
                        ' id="textsegdescr' +
                        i +
                        '" class="description-cell">';
                    if (curitems[j][3] == 1) { // is page
                        var header_contents = curitems[j][4];
                        if (useed) {
                            html +=
                                '<div style="position: relative"><h4 id="textsegheader' +
                                i +
                                '" class="textsegment collapsedheader">' +
                                header_contents +
                                "</h4>";
                        } else {
                            html +=
                                '<div style="position: relative"><input id="textsegheader' +
                                i +
                                '" class="textsegment collapsedheader" value="' +
                                header_contents +
                                '"/>' +
                                '<button type=button class="savebtn slim" onclick="savetextseg();" disabled=true>' + _('Save All') + '</button>';
                        }
                        html +=
                            '<div class="text-segment-icon"><button id="edit-buttonheader' +
                            i +
                            '" type="button" title="' +
                            _("Expand and Edit") +
                            '" class="text-segment-button"><span id="edit-button-spanheader' +
                            i +
                            '" class="icon-pencil text-segment-icon"></span></button></div></div>';
                    }
                    var contents = curitems[j][1];
                    if (useed) {
                        html +=
                            '<div class="intro intro-like"><div id="textseg' +
                            i +
                            '" class="textsegment collapsed">' +
                            contents +
                            "</div>";
                    } else {
                        html +=
                            '<div class="intro intro-like"><textarea id="textseg' +
                            i +
                            '" class="textsegment collapsed">' +
                            contents +
                            "</textarea>" +
                            '<button type=button class="savebtn slim" onclick="savetextseg();" disabled=true>' + _('Save All') + '</button>';
                    }
                    html +=
                        '<div class="text-segment-icon"><button id="edit-button' +
                        i +
                        '" type="button" title="' +
                        _("Expand and Edit") +
                        '" class="text-segment-button"><span id="edit-button-span' +
                        i +
                        '" class="icon-pencil text-segment-icon"></span></button></div></div></div></td>';
                    html += '<td><input type="hidden" id="showforn' + i + '" value="1"/>';
                    html +=
                        '<label><input type="checkbox" id="ispagetitle' +
                        i +
                        '" onchange="chgpagetitle(' +
                        i +
                        ')" ';
                    if (curitems[j][3] == 1) {
                        html += "checked";
                    }
                    html += ">" + _("New page") + "</label></td>";
                } else {
                    var contents = curitems[j][1];
                    html +=
                        "<td colspan=" +
                        (totalcols - 5) +
                        ' id="textsegdescr' +
                        i +
                        '" class="description-cell">'; //description
                    if (useed) {
                        html +=
                            '<div class="intro intro-like"><div id="textseg' +
                            i +
                            '" class="textsegment collapsed">' +
                            contents +
                            "</div>";
                    } else {
                        html +=
                            '<div class="intro intro-like"><textarea id="textseg' +
                            i +
                            '" class="textsegment collapsed">' +
                            contents +
                            "</textarea>" +
                            '<button type=button class="savebtn slim" onclick="savetextseg();" disabled=true>' + _('Save All') + '</button>';
                    }
                    html +=
                        '<div class="text-segment-icon"><button id="edit-button' +
                        i +
                        '" type="button" title="' +
                        _("Expand and Edit") +
                        '" class="text-segment-button"><span id="edit-button-span' +
                        i +
                        '" class="icon-pencil text-segment-icon"></span></button></div></div></div></td>';
                    html += "<td colspan=2>" + generateShowforSelect(i) + "</td>";
                }
                //if (beentaken) {
                //	html += "<td></td>";
                //} else {
                html +=
                    '<td class=c><button type="button" class="linkbutton" onclick="return removeitem(\'' +
                    i +
                    "');\">" +
                    _("Remove") +
                    "</button></td>";
                //}
            } else {
                var tdtitle = '';
                var tdclass = '';
                var descricon = '';
                if (beentaken && curitems[j][6] == 1) {
                    tdclass = 'greystrike';
                    tdtitle = _("Question Withdrawn");
                } else if (curitems[j][10] == 1) {
                    tdclass = 'qbroken';
                }
                if (curitems[j][10] == 1) {
                    descricon = '<span title="' + _('Marked as broken') + '">' + 
                    '<svg role="img" viewBox="0 0 24 24" width="16" height="16" stroke="#f66" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><title>' + _('Marked as broken') + '</title><path d="M19.7 1.3 19.6 9 16.2 6.3 13.8 11.3 10.5 8.3 7 11.7 3.6 9.2l0-7.9z" class="a"></path><path d="m19.7 22.9 0-7.8-2-1.4-3.1 4-3.3-3-3.8 3.8-4-3.9v8.4z" class="a"></path></svg>' + 
                    '</span> ';
                }
                html += '<td class="stem-qdesc ' + tdclass + '"';
                if (tdtitle !== '') {
                    html += ' title="' + tdtitle + '"';
                }
                html += '>' + descricon;
                html +=
                    '<input type=hidden name="curq[]" id="oqc' +
                    ln +
                    '" value="' +
                    curitems[j][1] +
                    '"/>';
                
                // the name opens the question; ticking it off is the box's job
                var openq = "previewq('curqform','qc" + ln + "'," + curitems[j][1] + (beentaken ? ",false" : ",true") + ",false); return false;";
                html += '<button type="button" class="linkbutton stem-qname" id="qsd' + ln + '" title="' + _("Preview this question") +
                    '" onclick="' + openq + '">' + curitems[j][2] + "</button>"; //description
                if (displaymethod == 'drill' && !curisgroup) {
                    // grouped (pool) questions use the group's display name
                    // (see the group header row) instead of an individual one
                    var dispnameval = drillDispNames['qn' + curitems[j][0]] || '';
                    html +=
                        '<br/><label class="small">' + _('Display name') + ': ' +
                        '<input type="text" size="18" id="drilldispname' + ln + '" ' +
                        'data-qid="' + curitems[j][0] + '" ' +
                        'placeholder="' + curitems[j][2] + '" ' +
                        'value="' + dispnameval + '" data-lastval="' + dispnameval + '"/></label>';
                }
                html += "</td>";
                html += '<td class="nowrap stem-qfeat">';
                if ((curitems[j][7] & 32) == 32) {
                    html += '<span title="' + _('Show Work') + '">' + 
                    '<svg role="img" viewBox="0 0 24 24" width="14" height="14" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><title>' + _('Show Work') + '</title><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>'
                    + '</span>';
                }
                if ((curitems[j][7] & 64) == 64) {
                    html += '<span title="' + _('Has Rubric') + '">' + 
                    '<svg role="img" viewBox="0 0 24 24" width="14" height="14" stroke="black" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><title>' + _('Has Rubric') + '</title><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect></svg>'
                    + '</span>';
                }
                if (!allsame && (curitems[j][7] & 256) == 256) {
                    html += ' <span class="stem-same-numbers">' + _('Same numbers for all') + '</span>';
                }
                if ((curitems[j][7] & 1) == 1) {
                    var showicons = "";
                    var altadd = "";
                } else {
                    var showicons = "_no";
                    var altadd = _(" disabled");
                }
                if ((curitems[j][7] & 128) == 128) {
                    var showiconsWE = "";
                    var altaddWE = "";
                } else {
                    var showiconsWE = "_no";
                    var altaddWE = _(" disabled");
                }
                if ((curitems[j][7] & 4) == 4) {
                    html += '<div class="inlinediv"';
                    var altbase = ((curitems[j][7] & 16) == 16) ? _("Captioned video") : _("Video");
                    html += 'title="'+altbase+altadd+'">';
                    html +=
                        '<img width=16 src="' +
                        staticroot +
                        "/img/video2" + ((curitems[j][7] & 16) == 16 ? 'cc' : '') +
                        showicons +
                        '.svg" alt="' +
                        altbase +
                        altadd +
                        '"/>';
                    html += '</div>';
                }
                if ((curitems[j][7] & 2) == 2) {
                    html +=
                        '<img width=16 src="' +
                        staticroot +
                        "/img/page" +
                        showicons +
                        '.svg" alt="'+_('Help Resource') +
                        altadd +
                        '" title="'+_('Help Resource') +
                        altadd +
                        '"/>';
                }
                if ((curitems[j][7] & 8) == 8) {
                    html +=
                        '<img src="' +
                        staticroot +
                        "/img/written" +
                        showiconsWE +
                        '.svg" alt="'+('Written example') +
                        altadd +
                        '" title="'+('Written example') +
                        altaddWE +
                        '"/>';
                }
                html += "</td>";
                html += "<td class='stem-qid'>" + curitems[j][1] + "</td>";
                html += "<td class='stem-qtype'>" + questionTypeWords(curitems[j][3]) + "</td>";
                html += "<td class='c stem-qid'>";
                if (curitems[j][8][3] > 4) {   
                    html +=
                        "<span data-tip=\""+_('Avg score on first try: ') +
                        curitems[j][8][1] +
                        "%";
                    html +=
                        "&#10;"+_("Avg time on first try: ") +
                        curitems[j][8][2] +
                        _(" min")+"&#10;&sigma;="+
                        curitems[j][8][4] +
                        "&#10;N=" +
                        curitems[j][8][3] +
                        '\">';
                    
                    html += curitems[j][8][0];
                    html += "</span>";
                }
                html += "</td>";
                if (curitems[j][4] == 9999) {
                    //points
                    curpt = defpoints;
                } else {
                    curpt = curitems[j][4];
                }
                if (curisgroup && !ownpoints && !beentaken) {
                    if (grppoints == -1) {
                        grppoints = curpt;
                    } else if (curpt != grppoints) {
                        badgrppoints = true;
                        //fix it
                        if (grppoints == defpoints) {
                            itemarray[i][2][j][4] = 9999;
                        } else {
                            itemarray[i][2][j][4] = grppoints;
                        }
                    }
                    if (grpextracredit == -1) {
                        grpextracredit = curitems[j][9];
                    } else if (curitems[j][9] != grpextracredit) {
                        //fix it
                        itemarray[i][2][j][9] = grpextracredit;
                    }
                }
                if (curisgroup && !(ownpoints && (beentaken || mixedpoints))) {
                    html += "<td></td>";
                } else if (curisgroup && !beentaken) {
                    html += '<td class="stem-qpts">' + curpt + '<span class="stem-pts-word"> ' + _('points') + '</span>' +
                        (curitems[j][9] > 0 ? ECmark : '') + '</td>';
                    //} else if (badthisgrppoints) {
                    //	html += "<td class=c><span class=noticehighlight>"+curpt+"</span></td>"; //points
                } else {
                    var partPointsLink = '';
                    if (assessver > 1 && curitems[j][3] === "multipart" && curitems[j][6] == 0) {
                        partPointsLink = '<br/><a class="part-points-link" href="editpartpoints.php?id=' +
                            curitems[j][0] + '&aid=' + curaid + '&cid=' + curcid + '">' +
                            _("Edit part points") + '</a>';
                    }
                    if (beentaken) {
                        html += '<td class="stem-qpts">' + (curitems[j][6] == 1 ? curpt : lockedPoints(curitems[j][0], curpt, 'qsd' + ln)) +
                            '<span class="stem-pts-word"> ' + _('points') + '</span>' +
                            (curitems[j][9] > 0 ? ECmark : '') +
                            partPointsLink +
                            "</td>";
                    } else {
                        html +=
                            '<td class="stem-qpts"><input size=2 type=number min=0 step=1 id="pts-' +
                            i +
                            '" value="' +
                            curpt +
                            '" data-lastval="' +
                            curpt +
                            '" ' + 
                            'aria-labelledby="qsd' + ln + '"' +
                            '/><span class="stem-pts-word">&nbsp;' + _('points') + '</span>' +
                            (curitems[j][9] > 0 ? ECmark : '') +
                            partPointsLink +
                            '</td>'; //points
                    }
                }

                html +=
                    '<td class="stem-qmenu"><div class="dropdown"><button tabindex=0 class="dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">';
                html += questionMenuDots(curisgroup ? curqnum + 1 + "-" + (j + 1) : curqnum + 1) + '</button><ul role="menu" class="dropdown-menu dropdown-menu-right">';
                html += '<li><a href="#" onclick="' + openq + '">' + _("Preview") + '</a></li>';
                html +=
                    ' <li><a href="modquestion' +
                    (assessver > 1 ? "2" : "") +
                    ".php?id=" +
                    curitems[j][0] +
                    "&aid=" +
                    curaid +
                    "&cid=" +
                    curcid +
                    "&loc=" +
                    (curisgroup ? curqnum + 1 + "-" + (j + 1) : curqnum + 1) +
                    '&from=addq2">' +
                    _("Change settings") +
                    "</a></li>";
                if (assessver > 1 && curitems[j][3] === "multipart" && curitems[j][6] == 0) {
                    html +=
                        '<li><a href="editpartpoints.php?id=' + curitems[j][0] +
                        '&aid=' + curaid + '&cid=' + curcid + '">' +
                        _("Edit part points") + "</a></li>";
                }
                if (curitems[j][5] == 1) {
                    html +=
                        '<li><a href="moddataset.php?id=' +
                        curitems[j][1] +
                        "&qid=" +
                        curitems[j][0] +
                        "&aid=" +
                        curaid +
                        "&cid=" +
                        curcid +
                        '&from=addq2&viewonly=1">' +
                        _("View code") +
                        "</a></li>"; //edit
                    html +=
                        '<li><a href="moddataset.php?id=' +
                        curitems[j][1] +
                        "&qid=" +
                        curitems[j][0] +
                        "&aid=" +
                        curaid +
                        "&cid=" +
                        curcid +
                        '&from=addq2">' +
                        _("Edit code") +
                        "</a></li>"; //edit
                } else {
                    html +=
                        '<li><a href="moddataset.php?id=' +
                        curitems[j][1] +
                        "&aid=" +
                        curaid +
                        "&cid=" +
                        curcid +
                        '&from=addq2">' +
                        _("View code") +
                        "</a></li>";
                    html +=
                        '<li><a href="moddataset.php?id=' +
                        curitems[j][1] +
                        "&template=true&makelocal=" +
                        curitems[j][0] +
                        "&aid=" +
                        curaid +
                        "&cid=" +
                        curcid +
                        '&from=addq2">' +
                        _("Edit your own copy") +
                        "</a></li>"; //edit makelocal
                }
                if (beentaken) {
                    if (curitems[j][6] != 1) {
                        html +=
                            '<li><a href="addquestions2.php?aid=' +
                            curaid +
                            "&cid=" +
                            curcid +
                            "&withdraw=" +
                            (curisgroup ? curqitemloc + "-" + j : curqitemloc) +
                            '">' +
                            _("Withdraw") +
                            "</a></li>";
                    } else {
                        html +=
                            "<li><span><span class=noticetext>" +
                            _("Withdrawn") +
                            "</span></span></li>";
                    }
                    html +=
                        '<li><a href="gb-rescoreq' +
                        (assessver > 1 ? "2" : "") +
                        ".php?cid=" +
                        curcid +
                        "&aid=" +
                        curaid +
                        "&qid=" +
                        curitems[j][0] +
                        "&qsid=" +
                        curitems[j][1] +
                        '&from=addq2">' +
                        _("Score this question again") +
                        "</a></li>";
                } else {
                    html +=
                        '<li><a href="moddataset.php?id=' +
                        curitems[j][1] +
                        "&template=true&aid=" +
                        curaid +
                        "&cid=" +
                        curcid +
                        '&from=addq2">' +
                        _("Make your own from this one") +
                        "</a></li>"; //add link
                    html +=
                        '<li><a href="#" onclick="return removeitem(' +
                        (curisgroup ? "'" + i + "-" + j + "'" : "'" + i + "'") +
                        ');">' +
                        _("Remove") +
                        "</a></li>"; //add link and checkbox
                }
                if (j == 0) {
                    html += '<li><a href="#" onclick="addtextsegment(' + i + '); return false;">' + _('Add instructions before') + '</a></li>';
                }
                html += '</ul>';
                if (curitems[j][11] != '') {
                    html += ' <span style="width:1em" data-tip="' + _('Settings override: ') + curitems[j][11].replace(/"/g, '&quot;') + '" aria-label="has settings override">*</span>';
                } 
                html += '</div>';
            }
            html += "</tr>";
            ln++;
        }
        if (curistext == 0) {
            // the same sum as calcPointsPossible() in updateptsposs.php
            if (curisgroup && itemarray[i][0] == curitems.length) {
                curitems.forEach(function (q) { pttotal += q[9] == 0 ? 1 * pointsOf(q) : 0; });
            } else if (curitems[0][9] == 0) {
                pttotal += pointsOf(curitems[0]) * (curisgroup ? itemarray[i][0] : 1);
            }
            curqnum += curisgroup ? itemarray[i][0] : 1;
        }
        alt = 1 - alt;
    }
    html += "</tbody></table>";
    if (allsame) {
        var differentQuestions = itemarray.some(function (item) {
            // Replacement and extra draws can repeat a question, even with fixed numbers.
            return item[0] != "text" && item.length < 6 && item[2].length > 1
                && (item[1] == 1 || item[0] != item[2].length);
        });
        html += '<p class="stem-list-note">' + (differentQuestions
            ? _("Each question uses the same numbers, but students may get different questions from a group.")
            : _("Everyone gets the same numbers, so you can work through these questions together.")) + '</p>';
    }
    html += '<div class="stem-list-actions">'; // Add instructions is in the page's More menu
    if (text_segment_count > 1) {
        html +=
            ' <div class="text-segment-icon text-segment-iconglobal"><button id="edit-buttonglobal" type="button" title="' +
            _("Expand All") +
            '" class="text-segment-button text-segment-button-global"><span id="edit-button-spanglobal" class="icon-enlarge2"></span></button></div>';
        html +=
            ' <div class="text-segment-icon text-segment-iconglobal"><button id="collapse-buttonglobal" type="button" title="' +
            _("Collapse All") +
            '" class="text-segment-button text-segment-button-global"><span id="collapse-button-spanglobal" class="icon-shrink2"></span></button></div>';
    }
    /*html +=
        '<div class="text-segment-iconglobal"><img src="' +
        staticroot +
        '/img/help.gif" alt="Help" onClick="window.open(\'' +
        imasroot +
        "/help.php?section=addingquestionstoanassessment','help','top=0,width=400,height=500,scrollbars=1,left=" +
        (screen.width - 420) +
        "')\"/></div>";*/
    if (!beentaken) {
        html += '<a class="authoring-button" href="#potential-questions">' + _("Browse question library") + '</a>';
    }
    html += "</div>";
    if (badgrppoints) {
        $(submitChanges); // once the page is there: this also runs while it is still loading
        html +=
            "<p class=noticetext>" +
            _(
                "WARNING: All question in a group should be given the same point values"
            ) +
            ".</p>";
    }
    $("#avgtimemissing").toggle(totmissing);
    $("#avgtimetotal").text(Math.round(10*tottime)/10);
    $("#p95timetotal").text(Math.round(tottime + 1.645*totstdev));
    assignmentTotals = [curqnum, pttotal];
    showTotals();

    return html;
}

function addtextsegment(n) {
    takeEditors();
    if (typeof n === 'number') {
        itemarray.splice(n, 0, ["text", "", 1, 0, "", 1]);
    } else {
        itemarray.push(["text", "", 1, 0, "", 1]);
    }
    refreshTable();
    saySaved();
    activateLastEditorIfBlank();
}

function check_textseg_itemarray() {
    var lastwastext = false,
        numq,
        j,
        firstpageloc = -1;
    for (var i = 0; i < itemarray.length; i++) {
        if (itemarray[i][0] == "text") {
            //this is text item
            if (lastwastext) {
                //make sure showN matches
                itemarray[i][2] = itemarray[i - 1][2];
            }
            if (itemarray[i][3] == 1 && firstpageloc == -1) {
                firstpageloc = i;
            }
            numq = 0;
            j = i + 1;
            while (j < itemarray.length && itemarray[j][0] != "text") {
                if (itemarray[j].length < 6) {
                    //is group
                    numq += parseInt(itemarray[j][0]);
                } else {
                    numq++;
                }
                j++;
            }
            //make sure isn't bigger than number of q, but is at least 1
            itemarray[i][2] = Math.max(1, Math.min(itemarray[i][2], numq));

            lastwastext = true;
        } else {
            lastwastext = false;
        }
    }
    if (firstpageloc > 0) {
        alert(
            _(
                "If you are using page titles, you need to have a page title at the beginning."
            )
        );
        if (itemarray[0][0] == "text") {
            itemarray[0][3] = 1;
            itemarray[0][4] = _("First Page Title");
        } else {
            itemarray.unshift(["text", "", 1, 1, _("First Page Title"), 1]);
        }
    }
}

/** The editors that hold something newer than the list does. TinyMCE stays "dirty" until it is drawn again, so what was taken in counts too. */
function changedEditors() {
    if (typeof useed === "undefined") {
        return []; // a page of this address without the list, such as the one that asks before clearing answers
    }
    return (useed ? tinymce.get() : $("#curqtbl").find("textarea.textsegment,input.textsegment").get()).filter(function (editor) {
        return /^textseg(header)?\d+$/.test(editor.id) && editorIsChanged(editor);
    });
}
function editorText(editor) {
    return useed ? editor.getContent() : editor.value;
}
function editorIsChanged(editor) {
    // once taken in, the words themselves count: undoing back to the start makes an editor "not dirty"
    return (editor.stemTaken !== undefined || (useed ? editor.isDirty() : $(editor).data("dirty") === true)) &&
        editorText(editor) !== editor.stemTaken;
}
/**
 * Puts what stands in the editors in the list, each in the item it was drawn for, wherever that is by now. To be called
 * before the list is changed, sent or drawn again: that way nothing typed is lost. Returns whether there was anything.
 */
function takeEditors() {
    var changed = changedEditors();
    changed.forEach(function (editor) {
        var words = editorText(editor), row = drawnItems[getIndexForSelector("#" + editor.id)];
        if (getTypeForSelector("#" + editor.id) === "header") {
            row[4] = strip_tags(words);
        } else {
            row[1] = words;
        }
        editor.stemTaken = words;
    });
    return changed.length > 0;
}

// The list saves itself. #submitnotice says so from the start, and says "Saved" only of what the server has answered for:
// not of a change made while a save was on its way, of a box that is still being typed in, or of instructions, which
// have a button of their own.
var inTransit = false;
var again = false;       // changed once more while a save was on its way
var notStored = false;   // the last save failed and the page still holds it
var noReply = null;      // a save that was sent and never answered, {data, text}: it may have been stored
var onItsWay = "";       // what the save on its way holds, as listAsText writes it
var afterSave = [];      // what waits until everything is stored: {then, sorry}
var everSaved = false;
var lastStored = null;   // what the server has, as listAsText writes it; null when the list was read from it again
var drawnItems = [];     // the items on the page, in its order: an editor writes to the one it was drawn for
var drawnRows = [];      // the same with what is in the groups, to tell whether a change moved any

function listAsText(items) {
    return JSON.stringify([generateOutput(items), beentaken ? 0 : defpoints, typeof drillDispNames === "undefined" ? 0 : drillDispNames]);
}
/** A list, as listAsText writes it, without the empty places for instructions: a new one is nothing to save yet */
function filled(text) {
    var all = JSON.parse(text);
    all[0][1] = all[0][1].filter(function (part) { return part.text !== "" || part.ispage; });
    return all;
}
function differ(one, other) {
    return one !== other && JSON.stringify(filled(one)) !== JSON.stringify(filled(other));
}
/** Whether a number of "Change points" was typed and not saved */
function pointsTyped() {
    return $("#curqtbl input[name^='pts[']").get().some(function (box) { return box.value !== box.defaultValue; });
}
/** Whether the page holds anything the server does not have and is not being sent */
function unsent() {
    if (lastStored === null) {
        return false;
    }
    var has = inTransit ? onItsWay : lastStored;
    return notStored || again || afterSave.length > 0 || anyEditorIsDirty() || boxBeingTyped() !== null || pointsTyped() ||
        differ(listAsText(), has);
}
function textsDiffer() {
    return JSON.stringify(filled(listAsText())[0][1]) !== JSON.stringify(filled(lastStored)[0][1]);
}
/**
 * Stores what the page holds, then goes on. What comes next reads the list from the server again, leaves the page or lies over
 * it, so it only happens once everything is stored; when that fails it does not happen, and sorry says so.
 */
function saveFirst(then, sorry) {
    afterSave.push({then: then, sorry: sorry || function () {}});
    goOnOnceStored();
}
function goOnOnceStored() {
    if (afterSave.length === 0 || inTransit) { return; }
    takeEditors();
    if (notStored || listAsText() !== lastStored) {
        submitChanges();
        return;
    }
    afterSave.shift().then();
    goOnOnceStored();
}
/** While questions are being added nothing else is sent: the list that comes back is the one to send changes to */
function startAdding() {
    inTransit = true;
    onItsWay = lastStored;
    saySaved();
}
function stopAdding() {
    inTransit = false;
    if (again) {
        again = false;
        submitChanges();
    } else {
        saySaved();
        goOnOnceStored();
    }
}
/** Whether a box that saves when it is left holds something the list does not */
function boxDiffers(box) {
    return box.matches("input:not([type=checkbox], [type=hidden], .textsegment, [name^='pts['])") && box.value !== box.defaultValue;
}
function boxBeingTyped() {
    return $("#curqtbl input").get().find(boxDiffers) || null;
}
function saySaved() {
    var bar = document.getElementById("submitnotice");
    if (!bar || !window.stemSaveBar) { return; }
    if (inTransit) {
        stemSaveBar.state(bar, "saving");
    } else if (notStored) {
        return; // what went wrong stands until a save has worked
    } else if (anyEditorIsDirty()) {
        stemSaveBar.state(bar, "changed", _("Instructions not saved. Press Save All."));
    } else if (boxBeingTyped()) {
        stemSaveBar.state(bar, "changed", _("Saves when you leave the box"));
    } else if (pointsTyped()) {
        stemSaveBar.state(bar, "changed", _("Points not saved. Press Save points."));
    } else if (lastStored !== null && differ(listAsText(), lastStored)) {
        stemSaveBar.state(bar, "changed", textsDiffer() ? _("Instructions not saved. Press Save All.") : _("Changes not saved"));
    } else {
        stemSaveBar.state(bar, everSaved ? "saved" : "rest");
    }
}
/** What went wrong, and a button when trying the same again can work */
function sayNotSaved(words, answer, retry) {
    var bar = document.getElementById("submitnotice");
    notStored = retry;
    if (!answer || !stemSaveBar.signedOut(bar, answer)) { stemSaveBar.state(bar, "failed", words + " "); }
    if (retry) {
        var button = document.createElement("button");
        button.type = "button";
        button.className = "linkbutton";
        button.textContent = _("Try again");
        button.addEventListener("click", submitChanges);
        bar.querySelector(".stem-save-said").append(" ", button);
    }
    document.getElementById("statusmsg").textContent = words;
}

function submitChanges() {
    if (inTransit) { // one at a time, so an older save never lands on a newer one
        again = true;
        redrawIfMoved();
        return;
    }
    check_textseg_itemarray();
    var sending = listAsText();
    if (sending === lastStored && !notStored) { // changed and changed back
        redraw();
        goOnOnceStored();
        return;
    }
    if (noReply !== null && noReply.text !== sending) { // settled first, so what is sent next meets the list it was made from
        send(noReply.data, noReply.text);
        again = true;
        return;
    }
    var data = generateOutput();
    var outdata = {
        order: data[0],
        text_order: JSON.stringify(data[1]),
        lastitemhash: lastitemhash
    };
    if (!beentaken) {
        outdata["pts"] = JSON.stringify(data[2]);
        outdata["extracredit"] = JSON.stringify(data[3]);
        outdata["defpts"] = defpoints;
    } else {
        outdata["extracredit"] = JSON.stringify(data[3]);
    }
    if (displaymethod == 'drill') {
        outdata["dispnames"] = JSON.stringify(drillDispNames);
    }
    send(outdata, sending);
}

/** sending: the list in outdata, as listAsText writes it */
function send(outdata, sending) {
    inTransit = true;
    onItsWay = sending;
    again = false;
    notStored = false;
    document.getElementById("statusmsg").textContent = _("Saving Changes");
    saySaved();
    redrawIfMoved();
    $.ajax({
        type: "POST",
        url: AHAHsaveurl,
        data: outdata
    })
        .done(function (msg) {
            inTransit = false;
            msg = String(msg).trim();
            // a page that is not from here, such as one to sign in to the wifi, leaves it open whether anything was stored
            noReply = /^([0-9a-f]{32}$|error:)/i.test(msg) ? null : {data: outdata, text: sending};
            if (!msg.match(/^[0-9a-f]{32}$/)) { // refused, or some other page, such as the one to sign in
                var why = /^error: not saved$/i.test(msg) ? "" : (msg.match(/^error:\s*([^<]+)$/i) || ["", ""])[1];
                again = false;
                sayNotSaved(_("Not saved.") + " " + (why || _("Please try again.")), msg, why === "");
                doNotGoOn();
                return;
            }
            lastitemhash = msg;
            lastStored = sending;
            everSaved = true;
            if (again) {
                again = false;
                submitChanges();
                return;
            }
            document.getElementById("statusmsg").textContent = _("Done");
            redraw();
            updateInAssessMarkers();
            //scroll to top if save action puts the curqtbl out of view
            if (
                boxInUse() === null && afterSave.length === 0 &&
                $(window).scrollTop() >
                $("#curqtbl").position().top + $("#curqtbl").height()
            ) {
                $(window).scrollTop(0);
            }
            goOnOnceStored();
        })
        .fail(function (xhr) { // the page keeps the change, so it can be sent again
            inTransit = false;
            again = false;
            noReply = {data: outdata, text: sending};
            sayNotSaved(stemSaveBar.noAnswer(xhr) ? document.getElementById("submitnotice").dataset.offline
                : _("Not saved. Please try again."), xhr.responseText, true);
            doNotGoOn();
        });
}

function doNotGoOn() {
    var waiting = afterSave;
    afterSave = [];
    anyEditorDirtyVal = unsent(); // Save All sends it again too
    $(".savebtn").prop("disabled", !anyEditorDirtyVal);
    waiting.forEach(function (one) { one.sorry(); });
}

/** Rows that moved are drawn at once: the next press is about the row that is there now */
function redrawIfMoved() {
    if (rowsMoved()) {
        redraw();
    }
}
/** besidesNew: rows that came in at the end do not count */
function rowsMoved(besidesNew) {
    var rows = rowsOf(itemarray);
    if (besidesNew) { rows = rows.slice(0, drawnRows.length); }
    return rows.length !== drawnRows.length || rows.some(function (row, i) { return row !== drawnRows[i]; });
}
/** The items themselves, not what is in them: two instructions can read the same. A group ends with null. */
function rowsOf(items) {
    return items.reduce(function (rows, item) {
        return rows.concat([item], item[0] != "text" && item.length < 6 ? rowsOf(item[2]).concat(null) : []);
    }, []);
}
/** After a save the list is drawn as it was stored. What is not stored yet stays in its box, and the bar says so */
function redraw() {
    refreshTable();
    saySaved();
}

/** then: what follows once they are in the assignment */
function addusingdefaults(asgroup, then) {
    if (beentaken) { return; }
    curqlastfocus = [];
    if ($("#selq tbody input[type=checkbox]:checked").length == 0) { return; }
    document.getElementById("statusmsg").textContent = _("Adding questions");
    saveFirst(function () {
        var checked = [];
        $("#selq tbody input[type=checkbox]:checked").each(function() {
            checked.push(this.value);
        });
        if (checked.length == 0) { // pressed twice and in by now, or unticked while it waited
            document.getElementById("statusmsg").textContent = "";
            return;
        }
        if (checked.length == 1) { asgroup = false; }
        startAdding();
        $.ajax({
            type: "POST",
            url: AHAHsaveurl,
            async: false,
            data: {addnewdef: checked, asgroup: asgroup ? 1 : 0, lastitemhash: lastitemhash},
            dataType: 'json'
        }).done(function (msg) {
            if (msg.hasOwnProperty('error')) {
                stopAdding();
                notAdded(msg.error);
            } else {
                document.getElementById("statusmsg").textContent = _("Done adding");
                doneadding(msg);
                if (then) { then(); }
            }
        }).fail(function (xhr) {
            stopAdding();
            notAdded(_("Not added. Please try again."));
            stemSaveBar.signedOut(document.getElementById("addbar"), xhr.responseText || "");
        });
    }, function () {
        notAdded(_("Not added, because your last change is not saved."));
    });
}
/** Beside the button that was pressed; the ticks stay */
function notAdded(words) {
    var said = document.getElementById("stem-ticked");
    if (said) { said.textContent = words; }
    document.getElementById("statusmsg").textContent = words;
}

/** keepPicks: what was added is not what is ticked in the library */
function doneadding(newq, keepPicks) {
    takeEditors();
    inTransit = again = false;
    everSaved = true;
    noReply = null; // the list that came is what the server has
    lastitemhash = newq.lastitemhash;
    if (notStored || listAsText() !== lastStored) { // changed since: only what is new comes in, and the rest is sent
        var had = JSON.parse(lastStored)[0][2];
        newq.itemarray.forEach(function (item) {
            var questions = item[0] == "text" ? [] : item.length < 6 ? item[2] : [item];
            if (questions.length && !questions.some(function (question) { return ("qn" + question[0]) in had; })) {
                itemarray.push(item);
            }
        });
        notStored = true; // until the list as it is here has been stored
        submitChanges();
    } else {
        // what is as it was stays the same item, so a box somebody is in stays too
        itemarray = newq.itemarray.map(function (item, i) { return String(item) === String(itemarray[i]) ? itemarray[i] : item; });
        lastStored = null;
        redraw();
    }
    updateInAssessMarkers();
    if (!keepPicks) { $("#selq tbody input[type=checkbox]:checked").prop("checked", false); }
    if (typeof stemAddbarState === "function") { stemAddbarState(); }
    // Bring the teacher back to the next step instead of leaving them in the library.
    var stemHint = document.getElementById("stem-assign-hint");
    if (stemHint && itemarray.length > 0) {
        stemHint.textContent = _("Questions added. Check the due date, then assign.");
        stemHint.hidden = false;
        stemHint.closest(".stem-assign").scrollIntoView({ block: "end" });
    }
    goOnOnceStored();
}

function addwithsettings() {
    var checked = [];
    $("#selq tbody input[type=checkbox]:checked").each(function() {
        checked.push(this.value);
    });
    if (checked.length == 0) { return; }
    saveFirst(function () { // this window hands back the whole list as the server has it
        GB_show('Question Settings',qsettingsaddr + '&toaddqs=' + encodeURIComponent(checked.join(';')) + '&lih=' + lastitemhash,900,500);
    }, function () {
        notAdded(_("Not added, because your last change is not saved."));
    });
}

function modsettings() {
    var checked = [];
    $("#curqform input[type=checkbox][id^=qc]:checked").each(function() {
        if (!this.value.match(/:text:/)) {
            checked.push(this.value);
        }
    });
    if (checked.length == 0) { return; }
    saveFirst(function () {
        GB_show('Question Settings',qsettingsaddr + '&modqs=' + encodeURIComponent(checked.join(';')) + '&lih=' + lastitemhash,900,500);
    });
}


