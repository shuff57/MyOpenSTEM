// A public line graph with selectable intervals. All scoring rules and
// targets stay with the teacher. The response holds letters, never a key.
(function () {
    'use strict';
    if (globalThis.FigureSegments) return;
    const views=new WeakMap();
    const fields=(obj,keys)=>obj && typeof obj==='object' && !Array.isArray(obj) &&
        Object.keys(obj).length===keys.length && keys.every(k=>Object.hasOwn(obj,k));
    const thousand=n=>Math.round(n*1000);
    const decimal=n=>Number.isFinite(n) && Math.abs(n)<100000 && thousand(n)/1000===n;

    function scale(axis,limit) {
        if (!fields(axis,['label','min','max','step','divisions']) || typeof axis.label!=='string' ||
            /[\p{C}\p{Zl}\p{Zp}<>]/u.test(axis.label) || new TextEncoder().encode(axis.label).length>104) return;
        const label=axis.label.trim().replace(/\s+/g,' ');
        const {min,max,step,divisions}=axis;
        if (!label || label.length>26 || ![min,max,step].every(decimal) || min>=max || step<=0 ||
            !Number.isInteger(divisions) || divisions<1 || divisions>10 || thousand(step)%divisions) return;
        const count=(thousand(max)-thousand(min))/thousand(step);
        if (!Number.isInteger(count) || count>limit || count*divisions>40) return;
        const ticks=Array.from({length:count*divisions+1},(_,i)=>
            (thousand(min)+i*thousand(step)/divisions)/1000);
        return {label,ticks,divisions};
    }

    function model(spec) {
        const {labels,graph}=spec||{};
        if (typeof labels!=='string' || !/^[A-Z]{3,12}$/.test(labels) || new Set(labels).size!==labels.length ||
            !fields(graph,['mode','pick','x','y','vertices']) || graph.mode!=='segments' ||
            !['one','many'].includes(graph.pick) || !Array.isArray(graph.vertices) ||
            graph.vertices.length!==labels.length) return;
        const axes=[scale(graph.x,20),scale(graph.y,14)];
        if (!axes.every(Boolean)) return;
        const vertices=[];
        for (const pair of graph.vertices) {
            if (!Array.isArray(pair) || pair.length!==2 ||
                axes.some(({ticks},j)=>!ticks.includes(pair[j])) ||
                (vertices.length && pair[0]<=vertices.at(-1)[0])) return;
            vertices.push(pair.slice());
        }
        const names=vertices.slice(1).map((_,i)=>labels.slice(i,i+2));
        return {labels,axes,vertices,names,one:graph.pick==='one'};
    }
    function decode(text,m) {
        if (!m || typeof text!=='string' || text.length>200 || new TextEncoder().encode(text).length>200) return null;
        const value=text.replace(/[\p{Z}\x09-\x0D\u200B\uFEFF]/gu,' ').trim();
        if (!value) return [];
        const parts=value.split(',');
        if (parts.length>(m.one?1:m.names.length)) return null;
        const indexes=[];
        for (const raw of parts) {
            const token=raw.trim();
            if (!/^[A-Za-z]{2}$/.test(token)) return null;
            const key=token.toUpperCase();
            const i=m.names.findIndex(name=>name===key || name===key[1]+key[0])+1;
            if (!i || indexes.includes(i)) return null;
            indexes.push(i);
        }
        return indexes.sort((a,b)=>a-b);
    }
    function serialize(indexes,m) {
        if (!m || !Array.isArray(indexes) || indexes.length>(m.one?1:m.names.length) ||
            new Set(indexes).size!==indexes.length ||
            ![...indexes].every(n=>Number.isInteger(n) && n>0 && n<=m.names.length)) return null;
        return indexes.slice().sort((a,b)=>a-b).map(n=>m.names[n-1]).join(',');
    }
    const valid=spec=>!!model(spec);
    const parse=(text,spec)=>decode(text,model(spec));
    const encode=(indexes,spec)=>serialize(indexes,model(spec));

    function el(parent,tag,cls,text) {
        const node=parent.ownerDocument.createElement(tag);
        if (tag==='button') node.type='button';
        if (cls) node.className=cls;
        if (text!=null) node.textContent=text;
        parent.append(node);
        return node;
    }
    function svg(parent,tag,attrs,text) {
        const node=parent.ownerDocument.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [name,value] of Object.entries(attrs)) node.setAttribute(name,value);
        if (text!=null) node.textContent=text;
        parent.append(node);
        return node;
    }
    function styles(doc) {
        if (doc.getElementById('fseg-styles')) return;
        const style=el(doc.head,'style');
        style.id='fseg-styles';
        style.textContent=[
            '.fseg-board{box-sizing:border-box;font:16px/1.4 system-ui,sans-serif;color:#183748;background:white;border:1px solid #abc1cb;border-radius:14px;max-width:620px;min-width:0;margin:10px auto;padding:12px;overflow-wrap:anywhere;text-align:left}',
            '.fseg-board .fseg-axis{font-weight:600;text-align:center;margin:4px 0}',
            '.fseg-board .fseg-plot{display:block;margin:auto;width:100%;max-width:58vh;height:auto;touch-action:manipulation;user-select:none;-webkit-user-select:none}',
            '.fseg-board .fseg-line{stroke:#195c85;stroke-width:3.5;stroke-linecap:round}',
            '.fseg-board .fseg-line.fseg-on{stroke:#ad4200;stroke-width:7}',
            '.fseg-board .fseg-halo{stroke:transparent;stroke-width:14;stroke-linecap:round}',
            '.fseg-board .fseg-halo.fseg-on{stroke:#ffe1b6}',
            '.fseg-board .fseg-halo.fseg-focus{stroke:#a0d7e7}',
            '.fseg-board .fseg-hit{stroke:transparent;stroke-width:22;vector-effect:non-scaling-stroke;cursor:pointer}',
            '.fseg-board[aria-disabled=true] .fseg-hit{cursor:default}',
            '.fseg-board .fseg-info{font-size:14px;line-height:1.5;margin:.4rem 0}',
            '.fseg-board .fseg-help{font-size:15px;overflow-wrap:anywhere}',
            '.fseg-board .fseg-help summary{box-sizing:border-box;min-height:44px;padding:10px 0;color:#164f78;cursor:pointer}',
            '.fseg-board .fseg-help summary:focus-visible{outline:3px solid #ac4300;outline-offset:2px}',
            '.fseg-board .fseg-status{font-weight:600;margin:8px 0}',
            '.fseg-board .fseg-choices{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,238px),1fr));gap:6px}',
            '.fseg-board .fseg-tools{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}',
            '.fseg-board button{box-sizing:border-box;font:inherit;line-height:1.3;min-width:0;max-width:100%;min-height:46px;white-space:normal;overflow-wrap:anywhere;padding:7px 10px;margin:0;border:1px solid #6d8a9b;border-radius:9px;background:#fff;color:#183748;cursor:pointer}',
            '.fseg-board button.fseg-choice{display:flex;align-items:center;gap:8px;width:100%;text-align:left;font-variant-numeric:tabular-nums}',
            '.fseg-board .fseg-choice strong{min-width:1.7em}',
            '.fseg-board .fseg-values{flex:1;min-width:0;font-size:14px}',
            '.fseg-board .fseg-check{font-weight:700;min-width:1em;text-align:center}',
            '.fseg-board button[aria-pressed=true]{background:#124f5a;color:white;border-color:#124f5a}',
            '.fseg-board button:focus-visible{outline:3px solid #ac4300;outline-offset:2px}',
            '.fseg-board button:disabled{cursor:default;opacity:.68}',
            '.fseg-board .fseg-choice:disabled{opacity:1}',
            '@media(forced-colors:active){.fseg-board svg *{stroke:CanvasText}.fseg-board svg text{fill:CanvasText;stroke:Canvas}.fseg-board .fseg-hit,.fseg-board .fseg-halo{stroke:transparent}.fseg-board .fseg-line.fseg-on{stroke:Highlight}}'
        ].join('\n');
    }

    const size=360;
    const at=(axis,i)=>size*i/(axis.ticks.length-1);
    const coord=pair=>'('+pair.join(', ')+')';
    function distance(x,y,[u,v],[w,h]) {
        const dx=w-u,dy=h-v;
        const f=Math.max(0,Math.min(1,((x-u)*dx+(y-v)*dy)/(dx*dx+dy*dy)));
        return Math.hypot(x-u-f*dx,y-v-f*dy);
    }
    // Offset letters away from nearby data and other letters on dense graphs.
    function lettering(svgRoot,points,labels) {
        const placed=[];
        points.forEach(([x,y],i)=>{
            let chosen,best=Infinity;
            for (const gap of [22,38,54]) for (const [dx,dy] of [[0,-1],[0,1],[1,0],[-1,0],[.8,-.8],[-.8,-.8],[.8,.8],[-.8,.8]]) {
                const u=x+dx*gap,v=y+dy*gap;
                if (u< -3 || u>size+7 || v< -23 || v>size+23) continue;
                const cost=gap+Math.abs(dx)*4+placed.filter(([a,b])=>Math.abs(a-u)<18 && Math.abs(b-v)<26).length*1000+
                    points.filter(([a,b])=>Math.hypot(a-u,b-v)<14).length*200+
                    points.slice(1).filter((p,i)=>distance(u,v,points[i],p)<10).length*60;
                if (cost<best) {best=cost;chosen=[u,v];}
            }
            const [u,v]=chosen;
            placed.push(chosen);
            if (Math.hypot(x-u,y-v)>26) svg(svgRoot,'line',{x1:x,y1:y,x2:u,y2:v,stroke:'#698292','stroke-dasharray':'2 3'});
            svg(svgRoot,'text',{x:u,y:v+6,fill:'#19374c','font-weight':700,'font-size':17,
                'text-anchor':'middle','paint-order':'stroke',stroke:'white','stroke-width':2},labels[i]);
        });
    }
    function plot(parent,m) {
        const [x,y]=m.axes;
        const width=n=>String(n).length*12;
        const left=Math.max(32,...y.ticks.map(v=>width(v)+19),width(x.ticks[0])/2+4);
        const right=Math.max(20,width(x.ticks.at(-1))/2+5);
        const area=svg(parent,'svg',{class:'fseg-plot',viewBox:[-left,-43,left+size+right,size+126].join(' '),
            role:'img','aria-label':'Line graph of '+y.label+' against '+x.label+'. Each segment is listed below.'});
        for (const [j,axis] of m.axes.entries()) {
            const {ticks,divisions}=axis;
            const last=ticks.length-1,space=j?26:Math.max(...ticks.map(width))+9;
            const stride=Math.ceil(space*last/divisions/size);
            ticks.forEach((value,i)=>{
                const pos=j?size-at(axis,i):at(axis,i),major=i%divisions===0,edge=!i || i===last;
                svg(area,'path',{d:j?'M-4 '+pos+'H360':'M'+pos+' 0V364',
                    stroke:edge || value===0?'#5a7987':major?'#a7bdc5':'#dae5eb','stroke-width':major?1.4:1});
                if (!edge && (i%(stride*divisions) || last-i<stride*divisions)) return;
                svg(area,'text',{x:j?-16:pos,y:j?pos+6:425,'text-anchor':j?'end':'middle',
                    'font-size':18,fill:'#203b4b'},value);
            });
        }
        const points=m.vertices.map(([a,b])=>[at(x,x.ticks.indexOf(a)),size-at(y,y.ticks.indexOf(b))]);
        const halos=svg(area,'g',{}),strokes=svg(area,'g',{}),hits=svg(area,'g',{});
        const entries=m.names.map((name,i)=>{
            const [x1,y1]=points[i],[x2,y2]=points[i+1];
            const coords={x1,y1,x2,y2,'data-segment':name};
            const halo=svg(halos,'line',{...coords,class:'fseg-halo'});
            const stroke=svg(strokes,'line',{...coords,class:'fseg-line'});
            svg(hits,'line',{...coords,class:'fseg-hit'});
            return {stroke,halo};
        });
        const dots=svg(area,'g',{'pointer-events':'none'});
        for (const [cx,cy] of points) svg(dots,'circle',{cx,cy,r:5,fill:'#183748',stroke:'white','stroke-width':1.5});
        lettering(dots,points,m.labels);
        return {area,points,entries};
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
    function mount(host,spec,{input,initial='',onChange,teacher=false}={}) {
        const m=model(spec);
        if (!m) throw Error('Invalid segment graph');
        views.get(host)?.destroy();
        styles(host.ownerDocument);
        // Only fold the native renderer's three fallback paragraphs. Move
        // their nodes intact so links, names and text-only access survive.
        const fallback=input && host.id.startsWith('figuresegments_') && host.children.length===3 &&
            [...host.children].every(node=>node.tagName==='P') ? [...host.childNodes] : null;
        const root=el(host,'div','fseg-board');
        const instruction=m.one?'Choose one segment':'Choose all that apply';
        el(root,'strong','fseg-heading',teacher?'Model answer · '+instruction:instruction);
        el(root,'div','fseg-axis','Y · '+m.axes[1].label);
        const {area,points,entries}=plot(root,m);
        const intervals=points.slice(1).map(([x,y],i)=>Math.hypot(x-points[i][0],y-points[i][1]));
        el(root,'div','fseg-axis','X · '+m.axes[0].label);
        el(root,'div','fseg-info','Tap a line or choose its letters below. Choose again to remove it.');
        if (fallback) {
            const help=el(root,'details','fseg-help');
            el(help,'summary',null,'Graph coordinates and typing help');
            help.append(...fallback);
        }
        const status=el(root,'div','fseg-status');
        status.setAttribute('role','status');
        const choices=el(root,'div','fseg-choices');
        choices.setAttribute('role','group');
        choices.setAttribute('aria-label',instruction);
        const buttons=m.names.map((name,i)=>{
            const a=coord(m.vertices[i]),b=coord(m.vertices[i+1]);
            const button=el(choices,'button','fseg-choice');
            button.dataset.segment=name;
            button.setAttribute('aria-label',name+', '+a+' to '+b);
            el(button,'strong',null,name);
            el(button,'span','fseg-values',a+' → '+b);
            const check=el(button,'span','fseg-check');
            check.setAttribute('aria-hidden','true');
            button.onclick=()=>toggle(i+1);
            button.onfocus=()=>entries[i].halo.classList.add('fseg-focus');
            button.onblur=()=>entries[i].halo.classList.remove('fseg-focus');
            return {button,check};
        });
        const tools=el(root,'div','fseg-tools');
        const undo=el(tools,'button',null,'Undo');
        const clear=el(tools,'button',null,'Clear selection');
        const history=[];
        let raw=input?.value??initial,selected=decode(raw,m),destroyed=false;
        const read=()=>selected?.slice()??null;
        const locked=()=>destroyed || !!input && (globalThis.FigureLocks?.locked(input) ??
            (!input.isConnected || input.matches(':disabled') || input.readOnly || !!input.closest('[data-readonly-question]')));
        function render() {
            const disabled=locked();
            root.setAttribute('aria-disabled',String(disabled));
            buttons.forEach(({button,check},i)=>{
                const active=!!selected?.includes(i+1);
                button.disabled=disabled || !selected;
                button.setAttribute('aria-pressed',String(active));
                check.textContent=active?'✓':'';
                entries[i].stroke.classList.toggle('fseg-on',active);
                entries[i].halo.classList.toggle('fseg-on',active);
            });
            undo.disabled=disabled || !history.length;
            clear.disabled=disabled || !raw;
            const text=!selected?'Check the pairs below. '+(m.one?'Use one pair, such as ':'Use neighboring pairs, such as ')+
                m.names.slice(0,m.one?1:2).join(', ')+'.':selected.length?
                'Selected '+selected.map(n=>m.names[n-1]).join(', ')+'.':'No segment selected.';
            status.textContent=(disabled?'Answer locked. ':'')+text;
        }
        function publish(text) {
            raw=text;
            selected=decode(text,m);
            render();
            if (input && input.value!==text) {
                input.value=text;
                for (const name of ['input','change']) input.dispatchEvent(new Event(name,{bubbles:true}));
            }
            onChange?.(read());
        }
        function commit(text) {
            if (locked() || text===raw) return;
            history.push(raw);
            if (history.length>80) history.shift();
            publish(text);
        }
        function toggle(index) {
            if (locked() || !selected) return;
            const next=selected.includes(index)?selected.filter(n=>n!==index):m.one?[index]:[...selected,index];
            commit(serialize(next,m));
        }
        undo.onclick=()=>{
            if (!locked() && history.length) publish(history.pop());
        };
        clear.onclick=()=>commit('');
        area.onclick=e=>{
            if (locked() || !selected) return;
            const transform=screenMatrix(area);
            if (!transform) return;
            const pos=new DOMPoint(e.clientX,e.clientY).matrixTransform(transform.inverse());
            const scale=Math.hypot(transform.a,transform.b);
            const ranked=m.names.map((_,i)=>({i,d:scale*distance(pos.x,pos.y,points[i],points[i+1])}))
                .sort((a,b)=>a.d-b.d);
            if (ranked[0].d>12) return;
            // Adjacent short strokes have overlapping transparent tap targets.
            // Prefer the closest segment and ask before guessing at a junction.
            const [first,second]=ranked;
            // Touch coordinates may be truncated to whole pixels. On a very
            // short run the perpendicular offset can mask a clear midpoint.
            const junction=points.some(([x,y],i)=>{
                if (!i || i===points.length-1) return false;
                const radius=Math.max(1,Math.min(5,.15*scale*Math.min(intervals[i-1],intervals[i])));
                return scale*Math.max(Math.abs(pos.x-x),Math.abs(pos.y-y))<=radius;
            });
            if (junction || (second.d-first.d<1 && (first.d>1 || second.d**2-first.d**2<1.44))) {
                status.textContent='Tap farther along the line or choose the two letters below.';
                return;
            }
            const {i}=ranked[0];
            toggle(i+1);
        };
        function sync() {
            if (destroyed) return;
            const changed=input.value!==raw;
            if (changed) {
                raw=input.value;
                selected=decode(raw,m);
                history.length=0;
            }
            render();
            if (changed) onChange?.(read());
        }
        function resetTrial() {
            history.length=0;
            sync();
        }
        let unwatch;
        if (input) {
            for (const name of ['input','change']) input.addEventListener(name,sync);
            input.addEventListener('stemstudio:trialreset',resetTrial);
            unwatch=globalThis.FigureLocks?.watch(input,sync);
            if (!unwatch) {
                // Standalone pages may attach the field after the diagram.
                // Also track ancestor fieldsets and question-level locks.
                let state=locked();
                const observer=new MutationObserver(()=>{
                    const next=locked();
                    if (state!==next) {
                        state=next;
                        sync();
                    }
                });
                observer.observe(input.ownerDocument,{subtree:true,childList:true,attributes:true,
                    attributeFilter:['disabled','readonly','data-readonly-question']});
                unwatch=()=>observer.disconnect();
            }
        }
        render();
        const view={read,destroy() {
            if (destroyed) return;
            destroyed=true;
            unwatch?.();
            if (input) for (const name of ['input','change']) input.removeEventListener(name,sync);
            input?.removeEventListener('stemstudio:trialreset',resetTrial);
            views.delete(host);
            if (fallback && root.parentNode===host) root.before(...fallback);
            root.remove();
        }};
        views.set(host,view);
        return view;
    }
    function attach(host,input,spec) {
        if (!host || !input) return;
        return views.get(host) || mount(host,spec,{input});
    }
    globalThis.FigureSegments={valid,parse,encode,mount,attach};
    globalThis.figuresegmentsStart=(id,qn,labels,graph)=>attach(document.getElementById(id),
        document.getElementById('qn'+qn),{labels,graph});
})();
