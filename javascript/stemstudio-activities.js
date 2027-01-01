// Figure Studio exports data only. The server compiles the answer key and controls.
import '../assessment/libs/figuregrid.js?v=5';
import {gridEditor,validGrid} from './stemstudio-grid.js?v=1';
import '../assessment/libs/figuretriangle.js?v=1';
import {triangleEditor,validTriangle} from './stemstudio-triangle.js?v=1';
const parts = {vacuole:'Central vacuole',chloroplast:'Chloroplast',nucleus:'Nucleus',
    mitochondrion:'Mitochondrion',cytoplasm:'Cytoplasm',membrane:'Cell membrane',wall:'Cell wall'};
const text = (s, max) => typeof s === 'string' && s.trim() && s.length <= max;
export const isActivity = item => ['plantcell','figureviews','figuretarget','figuregrid','figuretriangle'].includes(item?.type);

// A target's grading coordinates belong to its exact pixels. Never silently
// replace a saved picture to remove labels. Detect original catalog images
// (including byte-identical uploads) and ask about other local pictures.
export async function reviewActivityPictures({questions, tools, root, byId, node, field, conflict}) {
    const pictures = [];
    questions.forEach((item,index) => {
        if (item.type === 'figuretarget') pictures.push({id:item.targetImage.id,index});
        if (item.type === 'figureviews') item.views.forEach((view,i) => pictures.push({id:view.id,index,choice:i+1}));
    });
    if (!pictures.length) return;
    const add = byId('publish');
    const save = byId('save-library');
    const canAdd = !add.disabled;
    add.disabled = save.disabled = true;
    const reminder = node('p','Choose Review questions and check the activity pictures before saving to the library.');
    reminder.id = 'studio-activity-library-note';
    save.before(reminder);
    const notice = node('div');
    notice.id = 'studio-activity-review';
    notice.tabIndex = -1;
    byId('checked-actions').before(notice);
    byId('check-note').textContent += ' Review activity pictures before adding or sharing questions.';
    const note = node('p','Checking activity pictures…',notice);
    note.setAttribute('role','status');
    try {
        const [catalog,lock] = await Promise.all([tools.load(),
            fetch(root.dataset.root + '/img/studio/vershion.lock.json?v=' + root.dataset.catalogVersion)
                .then(response => response.ok ? response.json() : null)]);
        if (!notice.isConnected) return;
        if (!lock?.retained || !lock.source?.contract || lock.source.contract !== catalog.vershion?.contract) throw new Error();
        const sources = new Map();
        for (const [name,asset] of Object.entries(catalog.figureImages)) {
            sources.set(name,name);
            sources.set(asset,name);
            sources.set('studio-'+asset.slice(3),name);
        }
        for (const [name,digest] of Object.entries(lock.retained)) {
            if (Object.hasOwn(catalog.figures,name)) sources.set('studio-'+digest,name);
        }
        const unsafe = pictures.find(({id}) => {
            const name = sources.get(id);
            if (!name) return false;
            const params = catalog.figures[name]?.[3];
            return !params || Object.keys(tools.studentEdits(name,params)).length;
        });
        if (unsafe) {
            note.className = 'studio-error';
            note.textContent = 'Question '+(unsafe.index+1)+(unsafe.choice ? ', figure '+unsafe.choice : '')+
                ' has answer labels enabled. The draft is unchanged. '+(unsafe.choice ?
                'Import a new comparison with student pictures before adding it to the assignment.' :
                'Hide answers on a copy of the original picture, then place the target again on that copy.');
            return;
        }
        const numbers = [...new Set(pictures.map(({index}) => index+1))];
        note.textContent = 'Review the pictures and descriptions at full size in '+(numbers.length===1 ? 'question ' : 'questions ')+
            numbers.join(', ')+'. Check the small print below each drawing for grading notes.';
        field(notice,'I checked the activity pictures for visible answers and teacher notes.',false,checked => {
            if (!notice.isConnected) return;
            save.disabled = !checked || conflict();
            add.disabled = !canAdd || save.disabled;
            reminder.hidden = !save.disabled;
        },{type:'checkbox'}).id = 'studio-activity-pictures-checked';
    } catch {
        note.className = 'studio-error';
        note.textContent = 'Could not check activity pictures against the library. Reload the matching figure library and check the draft again.';
    }
}

