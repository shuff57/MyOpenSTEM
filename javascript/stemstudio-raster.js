// The browser reads only an already-loaded worksheet image. No network
// request, OCR service, file persistence or canvas data leaves this tab.
export function readWorksheetPixels(img,edge=960) {
    const w=img?.naturalWidth,h=img?.naturalHeight;
    if (!img?.complete || !w || !h || w*h>16000000) return null;
    const scale=Math.min(1,(edge===1536?1536:960)/Math.max(w,h));
    const width=Math.round(w*scale),height=Math.round(h*scale);
    if (Math.min(width,height)<24) return null;
    try {
        const canvas=img.ownerDocument.createElement('canvas');
        canvas.width=width;
        canvas.height=height;
        const ctx=canvas.getContext('2d',{alpha:false,willReadFrequently:true});
        ctx.fillStyle='white';
        ctx.fillRect(0,0,width,height);
        ctx.imageSmoothingQuality='high';
        ctx.drawImage(img,0,0,width,height);
        const pixels=ctx.getImageData(0,0,width,height).data;
        const gray=new Uint8Array(width*height);
        for (let i=0,k=0;i<gray.length;i++,k+=4)
            gray[i]=(77*pixels[k]+150*pixels[k+1]+29*pixels[k+2]+128)>>8;
        return {width,height,gray};
    } catch {
        // Blocked canvas readback must leave manual editing available.
        return null;
    }
}

// WebKit can resolve decode() on a cached image before drawImage has
// any ink to copy. Retry an all-white read once after a frame. A genuinely
// blank page still needs the normal manual tracing tools.
export async function readyWorksheetPixels(img) {
    const pixels=readWorksheetPixels(img);
    if (!pixels || pixels.gray.some(value=>value!==255)) return pixels;
    const src=img.src;
    await new Promise(resolve=>requestAnimationFrame(resolve));
    return img.src===src && img.isConnected ? readWorksheetPixels(img) : null;
}
