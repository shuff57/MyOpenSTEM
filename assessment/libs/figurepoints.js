// Shared plotting surface. A student's graph needs only the axes, point
// letters and public givens. Targets, weights and scoring stay with the grader.
(function () {
    'use strict';
    if (globalThis.FigurePoints) return;
    const thousand=value=>Math.round(value*1000);
    const decimal=value=>Number.isFinite(value) && Math.abs(value)<100000 && value===thousand(value)/1000;
    const fields=(obj,keys)=>obj && typeof obj==='object' && Object.keys(obj).length===keys.length &&
        keys.every(key=>Object.hasOwn(obj,key));
    // Work in thousandths to avoid accumulated error across fractional steps.
    // All entry methods, including raw answers, share the exact same tick list.
    function scale(axis,limit,scatter=false) {
        if (!fields(axis,['label','min','max','step','divisions']) || typeof axis.label!=='string' ||
            /[\p{C}\p{Zl}\p{Zp}<>]/u.test(axis.label) || new TextEncoder().encode(axis.label).length>104) return;
        const label=axis.label.trim().replace(/\s+/g,' ');
        if (!label || label.length>26) return;
        const {min,max,step,divisions}=axis;
        if (![min,max,step].every(decimal) || min>=max || step<=0 ||
            !Number.isInteger(divisions) || divisions<1 || divisions>10 || thousand(step)%divisions) return;
        const intervals=(thousand(max)-thousand(min))/thousand(step);
        if (!Number.isInteger(intervals) || intervals>limit || intervals*divisions>(scatter?100:40)) return;
        const minor=thousand(step)/divisions;
        const ticks=Array.from({length:intervals*divisions+1},(_,i)=>(thousand(min)+minor*i)/1000);
        return {label,ticks,divisions};
    }
    const given=pair=>pair[0]!==null && pair[1]!==null;
    function model(spec) {
        if (!spec || typeof spec.labels!=='string') return;
        const {labels,min,max,graph}=spec;
        if (!/^[A-Z]{1,12}$/.test(labels) || new Set(labels).size!==labels.length) return;
        if (Object.hasOwn(spec,'line')) {
            const limits=spec.line;
            const keys=['labels','line'];
            let labelStride,subdivisions=1,openFrame=false;
            if (Object.hasOwn(spec,'labelStride')) {
                labelStride=spec.labelStride;
                if (![0,1,2,5,10].includes(labelStride)) return;
                keys.push('labelStride');
            }
            if (Object.hasOwn(spec,'subdivisions')) {
                subdivisions=spec.subdivisions;
                if (![1,2].includes(subdivisions)) return;
                keys.push('subdivisions');
            }
            if (Object.hasOwn(spec,'openFrame')) {
                openFrame=spec.openFrame;
                if (typeof openFrame!=='boolean') return;
                keys.push('openFrame');
            }
            if (labels!=='AB' || !fields(spec,keys) || !Array.isArray(limits) || limits.length!==2 ||
                !Array.from(limits).every(n=>Number.isInteger(n) && n>=2 && n<=15)) return;
            // A common unit length preserves the slope on rectangular grids.
            const scales=limits.map((n,j)=>({label:j?'y':'x',
                ticks:Array.from({length:2*n*subdivisions+1},(_,i)=>i/subdivisions-n),
                divisions:subdivisions,span:360*n/Math.max(...limits)}));
            return {labels,scales,locks:[[null,null],[null,null]],graph:true,line:true,labelStride,openFrame};
        }
        if (!Object.hasOwn(spec,'graph')) {
            if (!Number.isInteger(max) || max<2 || max>10 || !(min===0 || min===-max)) return;
            const ticks=Array.from({length:max-min+1},(_,i)=>min+i);
            return {labels,scales:[{ticks},{ticks}],locks:Array.from(labels,()=>[null,null]),graph:false};
        }
        const keys=typeof graph?.connect==='boolean'?['x','y','locks','connect']:['x','y','locks'];
        const scatter=graph?.scatter===true;
        if (scatter) {
            if (graph.connect!==false) return;
            keys.push('scatter');
        }
        if (!fields(graph,keys) || labels.length<2 || Object.hasOwn(spec,'min') || Object.hasOwn(spec,'max') ||
            !Array.isArray(graph.locks) || graph.locks.length!==labels.length) return;
        const scales=[scale(graph.x,20,scatter),scale(graph.y,14,scatter)];
        if (!scales.every(Boolean)) return;
        const locks=[];
        for (const lock of graph.locks) {
            if (!Array.isArray(lock) || lock.length!==2 || (scatter && lock.some(n=>n!==null)) ||
                scales.some(({ticks},i)=>lock[i]!==null && !ticks.includes(lock[i]))) return;
            locks.push(lock.slice());
        }
        if (locks.every(given)) return;
        return {labels,scales,locks,graph:true,scatter};
    }
    const valid=spec=>!!model(spec);
    function serialize(points,locks) {
        if (points.every((p,i)=>!p || (locks?.[i] && given(locks[i])))) return '';
        return points.map(p=>p?p[0]+','+p[1]:'-').join(';');
    }
    const encode=(points,spec)=>serialize(points,spec?.graph?.locks);
    const blank=grid=>grid.locks.map(lock=>given(lock)?lock.slice():null);
    function parse(value,grid) {
        if (typeof value!=='string' || !grid) return null;
        if (value==='') return blank(grid);
        const {labels,graph,scales,locks}=grid;
        const limit=graph && !grid.line?512:200;
        if (value.length>limit || new TextEncoder().encode(value).length>limit) return null;
        // Keep pasted spacing as a separator. Never join split digits or
        // supply a missing comma, semicolon, sign or decimal point.
        const rows=value.replace(/[−–—‒―]/g,'-').replace(/[\p{Z}\x09-\x0D\u200B\uFEFF]/gu,' ')
            .split(';').map(s=>s.trim());
        if (rows.length!==labels.length) return null;
        const points=blank(grid);
        for (const [i,s] of rows.entries()) {
            if (s==='-') continue;
            if (graph) {
                const coordinate=grid.line
                    ? (scales[0].divisions===2?/^[+-]?(?:[0-9]{1,2}|[0-9]{0,2}\.[05]0*)$/:/^[+-]?[0-9]{1,2}$/)
                    : /^[+-]?(?:\d{1,5}(?:\.\d{1,3})?|\.\d{1,3})$/;
                const parts=s.split(/ *, */);
                if (parts.length!==2 || !parts.every(v=>coordinate.test(v))) return null;
            } else if (!/^-?(?:10|[0-9]) *, *-?(?:10|[0-9])$/.test(s)) return null;
            const pair=s.split(',').map(Number);
            if (pair.some((v,j)=>!scales[j].ticks.includes(v) || (locks[i][j]!==null && locks[i][j]!==v))) return null;
            points[i]=pair;
        }
        return points;
    }
    const decode=(value,spec)=>parse(value,model(spec));
    function styles() {
        if (document.getElementById('fp-styles')) return;
        const tag=document.createElement('style');
        tag.id='fp-styles';
        tag.textContent=[
            '.fp-board{font:15px/1.45 system-ui,sans-serif;color:#19374c;background:#fff;border:1px solid #b2c8d3;border-radius:14px;max-width:560px;margin:8px auto;padding:12px;box-sizing:border-box;text-align:left}',
            '.fp-board .fp-row{display:flex;align-items:center;flex-wrap:wrap;gap:6px;margin:6px 0}',
            '.fp-board button,.fp-board select{font:inherit;color:#19374c;background:white;padding:6px 10px;border:1px solid #839fb1;border-radius:8px;min-height:42px;cursor:pointer;box-sizing:border-box;width:auto;margin:0}',
            '.fp-board select{flex:1;min-width:4.25rem;max-width:100%;padding-inline:5px}',
            '.fp-board button[aria-pressed=true],.fp-board button.fp-primary{background:#155c64;color:white;border-color:#155c64}',
            '.fp-board button:disabled{cursor:default;opacity:.55}',
            '.fp-board :focus-visible{outline:3px solid #b94b09;outline-offset:2px}',
            '.fp-board .fp-frame{width:100%;max-width:54vh;aspect-ratio:435/425;margin:auto;position:relative;-webkit-user-select:none;user-select:none}',
            '.fp-board svg{width:100%;height:100%;display:block}',
            '.fp-line-cross{opacity:.28}',
            'svg:focus-visible .fp-line-cross{opacity:1}',
            '.fp-board .fp-handle{position:absolute;transform:translate(-50%,-50%);width:24px;height:24px;border-radius:50%;touch-action:pinch-zoom;cursor:grab}',
            '.fp-board .fp-status{font-weight:600;margin-top:6px}',
            '.fp-board .fp-help{font-size:13px;color:#445a67}',
            '.fp-board .fp-point{flex:1 1 64px;white-space:nowrap;padding:4px 6px;font-size:14px}',
            '.fp-graph{overflow-wrap:anywhere}',
            '.fp-graph .fp-point{flex:1 1 80px;align-self:stretch;white-space:normal;line-height:1.25;font-variant-numeric:tabular-nums}',
            '.fp-graph .fp-point:disabled{color:#344b5a;opacity:1;background:#e9f1f5;border-style:dashed}',
            '.fp-graph button,.fp-graph select{min-height:44px}',
            '.fp-graph .fp-frame{max-width:60vh}',
            '.fp-graph .fp-handle{width:28px;height:28px}',
            '.fp-graph .fp-axis{display:block;font-weight:600;color:#174459;line-height:1.3}',
            '.fp-graph .fp-x{text-align:center}',
            '.fp-graph .fp-entry>*{flex:1 1 7rem}',
            '.fp-graph .fp-entry.fp-wide>*{flex-basis:9rem}',
            '.fp-graph .fp-tools button{flex:1 1 5rem;padding-inline:4px;font-size:14px}',
            '.fp-graph .fp-entry label{display:flex;align-items:center;gap:4px;min-width:0;font-weight:600}',
            '.fp-graph .fp-entry select{min-width:0;width:100%;font-size:16px;font-variant-numeric:tabular-nums}',
            '.fp-graph .fp-entry select:disabled{color:#344b5a;background:#e9f1f5;opacity:1}',
            '@media (forced-colors:active){.fp-graph svg path,.fp-graph svg line,.fp-graph svg circle{stroke:CanvasText}.fp-graph svg text{fill:CanvasText;stroke:Canvas}}'
        ].join('\n');
        document.head.append(tag);
    }
    function el(host,tag,text,cls) {
        const n=document.createElement(tag);
        if (tag==='button') n.type='button';
        if (text) n.textContent=text;
        if (cls) n.className=cls;
        host.append(n);
        return n;
    }
    function svg(host,tag,attrs,text) {
        const n=document.createElementNS('http://www.w3.org/2000/svg',tag);
        for (const [k,v] of Object.entries(attrs)) n.setAttribute(k,v);
        if (text!==undefined) n.textContent=text;
        host.append(n);
        return n;
    }
    const at=(scale,i)=>(scale.span??360)*i/(scale.ticks.length-1);
    // Clip an infinite line to the grid, including verticals and horizontals.
    function extend(a,b,width,height,extension) {
        const dx=b[0]-a[0], dy=b[1]-a[1];
        if (!dx && !dy) return null;
        let first=-Infinity,last=Infinity;
        for (const [value,delta,limit] of [[a[0],dx,width],[a[1],dy,height]]) {
            if (!delta) continue;
            const lo=(-extension-value)/delta,hi=(limit+extension-value)/delta;
            first=Math.max(first,Math.min(lo,hi));
            last=Math.min(last,Math.max(lo,hi));
        }
        return [first,last].map(t=>[a[0]+dx*t,a[1]+dy*t]);
    }
    function graphBounds([x,y]) {
        // Reserve the widest printed tick. A long scientific range shouldn't
        // shrink the drawing when only one end of the axis needs extra space.
        const size=v=>String(v).length*12;
        const left=Math.max(32,...y.ticks.map(v=>size(v)+11),size(x.ticks[0])/2+5);
        const right=Math.max(18,size(x.ticks.at(-1))/2+5);
        return {left,top:18,width:left+(x.span??360)+right,height:(y.span??360)+72};
    }
    function graphAxes(area,scales,width,height,scatter) {
        scales.forEach((axis,j)=>{
            const {ticks,divisions}=axis;
            const last=ticks.length-1, majors=last/divisions;
            // Keep every tick accessible. On dense scatter axes only
            // major and midpoint rules need to cross the full plot.
            const space=j?25:Math.max(...ticks.map(n=>String(n).length))*12+8;
            let stride=Math.ceil(space*majors/(axis.span??360));
            if (scatter && majors%stride && majors%(stride+1)===0) stride++;
            ticks.forEach((value,i)=>{
                const major=i%divisions===0, edge=i===0 || i===last, dark=edge || value===0;
                const pos=j?height-at(axis,i):at(axis,i);
                if (scatter && last>40 && 2*i%divisions) {
                    svg(area,'path',{d:j?'M-3 '+pos+'H0':'M'+pos+' '+height+'v3',stroke:'#79909e'});
                    return;
                }
                svg(area,'path',{d:j?'M-4 '+pos+'H'+width:'M'+pos+' 0V'+(height+4),
                    stroke:dark?'#466879':major?'#9fb6c3':'#d7e1e7','stroke-width':dark?1.8:major?1.3:1});
                if (!edge && (i%(divisions*stride) || last-i<divisions*stride)) return;
                svg(area,'text',{x:j?-8:pos,y:j?pos+6:height+42,'text-anchor':j?'end':'middle',
                    'font-size':18,fill:'#174459'},value);
            });
        });
    }
    function lineAxes(area,scales,width,height,labelStride,extension) {
        const grid=svg(area,'g',{class:'fp-line-grid','aria-hidden':'true','pointer-events':'none'});
        const cx=width/2,cy=height/2;
        const unit=at(scales[0],scales[0].divisions);
        const rules=[],ticks=[];
        scales.forEach((axis,j)=>axis.ticks.forEach((value,i)=>{
            if (!value || i%axis.divisions) return;
            const pos=j?height-at(axis,i):at(axis,i);
            rules.push(j?'M'+(-extension)+' '+pos+'H'+(width+extension):'M'+pos+' '+(-extension)+'V'+(height+extension));
            ticks.push(j?'M'+(cx-3)+' '+pos+'h6':'M'+pos+' '+(cy-3)+'v6');
        }));
        svg(grid,'path',{d:rules.join(' '),stroke:'#d1dbe2',fill:'none'});
        const ink='#364e5c';
        const margin=extension||14;
        const base=margin-6;
        const arrows=['M'+(-base)+' '+(cy-4)+'l-6 4 6 4','M'+(width+base)+' '+(cy-4)+'l6 4-6 4',
            'M'+(cx-4)+' '+(-base)+'l4-6 4 6','M'+(cx-4)+' '+(height+base)+'l4 6 4-6'];
        const shafts='M'+(-margin)+' '+cy+'H'+(width+margin)+'M'+cx+' '+(-margin)+'V'+(height+margin);
        svg(grid,'path',{d:[shafts,...arrows].join(' '),stroke:ink,'stroke-width':1.5,
            'stroke-linecap':'round','stroke-linejoin':'round',fill:'none'});
        svg(grid,'path',{d:ticks.join(' '),stroke:ink,fill:'none'});

        if (labelStride!==0) {
            const fontSize=labelStride===1?Math.min(15,unit*.65):15;
            const scale=fontSize/15;
            const numbers=svg(grid,'g',{class:'fp-line-numbers',fill:ink,'font-family':'Arial, sans-serif',
                'font-size':fontSize,stroke:'white','stroke-width':2*scale,'stroke-linejoin':'round','paint-order':'stroke'});
            // These bounds match the imported renderer's automatic x-axis thinning.
            const [xmax,ymax]=scales.map(({ticks})=>ticks.at(-1));
            const thinX=(xmax===10 && ymax===15) || (xmax>=11 && Math.max(xmax,ymax)>=12 && (xmax<=12 || ymax>2));
            scales.forEach((axis,j)=>{
                const last=axis.ticks.length-1;
                const stride=labelStride===1 && j===0 && thinX?2:labelStride??Math.ceil(20/unit);
                axis.ticks.forEach((value,i)=>{
                    if (!value || i%axis.divisions) return;
                    // Legacy boards label the two endpoints, even when they thin the interior.
                    const show=labelStride===undefined
                        ? i===0 || i===last || (value%stride===0 && Math.min(i,last-i)>=stride*axis.divisions)
                        : value%stride===0;
                    if (!show) return;
                    const pos=j?height-at(axis,i):at(axis,i);
                    // Leave room where a y-axis number sits beside the negative x labels.
                    const x=j?cx-4*scale:value<0?Math.min(pos,cx-25*scale):pos;
                    svg(numbers,'text',{x,y:j?pos+5*scale:cy+14*scale,'text-anchor':j?'end':'middle','data-axis':j?'y':'x'},value);
                });
            });
            svg(numbers,'text',{x:cx+8*scale,y:cy+19*scale,'text-anchor':'middle'},0);
        }
        const names={fill:ink,'font-family':'Arial, sans-serif','font-size':17,'font-style':'italic','text-anchor':'middle'};
        svg(grid,'text',{...names,x:width+margin+11,y:cy+5},'x');
        svg(grid,'text',{...names,x:cx,y:-margin-7},'y');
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
        const grid=model(spec);
        if (!grid) throw Error('Invalid coordinate grid');
        styles();
        const {labels,graph,scales,locks,line,labelStride,openFrame}=grid;
        const [width,height]=scales.map(axis=>axis.span??360);
        const halfUnits=line && scales[0].divisions===2;
        const extension=openFrame?at(scales[0],scales[0].divisions):0;
        const {min,max}=spec;
        const connect=line || (graph && spec.graph.connect!==false);
        const axisName=(id,label)=>!connect && label.toLowerCase()===id?id+'-axis':id.toUpperCase()+' · '+label;
        const fixed=locks.map(given);
        const start=fixed.indexOf(false);
        const baseline=blank(grid);
        const total=fixed.filter(v=>!v).length;
        const root=el(host,'div',null,graph?'fp-board fp-graph':'fp-board');
        const heading=el(root,'strong');
        const rail=el(root,'div',null,'fp-row');
        if (graph && !line) el(root,'div',axisName('y',scales[1].label),'fp-axis fp-y');
        const frame=el(root,'div',null,'fp-frame');
        const bounds=line?{left:20+extension,top:41+extension,width:width+54+2*extension,height:height+61+2*extension}:
            graph?graphBounds(scales):{left:36,top:32,width:435,height:425};
        if (graph) frame.style.aspectRatio=bounds.width+'/'+bounds.height;
        if (line) frame.style.maxWidth=(60*bounds.width/bounds.height)+'vh';
        const viewBox=[-bounds.left,-bounds.top,bounds.width,bounds.height].join(' ');
        const area=svg(frame,'svg',{viewBox,tabindex:0,role:'group'});
        if (graph && !line) el(root,'div',axisName('x',scales[0].label),'fp-axis fp-x');
        const status=el(root,'div','','fp-status');
        status.setAttribute('role','status');
        const edit=el(root,'div',null,graph?'fp-row fp-entry':'fp-row');
        if (graph && scales.some(axis=>axis.ticks.some(n=>String(n).length>7))) edit.classList.add('fp-wide');
        const axes=['x','y'].map((axis,j)=>{
            const holder=el(edit,graph?'label':'span',axis);
            const select=el(graph?holder:edit,'select');
            for (const k of scales[j].ticks) el(select,'option',String(k)).value=k;
            for (const name of ['input','change']) select.addEventListener(name,e=>e.stopPropagation());
            return select;
        });
        const place=el(edit,'button','Place','fp-primary');
        const tools=el(root,'div',null,graph?'fp-row fp-tools':'fp-row');
        const undo=el(tools,'button','Undo move');
        const clear=el(tools,'button','Clear point');
        clear.hidden=teacher;
        const reset=el(tools,'button',teacher?'Restore points':'Start over');
        const help=graph?'Choose a letter and tap the grid, or use the choices below it. Drag to move a point. Arrow keys move one tick. Enter places the point.'+
            (halfUnits?' You can place points at whole- or half-unit coordinates.':'')+
            (line?' The line extends through A and B to both edges.':connect?' Lines join consecutive letters.':
                grid.scatter?' A multiplier shows how many points share a location.':''):
            'Choose a letter and tap the grid to place it. Drag a point to move it. On the grid, use arrows and Enter to place a point. You can also choose x and y below it.';
        el(root,'div',help,'fp-help');
        const px=x=>at(scales[0],scales[0].ticks.indexOf(x)), py=y=>height-at(scales[1],scales[1].ticks.indexOf(y));
        const color='#174459';
        if (line) lineAxes(area,scales,width,height,labelStride,extension);
        else if (graph) graphAxes(area,scales,width,height,grid.scatter);
        else {
            for (let n=min;n<=max;n++) {
                svg(area,'path',{d:'M0 '+py(n)+'H360M'+px(n)+' 0V360',stroke:n===0?color:'#c2d1d8','stroke-width':n===0?2:1});
                if (360/(max-min)<28 && n%2 && n!==min && n!==max) continue;
                const attrs={'text-anchor':'middle','font-size':16,fill:color};
                svg(area,'text',{...attrs,x:px(n),y:382},n);
                svg(area,'text',{...attrs,x:-20,y:py(n)+5},n);
            }
            svg(area,'text',{x:370,y:py(0)+5,'font-size':19,fill:color},'x');
            svg(area,'text',{x:px(0)-5,y:-12,'font-size':19,fill:color},'y');
        }
        const marks=svg(area,'g',{'pointer-events':'none'});
        const segments=connect && svg(marks,'g',{class:'fp-segments',stroke:'#125c9b','stroke-width':3.5});
        const cross=svg(marks,'path',{stroke:'#b54606','stroke-width':1.8,'stroke-dasharray':'4 4'});
        if (line) cross.classList.add('fp-line-cross');
        const ring=svg(marks,'circle',{r:10,fill:'none',stroke:'#b54606','stroke-width':2.5});
        // Keep both the visual markers and their touch targets stable through
        // a gesture. HTML handles restrict drag capture to placed points.
        const markers=Array.from(labels,(letter,i)=>{
            const group=svg(marks,'g',{});
            if (fixed[i]) svg(group,'rect',{x:-6,y:-6,width:12,height:12,stroke:'white','stroke-width':1.5});
            else svg(group,'circle',{r:6,stroke:'white','stroke-width':1.5});
            const label=svg(group,'text',{'font-size':18,'font-weight':700,
                'paint-order':'stroke',stroke:'white','stroke-width':4},letter);
            const hit=el(frame,'div',null,'fp-handle');
            return {group,label,hit};
        });
        let points=parse(input?.value??initial,grid), index=start, drag=null, cursor;
        const constrain=pair=>pair.map((v,j)=>locks[index][j]??v);
        const origin=scales.map(({ticks})=>ticks.includes(0)?0:ticks[0]);
        const description=scales.map(({label,ticks},j)=>(line?label+'-axis':(j?'y':'x')+' '+label)+' from '+ticks[0]+' to '+
            ticks.at(-1)+' in steps of '+(thousand(ticks[1])-thousand(ticks[0]))/1000).join(', ');
        const history=[];
        const locked=()=>!!input && (globalThis.FigureLocks?.locked(input) ?? (input.matches(':disabled') || input.readOnly));
        const buttons=Array.from(labels,(letter,i)=>{
            const button=el(rail,'button',letter,'fp-point');
            button.disabled=fixed[i];
            button.onclick=()=>{ if (!drag) choose(i); };
            return button;
        });
        const text=pair=>'('+pair.join(', ')+')';
        function draw(message='') {
            const letter=labels[index];
            const pair=points?.[index];
            const disabled=!points || locked();
            const placed=points?.filter((p,i)=>p && !fixed[i]).length || 0;
            const fixedAxis=locks[index].findIndex(n=>n!==null);
            const note=fixedAxis<0?'':' '+(fixedAxis?'y':'x')+' stays at '+locks[index][fixedAxis]+'.';
            frame.style.touchAction=area.style.touchAction=disabled?'auto':'pan-y pinch-zoom';
            area.style.cursor=disabled?'default':'crosshair';
            heading.textContent='Plot '+letter+' · '+placed+' of '+total+' placed';
            status.textContent=points ? (message || letter+(pair?' is at '+text(pair)+'.':' is ready to place.'))+note :
                graph?'Check the pairs below. Use grid values and keep the given coordinates, or choose Start over.':
                    'Check your answer format. Fix the pairs below or choose Start over.';
            if (grid.scatter && pair) {
                const count=points.filter(p=>p && p[0]===pair[0] && p[1]===pair[1]).length;
                if (count>1) status.textContent+=' '+count+' points share this location.';
            }
            if (line && placed===2 && points[0].every((v,j)=>v===points[1][j]))
                status.textContent='A and B coincide. Move one point to draw a line.';
            mark();
            buttons.forEach((btn,i)=>{
                const p=points?.[i] || baseline[i];
                const hint=locks[i].some(v=>v!==null)?text(locks[i].map(v=>v??'—')):'—';
                btn.textContent=labels[i]+' '+(p?text(p):hint)+(fixed[i]?' · Given':'');
                btn.setAttribute('aria-pressed',String(index===i));
            });
            axes.forEach((select,i)=>{
                select.value=cursor[i];
                select.setAttribute('aria-label',(i?'y':'x')+' for '+letter);
                select.disabled=disabled || locks[index][i]!==null;
            });
            place.textContent='Place '+letter;
            place.disabled=disabled;
            clear.disabled=disabled || !pair;
            reset.disabled=locked() || (!!points && !placed && !(graph && input?.value));
            undo.disabled=disabled || !history.length;
            area.setAttribute('aria-label','Coordinate grid, '+(graph?description:min+' to '+max)+'. '+
                letter+' cursor '+text(cursor)+'.'+note+' Arrow keys move. Enter places the point.');
        }
        function mark() {
            const x=px(cursor[0]), y=py(cursor[1]);
            cross.style.display=ring.style.display=points && !locked()?'':'none';
            cross.setAttribute('d','M0 '+y+'H'+width+'M'+x+' 0V'+height);
            ring.setAttribute('cx',x);
            ring.setAttribute('cy',y);
            const preview=graph && drag && (!drag.touch || drag.moved);
            const shown=i=>preview && i===index ? cursor : points?.[i] || baseline[i];
            if (segments) {
                segments.replaceChildren();
                for (let i=1;i<labels.length;i++) {
                    const a=shown(i-1), b=shown(i);
                    if (!a || !b) continue;
                    const ends=[[px(a[0]),py(a[1])],[px(b[0]),py(b[1])]];
                    const clipped=line?extend(ends[0],ends[1],width,height,extension):ends;
                    if (!clipped) continue;
                    const [[x1,y1],[x2,y2]]=clipped;
                    const segment=svg(segments,'line',{x1,y1,x2,y2});
                    if (preview && (index===i || index===i-1)) segment.setAttribute('stroke-dasharray','6 3');
                }
            }
            // Draw the active label last and list all coincident points in the rail.
            markers.forEach(({group,label,hit},i)=>{
                const pair=shown(i);
                group.style.display=pair?'':'none';
                hit.hidden=!pair || !points || locked() || fixed[i];
                if (!pair) return;
                const u=px(pair[0]), v=py(pair[1]);
                group.setAttribute('transform','translate('+u+','+v+')');
                group.setAttribute('fill',i===index?'#a43800':fixed[i]?'#344b5a':'#125763');
                // Label the student's own y-axis point. Never fill in an
                // intercept from the line or expose the expected value.
                const onAxis=line && pair[0]===0 && width>=180;
                if (line) {
                    label.textContent=labels[i]+(onAxis?' '+text(pair):'');
                    label.setAttribute('font-size',onAxis?15:18);
                }
                if (grid.scatter) {
                    // Count the plotted observations only. Nearby dots
                    // still have separate entries and keyboard handles.
                    let count=0,close=false;
                    for (let j=0;j<labels.length;j++) {
                        const other=shown(j);
                        if (!other) continue;
                        if (other[0]===pair[0] && other[1]===pair[1]) count++;
                        else if (Math.hypot(px(other[0])-u,py(other[1])-v)<23) close=true;
                    }
                    label.textContent=count>1?'×'+count:close && i!==index?'':labels[i];
                    const dot=group.querySelector('circle');
                    dot.setAttribute('r',close?2.4:5.5);
                    dot.setAttribute('stroke-width',close?0.7:1.5);
                }
                const left=onAxis && shown(1-i)?.[0]>0;
                if (line) label.setAttribute('text-anchor',left?'end':'start');
                label.setAttribute('x',left?-9:u>=width-10?-20:9);
                label.setAttribute('y',v<=12?21:-9);
                hit.style.left=(u+bounds.left)/bounds.width*100+'%';
                hit.style.top=(v+bounds.top)/bounds.height*100+'%';
                hit.style.zIndex=i===index?'1':'';
            });
            if (marks.lastChild!==markers[index].group) marks.append(markers[index].group);
        }
        function choose(i,message) {
            if (fixed[i]) return;
            index=i;
            cursor=constrain(points?.[index] || origin);
            draw(message);
        }
        let lastValue=input?.value;
        function publish() {
            const value=serialize(points,locks);
            if (input && input.value!==value) {
                lastValue=value;
                input.value=value;
                for (const type of ['input','change']) input.dispatchEvent(new Event(type,{bubbles:true}));
            }
            onChange?.(points.map(p=>p?.slice()||null));
        }
        function commit(next,selected,message) {
            if (locked()) return;
            drag=null;
            if (points) {
                history.push({points,index});
                if (history.length>80) history.shift();
            }
            points=next;
            choose(selected,message);
            publish();
        }
        function setPoint(pair) {
            if (!points || locked() || fixed[index]) return;
            if (pair) pair=constrain(pair);
            // A repeated Enter or a drag back to the same tick must not
            // consume Undo or send a second answer to the host.
            if (pair && points[index]?.every((v,j)=>v===pair[j])) return choose(index);
            const next=points.slice();
            next[index]=pair;
            const advance=!next.every(Boolean) && !points[index] && pair;
            const selected=advance?next.findIndex(p=>!p):index;
            const report=labels[index]+(pair?' placed at '+text(pair):' cleared')+'.';
            commit(next,selected,report+(advance?' Next, plot '+labels[selected]+'.':''));
        }
        axes.forEach(select=>select.onchange=()=>{
            if (drag || locked() || !points) return;
            cursor=constrain(axes.map((input,j)=>scales[j].ticks[input.selectedIndex]??cursor[j]));
            draw('Ready to place '+labels[index]+' at '+text(cursor)+'.');
        });
        place.onclick=()=>setPoint(cursor.slice());
        clear.onclick=()=>setPoint(null);
        undo.onclick=()=>{
            if (!history.length || locked()) return;
            drag=null;
            const last=history.pop();
            points=last.points;
            choose(last.index,'Last move undone.');
            publish();
        };
        reset.onclick=()=>commit(parse(initial,grid) || blank(grid),start,teacher?'Starting points restored.':'Grid cleared.');
        // Reverse tabbing to a focusable SVG can leave it above a scrolled
        // dialog in WebKit. Wait for native focus scrolling to finish and
        // check clipping by the viewport and any scrollable ancestors.
        area.onfocus=()=>{
            if (drag || !area.matches(':focus-visible') || !globalThis.IntersectionObserver) return;
            const observer=new IntersectionObserver(([entry])=>{
                observer.disconnect();
                if (document.activeElement!==area || drag || !area.matches(':focus-visible')) return;
                const {boundingClientRect:rect,intersectionRect:seen}=entry;
                if (seen.height<rect.height-1 || seen.width<rect.width-1) {
                    frame.scrollIntoView({block:'center',inline:'nearest'});
                }
            });
            observer.observe(frame);
        };
        area.onkeydown=e=>{
            if (!points || locked() || drag || e.ctrlKey || e.metaKey || e.altKey) return;
            const steps={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,1],ArrowDown:[0,-1]};
            if (Object.hasOwn(steps,e.key)) {
                e.preventDefault();
                cursor=constrain(cursor.map((v,i)=>{
                    const {ticks}=scales[i];
                    return ticks[ticks.indexOf(v)+steps[e.key][i]]??v;
                }));
                draw(labels[index]+' cursor '+text(cursor)+'. Enter to place.');
            } else if (e.key==='Enter' || e.key===' ') {
                e.preventDefault();
                if (!e.repeat) setPoint(cursor.slice());
            } else if (e.key==='Escape') choose(index);
        };
        function position(e) {
            const matrix=screenMatrix(area);
            if (!matrix) return null;
            const {x,y}=new DOMPoint(e.clientX,e.clientY).matrixTransform(matrix.inverse());
            const margin=openFrame?1:10;
            if (x< -margin || x>width+margin || y< -margin || y>height+margin) return null;
            return drag?.offset?[x+drag.offset[0],y+drag.offset[1]]:[x,y];
        }
        function snap([x,y]) {
            return scales.map(({ticks},j)=>{
                const f=Math.min(1,Math.max(0,j?(height-y)/height:x/width));
                return ticks[Math.round(f*(ticks.length-1))];
            });
        }
        frame.onpointerdown=e=>{
            if (locked() || !points || drag || !e.isPrimary || e.button!==0) return;
            const pos=position(e);
            if (!pos) return;
            const start=snap(pos);
            const touch=e.pointerType==='touch';
            let handle=markers.findIndex(m=>m.hit===e.target);
            const atStart=p=>p && p[0]===start[0] && p[1]===start[1];
            let exact=atStart(points[index])?index:points.findIndex((p,i)=>!fixed[i] && atStart(p));
            if (graph && exact<0 && points.some((p,i)=>fixed[i] && atStart(p))) return;
            if (graph && exact<0) {
                // On dense scales a marker can reach beyond half a tick. A
                // tap on that visible edge selects it, while the larger
                // transparent drag handles still allow adjacent empty taps.
                let best=Infinity, nearest=-1;
                points.forEach((pair,i)=>{
                    if (!pair) return;
                    const distance=Math.hypot(px(pair[0])-pos[0],py(pair[1])-pos[1]);
                    if (distance<best || (distance===best && i===index)) {
                        best=distance;
                        nearest=i;
                    }
                });
                const radius=grid.scatter?Math.min(6.75,at(scales[0],1)/2,at(scales[1],1)/2):
                    halfUnits?Math.min(6.75,at(scales[0],1)/2):6.75;
                if (best<=radius) {
                    if (fixed[nearest]) return;
                    exact=nearest;
                }
                if (handle>=0 && !fixed[nearest]) handle=nearest;
            }
            if ((handle>=0 || graph) && exact>=0) handle=exact;
            frame.setPointerCapture(e.pointerId);
            drag={id:e.pointerId,before:cursor,previous:index,handle,exact,touch,x:e.clientX,y:e.clientY,moved:false};
            if (graph && exact>=0) {
                const pair=points[exact];
                drag.origin=[px(pair[0]),py(pair[1])];
                drag.offset=drag.origin.map((v,j)=>v-pos[j]);
            }
            if (!touch) {
                if (graph && exact>=0) index=exact;
                cursor=constrain(drag.origin?points[exact]:start);
                draw('Release to place '+labels[index]+' at '+text(cursor)+'.');
            }
        };
        function moved(e,pos) {
            // One tick may be under seven CSS pixels. Reduce the threshold
            // only when the gesture began on a plotted graph point. Keep a
            // small dead zone past the halfway mark to reject touch jitter.
            if (Math.hypot(e.clientX-drag.x,e.clientY-drag.y)>7 ||
                (drag.origin && pos && pos.some((v,j)=>
                    Math.abs(v-drag.origin[j])>0.6*at(scales[j],1)))) drag.moved=true;
            return drag.moved;
        }
        frame.onpointermove=e=>{
            if (drag?.id!==e.pointerId) return;
            const pos=position(e), moving=moved(e,pos);
            if ((drag.touch && (!moving || drag.handle<0)) || (drag.origin && !moving)) return;
            const previous=index;
            if (drag.handle>=0 && moving) index=drag.handle;
            const p=pos && constrain(snap(pos));
            if (p && (previous!==index || p.join()!==cursor.join())) {
                cursor=p;
                draw('Release to place '+labels[index]+' at '+text(cursor)+'.');
            }
        };
        frame.onpointerup=e=>{
            if (drag?.id!==e.pointerId) return;
            const pos=position(e);
            if (!pos || locked()) return cancel(e);
            const moving=moved(e,pos);
            if (graph && drag.exact>=0 && !moving) {
                const {exact,previous}=drag;
                drag=null;
                // A mouse press temporarily selects the touched point for
                // a drag. A click instead fills the previously empty row.
                if (grid.scatter && !points[previous]) {
                    index=previous;
                    return setPoint(points[exact].slice());
                }
                return choose(exact);
            }
            if (moving) {
                if (drag.handle>=0) index=drag.handle;
                else if (drag.touch) return cancel(e);
            }
            drag=null;
            setPoint(snap(pos));
        };
        function cancel(e) {
            if (drag?.id!==e.pointerId) return;
            const silent=drag.touch && drag.handle<0;
            cursor=drag.before;
            index=drag.previous;
            drag=null;
            if (!silent) draw('Move cancelled.');
        }
        frame.onpointercancel=frame.onlostpointercapture=cancel;
        // On a first mount or a fresh teacher trial, resume at the first
        // missing letter. Printed givens are already filled.
        function resume() {
            const missing=points?.indexOf(null)??-1;
            choose(!teacher && missing>=0?missing:start);
        }
        if (input) {
            const sync=event=>{
                // A blur after typing fires change with the same value. Replacing
                // button text mid-click can swallow the next selection in WebKit.
                const resetTrial=event?.type==='stemstudio:trialreset';
                if (!resetTrial && event?.type && input.value===lastValue) return;
                lastValue=input.value;
                drag=null;
                points=parse(input.value,grid);
                history.length=0;
                if (resetTrial) resume();
                else choose(index);
            };
            for (const name of ['input','change','stemstudio:trialreset']) input.addEventListener(name,sync);
            if (globalThis.FigureLocks) globalThis.FigureLocks.watch(input,sync);
            else new MutationObserver(sync).observe(input,{attributes:true,attributeFilter:['disabled','readonly']});
        }
        resume();
        return {
            read:()=>points?.map(p=>p?.slice()||null),
            choose(i) {
                if (!drag && Number.isInteger(i) && i>=0 && i<labels.length) choose(i);
            }
        };
    }
    function attach(host,input,spec) {
        if (host && input && !host.querySelector('.fp-board')) mount(host,spec,{input});
    }
    globalThis.FigurePoints={valid,encode,decode,mount,attach};
    globalThis.figurelineStart=(id,qn,xmax,ymax,labelStride,subdivisions,openFrame)=>{
        const spec={labels:'AB',line:[xmax,ymax]};
        if (labelStride!==undefined && labelStride!==null) spec.labelStride=labelStride;
        if (subdivisions!==undefined) spec.subdivisions=subdivisions;
        if (openFrame===1) spec.openFrame=true;
        attach(document.getElementById(id),document.getElementById('qn'+qn),spec);
    };
    globalThis.figurepointsStart=(id,qn,labels,min,max,graph)=>attach(document.getElementById(id),
        document.getElementById('qn'+qn),graph===undefined?{labels,min,max}:{labels,graph});
})();
