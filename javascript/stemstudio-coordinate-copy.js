// Propose one graded point only when the entire printed task describes a
// grid, a fixed point and one operation. The teacher's key can veto a
// proposal, never supply missing coordinates or select an operation.
import '../assessment/libs/figurepoints.js?v=8';
import {publicGraph,validGraphQuestion} from './stemstudio-graph-activity.js?v=4';

const number='([+-]?(?:\\d{1,5}(?:\\.\\d{1,3})?|\\.\\d{1,3}))';
const pair='\\( *'+number+' *, *'+number+' *\\)';
const range=number+' to '+number;
const grid='(?:(?:on|use) )?(?:(?:a|the) )?(?:cartesian coordinate |cartesian |coordinate )?(?:grid|plane)';
const interval='(?:,? (?:and (?:is )?)?(?:marked )?(?:in (?:steps|increments) of |(?:with )?(?:a )?(?:step|interval)(?: of)? ))'+number;
const shared=new RegExp('^'+grid+'(?: with horizontal x and vertical y axes)? (?:runs|ranges) from '+
    range+' on both axes'+interval+'[.,;] (.+)$','i');
const both=new RegExp('^'+grid+'(?: with|:) both axes (?:run |range )?from '+
    range+interval+'[.,;] (.+)$','i');
const separate=new RegExp('^'+grid+'(?: with|:) x(?:-axis)? (?:runs |ranges )?from '+range+
    '(?:,| and) y(?:-axis)? (?:runs |ranges )?from '+range+interval+'[.,;] (.+)$','i');
const fixedPoint=new RegExp('^(?:(?:(?:a|the) )?(?:(?:solid|fixed|given) )?point |given )?([A-Z])'+
    '(?: is (?:plotted |located |shown )?at | at | has coordinates | ?= ?| ?)'+pair+'[.,;] (.+)$','i');
const explicit=new RegExp('^(?:at |: ?|= ?)?'+pair+'$','i');
const vector=new RegExp('^(?:(?:the )?vector )?'+pair+'$','i');
const reference=new RegExp('^(?:(?:plot )?(?:point )?([A-Z])(?: is at | at | ?: ?| ?= ?| ?))?'+pair+'$','i');
const clean=text=>text.trim().replace(/\s+/g,' ').replace(/−/g,'-')
    .replace(/\$([^$]+)\$/g,'$1').replace(/\\\(([^\\]+)\\\)/g,'$1');
const stripGrid=text=>text.replace(/^on the (?:same )?grid,? /i,'').replace(/\.$/,'').replace(/ on the (?:same )?grid$/i,'');
const scaled=n=>Math.round(Number(n)*1000);
const xy=(x,y)=>[scaled(x),scaled(y)];

function axis(label,start,end,step,limit) {
    const span=scaled(end)-scaled(start), tick=scaled(step), count=span/tick;
    if (tick<=0 || !Number.isInteger(count) || count<1 || count>40) return;
    // All printed steps stay selectable. Coalesce major labels only where
    // the graph editor needs subdivisions to fit its axis limits.
    for (let divisions=1;divisions<=10;divisions++) {
        if (count%divisions===0 && count/divisions<=limit)
            return {label,min:Number(start),max:Number(end),step:tick*divisions/1000,divisions};
    }
}

function translation(value) {
    const tuple=vector.exec(value);
    if (tuple) return xy(tuple[1],tuple[2]);
    const delta=[0,0];
    for (const part of value.split(/ and /i)) {
        const move=/^(\d{1,5}(?:\.\d{1,3})?) units? (?:to the )?(left|right|up|down)$/i.exec(part);
        if (!move || !scaled(move[1])) return;
        const index=/^(?:up|down)$/i.test(move[2])?1:0;
        if (delta[index]) return;
        delta[index]=scaled(move[1])*(/^(?:left|down)$/i.test(move[2])?-1:1);
    }
    return delta;
}

