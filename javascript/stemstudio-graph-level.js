// Estimate the two printed axes independently. A phone held at an angle
// can make the bottom and left edges depart from perpendicular by several
// degrees. No answers, labels or inferred data vertices enter this step.
function axis({width,height,gray},vertical) {
    const length=vertical?height:width,depth=vertical?width:height;
    const stride=Math.ceil(length/320),step=vertical?1:width;
    const start=vertical?1:Math.floor(depth*.42),end=vertical?Math.ceil(depth*.58):depth-1;
    const mid=length/2,samples=length/stride,positions=[],centers=[];
    // Each short cross-section of ink gets one vote, independent of its
    // thickness. Text and the data line should not outweigh a thin axis.
    for (let u=0;u<length;u+=stride) {
        const base=vertical?u*width:u;
        for (let v=start;v<end;) {
            if (gray[base+v*step]>154) { v++; continue; }
            const first=v;
            while (v<end && gray[base+v*step]<=154) v++;
            if (v-first>Math.max(6,depth*.017)) continue;
            positions.push(u-mid);
            centers.push((first+v-1)/2);
            if (positions.length>samples*16) return null;
        }
    }
    const count=positions.length;
    if (count<samples*.4) return null;
    // Vote for near-horizontal (or transposed, near-vertical) lines at
    // coarse resolution. Refine only the strongest candidate below.
    const votes=new Uint16Array(depth);
    const limit=Math.ceil(length*.10);
    let best=0,m,b;
    for (let i=-limit;i<=limit;i++) {
        const slope=i*1.6/length;
        votes.fill(0);
        for (let k=0;k<count;k++) {
            const j=Math.round(centers[k]-slope*positions[k]);
            if (j>0 && j<depth-1) votes[j]++;
        }
        for (let j=1;j<depth-1;j++) {
            const score=votes[j]+.65*(votes[j-1]+votes[j+1]);
            if (score>best) { best=score; m=slope; b=j; }
        }
    }
    if (best<samples*.30) return null;
    let lo,hi;
    for (const radius of [2,1.25,.95]) {
        let n=0,x=0,y=0,xx=0,xy=0,gap=0;
        lo=Infinity; hi=-Infinity;
        for (let k=0;k<count;k++) {
            const u=positions[k],v=centers[k];
            if (Math.abs(v-m*u-b)>radius) continue;
            lo=Math.min(lo,u);
            if (n) gap=Math.max(gap,u-hi);
            hi=u;
            n++; x+=u; y+=v; xx+=u*u; xy+=u*v;
        }
        const span=hi-lo;
        if (span<length*.40 || n*stride<span*.72 || gap>span*.11) return null;
        m=(n*xy-x*y)/(n*xx-x*x);
        b=(y-m*x)/n;
    }
    return {m,b:b-m*mid,lo:lo+mid,hi:hi+mid};
}

// Long perpendicular edges also occur on pages and tables. Look for
// repeated short ticks protruding beyond each candidate axis.
function tickEnd({width,height,gray},line,intersection,vertical) {
    const origin=Math.round(intersection),sign=vertical?-1:1,marks=[];
    const depth=vertical?width:height,step=vertical?1:width;
    let span=0;
    let start;
    // Follow the continuous stroke from the origin. The fitted line can
    // also cross text above the arrow, which must not extend the axis.
    for (let i=0;;i++) {
        const u=origin+sign*i,v=Math.round(line.b+line.m*u);
        if (u<0 || u>=(vertical?height:width) || v<3 || v>=depth-3) break;
        const base=vertical?u*width+v:v*width+u;
        if (Math.min(gray[base],gray[base-step],gray[base+step])<172) span=i;
        if (i>=4 && gray[base+sign*2*step]<180 && gray[base+sign*3*step]<180) {
            start??=i;
        } else if (start!=null) {
            // A point plotted exactly on an axis can cover a whole tick
            // with a dark dot. Its center must still fit the same pitch.
            if (i-start<=Math.max(10,(line.hi-line.lo)*.015)) marks.push((i+start-1)/2);
            start=null;
        }
        if (i-span>3) break;
    }
    if (marks.length<3 || marks.length>42 || span<.72*(line.hi-line.lo)) return null;
    // Perspective changes the pitch gradually. Check successive intervals
    // instead of fitting a shorter equally spaced prefix and losing ticks.
    const gaps=marks.map((v,i)=>v-(marks[i-1]??0)).sort((a,b)=>a-b);
    const pitch=gaps[Math.floor(gaps.length/2)];
    if (pitch<6) return null;
    let last=0;
    const positions=[];
    for (const mark of marks) {
        if (mark<=span+1 && Math.abs(mark-last-pitch)<=Math.max(2,pitch*.20)) {
            last=mark;
            positions.push(mark+sign*(origin-intersection));
        }
    }
    if (positions.length<3 || positions.length<marks.length-2 || last<span*.78 || span-last>pitch*.75) return null;
    return {end:origin+sign*last,positions};
}