const hasFields = (value, fields) => value && typeof value === 'object' && !Array.isArray(value) &&
    Object.keys(value).length === fields.length && fields.every(field=>Object.hasOwn(value, field));

const validTargets = targets => Array.isArray(targets) && targets.length > 0 && targets.length <= 7 &&
    new Set(targets).size === targets.length && targets.every(id=>typeof id==='string' && Object.hasOwn(parts,id));
const shareTargets = ({targets,partial,partWeights}) => partial === true && validTargets(targets) &&
    targets.length >= 2 && hasFields(partWeights,targets);
const validShare = n => Number.isInteger(n) && n >= 1 && n <= 100;

function validZone(zone) {
    const keys=['x','y','rx','ry','credit'];
    return hasFields(zone,zone?.shape==='rectangle' ? [...keys,'shape'] : keys) &&
        keys.every(key=>Number.isInteger(zone[key])) &&
        zone.x>=0 && zone.x<=100 && zone.y>=0 && zone.y<=100 &&
        zone.rx>=1 && zone.rx<=50 && zone.ry>=1 && zone.ry<=50 &&
        zone.credit>=1 && zone.credit<=100;
}

// Some image decoders accept truncated or damaged PNGs. Require complete
// chunks with matching CRCs even when the host has no browser image decoder.
const pngCrc = Uint32Array.from({length:256}, (_,n)=>{
    for (let bit=0;bit<8;bit++) n = (n>>>1) ^ ((n&1) ? 0xedb88320 : 0);
    return n;
});

function completePng(bytes) {
    if (bytes.length<57 || bytes.length>4000000) return false;
    const view = new DataView(bytes.buffer);
    const pixels = view.getUint32(16)*view.getUint32(20);
    if (!pixels || pixels>16000000 || view.getUint32(8)!==13) return false;
    let imageData = false;
    for (let offset=8;offset+12<=bytes.length;) {
        const size = view.getUint32(offset);
        const type = String.fromCharCode(...bytes.subarray(offset+4,offset+8));
        const end = offset+8+size;
        if (end+4>bytes.length || (offset===8)!==(type==='IHDR')) return false;
        let crc = 0xffffffff;
        for (let i=offset+4;i<end;i++) crc = pngCrc[(crc^bytes[i])&255] ^ (crc>>>8);
        if ((~crc>>>0)!==view.getUint32(end)) return false;
        if (type==='IDAT' && size) imageData=true;
        if (type==='IEND') return imageData && size===0 && end+4===bytes.length;
        offset = end+4;
    }
    return false;
}

async function activityPng(png) {
    const invalid = () => Error('Choose a readable PNG up to 4 MB and 16 megapixels.');
    if (!text(png,5333358) || !png.startsWith('data:image/png;base64,iVBORw0KGgo')) throw invalid();
    let bytes;
    try { bytes = Uint8Array.from(atob(png.slice(22)), c=>c.charCodeAt(0)); }
    catch { throw invalid(); }
    if (!completePng(bytes)) throw invalid();
    const blob = new Blob([bytes],{type:'image/png'});
    try {
        if (typeof createImageBitmap==='function') (await createImageBitmap(blob)).close();
        else if (typeof Image==='function') {
            const image = new Image();
            image.src = png;
            await image.decode();
        }
    } catch { throw invalid(); }
    return blob;
}

async function uploadPng(image, api) {
    const data = new FormData();
    data.append('file',image,'figure.png');
    const {id} = await api('saveIllustration',data);
    if (typeof id!=='string' || !/^studio-[0-9a-f]{64}$/.test(id)) throw Error('Image upload failed. Please retry.');
    return id;
}

