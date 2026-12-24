import {wholePoints} from './stemstudio-credits.js?v=1';

// Teacher-only rules for Studio's unlabelled plots. The native V2 grader
// owns matching and scoring. Opening a legacy question must not change it.
const tools={dot:'Point',line:'Line',lineseg:'Segment',vector:'Vector'};
const policies={standard:'Standard grading',mark:'Credit per mark',all:'All marks required'};
const distance={
    dot:'Measure the straight-line distance to the point.',
    line:'Any two points on the same line work. Compare the lines over their full visible lengths.',
    lineseg:'Both endpoints must match. Either direction works.',
    vector:'The tail and arrowhead must each match in the indicated direction.'
};
const validWeight=w=>Number.isInteger(w) && w>=1 && w<=100;
const validTolerance=t=>Number.isFinite(t) && t>=0 && t<=.5 && Math.round(t*100)/100===t;
const toleranceError='Enter a tolerance from 0 to 0.50 with at most two decimal places.';
const pair=([x,y])=>'('+x+', '+y+')';
const gcd=(a,b)=>b?gcd(b,a%b):a;

// Equivalent anchor choices for one infinite line must carry one weight.
// Segments are unordered. Reversing a vector changes the expected mark.
function identity(mode,[x,y,u,v]) {
    if (mode==='line') {
        const a=y-v, b=u-x;
        const divisor=gcd(Math.abs(a),Math.abs(b))*(a<0 || (!a && b<0)?-1:1);
        return 'line:'+ [a/divisor,b/divisor,(a*x+b*y)/divisor].join(',');
    }
    const ends=[x+','+y,u+','+v];
    if (mode==='lineseg') ends.sort();
    return mode+':'+(mode==='dot'?ends[0]:ends.join(';'));
}

export function plotMarks(item) {
    const mode=item.plotMode??'dot';
    if (typeof mode!=='string' || !Object.hasOwn(tools,mode)) throw Error('Choose a drawing tool.');
    const dot=mode==='dot', text=item.coordinates;
    if (typeof text!=='string' || !text.trim()) throw Error('Enter the coordinates to grade.');
    const entries=text.split(';');
    if (entries.length>12 || text.length>250) throw Error('Use up to 12 marks and 250 characters in the coordinate list.');
    return entries.map((entry,i)=>{
        const parts=entry.split(',').map(s=>s.replace(/^[ \t\n\r\v]+|[ \t\n\r\v]+$/g,'').replace('−','-'));
        const name=tools[mode]+' '+(i+1);
        if (parts.length!==(dot?2:4)) throw Error(name+' needs '+(dot?'x,y.':'x1,y1,x2,y2.'));
        if (parts.some(s=>!/^-?\d{1,2}$/.test(s) || Math.abs(Number(s))>10))
            throw Error('Use whole numbers from −10 to 10 for '+name.toLowerCase()+'.');
        const values=parts.map(Number);
        if (!dot && values[0]===values[2] && values[1]===values[3]) throw Error('Use two distinct points for '+name.toLowerCase()+'.');
        const label=name+' · '+pair(values)+(dot?'':(mode==='vector'?' → ':' and ')+pair(values.slice(2)));
        return {id:identity(mode,values),name,label};
    });
}

function ruleName(item) {
    if (!Object.hasOwn(item,'plotGrading')) return 'standard';
    const r=item.plotGrading;
    if (!r || !['mark','all'].includes(r.scoring) ||
        Object.keys(r).some(k=>!['scoring','tolerance','weights'].includes(k)) ||
        (Object.hasOwn(r,'weights') && (r.scoring!=='mark' || !Array.isArray(r.weights)))) return 'invalid';
    return r.scoring;
}

const format=new Intl.NumberFormat('en',{maximumFractionDigits:3});
function amount(points,weight,total) {
    if (!wholePoints(points)) return '';
    const value=points*weight/total;
    const approx=Number.isInteger(1000*points*weight/total)?'':'≈';
    return approx+format.format(value)+(value===1?' point':' points');
}

