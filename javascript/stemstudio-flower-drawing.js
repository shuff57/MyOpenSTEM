// A lengthwise flower section for a teacher's own drawing. All numbers come
// from the teacher. Only visible verSHion geometry belongs in the figure.
export const flowerParts=Object.freeze({
    petal:'Petal',sepal:'Sepal',anther:'Anther',filament:'Filament',stamen:'Stamen',
    stigma:'Stigma',style:'Style',ovary:'Ovary',ovule:'Ovule',pistil:'Pistil',
    stem:'Stem',receptacle:'Receptacle'
});
export const flowerControls=Object.freeze([
    {key:'span',label:'Petal spread',min:246,max:302,step:1,initial:274},
    {key:'height',label:'Stamen height',min:332,max:402,step:1,initial:367},
    {key:'width',label:'Ovary width',min:118,max:162,step:1,initial:140}
].map(Object.freeze));

const W=820,H=780,C=W/2;
const positions={
    stigma:[50,62],style:[50,166],stamen:[50,316],ovary:[50,459],
    ovule:[50,550],receptacle:[50,685],anther:[770,86],petal:[770,222],
    filament:[770,335],pistil:[770,452],sepal:[770,606],stem:[770,721]
};
function record(obj) {
    return !!obj && typeof obj==='object' && !Array.isArray(obj) &&
        (Object.getPrototypeOf(obj)===null || Object.getPrototypeOf(obj)===Object.prototype) &&
        Reflect.ownKeys(obj).length===Object.keys(obj).length;
}
function exact(obj,keys) {
    return record(obj) && Object.keys(obj).length===keys.length && keys.every(k=>Object.hasOwn(obj,k));
}
function check(value) {
    if (!exact(value,['settings','labels']) || !record(value.labels) ||
        !exact(value.settings,flowerControls.map(c=>c.key))) throw Error('Check the flower settings and printed labels.');
    for (const {key,label,min,max} of flowerControls) {
        const n=value.settings[key];
        if (!Number.isInteger(n) || n<min || n>max) throw Error(label+' must be a whole number from '+min+' to '+max+'.');
    }
    const used=new Set();
    for (const [key,n] of Object.entries(value.labels)) {
        if (!Object.hasOwn(flowerParts,key)) throw Error('Choose only structures shown in this flower.');
        if (!Number.isInteger(n) || n<1 || n>99) throw Error('Use whole numbers from 1 to 99 for printed labels.');
        if (used.has(n)) throw Error('Use each printed number only once.');
        used.add(n);
    }
}

export function flowerHandles(value) {
    check(value);
    const {span,height,width}=value.settings;
    return [
        {key:'span',x:C+span,y:204,dx:1,dy:0},
        {key:'height',x:C+149,y:580-height,dx:0,dy:-1},
        {key:'width',x:C+width/2,y:460,dx:.5,dy:0}
    ];
}
export function flowerLabels(value) {
    check(value);
    return Object.fromEntries(Object.entries(positions).map(([key,xy])=>[key,xy.slice()]));
}

