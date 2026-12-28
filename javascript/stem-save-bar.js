// What a page with a save bar does when someone leaves it: a link asks "Save your changes?" first, and closing the
// window or going back gets the browser's own question. The bar itself is .stem-save-bar in myopenstem-theme.css:
//
//   <div class="stem-bottom-bar stem-save-bar">
//     <span class="stem-save-said" role="status">2 changes not saved</span>
//     <button type="submit" class="primary">Save</button> <button type="button" class="linkbutton">Undo</button>
//   </div>
//
// It says how things stand from the start: "No changes yet" beside a quiet button, "Changes not saved" beside a filled
// one, then a tick and "Saved". stemSaveBar() in includes/stemwords.php prints one that watches its form by itself;
// data-watch="#someid" watches that instead. Boxes that only pick rows are no change: data-skip="#pick" names them, and
// a box without a name is never sent. A page that saves without leaving hands its request to the bar,
//
//   stemSaveBar.send(bar, function () { return $.ajax(...); })     answered "saved", or with what went wrong
//
// which says "Saved" only of what that request held: whatever is typed while it is on its way stays "not saved". What
// the request leaves out on purpose goes in a third argument, function () { return {box: function (box) { true for one
// left out }, typed: true when an editor left out holds a change, words: what to say while they are not saved}; }. An
// answer that is a page says only that nothing was saved; the sign-in page, that you are signed out, with a link that
// opens it beside this one, so what was typed stays. stemSaveBar.signedOut(bar, answer) does that for other requests.
// A page that keeps count itself calls
//
//   stemSaveBar.state(bar, 'rest' | 'changed' | 'saving' | 'saved' | 'failed', words)     words: other than the bar's own
//
// The quiet button still takes a press: a change the page missed can always be saved. What to ask when someone leaves
// is up to the page, which says what counts as unsaved:
//
//   var guard = stemSaveBar.guard({
//     dirty: function () { return true while something would be lost; },
//     words: function () { return {title, body, save, stay, leave}; },   // with no save, staying is the main button;
//                                     // careful: true starts on staying, where a second Enter changes nothing
//     save: function (to) { save, then guard.go(to) once it is saved; },
//     drop: function () { optional: throw away what would be lost; }
//   });
//   guard.leave(to)  goes there from a script, asking first: to an address, or on with a function;
//   guard.go(to)     goes there without asking;  guard.close()  takes the question away again
window.stemSaveBar = (function () {
    function button(words, look, press) {
        var made = document.createElement('button');
        made.type = 'button';
        made.className = look;
        made.textContent = words;
        made.addEventListener('click', press);
        return made;
    }

    function guard(page) {
        var going = false, asked = null;

        function go(to) {
            if (typeof to === 'function') { // it may stay on this page, so the browser still asks before a later leave
                to();
                return;
            }
            going = true;
            window.location.href = to;
        }

        function drop() {
            if (page.drop) {
                page.drop();
            }
        }

        function close() {
            if (asked !== null) {
                asked.close();
            }
        }

        function ask(url) {
            var words = page.words(), box = document.createElement('dialog');
            if (typeof box.showModal !== 'function') { // an old browser: its own question, as before
                if (typeof url !== 'function') {
                    window.location.href = url;
                } else if (window.confirm(words.title)) {
                    drop();
                    url();
                }
                return;
            }
            close();
            box.className = 'stem-ask';
            box.setAttribute('aria-labelledby', 'stem-ask-title');
            var title = document.createElement('h2');
            title.id = 'stem-ask-title';
            title.textContent = words.title;
            box.append(title);
            if (words.body) {
                var body = document.createElement('p');
                body.id = 'stem-ask-body';
                body.textContent = words.body;
                box.setAttribute('aria-describedby', body.id);
                box.append(body);
            }
            var row = document.createElement('div');
            row.className = 'stem-ask-do';
            if (words.save) {
                row.append(button(words.save, 'primary', function () {
                    close();
                    page.save(url);
                }));
            }
            var stay = button(words.stay, words.save ? 'secondary' : 'primary', close);
            stay.autofocus = !!words.careful;
            row.append(stay);
            row.append(button(words.leave, 'linkbutton', function () {
                close();
                drop();
                go(url);
            }));
            box.append(row);
            // a key still held down from what opened this is not an answer to it
            box.addEventListener('keydown', function (event) {
                if (event.repeat && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); }
            });
            box.addEventListener('close', function () {
                box.remove();
                asked = null;
            });
            (document.querySelector('.midwrapper') || document.body).append(box);
            asked = box;
            box.showModal();
        }

        function leave(url) {
            if (page.dirty()) {
                ask(url);
            } else {
                go(url);
            }
        }

        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('a[href]') : null;
            if (link === null || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey ||
                event.altKey || (link.target && link.target !== '_self') || link.hasAttribute('download') || !/^https?:$/.test(link.protocol)
            ) {
                return;
            }
            var here = window.location;
            if (link.href.indexOf('#') !== -1 && link.origin + link.pathname + link.search === here.origin + here.pathname + here.search) {
                return; // to another place on this page
            }
            if (page.dirty()) {
                event.preventDefault();
                ask(link.href);
            }
        });
        window.addEventListener('beforeunload', function (event) {
            if (!going && page.dirty()) {
                event.preventDefault();
                event.returnValue = page.words().title;
            }
        });
        window.addEventListener('pageshow', function () {
            going = false; // Back can bring this page as it was left
        });
        return { leave: leave, go: go, close: close };
    }

    function state(bar, now, words) {
        var said = bar.querySelector('.stem-save-said'), main = bar.querySelector('.primary');
        words = words || bar.getAttribute('data-' + now) || '';
        if (bar.getAttribute('data-state') === now && said.textContent === words) {
            return;
        }
        bar.setAttribute('data-state', now);
        said.textContent = words;
        if (main !== null) {
            main.classList.toggle('stem-at-rest', now === 'rest' || now === 'saved');
        }
    }

    // a request that failed without a word from the server: fetch gives an Error, jQuery a request with no status
    function noAnswer(why) {
        return why instanceof Error || (!!why && why.status === 0);
    }

    function signedOut(bar, answer) {
        var words = bar.getAttribute('data-signedout');
        if (!words || !/<form\b[^]*type="?password\b/i.test(answer)) {
            return false;
        }
        state(bar, 'failed', words + ' ');
        var link = document.createElement('a');
        link.href = window.imasroot + '/index.php';
        link.target = '_blank';
        link.textContent = bar.getAttribute('data-signin');
        bar.querySelector('.stem-save-said').append(link);
        return true;
    }

    // compares what the boxes hold with what they were opened with, so a change taken back is no change
    function watch(bar, root) {
        var opened = null, typed = false, sent = null, again = null; // sent: what the save on its way holds
        var skip = bar.getAttribute('data-skip');
        function value(box) {
            if (/^(button|submit|reset|image)$/.test(box.type) || !box.name || (skip && box.matches(skip))) { return ''; }
            return String(/^(checkbox|radio)$/.test(box.type) ? +box.checked : box.value);
        }
        function held() {
            return Array.prototype.map.call(root.querySelectorAll('input, select, textarea'), function (box) { return {box: box, value: value(box)}; });
        }
        function same(one, other) {
            return one.length === other.length && one.every(function (was, i) { return was.value === other[i].value; });
        }
        // what a save stores: a box it leaves out goes on counting from what it was before
        function stores(left) {
            var before = new Map((opened || []).map(function (was) { return [was.box, was.value]; }));
            return held().map(function (now) {
                return left && left.box(now.box) && before.has(now.box) ? {box: now.box, value: before.get(now.box)} : now;
            });
        }
        function changed() { return typed || !same(held(), sent === null ? opened : sent); }
        function look() {
            setTimeout(function () { // once the page's own script has done its part
                if (opened === null) { return; }
                if (again === null && changed()) {
                    state(bar, 'changed');
                } else if (sent !== null) {
                    state(bar, 'saving');
                } else if (bar.getAttribute('data-state') !== 'saved') {
                    state(bar, 'rest');
                }
            }, 0);
        }
        function send(post, leaves) {
            if (sent !== null) { // one at a time, so an older save never lands on a newer one
                again = [post, leaves];
                state(bar, 'saving');
                return;
            }
            var left = leaves ? leaves() : null, asked = post(), wrote = typed;
            sent = stores(left);
            typed = left !== null && !!left.typed;
            var kept = typed || !same(held(), sent); // something stays behind, so this cannot end on "Saved"
            state(bar, 'saving');
            function answered(saved, words) {
                var next = again;
                if (saved) {
                    opened = sent;
                } else {
                    typed = typed || wrote;
                }
                sent = again = null;
                if (next !== null) {
                    send(next[0], next[1]);
                } else if (!saved) {
                    if (!signedOut(bar, words || '')) { // any other page is nothing to read in a bar
                        state(bar, 'failed', /<(!doctype|html|body)\b/i.test(words) ? '' : words);
                    }
                } else {
                    var more = changed();
                    state(bar, more ? 'changed' : 'saved', more && kept ? left.words : '');
                }
            }
            asked.then(function (words) { answered(words === 'saved', words); }, function (why) {
                wrote = true; // the save may have arrived all the same, so even what was there before is not known to be stored
                answered(false, noAnswer(why) ? bar.getAttribute('data-offline') || '' : '');
            });
        }
        function type() { typed = true; look(); }
        function listen(editor) { editor.on('input change', type); }
        ['input', 'change', 'click'].forEach(function (happens) { root.addEventListener(happens, look); });
        if (window.tinymce) { // an editor's typing happens in a frame of its own
            tinymce.get().forEach(listen);
            tinymce.on('AddEditor', function (made) { listen(made.editor); });
        }
        setTimeout(function () { // the form has filled itself in by now
            if (opened === null) { opened = held(); }
            look();
        }, 0);
        return send;
    }

    var senders = new Map();
    function start(bar) {
        var what = bar.getAttribute('data-watch'), root = what === '' ? bar.closest('form') : document.querySelector(what);
        if (root !== null && !senders.has(bar)) { senders.set(bar, watch(bar, root)); }
    }
    window.addEventListener('load', function () {
        document.querySelectorAll('.stem-save-bar[data-watch]').forEach(start);
    });

    function send(bar, post, leaves) {
        start(bar); // Save can be pressed before the last picture has loaded
        senders.get(bar)(post, leaves);
    }

    return { guard: guard, state: state, send: send, signedOut: signedOut, noAnswer: noAnswer };
})();
