import {readWorksheetPixels} from './stemstudio-raster.js?v=3';

// This aid reads isolated printed numbers only. It cannot infer a label,
// recognize leader lines or decide which structure a blank describes.

// A thin stroke touching a digit can hide a second copy of that number.
// Count ink along the longer axis and trim sparse ends for the duplicate
// check only. A trimmed component can never supply a suggested position.
function trimThinEnds(box,stack,count,stride) {
    const vertical=box.h>box.w;
    const length=vertical?box.h:box.w,thickness=vertical?box.w:box.h;
    if (length<2*thickness || length>256 || thickness<5) return;
    const ink=new Uint16Array(length);
    for (let i=0;i<count;i++) {
        const pixel=stack[i];
        ink[vertical?Math.floor(pixel/stride)-box.y:pixel%stride-box.x]++;
    }
    const minInk=Math.max(3,Math.ceil(thickness/5));
    let start=0,stop=length;
    while (start<stop && ink[start]<minInk) start++;
    while (stop>start && ink[stop-1]<minInk) stop--;
    if (stop-start<5 || stop-start>=length*.7) return;
    if (vertical) { box.y+=start; box.h=stop-start; }
    else { box.x+=start; box.w=stop-start; }
}

// Group adjacent glyphs before testing the clear margin around each one.
function groups({width:w,height:h,gray},cut,checkDuplicates=false) {
    const mask=new Uint8Array(gray.length);
    for (let i=0;i<gray.length;i++) mask[i]=gray[i]<cut;
    const stack=new Uint32Array(mask.length),glyphs=[],nearby=[];
    for (let first=0;first<mask.length;first++) {
        if (!mask[first]) continue;
        let end=1,x0=w,y0=h,x1=0,y1=0;
        stack[0]=first;
        mask[first]=0;
        for (let pos=0;pos<end;pos++) {
            const i=stack[pos],x=i%w,y=(i-x)/w;
            x0=Math.min(x0,x); y0=Math.min(y0,y); x1=Math.max(x1,x); y1=Math.max(y1,y);
            for(let r=Math.max(0,y-1);r<=Math.min(h-1,y+1);r++) {
                const last=r*w+Math.min(w-1,x+1);
                for(let j=r*w+Math.max(0,x-1);j<=last;j++) if(mask[j]) {
                    mask[j]=0;
                    stack[end++]=j;
                }
            }
        }
        const width=x1-x0+1,height=y1-y0+1,density=end/(width*height);
        if(end>=4 && width<=100 && height<=100) {
            nearby.push({x:x0,y:y0,w:width,h:height});
            if(nearby.length>1600)return null;
        }
        if (density<(checkDuplicates ? .055 : .12) || density>.8) continue;
        const box={x:x0,y:y0,w:width,h:height};
        if (checkDuplicates) trimThinEnds(box,stack,end,w);
        if (box.h<(checkDuplicates?8:11) || box.h>(checkDuplicates?120:84) || box.w<3 || box.w>box.h) continue;
        glyphs.push(box);
        if(glyphs.length>400) return null;
    }
    glyphs.sort((a,b)=>a.x-b.x);
    const found=[];
    for (let i=0;i<glyphs.length;i++) {
        const a=glyphs[i];
        if(a.used)continue;
        let last=a;
        const digits=[a];
        for (let j=i+1;j<glyphs.length;j++) {
            const b=glyphs[j],gap=b.x-last.x-last.w;
            if (gap>a.h*.45) break;
            if (b.used || gap<0 || Math.abs(b.h-a.h)>a.h*.2 || Math.abs(a.y-b.y)>a.h*.18) continue;
            // Two thin ones can have a wider white gap than a pair of
            // eights. The center spacing also rules out separate numbers.
            if (gap+(b.w+last.w)/2>a.h*.89) continue;
            last=b; digits.push(b); b.used=true;
        }
        if(digits.length>2)continue;
        const x=a.x,y=Math.min(a.y,last.y),right=last.x+last.w,bottom=Math.max(a.y+a.h,last.y+last.h);
        const margin=checkDuplicates?0:Math.max(2,Math.round(a.h*(digits.length>1 ? .16 : .23)));
        if(x<margin || y<margin || right+margin>w || bottom+margin>h) continue;
        // Avoid numbers embedded in a caption, unit, expression or scale.
        // Exclude wide strokes and large shapes such as a leader or outline.
        if(nearby.some(b=>{
            const gap=Math.max(x-b.x-b.w,b.x-right);
            const overlap=Math.min(bottom,b.y+b.h)-Math.max(y,b.y);
            return gap>=0 && gap<=1.1*a.h && b.w<=1.6*a.h && b.h<=1.3*a.h &&
                Math.max(b.w,b.h)>=.12*a.h && overlap>=Math.min(.45*a.h,.65*b.h);
        })) continue;
        let ink=0;
        let separator=false;
        for(let r=y-margin;r<bottom+margin;r++) for(let c=x-margin;c<right+margin;c++) {
            if ((c<x || r<y || c>=right || r>=bottom) && gray[r*w+c]<cut) ink++;
            if (c>=x+a.w && c<last.x && gray[r*w+c]<cut) separator=true;
        }
        if (separator || ink>a.h*a.h*.03)continue;
        found.push({digits,h:bottom-y,x:(x+right)/2,y:(y+bottom)/2});
    }
    return found;
}

