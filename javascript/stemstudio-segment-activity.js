// Shared by the worksheet and offline book editors. A segment question is
// independent of the exercise or diagram it came from. Only the displayed
// line and the number of selections allowed belong in a public activity.
const letters='ABCDEFGHIJKLMNOPQRSTUVWXYZ';
const axis=({label,min,max,step,divisions})=>({label,min,max,step,divisions});
const segment=(labels,i)=>labels.slice(i-1,i+1);
const player=()=>globalThis.FigureSegments;
export function publicSegments({labels,graph}) {
    if (!player()?.valid({labels,graph})) throw Error('Check the line and its axis scales.');
    const {x,y,pick,vertices}=graph;
    return {labels,graph:{mode:'segments',pick,x:axis(x),y:axis(y),vertices:vertices.map(([x,y])=>[x,y])}};
}

export function validSegmentQuestion(item) {
    if (!item || item.type!=='figurepoints' || ['min','max','pin','diagram','figure','variants'].some(k=>Object.hasOwn(item,k)) ||
        !player()?.valid({labels:item.labels,graph:item.graph}) || !['all','segment'].includes(item.scoring) ||
        !Array.isArray(item.targets) || !item.targets.length ||
        item.graph.pick==='one' && item.targets.length!==1) return false;
    let last=0;
    for (const target of item.targets) {
        if (!Array.isArray(target) || target.length!==2) return false;
        const [i,w]=target;
        if (!Number.isInteger(i) || i<=last || i>=item.labels.length ||
            !Number.isInteger(w) || w<1 || w>100 || item.scoring==='all' && w!==1) return false;
        last=i;
    }
    return true;
}

export function newSegmentQuestion() {
    return {type:'figurepoints',prompt:'The graph shows the distance a walker has travelled. Select every segment where the walker is moving at the fastest speed.',
        points:1,labels:'ABCDEF',scoring:'segment',targets:[[1,1],[4,1]],
        graph:{mode:'segments',pick:'many',x:{label:'Time (min)',min:0,max:10,step:2,divisions:2},
            y:{label:'Distance (m)',min:0,max:100,step:20,divisions:2},
            vertices:[[0,0],[2,40],[4,40],[6,60],[8,100],[10,100]]}};
}

export function segmentsFromPlot(item) {
    if (!item?.graph || item.graph.connect===false || !Array.isArray(item.targets))
        throw Error('Use a connected line graph to ask about segments.');
    const {x,y}=item.graph;
    const graph={mode:'segments',pick:'many',x:axis(x),y:axis(y),vertices:item.targets.map(([x,y])=>[x,y])};
    if (!player()?.valid({labels:item.labels,graph}))
        throw Error('Use 3 to 12 labeled points on the grid, with each point farther right than the last.');
    return {type:'figurepoints',points:1,...publicSegments({labels:item.labels,graph}),targets:[],prompt:'',scoring:'all'};
}

// Keep integer shares until the last calculation. Rounding a third to
// 0.3333 before applying the point value would lose credit on large tasks.
function segmentShares(item,selected) {
    if (!validSegmentQuestion(item) || !Array.isArray(selected) || !selected.length ||
        selected.length!==new Set(selected).size || item.graph.pick==='one' && selected.length>1) return [0,1];
    const key=new Map(item.targets);
    if (selected.some(i=>!key.has(i))) return [0,1];
    if (item.scoring==='all') return [+(selected.length===key.size),1];
    const earned=selected.reduce((n,i)=>n+key.get(i),0);
    const sum=item.targets.reduce((n,[,w])=>n+w,0);
    return [earned,sum];
}

export function segmentCredit(item,selected) {
    const [earned,total]=segmentShares(item,selected);
    return earned/total;
}

