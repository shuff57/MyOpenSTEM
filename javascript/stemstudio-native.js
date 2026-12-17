// Keep the original PNG until the teacher applies a change. Match the source
// plot bounds so existing percentage-based answer fields stay in position.
export const nativeSettings={
    'native-wave':[['amplitude','Amplitude (cm)',3,0.1,5],['wavelength','Wavelength (m)',4,0.5,16]],
    'native-heating':[['low','First plateau (°C)',0,-10,45],['high','Second plateau (°C)',100,50,110]],
    'native-punnett':[]
};

export function nativeIllustration(id,values={}) {
    if (!Object.hasOwn(nativeSettings,id)) throw new Error('Unknown illustration.');
    const [a,b]=nativeSettings[id].map(([key,label,initial,min,max])=>{
        const n=values[key]??initial;
        if (!Number.isFinite(n) || n<min || n>max) throw new Error('Check '+label+'.');
        return n;
    });
    let body='';
    const line=(x,y,u,v,w=1)=>{body+='<path d="M'+x+' '+y+'L'+u+' '+v+'" stroke-width="'+w+'"/>';};
    const label=(x,y,s,extra='')=>{body+='<text x="'+x+'" y="'+y+'" fill="#111827" stroke="none" '+extra+'>'+s+'</text>';};
    const svg=(w,h,size)=>'<svg xmlns="http://www.w3.org/2000/svg" width="'+w+'" height="'+h+'" viewBox="0 0 '+w+' '+h+'"><rect width="100%" height="100%" fill="#ffffff"/><g fill="none" stroke="#374151" text-anchor="middle" font-family="Arial,sans-serif" font-size="'+size+'">'+body+'</g></svg>';
    if (id==='native-punnett') {
        for (const v of [153,321,489]) {
            line(153,v,489,v,v===321?2:4);
            line(v,153,v,489,v===321?2:4);
        }
        body+='<g font-family="serif" font-style="italic">';
        label(321,53,'Tt');label(47,334,'Tt');
        label(237,124,'T');label(405,124,'t');label(115,250,'T');label(115,418,'t');
        body+='</g>';
        return svg(513,522,46);
    }
    const wave=id==='native-wave';
    const [left,top,step,xMax,yMax,yMin,dy]=wave?[101,14,48,16,5,-5,1]:[114,29,48,20,120,-20,10];
    const x=i=>left+i*step, y=n=>top+step*(yMax-n)/dy;
    for (let i=0;i<=xMax;i++) {
        line(x(i),top,x(i),y(yMin),i===0?2:1);
        if (i%2===0) label(x(i),y(wave?0:yMin)+30,wave?i/2:i);
    }
    for (let n=yMin;n<=yMax;n+=dy) {
        line(left,y(n),x(xMax),y(n),n===0?2:1);
        if (wave || n%20===0) label(left-26,y(n)+7,n);
    }
    const mid=(top+y(yMin))/2;
    label(26,mid,wave?'Displacement (cm)':'Temperature (°C)','transform="rotate(-90 26 '+mid+')"');
    label(x(xMax/2),y(yMin)+70,wave?'Distance (m)':'Time (min)');
    if (wave) {
        const path=Array.from({length:801},(_,i)=>x(i/50).toFixed(2)+','+y(a*Math.sin(2*Math.PI*i/(100*b))).toFixed(2));
        body+='<polyline stroke="#111827" stroke-width="4" points="'+path.join(' ')+'"/>';
        return svg(897,569,22);
    }
    const pts=[[0,-20],[2,a],[5,a],[10,b],[18,b],[20,120]];
    body+='<polyline stroke="#dc2626" stroke-width="4" points="'+pts.map(([i,n])=>x(i)+','+y(n)).join(' ')+'"/>';
    pts.forEach(([i,n],j)=>label(x(i)+[15,14,-12,14,-12,13][j],y(n)+[-11,26,-8,26,-8,26][j],'ABCDEF'[j]));
    return svg(1108,794,21);
}