function destination(text,name,point,xAxis,yAxis) {
    let task=stripGrid(text);
    const first=/^(reflect|translate) (?:point )?([A-Z]) (.+?)(?:,? and |[.;] )(?:then )?plot (?:the image as |point )?([A-Z])$/i.exec(task);
    if (first) task='Plot '+first[4]+' by '+(/^reflect$/i.test(first[1])?'reflecting ':'translating ')+first[2]+' '+first[3];
    const plot=/^plot (?:point )?([A-Z])(?:,? |(?=[:=(]))(.+)$/i.exec(task);
    if (!plot || !/^[A-Z]$/.test(plot[1]) || plot[1]===name) return;
    const literal=explicit.exec(plot[2]);
    if (literal) return [plot[1],xy(literal[1],literal[2])];
    const reflect=/^(?:(?:as )?the reflection of|by reflecting) (?:point )?([A-Z]) (?:across|over|in) the ([xy])[- ]axis$/i.exec(plot[2]);
    if (reflect && reflect[1]===name) {
        const [x,y]=point;
        const horizontal=reflect[2].toLowerCase()==='x';
        const axis=horizontal?yAxis:xAxis;
        if (scaled(axis.min)%(scaled(axis.step)/axis.divisions)) return; // The mirror must be a visible grid line.
        return [plot[1],horizontal?[x,-y]:[-x,y]];
    }
    const move=/^(?:(?:as )?the translation of|by translating) (?:point )?([A-Z]) (?:by |(?=\d))(.+)$/i.exec(plot[2]) ||
        /^(?:as )?the image of (?:point )?([A-Z]) after a translation of (.+)$/i.exec(plot[2]);
    const shift=move && move[1]===name && translation(move[2]);
    if (shift) return [plot[1],point.map((v,i)=>v+shift[i])];
}

export function coordinatePlotCopy(item) {
    if (item?.worksheetImport!==true || item.type!=='essay' || typeof item.prompt!=='string' ||
        item.prompt.length>2000 || !Number.isInteger(item.points) || item.points<1 || item.points>9998 ||
        item.parts || item.table || item.variants || item.pin || item.figure || item.rubric || item.bestOf ||
        (item.diagram && (typeof item.diagram.id!=='string' || !/^[a-z0-9-]+$/.test(item.diagram.id)))) return;
    const layout=item.responseLayout;
    if (layout!==undefined && (layout?.owner!==0 || !Array.isArray(layout.fields) ||
        layout.fields.length!==1 || layout.fields[0]?.kind!=='drawing')) return;
    const text=clean(item.prompt);
    const same=shared.exec(text) || both.exec(text);
    const spec=same?[same[1],same[2],same[1],same[2],same[3],same[4]]:separate.exec(text)?.slice(1);
    if (!spec) return;
    const [xmin,xmax,ymin,ymax,step,task]=spec;
    const x=axis('x',xmin,xmax,step,20),y=axis('y',ymin,ymax,step,14);
    if (!x || !y) return;
    const start=fixedPoint.exec(task);
    if (!start || !/^[A-Z]$/.test(start[1])) return;
    const given=xy(start[2],start[3]);
    const result=destination(start[4],start[1],given,x,y);
    if (!result || given.every((v,i)=>v===result[1][i])) return;
    const [label,goal]=result;
    if (item.referenceKey!==undefined) {
        if (typeof item.referenceKey!=='string' || item.referenceKey.length>500) return;
        const key=clean(item.referenceKey);
        if (key) {
            const check=reference.exec(stripGrid(key));
            if (!check || (check[1] && check[1]!==label) || scaled(check[2])!==goal[0] || scaled(check[3])!==goal[1]) return;
        }
    }
    const targets=[given,goal].map(([a,b])=>[a/1000 || 0,b/1000 || 0,1]);
    const copy={type:'figurepoints',labels:start[1]+label,targets,points:item.points,scoring:'point',
        title:'Plot point '+label,prompt:item.prompt,
        graph:{x,y,connect:false,locks:[targets[0].slice(0,2),[null,null]]},
        worksheetImport:true,approved:false,
        sourceWarning:'Check both axes, the fixed point and which coordinates earn credit against the original worksheet.'};
    if (Number.isInteger(item.sourcePage) && item.sourcePage>0) copy.sourcePage=item.sourcePage;
    for (const key of ['sourceLabel','librarySection']) {
        if (typeof item[key]==='string' && item[key].trim()) copy[key]=item[key];
    }
    return validGraphQuestion(copy)?copy:undefined;
}

// Let the teacher try the same initially blank response the learner sees.
// The proposed key is shown separately, only in the teacher's dialog.
export function coordinatePlotPreview(copy,parent,node) {
    const [start,finish]=copy.labels;
    const point=([x,y])=>'('+x+', '+y+')';
    const fixed=start+' is fixed at '+point(copy.targets[0])+'.';
    const answer='Proposed answer for '+finish+' '+point(copy.targets[1]);
    node('h3','Plotting copy · '+copy.points+(copy.points===1?' point':' points'),parent);
    node('p',fixed+' Both coordinates of '+finish+' must be correct.',parent);
    const board=globalThis.FigurePoints;
    const spec=publicGraph(copy);
    const model=node('div',null,parent);
    const sample=node('div');
    board.mount(sample,spec,{initial:board.encode(copy.targets.map(([x,y])=>[x,y]),spec),teacher:true});
    const drawing=sample.querySelector('svg').cloneNode(true);
    drawing.removeAttribute('tabindex');
    drawing.setAttribute('role','img');
    drawing.setAttribute('aria-label',fixed+' '+answer);
    drawing.style.cssText='display:block;width:min(100%,17rem);margin:.25rem auto';
    model.append(drawing);
    node('strong',answer,model);
    const trial=node('details',null,parent);
    node('summary','Try the student grid',trial).style.cssText='cursor:pointer;min-height:44px';
    node('small','Trial moves do not change the model answer.',trial);
    board.mount(trial,spec);
    trial.ontoggle=()=>{model.hidden=trial.open;};
}
