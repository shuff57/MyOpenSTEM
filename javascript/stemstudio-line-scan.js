// Match a stroke deliberately selected by the teacher. A clean patch of ink
// around the click determines the initial direction. Follow only that stroke,
// never a presumed axis, right angle, shared vertex, label or answer.
export function scanLine(image,point) {
    const {width:w,height:h,gray}=image || {}, edge=Math.max(w,h);
    if (![w,h].every(n=>Number.isInteger(n) && n>=24 && n<=960) ||
        !(gray instanceof Uint8Array) || gray.length!==w*h ||
        !Array.isArray(point) || point.length!==2 ||
        !point.every((v,i)=>Number.isFinite(v) && v>=0 && v<(i?h:w))) return;
    const [x,y]=point;
    const hist=new Uint32Array(256);
    for (const v of gray) hist[v]++;
    let mid=0,paper=255;
    while (paper && (mid+=hist[paper])<gray.length/2) paper--;
    if (paper<165) return;
    const limit=Math.min(192,paper-58);
    let dark=0;
    for (let i=0;i<limit;i++) dark+=hist[i];
    if (dark<32 || dark>gray.length*.22) return;
    const ink=(a,b)=>a>=0 && a<w && b>=0 && b<h && gray[b*w+a]<limit;

    // Principal axis of a small, approximately circular neighborhood.
    // Two competing strokes or an endpoint at the click need manual input.
    const radius=Math.max(13,Math.min(34,edge*.046));
    let n=0,sx=0,sy=0,xx=0,xy=0,yy=0;
    for (let b=Math.ceil(y-radius);b<=y+radius;b++) for (let a=Math.ceil(x-radius);a<=x+radius;a++) {
        const i=a-x,j=b-y;
        if (i*i+j*j>radius*radius || !ink(a,b)) continue;
        // Isolated flecks from a scan must not rotate the selected line.
        if (!ink(a+1,b) && !ink(a-1,b) && !ink(a,b+1) && !ink(a,b-1) &&
            !ink(a+1,b+1) && !ink(a-1,b+1) && !ink(a+1,b-1) && !ink(a-1,b-1)) continue;
        n++;sx+=i;sy+=j;xx+=i*i;xy+=i*j;yy+=j*j;
    }
    if (n<radius*1.45) return;
    sx/=n;sy/=n;
    xx=xx/n-sx*sx;yy=yy/n-sy*sy;xy=xy/n-sx*sy;
    const spread=Math.hypot(xx-yy,2*xy);
    if (spread<radius*radius*.18 || xx+yy-spread>Math.max(10,spread*.11)) return;
    const angle=Math.atan2(2*xy,xx-yy)/2;
    const vertical=yy>xx, axis=vertical?h:w;
    const at=vertical?(u,v)=>ink(v,u):ink;
    const toXY=vertical?(u,v)=>[v,u]: (u,v)=>[u,v];
    const begin=Math.round(vertical?y:x);
    const m=vertical?Math.cos(angle)/Math.sin(angle):Math.tan(angle);
    const center=vertical?x+sx-m*(y+sy-begin):y+sy-m*(x+sx-begin);
    if (Math.abs(center-(vertical?x:y))/Math.hypot(1,m)>Math.max(4,edge*.013)) return;

    // At each integer step on the longer axis take the center of a dark
    // run. Ignore runs that are too wide to be this stroke, e.g. a crossing.
    function run(u,v) {
        const j=Math.round(v);
        let lower=j;
        if (!at(u,j)) {
            if (at(u,j-1)===at(u,j+1)) return;
            lower+=at(u,j-1)?-1:1;
        }
        let upper=lower;
        while (at(u,lower-1) && upper-lower<16) lower--;
        while (at(u,upper+1) && upper-lower<16) upper++;
        return {u,v:(lower+upper)/2,width:upper-lower+1};
    }
    const half=Math.floor(radius*.6), seed=[];
    for (let i=-half;i<=half;i++) {
        const row=run(begin+i,center+m*i);
        if (row) seed.push(row);
    }
    if (seed.length<half*1.86) return;
    const size=seed.map(r=>r.width).sort((a,b)=>a-b)[Math.floor(seed.length/2)];
    if (size>11) return;
    const fits=(r,v)=>r && r.width<=1.6*size+.8 && r.width>=size*.45 &&
        Math.abs(r.v-v)<=Math.max(1.1,size*.4);
    if (seed.some(r=>!fits(r,center+m*(r.u-begin)))) return;
    const rows=[];
    let a=0,b=0,aa=0,ab=0,slope,origin;
    function add(row) {
        const u=row.u-begin;
        rows.push(row);
        a+=u;b+=row.v;aa+=u*u;ab+=u*row.v;
        const len=rows.length;
        if (len>1) {
            slope=(ab-a*b/len)/(aa-a*a/len);
            origin=(b-slope*a)/len;
        }
    }
    seed.forEach(add);
    const predict=u=>origin+slope*(u-begin);
    const ends=[];
    let gaps=0;
    for (const sign of [-1,1]) {
        let last=begin+sign*half, missed=0;
        for (let u=last+sign;u>=0 && u<axis;u+=sign) {
            const v=predict(u), row=run(u,v);
            if (!fits(row,v)) {
                if (++missed>(row?Math.max(4,2*size):2)) break;
                continue;
            }
            if (missed) gaps++;
            add(row);
            last=u;
            missed=0;
        }
        ends.push(last);
    }
    const [lo,hi]=ends, scale=Math.hypot(1,slope);
    if ((hi-lo)*scale<Math.max(48,.18*edge) || rows.length<.92*(hi-lo+1) || gaps>3 ||
        rows.some(r=>Math.abs(r.v-predict(r.u))>Math.max(1.3,size*.4))) return;
    const [start,end]=ends.map(u=>toXY(u,predict(u)));
    if ([start,end].some(p=>p.some((v,i)=>v<2 || v>(i?h:w)-3))) return;
    // A nearby continuation can mean an erasure, a slight bend, or a
    // broken print. Do not offer a partial line or bridge a gap by guesswork.
    for (const sign of [-1,1]) {
        let supported=0, prior;
        for (let d=1;d<=Math.max(24,.1*edge);d++) {
            const u=(sign<0?lo:hi)+sign*d;
            if (u<0 || u>=axis) break;
            const v=predict(u);
            const near=d<=14?Math.max(5,size*1.4):Math.max(1.8,size*.7);
            let center;
            for (let j=Math.floor(v-near);j<=v+near;j++) if (at(u,j)) {
                const continuation=run(u,j);
                if (continuation && continuation.width<=size*1.6+.8 &&
                    Math.abs(continuation.v-v)<=near) { center=continuation.v;break; }
            }
            if (center===undefined) supported=0;
            else if (prior===undefined || Math.abs(center-prior-sign*slope)>1.6) supported=1;
            else supported++;
            prior=center;
            if (supported>=10) return;
        }
    }
    return {start,end,width:size/scale};
}
