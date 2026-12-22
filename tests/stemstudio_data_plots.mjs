// node tests/stemstudio_data_plots.mjs
import assert from 'node:assert/strict';
import '../assessment/libs/figurepoints.js';
import {graphCredit, publicGraph, validGraphQuestion} from '../javascript/stemstudio-graph-activity.js';
import {classroomTemplates} from '../javascript/stemstudio-classroom-templates.js';
import {dataPlots} from '../javascript/stemstudio-data-plots.js';

const catalog=classroomTemplates();
const plots=new Map();
dataPlots((subject,unit)=>(title,level,topic,objective,prompt,fields)=>{
    assert.ok(!plots.has(subject),subject);
    const entry=catalog.find(row=>row.title===title);
    assert.deepEqual(entry?.question,{title,prompt,...fields},title);
    for (const [key,value] of Object.entries({subject,unit,level,topic,objective})) {
        assert.ok(value && value===entry[key],key);
    }
    plots.set(subject,entry.question);
});
assert.equal(plots.size,19);
assert.deepEqual(new Set(plots.keys()),new Set(catalog.map(row=>row.subject)));

const axis=([label,min,max,step=1,divisions=1])=>({label,min,max,step,divisions});
const checked=new Set();
let inputs=0;
// Derive coordinates from the numbers in the learner prompt, independently
// of targets and locks. g = given, x/y = missing axis, b = both missing.
function check(subject,wording,values,x,y,roles,connect,solve) {
    const item=plots.get(subject);
    assert.ok(item && !checked.has(subject),subject);
    checked.add(subject);
    assert.match(item.prompt,wording);
    const numbers=item.prompt.replaceAll('−','-').match(/[+-]?\d+(?:\.\d+)?/g).map(Number);
    assert.deepEqual(numbers,values,subject+' givens');
    const answers=solve(numbers);
    assert.equal(answers.length,roles.length,subject);
    const locks=answers.map(([a,b],i)=>[roles[i]==='g'||roles[i]==='y'?a:null, roles[i]==='g'||roles[i]==='x'?b:null]);
    const graph={x:axis(x),y:axis(y),locks,connect};
    const labels='ABCDE'.slice(0,answers.length);
    assert.ok(validGraphQuestion(item),subject);
    assert.deepEqual(publicGraph(item),{labels,graph},subject+' public player');
    assert.deepEqual(item.targets,answers.map(([a,b],i)=>[a,b,roles[i]==='b'?2:1]),subject+' key and weights');
    assert.equal(item.scoring,roles.includes('b')?'axis':'point',subject);
    // A non-printable name falls back to "x" or "y" on the paper image.
    for (const scale of [graph.x,graph.y]) assert.match(scale.label,/^[a-zA-Z0-9 .,+/()_%°-]+$/);
    const points=locks.flat().filter(value=>value===null).length;
    assert.ok(points>=2 && roles.includes('g'));
    assert.equal(item.points,points);
    const view=publicGraph(item);
    const initial=FigurePoints.decode('',view);
    assert.deepEqual(initial,answers.map((pair,i)=>roles[i]==='g'?pair:null));
    assert.deepEqual(FigurePoints.decode(FigurePoints.encode(answers,view),view),answers);
    assert.equal(graphCredit(item,initial).earned,0);
    assert.equal(graphCredit(item,answers).earned,points);
    assert.equal(graphCredit(item,answers).total,points);
    // Change one coordinate to a different in-range tick. A wrong free
    // axis costs exactly one point. A changed given must not be accepted.
    locks.forEach((pair,i)=>pair.forEach((lock,d)=>{
        const attempt=structuredClone(answers);
        const {min,max,step,divisions}=d?graph.y:graph.x;
        attempt[i][d]+=attempt[i][d]===max?-step/divisions:step/divisions;
        assert.ok(attempt[i][d]>=min && attempt[i][d]<=max);
        const decoded=FigurePoints.decode(FigurePoints.encode(attempt,view),view);
        if (lock===null) {
            ++inputs;
            assert.deepEqual(decoded,attempt);
            assert.equal(graphCredit(item,decoded).earned,points-1,subject+' '+labels[i]);
        } else assert.equal(decoded,null,subject+' moved a fixed coordinate');
    }));
}

check('Middle school math',/for every/,[2,3,4,9,8],
    ['Blue paint (cups)',0,10,2,2],['Yellow paint (cups)',0,14,2,2],'gyxy',true,
    ([blue,yellow,b,c,d])=>[[blue,yellow],[b,b*yellow/blue],[c*blue/yellow,c],[d,d*yellow/blue]]);
check('Algebra 1 / IM1',/constant rate/,[18,14,2,5,4],
    ['Time since lighting (h)',0,8],['Height (cm)',0,20,2,2],'ggyx',true,([a,b,t,c,d])=>{
        const loss=(a-b)/t;
        return [[0,a],[t,b],[c,a-loss*c],[(a-d)/loss,d]];
    });
check('Geometry / IM2',/90° counterclockwise about the origin/,[2,1,-3,1,-1,-4,90],
    ['East of center (m)',-5,5],['North of center (m)',-5,5],'gbb',false,
    ([x1,y1,x2,y2,x3,y3])=>[[-y1,x1],[-y2,x2],[-y3,x3]]);
