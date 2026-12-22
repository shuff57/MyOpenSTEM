import assert from 'node:assert/strict';
import {practice} from '../javascript/stemstudio-practice.js';

// Read the complete questions the teacher can pick, without importing the
// generator's data. The two triples below each describe the fixed quantities
// implied by the printed Practice and Challenge clues (B, A, A). Foundation
// gives the quantity explicitly. Reconstruct the equation for every seed.
const product=(x,y)=>x*y;
const half=(x,y)=>x*y/2;
const sum=(x,y)=>x+y;
const square=(x,y)=>x*y**2;
const doubling=(x,y)=>x*2**y;
const percent=(x,y)=>x*(y/100);
const exercises={
    'Constant rates':[product,[2.5,18,16],[2.25,18,21]],
    'Unit prices':[product,[24,2.25,3.5],[31,2.25,2]],
    'Hourly pay':[(rate,time)=>12+time*rate,[6.5,15,19],[8.25,18,18]],
    'Two-step equations':[(a,x)=>7+a*x,[8,6,6],[5,13,6]],
    'Direct variation':[product,[6,4.5,3.5],[7.5,6,4.5]],
    'Arithmetic sequences':[(a,d)=>a+d*5,[5,17,12],[4,11,-6]],
    'Slope and intercept':[(m,b)=>b+4*m,[7,3,-2],[-3,-2,1.5]],
    'Ticket sales':[(c,a)=>6*a+2*c,[15,24,24],[22,37,28]],
    'Weighted scores':[(q,p)=>2*p+q,[16,15,14],[16,16,19]],
    'Rectangle perimeter':[(b,h)=>2*b+2*h,[7.5,12,7],[6,9,8]],
    'Triangle area':[half,[7,10,8.5],[12,10,16]],
    'Parallelogram area':[product,[2.4,9,5.6],[4,12,11]],
    'Trapezoid area':[half,[6.5,20,14],[12,24,26]],
    'Rhombus diagonals':[half,[9,16,11],[10,26,17]],
    'Scale drawings':[product,[7.5,3,1.5],[16,3,3]],
    'Prism volume':[product,[9,28,27],[8,48,42]],
    'Cylinder volume':[(r,h)=>h*r*r,[12.5,7,4.5],[12,8,8]],
    'Cone volume':[(r,h)=>r*r*h/3,[9,6,9],[12,6,9]],
    'Quadratic functions':[square,[6,5,2.5],[7,4,3]],
    'Cubic functions':[(a,x)=>x**3*a,[5,4,3],[4,3,2]],
    'Exponential functions':[doubling,[6,21,9],[6,20,24]],
    'Geometric sequences':[square,[2.5,24,30],[3,36,8]],
    'Inverse variation':[product,[8,7.5,6],[6,12,21]],
    'Logarithms':[(b,p)=>Math.pow(b,p),[3,4,3],[4,5,4]],
    'Newton’s second law':[product,[3,2.4,2],[1.5,2.2,3]],
    'Linear momentum':[product,[2.5,1.75,1.25],[2,1.65,2.1]],
    'Kinetic energy':[(m,v)=>0.5*m*v*v,[6,0.4,0.65],[6,0.2,0.3]],
    'Gravitational energy':[(m,h)=>10*h*m,[1.35,1.8,2.5],[2.05,4,3.5]],
    'Impulse':[product,[0.25,18,24],[0.12,30,60]],
    'Work':[product,[3.5,24,18],[5,8,35]],
    'Resistance':[product,[30,0.25,0.3],[8,0.6,0.3]],
    'Electric power':[product,[6,0.375,0.6],[8,0.5,0.5]],
    'Charge transfer':[product,[150,0.45,0.125],[145,0.6,0.4]],
    'Wave equation':[product,[0.8,25,15],[0.9,20,40]],
    'Concentration':[product,[0.25,0.3,0.5],[0.225,0.2,0.15]],
    'Molar mass':[product,[0.25,18,44],[0.75,74,342]],
    'Density':[product,[25,2.4,2.4],[15,2.5,3]],
    'Atomic structure':[sum,[12,8,12],[16,16,16]],
    'Yield':[percent,[85,30,36],[72,40,30]],
    'Gas mixtures':[sum,[35,60,42],[30,45,60]],
    'Magnification':[product,[40,10,15],[20,12,7.5]],
    'Cell division':[doubling,[4,12,10],[4,18,12]],
    'Population density':[product,[9,8,15],[26,6,9]],
    'Energy transfer':[percent,[12,250,300],[12,360,360]],
    'Allele counts':[(AA,Aa)=>Aa+2*AA,[20,18,20],[40,32,29]],
    'Mean and total':[product,[24,9,13.5],[36,15,13]],
    'Range':[sum,[13,-6,-8],[10,-4,-6]],
    'Standard scores':[(sd,z)=>z*sd+10,[1.5,4,3],[1.5,3,6]],
    'Simple interest':[(p,t)=>0.05*p*t,[1.5,450,900],[2.5,360,720]],
    'Savings':[(amount,weeks)=>weeks*amount+50,[8,15,15],[12,21,24]]
};

