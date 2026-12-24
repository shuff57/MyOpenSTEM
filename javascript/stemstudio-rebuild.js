import {suggestFigures} from './stemstudio-review.js?v=42';
import {zoomControl} from './stemstudio-figure-preview.js?v=6';

// These generators cover the most common worksheet drawings. The remaining
// generators are all available in the same picker. The order is local to
// this item and is never treated as evidence about the printed drawing.
const common=['parallel-lines','angles','coordinate-grid','scatterplot','geometry-diagram',
    'triangle','number-line','motion-graphs','bar-chart'];

function drawingPicker(parent,figures,item,node,field,select) {
    const entries=Object.entries(figures)
        .filter(([,entry])=>Object.keys(entry[3] || {}).length)
        .map(([id,[title]])=>({id,title}));
    const priority=common.map(id=>entries.find(entry=>entry.id===id)).filter(Boolean);
    const first=suggestFigures(priority,item);
    const other=entries.filter(entry=>!common.includes(entry.id)).sort((a,b)=>a.title.localeCompare(b.title));
    const picker=field(parent,'Drawing type','',select,{choices:{}});
    for (const [name,items] of [['Common drawings',first],['Other drawings',other]]) {
        const group=node('optgroup',null,picker);
        group.label=name;
        for (const {id,title} of items) node('option',title,group).value=id;
    }
    node('small','Changing type resets the drawing settings. You can compare with the worksheet before applying.',parent);
    return picker;
}

// Only compare the visible crop. The matcher and its public examples load
// on demand. No worksheet, prompt, key, or edits are sent for matching.
async function suggestDrawing({parent,source,node,button,figures,choose}) {
    const panel=node('div',null,parent);
    parent.prepend(panel);
    panel.className='studio-similar-drawing';
    const status=node('p','Looking for a similar drawing…',panel);
    status.setAttribute('role','status');
    try {
        const [library]=await Promise.all([import('./stemstudio-visual-library.js?v=1'),source.decode()]);
        if (!panel.isConnected) return;
        const hit=library.findStarter(source);
        const [title,,,params]=figures[hit?.id] || [];
        if (!title || !Object.keys(params || {}).length) {
            status.textContent='No close match. Choose a drawing type below.';
            return;
        }
        const {id,preset}=hit;
        if (preset) {
            const [name,type,choices]=params[preset.key] || [];
            if (type!=='choice' || preset.label!==name || !choices.split(' | ').includes(preset.value))
                throw Error('The example is unavailable.');
        }
        const name=title+(preset?' · '+preset.value:'');
        status.textContent='Similar drawing. Check all labels and values against the worksheet.';
        const use=button('Try '+name,panel,()=>choose(id,preset));
        use.className='studio-primary';
    } catch {
        status.textContent='Picture matching unavailable. Choose a drawing type below.';
    }
}

// Stage the artwork independently of the draft. A render or a preview alone
// must never change grading regions, approvals, or the original source.
export function drawingEditor({root,node,field,button,figures,imageUrl,parameterEditor,item,active,review}) {
    const target=item.type==='figuretarget';
    const original=target?item.targetImage:item.diagram;
    const before=JSON.stringify(item);
    const title=target?'Edit target drawing':'Rebuild drawing';
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-art studio-rebuild';
    dialog.setAttribute('aria-label',title);
    dialog.onclose=()=>dialog.remove();
    const header=node('div',null,dialog);
    header.className='studio-section-heading';
    const heading=node('h2',title,header);
    heading.tabIndex=-1;
    heading.autofocus=true;
    button('Cancel',header,()=>dialog.close());
    node('p',target?'Changing the artwork starts a new scoring area. Check it on the new drawing before saving.':
        'Adjust a drawing to match the worksheet. The renderer uses your settings. No AI request is needed.',dialog);
    const top=node('div',null,dialog);
    top.className='studio-rebuild-source';
    let source;
    if (!target) {
        const reference=node('div',null,top);
        reference.className='studio-label-picture';
        reference.setAttribute('role','group');
        reference.setAttribute('aria-label','Worksheet image');
        node('strong','Worksheet image',reference);
        source=node('img');
        source.alt=original.alt || 'Worksheet image';
        source.src=imageUrl(original.id);
        zoomControl(reference,source,node,button);
    }
    const setup=node('div',null,top);
    const picker=target?null:drawingPicker(setup,figures,item,node,field,id=>choose(id));
    const alt=field(setup,'Image description for students',original.alt || '',null,{rows:2});
    alt.maxLength=500;
    alt.required=true;
    const describe=()=>alt.setCustomValidity(alt.value.trim()?'':'Describe the image for students.');
    alt.oninput=describe;
    alt.dataset.drawingAlt='';
    describe();
    const warning=node('p',null,dialog);
    warning.setAttribute('role','alert');
    const slot=node('div',null,dialog);
    function current() {
        if (!dialog.open) return false;
        if (active() && before===JSON.stringify(item)) return true;
        warning.textContent='This question changed. Close the editor and reopen the current drawing.';
        warning.scrollIntoView({block:'nearest'});
        return false;
    }
    let selected;
    function choose(id,preset) {
        if (!current() || (slot.querySelector('[data-figure-reset]:not([hidden])') &&
                !confirm('Replace your current drawing settings with the example? The worksheet stays unchanged.'))) {
            picker.value=selected;
            return;
        }
        picker.value=id;
        edit(id,preset);
        if (preset || !picker.matches(':focus')) {
            const title=slot.querySelector('summary');
            title.focus({preventScroll:true});
            title.scrollIntoView({block:'nearest'});
        }
    }
    function edit(id,preset) {
        selected=id;
        slot.replaceChildren();
        const details=node('details',null,slot);
        node('summary',figures[id][0]+' settings',details);
        details.open=true;
        const image=node('img');
        image.src=imageUrl(target?original.id:id);
        image.alt=target?original.alt:figures[id][0];
        parameterEditor(id,target?original:{},details,image,(rendered,params)=>{
            if (!details.isConnected || !current() || !alt.reportValidity()) return '';
            const drawing={id:rendered,source:id,params,alt:alt.value.trim()};
            review(drawing,commit=>{
                if (!details.isConnected || !current()) return;
                dialog.close();
                commit();
            });
            return '';
        },dialog,item,{
            preset,initial:target?'Original drawing':'Starting example',
            applyLabel:target?'Review scoring areas':'Compare with worksheet'
        });
    }
    edit(target?(original.source || original.id):picker.value);
    dialog.showModal();
    if (source) suggestDrawing({parent:setup,source,node,button,figures,choose});
}
