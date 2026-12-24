// Only an exact, unmodified flower can use the guided editor. A numbered
// label is a location on the drawing, never a scoring key by itself.
import {flowerParts,flowerLabels,flowerControls,readFlowerDrawing} from './stemstudio-flower-drawing.js?v=1';

const imageId=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
const records=new WeakMap();

// A private extraction on the untouched crop is only an editing suggestion.
// It is never a part of the replacement or its retained original.
export function rawCrop(figure,allowSuggestion=true) {
    return imageId(figure?.id) && typeof (figure.alt??'')==='string' &&
        (figure.kind??'static-image')==='static-image' &&
        Object.keys(figure).every(k=>['id','alt','kind'].includes(k) || (allowSuggestion && k==='pdfObjects'));
}

export function guidedFlower(figure) {
    if (figure?.source!=='geometry-diagram' || !imageId(figure.id) ||
        Object.keys(figure).some(k=>!['source','params','alt','id','originalCrop','flowerSet'].includes(k)) ||
        typeof (figure.alt??'')!=='string' || ('originalCrop' in figure && !rawCrop(figure.originalCrop,false)) ||
        ('flowerSet' in figure && (!figure.originalCrop || !/^[0-9a-f]{32}$/.test(figure.flowerSet) ||
            typeof figure.flowerSet!=='string'))) return;
    const params=figure.params;
    if (!params || typeof params!=='object' || params.width!==820 || params.height!==780 ||
        params.font!=='Sans' || typeof params.diagram!=='string' || Object.keys(params).length!==4) return;
    const cached=records.get(params);
    if (cached?.raw===params.diagram) return cached.value;
    const value=readFlowerDrawing(params);
    if (value) {
        Object.freeze(value.settings);
        Object.freeze(value.labels);
        Object.freeze(value);
    }
    records.set(params,{raw:params.diagram,value});
    return value;
}

// A carpel is shown as the whole pistil in this single-carpel section.
// Never suggest a location from a partial term such as "pollen" or "seed".
export function flowerPart(text) {
    if (typeof text!=='string') return;
    const key=text.trim().normalize().toLowerCase().replace(/[.]$/,'').replace(/[ \t]+/g,' ');
    if (['carpel','pistil (carpel)','carpel (pistil)'].includes(key)) return 'pistil';
    if (['pedicel','flower stalk','stalk'].includes(key)) return 'stem';
    if (Object.hasOwn(flowerParts,key)) return key;
}

// Keep the original label review available on an undisturbed, complete
// drawing. The author still needs a confirmed source to assign separate keys.
export function matchesFlowerLabels(diagram,rows) {
    const flower=guidedFlower(diagram);
    if (!flower?.labels || !diagram.flowerSet || Object.keys(flower.labels).length!==rows.length) return false;
    return rows.every(({q,number,suggestion})=>{
        const other=q.diagram,part=flowerPart(suggestion);
        return part && flower.labels[part]===number && !!guidedFlower(other) &&
            other.flowerSet===diagram.flowerSet && other.id===diagram.id &&
            other.originalCrop.id===diagram.originalCrop.id && other.params.diagram===diagram.params.diagram;
    });
}

// Mirror the native hold when a prompt no longer refers to its visible number.
export function flowerQuestionIssue(item) {
    const image=item?.diagram;
    if (!image || !Object.hasOwn(image,'flowerSet')) return;
    const bad={field:'figure',label:'Check the printed numbers on the flower'};
    const params=image.params;
    if (!imageId(image.id) || !rawCrop(image.originalCrop,false) || typeof image.flowerSet!=='string' || !/^[a-f0-9]{32}$/.test(image.flowerSet) ||
        image.source!=='geometry-diagram' || params?.width!==820 || params.height!==780 ||
        typeof params.diagram!=='string' || params.diagram.length>24000) return bad;
    let g;
    try { g=JSON.parse(params.diagram); } catch { return bad; }
    if (!Array.isArray(g?.labels) || !g.labels.length || g.labels.length>12) return bad;
    const positions=flowerLabels({labels:{},settings:Object.fromEntries(flowerControls.map(c=>[c.key,c.initial]))});
    const marks=new Map(),parts=new Set();
    for (const mark of g.labels) {
        const xy=g.nodes?.[mark?.node];
        const name=Array.isArray(xy) && xy.length===2 && typeof mark?.node==='string' &&
            Object.keys(positions).find(k=>positions[k][0]===xy[0] && positions[k][1]===xy[1]);
        if (!name || parts.has(name) || typeof mark.text!=='string' ||
            !/^[1-9]\d?$/.test(mark.text) || marks.has(mark.text)) return bad;
        marks.set(mark.text,name);
        parts.add(name);
    }
    const group=item.type==='multipart';
    const fields=group?item.parts:[item];
    if (!Array.isArray(fields) || (group && fields.length!==marks.size)) return bad;
    // A duplicated prompt can look like a wrong answer for the other part.
    // Resolve the printed numbers first so a teacher fixes the right field.
    const named=new Map();
    for (const [i,q] of fields.entries()) {
        const n=typeof q?.prompt==='string' &&
            q.prompt.match(/(?:^|\n)(?:Label +)?([1-9]\d?)\s*[:.)]?\s*(?:_{2,}|\[blank\])\s*$/i)?.[1];
        const part=group?{part:i}:{};
        if (!n || !marks.has(n))
            return {field:'prompt',...part,label:'Match this prompt to a printed flower number'};
        if (named.has(n))
            return {field:'prompt',...part,label:'Flower label '+n+' is also used in part '+(named.get(n).i+1)};
        named.set(n,{i,q,part});
    }
    for (const [n,{q,part}] of named) {
        for (const key of q.type==='string'?['blankanswer','blankalt1','blankalt2']:['referenceKey']) {
            const value=key==='referenceKey' && typeof q[key]==='string'?
                q[key].trim().replace(new RegExp('^(?:\\('+n+'\\)|'+n+'[.):])\\s*'),''):q[key];
            const answer=flowerPart(value);
            if (answer && answer!==marks.get(n))
                return {field:key,...part,label:'Check the answer for flower label '+n};
        }
    }
}
