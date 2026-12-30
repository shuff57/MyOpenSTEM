// The teacher trial and the assessment use the same 250-unit drawing format.
// The server owns the limits and the teacher owns the grade. No answer key or
// user-supplied markup is needed to display a saved response.
const MAX=250, EDGE=5, SPAN=MAX-2*EDGE;
const lineMode='line', freeMode='freehand';
const equal=(a,b)=>a[0]===b[0] && a[1]===b[1];
const trim=n=>Number(n.toFixed(8));
const count=paths=>paths.reduce((sum,p)=>sum+p.points.length,0);
// Never serialize a small typed coordinate in exponential notation.
const pair=p=>'('+p.map(n=>Number.isInteger(n)?String(n):n.toFixed(8).replace(/\.?0+$/,'')).join(',')+')';

function axes(box) {
    const data=box.dataset;
    const bounds=['Xmin','Xmax','Ymin','Ymax'].map(k=>Number(data['sketch'+k]));
    const [xmin,xmax,ymin,ymax]=bounds;
    if (!bounds.every(n=>Number.isInteger(n) && Math.abs(n)<=12) || xmin>=xmax || ymin>=ymax)
        throw Error('Check the drawing scale.');
    const sx=SPAN/(xmax-xmin),sy=SPAN/(ymax-ymin);
    const pixel=n=>data.studioSketch===lineMode?Number(n.toFixed(4)):Math.round(n);
    const project=([x,y])=>[EDGE+(x-xmin)*sx,EDGE+(ymax-y)*sy];
    return {xmin,xmax,ymin,ymax,
        inside:([x,y])=>x>=xmin && x<=xmax && y>=ymin && y<=ymax,
        project,toPixel:p=>project(p).map(pixel),
        fromPixel:([x,y])=>{
            const point=[trim(xmin+(x-EDGE)/sx),trim(ymax-(y-EDGE)/sy)];
            const rounded=point.map(Math.round);
            return project(rounded).map((p,j)=>pixel(p)===[x,y][j]?rounded[j]:point[j]);
        }};
}

function decode(value,line,limits) {
    if (!value || value===';;;;;;;;' || value===';;;;;;;;;;') return [];
    const invalid=()=>{ throw Error('Check the saved drawing before continuing.'); };
    if (value.length>limits.bytes) invalid();
    const fields=value.split(';;');
    const channel=line?3:0;
    if (![5,6].includes(fields.length) || fields.slice(0,5).some((s,i)=>s && i!==channel)) invalid();
    const encoded=fields[channel];
    const pieces=line?encoded.slice(1,-1).split('),('):encoded.split(';');
    if (pieces.length>limits.strokes || !encoded.startsWith('(') || !encoded.endsWith(')')) invalid();
    const typed=fields[5]?JSON.parse('['+fields[5]+']'):null;
    if (typed && typed.length!==pieces.length) invalid();
    const paths=pieces.map((piece,i)=>{
        if (!line && (!piece.startsWith('(')||!piece.endsWith(')'))) invalid();
        const coords=line?[piece.split(',')]:piece.slice(1,-1).split('),(').map(p=>p.split(','));
        if (line && (coords[0].length!==5 || coords[0][0]!=='5')) invalid();
        const rows=line?[coords[0].slice(1,3),coords[0].slice(3,5)]:coords;
        const points=rows.map(row=>{
            const format=line?/^(0|[1-9]\d{0,2})(\.\d{1,4})?$/:/^(0|[1-9]\d{0,2})$/;
            if (row.length!==2 || !row.every(n=>format.test(n) && Number(n)<=MAX)) invalid();
            return row.map(Number);
        });
        if (points.length<2 || points.every(p=>equal(p,points[0]))) invalid();
        // Preserve exact coordinates when the previous attempt was typed.
        const text=typed?.[i]?.[1];
        if (typed && (typed[i]?.[0]!== (line?5:.7) || typeof text!=='string' || !/^[0-9.,()+ -]+$/.test(text))) invalid();
        return {points,text};
    });
    if (count(paths)>limits.points) invalid();
    return paths;
}

