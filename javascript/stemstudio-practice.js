// A relationship defines three unknowns. Each task can use direct data,
// a change in one input, or a missing input expressed as a sum.
export function practice() {
    const list=[];
    let subject,unit;
    const course=(name,chapter)=>{subject=name;unit=chapter;};
    function relation(topic,context,labels,compute,options={}) {
        const names=labels.split('|');
        const {a=[2,4,6,8],b=[3,5,7,9],offset=1}=options;
        const prose=name=>name.replace(/^[A-Z]/,letter=>letter.toLowerCase());
        for (const [index,unknown] of names.entries()) {
            const known=index===0?1:0;
            const changed=index===2?1:2;
            // Keep one given fixed and vary the second. Inverse problems
            // vary a single factor, then derive the dependent value.
            const data=a.map((value,i)=>{
                const x=known===0?a[0]:value;
                const y=known===1?b[0]:b[i];
                return [x,y,compute(x,y)];
            });
            const constant=names[known]+' = '+data[0][known];
            const given=names[changed];
            const objective='Find '+prose(unknown)+' given '+prose(names[known])+' and '+prose(given);
            for (const [level,description,transform] of [
                ['Foundation',given+' = {{value}}',v=>v],
                ['Practice',given+' is '+offset+' more than {{value}} in the indicated units',v=>v-offset],
                ['Challenge',given+' is half the difference between {{value}} and '+offset+' (subtract '+offset+' first)',v=>2*v+offset]
            ]) {
                const title=topic+' · '+unknown+' · '+level;
                const prompt=context+' '+constant+'. '+description+'. Find '+prose(unknown)+'. Enter the numerical value.';
                const variants=data.map(row=>[transform(row[changed]),row[index]].map(n=>Number(n.toFixed(8))).join(',')).join('\n');
                const question={title,prompt,variants,type:'number',number:variants.split('\n')[0].split(',')[1],
                    points:{Foundation:1,Practice:2,Challenge:3}[level]};
                list.push({title,subject,unit,topic,objective,level,question});
            }
        }
    }
    const product=(x,y)=>x*y;
    const sum=(x,y)=>x+y;
    course('Algebra 1 / IM1','Linear relationships');
    relation('Constant rates','A cyclist rides at a constant speed.','Speed (km/h)|Time (h)|Distance (km)',product);
    relation('Unit prices','Each notebook has the same price.','Price per notebook ($)|Number of notebooks|Total price ($)',product);
    relation('Hourly pay','An employee receives regular hourly pay plus a $12 bonus.','Hourly pay ($)|Hours worked|Total pay ($)',(x,y)=>x*y+12);
    relation('Two-step equations','In the equation ax + 7 = b, all values are positive.','Coefficient a|Solution x|Constant b',(x,y)=>x*y+7);
    relation('Direct variation','The dependent variable y varies directly with x.','Constant of variation k|Input x|Output y',product);
    relation('Arithmetic sequences','The common difference of an arithmetic sequence is constant.','First term|Common difference|Sixth term',(x,y)=>x+5*y);
    course('Algebra 1 / IM1','Modeling');
    relation('Slope and intercept','A line has equation y = mx + b and passes through (4, y).','Slope m|Vertical intercept b|Output y',(x,y)=>4*x+y);
    relation('Ticket sales','Child tickets cost $2 and adult tickets cost $6.','Child tickets sold|Adult tickets sold|Revenue ($)',(x,y)=>2*x+6*y);
    relation('Weighted scores','A project counts twice as much as a quiz. The weighted total is the quiz score plus twice the project score.','Quiz score|Project score|Weighted total',(x,y)=>x+2*y);
    course('Geometry / IM2','Area and similarity');
    relation('Rectangle perimeter','A rectangle has two pairs of equal sides.','Base (cm)|Height (cm)|Perimeter (cm)',(x,y)=>2*(x+y));
    relation('Triangle area','The height is perpendicular to the triangle’s base.','Base (cm)|Height (cm)|Area (cm²)',(x,y)=>x*y/2);
    relation('Parallelogram area','Use the perpendicular height of the parallelogram.','Base (m)|Height (m)|Area (m²)',product);
    relation('Trapezoid area','Use the sum of the two parallel bases of a trapezoid.','Sum of bases (cm)|Height (cm)|Area (cm²)',(x,y)=>x*y/2);
    relation('Rhombus diagonals','The diagonals of a rhombus intersect at right angles.','First diagonal (cm)|Second diagonal (cm)|Area (cm²)',(x,y)=>x*y/2);
    relation('Scale drawings','A scale model is enlarged uniformly.','Scale factor|Original length (cm)|New length (cm)',product);
    course('Geometry / IM2','Solid geometry');
    relation('Prism volume','A right prism has a constant cross section.','Base area (cm²)|Height (cm)|Volume (cm³)',product);
    relation('Cylinder volume','For a right circular cylinder, express volume as a multiple of π.','Radius (cm)|Height (cm)|Volume coefficient of π (cm³)',(x,y)=>x*x*y);
    relation('Cone volume','A cone has a circular base. Express volume as a multiple of π.','Radius (cm)|Height (cm)|Volume coefficient of π (cm³)',(x,y)=>x*x*y/3,{a:[3,6,9,12],b:[3,6,9,12]});
    course('Algebra 2 / IM3','Nonlinear functions');
    relation('Quadratic functions','Use y = ax² for positive x and a.','Leading coefficient a|Input x|Output y',(x,y)=>x*y*y);
    relation('Cubic functions','Use y = ax³ for positive x and a.','Leading coefficient a|Input x|Output y',(x,y)=>x*y**3);
    relation('Exponential functions','A quantity doubles each period.','Initial quantity|Periods elapsed|Final quantity',(x,y)=>x*2**y);
    relation('Geometric sequences','A geometric sequence has positive terms and a positive common ratio.','First term|Common ratio|Third term',(x,y)=>x*y*y);
    relation('Inverse variation','The variables x and y satisfy y = k/x.','Input x|Output y|Constant k',product);
    relation('Logarithms','The logarithm of n to base b is p. Both b and p are integers greater than 1.','Base b|Exponent p|Argument n',(x,y)=>x**y,{a:[2,3,4,5],b:[2,3,4,5]});
    course('Physics','Mechanics');
    relation('Newton’s second law','A constant net force accelerates a cart along a straight track. Use magnitudes.','Mass (kg)|Acceleration (m/s²)|Net force (N)',product);
    relation('Linear momentum','A cart moves in the positive direction.','Mass (kg)|Speed (m/s)|Momentum (kg·m/s)',product);
    relation('Kinetic energy','A ball translates without rotating.','Mass (kg)|Speed (m/s)|Kinetic energy (J)',(x,y)=>x*y*y/2);
    relation('Gravitational energy','Take gravitational acceleration as 10 m/s² and measure energy relative to the ground.','Mass (kg)|Height (m)|Potential energy (J)',(x,y)=>10*x*y);
    relation('Impulse','A constant force acts in the direction of motion.','Force (N)|Duration (s)|Impulse (N·s)',product);
    relation('Work','The applied force is constant and parallel to the displacement.','Force (N)|Displacement (m)|Work (J)',product);
    course('Physics','Electricity and waves');
    relation('Resistance','A resistor obeys Ohm’s law.','Current (A)|Resistance (Ω)|Voltage (V)',product);
    relation('Electric power','Consider a DC circuit.','Current (A)|Voltage (V)|Power (W)',product);
    relation('Charge transfer','Current is constant during the interval.','Current (A)|Duration (s)|Charge (C)',product);
    relation('Wave equation','A periodic wave travels in a uniform medium.','Frequency (Hz)|Wavelength (m)|Wave speed (m/s)',product);
    course('Chemistry','Quantitative chemistry');
    relation('Concentration','A solution contains one dissolved solute.','Concentration (mol/L)|Solution volume (L)|Amount of solute (mol)',product);
    relation('Molar mass','Use a pure sample of one substance.','Molar mass (g/mol)|Amount (mol)|Sample mass (g)',product,{a:[18,28,32,44],b:[2,3,4,5]});
    relation('Density','The sample is homogeneous.','Density (g/mL)|Volume (mL)|Mass (g)',product);
    relation('Atomic structure','The mass number counts nucleons in one nucleus.','Number of protons|Number of neutrons|Mass number',sum,{a:[6,7,8,9],b:[6,7,8,9]});
    relation('Yield','A reaction produces a fraction of its theoretical yield.','Theoretical yield (g)|Percent yield (%)|Actual yield (g)',(x,y)=>x*y/100,{a:[20,40,60,80],b:[25,50,75,100]});
    relation('Gas mixtures','Two nonreacting ideal gases share a container.','First partial pressure (kPa)|Second partial pressure (kPa)|Total pressure (kPa)',sum);
    course('Biology','Cells and ecology');
    relation('Magnification','A microscope uses an eyepiece and an objective lens.','Eyepiece magnification|Objective magnification|Total magnification',product,{a:[5,10,15,20],b:[4,10,40,100]});
    relation('Cell division','Every cell divides into two once each generation, with no losses.','Initial cell count|Number of generations|Final cell count',(x,y)=>x*2**y);
    relation('Population density','A species is distributed over a surveyed region.','Density (individuals/km²)|Area (km²)|Population size',product);
    relation('Energy transfer','The next trophic level retains a percentage of the incoming energy.','Incoming energy (kJ)|Efficiency (%)|Retained energy (kJ)',(x,y)=>x*y/100,{a:[100,200,300,400],b:[5,10,15,20]});
    relation('Allele counts','Each diploid organism has two copies of the gene. Count allele A in AA and Aa individuals only.','Number of AA individuals|Number of Aa individuals|Copies of A',(x,y)=>2*x+y);
    course('Statistics','Descriptive statistics');
    relation('Mean and total','Each observation contributes equally to the mean.','Mean|Sample size|Sum of observations',product);
    relation('Range','A sample has a positive range.','Minimum|Range|Maximum',sum);
    relation('Standard scores','An observation is above a population mean of 10.','Standard deviation|Z-score|Observed value',(x,y)=>10+x*y);
    course('Financial math','Personal finance');
    relation('Simple interest','An account pays 5% simple interest annually.','Principal ($)|Time (years)|Interest ($)',(x,y)=>x*y/20,{a:[100,200,300,400],b:[2,3,4,5]});
    relation('Savings','Start with $50 and deposit the same amount each week without interest.','Weekly deposit ($)|Number of weeks|Final balance ($)',(x,y)=>50+x*y);
    return list;
}
