/* Shared book and assignment protractor. Only the host answer input is
   graded. Moving the measuring instrument is independent of that value. */
(function () {
    'use strict';
    if (globalThis.FigureAngle) return;
    const clamp=(v,lo,hi)=>Math.max(lo,Math.min(hi,v));
    const round=n=>Math.round(n*10000)/10000;
    const rad=Math.PI/180;
    const wrap=a=>((a%360)+360)%360;
    const themes={base:'#144b45',ray:'#195aa4',scale:'#28413e',accent:'#9c3c08'};
    function parse(raw,step=1) {
        const s=String(raw??'').trim();
        const digits=s.endsWith('°')?s.slice(0,-1).trimEnd():s;
        if (!digits || digits.length>3 || (digits.length>1 && digits[0]==='0') ||
            /[^0-9]/.test(digits)) return null;
        const n=Number(digits);
        return n<=180 && n%step===0?n:null;
    }
    function element(parent,tag,name,text) {
        const el=document.createElement(tag);
        if (name) el.className=name;
        if (tag==='button') el.type='button';
        if (text) el.textContent=text;
        parent.appendChild(el);
        return el;
    }
    function styles() {
        if (document.getElementById('figureangle-styles')) return;
        const sheet=element(document.head,'style');
        sheet.id='figureangle-styles';
        sheet.textContent=[
            '.fangle-instrument { box-sizing:border-box; max-width:760px; min-width:0; border:1px solid #b5cfc5;',
            '  border-radius:14px; overflow:hidden; background:white; color:#143c39; font:15px/1.45 system-ui,sans-serif; text-align:left }',
            '.fangle-instrument * { box-sizing:border-box }',
            '.fangle-instrument .fangle-viewport { position:relative; overflow:auto; max-height:74vh; background:#f5f9f6; overscroll-behavior:contain }',
            '.fangle-instrument .fangle-board { position:relative; isolation:isolate; min-width:100%; background:white; overflow:hidden;',
            '  user-select:none; -webkit-user-select:none; height:240px; touch-action:pan-y pinch-zoom; line-height:1 }',
            '.fangle-instrument .fangle-board.fangle-image { touch-action:pan-x pan-y pinch-zoom }',
            '.fangle-instrument .fangle-board img,.fangle-instrument canvas { position:absolute; inset:0; left:0; width:100%; height:100%;',
            '  max-width:none; max-height:none; margin:0; border:0; border-radius:0; padding:0; display:block; object-fit:contain; pointer-events:none }',
            '.fangle-instrument canvas { z-index:1 }',
            '.fangle-instrument button,.fangle-instrument .fangle-note { font:600 14px/1.28 system-ui,sans-serif; min-height:44px;',
            '  color:#154c44; background:white; border-radius:9px; border:1px solid #bcd1ca; padding:8px 10px; margin:0; cursor:pointer }',
            '.fangle-instrument button:hover:enabled { border-color:#164f49; background:#eff7f2 }',
            '.fangle-instrument button:focus-visible { outline:3px solid #a5470e; outline-offset:1px }',
            '.fangle-instrument button:disabled { opacity:.55; cursor:default }',
            '.fangle-instrument [hidden] { display:none!important }',
            '.fangle-instrument .fangle-toolbar,.fangle-instrument .fangle-select { display:flex; gap:5px; flex-wrap:wrap; align-items:center; padding:6px; border-top:1px solid #d4e1db }',
            '.fangle-instrument .fangle-select { background:#f0f6f3 }',
            '.fangle-instrument .fangle-select button { flex:1 1 0; min-width:65px }',
            '.fangle-instrument .fangle-select button[aria-pressed=true],.fangle-instrument .fangle-transfer:enabled { color:white; border-color:#135d52; background:#135d52 }',
            '.fangle-instrument .fangle-hint,.fangle-instrument .fangle-status { font:14px/1.45 system-ui,sans-serif; margin:0; padding:6px 11px; overflow-wrap:anywhere }',
            '.fangle-instrument .fangle-status { background:#eaf2ee }',
            '.fangle-instrument .fangle-status:empty { display:none }',
            '.fangle-instrument .fangle-problem { color:#7b290d; background:#fff0df }',
            '.fangle-instrument .fangle-nudge { font-size:19px; padding:6px; min-width:44px }',
            '.fangle-instrument .fangle-board button.fangle-handle { border:none; background:transparent; width:44px; height:44px;',
            '  min-width:44px; min-height:44px; padding:0; position:absolute; transform:translate(-50%,-50%); cursor:grab;',
            '  border-radius:50%; touch-action:none; z-index:2; margin:0; display:grid; place-items:center }',
            '.fangle-instrument .fangle-board button.fangle-handle:active { cursor:grabbing }',
            '.fangle-instrument .fangle-handle:before { content:""; display:block; width:15px; height:15px; border-radius:50%;',
            '  box-shadow:0 0 0 1.5px #134e47,0 2px 7px #002e2426; border:2px solid white; background:#165c53 }',
            '.fangle-instrument .fangle-handle.fangle-ray:before { background:#185bab; box-shadow:0 0 0 1.5px #185bab,0 2px 7px #05267b2b }',
            '.fangle-instrument .fangle-handle.fangle-base:before { border-radius:3px }',
            '.fangle-instrument .fangle-handle.fangle-center:before { border:2px solid #a3460b; background:transparent; box-shadow:0 0 0 2px white }',
            '.fangle-instrument .fangle-handle.fangle-current { z-index:3 }',
            '.fangle-instrument .fangle-handle.fangle-current:before { outline:2px solid white; outline-offset:1px }',
            '.fangle-instrument .fangle-handle.fangle-current:focus-visible { outline-offset:-3px }',
            '.fangle-instrument .fangle-board button.fangle-handle:disabled { opacity:1; cursor:default }',
            '.fangle-instrument .fangle-adjust { display:flex; flex-wrap:wrap; gap:4px; align-items:center }',
            '.fangle-instrument .fangle-adjust .fangle-nudge { flex:1 0 44px }',
            '.fangle-instrument .fangle-spacer { flex:1 1 auto }',
            '@media print { .fangle-instrument { break-inside:avoid } .fangle-instrument .fangle-viewport { max-height:none; overflow:visible }',
            '  .fangle-instrument .fangle-toolbar,.fangle-instrument .fangle-select,.fangle-instrument .fangle-hint,.fangle-instrument .fangle-handle {display:none!important} }'
        ].join('\n');
    }
    function mount(host,config,box) {
        const spec=config.angle, measuring=spec.mode==='measure';
        const step=spec.step, left=spec.side==='left';
        const snap=x=>clamp(Math.round(x/step)*step,0,180);
        const blank=config.saved??'';
        const read=()=>box?box.value:String(blank);
        const locked=()=>!box || (globalThis.FigureLocks?.locked(box) ?? (box.matches(':disabled') || box.readOnly));
        const initial={x:0.5,y:0.55,turn:left?180:0,reverse:left,radius:0.39,value:spec.start};
        const mode=measuring?'center':'ray';
        let view={...initial},tool=mode,history=[],future=[],drag=null;
        let zoom=false,writing=false,ready=!measuring,failed=false,disposed=false,transferBefore=null;
        let width=0,height=0,frame=0,geometry=null;
        const fallback=document.createDocumentFragment();
        fallback.append(...host.childNodes);
        styles();
        const root=element(host,'div','fangle-instrument');
        const viewport=element(root,'div','fangle-viewport');
        const board=element(viewport,'div','fangle-board'+(measuring?' fangle-image':''));
        const img=measuring?element(board,'img'):null;
        const canvas=element(board,'canvas');
        canvas.setAttribute('role','img');
        canvas.setAttribute('aria-label',measuring?'Transparent protractor over the worksheet image':
            'Protractor with zero on the '+spec.side+'. Move the blue ray or enter a number in degrees.');
        const ctx=canvas.getContext('2d');
        const handles={},selectors={};
        const hint=element(root,'p','fangle-hint');
        const group=measuring?element(root,'div','fangle-select'):null;
        if (group) {
            group.setAttribute('role','group');
            group.setAttribute('aria-label','Choose what to move');
        }
        const labels={center:'Center',base:'Baseline',ray:'Ray'};
        for (const name of (measuring?['center','base','ray']:['ray'])) {
            const handle=element(board,'button','fangle-handle fangle-'+name);
            handle.setAttribute('aria-label',name==='center'?'Move protractor center':name==='base'?'Rotate baseline':'Move blue ray');
            handle.setAttribute('aria-keyshortcuts','ArrowLeft ArrowRight ArrowUp ArrowDown'+(name==='ray'?' Home End':''));
            handle.onfocus=()=>choose(name);
            handle.onkeydown=e=>keyboard(e,name);
            handle.onpointerdown=e=>down(e,name);
            handle.onclick=e=>{
                if (e.detail===0 && !measuring && !locked()) commitDraw(view.value);
            };
            handles[name]=handle;
            if (group) {
                const button=element(group,'button','',labels[name]);
                button.onclick=()=>choose(name);
                selectors[name]=button;
            }
        }
        const tools=element(root,'div','fangle-toolbar');
        const arrows=element(tools,'div','fangle-adjust');
        const action=(at,text,aria,fn,cls)=>{
            const b=element(at,'button',cls,text);
            if (aria) {
                b.title=aria;
                b.setAttribute('aria-label',aria);
            }
            b.onclick=fn;
            return b;
        };
        const moves=[];
        for (const [key,text] of [['ArrowLeft','←'],['ArrowUp','↑'],['ArrowDown','↓'],['ArrowRight','→']]) {
            const b=action(arrows,text,null,()=>nudge(tool,key,1),'fangle-nudge');
            moves.push({b,key,text});
        }
        if (measuring) {
            action(tools,'Flip scale','Flip the scale across the baseline',()=>move(v=>{v.reverse=!v.reverse;}));
            action(tools,'Smaller','Make protractor smaller',()=>resize(-0.05));
            action(tools,'Larger','Make protractor larger',()=>resize(0.05));
        }
        const magnify=action(tools,'Zoom in',null,()=>changeZoom(!zoom));
        const undo=action(tools,'Undo',null,()=>travel(history,future));
        const redo=action(tools,'Redo',null,()=>travel(future,history));
        const reset=action(tools,measuring?'Reset tool':'Start over',null,()=>{
            if (measuring) move(v=>Object.assign(v,initial));
            else if (!locked()) commitDraw(null);
            changeZoom(false);
            choose(mode);
        });
        const transfer=measuring && spec.readout ?
            action(tools,'Use measurement',null,()=>{
                if (!ready || locked() || read()===String(view.value)) return;
                transferBefore=read();
                write(String(view.value));
            },'fangle-transfer') : null;
        const undoTransfer=transfer ? action(tools,'Undo answer',null,()=>{
            if (transferBefore===null || locked()) return;
            const previous=transferBefore;
            transferBefore=null;
            write(previous);
            transfer.focus({preventScroll:true});
        }) : null;
        const status=element(root,'p','fangle-status');
        status.setAttribute('role','status');
        function choose(next) {
            tool=next;
            for (const [name,el] of Object.entries(handles)) {
                el.classList.toggle('fangle-current',name===tool);
                if (selectors[name]) selectors[name].setAttribute('aria-pressed',String(name===tool));
            }
            const position=tool==='center';
            for (const {b,key,text} of moves) {
                const up=key==='ArrowUp' || key==='ArrowRight';
                const direction=key.slice(5).toLowerCase();
                b.hidden=!position && (key==='ArrowUp' || key==='ArrowDown');
                b.textContent=position?text:up?'+':'−';
                b.title=position?'Move center '+direction:
                    (tool==='base'?'Turn baseline ':'Move ray ')+(up?'up':'down')+' by '+step+'°';
                b.setAttribute('aria-label',b.title);
            }
            hint.textContent=measuring?
                (position?'Place the center on the vertex. Tap the image, drag the ring or use the arrows.':
                    tool==='base'?'Drag the green square to align the baseline with the first arm. Flip the scale if the arch is on the wrong side.':
                    'Move the blue dot over the second arm. Read from the green zero.') :
                'Measure from zero on the '+spec.side+'. Drag the blue ray, tap the scale or use the arrow keys. Shift takes larger steps.';
            drawSoon();
        }

        /* Same reference arm, inner and outer scales, and five-degree
           graduations as the verSHion protractor. Work in display pixels
           so measurements never depend on a worksheet's aspect ratio. */
        function drawSoon() {
            if (!frame && !disposed) frame=requestAnimationFrame(draw);
        }
        function draw() {
            if (frame) cancelAnimationFrame(frame);
            frame=0;
            if (!ctx || disposed || failed) return;
            const w=board.clientWidth;
            if (w<48) return;
            const aspect=img && img.naturalWidth?img.naturalHeight/img.naturalWidth:0.75;
            const wanted=measuring?Math.max(260,Math.min(1.7*w,aspect*w)):w*0.5+34;
            const h=Math.round(wanted);
            if (width!==w || height!==h) {
                width=w;
                height=h;
                board.style.height=h+'px';
            }
            const ratio=Math.min(3,window.devicePixelRatio || 1,Math.sqrt(4000000/(w*h)));
            if (canvas.width!==Math.round(w*ratio)) canvas.width=Math.round(w*ratio);
            if (canvas.height!==Math.round(h*ratio)) canvas.height=Math.round(h*ratio);
            ctx.setTransform(canvas.width/w,0,0,canvas.height/h,0,0);
            ctx.clearRect(0,0,w,h);
            if (!ready) return;
            /* The image uses contain. Store the vertex as a fraction of
               its actual ink rectangle, independent of letterboxing. */
            const iw=Math.min(w,h/aspect), ih=iw*aspect;
            const ox=measuring?(w-iw)/2+view.x*iw:w/2, oy=measuring?(h-ih)/2+view.y*ih:h-31;
            const radius=measuring?Math.min(w,h*1.32)*view.radius:Math.max(24,w/2-32);
            const sign=view.reverse?-1:1;
            const polar=(angle,r)=>[ox+r*Math.cos(rad*angle),oy-r*Math.sin(rad*angle)];
            const spot=(deg,r)=>polar(view.turn+sign*deg,r);
            const angle=view.turn+sign*view.value;
            const pt=spot(view.value,radius+9), axis=spot(0,Math.max(30,radius*0.51));
            geometry={ox,oy,radius,iw,ih};
            const line=(x,y,color,size,dash=[])=>{
                ctx.beginPath();
                ctx.moveTo(...x);
                ctx.lineTo(...y);
                ctx.lineWidth=size;
                ctx.strokeStyle=color;
                ctx.setLineDash(dash);
                ctx.stroke();
                ctx.setLineDash([]);
            };
            const arc=(r,start,sweep)=>{
                ctx.beginPath();
                ctx.arc(ox,oy,r,-start*rad,-(start+sweep)*rad,sweep>0);
            };
            function text(str,p,size,color,bg='white') {
                ctx.font='600 '+size+'px system-ui, sans-serif';
                ctx.textAlign='center';
                ctx.textBaseline='middle';
                ctx.strokeStyle=bg;
                ctx.lineWidth=3;
                ctx.strokeText(str,...p);
                ctx.fillStyle=color;
                ctx.fillText(str,...p);
            }
            ctx.lineCap='round';
            arc(radius,view.turn,sign*180);
            ctx.closePath();
            ctx.fillStyle=measuring?'rgba(219,242,237,.20)':'#edf6f3';
            ctx.fill();
            ctx.strokeStyle=themes.base;
            ctx.lineWidth=1.4;
            ctx.stroke();
            const center=[ox,oy];
            const answered=parse(read(),step)!==null;
            const pending=!measuring && !answered && !drag;
            const zero=spot(0,radius+8);
            line(spot(180,radius),center,themes.base,1.2);
            line(center,zero,themes.base,3.5);
            const rayEnd=polar(angle,radius+8);
            const pattern=pending || (measuring && view.value===0)?[6,5]:[];
            line(center,rayEnd,'#ffffffcf',5,pattern);
            line(center,rayEnd,themes.ray,2.6,pattern);
            if (view.value>0) {
                arc(radius*0.26,view.turn,sign*view.value);
                ctx.lineWidth=2.2;
                ctx.strokeStyle=themes.accent;
                ctx.stroke();
            }
            const font=clamp(radius*0.071,10,16);
            const major=clamp(radius*0.084,8,18);
            if (step===1 && radius>=125) {
                for (let deg=1;deg<180;deg++) if (deg%5)
                    line(spot(deg,radius-major*0.21),spot(deg,radius),themes.scale,0.8);
            }
            for (let deg=0;deg<=180;deg+=5) {
                const tick=deg%30===0?major:deg%10===0?major*0.63:major*0.39;
                line(spot(deg,radius-tick),spot(deg,radius),themes.scale,deg%30===0?1.7:1);
                if (deg%30 || spec.scale==='ticks' && deg!==0) continue;
                const label=radius-major-font*0.9;
                const end=deg===0 || deg===180;
                const offset=end?(deg===0?1:-1)*Math.min(9,Math.atan2(font*0.85,Math.max(1,label))/rad):0;
                text(String(deg),spot(deg+offset,label),font,themes.base);
                if (spec.scale==='double' && label>font*3.8) {
                    text(String(180-deg),spot(deg+offset*1.32,label-font*1.7),font-0.5,'#755325');
                }
            }
            if (spec.readout && (!pending || measuring)) {
                const label=spot(view.value/2,radius*0.36);
                text(view.value+'°',[clamp(label[0],26,w-26),clamp(label[1]-5,11,h-11)],14,themes.accent);
            }
            if (measuring) {
                line([ox-9,oy],[ox+9,oy],themes.accent,1.4);
                line([ox,oy-9],[ox,oy+9],themes.accent,1.4);
            } else {
                ctx.beginPath();
                ctx.arc(ox,oy,4,0,2*Math.PI);
                ctx.fillStyle=themes.base;
                ctx.fill();
            }
            for (const [part,node] of Object.entries(handles)) {
                const [x,y]=part==='base'?axis:part==='ray'?pt:center;
                node.hidden=x<0 || x>w || y<0 || y>h;
                node.style.left=clamp(x,16,w-16)+'px';
                node.style.top=clamp(y,16,h-16)+'px';
            }
        }
        function update() {
            const readonly=locked(), value=read(), problem=!!value.trim() && parse(value,step)===null;
            const editable=measuring || !readonly;
            for (const [name,node] of Object.entries(handles)) {
                node.disabled=!ready || !editable;
                if (!ready) node.hidden=true;
                if (name==='ray') node.setAttribute('aria-description',
                    (measuring && !spec.readout?'':view.value+' degrees. ')+'Arrow keys adjust the ray. Shift takes larger steps.');
            }
            for (const b of [...tools.querySelectorAll('button'),...Object.values(selectors)]) b.disabled=!ready;
            if (ready) {
                undo.disabled=!editable || !history.length;
                redo.disabled=!editable || !future.length;
                reset.disabled=!editable;
                if (transfer) {
                    transfer.disabled=readonly;
                    undoTransfer.hidden=transferBefore===null || readonly;
                }
                for (const {b} of moves) b.disabled=!editable;
            }
            const message=!ctx?'Use the answer field to enter a whole number of degrees.':
                failed?'The worksheet image could not load. Check the original or ask your teacher for a copy.':
                !ready?'Loading worksheet…':
                problem?'Enter a whole number from 0 to 180'+(step===5?' in steps of 5':'')+'.':
                readonly?'Answer locked.'+(measuring?' You can still use the protractor.':''):
                measuring?(spec.readout?(read()===String(view.value)?'Entered '+view.value+'°. Moving the tool leaves your answer unchanged.':
                    'Measured '+view.value+'°. Choose Use measurement to enter it.'):
                    'Move the tool without answering. Type your reading in degrees.') :
                !value.trim()?'No answer entered yet. The dashed ray shows the starting position.':'';
            if (status.textContent!==message) status.textContent=message;
            status.classList.toggle('fangle-problem',failed || problem);
            drawSoon();
        }
        function write(value) {
            if (locked() || disposed || value===box.value) return;
            writing=true;
            try {
                box.value=value;
                box.dispatchEvent(new Event('input',{bubbles:true}));
                box.dispatchEvent(new Event('change',{bubbles:true}));
            } finally {
                writing=false;
            }
            update();
        }
        function snapshot() {
            return {view:{...view},answer:read()};
        }
        function remember(previous) {
            history.push(previous);
            if (history.length>40) history.shift();
            future=[];
        }
        function travel(stack,other) {
            if (!stack.length || drag || (!measuring && locked())) return;
            other.push(snapshot());
            const state=stack.pop();
            view={...state.view};
            if (!measuring) write(state.answer);
            update();
        }
        function commitDraw(value,previous=snapshot()) {
            if (locked() || disposed || measuring) return;
            const text=value===null?'':String(value);
            if (previous.answer!==text) remember(previous);
            view.value=value??spec.start;
            write(text);
            update();
        }
        function move(fn) {
            if (drag || !ready || (!measuring && locked())) return;
            const before=snapshot();
            fn(view);
            if (!measuring) commitDraw(view.value,before);
            else {
                if (Object.keys(view).some(k=>before.view[k]!==view[k])) remember(before);
                update();
            }
        }
        function resize(d) {
            move(v=>{ v.radius=round(clamp(v.radius+d,0.18,0.72)); });
        }
        function changeZoom(value) {
            zoom=value;
            board.style.width=value?'190%':'100%';
            magnify.textContent=value?'Fit view':'Zoom in';
            draw();
            if (value) {
                viewport.scrollLeft=(geometry?.ox??width/2)-viewport.clientWidth/2;
                viewport.scrollTop=(measuring?geometry?.oy??height/2:height/2)-viewport.clientHeight/2;
            }
        }

        function nudge(part,key,multiplier) {
            const up=key==='ArrowUp' || key==='ArrowRight', delta=(up?1:-1)*multiplier;
            move(v=>{
                if (part==='center') {
                    if (!geometry) return;
                    if (key==='ArrowLeft' || key==='ArrowRight') v.x=clamp(v.x+delta/geometry.iw,0,1);
                    else v.y=clamp(v.y-delta/geometry.ih,0,1);
                } else if (part==='base') v.turn=wrap(v.turn+delta);
                else v.value=snap(v.value+delta*step);
            });
        }
        function keyboard(e,name) {
            if (e.ctrlKey || e.metaKey || e.altKey) return;
            if (e.key==='Escape' && drag) cancel();
            else if (e.key.startsWith('Arrow')) nudge(name,e.key,e.shiftKey?5:1);
            else if (name==='ray' && (e.key==='Home' || e.key==='End')) move(v=>{v.value=e.key==='Home'?0:180;});
            else if (e.key==='Enter' || e.key===' ') {
                if (!measuring && !e.repeat) commitDraw(view.value);
            } else return;
            e.preventDefault();
            e.stopPropagation();
        }
        function local(e) {
            const bounds=board.getBoundingClientRect();
            return [(e.clientX-bounds.left)*width/bounds.width,(e.clientY-bounds.top)*height/bounds.height];
        }
        function down(e,part) {
            if (e.button!==0 || !e.isPrimary || !ready || (!measuring && locked()) || !geometry || drag) return;
            e.stopPropagation();
            const [x,y]=local(e);
            const {ox,oy,radius}=geometry;
            const distance=Math.hypot(x-ox,y-oy);
            if (!measuring && !part && (distance<10 || y>oy+10 || distance>radius+26)) return;
            choose(part || tool);
            const el=part?handles[part]:board;
            el.setPointerCapture(e.pointerId);
            /* The dot sits 9px outside the arc. Its larger touch target
               can cover several printed ticks. A tap inside the scale
               should choose that angle even when the handle got the hit. */
            const tick=!measuring && part==='ray' && distance<=radius+1 && y<=oy+10;
            drag={id:e.pointerId,start:[x,y],before:snapshot(),el,handle:!!part,tick};
            document.addEventListener('keydown',cancelKey,true);
        }
        function dragTo(e) {
            if (!drag || drag.id!==e.pointerId || (!measuring && locked()) || !geometry) return;
            const [x,y]=local(e);
            const {ox,oy,iw,ih}=geometry;
            if (tool==='center') {
                const [a,b]=drag.start;
                const v=drag.before.view;
                view.x=clamp((drag.handle?v.x*iw+x-a:x-(width-iw)/2)/iw,0,1);
                view.y=clamp((drag.handle?v.y*ih+y-b:y-(height-ih)/2)/ih,0,1);
            } else if (Math.hypot(x-ox,y-oy)>8) {
                const direction=wrap(Math.atan2(oy-y,x-ox)/rad);
                if (tool==='base') view.turn=wrap(Math.round(direction));
                else {
                    const offset=wrap((direction-view.turn)*(view.reverse?-1:1));
                    view.value=snap(offset>270?0:Math.min(180,offset));
                }
            }
            drawSoon();
        }
        function cancelKey(e) {
            if (e.key!=='Escape' || !drag) return;
            e.preventDefault();
            e.stopPropagation();
            cancel();
        }
        function cancel() {
            if (!drag) return;
            view={...drag.before.view};
            const previous=drag;
            drag=null;
            document.removeEventListener('keydown',cancelKey,true);
            if (previous.el.hasPointerCapture(previous.id)) previous.el.releasePointerCapture(previous.id);
            update();
        }
        board.onpointerdown=e=>down(e);
        board.onpointermove=e=>{
            if (!drag || drag.id!==e.pointerId) return;
            const [x,y]=local(e);
            if (!drag.moved && Math.hypot(x-drag.start[0],y-drag.start[1])<3) return;
            drag.moved=true;
            dragTo(e);
        };
        board.onpointerup=e=>{
            if (!drag || drag.id!==e.pointerId) return;
            if (!measuring && locked()) return cancel();
            if (drag.moved || !drag.handle || drag.tick) dragTo(e);
            const before=drag.before;
            drag=null;
            document.removeEventListener('keydown',cancelKey,true);
            if (!measuring) commitDraw(view.value,before);
            else {
                if (Object.keys(view).some(k=>before.view[k]!==view[k])) remember(before);
                update();
            }
        };
        board.onpointercancel=board.onlostpointercapture=e=>{if (drag?.id===e.pointerId) cancel();};
        function sync() {
            if (writing || disposed) return;
            transferBefore=null;
            if (!measuring) {
                cancel();
                view.value=parse(read(),step)??spec.start;
                history=[];
                future=[];
            }
            update();
        }
        if (img) {
            img.alt=config.image.alt;
            img.draggable=false;
            img.onload=()=>{ready=true; failed=false; update();};
            img.onerror=()=>{failed=true;ready=false;update();};
            img.src=config.image.src;
        }
        if (box) {
            box.addEventListener('input',sync);
            box.addEventListener('change',sync);
        }
        const lockChange=()=>{
            if (locked()) cancel();
            update();
        };
        const stopWatching=globalThis.FigureLocks?.watch(box,lockChange);
        const lockWatcher=box && !stopWatching ? new MutationObserver(lockChange) : null;
        lockWatcher?.observe(box,{attributes:true,attributeFilter:['disabled','readonly']});
        const sizeWatcher=new ResizeObserver(drawSoon);
        sizeWatcher.observe(board);
        choose(mode);
        sync();
        draw();
        return {
            restore(value) {
                if (disposed) return;
                if (box) box.value=String(value??'');
                sync();
            },
            reset() {
                if (disposed) return;
                cancel();
                view={...initial};
                history=[];
                future=[];
                changeZoom(false);
                choose(mode);
                if (!locked()) write('');
                sync();
            },
            destroy() {
                if (disposed) return;
                cancel();
                disposed=true;
                sizeWatcher.disconnect();
                stopWatching?.();
                lockWatcher?.disconnect();
                if (img) img.onload=img.onerror=null;
                if (box) {
                    box.removeEventListener('input',sync);
                    box.removeEventListener('change',sync);
                }
                cancelAnimationFrame(frame);
                if (root.parentNode===host) root.replaceWith(fallback);
                if (host.figureAnglePlayer===this) delete host.figureAnglePlayer;
            }
        };
    }
    function start(config) {
        const host=document.getElementById(config.id);
        if (!host) return;
        if (host.figureAnglePlayer) return host.figureAnglePlayer;
        const box=document.getElementById('qn'+config.qn);
        return host.figureAnglePlayer=mount(host,config,box);
    }
    globalThis.FigureAngle={mount,start,parse};
})();
