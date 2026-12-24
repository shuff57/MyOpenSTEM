// Print edits refer only to a rectangle of the visible image at this
// step in the mark stack. No text layer, PDF bytes or hidden crop is read.
const actions=['move','copy','replace','hide'];
const keys=['tool','source','action','x','y','color','size','text'];
const clamp=(n,a,b)=>Math.max(a,Math.min(b,n));
const sourceOK=([x,y,w,h])=>[x,y,w,h].every(Number.isSafeInteger) &&
    x>=0 && y>=0 && w>=2 && h>=2 && w*h<=2000000 && x+w<=16000000 && y+h<=16000000;

export function validDetail(m) {
    return m.tool==='detail' && Object.keys(m).every(k=>keys.includes(k)) &&
        actions.includes(m.action) && Array.isArray(m.source) && m.source.length===4 && sourceOK(m.source) &&
        [m.x,m.y].every(v=>Number.isFinite(v) && v>=0 && v<=1) &&
        [1,2,3].includes(m.size) && typeof m.text==='string' && m.text.length<=80 &&
        (m.action==='replace' ? !!m.text.trim() && !/[\p{C}]/u.test(m.text) : m.text==='');
}

export function drawDetail(ctx,m,ink,inspect) {
    const {width:w,height:h}=ctx.canvas;
    const [x,y,a,b]=m.source;
    if (x+a>w || y+b>h) throw Error('A printed detail extends outside the picture.');
    const position=(width,height)=>({
        left:clamp(Math.round(m.x*w-width/2),0,w-width),
        top:clamp(Math.round(m.y*h-height/2),0,h-height)
    });
    let {left,top}=position(a,b),width=a,height=b,error='',emptySource=false;
    const moving=m.action==='copy' || m.action==='move';
    if (moving && left===x && top===y) error='Choose a new spot for the selection or delete this edit.';
    ctx.save();
    try {
        // Snapshot before clearing, even when source and target intersect.
        const detail=(moving || inspect)?ctx.getImageData(x,y,a,b):null;
        if (inspect) inspect(m.source,detail.data);
        if (moving) {
            emptySource=!hasInk(detail.data);
            if (emptySource) error='No visible print. Choose another selection or delete this edit.';
        }
        if (moving && !error) {
            if (m.action==='move') {
                ctx.fillStyle='#fff';
                ctx.fillRect(x,y,a,b);
            }
            ctx.putImageData(detail,left,top);
        } else if (!moving) {
            ctx.fillStyle='#fff';
            ctx.fillRect(x,y,a,b);
            if (m.action==='replace') {
                const size=clamp(Math.round((b-3)*[0,.72,.95,1.22][m.size]),8,160);
                const text=m.text.trim();
                ctx.font='600 '+size+'px system-ui, sans-serif';
                ctx.textBaseline='alphabetic';
                const metrics=ctx.measureText(text);
                const above=metrics.actualBoundingBoxAscent??size*.85;
                const below=metrics.actualBoundingBoxDescent??size*.25;
                const lead=Math.max(0,metrics.actualBoundingBoxLeft||0);
                width=Math.ceil(lead+Math.max(metrics.width,metrics.actualBoundingBoxRight||0))+2;
                height=Math.ceil(above+below)+2;
                if (!text || /[\p{C}]/u.test(text)) error='Enter replacement text on one line.';
                else if (width>w || height>h) error='Use shorter text or choose a smaller size.';
                width=Math.min(w,width);height=Math.min(h,height);
                ({left,top}=position(width,height));
                if (!error) {
                    ctx.fillStyle=ink;
                    ctx.fillText(text,left+1+lead,top+1+above);
                }
            }
        }
    } finally { ctx.restore(); }
    return {x:(left+width/2)/w,y:(top+height/2)/h,width:width/w,height:height/h,error,emptySource};
}

function hasInk(p) {
    for (let i=0;i<p.length;i+=4) {
        if (p[i+3] && Math.min(p[i],p[i+1],p[i+2])<255) return true;
    }
    return false;
}

