import {protectDialogChanges} from './stemstudio-dialog-changes.js?v=1';
import {validateDrawing,drawVector,hitVector,compareVector,assertVisibleLabels} from './stemstudio-vector-drawing.js?v=9';

const pictureId=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);
const title=(kind,index)=> (kind==='label'?'Label ':'Line ')+(index+1);
const pathTitle=(p,i)=>p.marks?'Point set '+(i+1)+' · '+p.marks.length+(p.marks.length===1?' point':' points'):
    p.plotShade?'Plot shading '+(i+1):title('path',i);
let pointId=0;
const round=v=>Math.round(v*100)/100;
const keep=(x,min,max)=>Math.min(max,Math.max(min,x));

// Measure the painted curve, not the box around its handles. A PDF can
// also leave a spare move after closing an outline, with no ink there.
function pathAxis(d,axis) {
    let low=Infinity,high=-Infinity,start,current;
    const add=x=>{ low=Math.min(low,x); high=Math.max(high,x); };
    for (const row of d) {
        const op=row[0];
        if (op==='M') { current=start=row[axis]; continue; }
        const end=op==='Z'?start:row[op==='C'?axis+4:axis];
        if (op==='C') {
            // Interior extrema occur at the real roots of the derivative.
            const p=row[axis],q=row[axis+2];
            const a=end-3*q+3*p-current,b=2*(current-2*p+q),c=p-current;
            const delta=b*b-4*a*c;
            const term=-.5*(b+(b<0?-1:1)*Math.sqrt(delta));
            const roots=!a ? [-c/b] : delta<0 ? [] : [term/a,c/term];
            for (const t of roots) if (t>0 && t<1) {
                const s=1-t;
                add(s*s*s*current+3*s*s*t*p+3*s*t*t*q+t*t*t*end);
            }
        }
        if (op!=='Z') { add(current); add(end); }
        current=end;
    }
    return [low,high];
}

function pathBounds(d) {
    return [pathAxis(d,1),pathAxis(d,2)];
}

function transformedPath(base,rotation,size) {
    if (rotation%360===0 && size===100) return structuredClone(base);
    const [[l,r],[t,b]]=pathBounds(base),cx=(l+r)/2,cy=(t+b)/2;
    const angle=rotation*Math.PI/180,cos=Math.cos(angle)*size/100,sin=Math.sin(angle)*size/100;
    // Recompute from the untouched geometry on every edit. Neither an
    // intermediate keystroke nor repeated quarter turns should cause drift.
    const pixel=v=>Number(v.toFixed(6));
    return base.map(([op,...xy])=>{
        for (let i=0;i<xy.length;i+=2) {
            const x=xy[i]-cx,y=xy[i+1]-cy;
            xy[i]=pixel(cx+x*cos-y*sin);
            xy[i+1]=pixel(cy+x*sin+y*cos);
        }
        return [op,...xy];
    });
}

// A miter can extend far beyond the stroke. Measure its angle instead of
// applying the sharpest possible join to e.g. a rectangle near the edge.
function strokeReach(path,d) {
    if (!path.stroke) return 0;
    const radius=path.lineWidth/2;
    let factor=path.cap==='square'?Math.SQRT2:1;
    if (path.join!=='miter') return radius*factor;
    const join=(u,v)=>{
        // Length of the sum of the unit tangents is twice cos(turn/2).
        const ratio=2/Math.hypot(u[0]+v[0],u[1]+v[1]);
        factor=Math.max(factor,Math.min(path.miterLimit??10,ratio));
    };
    let start,x,y,first,last;
    for (const [op,...xy] of d) {
        if (op==='M') {
            [x,y]=start=xy;
            first=last=null;
            continue;
        }
        // For a cubic, use the first and last nonzero tangent. Its
        // interior control polygon is not a sequence of mitered joins.
        if (op==='Z') xy.push(...start);
        let entry,exit;
        for (let j=0;j<xy.length;j+=2) {
            const a=xy[j]-x,b=xy[j+1]-y,length=Math.hypot(a,b);
            x=xy[j]; y=xy[j+1];
            if (!length) continue;
            exit=[a/length,b/length];
            entry??=exit;
        }
        if (entry && last) join(last,entry);
        first??=entry;
        last=exit??last;
        if (op==='Z' && last) { join(last,first); first=last=null; }
    }
    return radius*factor;
}

function proposalDrawing(figure,check) {
    const {cropCheck,...data}=figure.pdfObjects;
    const drawing=validateDrawing(data);
    if (check) {
        // Same CRC-32 as stemStudioPreparePdfDrawings. The ordered
        // transcription must still belong to this bitmap. This catches
        // stale data offline, including on a LAN without Web Crypto.
        const labels=drawing.labels.map(v=>[v.text,Math.round(100*v.x),Math.round(100*v.y),
            ...(v.mathAxis===undefined?[]:[v.mathAxis]),...(v.arrowAxis===undefined?[]:['arrow'+v.arrowAxis]),
            ...(v.face===undefined?[]:[v.face]),
            ...(v.whiteOutline?[true]:[])]);
        const bytes=new TextEncoder().encode(JSON.stringify([figure.id,drawing.paths.length,labels]));
        let crc=0xffffffff;
        for (const byte of bytes) {
            crc^=byte;
            for (let i=0;i<8;i++) crc=(crc>>>1)^((crc&1) ? 0xedb88320 : 0);
        }
        if (((~crc)>>>0).toString(16).padStart(8,'0')!==cropCheck)
            throw new Error('The saved labels no longer match this crop. Select the drawing again or keep the image.');
    }
    return drawing;
}

export function canEditVector(figure) {
    if (figure.source || figure.bookRecipe || figure.markup || !pictureId(figure.id)) return false;
    if (figure.pdfObjects ? (figure.pdfDrawing || figure.originalCrop) :
        (!figure.pdfDrawing || !pictureId(figure.originalCrop?.id))) return false;
    try {
        const drawing=figure.pdfObjects ? proposalDrawing(figure,false) : validateDrawing(figure.pdfDrawing);
        return !!drawing.paths.length;
    }
    catch { return false; }
}