function add(parent,tag,text,cls) {
    const el=parent.ownerDocument.createElement(tag);
    if (text) el.textContent=text;
    if (cls) el.className=cls;
    parent.append(el);
    return el;
}
function press(parent,name,fn) {
    const el=add(parent,'button',name);
    el.type='button';
    el.onclick=fn;
    return el;
}
function control(parent,label,tag,initial,choices) {
    const wrap=add(parent,'label',label);
    const el=add(wrap,tag);
    if (choices) for (const [value,text] of choices) add(el,'option',text).value=value;
    el.value=String(initial);
    return el;
}
function warn(status,text,field) {
    status.textContent=text;
    field.focus({preventScroll:true});
    field.scrollIntoView({block:'center'});
}
function applyStyle(root) {
    add(root,'style',[
        '.segedit{min-width:0;max-width:100%;overflow-wrap:anywhere}',
        '.segedit .segfields{display:flex;flex-wrap:wrap;align-items:end;gap:.65rem;margin:.65rem 0}',
        '.segedit .segfields label{flex:1 1 9em;display:grid;gap:.25rem;min-width:0}',
        '.segedit :is(select,input,textarea){font-size:max(16px,1em);max-width:100%;min-width:0;box-sizing:border-box}',
        '.segedit :is(button,select,input){min-height:44px}',
        '.segedit .segtable{display:grid;grid-template-columns:minmax(3em,.6fr) minmax(4em,1fr) minmax(4em,1fr);gap:.45rem}',
        '.segedit .segtable label{display:grid;min-width:0;gap:.17rem}',
        '.segedit [role=alert]:not(:empty){border-inline-start:4px solid currentColor;font-weight:600;padding:.4rem .65rem}',
        '.segedit details{padding-block:.5rem;margin-block:.6rem}',
        '.segedit summary{padding-block:.55rem;cursor:pointer;font-weight:650}',
        '.segedit [hidden]{display:none!important}',
        '.segedit .segprompt{white-space:pre-wrap}',
        '.segedit .segkey{font-variant-numeric:tabular-nums;font-weight:650}'
    ].join('\n'));
}

// Stage edits to the scale and vertices as a single transaction. The old
// question stays usable until every new coordinate is valid and on a tick.
function dataEditor(host,item,onApply) {
    const root=add(host,'details');
    const heading=add(root,'summary','Edit axes and vertices');
    add(root,'p','Use a different capital letter for each point. Enter points from left to right. Each point must lie on a tick. Applying a changed graph clears the key so you can check it again.');
    const body=add(root,'div');
    const controls=add(root,'div',null,'segfields');
    const addPoint=press(controls,'Add vertex',()=>{
        row([letters.split('').find(s=>!cells.some(c=>c[0].value===s)),'','']);
        update();
        cells.at(-1)[1].focus();
    });
    const remove=press(controls,'Remove last vertex',()=>{
        if (cells.length<=3) return;
        cells.pop().forEach(el=>el.parentElement.remove());
        update();
        if (remove.disabled) addPoint.focus();
    });
    const status=add(root,'div');
    status.setAttribute('role','alert');
    const actions=add(root,'div',null,'segfields');
    const apply=press(actions,'Apply graph changes',commit);
    const discard=press(actions,'Discard graph changes',()=>{reset();heading.focus();});
    let inputs,cells,table,clean;
    function row(values) {
        const inputs=values.map((v,j)=>{
            const el=control(table,['Letter','X','Y'][j]+' '+(cells.length+1),'input',v);
            if (!j) {el.maxLength=1;el.autocapitalize='characters';}
            else el.inputMode='decimal';
            return el;
        });
        cells.push(inputs);
    }
    const snapshot=()=>JSON.stringify([...body.querySelectorAll('input')].map(e=>e.value));
    const dirty=()=>clean!==snapshot();
    function update() {
        addPoint.disabled=cells.length>=12;
        remove.disabled=cells.length<=3;
        apply.disabled=discard.disabled=!dirty();
        status.textContent='';
    }
    body.addEventListener('input',update);
    function reset() {
        body.replaceChildren();
        inputs=['x','y'].map(key=>{
            const a=item.graph[key];
            const label=key.toUpperCase();
            const fields=add(body,'div',null,'segfields');
            return Object.entries({label:'axis label',min:'minimum',max:'maximum',step:'major step',divisions:'spaces per step'})
                .map(([name,title])=>{
                    const el=control(fields,label+' '+title,'input',a[name]);
                    if (name==='label') el.maxLength=52;
                    else el.inputMode=name==='divisions'?'numeric':'decimal';
                    return el;
                });
        });
        table=add(body,'div',null,'segtable');
        cells=[];
        item.graph.vertices.forEach(([x,y],i)=>row([item.labels[i],x,y]));
        clean=snapshot();
        update();
    }
    function coordinate(el) {
        const text=el.value.trim().replace(/^−/,'-');
        if (!/^[+-]?(?:\d+\.?\d{0,3}|\.\d{1,3})$/.test(text) || Math.abs(+text)>99999.999)
            throw {el,message:'Use a number from −99999.999 to 99999.999 with up to three decimal places.'};
        return Number(text);
    }
    function commit() {
        const graph={mode:'segments',pick:item.graph.pick};
        let labels='';
        try {
            const ticks=inputs.map(([name,lo,hi,step,sub],i)=>{
                const label=name.value.trim();
                if (!label || label.length>52 || new TextEncoder().encode(label).length>104 ||
                    /[\p{C}\u2028\u2029<>]/u.test(label)) throw {el:name,message:'Use a short axis label and include its units.'};
                const values=[lo,hi,step,sub].map(coordinate);
                const [a,b,s]=values.slice(0,3).map(v=>Math.round(v*1000)),d=values[3];
                if (b<=a) throw {el:hi,message:'The maximum must be greater than the minimum.'};
                if (s<=0 || (b-a)%s || (b-a)/s>(i?14:20)) throw {el:step,
                    message:'Divide the range into at most '+(i?14:20)+' equal positive steps.'};
                if (!Number.isInteger(d) || d<1 || d>10 || s%d || (b-a)/s*d>40) throw {el:sub,
                    message:'Choose 1–10 spaces per step, with at most 40 spaces total and at most three decimal places per tick.'};
                graph[i?'y':'x']={label,min:values[0],max:values[1],step:values[2],divisions:d};
                return v=>{const n=Math.round(v*1000);return n>=a && n<=b && (n-a)%(s/d)===0;};
            });
            let previous=-Infinity;
            graph.vertices=cells.map(([name,x,y])=>{
                const label=name.value.trim();
                if (!/^[A-Z]$/.test(label) || labels.includes(label))
                    throw {el:name,message:'Give each vertex a different capital letter from A to Z.'};
                labels+=label;
                const point=[coordinate(x),coordinate(y)];
                if (point[0]<=previous) throw {el:x,message:'Each X value must be greater than the previous X value.'};
                previous=point[0];
                for (const [j,el] of [x,y].entries()) if (!ticks[j](point[j]))
                    throw {el,message:'Use an in-range tick for vertex '+label+' or adjust the axis first.'};
                return point;
            });
        } catch (e) {
            if (!e.el) throw e;
            return warn(status,e.message,e.el);
        }
        if (!player().valid({labels,graph})) return warn(status,'Check the graph data.',inputs[0][0]);
        const changed=JSON.stringify(publicSegments(item))!==JSON.stringify(publicSegments({labels,graph}));
        if (changed) {
            Object.assign(item,{labels,graph,targets:[]});
            onApply();
        }
        reset();
        root.open=false;
        heading.focus();
    }
    reset();
    return {dirty,check() {
        if (!dirty()) return true;
        root.open=true;
        warn(status,'Apply or discard your graph changes first.',apply);
        return false;
    }};
}

