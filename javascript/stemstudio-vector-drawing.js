// The only editable representation is a small set of numeric path commands
// and plain text. The browser never parses source-page markup or loads fonts.
const invalid=message=>{ throw new Error(message); };
const between=(n,min,max)=>Number.isFinite(n) && n>=min && n<=max;
const coordinate=n=>between(n,-8192,8192);
// Only built-in generic faces. Never use font names or resources from a PDF.
const labelFonts=Object.freeze({
    bold:'bold 100px sans-serif',italic:'italic 100px sans-serif',
    boldItalic:'italic bold 100px sans-serif',serif:'100px serif',
    serifBold:'bold 100px serif',serifItalic:'italic 100px serif',
    serifBoldItalic:'italic bold 100px serif'
});
const dimensions=(w,h)=>Number.isInteger(w) && Number.isInteger(h) &&
    between(w,8,2000) && between(h,8,2000) && w*h<=4000000;

function record(value,required,optional=[]) {
    if (!value || typeof value!=='object' || ![Object.prototype,null].includes(Object.getPrototypeOf(value)) ||
        !required.every(key=>Object.hasOwn(value,key)) ||
        Reflect.ownKeys(value).some(key=>(!required.includes(key) && !optional.includes(key)) ||
            !Object.hasOwn(Object.getOwnPropertyDescriptor(value,key),'value'))) {
        invalid('The drawing contains missing or unsupported settings.');
    }
}

function list(value,max) {
    if (!Array.isArray(value) || value.length>max || Object.getPrototypeOf(value)!==Array.prototype ||
        Reflect.ownKeys(value).length!==value.length+1) return false;
    for (let i=0;i<value.length;i++) {
        const field=Object.getOwnPropertyDescriptor(value,i);
        if (!field || !Object.hasOwn(field,'value')) return false;
    }
    return true;
}