function encode(paths,line,scale) {
    if (!paths.length) return '';
    const out=['','','','',''];
    if (line) out[3]=paths.map(p=>'(5,'+p.points.flat().join(',')+')').join(',');
    else out[0]=paths.map(p=>p.points.map(pair).join(',')).join(';');
    if (paths.some(p=>p.text)) {
        const labels=paths.map(p=>[line?5:.7,p.text||p.points.map(q=>pair(scale.fromPixel(q))).join(',')]);
        out.push(JSON.stringify(labels).slice(1,-1));
    }
    return out.join(';;');
}

// Only simplify the motion samples of a fresh pointer stroke. Endpoints,
// corners and explicitly entered coordinate lists are never resampled.
function simplify(points) {
    if (points.length<3) return points;
    const keep=new Set([0,points.length-1]),stack=[[0,points.length-1]];
    while (stack.length) {
        const [a,b]=stack.pop();
        const [x,y]=points[a],dx=points[b][0]-x,dy=points[b][1]-y;
        let at=-1,farthest=.45;
        for (let i=a+1;i<b;i++) {
            const u=points[i][0]-x,v=points[i][1]-y;
            const t=Math.max(0,Math.min(1,(u*dx+v*dy)/(dx*dx+dy*dy||1)));
            const distance=(u-t*dx)**2+(v-t*dy)**2;
            if (distance>farthest) { at=i; farthest=distance; }
        }
        if (at<0) continue;
        keep.add(at);
        stack.push([a,at],[at,b]);
    }
    return points.filter((_,i)=>keep.has(i));
}

// Extend the two given points to a straight line at the canvas edges.
function extend([a,b]) {
    const dx=b[0]-a[0],dy=b[1]-a[1];
    if (!dx && !dy) return [a,b];
    let from=-Infinity,to=Infinity;
    for (const [c,d] of [[a[0],dx],[a[1],dy]]) {
        if (!d) continue;
        const t0=-c/d,t1=(MAX-c)/d;
        from=Math.max(from,Math.min(t0,t1));
        to=Math.min(to,Math.max(t0,t1));
    }
    return [from,to].map(t=>[a[0]+dx*t,a[1]+dy*t]);
}

// Every mark stays an ordinary native stroke, even in an older viewer.
// A point is a small filled diamond and both arrow wings share the tip.
function mark(tool,points) {
    if (!points.length || tool==='Pen') return points;
    const at=n=>Math.max(0,Math.min(MAX,Math.round(n)));
    const [x,y]=points.at(-1);
    if (tool==='Point') return [[0,0],[2,0],[0,2],[-2,0],[0,-2],[2,0],[0,0]]
        .map(([dx,dy])=>[at(x+dx),at(y+dy)]);
    if (tool!=='Arrow' || points.length<2) return points;
    const dx=points[0][0]-x,dy=points[0][1]-y;
    const k=Math.min(.42,10/(Math.hypot(dx,dy)||1));
    const wing=d=>[at(x+k*(dx+d*dy)),at(y+k*(dy-d*dx))];
    return [points[0],[x,y],wing(.48),[x,y],wing(-.48)];
}

function hit(paths,[x,y]) {
    let best=-1,range=7;
    for (let i=paths.length-1;i>=0;i--) {
        const pts=paths[i].points;
        for (let k=1;k<pts.length;k++) {
            const [u,v]=pts[k-1],dx=pts[k][0]-u,dy=pts[k][1]-v;
            const t=Math.min(1,Math.max(0,((x-u)*dx+(y-v)*dy)/(dx*dx+dy*dy||1)));
            const distance=Math.hypot(x-u-t*dx,y-v-t*dy);
            if (distance<range) { range=distance; best=i; }
        }
    }
    return best;
}