check('Algebra 2 / IM3',/8 − \(x − 4\)² \/ 2/,[8,4,2,2,6],
    ['Horizontal distance (m)',0,8],['Height (m)',0,10],'gybyg',false,([h,k,scale,b,d])=>{
        const offset=Math.sqrt(h*scale);
        return [k-offset,b,k,d,k+offset].map(x=>[x,h-(x-k)**2/scale]);
    });
check('Precalculus',/starts at the bottom/,[10,12,8],
    ['Elapsed time (min)',0,8],['Car height (m)',0,24,4,2],'gyyyy',false,
    ([r,h,period])=>[-r,0,r,0,-r].map((a,i)=>[i*period/4,h+a]));
check('Calculus',/net flow into/,[6,2,3,-2,1],
    ['Time (min)',0,6],['Water volume (L)',0,14,2,2],'gyyy',true,([start,dt,...rates])=>{
        let volume=start;
        return [[0,start],...rates.map((rate,i)=>[(i+1)*dt,volume+=rate*dt])];
    });
check('Statistics',/total number finished/,[2,3,5,3,1],
    ['Race time (min)',0,8,2],['Finishers (count)',0,12,2,2],'gyyyy',false,([dt,...counts])=>{
        let total=0;
        return [[0,0],...counts.map((count,i)=>[(i+1)*dt,total+=count])];
    });
check('Financial math',/current balance.*then made/,[500,10,100],
    ['Payments made (count)',0,2],['Balance (dollars)',375,525,25,5],'gyy',false,([debt,pct,pay])=>{
        const after=balance=>balance+balance*pct/100-pay;
        return [[0,debt],[1,after(debt)],[2,after(after(debt))]];
    });
check('Physics',/two westward impulses/,[2,3,4,6,1,1],
    ['Impulses (count)',0,2],['Momentum (kg m/s)',-6,8,2,2],'gyy',false,
    ([m,v,j,k])=>[[0,m*v],[1,m*v-j],[2,m*v-j-k]]);
check('Chemistry',/whole molecules/,[2,1,6,1,2,3,5],
    ['Y atoms added (count)',0,5],['Molecules formed (count)',0,4],'gyyyy',false,
    ([x,y,amount,...added])=>[0,...added].map(n=>[n,Math.floor(Math.min(amount/x,n/y))]));
check('Biology',/seedlings per square meter/,[2,2,4,6,8,6,12,10,18],
    ['Daily light (h)',0,8,2],['Seedlings per square meter',0,10],'gyyy',false,
    ([area,...data])=>data.slice(0,4).map((hours,i)=>[hours,data[4+i]/area]));
check('Physical science',/stays at that temperature/,[20,4,3,2,2,8],
    ['Time (min)',0,8],['Temperature (°C)',0,22,2,2],'gyby',true,([start,r1,b,pause,r2,end])=>{
        const level=start-r1*b;
        return [[0,start],[b,level],[b+pause,level],[end,level-r2*(end-b-pause)]];
    });
check('Earth science',/same instant/,[6,4,12,24,36],
    ['Source distance (km)',0,36,6],['Arrival delay (s)',0,4,1,2],'gyyy',true,
    ([fast,slow,...distances])=>[0,...distances].map(d=>[d,d/slow-d/fast]));
check('Environmental science',/percentage removed/,[1,40,30,2,50,20,3,80,16],
    ['Filter layers (count)',0,3],['Removed (%)',0,100,10,2],'gyyy',false,
    data=>[[0,0],...[0,3,6].map(i=>[data[i],100*(data[i+1]-data[i+2])/data[i+1]])]);
check('Anatomy',/angle swept/,[20,80,1,35,110,2,50,140,3,40,95,4],
    ['Trial number',1,4],['Angle swept (°)',40,100,10,2],'gyyy',false,
    data=>[0,3,6,9].map(i=>[data[i+2],data[i+1]-data[i]]));
check('Astronomy',/divided by the square/,[36,1,36,2,3,6],
    ['Distance (AU)',1,6],['Light reading (units)',0,40,5,5],'gyyy',false,
    ([first,ref,constant,...distances])=>[[ref,first],...distances.map(d=>[d,constant/(d*d)])]);
check('Measurement',/reading minus the known length/,[2,4,6,8,2.1,3.8,6.1,7.9],
    ['Known length (cm)',0,8,2],['Reading error (mm)',-3,3],'gyyy',false,
    data=>data.slice(0,4).map((known,i)=>[known,Math.round(data[i+4]*10)-known*10]));
check('Science',/median/,[2,1,2,1.5,4,3,2,2.5,6,4,8,3,8,4,3,3.5],
    ['Blade length (cm)',0,8,2],['Median fall time (s)',0,5,1,2],'gyyy',false,
    data=>[0,4,8,12].map(i=>[data[i],data.slice(i+1,i+4).sort((a,b)=>a-b)[1]]));
check('Engineering',/same number of teeth/,[12,60,16,36,30],
    ['Driven gear (teeth)',12,40,4],['Driven speed (rpm)',0,70,10,2],'gyxy',false,([n,rpm,b,d,c])=>{
        const rate=n*rpm;
        return [[n,rpm],[b,rate/b],[rate/c,c],[d,rate/d]];
    });

assert.equal(checked.size,plots.size);
assert.equal(inputs,60);
console.log(checked.size+' graph starters, '+inputs+' independently graded coordinates and public givens passed');