export function plotPolicy(item) {
    const policy=ruleName(item), r=item.plotGrading;
    const result={policy,summary:policies[policy] || 'Check grading',rows:[]};
    if (policy==='invalid') return {...result,error:'Choose a grading rule to replace the unsupported settings.'};
    const custom=policy!=='standard';
    let rows;
    try { rows=plotMarks(item); }
    catch (e) {return {...result,error:e.message,coordinates:true};}
    result.rows=rows;
    if (!custom) {
        result.note='Nearby marks can count under the existing grading rules. Choose a different rule to set exactness or shares.';
        return result;
    }
    const n=rows.length, weights=r.weights;
    const seen=new Map();
    for (const {id,name} of rows) {
        if (seen.has(id)) return {...result,error:name+' repeats '+seen.get(id).toLowerCase()+'. Keep each expected mark once.',coordinates:true};
        seen.set(id,name);
    }
    if (validTolerance(r.tolerance)) result.summary+=r.tolerance?' · Within '+r.tolerance+' grid units':' · Exact';
    else result.error=toleranceError;
    if (policy==='all') {
        result.note='Match every mark once. Missing, repeated or extra marks earn zero for this question.';
    } else {
        result.note='Each correct mark earns its share once. Extra marks and repeats reduce credit. '+
            'With '+n+' expected '+(n===1?'mark':'marks')+', drawing '+(n+1)+' marks multiplies earned credit by '+n+'/'+(n+1)+'.';
        if (weights && (n===1 || weights.length!==n || !Array.from(weights).every(validWeight))) {
            result.error??=n===1?'One mark earns the whole score. Remove the old weights or add another mark.':
                'Give each mark a weight from 1 to 100, or use equal shares.';
        } else {
            const sum=weights?weights.reduce((a,b)=>a+b,0):n;
            rows.forEach((row,i)=>{
                const w=weights?.[i]??1;
                row.share=w+'/'+sum;
                row.points=amount(item.points,w,sum);
            });
        }
    }
    result.precision=distance[item.plotMode??'dot'];
    return result;
}

// Keep a rejected grading rule out of the approval and publication paths.
// Legacy plots retain the native validation they had before this option.
export function plotProblem(item) {
    if (item?.type!=='plot' || !Object.hasOwn(item,'plotGrading')) return null;
    const state=plotPolicy(item);
    return state.error ? (state.coordinates?'coordinates':'plotGrading') : null;
}

// A different question type cannot carry an active plot policy. Keep one
// reversible in-tab switch for this exact question and geometry only. A
// copied or reloaded draft must never pick up settings from another card.
const previousPlot=new WeakMap();
export function changePlotType(item,type) {
    if (item.type==='plot' && type!=='plot' && Object.hasOwn(item,'plotGrading')) {
        if (!window.confirm('Change question type and remove the saved plot grading? Cancel to keep the plot. You can also use Undo after switching.')) return false;
        previousPlot.set(item,{tool:item.plotMode,marks:item.coordinates,grading:item.plotGrading});
    }
    if (type!=='plot') delete item.plotGrading;
    else if (item.type!=='plot' && previousPlot.has(item)) {
        const previous=previousPlot.get(item);
        previousPlot.delete(item);
        if (previous.tool===item.plotMode && previous.marks===item.coordinates)
            item.plotGrading=previous.grading;
    }
    return true;
}

export function describePlot(item,parent,node,preview=false) {
    const {summary,error,note,precision,rows}=plotPolicy(item);
    if (preview) {
        parent=node('details',null,parent);
        node('summary','Teacher grading · '+summary,parent);
    } else node('p','Plot grading · '+summary,parent);
    if (error) node('p',error,parent).className='studio-error';
    for (const line of [precision,note]) if (line) node('p',line,parent);
    for (const row of rows) node('p',[row.label,row.share,row.points].filter(Boolean).join(' · '),parent);
}

// Keep a custom share with its mark on reorder. A teacher must enter a
// weight for a replacement mark before it can earn any of the old credit.
function weightsFor(item) {
    const state=plotPolicy(item);
    if (state.policy!=='mark' || state.coordinates || !item.plotGrading.weights ||
        state.rows.length!==item.plotGrading.weights.length) return new Map();
    return new Map(state.rows.map(({id},i)=>[id,item.plotGrading.weights[i]]));
}