const instances=new WeakMap();
let boardSerial=0;
export function mountSketch(box,{keyboard=false,trial=false}={}) {
    const root=box.closest('[data-studio-sketch-root]');
    const mode=box.dataset.studioSketch;
    if (!root || root.dataset.studioSketchRoot!==mode || ![freeMode,lineMode].includes(mode)) return;
    if (instances.has(box)) {
        const existing=instances.get(box);
        existing.restore();
        return existing;
    }
    const line=mode===lineMode;
    let sheet='';
    if (!line && box.dataset.sketchSheet) {
        const url=new URL(box.dataset.sketchSheet,document.baseURI);
        if (url.origin===location.origin && !url.search && !url.hash && !url.username && !url.password &&
            /\/assessment\/qimages\/studio-[a-f0-9]{64}\.png$/.test(url.pathname)) sheet=url.href;
    }
    const rays=!!sheet && box.dataset.sketchPen==='rays';
    let tool=rays?'Line':sheet && box.dataset.sketchPen==='points'?'Point':'Pen';
    const scale=axes(box);
    const limits={bytes:Number(box.dataset.sketchBytes),points:Number(box.dataset.sketchPoints),
        strokes:Number(box.dataset.sketchStrokes)};
    if (!Object.values(limits).every(n=>Number.isInteger(n) && n>0)) throw Error('Drawing limits are missing.');
    let value=box.value,paths=decode(value,line,limits);
    let pending=[],pointer=null,drag=[],editing=-1,typing=false,unfinished=false;
    const past=[],future=[];
    const disabled=()=>box.disabled || box.readOnly || box.matches(':disabled') || !!box.closest('[data-readonly-question]');
    const node=(parent,tag,text,style)=>{
        const element=document.createElement(tag);
        if (text) element.textContent=text;
        if (style) element.style.cssText=style;
        parent?.append(element);
        return element;
    };
    const ns='http://www.w3.org/2000/svg';
    function svg(parent,name,attrs) {
        const child=document.createElementNS(ns,name);
        for (const [key,val] of Object.entries(attrs)) child.setAttribute(key,String(val));
        parent.append(child);
        return child;
    }
    const host=node(null,'div',null,'width:100%;max-width:27rem;min-width:0;overflow-wrap:anywhere;box-sizing:border-box;font:normal 1rem/1.45 system-ui,sans-serif');
    host.className='studio-sketch-board';
    if (rays) host.style.maxWidth='42rem';
    const noun=line?'line':'stroke';
    const label=box.getAttribute('aria-label') || 'Drawing response';
    host.setAttribute('role','group');
    host.setAttribute('aria-label',label+' · '+(line?'Line drawing':'Freehand sketch'));
    const tools=node(host,'div',null,'display:flex;flex-wrap:wrap;gap:3px;padding:4px;margin:.5rem 0 0;background:#edf3f2;border:1px solid #cfdfdc;border-radius:.75rem');
    tools.setAttribute('role','group');
    tools.setAttribute('aria-label','Drawing tools');
    const instructions=node(host,'p',line?
        'Tap two points or drag to draw a line.':
        'Drag to sketch, or enter points below.',
        'margin:.5rem 0;font-weight:560');
    const stage=node(host,'div',null,'max-width:100%;position:relative');
    const board=svg(stage,'svg',{viewBox:'-21 -15 282 282',width:'100%',tabindex:-1,
        role:'img','aria-label':line?'Coordinate grid':'Blank drawing area'});
    board.style.cssText='display:block;max-width:100%;width:100%;height:auto;background:white;border:1px solid #9aaeb1;box-sizing:border-box;touch-action:none;user-select:none;border-radius:8px;cursor:crosshair';
    const grid=svg(board,'g',{'aria-hidden':true,fill:'#243949','font-size':10,'font-family':'system-ui,sans-serif'});
    // Rays can meet beyond either edge of a cropped optical diagram.
    // Leave equal room on both sides without hinting at image location.
    // This placement is part of the saved exercise, including in review.
    const inset=rays?SPAN*.235:0;
    const paper=sheet?svg(board,'image',{href:sheet,x:EDGE+inset,y:EDGE+inset,width:SPAN-2*inset,height:SPAN-2*inset,
        preserveAspectRatio:'xMidYMid meet','pointer-events':'none','aria-hidden':true}):null;
    if (paper) paper.addEventListener('error',()=>{
        const warning=node(stage,'span','The worksheet image could not load. Check the original figure above before drawing.');
        warning.setAttribute('role','alert');
    },{once:true});
    function axesGrid() {
        grid.replaceChildren();
        if (paper) paper.style.display=gridToggle.checked?'':'none';
        const guides=line||(!paper && gridToggle.checked);
        board.setAttribute('viewBox',guides?'-21 -15 282 282':'-2 -2 254 254');
        if (!guides) return;
        for (let k=0;k<2;k++) {
            const low=k?scale.ymin:scale.xmin,high=k?scale.ymax:scale.xmax;
            const step=Math.ceil((high-low)/10);
            for (let i=low;i<=high;i++) {
                const pos=scale.toPixel([i,i])[k];
                const points=k?{x1:EDGE,y1:pos,x2:245,y2:pos}:{x1:pos,y1:EDGE,x2:pos,y2:245};
                svg(grid,'line',{...points,stroke:i?'#d5dfe3':'#445d69','stroke-width':i ? .7 : 1.3});
                if (i!==low && i!==high && (i%step || high-i<step || i-low<step)) continue;
                const coords=k?{x:0,y:pos+3,'text-anchor':'end'}:{x:pos,y:257,'text-anchor':'middle'};
                svg(grid,'text',coords).textContent=String(i);
            }
        }
    }
    const ink=svg(board,'g',{fill:'none',stroke:'#1756a5','stroke-width':line?1.8:2.2,'stroke-linejoin':'round','stroke-linecap':'round'});
    const active=svg(board,'g',{fill:'none',stroke:'#a24b12','stroke-width':2,'stroke-linecap':'round','stroke-dasharray':'4 3'});
    const status=node(host,'p','', 'min-height:1.5em;margin:.4rem 0;font-size:.94em;font-variant-numeric:tabular-nums');
    status.id='studio-sketch-feedback-'+(++boardSerial);
    status.setAttribute('role','status');
    status.setAttribute('aria-atomic','true');
    board.setAttribute('aria-describedby',status.id);
    const toolbar=node(host,'div',null,'display:flex;gap:.4rem;flex-wrap:wrap;align-items:center;justify-content:space-between');
    function button(where,name,run,allowEdit=false) {
        const control=node(where,'button',name,'min-height:44px;min-width:44px;max-width:100%;white-space:normal;cursor:pointer;border:1px solid #96afa9;border-radius:.5rem;background:#f7fbf9;color:#153e38;font:600 .94em/1.2 system-ui,sans-serif;padding:.45rem .75rem;box-sizing:border-box');
        control.type='button';
        control.addEventListener('click',()=>{
            if (disabled()) return;
            if (unfinished && !allowEdit) {
                status.textContent='Complete your coordinates or cancel the edit first.';
                entry.open=true;
                input.focus();
                return;
            }
            run();
        });
        return control;
    }
    const undo=button(toolbar,'Undo',()=>history(past,future));
    const redo=button(toolbar,'Redo',()=>history(future,past));
    const clear=button(toolbar,'Clear',()=>commit([]));
    const option=node(toolbar,'label',null,'display:flex;align-items:center;gap:.45rem;min-height:44px;margin:0;font-size:.94em');
    const gridToggle=node(option,'input',null,'width:1.15rem;height:1.15rem;min-height:0;margin:0');
    gridToggle.type='checkbox';
    gridToggle.checked=line||!!paper;
    gridToggle.onchange=axesGrid;
    option.append(line?'Snap to grid':paper?'Show worksheet':'Show grid');
    const entry=node(host,'details',null,'margin:.5rem 0;border-block:1px solid #bed0cb');
    entry.open=keyboard;
    node(entry,'summary','Enter coordinates','cursor:pointer;padding:.65rem 0;font-weight:600');
    const ranges='x from '+scale.xmin+' to '+scale.xmax+', y from '+scale.ymin+' to '+scale.ymax;
    const help=node(entry,'p',null,'margin:.25rem 0 .5rem;font-size:.93em');
    const title=node(entry,'label',line?'Two points':'Points in order');
    const input=node(title,'textarea',null,'display:block;width:100%;max-width:100%;box-sizing:border-box;font:inherit;min-height:3.5rem;border:1px solid #77928c;border-radius:.5rem;padding:.5rem;margin:.35rem 0');
    input.rows=2;
    input.placeholder=line?'(0,0), (1,1)':'(2,2), (8,2), (5,6), (2,2)';
    input.spellcheck=false;
    input.maxLength=limits.bytes;
    input.setAttribute('aria-describedby',status.id);
    node(entry,'small','Complete coordinates update your drawing as you type. Press Enter to finish.','display:block;margin:.4rem 0');
    const add=button(entry,'Add '+noun,()=>typed(false),true);
    add.style.cssText+=';background:#125849;color:white;margin:0 .3rem .6rem 0';
    const cancel=button(entry,'Cancel edit',revertEdit,true);
    const hints={
        Pen:'Drag to sketch, or enter points below.',
        Line:rays?'Drag to draw a ray. Use the space on either side of the diagram.':'Drag between the ends of a straight segment.',
        Arrow:'Drag from the tail to the tip of the arrow.',
        Point:'Tap to place a point, or enter one coordinate pair below.',
        Erase:'Tap a stroke to remove it, or use Review strokes below. Undo brings it back.'
    };
    if (!line) for (const name of Object.keys(hints)) {
        const choice=button(tools,name,()=>{
            if (pointer!==null || tool===name) return;
            if (typing || editing>=0) { cancelEdit(); draftStatus(); }
            tool=name;
            update();
        });
        choice.style.cssText+=';flex:1 1 44px;padding:.4rem .25rem;font-size:.9em;border:0';
    }
    function showTools(locked) {
        entry.hidden=locked || tool==='Erase';
        tools.hidden=line||locked;
        tools.style.display=tools.hidden?'none':'flex';
        if (!line) {
            instructions.textContent=hints[tool];
            for (const choice of tools.children) {
                const on=choice.textContent===tool;
                choice.setAttribute('aria-pressed',String(on));
                choice.style.background=on?'#125849':'transparent';
                choice.style.color=on?'#fff':'#153e38';
            }
        }
        const point=tool==='Point',two=line||tool==='Arrow'||tool==='Line';
        const example=point?'(2,3)':two?'(0,0), (1,1)':'(2,2), (8,2), (5,6), (2,2)';
        input.placeholder=example;
        title.firstChild.textContent=point?'One point':two?'Two points':'Points in order';
        help.textContent=(point?'Use one point. ':two?'Use two distinct points. ':'Use at least two points. ')+
            (line?'':'The lower left is (0,0). ')+'Enter '+ranges+'.'+
            (paper?' These coordinates position marks on the board. The printed axes have their own scale.':'');
    }
    function revertEdit() {
        const revert=typing;
        cancelEdit();
        if (revert) history(past,future);
        else { update(); draftStatus(); }
        input.focus();
    }
    const listBox=node(host,'details');
    const summary=node(listBox,'summary',null,'cursor:pointer;padding:.65rem 0');
    const list=node(listBox,'ol',null,'padding-inline-start:1.6rem;margin:.3rem 0');
    node(host,'small',trial?'This drawing is for practice. A teacher scores submitted drawings.':'Your teacher reviews this drawing.','display:block;margin:.4rem 0');
    const text=path=>path.text || path.points.map(p=>pair(scale.fromPixel(p))).join(', ');
    function paint(parent,points) {
        if (!points.length) return;
        if (points.length>=2) svg(parent,'polyline',{points:(line?extend(points):points).map(p=>p.join(',')).join(' ')});
        if (line) for (const [cx,cy] of points) svg(parent,'circle',{cx,cy,r:3,fill:'currentColor',color:parent===ink?'#1756a5':'#a24b12',stroke:'none'});
    }
    function renderGhost() {
        active.replaceChildren();
        if (tool==='Erase' && drag.length) paint(active,paths[hit(paths,drag.at(-1))]?.points||[]);
        else paint(active,mark(tool,drag.length?drag:pending));
    }
    function clearPending() {
        pending=[]; drag=[]; pointer=null; renderGhost();
    }
    function draftStatus() {
        box.dispatchEvent(new Event('studio-sketch:pending',{bubbles:true}));
    }
    function cancelEdit() {
        editing=-1;
        typing=unfinished=false;
        input.value='';
        input.removeAttribute('aria-invalid');
        add.textContent='Add '+noun;
        cancel.hidden=true;
    }
    function update(message='') {
        ink.replaceChildren(); list.replaceChildren();
        const locked=disabled();
        const n=paths.length;
        const info=n+' '+noun+(n===1?'':'s');
        showTools(locked);
        board.setAttribute('aria-label',(line?'Coordinate grid, ':paper?'Worksheet drawing, ':'Drawing, ')+info+'. '+ranges+'.');
        status.textContent=message || (n?info+' · '+count(paths)+' of '+limits.points+' points.':'No '+noun+'s yet.');
        summary.textContent='Review '+noun+'s ('+n+')';
        listBox.hidden=!n;
        toolbar.hidden=instructions.hidden=locked;
        if (locked) toolbar.style.display='none';
        else toolbar.style.display='flex';
        board.style.touchAction=locked?'auto':'none';
        board.style.cursor=locked?'default':'crosshair';
        undo.disabled=!past.length&&!pending.length;
        redo.disabled=!future.length || !!pending.length;
        clear.disabled=!n&&!pending.length;
        for (const control of [clear,undo,redo]) {
            control.style.opacity=control.disabled?'.5':'1';
            control.style.cursor=control.disabled?'default':'pointer';
        }
        cancel.hidden=editing<0 && !unfinished;
        for (const [i,path] of paths.entries()) {
            let coordinates=path.points;
            if (line && path.text) {
                const n=path.text.replace(/[()]/g,'').split(',').map(Number);
                const exact=[scale.project(n.slice(0,2)),scale.project(n.slice(2))];
                if (n.length===4 && exact.some((p,j)=>!equal(p,exact[1-j])) &&
                    exact.every(([x,y],j)=>Math.abs(x-path.points[j][0])<=.500001 && Math.abs(y-path.points[j][1])<=.500001))
                    coordinates=exact;
            }
            paint(ink,coordinates);
            const row=node(list,'li',null,'margin-bottom:.5rem');
            node(row,'span',text(path),'display:block;max-height:7em;overflow:auto;white-space:pre-wrap');
            if (locked) continue;
            button(row,'Edit '+noun+' '+(i+1),()=>{
                if (pending.length || pointer!==null) { clearPending(); update(); draftStatus(); }
                cancelEdit();
                tool='Pen';
                showTools(false);
                editing=i;
                input.value=text(path);
                input.removeAttribute('aria-invalid');
                add.textContent='Update '+noun;
                cancel.hidden=false;
                entry.open=true;
                input.focus();
            });
            button(row,'Remove '+noun+' '+(i+1),()=>{
                if (commit(paths.filter((_,j)=>j!==i))) (list.querySelector('button')||undo).focus();
            });
        }
    }
    // Keep history local to this answer. Neither a view change nor restoring
    // saved work is a submission or a new undo step.
    function publish(next,raw,live=false) {
        clearPending();
        if (!live) cancelEdit();
        paths=next;
        value=raw;
        box.value=raw;
        update();
        for (const name of ['input','change']) box.dispatchEvent(new Event(name,{bubbles:true}));
    }
    function commit(next,live=false) {
        if (disabled()) return false;
        const raw=encode(next,line,scale);
        if (next.length>limits.strokes || count(next)>limits.points || raw.length>limits.bytes) {
            clearPending();
            update('Drawing limit reached. Your previous work is intact. Remove a '+noun+' or simplify the coordinates.');
            draftStatus();
            return false;
        }
        if (raw===value) {
            clearPending();
            if (!live) cancelEdit();
            update();
            draftStatus();
            return true;
        }
        if (!live || !typing) {
            past.push({paths,value});
            if (past.length>40) past.shift();
        }
        if (live) typing=true;
        future.length=0;
        publish(next,raw,live);
        return true;
    }
    function history(from,to) {
        if (unfinished) { entry.open=true; input.focus(); return; }
        if (pending.length || pointer!==null) { clearPending(); update(); draftStatus(); return; }
        if (!from.length || disabled()) return;
        to.push({paths,value});
        const previous=from.pop();
        publish(previous.paths,previous.value);
    }
    function typed(live=false) {
        if (disabled()) return;
        if (pending.length || pointer!==null) { clearPending(); update(); }
        const issue=message=>{
            unfinished=true;
            cancel.hidden=false;
            status.textContent=message+' Only completed marks are saved.';
            input.setAttribute('aria-invalid','true');
            if (!live) input.focus();
            draftStatus();
        };
        const source=input.value.trim().replace(/\u2212/g,'-');
        if (!source && editing<0 && live) {
            cancelEdit(); update(); draftStatus(); return;
        }
        const pairs=source.match(/\(\s*[+-]?(?:\d+\.?\d*|\.\d+)\s*,\s*[+-]?(?:\d+\.?\d*|\.\d+)\s*\)/g);
        const point=tool==='Point',two=line||tool==='Line'||tool==='Arrow';
        if (!pairs || (point?pairs.length!==1:two?pairs.length!==2:pairs.length<2) ||
            source.replace(/\s/g,'')!==pairs.join(',').replace(/\s/g,''))
            return issue(point?'Enter one point like (2,3).':'Enter '+(two?'two':'at least two')+' points like (0,0), (1,1).');
        const numbers=pairs.map(p=>p.slice(1,-1).split(',').map(Number));
        const points=numbers.map(scale.toPixel);
        const previous=paths[editing];
        if (!numbers.every((p,i)=>scale.inside(p) || (previous?.points[i] && equal(points[i],previous.points[i]))))
            return issue('Keep the points in range. Use '+ranges+'.');
        if (!point && points.every(p=>equal(p,points[0]))) return issue('Use at least two distinct points.');
        if (line) {
            // The native format stores four decimal places per pixel. A
            // tiny interval cannot always convey its intended slope.
            const original=extend(numbers.map(scale.project));
            const rendered=extend(points);
            if (rendered.some(([x,y],i)=>Math.hypot(original[i][0]-x,original[i][1]-y)>.25))
                return issue('Choose two points farther apart on the same line to show its slope accurately.');
        }
        // Keep the decimal text without exponent notation for the native
        // keyboard answer format. The numeric pixels are what gets drawn.
        const path=point || tool==='Arrow'?{points:mark(tool,points)}:{points,text:pairs.join(',').replace(/\s/g,'')};
        const next=paths.slice();
        next[editing<0?paths.length:editing]=path;
        unfinished=false;
        input.removeAttribute('aria-invalid');
        if (!commit(next,live)) return issue(status.textContent);
        if (live) {
            if (editing<0) editing=next.length-1;
            cancel.hidden=false;
        } else input.focus();
    }
    input.addEventListener('input',e=>{ if (!e.isComposing) typed(true); });
    input.addEventListener('compositionend',()=>typed(true));
    // Firefox can zoom the origin but omit the zoom on both axes. The
    // viewBox center should still land at the center of this SVG, even
    // through a rotation or skew. Preserve the rest of the transform.
    function screenMatrix(svg) {
        const m=svg.getScreenCTM(), zoom=svg.currentCSSZoom;
        if (!m || !zoom || zoom===1) return m;
        const r=svg.getBoundingClientRect(), v=svg.viewBox.baseVal;
        const p=new DOMPoint(r.left+r.width/2,r.top+r.height/2).matrixTransform(m.inverse());
        const error=z=>Math.hypot(p.x-z*(v.x+v.width/2),p.y-z*(v.y+v.height/2));
        return error(zoom)<error(1)?m.scale(zoom):m;
    }
    function point(e) {
        const p=board.createSVGPoint();
        p.x=e.clientX; p.y=e.clientY;
        const {x:px,y:py}=p.matrixTransform(screenMatrix(board).inverse());
        const project=n=>Math.max(0,Math.min(MAX,Math.round(n)));
        const pixel=[project(px),project(py)];
        if (!line || !gridToggle.checked) return pixel;
        const [x,y]=scale.fromPixel(pixel).map(Math.round);
        return scale.toPixel([Math.max(scale.xmin,Math.min(scale.xmax,x)),Math.max(scale.ymin,Math.min(scale.ymax,y))]);
    }
    board.addEventListener('pointerdown',e=>{
        if (disabled() || pointer!==null || !e.isPrimary || e.button!==0) return;
        if (unfinished) {
            entry.open=true;
            status.textContent='Finish your coordinates or cancel the edit first.';
            input.focus();
            return;
        }
        if (editing>=0) cancelEdit();
        e.preventDefault();
        e.stopPropagation();
        board.focus({preventScroll:true});
        board.setPointerCapture(e.pointerId);
        pointer=e.pointerId;
        drag=pending.length?[pending[0],point(e)]:[point(e)];
        renderGhost();
    });
    function move(e) {
        if (pointer!==e.pointerId || disabled()) return;
        const p=point(e);
        if (line || tool==='Line' || tool==='Arrow') drag[1]=p;
        else if (tool==='Point' || tool==='Erase') drag[0]=p;
        else if (!equal(drag[drag.length-1],p) && drag.length<=limits.points) drag.push(p);
        renderGhost();
    }
    board.addEventListener('pointermove',move);
    board.addEventListener('pointerup',e=>{
        if (pointer!==e.pointerId) return;
        if (disabled()) { clearPending(); return; }
        move(e);
        pointer=null;
        if (tool==='Erase') {
            const which=hit(paths,drag[0]);
            clearPending();
            if (which>=0) commit(paths.filter((_,i)=>i!==which));
            else update('Tap closer to the stroke you want to erase.');
        } else if (tool==='Point') {
            commit([...paths,{points:mark(tool,drag)}]);
        } else if (drag.length>limits.points) {
            clearPending();
            update('This stroke is too long. Your previous work is intact. Try shorter strokes.');
        } else if (drag.length<2 || drag.every(p=>equal(p,drag[0]))) {
            if (line) {
                pending=[drag[0]];
                drag=[];
                update('First point '+pair(scale.fromPixel(pending[0]))+'. Choose a second point to finish the line, or Undo to cancel.');
                draftStatus();
                renderGhost();
            } else {
                clearPending();
                update('Drag to draw a stroke or use Enter coordinates.');
            }
        } else {
            const path={points:line?drag:tool==='Pen'?simplify(drag):mark(tool,drag)};
            // Each endpoint may have been selected with a different snap
            // setting. Only round a coordinate if it still maps to this pixel.
            if (line && gridToggle.checked)
                path.text=drag.map(p=>pair(scale.fromPixel(p))).join(',');
            commit([...paths,path]);
        }
    });
    for (const name of ['pointercancel','lostpointercapture']) board.addEventListener(name,e=>{
        if (pointer===e.pointerId) {
            clearPending();
            update('Drawing interrupted. Your previous work is intact.');
            draftStatus();
        }
    });
    host.addEventListener('keydown',e=>{
        if (e.isComposing || disabled()) return;
        if (e.key==='Escape' && (pending.length||pointer!==null)) {
            clearPending(); update(); draftStatus();
        } else if (e.key==='Escape' && e.target===input && (unfinished || editing>=0)) {
            revertEdit();
        } else if (e.target===input && e.key==='Enter' && !e.shiftKey) {
            typed();
        } else if ((e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='z' && e.target!==input) {
            if (e.shiftKey) history(future,past);
            else history(past,future);
        } else return;
        e.preventDefault();
        e.stopPropagation();
    });
    function restore(reset=false) {
        if (!watching && host.isConnected) watch();
        if (reset || box.value!==value) {
            paths=decode(box.value,line,limits);
            value=box.value;
            past.length=future.length=0;
            cancelEdit();
            clearPending();
        }
        update();
    }
    function focus() {
        if (entry.hidden || pending.length || pointer!==null) {
            board.focus();
            return;
        }
        entry.open=true;
        input.focus();
    }
    const controls={restore,focus,
        pending:()=>unfinished || !!pending.length || pointer!==null,
        reviewPending:()=>{
            if (disabled() || !controls.pending() || !host.getClientRects().length) return false;
            if (!unfinished) status.textContent=line?
                'Finish the line or choose Undo before submitting.':
                'Finish the stroke or press Escape before submitting.';
            focus();
            return true;
        },
        clear:force=>{ if (!disabled() || force) { box.value=''; restore(true); } }};
    axesGrid();
    update();
    // Scoped to the generated answer box, so repeated native part numbers
    // in a teacher's multi-question preview cannot affect another sketch.
    const original=[...root.children].filter(n=>n!==box && !n.matches('p.sr-only'));
    root.insertBefore(host,box);
    for (const old of original) old.remove();
    box.removeAttribute('aria-describedby');
    box.addEventListener('stemstudio:trialreset',()=>restore(true));
    box.addEventListener('change',()=>{ if (box.value!==value) restore(); });
    // Observe just the answer's ancestors. An assessment replaces questions
    // in place, so a removed board must stop observing the live page.
    let watching=false;
    const observer=new MutationObserver(changes=>{
        if (!host.isConnected || !box.isConnected) {
            observer.disconnect();
            watching=false;
            return;
        }
        if (value===box.value && changes.every(change=>change.type==='childList' || change.attributeName==='value')) return;
        if (disabled()) clearPending();
        restore();
    });
    function watch() {
        observer.observe(box,{attributes:true,attributeFilter:['disabled','readonly','value']});
        for (let parent=root;parent;parent=parent.parentElement)
            observer.observe(parent,{childList:true,attributes:true,attributeFilter:['data-readonly-question','disabled']});
        watching=true;
    }
    watch();
    instances.set(box,controls);
    return controls;
}
