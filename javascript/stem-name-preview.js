/* Beside the names box on course/addstudents.php and an empty course/listusers.php: how each line will be read, before any account is made.
   Follows stemParseNames in includes/newstudents.php; the server's reading is the one that counts. */
(function () {
    var box = document.getElementById('names');
    var wrap = document.querySelector('.stem-name-preview');
    if (!box || !wrap) { return; }
    var said = wrap.querySelector('p');
    var body = wrap.querySelector('tbody');
    var add = box.form.querySelector('button[type="submit"]');
    var tidy = function (s) { return s.replace(/\s+/g, ' ').trim(); };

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
        var people = box.value.split(/\r\n|\r|\n/).map(read).filter(Boolean);
        var count = function (words) {
            return people.length === 0 ? words.none || '' : people.length === 1 ? words.one : words.many.replace('%d', people.length);
        };
        wrap.hidden = people.length === 0;
        said.textContent = count(said.dataset);
        add.textContent = count(add.dataset);
        body.textContent = '';
        people.forEach(function (person) {
            var row = body.insertRow();
            row.insertCell().textContent = person[0];
            var cell = row.insertCell();
            cell.textContent = person[1] || said.dataset.bad;
            if (!person[1]) { cell.className = 'noticetext'; }
        });
    }
    box.addEventListener('input', show);
    show();

    // ---- a .csv file, chosen or dropped on the box: its names are typed into the box, where they can be checked ----
    var file = document.querySelector('.stem-names-file'), unread = document.querySelector('.stem-names-unread');
    if (!file || !window.Blob || !Blob.prototype.text) { return; }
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

    /** The lines to type for a file's rows, or null when nothing says which columns are the names */
    function linesOf(rows) {
        var head = rows[0].map(function (cell) { return cell.toLowerCase().replace(/[^a-z]/g, ''); });
        var find = function (words) { return head.findIndex(function (cell) { return words.indexOf(cell) >= 0; }); };
        var first = find(['first', 'firstname', 'givenname', 'studentfirstname']);
        var last = find(['last', 'lastname', 'surname', 'familyname', 'studentlastname']);
        var whole = find(['name', 'fullname', 'student', 'studentname', 'students']);
        if (first >= 0 && last >= 0) {
            return rows.slice(1).map(function (row) { return (row[first] || '') + '\t' + (row[last] || ''); });
        }
        if (whole >= 0) {
            return rows.slice(1).map(function (row) { return row[whole] || ''; });
        }
        // no headings: one column of names, or last name then first name, as a typed comma means
        return rows.some(function (row) { return row.length > 2; }) ? null
            : rows.map(function (row) { return row.filter(Boolean).join(', '); });
    }

    function take(chosen) {
        refuse('');
        if (!chosen) { return; }
        if (chosen.size > 200000) { refuse('large'); return; }
        chosen.text().then(function (text) {
            text = text.replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
            if (/\0|^PK|\uFFFD\uFFFD/.test(text) || text.trim() === '') { refuse('type'); return; } // a spreadsheet's own file
            var lines = linesOf(rowsOf(text));
            if (lines === null) { refuse('columns'); return; }
            box.value = (tidy(box.value) === '' ? '' : box.value.replace(/\s+$/, '') + '\n') + lines.filter(function (line) { return tidy(line) !== ''; }).join('\n');
            show();
            box.focus();
        }, function () { refuse('type'); });
    }

    file.hidden = false;
    button.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () {
        take(input.files[0]);
        input.value = '';
    });
    box.addEventListener('dragover', function (event) {
        if (Array.from(event.dataTransfer.types).indexOf('Files') >= 0) { event.preventDefault(); }
    });
    box.addEventListener('drop', function (event) {
        if (event.dataTransfer.files.length) {
            event.preventDefault();
            take(event.dataTransfer.files[0]);
        }
    });
}());
