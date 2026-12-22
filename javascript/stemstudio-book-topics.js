// These are questions about the published CHEM 11 figures. Their student
// descriptions give the observations needed for the task, without a worked key.
const number=(prompt,value,points=1)=>({type:'number',prompt,number:String(value),tolerance:'0',points});
const measured=(prompt,value)=>({type:'number',prompt,number:String(value),sigfigs:'3',points:1});
const onSpectrum=(y,...args)=>({...number(...args),pin:{x:72,y,width:37}});
const choice=(prompt,correct,wrong1,wrong2,wrong3)=>({type:'choices',prompt,correct,wrong1,wrong2,wrong3,points:1});
const multipart=(...parts)=>({type:'multipart',parts,points:parts.reduce((sum,part)=>sum+part.points,0)});
const cooled=(salt,grams,state)=>[salt,{answer:String(grams)},{answer:state,options:['Saturated','Unsaturated']}];

export function bookTopics() {
    const entries=[];
    function add(slug,section,title,topic,level,objective,alt,prompt,fields) {
        const diagram={id:'book-chem-11-'+slug,alt};
        const question={title,prompt,diagram,...fields};
        entries.push({title,subject:'Chemistry',unit:'CHEM 11 · '+section,topic,level,objective,
            description:'bookSHelf CHEM 11 textbook figure · '+topic,question});
    }

    add('density-by-displacement','1.3','How a trapped bubble affects density','Water displacement and density','Practice',
        'Calculate density from two cylinder readings and identify a source of measurement error',
        'A cylinder with 1 mL divisions reads 10.0 mL before the rock goes in and 14.5 mL with the rock fully submerged.',
        'A dry, nonporous rock has a mass of 12.60 g. The figure shows a trial with no bubbles. In a second trial a 0.5 mL air bubble clings to the fully submerged rock. No water spills. Round both densities to the nearest 0.1 g/mL.',
        multipart(
            number('Density of the rock in the first trial in g/mL',2.8),
            number('Density calculated in the second trial if the bubble is ignored, in g/mL',2.5),
            choice('Why does the second trial give a different result?',
                'The bubble displaces extra water without changing the dry mass used in the calculation.',
                'The bubble reduces the amount of water displaced by the fully submerged rock.',
                'The air trapped under water increases the dry mass recorded before immersion.',
                'The air makes the rock itself expand by the volume of the bubble.')));

    add('definition-measurement','1.1','Water lost by a hydrate','Mass percent and hydrates','Challenge',
        'Use a digital balance and the change in mass on heating to determine the percent water in a hydrate',
        'A solid rests on the digital balance. The display and the line beneath it both read 24.82 g.',
        'The solid on the balance is a hydrate. After all the water is driven off, the remaining salt is cooled and weighed. The dry salt alone has a mass of 16.90 g. Only water is lost.',
        multipart(
            number('Mass of water lost in g',7.92),
            number('Water as a percentage of the original hydrate mass, to the nearest tenth of a percent',31.9,2),
            choice('Suppose some water had remained in the salt at the final weighing. How would that affect the calculated percent water?',
                'Too low because the measured loss would be smaller.',
                'Too high because the remaining water would count as water lost.',
                'Too high because the measured mass of the salt would be too small.',
                'Unchanged because the original mass of the hydrate was measured correctly.')));

    add('meniscus-at-eye-level','1.1','Diluting a measured sample','Meniscus readings and dilution','Practice',
        'Use a graduated cylinder reading and conservation of solute to calculate the final concentration',
        'The eye-level line meets the bottom of the meniscus three tenths of the way from the 24 mL mark to the 25 mL mark.',
        'The cylinder contains 0.400 mol/L NaCl solution. Read the bottom of the meniscus to the nearest 0.1 mL. Transfer all the solution to a volumetric flask, rinse the cylinder into the flask and add water to a final volume of 100.0 mL. Enter three significant figures for each calculation.',
        multipart(
            measured('Amount of NaCl in the original sample in mmol',9.72),
            measured('Final NaCl concentration in mol/L',0.0972),
            choice('What if some NaCl stayed in the cylinder but the flask was still filled to the mark?',
                'The final concentration would be lower because fewer moles reached the flask.',
                'The final concentration would be higher because the transferred volume was smaller.',
                'The final concentration would be unchanged because the flask volume was the same.',
                'The final concentration would be unchanged because the stock solution was uniform.')));

    add('meteorite-neon-spectrum','3.1','When two neon peaks merge','Isotopes and mass spectra','Challenge',
        'Calculate ion counts from a mass spectrum and predict how a peak assignment changes the reported mean',
        'For singly charged neon ions, the peaks at nominal m/z 20, 21 and 22 have abundances of 91.84%, 0.47% and 7.69%, respectively.',
        'Use the three bars in the meteorite neon spectrum. Model 20,000 singly charged ions using the exact percentages printed above the bars. Neon has 10 protons. For each ion, nominal m/z equals its mass number. A second instrument counts every ion but records every ion at m/z 21 as m/z 20. All other assignments are correct.',
        multipart(
            onSpectrum(15,'Actual number of ions with 11 neutrons',94),
            onSpectrum(35,'Percentage the second instrument reports at m/z 20, to two decimal places',92.31),
            onSpectrum(55,'Change in the weighted mean mass number (reported mean minus actual mean), to four decimal places',-0.0047,2)));

    add('solubility-observations','6.1','Crystals after cooling','Solubility and saturation','Practice',
        'Use paired solubility observations to predict crystallization and classify the remaining solutions',
        'Approximate grams of solute per 100 g of water at 20 °C and 60 °C, respectively, are KNO₃ 30 and 110, NaCl 36 and 37, and Ce₂(SO₄)₃ 11 and 3.',
        'At 60 °C, each beaker contains a saturated solution of one listed salt in 50 g of water, with no solid present. Cool to 20 °C and wait for equilibrium. Use the printed bar values as the model solubilities. No water evaporates or enters the crystals. Enter 0 if no solid forms and classify the liquid left at 20 °C.',
        {type:'table',points:6,table:{exact:true,rows:[
            ['Salt','Crystals formed (g)','Liquid at 20 °C'],
            cooled('KNO₃',40,'Saturated'),cooled('NaCl',0.5,'Saturated'),cooled('Ce₂(SO₄)₃',0,'Unsaturated')
        ]}});

    add('molecular-prefixes','3.2','Count atoms from molecular names','Molecular prefixes and covalent nomenclature','Practice',
        'Use the prefixes in a binary molecular name to count atoms and work backwards from a total',
        'The examples show nitrogen dioxide, NO₂, with one nitrogen and two oxygen atoms, and dinitrogen tetroxide, N₂O₄, with two nitrogen and four oxygen atoms.',
        'Use the naming pattern in the diagram to complete both rows. Each row models a separate sample of whole molecules. Count atoms in the entire sample, including both elements in the total.',
        {type:'table',points:6,table:{exact:true,rows:[
            ['Compound','Molecules','N atoms','O atoms','Total atoms'],
            ['Dinitrogen trioxide','4',{answer:'8'},{answer:'12'},{answer:'20'}],
            ['Dinitrogen pentoxide',{answer:'3'},{answer:'6'},{answer:'15'},'21']
        ]}});

    add('acid-name-patterns','3.2','Names on four reagent labels','Acid nomenclature and oxyanions','Foundation',
        'Distinguish a hydrogen halide gas from its aqueous acid and use nitrate and nitrite endings to name oxyacids',
        'HCl(g) is hydrogen chloride and HCl(aq) is hydrochloric acid. The sulfate ion gives sulfuric acid and the sulfite ion gives sulfurous acid.',
        'Use both naming patterns in the diagram to match the four reagent labels to their names. For the two oxyacids, the corresponding anion is given in parentheses.',
        {type:'matching',points:4,
            item1:'HBr(g)',match1:'Hydrogen bromide',
            item2:'HBr(aq)',match2:'Hydrobromic acid',
            item3:'HNO₃(aq) (nitrate)',match3:'Nitric acid',
            item4:'HNO₂(aq) (nitrite)',match4:'Nitrous acid'});

    add('thermal-equilibrium','2.3','Two metal blocks in contact','Thermal equilibrium and heat capacity','Challenge',
        'Use conservation of energy to find the equilibrium temperature of blocks with unequal heat capacities',
        'The warm and cool blocks start apart. In contact, heat flows from the warmer block to the cooler block until they share one temperature and net heat transfer stops.',
        'Model the three stages with two metal blocks that exchange heat only with each other. The warm block starts at 68 °C and has a heat capacity of 90 J/°C. The cool block starts at 20 °C and has a heat capacity of 150 J/°C. Treat these values as exact. The heat capacities stay constant and neither block changes phase.',
        multipart(
            number('Common final temperature in °C',38,2),
            number('Energy gained by the initially cool block in J',2700),
            choice('Repeat with twice the mass of the same cool metal. Both starting temperatures and the warm block stay the same. What happens to the final temperature?',
                'It falls because the cool block now needs more energy per degree of warming.',
                'It rises because the cool block now needs more energy per degree of warming.',
                'It stays the same because only the starting temperatures matter.',
                'It stays the same because the two blocks still exchange equal amounts of energy.')));

    add('mass-moles-entities','4.3','Count ions in calcium chloride','Molar mass and the Avogadro constant','Practice',
        'Convert between sample mass and numbers of ions using moles of ionic formula units',
        'In the map, divide mass in grams by molar mass to get moles. Multiply moles by the Avogadro constant to count entities. The reverse arrows divide by the Avogadro constant and multiply by molar mass.',
        'Use the conversion map in both directions for anhydrous CaCl₂. Count formula units before counting individual ions. Use a molar mass of 111.0 g/mol and an Avogadro constant of 6.022 × 10²³ per mole. Round only the final answers to three significant figures.',
        multipart(
            measured('Amount of CaCl₂ in an 8.88 g sample, in mol','0.0800'),
            measured('Number of chloride ions in that sample, in units of 10²² ions','9.64'),
            measured('Mass in g of a second sample containing 1.50 × 10²³ chloride ions','13.8')));

    add('limiting-particle-counts','4.4','Add more of the limiting reactant','Stoichiometry and limiting reactants','Challenge',
        'Use particle counts to find the yield and excess reactant after adding more of the limiting reagent',
        'The left side shows six H₂ and four Cl₂ molecules. On the right, eight HCl molecules sit above a box with two H₂ molecules. All Cl₂ has reacted. Each reacting pair of H₂ and Cl₂ makes two HCl molecules.',
        'Start with the entire right-hand column, including the molecules above the shaded box. Add five molecules of the reactant that ran out in the first reaction. Use the same reacting sets as in the drawing until no more complete sets can react. Keep all the original product.',
        multipart(
            number('Total number of product molecules after the second reaction',12),
            number('Number of newly added molecules that remain unreacted',3),
            number('Percentage of all molecules in the final mixture that are product molecules',80,2)));

    add('valence-transfer','5.1','Charge balance with a different metal','Valence electrons, ionic bonding and redox','Practice',
        'Extend a one-electron transfer model to magnesium and identify oxidation and reduction',
        'A sodium atom with one outer electron transfers it to a chlorine atom with seven outer electrons. The products are Na⁺ and Cl⁻. The chloride ion has eight outer electrons.',
        'Keep the same nonmetal as in the drawing, but replace the metal with magnesium. Use the ionic model shown. Each magnesium atom has 12 protons and loses two electrons. Each nonmetal atom gains as many electrons as in the drawing.',
        multipart(
            number('Total number of electrons in one resulting magnesium ion',10),
            number('Number of nonmetal atoms needed to accept all the electrons lost by three magnesium atoms',6),
            choice('Which description applies to both the transfer in the diagram and the reaction with magnesium?',
                'The metal is oxidized and the nonmetal is reduced.',
                'The metal is reduced and the nonmetal is oxidized.',
                'Both elements are oxidized.',
                'Both elements are reduced.')));

    add('dilution-comparison','6.2','Trace a stock solution through two flasks','Serial dilution and molarity','Challenge',
        'Work backwards through two measured dilutions and distinguish the amount transferred from the final concentration',
        'The stock cylinder contains a smaller volume of copper nitrate solution. Adding solvent gives a larger volume of paler solution with the same amount of dissolved copper nitrate.',
        'The drawing illustrates one dilution. For this two-step experiment, use the measured volumes below. Dilute 20.0 mL of stock solution to 50.0 mL in flask A and mix. Transfer 10.0 mL from A to flask B and dilute to 25.0 mL. The concentration in B is 0.0240 mol/L. No solute is spilled or reacts. Give three significant figures for each answer.',
        multipart(
            measured('Concentration in flask A before the transfer, in mol/L','0.0600'),
            measured('Concentration of the original stock solution in mol/L','0.150'),
            measured('Percentage of the solute originally put into A that ends up in B','20.0')));

    add('boyle-comparison','7.1','Track a compression on two Boyle’s law plots','Boyle’s law and inverse volume','Practice',
        'Connect pressure and volume to the slope of a linearized ideal gas graph',
        'At fixed temperature and amount, pressure falls along a curve as volume increases on the left. On the right, pressure rises on a straight line through the origin as reciprocal volume increases. The dots mark the same state near the low-pressure end of each plot.',
        'Both dots represent an ideal gas at 96 kPa absolute pressure and 2.5 L. Compress the same gas to 1.5 L at constant temperature. Use kPa for pressure and litres for volume. Treat the values as exact.',
        multipart(
            number('Final absolute pressure in kPa',160),
            number('Slope of the straight line on the right in kPa·L',240),
            choice('Relative to the original dots, where does the new point lie horizontally on each plot?',
                'Left on the volume plot and right on the reciprocal volume plot.',
                'Right on the volume plot and left on the reciprocal volume plot.',
                'Left on both plots.',
                'Right on both plots.')));
    return entries;
}
