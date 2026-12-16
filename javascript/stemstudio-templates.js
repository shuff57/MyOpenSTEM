import {practice} from './stemstudio-practice.js';
// Starter values use the same structured fields as teacher-authored questions.
export function templates() {
    const list = [];
    function add(subject, title, prompt, answer, extra = {}) {
        const question = {title, prompt, points: 1, ...extra};
        if (typeof answer === 'number') Object.assign(question, {type: 'number', number: String(answer)});
        else if (typeof answer === 'string') Object.assign(question, {type: 'string', blankanswer: answer});
        else Object.assign(question, answer);
        list.push({title, subject, question});
    }
    const plot = (plotMode, coordinates) => ({type: 'plot', plotMode, coordinates});
    const algebra = 'Algebra 1 / IM1';
    add(algebra, 'Solve a linear equation', 'Solve 2x + 1 = {{value}} for x.', 4, {variants:'9,4\n13,6\n17,8\n21,10'});
    add(algebra, 'Rate of change', 'Find the slope of the line through (2, 3) and (6, 11).', 2);
    add(algebra, 'Sequences', 'The first three terms are 4, 7, 10. Find the eighth term of the arithmetic sequence.', 25);
    add(algebra, 'Plot ordered pairs', 'Plot (2, 3) and (−4, 1).', plot('dot','2,3;-4,1'));
    add(algebra, 'Graph a linear function', 'Draw the line y = 2x − 3.', plot('line','0,-3,2,1'));
    add(algebra, 'Systems of equations', 'Solve y = x + 3 and y = 2x + 1.', {type:'multipart',points:2,
        parts:['x','y'].map((v,i)=>({type:'number',prompt:'Value of '+v,number:i?'5':'2',points:1}))});
    add('Geometry / IM2', 'Construct a triangle', 'Join (0, 0), (4, 0) and (4, 3) with three line segments.', plot('lineseg','0,0,4,0;4,0,4,3;4,3,0,0'));
    add('Geometry / IM2', 'Right triangle', 'Find x to the nearest tenth.', 5.3,
        {diagram:{id:'triangle',alt:'Right triangle ABC with AB = 12, angle A = 24 degrees. Find BC.'},pin:{x:91,y:50}});
    add('Geometry / IM2', 'Exterior angles', 'A regular polygon has {{value}} sides. Find each exterior angle in degrees.', 60, {variants:'6,60\n8,45\n9,40\n12,30'});
    add('Algebra 2 / IM3', 'Quadratic roots', 'Find the greater root of x² − 7x + 12 = 0.', 4);
    add('Algebra 2 / IM3', 'Logarithms', 'Evaluate log base 2 of {{value}}.', 4, {variants:'16,4\n32,5\n64,6\n128,7'});
    add('Precalculus', 'Graph a sine wave', 'Plot the five key points.', {type:'trig',wave:'sin',amplitude:'2',midline:'1'});
    add('Calculus', 'Power rule', 'Differentiate x³ − 2x with respect to x.', {type:'numfunc',expression:'3x^2-2',variables:'x'});
    add('Calculus', 'Definite integral', 'Find the integral of 2x from 0 to {{value}}.', 9, {variants:'3,9\n4,16\n5,25\n6,36'});
    add('Statistics', 'Sample mean', 'Find the mean of 3, 7, 10, 12.', 8);
    add('Statistics', 'Probability', 'A fair die is rolled. Enter the probability of rolling an even number as a decimal.', 0.5);
    add('Financial math', 'Simple interest', 'Find the interest on {{value}} dollars at 5% for 2 years.', 20, {variants:'200,20\n350,35\n500,50\n800,80'});
    add('Middle school math', 'Equivalent fractions', 'Complete the proportion 3/4 = x/20.', 15);
    add('Middle school math', 'Integers', 'Evaluate −8 + {{value}}.', -3, {variants:'5,-3\n2,-6\n10,2\n15,7'});
    add('Physics', 'Force vectors', 'Draw a force vector from the origin to (3, 4).', plot('vector','0,0,3,4'));
    add('Physics', 'Wavelength', 'Enter the wavelength in meters.', 4, {diagram:{id:'waves',alt:'Wave with adjacent crests at 1 and 5 meters.'},pin:{x:44,y:14}});
    add('Physics', 'Newton’s second law', 'A net force of {{value}} N acts on a mass of 2 kg. Find its acceleration in m/s².', 6, {variants:'12,6\n14,7\n20,10\n24,12'});
    add('Physics', 'Ohm’s law', 'A 12 V battery is connected to a 4 Ω resistor. Find the current in amperes.', 3);
    add('Chemistry', 'Balance an equation', 'Write a balanced equation for hydrogen and oxygen forming water.', {type:'chemeqn',equation:'2H2 + O2 -> 2H2O'});
    add('Chemistry', 'Molar concentration', 'Find the molarity of a solution with 2 mol solute in {{value}} L.', 0.5, {variants:'4,0.5\n5,0.4\n8,0.25\n10,0.2'});
    add('Chemistry', 'Phase changes', 'Which process occurs between B and C? ___', 'melting', {figure:'heating'});
    add('Biology', 'Complete a Punnett square', 'Cross Tt × Tt. Enter each genotype or drag a label to each cell.',
        {type:'multipart',points:4,diagram:{id:'native-punnett',alt:'Both axes have T then t.',labels:'Tt, tt, TT'},
            parts:['TT','Tt','Tt','tt'].map((blankanswer,i)=>({type:'string',blankanswer,casesensitive:'1',points:1,
                prompt:['Upper left','Upper right','Lower left','Lower right'][i]+' ___',pin:{x:i%2?79:46,y:i<2?47:79}}))});
    add('Biology', 'Cell division', 'The process that produces two genetically identical daughter nuclei is ___.', 'mitosis');
    add('Physical science', 'Density', 'A sample has mass {{value}} g and volume 5 mL. Find the density in g/mL.', 4, {variants:'20,4\n25,5\n30,6\n35,7'});
    add('Earth science', 'Rock cycle', 'Rock formed by the cooling of magma is classified as ___.', 'igneous');
    add('Environmental science', 'Energy transfer', 'If 10% of 4,000 kJ passes to the next trophic level, how many kJ are transferred?', 400);
    add('Anatomy', 'Circulation', 'The chamber that pumps oxygenated blood into the aorta is the ___.', 'left ventricle');
    add('Astronomy', 'Light travel time', 'Light travels about 300,000 km/s. How many seconds does it take to travel 1,500,000 km?', 5);
    const illustrated = (id,alt,tolerance='') => ({diagram:{id,alt},tolerance});
    const vary = variants => ({variants});
    add('Measurement','Read a metric ruler','Estimate the length of the bar in centimeters.',4.37,
        illustrated('ruler-reading','Bar aligned with zero on a metric ruler with millimeter marks.', '0.05'));
    add('Science','Read a thermometer','Estimate the temperature in degrees Celsius.',23.4,
        illustrated('temperature-reading','Liquid thermometer with a Celsius scale.', '0.5'));
    add('Chemistry','Read a meniscus','Estimate the liquid volume in mL at the bottom of the meniscus.',43.6,
        illustrated('volume-reading','A 100 mL graduated cylinder partially filled with liquid.', '0.5'));
    add('Chemistry','Water displacement','What is the combined volume of the marbles in cubic centimeters?',2,
        illustrated('volume-by-displacement','Water level rises from 4 mL to 6 mL after adding two marbles.'));
    add('Chemistry','Gas collection','Estimate the collected gas volume in cubic centimeters.',43.6,
        illustrated('gas-syringe','A flask connected to a graduated gas syringe.', '0.5'));
    add('Chemistry','Acids and bases','At 25 °C, how many pH units below neutral is this sample?',2.38,
        illustrated('ph-reading','Digital pH meter reading 4.62.'));
    add('Chemistry','Electron shells','How many electrons are in the outermost occupied shell?',4,
        illustrated('bohr-model','Shell diagram of a neutral carbon atom.'));
    add('Chemistry','Atomic number','Use the table to find the number of protons in a chlorine atom.',17,
        illustrated('periodic-table','Main groups of the periodic table with element symbols and atomic numbers.'));
    add('Chemistry','Stoichiometry','For 2 H₂ + O₂ → 2 H₂O, how many moles of oxygen react with {{value}} mol of hydrogen?',2,vary('4,2\n8,4\n10,5\n12,6'));
    add('Chemistry','Boyle’s law','At constant temperature, gas in a 6 L container starts at {{value}} kPa. Find its pressure in kPa at 3 L.',200,vary('100,200\n120,240\n140,280\n160,320'));
    add('Chemistry','Half-life','A sample has a half-life of 3 years. If it begins at {{value}} g, how many grams remain after 9 years?',5,vary('40,5\n64,8\n96,12\n120,15'));
    add('Biology','Micropipette','What volume in microliters is the pipette set to dispense?',12.5,
        illustrated('micropipette-reading','A 20 microliter pipette with three display digits.'));
    add('Biology','Carrying capacity','Estimate the carrying capacity shown by the horizontal guide.',1000,
        illustrated('population-growth','Logistic population growth with a horizontal guide labeled K.'));
    add('Biology','Microscope magnification','A microscope has a 10× eyepiece and a {{value}}× objective. Enter the total magnification factor.',40,vary('4,40\n10,100\n40,400\n100,1000'));
    add('Physics','Read a spring scale','Estimate the force in newtons.',3.47,
        illustrated('spring-scale','Hanging block on a 10 N scale with an enlarged detail.', '0.05'));
    add('Physics','Kinetic energy','A 4 kg object travels at {{value}} m/s. Find its kinetic energy in joules.',18,vary('3,18\n4,32\n5,50\n6,72'));
    add('Physics','Momentum','Find the momentum in kg·m/s of a 3 kg cart moving east at {{value}} m/s. Take east as positive.',12,vary('4,12\n6,18\n8,24\n10,30'));
    add('Physics','Wave speed','A wave has frequency {{value}} Hz and wavelength 3 m. Find its speed in m/s.',15,vary('5,15\n8,24\n12,36\n20,60'));
    add('Physics','Electric power','A 12 V DC supply delivers {{value}} A. Find the power in watts.',24,vary('2,24\n3,36\n4,48\n5,60'));
    add('Engineering','Mechanical advantage','A machine uses 20 N of effort to lift {{value}} N. Find its actual mechanical advantage.',3,vary('60,3\n80,4\n120,6\n200,10'));
    add('Geometry / IM2','Area of a rectangle','Find the area in square units.',60,
        {...illustrated('rectangle','Rectangle ABCD with sides of length 10 and 6.'),pin:{x:50,y:50}});
    add('Geometry / IM2','Cylinder volume','Give the volume in cubic centimeters as a multiple of π. Enter only the coefficient.',36,
        illustrated('cylinder','Right cylinder of radius 3 cm and height 4 cm.'));
    add('Geometry / IM2','Surface area of a sphere','Give the surface area in square centimeters as a multiple of π. Enter only the coefficient.',36,
        illustrated('sphere','Sphere of radius 3 cm.'));
    add(algebra,'Slope-intercept form','Find the y-intercept of the line through (2, 7) with slope {{value}}.',5,vary('1,5\n2,3\n3,1\n4,-1'));
    add(algebra,'Inequalities','What is the least integer satisfying 2x > {{value}}?',4,vary('6,4\n9,5\n12,7\n15,8'));
    add(algebra,'Function notation','If f(x) = x² − 1, find f({{value}}).',3,vary('2,3\n3,8\n4,15\n5,24'));
    add(algebra,'Exponential growth','A population starts at {{value}} and doubles every hour. How many individuals are there after three hours?',80,vary('10,80\n15,120\n20,160\n25,200'));
    add('Algebra 2 / IM3','Complex numbers','Find the imaginary part of (3 + 2i)(1 + 4i).',14);
    add('Statistics','Median','Find the median of 13, 4, 11, 2, 17, 9.',10);
    add('Statistics','Z-score','A distribution has mean 50 and standard deviation 5. Find the z-score for {{value}}.',-2,vary('40,-2\n45,-1\n55,1\n60,2'));
    add('Statistics','Conditional probability','Of 20 people who cycle, 12 also swim. Given that a person cycles, find the probability they swim as a decimal.',0.6);
    add('Calculus','Limits','Find the limit of (x² − 9)/(x − 3) as x approaches 3.',6);
    return [...list.map(entry=>({...entry,unit:'Core topics',topic:entry.title,level:'Practice',objective:entry.title})),...practice()];
}
