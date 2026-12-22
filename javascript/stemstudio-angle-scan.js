// Look only for orientation. Never infer perpendicularity, collinearity,
// labels, congruence or a solution from the apparent size of an angle.
const rad=Math.PI/180;
const wrap=a=>(a+360)%360;

// Consume eight-connected ink in place. The second pass reuses these
// buffers to test the ink left over after accounting for the rays.
function components(width,mask,queue,visit) {
    const height=mask.length/width;
    const neighbors=[-width-1,-width,-width+1,-1,1,width-1,width,width+1];
    for (let i=0;i<mask.length;i++) {
        if (!mask[i]) continue;
        let left=width,right=0,top=height,bottom=0,end=1;
        queue[0]=i;
        mask[i]=0;
        for (let j=0;j<end;j++) {
            const k=queue[j],x=k%width,y=Math.floor(k/width);
            left=Math.min(left,x);right=Math.max(right,x);
            top=Math.min(top,y);bottom=Math.max(bottom,y);
            for (const delta of neighbors) {
                const next=k+delta;
                if (mask[next] && Math.abs(next%width-x)<=1) {
                    mask[next]=0;
                    queue[end++]=next;
                }
            }
        }
        if (visit(end,left,top,right,bottom)) return true;
    }
    return false;
}

// Ignore detached text. A second drawing or an incomplete crop makes the
// intended vertex uncertain, so leave those to the teacher.
function strokes(width,height,gray) {
    const histogram=new Uint32Array(256);
    for (const shade of gray) histogram[shade]++;
    let paper=255,light=0;
    while (paper>0 && (light+=histogram[paper])<gray.length/2) paper--;
    if (paper<160) return;
    const threshold=Math.min(196,paper-53);
    const mask=new Uint8Array(gray.length),queue=new Int32Array(gray.length);
    let dark=0,main,other,third=0;
    for (let i=0;i<gray.length;i++) if (gray[i]<threshold) { mask[i]=1;dark++; }
    if (dark<64 || dark>0.24*gray.length) return;
    components(width,mask,queue,(end,left,top,right,bottom)=>{
        const w=right-left+1,h=bottom-top+1,span=Math.max(w,h);
        if (!main || span>main.span) {
            third=other?.span || 0;
            other=main;
            main={pixels:queue.slice(0,end),span,w,h,left,right,top,bottom};
        } else if (!other || span>other.span) {
            third=other?.span || 0;
            other={pixels:queue.slice(0,end),span,w,h,left,right,top,bottom};
        } else third=Math.max(third,span);
    });
    const {pixels,span,w,h,left,right,top,bottom}=main;
    if (span<Math.max(55,Math.max(width,height)*0.38) || Math.min(w,h)<0.18*span ||
        third>0.27*span || pixels.length<0.23*dark || pixels.length>0.24*w*h) return;
    const border=left===0 || top===0 || right===width-1 || bottom===height-1;
    const ink={span,width,height,border,mask,queue,
        x:pixels.map(k=>k%width),y:pixels.map(k=>Math.floor(k/width))};
    if (other && other.span>=Math.max(18,.13*span)) {
        const fragment=join(ink,other);
        if (fragment===false || (!fragment && other.span>.37*span)) return;
        if (fragment) {
            const all=new Int32Array(pixels.length+other.pixels.length);
            all.set(pixels);
            all.set(other.pixels,pixels.length);
            ink.x=all.map(k=>k%width);
            ink.y=all.map(k=>Math.floor(k/width));
            ink.fragment=fragment;
        }
    }
    return ink;
}

