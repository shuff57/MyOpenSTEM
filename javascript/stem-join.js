// A class link pasted into the class ID box fills in both boxes, as opening the link would.
document.getElementById('cid').addEventListener('input', function () {
    var id = this.value.match(/[?&]cid=(\d+)/);
    var key = this.value.match(/[?&]ekey=([^&#\s]+)/);
    if (id) {
        this.value = id[1];
        if (key) {
            document.querySelector('.enrollment-key').open = true;
            try {
                document.getElementById('ekey').value = decodeURIComponent(key[1].replace(/\+/g, ' '));
            } catch (e) {
                document.getElementById('ekey').value = key[1];
            }
        }
    }
});