// Parallel tick marks do not remain equally spaced in an oblique photo.
// Fit s = a*t / (1 + p*t) to their measured distances s along an axis.
// The origin is known and t ranges from 0 to 1. Two such fits determine
// the mapping of the worksheet plane, independently of the plotted data.
function pitchFit(positions) {
    const n=positions.length;
    if (n<6 || positions[n-1]/n<12) return;
    let xx=0,xy=0,yy=0,xz=0,yz=0;
    for (const [i,s] of positions.entries()) {
        const x=(i+1)/n,y=-s*x;
        xx+=x*x; xy+=x*y; yy+=y*y; xz+=x*s; yz+=y*s;
    }
    const det=xx*yy-xy*xy;
    if (!(det>0)) return;
    const a=(yy*xz-xy*yz)/det,p=(xx*yz-xy*xz)/det;
    if (!(a>0) || Math.abs(p)>.09) return;
    let sum=0;
    for (const [i,s] of positions.entries()) {
        const u=(i+1)/n;
        const miss=Math.abs(s-a*u/(1+p*u));
        if (miss>.85) return;
        sum+=miss*miss;
    }
    if (sum>n*.36**2) return;
    return {a,p,length:a/(1+p)};
}

function calibrate(image,x,y,left,bottom,h,v) {
    const X=pitchFit(h),Y=pitchFit(v);
    if (!X || !Y || Math.max(Math.abs(X.p)*X.length,Math.abs(Y.p)*Y.length)<3) return;
    // Basis vectors along the horizontal and upward vertical axes,
    // expressed in pixel centers in the unmodified photo.
    const {width:w,height:z}=image;
    const ax=X.a,ay=X.a*x.m,bx=-Y.a*y.m,by=-Y.a;
    const det=ax*by-ay*bx;
    const px=X.p,py=Y.p,ox=[],oy=[];
    for (const i of [0,w-1]) for (const j of [0,z-1]) {
        const u=((i-left)*by-(j-bottom)*bx)/det;
        const v=((j-bottom)*ax-(i-left)*ay)/det;
        const d=1-px*u-py*v;
        if (!(d>.72 && d<1.28)) return;
        ox.push(u/d*X.length);
        oy.push(v/d*Y.length);
    }
    const min=Math.min(...ox),max=Math.max(...oy);
    const span=Math.max(...ox)-min,rise=max-Math.min(...oy);
    const scale=Math.min(1,957/Math.max(span,rise));
    const width=Math.ceil(span*scale)+3,height=Math.ceil(rise*scale)+3;
    const x0=1-min*scale,y0=1+max*scale;
    const dx=X.length*scale,dy=Y.length*scale;
    const frame={left:Math.round(x0),right:Math.round(x0+dx),top:Math.round(y0-dy),bottom:Math.round(y0)};
    if (frame.left<0 || frame.right>=width || frame.top<0 || frame.bottom>=height ||
        frame.right-frame.left<50 || frame.bottom-frame.top<35) return;
    const projection={x0,y0,dx,dy,ax,ay,bx,by,px,py,left,bottom,w,z};
    const raster={width,height,projection,frame};
    raster.gray=new Uint8Array(width*height);
    projectPhoto(raster,image.gray,raster.gray,1);
    return raster;
}

// Sample the original once. Both the grayscale analysis raster and the
// teacher's full-color guide must use exactly the same location per pixel.
export function projectPhoto({width,height,projection},source,out,channels) {
    const {x0,y0,dx,dy,ax,ay,bx,by,px,py,left,bottom,w,z}=projection;
    out.fill(255);
    const stride=channels*w;
    for (let j=0,k=0;j<height;j++) {
        const v=(y0-j)/dy;
        for (let i=0;i<width;i++,k+=channels) {
            const u=(i-x0)/dx;
            const d=1+u*px+v*py;
            const x=left+(u*ax+v*bx)/d,y=bottom+(u*ay+v*by)/d;
            if (x<0 || y<0 || x>w-1 || y>z-1) continue;
            const a=Math.min(w-2,x|0),b=Math.min(z-2,y|0),s=x-a,t=y-b;
            const base=b*stride+a*channels;
            for (let c=0;c<channels;c++) {
                const m=base+c;
                out[k+c]=Math.round((1-t)*((1-s)*source[m]+s*source[m+channels])+
                    t*((1-s)*source[m+stride]+s*source[m+stride+channels]));
            }
        }
    }
}