// A browser can postpone its asynchronous PNG callback while the teacher
// is waiting for Apply. The validated canvases are fixed for the whole
// save. Fall back locally on the same pixels, before making any upload.
function picturePng(canvas) {
    return new Promise((resolve,reject)=>{
        const fallback=setTimeout(()=>{
            try {
                const url=canvas.toDataURL('image/png');
                const prefix='data:image/png;base64,';
                if (!url.startsWith(prefix) || url.length>prefix.length+4*Math.ceil(4000000/3)) return resolve(null);
                const binary=atob(url.slice(prefix.length));
                const bytes=new Uint8Array(binary.length);
                for (let i=0;i<binary.length;i++) bytes[i]=binary.charCodeAt(i);
                resolve(new Blob([bytes],{type:'image/png'}));
            } catch (error) { reject(error); }
        },750);
        try {
            canvas.toBlob(blob=>{ clearTimeout(fallback); resolve(blob); },'image/png');
        } catch (error) {
            clearTimeout(fallback);
            reject(error);
        }
    });
}

async function savePicture(api,canvas,current) {
    const bytes=await picturePng(canvas);
    if (!current()) throw new Error('The question changed. Reopen the drawing.');
    if (!bytes || bytes.size>4000000) throw new Error('Choose a smaller drawing. The picture must be under 4 MB.');
    const data=new FormData();
    data.set('file',bytes,'drawing.png');
    const {id}=await api('saveIllustration',data);
    if (!pictureId(id)) throw new Error('Could not save the drawing. Your question is unchanged.');
    return id;
}

