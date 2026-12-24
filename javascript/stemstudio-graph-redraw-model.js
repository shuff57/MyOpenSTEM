// One literal polyline on a linear scale. The teacher supplies every vertex.
// Use verSHion geometry, since the scatterplot fits a line and motion-graphs
// synthesizes a trajectory. Neither can reproduce arbitrary labelled bends.
export const frame={width:960,height:636,left:156,right:884,top:74,bottom:536};
export const pointLimit=20;
const {width,height,left,right,top,bottom}=frame;
const ink='#20364b', line='#12569b';
const thousand=n=>Math.round(1000*n);
const fromThousand=n=>n/1000;
const rounded=n=>Number(n.toFixed(8));
const decimals=n=>fromThousand(thousand(n));
const studioId=id=>typeof id==='string' && /^studio-[a-f0-9]{64}$/.test(id);

function number(value,field) {
    const s=typeof value==='string'?value.trim().replace(/^−/,'-'):String(value);
    if (!['number','string'].includes(typeof value) || !/^[+-]?(?:\d{1,5}(?:\.\d{1,3})?|\.\d{1,3})$/.test(s))
        throw Error(field+' needs a number with up to five digits and three decimal places.');
    return Number(s);
}

function caption(value,field,limit,required=false) {
    if (typeof value!=='string' || /[\p{C}\p{Zl}\p{Zp}<>]/u.test(value) || value.trim().length>limit)
        throw Error('Use up to '+limit+' plain characters for '+field+'.');
    if (required && !value.trim()) throw Error('Enter '+field+' and include any printed units.');
    return value.trim().replace(/\s+/g,' ');
}

function scale(raw,key,draft,maxSpaces,labelLimit=26) {
    const label=caption(raw?.label,key+' axis label',labelLimit,!draft);
    const min=number(raw?.min,key+' minimum'), max=number(raw?.max,key+' maximum');
    const step=number(raw?.step,key+' interval'), divisions=number(raw?.divisions??1,key+' subdivisions');
    if (min>=max || step<=0) throw Error(key+' needs an increasing scale and a positive interval.');
    const count=(thousand(max)-thousand(min))/thousand(step);
    if (!Number.isInteger(count) || count<1 || count>(key==='X'?20:14))
        throw Error('Choose whole intervals from the '+key+' minimum to maximum, up to '+(key==='X'?20:14)+'.');
    if (!Number.isInteger(divisions) || divisions<1 || divisions>10 || thousand(step)%divisions)
        throw Error('Use 1 to 10 equal spaces per '+key+' interval, each with at most three decimal places.');
    if (count*divisions>maxSpaces) throw Error('Use at most '+maxSpaces+' small spaces across the '+key+' axis.');
    return {label,min,max,step,divisions};
}

const hasMeridian=text=>/(?:am|pm|noon)$/i.test(text);
function clockMinutes(text,meridian) {
    if (typeof text==='string' && text.length<=10 && !/[\r\n]/.test(text)) {
        if (!meridian) {
            const m=text.match(/^([01]?[0-9]|2[0-3]):([0-5][0-9])$/);
            if (m) return Number(m[1])*60+Number(m[2]);
        } else {
            if (/^(?:12 ?)?noon$/i.test(text)) return 720;
            const m=text.match(/^(0?[1-9]|1[0-2])(?::([0-5][0-9]))? ?(am|pm)$/i);
            if (m) return (Number(m[1])%12+(m[3].toLowerCase()==='pm'?12:0))*60+Number(m[2]??0);
        }
    }
    throw Error(meridian?'Use times such as 7am, 7:30am or 12noon for all X values.':
        'Use 24-hour times such as 09:00 or 14:30 for all X values.');
}

