// The box for the class takes a class link, and the ID and key in one ("12-key"). Both fill in both boxes, so what will be
// sent can be read before it is; the server takes them apart the same way (stemJoinTyped in includes/joinlink.php).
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
    function link() {
        var id = box.value.match(/[?&]cid=(\d+)/), key = box.value.match(/[?&]ekey=([^&#\s"']+)/);
        if (!id) { return false; }
        box.value = id[1];
        if (key) { keyBox.value = decoded(key[1]); }
        return true;
    }
    function code() { // a key that was typed in its own box is the one that counts
        var both = box.value.trim().match(/^(\d+)(?:\s*[-\u2010-\u2015]\s*|\s+)(.+)$/);
        if (both && keyBox.value.trim() === '') {
            box.value = both[1];
            keyBox.value = both[2];
        }
    }
    box.addEventListener('input', function (event) {
        // typed by hand it is not finished yet, so a code waits until the box is left
        if (!link() && event.inputType === 'insertFromPaste') { code(); }
    });
    box.addEventListener('change', code);
}());
