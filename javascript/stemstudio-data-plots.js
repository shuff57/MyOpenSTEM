// Native graph starters. Only the locks and scales are public. Every missing
// coordinate earns one point, including each axis of a fully movable point.
const axis = (label,min,max,step=1,divisions=1) => ({label,min,max,step,divisions});
const given = (x,y) => ({lock:[x,y], target:[x,y,1]});
const findY = (x,y) => ({lock:[x,null], target:[x,y,1]});
const findX = (x,y) => ({lock:[null,y], target:[x,y,1]});
const findBoth = (x,y) => ({lock:[null,null], target:[x,y,2]});

function plot(x,y,rows,connect=false) {
    const locks=rows.map(row=>row.lock);
    return {
        type:'figurepoints', labels:'ABCDEFGHIJKL'.slice(0,rows.length),
        graph:{x,y,locks,connect}, targets:rows.map(row=>row.target),
        points:locks.flat().filter(value=>value===null).length,
        scoring:locks.some(([x,y])=>x===null && y===null)?'axis':'point'
    };
}

export function dataPlots(course) {
    course('Middle school math','Ratios, data and shapes')(
        'Mix paint for a mural','Foundation','Equivalent ratios','Scale a paint recipe in both directions',
        'A mural color uses 2 cups of blue paint for every 3 cups of yellow. Keep that color as you plot mixes using 4 cups of blue at B, 9 cups of yellow at C and 8 cups of blue at D.',
        plot(axis('Blue paint (cups)',0,10,2,2),axis('Yellow paint (cups)',0,14,2,2),
            [given(2,3),findY(4,6),findX(6,9),findY(8,12)],true));

    course('Algebra 1 / IM1','Linear relationships')(
        'A candle burns down','Practice','Linear decay','Use two readings to predict a height and a time',
        'A candle burns at a constant rate. It is 18 cm tall when lit and 14 cm tall after 2 hours. Plot its height after 5 hours at C. Place D when the candle is 4 cm tall.',
        plot(axis('Time since lighting (h)',0,8),axis('Height (cm)',0,20,2,2),
            [given(0,18),given(2,14),findY(5,8),findX(7,4)],true));

    course('Geometry / IM2','Transformations')(
        'Rotate the stage lights','Practice','Quarter turns','Predict positions after a rotation about the origin',
        'Three lights on a stage start at (2, 1), (−3, 1) and (−1, −4) in meters. The stage turns 90° counterclockwise about the origin. A shows the first light after the turn. Plot the new positions of the second and third lights at B and C.',
        plot(axis('East of center (m)',-5,5),axis('North of center (m)',-5,5),
            [given(-1,2),findBoth(-1,-3),findBoth(4,-1)]));

    course('Algebra 2 / IM3','Functions and inverses')(
        'Locate the crest of a fountain','Practice','Quadratic models','Find the vertex and a symmetric pair of heights',
        'At horizontal distance x meters from a nozzle, a model water jet has height 8 − (x − 4)² / 2 meters. Plot the heights at 2 m and 6 m at B and D. Place C at the highest point of the jet.',
        plot(axis('Horizontal distance (m)',0,8),axis('Height (m)',0,10),
            [given(0,0),findY(2,6),findBoth(4,8),findY(6,6),given(8,0)]));

    course('Precalculus','Trigonometry and vectors')(
        'One turn of an observation wheel','Practice','Periodic motion','Use radius and center height to sample a periodic function',
        'An observation wheel has radius 10 m and a hub 12 m above the ground. A car starts at the bottom and makes one turn in 8 minutes at constant speed. Plot its height after each of the next four quarter turns.',
        plot(axis('Elapsed time (min)',0,8),axis('Car height (m)',0,24,4,2),
            [given(0,2),findY(2,12),findY(4,22),findY(6,12),findY(8,2)]));

    course('Calculus','Rates and accumulation')(
        'Accumulate a changing flow','Practice','Signed area','Accumulate a piecewise constant net flow from an initial volume',
        'A tank starts with 6 L. In three successive 2-minute intervals, the net flow into the tank is +3, −2 and +1 liters per minute, respectively. Flow is constant within each interval. Plot the volume at each interval end.',
        plot(axis('Time (min)',0,6),axis('Water volume (L)',0,14,2,2),
            [given(0,6),findY(2,12),findY(4,8),findY(6,10)],true));

    course('Statistics','Data and probability')(
        'How many have finished?','Foundation','Cumulative frequency','Convert counts in disjoint intervals to cumulative counts',
        'A race has no finishers at time zero. In the four successive 2-minute intervals, 3, 5, 3 and 1 runners finish. Include a finish on a boundary in the interval ending there. Plot the total number finished by each interval end.',
        plot(axis('Race time (min)',0,8,2),axis('Finishers (count)',0,12,2,2),
            [given(0,0),findY(2,3),findY(4,8),findY(6,11),findY(8,12)]));

    course('Financial math','Personal finance')(
        'Track a loan after each payment','Challenge','Reducing balance','Apply interest before each annual payment',
        'A loan starts at 500 dollars. At the end of each year, 10% interest is added to the current balance. A payment of 100 dollars is then made. Plot the balance just after the first and second payments.',
        plot(axis('Payments made (count)',0,2),axis('Balance (dollars)',375,525,25,5),
            [given(0,500),findY(1,450),findY(2,395)]));

    course('Physics','Motion and energy')(
        'Reverse a cart with impulses','Practice','Impulse and momentum','Apply successive signed changes to momentum',
        'A 2 kg cart moves east at 3 m/s. East is positive. The cart receives two westward impulses of 4 N·s and then 6 N·s. Subtract each impulse magnitude from the momentum and plot the result after each impulse. Use 1 N·s = 1 kg m/s.',
        plot(axis('Impulses (count)',0,2),axis('Momentum (kg m/s)',-6,8,2,2),
            [given(0,6),findY(1,2),findY(2,-4)]));

    course('Chemistry','Atoms and reactions')(
        'When does the product level off?','Practice','Limiting reactants','Find the maximum number of product molecules in each mixture',
        'In a particle model, 2 X atoms and 1 Y atom form one molecule of product. Each separate mixture starts with 6 X atoms. Plot the number of whole molecules formed with 1, 2, 3 and 5 Y atoms if the reaction goes as far as possible.',
        plot(axis('Y atoms added (count)',0,5),axis('Molecules formed (count)',0,4),
            [given(0,0),findY(1,1),findY(2,2),findY(3,3),findY(5,3)]));

    course('Biology','Cells and ecology')(
        'Seedling density across four plots','Foundation','Population density','Convert equal-area counts to densities and plot the observations',
        'Four plots each cover 2 square meters. At 2, 4, 6 and 8 hours of daily light the plots contain 6, 12, 10 and 18 seedlings, respectively. A shows the first density. Plot the other three densities in seedlings per square meter.',
        plot(axis('Daily light (h)',0,8,2),axis('Seedlings per square meter',0,10),
            [given(2,3),findY(4,6),findY(6,5),findY(8,9)]));

    course('Physical science','Matter and energy')(
        'A pause in cooling','Practice','Cooling curves','Locate the changes in rate on a cooling curve',
        'A sample starts at 20 °C. It cools by 4 °C per minute for 3 minutes, stays at that temperature for 2 minutes, then cools by 2 °C per minute. Plot B at the start of the pause, C at its end and D at minute 8.',
        plot(axis('Time (min)',0,8),axis('Temperature (°C)',0,22,2,2),
            [given(0,20),findY(3,8),findBoth(5,8),findY(8,2)],true));

    course('Earth science','Earth systems')(
        'Delay between seismic arrivals','Challenge','Wave travel times','Subtract two travel times at each station distance',
        'Two waves leave the same source at the same instant. In this model their speeds are 6 km/s and 4 km/s. At stations 12, 24 and 36 km away, plot how many seconds the slower wave arrives after the faster one.',
        plot(axis('Source distance (km)',0,36,6),axis('Arrival delay (s)',0,4,1,2),
            [given(0,0),findY(12,1),findY(24,2),findY(36,3)],true));

    course('Environmental science','Ecosystems and climate')(
        'Compare filter removal rates','Practice','Water quality','Compare concentration reductions as percentages of different inlet values',
        'Equal volumes of water enter and leave each filter. A shows the unfiltered reference. With 1 layer the concentration drops from 40 to 30 mg/L. With 2 layers it drops from 50 to 20 mg/L and with 3 layers from 80 to 16 mg/L. Plot the percentage removed in each trial.',
        plot(axis('Filter layers (count)',0,3),axis('Removed (%)',0,100,10,2),
            [given(0,0),findY(1,25),findY(2,60),findY(3,80)]));

    course('Anatomy','Human body systems')(
        'Elbow motion on a model arm','Foundation','Joint movement','Find angular displacement from paired joint readings',
        'A model elbow moves from 20° to 80° in trial 1, from 35° to 110° in trial 2, from 50° to 140° in trial 3 and from 40° to 95° in trial 4. A shows the first change. Plot the angle swept in each remaining trial.',
        plot(axis('Trial number',1,4),axis('Angle swept (°)',40,100,10,2),
            [given(1,60),findY(2,75),findY(3,90),findY(4,55)]));

    course('Astronomy','Stars and orbits')(
        'Light at distant detectors','Challenge','Inverse-square models','Apply inverse-square scaling to the light received at several distances',
        'A model star produces a light reading of 36 units at a distance of 1 astronomical unit (AU). At r AU the reading is 36 divided by the square of r. Plot the readings at 2, 3 and 6 AU.',
        plot(axis('Distance (AU)',1,6),axis('Light reading (units)',0,40,5,5),
            [given(1,36),findY(2,9),findY(3,4),findY(6,1)]));

    course('Measurement','Tools and units')(
        'Check a ruler for signed error','Practice','Calibration','Convert centimeters to millimeters and retain the sign of the error',
        'Blocks of known length 2, 4, 6 and 8 cm give ruler readings of 2.1, 3.8, 6.1 and 7.9 cm, respectively. Error is the reading minus the known length. A shows the first error. Plot the rest in millimeters.',
        plot(axis('Known length (cm)',0,8,2),axis('Reading error (mm)',-3,3),
            [given(2,1),findY(4,-2),findY(6,1),findY(8,-1)]));

    course('Science','Scientific investigations')(
        'Median fall time of paper rotors','Practice','Repeated measurements','Summarize repeated trials with a median before plotting',
        'A paper rotor with 2 cm blades takes 1, 2 and 1.5 seconds to fall. Times for 4 cm blades are 3, 2 and 2.5 seconds. For 6 cm they are 4, 8 and 3 seconds. For 8 cm they are 4, 3 and 3.5 seconds. A shows the first median. Plot the others.',
        plot(axis('Blade length (cm)',0,8,2),axis('Median fall time (s)',0,5,1,2),
            [given(2,1.5),findY(4,2.5),findY(6,4),findY(8,3.5)]));

    course('Engineering','Design constraints')(
        'Select a driven gear','Challenge','Gear ratios','Match tooth counts and speeds using the number of teeth passing per minute',
        'A 12-tooth gear turning at 60 rpm drives a second gear. The same number of teeth on each gear pass the contact point per minute. Plot the driven speed for 16 teeth at B and 36 teeth at D. At C find the tooth count for 30 rpm.',
        plot(axis('Driven gear (teeth)',12,40,4),axis('Driven speed (rpm)',0,70,10,2),
            [given(12,60),findY(16,45),findX(24,30),findY(36,20)]));
}