// Compare bounded coverage samples rather than exact pixels. This keeps
// fractional alignment and font smoothing out of the recognition threshold.
const cols=9,rows=13;
function feature(gray,stride,rect,cut) {
    const out=new Float32Array(cols*rows);
    for(let j=0;j<rect.h;j++) for(let i=0;i<rect.w;i++) {
        if(gray[(rect.y+j)*stride+rect.x+i]>=cut) continue;
        const top=j*rows/rect.h,bottom=(j+1)*rows/rect.h,left=i*cols/rect.w,right=(i+1)*cols/rect.w;
        for(let r=Math.floor(top);r<bottom;r++) for(let c=Math.floor(left);c<right;c++)
            out[r*cols+c]+=(Math.min(r+1,bottom)-Math.max(r,top))*(Math.min(c+1,right)-Math.max(c,left));
    }
    return {out,ratio:rect.w/rect.h};
}
// Make tiny digit references from generic fonts already in this browser.
// No asset download or machine-specific font lookup is required.
const symbols='0123456789SGBZIg'; // Letters are rejection examples for similar shapes.
function alphabet(doc) {
    const canvas=doc.createElement('canvas');
    canvas.width=canvas.height=48;
    const ctx=canvas.getContext('2d',{willReadFrequently:true});
    const refs=[];
    for(const family of ['sans-serif','serif','system-ui','monospace']) for(const weight of [400,700]) {
        ctx.font=weight+' 32px '+family;
        for(let n=0;n<symbols.length;n++) {
            ctx.fillStyle='white';ctx.fillRect(0,0,48,48);
            ctx.fillStyle='black';ctx.fillText(symbols[n],5,37);
            const pix=ctx.getImageData(0,0,48,48).data;
            const gray=new Uint8Array(48*48);
            let x0=48,y0=48,x1=0,y1=0;
            for(let k=0;k<gray.length;k++) if((gray[k]=pix[k*4])<160) {
                const x=k%48,y=(k-x)/48;
                x0=Math.min(x,x0);y0=Math.min(y,y0);x1=Math.max(x,x1);y1=Math.max(y,y1);
            }
            if(y1-y0<10) return [];
            refs.push({n,...feature(gray,48,{x:x0,y:y0,w:x1-x0+1,h:y1-y0+1},160)});
        }
    }
    return refs;
}

function rank(sample,refs) {
    const scores=Array(symbols.length).fill(Infinity);
    for(const ref of refs) {
        let error=0;
        for(let k=0;k<sample.out.length;k++)error+=(sample.out[k]-ref.out[k])**2;
        error=error/sample.out.length+.12*(ref.ratio-sample.ratio)**2;
        scores[ref.n]=Math.min(scores[ref.n],error);
    }
    const sorted=scores.map((e,n)=>({e,n})).sort((a,b)=>a.e-b.e);
    return {n:sorted[0].n,e:sorted[0].e,gap:sorted[1].e-sorted[0].e};
}