function checkedGrid(input) {
    const fields=['format','type','title','prompt','points','grid','solution','criteria','partial','showMeasurements'];
    if (input.format!=='figure-activity-4' || input.points!==1 || !text(input.title,254) ||
        !text(input.prompt,2000) || !hasFields(input,fields) || !validGrid(input))
        throw Error('Check the grid outlines, measurements, weights and tolerances.');
    const {format,...item}=input;
    return item;
}

function checkedTriangle(input) {
    const fields=['format','type','title','prompt','points','triangle','solution','criteria','partial'];
    if (Object.hasOwn(input,'showMeasurements')) fields.push('showMeasurements');
    if (input.format!=='figure-activity-3' || input.points!==1 || !text(input.title,254) ||
        !text(input.prompt,2000) || !hasFields(input,fields) || !validTriangle(input))
        throw Error('Check the starting triangle, model answer, measurements and tolerances.');
    const {format,...item}=input;
    return item;
}

export async function readActivity(file, api) {
    if (file.size > 44000000) throw Error('Choose an activity smaller than 44 MB.');
    let input;
    try { input = JSON.parse(await file.text()); } catch { throw Error('Choose a Figure Studio activity JSON file.'); }
    if (input?.type === 'figuregrid') return checkedGrid(input);
    if (input?.type === 'figuretriangle') return checkedTriangle(input);
    // Older importers must reject custom scoring rules they cannot preserve.
    const v2 = input?.format === 'figure-activity-2';
    const extended = v2 && ((input.type==='plantcell' && Object.hasOwn(input,'partWeights')) ||
        (input.type==='figuretarget' && Array.isArray(input.zones) && input.zones.some(z=>z?.shape==='rectangle')));
    if (!isActivity(input) || (!extended && input.format !== 'figure-activity-1') || !text(input.prompt,2000)
        || !text(input.title,254)) throw Error('Choose a graded activity from Figure Studio’s Export menu.');
    if (Object.hasOwn(input,'slider') && (input.type !== 'figureviews' || typeof input.slider !== 'boolean'))
        throw Error('The slider option must be true or false and only applies to figure choices.');
    if (Object.hasOwn(input,'partWeights') && (input.type !== 'plantcell' || !shareTargets(input) ||
        !Object.values(input.partWeights).every(validShare)))
        throw Error('For weighted plant cells, enable partial credit and give each of at least two selected structures 1–100 whole shares.');
    const item = {type:input.type,title:input.title,prompt:input.prompt,points:1};
    if (item.type === 'plantcell') {
        const {targets,partial} = input;
        if (!validTargets(targets) || typeof partial !== 'boolean')
            throw Error('Check the plant structures selected for grading.');
        if (Object.hasOwn(input,'partWeights')) item.partWeights = input.partWeights;
        return {...item,targets,partial};
    }
    if (item.type === 'figuretarget') {
        const {targetImage,zones} = input;
        if (!hasFields(input,['format','type','title','prompt','points','targetImage','zones']) || input.points!==1 ||
            !hasFields(targetImage,['png','alt']) || !text(targetImage.alt,500))
            throw Error('Choose a location activity with one embedded image and a description.');
        if (!Array.isArray(zones) || zones.length<1 || zones.length>8 || !zones.every(validZone) ||
            (!v2 && zones.some(z=>z.shape==='rectangle')) ||
            !zones.some(zone=>zone.credit===100))
            throw Error('Check the shape, location, size and credit of 1–8 areas. Give at least one area 100% credit.');
        const id = await uploadPng(await activityPng(targetImage.png), api);
        return {...item,targetImage:{id,alt:targetImage.alt},zones};
    }
    const {views} = input;
    if (!Array.isArray(views) || views.length < 2 || views.length > 8 ||
        !views.some(v => v?.credit === 100) || !views.some(v => v?.credit < 100) ||
        views.some(v => !text(v?.alt,500) || !Number.isInteger(v.credit) || v.credit < 0 || v.credit > 100))
        throw Error('Use 2–8 images with descriptions, scores from 0 to 100, and at least one full and one lower score.');
    // Decode all images before uploading any of them.
    const images = [];
    for (const view of views) images.push(await activityPng(view.png));
    item.slider = input.slider ?? false;
    item.views = [];
    for (const [i,image] of images.entries()) {
        const id = await uploadPng(image, api);
        if (item.views.some(v => v.id === id)) throw Error('Choose visually distinct drawings.');
        item.views.push({id,alt:views[i].alt,credit:views[i].credit});
    }
    return item;
}

