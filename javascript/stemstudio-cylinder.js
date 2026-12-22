import {holdApproval} from './stemstudio-approval-holds.js?v=1';

// The minor step answers a division-size question only. A reading, a
// difference between levels or a photo needs its own teacher-supplied key.
function asksForDivision(item) {
    return item?.worksheetImport===true && item.type==='number' && item.diagram?.source==='geometry-diagram' &&
        /^(?:A graduated cylinder can have numerous scales\. )?Determine the value for the minor grids on the cylinder\.(?: [a-z]\))?$/i
            .test(String(item.prompt??'').trim().replace(/\s+/g,' '));
}

const positive=value=>Number.isFinite(value) && value>0;
const multiple=(step,minor)=>positive(step) && step>=minor && Math.abs(step/minor-Math.round(step/minor))<=1e-7;
const decimal=text=>/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(String(text??'').trim());

function validSpacing({major,medium=0,label_every:every=0,end},minor) {
    return positive(minor) && minor<major && multiple(major,minor) &&
        (medium===0 || multiple(medium,minor) && multiple(major,medium)) &&
        (every===0 || multiple(every,minor)) && Math.floor(end/minor)+1<=3000;
}

// Labels use SVG text baselines, usually about a third of an em below
// tick centers. Compare the spacing between labels, allowing for rounding
// when a scan was converted. Keep this in sync with the PHP approval check.
function aligned(drawing,scale) {
    const point=p=>Array.isArray(p) && p.length===2 && p.every(Number.isFinite);
    const node=name=>typeof name==='string' && drawing.nodes?.[name];
    const from=node(scale.from),to=node(scale.to);
    if (!point(from) || !point(to) || Math.abs(from[0]-to[0])>1 || from[1]-to[1]<1) return false;
    const gap=(from[1]-to[1])*scale.major/scale.end;
    const baselines=[];
    for (const [i,label] of drawing.labels.entries()) {
        const at=label.at??node(label.node),offset=label.offset??[0,0],size=label.size??18;
        if (!point(at) || !point(offset) || !positive(size)) return false;
        const delta=at[1]+offset[1]-(from[1]-i*gap);
        if (delta < -1 || delta>size*0.55+1) return false;
        baselines.push(delta-size/3);
    }
    return Math.max(...baselines)-Math.min(...baselines)<=2;
}

export function cylinderInterval(item,drawing) {
    if (!asksForDivision(item)) return;
    if (item.variants) return {error:'Remove randomized readings or replace the cylinder before approving.'};
    const scale=Array.isArray(drawing?.scales) && drawing.scales.length===1 && drawing.scales[0];
    if (!scale || scale.level!=null || scale.fill!=null || scale.start!==0 || !positive(scale.end) ||
        !positive(scale.major) || scale.end<2*scale.major || !validSpacing(scale,scale.minor))
        return {error:'Check the cylinder. Use one scale starting at zero and whole subdivisions between the longer marks.'};
    if (scale.labels!=='none' || !Array.isArray(drawing.labels) || drawing.labels.length!==3 ||
        !drawing.labels.every((label,i)=>typeof label?.text==='string' && decimal(label.text) && Math.abs(Number(label.text)-i*scale.major)<=1e-7))
        return {error:'Check that the three scale labels start at zero and increase by one major interval each.'};
    if (!aligned(drawing,scale))
        return {error:'Check the cylinder endpoints. Keep the scale vertical and line up each number with its long mark.'};
    return scale;
}

export function cylinderControls({item,drawing,parent,field,node,write}) {
    const scale=cylinderInterval(item,drawing);
    if (!scale || scale.error) return;
    // Keep all labelled, major and medium marks, the end of the scale and the
    // cylinder walls in place. A partial interval at the top is intentional.
    const options=new Set([scale.minor]);
    for (const n of [2,4,5,8,10,20]) {
        const step=Number((scale.major/n).toFixed(8));
        if (validSpacing(scale,step)) options.add(step);
    }
    const area=node('div',null,parent);
    area.style.gridColumn='1 / -1';
    const choices=Object.fromEntries([...options].sort((a,b)=>a-b).map(step=>['step:'+step,String(step)]));
    field(area,'Smallest division','step:'+scale.minor,value=>{
        scale.minor=Number(value.slice(5));
        summarize();
        write();
    },{choices});
    const note=node('small',null,area);
    note.setAttribute('role','status');
    function summarize() {
        note.textContent=scale.major+' ÷ '+Math.round(scale.major/scale.minor)+' spaces = '+scale.minor+
            ' per division. Applying the drawing leaves the answer unchanged.';
    }
    summarize();
}

export function cylinderKeyCheck({card,item,review,approval,numberInput,node,button}) {
    if (!numberInput || item.diagram?.source!=='geometry-diagram') return;
    const box=node('div',null,review);
    const note=node('span',null,box);
    note.setAttribute('role','status');
    function appliedScale() {
        let drawing;
        try { drawing=JSON.parse(item.diagram?.params?.diagram); } catch { /* Check incomplete drawings too. */ }
        return cylinderInterval(item,drawing);
    }
    const sync=button('Use division as answer',box,()=>{
        const scale=appliedScale();
        if (!card.isConnected || !scale || scale.error || scale.minor!==proposed) return check();
        numberInput.value=String(proposed);
        numberInput.dispatchEvent(new Event('input',{bubbles:true}));
        numberInput.focus();
    });
    let proposed;
    function check() {
        const scale=appliedScale();
        const mismatch=!!scale && (!!scale.error || !decimal(item.number) || Number(item.number)!==scale.minor);
        box.hidden=!mismatch;
        // Other geometry questions, including thermometer readings, keep
        // their own approval conditions.
        holdApproval(approval,'cylinder',scale && mismatch);
        proposed=mismatch && !scale.error ? scale.minor : undefined;
        note.textContent=scale?.error || (mismatch?'Each small division is '+proposed+'. Check the drawing and the answer. ':'');
        sync.disabled=sync.hidden=proposed===undefined;
    }
    card.addEventListener('input',check);
    card.addEventListener('studio-edit',check);
    check();
}
