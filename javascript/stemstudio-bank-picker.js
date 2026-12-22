import {attachment,extract,isBank,unpack} from './stemstudio-bank-reader.js?v=1';
import {readFigureSpec} from './stemstudio-figure-preview.js?v=6';

// A bank can include entire private exams. Only offer individual drawings.
// Keep parsing, navigation and validation local. The installed renderer
// receives the selected figure settings only after an explicit preview.
export async function bankDrawings(file,source,figures) {
    if (file.size>44000000) throw Error('Choose a verSHion bank up to 44 MB.');
    if (!source) {
        const stream=await attachment(file);
        if (!stream) throw Error('Choose the original verSHion bank PDF or its JSON export. For a scanned worksheet, use the worksheet importer.');
        source=await unpack(stream);
    }
    if (!isBank(source)) throw Error('Choose a verSHion bank PDF, JSON export or backup.');
    const {drawings,questions,unsupported}=extract(source,id=>
        Object.hasOwn(figures,id) && Object.keys(figures[id][3] || {}).length ? {id} : null);
    return {drawings,questions,unsupported};
}

export function chooseBankDrawing({dialog,title,note,node,field,button,bank,figures,preview}) {
    const {drawings,questions,unsupported}=bank;
    const panel=node('div',null,dialog);
    panel.className='studio-bank-picker';
    const caption='Choose a bank drawing';
    const count=drawings.length+' '+(drawings.length===1?'drawing':'drawings')+' in '+questions+
        (questions===1?' question.':' questions.')+(unsupported?' Skipped '+unsupported+' unsupported.':'');
    const explain=count+' The bank stays on this device. Only the settings you choose to preview go to the course renderer. Check printed answers before applying.';
    const search=field(panel,'Find by drawing type or question number','',()=>filter(),{type:'search'});
    search.maxLength=96;
    search.placeholder='Try cell or Q12';
    const picker=field(panel,'Bank drawing','',null,{choices:{}});
    const summary=node('p',null,panel);
    summary.setAttribute('role','status');
    const actions=node('div',null,panel);
    actions.className='studio-actions';
    const size=30;
    const back=button('Previous drawings',actions,()=>show(offset-size));
    const next=button('Next drawings',actions,()=>show(offset+size));
    const review=button('Preview drawing',actions,async()=>{
        if (panel.inert || panel.hidden || !dialog.open) return;
        const drawing=results[Number(picker.value)];
        if (!drawing) return;
        panel.inert=true;
        summary.textContent='Preparing preview…';
        try {
            const {id,params,where}=drawing;
            const spec=readFigureSpec(JSON.stringify({id,params}),figures);
            const controls=Object.keys(figures[id][3]);
            const defaults=controls.some(key=>!Object.hasOwn(params,key));
            const prefix=where+' · '+(defaults?'Missing settings use current defaults. ':'');
            const pane=await preview(spec);
            if (!dialog.open || !pane) return;
            panel.hidden=true;
            const again=button('Back to bank',dialog,()=>{
                if (pane.querySelector('[data-figure-reset]:not([hidden])') || pane.querySelector('[data-drawing-alt]')?.value!==figures[id][0]) {
                    if (!confirm('Discard changes to this preview and choose another drawing?')) return;
                }
                pane.remove();
                again.remove();
                panel.hidden=false;
                title.textContent=caption;
                note.textContent=explain;
                summarize();
                picker.focus();
            });
            pane.before(again);
            note.textContent=prefix+note.textContent;
            again.focus({preventScroll:true});
            title.scrollIntoView({block:'nearest'});
        } catch (error) {
            if (!dialog.open) return;
            // A question bank can contain unpublished assessment content.
            // Never echo a raw settings key from an incompatible file.
            summary.textContent=error.message.startsWith('The question changed.') ?
                error.message : 'Could not preview this drawing. Check its settings in verSHion or try another drawing.';
        } finally {
            panel.inert=false;
            if (!panel.hidden && dialog.open) picker.focus();
        }
    });
    review.className='studio-primary';
    let results, offset;
    function summarize() {
        summary.textContent=results.length?'Drawings '+(offset+1)+'–'+Math.min(offset+size,results.length)+' of '+results.length:
            'No matching drawing. Try a different name or question number.';
    }
    function show(start) {
        offset=start;
        picker.replaceChildren();
        for (let i=start;i<Math.min(results.length,start+size);i++) {
            const {id,where}=results[i];
            picker.add(new Option(where+' · '+figures[id][0],String(i)));
        }
        picker.disabled=review.disabled=!results.length;
        next.hidden=back.hidden=results.length<=size;
        next.disabled=offset+size>=results.length;
        back.disabled=!offset;
        summarize();
        if (results.length>size && document.activeElement!==search) picker.focus();
    }
    function filter() {
        const term=search.value.trim().toLowerCase();
        results=term?drawings.filter(({id,where})=>{
            if (/^q?\d+$/.test(term)) return where.endsWith('Q'+term.replace(/^q/,''));
            return (where+' '+id+' '+figures[id][0]).toLowerCase().includes(term);
        }):drawings;
        show(0);
    }
    title.textContent=caption;
    note.textContent=explain;
    search.focus();
    filter();
}
