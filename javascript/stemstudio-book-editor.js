import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {renderControls} from './bookshelf/c4f4890232/controls.js';
import {bookFile,openBookRenderer,savedTextbook,studentDrawing,textbookEntry,textbookId} from './stemstudio-book-recipes.js?v=2';
import {bookTopics} from './stemstudio-book-topics.js?v=2';
import {textbookAnswers} from './stemstudio-book-answers.js?v=4';
import {bookDescriptions,normalizeDescription as normalize} from './stemstudio-book-descriptions.js?v=2';
import {zoomControl} from './stemstudio-figure-preview.js?v=6';

function download(entry,drawing,description) {
    const body=JSON.stringify(bookFile(entry,drawing,description),null,2);
    const link=document.createElement('a');
    link.download=entry.slug+'.figure.json';
    link.href=URL.createObjectURL(new Blob([body],{type:'application/json'}));
    link.click();
    setTimeout(()=>URL.revokeObjectURL(link.href),60000);
}

// The generator and annotation come from our pinned installation. Even for
// a teacher-supplied draft the browser never inserts SVG into the document.
async function picture(entry,drawing,pins) {
    const img=new Image();
    const svg=studentDrawing(entry,drawing);
    const imageUrl=markup=>'data:image/svg+xml;charset=utf-8,'+encodeURIComponent(markup);
    img.src=imageUrl(svg);
    await img.decode();
    const canvas=document.createElement('canvas');
    canvas.width=2*img.naturalWidth;
    canvas.height=2*img.naturalHeight;
    if (!canvas.width || !canvas.height || canvas.width*canvas.height>4000000)
        throw new Error('Check the size of this drawing.');
    const ctx=canvas.getContext('2d');
    ctx.fillStyle='#fff';
    ctx.fillRect(0,0,canvas.width,canvas.height);
    ctx.drawImage(img,0,0,canvas.width,canvas.height);
    const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
    if (!blob || blob.size>4000000) throw new Error('The picture could not be prepared. Try another reading.');
    // Pinned CHEM 11 uses a grid of one-pixel rules behind every peak.
    // Ignore only that group in the contact check after capturing the PNG.
    // Axes, peak bars, percentages and every other mark remain in the test.
    if (pins.length && entry.recipe==='neon-spectrum') {
        const grid=/<g shape-rendering="crispEdges">(?:\s*<line [^>]*\/>)+\s*<\/g>/;
        // Use a fresh decoder. Firefox may still draw the first frame when
        // the same image element is immediately reused for the contact mask.
        const mask=new Image();
        mask.src=imageUrl(svg.replace(grid,''));
        await mask.decode();
        ctx.fillRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(mask,0,0,canvas.width,canvas.height);
    }
    return {png:blob,overlap:pins.some(pin=>coversInk(ctx,pin))};
}

// The student player may show a 44px field on a phone, plus two pixels
// of padding per side. Check the footprint against the *new* render. A
// measurement can move under a pin even if the frame never changes size.
function coversInk(ctx,pin) {
    const {width,height}=ctx.canvas;
    const x=Number(pin.x),y=Number(pin.y),w=Number(pin.width??40);
    if (![x,y,w].every(Number.isFinite) || w<12 || w>60 || x<0 || x>100 || y<0 || y>100) return true;
    const anchor=(v,m)=>v<m?v/(2*m):v>100-m?1-(100-v)/(2*m):.5;
    const dx=Math.ceil(width*Math.max(25,w)/100);
    const dy=Math.ceil(width*48/300);
    const left=Math.floor(width*x/100-dx*anchor(x,Math.max(13,w/2)))-2;
    const top=Math.floor(height*y/100-dy*anchor(y,10))-2;
    const pixels=ctx.getImageData(left,top,dx+4,dy+4).data;
    for (let i=0;i<pixels.length;i+=4) {
        if (pixels[i+3] && Math.min(pixels[i],pixels[i+1],pixels[i+2])<240) return true;
    }
    return false;
}