// Fit the principal axis of one small connected component. Record the
// observed extent and scatter in its own coordinate system.
function segment(width,pixels) {
    const n=pixels.length;
    let a=0,b=0,xx=0,xy=0,yy=0;
    for (const k of pixels) {
        const i=k%width,j=Math.floor(k/width);
        a+=i;b+=j;xx+=i*i;xy+=i*j;yy+=j*j;
    }
    const angle=.5*Math.atan2(2*(xy-a*b/n),xx-yy-(a*a-b*b)/n);
    a/=n;b/=n;
    const dx=Math.cos(angle),dy=Math.sin(angle);
    let lo=Infinity,hi=-Infinity,near=0,ss=0;
    for (const k of pixels) {
        const u=k%width-a,v=Math.floor(k/width)-b,s=u*dx+v*dy;
        lo=Math.min(lo,s);hi=Math.max(hi,s);
        const distance=u*dy-v*dx;
        if (Math.abs(distance)<2.3) near++;
        ss+=distance*distance;
    }
    if (near<n*.7 || hi<=lo || n/(hi-lo)>5.8) return;
    return {a,b,dx,dy,lo,hi,sigma:Math.sqrt(ss/n)};
}

// Ignore ordinary labels, short marks near the joint and arrowheads.
// A substantial straight stroke crossing the fan makes the match unsafe.
function unexplained({x,y,width,mask,queue,span},vx,vy,chosen,reach) {
    const thickness=x.length/chosen.reduce((sum,r)=>sum+r.length,0);
    const threshold=Math.max(2.25,.74*thickness);
    for (let i=0;i<x.length;i++) {
        if (!chosen.some(r=>Math.abs(r.dx*y[i]-r.dy*x[i]-r.rho)<=threshold))
            mask[y[i]*width+x[i]]=1;
    }
    return components(width,mask,queue,(n,left,top,right,bottom)=>{
        if (Math.max(right-left,bottom-top)<Math.max(9,span*.047)) return;
        const part=segment(width,queue.subarray(0,n));
        if (!part) return;
        const {a,b,lo,hi,sigma}=part;
        const d=hi-lo;
        // Curved angle arcs have greater scatter than a straight chord.
        if (sigma>Math.max(.55,n/d*.38)) return;
        const radius=Math.hypot(a-vx,b-vy)/reach;
        return d>.25*span || radius>.36 && radius<.75;
    });
}

// A single gap may split a shaft into two components. Fit the fragment
// independently and require a continuation in the larger drawing.
function join({x,y,width,height,span},{pixels,left,right,top,bottom}) {
    const part=segment(width,pixels);
    if (!part) return;
    const {a,b,dx,dy,lo,hi}=part;
    if (left===0 || right===width-1 || top===0 || bottom===height-1) return false;
    const reach=12;
    const support=Math.max(9,Math.ceil(span*.07));
    const ext=reach+support+2;
    const before=new Uint8Array(ext),after=new Uint8Array(ext);
    for (let i=0;i<x.length;i++) {
        const u=x[i]-a,v=y[i]-b;
        if (Math.abs(u*dy-v*dx)>2) continue;
        const s=u*dx+v*dy;
        if (s<lo && lo-s<ext-.5) before[Math.round(lo-s)]=1;
        if (s>hi && s-hi<ext-.5) after[Math.round(s-hi)]=1;
    }
    for (const bins of [before,after]) {
        const first=bins.indexOf(1);
        if (first<0 || first>reach) continue;
        if (bins.subarray(first,first+support).reduce((sum,v)=>sum+v)<support*.81) continue;
        // Require the whole support run to lie outside the joint, and
        // verify both ends against a single recovered ray after fitting.
        return {required:first+support+2,gap:Math.max(6,first+2),
            ends:[lo,hi].map(s=>[a+s*dx,b+s*dy])};
    }
    // A substantial detached stroke without matching support could be a
    // different ray or a leader. Do not silently drop it from the count.
    if (hi-lo>span*.19) return false;
}

