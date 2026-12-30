// Accessible controls for Studio's four fixed-grid drawing questions.
// Keep one native answer and one V2 scoring path for touch, mouse and typing.
const tools = {dot:1, line:5, lineseg:5.3, vector:5.4};
const boards = new WeakMap();

// Teachers and learners see the same fixed −10..10 grid. Drawing and
// scoring use native pixels, independently of display scale or density.
export function paintGrid(canvas) {
    const side=450;
    canvas.width=canvas.height=2*side;
    canvas.style.width=canvas.style.height=side+'px';
    const ctx=canvas.getContext('2d');
    ctx.scale(2,2);
    ctx.fillStyle='white';
    ctx.fillRect(0,0,side,side);
    ctx.font='600 18px system-ui';
    ctx.textAlign='center';
    for (let i=-10;i<=10;++i) {
        const p=225+22*i;
        ctx.beginPath();
        ctx.moveTo(p+.5,5); ctx.lineTo(p+.5,445);
        ctx.moveTo(5,p+.5); ctx.lineTo(445,p+.5);
        ctx.strokeStyle=i?'#c3d0d9':'#263a4b';
        ctx.stroke();
    }
    ctx.fillStyle='#263a4b';
    for (let i=-10;i<=10;i+=2) if (i) {
        ctx.fillText(i,Math.max(18,Math.min(437,225+22*i)),243);
        ctx.fillText(i,202,Math.max(16,Math.min(445,231-22*i)));
    }
    ctx.fillText('x',439,216);
    ctx.fillText('y',238,15);
}

function fitGrid(view, grid) {
    const win = view.ownerDocument.defaultView;
    const observer = new win.ResizeObserver(resize);
    function resize() {
        if (!view.isConnected) return observer.disconnect();
        const width = view.getBoundingClientRect().width;
        if (width) grid.style.transform = 'scale(' + width / grid.offsetWidth + ')';
    }
    grid.style.transformOrigin = 'top left';
    grid.style.margin = '0';
    observer.observe(view);
    resize();
}

// Human-readable coordinates reflect only the student's own marks.
function marks(raw, dot) {
    const fields = raw.split(';;');
    const data = fields[dot ? 1 : 3] || '';
    if (!data) return [];
    const points = data.slice(1, -1).split('),(').map(s=>s.split(',').map(Number));
    if (fields[5]) {
        try {
            const rows = JSON.parse('[' + fields[5] + ']').map(row=>row[1].trim()).filter(Boolean);
            if (rows.length === points.length) return rows;
        } catch { /* A saved response can predate keyboard support. */ }
    }
    const pair = (x,y)=>'(' + Math.round((x-225)*100/22)/100 + ', ' +
        Math.round((225-y)*100/22)/100 + ')';
    return points.map(p=>dot ? pair(p[0],p[1]) : pair(p[1],p[2]) + ', ' + pair(p[3],p[4]));
}

