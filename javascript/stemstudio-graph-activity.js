// Shared with the offline Figure Studio editor. Only publicGraph(item) may
// reach a reader. A model solution and its scoring policy are teacher data.
const letters='ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const methods=[['y','Y only · show X'],['x','X only · show Y'],['both','Both coordinates'],['given','Given point']];
const policies=[['point','By point'],['axis','By coordinate'],['all','All or nothing']];
const given=lock=>lock.every(v=>v!==null);
const role=([x,y])=>x===null?(y===null?'both':'x'):(y===null?'y':'given');
function lockFor(mode,[x,y]) {
    return [mode==='given'||mode==='y'?x:null,mode==='given'||mode==='x'?y:null];
}
function ticks({min,max,step,divisions}) {
    const start=Math.round(min*1000),delta=Math.round(step*1000)/divisions;
    return Array.from({length:1+(Math.round(max*1000)-start)/delta},(_,i)=>(start+i*delta)/1000);
}
// Work in tick indices. Subtracting decimal limits can move a midpoint
// just below the half-tick boundary and grade the two axes differently.
export function rescaleGraphValue(value,from,to) {
    const before=ticks(from),after=ticks(to);
    const index=before.indexOf(value);
    if (index<0) return undefined;
    return after[Math.round(index*(after.length-1)/(before.length-1))];
}
function axis({label,min,max,step,divisions}) {
    return {label,min,max,step,divisions};
}
export function validGraphQuestion(item) {
    if (!item || item.type!=='figurepoints' || item.diagram!=null || item.figure || item.pin ||
        item.variants || !item.graph || !policies.some(([id])=>id===item.scoring) ||
        !globalThis.FigurePoints.valid(item) || !Array.isArray(item.targets) ||
        item.targets.length!==item.labels.length) return false;
    const {graph,targets}=item;
    const grid=[ticks(graph.x),ticks(graph.y)];
    for (const [i,target] of targets.entries()) {
        if (!Array.isArray(target) || target.length!==3 ||
            !Number.isInteger(target[2]) || target[2]<1 || target[2]>100 ||
            grid.some((values,d)=>!values.includes(target[d]) ||
                (graph.locks[i][d]!==null && graph.locks[i][d]!==target[d]))) return false;
    }
    return true;
}

export function publicGraph(item) {
    if (!validGraphQuestion(item)) throw Error('Check graph settings and fixed coordinates.');
    const {labels,graph}=item;
    const data={x:axis(graph.x),y:axis(graph.y),locks:graph.locks.map(([x,y])=>[x,y])};
    if (Object.hasOwn(graph,'connect')) data.connect=graph.connect;
    return {labels,graph:data};
}

export function newGraphQuestion() {
    return {type:'figurepoints',labels:'ABCD',points:1,scoring:'point',
        prompt:'A planter starts with a 4 cm seedling. It grows 2 cm each week for two weeks. Then its height stays the same for a week. Plot the heights at the ends of weeks 1, 2 and 3.',
        graph:{x:{label:'Time (weeks)',min:0,max:4,step:1,divisions:1},
            y:{label:'Height (cm)',min:0,max:10,step:2,divisions:2},
            locks:[[0,4],[1,null],[2,null],[3,null]]},
        targets:[[0,4,1],[1,6,1],[2,8,1],[3,8,1]]};
}

// Drawings can preserve finer grids than the student plotting surface.
// Mirror FigurePoints.scale in thousandths, including across zero.
export function graphPlotLimit(chart) {
    if (chart.x?.clockLabels) return {key:'x',message:'Keep this clock graph as an image. Graded plotting needs numeric axes. To ask students to plot the journey, create a separate graph with elapsed minutes.'};
    const over=[];
    for (const key of ['x','y']) {
        const {min,max,step,divisions}=chart[key];
        const count=(Math.round(max*1000)-Math.round(min*1000))/Math.round(step*1000)*divisions;
        if (Number.isInteger(count) && count>40) over.push({key,count});
    }
    if (!over.length) return null;
    const totals=over.map(({key,count})=>count+' on '+key.toUpperCase()).join(' and ');
    return {key:over[0].key,message:'Graded graphs allow up to 40 spaces per axis. This drawing has '+totals+
        '. Keep the drawing as an image, or open “Scales and labels” in the line graph editor. Reduce “Spaces” or increase “Count by” so every point still lands on a tick.'};
}

