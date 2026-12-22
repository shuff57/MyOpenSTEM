function figureviewsStart(c, root = document.getElementById(c.id), box = document.getElementById('qn' + c.qn)) {
    if (!root || root.dataset.ready) return;
    const panels = Array.from(root.querySelectorAll('.fv-panel'));
    if (!box || !panels.length) return;
    root.dataset.ready = '1';
    const isLocked=()=>globalThis.FigureLocks?.locked(box) ?? (box.matches(':disabled') || box.readOnly);
    box.style.minHeight = '40px';
    box.style.maxWidth = '5em';
    const bar = document.createElement('div');
    const footer = document.createElement('div');
    const live = document.createElement('p');
    live.setAttribute('role','status');
    bar.className = 'fv-bar';
    bar.style.cssText = footer.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;margin:8px 0';
    root.insertBefore(bar,panels[0]);
    root.append(footer,live);
    const style = document.createElement('style');
    style.textContent = '.fv-root button:focus-visible,.fv-root input:focus-visible {outline:3px solid #3577b8;outline-offset:2px}' +
        '.fv-root button:disabled {opacity:.65;cursor:default!important}' +
        '.fv-root button:not(:disabled):hover {box-shadow:0 0 0 1px #124f44}' +
        '.fv-root .fv-panel strong {display:block;margin:6px 0}' +
        '.fv-root .fv-window {border:1px solid #c6dacf;border-radius:10px;overflow:auto}' +
        '.fv-root .fv-window:focus-visible,.fv-root summary:focus-visible {outline:3px solid #3577b8;outline-offset:2px}' +
        '.fv-root .fv-description {overflow-wrap:anywhere}' +
        '.fv-root .fv-description summary {box-sizing:border-box;min-height:44px;padding:10px 0;cursor:pointer}' +
        '@media screen {.fv-root .fv-window[role=region] {' +
        'max-height:clamp(96px,calc(var(--fv-space,100vh) - var(--fv-tools,9rem) - 3rem),62vh);' +
        'max-height:clamp(96px,calc(min(100dvh,var(--fv-space,100dvh)) - var(--fv-tools,9rem) - 3rem),62dvh);' +
        'scroll-margin-block:calc(var(--fv-tools,9rem) + 1.5rem) 8px}}' +
        '@media print {.fv-root .fv-window {overflow:visible!important} .fv-root .fv-description {display:none}}' +
        '@media print { .fv-root .fv-panel,.fv-root .fv-panel strong {display:block!important} .fv-root .fv-head,.fv-root .fv-bar,.fv-root button,.fv-root [role=status] {display:none!important} .fv-root img {width:100%!important;max-width:100%!important} }';
    root.append(style);
    const description=document.createElement('details');
    description.className='fv-description';
    const summary=document.createElement('summary');
    summary.textContent='Read figure description';
    const text=document.createElement('p');
    text.setAttribute('aria-live','polite');
    description.append(summary,text);
    root.append(description);
    function button(parent, label, action) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.style.cssText = 'font:inherit;min-height:44px;border:1px solid currentColor;border-radius:8px;padding:6px 12px;cursor:pointer';
        b.onclick = action;
        parent.append(b);
        return b;
    }
    let current = 0;
    let zoom = false;
    let range;
    if (c.slider) {
        range = document.createElement('input');
        range.type = 'range';
        range.min = '1';
        range.max = String(panels.length);
        range.step = '1';
        range.setAttribute('aria-label','Preview a figure');
        range.style.cssText = 'display:block;width:100%;margin:0;min-height:44px;accent-color:#124f44;cursor:pointer';
        /* Keep preview events out of answer and autosave listeners. */
        range.addEventListener('input',e => { e.stopPropagation(); show(Number(range.value)-1,true); });
        range.addEventListener('change',e => e.stopPropagation());
        const numbers = document.createElement('div');
        numbers.setAttribute('aria-hidden','true');
        numbers.style.cssText = 'display:flex;justify-content:space-between;padding:0 4px';
        panels.forEach((panel,i) => {
            const number = document.createElement('span');
            number.textContent = String(i+1);
            numbers.append(number);
        });
        bar.style.display = 'block';
        bar.append('Move the slider to compare figures.',range,numbers);
        root.querySelector('p').textContent = 'Choose one answer or type its number below.';
    } else {
        bar.setAttribute('role','group');
        bar.setAttribute('aria-label','Preview a figure');
    }
    const tabs = range ? [] : panels.map((panel,i) => {
        const tab = button(bar,'Figure ' + (i+1),() => show(i,true));
        tab.style.cssText += ';flex:1 0 62px;max-width:120px;padding:4px;box-sizing:border-box;font:600 13px/1.5 system-ui';
        panel.id = c.id + '_panel_' + i;
        tab.setAttribute('aria-controls',panel.id);
        const thumb = panel.querySelector('img').cloneNode(false);
        tab.setAttribute('aria-description',thumb.alt);
        thumb.alt = '';
        thumb.style.cssText = 'display:block;object-fit:contain;width:100%;height:44px;background:white;border-radius:5px';
        tab.prepend(thumb);
        return tab;
    });
    const head = document.createElement('div');
    const label = document.createElement('strong');
    if (!range) label.setAttribute('aria-live','polite');
    head.style.cssText = 'display:flex;align-items:center;justify-content:space-between;margin-bottom:6px';
    head.append(label);
    root.insertBefore(head,panels[0]);
    panels.forEach(panel => panel.querySelector('strong').style.display = 'none');
    const areas=panels.map(panel=>panel.querySelector('.fv-window'));
    const images=areas.map(area=>area.querySelector('img'));
    const visited=new Set();
    let frame=null;
    function sizePane() {
        root.style.setProperty('--fv-tools',(bar.offsetHeight+head.offsetHeight)+'px');
        if (frame) {
            const css=getComputedStyle(frame);
            const room=frame.clientHeight-(parseFloat(css.scrollPaddingTop)||0)-(parseFloat(css.scrollPaddingBottom)||0);
            root.style.setProperty('--fv-space',room+'px');
        }
    }
    const resize=window.ResizeObserver && new ResizeObserver(sizePane);
    let previous=null;
    /* Only transfer a close-up between matching frames. A different aspect
       ratio may show a different subject and keeps its own position. */
    function align() {
        const img=images[current], area=areas[current];
        if (!zoom || !img.complete || !img.naturalWidth) return;
        if (previous && img.naturalWidth*previous.h===img.naturalHeight*previous.w) {
            area.scrollLeft=previous.x;
            area.scrollTop=previous.y;
        } else if (!visited.has(area)) {
            area.scrollLeft=(area.scrollWidth-area.clientWidth)/2;
            area.scrollTop=(area.scrollHeight-area.clientHeight)/2;
        }
        visited.add(area);
        previous=null;
    }
    function reveal() {
        areas[current].scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});
    }
    function setZoom(on) {
        zoom=on;
        previous=null;
        visited.clear();
        refresh();
        if (zoom) {
            /* A teacher trial can live in a scrolling dialog with a sticky
               heading. Only use the actual room below that heading. */
            frame=root.closest('dialog');
            sizePane();
            resize?.observe(bar);
            resize?.observe(head);
            if (frame) resize?.observe(frame);
            align();
            reveal();
        } else {
            resize?.disconnect();
            frame=null;
            root.style.removeProperty('--fv-space');
            root.style.removeProperty('--fv-tools');
            areas[current].scrollTop=areas[current].scrollLeft=0;
        }
    }
    const enlarge = button(head, 'Zoom in', () => setZoom(!zoom));
    areas.forEach((area,i)=>{
        images[i].addEventListener('load',()=>{if (i===current) align();});
        area.addEventListener('keydown',event=>{
            if (!zoom || event.key!=='Escape' || event.defaultPrevented || event.ctrlKey ||
                event.altKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            event.stopPropagation();
            setZoom(false);
            enlarge.focus();
        });
    });
    const choose = button(footer, 'Choose', () => write(String(current+1)));
    const clear = button(footer, 'Clear answer', () => write(''));
    head.className = 'fv-head';
    choose.style.flex = '1';
    [clear,enlarge].forEach(b => {b.style.background = '#fff'; b.style.color = '#124f44';});
    function report() {
        const value = box.value.trim();
        const valid = value.length === 1 && '12345678'.slice(0,panels.length).includes(value);
        const locked = isLocked();
        choose.disabled = locked || value === String(current+1);
        choose.textContent = (value === String(current+1) ? 'Chosen' : 'Choose') + ' figure ' + (current+1);
        choose.style.background = '#124f44';
        choose.style.color = '#fff';
        clear.disabled = locked || !value;
        const message = valid ? 'Your answer is figure ' + value + '.' :
            value ? 'Enter a single figure number from 1 to ' + panels.length + '.' : 'No figure chosen yet.';
        if (live.textContent !== message) live.textContent = message;
        return valid ? Number(value)-1 : -1;
    }
    function refresh() {
        panels.forEach((panel,i) => {
            panel.style.display = current === i ? 'block' : 'none';
            if (!range) {
                tabs[i].setAttribute('aria-pressed', String(current === i));
                tabs[i].style.background = current === i ? '#124f44' : '#fff';
                tabs[i].style.color = current === i ? '#fff' : '#124f44';
            }
            const img = images[i], area=areas[i];
            img.style.width = zoom ? 'max(150%,64rem)' : '100%';
            img.style.maxWidth = zoom ? 'none' : '100%';
            img.style.maxHeight = zoom ? 'none' : '50vh';
            area.tabIndex = zoom ? 0 : -1;
            if (zoom) {
                area.setAttribute('role','region');
                area.setAttribute('aria-label','Enlarged figure '+(i+1));
                area.setAttribute('aria-description','Scroll or use the arrow keys to pan. Escape fits the drawing to the page.');
            } else {
                for (const name of ['role','aria-label','aria-description']) area.removeAttribute(name);
            }
        });
        if (text.textContent!==images[current].alt) text.textContent=images[current].alt;
        label.textContent = 'Figure ' + (current+1) + ' of ' + panels.length;
        if (range) {
            range.value = String(current+1);
            range.setAttribute('aria-valuetext',label.textContent + '. ' + panels[current].querySelector('img').alt);
        }
        enlarge.textContent = zoom ? 'Fit to width' : 'Zoom in';
        report();
    }
    function show(i,byControl=false) {
        if (zoom && i!==current && images[current].naturalWidth) {
            const area=areas[current], img=images[current];
            previous={x:area.scrollLeft,y:area.scrollTop,w:img.naturalWidth,h:img.naturalHeight};
        }
        current = i;
        refresh();
        align();
        if (byControl && zoom) reveal();
    }
    function write(value) {
        if (isLocked() || box.value === value) return;
        box.value = value;
        box.dispatchEvent(new Event('input',{bubbles:true}));
        box.dispatchEvent(new Event('change',{bubbles:true}));
    }
    function sync() {
        const selected = report();
        if (selected >= 0) show(selected);
    }
    /* Read the rendered answer, including a newer autosaved clear. */
    show(Math.max(0, report()));
    box.addEventListener('input',sync);
    box.addEventListener('change',sync);
    if (globalThis.FigureLocks) globalThis.FigureLocks.watch(box,report);
    else new MutationObserver(report).observe(box,{attributes:true,attributeFilter:['disabled','readonly']});
    bar.addEventListener('keydown',e => {
        if (!tabs.includes(e.target)) return;
        const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
        if (!step) return;
        e.preventDefault();
        show((tabs.indexOf(e.target)+step+tabs.length)%tabs.length,true);
        tabs[current].focus();
    });
}
if (typeof window !== 'undefined') window.figureviewsStart = figureviewsStart;
