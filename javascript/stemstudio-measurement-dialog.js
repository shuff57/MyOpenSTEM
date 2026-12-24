import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';

// The worksheet editor and the assignment builder use the same instrument
// and collect a teacher-confirmed answer, never a guessed angle from pixels.
// A relationship diagram may deliberately distort a missing angle. Never
// suggest using pixel measurements in place of solving the original task.
export function diagramToScale(item) {
    return ![item.title,item.prompt,item.diagram?.alt,item.sourceWarning].some(value=>
        typeof value==='string' && /\b(?:not|isn['’]t|aren['’]t)\s+(?:necessarily\s+)?(?:drawn\s+)?(?:exactly\s+)?to[\s-]+scale\b|\bnot[- ]to[- ]scale\b/i.test(value));
}

export function openMeasurement({root,node,button,field,id,src,validAngle,card,
        active=()=>true,stale=()=>{},validate=()=>'',apply,offline=false}) {
    if (root.querySelector('.studio-measure-copy[open]')) return;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-redraw studio-measure-copy';
    dialog.setAttribute('aria-label','Measure an angle');
    for (const event of ['input','change']) dialog.addEventListener(event,e=>e.stopPropagation());
    const title=node('h2','Measure an angle',dialog);
    title.tabIndex=-1;
    title.autofocus=true;
    node('p',offline?'Set a one-point answer key for this picture. After saving you can edit the tool, try answers and set partial credit.':
        'Create a separate 1-point question using this image. Only the submitted angle earns credit. The original question stays in your draft.',dialog);
    const columns=node('div',null,dialog);
    columns.className='studio-redraw-grid';
    const preview=node('section',null,columns);
    node('h3','Check the drawing',preview);
    node('p','Align the protractor or enter the answer yourself. Students start at 0° and type their reading. You can change their tools and credit after adding.',preview);
    const host=node('div',null,preview);
    const settings=node('section',null,columns);
    node('h3','Teacher answer',settings);
    const target=field(settings,'Correct angle in degrees','',edit);
    target.inputMode='numeric';
    target.autocomplete='off';
    target.placeholder='0–180';
    const tolerance=field(settings,'Full-credit tolerance in degrees',2,edit,{type:'number',min:0,max:179,step:1});
    const band=node('p',null,settings);
    band.className='studio-measure-band';
    const prompt=field(settings,'New student prompt','',edit,{rows:3});
    prompt.placeholder='Name the angle and ask for its measure to the nearest degree.';
    prompt.maxLength=2000;
    const description=field(settings,'Student image description','',edit,{rows:3});
    description.placeholder='Describe the vertex, arms and labels without giving away the angle.';
    description.maxLength=500;
    for (const el of [target,tolerance,prompt,description]) el.required=true;
    const check=field(settings,'I checked that the angle is drawn to scale and that students won’t see the answer in the image or description.',
        false,checked=>{confirmed=checked?signature():''; update();},{type:'checkbox'});
    check.parentElement.prepend(check);
    const status=node('p',null,dialog);
    status.setAttribute('role','status');
    status.tabIndex=-1;
    const footer=node('div',null,dialog);
    footer.className='studio-actions';
    button('Cancel',footer,()=>dialog.close());
    const add=button(offline?'Save measurement':'Add measurement question',footer,submit);
    add.className='studio-primary';
    let confirmed='',submitted=false,ready=false;
    const signature=()=>JSON.stringify([target.value,tolerance.value,prompt.value,description.value]);
    const original=signature();
    protectDialogChanges(dialog,()=>signature()!==original,status);
    function edit() {
        confirmed='';
        check.checked=false;
        update();
    }
    function issue(text) {
        status.className='studio-error';
        status.textContent=text;
        status.focus();
    }
    function proposal() {
        return {type:'figureangle',title:'Measure an angle',points:1,
            angle:{mode:'measure',start:0,side:'right',scale:'single',step:1,readout:false},
            prompt:prompt.value.trim(),targetImage:{id,alt:description.value.trim()},
            target:globalThis.FigureAngle.parse(target.value),tolerance:tolerance.valueAsNumber};
    }
    function update() {
        const next=proposal();
        const {target:angle,tolerance:range}=next;
        const keyed=angle!==null && Number.isInteger(range) && range>=0 && range<Math.max(angle,180-angle);
        band.textContent=keyed?'Full credit from '+Math.max(0,angle-range)+'° to '+Math.min(180,angle+range)+'° inclusive.':'';
        const problem=!ready?'Check the image before continuing.':
            angle===null?'Enter a whole angle from 0° to 180° or choose Use measurement.':
            !keyed?'Choose a whole-number tolerance that leaves some answers outside the range.':
            !next.prompt || next.prompt.length>2000?'Write a student prompt naming the angle.':
            !diagramToScale({prompt:next.prompt,diagram:next.targetImage})?'Use a drawing that is to scale.':
            !validAngle(next)?'Describe the image for students.':'';
        check.disabled=!!problem;
        if (problem || confirmed!==signature()) check.checked=false;
        add.disabled=submitted || !check.checked;
        status.className='';
        status.textContent=problem || (check.checked?(offline?'Ready to save.':'Ready to add for review.'):'Confirm the scale and check for visible answers.');
        return next;
    }
    function submit() {
        if (submitted || !dialog.open || add.disabled) return;
        if (!active()) {
            dialog.close();
            return stale();
        }
        const next=update();
        if (add.disabled) return issue('The question changed. Review the settings again.');
        const problem=validate(next);
        if (problem) return issue(problem);
        submitted=add.disabled=true;
        dialog.close();
        apply(next);
    }
    const close=()=>dialog.close();
    card?.addEventListener('studio-remove',close);
    let player;
    dialog.onclose=()=>{
        player?.destroy();
        card?.removeEventListener('studio-remove',close);
        dialog.remove();
    };
    dialog.showModal();
    player=globalThis.FigureAngle.mount(host,{
        angle:{mode:'measure',start:0,side:'right',scale:'single',step:1,readout:true},
        image:{src,alt:'Teacher preview of the diagram to measure.'}
    },target);
    const image=host.querySelector('img');
    function loaded() {
        ready=Boolean(image?.complete && image.naturalWidth);
        update();
    }
    image?.addEventListener('load',loaded,{once:true});
    loaded();
}
