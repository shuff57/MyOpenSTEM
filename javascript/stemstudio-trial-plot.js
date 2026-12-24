import {mountPlot} from './stemstudio-plot-board.js?v=2';
// One native drawing document per trial. The assessment player owns global
// canvases, event listeners and qn0. Studio can show many qn0 previews at
// once. Never load question markup, control code or keys into the frame.
const tools={dot:1,line:5,lineseg:5.3,vector:5.4};
const names={dot:'point',line:'line',lineseg:'segment',vector:'vector'};
const side=450;

function load(doc,path) {
    return new Promise((resolve,reject)=>{
        const script=doc.createElement('script');
        script.src=new URL(path,import.meta.url).href;
        script.onload=resolve;
        script.onerror=reject;
        doc.head.append(script);
    });
}

// Plot-only subset of AMhelpers2's drawPacket. Keep the typed rows intact
// alongside the pixel positions, including fractions and close endpoints.
function packet(value) {
    return (value || ';;;;;;;;').split(';;').map((field,i)=>
        JSON.parse('['+(i===5?field:field.replace(/\(/g,'[').replace(/\)/g,']'))+']'));
}

export function mountTrialPlot(box,mode) {
    const host=box.parentElement;
    const accessible=!!host.querySelector(':scope > ul.a11ydraw');
    const selected=host.querySelector('.drawtools [data-drawaction="settool"].sel');
    if (!Object.hasOwn(tools,mode) || box.value || box.dataset.studioSketch ||
        (!accessible && (Number(selected?.dataset.val)!==tools[mode] ||
        !host.querySelector(':scope > .drawcanvas canvas[width="450"][height="450"]')))) return;
    const frame=document.createElement('iframe');
    frame.title=(box.getAttribute('aria-label') || 'Trial')+' · Plot a '+names[mode];
    frame.style.cssText='border:0;display:block;width:100%;max-width:450px;height:450px;margin-top:.5rem';
    const panels=[host.closest('#studio-live'),host.closest('#studio-outline')].filter(Boolean);
    const hint=document.createElement('p');
    hint.setAttribute('role','status');
    hint.textContent='Loading the plotting grid…';
    host.replaceChildren(hint,frame,box);

    let keyboard=accessible, ready=false, player, doc, native, list, fit, last=true;
    const invalid=()=>list?.querySelector('[aria-invalid=true]');
    const active=()=>ready && frame.isConnected && frame.contentDocument===doc;
    const pending=()=>!active() || !!invalid() || player.pendingPlot(0);
    function prepare() {
        // A keyboard activation can check the trial before the field blurs.
        if (active() && keyboard) {
            player.encodea11ydraw(0);
            update();
        }
    }
    function message() {
        if (!ready) return hint.textContent;
        if (!active()) return 'Refresh the preview to try this plot again.';
        return keyboard?'Check the coordinates before scoring this plot.':'Choose the second point or undo the first before checking your plot.';
    }
    function showGrid() {
        if (!active()) return;
        const canvas=doc.getElementById('canvas0');
        canvas.focus({preventScroll:true});
        fit();
        reveal(canvas);
    }
    function focus() {
        if (!active()) return;
        if (!keyboard) return showGrid();
        const field=invalid() || list.querySelector('input') || doc.querySelector('.a11ydrawadd');
        field.focus({preventScroll:true});
        fit();
        reveal(field);
        // After replacing inert coordinate rows, Firefox can put focus on
        // the iframe body at the end of the Reset click. Complete the handoff
        // only while focus is still there and this exact row is current.
        requestAnimationFrame(()=>{
            if (!active() || !keyboard || !field.isConnected || document.activeElement!==frame ||
                doc.activeElement!==doc.body) return;
            field.focus({preventScroll:true});
            fit();
            reveal(field);
        });
    }
    function update() {
        if (!active() || !box.isConnected) return;
        // An untouched coordinate row serializes to an empty keyboard
        // record on blur. Keep it equivalent to a fresh pointer response.
        const empty=keyboard ? ![...list.querySelectorAll('input')].some(f=>f.value.trim()) : /^;*$/.test(native.value);
        const next=empty?'':native.value;
        if (box.value!==next) {
            box.value=next;
            box.dispatchEvent(new Event('input',{bubbles:true}));
        }
        const incomplete=pending();
        if (incomplete!==last) {
            last=incomplete;
            box.dispatchEvent(new Event('studio-sketch:pending',{bubbles:true}));
        }
    }
    // An iframe may be taller than both live preview scroll containers.
    // Scroll the focused row or grid into view, never the whole frame.
    function reveal(node) {
        const r=node.getBoundingClientRect();
        for (const panel of [...panels,document.scrollingElement]) {
            const page=panel===document.scrollingElement;
            const top=page ? 0 : panel.getBoundingClientRect().top+panel.clientTop;
            const height=page ? window.innerHeight : panel.clientHeight;
            const y=frame.getBoundingClientRect().top+r.top-top;
            if (y<0 || y+r.height>height)
                panel.scrollTop+=y+(r.height-height)/2;
        }
    }
    async function open() {
        if (!frame.isConnected) return;
        doc=frame.contentDocument;
        const win=doc.defaultView;
        win.initstack=[];
        win.staticroot=new URL('../',import.meta.url).href.slice(0,-1);
        win._=s=>s;
        let seq=0;
        win.uniqid=id=>id+(++seq);
        doc.body.innerHTML='<main id="questionwrap0"><div id="qnwrap0"><div class="drawcanvas">'+
            '<canvas id="canvas0" tabindex="-1" width="450" height="450"></canvas></div>'+
            '<input type="hidden" id="qn0"><select hidden id="a11ydrawnew0"></select>'+
            '<ul id="a11ydraw0" class="a11ydraw" hidden></ul></div><div class="sr-only" role="status"></div></main>';
        const style=doc.createElement('style');
        style.textContent='html,body{margin:0;overflow:hidden}body{color:#253647;font:16px/1.4 system-ui;overflow-wrap:anywhere}'+
            'main{display:flow-root;padding:0 0 .3rem}.drawcanvas{width:450px;height:450px;position:relative}'+
            '#canvas0{position:absolute;inset:0;z-index:2;touch-action:none}'+
            '.noticetext{color:#ad2020}.sr-only{position:absolute;clip-path:inset(50%);width:1px;height:1px}';
        doc.head.append(style);
        win.setariastatus=s=>{doc.querySelector('main > [role=status]').textContent=s;};
        await Promise.all([load(doc,'./jquery.min.js'),load(doc,'./mathparser.js')]);
        if (!frame.isConnected) return;
        await load(doc,'./drawing.js?v=2026122006');
        if (!frame.isConnected) return;
        player=win.imathasDraw;
        if (!win.MathParser || !player?.refreshPlot || !player.pendingPlot || !player.encodea11ydraw) throw Error();
        native=doc.getElementById('qn0');
        list=doc.getElementById('a11ydraw0');
        const config=win.canvases[0]=[0,'',-10,10,-10,10,5,side,side,keyboard?0:tools[mode],0,0,'1:1',keyboard?'twopoint,'+mode:''];
        config.studioPlot=mode;
        player.initCanvases(0);
        const board=mountPlot(native,mode,keyboard,(tool,input)=>{
            keyboard=input;
            config[9]=input?0:tool;
            config[13]=input?'twopoint,'+mode:'';
            win.drawla[0]=packet(native.value);
            player.refreshPlot(0);
        });
        if (!board) throw Error();
        const view=doc.querySelector('.studio-plot-view'), main=doc.querySelector('main');
        let lastWidth, lastHeight;
        fit=()=>{
            // Only the native canvas scales. Keep controls, text and touch
            // targets full size at every width, including after rotation.
            const limits=panels.map(p=>parseFloat(getComputedStyle(p).maxHeight)-6).filter(h=>h>0);
            const max=Math.floor(Math.min(side,window.innerHeight-6,...limits))+'px';
            if (view.style.maxWidth!==max) view.style.maxWidth=max;
            const height=main.offsetHeight+'px';
            if (frame.style.height!==height) frame.style.height=height;
            if (win.scrollY) win.scrollTo(0,0);
            const resized=lastWidth!==frame.clientWidth || lastHeight!==window.innerHeight;
            lastWidth=frame.clientWidth;
            lastHeight=window.innerHeight;
            return resized;
        };
        let task;
        function schedule() {
            cancelAnimationFrame(task);
            task=requestAnimationFrame(()=>{
                if (!active()) return resize.disconnect();
                const resized=fit();
                const node=doc.activeElement;
                // A change in answer text alone must not scroll a button or
                // point away from a pointer that's about to activate it.
                if (resized && document.activeElement===frame && node?.matches('input,button:focus-visible,#canvas0'))
                    reveal(node);
            });
        }
        const resize=new ResizeObserver(schedule);
        doc.addEventListener('focusin',event=>{
            // New rows take focus before the frame grows. Finish that
            // layout with the activation, including in the nested live panel.
            if (keyboard && active() && event.target.matches('input')) {
                fit();
                reveal(event.target);
            }
        });
        doc.addEventListener('click',event=>{
            if (!active()) return;
            fit();
            if (!keyboard && panels.length && event.target.matches('.studio-plot-actions button:first-child') &&
                !player.pendingPlot(0)) showGrid();
        });
        for (const panel of panels) resize.observe(panel);
        resize.observe(frame);
        resize.observe(main);
        win.addEventListener('pagehide',()=>resize.disconnect(),{once:true});
        function start() {
            if (keyboard) {
                // A newly rendered preview must not take focus from the author.
                list.inert=true;
                player.adda11ydraw(0);
                list.inert=false;
            }
            fit();
            ready=true;
            hint.hidden=true;
            update();
        }
        win.jQuery(native).on('input',()=>{
            update();
            if (keyboard && active()) fit();
        });
        for (const event of ['mousedown','mouseup','touchstart','touchend','touchcancel','focusout','keydown','click']) {
            doc.addEventListener(event,()=>queueMicrotask(update));
        }
        box.addEventListener('stemstudio:trialreset',()=>{
            ready=false;
            player.reset();
            doc.querySelector('#qnwrap0 > .studio-plot-error')?.remove();
            board.reset();
            start();
        });
        start();
        if (panels.length) {
            // The prompt can leave just a few rows visible. Provide a
            // way to see every tick without swiping on the drawing.
            const show=document.createElement('button');
            show.type='button';
            show.textContent='Show full grid';
            show.addEventListener('click',showGrid);
            frame.before(show);
        }
    }
    // Renderer may still be assembling the detached preview card.
    requestAnimationFrame(()=>open().catch(()=>{
        ready=false;
        frame.remove();
        hint.hidden=false;
        hint.textContent='The plotting grid could not load. Refresh the preview before trying a score.';
        hint.className='studio-error';
    }));
    return {pending,message,focus,prepare};
}