// Search a bounded neighbourhood on light paper. Start on the nearest
// printed pixel and expand through connected ink. Add nearby letters only
// when they share the line. A crowded drawing can always use two corners.
function pickInk(canvas,x,y,scale) {
    const {width,height}=canvas;
    const left=Math.max(0,x-480),top=Math.max(0,y-240);
    const w=Math.min(width,x+481)-left,h=Math.min(height,y+241)-top;
    const data=canvas.getContext('2d').getImageData(left,top,w,h).data;
    const mark=new Uint8Array(w*h);
    const tolerance=clamp(Math.ceil(12*scale),4,40);
    let best=tolerance*tolerance+1,seed=-1;
    for (let i=0;i<mark.length;i++) {
        const j=i*4;
        const tone=(255-Math.min(data[j],data[j+1],data[j+2]))*data[j+3]/255;
        if (tone<25) continue;
        mark[i]=1;
        if (tone<56) continue;
        const d=(left+i%w-x)**2+(top+Math.floor(i/w)-y)**2;
        if (d<best) { best=d; seed=i; }
    }
    if (seed<0) return null;
    const queue=new Int32Array(mark.length);
    function component(start) {
        let l=w,t=h,r=0,b=0,n=1;
        mark[start]=0;
        queue[0]=start;
        for (let i=0;i<n;i++) {
            const px=queue[i]%w,py=Math.floor(queue[i]/w);
            l=Math.min(l,px);t=Math.min(t,py);
            r=Math.max(r,px+1);b=Math.max(b,py+1);
            for (let v=Math.max(0,py-1);v<=Math.min(h-1,py+1);v++) {
                for (let u=Math.max(0,px-1);u<=Math.min(w-1,px+1);u++) {
                    const k=v*w+u;
                    if (mark[k]) {queue[n++]=k;mark[k]=0;}
                }
            }
        }
        return {l,t,r,b,area:n};
    }
    const part=component(seed);
    const wide=part.r-part.l,high=part.b-part.t,long=Math.max(wide,high);
    if (high<2 || high>160 || wide>240) return null;
    // One broad patch of shaded paper can connect several atoms or
    // shapes. Do not treat the entire patch as a single printed glyph.
    if (part.area>2500 && part.area>wide*high*2/3) return null;

    // Scan two strips once. Either axis could be the baseline. Flooding
    // still sees the full component, including any line crossing the text.
    const span=Math.max(long*2,32), pieces=[part];
    for (let v=0;v<h;v++) {
        const horizontal=v>=part.t-span && v<part.b+span;
        const from=horizontal?0:Math.max(0,part.l-span);
        const to=horizontal?w:Math.min(w,part.r+span);
        for (let u=from;u<to;u++) {
            if (!mark[v*w+u]) continue;
            if (pieces.length>=600) return null;
            pieces.push(component(v*w+u));
        }
    }
    // Compare each glyph with its immediate neighbour. Comparing with
    // the growing union lets a single tall letter absorb the next word.
    function adjacent(a,c) {
        const ah=a.b-a.t,ch=c.b-c.t,aw=a.r-a.l,cw=c.r-c.l;
        const height=Math.max(ah,ch),small=Math.min(ah,ch);
        const gap=Math.max(c.l-a.r,a.l-c.r),across=Math.max(c.t-a.b,a.t-c.b);
        if (height>100 || height>Math.max(24,long*6) ||
                Math.max(aw,cw)>2.5*height || gap>Math.ceil(height*.36)) return false;
        // Exclude outlines enclosing the tapped symbol. For stacked ink,
        // only attach a dot aligned directly over a comparable stem.
        if (-gap>Math.min(aw,cw)/2 && -across>small/2) return false;
        if (across>=0) return gap<0 && small<=height/2 &&
            Math.max(aw,cw)<=Math.min(height*.55,2*Math.min(aw,cw)) && across<=height*.35;

        // Measure spaces in the smaller type for offsets and subscripts.
        // Separate stacked isotope numbers from a large element symbol.
        const rise=Math.max(a.b,c.b)-Math.min(a.t,c.t)-height;
        // Keep a comma hanging just below its word. Do not follow
        // a projecting letter into a much larger diagram.
        if (height>4*small && rise>1) return false;
        const closeMark=Math.min(aw,cw)<=height/3 && gap<=height*.15;
        if (small<=height*.55 && rise>height*.12 && gap>0 && !closeMark) return false;
        const aligned=Math.max(Math.abs(a.t-c.t),Math.abs(a.b-c.b))<=height*.1;
        const thinner=Math.min(aw,cw);
        const stem=thinner<=height/4;
        const narrow=aligned && (stem || thinner<height*.46 && Math.max(aw,cw)<height*1.3);
        const punctuation=small<=height/3 && rise<=height*.06;
        const script=small<=height*.65 && Math.min(aw,cw)<height;
        const body=punctuation?height*.85:Math.min(height,small*1.4);
        // Equal-height digits may have wider side bearings. Limit
        // an offset, narrow neighbour (such as a parenthesis) to
        // closer gaps than an upright stem.
        let space=Math.floor(body/(stem || thinner>=height/2 ? 4 : 5));
        if (aligned || script) space=Math.round(body/(narrow ? 3 : 4));
        if (aligned && Math.max(aw,cw)<height/2) space=Math.ceil(body/3);
        return gap<=Math.max(2,space);
    }
    const transpose=c=>({l:c.t,r:c.b,t:c.l,b:c.r});
    function line(vertical) {
        const glyphs=vertical?pieces.map(transpose):pieces;
        const run=[glyphs[0]],out={...glyphs[0]},used=new Uint8Array(glyphs.length);
        let ambiguous=false;
        for (let j=0;j<run.length;j++) {
            if (j>=64) return null;
            const a=run[j];
            for (let i=1;i<glyphs.length;i++) {
                const c=glyphs[i];
                if (used[i] || !adjacent(a,c)) continue;
                // On very small type, two full-width clusters separated
                // by the minimum gap may already be different words.
                const height=Math.max(a.b-a.t,c.b-c.t);
                if (height<10 && Math.min(a.r-a.l,c.r-c.l)>=height*.75 &&
                        Math.max(c.l-a.r,a.l-c.r)>=2) ambiguous=true;
                used[i]=1;
                run.push(c);
                out.t=Math.min(c.t,out.t);out.b=Math.max(c.b,out.b);
                out.l=Math.min(c.l,out.l);out.r=Math.max(c.r,out.r);
            }
        }
        const len=out.r-out.l,size=out.b-out.t;
        const tallest=Math.max(...run.map(c=>c.b-c.t));
        const body=run.filter(c=>c.b-c.t>=size/2).length;
        // A detached terminal dot or comma beside more type could be
        // part of a longer expression. Ask for corners rather than guess.
        if (run.some(a=>a.b-a.t<size*.35 && a.r-a.l<size*.35 &&
            (a.r===out.r || a.l===out.l) && glyphs.some(c=>
                c.b-c.t>=size/2 && c.b-c.t<=size*1.3 &&
                c.t<out.b && c.b>out.t &&
                ((a.r===out.r && c.l>out.r && c.l-out.r<=size/2) ||
                 (a.l===out.l && c.r<out.l && out.l-c.r<=size/2))))) ambiguous=true;
        const valid=!ambiguous && size<=1.85*tallest && (run.length<=4 || body>=2);
        return {valid,box:vertical?transpose(out):out,body,letters:run.length,len,size};
    }
    const row=line(false),column=line(true);
    if (!row || !column) return null;
    // Require a clear reading direction. A two-letter axis label is
    // allowed only when there is no competing horizontal text.
    const rotated=(column.body>=3 && column.len>=1.85*column.size) ||
        (column.body>=2 && row.letters===1 && column.len>column.size*1.2);
    if (!rotated && column.letters>1 && row.letters===1) return null;
    if (rotated && row.body>=2 && row.len>=1.5*row.size) return null;
    const selection=rotated?column:row;
    if (!selection.valid) return null;
    const {l,t,r,b}=selection.box;
    // A gap at the search window boundary may conceal another letter.
    const space=selection.size/2;
    if ((left>0 && l<space) || (top>0 && t<space) ||
            (left+w<width && w-r<space) || (top+h<height && h-b<space)) return null;
    if (Math.min(l,t,w-r,h-b)<2 || r-l>600) return null;
    // Require clean margins around the selection. At the ends of a
    // word, also check one letter gap: the next letter may have merged
    // into a diagram and been too large to join the text.
    const end=selection.body>=3?Math.max(2,Math.floor(selection.size/4)):2;
    const dx=rotated?2:end,dy=rotated?end:2;
    for (let v=Math.max(0,t-dy);v<Math.min(h,b+dy);v++) {
        for (let u=Math.max(0,l-dx);u<Math.min(w,r+dx);u++) {
            if (u>=l && u<r && v>=t && v<b) continue;
            const outside=u<l-2 || u>=r+2 || v<t-2 || v>=b+2;
            if (outside && (rotated ? u<l || u>=r : v<t || v>=b)) continue;
            const k=(v*w+u)*4;
            const ink=(255-Math.min(data[k],data[k+1],data[k+2]))*data[k+3];
            if (outside ? ink>=56*255 : ink>25*255) return null;
        }
    }
    return [left+l-2,top+t-2,r-l+4,b-t+4];
}

