(() => {
    // The dialog is on the page only while it is open: page scripts submit and change every form they find.
    const dialog = document.getElementById('stem-issue-template')?.content.querySelector('dialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;

    let opener;
    const form = dialog.querySelector('form');
    const sent = dialog.querySelector('[data-stem-issue-sent]');
    const error = dialog.querySelector('[data-stem-issue-error]');
    const submit = form.querySelector('[type=submit]');
    const showError = (message = dialog.dataset.sendError) => {
        error.textContent = message;
        error.hidden = false;
    };
    document.querySelectorAll('[data-stem-issue-open]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey || dialog.open) return;
            event.preventDefault();
            opener = link;
            document.body.append(dialog);
            dialog.showModal();
        });
    });
    dialog.querySelectorAll('[data-stem-issue-close]').forEach(button => {
        button.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return; // reopened before the close was reported: leave it on the page
        sent.hidden = true;
        form.hidden = false;
        error.hidden = true;
        dialog.remove();
        opener?.focus();
    });

    form.addEventListener('submit', async event => {
        if (typeof fetch !== 'function') return;
        event.preventDefault();
        if (submit.disabled) return;
        error.hidden = true;
        submit.disabled = true;
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form),
            });
            const result = await response.json();
            if (!response.ok || !result.url || !result.next_key) {
                showError(result.error || undefined);
                return;
            }
            form.reset();
            form.elements.submission_key.value = result.next_key;
            if (dialog.open) {
                sent.querySelector('[data-stem-issue-view]').href = result.url;
                form.hidden = true;
                sent.hidden = false;
                sent.querySelector('p').focus();
            }
        } catch {
            showError();
        } finally {
            submit.disabled = false;
        }
    });
})();
