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
}());
