// Shared by the MyOpenSTEM importer and the offline worksheet image editor.
// Validate the complete exercise before submitting a single flattened image.
const text=(value,max)=>typeof value==='string' && value.trim() && value.length<=max &&
    !/[\0-\x08\x0b\x0c\x0e-\x1f\x7f\ud800-\udfff]/u.test(value);
const hasFields=(value,fields)=>value && typeof value==='object' && !Array.isArray(value) &&
    Object.keys(value).length===fields.length && fields.every(field=>Object.hasOwn(value,field));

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

// Browsers may render a partial PNG. Check one complete zlib stream and
// each scanline, without retaining a decompressed copy of a large image.
async function validPixels(data,width,height,bits,interlace) {
    if (data.length<6 || (data[0]&15)!==8 || (data[0]>>>4)>7 || (data[1]&32) ||
        (data[0]*256+data[1])%31!==0) return false;
    if (typeof DecompressionStream!=='function')
        return typeof createImageBitmap==='function' || typeof Image==='function';
    // Each nonempty Adam7 pass is filtered separately, including packed
    // 1-, 2- and 4-bit image rows. A pass has no padding between scanlines.
    const passes=interlace ? [[0,0,8,8],[4,0,8,8],[0,4,4,8],[2,0,4,4],
        [0,2,2,4],[1,0,2,2],[0,1,1,2]] : [[0,0,1,1]];
    const layout=passes.filter(([x,y])=>width>x && height>y).map(([x,y,dx,dy])=>({
        rows:Math.ceil((height-y)/dy),stride:1+Math.ceil(Math.ceil((width-x)/dx)*bits/8)
    }));
    const reader=new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate')).getReader();
    let offset=0,pass=0;
    for (;;) {
        const {value,done}=await reader.read();
        if (done) return pass===layout.length && offset===0;
        while (offset<value.length) {
            if (pass===layout.length || value[offset]>4) {
                await reader.cancel();
                return false;
            }
            const step=layout[pass];
            offset+=step.stride;
            if (--step.rows===0) pass++;
        }
        offset-=value.length;
    }
}

const depths={0:[1,2,4,8,16],2:[8,16],3:[1,2,4,8],4:[8,16],6:[8,16]};
const channels={0:1,2:3,3:1,4:2,6:4};
async function completePng(bytes) {
    if (bytes.length<57 || bytes.length>4000000) return false;
    const view=new DataView(bytes.buffer);
    const width=view.getUint32(16),height=view.getUint32(20);
    const [depth,color,compression,filter,interlace]=bytes.subarray(24,29);
    if (!width || !height || width*height>16000000 || view.getUint32(8)!==13 ||
        !depths[color]?.includes(depth) || compression || filter || interlace>1) return false;
    const data=new Uint8Array(bytes.length);
    let length=0,palette=false,started=false,finished=false;
    for (let offset=8;offset+12<=bytes.length;) {
        const size=view.getUint32(offset);
        const type=String.fromCharCode(...bytes.subarray(offset+4,offset+8));
        const end=offset+8+size;
        if (end+4>bytes.length || (offset===8)!==(type==='IHDR') || !/^[a-zA-Z]{4}$/.test(type)) return false;
        let crc=0xffffffff;
        for (let i=offset+4;i<end;i++) crc=pngCrc[(crc^bytes[i])&255] ^ (crc>>>8);
        if ((~crc>>>0)!==view.getUint32(end)) return false;
        // Grading coordinates apply to a still picture, never to a
        // particular animation frame selected by the current decoder.
        if (['acTL','fcTL','fdAT'].includes(type)) return false;
        if (type==='IDAT') {
            if (finished || (color===3 && !palette)) return false;
            started=true;
            data.set(bytes.subarray(offset+8,end),length);
            length+=size;
        } else {
            if (started) finished=true;
            if (type==='IEND') return size===0 && end+4===bytes.length &&
                validPixels(data.subarray(0,length),width,height,depth*channels[color],interlace);
            if (type==='PLTE') {
                if (started || palette || !size || size%3 || size>768 || color===0 || color===4 ||
                    (color===3 && size>3*(2**depth))) return false;
                palette=true;
            } else if (type!=='IHDR' && /^[A-Z]/.test(type)) return false;
        }
        offset=end+4;
    }
    return false;
}

