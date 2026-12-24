import {reviewReplacement} from './stemstudio-figure-context.js?v=5';
import {editVector} from './stemstudio-vector-editor.js?v=10';

// All rectangles are in the source image's pixel coordinates.
export function pagePoint(event,canvas) {
    const rect=canvas.getBoundingClientRect();
    const pixel=(v,size)=>Math.max(0,Math.min(size,Math.round(v*size)));
    return [pixel((event.clientX-rect.left)/rect.width,canvas.width),
        pixel((event.clientY-rect.top)/rect.height,canvas.height)];
}

export function selection([a,b],[x,y]) {
    return [Math.min(a,x),Math.min(b,y),Math.abs(a-x),Math.abs(b-y)];
}

export function validCrop([x,y,w,h],canvas) {
    return [x,y,w,h].every(Number.isInteger) && x>=0 && y>=0 && w>=8 && h>=8 &&
        x+w<=canvas.width && y+h<=canvas.height;
}

export function applyCrop(item,id,alt,page) {
    const labels=item.diagram?.labels;
    const next={id,alt};
    reviewReplacement(item,next);
    item.diagram=next;
    delete item.missingImage;
    if (labels) item.diagram.labels=labels;
    delete item.figure;
    delete item.pin;
    for (const part of item.parts || []) delete part.pin;
    for (const key of ['sourceCheck','answerSeal','answerCheck','verification']) delete item[key];
    if (item.worksheetImport) {
        if (page) item.sourcePage=page;
        item.verified=item.answerVerified=item.approved=false;
    }
}

// Only an unmodified worksheet image is eligible. An editable drawing may
// retain a matching originalCrop, but it is a different teacher decision.
export function sharedCropRows(item,questions,sources,source) {
    const rows=matchingCropRows(item.diagram?.id,item.sourcePage,questions,sources,source);
    return rows.some(row=>row.item===item)?rows:[];
}

export function matchingCropRows(id,page,questions,sources,source) {
    if (!source || !/^studio-[a-f0-9]{64}$/.test(id) || !Number.isInteger(page) || page<1 || page>9999) return [];
    const matches=q=>q.worksheetImport===true && sources.get(q)===source && q.sourcePage===page &&
        q.diagram?.id===id && !q.figure && Object.keys(q.diagram).every(k=>['id','alt','labels','allowPartialPins','pdfObjects'].includes(k));
    return questions.map((item,index)=>({item,index})).filter(row=>matches(row.item));
}