// Hough peaks suggest directions. Validate each one with its longest
// continuous stroke and fit a line to the center of the ink in each bin.
function lines({x,y,span,fragment},diagonal) {
    const band=Math.max(2.3,span/200,Math.min(span/32,x.length/(1.8*span)));
    const step=Math.max(1,band*0.43),stride=Math.ceil(x.length/12000);
    const buckets=new Uint32Array(2*diagonal+5),middle=diagonal+2;
    const peaks=[];
    for (let degree=0;degree<180;degree++) {
        const dx=Math.cos(degree*rad),dy=Math.sin(degree*rad);
        buckets.fill(0);
        for (let i=0;i<x.length;i+=stride) buckets[middle+Math.round((dx*y[i]-dy*x[i])/step)]++;
        let best=0,index=0;
        for (let j=1;j<buckets.length-1;j++) {
            const score=buckets[j-1]+2*buckets[j]+buckets[j+1];
            if (score>best) { best=score;index=j; }
        }
        if (best*stride>span*0.42) peaks.push({dx,dy,rho:(index-middle)*step,best});
    }
    const sums=new Float64Array(buckets.length);
    function fit({dx,dy,rho}) {
        buckets.fill(0);
        sums.fill(0);
        for (let i=0;i<x.length;i++) {
            const normal=dx*y[i]-dy*x[i];
            if (Math.abs(normal-rho)>band) continue;
            const bin=middle+Math.round(dx*x[i]+dy*y[i]);
            buckets[bin]++;
            sums[bin]+=normal;
        }
        // A pale joint can leave a few blank pixels where the two sides
        // of a baseline meet. Require high coverage across the whole run.
        let from=0,to=0,first=0,last=-7;
        for (let j=0;j<buckets.length;j++) if (buckets[j]) {
            if (j-last>(fragment?.gap??6)) first=j;
            last=j;
            if (j-first>to-from) { from=first;to=j; }
        }
        const length=to-from;
        if (length<Math.max(20,0.235*span)) return;
        let n=0,t=0,s=0,tt=0,ts=0,ss=0;
        for (let j=from;j<=to;j++) if (buckets[j]) {
            const a=j-middle,b=sums[j]/buckets[j];
            n++;t+=a;s+=b;tt+=a*a;ts+=a*b;ss+=b*b;
        }
        // Consecutive pixels on a one-pixel diagonal are sqrt(2) apart.
        // Its continuous stroke may fill only 71% of these projected bins.
        const coverage=Math.abs(dx*dy)>.499 ? .69 : .84;
        if (n<coverage*length) return;
        const slope=(ts-t*s/n)/(tt-t*t/n),scale=Math.hypot(1,slope);
        const error=(ss-s*s/n-slope*(ts-t*s/n))/n;
        // At worksheet scale, a tangent across an arc or a printed label
        // can fill dozens of bins. Shorter strokes need a straighter fit.
        const variance=Math.max(0.45,band*band*(length<span*0.72?0.06:0.21));
        if (Math.abs(slope)>0.14 || error>variance) return;
        const shift=slope*(s-t*slope)/n;
        return {dx:(dx-dy*slope)/scale,dy:(dy+dx*slope)/scale,rho:(s-t*slope)/(n*scale),
            from:((from-middle)*scale+shift/scale),to:((to-middle)*scale+shift/scale),length,error};
    }
    const found=[];
    for (const peak of peaks.sort((a,b)=>b.best-a.best)) {
        const rough=fit(peak);
        if (!rough) continue;
        const line=fit(rough);
        if (line) found.push(line);
    }
    const chosen=[];
    // A narrow wedge can make a poor fit look a little longer by
    // following the neighboring stroke past the shared vertex.
    const quality=line=>line.length/(1+2*line.error/(band*band));
    for (const line of found.sort((a,b)=>quality(b)-quality(a))) {
        const {dx,dy,rho,from,to}=line;
        const near=other=>{
            const cross=other.dx*dy-other.dy*dx;
            const offset=rho*(other.dx*dx+other.dy*dy)-other.rho;
            return Math.max(Math.abs(cross*from+offset),Math.abs(cross*to+offset))<2.2*band;
        };
        if (chosen.some(near)) continue;
        chosen.push(line);
        if (chosen.length>5) return;
    }
    return {band,chosen};
}