// A clock label is literal text on the drawing. Only calculations use
// integer minutes since midnight, never decimal hours or inferred dates.
function clockAxis(raw,draft,maxSpaces) {
    const label=caption(raw.label,'X axis label',26,!draft);
    const {clockLabels,divisions,tail=0}=raw;
    if (!Array.isArray(clockLabels) || clockLabels.length<2 || clockLabels.length>21 || typeof clockLabels[0]!=='string')
        throw Error('Enter each printed time, separated by commas.');
    const meridian=hasMeridian(clockLabels[0]);
    const times=Array.from(clockLabels,t=>clockMinutes(t,meridian));
    const min=times[0],step=times[1]-min;
    if (step<=0 || times.some((t,i)=>t!==min+step*i))
        throw Error('Enter equally spaced times in increasing order within one day.');
    if (!Number.isInteger(divisions) || divisions<1 || divisions>10 || step%divisions)
        throw Error('Use 1 to 10 equal spaces per time interval. Each space must be a whole number of minutes.');
    if (!Number.isInteger(tail) || tail<0 || tail>=divisions)
        throw Error('Extra spaces after the last time must be fewer than one full interval.');
    if ((times.length-1)*divisions+tail>maxSpaces) throw Error('Use at most '+maxSpaces+' spaces across the time axis.');
    const max=times.at(-1)+tail*(step/divisions);
    if (max>=1440) throw Error('The time axis must end before midnight.');
    return {label,min,max,step,divisions,clockLabels,tail};
}

export function graphTime(axis,value) {
    if (!axis?.clockLabels || typeof value!=='number') return value;
    const printed=axis.clockLabels[(value-axis.min)/axis.step];
    if (printed) return printed;
    const hour=Math.floor(value/60),minutes=String(value%60).padStart(2,'0');
    return hasMeridian(axis.clockLabels[0])?(hour%12||12)+':'+minutes+(hour<12?'am':'pm'):
        String(hour).padStart(2,'0')+':'+minutes;
}

function model(raw,draft) {
    const clock=raw?.x && Object.hasOwn(raw.x,'clockLabels');
    const across=raw?.grid===false?40:72;
    const x=clock?clockAxis(raw.x,draft,across):scale(raw?.x,'X',draft,across);
    if (raw?.y && Object.hasOwn(raw.y,'clockLabels')) throw Error('Use clock times only on X.');
    const y=scale(raw?.y,'Y',draft,raw?.grid===false?40:clock?50:46,clock?32:26);
    // Internal models carry a numeric projection for snapping and dragging.
    const projected=clock && ['min','max','step'].every(k=>raw.x[k]===x[k]);
    if (clock && !projected && ['min','max','step'].some(k=>Object.hasOwn(raw.x,k)))
        throw Error('Use only the printed times to set the clock scale.');
    const title=caption(raw.title??'','the title',42);
    const {grid=true,markers=true}=raw;
    if (typeof grid!=='boolean' || typeof markers!=='boolean') throw Error('Check the grid and point settings.');
    if (!Array.isArray(raw.points) || raw.points.length>pointLimit || (!draft && raw.points.length<2))
        throw Error('Tap the graph or add rows to enter 2 to '+pointLimit+' points.');
    const letters=new Set();
    const points=Array.from(raw.points,(p,i)=>{
        const key='Point '+(i+1);
        const a=clock && !(projected && Number.isInteger(p?.x)) ?
            clockMinutes(p?.x,hasMeridian(x.clockLabels[0])):number(p?.x,key+' X');
        const b=number(p?.y,key+' Y');
        if (a<x.min || a>x.max || b<y.min || b>y.max) throw Error(key+' is outside the scale. Check its values or the axis limits.');
        const guide=p?.guide??'';
        if (!['','x','y','both'].includes(guide)) throw Error('Check the dashed guides for '+key+'.');
        if ((a===x.min && (guide==='y' || guide==='both')) || (b===y.min && (guide==='x' || guide==='both')))
            throw Error(key+' already lies on that axis. Remove the extra line under Dashed guides.');
        const segmentLabel=caption(p.segmentLabel===undefined?'':p.segmentLabel,'the segment label',1);
        if (segmentLabel) {
            if (!i || !/^[A-Z]$/.test(segmentLabel) || letters.has(segmentLabel))
                throw Error('Use a different capital letter for each labelled segment, starting between points 1 and 2.');
            letters.add(segmentLabel);
        }
        return {x:a,y:b,label:caption(p?.label??'',key+' label',8),...(guide?{guide}:{}),...(segmentLabel?{segmentLabel}:{})};
    });
    if (points.some(p=>letters.has(p.label.toUpperCase())))
        throw Error('Use different letters for points and segments.');
    for (let i=1;i<points.length;i++) if (points[i].x<=points[i-1].x)
        throw Error('Point '+(i+1)+' needs a larger X than point '+i+'. Enter points from left to right.');
    return {x,y,title,grid,markers,points};
}