export function activityTools({byId, node, button, field, api, run, editor, state, invalidateDraft, refreshPreview}) {
    const file = byId('activity-file');
    byId('activity').onclick = () => file.click();
    file.onchange = () => {
        const source = file.files[0];
        file.value = '';
        if (!source) return;
        run('Opening figure activity…',async () => {
            if (!state.draft.published && state.draft.questions.length >= 100) throw Error('Start another draft after 100 questions.');
            editor.append(await readActivity(source,api));
            return 'Activity added to your draft. Check the question, answer choices and credit before assigning.';
        });
    };
    const triangleEditors=new WeakMap();
    return function editActivity(item, card, promptInput) {
        if (item.type==='figuretriangle') {
            const existing=triangleEditors.get(item);
            if (existing) {
                card.append(existing.root);
                return existing;
            }
            const view=triangleEditor(card,item,invalidateDraft,refreshPreview);
            triangleEditors.set(item,view);
            return view;
        }
        if (item.type==='figuretarget') return editor.editTarget(item,card);
        if (item.type==='figuregrid') {
            if (!validGrid(item)) {
                node('p','This grid is incomplete. Reimport a valid activity.',card).className='studio-error';
                return;
            }
            return gridEditor(card,item,invalidateDraft,promptInput);
        }
        // Opening a malformed saved draft must not silently change its answer key.
        if (item.type==='plantcell' && Object.hasOwn(item,'partWeights') && !shareTargets(item)) {
            const warning=node('div',null,card);
            node('p','The saved shares do not match the selected structures. Reset the shares to edit and preview this question.',warning);
            button('Reset grading shares',warning,()=>{
                delete item.partWeights;
                warning.remove();
                editActivity(item,card,promptInput);
                invalidateDraft();
            });
            return;
        }
        const practice = button('Try as student',card,()=>tryActivity(item,node,button));
        const group = node('div',null,card);
        group.className = 'studio-fields';
        if (item.type === 'plantcell') {
            const partial = field(card,'Allow partial credit for a correct subset with no extra selections',item.partial,
                value=>{item.partial=value; update(); invalidateDraft();},{type:'checkbox'});
            const shares={...item.partWeights};
            const share = id => Object.hasOwn(shares,id) ? shares[id] : 1;
            const custom = field(card,'Set a different share for each structure',!!item.partWeights,
                ()=>{update();invalidateDraft();},{type:'checkbox'});
            const panel=node('div',null,card);
            const update = () => {
                practice.disabled = !item.targets.length;
                partial.disabled = item.targets.length < 2;
                if (partial.disabled) partial.checked = item.partial = false;
                custom.parentElement.hidden=!item.partial;
                panel.replaceChildren();
                if (!item.partial || !custom.checked) {
                    delete item.partWeights;
                    return;
                }
                node('p','Set relative shares from 1 to 100. For example, 3 shares and 1 share split the points 75% and 25%.',panel);
                const fields=node('div',null,panel);
                fields.className='studio-fields';
                const summary=node('p',null,panel);
                summary.setAttribute('role','status');
                const score=()=>{
                    item.partWeights=Object.fromEntries(item.targets.map(id=>[id,share(id)]));
                    const weights=Object.values(item.partWeights);
                    practice.disabled=!weights.every(validShare);
                    const sum=practice.disabled ? 0 : weights.reduce((a,b)=>a+b,0);
                    summary.textContent=practice.disabled?'Use whole numbers from 1 to 100.':
                        item.targets.map(id=>parts[id]+' '+Math.round(1000*item.partWeights[id]/sum)/10+'%').join(' · ');
                };
                for (const id of item.targets) {
                    field(fields,parts[id]+' shares',share(id),value=>{
                        shares[id]=value==='' ? null : Number(value);score();invalidateDraft();
                    },{type:'number',min:1,max:100,step:1});
                }
                score();
            };
            for (const [key,name] of Object.entries(parts)) {
                field(group,name,item.targets.includes(key),value=>{
                    item.targets = value ? [...item.targets,key] : item.targets.filter(id=>id!==key);
                    update();
                    invalidateDraft();
                },{type:'checkbox'});
            }
            update();
            node('p','Choose every correct structure. Students see numbered parts. Make sure the prompt matches your selections.',card);
        } else {
            field(card,'Let students preview figures with a slider',item.slider === true,
                value=>{item.slider=value; invalidateDraft();},{type:'checkbox'});
            node('p','Students choose one figure. Give equivalent answers 100% and set partial credit for other choices.',card);
            const update = () => {
                practice.disabled = !item.views.some(v=>v.credit===100) || !item.views.some(v=>v.credit<100) ||
                    item.views.some(v=>!Number.isInteger(v.credit) || v.credit<0 || v.credit>100 || !/^studio-[0-9a-f]{64}$/.test(v.id));
            };
            update();
            item.views.forEach((v,i)=>{
                const column = node('div',null,group);
                const image = node('img',null,column);
                image.style.cssText = 'width:100%;height:160px;object-fit:contain;background:white';
                if (/^studio-[0-9a-f]{64}$/.test(v.id)) image.src = '../assessment/qimages/'+v.id+'.png';
                image.alt = v.alt;
                field(column,'Figure '+(i+1)+' · credit (%)',v.credit,value=>{
                    v.credit = value === '' ? null : Number(value);
                    update();
                    invalidateDraft();
                },{type:'number',min:0,max:100,step:1});
                field(column,'Image description',v.alt,value=>{
                    v.alt = image.alt = value;
                    invalidateDraft();
                },{rows:2}).maxLength=500;
                button('Enlarge figure '+(i+1),column,()=>{
                    const modal=node('dialog',null,card);
                    const big=image.cloneNode();
                    big.style.cssText='display:block;max-width:100%;max-height:75vh;object-fit:contain';
                    modal.append(big);
                    button('Close',modal,()=>modal.close());
                    modal.onclose=()=>modal.remove();
                    modal.showModal();
                });
            });
        }
    };
}