export async function activityPng(png) {
    const invalid = () => Error('Choose a readable PNG up to 4 MB and 16 megapixels.');
    if (!text(png,5333358) || !png.startsWith('data:image/png;base64,iVBORw0KGgo')) throw invalid();
    let bytes;
    try { bytes = Uint8Array.from(atob(png.slice(22)), c=>c.charCodeAt(0)); }
    catch { throw invalid(); }
    const blob = new Blob([bytes],{type:'image/png'});
    try {
        if (!await completePng(bytes)) throw invalid();
        if (typeof createImageBitmap==='function') (await createImageBitmap(blob)).close();
        else if (typeof Image==='function') {
            const image = new Image();
            image.src = png;
            await image.decode();
        }
    } catch { throw invalid(); }
    return blob;
}

export async function uploadPng(image, api) {
    const data = new FormData();
    data.append('file',image,'figure.png');
    const {id} = await api('saveIllustration',data);
    if (typeof id!=='string' || !/^studio-[0-9a-f]{64}$/.test(id)) throw Error('Image upload failed. Please retry.');
    return id;
}

// JSON.parse keeps only the last copy of a repeated property. Check keys in
// the already parsed document too, so a second key or weight never wins by
// accident. Strings, including the embedded PNG, need no extra copy.
export function checkWorksheetKeys(text) {
    const stack=[];
    for (let i=0;i<text.length;i++) {
        if (text[i]==='{') {
            if (stack.length>24) throw Error('Choose a worksheet file with simpler settings.');
            stack.push(new Set());
        } else if (text[i]==='}') stack.pop();
        else if (text[i]==='"') {
            const start=i;
            while (++i<text.length && text[i]!=='"') if (text[i]==='\\') i++;
            let end=i+1;
            while (end<text.length && /\s/.test(text[end])) end++;
            if (text[end]!==':') continue;
            const key=JSON.parse(text.slice(start,i+1));
            if (stack.at(-1).has(key)) throw Error('This file repeats a setting. Choose a copy with one value for each grading rule.');
            stack.at(-1).add(key);
        }
    }
}

export async function readImageActivity(input,api,checks) {
    const {item,image,png}=checkImageActivity(input,checks);
    image.id=await uploadPng(await activityPng(png),api);
    return item;
}

// Check the entire key before passing even one image to the host.
// The private file carries only one flattened PNG. The resulting questions
// can be edited, reviewed, duplicated and scored independently.
export async function readWorksheetHomework(input,api,checks,room=100) {
    const invalid=()=>Error('Choose a private homework file from the worksheet editor.');
    if (input?.format!=='worksheet-homework-1' || !hasFields(input,['format','title','png','questions']) ||
        !text(input.title,254) || /[\r\n]/.test(input.title) || !Array.isArray(input.questions) ||
        input.questions.length<1 || input.questions.length>3) throw invalid();
    if (input.questions.length>room)
        throw Error('This file has '+input.questions.length+' questions. Start another draft or make room for them first.');
    const order=['figuretarget','figurelabels','figureangle'];
    let previous=-1;
    const prepared=[];
    for (const q of input.questions) {
        const index=order.indexOf(q?.type);
        if (index<=previous || Object.hasOwn(q,'title') ||
            !Number.isInteger(q.points) || q.points<1 || q.points>9998) throw invalid();
        previous=index;
        const key=q.type==='figurelabels'?'diagram':'targetImage';
        const picture=q[key];
        if (!picture || typeof picture!=='object' || Array.isArray(picture) || Object.hasOwn(picture,'png')) throw invalid();
        // Legacy target and protractor files each represent one unit.
        // The set assigns the teacher's point total to the native card.
        const unit={...q,title:input.title,points:q.type==='figurelabels'?q.points:1,
            [key]:{...picture,png:input.png}};
        const ready=checkImageActivity(unit,checks);
        ready.item.points=q.points;
        if (q.type==='figuretarget') Object.assign(ready.item,{worksheetImport:true,approved:false,
            sourceWarning:'Check the full and partial credit areas against this drawing before assigning.'});
        prepared.push(ready);
    }
    const id=await uploadPng(await activityPng(input.png),api);
    return prepared.map(({item,image})=>{
        image.id=id;
        return item;
    });
}

