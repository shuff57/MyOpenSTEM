// This file runs in both the teacher editor and the native assessment player.
// Only the starting geometry and measurement visibility belong in this widget.
(function () {
    'use strict';
    if (typeof window==='undefined' || window.FigureTriangle) return;
    function element(parent,tag,text,cls) {
        const node=document.createElement(tag);
        if (text) node.textContent=text;
        if (cls) node.className=cls;
        if (tag==='button') node.type='button';
        parent.appendChild(node);
        return node;
    }
    function styles() {
        if (document.getElementById('triangle-construction-styles')) return;
        const style=element(document.head,'style');
        style.id='triangle-construction-styles';
        style.textContent=[
            "        .ft-construction { max-width:670px; color:#143b37; background:white; border:1px solid #bbd0ca;",
            "            border-radius:12px; padding:12px; font:15px/1.45 system-ui,sans-serif; box-sizing:border-box }",
            "        .ft-construction * { box-sizing:border-box }",
            "        .ft-construction .ft-plane { position:relative; margin:30px; aspect-ratio:3/2;",
            "            background-image:linear-gradient(#e1ede8 1px,transparent 1px),linear-gradient(90deg,#e1ede8 1px,transparent 1px);",
            "            border:1px solid #d0deda }",
            "        .ft-plane svg { width:100%; height:100%; overflow:visible; display:block }",
            "        .ft-plane .ft-end { position:absolute; top:100%; padding:2px; transform:translateX(-50%); font-weight:bold }",
            "        .ft-plane button.ft-apex { position:absolute; z-index:1; padding:0; width:44px; height:44px;",
            "            min-height:44px; min-width:44px; margin:0; transform:translate(-50%,-50%); border-radius:50%;",
            "            background:#087362; color:white; border:2px solid white; font:bold 17px system-ui;",
            "            touch-action:none; cursor:grab; box-shadow:0 0 0 2px #087362 }",
            "        .ft-plane button.ft-apex:active { cursor:grabbing }",
            "        .ft-construction button:focus-visible,.ft-construction input:focus-visible { outline:3px solid #a04400; outline-offset:3px }",
            "        .ft-construction .ft-metrics { display:flex; gap:6px 18px; flex-wrap:wrap; padding:10px;",
            "            background:#eef6f3; border-radius:8px; margin:8px 0; font-variant-numeric:tabular-nums }",
            "        .ft-construction .ft-controls { display:flex; flex-wrap:wrap; gap:8px 16px }",
            "        .ft-construction .ft-controls label { display:flex; flex:1 1 190px; min-width:0; gap:4px;",
            "            flex-wrap:wrap; font:inherit; align-items:center; justify-content:space-between; margin:0 }",
            "        .ft-construction .ft-controls input { display:block; flex:1 0 100%; margin:0; padding:0; min-width:0;",
            "            width:100%; height:44px; accent-color:#087362; cursor:ew-resize }",
            "        .ft-construction .ft-controls strong { font-variant-numeric:tabular-nums }",
            "        .ft-construction .ft-help { color:#315450; font-size:14px; margin:0 }",
            "        .ft-actions { display:flex; flex-wrap:wrap; gap:8px; margin:10px 0 }",
            "        .ft-actions button,.ft-construction button.ft-snap { min-height:44px; padding:6px 12px; cursor:pointer;",
            "            border:1px solid #62847c; color:#143b37; background:white; border-radius:8px; font:15px system-ui,sans-serif }",
            "        .ft-actions button:disabled { opacity:.65; cursor:default }",
            "        .ft-construction button.ft-snap[aria-pressed=true] { color:white; background:#07594d }",
            "        .ft-construction .ft-options { display:flex; flex-wrap:wrap; gap:6px 12px; align-items:center; margin-bottom:6px }",
            "        @media print { .ft-actions,.ft-construction .ft-options,.ft-construction .ft-help,.ft-construction .ft-controls input { display:none } }"
        ].join('\n');
    }
    const round=value=>Math.round(value*100)/100;
    const measure=value=>Math.floor(value*100+.50000001)/100;
    function mount(host,config,onChange) {
        styles();
        const {base}=config;
        const root=element(host,'div','','ft-construction');
        const plane=element(root,'div','','ft-plane');
        const grid=base<=10 ? 1 : base<=20 ? 2 : base<=50 ? 5 : 10;
        plane.style.backgroundSize=100*grid/(3*base)+'% '+100*grid/(2*base)+'%';
        // Percentage positions use the available span minus one tile.
        plane.style.backgroundPosition=100*base/(3*base-grid)+'% 100%';
        const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
        svg.setAttribute('viewBox','0 0 300 200');
        svg.setAttribute('preserveAspectRatio','none');
        svg.setAttribute('aria-hidden','true');
        plane.appendChild(svg);
        function path(color,weight,fill) {
            const line=document.createElementNS(svg.namespaceURI,'path');
            line.setAttribute('stroke',color);
            line.setAttribute('stroke-width',weight);
            line.setAttribute('stroke-linejoin','round');
            line.setAttribute('fill',fill || 'none');
            line.setAttribute('vector-effect','non-scaling-stroke');
            svg.appendChild(line);
            return line;
        }
        const outline=path('#087362',2.5,'rgba(16,143,113,.13)');
        const altitude=path('#a04400',2);
        altitude.setAttribute('stroke-dasharray','4 4');
        path('#143b37',4).setAttribute('d','M100 200 H200');
        for (const [name,x] of [['A',1],['C',2]]) element(plane,'span',name,'ft-end').style.left=(100*x/3)+'%';
        const apex=element(plane,'button','B','ft-apex');
        apex.setAttribute('aria-label','Move point B');
        const results=element(root,'div','','ft-metrics');
        element(results,'span','Base AC '+base);
        const area=config.showMeasurements===false ? null : element(results,'strong');
        const perimeter=area && element(results,'span');
        const controls=element(root,'div','','ft-controls');
        const options=element(root,'div','','ft-options');
        const snap=element(options,'button','Snap to whole units','ft-snap');
        snap.setAttribute('aria-pressed','false');
        let whole=false;
        snap.onclick=()=>{
            whole=!whole;
            snap.setAttribute('aria-pressed',String(whole));
        };
        element(options,'span','Grid · '+grid+(grid===1?' unit':' units'),'ft-help');
        const help=element(root,'p','Drag B or use the arrows. Shift moves 1 unit. Alt moves 0.01. Measure from A.','ft-help');
        function slider(title,min,max) {
            const label=element(controls,'label',title);
            const value=element(label,'strong');
            const input=element(label,'input');
            Object.assign(input,{type:'range',min,max,step:0.01});
            input.setAttribute('aria-label',title);
            input.oninput=e=>{
                e.stopPropagation();
                if (whole) input.value=Math.round(input.valueAsNumber);
                commit(horizontal.input.valueAsNumber,vertical.input.valueAsNumber);
            };
            input.onchange=e=>e.stopPropagation();
            return {input,value};
        }
        const horizontal=slider('Horizontal position',-base,2*base);
        const vertical=slider('Height',0,2*base);
        const clamp=(n,min)=>Math.min(2*base,Math.max(min,round(n)));
        let current,drag=null;
        function paint(offset,height) {
            const x=100+100*offset/base, y=200-100*height/base;
            outline.setAttribute('d','M100 200 L'+x+' '+y+' L200 200 Z');
            altitude.setAttribute('d','M'+x+' '+y+' V200 H'+Math.min(200,Math.max(100,x)));
            apex.style.left=x/3+'%';
            apex.style.top=y/2+'%';
            horizontal.value.textContent=horizontal.input.value=String(offset);
            vertical.value.textContent=vertical.input.value=String(height);
            let description='B at '+offset+', '+height+'.';
            if (area) {
                area.textContent='Area '+measure(base*height/2);
                perimeter.textContent='Perimeter '+measure(base+Math.hypot(offset,height)+Math.hypot(base-offset,height));
                description+=' '+area.textContent+'. '+perimeter.textContent+'.';
            }
            apex.setAttribute('aria-description',description+' Arrow keys move point B.');
            help.title=description;
        }
        function set({offset,height}) {
            drag=null;
            current={offset:clamp(offset,-base),height:clamp(height,0)};
            paint(current.offset,current.height);
        }
        function commit(offset,height) {
            if (apex.disabled) return;
            set({offset,height});
            onChange({...current});
        }
        function keyboard(event) {
            if (event.ctrlKey || event.metaKey) return;
            const delta={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,1],ArrowDown:[0,-1]}[event.key];
            if (!delta) return;
            event.preventDefault();
            event.stopPropagation();
            const step=event.shiftKey ? 1 : event.altKey ? 0.01 : whole ? 1 : 0.1;
            const dir=delta[0]+delta[1];
            const dx=event.target===apex?delta[0]:event.target===horizontal.input?dir:0;
            const dy=event.target===apex?delta[1]:event.target===vertical.input?dir:0;
            function shift(value,direction) {
                if (!direction) return value;
                if (whole && !event.altKey) return direction>0?Math.floor(value)+1:Math.ceil(value)-1;
                return value+direction*step;
            }
            commit(shift(current.offset,dx),shift(current.height,dy));
        }
        apex.onkeydown=horizontal.input.onkeydown=vertical.input.onkeydown=keyboard;
        apex.onpointerdown=event=>{
            if (apex.disabled || !event.isPrimary || event.button!==0) return;
            apex.setPointerCapture(event.pointerId);
            drag={id:event.pointerId,x:event.clientX,y:event.clientY,box:plane.getBoundingClientRect()};
        };
        function position(event) {
            const dx=(event.clientX-drag.x)*base*3/drag.box.width;
            const dy=(drag.y-event.clientY)*base*2/drag.box.height;
            const moved=Math.hypot(event.clientX-drag.x,event.clientY-drag.y)>=2;
            if (!moved) return [current.offset,current.height];
            const x=current.offset+dx, y=current.height+dy;
            return [clamp(whole?Math.round(x):x,-base),clamp(whole?Math.round(y):y,0)];
        }
        apex.onpointermove=event=>{
            if (drag && event.pointerId===drag.id) paint(...position(event));
        };
        apex.onpointerup=event=>{
            if (!drag || event.pointerId!==drag.id) return;
            const [x,y]=position(event);
            if (x===current.offset && y===current.height) set(current);
            else commit(x,y);
        };
        apex.onpointercancel=apex.onlostpointercapture=event=>{
            if (drag && event.pointerId===drag.id) set(current);
        };
        set(config);
        return {set,destroy:()=>root.remove(),disabled(value) {
            if (value) set(current);
            snap.disabled=apex.disabled=horizontal.input.disabled=vertical.input.disabled=value;
        }};
    }
    function attach(root,input,geometry) {
        if (!root || !input || root.dataset.ready) return;
        root.dataset.ready='1';
        // The player can restore a newer draft (including an intentional
        // clear) after the server generated the saved-answer snapshot.
        input.style.maxWidth='100%';
        input.setAttribute('aria-label','Point B coordinates, offset then height');
        input.placeholder='offset, height';
        const locked=()=>globalThis.FigureLocks?.locked(input) ?? (input.matches(':disabled') || input.readOnly);
        const widget=mount(root,geometry,point=>write(point.offset+','+point.height));
        const instructions=root.querySelector(':scope > p');
        if (instructions) {
            const details=element(root,'details');
            element(details,'summary','How to enter coordinates');
            details.append(instructions);
        }
        const actions=element(root,'div','','ft-actions');
        const use=element(actions,'button','Use starting triangle');
        const clear=element(actions,'button','Clear answer');
        const status=element(root,'div');
        status.setAttribute('role','status');
        function update() {
            const text=input.value.trim();
            const raw=text.startsWith('(') && text.endsWith(')') ? text.slice(1,-1).trim() : text;
            const pair=/^([+-]?(?:\d{1,3}(?:\.\d{1,2})?|\.\d{1,2}))\s*,\s*(\+?(?:\d{1,3}(?:\.\d{1,2})?|\.\d{1,2}))$/.exec(raw.replace(/[‒–—―−]/g,'-'));
            const x=pair && Number(pair[1]), h=pair && Number(pair[2]);
            const valid=pair && x>=-geometry.base && x<=2*geometry.base && h<=2*geometry.base;
            widget.set(valid?{offset:x,height:h}:geometry);
            widget.disabled(locked());
            use.disabled=locked();
            clear.disabled=locked() || !text;
            status.textContent=valid?'Current answer · B at '+x+', '+h:
                text?'Check the coordinate pair. The starting triangle is shown.':
                'No answer yet. Move B or choose the starting triangle.';
        }
        function write(value) {
            if (locked()) return update();
            if (input.value===value) return update();
            input.value=value;
            for (const type of ['input','change']) input.dispatchEvent(new Event(type,{bubbles:true}));
            update();
        }
        use.onclick=()=>write(geometry.offset+','+geometry.height);
        clear.onclick=()=>{ write(''); use.focus(); };
        input.addEventListener('input',()=>{
            if (!locked() && /[^\S ]/u.test(input.value)) input.value=input.value.replace(/[^\S ]/gu,' ');
            update();
        });
        input.addEventListener('change',update);
        if (globalThis.FigureLocks) globalThis.FigureLocks.watch(input,update);
        else new MutationObserver(update).observe(input,{attributes:true,attributeFilter:['readonly','disabled']});
        update();
    }
    window.FigureTriangle={mount,attach};
    window.figuretriangleStart=function(id,qn,saved,geometry) {
        attach(document.getElementById(id),document.getElementById('qn'+qn),geometry);
    };
})();