// This teacher-only rehearsal never submits an answer or writes to a draft.
// Load only the same local initializers the assessment engine uses. Never
// execute scripts from rendered question HTML or imported activity files.
const activityScripts = new Map();
function activityScript(file, name) {
    if (typeof window[name] === 'function') return Promise.resolve(window[name]);
    if (!activityScripts.has(file)) {
        const pending = new Promise((resolve,reject) => {
            const script = document.createElement('script');
            script.src = new URL('../assessment/libs/' + file, document.baseURI);
            script.onload = () => typeof window[name] === 'function' ? resolve(window[name]) : reject();
            script.onerror = reject;
            document.head.append(script);
        });
        activityScripts.set(file,pending);
        pending.catch(() => activityScripts.delete(file));
    }
    return activityScripts.get(file);
}

let plantAssets;
function loadPlant() {
    if (!plantAssets) {
        const folder = new URL('../assessment/libs/plantcell/', document.baseURI);
        plantAssets = Promise.all([
            activityScript('plantcell/model.js?v=1','plantcellModel'),
            fetch(new URL('parts.json',folder)).then(r=>r.json())
        ]).then(([,data])=>{
            // The student renderer uses positional IDs so answer names never enter graded markup.
            const ids = new Map(data.map((p,i)=>['p'+(i+1),p.id]));
            const parts = data.map((p,i)=>({...p,id:'p'+(i+1)}));
            const mount = window.plantcellModel(parts);
            return {mount, ids, parts};
        }).catch(err=>{plantAssets=null; throw err;});
    }
    return plantAssets;
}