// A drawing can use exact values between ticks. A plotting exercise needs
// a selectable tick at every vertex. Subdivide existing spaces only, so
// this never moves points, removes ticks or changes the numbered scale.
export function graphTickPlan(raw) {
    const chart=model(raw,false);
    if (chart.x.clockLabels) return [];
    const changes=[];
    for (const key of ['x','y']) {
        const axis=chart[key];
        const start=thousand(axis.min),span=thousand(axis.max)-start,step=thousand(axis.step);
        const offsets=chart.points.map(p=>thousand(p[key])-start);
        const index=offsets.findIndex(n=>n%(step/axis.divisions)!==0);
        if (index<0) continue;
        let spaces=null;
        for (let n=2*axis.divisions;n<=10 && span*n<=40*step;n+=axis.divisions) {
            if (step%n===0 && offsets.every(d=>d%(step/n)===0)) {
                spaces=n;
                break;
            }
        }
        changes.push({key,index,value:chart.points[index][key],spaces});
    }
    return changes;
}

function axisTicks({min,max,step,divisions}) {
    const inc=thousand(step)/divisions;
    const n=(thousand(max)-thousand(min))/inc;
    return Array.from({length:n+1},(_,i)=>fromThousand(thousand(min)+inc*i));
}

function convert(value,from,to,start,end) {
    return rounded(start+(value-from)/(to-from)*(end-start));
}

export function graphPixel({x,y},p) {
    return [convert(p.x,x.min,x.max,left,right),convert(p.y,y.min,y.max,bottom,top)];
}

// Snap only an intentional pointer gesture. Exact typed coordinates may
// lie between ticks. Never round a teacher's typed location to a nearby tick.
export function graphSnap({x,y},px,py) {
    const snap=(axis,v,start,end)=>{
        const ticks=axisTicks(axis);
        const fraction=Math.min(1,Math.max(0,(v-start)/(end-start)));
        return ticks[Math.round(fraction*(ticks.length-1))];
    };
    return {x:snap(x,px,left,right),y:snap(y,py,bottom,top)};
}

