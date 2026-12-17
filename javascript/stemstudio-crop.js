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
    item.diagram={id,alt};
    delete item.figure;
    delete item.pin;
    for (const part of item.parts || []) delete part.pin;
    for (const key of ['sourceCheck','answerSeal','answerCheck','verification']) delete item[key];
    if (item.worksheetImport) {
        if (page) item.sourcePage=page;
        item.verified=item.answerVerified=item.approved=false;
    }
}

export function openCrop({root,node,field,button,api,item,source,active,applied}) {
    const dialog=node('dialog',null,root);
    dialog.className='studio-crop';
    dialog.setAttribute('aria-labelledby','studio-crop-heading');
    node('h2','Crop from worksheet',dialog).id='studio-crop-heading';
    node('p','Drag around the figure, including its labels. Only the selected area will appear in the question.',dialog);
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
    node('p','Applying a crop replaces the figure with a static image and clears answer positions and prior approval.',side);
    const actions=node('div',null,dialog);
    actions.className='studio-actions';
    const cancel=button('Cancel',actions,()=>dialog.close());
    const save=button('Use crop',actions,submit);
    save.className='studio-primary';
    let image,current=1,count=1,request=0,drag=null,saving=false;
    const read=()=>inputs.map(input=>input.valueAsNumber);
    function write(box) {
        inputs.forEach((input,i)=>{input.value=box[i];});
        paint();
    }
    function reset() {
        write([0,0,'','']);
    }
    function paint() {
        const box=read();
        const valid=image && validCrop(box,canvas);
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
        image=null;
        drag=null;
        main.hidden=save.disabled=true;
        const pdf=source.type==='application/pdf' || /\.pdf$/i.test(source.name);
        pages.hidden=!pdf;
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
            stage.scrollTo(0,0);
            reset();
        } catch(error) {
            if (serial===request) status.textContent=error.message+' Try another page or choose an image.';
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
        load(1);
    };
    async function submit() {
        if (save.disabled || !image || !validCrop(read(),canvas)) return;
        if (!active()) {
            status.textContent='The draft changed. Reopen the question before cropping.';
            return;
        }
        const description=alt.value.trim();
        if (!description) return;
        saving=save.disabled=cancel.disabled=true;
        controls.inert=main.inert=true;
        status.textContent='Saving the selected area…';
        try {
            const blob=await new Promise(resolve=>preview.toBlob(resolve,'image/png'));
            if (!blob || blob.size>4000000) throw new Error('Choose a smaller crop. The image must be under 4 MB.');
            const form=new FormData();
            form.set('file',blob,'crop.png');
            const {id}=await api('saveIllustration',form);
            if (!active()) throw new Error('The draft changed. Reopen the question before cropping.');
            applyCrop(item,id,description,pages.hidden?null:current);
            dialog.close();
            applied(source);
        } catch(error) {
            status.textContent=error.message;
        } finally {
            saving=save.disabled=cancel.disabled=false;
            controls.inert=main.inert=false;
        }
    }
    dialog.oncancel=event=>{if (saving) event.preventDefault();};
    dialog.onclose=()=>{request++;dialog.remove();};
    main.hidden=save.disabled=true;
    dialog.showModal();
    if (source) load(Number(item.sourcePage)||1);
}