// The HTML sanitizer removes generated IDs. Give this rendering its own
// IDs rather than binding to another preview's answer field on the page.
let previewNumber = 0;
export async function startActivityPreview(rendered, {type, slider, count, grid, triangle, showMeasurements}) {
    const answer = rendered.querySelector('input[name="qn0"]');
    const id = 'studio_activity_' + (++previewNumber);
    let host, start;
    if (type === 'figuregrid') {
        host = answer?.closest('p')?.previousElementSibling;
        start = () => {
            answer.removeAttribute('name');
            window.FigureGrid.attach(host,answer,grid,showMeasurements);
            if (host.querySelector('.fg-board')) host.dataset.ready = '1';
        };
    } else if (type === 'figuretriangle') {
        host = answer?.closest('p')?.previousElementSibling;
        start = () => {
            answer.removeAttribute('name');
            window.FigureTriangle.attach(host,answer,{...triangle,showMeasurements:showMeasurements ?? true});
            if (host.querySelector('.ft-construction')) host.dataset.ready = '1';
        };
    } else if (type === 'figuretarget') {
        host = rendered.querySelector('.question > div > img')?.parentElement;
        await import('../assessment/libs/figuretarget.js?v=1');
        start = () => window.figuretargetStart(id,id);
    } else if (type === 'figureviews') {
        host = rendered.querySelector('.fv-root');
        const views = await activityScript('figureviews.js?v=1','figureviewsStart');
        start = () => views({id,qn:id,slider});
    } else if (type === 'plantcell') {
        host = rendered.querySelector('.question > div > div > ul')?.parentElement;
        const [{parts}, plant] = await Promise.all([loadPlant(), activityScript('plantcell/answer.js?v=1','plantcellStart')]);
        start = () => plant({id,qn:id,count,saved:[],parts:parts.map(({name,description,...part}) => part)});
    }
    if (!rendered.isConnected) return;
    if (!host || !answer) throw new Error('Activity preview unavailable.');
    host.id = id;
    answer.id = 'qn' + id;
    start();
    if (!host.dataset.ready) throw new Error('Activity preview unavailable.');
}