// This fourth, higher-contrast pass can only reject a complete map. Search
// outside the accepted locations for faint, small or tilted duplicates.
function competingNumber(raster,found,refs) {
    const cut=212;
    const candidates=groups(raster,cut,true);
    if (!candidates) return true;
    const positions=Array.from(found.values());
    const duplicate=samples=>{
        const shapes=samples.map(sample=>rank(sample,refs));
        return shapes.every(d=>d.n<=9 && d.e<=.19 && d.gap>=.01) &&
            found.has(shapes.map(d=>d.n).join(''));
    };
    for (const group of candidates) {
        if (positions.some(p=>Math.hypot(group.x-p.x,group.y-p.y)<p.h*.6)) continue;
        const samples=group.digits.map(d=>feature(raster.gray,raster.width,d,cut));
        if (duplicate(samples)) return true;
        // A half turn reverses both the glyph pixels and the digit order.
        for (const sample of samples) sample.out.reverse();
        if (duplicate(samples.reverse())) return true;
    }
    return false;
}

// A complete map must be recognizable independently of the expected order.
// Never fill an unreadable position by elimination, accept duplicate numbers
// or pick the nearest candidate from a partial match.
function readNumbers(raster,cut,refs) {
    const candidates=groups(raster,cut);
    if (!candidates) return null;
    const found=new Map();
    let lo=Infinity,hi=0;
    for(const group of candidates) {
        const shapes=[];
        for (const digit of group.digits) {
            const sample=feature(raster.gray,raster.width,digit,cut);
            const hit=rank(sample,refs);
            // Some fonts make 6 and 9 nearly indistinguishable. Reject an
            // imperfect upright read if a half turn matches the opposite
            // reference exactly, within floating point roundoff.
            if ((hit.n===6 || hit.n===9) && hit.e>.001) {
                sample.out.reverse();
                const other=rank(sample,refs);
                if (other.n===(hit.n===6?9:6) && other.e<1e-10) return null;
            }
            shapes.push(hit);
        }
        if(shapes.some(d=>d.n>9 || d.e>.095 || d.gap<.012)) continue;
        const id=shapes.map(d=>d.n).join('');
        if(found.has(id)) return null;
        lo=Math.min(lo,group.h);
        hi=Math.max(hi,group.h);
        found.set(id,group);
    }
    return hi<=lo*1.25 ? found : null;
}

export function canMatchNumbers(ids) {
    return Array.isArray(ids) && ids.length>=3 && ids.length<=26 &&
        ids.every(id=>typeof id==='string' && /^[1-9]\d?$/.test(id)) &&
        new Set(ids).size===ids.length;
}

export function numberedPins(image,ids) {
    if(!canMatchNumbers(ids)) return null;
    // Small printed markers lose strokes at the plot scanner's resolution.
    const raster=readWorksheetPixels(image,1536);
    if(!raster) return null;
    let refs;
    try { refs=alphabet(image.ownerDocument); } catch { return null; }
    if(!refs.length) return null;
    const maps=[];
    for(const cut of [128,146,168]) {
        const map=readNumbers(raster,cut,refs);
        if(!map || map.size!==ids.length || ids.some(id=>!map.has(id))) return null;
        maps.push(map);
    }
    // Insist on the same positions at each contrast level. This also
    // rejects two similar digits that swap places at one threshold.
    const pins=[];
    for(const id of ids) {
        const center=maps[1].get(id);
        if(maps.some(map=>Math.hypot(map.get(id).x-center.x,map.get(id).y-center.y)>2)) return null;
        pins.push({x:Math.round(10000*center.x/raster.width)/100,y:Math.round(10000*center.y/raster.height)/100});
    }
    return competingNumber(raster,maps[1],refs)?null:pins;
}