function color(value) {
    if (typeof value!=='string' || !/^#[0-9a-f]{6}$/i.test(value))
        invalid('Choose a six-digit colour for each line, fill or label.');
    return value.toLowerCase();
}

// A dense scatter plot can repeat one four-curve symbol thousands of
// times. The PDF rounds every control separately. Read its horizontal
// and vertical offsets independently so the original numbers survive.
function markerProfiles(table) {
    const fail=()=>invalid('Check the printed point shapes.');
    if (!list(table,64) || !table.length) fail();
    return table.map(axis=>{
        if (!list(axis,12) || axis.length!==12 || !axis.every(n=>between(n,-6,6))) fail();
        const e=Math.abs(axis[0])<=.025?3:0;
        if (Math.abs(axis[e])<1 || axis[e+6]!==-axis[e]) fail();
        for (const i of [e,e+6]) {
            if (Math.abs(axis[(i+3)%12])>.025) fail();
            for (const s of [-1,1]) {
                if (axis[(i+12+s)%12]!==axis[i] ||
                    !between(axis[(i+12+2*s)%12]/axis[i],.45,.65)) fail();
            }
        }
        if (axis.some((v,j)=>Math.abs(v-table[0][j])>.050001)) fail();
        return axis.slice();
    });
}

function readMarkers(path,clean,width,height,left) {
    const {stroke,cap,join,lineWidth,d,clip}=clean;
    if (!stroke || !between(lineWidth,.5,4) || cap!=='round' || join!=='round' ||
        clean.dash || clean.moveClip || clean.dx!=null || clean.dy!=null ||
        !['MCCCC','MCCCCZ','MCCCCZM'].includes(d.map(c=>c[0]).join('')))
        invalid('A point set needs a complete, round marker.');
    if (!list(path.marks,left) || !path.marks.length)
        invalid('Keep at least one point per set and at most 3600 points in a drawing.');
    const X=clean.markX=markerProfiles(path.markX),Y=clean.markY=markerProfiles(path.markY);
    const ex=Math.abs(X[0][0])<=.025?3:0,ey=Math.abs(Y[0][0])<=.025?3:0;
    if (ex===ey) invalid('Check the shape of the plotted points.');
    let k=0;
    for (const op of d) for (let i=1;i<op.length;i+=2,k++) {
        // The last curve returns to the move. Cairo may repeat the same
        // move once more after closing the outline.
        const j=k>=12?0:k;
        if (op[i]!==X[0][j] || op[i+1]!==Y[0][j])
            invalid('The template does not match the printed points.');
    }
    const [x0,y0,w,h]=clip??[0,0,width,height];
    clean.marks=path.marks.map(row=>{
        if (!list(row,6) || (row.length!==4 && row.length!==6))
            invalid('Check the point coordinates and colors.');
        const [x,y,ix,iy]=row;
        if (!between(x,0,width) || !between(y,0,height) ||
            !between(x,x0,x0+w+1e-6) || !between(y,y0,y0+h+1e-6))
            invalid('Keep each point inside the plot.');
        if (!Number.isInteger(ix) || !Number.isInteger(iy) || !between(ix,0,X.length-1) || !between(iy,0,Y.length-1) ||
            Math.abs(Math.abs(X[ix][ex])-Math.abs(Y[iy][ey]))>.020001)
            invalid('Check the size of each plotted point.');
        const out=[x,y,ix,iy];
        if (row.length===6) {
            if ((row[5]===null)!==(clean.fill===null)) invalid('Keep the original point fill type.');
            out.push(color(row[4]),row[5]===null?null:color(row[5]));
        }
        return out;
    });
    return clean.marks.length;
}

// Faint borders are useful on a table, but a faint shape alone is not
// evidence of a visible mark. Accept only a complete lattice. Each separate
// cell edge keeps its own colour, source-over alpha and painting order.
function printedTable(paths,width,height) {
    if (!paths.some(p=>p.tableRule)) return null;
    const need=ok=>{if (!ok) invalid('Keep the printed table grid intact or use the original image.');};
    const same=(a,b)=>Math.abs(a-b)<=.02;
    const across=[],down=[],paper=[];
    const ink=paths.find(p=>p.tableRule);
    for (const [order,p] of paths.entries()) {
        need(p.fill && !p.stroke && !p.lineWidth && !p.moveClip && !p.plotShade && !p.marks &&
            p.dx===undefined && p.dy===undefined && p.d.length===5 && p.d[4][0]==='Z');
        const corners=p.d.slice(0,4);
        const xs=corners.map(c=>c[1]),ys=corners.map(c=>c[2]);
        const l=Math.min(...xs),r=Math.max(...xs),t=Math.min(...ys),b=Math.max(...ys);
        const [x,y,w,h]=p.clip??[0,0,width,height];
        need(l>=Math.max(0,x)-1e-6 && t>=Math.max(0,y)-1e-6 &&
            r<=Math.min(width,x+w)+1e-6 && b<=Math.min(height,y+h)+1e-6);
        need(corners.every(([cmd,a,c],i)=>{
            const j=(i+1)%4,k=(i+2)%4;
            return cmd===(i?'L':'M') && (a===xs[j])!==(c===ys[j]) && a!==xs[k] && c!==ys[k];
        }));
        const rgb=p.fill.slice(1).match(/../g).map(c=>parseInt(c,16));
        const edge={l,r,t,b,order};
        if (!p.tableRule) {
            need(p.fillOpacity===undefined && Math.min(...rgb)>=220 && r-l>=16 && b-t>=16);
            paper.push(edge);
        } else {
            need(p.fill===ink.fill && p.fillOpacity===ink.fillOpacity &&
                Math.max(...rgb)===Math.min(...rgb) && rgb[0]<=48 &&
                between(Math.min(r-l,b-t),1.5,6) && Math.max(r-l,b-t)>=16);
            (r-l>b-t?across:down).push(edge);
        }
    }
    across.sort((a,b)=>a.t-b.t || a.l-b.l);
    const bands=[];
    for (const a of across) {
        if (!bands.length || !same(a.t,bands.at(-1).t)) {
            need(!bands.length || a.t>=bands.at(-1).b+16);
            bands.push({t:a.t,b:a.b,x:[a.l],order:a.order});
        }
        const band=bands.at(-1);
        need(same(band.b,a.b) && same(band.x.at(-1),a.l));
        band.x.push(a.r);
        band.order=Math.min(band.order,a.order);
    }
    const cells=[];
    let used=0,rows=0;
    for (let i=0;i<bands.length;++i) {
        const a=bands[i],b=bands[i+1];
        const row=down.filter(e=>same(e.t,a.t)||same(e.t,a.b)).sort((e,f)=>e.l-f.l);
        if (!row.length) {
            need(rows>=2);
            rows=0;
            continue;
        }
        need(b && a.x.length>=4 && a.x.length===b.x.length && a.x.length===row.length);
        ++rows;
        used+=row.length;
        for (const [j,e] of row.entries()) {
            const x=a.x[j];
            need(same(x,b.x[j]) && x>=e.l-.02 && x<=e.r+.02 && (same(e.b,b.t)||same(e.b,b.b)));
            if (j) {
                const prev=row[j-1];
                need(e.l-prev.r>=16 && cells.length<64);
                cells.push({l:prev.r,t:a.b,r:e.l,b:b.t,order:Math.min(a.order,b.order,prev.order,e.order)});
            }
        }
    }
    need(used===down.length && cells.length);
    // A pale header background must align with one cell and come first.
    for (const p of paper) {
        const c=cells.find(c=>Math.max(...['l','t','r','b'].map(k=>Math.abs(c[k]-p[k])))<=6.02);
        need(c && !c.paper && p.order<c.order);
        c.paper=paths[p.order].fill;
    }
    return {cells,across,down};
}

// Test every rule away from its joins. Neither a gap nor an erased segment
// should reappear when an instructor opens the drawing for corrections.
function visibleTable(grid,labels,ctx,original) {
    const luminance=color=>color.slice(1).match(/../g).reduce((sum,c,i)=>{
        const x=parseInt(c,16)/255;
        return sum+[.2126,.7152,.0722][i]*(x<=.04045?x/12.92:((x+.055)/1.055)**2.4);
    },0);
    for (const label of labels) {
        const {x,y,width:w,height:h}=label;
        const c=grid.cells.find(c=>x-w/2>c.l && x+w/2<c.r && y-h/2>c.t && y+h/2<c.b);
        if (!c) invalid('Keep each table label inside its own cell.');
        if ((luminance(c.paper??'#ffffff')+.05)/(luminance(label.color)+.05)<4.5)
            invalid('Choose a darker color so the table label is easy to read.');
        c.printed=true;
    }
    if (grid.cells.some(c=>!c.printed)) invalid('Keep a visible label in every printed cell.');
    const check=(edges,vertical)=>{
        for (const {l,t,r,b} of edges) {
            const start=Math.ceil(vertical?t:l)+6,end=Math.floor(vertical?b:r)-6;
            const center=Math.floor(vertical?(l+r)/2:(t+b)/2);
            const pos=vertical?[center,start,1,end-start]:[start,center,end-start,1];
            const shown=ctx.getImageData(...pos).data;
            const source=original?.getImageData(...pos).data;
            for (let i=0;i<shown.length;++i) {
                if ((i%4!==3 && !between(shown[i],160,238)) ||
                    (source && Math.abs(source[i]-shown[i])>10))
                    invalid('A table border is missing or too faint. Use the original image.');
            }
        }
    };
    check(grid.across,false);
    check(grid.down,true);
}

export function validateDrawing(value) {
    record(value,['version','width','height','paths','labels']);
    const {version,width,height}=value;
    if (version!==1) invalid('This version of the drawing is not supported.');
    if (!dimensions(width,height)) invalid('Each drawing dimension must be a whole number from 8 to 2000 pixels.');
    if (!list(value.paths,400) || !list(value.labels,64)) invalid('Use at most 400 paths and 64 labels.');
    let remaining=3000,dashBudget=120000,marksLeft=3600;
    const paths=value.paths.map(path=>{
        record(path,['d','fill','stroke','lineWidth','cap','join','rule'],
            ['clip','moveClip','plotShade','tableRule','dx','dy','dash','dashOffset','fillOpacity','strokeOpacity',
                'marks','markX','markY','miterLimit']);
        const {lineWidth,cap,join,rule}=path;
        const fill=path.fill===null ? null : color(path.fill);
        const stroke=path.stroke===null ? null : color(path.stroke);
        if (!fill && !stroke) invalid('Choose a fill or a line colour for every path.');
        if (!between(lineWidth,0,256) || (stroke && !lineWidth))
            invalid('Use a positive stroke width up to 256 pixels.');
        if (!['butt','round','square'].includes(cap) || !['miter','round','bevel'].includes(join) ||
            !['nonzero','evenodd'].includes(rule)) invalid('Check the line ends, joins and fill rule.');
        if (!list(path.d,remaining)) invalid('Use at most 3000 drawing commands in total.');
        remaining-=path.d.length;
        let segment=false;
        const d=path.d.map((cmd,i)=>{
            if (!list(cmd,7)) invalid('A path has an unsupported drawing command.');
            const [op,...numbers]=cmd;
            const size=op==='M' || op==='L' ? 2 : op==='C' ? 6 : op==='Z' ? 0 : -1;
            if ((!i && op!=='M') || numbers.length!==size || !numbers.every(coordinate))
                invalid('Start each path with a move and use only valid lines, curves and closes.');
            if (op==='L' || op==='C') segment=true;
            return [op,...numbers];
        });
        if (!segment) invalid('A path needs at least one line or curve.');
        const clean={d,fill,stroke,lineWidth,cap,join,rule};
        if (Object.hasOwn(path,'miterLimit')) {
            if (!stroke || join!=='miter' || !between(path.miterLimit,1,100))
                invalid('Use a corner limit from 1 to 100 on a mitered line.');
            clean.miterLimit=path.miterLimit;
        }
        if (Object.hasOwn(path,'tableRule')) {
            if (path.tableRule!==true || !between(path.fillOpacity,.12,.2) || path.fillOpacity>=.2)
                invalid('Keep the printed grid at its original opacity.');
            clean.tableRule=true;
        }
        if (Object.hasOwn(path,'plotShade')) {
            if (path.plotShade!==true || fill!=='#000000' || stroke || lineWidth ||
                !list(path.clip,4) || path.clip.length!==4 || !path.clip.every(coordinate) ||
                !between(path.fillOpacity,.03,.12) || path.moveClip || path.dx || path.dy)
                invalid('Keep the light plot shading inside its original rectangle.');
            const [x,y,w,h]=path.clip,r=x+w,b=y+h;
            const box=[['M',x,y],['L',r,y],['L',r,b],['L',x,b],['Z']];
            if (w<48 || h<48 || x<0 || y<0 || r>width+1e-6 || b>height+1e-6 ||
                d.length!==5 || box.some(([op,u,v],i)=>op!==d[i][0] ||
                    (op!=='Z' && (Math.abs(d[i][1]-u)>1e-6 || Math.abs(d[i][2]-v)>1e-6))))
                invalid('Keep the light plot shading aligned with the plot.');
            clean.plotShade=true;
        }
        for (const paint of ['fill','stroke']) {
            const key=paint+'Opacity';
            if (!Object.hasOwn(path,key)) continue;
            if (!clean[paint] || (!clean.plotShade && !clean.tableRule && !between(path[key],.2,1)))
                invalid('Use 20–100% opacity only for an existing '+paint+'.');
            clean[key]=path[key];
        }
        if (Object.hasOwn(path,'dash') || Object.hasOwn(path,'dashOffset')) {
            const {dash,dashOffset}=path;
            if (!stroke || !list(dash,16) || !dash.length || !between(dashOffset,-8192,8192) ||
                dash.some((v,i)=>!between(v,.5,8192) && !(v===0 && cap==='round' && !(dash.length%2) && !(i%2))))
                invalid('Check the dashed line lengths and starting offset.');
            // Recheck the PDF reader's interval budget after edits and on
            // reopen. The length of a cubic is at most its control polygon.
            let x,y,x0,y0,length=0;
            for (let op of d) {
                if (op[0]==='M') {
                    x=x0=op[1];
                    y=y0=op[2];
                    continue;
                }
                if (op[0]==='Z') op=['L',x0,y0];
                for (let i=1;i<op.length;i+=2) {
                    length+=Math.abs(x-op[i])+Math.abs(y-op[i+1]);
                    x=op[i];
                    y=op[i+1];
                }
            }
            dashBudget-=dash.length*d.length+Math.ceil(length*dash.length/dash.reduce((a,b)=>a+b));
            if (dashBudget<0) invalid('Too many dashes. Choose a smaller part of the drawing.');
            clean.dash=dash.slice();
            clean.dashOffset=dashOffset;
        }
        if (Object.hasOwn(path,'clip')) {
            const box=path.clip;
            if (!list(box,4) || box.length!==4 || !box.every(coordinate) || box[2]<=0 || box[3]<=0)
                invalid('Check the position and size of the clipping rectangle.');
            clean.clip=[...box];
        }
        if (Object.hasOwn(path,'moveClip')) {
            if (!clean.clip || path.moveClip!==true) invalid('A cropped shape needs its own clipping rectangle.');
            clean.moveClip=true;
        }
        for (const key of ['dx','dy']) {
            if (!Object.hasOwn(path,key)) continue;
            if (!between(path[key],-2000,2000)) invalid('Move a path by at most 2000 pixels in each direction.');
            clean[key]=path[key];
        }
        if (['marks','markX','markY'].some(k=>Object.hasOwn(path,k)))
            marksLeft-=readMarkers(path,clean,width,height,marksLeft);
        return clean;
    });
    if (paths.length && paths.every(p=>p.plotShade))
        invalid('Keep a line or shape with the plot shading.');
    printedTable(paths,width,height);
    const labels=value.labels.map((label,index)=>{
        record(label,['text','x','y','width','height','color'],['rotation','mathAxis','arrowAxis','face','whiteOutline']);
        const {text,x,y,width:w,height:h}=label;
        if (typeof text!=='string' || text.length>64 || [...text].length>32 ||
            !/[^\s\p{M}\u2800\u3164\uffa0\u115f\u1160]/u.test(text) ||
            /[<>\p{Cc}\p{Cf}\p{Cs}\p{Zl}\p{Zp}]/u.test(text) ||
            /(?:%pdf-|\/\/|www\.|\b(?:data|javascript|vbscript|blob|file|https?|mailto|ftp|tel)\s*:|url\s*\(|@import|\b(?:style|on\w+)\s*=|&#?\w+;)/i.test(text))
            invalid('Label '+(index+1)+' needs 1 to 32 visible characters without links or markup.');
        if (!between(x,0,width) || !between(y,0,height) || !between(w,0,4000) || !between(h,0,4000) || !w || !h)
            invalid('Keep each label centre on the drawing and use a positive label size.');
        const clean={text,x,y,width:w,height:h,color:color(label.color)};
        if (Object.hasOwn(label,'whiteOutline')) {
            if (label.whiteOutline!==true) invalid('Use a white outline or turn it off.');
            clean.whiteOutline=true;
        }
        if (Object.hasOwn(label,'face')) {
            if (typeof label.face!=='string' || !Object.hasOwn(labelFonts,label.face))
                invalid('Choose a built-in label style.');
            clean.face=label.face;
        }
        if (Object.hasOwn(label,'mathAxis')) {
            if (!Number.isInteger(label.mathAxis) || !between(label.mathAxis,250,750))
                invalid('The printed operator position is out of range.');
            clean.mathAxis=label.mathAxis;
        }
        if (Object.hasOwn(label,'arrowAxis')) {
            if (Object.hasOwn(label,'mathAxis') || !Number.isInteger(label.arrowAxis) ||
                !between(label.arrowAxis,250,750) || !/^[→←↔]$/u.test(text))
                invalid('Check the printed arrow and its position.');
            clean.arrowAxis=label.arrowAxis;
        }
        if (Object.hasOwn(label,'rotation')) {
            if (![90,-90].includes(label.rotation)) invalid('Choose horizontal text or a vertical reading direction.');
            clean.rotation=label.rotation;
        }
        return clean;
    });
    return {version,width,height,paths,labels};
}

function geometry(path,point=null) {
    const shape=new Path2D();
    if (point) {
        const [x,y,ix,iy]=point,X=path.markX[ix],Y=path.markY[iy];
        shape.moveTo(x+X[0],y+Y[0]);
        for (let j=1;j<=10;j+=3) {
            const end=(j+2)%12;
            shape.bezierCurveTo(x+X[j],y+Y[j],x+X[j+1],y+Y[j+1],x+X[end],y+Y[end]);
        }
        if (path.d.length>5) shape.closePath();
        if (path.d.length>6) shape.moveTo(x+X[0],y+Y[0]);
        return shape;
    }
    for (const [op,x,y,u,v,a,b] of path.d) {
        if (op==='M') shape.moveTo(x,y);
        else if (op==='L') shape.lineTo(x,y);
        else if (op==='C') shape.bezierCurveTo(x,y,u,v,a,b);
        else shape.closePath();
    }
    return shape;
}

function strokePattern(ctx,path) {
    // Restoring the default matters when testing several paths on one
    // context. A blunted corner must not make the next tip unselectable.
    ctx.miterLimit=path.miterLimit??10;
    ctx.setLineDash(path.dash??[]);
    ctx.lineDashOffset=path.dashOffset??0;
}

function paint(ctx,path,highlight=false,mark=0) {
    ctx.save();
    // For a cropped fragment only the visible geometry is available. Keep
    // its cut ends outside the moving window. Existing masks stay fixed.
    if (path.moveClip) ctx.translate(path.dx??0,path.dy??0);
    if (path.clip) {
        ctx.beginPath();
        ctx.rect(...path.clip);
        ctx.clip();
    }
    if (!path.moveClip) ctx.translate(path.dx??0,path.dy??0);
    ctx.lineCap=path.cap;
    ctx.lineJoin=path.join;
    strokePattern(ctx,path);
    if (highlight) {
        ctx.strokeStyle='#006bdd';
        ctx.lineWidth=(path.stroke ? path.lineWidth : 0)+3;
        if (!path.marks || path.marks[mark]) ctx.stroke(geometry(path,path.marks?.[mark]));
    } else {
        // Keep the fill and stroke of every point together. Overlapping
        // translucent points convey density, including identical positions.
        for (const point of path.marks??[null]) {
            const shape=geometry(path,point);
            if (path.fill) {
                ctx.globalAlpha=path.fillOpacity??1;
                ctx.fillStyle=point?.[5]??path.fill;
                ctx.fill(shape,path.rule);
            }
            if (path.stroke) {
                ctx.globalAlpha=path.strokeOpacity??1;
                ctx.lineWidth=path.lineWidth;
                ctx.strokeStyle=point?.[4]??path.stroke;
                ctx.stroke(shape);
            }
        }
    }
    ctx.restore();
}

const operatorCenters=new Map();
function operatorCenter(ctx,text,metrics) {
    const {actualBoundingBoxAscent:a,actualBoundingBoxDescent:d}=metrics;
    if (Number.isFinite(a-d) && d!==0 && a+d>0) return (a-d)/2;
    // WebKit can report zero for ink ending above the baseline. Measure
    // the supported symbols once each, on a clean canvas with no PDF.
    const key=ctx.font+' '+text;
    if (!operatorCenters.has(key)) {
        const probe=ctx.canvas.ownerDocument?.createElement('canvas') ?? new OffscreenCanvas(160,160);
        probe.width=probe.height=160;
        const paint=probe.getContext('2d');
        paint.font=ctx.font;
        paint.textAlign='center';
        paint.textBaseline='alphabetic';
        paint.fillText(text,80,115);
        const rgba=paint.getImageData(0,0,160,160).data;
        let first=160,last=-1;
        for (let i=3;i<rgba.length;i+=4) {
            if (rgba[i]<16) continue;
            last=Math.floor(i/640);
            first=Math.min(first,last);
        }
        if (last<first) invalid('The printed operator could not be drawn. Keep the original image.');
        operatorCenters.set(key,115-(first+last+1)/2);
    }
    return operatorCenters.get(key);
}

function wordLayout(ctx,label) {
    ctx.font=labelFonts[label.face]??'100px sans-serif';
    ctx.textAlign='center';
    // "middle" differs by about 11% of the em across browser engines.
    // Anchor the alphabetic baseline to the PDF word box instead. For
    // Helvetica its ascent/descent are 718/207 units, or .276 below centre.
    ctx.textBaseline='alphabetic';
    const metrics=ctx.measureText(label.text);
    // Stored dimensions always describe the on-page rectangle, including
    // when the long side runs vertically. Rotate the fitted word as a unit.
    const span=label.rotation ? label.height : label.width;
    const size=label.rotation ? label.width : label.height;
    let baseline=27;
    // Position the visible symbol on its source axis even when the PDF used
    // a different math font. Keep signed numbers and edited words on the
    // usual baseline. Older drawings have no axis and paint as before.
    if (label.arrowAxis!==undefined && /^[→←↔]$/u.test(label.text)) {
        baseline=label.arrowAxis/10-50+operatorCenter(ctx,label.text,metrics);
    } else if (label.mathAxis!==undefined && /^[−+=×÷]$/u.test(label.text)) {
        baseline=label.mathAxis/10-50+operatorCenter(ctx,label.text,metrics);
    }
    return {metrics,baseline,sx:span/Math.max(1,metrics.width),sy:size/100};
}

function paintLabel(ctx,label,underlayOnly=false) {
    ctx.save();
    const {sx,sy,baseline}=wordLayout(ctx,label);
    ctx.translate(label.x,label.y);
    if (label.rotation) ctx.rotate(label.rotation*Math.PI/180);
    ctx.scale(sx,sy);
    if (label.whiteOutline) {
        // The outline belongs to the word. It moves, rotates and changes
        // text with the foreground instead of leaving a second label.
        ctx.lineJoin='round';
        ctx.lineWidth=12;
        ctx.strokeStyle='#ffffff';
        ctx.strokeText(label.text,0,baseline);
    }
    ctx.fillStyle=underlayOnly?'#ffffff':label.color;
    ctx.fillText(label.text,0,baseline);
    ctx.restore();
}

export function drawVector(canvas,drawing,selected=null) {
    const {width,height,paths,labels}=validateDrawing(drawing);
    // Resizing clears any previous selection, transform or clipping region.
    canvas.width=width;
    canvas.height=height;
    const ctx=canvas.getContext('2d');
    if (!ctx) invalid('The drawing preview is unavailable in this browser.');
    // A fresh WebKit canvas can report 10 but rasterize with 4 until
    // the value changes. Synchronize it before painting the first path.
    ctx.miterLimit=1;
    ctx.miterLimit=10;
    ctx.fillStyle='#fff';
    ctx.fillRect(0,0,width,height);
    for (const path of paths) paint(ctx,path);
    for (const label of labels) paintLabel(ctx,label);
    const i=selected?.index;
    if (!Number.isInteger(i) || i<0) return;
    if (selected.kind==='path' && paths[i]) paint(ctx,paths[i],true,selected.mark);
    if (selected.kind==='label' && labels[i]) {
        const {x,y,width:w,height:h}=labels[i];
        ctx.save();
        ctx.strokeStyle='#006bdd';
        ctx.lineWidth=2;
        ctx.strokeRect(x-w/2-1,y-h/2-1,w+2,h+2);
        ctx.restore();
    }
}

// A filled region can make a missing word almost invisible in an overall
// coverage score. Test the actual contribution of each word to the final
// raster, including other labels overlapping it. Never mark the export.
export function assertVisibleLabels(cleanCanvas,drawing,originalCanvas=null) {
    const {width,height,labels,paths,version}=validateDrawing(drawing);
    const grid=printedTable(paths,width,height);
    if (!labels.length && !grid) return;
    if (cleanCanvas.width!==width || cleanCanvas.height!==height ||
        (originalCanvas && (originalCanvas.width!==width || originalCanvas.height!==height)))
        invalid('The label preview does not match the drawing size.');
    const original=originalCanvas?.getContext('2d');
    const layer=cleanCanvas.ownerDocument?.createElement('canvas') ?? new OffscreenCanvas(width,height);
    drawVector(layer,{width,height,version,paths,labels:[]});
    const ctx=layer.getContext('2d'),clean=cleanCanvas.getContext('2d');
    if (grid) visibleTable(grid,labels,clean,original);
    const boxes=labels.map(label=>{
        const {metrics:m,baseline,sx,sy}=wordLayout(ctx,label);
        const {x,y,width:w,height:h}=label;
        let left=(m.actualBoundingBoxLeft||0)*sx,right=(m.actualBoundingBoxRight||0)*sx;
        let top=((m.actualBoundingBoxAscent||0)-baseline)*sy,bottom=((m.actualBoundingBoxDescent||0)+baseline)*sy;
        if (label.whiteOutline) {
            left+=6*sx; right+=6*sx;
            top+=6*sy; bottom+=6*sy;
        }
        if (label.rotation===90) [left,top,right,bottom]=[bottom,left,top,right];
        if (label.rotation===-90) [left,top,right,bottom]=[top,right,bottom,left];
        return {
            l:Math.max(0,Math.floor(x-Math.max(w/2,left))-1),
            t:Math.max(0,Math.floor(y-Math.max(h/2,top))-1),
            r:Math.min(width,Math.ceil(x+Math.max(w/2,right))+1),
            b:Math.min(height,Math.ceil(y+Math.max(h/2,bottom))+1)
        };
    });
    // One reusable background layer and at most one full-size pixel backup.
    // Limit the sum of inspected and repainted areas, even with 64 mutually
    // overlapping page-sized words. Read narrow strips to bound peak memory.
    let backup,budget=16000000;
    for (const [i,box] of boxes.entries()) {
        const {l,t,r,b}=box,w=r-l,h=b-t;
        const name='Label '+(i+1);
        const others=[];
        budget-=w*h;
        for (const [j,other] of boxes.entries()) {
            if (j===i) {
                // Test the contribution of the actual lettering. A visible
                // white backing alone cannot make an answer legible.
                if (labels[i].whiteOutline) others.push(labels[i]);
                continue;
            }
            const dx=Math.min(r,other.r)-Math.max(l,other.l);
            const dy=Math.min(b,other.b)-Math.max(t,other.t);
            if (dx<=0 || dy<=0) continue;
            if (j>i && ['text','x','y','width','height','rotation'].every(key=>labels[i][key]===labels[j][key]))
                invalid(name+' is covered by the same text. Move the labels apart.');
            others.push(labels[j]);
            budget-=dx*dy;
        }
        if (budget<0) invalid(name+' is too large or overlaps too many labels. Reduce its size or move the labels apart.');
        if (others.length) {
            backup??=ctx.getImageData(0,0,width,height);
            ctx.save();
            ctx.beginPath();
            ctx.rect(l,t,w,h);
            ctx.clip();
            for (const label of others) paintLabel(ctx,label,label===labels[i]);
            ctx.restore();
        }
        let visible=false,printed=0,expected=0;
        const stride=Math.floor(65536/w);
        for (let y=t;y<b && (!visible || original);y+=stride) {
            const rows=Math.min(stride,b-y);
            const without=ctx.getImageData(l,y,w,rows).data;
            const withWord=clean.getImageData(l,y,w,rows).data;
            // A single clear pixel can be a small dot or a minus sign.
            visible||=without.some((v,j)=>Math.abs(v-withWord[j])>=8);
            // A small letter accounts for very little of a dense graph's
            // total ink. On first open, also require local support for its
            // strokes in the saved crop. Allow font and hinting differences.
            if (!original) continue;
            const scan=original.getImageData(l-2,y-2,w+4,rows+4).data;
            for (let j=0;j<without.length;j+=4) {
                let channel=j;
                for (let k=j+1;k<j+3;k++)
                    if (Math.abs(withWord[k]-without[k])>Math.abs(withWord[channel]-without[channel])) channel=k;
                const change=withWord[channel]-without[channel];
                if (Math.abs(change)<24) continue;
                expected++;
                const pixel=j/4;
                const offset=4*(Math.floor(pixel/w)*(w+4)+pixel%w)+(channel-j);
                const direction=Math.sign(change);
                rowsOfInk: for (let dy=0;dy<5;dy++) {
                    for (let dx=0;dx<5;dx++) {
                        const k=offset+4*(dy*(w+4)+dx);
                        if (scan[k-channel+j+3] && (scan[k]-without[channel])*direction>=Math.abs(change)*.4) {
                            printed++;
                            break rowsOfInk;
                        }
                    }
                }
            }
        }
        if (!visible) invalid(name+' is not visible. Move it, enlarge it or choose a contrasting colour.');
        if (original && (!expected || printed<expected*.4))
            invalid(name+' does not match the printed position. Try selecting the diagram again or use the image crop.');
        if (others.length) ctx.putImageData(backup,0,0,l,t,w,h);
    }
}

export function hitVector(canvas,drawing,x,y) {
    const {width,height,paths,labels}=validateDrawing(drawing);
    if (!between(x,0,width) || !between(y,0,height)) return null;
    // Pick in reverse painting order, with a small allowance for fine lines.
    for (let i=labels.length-1;i>=0;i--) {
        const label=labels[i];
        if (Math.abs(x-label.x)<=label.width/2 && Math.abs(y-label.y)<=label.height/2)
            return {kind:'label',index:i};
    }
    const grid=printedTable(paths,width,height);
    if (grid) {
        // On a phone, a numeral may be only a few pixels wide. Extend its
        // target to the cell interior only when it is the sole label there.
        const c=grid.cells.find(c=>x>c.l && x<c.r && y>c.t && y<c.b);
        if (!c) return null;
        let match=null;
        for (const [i,label] of labels.entries()) {
            if (!(label.x>c.l && label.x<c.r && label.y>c.t && label.y<c.b)) continue;
            if (match) return null;
            match={kind:'label',index:i};
        }
        return match;
    }
    const ctx=canvas.getContext('2d');
    if (!ctx) return null;
    ctx.save();
    try {
        ctx.resetTransform();
        let near=null;
        for (let i=paths.length-1;i>=0;i--) {
            const path=paths[i];
            // The wash is painted on top of the data. Pick the actual
            // mark underneath and keep shading available from the list.
            if (path.plotShade) continue;
            const a=x-(path.dx??0),b=y-(path.dy??0);
            if (path.clip) {
                const [left,top,w,h]=path.clip;
                const cx=path.moveClip?a:x,cy=path.moveClip?b:y;
                if (cx<left || cy<top || cx>left+w || cy>top+h) continue;
            }
            ctx.lineCap=path.cap;
            ctx.lineJoin=path.join;
            if (path.marks) {
                strokePattern(ctx,path);
                let best=Infinity,closest=null;
                for (let j=path.marks.length-1;j>=0;j--) {
                    const point=path.marks[j];
                    // Outer radius <=6, half stroke <=2, tap allowance 3.
                    const dist=Math.hypot(a-point[0],b-point[1]);
                    if (dist>12) continue;
                    const shape=geometry(path,point),here={kind:'path',index:i,mark:j};
                    ctx.lineWidth=path.lineWidth;
                    if (ctx.isPointInStroke(shape,a,b) || path.fill && ctx.isPointInPath(shape,a,b,path.rule))
                        return here;
                    ctx.lineWidth=path.lineWidth+6;
                    if (dist<best && ctx.isPointInStroke(shape,a,b)) {
                        closest=here;
                        best=dist;
                    }
                }
                near??=closest;
                continue;
            }
            const shape=geometry(path);
            // A near miss on a later line must not steal a direct hit on
            // its neighbour. A background fill still yields to a leader.
            const here={kind:'path',index:i};
            if (path.stroke) {
                strokePattern(ctx,path);
                ctx.lineWidth=path.lineWidth;
                if (ctx.isPointInStroke(shape,a,b)) return here;
            }
            if (path.fill && ctx.isPointInPath(shape,a,b,path.rule)) return near || here;
            if (!path.stroke || near) continue;
            ctx.lineWidth=path.lineWidth+6;
            if (ctx.isPointInStroke(shape,a,b)) near=here;
            // A wider butt stroke still stops exactly at its endpoints.
            // Give a tap there the same three-pixel tolerance in every direction.
            if (!near && path.cap==='butt') {
                ctx.lineCap='round';
                ctx.lineWidth=6;
                if (ctx.isPointInStroke(shape,a,b)) near=here;
            }
        }
        return near;
    } finally {
        ctx.restore();
    }
}

// Thin pale graph rules can straddle a pixel boundary. Only consider
// antialiasing at projected positions of repeated, long, orthogonal rules.
function fineGrid(paths,width,height) {
    if (!paths) return null;
    const rows=new Set(),columns=new Set();
    for (const {d,stroke,lineWidth,strokeOpacity,fill,dash,clip,dx,dy} of paths) {
        if (!stroke || fill || dash || clip || strokeOpacity!=null || lineWidth>1 ||
            d.length!==2 || d[0][0]!=='M' || d[1][0]!=='L') continue;
        const channels=[1,3,5].map(i=>parseInt(stroke.slice(i,i+2),16));
        const low=Math.min(...channels);
        if (low<144 || low>223 || Math.max(...channels)-low>24) continue;
        const [[,x,y],[,x2,y2]]=d;
        if (x===x2 && Math.abs(y-y2)>=height*.5 && x>1 && x<width-1) columns.add(Math.round(x+(dx??0)));
        if (y===y2 && Math.abs(x-x2)>=width*.5 && y>1 && y<height-1) rows.add(Math.round(y+(dy??0)));
    }
    return rows.size>=4 && columns.size>=4 ? {rows,columns} : null;
}

// Two individually faint pixels must carry at least one normal pixel's ink
// between them, with white space across the stroke and ink along it. Count
// both pixels in the source and drawing independently, including unmatched
// rules. Dark labels and points need separate, darker evidence below.
function splitRules(grid,tones,ink,bit,stride,width,height) {
    let added=0;
    function trace(i,step,across,n,expected) {
        let run=0;
        for (let k=0;k<n;k++,i+=step) {
            const a=tones[i],b=tones[i+across];
            if (a<8 || a>=32 || b<8 || b>=32 || a+b<32 ||
                tones[i-across]>3 || tones[i+2*across]>3) {
                run=0;
                continue;
            }
            if (++run<3) continue;
            // A long split rule with no counterpart in the geometry can
            // only count against the match, never support another mark.
            if (!expected) {
                if (run>=16) added+=2;
                continue;
            }
            const j=i-step;
            if (!(ink[j]&bit)) { ink[j]|=bit; ++added; }
            if (!(ink[j+across]&bit)) { ink[j+across]|=bit; ++added; }
        }
    }
    for (let x=1;x<width;x++) trace(2*stride+x+1,stride,1,height,grid.columns.has(x));
    for (let y=1;y<height;y++) trace((y+1)*stride+2,1,stride,width,grid.rows.has(y));
    return added;
}

// A coverage check, not a correctness check. Count ink visible against white
// in each direction, allowing a two-pixel shift for antialiasing and fonts.
export function compareVector(originalCanvas,drawnCanvas,paths=null) {
    const zero={recall:0,precision:0};
    const {width,height}=originalCanvas;
    if (!dimensions(width,height) || drawnCanvas.width!==width || drawnCanvas.height!==height) return zero;
    // The zero border prevents a mark wrapping around to the opposite edge.
    const stride=width+4;
    const ink=new Uint8Array(stride*(height+4));
    const grid=fineGrid(paths,width,height);
    const tones=grid ? new Uint8Array(ink.length) : null;
    // Bit pairs are original/drawn coverage at contrast levels 32, 64,
    // 96 and 150. The extra levels apply only to projected fine grids.
    function mark(canvas,bit) {
        const data=canvas.getContext('2d').getImageData(0,0,width,height).data;
        let count=0,i=0;
        for (let y=2;y<height+2;y++) {
            let j=y*stride+2;
            for (let x=0;x<width;x++,i+=4,j++) {
                const level=(255-Math.min(data[i],data[i+1],data[i+2]))*data[i+3];
                if (grid) {
                    const shade=level/255;
                    const neutral=Math.max(data[i],data[i+1],data[i+2])+shade<=267;
                    tones[j]=data[i+3]===255 && neutral ? shade : 255;
                    if (level>=64*255) ink[j]|=bit<<2;
                    if (level>=96*255) ink[j]|=bit<<4;
                    if (level>=150*255) ink[j]|=bit<<6;
                }
                if (level>=32*255) {
                    ink[j]|=bit;
                    count++;
                }
            }
        }
        return count+(grid?splitRules(grid,tones,ink,bit,stride,width,height):0);
    }
    let original,drawn;
    try {
        original=mark(originalCanvas,1);
        drawn=mark(drawnCanvas,2);
    } catch {
        return zero; // A blocked or unreadable canvas cannot establish a match.
    }
    if (!original || !drawn) return zero;
    const rows=new Uint8Array(ink.length);
    for (let i=2;i<ink.length-2;i++) rows[i]=ink[i-2]|ink[i-1]|ink[i]|ink[i+1]|ink[i+2];
    let matchedOriginal=0,matchedDrawn=0;
    for (let i=2*stride;i<ink.length-2*stride;i++) {
        if (!ink[i]) continue;
        const nearby=rows[i-2*stride]|rows[i-stride]|rows[i]|rows[i+stride]|rows[i+2*stride];
        if ((ink[i]&1) && (nearby&2) && (!(ink[i]&16) || (nearby&8))) matchedOriginal++;
        if ((ink[i]&2) && (nearby&1) && (!(ink[i]&32) || (nearby&4))) matchedDrawn++;
        if (!grid) continue;
        // A missing dot or numeral can be well under 1% of a dense plot.
        // Allow isolated font-edge differences but never a cluster of
        // three uncovered dark pixels in a small region in either direction.
        const loss=((ink[i]&64) && !(nearby&32) ? 1:0) | ((ink[i]&128) && !(nearby&16) ? 2:0);
        ink[i]=loss;
        if (loss) {
            let count=1;
            // The processed portion of ink now holds preceding losses.
            // This search is wider than the two-pixel border. Keep it
            // on the same row even when a label touches a page edge.
            const x=i%stride-2,y=Math.floor(i/stride)-2;
            for (let dy=0;dy<=Math.min(4,y);dy++) {
                for (let dx=-Math.min(4,x);dx<=(dy?Math.min(4,width-1-x):-1);dx++) {
                    if ((ink[i-dy*stride+dx]&loss) && ++count>=3) return zero;
                }
            }
        }
    }
    const score={recall:matchedOriginal/original,precision:matchedDrawn/drawn};
    // Even one missing rule may cost less than 10% of a dense grid.
    if (grid) score.minimum=.995;
    return score;
}