function feasible(topic,unknown,step,[x,y,z],title) {
    if (['Unit prices','Hourly pay','Simple interest','Savings','Ticket sales'].includes(topic)) {
        assert.ok(Math.abs(z*100-Math.round(z*100))<1e-8,title);
    }
    if (['Population density','Cell division','Ticket sales','Allele counts','Atomic structure'].includes(topic)) {
        assert.ok(Number.isInteger(z) && z>0,title);
    }
    if (topic==='Arithmetic sequences' && step===1 && unknown>0) {
        // The inverse exercise counts seats in a 27-seat row. The forward
        // exercise starts from a share of 36 counters. Check every term.
        const capacity=unknown===1?27:36;
        for (let i=0;i<6;i++) {
            const count=x+i*y;
            assert.ok(Number.isInteger(count) && count>=0 && count<=capacity,title+' term '+(i+1)+' = '+count);
        }
    }
    if (topic==='Parallelogram area' && step===2 && unknown===1) assert.ok(y<7,title);
    if (topic==='Parallelogram area' && step===2 && unknown===2) assert.ok(y<10,title);
    if (topic==='Population density' && step===1 && unknown>0) assert.ok(y>=7,title);
    if (topic==='Savings' && step>0 && unknown===1) assert.ok(y>4,title);
    if (topic==='Logarithms') assert.ok([x,y].every(v=>Number.isInteger(v) && v>1),title);
    if (['Yield','Energy transfer'].includes(topic)) assert.ok(y>0 && y<=100 && z<=x,title);
}

export function checkPractice(records) {
    const unique=new Set();
    assert.equal(records.length,450);
    assert.deepEqual(new Set(records.map(t=>t.topic)),new Set(Object.keys(exercises)));
    for (const [topic,[solve,...clues]] of Object.entries(exercises)) {
        const group=records.filter(t=>t.topic===topic);
        assert.equal(group.length,9,topic);
        const names=[0,3,6].map(i=>group[i].title.split(' · ')[1]);
        for (let unknown=0;unknown<3;unknown++) {
            const keys=new Set(),versions=new Set();
            for (const [step,level] of ['Foundation','Practice','Challenge'].entries()) {
                const {title,level:actual,question:q}=group[unknown*3+step];
                assert.equal(actual,level);
                assert.equal(q.title,title);
                assert.equal(q.points,step+1);
                assert.equal(q.tolerance,'0');
                assert.equal(q.type,'number');
                const given=unknown===2?1:2;
                const fixed=unknown===0?1:0;
                const [story,ending]=q.prompt.split(names[given]+' = {{value}}.');
                assert.equal(ending?.toLowerCase(),' find '+names[unknown].toLowerCase()+'. enter the numerical value.',title);
                assert.doesNotMatch(story,/half the difference|in the indicated units|\{\{value\}\}/);
                if (topic==='Work') assert.match(story,/same direction as the displacement/);
                if (topic==='Arithmetic sequences' && step===1 && unknown===1)
                    assert.match(story,/Each row .*27 seats.*first row, 10 are reserved.*unreserved seats by row/);
                const constant=step ? clues[step-1][unknown] : Number(story.split(names[fixed]+' = ')[1]?.slice(0,-2));
                assert.ok(Number.isFinite(constant),title);
                const rows=q.variants.split('\n').map(pair=>pair.split(',').map(Number));
                assert.equal(rows.length,4);
                assert.equal(new Set(rows.map(row=>row[0])).size,4);
                assert.equal(new Set(rows.map(row=>row[1])).size,4);
                assert.ok(rows.some(([value,key])=>value!==key),title);
                keys.add(rows.map(row=>row[1]).join(','));
                unique.add(q.variants);
                for (const [value,key] of rows) {
                    versions.add([value,key].join(','));
                    const data=[];
                    data[unknown]=key;
                    data[given]=value;
                    data[fixed]=constant;
                    const [x,y,z]=data;
                    assert.ok(Math.abs(solve(x,y)-z)<1e-9,title+' '+data);
                    feasible(topic,unknown,step,data,title);
                }
            }
            assert.equal(keys.size,3,topic);
            assert.equal(versions.size,12,topic);
        }
    }
    assert.equal(unique.size,records.length);
}

if (process.argv[1]?.endsWith('stemstudio_practice.mjs')) {
    checkPractice(practice());
    console.log('50 relationships, 450 question sets, 1,800 versions checked');
}