// Reuse single-letter labels where the original drawing supplies all of
// them unambiguously. Do not carry across worksheet answers or instructions.
export function graphQuestionFromDrawing(model,mode='y') {
    if (!['x','y','both'].includes(mode) || !Array.isArray(model?.points) ||
        model.points.length<2 || model.points.length>12)
        throw Error('Use 2 to 12 vertices for a graded line graph.');
    const limit=graphPlotLimit(model);
    if (limit) throw Error(limit.message);
    const {x,y,points}=model;
    const names=points.map(p=>p.label?.trim());
    const labels=names.every(n=>typeof n==='string' && /^[A-Z]$/.test(n)) && new Set(names).size===points.length ?
        names.join(''):letters.slice(0,points.length);
    const targets=points.map(p=>[p.x,p.y,1]);
    const item={type:'figurepoints',labels,points:1,scoring:'point',prompt:'',targets,
        graph:{x:axis(x),y:axis(y),locks:targets.map(pair=>lockFor(mode,pair))}};
    if (!validGraphQuestion(item))
        throw Error('Each vertex must land on a tick. Adjust the scales within 40 spaces per axis or keep the drawing as an image.');
    return item;
}

// Local rehearsal only. MyOpenSTEM uses the server-side grader on submission.
export function graphCredit(item,answer) {
    const result={earned:0,total:0,rows:[]};
    const all=item.scoring==='all';
    item.targets.forEach((target,i)=>{
        const free=[0,1].filter(d=>item.graph.locks[i][d]===null);
        if (!free.length) { result.rows.push(null); return; }
        const pair=answer?.[i];
        const valid=pair && item.graph.locks[i].every((v,d)=>v===null || v===pair[d]);
        const hits=valid?free.filter(d=>target[d]===pair[d]).length:0;
        const part=hits===free.length?1:item.scoring==='axis'?hits/free.length:0;
        const weight=all?1:target[2];
        result.earned+=weight*part;
        result.total+=weight;
        result.rows.push(part);
    });
    if (all && result.earned<result.total) result.earned=0;
    return result;
}

function add(parent,tag,text,cls) {
    const node=document.createElement(tag);
    if (text!=null) node.textContent=text;
    if (cls) node.className=cls;
    if (tag==='button') node.type='button';
    parent.append(node);
    return node;
}
function select(parent,title,options,value,aria=title) {
    const node=add(add(parent,'label',title),'select');
    node.setAttribute('aria-label',aria);
    for (const [key,name] of options) node.add(new Option(name,key));
    node.value=String(value);
    return node;
}
function btn(parent,text,fn) {
    const b=add(parent,'button',text);
    b.onclick=fn;
    return b;
}
function styles() {
    if (document.querySelector('style[data-graph-activity]')) return;
    const style=add(document.head,'style');
    style.dataset.graphActivity='';
    style.textContent=[
        '.ga-root{min-width:0;line-height:1.45;overflow-wrap:anywhere}',
        '.ga-root [hidden]{display:none!important}',
        '.ga-row,.ga-work{display:flex;align-items:center;flex-wrap:wrap;gap:.6rem;margin:.4rem 0}',
        '.ga-work{align-items:flex-start;gap:1rem}',
        '.ga-plot{flex:1.2 1 22rem;min-width:0}',
        '.ga-rules{flex:1 1 20rem;min-width:0}',
        '.ga-root label{display:block;min-width:0;flex:1 1 5rem;font-size:.92rem;margin:0}',
        '.ga-root .ga-mode{flex-basis:11rem}',
        '.ga-root input,.ga-root select,.ga-root button{min-width:0;max-width:100%;min-height:44px;white-space:normal;box-sizing:border-box}',
        '.ga-root input,.ga-root select{display:block;width:100%;font:inherit;padding:.4rem}',
        '.ga-root .ga-target{border-top:1px solid #bbcbd2;padding:.55rem 0}',
        '.ga-root .ga-warning:not(:empty){color:#743600;background:#fff1df;border-radius:.4rem;padding:.5rem}',
        '.ga-root small{display:block;line-height:1.5;margin:.35rem 0}',
        '.ga-root .ga-total{font-weight:600;margin:.7rem 0}',
        '.ga-root summary{cursor:pointer;min-height:2rem;padding-top:.35rem}',
        '.ga-root :focus-visible{outline:3px solid #ab4908;outline-offset:2px}'
    ].join('\n');
}

