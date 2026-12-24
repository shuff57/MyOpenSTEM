// Estimate the paper tone under each part of a dim worksheet. This is an
// analysis copy only. There is no geometric transform or change to the crop.
export function lightGraph(image) {
    const {width,height,gray}=image || {};
    if (![width,height].every(n=>Number.isInteger(n) && n>=48 && n<=960) ||
        !(gray instanceof Uint8Array) || gray.length!==width*height) return null;
    // Small tiles follow the edge of a hard phone shadow. A coarser
    // estimate can turn a pale printed grid line into a second series.
    const nx=Math.ceil(width/16),ny=Math.ceil(height/16);
    const sx=width/nx,sy=height/ny;
    const paper=new Uint8Array(nx*ny),hist=new Uint32Array(256);
    let dark=0,brightest=0;
    for (let j=0;j<ny;j++) for (let i=0;i<nx;i++) {
        // Sample every other pixel. The 85th percentile ignores thin ink
        // and isolated bright noise even where a shadow changes gradually.
        hist.fill(0);
        let n=0;
        const right=Math.min(width,(i+1)*sx),bottom=Math.min(height,(j+1)*sy);
        for (let y=Math.floor(j*sy);y<bottom;y+=2) {
            for (let x=Math.floor(i*sx);x<right;x+=2) {
                hist[gray[y*width+x]]++;
                n++;
            }
        }
        let level=255,left=n*.15;
        while (level>0 && (left-=hist[level])>0) level--;
        if (level<216) dark++;
        brightest=Math.max(brightest,level);
        paper[j*nx+i]=Math.max(85,level);
    }
    // Leave normal paper and essentially black exposures alone.
    if (dark<paper.length*.12 || brightest<85) return null;
    // Interpolate *between* tile centers. A sudden step in brightness at a
    // tile boundary could otherwise look like a printed line or grid rule.
    const col=new Uint8Array(width),fraction=new Float64Array(width);
    for (let x=0;x<width;x++) {
        const u=Math.min(nx-1,Math.max(0,(x+.5)/sx-.5));
        col[x]=Math.floor(u);
        fraction[x]=u-col[x];
    }
    const row=new Float64Array(nx+1),out=new Uint8Array(gray.length);
    // Allow small bright deviations above the paper estimate. Lifting the
    // whole field to pure white can erase a faint second plotted series.
    const target=249;
    for (let y=0,k=0;y<height;y++) {
        const v=Math.min(ny-1,Math.max(0,(y+.5)/sy-.5));
        const a=Math.floor(v)*nx,b=Math.ceil(v)*nx,t=v-Math.floor(v);
        for (let j=0;j<nx;j++) row[j]=(1-t)*paper[a+j]+t*paper[b+j];
        row[nx]=row[nx-1];
        for (let x=0;x<width;x++,k++) {
            const l=col[x],s=fraction[x];
            const tone=(1-s)*row[l]+s*row[l+1];
            out[k]=Math.min(255,Math.round(target*gray[k]/tone));
        }
    }
    // Glare also raises the ink level. Estimate the darkest sustained
    // strokes globally and keep the same paper tone after restoring contrast.
    hist.fill(0);
    for (let i=0;i<out.length;i+=3) hist[out[i]]++;
    let ink=0,remaining=out.length/3000;
    while (ink<255 && (remaining-=hist[ink])>0) ink++;
    if (ink>175) return null;
    if (ink>35) {
        const offset=Math.min(100,ink-35),gain=target/(target-offset);
        const lookup=new Uint8Array(256);
        for (let i=0;i<256;i++) lookup[i]=Math.min(255,Math.max(0,Math.round((i-offset)*gain)));
        for (let i=0;i<out.length;i++) out[i]=lookup[out[i]];
    }
    return {width,height,gray:out};
}
