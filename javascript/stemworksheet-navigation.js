// The index belongs to the editor. Do not send row IDs or teacher controls
// into the printable document. A split question can appear on several pages.
export function worksheetNavigation({byId, node, button, edit, visibility}) {
    const desk = byId('desk'), bar = byId('sheet-bar'), list = byId('sheet-items');
    const editor = byId('sheet-editor'), panel = byId('sheet-preview'), viewport = byId('sheet-viewport');
    const position = byId('page-position'), links = byId('edit-on-page'), zoom = byId('zoom-sheet');
    const compact = matchMedia('(max-width: 810px)');
    let frame, pages = [], page = 0, follow = null, reveal = false, fromStart = false;
    let lastField, returnTo, selected = [];
    const locations = new Map();
    const visible = () => !compact.matches || desk.dataset.view === 'preview';
    const onPage = id => locations.get(id)?.find(loc => loc.page === page);
    const destination = id => (!fromStart && onPage(id)) || locations.get(id)?.[0];

    function fit() {
        if (!frame || !viewport.clientWidth || !visible()) return;
        const height = parseFloat(getComputedStyle(viewport).maxHeight) || 1056;
        let scale = zoom.value === 'actual' ? 1 : Math.min(1, viewport.clientWidth / 816);
        if (zoom.value === 'page') scale = Math.min(scale, (height - 2) / 1056);
        frame.style.transform = 'scale(' + scale + ')';
        frame.parentElement.style.width = 816 * scale + 'px';
        frame.parentElement.style.height = 1056 * scale + 'px';
        // Keep a requested jump until pagination and sizing have both
        // finished. An ordinary refresh preserves the teacher's scroll.
        if (reveal && !viewport.hasAttribute('aria-busy')) {
            const active = onPage(follow)?.section;
            const top = active ? active.getBoundingClientRect().top * scale - 10 : 0;
            viewport.scrollTo(0, Math.max(0, top));
            reveal = fromStart = false;
        }
    }

    function showPage(index, reset = false) {
        if (!pages.length) return;
        const next = Math.max(0, Math.min(index, pages.length - 1));
        const turn = next !== page;
        page = next;
        pages.forEach((paper, i) => { paper.hidden = i !== page; });
        if (turn || reset) reveal = true;
        fit();
        position.value = String(page);
        byId('prev-page').disabled = page === 0;
        byId('next-page').disabled = page === pages.length - 1;
        const active = onPage(follow)?.section;
        for (const el of frame.contentDocument.querySelectorAll('.sheet-question[data-current]')) el.removeAttribute('data-current');
        if (active) active.setAttribute('data-current', '');
        links.replaceChildren();
        for (const [i, item] of selected.entries()) {
            if (!locations.get(item.id)?.some(loc => loc.page === page)) continue;
            if (!links.childElementCount) node('span', 'Edit question', links);
            const jump = button(String(i + 1), links, () => edit(item.id));
            jump.setAttribute('aria-label', 'Edit question ' + (i + 1));
            if (follow === item.id) jump.setAttribute('aria-current', 'true');
        }
        links.hidden = !links.childElementCount || viewport.hasAttribute('aria-busy');
    }

    function focusQuestion(id, start = false) {
        const changed = id !== follow;
        follow = id;
        if (!changed && !start) return;
        reveal = true;
        // An explicit jump is to the start even if new pagination puts
        // a continuation on the page where the question used to begin.
        fromStart = start;
        const here = destination(id);
        showPage(here?.page ?? page, !!here);
    }

    function switchView(preview) {
        desk.dataset.view = preview ? 'preview' : 'edit';
        byId('show-preview').setAttribute('aria-pressed', String(preview));
        byId('show-editor').setAttribute('aria-pressed', String(!preview));
        visibility(visible());
        fit();
    }

    function previewQuestion(id) {
        if (compact.matches && !visible()) {
            returnTo = {field: lastField, top: lastField?.getBoundingClientRect().top,
                scroll: window.scrollY, question: id || lastField?.closest('.ws-item')?.querySelector('.ws-item-name')?.dataset.id || follow};
            switchView(true);
        }
        if (id) focusQuestion(id, true);
        byId('preview-title').focus({preventScroll: true});
        panel.scrollIntoView({block: 'start'});
    }

    function returnToEditor() {
        if (!visible()) return;
        switchView(false);
        const target = returnTo?.field;
        if (target?.isConnected && target.getClientRects().length && returnTo.top >= bar.offsetHeight && returnTo.top < innerHeight) {
            target.focus({preventScroll: true});
            window.scrollBy(0, target.getBoundingClientRect().top - returnTo.top);
        } else if (!returnTo?.question || !edit(returnTo.question)) {
            if (returnTo) window.scrollTo(0, returnTo.scroll);
            else editor.scrollIntoView({block: 'start'});
        }
    }

    editor.addEventListener('focusin', event => {
        lastField = event.target;
        const row = lastField.closest('.ws-options');
        if (row) focusQuestion(row.parentElement.querySelector('.ws-item-name').dataset.id);
    });
    byId('show-preview').onclick = () => { if (!visible()) previewQuestion(); };
    byId('show-editor').onclick = returnToEditor;
    const files = byId('sheet-files'), exports = byId('sheet-exports');
    function setFiles(open) {
        exports.hidden = !open;
        files.setAttribute('aria-expanded', String(open));
        if (!open) byId('sheet-private').open = false;
        else exports.scrollIntoView({block: 'nearest'});
    }
    files.onclick = () => {
        const rect = exports.getBoundingClientRect();
        if (!exports.hidden && (rect.bottom <= bar.getBoundingClientRect().bottom || rect.top >= innerHeight)) {
            exports.scrollIntoView({block: 'start'});
            return;
        }
        setFiles(exports.hidden);
    };
    exports.onkeydown = event => {
        if (event.key !== 'Escape') return;
        setFiles(false);
        files.focus();
    };
    function turn(index) {
        follow = null;
        fromStart = false;
        const active = document.activeElement;
        showPage(index, true);
        byId('sheet-update').textContent = position.selectedOptions[0].textContent;
        if (active.disabled) position.focus({preventScroll: true});
    }
    byId('prev-page').onclick = () => turn(page - 1);
    byId('next-page').onclick = () => turn(page + 1);
    position.onchange = () => turn(Number(position.value));
    zoom.onchange = () => showPage(page, true);
    // On resize the compact CSS can hide a focused control before the
    // media-query event fires. Keep the active pane visible through reflow.
    desk.addEventListener('focusin', event => {
        if (!compact.matches) desk.dataset.view = panel.contains(event.target) ? 'preview' : 'edit';
    });
    let toggle;
    for (const view of [byId('show-editor'), byId('show-preview')]) {
        view.onfocus = () => { toggle = view; };
        view.onblur = () => { if (compact.matches) toggle = null; };
    }
    compact.addEventListener('change', () => {
        if (compact.matches) {
            const preview = panel.contains(document.activeElement);
            returnTo = preview && follow ? {question: follow} : null;
            switchView(preview);
        } else {
            visibility(true);
            if (toggle) {
                byId(toggle === byId('show-editor') ? 'sheet-title' : 'preview-title').focus();
                toggle = null;
            }
        }
        fit();
    });
    new ResizeObserver(fit).observe(viewport);
    window.addEventListener('resize', fit);
    new ResizeObserver(() => {
        if (bar.offsetHeight) byId('worksheet').style.setProperty('--ws-bar', bar.offsetHeight + 'px');
        fit();
    }).observe(bar);

    function clear() {
        frame = null;
        pages = [];
        selected = [];
        locations.clear();
        byId('sheet-pages').hidden = links.hidden = true;
        viewport.replaceChildren();
        viewport.removeAttribute('aria-busy');
        for (const label of list.querySelectorAll('.ws-location')) label.textContent = '';
    }

    function attach(iframe, questions) {
        const left = viewport.scrollLeft, top = viewport.scrollTop;
        for (const child of [...viewport.children]) if (child !== iframe.parentElement) child.remove();
        iframe.parentElement.className = 'ws-paper';
        frame = iframe;
        selected = questions.filter(q => q.include);
        const doc = frame.contentDocument;
        node('style', '@media screen { .sheet-question[data-current] { outline: 2px solid #226a99; outline-offset: 2px; } }', doc.head);
        pages = [...doc.body.querySelectorAll(':scope > .sheet-page')];
        locations.clear();
        position.replaceChildren();
        pages.forEach((paper, i) => {
            node('option', 'Page ' + (i + 1) + ' of ' + pages.length, position).value = String(i);
            for (const section of paper.querySelectorAll(':scope > main > .sheet-question')) {
                const number = Number(section.dataset.location.slice('question '.length));
                const item = selected[number - 1];
                if (!item) continue;
                if (!locations.has(item.id)) locations.set(item.id, []);
                locations.get(item.id).push({page: i, section});
            }
        });
        questions.forEach((item, index) => {
            const label = list.children[index].querySelector('.ws-location');
            const at = locations.get(item.id)?.[0];
            label.textContent = at ? ' · Page ' + (at.page + 1) : '';
        });
        byId('sheet-pages').hidden = false;
        viewport.removeAttribute('aria-busy');
        const at = destination(follow)?.page ?? page;
        const restore = !reveal && at === page;
        showPage(at);
        if (restore) viewport.scrollTo(left, top);
    }

    return {
        attach, clear, visible, focusQuestion, previewQuestion,
        editView() { switchView(false); },
        reset(keepView = false) {
            clear();
            if (keepView) {
                reveal = !!follow;
                return;
            }
            follow = lastField = returnTo = null;
            reveal = fromStart = false;
            page = 0;
            switchView(false);
        }
    };
}
