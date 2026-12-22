// Shared by the book, offline practice, teacher authoring and the native player.
// Each side stores one grid line. Horizontal first (row), then vertical (column).
(function () {
    'use strict';
    if (globalThis.FigureGrid) return;
    function vertex(lines,i) {
        const prev=lines[(i+lines.length-1)%lines.length], here=lines[i%lines.length];
        return i%2 ? [here,prev] : [prev,here];
    }
    function measure(lines) {
        if (!Array.isArray(lines) || lines.length<4 || lines.length>16 || lines.length%2 ||
            !lines.every(x=>Number.isInteger(x) && x>=0 && x<=16)) return null;
        // Walking every lattice point catches overlaps, crossings and touches.
        const seen=new Set(), lengths=[], directions=[];
        let area=0;
        for (let i=0;i<lines.length;i++) {
            const [x,y]=vertex(lines,i), [u,v]=vertex(lines,i+1);
            const length=Math.abs(u-x)+Math.abs(v-y);
            if (!length) return null;
            area+=y*(x-u);
            directions.push(Math.sign(u-x+v-y));
            lengths.push(length);
            for (let j=0;j<length;j++) {
                const id=(x+j*Math.sign(u-x))*17+y+j*Math.sign(v-y);
                if (seen.has(id)) return null;
                seen.add(id);
            }
        }
        return {area:Math.abs(area),perimeter:seen.size,lengths,turns:directions.join(',')};
    }
    // Extract a single closed, axis-aligned loop. Labels, guides and arrows
    // are never measurements, and never travel with a new grid exercise.
    function gridFromDiagram(params) {
      let d;
      try { d=JSON.parse(params?.diagram); } catch { return; }
      if (!Array.isArray(d?.segments) || d.segments.some(s=>!s || typeof s.from!=='string' || typeof s.to!=='string')) return;
      const sides=d.segments.filter(s=>(!s.style || s.style==='solid') && (!s.arrows || s.arrows==='none'));
      if (sides.length<4 || sides.length>16 || sides.length%2) return;
      const neighbours=new Map();
      for (const {from,to} of sides) {
        for (const [a,b] of [[from,to],[to,from]]) {
          const p=d.nodes?.[a];
          if (!Array.isArray(p) || p.length!==2 || !p.every(Number.isFinite)) return;
          if (!neighbours.has(a)) neighbours.set(a,[]);
          neighbours.get(a).push(b);
        }
      }
      if ([...neighbours.values()].some(ns=>ns.length!==2)) return;
      const path=[];
      let at=sides[0].from, last;
      while (path.length<sides.length) {
        if (path.includes(at)) return;
        path.push(at);
        [last,at]=[at,neighbours.get(at).find(n=>n!==last)];
        if (!neighbours.has(at)) return;
      }
      if (at!==path[0]) return;
      const points=path.map(name=>d.nodes[name]);
      if (points[0][0]===points[1][0]) points.push(points.shift());
      const coords=[0,1].map(axis=>points.map(p=>p[axis]));
      const span=coords.map(ns=>Math.max(...ns)-Math.min(...ns));
      if (!span.every(n=>n>0 && Number.isFinite(n))) return;
      const size=Math.max(...span);
      // Preserve the ordering of parallel edges. Reject collapsed detail.
      for (const units of [10,12,14,16]) {
        const snap=(x,k)=>Math.round(8+(x-Math.min(...coords[k])-span[k]/2)*units/size);
        if (coords.some((ns,k)=>new Set(ns.map(x=>snap(x,k))).size!==new Set(ns).size)) continue;
        const lines=[];
        for (const [i,p] of points.entries()) {
          const k=1-i%2;
          if (p[k]!==points[(i+1)%points.length][k]) return;
          lines.push(snap(p[k],k));
        }
        if (measure(lines)) return lines;
      }
    }
    function node(parent,tag,text) {
        const n=document.createElement(tag);
        if (tag==='button') n.type='button';
        if (text) n.textContent=text;
        parent.append(n);
        return n;
    }
    function svg(parent,tag,attrs) {
        const n=document.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [key,v] of Object.entries(attrs)) n.setAttribute(key,v);
        parent.append(n);
        return n;
    }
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
    function mount(host,start,{onChange,show=true,initial=start,locked=()=>false}={}) {
        const turns=measure(start)?.turns;
        if (!turns || measure(initial)?.turns!==turns) throw Error('Check the outline.');
        const root=node(host,'div');
        root.className='fg-board';
        root.style.cssText='background:white;color:#17364a;max-width:560px;box-sizing:border-box;margin:auto;padding:10px;border:1px solid #b8ced1;border-radius:12px;font:15px/1.45 system-ui,sans-serif;text-align:left';
        const bar=node(root,'div');
        bar.style.cssText='display:flex;flex-wrap:wrap;align-items:center;gap:6px;justify-content:space-between';
        const totals=node(bar,'strong');
        totals.setAttribute('aria-live','polite');
        const reset=node(bar,'button','Reset shape');
        const frame=node(root,'div');
        frame.style.cssText='position:relative;width:100%;max-width:max(252px,46vh);aspect-ratio:1;margin:auto;user-select:none;-webkit-user-select:none';
        const surface=svg(frame,'svg',{viewBox:'-1 -1 18 18',role:'img','aria-label':'Shape on a 16 by 16 grid'});
        surface.style.cssText='display:block;width:100%;height:100%;overflow:visible';
        for (let i=0;i<=16;i++) {
            svg(surface,'path',{d:'M0 '+i+'H16M'+i+' 0V16',stroke:i%4?'#ccdbdf':'#92abb7','stroke-width':.03});
            if (i%4===0) for (const [x,y] of [[i,-.34],[-.57,i+.22]]) {
                svg(surface,'text',{x,y,'font-size':.63,'text-anchor':'middle',fill:'#445c6a'}).textContent=i;
            }
        }
        const body=svg(surface,'polygon',{fill:'#61d6ba',opacity:.55});
        const rail=node(root,'div');
        rail.style.cssText='display:flex;flex-wrap:wrap;gap:6px;align-items:center';
        const select=node(rail,'select');
        select.setAttribute('aria-label','Choose a side');
        const steps=node(rail,'div');
        steps.style.cssText='display:flex;flex:1 1 165px;gap:6px';
        const minus=node(steps,'button'), plus=node(steps,'button');
        const detail=node(root,'div');
        detail.style.marginTop='.45em';
        detail.setAttribute('role','status');
        node(root,'small','Drag a side or choose one above. Use the buttons or press arrow keys while a button has focus. Escape cancels a drag. Each square is one unit.');
        for (const el of [reset,select,minus,plus]) {
            el.style.cssText='font:inherit;color:#143c46;background:#f1f8f9;border:1px solid #799ba1;border-radius:7px;min-height:42px;padding:6px 10px;width:auto;max-width:100%;margin:0;cursor:pointer';
        }
        select.style.flex='1 1 165px';
        minus.style.flex=plus.style.flex='1';
        let lines=initial.slice(), index=0, drag=null, visible=show;
        const edges=lines.map((_,i)=>{
            node(select,'option').value=i;
            return svg(surface,'line',{'stroke-linecap':'round'});
        });
        const dot=svg(surface,'g',{'pointer-events':'none'});
        svg(dot,'circle',{r:.51,fill:'#ad3e00',stroke:'white','stroke-width':.075});
        const symbol=svg(dot,'text',{'text-anchor':'middle',y:.23,'font-size':.78,fill:'white'});
        const hits=lines.map((_,i)=>{
            // SVG strokes do not reliably honor touch-action. Limit gesture
            // capture to HTML strips so swipes elsewhere scroll the page.
            const hit=node(frame,'div');
            hit.style.cssText='position:absolute;transform:translate(-50%,-50%);touch-action:'+
                (i%2?'pan-y':'pan-x')+' pinch-zoom;cursor:'+(i%2?'ew':'ns')+'-resize';
            hit.onpointerdown=e=>{
                if (locked() || drag || e.button!==0 || !e.isPrimary) return;
                const origin=position(e,i);
                if (origin===null) return;
                hit.setPointerCapture(e.pointerId);
                drag={id:e.pointerId,origin,from:lines[i],before:lines.slice(),previous:index,hit};
                document.addEventListener('keydown',escapeDrag,true);
                window.addEventListener('blur',cancelDrag);
                choose(i);
            };
            hit.onpointermove=e=>{
                if (drag?.id!==e.pointerId) return;
                const at=position(e,i);
                if (at!==null) move(drag.from+Math.round(at-drag.origin));
            };
            hit.onpointerup=e=>{
                if (drag?.id!==e.pointerId) return;
                if (locked()) return cancelDrag();
                const changed=lines[index]!==drag.from;
                endDrag();
                if (changed) onChange?.(lines.slice());
            };
            hit.onlostpointercapture=hit.onpointercancel=e=>{
                if (drag?.id===e.pointerId) cancelDrag();
            };
            return hit;
        });
        function endDrag() {
            if (!drag) return;
            const {hit,id}=drag;
            drag=null;
            document.removeEventListener('keydown',escapeDrag,true);
            window.removeEventListener('blur',cancelDrag);
            if (hit.hasPointerCapture(id)) hit.releasePointerCapture(id);
        }
        function cancelDrag() {
            if (!drag) return;
            const {before,previous}=drag;
            endDrag();
            lines=before;
            choose(previous);
        }
        function escapeDrag(e) {
            if (e.key!=='Escape') return;
            e.preventDefault();
            e.stopPropagation();
            cancelDrag();
        }
        function position(e,i) {
            const matrix=screenMatrix(surface);
            if (!matrix) return null;
            const p=new DOMPoint(e.clientX,e.clientY).matrixTransform(matrix.inverse());
            return i%2 ? p.x : p.y;
        }
        function choose(i) {
            index=i;
            select.value=i;
            draw();
        }
        // The browser decides whether a drag pans the page before our
        // pointer handler runs. Split each shared corner along its diagonal
        // so the nearest side receives both the tap and the correct drag
        // direction. Keep the full strip on the outside of each corner.
        const thickness=5.4; // percentage of the 18-unit frame
        function sideRegion(i,forward,span) {
            const before=lines[(i+lines.length-2)%lines.length]<lines[i];
            const after=lines[(i+2)%lines.length]<lines[i];
            const start=forward?before:after, end=forward?after:before;
            const cut=50*thickness/span;
            const shape=[[start?cut:0,0],[end?100-cut:100,0],[100,50],
                [end?100:100-cut,100],[start?0:cut,100],[0,50]];
            return 'polygon('+shape.map(([a,b])=>i%2?b+'% '+a+'%':a+'% '+b+'%').join(',')+')';
        }
        function draw(message='') {
            const {area,perimeter,lengths}=measure(lines);
            const points=lines.map((_,i)=>vertex(lines,i));
            body.setAttribute('points',points.join(' '));
            totals.textContent=visible?'Area '+area+' units² · Perimeter '+perimeter+' units':'16 × 16 unit grid';
            const descriptions=[];
            lines.forEach((line,i)=>{
                const [x,y]=points[i], [u,v]=points[(i+1)%lines.length];
                for (const [k,val] of Object.entries({x1:x,y1:y,x2:u,y2:v})) edges[i].setAttribute(k,val);
                // The viewBox has a one-square margin on each side.
                const hit=hits[i].style, span=lengths[i]*100/18;
                hit.left=((x+u)/2+1)*100/18+'%';
                hit.top=((y+v)/2+1)*100/18+'%';
                hit.width=(i%2?thickness:span)+'%';
                hit.height=(i%2?span:thickness)+'%';
                hit.clipPath=sideRegion(i,i%2?y<v:x<u,span);
                hit.pointerEvents=locked()?'none':'auto';
                edges[i].setAttribute('stroke',i===index?'#ad3e00':'#145465');
                edges[i].setAttribute('stroke-width',i===index ? .22 : .12);
                if (i===index) dot.setAttribute('transform','translate('+((x+u)/2)+' '+((y+v)/2)+')');
                select.options[i].textContent='Side '+(i+1)+' · '+(i%2?'column ':'row ')+line;
                descriptions.push('Side '+(i+1)+' from '+x+', '+y+' to '+u+', '+v);
            });
            surface.setAttribute('aria-label','Grid from 0 to 16, rows increase down. '+descriptions.join('. '));
            symbol.textContent=index%2?'↔':'↕';
            minus.textContent=index%2?'← Left':'↑ Up';
            plus.textContent=index%2?'Right →':'Down ↓';
            detail.textContent=(message?message+' ':'')+descriptions[index]+'. Length '+lengths[index]+'.';
            for (const el of [reset,select,minus,plus]) el.disabled=locked();
        }
        function move(to) {
            if (locked()) return;
            const next=lines.slice();
            let message='';
            // Never jump through a neighbouring edge on fast drags.
            while (next[index]!==to) {
                const step=Math.sign(to-next[index]);
                next[index]+=step;
                if (measure(next)?.turns!==turns) {
                    next[index]-=step;
                    message='Keep the outline inside the grid with all sides separate.';
                    break;
                }
            }
            const changed=next[index]!==lines[index];
            lines=next;
            draw(message);
            if (changed && !drag) onChange?.(lines.slice());
        }
        select.oninput=e=>e.stopPropagation();
        select.onchange=e=>{
            e.stopPropagation();
            if (drag) lines=drag.before;
            endDrag();
            choose(select.selectedIndex);
        };
        minus.onclick=()=>move(lines[index]-1);
        plus.onclick=()=>move(lines[index]+1);
        rail.onkeydown=e=>{
            if (e.target===select || e.altKey || e.ctrlKey || e.metaKey) return;
            const keys=index%2?['ArrowLeft','ArrowRight']:['ArrowUp','ArrowDown'];
            if (keys.includes(e.key)) {
                e.preventDefault();
                move(lines[index]+(e.key===keys[0]?-1:1));
            }
        };
        reset.onclick=()=>{
            if (locked()) return;
            endDrag();
            lines=start.slice();
            draw();
            onChange?.(lines.slice());
        };
        draw();
        return {set(value) {
            endDrag();
            lines=value.slice();
            draw();
        }, reveal(value) { visible=value; draw(); }};
    }
    function attach(host,input,start,show) {
        if (!host || !input || host.querySelector('.fg-board')) return;
        const locked=()=>globalThis.FigureLocks?.locked(input) ?? (input.matches(':disabled') || input.readOnly);
        const turns=measure(start).turns;
        const status=node(host,'div');
        status.setAttribute('role','status');
        let writing=false;
        const view=mount(host,start,{show,locked,onChange:lines=>{
            if (locked()) return;
            writing=true;
            input.value=lines.join(',');
            for (const type of ['input','change']) input.dispatchEvent(new Event(type,{bubbles:true}));
            writing=false;
            status.textContent='Shape recorded in the answer box.';
        }});
        function sync() {
            if (writing) return;
            const text=input.value, lines=text.split(',').map(Number);
            const valid=text.length<=128 && /^ *(?:[0-9]|1[0-6])(?: *, *(?:[0-9]|1[0-6]))+ *$/.test(text) && measure(lines)?.turns===turns;
            status.textContent=valid?'Showing your answer.':text?'Check the side positions. Showing the starting shape.':'Move a side or choose Reset shape to record the starting shape.';
            view.set(valid?lines:start);
        }
        input.addEventListener('input',sync);
        input.addEventListener('change',sync);
        if (globalThis.FigureLocks) globalThis.FigureLocks.watch(input,sync);
        else new MutationObserver(sync).observe(input,{attributes:true,attributeFilter:['readonly','disabled']});
        sync();
    }
    globalThis.FigureGrid={mount,measure,attach,gridFromDiagram};
    globalThis.figuregridStart=(id,qn,start,show)=>attach(document.getElementById(id),document.getElementById('qn'+qn),start,show);
})();
