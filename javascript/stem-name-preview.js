/* Beside the names box on course/addstudents.php and an empty course/listusers.php: how each line will be read, before any account is made.
   Follows stemParseNames in includes/newstudents.php; the server's reading is the one that counts. */
(function () {
    var box = document.getElementById('names');
    var wrap = document.querySelector('.stem-name-preview');
    if (!box || !wrap) { return; }
    var said = wrap.querySelector('p');
    var body = wrap.querySelector('tbody');
    var add = box.form.querySelector('button[type="submit"]');
    var drop = document.querySelector('.stem-names-drop');
    var warn = wrap.querySelector('.stem-names-doubt'), order = document.querySelector('.stem-names-order');
    var tidy = function (s) { return s.replace(/\s+/g, ' ').trim(); };
    var plain = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    var unsure = {}; // lines of a file that may not be a student: its first line when it has no heading we know, or one with less in it than the rest
    var guessed = false; // a file's two columns came without headings, so their order is a guess
    var HEADING = ('first last given family full middle name names surname forename student students test id email grade section period score total average ' +
        'points possible nombre nombres apellido apellidos completo alumno alumnos estudiante estudiantes puntos posibles prenom nom famille eleve ' +
        'vorname nachname familienname schuler nome cognome sobrenome').split(' ');

    /** A line that reads like a heading or a total, or holds what a name does not */
    function doubtful(line) {
        var words = plain(line).split(/[^a-z]+/).filter(Boolean);
        return unsure[line] === true || /[\d@\uFFFD]/.test(line)
            || (words.length > 0 && words.every(function (word) { return HEADING.indexOf(word) >= 0; }));
    }

    function read(line) {
        var columns = line.split('\t').map(tidy).filter(Boolean);
        if (columns.length === 2) {
            var first = columns[0].replace(/,+$/, ''), last = columns[1].replace(/,+$/, '');
            if (/^first( name)?$/i.test(first) && /^last( name)?$/i.test(last)) { return null; }
            if (first.indexOf(',') < 0 && last.indexOf(',') < 0) { return [first, last]; }
        }
        line = tidy(line);
        if (line === '') { return null; }
        var suffix = '', found = line.match(/^(.*?),?\s+(Jr\.?|Sr\.?|II|III|IV)$/i);
        if (found) { line = found[1]; suffix = found[2]; }
        var f, l, comma = line.indexOf(',');
        if (comma >= 0) {
            l = line.slice(0, comma).trim();
            f = line.slice(comma + 1).trim();
        } else {
            var words = line.split(' ');
            l = words.length > 1 ? words.pop() : '';
            f = words.join(' ');
        }
        if (suffix && l) { l += ' ' + suffix; }
        return f && l ? [f, l] : [tidy(line + ' ' + suffix), ''];
    }

    function show() {
        var lines = box.value.split(/\r\n|\r|\n/), doubts = 0;
        var people = lines.map(function (line, i) {
            var person = read(line);
            if (person) { person.line = i; }
            return person;
        }).filter(Boolean);
        var count = function (words) {
            return people.length === 0 ? words.none || '' : people.length === 1 ? words.one : words.many.replace('%d', people.length);
        };
        wrap.hidden = people.length === 0;
        if (people.length === 0) { unsure = {}; guessed = false; }
        said.textContent = count(said.dataset);
        add.textContent = count(add.dataset);
        body.textContent = '';
        people.forEach(function (person) {
            var row = body.insertRow();
            row.insertCell().textContent = person[0];
            var cell = row.insertCell();
            cell.textContent = person[1] || said.dataset.bad;
            if (!person[1]) { cell.className = 'noticetext'; }
            if (doubtful(lines[person.line])) {
                doubts++;
                row.className = 'stem-name-doubt';
                var ask = document.createElement('span'), out = document.createElement('button');
                ask.textContent = warn.dataset.ask + ' ';
                out.type = 'button';
                out.className = 'linkbutton';
                out.textContent = warn.dataset.out;
                out.setAttribute('aria-label', warn.dataset.out + ': ' + person.join(' ').trim());
                out.addEventListener('click', function () {
                    lines.splice(person.line, 1);
                    box.value = lines.join('\n');
                    show();
                    box.focus();
                });
                ask.append(out);
                row.cells[0].append(ask);
            }
        });
        warn.hidden = doubts === 0;
        warn.textContent = doubts === 1 ? warn.dataset.one : warn.dataset.many.replace('%d', doubts);
        order.hidden = people.length === 0 || !(guessed || /^\s*last( name)?\s*\t\s*first( name)?\s*$/i.test(lines[0]));
    }
    order.querySelector('button').addEventListener('click', function () {
        var turned = {};
        box.value = box.value.split(/\r\n|\r|\n/).map(function (line) {
            var two = line.split('\t'), swapped = two.length === 2 ? two[1] + '\t' + two[0] : line;
            if (unsure[line]) { turned[swapped] = true; }
            return swapped;
        }).join('\n');
        unsure = turned;
        show();
    });
    box.addEventListener('input', show);
    show();
    if (!box.value && !location.hash && document.activeElement === document.body &&
            matchMedia('(pointer: fine) and (min-width: 701px)').matches) {
        box.focus({preventScroll: true});
    }

    // Do not store a draft containing student names on a shared device.
    var sending = false;
    box.form.addEventListener('submit', function () { sending = true; });
    window.addEventListener('pageshow', function () { sending = false; });
    stemSaveBar.guard({
        dirty: function () {
            return !sending && box.value.trim() !== '' &&
                !(box.form.hasAttribute('data-already-here') && box.value === box.defaultValue);
        },
        words: function () {
            return {title: _('Leave without adding these students?'), body: _('The names in the box will be lost.'),
                stay: _('Stay on this page'), leave: _('Leave without adding')};
        }
    });

    // ---- a spreadsheet file, chosen or dropped: its names are typed into the box, where they can be checked ----
    var file = document.querySelector('.stem-names-file'), unread = document.querySelector('.stem-names-unread');
    if (!file || !window.Blob || !Blob.prototype.arrayBuffer || !window.TextDecoder) { return; }
    var button = file.querySelector('button'), input = file.querySelector('input');
    var refuse = function (why) {
        unread.textContent = why ? unread.dataset[why] : '';
        unread.hidden = !why;
    };

    /** The rows of a .csv file; a cell in quotes may hold the comma between two names */
    function rowsOf(text) {
        var first = text.split('\n', 1)[0], split = [',', ';', '\t'].sort(function (a, b) {
            return first.split(b).length - first.split(a).length;
        })[0];
        var rows = [[]], cell = '', quoted = false;
        for (var i = 0; i < text.length; i++) {
            var c = text[i];
            if (quoted) {
                if (c !== '"') { cell += c; } else if (text[i + 1] === '"') { cell += c; i++; } else { quoted = false; }
            } else if (c === '"') {
                quoted = true;
            } else if (c === split || c === '\n') {
                rows[rows.length - 1].push(tidy(cell));
                cell = '';
                if (c === '\n') { rows.push([]); }
            } else {
                cell += c;
            }
        }
        rows[rows.length - 1].push(tidy(cell));
        return rows.filter(function (row) { return row.join('') !== ''; });
    }

    /** Excel saves "CSV" in the computer's own letters (Windows-1252) and "CSV UTF-8" and "Unicode text" in theirs */
    function textOf(bytes) {
        var start = new Uint8Array(bytes, 0, Math.min(2, bytes.byteLength));
        if (start[0] === 0xFF && start[1] === 0xFE) { return new TextDecoder('utf-16le').decode(bytes); }
        try {
            return new TextDecoder('utf-8', { fatal: true }).decode(bytes);
        } catch (notUtf8) {
            return new TextDecoder('windows-1252').decode(bytes);
        }
    }

    /** One file out of an .xlsx, which is a zip: its text, or '' when it is not there. entries is what zipOf found. */
    function unzip(bytes, entry) {
        if (!entry) { return Promise.resolve(''); }
        var view = new DataView(bytes), from = entry.at + 30 + view.getUint16(entry.at + 26, true) + view.getUint16(entry.at + 28, true);
        var packed = new Blob([bytes.slice(from, from + entry.size)]).stream();
        var reader = (entry.method === 8 ? packed.pipeThrough(new DecompressionStream('deflate-raw')) : packed).getReader();
        var text = new TextDecoder(), out = '';
        return reader.read().then(function more(part) {
            if (part.done) { return out + text.decode(); }
            out += text.decode(part.value, { stream: true });
            if (out.length > 2e7) { throw new Error('large'); } // a small file can unpack to a very big one
            return reader.read().then(more);
        });
    }

    /** Where each file of a zip is, by name: {at, size, method} */
    function zipOf(bytes) {
        var view = new DataView(bytes), end = bytes.byteLength - 22, found = {};
        while (end >= 0 && view.getUint32(end, true) !== 0x06054b50) { end--; }
        if (end < 0) { throw new Error('type'); }
        for (var i = 0, at = view.getUint32(end + 16, true); i < view.getUint16(end + 10, true); i++) {
            var name = view.getUint16(at + 28, true);
            found[new TextDecoder().decode(new Uint8Array(bytes, at + 46, name))] = {
                at: view.getUint32(at + 42, true), size: view.getUint32(at + 20, true), method: view.getUint16(at + 10, true)
            };
            at += 46 + name + view.getUint16(at + 30, true) + view.getUint16(at + 32, true);
        }
        return found;
    }

    /** The rows of the first sheet that shows in an .xlsx file. It is read here in the browser, like a .csv file. */
    function sheetOf(bytes) {
        var zip = zipOf(bytes);
        var part = function (name) {
            return unzip(bytes, zip[name]).then(function (text) { return new DOMParser().parseFromString(text || '<none/>', 'text/xml'); });
        };
        var all = function (node, tag) { return Array.from(node.getElementsByTagNameNS('*', tag)); };
        var textIn = function (node) { // without the reading aid some languages keep beside a cell's text
            return all(node, 't').filter(function (t) { return t.parentNode.localName !== 'rPh'; }).map(function (t) { return t.textContent; }).join('');
        };
        return Promise.all([part('xl/workbook.xml'), part('xl/_rels/workbook.xml.rels'), part('xl/sharedStrings.xml')]).then(function (parts) {
            var sheet = all(parts[0], 'sheet').find(function (one) { return !/hidden/i.test(one.getAttribute('state') || ''); });
            var id = sheet && Array.from(sheet.attributes).find(function (one) { return one.localName === 'id' && one.name !== 'id'; });
            var link = id && all(parts[1], 'Relationship').find(function (one) { return one.getAttribute('Id') === id.value; });
            if (!link) { throw new Error('type'); }
            var words = all(parts[2], 'si').map(textIn), to = link.getAttribute('Target');
            return part(to[0] === '/' ? to.slice(1) : 'xl/' + to).then(function (page) {
                return all(page, 'row').map(function (row) {
                    var cells = [], next = 0;
                    all(row, 'c').forEach(function (cell) {
                        var column = (cell.getAttribute('r') || '').replace(/[^A-Z]/g, ''), type = cell.getAttribute('t');
                        if (column) { next = Array.from(column).reduce(function (n, c) { return n * 26 + c.charCodeAt(0) - 64; }, 0) - 1; }
                        var value = all(cell, 'v')[0];
                        value = type === 'inlineStr' ? textIn(cell) : value ? value.textContent : '';
                        if (next < 200) { cells[next] = tidy(type === 's' ? words[value] || '' : value); }
                        next++;
                    });
                    return Array.from(cells, function (cell) { return cell || ''; });
                }).filter(function (row) { return row.join('') !== ''; });
            });
        });
    }

    /**
     * The lines to type for a file, or null when nothing says which columns are the names.
     * @param rows its rows
     * @param text a .csv file as it was typed, or null for a spreadsheet's own file
     * @return {lines, doubts: lines that may not be a student, guessed: the order of the two columns is a guess}
     */
    function linesOf(rows, text) {
        var wide = 0;
        rows.forEach(function (row) { row.forEach(function (cell, i) { if (cell !== '') { wide = Math.max(wide, i + 1); } }); }); // columns with something in them
        var head = rows[0].map(function (cell) { return plain(cell).replace(/[^a-z]/g, ''); });
        var find = function (words) { return head.findIndex(function (cell) { return words.indexOf(cell) >= 0; }); };
        var first = find(['first', 'firstname', 'given', 'givenname', 'forename', 'studentfirstname', 'nombre', 'nombres', 'prenom', 'vorname', 'primeironome']);
        var last = find(['last', 'lastname', 'surname', 'family', 'familyname', 'studentlastname', 'apellido', 'apellidos', 'nomdefamille',
            'nachname', 'familienname', 'cognome', 'sobrenome']);
        var whole = find(['name', 'fullname', 'student', 'studentname', 'students', 'nombrecompleto', 'alumno', 'estudiante', 'nomcomplet', 'eleve', 'nomecompleto']);
        // beside one half of a name, a plain "Name" is the other half
        if (first >= 0 && last < 0) { last = find(['name', 'nom']); }
        if (last >= 0 && first < 0) { first = find(['name', 'nome']); }
        if (first < 0 && last < 0 && whole < 0) { whole = find(['nom', 'nome']); }
        if (wide === 1 && whole < 0) { whole = Math.max(first, last); }
        var line = first >= 0 && last >= 0 ? function (row) { return (row[first] || '') + '\t' + (row[last] || ''); }
            : whole >= 0 ? function (row) { return row[whole] || ''; } : null;
        if (line) {
            var body = rows.slice(1).filter(function (row) { return !/^\s*points? possible\s*$/i.test(line(row)); }); // a gradebook's own row
            return { lines: body.map(line), guessed: false, doubts: body.filter(function (row) {
                return head.some(function (cell, i) { // every other row has something here
                    return !row[i] && body.length > 2 && body.every(function (other) { return other === row || other[i]; });
                });
            }).map(line) };
        }
        if (first >= 0 || last >= 0 || wide > 2) { return null; }
        // no headings we know: "Last, First" typed with its space is read as typed, two columns as the same two pasted from a spreadsheet
        var typed = (text || '').split('\n').map(tidy).filter(Boolean);
        var asTyped = wide === 1 || text !== null && typed.every(function (each) { return /^[^",;\t]+, [^",;\t]+$/.test(each); });
        var lines = asTyped && wide > 1 ? typed : rows.map(function (row) { return row.filter(Boolean).join('\t'); });
        return { lines: lines, guessed: !asTyped, doubts: lines.slice(0, 1) };
    }

    function take(chosen) {
        refuse('');
        if (!chosen) { return; }
        if (chosen.size > 5e6) { refuse('large'); return; }
        chosen.arrayBuffer().then(function (bytes) {
            var start = new Uint8Array(bytes, 0, Math.min(2, bytes.byteLength));
            if (start[0] === 0x50 && start[1] === 0x4B) {
                return sheetOf(bytes).then(function (rows) { fill(rows, null); });
            }
            if (chosen.size > 200000) { throw new Error('large'); }
            var text = textOf(bytes).replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
            if (/[\x00-\x08\x0E-\x1F]|^%PDF/.test(text)) { throw new Error('type'); } // an older spreadsheet's own file
            fill(rowsOf(text), text);
        }).catch(function (why) { refuse(why.message === 'large' || why.message === 'columns' ? why.message : 'type'); });
    }
    function fill(rows, text) {
        if (rows.length === 0) { throw new Error('type'); }
        var found = linesOf(rows, text);
        if (found === null) { throw new Error('columns'); }
        box.value = (tidy(box.value) === '' ? '' : box.value.replace(/\s+$/, '') + '\n') + found.lines.filter(function (line) { return tidy(line) !== ''; }).join('\n');
        found.doubts.forEach(function (line) { unsure[line] = true; });
        guessed = guessed || found.guessed;
        show();
        box.focus();
    }

    file.hidden = false;
    if (matchMedia('(any-hover: hover)').matches) { // a phone has nothing to drop
        drop.hidden = false;
        button.textContent = button.dataset.choose;
    }
    button.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () {
        take(input.files[0]);
        input.value = '';
    });
    // the box shows that it takes a file from the moment one is over the page, and one let go beside it is taken too:
    // the browser would otherwise open the file and leave the page
    var over = function (yes) { box.classList.toggle('stem-names-over', yes); };
    document.addEventListener('dragover', function (event) {
        if (event.dataTransfer && Array.from(event.dataTransfer.types).indexOf('Files') >= 0) {
            event.preventDefault();
            over(true);
        }
    });
    document.addEventListener('dragleave', function (event) {
        if (!event.relatedTarget) { over(false); }
    });
    document.addEventListener('drop', function (event) {
        over(false);
        if (event.dataTransfer && event.dataTransfer.files.length) {
            event.preventDefault();
            take(event.dataTransfer.files[0]);
        }
    });
}());
