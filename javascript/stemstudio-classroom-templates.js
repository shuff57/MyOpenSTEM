import {dataPlots} from './stemstudio-data-plots.js?v=1';
import {reasoningTemplates} from './stemstudio-reasoning.js?v=2';
import {extensionTopics} from './stemstudio-extension-topics.js?v=3';

// Each call builds a fresh set of ordinary Studio questions. No template-only
// renderer, saved user images or extra import step is needed.
const number = (value, tolerance = 0) => ({type:'number', number:String(value), tolerance:String(tolerance)});
const expression = (expression, variables='x') => ({type:'numfunc', expression, variables});
const part = (prompt, fields, points=1) => ({prompt, points, ...fields});
const onFigure = (value, x, y, width=23) => ({...number(value), pin:{x,y,width}});
const pinned = (prompt, value, x, y) => part(prompt, onFigure(value,x,y));
const multipart = (...parts) => ({type:'multipart', parts, points:parts.reduce((sum,p)=>sum+p.points,0)});
const cell = (answer, options) => options ? {answer, options:[...options]} : {answer:String(answer)};
const table = (...rows) => ({
    type:'table', table:{rows, exact:true}, points:rows.flat().filter(c=>typeof c==='object').length
});
const choose = (correct, wrong1, wrong2, wrong3) => ({type:'choices', correct, wrong1, wrong2, wrong3});
const selectAll = (correct, correct2, wrong1, wrong2) => ({type:'multans', correct, correct2, wrong1, wrong2});
function match(...pairs) {
    const fields={type:'matching', points:pairs.length};
    pairs.forEach(([item,answer],i)=>{
        fields['item'+(i+1)]=item;
        fields['match'+(i+1)]=answer;
    });
    return fields;
}
const place = (labels, targets, max=6) => ({
    type:'figurepoints', labels, min:-max, max, targets:targets.map(([x,y])=>[x,y,1]),
    scoring:'point', points:targets.length
});
// These are ordinary editable verSHion drawings. Ship the student version
// with its parameters so selecting a starter requires no network render.
// Generate the matching images with util/studio_template_renders.mjs.
const classroomDrawings = {
    'cladogram': {shape:'diagonal'},
    'coordinate-grid': {
        xmin:-6,xmax:6,ymin:-6,ymax:6,equations:'y = 2x + 1',eq_labels:false,
        show_answers:false,grid:'Light',line_width:'Thick'
    },
    'sequences-series': {
        task:'Continue',terms:false,explicit:false,title:'Arithmetic sequence',
        point_values:true,label_size:'Large'
    },
    'venn-diagram': {totals:false},
    'map-scale': {lengths:'1',show_answers:true,title:'Worked scale example',label_size:'Large'},
    'limits-discontinuities': {
        ask_at:'', ask_left:false, ask_right:false, ask_two:false, ask_value:false, show_answers:false
    },
    'climate-graph': {
        title:'Monthly climate at a sample station', place:'Sample station',
        data:'2, 190\n3, 160\n6, 130\n10, 90\n14, 70\n17, 55\n19, 40\n18, 55\n16, 85\n11, 125\n6, 170\n3, 195'
    }
};
const illustrated = (id,alt) => Object.hasOwn(classroomDrawings,id)
    ? {id:'starter-'+id,source:id,params:{...classroomDrawings[id]},alt} : {id,alt};
const locate = (id, alt, x, y, rx, ry) => ({
    type:'figuretarget', targetImage:{id,alt}, zones:[{x,y,rx,ry,credit:100}]
});
function varying(pairs) {
    return {...number(pairs[0][1]), variants:pairs.map(row=>row.join(',')).join('\n')};
}

// Include response modes in search, so a teacher can find e.g. a chemistry
// table or a graphing activity without knowing the exact title.
const modes = {
    multipart:'multipart', table:'table graded cells', matching:'matching', multans:'select all',
    choices:'multiple choice', figurepoints:'interactive graph plotting points', figuregrid:'interactive grid',
    figuretriangle:'interactive triangle', figuretarget:'interactive mark a location', plantcell:'interactive 3D plant cell',
    numfunc:'algebraic expression', chemeqn:'chemical equation', number:'number'
};

