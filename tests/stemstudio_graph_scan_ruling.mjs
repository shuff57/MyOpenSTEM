import test from 'node:test';
import assert from 'node:assert/strict';
import {graphScan,scaledTrace} from '../javascript/stemstudio-graph-scan.js';

const frame={left:58,top:34,right:427,bottom:275};
const axes={x:{min:0,max:12,step:1},y:{min:0,max:40,step:5}};
const points=[[0,0],[3,25],[6,10],[9,30],[12,15]];

// A resampled rectangular grid: some rules fall on a single pixel, while
// others straddle two pixels. Keep the second stroke independent of the
// primary line and use the darker pixel where the two overlap.
function worksheet({ink=192,second,shade=188,gap=false,singleAxis=false}={}) {
    const width=452,height=344,gray=new Uint8Array(width*height).fill(255);
    const {left,right,top,bottom}=frame;
    const x=i=>Math.round(left+i*(right-left)/12-.33);
    const y=j=>Math.round(top+j*(bottom-top)/8-.33);
    function dot(u,v,color) {
        const k=v*width+u;
        gray[k]=Math.min(gray[k],color);
    }
    for (let i=1;i<=12;i++) for (let b=top;b<=bottom;b++) {
        const a=x(i);
        if (!singleAxis && [2,3,7,10,11].includes(i)) dot(a,b,ink);
        else {dot(a,b,202);dot(a+1,b,226);}
    }
    for (let j=0;j<8;j++) for (let a=left;a<=right;a++) {
        const b=y(j);
        if (j===2 || j===3) dot(a,b,ink);
        else {dot(a,b,202);dot(a,b+1,226);}
    }
    function line([a,b],[u,v],color,main=false) {
        const n=Math.max(Math.abs(u-a),Math.abs(v-b));
        for (let i=0;i<=n;i++) {
            const px=Math.round(a+(u-a)*i/n),py=Math.round(b+(v-b)*i/n);
            if (gap && main && px>=115 && px<=135) continue;
            const r=main?1:0;
            for (let dy=-r;dy<=r;dy++) for (let dx=-r;dx<=r;dx++) dot(px+dx,py+dy,color);
        }
    }
    line([left,bottom],[right,bottom],24);
    line([left,bottom],[left,top],24);
    for (let i=1;i<=12;i++) line([x(i),bottom],[x(i),bottom+6],24);
    for (let i=0;i<8;i++) line([left,y(i)],[left-6,y(i)],24);
    const xy=([a,b])=>[x(a),y(8-b/5)];
    for (let j=1;j<points.length;j++) line(xy(points[j-1]),xy(points[j]),42,true);
    if (second) line(...second,shade);
    return {width,height,gray};
}

test('recognize the same narrow ruling on both axes without mutating the crop',()=>{
    for (const ink of [181,192,195]) for (const bounds of [null,frame]) {
        const image=worksheet({ink});
        const original=image.gray.slice();
        const trace=graphScan(image,bounds);
        assert.ok(trace,'missing grid at '+ink);
        assert.deepEqual(scaledTrace(trace,axes).map(({x,y})=>[x,y]),points);
        assert.deepEqual(image.gray,original);
    }
});

test('a ruling cannot conceal a second series or join a broken line',()=>{
    for (const bounds of [null,frame]) {
        for (const item of [{gap:true},{singleAxis:true}]) assert.equal(graphScan(worksheet(item),bounds),null);
        // A light stroke right beside the data shifts the observed center
        // to one side, even when the two ink runs touch at some columns.
        const shadow=[[74,245],[129,155]];
        assert.equal(graphScan(worksheet({second:shadow,shade:188}),bounds),null);
        for (const second of [
            [[58,94],[427,94]],    // Directly on a narrow rule.
            [[158,154],[213,154]], // On a pale band, crossing the primary line.
            [[321,167],[376,167]], // A short interval between two rules.
            [[74,242],[129,152]],  // Near and almost parallel to the first slope.
            [[112,73],[343,187]]   // A separate slope.
        ]) for (const shade of [137,175,190]) {
            assert.equal(graphScan(worksheet({second,shade}),bounds),null,JSON.stringify({second,shade}));
        }
    }
});