export function mountPlot(box, mode, keyboard, refresh) {
    // Each Studio trial owns its own document and a separate native qn0.
    const document = box.ownerDocument, window = document.defaultView, _ = window._;
    function node(tag, text, parent) {
        const el = document.createElement(tag);
        if (text) el.textContent = text;
        if (parent) parent.append(el);
        return el;
    }
    const qn = box.id.slice(2), root = document.getElementById('qnwrap'+qn);
    const grid = root?.querySelector('.drawcanvas');
    if (!root || !grid || !Object.hasOwn(tools, mode)) return;
    if (boards.has(box)) return boards.get(box)(keyboard,refresh);
    const blocked = ()=>box.readOnly || box.matches(':disabled') || !!box.closest('[data-readonly-question]');
    const dot = mode === 'dot', tool = tools[mode], draw = window.imathasDraw;
    const canvas = root.querySelector('canvas');
    const legacy = document.getElementById('drawtools'+qn);
    const editor = node('section');
    editor.className = 'studio-plot-board';
    editor.setAttribute('aria-label',_('Coordinate grid'));
    grid.before(editor);
    const view = node('div','',editor);
    view.className = 'studio-plot-view';
    view.style.cssText = 'width:100%;max-width:450px;aspect-ratio:1;overflow:hidden;position:relative;margin:0 auto';
    view.append(grid);
    const axes = node('canvas','',grid);
    axes.setAttribute('aria-hidden','true');
    axes.style.cssText = 'position:absolute;inset:0;pointer-events:none;z-index:1';
    paintGrid(axes);
    fitGrid(view,grid);
    const instructions = {
        dot:_('Tap or click a point. Drag it to move it.'),
        line:_('Choose two points on the line. Drag either one to adjust it.'),
        lineseg:_('Choose the two endpoints. Drag either one to adjust it.'),
        vector:_('Choose the tail first, then the arrow tip. Drag either end to adjust it.')
    };
    const help = node('p','',editor);
    help.id = 'plot-help-'+qn;
    // Keep all changing text below the grid. A hint wrapping between
    // pointer down and up otherwise turns a tap into a short vector.
    canvas.setAttribute('aria-describedby',help.id);
    canvas.setAttribute('aria-label',_('Both axes run from −10 to 10.'));
    const actions = node('div','',editor);
    actions.className = 'studio-plot-actions';
    const desc = node('p','',editor);
    desc.setAttribute('role','status');
    desc.id = 'plot-status-'+qn;
    desc.tabIndex = -1;
    const title = node('span',_('Your coordinates'),editor);
    title.tabIndex = -1;
    title.className = 'sr-only';
    let list = document.getElementById('a11ydraw'+qn);
    let selector = document.getElementById('a11ydrawnew'+qn);
    let add = root.querySelector('.a11ydrawadd');
    if (legacy) legacy.hidden = true;
    if (list) {
        // Keep the accessible editor's existing inputs and event bindings.
        const label = list.previousElementSibling;
        const empty = list.nextElementSibling;
        if (label?.tagName === 'P') label.hidden = true;
        if (empty?.classList.contains('empty-state')) empty.hidden = true;
        if (selector?.closest('label')) selector.closest('label').hidden = true;
    } else {
        list = node('ul');
        list.className = 'a11ydraw';
        list.id = 'a11ydraw'+qn;
        selector = node('select','',editor);
        selector.hidden = true;
        selector.id = 'a11ydrawnew'+qn;
    }
    editor.append(title,list);
    if (!add) {
        add = node('button');
        add.className = 'a11ydrawadd inited';
        add.type = 'button';
        add.dataset.qn = qn;
        add.addEventListener('click',()=>{if (!blocked()) draw.adda11ydraw(qn);});
    }
    add.textContent = {dot:_('Add point'),line:_('Add line'),lineseg:_('Add segment'),vector:_('Add vector')}[mode];
    editor.append(add);
    const style = node('style','',editor);
    style.textContent =
        '.studio-plot-board{width:100%;max-width:450px;min-width:0;font:normal 1rem/1.4 system-ui,sans-serif;margin:.55rem 0}' +
        '.studio-plot-board p{margin:.35em 0 .6em;overflow-wrap:anywhere;font-size:.92em}' +
        '.studio-plot-board .studio-plot-actions{display:flex;flex-wrap:wrap;gap:.35em;margin:.6em 0}' +
        '.studio-plot-board button,.studio-plot-board input{font:inherit;min-height:42px;box-sizing:border-box;max-width:100%;line-height:1.25}' +
        '.studio-plot-board button{background:#fff;color:#17496b;border:1px solid #a4bac9;border-radius:.45rem;padding:.45em .65em;cursor:pointer}' +
        '.studio-plot-board button:first-child,.studio-plot-board button[aria-pressed=true]{background:#164c70;color:#fff;border-color:#164c70}' +
        '.studio-plot-board button:not(:disabled):hover{box-shadow:inset 0 0 0 2px #6698ad}' +
        '.studio-plot-board button:disabled{opacity:.56;cursor:default}' +
        '.studio-plot-board :focus-visible{outline:3px solid #1676a6;outline-offset:3px}' +
        '.studio-plot-board .a11ydraw{margin:.4em 0 0;padding:0;list-style:none}' +
        '.studio-plot-board .a11ydrawrow{display:block;max-width:100%;padding:.7em 0;border-top:1px solid #ccdbe4}' +
        '.studio-plot-board .a11ydrawrow input{display:block;width:100%;padding:.45em .65em;margin:.3em 0;border:1px solid #7995a3;border-radius:.35em}' +
        '.studio-plot-board .a11ydrawrow [aria-invalid=true]{border:2px solid #ac3226}' +
        '.studio-plot-board .studio-plot-error{display:block;margin:.4em 0;overflow-wrap:anywhere}' +
        '.studio-plot-board [hidden]{display:none!important}' +
        '@media print{.studio-plot-board .studio-plot-actions,.studio-plot-board button{display:none!important}}';
    function button(text, run) {
        const b = node('button',text,actions);
        b.type = 'button';
        b.addEventListener('click',()=>{if (!blocked()) run();});
        return b;
    }
    const past = [], future = [];
    let value = box.value, editing = null, erasing = false, restoring = false;
    const pending = ()=>draw.pendingPlot(qn);
    function render() {
        const waiting = pending(), made = marks(box.value,dot);
        help.textContent = keyboard ? (dot ? _('Enter one point per row, like (2,3).') :
            _('Enter two points per row, like (1,2),(3,4).')) :
            erasing ? _('Choose a mark to erase it.') :
            waiting ? _('Choose the second point or undo the first.') : instructions[mode];
        toggle.textContent = keyboard ? _('Draw on grid') : _('Enter coordinates');
        const locked = blocked();
        help.hidden = locked;
        list.hidden = title.hidden = !keyboard;
        actions.hidden = locked;
        add.hidden = locked || !keyboard;
        add.disabled = toggle.disabled = erase.disabled = locked;
        canvas.style.pointerEvents = keyboard || locked ? 'none' : '';
        list.querySelectorAll('input,button').forEach(el=>{ el.disabled = locked; });
        erase.hidden = keyboard;
        erase.setAttribute('aria-pressed',String(erasing));
        undo.disabled = locked || !(past.length || waiting);
        redo.disabled = locked || !future.length || waiting;
        clear.disabled = locked || !(made.length || waiting || (keyboard && list.children.length));
        const message = made.length ? made.join(' · ') : keyboard ? '' : _('No marks yet.');
        if (desc.textContent !== message) desc.textContent = message;
        desc.hidden = !message;
    }
    function snapshot() {
        return {value,keyboard};
    }
    function changed() {
        if (restoring || blocked()) return;
        if (box.value !== value) {
            if (/^;*$/.test(value) && /^;*$/.test(box.value)) {
                value = box.value;
                render();
                return;
            }
            const field = keyboard ? list.querySelector('input:focus') : canvas;
            if (!field || field !== editing) {
                past.push(snapshot());
                if (past.length > 80) past.shift();
            }
            editing = field;
            value = box.value;
            future.length = 0;
        }
        render();
    }
    function show(asText, focus) {
        editing = null;
        erasing = false;
        keyboard = asText;
        list.inert = true;
        list.replaceChildren();
        refresh(tool,keyboard);
        list.inert = false;
        render();
        if (keyboard && focus) {
            if (!list.children.length) draw.adda11ydraw(qn);
            list.querySelector('input')?.focus();
        }
    }
    function put(state) {
        restoring = true;
        value = box.value = state.value;
        show(state.keyboard,false);
        restoring = false;
        window.jQuery(box).trigger('input').trigger('change');
    }
    function step(from, to) {
        if (pending()) return show(false,false);
        if (!from.length) return;
        to.push(snapshot());
        put(from.pop());
    }
    const toggle = button('',()=>{
        if (pending()) return draw.reportIncompleteSketch([qn]);
        if (keyboard) {
            draw.encodea11ydraw(qn);
            const invalid = list.querySelector('[aria-invalid=true]');
            if (invalid) { invalid.focus(); return; }
        }
        show(!keyboard,true);
    });
    const undo = button(_('Undo'),()=>step(past,future));
    const redo = button(_('Redo'),()=>step(future,past));
    const erase = button(_('Erase'),()=>{
        if (pending()) return draw.reportIncompleteSketch([qn]);
        erasing = !erasing;
        draw.setPlotTool(qn,erasing ? -1 : tool);
        render();
    });
    const clear = button(_('Clear all'),()=>{
        if (value && !/^;+$/.test(value)) past.push(snapshot());
        future.length = 0;
        put({value:'',keyboard});
    });
    list.addEventListener('focusout',()=>{ editing = null; });
    // One drag can emit dozens of input events. Undo should return to
    // the position before this gesture, not the last intermediate pixel.
    canvas.addEventListener('pointerdown',()=>{ editing = null; });
    const permission = new window.MutationObserver(render);
    permission.observe(box,{attributes:true,attributeFilter:['disabled','readonly']});
    for (let el=box.parentElement; el && el!==document.body; el=el.parentElement) {
        permission.observe(el,{attributes:true,attributeFilter:['data-readonly-question','disabled']});
        if (el.id === 'questionwrap'+qn) break;
    }
    add.addEventListener('click',render);
    window.jQuery(box).on('input.studioPlot',changed);
    function repaint() {
        queueMicrotask(render);
    }
    for (const event of ['mouseup','touchend','touchcancel','mousedown','touchstart']) {
        canvas.addEventListener(event,repaint);
    }
    function restore(start,callback) {
        refresh = callback;
        if (value !== box.value) {
            past.length = future.length = 0;
            value = box.value;
        }
        show(start || !!value.split(';;')[5],false);
    }
    boards.set(box,restore);
    if (!keyboard && value.split(';;')[5]) show(true,false);
    else render();
    // Reset response starts a new teacher attempt. Clear all stays
    // reversible during an attempt.
    return {reset() {
        past.length = future.length = 0;
        value = box.value = '';
        show(keyboard,false);
    }};
}