// Existing edits can be very different from the page they came from.
// Compare only a fresh extraction. A good match never counts as approval.
export async function editVector({root,node,button,field,api,drawing,original,source,proposal=false,description,
    active,commit,checkSize,affected=1,pinned=false,initialLabel}) {
    const opening=validateDrawing(drawing);
    if (!opening.paths.length || opening.width!==original.width || opening.height!==original.height)
        throw new Error('The drawing does not match this crop. Try selecting the diagram again.');
    const clean=node('canvas');
    drawVector(clean,opening);
    if (!source || proposal) {
        assertVisibleLabels(clean,opening,original);
        const match=compareVector(original,clean,opening.paths);
        if (Math.min(match.recall,match.precision)<(match.minimum??.9))
            throw new Error('Some lines or labels did not match the page. Try a tighter selection or use the image crop.');
    }
    if (!active()) return;
    const dialog=node('dialog',null,root);
    dialog.className='studio-figure-file studio-vector-editor';
    dialog.setAttribute('aria-label','Edit PDF drawing');
    dialog.addEventListener('close',()=>dialog.remove(),{once:true});
    const header=node('div',null,dialog);
    header.className='studio-section-heading';
    node('h2','Edit PDF drawing',header);
    button('Cancel',header,()=>dialog.close());
    const help=node('p',null,dialog);
    const table=opening.paths.some(p=>p.tableRule);
    help.textContent=table?'Tap a cell or pick a label in the list. Check the values against the original. The printed grid stays in place.':
        (opening.paths.some(p=>p.marks)?'Select a point, line or label':'Select a line or label')+' on the drawing or in the list. Check the wording and the shapes against the original. Text cut off at the edges may be omitted.';
    const area=node('div',null,dialog);
    area.className='studio-vector-area';
    const stage=node('div',null,area);
    const tools=node('div',null,stage);
    tools.className='studio-actions';
    let zoomed=false,panOnly=false,viewLabel;
    const compare=button('Show original',tools,()=>{
        comparing=!comparing;
        viewTools();
        paint();
    });
    const zoom=button('Zoom in',tools,()=>{
        zoomed=!zoomed;
        panOnly=false;
        viewTools();
        viewport.scrollTo(0,0);
        showSelection();
    });
    const pan=button('Pan only',tools,()=>{
        panOnly=!panOnly;
        viewTools();
    });
    const panHelp=node('p',null,stage);
    panHelp.className='studio-vector-summary';
    const viewport=node('div',null,stage);
    viewport.className='studio-vector-frame';
    viewport.setAttribute('role','region');
    function viewTools() {
        zoom.textContent=zoomed?'Fit drawing':'Zoom in';
        zoom.setAttribute('aria-pressed',String(zoomed));
        pan.hidden=!zoomed || comparing;
        pan.setAttribute('aria-pressed',String(panOnly));
        panHelp.hidden=!zoomed;
        panHelp.textContent=comparing ? 'Drag the original or use the arrow keys to pan.' :
            panOnly ? 'Drag anywhere to pan. Turn off Pan only to edit.' :
            table ? 'Drag to pan. Tap a cell to edit its label.' :
            'Drag blank space or use arrow keys. Use Pan only to drag anywhere.';
        viewport.classList.toggle('studio-vector-zoomed',zoomed);
        viewport.classList.toggle('studio-vector-pan',zoomed && (panOnly || comparing));
        viewport.tabIndex=zoomed ? 0 : -1;
        viewport.setAttribute('aria-label',zoomed ? 'Zoomed drawing. Use the arrow keys to pan.' : 'Drawing preview');
        // On a short phone the enlarged canvas can start below the fold.
        if (zoomed && dialog.open) viewport.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    viewport.addEventListener('keydown',event=>{
        if (!zoomed || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        const step={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[event.key];
        if (!step) return;
        event.preventDefault();
        viewport.scrollBy(step[0]*viewport.clientWidth/2,step[1]*viewport.clientHeight/2);
    });
    const canvas=node('canvas',null,viewport);
    canvas.className='studio-vector-canvas';
    canvas.setAttribute('role','img');
    const back=node('button','Back to rotation and size',stage);
    back.type='button';
    back.hidden=true;
    back.className='studio-vector-back';
    const summary=node('p',null,stage);
    summary.className='studio-vector-summary';
    summary.setAttribute('role','status');
    const panel=node('div',null,area);
    const pick=field(panel,'Drawing object','',choose,{choices:{}});
    const fields=node('div',null,panel);
    fields.className='studio-vector-fields';
    const changes=node('div',null,panel);
    changes.className='studio-actions';
    const revert=button('Undo edit',changes,()=>restore(history,redo));
    const repeat=button('Redo edit',changes,()=>restore(redo,history));
    const reset=button('Reset drawing',changes,()=>{
        remember();
        data=structuredClone(opening);
        originals=opening.paths;
        transforms=[];
        selected=null;
        rebuild();
    });
    const alt=field(dialog,'Image description for students',description,()=>{
        checked.checked=false;
        ready();
    },{rows:2});
    alt.maxLength=500;
    if (proposal) node('p',table?'Compare the table values with the original before applying your changes.':
        'Compare these lines and labels with the original. The worksheet image stays in the question until you apply this drawing.',dialog);
    if (affected>1) node('p','These changes will replace the crop and clear answer positions on all '+affected+' selected questions.',dialog);
    else if (pinned) node('p','This edit keeps the answer boxes where they are. Check their positions against your changes.',dialog);
    else if (!source) node('p','Using this drawing replaces the picture and clears any old answer positions.',dialog);
    const checked=field(dialog,'I checked the drawing and its labels',false,ready,{type:'checkbox'});
    const problem=node('p',null,dialog);
    problem.className='studio-error';
    problem.setAttribute('role','alert');
    const actions=node('div',null,dialog);
    actions.className='studio-actions';
    const apply=button('Apply drawing',actions,save);
    apply.className='studio-primary';
    const history=[],redo=[];
    let data=structuredClone(opening),selected=null,drag=null,comparing=false,busy=false,invalid=null,lastInput;
    const current=()=>dialog.open && active();
    // A removed path changes the remaining line numbers. Carry the matching
    // opening paths through history without adding editor data to the drawing.
    let originals=opening.paths,transforms=[];
    const state=()=>({data:structuredClone(data),selected,originals,transforms:transforms.slice()});
    const value=()=>selected?.kind==='path'?data.paths[selected.index]:data.labels[selected.index];
    const selectionName=()=>selected.kind==='label'?title('label',selected.index):value().marks?
        'Point '+(selected.mark+1)+' of '+value().marks.length+' in set '+(selected.index+1):pathTitle(value(),selected.index);
    const signature=()=>selected ? selected.kind+'-'+selected.index:'';
    function remember(input) {
        // Group a drag or a run of typing into one undo step.
        if (!input || input!==lastInput) {
            history.push(state());
            if (history.length>24) history.shift();
            redo.length=0;
        }
        lastInput=input;
        checked.checked=false;
    }
    function restore(from,to) {
        if (!from.length) return;
        to.push(state());
        ({data,selected,originals,transforms}=from.pop());
        checked.checked=false;
        rebuild();
        showSelection();
    }
    function ready() {
        canvas.setAttribute('aria-label',comparing?'Original worksheet area':alt.value.trim() || 'Edited student drawing');
        const moving=!!drag?.target;
        pick.disabled=comparing || busy || !!invalid || moving;
        fields.inert=comparing || busy || moving;
        for (const control of fields.querySelectorAll('input, select')) {
            control.disabled=!!invalid && control!==invalid;
        }
        for (const b of fields.querySelectorAll('.studio-vector-transform-controls button')) b.disabled=!!invalid;
        back.disabled=comparing || busy || moving || !!invalid;
        revert.disabled=comparing || busy || moving || !history.length;
        repeat.disabled=comparing || busy || moving || !redo.length;
        reset.disabled=comparing || busy || moving || (!invalid && !history.length);
        compare.disabled=busy || moving || !!invalid;
        checked.disabled=busy || moving || !!invalid || !alt.value.trim() || alt.value.length>500 || comparing;
        apply.disabled=checked.disabled || !checked.checked;
    }
    function paint() {
        compare.textContent=comparing?'Show changes':'Show original';
        compare.setAttribute('aria-pressed',String(comparing));
        if (comparing) {
            canvas.width=original.width;
            canvas.height=original.height;
            canvas.getContext('2d').drawImage(original,0,0);
        } else drawVector(canvas,data,selected);
        if (!drag) {
            const dots=data.paths.reduce((n,p)=>n+(p.marks?.length??0),0);
            const message=comparing?'Original worksheet area':selected ?
                selectionName()+' selected · Blue highlights are hidden from students.':
                (table?'Printed table':dots?dots+(dots===1?' point':' points'):
                data.paths.length+(data.paths.length===1?' line':' lines'))+' · '+data.labels.length+
                    (data.labels.length===1?' label':' labels')+' · Student view';
            if (summary.textContent!==message) summary.textContent=message;
        }
        ready();
    }
    function choose(key) {
        if (invalid || busy || comparing) return;
        const [kind,index]=key.split('-');
        selected=key ? {kind,index:Number(index)} : null;
        if (selected && value().marks) selected.mark=0;
        rebuild();
        showSelection();
    }
    function control(name,target,key,type,limits={},changed) {
        const percent=key==='fillOpacity' || key==='strokeOpacity';
        // Shift the decimal point for display and editing. Keep the original
        // PDF fraction untouched until the teacher changes this field.
        const display=percent ? Number(target[key]+'e2') : target[key]??0;
        const input=field(fields,name,display,v=>{
            checked.checked=false;
            if (invalid && invalid!==input) return;
            const next=percent ? Number(input.valueAsNumber+'e-2') : type==='number'?input.valueAsNumber:v;
            const before=target[key];
            const arrow=key==='text' && !/^[→←↔]$/u.test(next) ? target.arrowAxis : undefined;
            try {
                if (!input.checkValidity() || type==='number' && !Number.isFinite(next))
                    throw new Error(input.validationMessage || 'Enter a valid number.');
                target[key]=next;
                if (arrow!==undefined) delete target.arrowAxis;
                validateDrawing(data);
            } catch(error) {
                invalid=input;
                input.setAttribute('aria-invalid','true');
                problem.textContent=error.message;
                ready();
                return;
            } finally {
                if (arrow!==undefined) target.arrowAxis=arrow;
                if (before===undefined) delete target[key];
                else target[key]=before;
            }
            invalid=null;
            input.removeAttribute('aria-invalid');
            problem.textContent='';
            remember(input);
            target[key]=next;
            if (arrow!==undefined) delete target.arrowAxis;
            if (next!==before) changed?.();
            if (key==='text') pick.selectedOptions[0].textContent=title('label',selected.index)+' · '+next;
            paint();
        },{type,...limits});
        input.onblur=()=>{lastInput=null;};
        if (type==='text') input.maxLength=64;
        return input;
    }
    function lineStyle(obj,original) {
        const kind=p=>!p.dash?'solid':p.dash.length!==2?'custom':p.dash[0]===0?'dots':'dashes';
        const choices={solid:'Solid',dashes:'Dashes',dots:'Dots'};
        if (kind(original)==='custom') choices.custom='Custom pattern';
        const style=field(fields,'Line style',kind(obj),chooseStyle,{choices});
        style.parentElement.classList.add('studio-vector-direction');
        function chooseStyle(mode) {
            if (invalid || busy || comparing || !Object.hasOwn(choices,mode)) return;
            const path={...obj,cap:original.cap};
            delete path.dash;
            delete path.dashOffset;
            if (mode===kind(original) && original.dash) {
                path.dash=original.dash;
                path.dashOffset=original.dashOffset;
            } else if (mode!=='solid') {
                const dots=mode==='dots',w=Math.max(2,obj.lineWidth);
                path.cap=dots?'round':'butt';
                path.dash=dots?[0,round(3*w)]:[round(4*w),round(2*w)];
                path.dashOffset=0;
            }
            const paths=data.paths.slice();
            paths[selected.index]=path;
            let next;
            try { next=validateDrawing({...data,paths}); }
            catch (error) {
                style.value=kind(obj);
                problem.textContent=error.message;
                return;
            }
            remember();
            data=next;
            rebuild(true);
        }
        const length=(name,i,min=.5)=>control(name+' (px)',obj.dash,i,'number',{min,max:8192});
        if (kind(obj)==='dashes') {
            length('Dash length',0);
            length('Gap',1);
        } else if (kind(obj)==='dots') {
            length('Dot spacing',1);
        } else if (obj.dash) {
            const advanced=node('details',null,fields);
            node('summary','Edit pattern lengths',advanced);
            const dots=obj.cap==='round' && obj.dash.length%2===0;
            node('p','Lengths alternate between ink and space.'+(dots?' An ink length of zero draws a dot.':
                obj.dash.length%2?' The list repeats twice before starting over.':''),advanced);
            const lengths=node('div',null,advanced);
            lengths.className='studio-vector-fields';
            obj.dash.forEach((_,i)=>{
                const dot=dots && i%2===0;
                lengths.append(length('Length '+(i+1),i,dot?0:.5).parentElement);
            });
        }
        if (obj.dash) control('Pattern offset (px)',obj,'dashOffset','number',{min:-8192,max:8192});
        const warning=obj.dash && obj.cap!=='butt' && obj.dash.length===2 ?
            node('p','Increase the spacing above the stroke width to keep the marks separate.',fields) : null;
        const reset=button('Reset line style',fields,()=>chooseStyle(kind(original)));
        const same=()=>obj.cap===original.cap && obj.dashOffset===original.dashOffset &&
            JSON.stringify(obj.dash)===JSON.stringify(original.dash);
        fields.oninput=()=>{
            reset.disabled=!!invalid || same();
            if (warning) warning.hidden=obj.dash[1]>obj.lineWidth;
        };
        fields.oninput();
        return style;
    }
    function pointBounds(obj) {
        const [x,y,w,h]=obj.clip??[0,0,data.width,data.height];
        return [[Math.max(0,x),Math.min(data.width,x+w)],[Math.max(0,y),Math.min(data.height,y+h)]];
    }
    // Keep list and keyboard selection visible inside the zoomed canvas.
    // Scroll the inner frame only, so choosing a label never takes focus
    // away from the list or sends the form off screen.
    function showSelection() {
        if (!zoomed || !selected) return;
        const obj=value();
        let x,y,w=0,h=0;
        if (selected.mark!=null) [x,y]=obj.marks[selected.mark];
        else if (selected.kind==='label') ({x,y,width:w,height:h}=obj);
        else {
            const [[l,r],[t,b]]=pathBounds(obj.d);
            x=(l+r)/2+(obj.dx??0);
            y=(t+b)/2+(obj.dy??0);
        }
        const rect=canvas.getBoundingClientRect(),box=viewport.getBoundingClientRect();
        const offset=(center,extent,size)=>center-extent/2>=12 && center+extent/2<=size-12?0:center-size/2;
        const sx=viewport.offsetWidth/box.width,sy=viewport.offsetHeight/box.height;
        viewport.scrollBy({
            left:offset((rect.left-box.left+x*rect.width/data.width)*sx-viewport.clientLeft,
                w*rect.width/data.width*sx,viewport.clientWidth),
            top:offset((rect.top-box.top+y*rect.height/data.height)*sy-viewport.clientTop,
                h*rect.height/data.height*sy,viewport.clientHeight),
            behavior:'instant'
        });
    }
    function visiblePaths(paths) {
        // A label, a pale background or a path moved off the page cannot
        // take the place of the last visible part of the drawing.
        const foreground=paths.filter(p=>!p.plotShade);
        if (!foreground.length) return false;
        drawVector(clean,{...data,paths:foreground,labels:[]});
        return !!compareVector(clean,clean).recall;
    }
    function pointControls(obj) {
        const bounds=pointBounds(obj),count=obj.marks.length;
        const point=()=>obj.marks[selected.mark];
        const editing=()=>!drag && !busy && !comparing;
        const row=node('div',null,fields);
        row.className='studio-actions studio-vector-direction';
        const before=button('Previous point',row,()=>move(-1));
        const after=button('Next point',row,()=>move(1));
        const number=field(fields,'Point number',selected.mark+1,()=>{
            if (!editing()) return;
            const n=number.valueAsNumber;
            if (!Number.isInteger(n) || n<1 || n>count) {
                report(number,'Choose a point from 1 to '+count+'.');
                return;
            }
            select(n-1);
        },{type:'number',min:1,max:count,step:1});
        number.inputMode='numeric';
        const show=button('Show point',fields,()=>{
            showSelection();
            viewport.focus({preventScroll:true});
            viewport.scrollIntoView({block:'center',behavior:'instant'});
        });
        show.style.gridColumn='auto';
        show.style.alignSelf='end';
        const info=node('p','X goes right and Y goes down from the top left. Use Up or Down for one pixel, or hold Shift for 0.01.',fields);
        info.className='studio-vector-summary';
        info.id='studio-point-help-'+(++pointId);
        const message=node('p','',fields);
        message.className='studio-error';
        message.setAttribute('role','alert');
        message.id='studio-point-error-'+pointId;
        const coords=bounds.map(([min,max],axis)=>{
            const name=axis?'Y':'X';
            const input=field(fields,name+' position',point()[axis],()=>{
                if (!editing()) return;
                const v=input.valueAsNumber;
                // A native spinner moves in whole pixels. Preserve the PDF's
                // extra digits for such nudges, even on a fractional center.
                const shift=v-point()[axis];
                const nudge=round(point()[axis])!==point()[axis] && Math.abs(shift-Math.round(shift))<1e-9;
                if (!Number.isFinite(v) || v<min || v>max || round(v)!==v && !nudge && v!==min && v!==max) {
                    checked.checked=false;
                    report(input,'Enter '+name+' from '+min+' to '+max+' with up to two decimal places.');
                    return;
                }
                const next=point().slice();
                next[axis]=v;
                update(next,input);
            },{type:'number',min,max});
            input.inputMode='decimal';
            input.setAttribute('aria-describedby',info.id);
            return input;
        });
        const stroke=field(fields,'Point outline',obj.stroke,v=>color(stroke,4,v),{type:'color'});
        const fill=obj.fill?field(fields,'Point fill',obj.fill,v=>color(fill,5,v),{type:'color'}):null;
        const reset=button('Reset point colors',fields,()=>{
            if (editing() && !invalid) {
                update(point().slice(0,4));
                stroke.focus();
            }
        });
        const remove=button('Remove point',fields,discard);
        for (const b of [before,after,show,reset,remove]) b.style.minHeight='44px';
        for (const input of [number,...coords,stroke,fill].filter(Boolean)) {
            input.onblur=()=>{lastInput=null;};
            input.onkeydown=event=>{
                if (event.key==='Escape' && input===invalid) {
                    event.preventDefault();
                    event.stopPropagation();
                    refreshPoint();
                    ready();
                }
                const axis=coords.indexOf(input);
                const direction=event.key==='ArrowUp'?1:event.key==='ArrowDown'?-1:0;
                if (axis>=0 && direction && editing() && !invalid &&
                    !event.altKey && !event.ctrlKey && !event.metaKey) {
                    // Native steppers differ on fractional coordinates. Keep
                    // the same movement on every browser and stay in bounds.
                    event.preventDefault();
                    const current=point()[axis];
                    const next=current+direction*(event.shiftKey ? .01 : 1);
                    input.value=keep(event.shiftKey || round(current)===current ? round(next) : next,...bounds[axis]);
                    input.dispatchEvent(new Event('input',{bubbles:true}));
                }
                if (event.key==='Enter' && input===number && !invalid) {
                    event.preventDefault();
                    coords[0].focus();
                }
            };
        }
        function buttons() {
            before.disabled=after.disabled=!!invalid || count===1;
            show.disabled=!!invalid;
            reset.disabled=!!invalid || point().length===4;
            remove.disabled=!!invalid || count===1 && !data.paths.some(p=>p!==obj && !p.plotShade);
        }
        function report(input,text) {
            if (invalid) {
                invalid.removeAttribute('aria-invalid');
                invalid.removeAttribute('aria-errormessage');
            }
            invalid=input;
            if (input) {
                input.setAttribute('aria-invalid','true');
                input.setAttribute('aria-errormessage',message.id);
            }
            message.textContent=text;
            buttons();
            ready();
        }
        function refreshPoint() {
            const [x,y,,,line,inside]=point();
            if (number.valueAsNumber!==selected.mark+1) number.value=selected.mark+1;
            coords[0].value=x;
            coords[1].value=y;
            stroke.value=line??obj.stroke;
            if (fill) fill.value=inside??obj.fill;
            report(null,'');
        }
        function select(mark) {
            // A navigation action must neither mutate an Undo snapshot
            // nor clear review, and typing a multi-digit index keeps focus.
            selected={...selected,mark};
            lastInput=null;
            refreshPoint();
            paint();
            showSelection();
        }
        function move(direction) {
            if (editing() && !invalid) select((selected.mark+direction+count)%count);
        }
        function color(input,key,v) {
            if (!editing() || invalid) return;
            const next=point().slice();
            if (next.length===4) next.push(obj.stroke,obj.fill);
            next[key]=v;
            if (next[4]===obj.stroke && next[5]===obj.fill) next.length=4;
            update(next,input);
        }
        function update(next,input) {
            const old=point();
            if (old.length!==next.length || old.some((v,i)=>v!==next[i])) {
                remember(input);
                obj.marks[selected.mark]=next;
            }
            if (input) report(null,'');
            else refreshPoint();
            paint();
            showSelection();
        }
        function discard() {
            if (!editing() || invalid) return;
            const {index,mark}=selected;
            const paths=data.paths.slice();
            if (count===1) paths.splice(index,1);
            else paths[index]={...obj,marks:obj.marks.filter((_,i)=>i!==mark)};
            if (!visiblePaths(paths)) {
                message.textContent='Keep at least one visible point or line.';
                return;
            }
            remember();
            data.paths=paths;
            if (count===1) {
                originals=originals.filter((_,i)=>i!==index);
                transforms.splice(index,1);
                selected=null;
            } else selected={...selected,mark:Math.min(count-2,mark)};
            rebuild();
            (fields.querySelector('input')||pick).focus();
        }
        refreshPoint();
    }
    function transformControls(obj,refreshPoint,open) {
        const index=selected.index;
        const box=node('details',null,fields);
        box.className='studio-vector-transform';
        box.open=open;
        const title=node('summary','Rotate or resize',box);
        const bounds=pathBounds(obj.d);
        if (obj.moveClip || bounds.every(([a,b])=>a===b)) {
            node('p',obj.moveClip ? 'This path is cut at the edge. Select a wider crop to rotate or resize it.' :
                'Use stroke width to change the size of this dot.',box);
            return;
        }
        const tip=node('p','Rotate or resize from the center. Positive angles turn clockwise. Line width and labels stay fixed.',box);
        tip.className='studio-vector-summary';
        const group=node('div',null,box);
        group.className='studio-vector-transform-controls';
        const angle=field(group,'Rotation (°)',0,()=>update(angle),{type:'number',min:-360,max:360,step:'any'});
        const size=field(group,'Size (%)',100,()=>update(size),{type:'number',min:1,max:1000,step:'any'});
        title.onclick=event=>{
            if (invalid===angle || invalid===size) {
                event.preventDefault();
                invalid.focus();
            }
        };
        angle.onblur=size.onblur=()=>{lastInput=null;};
        const quick=(name,spin,factor)=>button(name,group,()=>{
            if (invalid || drag || busy || comparing) return;
            update(null,(angle.valueAsNumber+spin)%360,size.valueAsNumber*factor);
        });
        quick('Left 90°',-90,1);
        quick('Right 90°',90,1);
        quick('Half size',0,.5);
        quick('Double size',0,2);
        const note=node('p',null,box);
        note.className='studio-vector-summary';
        note.setAttribute('role','status');
        const actions=node('div',null,box);
        actions.className='studio-vector-transform-actions';
        // A phone may show the form or the shape, but not both. Keep
        // the current zoom and offer a return route only on request.
        const show=button('View shape',actions,()=>{
            if (invalid || comparing || busy || drag) return;
            const [[l,r],[t,b]]=pathBounds(obj.d);
            const rect=canvas.getBoundingClientRect(),frame=viewport.getBoundingClientRect();
            viewport.scrollBy({behavior:'instant',
                left:rect.left-frame.left+((l+r)/2+(obj.dx??0))*rect.width/data.width-frame.width/2,
                top:rect.top-frame.top+((t+b)/2+(obj.dy??0))*rect.height/data.height-frame.height/2});
            back.hidden=false;
            viewport.focus({preventScroll:true});
            viewport.scrollIntoView({block:'center',behavior:'instant'});
        });
        back.onclick=()=>{
            back.hidden=true;
            box.open=true;
            show.focus({preventScroll:true});
            box.scrollIntoView({block:'center',behavior:'instant'});
        };
        const reset=button('Reset rotation and size',actions,()=>{
            if (drag || busy || comparing) return;
            if (invalid===angle || invalid===size) {
                invalid.removeAttribute('aria-invalid');
                invalid=null;
                display();
                ready();
            } else if (!invalid) update(null,0,100);
        });
        tip.id='studio-transform-guide-'+(++pointId);
        note.id='studio-transform-result-'+pointId;
        for (const input of [angle,size]) {
            input.setAttribute('aria-describedby',tip.id+' '+note.id);
            input.onkeydown=event=>{
                if (event.key==='Escape' && invalid===input && !event.isComposing) {
                    event.preventDefault();
                    reset.click();
                    input.focus();
                }
            };
        }
        function display(typing=false) {
            const {rotation=0,scale=100}=transforms[index]??{};
            if (!typing) {
                angle.value=rotation;
                size.value=scale;
            }
            reset.disabled=!rotation && scale===100;
            reset.textContent='Reset rotation and size';
            note.classList.remove('studio-error');
            note.textContent='Rotation '+rotation+'° · Size '+scale+'%';
        }
        function fits(d) {
            // Only transform a complete path. In particular, never rotate
            // previously clipped ink into view. Include caps and sharp joins.
            const edge=strokeReach(obj,d),limits=pointBounds(obj);
            return pathBounds(d).every(([low,high],i)=>{
                const shift=(i?obj.dy:obj.dx)??0;
                return low+shift-edge >= limits[i][0] && high+shift+edge <= limits[i][1];
            });
        }
        function update(input,rotation=angle.valueAsNumber,scale=size.valueAsNumber) {
            if (drag || busy || comparing || (invalid && invalid!==input)) return;
            const base=transforms[index]?.base??obj.d;
            let d;
            try {
                if (!Number.isFinite(rotation) || Math.abs(rotation)>360)
                    throw Error('Enter a rotation between −360° and 360°.');
                if (!Number.isFinite(scale) || scale<1 || scale>1000)
                    throw Error('Choose a size from 1% to 1000%.');
                if (!fits(obj.d)) throw Error('Move the whole path inside its drawing area before transforming it.');
                d=transformedPath(base,rotation,scale);
                if (!fits(d)) throw Error('That would cut off the path. Try a smaller size or move it inward first.');
                if (d.some(row=>row.some((v,i)=>i && (v < -1 || v>(i%2?data.width:data.height)+1))))
                    throw Error('A curve handle would move outside the drawing. Try a smaller size.');
                if (pathBounds(d).every(([a,b])=>b-a<1)) throw Error('Use a larger size so the path stays visible.');
                const paths=data.paths.slice();
                paths[index]={...obj,d};
                validateDrawing({...data,paths});
                if (obj.dash && !visiblePaths([paths[index]]))
                    throw Error('This size would hide the dashed line. Try a larger size or adjust its pattern.');
            } catch (error) {
                if (input) {
                    invalid=input;
                    input.setAttribute('aria-invalid','true');
                    checked.checked=false;
                    reset.textContent='Keep last valid values';
                    reset.disabled=false;
                    ready();
                }
                note.classList.add('studio-error');
                note.textContent=error.message;
                return;
            }
            invalid=null;
            input?.removeAttribute('aria-invalid');
            if (JSON.stringify(d)!==JSON.stringify(obj.d)) {
                remember(input);
                transforms[index]={base,rotation,scale};
                obj.d=d;
                refreshPoint();
            }
            display(!!input);
            paint();
        }
        display();
        // A hand-edited endpoint becomes the new reference geometry.
        return ()=>{ transforms[index]=null; display(); };
    }
    function rebuild(focusStyle=false) {
        viewLabel=null;
        back.hidden=true;
        back.onclick=null;
        back.textContent='Back to rotation and size';
        const openTransform=fields.querySelector('.studio-vector-transform')?.open??false;
        invalid=lastInput=null;
        problem.textContent='';
        pick.replaceChildren();
        node('option','Student view',pick).value='';
        if (!table) data.paths.forEach((p,i)=>{
            node('option',pathTitle(p,i),pick).value='path-'+i;
        });
        data.labels.forEach((l,i)=>{node('option',title('label',i)+' · '+l.text,pick).value='label-'+i;});
        pick.value=signature();
        fields.replaceChildren();
        fields.oninput=null;
        if (selected) {
            const obj=value();
            if (selected.kind==='label') {
                const text=control('Label text',obj,'text','text');
                // A short phone cannot show both the input and the picture.
                // Offer a direct round trip without changing the drawing.
                viewLabel=()=>{
                    if (invalid || busy || comparing || drag) return;
                    showSelection();
                    back.hidden=false;
                    viewport.focus({preventScroll:true});
                    viewport.scrollIntoView({block:'center',behavior:'instant'});
                };
                back.textContent='Back to label text';
                back.onclick=()=>{
                    back.hidden=true;
                    text.focus({preventScroll:true});
                    text.scrollIntoView({block:'center',behavior:'instant'});
                };
                button('View label',fields,viewLabel);
                control('Text color',obj,'color','color');
                const styles={plain:'Regular',bold:'Bold',italic:'Italic',boldItalic:'Bold italic',
                    serif:'Serif',serifBold:'Serif bold',serifItalic:'Serif italic',serifBoldItalic:'Serif bold italic'};
                const face=field(fields,'Letter style',obj.face??'plain',key=>{
                    if (invalid || busy || comparing || !Object.hasOwn(styles,key) || key===(obj.face??'plain')) return;
                    remember();
                    if (key==='plain') delete obj.face;
                    else obj.face=key;
                    paint();
                },{choices:styles});
                face.parentElement.classList.add('studio-vector-direction');
                field(fields,'White outline around text',!!obj.whiteOutline,on=>{
                    if (invalid || busy || comparing || on===!!obj.whiteOutline) return;
                    remember();
                    if (on) obj.whiteOutline=true;
                    else delete obj.whiteOutline;
                    paint();
                },{type:'checkbox'});
                if (!table) {
                    control('Horizontal center',obj,'x','number',{max:data.width});
                    control('Vertical center',obj,'y','number',{max:data.height});
                }
                const width=control('Label width',obj,'width','number',{min:.01,max:4000});
                const height=control('Label height',obj,'height','number',{min:.01,max:4000});
                const direction=field(fields,'Text direction',String(obj.rotation||0),value=>{
                    const rotation=Number(value);
                    if (invalid || busy || comparing || ![0,90,-90].includes(rotation)) return;
                    remember();
                    if (!!rotation!==!!obj.rotation) {
                        [obj.width,obj.height]=[obj.height,obj.width];
                        width.value=obj.width;
                        height.value=obj.height;
                    }
                    if (rotation) obj.rotation=rotation;
                    else delete obj.rotation;
                    paint();
                },{choices:{0:'Left to right',90:'Top to bottom','-90':'Bottom to top'}});
                direction.parentElement.classList.add('studio-vector-direction');
            } else if (obj.marks) {
                pointControls(obj);
                paint();
                showSelection();
                return;
            } else if (obj.plotShade) {
                control('Plot shading (%)',obj,'fillOpacity','number',{min:3,max:12});
                node('p','Select the points on the drawing to move or change them.',fields);
            } else {
                const rebase=transformControls(obj,()=>setPoint(point.value),openTransform);
                if (obj.stroke) {
                    control('Stroke color',obj,'stroke','color');
                    control('Stroke width',obj,'lineWidth','number',{min:.01,max:256});
                    if (Object.hasOwn(obj,'strokeOpacity'))
                        control('Stroke opacity (%)',obj,'strokeOpacity','number',{min:20,max:100});
                    const style=lineStyle(obj,originals[selected.index]);
                    if (focusStyle) style.focus();
                }
                if (obj.fill) {
                    control('Fill color',obj,'fill','color');
                    if (Object.hasOwn(obj,'fillOpacity'))
                        control('Fill opacity (%)',obj,'fillOpacity','number',{min:20,max:100});
                }
                control('Horizontal shift',obj,'dx','number',{min:-data.width,max:data.width});
                control('Vertical shift',obj,'dy','number',{min:-data.height,max:data.height});
                if (obj.moveClip)
                    node('p','Moving this shape keeps the same cropped section visible.',fields);
                // Expose real endpoints and cubic handles, not raw PDF markup.
                const handles=node('details',null,fields);
                node('summary','Edit points and curves',handles);
                const choices={};
                obj.d.forEach((row,i)=>{
                    for (let j=1;j<row.length;j+=2)
                        choices[i+'-'+j]=(i+1)+' · '+(row[0]==='C' && j<5 ? 'Curve handle '+((j+1)/2) :
                            row[0]==='M'?'Start':'End');
                });
                const point=field(handles,'Point',Object.keys(choices)[0],setPoint,{choices});
                const coords=node('div',null,handles);
                coords.className='studio-vector-fields';
                function setPoint(key) {
                    const [i,j]=key.split('-').map(Number);
                    coords.replaceChildren();
                    // A cropped line can extend half the maximum stroke
                    // (256 px), one guard pixel and one rounding pixel.
                    const margin=obj.moveClip?130:1;
                    for (const shift of [0,1]) {
                        const input=control(shift?'Y coordinate':'X coordinate',obj.d[i],j+shift,'number',
                            {min:-margin,max:(shift?data.height:data.width)+margin},rebase);
                        coords.append(input.parentElement);
                    }
                }
                setPoint(point.value);
            }
            if (table) {
                paint();
                return;
            }
            const remove=button('Remove '+selectionName().toLowerCase(),fields,()=>{
                if (invalid || drag || busy || comparing) return;
                if (selected.kind==='path' && data.paths.some(p=>p.marks) &&
                    !visiblePaths(data.paths.filter((_,i)=>i!==selected.index))) {
                    problem.textContent='Keep at least one visible point or line.';
                    return;
                }
                remember();
                if (selected.kind==='path') {
                    originals=originals.filter((_,i)=>i!==selected.index);
                    transforms.splice(selected.index,1);
                }
                (selected.kind==='label'?data.labels:data.paths).splice(selected.index,1);
                selected=null;
                rebuild();
                pick.focus();
            });
            remove.disabled=selected.kind==='path' && !obj.plotShade && data.paths.filter(p=>!p.plotShade).length===1;
        } else node('p',table?'Select a table label to change its text, size or color.':
            'Select an object to change its position, shape, text or color.',fields);
        paint();
    }

    // On small screens, a printed word can be only a few CSS pixels
    // wide. Extend taps into blank paper only after every direct hit has
    // been tried. Between labels, prefer the nearest unambiguous word.
    function nearLabel(x,y,sx,sy) {
        let best=Infinity,next=Infinity,hit=null;
        data.labels.forEach((label,index)=>{
            const dx=Math.abs(x-label.x)/sx,dy=Math.abs(y-label.y)/sy;
            const w=label.width/(2*sx),h=label.height/(2*sy);
            if (dx>Math.max(22,w) || dy>Math.max(22,h)) return;
            const distance=Math.hypot(Math.max(0,dx-w),Math.max(0,dy-h));
            if (distance<best) {
                next=best;
                best=distance;
                hit={kind:'label',index};
            } else next=Math.min(next,distance);
        });
        return hit && next-best>=2 ? hit : null;
    }
    canvas.addEventListener('pointerdown',event=>{
        if (drag || !event.isPrimary || event.button!==0 || busy) return;
        const inspect=panOnly || comparing || invalid;
        if (inspect && !zoomed) return;
        const rect=canvas.getBoundingClientRect(),sx=data.width/rect.width,sy=data.height/rect.height;
        const x=(event.clientX-rect.left)*sx,y=(event.clientY-rect.top)*sy;
        const touch=event.pointerType==='touch';
        const hit=inspect ? null : hitVector(canvas,data,x,y);
        const tap=hit || (touch && !inspect && !table ? nearLabel(x,y,sx,sy) : null);
        // A swipe on paper must not nudge a nearby label. Decide whether
        // this was a tap only on release. Pan only also works over a fill.
        // Let a teacher pan across the table without moving a value.
        if (table || zoomed && !hit) {
            drag={pan:true,id:event.pointerId,touch,startX:event.clientX,startY:event.clientY,
                left:viewport.scrollLeft,top:viewport.scrollTop,tap:inspect ? undefined : tap};
            canvas.setPointerCapture(event.pointerId);
            return;
        }
        selected=tap;
        if (!selected) return rebuild();
        const obj=value(),label=selected.kind==='label';
        const point=obj.marks?.[selected.mark];
        const target=point||obj,kx=point?0:label?'x':'dx',ky=point?1:label?'y':'dy';
        drag={id:event.pointerId,touch,startX:event.clientX,startY:event.clientY,sx,sy,point,target,kx,ky,
            left:target[kx]??0,top:target[ky]??0,originalX:target[kx],originalY:target[ky]};
        canvas.setPointerCapture(event.pointerId);
        // Opening the inspector can recenter the dialog on a tall screen.
        // Keep the drawing still until release and use the original scale.
        paint();
    });
    canvas.addEventListener('pointermove',event=>{
        if (!drag || event.pointerId!==drag.id || busy) return;
        const moveX=event.clientX-drag.startX,moveY=event.clientY-drag.startY;
        if (drag.pan) {
            if (!drag.moved && Math.hypot(moveX,moveY)<(drag.touch ? 5 : 2)) return;
            drag.moved=true;
            viewport.scrollTo(drag.left-moveX,drag.top-moveY);
            return;
        }
        if (comparing) return;
        const dx=moveX*drag.sx,dy=moveY*drag.sy;
        if (!drag.moved && (drag.touch ? Math.hypot(moveX,moveY)<5 : Math.hypot(dx,dy)<2)) return;
        if (drag.point) {
            drag.moved=true;
            const [x,y]=pointBounds(value());
            drag.point[0]=dx?keep(round(drag.left+dx),...x):drag.left;
            drag.point[1]=dy?keep(round(drag.top+dy),...y):drag.top;
            if (!drag.frame) drag.frame=requestAnimationFrame(()=>{drag.frame=0; paint();});
            return;
        }
        drag.moved=true;
        const label=selected.kind==='label';
        drag.target[drag.kx]=dx?keep(round(drag.left+dx),label?0:-data.width,data.width):drag.left;
        drag.target[drag.ky]=dy?keep(round(drag.top+dy),label?0:-data.height,data.height):drag.top;
        paint();
    });
    function endDrag(event) {
        if (drag?.id!==event.pointerId) return;
        const gesture=drag;
        drag=null;
        if (gesture.target && gesture.moved) {
            // A pointer move is only a preview. Restore the exact original
            // fields (including omitted path offsets) before recording a
            // completed drag. An interruption leaves redo and review intact.
            if (gesture.frame) cancelAnimationFrame(gesture.frame);
            const {target,kx,ky,left,top,originalX,originalY}=gesture;
            const x=target[kx],y=target[ky];
            if (originalX===undefined) delete target[kx]; else target[kx]=originalX;
            if (originalY===undefined) delete target[ky]; else target[ky]=originalY;
            if (event.type==='pointerup' && (x!==left || y!==top)) {
                remember();
                if (x!==left) target[kx]=x;
                if (y!==top) target[ky]=y;
            }
        }
        if (gesture.pan) {
            if (gesture.moved || gesture.tap===undefined || event.type!=='pointerup') return;
            selected=gesture.tap;
        }
        rebuild();
    }
    for (const type of ['pointerup','pointercancel','lostpointercapture']) canvas.addEventListener(type,endDrag);
    async function save() {
        if (busy || apply.disabled) return;
        if (!current()) {
            problem.textContent='The question changed. Reopen the drawing before saving.';
            return;
        }
        const text=alt.value.trim();
        const next=validateDrawing(data);
        // Always export a clean canvas, never the selection or comparison.
        drawVector(clean,next);
        try {
            assertVisibleLabels(clean,next);
            if (checkSize) {
                const placeholder='studio-'+'0'.repeat(64);
                checkSize({id:placeholder,alt:text,pdfDrawing:next,
                    originalCrop:source || {id:placeholder,alt:description || 'Original PDF drawing'}});
            }
        } catch (error) {
            problem.textContent=error.message;
            return;
        }
        if (!compareVector(clean,clean).recall) {
            problem.textContent='Keep some visible drawing in the picture.';
            return;
        }
        busy=true;
        ready();
        alt.disabled=true;
        apply.textContent='Saving…';
        try {
            const originalCrop=source || {id:await savePicture(api,original,current),alt:description || 'Original PDF drawing'};
            if (!dialog.open) return;
            if (!current()) throw new Error('The question changed. Reopen the drawing.');
            const id=await savePicture(api,clean,current);
            if (!dialog.open) return;
            if (!current()) throw new Error('The question changed. Reopen the drawing.');
            const result={id,alt:text,pdfDrawing:next,originalCrop};
            checkSize?.(result);
            dialog.close();
            commit(result);
        } catch (err) {
            busy=false;
            alt.disabled=false;
            apply.textContent='Apply drawing';
            problem.textContent=err.message;
            ready();
        }
    }
    // Inspecting the original, zooming and selecting are not edits. A
    // shift restored to zero is the same as an absent optional offset.
    const drawingSignature=()=>JSON.stringify(data,(key,value)=>
        (key==='dx' || key==='dy') && value===0 ? undefined : value);
    const initialDrawing=drawingSignature(),initialDescription=alt.value;
    protectDialogChanges(dialog,()=>busy || !!invalid || checked.checked ||
        alt.value!==initialDescription || drawingSignature()!==initialDrawing,problem);
    viewTools();
    if (Number.isInteger(initialLabel) && data.labels[initialLabel]) selected={kind:'label',index:initialLabel};
    rebuild();
    dialog.showModal();
    // The host may insert a review instruction after the editor opens.
    if (viewLabel) requestAnimationFrame(()=>{if (dialog.open) viewLabel?.();});
}

export async function reopenVector({figure,imageUrl,...settings}) {
    if (!canEditVector(figure)) throw new Error('Choose a saved PDF drawing or the original image crop.');
    const proposal=!!figure.pdfObjects;
    const drawing=proposal ? proposalDrawing(figure,true) : figure.pdfDrawing;
    const source=proposal ? {id:figure.id,alt:figure.alt} : figure.originalCrop;
    const img=new Image();
    img.src=imageUrl(source.id);
    try { await img.decode(); }
    catch { throw new Error('The original worksheet image could not be opened. The saved picture is unchanged.'); }
    if (!settings.active()) throw new Error('The question changed. Reopen the drawing.');
    if (img.naturalWidth!==drawing.width || img.naturalHeight!==drawing.height)
        throw new Error('The original image size does not match the saved drawing. Your picture is unchanged.');
    const original=document.createElement('canvas');
    original.width=img.naturalWidth;
    original.height=img.naturalHeight;
    original.getContext('2d').drawImage(img,0,0);
    return editVector({...settings,drawing,original,source,proposal,description:figure.alt});
}
