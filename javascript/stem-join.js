// The box for the class takes a class link, and the ID and key in one ("12-key"). Both fill in both boxes, so what will be
// sent can be read before it is. The box for the key comes up with its key, or once an ID is typed alone; the server takes them apart the same way (stemJoinTyped in includes/joinlink.php).
(function () {
    var box = document.getElementById('cid') || document.getElementById('courseid'), keyBox = document.getElementById('ekey');
    if (!box || !keyBox) { return; }
    function decoded(key) {
        try {
            return decodeURIComponent(key.replace(/\+/g, ' '));
        } catch (e) {
            return key;
        }
    }
    function unquoted() {
        return box.value.trim().replace(/^["“‘'](.+)["”’']$/, '$1');
    }
    function link() {
        var text = unquoted(), id = text.match(/[?&]cid=(\d+)/), key = text.match(/[?&]ekey=([^&#\s"']+)/);
        if (!id) { return false; }
        box.value = id[1];
        if (key) { keyBox.value = decoded(key[1]); }
        return true;
    }
    function code() { // it brings its own key, so one that was left in the other box gives way
        var text = unquoted();
        var both = text.match(/^class (?:number|id)[: ]+(\d+)[,\s]+(?:secret word|class key)[: ]+(.+)$/i)
            || text.match(/^(\d+)(?:\s*[-\u2010-\u2015]\s*|\s+)(.+)$/);
        if (both) {
            box.value = both[1];
            keyBox.value = both[2];
        }
    }
    var keyField = document.querySelector('.stem-join-key-field'); // joining only: a new account's form shows both
    function show() {
        if (keyField) { keyField.hidden = keyBox.value === '' && !/^\d+$/.test(unquoted()); }
    }
    box.addEventListener('input', function (event) {
        // typed by hand it is not finished yet, so a code waits until the box is left
        if (!link() && event.inputType === 'insertFromPaste') { code(); }
        show();
    });
    // taking a code apart here would bring up the box for the key and move the button from under the press that left this one,
    // so with no second box on the page the code is sent whole (the server takes it apart)
    box.addEventListener('change', function () { if (!keyField || !keyField.hidden) { code(); } show(); });
    show();
    if (keyField && !box.value && !location.hash && document.activeElement === document.body &&
            !document.querySelector('#join-problem, select#courseselect, .sysnotice, .courselist-tutor, .stem-join-here > h2,' +
                ' .stem-home > :is([role=status], [role=alert])') &&
            box.getBoundingClientRect().bottom <= innerHeight && matchMedia('(pointer: fine) and (min-width: 701px)').matches) {
        box.focus({preventScroll: true});
    }
}());