function transform({width:w,height:h,gray:source},horizontal,vertical) {
    const a0=Math.cos(vertical),b0=Math.sin(horizontal),c0=-Math.sin(vertical),d0=Math.cos(horizontal);
    const spanX=w*a0+h*Math.abs(c0),spanY=h*d0+w*Math.abs(b0);
    const scale=Math.min(1,958/Math.max(spanX,spanY));
    const width=Math.min(960,Math.ceil(spanX*scale)+2),height=Math.min(960,Math.ceil(spanY*scale)+2);
    const a=a0*scale,b=b0*scale,c=c0*scale,d=d0*scale;
    const e=(width-a*w-c*h)/2,f=(height-b*w-d*h)/2;
    // The same forward matrix can be used by Canvas to display the
    // original in color. Inverse-map pixel centers for grayscale analysis.
    const det=a*d-b*c,gray=new Uint8Array(width*height);
    gray.fill(255);
    for (let y=0,k=0;y<height;y++) {
        let u=((.5-e)*d-(y+.5-f)*c)/det-.5;
        let v=((y+.5-f)*a-(.5-e)*b)/det-.5;
        for (let x=0;x<width;x++,k++,u+=d/det,v-=b/det) {
            if (u<0 || v<0 || u>w-1 || v>h-1) continue;
            const i=Math.min(w-2,u|0),j=Math.min(h-2,v|0),s=u-i,t=v-j,n=j*w+i;
            gray[k]=Math.round((1-t)*((1-s)*source[n]+s*source[n+1])+
                t*((1-s)*source[n+w]+s*source[n+w+1]));
        }
    }
    return {width,height,gray,matrix:[a,b,c,d,e,f]};
}

export function levelGraph(image) {
    const {width,height,gray}=image || {};
    if (![width,height].every(n=>Number.isInteger(n) && n>=80 && n<=960) ||
        !(gray instanceof Uint8Array) || gray.length!==width*height) return null;
    const x=axis(image,false);
    if (!x) return null;
    const y=axis(image,true);
    if (!y) return null;
    const left=(y.b+y.m*x.b)/(1-y.m*x.m),bottom=x.b+x.m*left;
    if (Math.abs(left-x.lo)>width*.075 || Math.abs(bottom-y.hi)>height*.075 ||
        (x.hi-left)*(bottom-y.lo)<width*height*.20) return null;
    const horizontal=-Math.atan(x.m),vertical=Math.atan(y.m);
    const mean=(horizontal+vertical)/2,angle=mean*180/Math.PI;
    const skew=(vertical-horizontal)*180/Math.PI;
    if (Math.max(Math.abs(horizontal),Math.abs(vertical))>Math.PI/20 ||
        Math.abs(skew)>4 || Math.max(Math.abs(angle),Math.abs(skew))<.35) return null;
    const ticksX=tickEnd(image,x,left,false),ticksY=tickEnd(image,y,bottom,true);
    if (!ticksX || !ticksY) return null;
    const mapped=calibrate(image,x,y,left,bottom,ticksX.positions,ticksY.positions);
    if (mapped) return {...mapped,angle,skew};
    const endX=ticksX.end,endY=ticksY.end;
    const straight=Math.abs(skew)<.08;
    const raster=transform(image,straight?mean:horizontal,straight?mean:vertical);
    const [a,b,c,d,e,f]=raster.matrix;
    // The scanner addresses pixel centers by integer index. Canvas counts
    // from the outer edges of the same pixels.
    const px=(u,v)=>Math.round(a*(u+.5)+c*(v+.5)+e-.5);
    const py=(u,v)=>Math.round(b*(u+.5)+d*(v+.5)+f-.5);
    const frame={left:px(left,bottom),bottom:py(left,bottom),
        right:px(endX,x.b+x.m*endX),top:py(y.b+y.m*endY,endY)};
    if (frame.left<0 || frame.right>=raster.width || frame.top<0 || frame.bottom>=raster.height ||
        frame.right-frame.left<50 || frame.bottom-frame.top<35) return null;
    return {...raster,angle,skew:straight?0:skew,frame};
}
