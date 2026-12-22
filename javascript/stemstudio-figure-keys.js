import {zoomControl} from './stemstudio-figure-preview.js?v=6';

// Keep the original controls inside the question so edits retain their native
// undo, autosave and approval behavior. Opening the dialog is navigation only.
export function reviewFigureKeys({item,card,image,keys,open,node,button}) {
    // A native dialog fires close asynchronously. Wait for the controls
    // to return to their original slots before allowing a second opening.
    if (open.disabled || !card.isConnected) return;
    open.disabled=true;
    const dialog=node('dialog',null,card);
    dialog.className='studio-figure-file studio-label-review';
    dialog.setAttribute('aria-label','Check answers with figure');
    const heading=node('h2','Check answers with figure',dialog);
    heading.tabIndex=-1;
    heading.autofocus=true;
    node('p','Changes save with the draft. Use Undo in the editor to reverse a change.',dialog);
    if (item.parts.some(p=>p.type==='essay'))
        node('p','Written responses are graded by hand. Teacher references are optional.',dialog);
    if (item.parts.some(p=>p.pin))
        node('p','This view shows the drawing without answer markers. Check their positions in the editor.',dialog);
    node('p',item.prompt,dialog).style.whiteSpace='pre-wrap';
    const picture=node('div',null,dialog);
    picture.className='studio-label-picture';
    zoomControl(picture,image.cloneNode(false),node,button);
    let active=-1;
    const rows=keys.map((input,i)=>{
        const label=input.closest('label');
        const slot=document.createComment('Answer field');
        label.replaceWith(slot);
        const row=node('div',null,dialog);
        const title=node('strong','Part '+(i+1)+' · '+item.parts[i].prompt,row);
        row.setAttribute('role','group');
        row.setAttribute('aria-label',title.textContent);
        const marker=node('small',' · Empty',title);
        row.append(label);
        const focus=()=>{active=i;};
        input.addEventListener('focus',focus);
        return {title,marker,restore:()=>{
            input.removeEventListener('focus',focus);
            slot.replaceWith(label);
        }};
    });
    const actions=node('div',null,dialog);
    actions.className='studio-actions';
    const count=node('span',null,actions);
    count.setAttribute('role','status');
    const next=button('Next empty',actions,()=>{
        for (let offset=1;offset<=keys.length;offset++) {
            const input=keys[(active+offset)%keys.length];
            if (!input.value.trim()) {
                input.focus({preventScroll:true});
                input.scrollIntoView({block:'center'});
                break;
            }
        }
    });
    button('Done',actions,()=>dialog.close()).className='studio-primary';
    function update() {
        let empty=0;
        keys.forEach((input,i)=>{
            const missing=!input.value.trim();
            rows[i].marker.hidden=!missing;
            rows[i].title.classList.toggle('studio-error',missing);
            if (missing) empty++;
        });
        const text=empty+' of '+keys.length+' empty';
        if (count.textContent!==text) count.textContent=text;
        next.disabled=!empty;
    }
    dialog.oninput=update;
    dialog.onclose=()=>{
        rows.forEach(row=>row.restore());
        dialog.remove();
        open.disabled=false;
        open.focus({preventScroll:true});
    };
    update();
    dialog.showModal();
}
