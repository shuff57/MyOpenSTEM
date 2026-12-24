import {openFigureQuestion} from './stemstudio-place-answers.js?v=14';

// Let teachers start with their own artwork even if the catalog is offline.
// The editor uses the server's normalized PNG for both placement and grading.
// The source filename never becomes the question title or student description.
export function imageQuestionButton({root,node,button,field,form,state,api,imageUrl,active,apply,renderEngineCheck}) {
    const launch=button('Use my image…',form,start);
    launch.setAttribute('aria-haspopup','dialog');
    function start() {
        if (!active() || !launch.isConnected || form.hidden) return;
        const draft=state.draft;
        const original=JSON.stringify(draft);
        const dialog=node('dialog',null,root);
        const heading='Place answers on your image';
        dialog.className='studio-figure-file studio-image-question';
        dialog.setAttribute('aria-label',heading);
        for (const type of ['input','change']) dialog.addEventListener(type,e=>e.stopPropagation());
        const current=()=>active() && !form.hidden && state.draft===draft && JSON.stringify(draft)===original;
        node('h2',heading,dialog);
        node('p','Choose a PNG, JPEG or WebP up to 4 MB and 16 megapixels. Remove names, solutions and other private details first.',dialog);
        const file=field(dialog,'Image file','',null,{type:'file'});
        file.accept='image/png,image/jpeg,image/webp';
        file.autofocus=true;
        node('p','Uploading saves a copy for students. You can check the picture and place answers before adding the question.',dialog);
        const status=node('p','',dialog);
        status.setAttribute('role','status');
        status.tabIndex=-1;
        const actions=node('div',null,dialog);
        actions.className='studio-actions';
        button('Cancel',actions,()=>dialog.close());
        const next=button('Upload image',actions,upload);
        next.className='studio-primary';
        next.disabled=true;
        let editing=false;
        dialog.onclose=()=>{
            dialog.remove();
            if (!editing && launch.isConnected) launch.focus({preventScroll:true});
        };
        file.onchange=()=>{
            const selected=file.files[0];
            status.textContent=selected && !selected.size?'Choose a nonempty image.':
                selected?.size>4000000?'Choose an image up to 4 MB.':'';
            next.disabled=!selected || !!status.textContent;
        };
        async function upload() {
            if (next.disabled || !dialog.open || !file.files[0]) return;
            const stale='The draft changed. Cancel and start again from the current draft.';
            if (!current()) return problem(stale);
            if (!draft.published && draft.questions.length>=100) return problem('Start another draft after 100 questions.');
            const data=new FormData();
            data.set('file',file.files[0],'figure');
            file.disabled=next.disabled=true;
            status.textContent='Saving the student image…';
            try {
                const {id}=await api('saveIllustration',data);
                if (!dialog.open) return;
                if (!current()) return problem(stale);
                if (typeof id!=='string' || !/^studio-[a-f0-9]{64}$/.test(id))
                    throw Error('The uploaded image could not be opened.');
                editing=true;
                dialog.close();
                // A slow catalog response may have rebuilt the filter controls.
                const trigger=form.querySelector('.studio-upload-question') || form.querySelector('input');
                openFigureQuestion({root,node,button,field,state,api,entry:{id,title:'Figure question'},
                    src:imageUrl(id),checkLabels:'upload',active,apply,renderEngineCheck,trigger});
            } catch (error) {
                if (!dialog.open) return;
                file.disabled=next.disabled=false;
                problem(error.message);
            }
        }
        function problem(text) {
            status.textContent=text;
            status.focus();
        }
        dialog.showModal();
    }
    launch.classList.add('studio-upload-question');
    return launch;
}