// Conservative text boxes in the renderer's Sans face. Reject crowded
// scales, or shrink a long title slightly before risking clipped lettering.
function textWidth(text,size) {
    let em=0;
    for (const c of text) em+=/[0-9]/.test(c)?0.64:/[ .,'il]/.test(c)?0.34:/[a-z]/.test(c)&&!/[mw]/.test(c)?0.66:1.03;
    return Math.ceil(em*size);
}

function titleSize(text,length) {
    for (let size=29;size>=22;size--) if (textWidth(text,size)<=length) return size;
    throw Error('Shorten “'+text+'” to fit the graph.');
}

// The closest point of a line segment to a label's box may be a corner.
// Test the whole segment, including vertical and flat runs, against the box.
function crosses([x,y],[u,v],box) {
    let lo=0, hi=1;
    for (const [start,delta,a,b] of [[x,u-x,box.l,box.r],[y,v-y,box.t,box.b]]) {
        if (delta===0) { if (start<a || start>b) return false; continue; }
        const i=(a-start)/delta,j=(b-start)/delta;
        lo=Math.max(lo,Math.min(i,j));
        hi=Math.min(hi,Math.max(i,j));
    }
    return lo<=hi;
}

function pointLabel(positions,index,text,placed) {
    const [x,y]=positions[index];
    const half=textWidth(text,24)/2+6;
    const options=[[0,-31],[0,31],[half+14,0],[-half-14,0],[0,54],[0,-54]];
    // At a frame corner the usual diagonal offset may sit on the line.
    for (const side of [1,-1]) for (const up of [-1,1]) {
        options.push([side*(half+8),up*29],[side*(half+8),up*65],[side*(half+46),up*24]);
    }
    for (const [dx,dy] of options) {
        const box={l:x+dx-half,r:x+dx+half,t:y+dy-17,b:y+dy+17};
        if (box.l<left+5 || box.r>width-8 || box.t<top-14 || box.b>bottom-5) continue;
        if (placed.some(o=>o.l<box.r && o.r>box.l && o.t<box.b && o.b>box.t)) continue;
        if (positions.some(([a,b],i)=>
            (a+10>box.l && a-10<box.r && b+10>box.t && b-10<box.b) ||
            (i && crosses(positions[i-1],positions[i],box)))) continue;
        placed.push(box);
        return [dx,dy+8];
    }
    throw Error('The label for point '+(index+1)+' overlaps the line or another label. Shorten the label or check the scale.');
}

// Use the nearest projection, including endpoints on short plateaus.
function tooClose([a,b],[x,y],cx,cy,min) {
    const u=x-a,v=y-b,dx=cx-a,dy=cy-b;
    const t=Math.max(0,Math.min(1,(dx*u+dy*v)/(u*u+v*v)));
    return (dx-t*u)**2+(dy-t*v)**2<min*min;
}

// Keep the letter close to the segment midpoint, away from other
// segments, guides, labels and the edge of the plot.
function segmentLabel(positions,index,nodes,segments,placed) {
    const [a,b]=positions[index-1],[x,y]=positions[index];
    const u=x-a,v=y-b,length=Math.sqrt(u*u+v*v);
    const mid=[Math.round((a+x)/2),Math.round((b+y)/2)];
    if (length>=50) for (const distance of length<84?[30,-30]:[34,-34]) {
        const dx=Math.round(v*distance/length),dy=Math.round(-u*distance/length);
        const cx=mid[0]+dx,cy=mid[1]+dy;
        const box={l:cx-19,r:cx+19,t:cy-18,b:cy+18};
        if (box.l<left+5 || box.r>right-5 || box.t<top+5 || box.b>bottom-5) continue;
        if (placed.some(o=>o.l<box.r && o.r>box.l && o.t<box.b && o.b>box.t)) continue;
        if (positions.some((p,i)=>i && (crosses(positions[i-1],p,box) ||
            (i!==index && tooClose(positions[i-1],p,cx,cy,Math.abs(distance)+8))))) continue;
        if (segments.some(s=>s.style==='dashed' && crosses(nodes[s.from],nodes[s.to],box))) continue;
        placed.push(box);
        return [mid,[dx,dy+8]];
    }
    throw Error('Segment '+index+' has too little space for a clear label. Check the points or keep the worksheet image.');
}

function geometry({x,y,points,markers,title,grid}) {
    const nodes={worksheetGraphX:[(left+right)/2,height-20],worksheetGraphY:[33,(top+bottom)/2]};
    const segments=[], labels=[], dots=[], scales=[];
    const segment=(from,to,color,width)=>segments.push({from,to,color,width});
    labels.push({node:'worksheetGraphX',text:x.label,size:titleSize(x.label,right-left),color:ink},
        {node:'worksheetGraphY',text:y.label,size:titleSize(y.label,bottom-top),color:ink,rotate:-90});
    if (title) labels.push({at:[width/2,39],text:title,size:titleSize(title,width-44),weight:'bold',color:ink});

    for (const [key,axis] of [['x',x],['y',y]]) {
        const horizontal=key==='x';
        const ticks=axisTicks(axis);
        // Virtual ports on the far edge replace one node per minor
        // gridline. Zero-length ticks keep the data above the grid.
        const dense=ticks.length>41;
        let tickSize=23;
        if ((dense || axis.clockLabels) && horizontal) {
            const gap=(right-left)*axis.divisions/(ticks.length-1);
            ticks.forEach((n,i)=>{
                if (i%axis.divisions) return;
                const text=axis.clockLabels?.[i/axis.divisions]??String(n).replace('-','−');
                while (tickSize>20 && textWidth(text,tickSize)+9>gap) tickSize--;
            });
        }
        if (dense) scales.push({id:key+'s',from:key+'0e',to:key+(ticks.length-1)+'e',
            start:0,end:ticks.length-1,minor:1,major:axis.divisions,
            minor_length:0,major_length:0,labels:'none',side:horizontal?'down':'left',color:'#d9e3eb'});
        let lastEdge=-Infinity;
        ticks.forEach((value,i)=>{
            const major=i%axis.divisions===0;
            const port=dense && !major && i!==ticks.length-1;
            const id=key+i, end=port?key+'s:'+i:id+'e';
            const pos=horizontal?convert(value,x.min,x.max,left,right):convert(value,y.min,y.max,bottom,top);
            const tick=major?9:5;
            nodes[id]=horizontal?[pos,bottom+tick]:[left-tick,pos];
            if (!port) nodes[end]=horizontal?[pos,grid?top:bottom]:[grid?right:left,pos];
            segment(id,end,!i || !grid?ink:major?'#a6bacb':'#d9e3eb',!i?2.5:major?1.5:1);
            if (!major) return;
            const text=axis.clockLabels?.[i/axis.divisions]??String(value).replace('-','−');
            const w=textWidth(text,tickSize);
            if (horizontal && (pos-w/2<lastEdge+9 || pos+w/2>width-6))
                throw Error('The X numbers overlap. Increase the interval or use shorter units.');
            if (!horizontal && w>96) throw Error('The Y numbers need more room. Use shorter units.');
            lastEdge=pos+w/2;
            labels.push({node:id,text,offset:horizontal?[0,30]:[-(w/2+10),8],size:tickSize,color:ink});
        });
    }
    if (!grid) {
        segment('x0e','x'+(axisTicks(x).length-1)+'e',ink,2.5);
        segment('y0e','y'+(axisTicks(y).length-1)+'e',ink,2.5);
    }
    const positions=points.map(p=>graphPixel({x,y},p));
    // These are explicit printed guides, never inferred projections. Keep
    // them below the solid data line and move their feet with the point.
    positions.forEach(([a,b],i)=>{
        const {guide}=points[i];
        for (const axis of ['x','y']) {
            if (guide!=='both' && guide!==axis) continue;
            const id='g'+axis+i;
            nodes[id]=axis==='x'?[a,bottom]:[left,b];
            segments.push({from:id,to:'p'+i,color:'#486079',width:2,style:'dashed'});
        }
    });
    const placed=[];
    positions.forEach(([a,b],i)=>{
        if (positions.slice(0,i).some(([u,v])=>Math.hypot(a-u,b-v)<17))
            throw Error('Point '+(i+1)+' is too close to another point. Check the scale or coordinates.');
        const id='p'+i;
        nodes[id]=[a,b];
        if (i) segment('p'+(i-1),id,line,5);
        if (markers) dots.push({node:id,radius:7,color:line});
        const text=points[i].label;
        if (text) labels.push({node:id,text,offset:pointLabel(positions,i,text,placed),color:ink,size:24,halo:true,weight:'bold'});
    });
    points.forEach(({segmentLabel:text},i)=>{
        if (!text) return;
        const node='s'+i;
        const [mid,offset]=segmentLabel(positions,i,nodes,segments,placed);
        nodes[node]=mid;
        labels.push({node,text,offset,color:ink,size:24,halo:true,weight:'bold'});
    });
    if (Object.keys(nodes).length>200)
        throw Error('Reduce the number of dashed guides or spaces between ticks to fit this drawing.');
    return {nodes,segments,labels,points:dots,...(scales.length?{scales}:{})};
}

export function graphDraft(raw) {
    const value=model(raw,true);
    return {model:value,drawing:geometry(value)};
}

export function graphSpec(raw) {
    const value=model(raw,false);
    const diagram=JSON.stringify(geometry(value));
    if (diagram.length>24000) throw Error('Reduce the number of labels, dashed guides or gridlines to fit this drawing.');
    return {source:'geometry-diagram',alt:'Line graph of '+value.y.label+' against '+value.x.label+'.',
        params:{width,height,font:'Sans',diagram}};
}

// Recover from the visible verSHion labels and vertex positions only. A
// generic edit might have added scientific information. Refuse to overwrite
// any geometry which our controls can't reconstruct exactly.
function restore(params) {
    if (params?.width!==width || params.height!==height || params.font!=='Sans' ||
        typeof params.diagram!=='string' || params.diagram.length>24000 ||
        !params.diagram.includes('worksheetGraphX')) return null;
    const {nodes,labels,points}=JSON.parse(params.diagram);
    const text=node=>labels.find(l=>l.node===node)?.text;
    function axis(id) {
        const ticks=labels.filter(l=>l.node?.startsWith(id));
        if (id==='x' && /:|am|pm|noon/i.test(ticks[0].text)) {
            const last=Object.keys(nodes).filter(k=>/^x[0-9]+$/.test(k)).length-1;
            return clockAxis({label:text('worksheetGraphX'),clockLabels:ticks.map(t=>t.text),
                divisions:Number(ticks[1].node.slice(1)),tail:last-Number(ticks.at(-1).node.slice(1))},false,72);
        }
        const num=t=>number(t.text,'Tick');
        const min=num(ticks[0]),max=num(ticks.at(-1));
        return {label:text('worksheetGraph'+id.toUpperCase()),min,max,
            step:decimals(num(ticks[1])-min),divisions:Number(ticks[1].node.slice(1))};
    }
    const x=axis('x'),y=axis('y');
    const vertices=Object.keys(nodes).filter(id=>/^p\d+$/.test(id)).map(id=>{
        const [a,b]=nodes[id];
        const gx=nodes['gx'+id.slice(1)], gy=nodes['gy'+id.slice(1)];
        const segmentLabel=text('s'+id.slice(1));
        const guide=gx && gy?'both':gx?'x':gy?'y':'';
        return {x:decimals(convert(a,left,right,x.min,x.max)),y:decimals(convert(b,bottom,top,y.min,y.max)),
            label:text(id)??'',...(guide?{guide}:{}),...(segmentLabel?{segmentLabel}:{})};
    });
    const value={x,y,title:labels.find(l=>l.at)?.text??'',grid:nodes.x0e[1]===top,markers:points.length>0,points:vertices};
    return graphSpec(value).params.diagram===params.diagram?value:null;
}

export function graphDrawing(item,manual=false) {
    const figure=item?.diagram;
    if (!item?.worksheetImport || item.variants || item.qid || item.figure || !studioId(figure?.id) || figure.markup) return null;
    if (!figure.source) {
        const prompt=[item.prompt,figure.alt,item.title].filter(t=>typeof t==='string').join(' ');
        if (!manual && /\b(?:bar|scatter|picture|pie|multi[- ]line|double[- ]line)[ -](?:graphs?|charts?|plots?)\b/i.test(prompt)) return null;
        if (!manual && !/\b(?:graphs?|line[ -]charts?|(?:distance|position|velocity|speed|displacement)\s*(?:[-–—]|vs\.?|versus|against)\s*time)\b/i.test(prompt)) return null;
        return {crop:figure,model:null};
    }
    if (figure.source!=='geometry-diagram' || !studioId(figure.originalCrop?.id)) return null;
    try {
        const value=restore(figure.params);
        return value?{crop:figure.originalCrop,model:value}:null;
    } catch { return null; }
}
