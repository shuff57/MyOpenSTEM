// Each entry is an editable Studio question. The diagrams are local catalog
// images. Where the image includes a worked example, the question asks for
// a new prediction or interpretation based on the supplied example.
const number=(prompt,value,x,y)=>({
    prompt,type:'number',number:String(value),tolerance:'0',points:1,
    ...(x===undefined?{}:{pin:{x,y,width:23}})
});
const choice=(prompt,correct,wrong1,wrong2,wrong3)=>({
    prompt,type:'choices',correct,wrong1,wrong2,wrong3,points:1
});
const parts=(...parts)=>({type:'multipart',parts,points:parts.length});
const select=(correct,correct2,wrong1,wrong2)=>({type:'multans',correct,correct2,wrong1,wrong2,points:1});
const cell=(answer,...options)=>({answer:String(answer),...(options.length?{options}:{})});
const table=(...rows)=>({
    type:'table',table:{rows,exact:true},points:rows.flat().filter(c=>typeof c==='object').length
});
const drawing=(id,alt)=>({id,alt});
const locate=(id,alt,x,y,rx,ry,shape)=>({
    type:'figuretarget',targetImage:drawing(id,alt),zones:[{x,y,rx,ry,credit:100,...(shape?{shape}:{})}],points:1
});

export function extensionTopics() {
    const list=[];
    function course(subject,unit) {
        return (title,level,topic,objective,prompt,fields,diagram)=>{
            const question={title,prompt,...fields};
            const pinned=fields.parts?.filter(part=>part.pin).length || 0;
            if (diagram) {
                if (pinned && pinned<fields.parts.length) diagram.allowPartialPins=true;
                question.diagram=diagram;
            }
            const description=[fields.type,diagram?'figure diagram':'',pinned?'answer on figure':'',
                fields.graph?'interactive graph plotting points':'',fields.targetImage?'interactive mark a location':'',
                fields.table?.rows[0].join(' '),fields.parts?.map(part=>part.prompt).join(' ')].filter(Boolean).join(' ');
            list.push({subject,unit,title,level,topic,objective,description,question});
        };
    }

    const physics=course('Physics','Models of motion, light and fields');
    physics('Where a lens forms an image','Practice','Geometric optics','Use a thin lens model to relate image position, magnification and orientation',
        'An object 4 cm tall stands 30 cm from a thin converging lens of focal length 10 cm. Use 1/f = 1/u + 1/v, where u is the object distance and v is the image distance. The height ratio in magnitude is v/u.',
        parts(number('Distance from the lens to the real image in cm',15,23,79),
            number('Height of the image in cm as a positive number',2,79,79),
            choice('What allows this image to be projected onto a screen?',
                'The refracted rays meet at the image.','The backward extensions of the rays meet on the object side.',
                'The rays leave the lens parallel.','The lens reflects all incoming rays.')),
        drawing('ray-diagram','The object O is beyond twice the focal length of a converging lens. The outgoing rays cross at the tip of the inverted image I between F′ and 2F′.'));

    physics('A ball at the top of its flight','Challenge','Projectile motion','Combine constant horizontal velocity and vertical acceleration to plot a trajectory',
        'A ball leaves the ground at the origin with velocity components 20 m/s right and 20 m/s up. Gravity accelerates it down at 10 m/s². Ignore drag. Plot B after 1 second, C at the highest point, D after 3 seconds and E where the ball returns to the ground.',
        {type:'figurepoints',labels:'ABCDE',scoring:'axis',points:5,
            graph:{x:{label:'Horizontal distance (m)',min:0,max:100,step:20,divisions:2},
                y:{label:'Height (m)',min:0,max:30,step:5,divisions:1},
                locks:[[0,0],[20,null],[null,null],[60,null],[null,0]],connect:false},
            targets:[[0,0,1],[20,15,1],[40,20,2],[60,15,1],[80,0,1]]});

    physics('Moving a charge in an electric field','Practice','Electric fields','Distinguish the source field from the force on a positive or negative test charge',
        'An isolated positive point charge creates a field of 144 N/C at 1 m. Field strength falls with the square of distance. At each location, find the field strength and the direction of the electric force on the indicated test charge relative to the source.',
        table(['Distance (m)','Test charge (nC)','Field (N/C)','Force direction'],
            ['2','+3',cell(36),cell('Away','Toward','Away')],
            ['3','−2',cell(16),cell('Toward','Toward','Away')],
            ['4','+1',cell(9),cell('Away','Toward','Away')]));

    physics('Release a crate on a ramp','Practice','Inclined planes','Resolve weight along a frictionless incline and predict the effect of changing mass',
        'A 6 kg crate starts from rest on the ramp. The angle θ is 30°. Assume a frictionless surface, negligible air resistance and g = 10 m/s².',
        parts(number('Component of the crate’s weight down the ramp in N',30,23,20),
            number('Acceleration down the ramp in m/s²',5,70,68),
            choice('A 12 kg crate is released from the same point. How does its acceleration compare?',
                'It is the same.','It doubles.','It is halved.','It drops to zero.')),
        drawing('inclined-plane','A block marked m rests on a straight ramp that rises to the right at angle θ to the horizontal.'));

    physics('When will the crate slip?','Challenge','Inclined planes','Use the maximum static friction to test for equilibrium',
        'A crate on an inclined plane has a normal force of 40 N. Its weight pulls it down the ramp with a component of 30 N. Each trial starts from rest with a different surface. Find the maximum available static friction and decide whether that surface can hold the crate at rest.',
        table(['Coefficient of static friction','Maximum static friction (N)','Can remain at rest?'],
            ['0.50',cell(20),cell('No','Yes','No')],
            ['0.90',cell(36),cell('Yes','Yes','No')],
            ['0.75',cell(30),cell('Yes','Yes','No')]));

    physics('Reverse the wire current and move the probe','Practice','Magnetic fields','Scale the field of a long straight wire and apply the right-hand rule',
        'The diagram is a worked example for a long straight wire. Now change the current to 3 A into the page and move the probe to 5 cm directly to the right of the wire. The field magnitude is proportional to current divided by distance from the wire. Answer for the new setup.',
        parts(number('New field magnitude in microteslas',12),
            choice('Which way does the magnetic field point at the new probe position?',
                'Down the page','Up the page','To the left','To the right')),
        drawing('magnetic-field','In the original setup, 4 A flows out of the page. The field circles counterclockwise and has magnitude 8 microteslas at P, 10 cm to the right of the wire.'));

    physics('Magnetic fields between two wires','Challenge','Magnetic fields','Combine the directions and magnitudes of fields from two parallel wires',
        'Two long parallel wires pass through the page, one directly left and one directly right of a sensor. Each energized wire alone produces a magnetic field of 5 microteslas at the sensor. Match each current arrangement to the net field there. In and out refer to the page.',
        {type:'matching',points:4,
            item1:'Both currents out',match1:'Zero field',
            item2:'Left out, right in',match2:'10 microteslas up the page',
            item3:'Left in, right out',match3:'10 microteslas down the page',
            item4:'Left out, right off',match4:'5 microteslas up the page'});

    const chemistry=course('Chemistry','Bonding and reaction models');
    chemistry('Why water has a net dipole','Foundation','Bonding and molecular shape','Connect Lewis structures, electron domains and molecular polarity',
        'The diagrams show the same water molecule. Count each bond as one electron domain and each lone pair as one domain. Oxygen attracts bonding electrons more strongly than hydrogen.',
        parts(number('Total valence electrons shown in the Lewis structure',8,36,81),
            number('Electron domains around the oxygen atom',4,77,84),
            choice('Why do the two bond dipoles give a net molecular dipole?',
                'The bent shape keeps the bond dipoles from canceling.','The bonds point in exactly opposite directions.',
                'Only one hydrogen attracts any electrons.','The whole molecule has a negative charge.')),
        drawing('lewis-vsepr','The Lewis structure has two oxygen–hydrogen single bonds and two pairs of dots on oxygen. In the spatial model the two hydrogens form a V with oxygen at its vertex.'));

    chemistry('A catalyst gives a lower energy path','Challenge','Kinetics and equilibrium','Compare forward and reverse activation energies after adding a catalyst',
        'The chart describes the original reaction. A catalyst provides a new path with one peak at 130 kJ/mol on the same scale. The reactant and product energies and the temperature stay the same. Answer for the new path.',
        parts(number('Forward activation energy in kJ/mol',30),number('Reverse activation energy in kJ/mol',90),
            choice('What happens when the catalyst is added to a mixture away from equilibrium?',
                'It approaches the same equilibrium faster.','It reaches a different equilibrium favoring products.',
                'Only the forward reaction speeds up.','The enthalpy change becomes zero.')),
        drawing('reaction-energy-diagram','Original energy profile in kJ/mol. Reactants start at 100, the activated complex is at 180 and products end at 40.'));

    chemistry('Crystals left in a beaker','Practice','Solubility','Scale a solubility reading to a different mass of water and predict saturation',
        'At 40 °C a student stirs 150 g of potassium nitrate (KNO₃) into 200 g of water until equilibrium. Use the marked reading on the graph. Keep the temperature fixed and ignore evaporation.',
        parts(number('Mass of KNO₃ dissolved in grams',127.8),number('Mass of KNO₃ left as solid in grams',22.2),
            choice('The student adds 50 g more water and stirs to equilibrium. What happens?',
                'All the solid dissolves and the solution is unsaturated.','All the solid dissolves and the solution is exactly saturated.',
                'The same mass of solid remains.','More crystals form.')),
        drawing('solubility-curves','The marked point on the potassium nitrate curve is 63.9 g of KNO₃ per 100 g of water at 40 °C.'));

    const atoms=course('Chemistry','Atomic structure and isotopes');
    atoms('Oxygen gains one electron','Practice','Electron configurations','Use an orbital diagram to predict how ion formation changes the number of unpaired electrons',
        'The boxes show a neutral oxygen atom in its ground state. It gains one electron to form O⁻. Answer for the ion in its ground state.',
        parts(number('Number of electrons in the 2p subshell',5),
            number('Number of unpaired electrons in the ion',1),
            choice('Where can the added electron go?',
                'Into a singly occupied 2p orbital with opposite spin to its partner',
                'Into a singly occupied 2p orbital with the same spin as its partner',
                'Into the already paired 2p orbital','Into an empty 3s orbital before the 2p subshell fills')),
        drawing('orbital-diagram','For neutral oxygen, 1s and 2s each show a pair of opposite arrows. The three 2p boxes show one pair, one up arrow and one up arrow.'));

    atoms('Different nuclei, same electron configuration','Foundation','Electron configurations','Compare ion electron counts with a filled second shell',
        'Which two species have the ground-state electron configuration 1s² 2s² 2p⁶? Use atomic numbers 8 for oxygen, 9 for fluorine, 11 for sodium and 12 for magnesium.',
        select('O²⁻','Na⁺','Neutral F','Mg⁺'));

    atoms('From a magnesium spectrum to an average mass','Practice','Mass spectra','Combine isotope abundances and calculate a weighted mean from peak heights',
        'The spectrum shows singly charged magnesium ions. Magnesium has 12 protons. Use the integer mass numbers as approximate isotope masses in u and the printed percentages as the sample abundances. Round both answers to two decimal places.',
        parts(number('Percentage of ions with at least 13 neutrons',21.01,72,30),
            number('Weighted mean mass in u',24.32,72,55)),
        drawing('mass-spectrum','Peaks at mass-to-charge ratios 24, 25 and 26 have abundances of 78.99%, 10.00% and 11.01%, respectively.'));

    atoms('Two ions, one peak','Challenge','Mass spectra','Recognize different ions at the same nominal mass-to-charge ratio',
        'This mass spectrum groups positive ions by nominal mass-to-charge ratio. Divide the mass number by the number of positive charges. Which two ions contribute to the peak at m/z = 20?',
        select('Argon-40 with charge 2+','Neon-20 with charge 1+','Calcium-40 with charge 1+','Neon-22 with charge 2+'));

    const im1=course('Algebra 1 / IM1','Functions and data');
    im1('How far from the target temperature?','Foundation','Absolute value','Graph distance from a target using an absolute value function',
        'A cooler should stay at 4 °C. Plot the size of the error for each temperature shown. Use the absolute value of the difference from 4 so errors above and below the target are both positive. A shows the error at 0 °C.',
        {type:'figurepoints',labels:'ABCDE',scoring:'point',points:4,
            graph:{x:{label:'Temperature (°C)',min:0,max:10,step:2,divisions:2},
                y:{label:'Absolute error (°C)',min:0,max:8,step:1,divisions:1},
                locks:[[0,4],[2,null],[4,null],[7,null],[10,null]],connect:true},
            targets:[[0,4,1],[2,2,1],[4,0,1],[7,3,1],[10,6,1]]});

    im1('When a square overtakes a line','Practice','Linear and nonlinear models','Extend a linear table and compare its values to a quadratic function',
        'The picture shows values of a linear function f. Continue that same line beyond the displayed inputs. Compare f with the function g(x) = x² at each input in the answer table.',
        table(['Input x','f(x)','g(x)','Greater value'],
            ['−2','−3',cell(4),cell('g(x)','f(x)','g(x)')],
            ['2','5',cell(4),cell('f(x)','f(x)','g(x)')],
            ['3',cell(7),cell(9),cell('g(x)','f(x)','g(x)')],
            ['4',cell(9),cell(16),cell('g(x)','f(x)','g(x)')]),
        drawing('table-of-values','The input row is −2, −1, 0, 1, 2. The corresponding outputs are −3, −1, 1, 3, 5. The constant rate of change is 2.'));

    im1('Find the largest overprediction','Challenge','Residual plots','Use signed residuals to locate the largest overestimate made by a linear model',
        'A line predicts test score from hours studied. The residual is the actual score minus the predicted score. On the lower graph, mark the dot for the student whose score the line overestimates by the most.',
        locate('residual-plot','Top graph shows scores and a fitted line. The lower graph plots approximate residuals at 1, 2, 2.5, 3, 4, 4.5, 5, 6, 6.5, 7, 8 and 9 hours. They are 0.7, −1.5, 1.8, −1.8, 1, 1.4, −2.2, 1.5, −3.1, 2.3, 0.1 and −0.2, respectively.',67,85,4,4));

    const geometry=course('Geometry / IM2','Geometric reasoning');
    geometry('An angle across a diameter','Practice','Inscribed angles','Use the angle subtended by a diameter to recover a chord length',
        'Extend AO through the center O until it reaches the circle again at B. Choose a point C on the circle with AC = 6 cm. Consider triangle ABC.',
        parts(choice('Which fact establishes that angle ACB is a right angle?',
                'It is an inscribed angle that intercepts a semicircle.','All triangles inscribed in a circle have a right angle.',
                'Every chord is perpendicular to a radius at its endpoint.','AC and BC must have the same length.'),
            number('Length of chord BC in cm',8),number('Area of triangle ABC in square centimeters',24)),
        drawing('circle','A radius joins the center O to point A on the circle. The radius is 5 cm and the diameter is 10 cm.'));

    geometry('A reflection after a translation','Practice','Congruence and rigid motions','Use a sequence of rigid motions to justify congruence despite reversed orientation',
        'The diagram shows triangle ABC translated to the blue triangle. Now reflect the blue triangle across the y-axis. Follow vertex B through both moves.',
        parts(number('Final x-coordinate of B',-7,22,29),number('Final y-coordinate of B',-1,22,69),
            choice('How does the final triangle compare with the original triangle?',
                'It is congruent because both moves preserve distances and angles.','It is smaller because one move crosses an axis.',
                'It cannot be congruent because its orientation is reversed.','Only its area is preserved.')),
        drawing('transformations','A(1, 1), B(4, 1) and C(1, 3) move three units right and two down to A′(4, −1), B′(7, −1) and C′(4, 1).'));

    geometry('Tape the cut edges of a box','Challenge','Nets of solids','Relate the boundary of a net to the seams of a folded prism',
        'Fold the net into a closed rectangular box along the dashed lines. Tape each new seam once, with no overlap or waste. A seam is an edge where two cut edges meet. Leave the folds untaped.',
        parts(number('How many seams need tape?',7,40,46),number('Total length of tape in cm',26,84,46),
            choice('How does the tape length relate to the outside perimeter of the flat net?',
                'It is half as long because two boundary edges meet at each seam.','It equals the whole perimeter because every edge is taped twice.',
                'It is twice as long because the box has an inside and an outside.','Only the dashed edges contribute to the length.')),
        drawing('solid-net','Four rectangles 4 cm high have widths 3, 5, 3 and 5 cm in a row. Two 5 by 3 cm rectangles attach above and below the second face. Each shared edge is a fold.'));

    const statistics=course('Statistics','Probability and inference');
    statistics('Rain on a late arrival','Practice','Conditional probability','Reverse a conditional probability using two branches of a probability tree',
        'The tree models the weather and whether a bus arrives late. A rider knows the bus was late and wants the probability that it rained.',
        parts(number('Probability that a randomly selected bus trip is late, as a decimal',0.19),
            choice('Which calculation gives the probability of rain given a late arrival?',
                '0.12 divided by 0.19','0.12 divided by 0.30','0.19 divided by 0.30','0.12 divided by 0.07'),
            number('Probability of rain given a late arrival as a decimal to three places',0.632)),
        drawing('probability-tree','Rain has probability 0.3, dry weather 0.7. The chance of a late arrival is 0.4 in rain and 0.1 in dry weather. Joint probabilities for late arrivals are 0.12 in rain and 0.07 in dry weather.'));

    statistics('Correct a confidence interval','Challenge','Confidence intervals','Shift a confidence interval after a calibration correction and interpret repeated sampling',
        'The chart gives a 95% confidence interval for a population mean. A calibration check shows every measurement was 2 units too high. Correct each measurement by subtracting 2. The sample size and standard deviation stay the same. Use the displayed endpoints.',
        parts(number('Corrected lower endpoint to three decimal places',47.013),
            number('Corrected upper endpoint to three decimal places',52.987),
            choice('Under the assumptions of the method, what does 95% confidence mean?',
                'About 95% of intervals from repeated samples would contain the true mean.',
                'Exactly 95% of the sample values lie in the interval.','The sample mean is correct 95% of the time.',
                'The next observation has a 95% chance of falling in the interval.')),
        drawing('confidence-interval','A sample of 30 has mean 52 and standard deviation 8. The displayed 95% interval runs from 49.013 to 54.987.'));

    statistics('Choose a sample size for precision','Practice','Sampling distributions','Relate the standard error of the mean to the square root of the sample size',
        'Use the population shown in the graph. Each row represents a new sample size with independent observations. Divide the population standard deviation by the square root of the sample size to get the standard error of the mean. The target is a standard error no greater than 2.',
        table(['Sample size','Standard error','Meets target?'],
            ['9',cell(5),cell('No','Yes','No')],['36',cell(2.5),cell('No','Yes','No')],
            ['100',cell(1.5),cell('Yes','Yes','No')],[cell(225),'1',cell('Yes','Yes','No')]),
        drawing('sampling-distribution','The population has a mean of 100 and standard deviation of 15. For samples of size 25 the distribution of sample means has standard error 3.'));

    statistics('What study logs can show','Foundation','Correlation and causation','Interpret a positive association without inferring an effect of an intervention',
        'Twelve students reported how long they studied before a test. No one assigned study times. Each point shows one student. Select the two statements supported by these observations.',
        select('The sample shows a positive association between hours studied and score.',
            'At least one student studied longer than another student but scored lower.',
            'The data establish that extra study time caused the higher scores.',
            'The line predicts every observed score exactly.'),
        drawing('scatterplot','The pairs (hours studied, score) are (1, 52), (2, 55), (2.5, 61), (3, 60), (4, 68), (4.5, 71), (5, 70), (6, 79), (6.5, 77), (7, 85), (8, 88) and (9, 93).'));

    statistics('A change of scale for daily temperatures','Challenge','Correlation and changes of scale','Calculate Pearson correlation and compare positive and negative changes of scale',
        'A school records daily outdoor temperature x in °C and heating energy y in kWh. After subtracting each variable’s mean, the sum of the squared x deviations is 25, the sum of the squared y deviations is 81 and the sum of the products of paired deviations is −36.',
        parts(number('Pearson correlation between x and y',-0.8),
            number('Pearson correlation between 20 − x and y',0.8),
            choice('Instead, convert the original temperatures to °F using 1.8x + 32. How does the original correlation change?',
                'It stays the same.','Its sign reverses.','Its magnitude is divided by 1.8.','It becomes zero.')));

    const biology=course('Biology','Inheritance and cell processes');
    biology('Find the carrier in a pedigree','Practice','Pedigrees','Infer a carrier from a recessive trait in a child and the child’s parents',
        'In this model an autosomal recessive trait appears only in individuals with genotype aa. Filled shapes show the trait. Each child inherits one allele from each parent. Mark the symbol for the unaffected parent of III-4 who must have passed on allele a.',
        locate('pedigree','Generations run from I at the top to III at the bottom. Individuals are numbered left to right. In the middle pair of generation II, individual 3 is a filled circle and 4 is an open square. Their children III-3 and III-4 are an open square and a filled square.',62,34,4,5,'rectangle'));

    biology('Can the reaction rate double?','Practice','Enzyme kinetics','Use an enzyme saturation curve to evaluate a claim about doubling substrate',
        'A student wants to double the reaction rate at the red point by increasing the substrate concentration from 6 to 12. Keep the enzyme concentration and temperature fixed. Use the scale on the graph.',
        parts(number('Rate at the red point as a percentage of the maximum rate',75,77,56),
            number('Rate the student would need to reach to double the rate at the red point',15,77,88),
            choice('Why does doubling the substrate fail to double this rate?',
                'As active sites fill, the rate approaches a maximum.','The enzyme is consumed in every reaction.',
                'The maximum rate doubles whenever the substrate doubles.','Adding substrate removes active sites from the enzyme.')),
        drawing('enzyme-kinetics','A rising curve flattens toward a maximum rate of 10. At a substrate concentration of 6, the marked rate is 7.5.'));

    biology('Selection changes a gene pool','Challenge','Natural selection','Compare allele frequencies before and after unequal survival in a diploid population',
        'Use generation 1 in the chart as an exact starting population of 1,000. Now change the model. All AA and Aa individuals survive, but only half the aa individuals survive. No individuals enter or leave the population by migration.',
        parts(number('Number of survivors',920),number('Copies of allele a among all survivors',640),
            choice('What happens to the frequency of allele a among survivors?',
                'It falls because individuals with two copies survive at a lower rate.','It stays fixed because the starting population was in equilibrium.',
                'It doubles because the aa group is smaller.','It falls to zero because no surviving individual carries a.')),
        drawing('hardy-weinberg','The baseline model has 1,000 individuals in each generation. Its genotype fractions are 0.36 AA, 0.48 Aa and 0.16 aa. The starting allele frequencies are 0.6 for A and 0.4 for a.'));

    biology('A delay at the spindle checkpoint','Practice','Mitosis','Use the timing of mitotic stages to predict the effect of a checkpoint delay',
        'The diagram shows a typical cell cycle. A cell spends 3 extra hours at the spindle checkpoint because one chromosome has yet to attach correctly. The cell then completes division. All other stage durations stay the same.',
        parts(number('New duration of the entire cell cycle in hours',27),
            number('New duration of M phase, including cytokinesis, in minutes',240),
            choice('Which event in this mitosis does the spindle checkpoint directly block?',
                'Sister chromatids separate and move to opposite poles.','The DNA is copied during S phase.',
                'The cell enters its first gap phase before DNA replication.','Chromosomes first condense in prophase.')),
        drawing('cell-cycle','The cycle runs through G1 for 11 h, S for 8 h, G2 for 4 h and M for 1 h. The spindle checkpoint falls between metaphase and anaphase. M includes mitosis and cytokinesis.'));

    biology('Count chromosomes through mitosis','Challenge','Mitosis','Distinguish chromosome number from the number of DNA molecules before and after sister chromatids separate',
        'A diploid cell has 2n = 6. Follow one normal mitotic division. Count joined sister chromatids as one chromosome until they separate. Count one double-stranded DNA molecule per chromatid. Include only chromosomal DNA. At anaphase count the entire undivided cell.',
        table(['Stage','Chromosomes','DNA molecules'],
            ['G1 before replication',cell(6),cell(6)],
            ['Metaphase',cell(6),cell(12)],
            ['Anaphase after separation',cell(12),cell(12)],
            ['One daughter after cytokinesis',cell(6),cell(6)]));

    const transport=course('Biology','Cell membranes and transport');
    transport('Red blood cells in three saline solutions','Foundation','Osmosis and tonicity','Compare solute concentrations to predict the initial net flow of water',
        'The panels show starting conditions. In this model, water can cross each cell membrane and NaCl cannot. Assume equal temperature and pressure. Use the printed concentrations to classify each outside solution relative to its cell and predict the initial net movement of water.',
        table(['Panel','Tonicity outside','Net water flow'],
            ['A',cell('Hypotonic','Hypotonic','Isotonic','Hypertonic'),cell('Into cell','Out of cell','Into cell','No net flow')],
            ['B',cell('Isotonic','Hypotonic','Isotonic','Hypertonic'),cell('No net flow','Out of cell','Into cell','No net flow')],
            ['C',cell('Hypertonic','Hypotonic','Isotonic','Hypertonic'),cell('Out of cell','Out of cell','Into cell','No net flow')]),
        {id:'starter-osmosis',source:'osmosis',
            params:{show:'Three-up',tri_each:'Starts',lab_tonic:'None',lab_result:'None',arr_water:'None',answer_key:false,show_answers:false},
            alt:'Each cell starts with the equivalent of 0.9% NaCl inside. Outside concentrations are 0.45% NaCl in A, 0.9% in B and 1.8% in C.'});

    transport('A membrane that lets urea through','Challenge','Osmosis and tonicity','Distinguish total osmolarity from tonicity when a solute can cross the membrane',
        'A flexible model cell contains 250 mOsm/L of trapped solute. A large bath contains 200 mOsm/L of nonpenetrating solute and 50 mOsm/L of urea. Only water and urea cross the membrane. Assume ideal solutions, constant bath concentrations, an intact cell and no pressure difference at equilibrium.',
        parts(number('Total osmolarity of the bath in mOsm/L',250),
            choice('How does the bath compare with the cell at its original volume?',
                'It is hypotonic.','It is isotonic.','It is hypertonic.','Tonicity depends on the starting cell volume in liters.'),
            number('At equilibrium, what is the cell volume as a percentage of its original volume?',125)));

    const finance=course('Financial math','Saving and borrowing');
    finance('When interest starts earning interest','Foundation','Compound interest','Explain why annual compounding and simple interest give different balances',
        'Two accounts each start with 500 dollars. One earns 8% simple interest per year on the original deposit. The other earns 8% interest on its current balance at the end of each year. There are no fees, deposits or withdrawals.',
        parts(number('Balance in the compound interest account after two years in dollars',583.2),
            number('How many more dollars does the compound account hold after two years?',3.2),
            choice('What creates the difference in the second year?',
                'The first year’s interest earns interest in the second year.',
                'The annual percentage rate rises in the second year.','The simple interest account stops earning interest.',
                'The original deposit doubles after the first year.')));

    finance('A fee at the start of a project','Challenge','Present value','Use discounted cash flows to evaluate a new up-front cost',
        'The timeline shows a project at an 8% annual discount rate. A new permit adds a cost of 300 dollars today, with all later cash flows unchanged. Use the displayed net present value and the displayed present values of individual receipts. Give amounts to the nearest cent.',
        parts(number('Revised net present value in dollars with its sign',-61.86),
            number('How much more is the year 1 receipt worth today than the year 4 receipt, in dollars?',57.27),
            choice('Why do the two 300-dollar receipts have different present values?',
                'The later receipt is discounted for more years.','The later receipt has a smaller face value.',
                'The permit fee changes the discount rate.','Only the first receipt is discounted.')),
        drawing('time-value','At an annual discount rate of 8%, the displayed net present value is 238.14 dollars. The year 1 and year 4 receipts of 300 dollars have present values of 277.78 and 220.51 dollars respectively.'));

    finance('Three months of credit payments','Practice','Credit and debt','Track interest, payments and the balance of a revolving credit account',
        'A credit account starts at 500 dollars. Each month add interest of 2% of the starting balance, rounded to the nearest cent. Then apply a 75-dollar payment to the interest first and the rest to the principal. There are no further charges. Complete the table in dollars.',
        table(['Month','Interest','Principal paid','Ending balance'],
            ['1',cell(10),cell(65),cell(435)],['2',cell(8.7),cell(66.3),cell(368.7)],
            ['3',cell(7.37),cell(67.63),cell(301.07)]));

    const earth=course('Earth science','Earth materials and processes');
    earth('A seismic wave below the mantle','Practice','Earth’s interior','Use depths and material states to predict which seismic waves can cross a boundary',
        'Use the depth table for this Earth model. A wave travels straight down from the surface to a depth of 3,400 km. Compressional P waves travel through solids and liquids. Shear S waves travel through solids and cannot travel through liquids.',
        parts(number('Distance traveled through liquid in km',510,59,72),
            number('Distance from the endpoint to Earth’s center in km',2971,86,72),
            choice('Which waves can follow the whole path without changing wave type?',
                'P waves only','S waves only','Both P and S waves','Neither P nor S waves')),
        drawing('earth-layers','Earth’s radius is 6,371 km. The solid crust and mantle extend to a depth of 2,890 km. The liquid outer core extends from there to 5,150 km. The solid inner core continues to the center.'));

    const texture=answer=>cell(answer,'Sandy loam','Silt loam','Loam','Clay');
    earth('Classify three soil samples','Practice','Soil texture','Use three percentages and a texture triangle to classify soil samples',
        'Use the marked loam sample as an example. Sand, silt and clay make up 100% of each new sample. Find the missing percentage, then use the triangle to classify each sample.',
        table(['Sample','Sand (%)','Silt (%)','Clay (%)','Texture'],
            ['A','60','30',cell(10),texture('Sandy loam')],
            ['B',cell(20),'60','20',texture('Silt loam')],
            ['C','20',cell(20),'60',texture('Clay')]),
        drawing('soil-texture','Texture triangle with clay increasing upward, sand toward the lower left and silt toward the lower right. At 10% clay, 55 to 70% sand lies in sandy loam. At 20% clay, 55 to 75% silt lies in silt loam. At 60% clay, 10 to 30% silt lies in clay.'));

    earth('Two shortcuts in the rock cycle','Practice','Rock cycle pathways','Extend a simplified cycle to account for changes observed in the field',
        'The diagram shows one path through the rock cycle. A geologist observes igneous granite turning into metamorphic gneiss under heat and pressure without melting. At another site, weathering breaks metamorphic marble into grains carried off by water. Select the two direct arrows that would add these observations to the diagram.',
        select('Igneous rock to metamorphic rock by heat and pressure','Metamorphic rock to sediment by weathering and erosion',
            'Igneous rock to magma by cooling','Metamorphic rock to sedimentary rock by melting'),
        drawing('earth-cycles','The diagram runs from magma to igneous rock, then to sediment, sedimentary rock, metamorphic rock and back to magma. Each arrow shows one process in this simplified cycle.'));

    return list;
}