export function segmentEditor(parent,source) {
    const item={...publicSegments(source),type:'figurepoints',scoring:source.scoring,points:source.points,
        targets:source.targets.map(([i,w])=>[i,w]),prompt:source.prompt};
    const root=add(parent,'div',null,'segedit');
    applyStyle(root);
    const instructions=control(root,'Question for students','textarea',item.prompt);
    instructions.rows=3;
    instructions.required=true;
    instructions.maxLength=2000;
    instructions.placeholder='Which segment shows the greatest increase per minute?';
    const data=dataEditor(root,item,()=>{
        weights.clear();
        mountKey();
        trialReset();
        updateKey();
        note.textContent='Graph changed. Select the correct segments again and recheck the question.';
    });
    const options=add(root,'div',null,'segfields');
    const pick=control(options,'Students may select','select',item.graph.pick,[['one','One segment'],['many','Multiple segments']]);
    const rule=control(options,'Grading','select',item.scoring,[['all','Exact set only'],['segment','Shares per segment']]);
    const note=add(root,'p');
    note.setAttribute('role','alert');
    press(root,'Try as a student',()=>{
        trial.open=true;
        summary.focus({preventScroll:true});
        trial.scrollIntoView({block:'start'});
    });
    const heading=add(root,'h3','Select correct segments · Teacher only');
    heading.tabIndex=-1;
    const result=add(root,'p',null,'segkey');
    result.setAttribute('role','status');
    const key=add(root,'div');
    const shares=add(root,'div',null,'segfields');
    const statement=add(root,'p');
    const trial=add(root,'details');
    const summary=add(trial,'summary','Student preview and trial score');
    const text=add(trial,'p',null,'segprompt');
    const trialHost=add(trial,'div');
    const score=add(trial,'p',null,'segkey');
    score.setAttribute('role','status');
    press(trial,'Return to key',()=>{heading.focus();trial.open=false;});
    const weights=new Map(item.targets);
    let active,attempt,selected=[];
    function updateScore() {
        text.textContent=instructions.value.trim() || 'Add instructions above.';
        if (!item.targets.length) score.textContent='Set the correct answer above before testing.';
        else if (!selected?.length) score.textContent='Choose segments to test the grading rule.';
        else {
            const [earned,total]=segmentShares(item,selected);
            const percent=Math.round(10000*earned/total)/100;
            const points=Math.round(10000*earned*item.points/total)/10000;
            score.textContent=percent+'% credit · '+points+' of '+item.points+' '+(item.points===1?'point':'points');
        }
    }
    function displayShares() {
        const total=item.targets.reduce((sum,[,w])=>sum+w,0);
        result.textContent=!total?'Select the correct answer on the graph or with the segment buttons.':
            'Correct · '+item.targets.map(([i,w])=>segment(item.labels,i)+
                (item.scoring==='segment'?' ('+Number((100*w/total).toFixed(2))+'%)':'')).join(', ');
        updateScore();
    }
    function updateKey() {
        note.textContent='';
        rule.disabled=pick.value==='one';
        statement.textContent=item.scoring==='all'?'Full credit requires the exact selection.':
            'Each correct segment earns its share. Selecting any incorrect segment earns zero for this question.';
        shares.replaceChildren();
        if (item.scoring==='segment') for (const [index,w] of item.targets) {
            const select=control(shares,segment(item.labels,index)+' shares','select',w,
                Array.from({length:100},(_,i)=>[i+1,String(i+1)]));
            select.onchange=()=>{
                const value=Number(select.value);
                weights.set(index,value);
                item.targets.find(([i])=>i===index)[1]=value;
                displayShares();
            };
        }
        displayShares();
    }
    function mountKey() {
        active?.destroy?.();
        key.replaceChildren();
        const spec=publicSegments(item);
        active=player().mount(key,spec,{teacher:true,initial:player().encode(item.targets.map(row=>row[0]),spec),
            onChange:values=>{
                item.targets=(values || []).map(i=>[i,item.scoring==='all'?1:weights.get(i) || 1]);
                updateKey();
            }});
    }
    function trialReset() {
        attempt?.destroy?.();
        attempt=null;
        selected=[];
        trialHost.replaceChildren();
        if (trial.open) mountTrial();
    }
    function mountTrial() {
        if (attempt) return;
        attempt=player().mount(trialHost,publicSegments(item),{onChange:values=>{selected=values;updateScore();}});
        updateScore();
    }
    instructions.oninput=()=>{note.textContent='';updateScore();};
    trial.ontoggle=()=>{if (trial.open) mountTrial();};
    pick.onchange=()=>{
        if (pick.value==='one' && item.targets.length>1) {
            pick.value='many';
            return warn(note,'Keep one correct segment or clear the selection before switching to one answer.',heading);
        }
        item.graph.pick=pick.value;
        if (pick.value==='one') {item.scoring=rule.value='all';item.targets.forEach(row=>row[1]=1);}
        mountKey();
        trialReset();
        updateKey();
    };
    rule.onchange=()=>{
        item.scoring=rule.value;
        item.targets=item.targets.map(([i])=>[i,item.scoring==='all'?1:weights.get(i) || 1]);
        updateKey();
    };
    mountKey();
    updateKey();
    const snapshot=()=>JSON.stringify([item,instructions.value]);
    let clean=snapshot();
    return {
        root, instructions,
        dirty:()=>data.dirty() || snapshot()!==clean,
        saved:()=>{clean=snapshot();},
        destroy:()=>{active?.destroy?.();attempt?.destroy?.();},
        read() {
            if (!data.check()) return;
            if (!instructions.value.trim() || instructions.value.length>2000 || /[\0\ud800-\udfff]/u.test(instructions.value))
                return warn(note,'Write a question of up to 2,000 characters.',instructions);
            if (!validSegmentQuestion(item)) return warn(note,'Select the correct segments before saving.',heading);
            return {type:'figurepoints',...publicSegments(item),scoring:item.scoring,targets:item.targets.map(row=>[...row]),
                prompt:instructions.value.trim(),points:item.points};
        }
    };
}