export function classroomTemplates() {
    const entries=[];
    function course(subject, unit) {
        return (title, level, topic, objective, prompt, fields, diagram) => {
            const question={title,prompt,points:1,...fields};
            if (diagram) question.diagram=diagram;
            const description=[modes[question.type],question.variants?'randomized variants':'',diagram?'figure diagram':'',
                question.pin || question.parts?.some(p=>p.pin)?'answer on figure':'',
                question.parts?.map(p=>p.prompt).join(' '),question.table?.rows[0].join(' ')].filter(Boolean).join(' ');
            entries.push({subject,unit,title,level,topic,objective,description,question});
        };
    }

    const middle=course('Middle school math','Ratios, data and shapes');
    middle('Recipe batches','Foundation','Equivalent ratios','Scale two ingredients together',
        'One batch needs 3 cups of oats and 2 cups of raisins. Complete the table using the same recipe.',
        table(['Batches','Oats (cups)','Raisins (cups)'],['2',cell(6),cell(4)],
            [cell(4),'12',cell(8)],['6',cell(18),cell(12)]));
    middle('Getting to school','Practice','Bar charts','Turn frequencies into percentages',
        'Each student chose one way of getting to school. Use the bar chart to answer both questions.',
        multipart(part('How many students took part?',number(30)),
            part('What percentage walked or biked? Enter the number before the percent sign.',number(50))),
        illustrated('bar-chart','Students who walk, ride in a car, take the bus or bike number 12, 9, 6 and 3 respectively.'));
    middle('Design a garden bed','Challenge','Area and perimeter','Find a rectangle that satisfies two constraints',
        'Adjust the sides to make a rectangular garden with an area of 24 square units and a perimeter of 20 units.',
        {type:'figuregrid',grid:[4,11,9,4],solution:[4,10,8,4],points:2,partial:true,showMeasurements:false,
            criteria:[{measure:'area',weight:1,tolerance:0},{measure:'perimeter',weight:1,tolerance:0}]});
    middle('Signed distances','Practice','Integers','Relate changes in elevation to signed numbers',
        'A lift starts 6 m below street level, rises 9 m and then descends 4 m. Use street level as zero.',
        multipart(part('Elevation after the rise, in meters',number(3)),part('Final elevation, in meters',number(-1)),
            part('Total distance traveled, in meters',number(13))));
    middle('A quarter of the tickets','Foundation','Percentages','Calculate the remainder after a percentage is sold',
        'A club sells 25% of its {{value}} tickets. How many tickets remain?',
        varying([[48,36],[60,45],[84,63],[120,90]]));
    middle('Books on loan','Foundation','Fractions of a set','Use a shaded fraction to split a whole into two groups',
        'The bar represents all 60 books in a classroom library. Purple sections represent books on loan. Each section represents the same number of books.',
        multipart(pinned('Books on loan',45,39,15),pinned('Books still in the library',15,80,15)),
        illustrated('fraction-models','A bar has four equal sections. The first three are purple and the last is white.'));
    middle('Compare snack prices','Practice','Unit rates','Compare differently sized packages using a price per item',
        'Each box holds identical snack bars. Compute the cost per bar in dollars. A loose bar costs 0.75 dollars. Decide whether buying the box costs less per bar.',
        table(['Box','Bars','Box cost (dollars)','Cost per bar (dollars)','Cheaper per bar?'],
            ['A','6','3.60',cell(0.6),cell('Yes',['Yes','No'])],['B','8','6.40',cell(0.8),cell('No',['Yes','No'])],
            ['C','12','9.00',cell(0.75),cell('No',['Yes','No'])]));
    middle('Regroup a hundred','Foundation','Place value','Exchange a hundred for tens without changing the total',
        'Trade one flat worth 100 for ten rods worth 10 each. Keep the other blocks. How many rods do you have now?',
        onFigure(14,80,77),
        illustrated('base-ten-blocks','The model shows 247 using two flats, four rods and seven unit cubes.'));

    const im1=course('Algebra 1 / IM1','Linear relationships');
    im1('Find the intercepts','Practice','Graphing lines','Plot the two intercepts of a line in standard form',
        'On the line 2x + 3y = 12, place A at the x-intercept and B at the y-intercept.',
        place('AB',[[6,0],[0,4]],8));
    im1('Book a rehearsal room','Practice','Linear models','Write and evaluate a linear cost function',
        'A rehearsal room costs 12 dollars to book plus 8 dollars per hour. Use h for the number of hours.',
        multipart(part('Write the cost in dollars as an expression in h.',expression('12+8h','h')),
            part('What does a five-hour booking cost in dollars?',number(52)),
            part('How many hours can the group book for exactly 76 dollars?',number(8))));
    im1('Water tank readings','Foundation','Rate of change','Interpolate and extrapolate a constant rate',
        'A tank fills at a constant rate. Fill in the missing readings and times.',
        table(['Time (min)','Water (L)'],['0','12'],['2','22'],['3',cell(27)],[cell(6),'42'],['10',cell(62)]));
    im1('Which points satisfy the inequality?','Practice','Inequalities','Check points on both sides of a boundary',
        'Select all points that satisfy y ≥ 2x − 1.',
        selectAll('(1, 1)','(−2, 0)','(0, −2)','(3, 4)'));
    im1('Two trail maps','Challenge','Systems of equations','Find and interpret the intersection of two linear models',
        'Two hikers follow the same trail. In t hours their distances from the trailhead are 2 + 4t and 8 + 2t kilometers.',
        multipart(part('After how many hours do they meet?',number(3)),part('How far from the trailhead do they meet, in kilometers?',number(14)),
            part('Which feature of a distance–time graph gives the walking speed?',choose('Slope','Vertical intercept','Horizontal intercept','Distance between the lines'))));
    im1('The missing input and output','Practice','Function notation','Use a relationship between a function input and output to solve for both',
        'A machine triples its input and subtracts 4. Its output is 10 more than its input. Fill both ovals for this pair.',
        multipart(pinned('Input',7,17,56),pinned('Output',17,83,56)),
        illustrated('mapping-diagram','An empty oval labeled Input on the left and an empty oval labeled Output on the right.'));
    im1('Read a line in both directions','Foundation','Reading coordinates','Find an input from an output and an output from an input',
        'Use the blue line to complete the two coordinate pairs. Each tick on either axis represents one unit.',
        multipart(pinned('Missing x-coordinate in (x, 5)',2,82,22),
            pinned('Missing y-coordinate in (−2, y)',-3,17,65)),
        illustrated('coordinate-grid','A straight line crosses the y-axis at 1 and rises two units for each unit to the right.'));
    const patterns=course('Algebra 1 / IM1','Patterns and sequences');
    patterns('Add or multiply?','Practice','Patterns','Distinguish arithmetic and geometric sequences and continue each one',
        'Each sequence adds a fixed amount or multiplies by a fixed factor. Identify the pattern and enter its next term.',
        table(['First four terms','Pattern','Next term'],
            ['3, 7, 11, 15',cell('Arithmetic',['Arithmetic','Geometric']),cell(19)],
            ['3, 6, 12, 24',cell('Geometric',['Arithmetic','Geometric']),cell(48)],
            ['64, 32, 16, 8',cell('Geometric',['Arithmetic','Geometric']),cell(4)]));

    const geometry=course('Geometry / IM2','Angles and measurement');
    geometry('Angles on parallel lines','Practice','Transversals','Use corresponding and supplementary angles',
        'Lines m and n are parallel. The angle above m and to the right of t is 65°. Enter each missing measure in degrees.',
        multipart(pinned('Above m, left of t',115,36,24),pinned('Below m, left of t',65,31,43),
            pinned('Above n, right of t',65,63,56),pinned('Below n, right of t',115,54,78)),
        illustrated('parallel-lines','Transversal t rises to the right through parallel horizontal lines m above n.'));
    geometry('Pack a rectangular prism','Practice','Solid figures','Distinguish volume from total surface area',
        'Find how much this closed box holds and how much material covers its six faces. Ignore seams.',
        multipart(pinned('Volume in cubic centimeters',60,44,43),pinned('Surface area in square centimeters',94,44,65)),
        illustrated('prism','Rectangular prism, 5 cm long, 3 cm deep and 4 cm tall.'));
    geometry('An L-shaped floor plan','Challenge','Area and perimeter','Construct a composite shape with two prescribed measurements',
        'Move the sides of the L-shaped floor plan. Make its area 75 square units and its perimeter 40 units.',
        {type:'figuregrid',grid:[4,7,8,12,13,3],solution:[3,8,8,13,13,3],points:3,partial:true,showMeasurements:false,
            criteria:[{measure:'area',weight:2,tolerance:0},{measure:'perimeter',weight:1,tolerance:0}]});
    geometry('A symmetric roof truss','Challenge','Triangle construction','Use the midpoint of a base and the area formula',
        'Move B to make an isosceles triangle with AB = BC and area 24 square units. The base AC is 8 units long.',
        {type:'figuretriangle',triangle:{base:8,offset:2,height:4},solution:{offset:4,height:6},
            criteria:[{measure:'offset',weight:1,tolerance:0},{measure:'area',weight:1,tolerance:0}],
            points:2,partial:true,showMeasurements:false});
    geometry('Reflect a triangle','Practice','Transformations','Reflect three vertices across the y-axis',
        'Reflect (−4, 1), (−1, 4) and (2, −3) across the y-axis. Plot the images as A, B and C in that order.',
        place('ABC',[[4,1],[1,4],[-2,-3]]));
    geometry('Wrap a cylinder','Challenge','Solid figures','Separate lateral area from the two circular ends',
        'Find the area of the label around the curved side and the total surface area of this closed can. Enter each coefficient of π in cm².',
        multipart(pinned('Curved side only',24,44,43),pinned('Entire can',42,44,62)),
        illustrated('cylinder','Right cylinder with a radius of 3 cm and a height of 4 cm.'));
    geometry('Scale copies of a triangle','Practice','Similarity','Compare how length and area change under a dilation',
        'A triangle has perimeter 18 cm and area 12 cm². Each row describes a separate dilation of the original triangle. The scale factor multiplies side lengths.',
        table(['Scale factor','Perimeter (cm)','Area (cm²)'],
            ['2',cell(36),cell(48)],['0.5',cell(9),cell(3)],[cell(3),'54',cell(108)]));
    geometry('Classify triangles by angle','Foundation','Interior angles','Find a missing interior angle and classify the whole triangle',
        'Each row gives two interior angles of a triangle. Enter the remaining angle in degrees. Use all three angles to classify the triangle.',
        table(['Angle A (°)','Angle B (°)','Angle C (°)','Triangle type'],
            ['48','62',cell(70),cell('Acute',['Acute','Right','Obtuse'])],
            ['90','37',cell(53),cell('Right',['Acute','Right','Obtuse'])],
            ['20','35',cell(125),cell('Obtuse',['Acute','Right','Obtuse'])]));

    const im3=course('Algebra 2 / IM3','Functions and inverses');
    im3('A parabola from its vertex','Practice','Quadratic functions','Connect vertex form to graph coordinates',
        'For y = (x − 2)² − 4, plot the vertex as V and the two x-intercepts as A and B from left to right.',
        place('VAB',[[2,-4],[0,0],[4,0]]));
    im3('Reverse a function','Practice','Inverse functions','Write an inverse and evaluate it',
        'Let f(x) = 3x − 7. Undo the operations in reverse order.',
        multipart(part('Write the inverse as an expression in x.',expression('(x+7)/3')),
            part('Find the input that gives an output of 20.',number(9))));
    im3('Growth or decay?','Foundation','Exponential functions','Classify exponential functions and extract percent change',
        'For each function of x, choose growth or decay and enter the positive percentage change per step.',
        table(['Function','Change','Percent'],['80(1.2)ˣ',cell('Growth',['Growth','Decay']),cell(20)],
            ['50(0.75)ˣ',cell('Decay',['Growth','Decay']),cell(25)],
            ['12(1.05)ˣ',cell('Growth',['Growth','Decay']),cell(5)]));
    im3('Combine two functions','Challenge','Composition','Compare the order in function composition',
        'Let f(x) = x² + 1 and g(x) = 2x − 3. Give each answer as an expression in x.',
        multipart(part('Find f(g(x)).',expression('(2x-3)^2+1')),part('Find g(f(x)).',expression('2x^2-1'))));
    im3('Match the logarithms','Foundation','Logarithms','Evaluate logarithms with positive and negative results',
        'Match each logarithm to its value.',match(['log₂(8)','3'],['log₅(1)','0'],['log₃(1/9)','−2'],['log₄(2)','1/2']));
    im3('A product on the complex plane','Challenge','Complex numbers','Use the coordinates of two complex numbers to calculate their product',
        'The diagram shows z, w and their sum. Multiply z by w. Write the product as a + bi and enter the two coefficients.',
        multipart(pinned('Real part a',-5,75,65),pinned('Imaginary coefficient b',1,75,84)),
        illustrated('complex-plane','Complex plane with z at (3, 2), w at (−1, 1) and their sum at (2, 3).'));
    im3('Counting real roots','Practice','Quadratic functions','Use the discriminant to count distinct real roots',
        'For each equation ax² + bx + c = 0, calculate b² − 4ac. Then enter the number of distinct real roots. Count a repeated root once.',
        table(['Equation','Discriminant','Distinct real roots'],
            ['x² − 6x + 9 = 0',cell(0),cell(1)],['x² + 2x − 8 = 0',cell(36),cell(2)],
            ['2x² + 3x + 5 = 0',cell(-31),cell(0)]));
    im3('Sum beyond the plotted terms','Challenge','Arithmetic series','Use a finite series to extend the plotted pattern',
        'Continue the arithmetic sequence shown. Enter the sum of its first 20 terms, starting at n = 1.',
        onFigure(230,77,80),
        illustrated('sequences-series','The graph shows the first eight terms of a sequence, from a₁ = 2 to a₈ = 9 in steps of 1.'));

    const precalc=course('Precalculus','Trigonometry and vectors');
    precalc('The unit circle at quarter turns','Foundation','Unit circle','Read sine and cosine as coordinates',
        'Use the unit circle to complete both coordinates at each angle in radians.',
        table(['Angle','cos θ','sin θ'],['0','1',cell(0)],['π/2',cell(0),cell(1)],
            ['π',cell(-1),'0'],['3π/2',cell(0),cell(-1)]));
    precalc('Model a tide','Challenge','Sinusoidal models','Recover the midline, amplitude and period from consecutive extrema',
        'A sinusoidal tide reaches a maximum of 8 m at noon and its next minimum of 2 m at 6 p.m.',
        multipart(part('Midline height in meters',number(5)),part('Amplitude in meters',number(3)),
            part('Period in hours',number(12))));
    precalc('Vector addition on a grid','Practice','Vectors','Represent vector sums using head-to-tail addition',
        'Plot A at (−3, 2). Add the vector ⟨5, 3⟩ to A to locate B. Then add ⟨1, −6⟩ to B to locate C.',
        place('ABC',[[-3,2],[2,5],[3,-1]]));
    precalc('Angles in the same direction','Practice','Radian measure','Recognize coterminal angles measured in radians',
        'Select all angles coterminal with π/3.',selectAll('7π/3','−5π/3','4π/3','−π/3'));
    precalc('The axes of an ellipse','Practice','Conic sections','Find the vertices and co-vertices of an ellipse',
        'For x²/25 + y²/9 = 1, place A and B at the left and right vertices, then C and D at the top and bottom co-vertices.',
        place('ABCD',[[-5,0],[5,0],[0,3],[0,-3]]));
    precalc('Reflections around the unit circle','Practice','Reference angles','Use symmetry to find standard angles in other quadrants',
        'Start at P on the unit circle for each transformation. Give the new angle measured counterclockwise from the positive x-axis, between 0° and 360°.',
        multipart(pinned('Reflect P across the y-axis. Enter the angle in degrees.',150,22,28),
            pinned('Rotate P half a turn about the origin. Enter the angle in degrees.',210,22,60)),
        illustrated('unit-circle','Point P is in quadrant I on the unit circle at 30 degrees.'));
    precalc('Dot products and angles','Challenge','Vectors','Determine the angle type using the sign of a dot product',
        'Find the dot product of each vector pair. Classify the smaller angle between them, between 0° and 180°.',
        table(['Vector u','Vector v','u · v','Angle type'],
            ['(3, 4)','(−4, 3)',cell(0),cell('Right',['Acute','Right','Obtuse'])],
            ['(1, 2)','(3, −1)',cell(1),cell('Acute',['Acute','Right','Obtuse'])],
            ['(1, −2)','(0, 4)',cell(-8),cell('Obtuse',['Acute','Right','Obtuse'])]));
    precalc('Area inside an ellipse','Practice','Conic sections','Read the two semiaxes from an ellipse and find its area',
        'An ellipse with semiaxes a and b has area πab. Use the ellipse shown. Express its area as a multiple of π and enter just the coefficient.',
        onFigure(15,79,73),
        illustrated('conic-sections','Ellipse centered at (1, −1), with horizontal vertices (−4, −1) and (6, −1) and vertical co-vertices (1, 2) and (1, −4).'));
    precalc('Arc length from a central angle','Practice','Radian measure','Convert degrees to radians and use arc length',
        'A circle has radius 6 cm. Find the length of the arc subtended by a central angle of {{value}}°. Write the length as a multiple of π cm and enter only the coefficient.',
        varying([[45,1.5],[60,2],[90,3],[150,5]]));

    const calculus=course('Calculus','Rates and accumulation');
    calculus('A tangent line at x = 2','Practice','Derivatives','Differentiate a polynomial and construct its tangent line',
        'For f(x) = x³ − 2x, find the tangent line at x = 2.',
        multipart(part('Give f′(x) as an expression in x.',expression('3x^2-2')),
            part('Find the slope at x = 2.',number(10)),part('Write the tangent line’s y-value as an expression in x.',expression('10x-16'),2)));
    calculus('A jump at the origin','Practice','One-sided limits','Distinguish a one-sided limit from a function value',
        'Let f(x) = x + 2 for x below 0 and f(x) = 4 − x for x at or above 0.',
        multipart(part('Find the limit as x approaches 0 from the left.',number(2)),
            part('Find the limit as x approaches 0 from the right.',number(4)),
            part('What happens to the two-sided limit at 0?',choose('It does not exist.','It equals 2.','It equals 3.','It equals 4.'))));
    calculus('Estimate an integral','Challenge','Riemann sums','Compare left and right endpoint sums on unequal intervals',
        'An increasing function has f(0) = 1, f(2) = 3 and f(5) = 7. Estimate its integral from 0 to 5 using the intervals [0, 2] and [2, 5].',
        multipart(part('Left endpoint sum',number(11)),part('Right endpoint sum',number(27)),
            part('Which estimate is the upper bound?',choose('Right endpoint sum','Left endpoint sum','Both estimates','Neither estimate'))));
    calculus('Motion with a reversal','Practice','Definite integrals','Distinguish displacement from total distance',
        'A cart moves at +3 m/s for 4 seconds, then at −2 m/s for 3 seconds. The change in velocity is instantaneous.',
        multipart(part('Net displacement in meters',number(6)),part('Total distance traveled in meters',number(18))));
    calculus('An initial value','Challenge','Antiderivatives','Recover a function from its derivative and one known value',
        'Given f′(x) = 6x − 4 and f(0) = 5, write f(x) as an expression in x.',expression('3x^2-4x+5'));
    calculus('Shaded rectangles under a parabola','Practice','Riemann sums','Evaluate a left endpoint sum from a graph',
        'For f(x) = 1 + x², use the four shaded rectangles on [0, 2]. What is their combined area? Use the left endpoint of each interval.',
        onFigure(3.75,45,25),
        illustrated('riemann-sums','Four equal-width rectangles with bases from x = 0 to x = 2 meet the parabola at each left endpoint.'));
    calculus('Accumulation from a rate table','Challenge','Net change','Integrate a piecewise constant rate to find a changing volume',
        'A tank starts with 10 liters. Its net rate is constant on each time interval. A negative rate means the tank is losing liquid. Include the sign on each change.',
        table(['Time interval (min)','Net rate (L/min)','Change (L)','Volume at end (L)'],
            ['0 to 2','3',cell(6),cell(16)],['2 to 5','−2',cell(-6),cell(10)],['5 to 9','0.5',cell(2),cell(12)]));
    calculus('Signs of the derivative','Practice','Derivatives','Use sample points to determine intervals of increase and decrease',
        'Suppose f′(x) = (x + 1)(x − 2). Evaluate the derivative at each test point and use its sign to describe f on the indicated interval.',
        table(['Interval','Test x','Derivative at test x','Behavior of f'],
            ['x < −1','−3',cell(10),cell('Increasing',['Increasing','Decreasing'])],
            ['−1 < x < 2','0',cell(-2),cell('Decreasing',['Increasing','Decreasing'])],
            ['x > 2','3',cell(4),cell('Increasing',['Increasing','Decreasing'])]));
    calculus('A removable discontinuity','Foundation','Limits','Read a two-sided limit and an isolated function value',
        'Use the blue curve and blue circles near x = −2. A hollow circle is excluded and a filled circle is included.',
        multipart(pinned('Limit of f(x) as x approaches −2',1,79,63),
            pinned('Function value f(−2)',3,79,80)),
        illustrated('limits-discontinuities','Near x = −2 the curve approaches the hollow point (−2, 1) from both sides. A filled point lies at (−2, 3).'));

    const stats=course('Statistics','Data and probability');
    stats('Compare two surveys','Practice','Relative frequency','Compare proportions when sample sizes differ',
        'Students chose one of two events. Fill in the totals and the percentage who chose music.',
        table(['Group','Music','Art','Total','Music (%)'],['A','18','12',cell(30),cell(60)],
            ['B','21',cell(19),'40',cell(52.5)]));
    stats('What changes with an outlier?','Practice','Center and spread','Identify statistics affected by an extreme value',
        'The data are 2, 4, 4, 6, 8. Replace 8 with 80. Select all statistics that increase.',
        selectAll('Mean','Range','Median','Mode'));
    stats('Exactly one club','Challenge','Venn diagrams','Use mutually exclusive regions to calculate conditional probabilities',
        'The diagram represents a class survey. Use only students who chose exactly one activity for the second question.',
        multipart(part('How many chose exactly one activity?',number(21)),
            part('Of those students, what fraction chose music? Give a decimal rounded to the nearest thousandth.',number(0.571,0.0005))),
        illustrated('venn-diagram','Music only 12, both music and sport 5, sport only 9, neither 4.'));
    stats('Sampling the whole school','Foundation','Sampling','Identify a simple random sample',
        'A principal wants a simple random sample of 50 students. Which plan gives every group of 50 the same chance?',
        choose('Use a random draw without replacement from the full roster.','Survey the first 50 arrivals.',
            'Ask for 50 volunteers.','Choose one classroom and survey everyone in it.'));
    stats('Study hours and high scores','Foundation','Scatterplots','Count data points that meet two simultaneous conditions',
        'How many students studied more than 6 hours and scored above 80? Count the plotted dots. The orange line is a trend line.',
        onFigure(3,77,66),
        illustrated('scatterplot','Hours studied and scores are (1,52), (2,55), (2.5,61), (3,60), (4,68), (4.5,71), (5,70), (6,79), (6.5,77), (7,85), (8,88) and (9,93).'));
    stats('Check a prediction model','Practice','Residuals','Interpret signed residuals as overestimates and underestimates',
        'Subtract predicted from observed to find each residual. Decide whether the prediction was too high, too low or exact.',
        table(['Observed','Predicted','Residual','Prediction'],
            ['19','24',cell(-5),cell('Too high',['Too high','Too low','Exact'])],
            ['32','26',cell(6),cell('Too low',['Too high','Too low','Exact'])],
            ['41','41',cell(0),cell('Exact',['Too high','Too low','Exact'])]));
    stats('Scores at or above 80','Practice','Histograms','Combine bins and find a relative frequency',
        'Each histogram bin includes its left endpoint and excludes its right endpoint. What percentage of all scores are at least 80? Enter the number before the percent sign.',
        onFigure(25,82,22),
        illustrated('histogram','From 50 through 100, the five ten-point bins have frequencies 2, 5, 8, 4 and 1, in order.'));

    const finance=course('Financial math','Personal finance');
    finance('Two discounts in a row','Practice','Percent change','Apply successive discounts to the current price',
        'A jacket costs 80 dollars. A store reduces the price by 25%, then takes 10% off the reduced price. Ignore tax.',
        multipart(part('Price after the first discount, in dollars',number(60)),part('Final price in dollars',number(54)),
            part('Overall discount as a percentage of the original price',number(32.5))));
    finance('Model a savings goal','Foundation','Budgeting','Use regular deposits to reach a target',
        'You have 35 dollars and save 15 dollars each week. There are no fees or interest. Complete the table.',
        table(['Weeks','Savings (dollars)'],['1',cell(50)],['4',cell(95)],[cell(7),'140'],[cell(11),'200']));
    finance('A change in fixed costs','Practice','Break-even analysis','Recalculate break-even sales after a change in fixed costs',
        'Use the business shown in the chart. Fixed costs increase by 1,200 dollars and the selling price and variable cost per unit stay the same. How many units must the business now sell to break even?',
        onFigure(600,78,87),
        illustrated('break-even','Original fixed costs are 6,000 dollars, selling price is 20 dollars per unit and variable cost is 8 dollars per unit. The original break-even point is 500 units.'));
    finance('From gross pay to take-home pay','Practice','Earnings','Relate hourly pay, gross pay and deductions',
        'Each row shows a different employee. Use the hourly rate in that row for every hour worked. Subtract the listed deductions from gross pay to find take-home pay.',
        table(['Hours','Hourly rate ($)','Gross pay ($)','Deductions ($)','Take-home pay ($)'],
            ['12','15',cell(180),'27',cell(153)],['7.5','20',cell(150),cell(15),'135'],
            [cell(15),'12','180','30',cell(150)]));
    finance('Principal in the first two payments','Practice','Amortization','Read a repayment schedule and separate principal from interest',
        'How much of the first two repayments combined goes toward the principal of this loan? Use the amounts displayed and give your answer in dollars to the nearest cent.',
        onFigure(1576.75,76,14,30),
        illustrated('loan-amortisation','A loan starts at 20,000 dollars. Repayments are 886.41 dollars. Interest is 100.00 in period 1 and 96.07 in period 2. The balance after period 2 is 18,423.25 dollars.'));

    addScience(course);
    dataPlots(course);
    reasoningTemplates(course);
    entries.push(...extensionTopics());
    return entries;
}

