// What a page with a save bar does when someone leaves it: a link asks "Save your changes?" first, and closing the
// window or going back gets the browser's own question. The bar itself is .stem-save-bar in myopenstem-theme.css:
//
//   <div class="stem-bottom-bar stem-save-bar">
//     <span class="stem-save-said" role="status">2 changes not saved</span>
//     <button type="submit" class="primary">Save</button> <button type="button" class="linkbutton">Undo</button>
//   </div>
//
// It is there only while something is changed or picked. The page says what counts as that:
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

    return { guard: guard };
})();