let sequence=0;
export function plotControls({item,controls,card,pointsInput,node,field,button,change}) {
    const id='studio-plot-'+(++sequence);
    let known=weightsFor(item);
    const tool=field(controls,'Drawing tool',item.plotMode??'dot',v=>{
        item.plotMode=v;
        geometry();
    },{choices:tools});
    const coords=field(card,'Coordinates · x,y or x1,y1,x2,y2 · separate objects with ;',item.coordinates,v=>{
        item.coordinates=v.replaceAll('−','-');
        if (v!==item.coordinates) {
            const end=coords.selectionStart;
            coords.value=item.coordinates;
            coords.setSelectionRange(end,end);
        }
        geometry();
    });
    coords.dataset.reviewField='coordinates';
    const sample=node('small',null,card);
    const panel=node('details',null,card);
    panel.className='studio-plot-grading';
    panel.style.cssText='margin-block:.6rem;overflow-wrap:anywhere;min-width:0';
    panel.open=Object.hasOwn(item,'plotGrading');
    const summary=node('summary',null,panel);
    summary.style.cssText='cursor:pointer;padding:.7rem 0;font-weight:600';
    const options=node('div',null,panel);
    options.className='studio-fields';
    const policy=field(options,'Scoring rule',ruleName(item),v=>{
        if (v==='standard') delete item.plotGrading;
        else {
            const custom=['mark','all'].includes(ruleName(item));
            item.plotGrading={scoring:v,tolerance:custom?item.plotGrading.tolerance:0};
        }
        known=new Map();
        render();
        change();
    },{choices:policies});
    if (ruleName(item)==='invalid') {
        const placeholder=new Option('Choose a rule','invalid',true,true);
        placeholder.disabled=true;
        policy.prepend(placeholder);
    }
    const tolerance=field(options,'Tolerance in grid units','',v=>{
        item.plotGrading.tolerance=/^(?:0|0?\.\d{1,2})$/.test(v) && Number(v)<=.5?Number(v):v;
        refresh();
        change();
    });
    tolerance.inputMode='decimal';
    const help=node('p',null,panel);
    const note=node('p',null,panel);
    const list=node('div',null,panel);
    const equal=button('Use equal shares',panel,()=>{
        delete item.plotGrading.weights;
        known.clear();
        render();
        change();
        policy.focus();
    });
    const warning=node('p',null,card);
    warning.className='studio-error';
    warning.setAttribute('role','status');
    warning.id=id+'-warning';
    sample.id=id+'-sample';
    help.id=id+'-help';
    coords.setAttribute('aria-describedby',sample.id+' '+warning.id);
    policy.setAttribute('aria-describedby',warning.id);
    tolerance.setAttribute('aria-describedby',help.id+' '+warning.id);
    const fields=[];
    function geometry() {
        const state=plotPolicy(item);
        if (state.policy==='mark' && item.plotGrading.weights && !state.coordinates) {
            item.plotGrading.weights=state.rows.map(({id})=>known.get(id)??'');
        }
        render();
        change();
    }

    function refresh() {
        const state=plotPolicy(item), r=item.plotGrading;
        const custom=['all','mark'].includes(state.policy);
        const weights=state.policy==='mark'?r.weights:undefined;
        summary.textContent='Plot grading · '+state.summary;
        coords.setAttribute('aria-invalid',String(!!state.coordinates));
        policy.setAttribute('aria-invalid',String(state.policy==='invalid'));
        tolerance.setAttribute('aria-invalid',String(custom && !validTolerance(r.tolerance)));
        note.textContent=state.note || '';
        help.hidden=!custom;
        help.textContent=custom?[(state.precision || ''),'Use 0 for exact or up to 0.50 in steps of 0.01. For example, 0.25 allows a quarter of a grid unit.'].filter(Boolean).join(' '):'';
        equal.hidden=!weights;
        fields.forEach(({value,info},i)=>{
            const row=state.rows[i];
            if (!row) return;
            info.textContent=[row.share,row.points].filter(Boolean).join(' · ');
            if (value) value.setAttribute('aria-invalid',String(!!weights && !validWeight(weights[i])));
        });
        if (warning.textContent!==(state.error || '')) warning.textContent=state.error || '';
        warning.style.margin=state.error?'':'0';
        const focus=panel.querySelector('[aria-invalid="true"]') || equal;
        for (const old of panel.querySelectorAll('[data-review-field]')) delete old.dataset.reviewField;
        if (state.error && !state.coordinates) focus.dataset.reviewField='plotGrading';
    }

    function render() {
        const state=plotPolicy(item), r=item.plotGrading;
        const custom=['all','mark'].includes(state.policy);
        const weighted=state.policy==='mark' && state.rows.length>1 && !state.coordinates;
        sample.textContent='Use whole numbers from −10 to 10. '+
            (tool.value==='vector'?'Enter the tail first, then the arrowhead. ':'')+
            'Example · '+(tool.value==='dot'?'2,3;-4,1':'0,0,3,4');
        tolerance.parentElement.hidden=!custom;
        tolerance.value=custom?r.tolerance??'':'';
        fields.length=0;
        list.replaceChildren();
        if (weighted) node('p','Set weights from 1 to 100. Points update as you edit.',list);
        if (custom && !state.coordinates) state.rows.forEach((target,i)=>{
            const row=node('div',null,list);
            row.style.cssText='display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:.6rem;padding:.45rem 0;border-top:1px solid var(--stem-border,#d6cbbb)';
            const text=node('div',null,row);
            node('span',target.label,text);
            const info=node('strong',null,text);
            info.style.display='block';
            let value;
            if (weighted) {
                value=field(row,'Weight',r.weights?r.weights[i]??'':1,v=>{
                    r.weights??=state.rows.map(()=>1);
                    r.weights[i]=/^[1-9]\d{0,2}$/.test(v) && Number(v)<=100?Number(v):v;
                    known=weightsFor(item);
                    refresh();
                    change();
                });
                value.setAttribute('aria-label','Weight for '+target.name.toLowerCase());
                text.id=id+'-mark-'+i;
                value.setAttribute('aria-describedby',text.id+' '+warning.id);
                value.inputMode='numeric';
                value.parentElement.style.cssText='width:5.6rem;margin:0';
            }
            fields.push({value,info});
        });
        refresh();
    }
    pointsInput?.addEventListener('input',refresh);
    render();
}
