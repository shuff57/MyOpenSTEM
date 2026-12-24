import {zoomControl} from './stemstudio-figure-preview.js?v=6';
import {holdApproval} from './stemstudio-approval-holds.js?v=1';

// Request a comparison only for a direct reading in one printed unit.
// Never reinterpret a conversion, change in temperature or digital display.
function promptUnit(item) {
    if (typeof item.prompt!=='string') return null;
    const text=(item.prompt || '').trim().replace(/\s+/g,' ');
    const match=text.match(/^(?:(?:read|write|record|give|find) the temperature(?: shown| indicated)? (?:on|by|of) (?:each|the|this) thermometer|what (?:temperature does (?:this|the) thermometer show|is the temperature (?:shown )?on (?:this|the) thermometer))[.?:]?\s*(?:_+\s*)?°\s*([CF])\.?$/i);
    return match?.[1].toUpperCase() || null;
}

function unitMatches(units,unit) {
    return units==null || (typeof units==='string' && (!units.trim() || units.trim()==='deg'+unit));
}

export function thermometerReading(item) {
    if (!item?.worksheetImport || item.type!=='number' || item.variants || !item.diagram ||
        item.diagram.source || item.diagram.markup || !/^studio-[a-f0-9]{64}$/.test(item.diagram.id) ||
        !['string','number'].includes(typeof item.number) ||
        !/^[+-]?\d{1,3}(?:\.\d{1,2})?$/.test(String(item.number).trim())) return null;
    const unit=promptUnit(item);
    if (!unit || !unitMatches(item.units,unit)) return null;
    const level=Number(String(item.number));
    return level>=-100 && level<=250 && multiple(level,0.1) ? {level,unit} : null;
}

const multiple=(n,d)=>Math.abs(n/d-Math.round(n/d))<1e-7;

// The standard temperature-reading drawing clips Celsius values below -10.
// A verSHion scale keeps signed endpoints and the liquid level independent.
export function thermometerSpec({level,unit},start,end,minor,major) {
    if (![start,end,minor,major,level].every(Number.isFinite) || !['C','F'].includes(unit) ||
        start< -150 || end>300 || start>=end || minor<0.1 || major<minor)
        throw Error('Enter an increasing scale with positive intervals.');
    if (level<start || level>end) throw Error('The scale must include the answer. Check both ends against the original.');
    if (![start,end,major].every(n=>multiple(n,minor)) || !multiple(major,0.1) || !multiple(minor,0.1))
        throw Error('Use whole small divisions between labels and at both ends. Enter at most one decimal place.');
    if (!multiple(level,minor)) throw Error('Choose a small division that places the answer exactly on a tick.');
    const marks=Math.floor(end/major+1e-7)-Math.ceil(start/major-1e-7)+1;
    if (Math.round((end-start)/minor)>120 || marks>16 || marks<2)
        throw Error('Choose 2 to 16 numbered marks and at most 120 small divisions so the scale stays readable.');
    const ink='#20364b', fill='#bb2c38';
    const bottom=80+Math.max(520,Math.round((end-start)/minor*7));
    const edge=(from,to,color=ink,width=2.5)=>({from,to,color,width});
    const diagram={
        nodes:{left:[159,bottom+23],capLeft:[159,59],capRight:[189,59],right:[189,bottom+23],
            low:[189,bottom],high:[189,80],foot:[161.5,bottom],neck:[161.5,bottom+32],join:[186.5,bottom+32],base:[186.5,bottom],bulb:[174,bottom+46]},
        segments:[edge('left','capLeft'),edge('capLeft','capRight'),edge('capRight','right')],
        paths:[{nodes:['foot','neck','join','base','foot'],width:0.2,color:fill,fill}],
        ellipses:[{center:'bulb',rx:28,ry:28,color:ink,width:2.5,fill}],
        scales:[{id:'worksheetThermometer',from:'low',to:'high',start,end,minor,major,level,side:'right',fill,column_width:25,
            column_offset:-27.5,minor_length:17,major_length:34,label_gap:10,label_size:25,color:ink,width:2}],
        labels:[{text:'°'+unit,at:[174,34],size:28,color:ink}]
    };
    return {source:'geometry-diagram',alt:'Liquid thermometer with a '+(unit==='C'?'Celsius':'Fahrenheit')+' scale.',
        params:{width:400,height:bottom+94,font:'Sans',diagram:JSON.stringify(diagram)}};
}