export function openCrop({root,node,field,button,api,item,source,targets=[],active,applied,checkDrawingSize}) {
    const dialog=node('dialog',null,root);
    dialog.className='studio-crop';
    dialog.setAttribute('aria-labelledby','studio-crop-heading');
    node('h2','Crop from worksheet',dialog).id='studio-crop-heading';
    node('p','Drag around the figure, including its labels. Only the selected area will appear in the question.',dialog);
    const originalPage=item.worksheetImport && item.missingImage && Number.isInteger(item.sourcePage) &&
        item.sourcePage>0 && item.sourcePage<=9999 ? item.sourcePage : 0;
    if (originalPage) node('p','This question came from page '+originalPage+
        '. Check that the picture matches the question before you use it.',dialog);
    const controls=node('div',null,dialog);
    controls.className='studio-actions';
    const file=field(controls,'PDF or image up to 20 MB','',null,{type:'file'});
    file.accept='.pdf,image/png,image/jpeg,image/webp';
    const pages=node('div',null,controls);
    pages.className='studio-crop-pages';
    pages.hidden=true;
    const prev=button('Previous',pages,()=>load(current-1));
    const page=field(pages,'Page',1,null,{type:'number',min:1,step:1});
    const total=node('span','',pages);
    const next=button('Next',pages,()=>load(current+1));
    const first=button('Open first page',pages,()=>load(1));
    first.hidden=true;
    const status=node('p','Choose the original worksheet or a screenshot to start.',dialog);
    status.setAttribute('role','status');
    const main=node('div',null,dialog);
    main.className='studio-crop-main';
    const stage=node('div',null,main);
    stage.className='studio-crop-stage';
    const canvas=node('canvas',null,stage);
    canvas.setAttribute('aria-label','Worksheet page. Use the four pixel fields to select an area without dragging.');
    const side=node('div',null,main);
    node('strong','Student preview',side);
    const preview=node('canvas',null,side);
    preview.setAttribute('aria-label','Selected area');
    const bounds=node('div',null,side);
    bounds.className='studio-crop-bounds';
    const inputs=['Left','Top','Width','Height'].map((label,i)=>
        field(bounds,label+' (px)','',paint,{type:'number',min:i<2?0:8,step:1}));
    const tools=node('div',null,side);
    tools.className='studio-actions';
    button('Reset crop',tools,reset);
    const zoom=button('Zoom in',tools,()=>{
        const enlarged=stage.classList.toggle('enlarged');
        zoom.textContent=enlarged?'Fit page':'Zoom in';
    });
    const alt=field(side,'Image description for students','',paint,{rows:3});
    alt.maxLength=500;
    alt.required=true;
    const kind=node('p','',side);
    const originalSource=source;
    let group,share,details;
    if (targets.length>1) {
        group=node('div',null,dialog);
        group.hidden=true;
        share=field(group,'Replace this image in all '+targets.length+' matching questions on page '+item.sourcePage,false,on=>{
            details.open=on;
            save.textContent=on?'Use crop for '+targets.length+' questions':'Use crop';
        },{type:'checkbox'});
        share.style.width='auto';
        details=node('details',null,group);
        node('summary','Review '+targets.length+' affected questions',details);
        node('p','All listed questions will use this crop and description. Answer positions, prior approvals and verification will be cleared. Prompts and teacher references stay unchanged.',details);
        const list=node('ol',null,details);
        for (const {item:q,index} of targets) {
            const positions=[q,...(q.parts||[])].filter(part=>part.pin).length;
            const info=[q.title||q.prompt||'Untitled question'];
            if (positions) info.push(positions+' answer position'+(positions===1?'':'s'));
            if (q.approved || q.verified) info.push('approved');
            else if (q.answerVerified) info.push('answer checked');
            node('li',info.join(' · '),list).value=index+1;
        }
    }
    const actions=node('div',null,dialog);
    actions.className='studio-actions';
    const cancel=button('Cancel',actions,()=>dialog.close());
    const edit=button('Edit PDF drawing',actions,extract);
    edit.hidden=edit.disabled=true;
    const save=button('Use crop',actions,submit);
    save.className='studio-primary';
    let image,current=1,count=1,request=0,drag=null,saving=false,selectionId=0;
    const read=()=>inputs.map(input=>input.valueAsNumber);
    function write(box) {
        inputs.forEach((input,i)=>{input.value=box[i];});
        paint();
    }
    function reset() {
        write([0,0,'','']);
    }
    function paint() {
        selectionId++;
        const box=read();
        const valid=image && validCrop(box,canvas);
        edit.disabled=!!saving || !valid || pages.hidden;
        save.disabled=saving || !valid || !alt.value.trim();
        preview.hidden=!valid;
        if (!image) return;
        const ctx=canvas.getContext('2d');
        ctx.clearRect(0,0,canvas.width,canvas.height);
        ctx.drawImage(image,0,0);
        if (!valid) {
            status.textContent=source.name+' · '+canvas.width+' × '+canvas.height+' px · Select at least 8 × 8 pixels.';
            return;
        }
        const [x,y,w,h]=box;
        ctx.fillStyle='rgba(16,27,43,.55)';
        ctx.beginPath();
        ctx.rect(0,0,canvas.width,canvas.height);
        ctx.rect(x,y,w,h);
        ctx.fill('evenodd');
        ctx.lineWidth=Math.max(2,canvas.width/400);
        ctx.strokeStyle='#0074cc';
        ctx.strokeRect(x,y,w,h);
        // Never copy the shaded overlay or the selection border.
        preview.width=w;
        preview.height=h;
        preview.getContext('2d').drawImage(image,x,y,w,h,0,0,w,h);
        status.textContent=source.name+' · '+w+' × '+h+' px'+(alt.value.trim()?'':' · Add a description to use this crop.');
    }
    function move(event) {
        if (!drag || drag.id!==event.pointerId) return;
        write(selection(drag.start,pagePoint(event,canvas)));
    }
    canvas.onpointerdown=event=>{
        if (!image || saving || drag || event.button!==0) return;
        canvas.setPointerCapture(event.pointerId);
        drag={start:pagePoint(event,canvas),id:event.pointerId};
    };
    canvas.onpointermove=move;
    canvas.onpointerup=event=>{
        move(event);
        if (drag?.id===event.pointerId) drag=null;
    };
    canvas.onlostpointercapture=()=>{drag=null;};
    async function load(n) {
        if (saving || !source) return;
        const serial=++request;
        if (group) {
            group.hidden=true;
            share.checked=details.open=false;
            save.textContent='Use crop';
        }
        image=null;
        drag=null;
        first.hidden=true;
        main.hidden=save.disabled=true;
        const pdf=source.type==='application/pdf' || /\.pdf$/i.test(source.name);
        pages.hidden=!pdf;
        edit.hidden=!pdf;
        edit.disabled=true;
        ++selectionId;
        kind.textContent=(pdf?'Edit the PDF’s lines and labels if available, or use a flat image. ':'')+
            'Replacing a figure clears answer positions and prior approval.';
        page.value=n;
        prev.disabled=next.disabled=page.disabled=true;
        status.textContent='Opening worksheet…';
        let url;
        try {
            if (!source.size || source.size>20971520) throw new Error('Choose a PDF or image up to 20 MB.');
            const img=new Image();
            if (pdf) {
                const data=new FormData();
                data.set('file',source);
                data.set('page',n);
                const result=await api('cropPreview',data);
                if (serial!==request) return;
                count=result.pages;
                img.src='data:image/png;base64,'+result.png;
            } else {
                if (!['image/jpeg','image/png','image/webp'].includes(source.type))
                    throw new Error('Choose a PDF, PNG, JPEG or WebP image.');
                img.src=url=URL.createObjectURL(source);
            }
            await img.decode();
            if (serial!==request) return;
            if (img.naturalWidth*img.naturalHeight>16000000)
                throw new Error('Choose an image up to 16 megapixels or use a screenshot.');
            current=n;
            page.max=count;
            total.textContent='of '+count;
            prev.disabled=n<=1;
            next.disabled=n>=count;
            image=img;
            canvas.width=img.naturalWidth;
            canvas.height=img.naturalHeight;
            inputs.forEach((input,i)=>{input.max=i%2?canvas.height:canvas.width;});
            main.hidden=false;
            if (group) group.hidden=source!==originalSource || current!==item.sourcePage || current>count;
            stage.scrollTo(0,0);
            reset();
        } catch(error) {
            if (serial===request) {
                first.hidden=!pdf || n===1;
                status.textContent=error.message+' Try another page or choose an image.';
            }
        } finally {
            if (serial===request) page.disabled=false;
            if (url) URL.revokeObjectURL(url);
        }
    }
    page.onchange=()=>{
        if (!page.checkValidity() || !page.value) page.value=current;
        else load(page.valueAsNumber);
    };
    file.onchange=()=>{
        if (!file.files[0] || saving) return;
        source=file.files[0];
        total.textContent='';
        page.max=9999;
        alt.value='';
        const pdf=source.type==='application/pdf' || /\.pdf$/i.test(source.name);
        load(pdf && originalPage ? originalPage : 1);
    };
    async function extract() {
        if (edit.disabled || !dialog.open || !source || !image || pages.hidden || !validCrop(read(),canvas)) return;
        const version=++selectionId,file=source,serial=request,box=read();
        const all=!!share?.checked && !group.hidden;
        const rows=all?targets:[{item}];
        const selected=()=>dialog.open && !saving && version===selectionId && serial===request &&
            source===file && box.every((n,i)=>n===read()[i]) && all===(!!share?.checked && !group.hidden);
        const ok=()=>selected() && active(all);
        if (!ok()) {
            status.textContent='The question changed. Reopen the crop to edit this drawing.';
            return;
        }
        const body=new FormData();
        body.set('file',file);
        body.set('page',current);
        body.set('bounds',JSON.stringify({box,canvas:[canvas.width,canvas.height]}));
        edit.disabled=true;
        status.textContent='Looking for printed lines and labels in this area…';
        try {
            const {drawing}=await api('pdfDrawing',body);
            if (!selected()) return;
            if (!active(all)) throw new Error('The question changed. Reopen the crop to edit this drawing.');
            if (new TextEncoder().encode(JSON.stringify(drawing)).length*rows.length>2000000)
                throw new Error('This drawing is too large to copy to all these questions. Try one question at a time.');
            status.textContent='Compare the drawing with the worksheet before using it.';
            await editVector({root,node,field,button,api,drawing,original:preview,description:alt.value.trim(),
                checkSize:result=>{
                    if (!checkDrawingSize) return;
                    const changes=new Map();
                    for (const {item:q} of rows) {
                        const next=structuredClone(q);
                        applyCrop(next,result.id,result.alt,current);
                        Object.assign(next.diagram,result);
                        changes.set(q,next);
                    }
                    checkDrawingSize(changes);
                },
                affected:rows.length,active:ok,commit:result=>{
                    if (!ok()) return;
                    for (const row of rows) {
                        applyCrop(row.item,result.id,result.alt,current);
                        Object.assign(row.item.diagram,structuredClone(result));
                    }
                    dialog.close();
                    applied(file,rows.length,true);
                }});
        } catch(error) {
            if (selected()) status.textContent=error.message || 'Choose another area or use the image crop.';
        } finally {
            if (version===selectionId && serial===request && dialog.open) edit.disabled=false;
        }
    }
    async function submit() {
        if (save.disabled || !image || !validCrop(read(),canvas)) return;
        const all=!!share?.checked && !group.hidden;
        const rows=all ? targets : [{item}];
        const valid=()=>dialog.open!==false && active(all) &&
            (!all || (source===originalSource && current===item.sourcePage && !group.hidden && share.checked));
        if (!valid()) {
            status.textContent='The draft changed. Reopen the question before cropping.';
            return;
        }
        const description=alt.value.trim();
        if (!description) return;
        ++selectionId;
        saving=save.disabled=cancel.disabled=edit.disabled=true;
        controls.inert=main.inert=true;
        if (group) group.inert=true;
        status.textContent='Saving the selected area…';
        try {
            const blob=await new Promise(resolve=>preview.toBlob(resolve,'image/png'));
            if (!blob || blob.size>4000000) throw new Error('Choose a smaller crop. The image must be under 4 MB.');
            const form=new FormData();
            form.set('file',blob,'crop.png');
            const {id}=await api('saveIllustration',form);
            if (typeof id!=='string' || !id || (all && !/^studio-[a-f0-9]{64}$/.test(id)))
                throw new Error('Could not save the image. No questions changed. Please try again.');
            if (!valid()) throw new Error('The draft changed. Reopen the question before cropping.');
            for (const row of rows) applyCrop(row.item,id,description,pages.hidden?null:current);
            dialog.close();
            applied(source,rows.length);
        } catch(error) {
            status.textContent=error.message;
        } finally {
            saving=save.disabled=cancel.disabled=false;
            edit.disabled=pages.hidden || !validCrop(read(),canvas);
            controls.inert=main.inert=false;
            if (group) group.inert=false;
        }
    }
    dialog.oncancel=event=>{if (saving) event.preventDefault();};
    dialog.onclose=()=>{request++;dialog.remove();};
    main.hidden=save.disabled=true;
    dialog.showModal();
    if (source) load(Number(item.sourcePage)||1);
}
