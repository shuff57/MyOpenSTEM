// Give each course a way to check reasoning as well as a numerical result.
// A two-part question uses native weights so either part can earn credit.
export function reasoningTemplates(course) {
    function lessons(subject, unit) {
        const add = course(subject, unit);
        return {
            select(title, topic, objective, prompt, correct, correct2, wrong1, wrong2) {
                add(title, 'Practice', topic, objective, prompt + ' Select the two true statements.',
                    {type:'multans', correct, correct2, wrong1, wrong2});
            },
            explain(title, topic, objective, prompt, calculation, answer, question, correct, wrong1, wrong2, wrong3) {
                add(title, 'Challenge', topic, objective, prompt, {type:'multipart', points:2, parts:[
                    {type:'number', prompt:calculation, number:String(answer), tolerance:'0', points:1},
                    {type:'choices', prompt:question, correct, wrong1, wrong2, wrong3, points:1}
                ]});
            }
        };
    }

    const middle = lessons('Middle school math','Ratios, data and shapes');
    middle.select('More than half a tank','Fractions and percent','Recognize equivalent fractions of a capacity',
        'A 40-liter tank holds 26 liters of water.',
        'The tank is 65% full.', 'There is room for 14 more liters.',
        'The tank is 26% full.', 'One quarter of the tank is empty.');
    middle.explain('Vans for a field trip','Division with remainders','Decide when a quotient must be rounded up',
        'All 53 students need a place on a field trip. Each van holds at most 8 students.',
        'What is the smallest number of vans needed?', 7,
        'Why does the remainder matter?', 'The remaining students still need seats.',
        'Every van must be full.', 'A remainder can be ignored when counting seats.', 'Each leftover student needs a separate van.');

    const linear = lessons('Algebra 1 / IM1','Linear relationships');
    linear.select('A line through two points','Slope and intercept','Connect equations and points on a line',
        'A straight line passes through (−2, 7) and (4, −5).',
        'Its slope is −2.', 'It crosses the y-axis at (0, 3).',
        'Its slope is −1/2.', 'It passes through (1, 5).');
    linear.explain('When is a pass worth it?','Linear inequalities','Interpret a strict inequality for countable trips',
        'A trip costs 3 dollars. With a 16-dollar pass, each trip costs 1 dollar. Only whole trips count.',
        'What is the smallest number of trips for which the pass makes the total cost strictly lower?', 9,
        'What happens at 8 trips?', 'The two total costs are equal.',
        'The pass saves 2 dollars.', 'The pass costs 2 dollars more.', 'The pass has paid for every future trip.');

    const geometry = lessons('Geometry / IM2','Similarity and scale');
    geometry.select('Enlarge a floor plan','Dilations','Distinguish preserved measures from scaled measures',
        'A scale drawing is enlarged by a factor of 3 in both directions.',
        'Corresponding angles have the same measures.', 'Every room has 9 times its original drawn area.',
        'Every room has 9 times its original drawn perimeter.', 'The ratio of each room’s drawn length to its drawn width triples.');
    geometry.explain('Fit a ladder in a box','The Pythagorean theorem','Use a space diagonal to test a length constraint',
        'Model a toy fire engine’s ladder as a rigid line segment with no thickness. The inside dimensions of its rectangular box are 3 cm, 4 cm and 12 cm.',
        'What is the greatest possible ladder length in centimeters?', 13,
        'Which segment gives that length?', 'A segment joining opposite corners through the interior',
        'The diagonal of the 3 cm by 4 cm face', 'The longest edge', 'The sum of three edges at one corner');

    const quadratic = lessons('Algebra 2 / IM3','Functions and inverses');
    quadratic.select('A quadratic in factored form','Zeros and symmetry','Relate roots to an axis of symmetry',
        'Consider the graph of y = (x − 2)(x + 6).',
        'Its x-intercepts are (2, 0) and (−6, 0).', 'Its axis of symmetry is x = −2.',
        'It opens downward.', 'Its y-intercept is (0, 12).');
    quadratic.explain('Track a decaying signal','Exponential decay','Distinguish a constant ratio from a constant change',
        'A signal reads 160 units at noon and halves every hour.',
        'What is its reading at 4 p.m.?', 10,
        'Why is this an exponential model?', 'Every hour multiplies the reading by the same factor.',
        'Every hour subtracts 80 units.', 'Every hour adds one half of the starting reading.', 'The graph is a straight line.');

    const precalc = lessons('Precalculus','Trigonometry and vectors');
    precalc.select('Two ways to describe a vector','Vector components','Infer magnitude and direction from signed components',
        'A vector points from (2, 1) to (−1, 5).',
        'Its components are (−3, 4).', 'Its magnitude is 5.',
        'It points down and left.', 'Translating its tail to the origin changes its magnitude.');
    precalc.explain('Light on a rotating sign','Period and amplitude','Connect the interval between peaks to a period',
        'A rotating sign reaches consecutive brightness peaks at 2 s and 14 s. Its brightness follows a sinusoidal model.',
        'How many complete cycles fit in 60 seconds?', 5,
        'Which observation gives the period?', 'The time between consecutive maxima',
        'The time from a maximum to the next minimum', 'The difference between extreme brightness values', 'The time of the first peak');

    const calculus = lessons('Calculus','Rates and accumulation');
    calculus.select('Read the sign of a derivative','Monotonicity','Use a derivative to describe intervals of change',
        'A differentiable function satisfies f′(x) = (x − 1)(x − 4) for every real x.',
        'It decreases between x = 1 and x = 4.', 'It has a local minimum at x = 4.',
        'It has a local minimum at x = 1.', 'Its value at x = 4 must be zero.');
    calculus.explain('An average rate for a curved path','Mean value theorem','Compare secant and tangent slopes',
        'The cart position in meters is s(t) = t² + 1 for times from 1 to 5 seconds.',
        'At what time in seconds does its instantaneous velocity equal its average velocity on this interval?', 3,
        'What must agree at that time?', 'The tangent slope and the secant slope between the endpoints',
        'The endpoint positions', 'The average position and the acceleration', 'The tangent slope and the position');

    const statistics = lessons('Statistics','Data and probability');
    statistics.select('Two draws from a bag','Conditional probability','Interpret how a first draw changes the second',
        'A bag contains 3 blue and 2 orange tiles. Draw two at random without replacement.',
        'The chance that both are blue is 3/10.', 'After an orange first draw, the chance of blue is 3/4.',
        'The two draws are independent.', 'The chance of two orange tiles is 4/25.');
    statistics.explain('Compare two response rates','Relative frequency','Compare groups of different sizes with proportions',
        'Of 40 students in the morning class, 18 responded. Of 60 students in the afternoon class, 24 responded.',
        'By how many percentage points does the morning response rate exceed the afternoon rate?', 5,
        'Why would comparing just the response counts be misleading?', 'The classes have different enrollment totals.',
        'Both groups responded at the same rate.', 'A larger response count always means a higher response rate.', 'The group with fewer students must have a lower response rate.');

    const finance = lessons('Financial math','Personal finance');
    finance.select('A price rises and falls','Percent change','Identify the base for successive percent changes',
        'A jacket priced at 80 dollars goes up 25% and then goes on sale for 25% off the new price.',
        'The new price before the sale is 100 dollars.', 'The sale price is 75 dollars.',
        'The changes cancel exactly.', 'The price goes down by 20 dollars during the sale.');
    finance.explain('Two refill options','Fixed and variable costs','Find the break-even quantity for two payment plans',
        'A refill station charges 2 dollars per liter. A reusable bottle costs 12 dollars and lowers the refill cost to 1.25 dollars per liter.',
        'At how many liters do the two options cost the same in total?', 16,
        'What does the difference in per-liter prices represent?', 'The savings per liter toward the cost of the bottle',
        'The fixed cost of the bottle', 'The number of refills required', 'The total cost of a liter after purchasing the bottle');

    scienceLessons(lessons);
}

