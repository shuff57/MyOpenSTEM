import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {zoomControl,previewQueue} from './stemstudio-figure-preview.js?v=6';
import {readWorksheetPixels} from './stemstudio-raster.js?v=3';
import {setupOutline,outlineStyles} from './stemstudio-outline-controls.js?v=1';

// The crop stays attached until the teacher has checked the actual rendered
// preview. Every edit uses normal verSHion geometry, with no OCR or AI call.
export function offerOutline({root,node,field,button,api,imageUrl,item,actions,active,apply}) {
    const crop=item.diagram;
    const studioFile=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
    if (!studioFile(crop?.id) || crop.source || crop.originalCrop) return;
    const launch=button('Trace an outline',actions,()=>{
        if (!active() || item.diagram!==crop) return;
        const initial=JSON.stringify(item);
        const dialog=node('dialog',null,root);
        dialog.className='studio-figure-file studio-redraw studio-outline';
        dialog.setAttribute('aria-label','Trace an outline');
        node('style',outlineStyles,dialog);
        const top=node('div',null,dialog);
        top.className='studio-section-heading';
        node('h2','Editable worksheet drawing',top);
        button('Cancel',top,()=>dialog.close());
        const start=crop.alt || '';
        const alt=field(dialog,'Image description for students',start,null,{rows:2});
        alt.required=true;
        alt.maxLength=500;
        alt.oninput=()=>alt.setCustomValidity('');
        node('p','Keep the worksheet image if the question needs marks or dimensions the new drawing does not show.',dialog);
        if (item.pin || item.parts?.some(p=>p.pin))
            node('p','Changing the drawing clears answer positions. Place the answers again before assigning.',dialog).className='studio-review';
        const notice=node('p',null,dialog);
        notice.setAttribute('role','status');
        const panel=node('div',null,dialog);
        let dirty=false;
        const current=()=>dialog.open && active() && item.diagram===crop && JSON.stringify(item)===initial;
        const check=()=>{
            if (current()) return;
            notice.textContent='This question changed. Close the comparison and reopen the current image.';
            throw Error(notice.textContent);
        };
        protectDialogChanges(dialog,()=>dirty || alt.value.trim()!==start.trim(),notice);
        dialog.addEventListener('close',()=>{
            panel.dispatchEvent(new Event('trace-suspend'));
            dialog.remove();
        },{once:true});
        dialog.showModal();
        const focus=setupOutline({panel,node,field,button,image:imageUrl(crop.id),allowCanvas:false,
            tools:{readWorksheetPixels,previewQueue,zoomControl},active:()=>dialog.open,
            onDraftChange:value=>{dirty=value;},
            async render(params) {
                check();
                const {png}=await api('renderFigure',{id:'geometry-diagram',params,preview:true});
                check();
                return 'data:image/png;base64,'+png;
            },
            async apply(params) {
                check();
                const description=alt.value.trim();
                if (!description || description.length>500) {
                    alt.setCustomValidity('Describe the drawing in up to 500 characters.');
                    alt.reportValidity();
                    throw Error('Check the student description before applying.');
                }
                panel.inert=alt.disabled=true;
                notice.textContent='Saving the drawing…';
                try {
                    const {id}=await api('renderFigure',{id:'geometry-diagram',params});
                    check();
                    if (!studioFile(id)) throw Error('Check the drawing and try again.');
                    dialog.close();
                    apply(crop,{id,source:'geometry-diagram',params,alt:description});
                } catch (error) {
                    panel.inert=alt.disabled=false;
                    notice.textContent=error.message;
                    throw error;
                }
            }
        });
        focus?.focus();
    });
    launch.title='Turn a triangle or quadrilateral into an editable drawing. Check the corners before applying.';
    launch.setAttribute('aria-haspopup','dialog');
    return launch;
}