let instance=0;
export async function editTextbook({root,node,field,button,api,item,active,checkSize,commit,file}) {
    const original=item.diagram;
    const entry=file?.entry || textbookEntry(original);
    if (!entry || !active()) return;
    const snapshot=JSON.stringify(item);
    const same=textbookEntry(original)===entry;
    const pins=(item.parts || [item]).map(p=>p.pin).filter(Boolean);
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-art studio-book-editor';
    dialog.setAttribute('aria-label','Edit textbook figure');
    dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    const header=node('div',null,dialog);
    header.className='studio-section-heading';
    node('h2',entry.title,header);
    button('Cancel',header,()=>dialog.close());
    const status=node('p','Loading textbook controls…',dialog);
    status.setAttribute('role','status');
    const current=()=>dialog.open && active() && item.diagram===original && JSON.stringify(item)===snapshot;
    const error=err=>{
        status.classList.add('studio-error');
        status.textContent=err.message || 'Could not render that figure. Check the readings.';
    };
    dialog.showModal();
    try {
        const renderer=await openBookRenderer(entry);
        if (!dialog.open) return;
        const base=renderer.restore(entry.params);
        const previous=same ? renderer.restore(original.bookRecipe?.params ?? entry.params) : null;
        const first=file ? renderer.restore(file.params) : previous;
        // A starter may use a shorter, task-specific description than the
        // lesson. Restore it only when the same starter and keys still match.
        const publishedAlt=(previous && textbookAnswers(item,entry,previous.values,base.values)?.starterAlt) || entry.alt;
        // Identify the starter's student wording even for drawings with
        // manual keys and for teacher copies with an edited prompt.
        const starter=bookTopics().find(t=>t.question.diagram.id===textbookId(entry));
        const descriptionsFor=bookDescriptions(entry.recipe,starter?.question.diagram.alt ?? entry.alt,base);
        // Never share a pin check across cards. Keep just the opening,
        // textbook and most recent preview in this dialog, so reverting
        // an edit need not decode and encode the same large drawing twice.
        const previews=new Map();
        function preview(next) {
            if (previews.has(next.svg)) return previews.get(next.svg);
            for (const key of previews.keys()) if (key!==base.svg && key!==first.svg) previews.delete(key);
            const render=picture(entry,next,same ? pins : []).catch(error=>{
                if (previews.get(next.svg)===render) previews.delete(next.svg);
                throw error;
            });
            previews.set(next.svg,render);
            return render;
        }
        const body=node('div',null,dialog);
        const area=node('div',null,body);
        area.className='studio-edit-area';
        const stage=node('div',null,area);
        stage.className='studio-edit-preview';
        const img=node('img');
        zoomControl(stage,img,node,button);
        const note=node('p','',stage);
        note.setAttribute('role','status');
        const controls=node('div',null,area);
        if (entry.recipe==='molecular-prefixes') node('p','Changing a formula does not update the typed compound name. Check both names against the elements and atom counts.',controls);
        if (entry.recipe==='neon-spectrum') node('p','Use three percentages that add up to 100%. The axes and labels follow the readings.',controls);
        if (entry.recipe==='solubility-bars') node('p','Enter whole grams of solute per 100 g of water. The scale runs from 0 to 120.',controls);
        const inputs=node('div',null,controls);
        inputs.className='studio-book-inputs';
        const tools=node('div',null,controls);
        tools.className='studio-actions';
        const reset=button('Reset to textbook',tools,()=>resetForm(base,publishedAlt));
        const revert=button('Revert edits',tools,()=>resetForm(first,initialAlt));
        const description=field(body,'Image description for students','',()=>{
            custom=!descriptionsFor.generated(drawing,description.value);
            describedFor=knownDescriptions.get(normalize(description.value)) ?? descriptionsFor.key(drawing);
            reset.disabled=revert.disabled=false;
            reviewed.checked=false;
            img.alt=description.value;
            ready();
        },{rows:3});
        description.maxLength=500;
        const descriptions=node('div',null,body);
        descriptions.className='studio-actions';
        const suggestion=descriptionsFor.measurement?'Use description from readings':'Use description from figure';
        const suggested=button(suggestion,descriptions,()=>changeDescription(drawing.alt,false));
        if (file?.alt && file.alt!==first.alt) {
            const option=node('details',null,body);
            node('summary','Check the description saved in the file',option);
            node('p',file.alt,option);
            button('Use file description',option,()=>changeDescription(file.alt,true,first));
        }
        if (same && original.alt && original.alt!==first.alt) {
            button('Use current question description',descriptions,()=>changeDescription(original.alt,true,previous));
        }
        const missing=node('p',null,body);
        missing.setAttribute('role','status');
        const grading=node('div',null,body);
        grading.className='studio-book-grading';
        const prompt=node('p',item.prompt,grading);
        const diff=node('ul',null,grading);
        const update=field(grading,'Update these answers with the picture',false,ready,{type:'checkbox'});
        const hold=node('p',null,grading);
        const position=node('p',null,body);
        position.hidden=!pins.length;
        const below=field(body,'Move answers below the picture',false,()=>{
            reviewed.checked=false;
            ready();
        },{type:'checkbox'});
        below.parentElement.hidden=true;
        const reviewed=field(body,'I checked the student picture and description',false,ready,{type:'checkbox'});
        const actions=node('div',null,body);
        actions.className='studio-actions';
        const save=button('Download figure JSON',actions,()=>download(entry,drawing,description.value.trim()));
        const apply=button('Apply figure',actions,store);
        apply.className='studio-primary';
        const initialAlt=file ? (first.original?publishedAlt:first.alt) : original.alt || first.alt;
        let drawing,proposal,describedFor,custom=false,serial=0,saving=false;
        // A description belongs to the readings it was written for.
        // Whitespace edits and pasting an earlier description must not
        // transfer it to a different diagram when the book cannot update it.
        const knownDescriptions=new Map();
        function rememberDescription() {
            if (describedFor && description.value.trim()) knownDescriptions.set(normalize(description.value),describedFor);
        }
        if (previous && original.alt) knownDescriptions.set(normalize(original.alt),descriptionsFor.key(previous));
        if (file?.alt) knownDescriptions.set(normalize(file.alt),descriptionsFor.key(first));
        const stale='This question changed. Close the preview and reopen the figure on the current question.';
        function changeDescription(alt,manual,source) {
            rememberDescription();
            custom=manual && !descriptionsFor.generated(drawing,alt);
            describedFor=descriptionsFor.key(source ?? drawing);
            description.value=img.alt=alt;
            reset.disabled=revert.disabled=false;
            reviewed.checked=false;
            ready();
        }
        function ready() {
            const valid=!!drawing && !saving;
            const text=description.value.trim();
            const incomplete=!!drawing?.gaps?.length && (describedFor!==JSON.stringify(drawing.params) ||
                normalize(text)===normalize(drawing.alt) || normalize(text)===normalize(entry.alt));
            const staleReading=descriptionsFor.stale(drawing,text,describedFor);
            missing.textContent=incomplete ?
                'Update the image description for these changes before you continue. '+drawing.gaps.join(', ')+'.' : staleReading ?
                (descriptionsFor.measurement?'Check the student description against these readings. ':
                    'Check the student description against the changed figure. ')+'Edit it or choose “'+suggestion+'”.' : '';
            missing.hidden=!incomplete && !staleReading;
            const described=!!text && description.value.length<=500 && !incomplete && !staleReading;
            suggested.disabled=!valid || description.value===drawing.alt;
            reviewed.disabled=!valid || !described;
            save.disabled=reviewed.disabled || !reviewed.checked;
            apply.disabled=save.disabled;
            apply.textContent=update.checked?'Apply figure and answers':'Apply figure';
            hold.hidden=!drawing || update.checked || (proposal && !proposal.changes.length);
            if (!hold.hidden) hold.textContent=proposal ?
                'Keep your existing answers and review them in the draft before assigning.' :
                'Check the prompt, values and answer key in the draft before assigning. Automatic updates are available only for a matching starter.';
        }
        function resetForm(start,alt) {
            rememberDescription();
            describedFor=null;
            form.set(start.fields);
            description.value=alt;
            custom=false;
            refresh(alt);
        }
        // Read the visible controls, including temporarily empty numeric
        // inputs. A stale valid preview must never authorize a later save.
        async function refresh(alt) {
            const version=++serial;
            rememberDescription();
            reviewed.checked=update.checked=false;
            drawing=proposal=null;
            ready();
            diff.replaceChildren();
            update.parentElement.hidden=true;
            prompt.hidden=true;
            stage.classList.add('studio-book-pending');
            status.classList.remove('studio-error');
            status.textContent='Checking readings…';
            note.textContent='';
            try {
                const values={};
                for (const input of inputs.querySelectorAll('input,select')) {
                    values[input.name]=input.type==='number'?input.valueAsNumber:input.value;
                }
                const next=renderer.draw(values);
                const {png,overlap}=await preview(next);
                if (!dialog.open || version!==serial) return;
                if (!current()) throw new Error(stale);
                const url=URL.createObjectURL(png);
                const old=img.getAttribute('src');
                img.src=url;
                if (old) URL.revokeObjectURL(old);
                stage.classList.remove('studio-book-pending');
                drawing={...next,png,overlap};
                below.checked=overlap;
                below.parentElement.hidden=!same || !pins.length;
                if (pins.length) position.textContent=!same?'Replacing this picture clears its answer positions. You can place them again.':
                    overlap?'An answer box could cover a reading. Move the answers below the picture or check their positions in the draft.':
                    'The answer boxes fit the new readings. You can keep their positions or move them below.';
                if (!custom) {
                    description.value=alt ?? next.alt;
                    describedFor=descriptionsFor.key(next);
                    custom=!descriptionsFor.generated(next,description.value);
                }
                img.alt=description.value;
                note.textContent=next.notes.join(' ');
                if (custom && description.value!==next.alt)
                    note.textContent+=' Check your custom description against the new readings.';
                status.textContent=next.original?'CHEM 11 · Published textbook figure':'CHEM 11 · Student preview with your readings';
                if (previous) proposal=textbookAnswers(item,entry,previous.values,next.values);
                if (proposal?.changes.length) {
                    prompt.hidden=false;
                    update.parentElement.hidden=false;
                    for (const {label,from,to} of proposal.changes) {
                        const line=node('li',label+' ',diff);
                        node('strong',from+' → '+to,line);
                    }
                }
                reset.disabled=next.original && description.value===publishedAlt;
                revert.disabled=next.svg===first.svg && description.value===initialAlt;
                ready();
            } catch (err) {
                if (version!==serial || !dialog.open) return;
                drawing=null;
                reset.disabled=revert.disabled=false;
                ready();
                note.textContent='Preview unavailable for these readings. Correct the values or revert your edits.';
                error(err);
            }
        }
        const form=renderControls(inputs,{id:'studio-book-'+(++instance),params:renderer.form},first.fields,()=>{});
        // Read the controls directly. An invalid or still-rendering edit has
        // no picture yet, and reverting to the opening values is a clean close.
        description.value=initialAlt;
        const values=()=>JSON.stringify([description,...inputs.querySelectorAll('input,select,textarea')]
            .map(el=>el.type==='checkbox'?el.checked:el.value));
        const opening=values();
        protectDialogChanges(dialog,()=>saving || values()!==opening || update.checked ||
            (drawing && !below.parentElement.hidden && below.checked!==drawing.overlap),status);
        inputs.addEventListener('input',event=>{ if (event.target.tagName!=='SELECT') refresh(); });
        inputs.addEventListener('change',event=>{ if (event.target.tagName==='SELECT') refresh(); });
        dialog.addEventListener('close',()=>{
            previews.clear();
            if (img.hasAttribute('src')) URL.revokeObjectURL(img.src);
        },{once:true});
        async function store() {
            if (saving || !drawing || apply.disabled) return;
            const next=drawing,alt=description.value.trim(),offer=proposal,include=update.checked;
            if (!current()) return error(new Error(stale));
            saving=body.inert=true;
            ready();
            status.textContent='Saving picture…';
            try {
                const result=savedTextbook(entry,next,'studio-'+'0'.repeat(64),alt);
                if ((!include && (!offer || offer.changes.length)) || (next.overlap && !below.checked)) result.bookReview=true;
                const check=()=>{
                    const copy=structuredClone(item);
                    if (include && !offer?.apply(copy)) throw new Error(stale);
                    checkSize(copy,{...result},same,below.checked);
                };
                check();
                if (!next.original) {
                    const data=new FormData();
                    data.set('file',next.png,'picture.png');
                    const {id}=await api('saveIllustration',data);
                    result.id=savedTextbook(entry,next,id,alt).id;
                }
                if (!dialog.open) return;
                if (!current() || drawing!==next) throw new Error(stale);
                // Other cards could have changed during the upload.
                if (!next.original) check();
                if (include && !offer?.apply(item)) throw new Error(stale);
                dialog.close();
                commit(result,same,include,below.checked);
            } catch (err) {
                saving=body.inert=false;
                ready();
                error(err);
            }
        }
        await refresh(initialAlt);
    } catch (err) {
        error(err);
    }
}