export function flowerSpec(value) {
    const [spread,top,side]=flowerHandles(value);
    const s=spread.x-C,a=top.y,r=side.x-C;
    const nodes={},paths=[],ellipses=[],points=[],labels=[];
    const ids=new Map();
    function node(xy) {
        const key=xy.join(',');
        if (!ids.has(key)) {
            const id='n'+ids.size;
            nodes[id]=xy;
            ids.set(key,id);
        }
        return ids.get(key);
    }
    // The inverse reads these three landmarks from the painted outlines.
    node([spread.x,spread.y]);
    node([top.x,top.y]);
    node([side.x,side.y]);
    function path(line,color,width,fill,kind) {
        paths.push({nodes:line.map(node),color,width,fill,kind});
    }
    const curve=(line,color,width,fill)=>path(line,color,width,fill,line.length===3?'quadratic':'cubic');
    const dot=(xy,color,radius)=>points.push({node:node(xy),color,radius});
    const green='#21614b',ochre='#88501b',berry='#94395a';
    // Paired curves share both ends. verSHion closes the fill with a
    // chord but strokes only the authored curve, leaving a clean seam.
    for (const sign of [-1,1]) {
        const p=(x,y)=>[C+sign*x,y];
        const tip=p(s,204),base=p(108,562);
        curve([tip,p(s+47,332),p(s-5,478),base],berry,3.6,'#f5939e');
        curve([tip,p(208,141),p(55+s/2,375),base],berry,3.6,'#ffc4bd');
        curve([p(s-5,223),p(s+2,371),p(160,497),p(113,551)],'#be506a',3.3);
        curve([p(s-25,241),p(s-51,318),p(189,393)],'#e6828c',2.7);
        curve([p(s+4,270),p(s+19,345),p(s-30,420)],'#ffd4c6',3.2);
        const leaf=p(289,664),joint=p(117,572);
        curve([joint,p(178,538),p(270,602),leaf],green,3.7,'#87c585');
        curve([joint,p(171,649),p(193,618),leaf],green,3.7,'#4caa77');
        curve([p(127,580),p(197,583),p(272,651)],'#286f54',2.8);
    }

    // The stalk meets the receptacle below the cut ovary.
    path([[383,638],[437,638],[432,745],[388,745],[383,638]],green,3.8,'#76bd89');
    curve([[398,648],[398,685],[401,734]],'#b4de9e',5.5);
    curve([[424,644],[423,692],[420,744]],'#459a69',5);
    curve([[291,562],[298,666],[522,666],[529,562]],green,4,'#73bb75');
    path([[291,562],[529,562]],green,4);
    curve([[313,576],[333,607],[366,610]],'#b6df92',4);
    curve([[456,610],[487,606],[507,576]],'#428f56',4);

    // Two pollen-bearing stamens with paired lobes and curved stalks.
    const contacts={};
    for (const sign of [-1,1]) {
        const p=(x,y)=>[C+sign*x,y];
        const thread=[p(149,a+69),p(144,a+125),p(120,490),p(94,560)];
        curve(thread,ochre,12);
        curve(thread,'#ffd67d',6.2);
        // Use exact points on the filaments even when their height changes.
        const t=sign===1 ? .25 : .48,u=1-t;
        contacts[sign]=[0,1].map(i=>Math.round(u**3*thread[0][i]+3*u*u*t*thread[1][i]+
            3*u*t*t*thread[2][i]+t**3*thread[3][i]));
        const head=p(149,a),foot=thread[0];
        curve([head,p(114,a-10),p(112,a+78),foot],ochre,3.2,'#ffe397');
        curve([head,p(184,a-10),p(186,a+78),foot],ochre,3.2,'#f6b43d');
        curve([head,p(155,a+33),foot],ochre,3);
        curve([p(131,a+32),p(132,a+16),p(141,a+9)],'#fffbdf',4);
    }

    // Stigma, style and the two sides of the ovary wall in section.
    const left=[C-r,460],right=[C+r,460];
    path([[C-12,102],[C+12,102],[C+12,349],[C-12,349],[C-12,102]],green,3.6,'#b7d675');
    curve([[C-2,109],[C-5,220],[C-2,339]],'#75b359',3.5);
    curve([[361,77],[360,18],[460,18],[459,77]],green,3.7,'#8ec16e');
    curve([[361,77],[379,112],[440,112],[459,77]],green,3.7,'#79b25d');
    curve([[369,74],[409,54],[451,74]],'#477f44',3.4);
    for (const [x,y] of [[380,57],[394,49],[410,46],[426,49],[440,57]]) dot([x,y],'#477f44',3.4);
    curve([left,[C-r,309],[C+r,309],right],green,3.5,'#abcf69');
    curve([left,[C-r,596],[C+r,596],right],green,3.5,'#9ac462');
    for (const sign of [-1,1]) {
        const p=(x,y)=>[C+sign*x,y];
        const inner=Math.round((r-17)*4/3);
        curve([[C,379],p(inner,394),p(inner,550),[C,550]],'#588941',3,'#fff6cf');
    }
    curve([[C,393],[C,476],[C,548]],'#619246',4);
    for (const sign of [-1,1]) {
        for (const [dx,y] of [[21,453],[17,504]]) {
            const x=C+sign*dx;
            path([[C,y+11],[x,y]],'#619246',3.2);
            dot([x,y],green,13);
            dot([x,y],'#9bd487',10);
            dot([x-3,y-4],'#eff7c7',2.8);
        }
    }

    // Every numbered marker sits outside the illustration. A whole stamen
    // or pistil uses a branching bracket with a tip on each constituent.
    const ink='#173b4c',white='#ffffff';
    const lines=[];
    function end(xy) {
        dot(xy,white,7.5);
        dot(xy,ink,4.8);
    }
    const leaders={
        stigma:[[391,77]],style:[[C,166]],ovary:[[C-r+9,459]],ovule:[[286,550],[C-17,504]],
        receptacle:[[219,685],[C-37,604]],stem:[[C,721]],
        anther:[[639,86],[572,a+35]],petal:[[C+s-12,266]],filament:[contacts[1]],
        sepal:[[626,606]]
    };
    const groups={
        stamen:{x:210,arms:[[248,a+36],contacts[-1]]},
        pistil:{x:505,arms:[[438,78],[C,290],[C+r-12,488]]}
    };
    for (const [key,xy] of Object.entries(positions)) {
        if (!Object.hasOwn(value.labels,key)) continue;
        const [x,y]=xy;
        const root=[x+(x<C?34:-34),y];
        if (Object.hasOwn(groups,key)) {
            const {x:joint,arms}=groups[key];
            const first=arms[0],last=arms[arms.length-1];
            lines.push([first,[joint,first[1]],[joint,last[1]],last]);
            for (const arm of arms.slice(1,-1)) lines.push([[joint,arm[1]],arm]);
            lines.push(key==='pistil' ? [root,[582,396],[joint,396]] : [root,[joint,y]]);
            for (const arm of arms) end(arm);
        } else {
            const linePoints=leaders[key];
            lines.push([root,...linePoints]);
            end(linePoints[linePoints.length-1]);
        }
        const center=node(xy);
        ellipses.push({center,rx:34,ry:34,color:ink,width:3,fill:'#f3f9fc'});
        labels.push({node:center,offset:[0,13],text:String(value.labels[key]),size:38,weight:'bold',color:ink});
    }
    for (const xy of lines) path(xy,white,7);
    for (const xy of lines) path(xy,ink,2.8);
    let alt='A lengthwise section of a flower.';
    if (labels.length) alt+=' Follow each numbered line to its dot'+
        (value.labels.stamen || value.labels.pistil ? ' or group of dots.' : '.');
    return {source:'geometry-diagram',alt,params:{
        width:W,height:H,font:'Sans',diagram:JSON.stringify({nodes,paths,ellipses,points,labels})
    }};
}

// Reconstruct only from visible geometry. A generic edit to any element
// puts the drawing outside these controls and must never be overwritten.
export function readFlowerDrawing(params) {
    try {
        if (!exact(params,['width','height','font','diagram']) || params.width!==W || params.height!==H ||
            params.font!=='Sans' || typeof params.diagram!=='string' || params.diagram.length>24000) return null;
        const {nodes,labels}=JSON.parse(params.diagram);
        const settings={span:nodes.n0[0]-C,height:580-nodes.n1[1],width:(nodes.n2[0]-C)*2};
        const answer={};
        for (const label of labels) {
            const xy=nodes[label.node];
            const key=Object.keys(positions).find(k=>positions[k][0]===xy[0] && positions[k][1]===xy[1]);
            if (!key || Object.hasOwn(answer,key)) return null;
            answer[key]=Number(label.text);
        }
        const value={settings,labels:answer};
        return flowerSpec(value).params.diagram===params.diagram ? value : null;
    } catch {
        return null;
    }
}