export function graphEditor(host,item,changed,promptInput,pointsInput,pendingChanged) {
    if (!validGraphQuestion(item)) throw Error('Check the graph before editing.');
    styles();
    const player=globalThis.FigurePoints;
    const root=add(host,'div',null,'ga-root');
    const top=add(root,'div',null,'ga-row');
    const heading=add(top,'strong');
    const toggle=btn(top,'Try as a student',()=>{
        if (!preview && scaleDirty()) return showPending();
        preview=!preview;
        render();
    });
    const warning=add(root,'div',null,'ga-warning');
    warning.setAttribute('role','alert');
    const work=add(root,'div',null,'ga-work');
    const plot=add(work,'div',null,'ga-plot');
    const boardHost=add(plot,'div');
    const report=add(plot,'div',null,'ga-total');
    report.setAttribute('role','status');
    const side=add(work,'div',null,'ga-rules');
    const intro=add(side,'p');
    const plotStyle=select(side,'Show points',[['join','Join in order'],['separate','Points only']],
        item.graph.connect===false?'separate':'join');
    const method=select(side,'Scoring',policies,item.scoring);
    const rule=add(side,'small');
    const scales=add(side,'details');
    add(scales,'summary','Edit scales and units');
    const settings=add(scales,'div');
    const scaleError=add(scales,'div',null,'ga-warning');
    scaleError.setAttribute('role','alert');
    const commands=add(scales,'div',null,'ga-row');
    const rows=add(side,'div');
    const insert=btn(side,'Add point',()=>{
        if (scaleDirty()) return showPending();
        if (item.labels.length>=12) return;
        const name=[...letters].find(c=>!item.labels.includes(c));
        const {graph,targets}=item;
        const last=targets.at(-1);
        const values=ticks(graph.x);
        const next=values.find(v=>v>last[0])??values.find(v=>!targets.some(p=>p[0]===v))??last[0];
        const pair=[next,last[1],1];
        const kind=role(graph.locks.at(-1));
        graph.locks.push(lockFor(kind==='given'?'both':kind,pair));
        targets.push(pair);
        item.labels+=name;
        edited();
        render(item.labels.length-1,true);
    });
    let preview=false,board,controls=[],editAxes=[],signature='',attempt;
    const gradeable=()=>item.graph.locks.filter(lock=>!given(lock)).length;
    const note='Check that the question still matches the graph and gives students enough information.';
    const format=n=>String(Number(n.toFixed(4)));
    function edited() {
        warning.textContent=note;
        changed();
        root.dispatchEvent(new Event('studio-plot-change',{bubbles:true}));
    }
    function updateReport() {
        if (!preview) {
            const active=gradeable();
            const sum=item.targets.reduce((n,t,i)=>n+(given(item.graph.locks[i])?0:t[2]),0);
            report.textContent=active+' graded · '+(item.labels.length-active)+' given'+
                (item.scoring==='all'?' · All or nothing':' · '+sum+' total shares');
            rule.textContent=item.scoring==='all'?'Every required coordinate must be right for any credit.':
                item.scoring==='axis'?'Split each point’s shares equally between its missing coordinates.':
                'Earn a point’s shares when all of its missing coordinates are right.';
            const points=Number(pointsInput?.value??item.points);
            for (const [i,c] of controls.entries()) {
                const fixed=given(item.graph.locks[i]);
                c.share.disabled=item.scoring==='all'||fixed;
                c.kind.querySelector('[value="given"]').disabled=!fixed && active===1;
                c.remove.disabled=item.labels.length===2 || (!fixed && active===1);
                c.value.textContent=fixed?'Given · no credit':item.scoring==='all'?'Required':
                    format(item.targets[i][2]/sum*100)+'%'+(points>0?' · '+format(points*item.targets[i][2]/sum)+' pts':'');
                c.x.value=item.targets[i][0];
                c.y.value=item.targets[i][1];
            }
        } else {
            const result=graphCredit(item,attempt);
            // The course rounds earned credit to four decimal places before
            // displaying it as a percentage. Keep integer shares until then.
            const percent=Math.round(10000*result.earned/result.total)/100;
            report.textContent='Trial score '+percent+'% · '+result.rows.map((score,i)=>
                item.labels[i]+' '+(score===null?'given':score===1?'correct':score===0.5?'half credit':'no credit')).join(' · ');
        }
    }
    function renderBoard(index=0) {
        boardHost.replaceChildren();
        const spec=publicGraph(item);
        if (!preview) spec.graph.locks=Array.from(item.labels,()=>[null,null]);
        const initial=preview?'':player.encode(item.targets.map(p=>p.slice(0,2)));
        board=player.mount(boardHost,spec,{initial,teacher:!preview,onChange:pairs=>{
            if (preview) attempt=pairs;
            else {
                for (const [i,pair] of pairs.entries()) {
                    if (!pair) continue;
                    replace(i,pair);
                }
                edited();
            }
            updateReport();
        }});
        if (preview) attempt=board.read();
        else board.choose(index);
        updateReport();
    }
    function replace(i,[x,y]) {
        item.targets[i]=[x,y,item.targets[i][2]];
        item.graph.locks[i]=lockFor(role(item.graph.locks[i]),item.targets[i]);
    }
    function render(index=0,focus=false) {
        heading.textContent=preview?'Student trial':'Model answer';
        toggle.textContent=preview?'Back to model':'Try as a student';
        toggle.setAttribute('aria-pressed',String(preview));
        side.hidden=preview;
        if (!preview) {
            intro.textContent='Move points in the model, or edit the coordinates below. '+
                (item.graph.connect===false?'Points are shown separately. ':'The line connects them in the order shown. ')+
                'Choose which values students supply.';
            const {x,y}=item.graph;
            const opts=a=>ticks(a).map(n=>[n,n]);
            controls=[];
            rows.replaceChildren();
            for (const [i,name] of [...item.labels].entries()) {
                const group=add(rows,'div',null,'ga-target');
                const header=add(group,'div',null,'ga-row');
                const pick=btn(header,'Point '+name,()=>{
                    board.choose(i);
                    boardHost.querySelector('svg')?.focus();
                });
                const value=add(header,'strong');
                const line=add(group,'div',null,'ga-row');
                const a=select(line,'X',opts(x),item.targets[i][0],name+' X');
                const b=select(line,'Y',opts(y),item.targets[i][1],name+' Y');
                const kind=select(line,'Grade',methods,role(item.graph.locks[i]),name+' grade');
                kind.parentElement.className='ga-mode';
                const share=select(line,'Shares',Array.from({length:100},(_,j)=>[j+1,j+1]),item.targets[i][2],name+' shares');
                const remove=btn(line,'Remove '+name,()=>{
                    if (remove.disabled) return;
                    if (scaleDirty()) return showPending();
                    item.targets.splice(i,1);
                    item.graph.locks.splice(i,1);
                    item.labels=item.labels.slice(0,i)+item.labels.slice(i+1);
                    edited();
                    render(Math.min(i,item.labels.length-1),true);
                });
                a.onchange=b.onchange=()=>{
                    replace(i,[Number(a.value),Number(b.value)]);
                    edited();
                    renderBoard(i);
                };
                kind.onchange=()=>{
                    if (kind.value==='given' && !given(item.graph.locks[i]) && gradeable()===1) {
                        kind.value=role(item.graph.locks[i]);
                        return;
                    }
                    item.graph.locks[i]=lockFor(kind.value,item.targets[i]);
                    edited();
                    updateReport();
                };
                share.onchange=()=>{
                    item.targets[i][2]=Number(share.value);
                    edited();
                    updateReport();
                };
                controls.push({x:a,y:b,kind,share,remove,pick,value});
            }
            insert.disabled=item.labels.length===12;
            if (focus) controls[index].pick.focus();
        }
        renderBoard(index);
    }

    function buildScales() {
        const hadEdits=!!signature && scaleDirty();
        settings.replaceChildren();
        editAxes=['x','y'].map(id=>{
            const data=item.graph[id],row=add(settings,'div',null,'ga-row');
            const values={};
            for (const [key,title] of [['label','label and units'],['min','minimum'],['max','maximum'],['step','major step'],['divisions','subdivisions']]) {
                const label=add(row,'label',id.toUpperCase()+' '+title);
                const input=add(label,'input');
                input.value=data[key];
                if (key==='label') { input.maxLength=26; label.style.flexBasis='100%'; }
                else input.inputMode=key==='divisions'?'numeric':'decimal';
                values[key]=input;
            }
            return values;
        });
        add(settings,'small','Each major step has 1–10 equal subdivisions. Use up to 20 major steps on X, 14 on Y and 40 small steps per axis. Choose Apply scales to save these settings.');
        signature=scaleState();
        scaleError.textContent='';
        if (hadEdits) pendingChanged?.(false);
    }
    function scaleState() {
        return JSON.stringify(editAxes.map(fields=>Object.values(fields).map(n=>n.value)));
    }
    function scaleDirty() {return scaleState()!==signature;}
    function showPending() {
        scales.open=true;
        scaleError.textContent='Apply or discard changes to the scales first.';
        apply.focus();
    }
    function setScale(remap) {
        const spec=publicGraph(item);
        const old=spec.graph;
        const next={locks:old.locks.map(()=>[null,null])};
        if (Object.hasOwn(old,'connect')) next.connect=old.connect;
        for (const [i,id] of ['x','y'].entries()) {
            const {label,...rest}=editAxes[i];
            const scale={label:label.value.trim().replace(/\s+/g,' ')};
            for (const [key,input] of Object.entries(rest)) {
                const value=input.value.trim().replace(/^−/,'-');
                scale[key]=/^[+-]?(?:\d{1,5}(?:\.\d{1,3})?|\.\d{1,3})$/.test(value)?Number(value):NaN;
            }
            next[id]=scale;
        }
        if (!player.valid({labels:spec.labels,graph:next})) {
            scaleError.textContent='Check both labels, increasing limits, whole intervals and equal subdivisions. Use up to three decimal places.';
            return;
        }
        const targets=item.targets.map(([x,y,w])=>{
            const point=[x,y,w];
            if (remap) for (const [j,id] of ['x','y'].entries()) {
                point[j]=rescaleGraphValue(point[j],old[id],next[id]);
            }
            return point;
        });
        next.locks=targets.map((p,i)=>lockFor(role(old.locks[i]),p));
        if (!validGraphQuestion({...item,graph:next,targets})) {
            scaleError.textContent='At least one point falls off the new grid. Adjust the limits or steps, or choose Rescale points to move every point proportionally.';
            return;
        }
        if (remap && !confirm('Move the model and the given values to the nearest ticks at the same relative positions? Check the new values against your instructions.')) return;
        item.graph=next;
        item.targets=targets;
        edited();
        buildScales();
        render();
        apply.focus();
    }
    const apply=btn(commands,'Apply scales',()=>setScale(false));
    btn(commands,'Rescale points',()=>setScale(true));
    btn(commands,'Discard scale changes',()=>{buildScales();apply.focus();});
    plotStyle.onchange=()=>{
        if (plotStyle.value==='separate') item.graph.connect=false;
        else delete item.graph.connect; // Default on existing files.
        edited();
        render();
    };
    method.onchange=()=>{item.scoring=method.value;edited();updateReport();};
    settings.oninput=()=>{
        scaleError.textContent='';
        pendingChanged?.(scaleDirty());
    };
    function bind(prompt,points) {
        pointsInput=points;
        pointsInput?.addEventListener('input',updateReport);
        prompt?.addEventListener('input',()=>{warning.textContent='';});
        if (board) updateReport();
    }
    bind(promptInput,pointsInput);
    buildScales();
    render();
    return {root,bind,pending:scaleDirty,check:()=>{if (scaleDirty()) {showPending();return false;}return true;}};
}