export function compareThermometer({root,node,field,button,api,imageUrl,item,apply,active}) {
    const reading=thermometerReading(item);
    if (!reading) return;
    const {level,unit}=reading;
    const {prompt,number,diagram}=item;
    const original=diagram.id;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-redraw';
    dialog.setAttribute('aria-label','Match thermometer scale');
    dialog.onclose=()=>dialog.remove();
    node('h2','Match thermometer scale',dialog);
    node('p','The liquid level comes from the current answer ('+level+' °'+unit+'). The scale is a suggestion. Match the printed ticks and check the reading before using the drawing.',dialog);
    const controls=node('div',null,dialog);
    controls.className='studio-fields';
    const step=Number.isInteger(level)?1:0.1;
    const middle=Math.round(level/(step*10))*(step*10);
    let timer,revision=0,ready;
    const inputs=[['Bottom value',middle-30*step],['Top value',middle+30*step],['Smallest division',step],['Label interval',step*10]]
        .map(([label,initial],i)=>{
            const input=field(controls,label,initial,update,{type:'number',step:0.1,min:i<2?-150:0.1,max:300});
            input.required=true;
            return input;
        });
    const grid=node('div',null,dialog);
    grid.className='studio-redraw-grid';
    const images=['Worksheet image','Proposed thermometer'].map(label=>{
        const group=node('div',null,grid);
        group.className='studio-edit-preview';
        node('h3',label,group);
        const image=node('img');
        image.alt=label;
        zoomControl(group,image,node,button);
        return image;
    });
    images[0].src=imageUrl(original);
    if (item.pin) node('p','Changing the drawing clears the answer position.',dialog);
    const status=node('p',null,dialog);
    status.setAttribute('role','status');
    const actions=node('div',null,dialog);
    actions.className='studio-actions';
    button('Keep worksheet image',actions,()=>dialog.close());
    const use=button('Use redraw',actions,async()=>{
        if (!ready || use.disabled || !dialog.open) return;
        const spec=ready;
        use.disabled=controls.inert=true;
        status.textContent='Saving drawing…';
        try {
            const {id}=await api('renderFigure',{id:spec.source,params:spec.params});
            if (!dialog.open || spec!==ready) return;
            if (!active() || item.prompt!==prompt || item.number!==number || item.diagram.id!==original) {
                status.textContent='Question changed. Close and reopen the comparison.';
                return;
            }
            dialog.close();
            apply({...spec,id});
        } catch (error) {
            status.textContent=error.message;
            controls.inert=use.disabled=false;
        }
    });
    use.className='studio-primary';
    function update() {
        clearTimeout(timer);
        const rev=++revision;
        use.disabled=true;
        ready=null;
        images[1].hidden=true;
        let spec;
        try { spec=thermometerSpec(reading,...inputs.map(input=>input.valueAsNumber)); }
        catch (error) { status.textContent=error.message;return; }
        status.textContent='Drawing scale…';
        timer=setTimeout(async()=>{
            if (!dialog.open) return;
            try {
                const {png}=await api('renderFigure',{id:spec.source,params:spec.params,preview:true});
                if (rev!==revision || !dialog.open) return;
                images[1].src='data:image/png;base64,'+png;
                await Promise.all(images.map(img=>img.decode()));
                if (rev!==revision || !dialog.open) return;
                images[1].hidden=false;
                ready=spec;
                status.textContent='Check both scales. You can restore the worksheet image later.';
                use.disabled=false;
            } catch {
                if (rev===revision) status.textContent='Could not display both images. Keep the worksheet image or adjust the scale to retry.';
            }
        },350);
    }
    dialog.showModal();
    update();
}

// A scale edit changes what students see. Keep grade changes explicit and
// leave unrelated questions (including calculations) under teacher control.
export function thermometerKeyCheck({card,item,review,approval,numberInput,node,button}) {
    if (!numberInput || item.diagram?.source!=='geometry-diagram') return;
    const box=node('div',null,review);
    const note=node('span',null,box);
    note.setAttribute('role','status');
    const sync=button('Use reading as answer',box,()=>{
        const scale=readingScale();
        if (!scale || scale.conflict) return;
        numberInput.value=String(scale.level);
        numberInput.dispatchEvent(new Event('input',{bubbles:true}));
        numberInput.focus();
    });
    function readingScale() {
        if (!item.worksheetImport || item.type!=='number') return;
        let drawing;
        try { drawing=JSON.parse(item.diagram.params?.diagram); } catch { return; }
        const scale=drawing?.scales?.[0];
        if (scale?.id!=='worksheetThermometer') return;
        const unit=promptUnit(item);
        if (!unit) return;
        if (item.variants) return {conflict:'One drawing cannot show several randomized readings. Remove the variants or replace the drawing.'};
        if (!unitMatches(item.units,unit) || drawing.labels?.[0]?.text!=='°'+unit)
            return {conflict:'Check the unit on the drawing and in the prompt. Leave Required units blank for a number only or enter deg'+unit+'.'};
        if (!Number.isFinite(scale.minor) || scale.minor<0.1 || !Number.isFinite(scale.level) || !multiple(scale.level,0.1) || !multiple(scale.level,scale.minor))
            return {conflict:'Place the liquid level on a scale tick before approving.'};
        return scale;
    }
    function check() {
        const scale=readingScale();
        const mismatch=scale && (scale.conflict || String(item.number??'').trim()==='' ||
            Number(String(item.number))!==scale.level);
        box.hidden=!scale;
        let guidance='';
        if (scale && !mismatch) {
            const tolerance=String(item.tolerance??'').trim();
            const value=Number(tolerance);
            if (!Number.isFinite(value) || value<0) guidance='Enter a nonnegative absolute tolerance in Units and precision.';
            else if (!value) guidance='Exact tick required. To allow nearby readings, set Absolute tolerance in Units and precision.';
            else guidance='Accept readings within ±'+value+'°.'+
                (value>=scale.minor?' This includes at least one adjacent tick.':'');
        }
        holdApproval(approval,'thermometer',!!mismatch);
        note.textContent=scale?.conflict || (mismatch?'The drawing reads '+scale.level+'. Change the answer or adjust the liquid level. ':guidance);
        sync.hidden=sync.disabled=!mismatch || !!scale.conflict;
    }
    card.addEventListener('input',check);
    card.addEventListener('studio-edit',check);
    check();
}