// Find a common vertex by minimizing the squared distance to each line.
// A long stroke continuing on both sides contributes two opposite rays.
function fan({chosen,band},ink) {
    const {x,y,span,border,width,height,fragment}=ink;
    if (chosen.length<2) return;
    let xx=0,xy=0,yy=0,xb=0,yb=0;
    for (const {dx,dy,rho} of chosen) {
        xx+=dy*dy;xy-=dx*dy;yy+=dx*dx;xb-=dy*rho;yb+=dx*rho;
    }
    const determinant=xx*yy-xy*xy;
    if (determinant<0.18) return;
    const vx=(xb*yy-yb*xy)/determinant,vy=(yb*xx-xb*xy)/determinant;
    const rays=[];
    let reach=0;
    for (const {dx,dy,rho,from,to} of chosen) {
        if (Math.abs(vy*dx-vx*dy-rho)>Math.max(1.05,band*.52)) return;
        const center=dx*vx+dy*vy,angle=wrap(Math.atan2(dy,dx)/rad);
        for (const [length,bearing] of [[to-center,angle],[center-from,wrap(angle+180)]]) {
            if (length>=span*0.22) { rays.push(bearing); reach=Math.max(reach,length); }
            else if (length< -2*band || length>Math.max(3*band,span*0.07)) return;
        }
    }
    if (rays.length<3 || rays.length>5) return;
    let explained=0,joint=false;
    for (let i=0;i<x.length;i++) {
        // A slightly tilted crop may touch the side of an arrowhead.
        // Reject clipped shafts, vertices or unrelated marks at the edge.
        if (border && (x[i]===0 || x[i]===width-1 || y[i]===0 || y[i]===height-1)) {
            let side=false;
            for (const {dx,dy,rho,from,to} of chosen) {
                const offset=Math.abs(y[i]*dx-x[i]*dy-rho),along=x[i]*dx+y[i]*dy;
                if (offset<=Math.max(2,band*0.55)) return;
                const tip=Math.min(Math.abs(along-from),Math.abs(along-to));
                if (offset<3*band && tip<Math.max(12,span*0.08)) side=true;
            }
            if (!side) return;
        }
        if (Math.abs(x[i]-vx)<band && Math.abs(y[i]-vy)<band) joint=true;
        if (chosen.some(line=>Math.abs(y[i]*line.dx-x[i]*line.dy-line.rho)<1.4*band)) explained++;
    }
    if (!joint || explained<x.length*0.68 || unexplained(ink,vx,vy,chosen,reach)) return;
    if (fragment && !rays.some(angle=>{
        const u=Math.cos(angle*rad),v=Math.sin(angle*rad);
        return fragment.ends.every(([px,py])=>{
            const dx=px-vx,dy=py-vy;
            return dx*u+dy*v>fragment.required && Math.abs(dx*v-dy*u)<Math.max(2.25,band);
        });
    })) return;
    rays.sort((a,b)=>a-b);
    const gaps=rays.map((angle,i)=>wrap(rays[(i+1)%rays.length]-angle));
    const outside=Math.max(...gaps);
    if (outside<174 || outside>305 || Math.min(...gaps)<8) return;
    const next=gaps.indexOf(outside)+1;
    const ordered=[...rays.slice(next),...rays.slice(0,next)];
    const nearest=bearing=>Math.round(bearing/45)%8;
    const boundary=bearing=>{
        const start=nearest(bearing),delta=Math.abs(wrap(bearing-start*45+180)-180);
        return {start,delta};
    };
    const a=boundary(ordered[0]),b=boundary(ordered.at(-1));
    if (Math.min(a.delta,b.delta)>7) return;
    const tie=Math.max(a.delta,b.delta)<=7 && Math.abs(a.delta-b.delta)<2;
    const clockwise=tie ? a.start<b.start : a.delta<b.delta;
    const start=clockwise?a.start:b.start;
    return {vertex:[vx,vy],rays:clockwise?ordered:ordered.reverse(),start,clockwise,sectors:rays.length-1};
}

// Bearings use screen coordinates, increasing clockwise from the right.
// The first ray maps to the same eight compass directions as the editor.
export function angleScan(image) {
    const {width,height,gray}=image || {};
    if (!Number.isInteger(width) || !Number.isInteger(height) || Math.min(width,height)<24 ||
        Math.max(width,height)>960 || !(gray instanceof Uint8Array) || gray.length!==width*height) return null;
    const ink=strokes(width,height,gray);
    if (!ink) return null;
    const ruled=lines(ink,Math.ceil(Math.hypot(width,height)));
    return ruled && fan(ruled,ink) || null;
}