function scienceLessons(lessons) {
    const physics = lessons('Physics','Motion and energy');
    physics.select('Two carts after a push','Momentum','Apply conservation of momentum in one dimension',
        'Two carts at rest push apart on a level track. External horizontal forces are negligible. A 2 kg cart moves east at 3 m/s. The other cart has mass 3 kg.',
        'The 3 kg cart moves west at 2 m/s.', 'The combined momentum is still zero.',
        'Both carts move at 3 m/s.', 'The heavier cart has more kinetic energy after the push.');
    physics.explain('A runner changes direction','Speed and velocity','Distinguish displacement from path length',
        'A runner travels 36 m east and then 12 m west in a total of 8 s. Take east as positive.',
        'What is the average velocity in m/s?', 3,
        'Why is the average speed greater than the magnitude of the average velocity?',
        'Both legs contribute positively to distance, but the second reduces displacement.',
        'The return trip takes no time.', 'Average speed depends only on the longer leg.', 'Velocity always has a negative sign.');

    const chemistry = lessons('Chemistry','Atoms and reactions');
    chemistry.select('Conserve atoms in a reaction','Reaction coefficients','Distinguish atom counts from molecule counts',
        'In a particle model, 2 H₂ molecules and 1 O₂ molecule react to form 2 H₂O molecules.',
        'Each side contains four hydrogen atoms.', 'The number of molecules decreases by one.',
        'Each side contains one oxygen atom.', 'There are more atoms after the reaction.');
    chemistry.explain('Identify the limiting reactant','Stoichiometry','Compare reactant inventories with a balanced ratio',
        'For N₂ + 3 H₂ → 2 NH₃, a model starts with 5 nitrogen molecules and 12 hydrogen molecules. Let the reaction proceed as far as possible.',
        'How many ammonia molecules form?', 8,
        'Why does the reaction stop?', 'All hydrogen is used and one nitrogen molecule remains.',
        'All nitrogen is used and three hydrogen molecules remain.', 'Both reactants run out together.', 'All nitrogen is used and seven hydrogen molecules remain.');

    const biology = lessons('Biology','Cells and ecology');
    biology.select('Follow alleles through a cross','Genetics','Distinguish genotype frequency from phenotype frequency',
        'At one gene, A is completely dominant over a. Cross Aa with aa. Each parent passes on one allele at random.',
        'Half the offspring are expected to be Aa.', 'Half the offspring are expected to show the recessive trait.',
        'One quarter are expected to be AA.', 'All offspring must show the dominant trait.');
    biology.explain('Estimate a population from a sample','Population sampling','Connect sample composition with a population estimate',
        'A field team marks 30 beetles and releases them. The marked beetles stay in the population and keep their marks. Later, 6 of 24 beetles in a random sample are marked. Assume the same marked fraction in the full population.',
        'What population size does this estimate suggest?', 120,
        'Which condition supports using the sample fraction?', 'Marked and unmarked beetles are equally likely to be sampled.',
        'All unmarked beetles avoid the traps.', 'The marks disappear before sampling.', 'The team samples only marked beetles.');

    const physical = lessons('Physical science','Matter and energy');
    physical.select('Three pieces of the same solid','Density','Identify properties that remain constant when a sample is cut',
        'A uniform block has mass 90 g and volume 30 cm³. It is cut into three equal pieces without loss of material.',
        'Each piece has a mass of 30 g.', 'Each piece has a density of 3 g/cm³.',
        'Each piece has a volume of 30 cm³.', 'The density of a piece is one third of the original density.');
    physical.explain('Energy through a model motor','Energy transfer','Apply energy conservation to a device',
        'A motor receives 200 J of electrical energy. It transfers 150 J to a lifting mechanism. The rest becomes heat and sound.',
        'What percent of the input energy reaches the lifting mechanism?', 75,
        'How is energy conserved in this model?', 'The lifting, heating and sound transfers add up to the input.',
        'Unused energy disappears.', 'Heat and sound count as extra electrical input.', 'The lifting transfer must equal the full input.');

    const earth = lessons('Earth science','Earth systems');
    earth.select('Which event happened first?','Relative dating','Use superposition and cross-cutting relationships',
        'Undisturbed sedimentary layers A, B and C lie in order from bottom to top. A crack cuts A and B but ends below C. Layer C was deposited after the crack formed.',
        'Layer A is older than layer B.', 'The crack formed after layer B was deposited.',
        'Layer C is the oldest layer.', 'The crack is older than layer A.');
    earth.explain('A river after two storms','Runoff','Interpret a water budget after a change in land cover',
        'Two storms each drop 50 mm of rain on a site. Before paving, runoff is 12 mm. After paving, runoff is 32 mm. Ignore evaporation and surface storage.',
        'How many fewer millimeters of water soak into the ground after paving?', 20,
        'What accounts for this difference in the water budget?', 'A larger share of the same rainfall leaves as runoff.',
        'The second storm supplies more rain.', 'Water soaking in increases by the same amount as runoff.', 'There is no runoff in the first storm.');

    const environment = lessons('Environmental science','Ecosystems and climate');
    environment.select('Population change at a reserve','Population balance','Account for births, deaths, immigration and emigration',
        'A reserve starts with 120 deer. During the year, 24 are born, 9 die, 6 enter the reserve and 11 leave.',
        'Births minus deaths add 15 deer.', 'The final population is 130 deer.',
        'Migration adds five deer.', 'The population falls by ten deer.');
    environment.explain('Electricity in a school building','Resource efficiency','Compare electricity savings under equal operating conditions',
        'A school replaces 20 lamps rated at 60 W with 20 lamps rated at 10 W. Each replacement provides the same light output as the original. Each lamp runs for 5 hours per day. There are 1,000 Wh in 1 kWh.',
        'How many kilowatt-hours are saved each day?', 5,
        'What makes the comparison fair?', 'Both sets have the same number of lamps operating for the same time.',
        'Both sets use the same power per lamp.', 'Only the replacement lamps operate for five hours.', 'The lamps must all be rated at 60 W.');

    const anatomy = lessons('Anatomy','Human body systems');
    anatomy.select('Trace a blood cell through a model','Circulation','Track the sequence of chambers and vessels',
        'Trace a red blood cell through this model of normal human circulation. Right atrium → right ventricle → vessels X → lung capillaries → vessels Y → left atrium.',
        'The vessels at X are pulmonary arteries.', 'Blood at Y carries more oxygen than blood at X.',
        'The vessels at Y are the venae cavae.', 'Blood at X has just picked up oxygen in the lungs.');
    anatomy.explain('Ventilation in a lung model','Respiratory volumes','Calculate a per-minute volume from a rate and a volume',
        'A teaching model moves 0.5 liter of air into its lungs per breath. The pump produces 16 breaths each minute.',
        'How many liters enter the model lungs in one minute?', 8,
        'Which change keeps the same volume per minute?', 'Moving 1 liter per breath at 8 breaths per minute',
        'Moving 0.5 liter per breath at 8 breaths per minute', 'Moving 1 liter per breath at 16 breaths per minute', 'Moving 0.25 liter per breath at 24 breaths per minute');

    const astronomy = lessons('Astronomy','Stars and orbits');
    astronomy.select('Compare apparent brightness','Inverse-square relationships','Compare equal light sources at different distances',
        'Two identical stars are 4 and 12 light-years from a detector. In this model brightness is inversely proportional to distance squared.',
        'The farther star is three times as distant.', 'The nearer star appears nine times as bright.',
        'The two stars appear equally bright.', 'The farther star appears one third as bright.');
    astronomy.explain('Time between eclipses in a model','Cycles','Calculate a period from repeated events',
        'A model moon passes through its planet’s shadow at 2, 8, 14 and 20 hours. The spacing stays constant.',
        'At what hour will the next passage occur?', 26,
        'How can you find the period from the first and last observations?',
        'Divide their elapsed time by the three intervals.', 'Divide their elapsed time by four observations.',
        'Use the time of the last observation.', 'Subtract the final interval from the elapsed time.');

    const measurement = lessons('Measurement','Tools and units');
    measurement.select('Judge a set of balance readings','Accuracy and precision','Separate closeness to a reference from repeatability',
        'A 50.0 g reference mass gives readings of 52.1 g, 52.0 g and 51.9 g on one balance.',
        'The readings span 0.2 g.', 'The mean reading is 2.0 g above the reference.',
        'The readings span 2.0 g.', 'The mean reading equals the reference mass.');
    measurement.explain('Start away from a broken zero','Scale intervals','Measure a length using two readings',
        'The zero end of a ruler is damaged. A strip starts at the 3.4 cm mark and ends at the 12.1 cm mark.',
        'How long is the strip in centimeters?', 8.7,
        'Why can this ruler still measure the strip?', 'The difference between the two readings gives the length.',
        'The right reading alone always gives length.', 'Adding the two readings removes the damage.', 'The start reading can be rounded to zero.');

    const science = lessons('Science','Scientific investigations');
    science.select('Check a prediction against the observations','Interpreting evidence','Distinguish direct observations from extrapolation',
        'A team predicted every extra hour of light would increase growth. In its trial, seedlings given 4, 6 and 8 hours of light grew 3, 5 and 5 cm respectively.',
        'The 6-hour and 8-hour groups had equal growth.', 'The results contradict a strict increase over every interval.',
        'The 4-hour group grew the most.', 'The results establish the growth at 10 hours.');
    science.explain('Recover a missing trial','Means and replication','Use a reported mean to check raw measurements',
        'Four trials had a mean of 18 seconds. The surviving records show 16, 17 and 20 seconds.',
        'How many seconds did the missing trial take?', 19,
        'Which check verifies your result?', 'All four times add to four times the mean.',
        'The median must equal the mean.', 'The missing value must equal the mean.', 'The three recorded times must add to 18.');

    const engineering = lessons('Engineering','Design constraints');
    engineering.select('A bridge with two limits','Trade-offs','Identify designs satisfying two boundary conditions',
        'A model bridge must support at least 12 kg and have a mass no greater than 300 g. Each listed load is the most that bridge can support.',
        'A 300 g bridge supporting 12 kg meets both limits.', 'A 280 g bridge supporting 13 kg meets both limits.',
        'A 310 g bridge supporting 15 kg meets both limits.', 'A 250 g bridge supporting 11 kg meets both limits.');
    engineering.explain('Fit a shaft through a sleeve','Manufacturing tolerances','Reason about clearance at the extremes of production',
        'A model shaft diameter ranges from 19.8 to 20.2 mm. A sleeve’s inner diameter ranges from 20.5 to 20.9 mm. Define diametral clearance as inner diameter minus shaft diameter.',
        'What is the smallest possible diametral clearance in millimeters?', 0.3,
        'Which pair of parts gives that smallest clearance?', 'The smallest opening and the largest shaft',
        'The largest opening and the smallest shaft', 'The largest opening and the largest shaft', 'The smallest opening and the smallest shaft');
}