function checkImageActivity(input,{validAngle,validateLabelActivity}={}) {
    const invalid=()=>Error('Choose a graded activity from Figure Studio’s Export menu.');
    if (!text(input?.title,254) || !text(input.prompt,2000)) throw invalid();
    const {type,title,prompt,points}=input;
    const base={type,title,prompt,points};
    const fields=['format','type','title','prompt','points'];
    const review={worksheetImport:true,approved:false};
    if (type==='figurelabels') {
        const {diagram,parts}=input;
        const bank=!!diagram && Object.hasOwn(diagram,'labels');
        if (input.format!=='figure-activity-9' || !hasFields(input,[...fields,'diagram','parts']) ||
            !hasFields(diagram,bank?['png','alt','labels']:['png','alt'])) throw invalid();
        const image={id:'book-image',alt:diagram.alt};
        if (bank) image.labels=diagram.labels;
        const item={type:'multipart',title:'Label the diagram',prompt,points,diagram:image,parts};
        if (!validateLabelActivity?.(item)) throw Error('Check the diagram labels, answer positions, word bank and points.');
        return {image,png:diagram.png,item:{...item,title,...review,
            sourceWarning:'Check the labels, points and image description against the student drawing.'}};
    }
    const {targetImage}=input;
    if (type==='figureangle') {
        const keys=[...fields,'angle','target','tolerance','targetImage'];
        if (Object.hasOwn(input,'near')) keys.push('near');
        if (input.format!=='figure-activity-10' || points!==1 || !hasFields(input,keys) ||
            !hasFields(targetImage,['png','alt']) || !text(targetImage.alt,1000) || input.angle?.mode!=='measure') throw invalid();
        const image={id:'book-image',alt:targetImage.alt};
        const {angle,target,tolerance}=input;
        const item={...base,angle,target,tolerance,targetImage:image};
        if (Object.hasOwn(input,'near')) item.near=input.near;
        if (!validAngle?.(item)) throw Error('Check the protractor settings, image description and grading ranges.');
        return {image,png:targetImage.png,item:{...item,...review,
            sourceWarning:'Check the drawing scale, student instructions and grading ranges before assigning.'}};
    }
    const {zones}=input;
    const v2=input.format==='figure-activity-2' && Array.isArray(zones) && zones.some(z=>z?.shape==='rectangle');
    if (type!=='figuretarget' || (!v2 && input.format!=='figure-activity-1')) throw invalid();
    if (Object.hasOwn(input,'partWeights')) throw Error('Grading shares do not apply to location questions.');
    if (Object.hasOwn(input,'slider')) throw Error('The slider option only applies to figure choices.');
    if (!hasFields(input,[...fields,'targetImage','zones']) || points!==1 ||
        !hasFields(targetImage,['png','alt']) || !text(targetImage.alt,500))
        throw Error('Choose a location activity with one embedded image and a description.');
    if (!Array.isArray(zones) || zones.length<1 || zones.length>8 || !zones.every(validZone) ||
        (!v2 && zones.some(z=>z.shape==='rectangle')) || !zones.some(zone=>zone.credit===100))
        throw Error('Check the shape, location, size and credit of 1–8 areas. Give at least one area 100% credit.');
    const image={id:'book-image',alt:targetImage.alt};
    return {image,png:targetImage.png,item:{...base,targetImage:image,zones}};
}