// A temporary selection never edits the canvas or enters Undo. Accepting
// an action creates a single mark that uses the normal history and preview.
export function detailPicker({node,button,board,stage,canvas,dialog,complete,leave}) {
    const {width,height}=canvas;
    const group=node('div',null,null);
    stage.insertBefore(group,board.parentElement);
    group.className='print-pick';
    group.hidden=true;
    const top=node('div',null,group);
    top.className='print-controls';
    const help=node('p',null,group);
    help.setAttribute('role','status');
    const proof=node('img',null,group);
    proof.className='print-sample';
    proof.alt='Selected print';
    proof.hidden=true;
    // Show the actual pixels inside the selection, including any fragments
    // under the handles. Never append or save a second, full-size image.
    function showSample() {
        proof.hidden=!box || !sourceOK(box);
        if (proof.hidden) {
            proof.removeAttribute('src');
            return;
        }
        const [x,y,w,h]=box;
        const scale=Math.min(3,560/w,128/h);
        const sample=document.createElement('canvas');
        sample.width=Math.max(1,Math.round(w*scale));
        sample.height=Math.max(1,Math.round(h*scale));
        const ctx=sample.getContext('2d');
        ctx.drawImage(canvas,x,y,w,h,0,0,sample.width,sample.height);
        proof.alt='Selected print, '+w+' by '+h+' pixels';
        // Reserve space before decoding, so a late image load cannot
        // push the selection and its handles under the dialog edge.
        proof.width=sample.width;
        proof.height=sample.height;
        proof.src=sample.toDataURL();
    }
    const commands=node('div',null,group);
    commands.className='studio-actions';
    const overlay=node('div',null,board);
    overlay.className='print-overlay';
    overlay.hidden=true;
    const frame=node('div',null,overlay);
    frame.className='print-frame';
    let cursor,first,box,gesture,manual,reviewing,reviewAction;
    const clampPoint=([x,y])=>[clamp(Math.round(x),0,width),clamp(Math.round(y),0,height)];
    function coords(event) {
        const r=canvas.getBoundingClientRect();
        return clampPoint([(event.clientX-r.left)*width/r.width,(event.clientY-r.top)*height/r.height]);
    }
    function rect([x,y],[u,v]) {
        return [Math.min(x,u),Math.min(y,v),Math.abs(u-x),Math.abs(v-y)];
    }
    function reset(byHand=false) {
        first=box=gesture=null;
        manual=byHand;
        const r=board.parentElement.getBoundingClientRect();
        cursor=coords({clientX:r.left+r.width/2,clientY:r.top+r.height/2});
        render();
        aim.focus({preventScroll:true});
        aim.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    const again=button('Start again',top,()=>reset());
    const corners=button('Choose corners',top,()=>reset(true));
    const titles=['Move','Copy','Replace text','Hide print','Use this selection'];
    const choices=titles.map((title,i)=>button(title,commands,()=>{
        if (!box || !sourceOK(box)) return;
        const [x,y,w,h]=box;
        const action=reviewing?reviewAction:actions[i];
        if ((action==='move' || action==='copy') &&
            !hasInk(canvas.getContext('2d').getImageData(x,y,w,h).data)) {
            help.textContent='No visible print. Adjust the corners or start again.';
            grips[0].focus();
            return;
        }
        const error=complete({tool:'detail',source:box.slice(),action,
            x:(x+w/2)/width,y:(y+h/2)/height,text:'',color:'black',size:2});
        if (error) help.textContent=error;
        else { close(); leave(true); }
    }));
    function close() {
        gesture=box=first=null;
        group.hidden=overlay.hidden=true;
        showSample();
    }
    const cancel=()=>{close();leave(false);};
    button('Cancel selection',top,cancel);
    dialog.addEventListener('keydown',e=>{
        if (group.hidden || e.key!=='Escape' || e.isComposing) return;
        e.preventDefault();
        cancel();
    });
    function spot([x,y]) {
        cursor=[x,y];
        if (manual) {
            if (first) box=rect(first,cursor);
            else first=cursor;
        } else {
            box=pickInk(canvas,Math.min(x,width-1),Math.min(y,height-1),width/canvas.getBoundingClientRect().width);
        }
        render();
        if (!box && !manual)
            help.textContent='No separate mark found. Drag a box around the detail or choose two corners.';
        if (box) focusActions();
    }
    const aim=button('',overlay,()=>spot(cursor));
    aim.className='print-aim';
    aim.setAttribute('aria-label','Select print here');
    const grips=['Top left','Bottom right'].map((name,i)=>{
        const grip=button('',overlay,()=>focusActions());
        grip.className='print-corner '+(i?'print-end':'print-start');
        grip.setAttribute('aria-label',name+' of selection');
        grip.onkeydown=e=>nudge(e,i);
        return grip;
    });
    function focusActions() {
        const choice=choices[reviewing?4:0];
        const next=choice.disabled?again:choice;
        next.focus({preventScroll:true});
        next.scrollIntoView({block:'nearest'});
        // On small screens the box may have moved down as the action row
        // appeared. Show it together with the choices when space permits.
        frame.scrollIntoView({block:'nearest',inline:'nearest'});
        // The sticky title can hide the command on a short phone.
        // If there isn't room for both, keep keyboard focus visible.
        const r=next.getBoundingClientRect();
        if (r.top<dialog.firstElementChild.getBoundingClientRect().bottom ||
            r.bottom>dialog.getBoundingClientRect().bottom) next.scrollIntoView({block:'center'});
    }
    function locate(control,x,y) {
        control.style.left=100*x/width+'%';
        control.style.top=100*y/height+'%';
        control.setAttribute('aria-description',x+' pixels across, '+y+' down. Use arrow keys or Shift and arrows. Press Enter to continue.');
    }
    function render() {
        again.hidden=!manual && !box;
        showSample();
        corners.hidden=!!box || manual;
        aim.hidden=!!box;
        for (const g of grips) g.hidden=!box;
        for (const [i,b] of choices.entries()) {
            b.hidden=!box || (i===4)!==reviewing;
            b.disabled=!box || !sourceOK(box) || !!gesture;
        }
        if (!box) {
            locate(aim,...cursor);
            help.textContent=manual?
                (first?'Choose the opposite corner.':'Choose the first corner.')+' Tap or use the arrows and Enter.':
                'Tap a word or symbol, drag a box or use the arrows and Enter.'+
                (board.parentElement.classList.contains('mark-zoom')?' Swipe to pan.':'');
        } else {
            help.textContent=sourceOK(box)?
                (reviewing?'Check the new print. Adjust the box or start again.':
                'Adjust the corners if needed. Moving, replacing or hiding leaves white paper behind.'):
                'Choose a smaller area of at least 2 by 2 pixels, up to 2 megapixels.';
        }
        outline();
    }
    function outline() {
        frame.hidden=!box && !first;
        if (!frame.hidden) {
            const [x,y,w,h]=box||rect(first,cursor);
            frame.style.left=100*x/width+'%';
            frame.style.top=100*y/height+'%';
            frame.style.width=100*w/width+'%';
            frame.style.height=100*h/height+'%';
            locate(grips[0],x,y);
            locate(grips[1],x+w,y+h);
        }
    }
    function adjust([u,v],i,from) {
        const [x,y,w,h]=from;
        return i?rect([x,y],[Math.max(x+1,u),Math.max(y+1,v)]):
            rect([Math.min(x+w-1,u),Math.min(y+h-1,v)],[x+w,y+h]);
    }
    function nudge(e,i) {
        const d={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];
        if (!d || gesture) return;
        e.preventDefault();
        const start=!box?cursor:i?[box[0]+box[2],box[1]+box[3]]:box;
        const p=clampPoint(d.map((v,k)=>start[k]+(e.shiftKey?10:1)*v));
        if (box) box=adjust(p,i,box);
        else cursor=p;
        render();
        e.currentTarget.scrollIntoView({block:'nearest',inline:'nearest'});
    }
    aim.onkeydown=e=>nudge(e,0);
    // Focusing the actions reflows this toolbar. Suppress the follow-up
    // mouse click at the old finger position, which may now be a command.
    overlay.addEventListener('touchend',e=>{
        if (e.cancelable) e.preventDefault();
    },{passive:false});
    overlay.onpointerdown=e=>{
        if (!e.isPrimary || e.button!==0 || gesture) return;
        e.preventDefault();
        const i=grips.indexOf(e.target);
        if (box && i<0) return;
        gesture={id:e.pointerId,i,origin:coords(e),x:e.clientX,y:e.clientY,box,drag:false};
        overlay.setPointerCapture(e.pointerId);
    };
    function track(e) {
        if (e.pointerId!==gesture?.id) return;
        const {i,x,y,origin,box:prior}=gesture;
        if (!gesture.drag && Math.hypot(e.clientX-x,e.clientY-y)<3) return;
        if (e.pointerType==='touch' && i<0 && board.parentElement.classList.contains('mark-zoom')) return;
        gesture.drag=true;
        const p=coords(e);
        if (i<0) box=rect(first||origin,p);
        else box=adjust(clampPoint(p.map((v,k)=>v-origin[k]+prior[k]+(i?prior[k+2]:0))),i,prior);
        // Never shift the canvas during a drag. Publish the new controls
        // and sample after the finger or mouse button has lifted.
        outline();
    }
    overlay.onpointermove=track;
    overlay.onpointerup=e=>{
        if (e.pointerId!==gesture?.id) return;
        track(e);
        const tapped=gesture.i<0 && !gesture.drag;
        gesture=null;
        if (tapped) spot(coords(e));
        else {
            render();
            focusActions();
        }
    };
    overlay.onpointercancel=overlay.onlostpointercapture=e=>{
        if (e.pointerId!==gesture?.id) return;
        box=gesture.box;
        gesture=null;
        render();
    };
    return {
        active:()=>!group.hidden,
        open(zoom,mark) {
            top.prepend(zoom);
            group.hidden=overlay.hidden=false;
            reviewing=!!mark;
            reviewAction=mark?.action;
            if (reviewing) {
                box=mark.source.slice();
                gesture=first=null;
                render();
                focusActions();
            } else reset();
        },
        zoomed() {
            render();
            const target=box?frame:aim;
            (box?grips[0]:aim).focus({preventScroll:true});
            target.scrollIntoView({block:'center',inline:'center'});
        }
    };
}