function addScience(course) {
    const physics=course('Physics','Motion and energy');
    physics('Read a position–time graph','Practice','Motion graphs','Use slope to describe motion in two intervals',
        'A cart moves along a straight track. Read the position–time graph.',
        multipart(part('What is the position at 7 seconds, in meters?',number(20)),
            part('Find the average velocity from 4 to 8 seconds, in m/s.',number(4)),
            part('What does the final horizontal segment mean?',choose('The cart is at rest.','The cart is speeding up.',
                'The cart is back at the origin.','The cart is moving backward.'))),
        illustrated('motion-graphs','Position versus time. The curve rises to (4 s, 8 m), follows a line to (8 s, 24 m), levels off at (12 s, 32 m) and stays horizontal until 15 s.'));
    physics('Energy on a roller coaster','Challenge','Conservation of energy','Find kinetic energy from a change in height',
        'A 2 kg cart starts from rest at A. Ignore friction and use g = 10 m/s². Find its kinetic energy in joules at B and D.',
        multipart(pinned('Point B',600,38,29),pinned('Point D',700,78,32)),
        illustrated('roller-coaster','Track heights above the same reference level are A 40 m, B 10 m, C 25 m and D 5 m.'));
    physics('Find the first trough','Foundation','Waves','Locate the first minimum on a displacement graph',
        'Mark the bottom of the first trough to the right of the origin.',
        locate('waves','A sinusoidal wave starts at zero and rises. Its crests occur at 1 m and 5 m. Distance increases to the right.',43,71,5,6));
    physics('Voltage drops in series','Practice','Circuits','Relate resistance, current and potential difference',
        'The wires and battery are ideal. For the first three answers use the circuit as drawn.',
        multipart(pinned('Total resistance in ohms',12,24,12),pinned('Circuit current in amperes',1,52,63),
            pinned('Voltage across R₂ in volts',4,78,12),
            part('If a wire breaks next to R₃, what happens to the current through R₁?',
                choose('It drops to zero.','It stays the same.','It doubles.','It reverses direction.'))),
        {id:'circuit-diagram',alt:'A 12 V battery supplies R₁ of 2 Ω, R₂ of 4 Ω and R₃ of 6 Ω in series.',allowPartialPins:true});
    physics('Spring extension','Challenge','Elastic energy','Use Hooke’s law and calculate stored energy',
        'A 10 N weight stretches the spring by 0.20 m from its unloaded length. The spring obeys Hooke’s law.',
        multipart(part('Spring constant in N/m',number(50)),part('Elastic potential energy stored in joules',number(1))),
        illustrated('spring','The same vertical spring before and after a load extends it by x.'));
    physics('Impulse during a bounce','Challenge','Momentum and impulse','Relate signed momentum and impulse during one-dimensional collisions',
        'Take rightward as positive. For each cart, calculate the missing entries using momentum p = mv and impulse J = final momentum minus initial momentum. Keep the signs.',
        table(['Cart','Mass (kg)','Initial velocity (m/s)','Final velocity (m/s)','Initial p (kg·m/s)','Final p (kg·m/s)','J (N·s)'],
            ['A','2','3','−1',cell(6),cell(-2),cell(-8)],['B','0.5','−4','6',cell(-2),cell(3),cell(5)],
            ['C','3','2',cell(0),'6','0',cell(-6)]));
    const circuits=course('Physics','Electricity and waves');
    circuits('Three parallel branches','Practice','Circuits','Find the branch currents and check the power drawn from an ideal source',
        'Three resistors are connected in parallel across an ideal 12 V battery. Complete the branch readings and the totals for the battery. Ignore wire resistance.',
        table(['Branch','Resistance (Ω)','Current (A)','Power (W)'],
            ['A','4',cell(3),cell(36)],['B','6',cell(2),cell(24)],['C','12',cell(1),cell(12)],
            ['Battery','—',cell(6),cell(72)]));

    const chemistry=course('Chemistry','Atoms and reactions');
    chemistry('Protons, neutrons and electrons','Practice','Atomic structure','Use mass number and charge to count particles',
        'Use the atomic numbers and mass numbers to complete the table. Include the effect of each ion’s charge.',
        table(['Species','Atomic number','Mass number','Protons','Neutrons','Electrons'],
            ['Na⁺','11','23',cell(11),cell(12),cell(10)],['Cl⁻','17','35',cell(17),cell(18),cell(18)],
            ['O','8','18',cell(8),cell(10),cell(8)]));
    chemistry('Count atoms in a formula','Foundation','Chemical formulas','Apply subscripts outside parentheses and coefficients',
        'Count every atom represented in each row. Enter zero for an element that is absent.',
        table(['Formula','Ca atoms','C atoms','O atoms','H atoms'],
            ['CaCO₃',cell(1),cell(1),cell(3),cell(0)],['2 Ca(OH)₂',cell(2),cell(0),cell(4),cell(4)]));
    chemistry('Forming aluminum oxide','Practice','Conservation of atoms','Write a balanced chemical equation',
        'Balance Al + O₂ → Al₂O₃. Enter the full equation with the smallest whole-number coefficients.',
        {type:'chemeqn',equation:'4Al + 3O2 -> 2Al2O3'});
    chemistry('Symbols and ion charges','Practice','Ions','Write element symbols with correct capitalization and ion charges',
        'Supply the neutral element symbol and the formula for the indicated ion. Capitalization matters.',
        table(['Element','Charge','Symbol','Ion formula'],['Magnesium','2+',cell('Mg'),cell('Mg2+')],
            ['Chlorine','1−',cell('Cl'),cell('Cl-')],['Potassium','1+',cell('K'),cell('K+')]));
    chemistry('A second pH reading','Challenge','Acids and bases','Interpret a difference on a logarithmic pH scale',
        'Compare the displayed reading to a second sample with pH 6.62. Use the definition of pH in terms of hydrogen ion activity.',
        multipart(part('How many pH units lower is the displayed reading?',number(2)),
            part('By what factor is the hydrogen ion activity greater in the displayed sample?',number(100))),
        illustrated('ph-reading','Digital pH meter displaying 4.62.'));
    chemistry('Mark the nucleus','Foundation','Atomic structure','Locate the nucleus in a shell diagram',
        'Mark the center of the region that contains the protons and neutrons.',
        locate('bohr-model','A shell diagram with two concentric rings of electrons and a compact cluster of particles at the center.',50,50,10,10));
    chemistry('Density by water displacement','Practice','Density','Use paired cylinder readings to find the density of a solid',
        'Two marbles with combined mass 7.8 g are fully submerged. Read the bottom of each meniscus. Compute density using the combined volume displaced by the marbles.',
        multipart(pinned('Initial reading in mL',4,50,55),pinned('Reading with both marbles in mL',6,50,41),
            part('Density in g/mL',number(3.9))),
        {...illustrated('volume-by-displacement','Two graduated cylinders. The initial liquid level is 4 mL. With the marbles the level is 6 mL.'),allowPartialPins:true});
    chemistry('Read a titration curve','Challenge','Acids and bases','Relate the equivalence point to a one-to-one reaction',
        'The acid reacts with sodium hydroxide in a one-to-one mole ratio. The base concentration is 0.100 mol/L. Use the marked equivalence point to find how much acid was originally present.',
        multipart(pinned('Volume of base at equivalence in mL, to the nearest mL',25,25,19),
            pinned('Initial amount of acid in millimoles',2.5,77,66)),
        illustrated('titration-curve','The pH increases as sodium hydroxide is added. A vertical guide from the equivalence point is halfway between 20 and 30 mL.'));

    const biology=course('Biology','Cells and ecology');
    biology('Water pressure in a plant cell','Practice','Cell structure','Identify structures responsible for turgor and support',
        'Select the large compartment that stores water and the rigid outer layer that resists its pressure.',
        {type:'plantcell',targets:['vacuole','wall'],points:2,partial:true});
    biology('Two energy transformations','Practice','Cell structure','Connect photosynthesis and respiration to organelles',
        'In the 3D cell, select the organelle that captures light for photosynthesis and the one that produces most ATP during aerobic respiration.',
        {type:'plantcell',targets:['chloroplast','mitochondrion'],points:2,partial:true});
    biology('Read a cladogram','Practice','Evolution','Recognize a pair that shares the most recent branch point',
        'Trace the branches from the root at the bottom to the species at the top. Which pair shares the most recent common ancestor?',
        choose('Human and chimp','Gorilla and chimp','Human and orangutan','Gorilla and orangutan'),
        illustrated('cladogram','A rooted tree. The first split separates orangutan, then gorilla branches off. The remaining branch ends in human and chimp.'));
    biology('A one-trait cross','Challenge','Inheritance','Connect genotype probabilities to phenotype counts',
        'A tall plant with genotype Tt is crossed with a short plant with genotype tt. T is completely dominant. Predict the expected results for 80 offspring.',
        multipart(part('Expected number of tall offspring',number(40)),part('Expected number with genotype TT',number(0)),
            part('Genotype of a tall offspring from this cross',choose('Tt','TT','tt','Either TT or Tt'))));
    biology('Cell functions','Foundation','Organelles','Match organelles to their primary functions',
        'Match each cell structure to the function it carries out.',
        match(['Ribosome','Builds proteins'],['Cell membrane','Regulates movement into and out of the cell'],
            ['Golgi apparatus','Sorts and packages proteins'],['Nucleus','Contains most of the cell’s DNA']));
    biology('Allele counts in a population','Practice','Inheritance','Calculate allele counts from observed genotypes',
        'Each of 50 diploid plants has two copies of a gene. How many copies of each allele does each genotype contribute to the population? Enter zero where appropriate.',
        table(['Genotype','Plants','Copies of A','Copies of a'],
            ['AA','18',cell(36),cell(0)],['Aa','24',cell(24),cell(24)],['aa','8',cell(0),cell(16)],
            ['Total','50',cell(60),cell(40)]));
    biology('Matter in two cell processes','Practice','Photosynthesis and respiration','Compare reactants and products in two net equations',
        'In the simplified net equations for photosynthesis and aerobic respiration of glucose, identify whether each substance is consumed or produced.',
        table(['Substance','Photosynthesis','Aerobic respiration'],
            ['Carbon dioxide',cell('Consumed',['Consumed','Produced']),cell('Produced',['Consumed','Produced'])],
            ['Oxygen',cell('Produced',['Consumed','Produced']),cell('Consumed',['Consumed','Produced'])],
            ['Glucose',cell('Produced',['Consumed','Produced']),cell('Consumed',['Consumed','Produced'])]));
    biology('Time spent in interphase','Foundation','Cell cycle','Distinguish interphase from division in a cell cycle',
        'Interphase includes G1, S and G2. How many hours of the cell cycle shown are spent in interphase?',
        onFigure(23,84,14),
        illustrated('cell-cycle','This 24-hour cycle includes 11 hours in G1, 8 hours in S, 4 hours in G2 and 1 hour in M.'));

    const physical=course('Physical science','Matter and energy');
    physical('Will it float?','Practice','Density','Calculate density and predict buoyancy',
        'Each solid, uniform block is placed in a liquid with density 1.0 g/cm³. Ignore surface tension. Find each density and predict whether the block floats or sinks.',
        table(['Block','Mass (g)','Volume (cm³)','Density (g/cm³)','Outcome'],
            ['A','30','50',cell(0.6),cell('Floats',['Floats','Sinks'])],
            ['B','81','30',cell(2.7),cell('Sinks',['Floats','Sinks'])]));
    physical('Changes of state','Foundation','Phase changes','Identify changes between solid, liquid and gas',
        'Match each change of state with an example.',
        match(['Condensation','Water droplets form on a cold glass.'],['Freezing','Liquid water forms ice.'],
            ['Evaporation','A puddle dries in the sun.'],['Melting','An ice cube turns to liquid water.']));
    physical('Balanced forces','Practice','Net force','Relate zero net force to constant velocity',
        'A cart is already moving to the right. The forces on it balance throughout the next five seconds. Select all true statements.',
        selectAll('Its acceleration is zero.','Its velocity stays constant.','It comes to a stop.','It reverses direction.'));
    physical('A block at rest','Practice','Net force','Use balanced forces to relate the normal force, weight and mass',
        'A block rests on a level table. Earth pulls down on it with a force of 49 N. These two arrows represent all the forces on the block. Use g = 9.8 N/kg.',
        multipart(pinned('Magnitude of the upward normal force in newtons',49,25,25),
            pinned('Mass of the block in kilograms',5,75,76)),
        illustrated('free-body-diagram','A dot has two equally long force arrows. The normal force points up and the gravitational force points down.'));
    physical('Timing a wave train','Practice','Waves','Use the number of complete cycles in an interval to find frequency and speed',
        'For each wave, divide the number of complete cycles by elapsed time to find frequency. Multiply frequency by wavelength for wave speed.',
        table(['Cycles','Time (s)','Wavelength (m)','Frequency (Hz)','Speed (m/s)'],
            ['12','3','2',cell(4),cell(8)],['15','6','4',cell(2.5),cell(10)],['18','3','0.5',cell(6),cell(3)]));
    physical('Energy of a swinging pendulum','Challenge','Conservation of energy','Convert a change in gravitational potential energy into kinetic energy',
        'Release a 1.5 kg bob from rest at the raised position, h = 0.80 m above the lowest point. Assume no energy is lost and use g = 10 m/s².',
        multipart(pinned('Kinetic energy at the bottom in joules',12,19,58),
            pinned('Speed at the bottom in m/s',4,80,84)),
        illustrated('pendulum','A pendulum swings from a raised position on the right to the lowest point, a vertical drop of h.'));

    const earth=course('Earth science','Earth systems');
    earth('Read the rock record','Practice','Relative dating','Place events in sequence from geological evidence',
        'Undisturbed layers from bottom to top are shale, sandstone and limestone. A fault cuts both the shale and sandstone and ends at the base of the undisturbed limestone. Assume the limestone formed after faulting.',
        multipart(part('Which rock formed first?',choose('Shale','Sandstone','Limestone','All formed together')),
            part('When did faulting occur?',choose('After sandstone and before limestone','Before the shale','After the limestone','Before the sandstone and after the shale'))));
    earth('Plate boundaries','Foundation','Plate tectonics','Match relative plate motion with a boundary type',
        'Match each plate motion to its boundary type.',match(['Move apart','Divergent'],['Move toward one another','Convergent'],
            ['Slide horizontally past one another','Transform']));
    earth('Elevation from contours','Practice','Topography','Interpolate heights between contour lines',
        'Each trail runs from the starting contour to the next contour uphill or downhill. Use the map’s contour interval and assume a constant slope along each trail. Estimate each hiker’s elevation after walking the distance shown.',
        table(['Start (m)','Direction','Trail length (m)','Walked (m)','Elevation (m)'],
            ['20','Uphill','100','30',cell(23)],['40','Uphill','60','45',cell(47.5)],['60','Downhill','80','48',cell(54)]),
        illustrated('topo-contours','A hill with contour lines at 20, 30, 40, 50 and 60 m. The contour interval is 10 m.'));
    earth('Growth of new ocean floor','Challenge','Plate tectonics','Combine two rates of seafloor spreading and convert units',
        'The left plate moves 2 cm per year away from the ridge and the right plate moves 3 cm per year away. The arrows show direction only. Assume both rates stay constant for 2 million years.',
        multipart(pinned('Distance the left plate travels in kilometers',40,25,27),
            pinned('Distance the right plate travels in kilometers',60,75,27),
            part('Total width of new ocean floor in kilometers',number(100))),
        {...illustrated('plate-boundaries','At a mid-ocean ridge, the left plate moves left and the right plate moves right as magma rises between them.'),allowPartialPins:true});
    earth('Earthquake arrival times','Practice','Seismic waves','Relate the difference in arrival times to a common travel distance',
        'In a simplified model both waves start together and take the same path. The P wave travels at 6 km/s and the S wave at 3 km/s. Enter times in seconds from the start.',
        table(['Distance (km)','P arrival (s)','S arrival (s)','S minus P (s)'],
            ['30',cell(5),cell(10),cell(5)],['90',cell(15),'30',cell(15)],
            [cell(180),'30',cell(60),cell(30)]));
    earth('Length of a river on a map','Foundation','Map scale','Convert map distance to ground distance',
        'A student traces a river for 7.6 cm on a map with the scale shown. What is the corresponding ground distance in meters?',
        onFigure(3800,76,39),
        illustrated('map-scale','The map scale is 1 to 50,000. One centimeter on the map represents 500 meters.'));
    earth('Layers of lake sediment','Practice','Sedimentation','Convert a long-term accumulation rate between units',
        'A sediment layer grows at a constant rate of 0.4 mm per year. Ignore compaction and erosion. How thick is the layer in centimeters after {{value}} years?',
        varying([[250,10],[375,15],[600,24],[1000,40]]));

    const environment=course('Environmental science','Ecosystems and climate');
    environment('Follow energy through a food web','Foundation','Food webs','Trace direct transfers of energy between organisms',
        'The fox’s trophic level depends on the path through the web. Follow the arrows from food to consumer. Select all organisms from which the fox receives energy directly.',
        selectAll('Rabbit','Frog','Grasshopper','Grass'),
        illustrated('food-web','Grass feeds rabbit and grasshopper. Grasshopper feeds frog. Arrows from rabbit and frog end at fox.'));
    environment('Compare seasonal rainfall','Practice','Climate graphs','Extract and compare seasonal totals using a climate graph',
        'Use the monthly rainfall row. Treat December, January and February as winter, and June, July and August as summer.',
        multipart(part('Winter precipitation in millimeters',number(545)),part('Summer precipitation in millimeters',number(150)),
            part('How many millimeters wetter is winter than summer?',number(395))),
        illustrated('climate-graph','Rainfall in millimeters from January through December is 190, 160, 130, 90, 70, 55, 40, 55, 85, 125, 170 and 195.'));
    environment('Water balance in a reservoir','Challenge','Water cycle','Track inputs and losses in a closed water budget',
        'A reservoir holds 900 cubic meters of water. During a week, rain adds 65 m³, a stream adds 110 m³, evaporation removes 40 m³ and an outlet removes 90 m³. No other water enters or leaves.',
        multipart(part('Net change in volume in cubic meters',number(45)),part('Final volume in cubic meters',number(945))));
    environment('Two energy paths to the fox','Practice','Energy transfer','Compare energy transfer through food chains of different lengths',
        'The fox’s trophic level depends on the path. Its row shows its position in the longest chain. For each path, start with 5,000 kJ in the grass and transfer 10% of the energy at every arrow.',
        multipart(pinned('Energy reaching the fox through the rabbit in kJ',50,84,13),
            pinned('Energy reaching the fox through the grasshopper and frog in kJ',5,84,81)),
        illustrated('food-web','An arrow goes from grass to rabbit and another from rabbit to fox. A second path goes from grass to grasshopper to frog to fox.'));
    environment('Carbon stored in a forest','Practice','Carbon cycle','Compare uptake and release in a simple annual carbon budget',
        'Each forest plot gains carbon through photosynthesis and loses carbon through respiration. Ignore other transfers. For each year subtract release from uptake and classify the net change.',
        table(['Year','Uptake (kg C)','Release (kg C)','Net change (kg C)','Carbon stock'],
            ['1','100','78',cell(22),cell('Increases',['Increases','Decreases','Unchanged'])],
            ['2','50','80',cell(-30),cell('Decreases',['Increases','Decreases','Unchanged'])],
            ['3','40','40',cell(0),cell('Unchanged',['Increases','Decreases','Unchanged'])]));
    environment('Waste kept out of a landfill','Practice','Resource use','Calculate the fraction of total waste that is recycled or composted',
        'All material goes to exactly one of the three destinations. For each collection, add the masses and calculate the percent kept out of the landfill.',
        table(['Recycled (kg)','Composted (kg)','Landfill (kg)','Total (kg)','Diverted (%)'],
            ['20','10','70',cell(100),cell(30)],['18','6','16',cell(40),cell(60)],
            ['20','30','30',cell(80),cell(62.5)]));
    environment('Cool and wet months','Practice','Climate graphs','Read two scales and combine conditions on monthly observations',
        'Use the monthly table below the graph. How many months have both a mean temperature below 10 °C and at least 100 mm of rainfall?',
        onFigure(5,78,89),
        illustrated('climate-graph','From January to December the temperatures in °C are 2, 3, 6, 10, 14, 17, 19, 18, 16, 11, 6, 3. Rainfall in mm is 190, 160, 130, 90, 70, 55, 40, 55, 85, 125, 170, 195.'));
    environment('Harvesting rainwater','Practice','Water cycle','Apply collection efficiency to runoff from a roof',
        'Each millimeter of rainfall delivers 1 liter per square meter. A 40 m² roof collects 90% of the water in a large empty tank. How many liters enter the tank during {{value}} mm of rainfall?',
        varying([[5,180],[8,288],[12,432],[20,720]]));

    const anatomy=course('Anatomy','Human body systems');
    anatomy('The path of blood','Practice','Circulation','Trace blood between the heart, lungs and body',
        'Match each heart chamber to its role in circulation.',
        match(['Right atrium','Receives blood returning from the body'],['Right ventricle','Pumps blood toward the lungs'],
            ['Left atrium','Receives blood returning from the lungs'],['Left ventricle','Pumps blood into the aorta']));
    anatomy('Organ systems','Foundation','Structure and function','Classify organs by the system that performs the named function',
        'Choose the body system for each organ and function.',
        table(['Organ','Function','System'],['Stomach','Begins protein digestion',cell('Digestive',['Respiratory','Digestive','Urinary'])],
            ['Lungs','Exchange gases',cell('Respiratory',['Respiratory','Digestive','Urinary'])],
            ['Kidneys','Produce urine',cell('Urinary',['Respiratory','Digestive','Urinary'])]));
    anatomy('Where gases move','Practice','Respiration','Predict gas movement at the alveoli',
        'During normal gas exchange in the lungs, select all statements that describe net movement.',
        selectAll('Oxygen moves from alveoli to blood.','Carbon dioxide moves from blood to alveoli.',
            'Oxygen moves from blood to alveoli.','Carbon dioxide moves from alveoli to blood.'));
    anatomy('Organ numbers and functions','Foundation','Structure and function','Connect organ locations with their functions',
        'Use the numbered body map. Enter the number of the organ that carries out each function.',
        multipart(pinned('Pumps blood through the body',3,73,63),pinned('Exchanges gases with the air',2,73,77),
            pinned('Absorbs most nutrients from digested food',7,73,91)),
        illustrated('body-map','The key lists 1 brain, 2 lungs, 3 heart, 4 liver, 5 stomach, 6 kidneys, 7 small intestine and 8 large intestine.'));
    anatomy('Blood vessels in two circuits','Practice','Circulation','Compare oxygen content and flow direction in the pulmonary and systemic circuits',
        'For each vessel in normal adult circulation, identify the direction of flow relative to the heart and the relative oxygen content of the blood.',
        table(['Vessel','Flow relative to heart','Oxygen content'],
            ['Aorta',cell('Away',['Toward','Away']),cell('Higher',['Higher','Lower'])],
            ['Pulmonary artery',cell('Away',['Toward','Away']),cell('Lower',['Higher','Lower'])],
            ['Pulmonary vein',cell('Toward',['Toward','Away']),cell('Higher',['Higher','Lower'])],
            ['Vena cava',cell('Toward',['Toward','Away']),cell('Lower',['Higher','Lower'])]));
    anatomy('Voltage changes in a neuron','Challenge','Nervous system','Read the resting, peak and minimum potentials on a graph',
        'Use the membrane potential graph. Give both differences as positive magnitudes in millivolts.',
        multipart(pinned('Rise from the resting level to the peak',110,74,12),
            pinned('Distance below the resting level at the lowest point',10,74,30)),
        illustrated('action-potential','The trace starts at −70 mV, peaks at +40 mV and dips to −80 mV before returning to rest.'));
    anatomy('Blood flow in a heart model','Practice','Circulation','Relate stroke volume and beats per minute to flow rate',
        'A classroom model pumps 70 mL per beat. At {{value}} beats per minute, how many liters pass through the model in one minute?',
        varying([[60,4.2],[70,4.9],[80,5.6],[90,6.3]]));

    const astronomy=course('Astronomy','Stars and orbits');
    astronomy('Compare stellar temperatures','Practice','Hertzsprung–Russell diagram','Interpret a reversed temperature axis and a logarithmic luminosity axis',
        'Use the plotted stars. The horizontal axis shows surface temperature and the vertical axis shows luminosity.',
        multipart(part('Which of these stars is hottest?',choose('Sirius B','Sun','Vega','Betelgeuse')),
            part('Which of these stars is dimmest in luminosity?',choose('Proxima Centauri','Sun','Sirius A','Rigel'))),
        illustrated('hr-diagram','Surface temperature decreases from left to right. The four comparison stars run left to right as Sirius B, Vega, Sun and Betelgeuse. From top to bottom the comparison stars include Rigel, Sirius A, Sun and Proxima Centauri.'));
    astronomy('Light across the solar system','Practice','Distance and time','Convert a light travel time between minutes and seconds',
        'A radio signal travels at 300,000 km/s in space. A probe is 90,000,000 km from Earth. Ignore the motion of both bodies.',
        multipart(part('One-way signal time in seconds',number(300)),
            part('Round-trip time in minutes if the probe replies immediately',number(10))));
    astronomy('Phases of the Moon','Foundation','Lunar cycle','Relate lunar phases to the visible sunlit fraction',
        'Match each phase to the sunlit fraction of the visible disk. For the quarter phases, also decide whether that fraction is increasing or decreasing.',
        match(['New Moon','Almost none'],['First quarter','Half and increasing'],
            ['Full Moon','Almost all'],['Third quarter','Half and decreasing']));
    astronomy('A model lunar month','Practice','Lunar cycle','Relate a fraction of a phase cycle to elapsed time',
        'Use a model in which the eight phases shown are equally spaced in time and one full cycle lasts 28 days. The new Moon occurs on day 0. On which day does the last quarter occur?',
        onFigure(21,73,12),
        illustrated('moon-seasons','Starting at the new Moon on the left, move counterclockwise through first quarter below, full Moon on the right, and last quarter above.'));
    astronomy('Distance from stellar parallax','Practice','Stellar distances','Use an inverse relationship to convert parallax angles to distances',
        'Distance in parsecs equals 1 divided by the parallax in arcseconds. For this table use 3.26 light-years per parsec. Fill in the missing measurements.',
        table(['Star','Parallax (arcsec)','Distance (pc)','Distance (light-years)'],
            ['A','0.5',cell(2),cell(6.52)],['B',cell(0.2),'5',cell(16.3)],['C','0.1',cell(10),cell(32.6)]));
    astronomy('Orbital periods around the Sun','Practice','Kepler’s laws','Use a power law to connect a semimajor axis and an orbital period',
        'For this solar system model use P² = a³, with P in Earth years and a in astronomical units. Complete the table with positive values.',
        table(['Orbit','a (AU)','a³','P (years)'],
            ['A','4',cell(64),cell(8)],['B','9',cell(729),cell(27)],['C',cell(16),cell(4096),'64']));
    astronomy('Giants in a star sample','Practice','Hertzsprung–Russell diagram','Compute the share of a plotted sample in two stellar classes',
        'Use only the eight stars in the diagram’s key. What percentage are classified as either giants or supergiants? Enter the number before the percent sign.',
        onFigure(37.5,83,64),
        illustrated('hr-diagram','Sun, Sirius A, Vega and Proxima Centauri are main-sequence stars. Rigel and Betelgeuse are supergiants. Aldebaran is a giant. Sirius B is a white dwarf.'));
    astronomy('Wavelength shift of a spectral line','Challenge','Spectra','Find the fractional shift relative to a rest wavelength',
        'A spectral line with rest wavelength 500 nm is observed at {{value}} nm. Find its redshift z by dividing the increase in wavelength by the rest wavelength. Enter a decimal.',
        varying([[505,0.01],[510,0.02],[525,0.05],[550,0.1]]));

    const measurement=course('Measurement','Tools and units');
    measurement('Metric lengths','Foundation','Conversions','Convert exactly among meters, centimeters and millimeters',
        'Fill in equivalent lengths without rounding.',
        table(['Meters','Centimeters','Millimeters'],['1.25',cell(125),cell(1250)],
            [cell(0.08),'8',cell(80)],[cell(2.4),cell(240),'2400']));
    measurement('Read the liquid level','Practice','Graduated cylinders','Identify the bottom of a concave meniscus on a magnified scale',
        'Mark the lowest point of the curved liquid surface in the enlarged view on the right.',
        locate('lab-apparatus','A graduated cylinder with a magnified scale of 20 to 24 mL. In the inset the liquid surface curves downward toward its middle.',83,39,5,3));
    measurement('Area from a scale drawing','Challenge','Scale factors','Apply a linear scale factor to both dimensions',
        'A plan uses a scale of 1 cm for every 3 m. The rectangle shown is measured in centimeters.',
        multipart(pinned('Actual length AB in meters',30,33,62),pinned('Actual width BC in meters',18,68,62),
            pinned('Actual area in square meters',540,50,35)),
        illustrated('rectangle','A rectangular plan with AB measuring 10 cm and BC measuring 6 cm.'));
    measurement('Elapsed time on a lab clock','Practice','Time intervals','Calculate elapsed times across a minute or hour boundary',
        'Each reading is a time on the same day in hours, minutes and seconds. Find the elapsed time in seconds and convert it to decimal minutes.',
        table(['Start','Finish','Elapsed seconds','Decimal minutes'],
            ['09:58:30','10:00:00',cell(90),cell(1.5)],['10:12:45','10:15:00',cell(135),cell(2.25)],
            ['11:59:40','12:03:10',cell(210),cell(3.5)]));
    measurement('Reading a Celsius scale','Foundation','Instrument scales','Distinguish a scale division from the instrument reading',
        'Use the enlarged thermometer on the right. Read the spacing of the marks before estimating the liquid level.',
        multipart(pinned('Degrees Celsius between neighboring marks',1,72,15),
            pinned('Temperature to the nearest whole degree Celsius',23,72,87)),
        illustrated('temperature-reading','There are ten equal intervals from 20 to 30 °C. The liquid ends about a third of an interval above the third mark after 20.'));
    measurement('Correct a balance offset','Practice','Instrument calibration','Remove a constant zero error from a mass measurement',
        'An empty balance reads 0.4 g. This offset stays constant. An object on the balance gives a reading of {{value}} g. Find the corrected mass in grams.',
        varying([[7.4,7],[10.2,9.8],[22.9,22.5],[48.5,48.1]]));

    const science=course('Science','Scientific investigations');
    science('Design a fair ramp test','Practice','Variables and controls','Identify a controlled comparison',
        'A class tests whether ramp height affects how far a cart rolls along a level floor. Select all quantities to keep fixed.',
        selectAll('The cart used','The floor surface','The ramp height','The measured rolling distance'));
    science('Analyze repeated trials','Foundation','Data quality','Summarize repeated observations with mean and range',
        'Each row shows rolling distances in centimeters from three trials. Complete the missing statistics.',
        table(['Ramp','Trial 1','Trial 2','Trial 3','Mean','Range'],['A','13','14','18',cell(15),cell(5)],
            ['B','21','19','20',cell(20),cell(2)]));
    science('Check a claim with data','Challenge','Evidence and reasoning','Distinguish a supported result from an unsupported generalization',
        'A class released the same cart from two ramp heights onto a level floor. From 10 cm, it rolled 45, 51 and 48 cm along the floor. From 30 cm, it rolled 79, 86 and 83 cm. Which conclusion do these data support?',
        choose('In these trials the cart rolled farther from the higher ramp.','Doubling the height always doubles the distance.',
            'All carts will travel the same distance from 30 cm.','The type of floor has no effect on distance.'));
    science('Random assignment in a sleep study','Practice','Experimental design','Identify comparison groups and explain random assignment',
        'All 60 students in this study usually sleep fewer than eight hours a night. Assign two thirds at random to the eight-hour sleep group. The remaining students keep their usual sleep schedules.',
        multipart(pinned('Number in the eight-hour group',40,19,22),pinned('Number in the usual-sleep group',20,85,22),
            part('Why use random assignment?',choose('To reduce systematic differences between the groups',
                'To ensure identical test scores','To increase the number of participants','To let each student choose a group'))),
        {...illustrated('experiment-flow','Sixty students are assigned to eight hours of sleep on the left or their usual sleep on the right. The outcome is the test score.'),allowPartialPins:true});
    science('Investigate insulation','Foundation','Variables and controls','Identify changed, measured and controlled quantities in a fair test',
        'Students wrap identical cups in different insulating materials. They use the same volume of water at the same starting temperature and record each cup’s final temperature after 10 minutes. Classify each quantity.',
        table(['Quantity','Role in the test'],
            ['Insulation material',cell('Changed',['Changed','Measured outcome','Held fixed'])],
            ['Water volume',cell('Held fixed',['Changed','Measured outcome','Held fixed'])],
            ['Temperature after 10 minutes',cell('Measured outcome',['Changed','Measured outcome','Held fixed'])],
            ['Starting temperature',cell('Held fixed',['Changed','Measured outcome','Held fixed'])]));
    science('Evidence of rearranged particles','Practice','Particle models','Recognize changes in particle groupings while counting individual atoms',
        'Each letter represents an atom. Connected pairs represent molecules. Compare the two models.',
        multipart(pinned('Number of molecules containing two A atoms before the change',2,25,27),
            pinned('Number of molecules containing both A and B after the change',4,75,78),
            part('Which count stays the same?',choose('The total number of A atoms',
                'The number of A–A pairs','The number of B–B pairs','The number of A–B pairs'))),
        {...illustrated('science-comparison','Before, two pairs are A joined to A and two are B joined to B. After, four pairs are A joined to B.'),allowPartialPins:true});
    science('Time one oscillation','Foundation','Repeated measurements','Determine a period by timing several complete cycles',
        'A student times 20 complete swings of a pendulum. Each swing goes out and back. Together they take {{value}} seconds. What is the mean time per complete swing in seconds?',
        varying([[24,1.2],[30,1.5],[36,1.8],[42,2.1]]));

    const engineering=course('Engineering','Design constraints');
    engineering('Balance a lever','Practice','Moments','Balance opposing torques about a fulcrum',
        'Find the downward effort in newtons needed to balance the level lever. Ignore the lever’s weight.',
        {...number(100),pin:{x:66,y:22,width:22}},
        illustrated('lever','A 300 N load acts 0.5 m left of the fulcrum. The effort acts 1.5 m to the right.'));
    engineering('Gear reductions','Practice','Gear trains','Use tooth counts to determine speed and direction',
        'Two external gears mesh directly. The 12-tooth driver rotates clockwise at 180 rpm. The driven gear has 36 teeth.',
        multipart(part('Speed of the driven gear in rpm',number(60)),
            part('Direction of the driven gear, viewed from the same side',choose('Counterclockwise','Clockwise','Stationary','Alternating directions'))));
    engineering('Choose a design','Challenge','Optimization','Compare cost and performance under two constraints',
        'A frame must support at least 75 kg and cost at most 40 dollars. Select all designs that meet both constraints.',
        selectAll('80 kg for 39 dollars','75 kg for 40 dollars','90 kg for 42 dollars','70 kg for 35 dollars'));
    engineering('Check a shaft tolerance','Practice','Manufacturing tolerances','Calculate signed deviations and test both tolerance limits',
        'The target shaft diameter is 10.00 mm. A part passes if its diameter differs from target by at most 0.05 mm. Find each signed deviation as measured minus target, then classify the part.',
        table(['Part','Measured (mm)','Deviation (mm)','Inspection'],
            ['A','9.94',cell(-0.06),cell('Fail',['Pass','Fail'])],['B','10.05',cell(0.05),cell('Pass',['Pass','Fail'])],
            ['C','9.98',cell(-0.02),cell('Pass',['Pass','Fail'])]));
    engineering('Energy losses in machines','Practice','Efficiency','Account for energy losses and compare efficiencies',
        'Each machine converts part of its energy input into useful work. Enter the energy lost to other forms and the efficiency as a percentage of the input.',
        table(['Machine','Input (J)','Useful output (J)','Loss (J)','Efficiency (%)'],
            ['A','500','400',cell(100),cell(80)],['B','250','150',cell(100),cell(60)],
            ['C','800',cell(600),'200',cell(75)]));
    engineering('Build from a top view','Practice','Orthographic views','Distinguish the footprint of a model from its total volume',
        'The model uses unit cubes. In the top view, a number is the stack height and a blank means an empty square. Assume no gaps inside a stack.',
        multipart(pinned('Number of cubes touching the base',7,38,31),
            pinned('Total number of cubes, including hidden ones',10,38,58)),
        illustrated('orthographic','Top view of a three-by-three grid. Stack heights by row are 0, 1, 0 then 2, 3, 1 then 1, 1, 1.'));
}
