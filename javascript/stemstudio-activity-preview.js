import {linePlayer} from './stemstudio-worksheet-practice.js?v=1';
import '../assessment/libs/figurelocks.js?v=1';
import '../assessment/libs/figurepoints.js?v=9';
import {publicGraph} from './stemstudio-graph-activity.js?v=6';
import '../assessment/libs/figuresegments.js?v=2';
import {publicSegments} from './stemstudio-segment-activity.js?v=2';
import '../assessment/libs/figuregrid.js?v=5';
// Bind only local player code to the sanitized question in this preview.
import '../assessment/libs/figuretriangle.js?v=2';
import '../assessment/libs/figureangle.js?v=3';
import '../assessment/libs/figuremolecule.js?v=6';
import {moleculeConfig} from './stemstudio-molecule.js?v=1';
import {moleculeModels} from './stemstudio-molecule-models.js?v=1';
import '../assessment/libs/figuretarget.js?v=6';
import '../assessment/libs/figureviews.js?v=3';
import '../assessment/libs/plantcell/answer.js?v=7';
import {loadSpecimen,specimenParts} from './stemstudio-specimen.js?v=12';

let nextView = 0;
async function previewPlant(host,box,count,type) {
    let model, fallback, answer;
    try {
        const {parts}=await loadSpecimen(type);
        if (!host.isConnected || !box.isConnected || host.dataset.ready) return;
        fallback=[...host.childNodes];
        answer=box.value;
        model=window.plantcellStart({parts,count,...(type==='flower3d'?{flower:true}:{})},host,box);
    } catch {
        // Keep the numbered list and the current response usable even
        // when the 3D asset is unavailable or out of date.
        if (!host.isConnected || !box.isConnected) return;
        if (fallback) {
            host.replaceChildren(...fallback);
            delete host.dataset.ready;
            box.value=answer;
        }
        const notice=document.createElement('p');
        notice.setAttribute('role','status');
        notice.textContent='3D view unavailable. Use the numbered list and answer box. ';
        const retry=document.createElement('button');
        retry.type='button';
        retry.textContent='Retry 3D view';
        retry.onclick=()=>{
            notice.remove();
            box.focus();
            previewPlant(host,box,count,type);
        };
        notice.append(retry);
        host.prepend(notice);
        return;
    }
    releaseOnRemoval(host,model);
}

function releaseOnRemoval(host,model) {
    if (!model) return;
    // Live previews are replaced on edit, switch, or close. Release the
    // canvas observer and any pending draw even if an ancestor was removed.
    const removal = new MutationObserver(()=>{
        if (host.isConnected) return;
        removal.disconnect();
        model.destroy();
    });
    removal.observe(document.body,{childList:true,subtree:true});
}

export function previewActivity(rendered,source) {
    const line=linePlayer(source);
    if (!line && !['figuretarget','figureviews','plantcell','flower3d','figuregrid','figurepoints','figuretriangle','figureangle','figuremolecule'].includes(source?.type)) return;
    const box = rendered.querySelector('input[name="qn0"]');
    const host = box?.closest('p')?.previousElementSibling;
    if (host?.tagName !== 'DIV') return;
    box.dataset.trialField=box.name;
    box.removeAttribute('name');
    for (const type of ['input','change']) rendered.addEventListener(type,e=>e.stopPropagation());
    if (line) {
        window.FigurePoints.attach(host,box,line);
    } else if (source.type === 'figuremolecule') {
        releaseOnRemoval(host,window.FigureMolecule.mount(host,moleculeConfig(source,moleculeModels),box));
    } else if (source.type === 'figureangle' && source.angle) {
        // Only learner settings cross into the player. Reuse the image
        // resolved by the renderer, including its verified upload path.
        const {mode,start,side,scale,step,readout}=source.angle;
        const config={angle:{mode,start,side,scale,step,readout}};
        if (mode==='measure') {
            const img=host.querySelector('img');
            if (!img) return;
            config.image={src:img.src,alt:img.alt};
        }
        releaseOnRemoval(host,window.FigureAngle.mount(host,config,box));
    } else if (source.type === 'figurepoints' && source.graph?.mode==='segments') {
        releaseOnRemoval(host,window.FigureSegments.attach(host,box,publicSegments(source)));
    } else if (source.type === 'figurepoints') {
        const {labels,min,max}=source;
        window.FigurePoints.attach(host,box,source.graph?publicGraph(source):{labels,min,max});
    } else if (source.type === 'figuregrid') {
        window.FigureGrid.attach(host,box,source.grid,source.showMeasurements);
    } else if (source.type === 'figuretriangle' && source.triangle) {
        const {base,offset,height}=source.triangle;
        window.FigureTriangle.attach(host,box,{base,offset,height,showMeasurements:source.showMeasurements!==false});
    } else if (source.type === 'figuretarget') {
        const image = host.querySelector('img');
        if (!image) return;
        // The static-preview height cap would compress a zoomed drawing.
        image.style.maxHeight = 'none';
        window.figuretargetAttach(host,box);
    } else if (source.type === 'figureviews' && host.matches('.fv-root')) {
        // The player's thumbnail buttons reference these panels by ID.
        window.figureviewsStart({id:'studio_view_'+(++nextView),slider:source.slider===true},host,box);
    } else if (specimenParts(source.type) && source.targets?.length) {
        const plant = host.querySelector('ul')?.parentElement;
        if (plant) return previewPlant(plant,box,source.targets.length,source.type);
    }
}