async function tryActivity(item, node, button) {
    const modal = node('dialog',null,document.body);
    modal.setAttribute('aria-label','Practice the question');
    modal.style.cssText='width:min(680px,92vw);max-height:90vh;box-sizing:border-box;border:1px solid #91ab9e;border-radius:12px;padding:16px';
    const close = button('Close',modal,()=>modal.close());
    close.style.minHeight='44px';
    node('p',item.prompt,modal);
    const body=node('div',null,modal);
    const result=node('p',null,modal);
    result.setAttribute('role','status');
    let model;
    modal.onclose=()=>{model?.destroy(); modal.remove();};
    modal.showModal();
    if (item.type === 'plantcell') {
        try {
            const {mount,ids:original}=await loadPlant();
            if (!modal.open) return;
            let ids=[];
            node('p',item.targets.length===1?'Select one part.':'Select '+item.targets.length+' parts.',body);
            model=mount(node('div',null,body),{mode:'identify',multiple:item.targets.length>1},selection=>{
                ids=(selection.parts || [selection.part]).map(id=>original.get(id));
                result.textContent='';
            });
            const check=button('Check selection',body,()=>{
                if (!ids.length) { result.textContent='Select a part first.'; return; }
                const correct=ids.every(id=>item.targets.includes(id));
                const shares=list=>item.partWeights ? list.reduce((sum,id)=>sum+item.partWeights[id],0) : list.length;
                const earned=correct && (item.partial || ids.length===item.targets.length) ? shares(ids) : 0;
                result.textContent='Practice score · '+Math.round(1000*earned/shares(item.targets))/10+'%';
            });
            check.style.minHeight='44px';
        } catch { result.textContent='The model could not load. Close and retry.'; }
    } else {
        if (item.slider === true) {
            practiceSlider(item.views,body,result,node,button);
            return;
        }
        const bar=node('div',null,body);
        bar.style.cssText='display:flex;gap:6px;flex-wrap:wrap';
        const img=node('img',null,body);
        img.style.cssText='display:block;width:100%;max-height:50vh;object-fit:contain;background:white';
        let active;
        const choose=button('Choose this figure',body,()=>{
            result.textContent='Figure '+(active+1)+' · practice score '+item.views[active].credit+'%';
        });
        choose.style.minHeight='44px';
        const tabs=item.views.map((view,i)=>{
            const tab=button('Figure '+(i+1),bar,()=>{
                active=i;
                img.src='../assessment/qimages/'+view.id+'.png';
                img.alt=view.alt;
                result.textContent='';
                tabs.forEach((el,j)=>{
                    el.setAttribute('aria-pressed',String(i===j));
                    el.style.fontWeight=i===j?'bold':'normal';
                });
            });
            tab.style.minHeight='44px';
            return tab;
        });
        tabs[0].click();
    }
}

function practiceSlider(views,body,result,node,button) {
    node('p','Move the slider to compare figures. Choose one answer.',body);
    const heading=node('strong',null,body);
    const img=node('img',null,body);
    img.style.cssText='display:block;width:100%;height:min(38vh,320px);object-fit:contain;background:white';
    const range=node('input',null,body);
    range.type='range';
    range.min=1;
    range.max=views.length;
    range.step=1;
    range.value=1;
    range.setAttribute('aria-label','Preview a figure');
    range.style.cssText='display:block;width:100%;min-height:44px;margin:0;accent-color:#124f44;cursor:pointer';
    const labels=node('div',null,body);
    labels.style.cssText='display:flex;justify-content:space-between;padding:0 4px 12px';
    labels.setAttribute('aria-hidden','true');
    views.forEach((_,i)=>node('span',String(i+1),labels));
    const actions=node('div',null,body);
    actions.style.cssText='display:flex;flex-wrap:wrap;gap:8px';
    let chosen=null;
    const choose=button('',actions,()=>{
        chosen=range.valueAsNumber;
        result.textContent='Figure '+chosen+' · practice score '+views[chosen-1].credit+'%';
        range.focus();
        updateChoice();
    });
    const clear=button('Clear answer',actions,()=>{
        chosen=null;
        result.textContent='';
        range.focus();
        updateChoice();
    });
    for (const action of [choose,clear]) {
        action.style.cssText='min-height:44px;border-radius:8px;padding:6px 12px;border:1px solid #124f44;font:inherit';
    }
    choose.style.cssText+=';flex:1;background:#124f44;color:white';
    clear.style.cssText+=';background:white;color:#124f44';
    function updateChoice() {
        const n=range.valueAsNumber;
        choose.disabled=chosen===n;
        choose.textContent=(choose.disabled?'Chosen':'Choose')+' figure '+n;
        clear.disabled=chosen===null;
    }
    function preview() {
        const n=range.valueAsNumber;
        const view=views[n-1];
        heading.textContent='Figure '+n+' of '+views.length;
        range.setAttribute('aria-valuetext',heading.textContent+'. '+view.alt);
        img.src='../assessment/qimages/'+view.id+'.png';
        img.alt=view.alt;
        updateChoice();
    }
    range.addEventListener('input',preview);
    preview();
}
