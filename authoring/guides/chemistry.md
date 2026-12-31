# Interactive chemistry questions

## Rules

Start with the quantity the student should submit. Use the ordinary question types, keys, weights and tolerances. In the question editor put each model around its own answer boxes **once** in the HTML view. A student can still type, pick an option or use an accessible theme when the drawing is unavailable.

- Use `chemistry` in the interaction column of the plan. Keep `guided-practice` for staged hints and worked solutions, and `answer-controls` for exact entry or other choices.
- Put only printed givens in the attributes. Build them from the same version as the prompt. Keep coefficients, electron totals, target shapes, conversions, answers and intermediate calculations out of the markup. Do not compute a second answer from a student's prediction.
- Keep a descriptive label on each field. Separate model controls from prompts with teacher-graded explanations. Keep instructions for rounding, units and writing a coefficient of 1 visible without the diagram.
- Try an incomplete response, an explicit zero, an incorrect submission and a correction. Save, reopen, change one field, then check the other fields, hints, scoring and solution release. Check all versions with the book tools and inspect the drawing on a phone and with the keyboard.

## Question code

For each example choose **Multipart**, paste the first block into **Common control** and the next block into **Question text** in HTML mode. Use the same part order in both. The examples use fixed values so you can verify them before adding variation.

### Balance a reaction

The student selects a formula and changes its coefficient. The bars compare the atom counts on the two sides. They do not decide the smallest ratio. The key still requires that ratio.

```control balance
$anstypes = array("number","number","number")
$answer = array(2,1,2)
$abstolerance = 0.00001
```

```qtext balance
<p>Balance the equation for the formation of water. Use the smallest positive whole numbers. Include 1.</p>
<div class="stem-chem" data-kind="balance" data-equation="H₂ + O₂ → H₂O">
  <p>Reactants $answerbox[0] H₂ + $answerbox[1] O₂</p>
  <p>Products $answerbox[2] H₂O</p>
</div>
```

Use one numeric box per formula in reading order. Separate terms with + and the sides with →. The model understands element symbols, digits or subscripts, parentheses, superscript ionic charges and (s), (l), (g) or (aq). Include no leading coefficients. Limit a model to 12 terms. Use `data-display="compare"` when another part asks for an atom total. Charge comparisons always hide totals. Keep a question that asks students to supply the formulas separate.

Other equation tasks use the same `div.stem-chem` wrapper.

| data-kind | Put inside the wrapper | Additional attributes |
|---|---|---|
| `trace` | One numeric tally per element. For a selection task, include the single radio group of complete equations before those tallies. | `data-elements="H\|O"` in box order. Give the printed `data-equation` if there is no radio group. A fixed equation can also be highlighted with conceptual choices and no tally. |
| `trace` with `data-display="sides"` | Two numeric tallies, left then right | One or more printed equations separated by a vertical bar in `data-equation`. Use the same A, B, C order as the prompt. |
| `ions` | A single select-all group of possible spectator ions | Use plain, distinct ion labels. Each crossed-out chip toggles its checkbox. |
| `solution` | A single radio group of particle descriptions | Give the printed formula in `data-solute`. Use an English solid description, a neutral atom description and a printed ionic alternative such as Ca²⁺(aq) + 2Cl⁻(aq). Use short labels and small formulas with at most six particles per unit in each sketch. |

### Rotate an arrangement

The two counters set the proposed neighbor and lone-pair counts. The student supplies the total separately. Drag or focus the picture and use arrow keys to rotate. Hiding the lone pairs changes only the view.

```control geometry
$anstypes = array("number","number","number")
$answer = array(3,1,4)
$abstolerance = 0.00001
```

```qtext geometry
<p>Use the Lewis structure of NH₃. Count around N. Record zero if a count is zero.</p>
<div class="stem-chem" data-kind="geometry" data-model="build" data-species="NH₃" data-centers="N">
  <p>Bonded neighbors $answerbox[0]</p>
  <p>Central lone pairs $answerbox[1]</p>
  <p>Total electron domains $answerbox[2]</p>
</div>
```

For a domain count alone, omit `data-model` and use one numeric field per species. For example, `data-species="CO₂|BF₃"` takes `data-centers="C|B"`. Only use `data-pairs` for a given, common number of central lone pairs. The default is zero. With `data-model="directions"`, use a given pair count and two boxes for bonded directions and total domains. One multiple bond counts as one direction. The picture shows ideal arrangements with two to six domains. Confirm the center for each molecule. Water has O at the center even though H appears first.

### Edit a Lewis structure

Use `data-kind="lewis"` with a printed `data-species` and the following fields in order. Give all numeric fields whole-number answers. Show a bond menu as a dropdown with the labels “single”, “double” and “triple”, optionally preceded by –, = and ≡. The order of these choices can shuffle.

| Layout | Printed groups | Original fields |
|---|---|---|
| Default | `data-atoms="C\|O"` for CO | Valence electrons, bond dropdown, left lone pairs, right lone pairs |
| `data-layout="symmetric"` | `data-atoms="C\|O"` for CO₂, center first | Valence electrons, common bond dropdown, central lone pairs, lone pairs on **each** equivalent outer atom |
| `data-layout="hydrogen"` | `data-atoms="N"` for NH₃ | Valence electrons, number of single bonds to H, central lone pairs |

Tap the bond to cycle its order. Tap the atoms to place pairs. Use **Set zero** for a deliberate zero and **Clear zero** to return to a blank. The model supports at most four sites on the center. Use another task for resonance, inequivalent terminal atoms in a three-atom model, or free drawing.

### Predict a measurement

The piston starts blank. Its dashed line marks only the stated starting volume. The instrument, zoomable scale and exact field all edit the same response.

```control piston
$anstypes = array("number")
$answer = array(3)
$abstolerance = 0.005
```

```qtext piston
<p>A gas occupies 2.00 L at 150 kPa. Its temperature and amount stay constant. Find its volume at 100 kPa.</p>
<div class="stem-chem" data-kind="piston" data-initial="2.00" data-unit="L">
  <div class="stem-axis" data-min="0" data-max="6" data-step="0.01" data-precision="2">
    <p>Final volume in L, to two decimal places $answerbox[0]</p>
  </div>
</div>
```

Drag, tap or focus the instrument and use the arrow keys. Page Up and Page Down move ten steps. Home and End reach the limits. Delete clears. An exact typed value outside the drawing range is retained. Pick a domain from the context that accommodates **every** version.

| data-kind | How to author it |
|---|---|
| `piston`, `balloon`, `gauge` | Supply one numeric `stem-axis` as above with its minimum at zero, its positive maximum, step and precision. Give a short `data-unit`. For a piston or pressure gauge, use `data-initial` for a printed starting value. |
| `piston` or `balloon` with `data-format="scientific"` | Use two plain numeric fields, coefficient to two decimals and integer exponent. The instrument shows the coefficient from 1.00 through 9.99. Keep the unit in `data-unit`. |
| `manometer` | One numeric axis for absolute sample pressure in torr. Use `data-reference="0"` for a closed vacuum arm or give the printed room pressure for an open arm. Include the reference in the axis range. |
| `pressure` | One numeric `stem-entry` per independent conversion with `data-places`. Give `data-units` in field order separated by vertical bars. Supported scales run from zero to 1200 torr or mm Hg, 1.6 atm or bar, 160 kPa, 1600 mbar, 160000 Pa or 24 psi. |
| `contact` | Use `data-areas="2\|6"` for two given areas in mm² at equal force. Submit the first pressure divided by the second as one numeric value, from 0 through 12, with the required `stem-entry` precision. |
| `samples` | Wrap an editable `stem-scatter` with pressure on the vertical axis. Give `data-unit` for pressure and `data-volumes` in mL in the **same order as the answer fields**. For reciprocal volume this can reverse the source table. Use steps representable to two decimals. |

### Balance a reaction and predict gas volumes

For an unbalanced reaction, put the **Balance a reaction** model first. Close that div. Then put only the volume predictions in a separate `gas-volumes` model. Each piston edits one number. A student can revise a coefficient or one gas volume without changing another prediction. The example below supplies the balanced equation.

```control gas-volumes
$anstypes = array("number","number")
$answer = array(5.60,2.80)
$abstolerance = 0.005
```

```qtext gas-volumes
<p>In the ideal gas model, 5.60 L of steam decomposes completely. All volumes refer to 450 K and 1 atm. Use 2 H₂O(g) → 2 H₂(g) + O₂(g). Give each product volume to two decimal places.</p>
<div class="stem-chem" data-kind="gas-volumes" data-unit="L" data-labels="H₂O|H₂|O₂" data-initial="5.60" data-max="10" data-precision="2" data-conditions="450 K · 1 atm">
  <p>Hydrogen formed (L) $answerbox[0]</p>
  <p>Oxygen formed (L) $answerbox[1]</p>
</div>
```

- Use one or two numeric predictions. If the prompt supplies a reference volume, put it in `data-initial` and put its name **first** in `data-labels`. Omit both the reference and its label when there is no given volume. Use distinct short labels separated by vertical bars. Include a unit and a positive maximum that covers all versions and the given volume.
- For different conditions, use one printed pressure and temperature per cylinder in label order, such as `data-conditions="1.10 atm · 290 K|1.40 atm · 320 K"`. For shared conditions use one entry. Omit this attribute if the prompt supplies no readings. Volume ratios follow gas coefficients only at the same temperature and pressure for ideal gases. Keep liquids and solids in the equation and out of the gas cylinders.
- Set `data-precision` to the number of decimal places, 0 through 6. An optional `stem-axis` for an exact field must start at zero, have the same maximum and precision, and use one unit in the last place as its step. For example, two places means 0.01.

### Compare amounts and enter scientific notation

For one or two positive measurements, supply a short label, unit and decimal precision per quantity. In ordinary mode, choose a common maximum. A zero is distinct from a blank. Students can use the original fields for fine adjustments.

```control amounts
$anstypes = array("number","number")
$answer = array(0.1750,0.0875)
$abstolerance = 0.00005
```

```qtext amounts
<p>In 2 CO(g) + O₂(g) → 2 CO₂(g), 0.1750 mol of carbon dioxide forms. Find both amounts consumed, in mol to four decimal places.</p>
<div class="stem-chem" data-kind="quantities" data-labels="CO used|O₂ used" data-units="mol|mol" data-precision="4|4" data-max="0.50">
  <p>Carbon monoxide (mol) $answerbox[0]</p>
  <p>Oxygen (mol) $answerbox[1]</p>
</div>
```

For scientific notation, omit `data-max`. Each quantity needs its own coefficient followed by its signed integer exponent. The scale edits the coefficient from 1 up to the last step below 10. Set `data-precision` to the **decimal places of the coefficient**, one fewer than the number of significant figures. Exponents run from −99 through 99. Keep the stated unit, including any scale factor, in the prompt and the display.

```control scientific
$anstypes = array("number","number","number","number")
$answer = array(2.400,-2,6.00,-1)
$abstolerance = array(0.0005,0,0.005,0)
$reqsigfigs[0] = "=4"
$reqsigfigs[2] = "=3"
```

```qtext scientific
<p>A sample contains 0.02400 mol of neon. Its molar volume is 25.0 L/mol. Use scientific notation. Enter a coefficient at least 1 and below 10, then an integer exponent.</p>
<div class="stem-chem" data-kind="quantities" data-format="scientific" data-labels="Ne amount|Ne volume" data-units="mol|L" data-precision="3|2">
  <p>Amount in mol, four significant figures $answerbox[0] × 10 to the power $answerbox[1]</p>
  <p>Volume in L, three significant figures $answerbox[2] × 10 to the power $answerbox[3]</p>
</div>
```

Test the largest coefficient, a negative exponent, a deliberate zero and an empty exponent. Display precision guides entry. Use `$reqsigfigs` on the coefficient to grade trailing zeros when the question explicitly requires them. Keep the exponent an integer.

### Infer a formula from measured volumes

Keep all three measurements fixed. Use labels and positive volumes in table order, with the same unit and conditions. List the two element symbols in **answer order**. Each counter records a positive whole number of atoms in one molecule, including 1. If students also write a formula or explain their reasoning, put their written field after the closing div. Leave it for teacher review.

```control gas-formula
$anstypes = array("number","number")
$answer = array(1,3)
$abstolerance = 0
```

```qtext gas-formula
<p>A 4.0 L sample of a gas containing only nitrogen and hydrogen decomposes into 2.0 L of N₂ and 6.0 L of H₂. Assume ideal gases at the same temperature and pressure. How many atoms of each element are in one original molecule? Include 1.</p>
<div class="stem-chem" data-kind="gas-formula" data-labels="Sample|N₂|H₂" data-volumes="4.0|2.0|6.0" data-unit="L" data-elements="N|H">
  <p>N atoms $answerbox[0]</p>
  <p>H atoms $answerbox[1]</p>
</div>
```

### Collect gas over water

Use absolute pressures measured at the collection temperature in one unit. Give the total mixture pressure and the water vapor pressure. The dial submits only the dry gas pressure. Its axis can start above zero. Choose a range that leaves room for plausible errors, including entering the total pressure. Leave any follow-up choice or explanation outside the model.

```control gas-collection
$anstypes = array("number")
$answer = array(97.4)
$abstolerance = 0.05
```

```qtext gas-collection
<p>Argon collected over water has a total pressure of 99.7 kPa. The water vapor pressure is 2.3 kPa. Find the pressure of the dry argon to one decimal place.</p>
<div class="stem-chem" data-kind="gas-collection" data-mixture="99.7" data-vapor="2.3" data-unit="kPa">
  <div class="stem-axis" data-min="80" data-max="120" data-step="0.1" data-precision="1">
    <p>Dry argon pressure (kPa) $answerbox[0]</p>
  </div>
</div>
```

### Swap ions between solutions

Use `ion-exchange` when two dissolved salts can trade partners. List the ions in `data-ions` as cation, anion, cation, anion in the order of the printed solutions. Around **four checkboxes** the four formulas must be the four neutral salts those ions can make. Picking a positive and a negative ion then marks or clears that salt. Around a **single choice** question the ion counts are scratch work. They are not saved, and the model never says whether a sketch is neutral or matches a choice. Keep a solubility guide visible in the prompt. The model does not judge which salt is a solid.

```control ion-exchange
$anstypes = array("multans","choices")
$questions = array(array("RbNO₃","CsCl","RbCl","CsNO₃"),array("Both new salts stay dissolved.","RbNO₃ precipitates.","CsCl precipitates."))
$answers[0] = "0,1"
$answer[1] = 0
```

```qtext ion-exchange
<p>Solutions of RbCl and CsNO₃ are mixed. Nitrate salts are soluble, and so are salts of Rb⁺ and Cs⁺. Select both salts the ions could form after trading partners.</p>
<div class="stem-chem" data-kind="ion-exchange" data-ions="Rb⁺|Cl⁻|Cs⁺|NO₃⁻">$answerbox[0]</div>
<p>What happens to the new salts?</p>
$answerbox[1]
```

### Move a proton to water

Use `proton-transfer` around one radio group for an acid in water. Give the printed acid in `data-acid`. The four choices combine a proton from the acid or from water with → or ⇌. Write each one in full as acid(aq) + H₂O(l), an arrow, then two aqueous products with H₃O⁺ or OH⁻ last. A choice is selected after the student sets both the donor and the arrow. Ask why the arrow fits in a separate part.

```control proton-transfer
$anstypes = array("choices")
$questions[0] = array("HClO₂(aq) + H₂O(l) ⇌ ClO₂⁻(aq) + H₃O⁺(aq)","HClO₂(aq) + H₂O(l) → ClO₂⁻(aq) + H₃O⁺(aq)","HClO₂(aq) + H₂O(l) ⇌ HClO₂(aq) + OH⁻(aq)","HClO₂(aq) + H₂O(l) → HClO₂(aq) + OH⁻(aq)")
$answer[0] = 0
```

```qtext proton-transfer
<p>HClO₂ is a weak acid. Show how it reacts with water.</p>
<div class="stem-chem" data-kind="proton-transfer" data-acid="HClO₂">$answerbox[0]</div>
```

### Balance with a chosen product

When students also pick the product, end `data-equation` with □ and put the radio group of complete formulas inside the same `balance` wrapper before the coefficients. The bars use the atoms of the chosen formula, even when it is wrong. Charge totals stay hidden.

```control chosen-product
$anstypes = array("choices","number","number","number")
$questions[0] = array("PbI₂(s)","PbI₂(aq)","PbI(s)")
$answer = array(0,1,2,1)
$abstolerance = 0.00001
```

```qtext chosen-product
<p>Write the net equation for Pb²⁺ and I⁻. PbI₂ is poorly soluble. Choose the product and use the smallest whole numbers. Include 1.</p>
<div class="stem-chem" data-kind="balance" data-equation="Pb²⁺(aq) + I⁻(aq) → □">
  <p>Product</p>
  $answerbox[0]
  <p>Pb²⁺ $answerbox[1] I⁻ $answerbox[2] Product $answerbox[3]</p>
</div>
```

### Set an oxidation state

Use `oxidation` for the oxidation state of one atom. Give one printed species and one element per answer box in `data-species` and `data-elements`. Every scale runs from −8 to 8, so the range is not a hint. The student's value appears on each atom of that element. The model never adds the values or reports the charge. Accept digits alone for positive values, and treat zero and blank as different answers.

For a reaction add `data-display="change"` and give the boxes in before and after pairs. If an element ends up in two products, write both as `H₂O + CO₂`. Ask for oxidized, reduced and unchanged elements in a separate matching part.

```control oxidation
$anstypes = array("number","number","number","number")
$answer = array(0,1,0,-1)
$abstolerance = 0.000001
```

```qtext oxidation
<p>Find the oxidation state per atom in 2Li + F₂ → 2LiF. Use a minus sign for a negative value and digits alone for a positive value.</p>
<div class="stem-chem" data-kind="oxidation" data-display="change" data-species="Li|LiF|F₂|LiF" data-elements="Li|Li|F|F">
  <p>Li before $answerbox[0] after $answerbox[1]</p>
  <p>F before $answerbox[2] after $answerbox[3]</p>
</div>
```

### Count transferred electrons

Use `electrons` for one to four whole-number counts from 0 to 60. Name each count in `data-labels`. Electrons lost and gained are separate answers, so one count never fills in the other.

```control electrons
$anstypes = array("number","number")
$answer = array(2,2)
$abstolerance = 0.000001
```

```qtext electrons
<p>For 2Li + F₂ → 2LiF, count the electrons lost by all the lithium and gained by all the fluorine.</p>
<div class="stem-chem" data-kind="electrons" data-labels="Lost by Li|Gained by F">
  <p>Lost by Li $answerbox[0]</p>
  <p>Gained by F $answerbox[1]</p>
</div>
```

### Compare reactions before matching

Matching parts already have choices to tap. To help students compare the equations, put `trace` around one or more matching parts and list the printed equations in `data-equation`. Use the A, B, C order of the prompt. Highlighting an element shows where it starts and ends. It does not name the pattern or the change.

```control reaction-match
$anstypes = array("matching")
$questions[0] = array("A","B")
$answers[0] = array("Combination","Decomposition","Single displacement")
$matchlist[0] = "0,1"
$noshuffle[0] = "answers"
```

```qtext reaction-match
<p>Name the pattern of each reaction. A is 2Li + F₂ → 2LiF. B is 2HgO → 2Hg + O₂.</p>
<div class="stem-chem" data-kind="trace" data-equation="2Li + F₂ → 2LiF|2HgO → 2Hg + O₂">$answerbox[0]</div>
```

### Count subatomic particles

Use `particle-counts` around the numeric boxes in row order. Give one name in `data-labels` per row, up to four rows. Set `data-count` to `protons|neutrons|electrons`, `protons|neutrons` or `neutrons|electrons`. Counts run from 0 to 200. For one difference per row use `difference` (0 to 20) and leave the identity of the changing particle out of the label. Put a separate signed charge in `ion-charge`. The dots are a tally, with no implied shell structure.

```control particle-counts
$anstypes = array("number","number","number","number")
$answer = array(34,30,36,30)
$abstolerance = 0.000001
```

```qtext particle-counts
<p>Zinc has atomic number 30. For each neutral atom, give the number of neutrons and the number of electrons.</p>
<div class="stem-chem" data-kind="particle-counts" data-labels="Zn-64|Zn-66" data-count="neutrons|electrons">
  <p>Zn-64 neutrons $answerbox[0] electrons $answerbox[1]</p>
  <p>Zn-66 neutrons $answerbox[2] electrons $answerbox[3]</p>
</div>
```

### Build an isotope symbol

Use `isotope-symbol` for the mass number, atomic number and signed charge, in that order. Each element in `data-labels` gets three boxes. The positions are upper left, lower left and upper right. The whole-number scales run from 0 to 300 and 0 to 120. Charge runs from −8 to 8. A positive charge displays with a plus sign in the symbol and uses digits alone in the box.

If the student identifies the element, give the printed row labels instead. Use `data-display="match"` and include a final matching part with those row labels and plain element symbols as options. Use `match-atomic` when the matching options include the atomic number as a subscript before each symbol, such as ₂₁Sc. Then each row has just two numeric boxes, mass number and charge. The central symbol follows the selected match. Do not infer it from another box.

```control isotope-symbol
$anstypes = array("number","number","number")
$answer = array(45,21,3)
$abstolerance = 0.000001
```

```qtext isotope-symbol
<p>A scandium ion has 21 protons, 24 neutrons and 18 electrons. Complete the symbol for Sc. Enter a negative sign for a negative charge and digits alone for a positive charge.</p>
<div class="stem-chem" data-kind="isotope-symbol" data-labels="Sc">
  <p>Mass number $answerbox[0] atomic number $answerbox[1] charge $answerbox[2]</p>
</div>
```

### Compare isotope masses

Use `isotope-mass` with two to four isotope labels, increasing masses in u and the printed shares in percent. Set `data-precision` to the requested number of decimal places, from 0 through 4. Give one box for the average. The marks show the printed masses and the scale extends beyond them.

For two samples of the same pair of isotopes, use `data-display="compare"` with sample labels and two average boxes. Supply the lighter isotope's share in the first sample and the heavier isotope's share in the second, only if both are given. To solve for two percentages, use `data-display="shares"` with the two isotope labels and masses. Replace `data-shares` with the printed `data-mean`. Give a separate percentage box for each isotope. The first may use a matching `stem-axis` from 0 to 100. Never fill the second percentage from the first.

```control isotope-mass
$anstypes = array("number")
$answer = array(63.42)
$abstolerance = 0.000001
```

```qtext isotope-mass
<p>A simulated sample has two isotopes. Light atoms have mass 61.92 u and make up 25% of the sample by count. Heavy atoms have mass 63.92 u and make up 75%. Give the average mass to two decimal places.</p>
<div class="stem-chem" data-kind="isotope-mass" data-labels="Light|Heavy" data-masses="61.92|63.92" data-shares="25|75" data-precision="2">
  <p>Average mass $answerbox[0] u</p>
</div>
```

### Work with periodic groups

Use `periodic-table` with up to six element symbols in `data-labels`. When the group numbers are graded, use `data-display="place"` and one box per symbol. Leave `data-groups` out. Students choose from groups 1 through 18. Keep family and classification answers separate.

If group numbers are given, supply them in order in `data-groups`, omit `data-display` and wrap one matching part. The row labels must be the printed symbols. The choices are the categories the student assigns. Repeated groups are allowed. For a printed rectangle of the table use `data-display="locate"` around a matching part with `data-groups` and `data-periods` in increasing order and `data-symbols` in row order. Use two to four columns and two to four rows. Highlighting a cell is scratch work. Students still submit their matches below the table.

```control periodic-table
$anstypes = array("number","number","number")
$answer = array(13,15,18)
$abstolerance = 0.000001
```

```qtext periodic-table
<p>Look up indium, antimony and xenon. Give the number of the group containing each element.</p>
<div class="stem-chem" data-kind="periodic-table" data-display="place" data-labels="In|Sb|Xe">
  <p>In $answerbox[0] Sb $answerbox[1] Xe $answerbox[2]</p>
</div>
```

### Sort samples by observation

Use `sample-sort` for two to eight distinct samples. Put one matching part in each direct `div.stem-work` child. In `sort` mode use one or two groups with the same sample names. Give each group a title in `data-labels`. List the printed names in `data-samples` and, optionally, one short printed observation per sample in `data-observations` in the same order. Separate entries with `|`. Keep every observation in the question text for readers using the original fields.

The two groups can shuffle independently. A student can reuse a category, move a card and tap its current choice to clear it. Leave any question about which samples share a property outside the model. Never color a sample by its correct category.

```control sample-sort
$anstypes = array("matching","matching")
$questions[0] = array("Lot D","Lot F")
$answers[0] = array("Solid specimen","Liquid specimen")
$matchlist[0] = "0,1"
$questions[1] = array("Lot F","Lot D")
$answers[1] = array("Conductor","Poor conductor")
$matchlist[1] = "1,0"
```

```qtext sample-sort
<p>Lot D retains a cut edge and completes the circuit. Lot F forms a level surface and leaves the circuit open. Both occupy a fixed volume. The circuit works and both specimens touch the contacts.</p>
<div class="stem-chem" data-kind="sample-sort" data-display="sort" data-labels="Phase|Conductivity"
     data-samples="Lot D|Lot F" data-observations="Retains a cut edge and completes the circuit.|Forms a level surface and leaves the circuit open.">
  <div class="stem-work"><p>Classify by phase.</p>$answerbox[0]</div>
  <div class="stem-work"><p>Classify by electrical conductivity.</p>$answerbox[1]</div>
</div>
```

### Classify reports and match evidence

Use `sample-sort` with `data-display="evidence"` for two categories. The category buttons list the reports the student has assigned to each one. Use the report itself as the row label or pair a short label with the observation printed in the question. Preserve all qualifiers and readings. Keep names and categories within 64 characters and observations within 200.

If students also match reasons, add a second matching part with the same row labels in any order. It can have 2–12 reasons of up to 200 characters each. Leave the student free to select or clear a reason independently of the category. Put any written explanation or follow-up choices outside the model.

```control evidence-sort
$anstypes = array("matching","matching")
$questions[0] = array("Strip","Film")
$answers[0] = array("Physical change","Chemical change")
$matchlist[0] = "0,1"
$questions[1] = array("Film","Strip")
$answers[1] = array("The change in shape leaves the material in the test piece chemically intact.","An element appears in place of part of a compound.")
$matchlist[1] = "1,0"
```

```qtext evidence-sort
<p>A spring strip bends and returns to its original shape with the same composition. Light converts some silver chloride in a film to silver metal. For each report, classify the change and match the evidence.</p>
<div class="stem-chem" data-kind="sample-sort" data-display="evidence" data-labels="Classification|Supporting detail"
     data-samples="Strip|Film" data-observations="Bends and returns to its original shape with the same composition.|Light converts some silver chloride to silver metal.">
  <div class="stem-work"><p>Type of change</p>$answerbox[0]</div>
  <div class="stem-work"><p>Evidence</p>$answerbox[1]</div>
</div>
```

### Combine two observations

Use `paired` for one matching part only when all four combinations are printed. Give two titles and four pieces, the two alternatives for the first title followed by the two for the second. By default the options are joined with ` · `. If the printed phrases differ, list them in `data-pairs` in row-major order, first both combinations with the first piece, then both with the second. A lone piece is scratch work. Completing a pair sets the original match. Removing a piece clears it.

```control paired-label
$anstypes = array("matching")
$questions[0] = array("Flake M","Flake N")
$answers[0] = array("Pale · dull","Dark · glossy","Dark · dull","Pale · glossy")
$matchlist[0] = "3,2"
```

```qtext paired-label
<p>Flake M is pale and reflects a sharp image. Flake N is dark and scatters the light. Record color and luster for each.</p>
<div class="stem-chem" data-kind="sample-sort" data-display="paired" data-labels="Color|Luster"
     data-samples="Flake M|Flake N" data-pieces="Pale|Dark|glossy|dull">
  <div class="stem-work">$answerbox[0]</div>
</div>
```

### Compare volumes, phases and mass

Use `matter-measure` with one descriptive `data-labels` entry per numeric field. Scales start at zero except for signed mass changes. Give a maximum and 0–6 decimal places for each field in `data-max` and `data-precision`. Use the same units and precision as the printed question. Keep classifications, explanations and other choices outside the model.

| Display | Fields and printed givens |
|---|---|
| `syringe` or `tank` | One factor. Give the two different volumes in `data-readings`, in time order, and `mL` or `L` in `data-unit`. For a tank give the bag first and the larger tank second. Moving between readings is ungraded. Leave particle counts and liquid predictions to the student. |
| `phases` | One or two whole counts from 0 to 20. Omit limits, units and precision. Use the actual observations for each version, including any undissolved material. |
| `volume` | One volume with `data-unit` set to `mL` or `L`. Leave it independent of phase counts. |
| `mass` | One or two independent masses in grams. Use separate labels and limits. At two decimal places, a maximum of at least 10 g gives buttons for changing the increment. The arrow keys keep the smallest step. |
| `mass-change` | One signed difference in grams. A positive `data-max` sets equal limits on both sides of zero. The zero button records a response and Clear removes it. |
| `density` | Two densities in g/mL and one ratio. List the two measured masses in grams and the common volume in mL in `data-readings`. Compute the key for the ratio from the original values. |
| `fractions` | Fraction and mass in grams for the first specimen, then the same two for the second. Give both fractions a maximum of 1. A student's fraction must never set the other component's mass. |

```control matter-measure
$anstypes = array("number")
$answer[0] = 27/12
$abstolerance[0] = 0.005
```

```qtext matter-measure
<p>A closed gas syringe goes from 27.0 mL to 12.0 mL. Divide the final number of molecules per mL by the initial number per mL.</p>
<div class="stem-chem" data-kind="matter-measure" data-display="syringe" data-readings="27.0|12.0"
     data-unit="mL" data-labels="Final concentration divided by initial concentration" data-max="5" data-precision="2">
  <p>Factor to 2 decimal places $answerbox[0]</p>
</div>
```

For a question requiring exactly three significant figures, use `$reqsigfigs[0] = "=3"` on the appropriate part. A scale's decimal step controls entry. Use the grading rule to distinguish numerically equal answers with different precision.

### Track mass and report density

For conservation of mass, state what the balance includes and whether matter can enter or leave. Use `mass` for an amount lost or collected. Use `mass-change` for a signed reading and specify the order of subtraction. Leave the direction of change, identity of any missing material and closed-system prediction to the student.

```control mass-change
$anstypes = array("number")
$answer[0] = 42.68-43.11
$abstolerance[0] = 0.005
```

```qtext mass-change
<p>A tray and a wet cloth weigh 43.11 g together. After drying, the same tray and cloth weigh 42.68 g. Find the change in their combined mass, final minus initial.</p>
<div class="stem-chem" data-kind="matter-measure" data-display="mass-change"
     data-labels="Change in combined mass" data-max="5" data-precision="2">
  <p>Mass change to two decimal places $answerbox[0] g</p>
</div>
```

Use `density-reading` for a single measured density in g/mL. Copy the printed mass in grams and volume in mL into `data-readings` in that order, including final zeros. Use positive decimal readings up to 1,000,000 with at most six decimal places. Omit units, limits and precision attributes. The keypad writes exactly what the student enters. Leave any comparison table and identification question available separately.

Use a plain `string` field for a specified decimal spelling or a plain `number` field with the required significant figures. Check the grading of a missing or extra final zero. Keep the ordinary answer box for direct typing.

```control density-reading
$anstypes = array("string")
$answer[0] = "4.20"
```

```qtext density-reading
<p>A ceramic tile has a mass of 63.0 g and a volume of 15.0 mL. Report its density in decimal form with three significant figures.</p>
<div class="stem-chem" data-kind="density-reading" data-readings="63.0|15.0">
  <p>Density $answerbox[0] g/mL</p>
</div>
```

### Compare temperatures and choose heat flow

Use `thermal-contact` for two distinct sample names and their two printed Celsius readings in the same order. Use plain text up to 64 characters per label. The readings can be equal. The model looks up each response by its printed text after shuffling.

For `compare` put two comparison labels in `data-labels` and the tie label in `data-options`. Wrap just one matching part with these two rows and the three alternatives. Leave definitions, predictions and written work outside.

```control thermal-compare
$anstypes = array("matching")
$questions[0] = array("Warmer at first","Greater mass")
$answers[0] = array("Ribbon","Wire","Same")
$matchlist[0] = "1,2"
```

```qtext thermal-compare
<p>A 7 g ribbon of brass is at 17.3 °C. A 7 g brass wire is at 36.8 °C. Compare the two specimens before contact.</p>
<div class="stem-chem" data-kind="thermal-contact" data-display="compare" data-samples="Ribbon|Wire"
     data-readings="17.3|36.8" data-labels="Greater mass|Warmer at first" data-options="Same">
  $answerbox[0]
</div>
```

For `flow` give the three full radio labels in this order in `data-options`. Use the direction from the first sample to the second, the reverse direction and then the no-transfer option. The original choices may appear in any order.

```control thermal-flow
$anstypes = array("choices")
$questions[0] = array("Neither direction","Brick to slate","Slate to brick")
$answer[0] = 1
```

```qtext thermal-flow
<p>Dry slate at −8 °C touches a brick at 14 °C. Choose the initial direction of heat transfer.</p>
<div class="stem-chem" data-kind="thermal-contact" data-display="flow" data-samples="Slate|Brick"
     data-readings="-8|14" data-options="Slate to brick|Brick to slate|Neither direction">
  $answerbox[0]
</div>
```

### Set temperatures and signed heat transfers

Use `thermal-measure` with one to four plain numeric fields. Supply a distinct label, unit (`°C`, `K`, `J` or `kJ`), lower limit, positive upper limit and precision (0–6 places) for each field in submission order. Use a zero lower limit or a signed range centered on zero. Heat transfers always need both signs. Match any existing axis exactly and keep the precision of each `stem-entry`. The buttons change a single value at a time. Choosing a button step never rounds the current entry.

```control thermal-measure
$anstypes = array("number","number")
$answer[0] = 33-43
$answer[1] = 20*0.900*(33-43)
$abstolerance = array(0.05,0.5)
```

```qtext thermal-measure
<p>A 20.0 g aluminum tab cools from 43.0 °C to 33.0 °C. Use a specific heat of 0.900 J/(g·°C).
Give the signed temperature change to tenths and the signed heat for the tab to the nearest joule.</p>
<div class="stem-chem" data-kind="thermal-measure" data-labels="Tab temperature change|Heat for tab"
     data-units="°C|J" data-min="-40|-500" data-max="40|500" data-precision="1|0">
  <div class="stem-axis" data-min="-40" data-max="40" data-step="0.1" data-precision="1">
    <label>Change $answerbox[0] °C</label>
  </div>
  <div><label>Heat $answerbox[1] J</label></div>
</div>
```

Keep the sample, sign convention and rounding rule explicit. For heat exchange, identify both masses and give each material its own field. Compare unrounded magnitudes using the reference amount named in the question. Two rounded entries can change the conclusion. Keep the decision and explanation separate.

### Plot and read heating curves

In `heating-curve` use increasing whole minutes starting at zero. Keep the original log or an equivalent list with the plot. Each point uses its actual time. The graph connects adjacent readings and leaves gaps at blank entries.

* **Plot** wraps a `stem-scatter` with 2–12 numeric heights and no `data-y`. Use whole-degree steps, a zero or symmetric lower limit and at most 100 steps. Time buttons make close points easier to select. Keep direct plotting, typed readings and any follow-up fields.
* **Interval** uses a single supplied scatter plot with `data-y` in the question. Wrap only the three whole-number fields for melting temperature, start minute and end minute. Use `data-max` for the temperature limit.
* **Rates** uses the same type of supplied plot. Wrap the melting temperature, elapsed minutes and two whole-degree rates per minute, solid first. In `data-max`, give the temperature limit and a common rate limit. The dashed line represents the student's slope on the original axes.

For interval and rates use 2–50 observations with nonnegative Celsius readings. Both models take the time limit from the graph. Keep phase identification and explanations independent. Choose limits broad enough for all versions.

```control heating-plot
$anstypes = array("number","number","number","number")
$answer = array(-6,3,3,7)
$abstolerance = 0.5
```

```qtext heating-plot
<p>At 0, 2, 11 and 13 minutes a wax blend reads −6, 3, 3 and 7 °C respectively. Plot each temperature in whole degrees.</p>
<div class="stem-chem" data-kind="heating-curve" data-display="plot">
  <div class="stem-scatter" data-x="0|2|11|13" data-xmin="0" data-ymin="-12" data-ymax="12" data-step="1"
       data-xlabel="Time (min)" data-ylabel="Temperature (°C)">
    <div><label>0 min $answerbox[0] °C</label></div>
    <div><label>2 min $answerbox[1] °C</label></div>
    <div><label>11 min $answerbox[2] °C</label></div>
    <div><label>13 min $answerbox[3] °C</label></div>
  </div>
</div>
```

```control heating-interval
$anstypes = array("number","number","number")
$answer = array(26,4,12)
$abstolerance = 0.5
```

```qtext heating-interval
<p>A melting sample gives readings of 6, 26, 26, 26 and 30 °C at 0, 4, 8, 12 and 16 minutes respectively.
Use straight segments between readings. Report the melting temperature and both times in whole units.</p>
<div class="stem-scatter" data-x="0|4|8|12|16" data-y="6|26|26|26|30" data-xmin="0"
     data-xlabel="Time (min)" data-ylabel="Temperature (°C)"></div>
<div class="stem-chem" data-kind="heating-curve" data-display="interval" data-max="60">
  <div><label>Melting temperature $answerbox[0] °C</label></div>
  <div><label>Melting begins $answerbox[1] min</label></div>
  <div><label>Melting ends $answerbox[2] min</label></div>
</div>
```

```control heating-rates
$anstypes = array("number","number","number","number")
$answer = array(25,9-3,(25-10)/3,(37-25)/3)
$abstolerance = 0.5
```

```qtext heating-rates
<p>A heater supplies constant power as a solid warms, melts and warms as a liquid. The readings at
0, 3, 6, 9 and 12 minutes are 10, 25, 25, 25 and 37 °C respectively. Assume straight segments and use whole units.</p>
<div class="stem-scatter" data-x="0|3|6|9|12" data-y="10|25|25|25|37" data-xmin="0"
     data-xlabel="Time (min)" data-ylabel="Temperature (°C)"></div>
<div class="stem-chem" data-kind="heating-curve" data-display="rates" data-max="80|15">
  <div><label>Melting temperature $answerbox[0] °C</label></div>
  <div><label>Duration of melting $answerbox[1] min</label></div>
  <div><label>Solid warming rate $answerbox[2] °C/min</label></div>
  <div><label>Liquid warming rate $answerbox[3] °C/min</label></div>
</div>
```

### Compare formulas and atom inventories

Use `formula-builder` with `data-elements` in printed order and whole counts from 0 to 200. Include a box for each unwritten 1. In `compare` mode put the molecular subscript, empirical subscript and sample total together for each element. In `units` mode give two boxes per element for one unit and the sample. Both modes need the printed `data-copies` from 2 to 99. Students set all counts independently. The sample shows totals, since those counts describe several particles.

For `inventory` use one count per element. Use up to six distinct elements in these three modes. For `binary` give up to six different names in `data-labels` and a pair of symbols and subscript boxes per name. Omit `data-copies` in both modes. Dots represent the counts entered, with no implied bonds or electron shells.

```control formula-builder
$anstypes = array("number","number","number","number","number","number")
$answer = array(2,1,8,6,3,24)
$abstolerance = 0.000001
```

```qtext formula-builder
<p>A molecule has two boron atoms and six hydrogen atoms. Give each subscript in the molecular and empirical formulas, then the atom totals in four molecules. Enter 1 for an omitted subscript.</p>
<div class="stem-chem" data-kind="formula-builder" data-display="compare" data-elements="B|H" data-copies="4">
  <p>B in one molecule $answerbox[0] in the empirical formula $answerbox[1] in the sample $answerbox[2]</p>
  <p>H in one molecule $answerbox[3] in the empirical formula $answerbox[4] in the sample $answerbox[5]</p>
</div>
```

### Assemble a monatomic ion

Wrap one radio group of two to six distinct element symbols and a signed integer from −8 to 8 in `ion-symbol`. The symbol changes only when the student chooses an element. The charge has its own field. Keep the name of the ion and any other charges separate.

```control ion-symbol
$anstypes = array("choices","number")
$questions[0] = array("Y","Zr","Nb")
$answer = array(0,3)
$abstolerance[1] = 0.000001
```

```qtext ion-symbol
<p>A particle contains 39 protons and 36 electrons. The atomic numbers of Y, Zr and Nb are 39, 40 and 41 respectively.</p>
<div class="stem-chem" data-kind="ion-symbol">
  <p>Choose the element.</p>
  $answerbox[0]
  <p>Give the charge using a minus sign for a negative charge and digits alone for a positive charge. $answerbox[1]</p>
</div>
```

### Sort formulas and match particle models

Use `formula-sort` around one matching part with two to eight different row labels. In `types` mode the rows are formulas and the two choices are the printed categories. In `reduce` mode the rows are molecular formulas and the choices are possible empirical formulas. Use element symbols and subscript digits in formulas. Students can move a formula or tap its choice again to clear it. Both modes read the shuffled labels directly, so leave out `data-labels`.

For `models` put one atom-count box per row after the matching part. Give the row labels in count-box order in `data-labels`. Supply the exact three printed choices in `data-models`, in order of a single atom, a bonded pair and two separate atoms. Keep the match and the count independent. Use the sketches only when the choices already describe the arrangements.

```control formula-sort
$anstypes = array("matching")
$questions[0] = array("Rb₂O","XeF₄","SrI₂")
$answers[0] = array("Ions","Molecules")
$matchlist[0] = "0,1,0"
$noshuffle[0] = "answers"
```

```qtext formula-sort
<p>Classify the particles that make up each pure substance. You may reuse each category.</p>
<div class="stem-chem" data-kind="formula-sort" data-display="types">$answerbox[0]</div>
```

### Assemble compound names and formulas

Use `name-builder` for one to six radio groups. Give each a distinct printed prompt in `data-labels` in field order. Each group needs four different options formed by pairing two left pieces with two right pieces in every combination. If a pair is missing, keep the original choices. A single piece is scratch work. A complete pair selects the original radio button. Students can revise either piece.

Use `prefix` for two words, `hydrate-name` for a salt name followed by a word ending in “hydrate”, `hydrate-formula` for a salt and a water count joined by ·, or `acid-formula` for H with an optional subscript and an oxygen-containing group ending in (aq). Keep names, states, other selections and explanations outside the wrapper whenever a split would supply a rule students must explain.

```control name-builder
$anstypes = array("choices")
$questions[0] = array("xenon difluoride","dixenon tetrafluoride","xenon tetrafluoride","dixenon difluoride")
$answer[0] = 2
```

```qtext name-builder
<p>Choose the systematic name of XeF₄.</p>
<div class="stem-chem" data-kind="name-builder" data-display="prefix" data-labels="XeF₄">$answerbox[0]</div>
```

### Build a formula from ions

Use `ion-ratio` for the number of each ion in a formula. List the ions in `data-ions` in the order of the answer boxes, positive ion first. Two boxes make one formula. For several formulas list every pair, up to six. Print a charge in `data-ions` only when the prompt prints it, and then for both ions. If students find the charges first, use plain symbols and `data-display="charges"`, and put both charge boxes inside the wrapper before the counts. One extra box can sit between them. The tiles then carry the charges the student typed. The model never adds the charges or says that a formula is neutral. Counts run from 1 to 12.

If the question asks how to write a repeated ion, use `data-display="counts"` for just the ion tiles and count boxes. Keep the rule outside the wrapper. This leaves parentheses and subscripts for the student to decide.

```control ion-ratio
$anstypes = array("number","number","number","number")
$answer = array(2,-3,3,2)
$abstolerance = 0.000001
```

```qtext ion-ratio
<p>Sr is in group 2 and As is in group 15. Give each ion charge, then the smallest whole-number formula. Use a minus sign for a negative charge and digits alone for a positive charge.</p>
<div class="stem-chem" data-kind="ion-ratio" data-ions="Sr|As" data-display="charges">
  <p>Charge of Sr $answerbox[0]</p>
  <p>Charge of As $answerbox[1]</p>
  <p>Sr subscript $answerbox[2] As subscript $answerbox[3]. Include 1.</p>
</div>
```

### Set the charge of an ion

Use `ion-charge` for up to four signed charges, with one name per box in `data-labels`. Every scale runs from −8 to 8. Add `data-display="valence"` to pair the outer electrons of each neutral atom with its ion charge, for up to eight atoms. Add `data-display="transfer"` to let students try removing and adding electrons first. Those moves are not saved and never set a charge. Ask for the name of the ion type in a separate part.

```control ion-charge
$anstypes = array("number","number","number","number")
$answer = array(2,2,6,-2)
$abstolerance = 0.000001
```

```qtext ion-charge
<p>Be is in group 2 and Te is in group 16. Give the outer electrons of each neutral atom and the usual charge of its ion.</p>
<div class="stem-chem" data-kind="ion-charge" data-display="valence" data-labels="Be|Te">
  <p>Be outer electrons $answerbox[0] ion charge $answerbox[1]</p>
  <p>Te outer electrons $answerbox[2] ion charge $answerbox[3]</p>
</div>
```

### Count shared electrons

Use `shared-pairs` with `data-count` set to `pairs`, `electrons` or `pairs|electrons`. Name each molecule in `data-labels`. In `data-atoms` give both atoms, such as `P–P`, or one central atom. Leave it out when the prompt does not name the atoms. Lines follow only the pair count and dots follow only the electron count, so one answer never shows the other. The sketch does not draw hydrogen atoms or say when a shell is full.

```control shared-pairs
$anstypes = array("number","number","number","number")
$answer = array(3,6,1,2)
$abstolerance = 0.000001
```

```qtext shared-pairs
<p>P has five outer electrons. Br and Cl have seven each. Use the octet model to count the shared pairs and shared electrons in P₂ and BrCl.</p>
<div class="stem-chem" data-kind="shared-pairs" data-labels="P₂|BrCl" data-atoms="P–P|Br–Cl" data-count="pairs|electrons">
  <p>P₂ pairs $answerbox[0] electrons $answerbox[1]</p>
  <p>BrCl pairs $answerbox[2] electrons $answerbox[3]</p>
</div>
```

### Compare electronegativity

Use `bond-gap` with the printed bonds in `data-bonds` and the printed values in `data-values`. Join the two symbols of a bond with an en dash. Both atoms appear on a scale from 0 to 4, and the student sets the difference on a second scale of the same length. Give one box per bond, to one decimal place. With `data-display="rank"` give a difference and then a rank for each bond. The order list repeats the student's ranks, including ties. To show the atoms beside a single answer, put that box in a `stem-axis` from 0 to 4 in steps of 0.1. Keep cutoffs, bond types and partial charges in separate parts.

```control bond-gap
$anstypes = array("number","number","number","number","number","number")
$answer = array(2,3,1.1,2,0.5,1)
$abstolerance = 0.000001
```

```qtext bond-gap
<p>Use these electronegativities. As 2.0, B 2.0, F 4.0, I 2.5, O 3.5, Se 2.4. Find each difference to one decimal place. Rank the bonds from least polar (1) to most polar.</p>
<div class="stem-chem" data-kind="bond-gap" data-display="rank" data-bonds="B–F|Se–O|As–I" data-values="As 2.0|B 2.0|F 4.0|I 2.5|O 3.5|Se 2.4">
  <p>B–F difference $answerbox[0] rank $answerbox[1]</p>
  <p>Se–O difference $answerbox[2] rank $answerbox[3]</p>
  <p>As–I difference $answerbox[4] rank $answerbox[5]</p>
</div>
```

### Count a group in a formula

Use `formula-count` around one whole-number answer. Give the formula as printed, including parentheses. Set `data-group` to the text inside one pair of parentheses or use `data-element="O"` to count one element. A tap adds **one** to the student's tally, even on a symbol with a subscript. Keep the second count independent.

```control formula-count
$anstypes = array("number","number")
$answer = array(3,9)
$abstolerance = array(0.000001,0.000001)
```

```qtext formula-count
<p>Count nitrate groups and oxygen atoms in one formula unit of Fe(NO₃)₃. Give whole numbers.</p>
<div class="stem-chem" data-kind="formula-count" data-formula="Fe(NO₃)₃" data-group="NO₃">
  <p>Nitrate groups $answerbox[0]</p>
</div>
<p>Oxygen atoms in the formula unit $answerbox[1]</p>
```

### Build a formula mass

Use `formula-mass` to let students select each element and set its count and mass contribution. The highlight shows the scope of the parentheses. List each distinct element once in **answer row order**. Supply its printed atomic mass in the same position in `data-masses`. Each pair of answers is a whole count followed by a mass in u. Set `data-precision` to the decimal places for each contribution. Give the final sum its own field and rounding rule.

```control formula-mass
$anstypes = array("number","number","number","number","number","number","number")
$answer = array(1,40.080,2,32.000,2,2.016,74.10)
$abstolerance = array(0.000001,0.0005,0.000001,0.0005,0.000001,0.0005,0.005)
```

```qtext formula-mass
<p>Find the formula mass of Ca(OH)₂. Use Ca 40.08 u, O 16.00 u and H 1.008 u. Enter whole counts and each contribution to three decimal places.</p>
<div class="stem-chem" data-kind="formula-mass" data-formula="Ca(OH)₂" data-labels="Ca|O|H" data-masses="40.08|16.00|1.008" data-max="100" data-precision="3">
  <p>Ca atoms $answerbox[0] and Ca contribution $answerbox[1] u</p>
  <p>O atoms $answerbox[2] and O contribution $answerbox[3] u</p>
  <p>H atoms $answerbox[4] and H contribution $answerbox[5] u</p>
</div>
<p>Add the unrounded contributions. Report the formula mass to two decimal places $answerbox[6] u</p>
```

### Trace one element across formulas

To compare the same element in several molecules, replace `data-formula` with `data-element`, list the formulas in `data-labels` and supply one atomic mass. In a condensed chain, tap each separate C to mark or unmark it. Only the tally is graded, so a restored tally marks positions in reading order. Both formula controls accept neutral formulas with ordinary digits or subscripts and one level of parentheses. For charges, hydrate dots or nested groups, keep the labeled answer boxes on their own.

```control element-mass
$anstypes = array("number","number","number","number")
$answer = array(3,36.03,2,24.02)
$abstolerance = array(0.000001,0.005,0.000001,0.005)
```

```qtext element-mass
<p>Use 12.01 u per carbon atom. Count carbon atoms in each molecule and give their combined mass to two decimal places.</p>
<div class="stem-chem" data-kind="formula-mass" data-element="C" data-labels="CH₃CH₂CH₃|C₂H₆" data-masses="12.01" data-max="100" data-precision="2">
  <p>CH₃CH₂CH₃ carbon atoms $answerbox[0] and carbon mass $answerbox[1] u</p>
  <p>C₂H₆ carbon atoms $answerbox[2] and carbon mass $answerbox[3] u</p>
</div>
```

### Convert between mass and amount

Use `mole-conversion` for one to three pairs of independently graded measurements. Each sample gets two movable scales and exact entry boxes. Label each sample with printed givens. List one name, unit (`u`, `g/mol`, `g` or `mol`), maximum and decimal precision **per field in answer box order**. Use distinct names. A second use for a single pair is comparing the mass of one entity in u with its molar mass in g/mol.

```control mole-conversion
$anstypes = array("number","number","number","number")
$answer = array(32.00,16.00,20.18,0.250)
$abstolerance = array(0.005,0.005,0.005,0.0005)
```

```qtext mole-conversion
<p>Use atomic masses O 16.00 u and Ne 20.18 u. Find the mass of 0.500 mol O₂ and the amount in 5.045 g Ne. Use two decimal places for molar masses and grams and three for moles.</p>
<div class="stem-chem" data-kind="mole-conversion" data-samples="O₂ · 0.500 mol|Ne · 5.045 g" data-labels="O₂ molar mass|O₂ mass|Ne molar mass|Ne amount" data-units="g/mol|g|g/mol|mol" data-max="100|50|100|1" data-precision="2|2|2|3">
  <p>O₂ molar mass $answerbox[0] g/mol and mass $answerbox[1] g</p>
  <p>Ne molar mass $answerbox[2] g/mol and amount $answerbox[3] mol</p>
</div>
```

By default the two answers for each sample are adjacent. If the worksheet lists all molar masses first and then all results, add `data-order="columns"`. With two samples, this pairs boxes 0 and 2, then 1 and 3. Keep labels, units, limits and precisions in the original field order. Choose broad limits valid across versions. Decimal steps can vary with the printed data when a problem asks for significant figures.

For very large or small results, use the scientific notation example above. Keep the signed exponent and coefficient of each quantity separate. Check a negative exponent, an explicit zero and a cleared entry. Leave unit matching, operation choices and written explanations outside the model.

### Build a mole ratio

Give a balanced equation and specify the conversion direction. Put the desired species first in `data-labels` and the starting species second. Use two positive integer fields in that order. The horizontal line separates the numerator and denominator. Keep the result of the conversion in a separate field so students can revise the fraction without losing their calculation.

```control mole-ratio
$anstypes = array("number","number","number")
$answer = array(2,1,1.50)
$abstolerance = array(0.5,0.5,0.005)
```

```qtext mole-ratio
<p>Use 2 SO₂ + O₂ → 2 SO₃. Convert 0.75 mol O₂ to moles of SO₃ with excess SO₂. Use the printed whole-number coefficients, including ones.</p>
<div class="stem-chem" data-kind="mole-ratio" data-labels="SO₃|O₂">
  <p>Numerator in mol SO₃ $answerbox[0]</p>
  <p>Denominator in mol O₂ $answerbox[1]</p>
</div>
<p>Amount of SO₃ to two decimal places $answerbox[2] mol</p>
```

### Compare reactants

Have students divide each starting mole amount by its coefficient. Two independent bars share a zero point and maximum. Choose a maximum above the plausible results across versions. Use the same number of decimal places on both bars and allow exact typing. Put any limiting-reactant choice, predicted product and remaining mass outside this model.

```control reactant-comparison
$anstypes = array("number","number")
$answer = array(0.375,0.420)
$abstolerance = 0.0005
```

```qtext reactant-comparison
<p>Use 2 CO + O₂ → 2 CO₂ with 0.750 mol CO and 0.420 mol O₂. Divide each starting amount by its coefficient. Report both results to three decimal places.</p>
<div class="stem-chem" data-kind="reactant-comparison" data-labels="CO|O₂" data-max="0.60" data-precision="3">
  <p>CO $answerbox[0] mol</p>
  <p>O₂ $answerbox[1] mol</p>
</div>
```

### Assign reactant roles

Use one matching part with two plain species labels and two distinct roles. Pair each label with the given amount in moles, in the same order in both attributes. The display looks up the printed species and the lettered options after shuffling. Selecting the same role twice clears that row. Students must assign each role themselves.

```control reactant-roles
$anstypes = array("matching")
$questions[0] = array("CO","O₂")
$answers[0] = array("Limiting","In excess")
$matchlist[0] = "0,1"
$noshuffle[0] = "answers"
```

```qtext reactant-roles
<p>Use 2 CO + O₂ → 2 CO₂ with 4.0 mol CO and 3.0 mol O₂. Assign a role to each reactant.</p>
<div class="stem-chem" data-kind="reactant-roles" data-labels="CO|O₂" data-amounts="4.0|3.0">
  $answerbox[0]
</div>
```

### Pair molecules

Use a one-to-one particle model with one product per pair. List the two reactants and then the product. Supply only the two starting counts, each between 1 and 60. Set both whole-number scales from zero to the larger starting inventory. A pair uses one particle from each tray. An outlined spot in a pair shows a missing particle. Undoing a pair leaves the student's choice of excess species and leftover count alone.

```control particle-pairs
$anstypes = array("number","choices","number")
$questions[1] = array("A","B","Neither")
$answer = array(5,1,3)
$abstolerance = 0.5
```

```qtext particle-pairs
<p>In the model A + B → AB, start with 5 particles of A and 8 of B. Make as many whole pairs as possible.</p>
<div class="stem-chem" data-kind="particle-pairs" data-labels="A|B|AB" data-counts="5|8">
  <div class="stem-axis" data-min="0" data-max="8" data-step="1" data-precision="0">AB formed $answerbox[0]</div>
  <p>Which reactant remains? $answerbox[1]</p>
  <div class="stem-axis" data-min="0" data-max="8" data-step="1" data-precision="0">Particles left $answerbox[2]</div>
</div>
```

### Report percent yield

Use one or two native percentage axes. Start at zero, set a shared maximum above 100 and match each step to the requested decimal places. The dashed line is the 100% reference. A recovery above 100% can be the observation students need to explain. Leave the markers independent and keep explanations outside the model.

```control yield
$anstypes = array("number","number")
$answer = array(94.5,103)
$abstolerance = array(0.05,0.5)
```

```qtext yield
<p>The theoretical yield is 8.00 g. Two samples weigh 7.56 g and 8.24 g. Report each measured yield as a percentage of the theoretical yield.</p>
<div class="stem-chem" data-kind="yield" data-labels="Sample A|Sample B">
  <div class="stem-axis" data-min="0" data-max="125" data-step="0.1" data-precision="1">A to one decimal place $answerbox[0] %</div>
  <div class="stem-axis" data-min="0" data-max="125" data-step="1" data-precision="0">B to the nearest whole percent $answerbox[1] %</div>
</div>
```

### Dissolving and cooling

Choose **solubility** when the student predicts masses in grams. Keep the water mass fixed. The dots and diamonds illustrate dissolved and solid material. Students use the scale on the right or type an exact mass. Each box stays blank until the student acts on it.

```control solubility
$anstypes = array("number","number","number")
$answer = array(24,10,14)
$abstolerance = 0
```

```qtext solubility
<p>In 100 g of water, at most 48 g of salt dissolves at 50 °C and 20 g at 10 °C. A saturated solution made with 50 g of water cools from 50 °C to 10 °C. No water evaporates. Give the masses at equilibrium in whole grams.</p>
<div class="stem-chem" data-kind="solubility" data-mode="cooling" data-water="50" data-temperatures="50|10" data-max="40">
  <p>Salt dissolved at 50 °C (g) $answerbox[0]</p>
  <p>Salt dissolved at 10 °C (g) $answerbox[1]</p>
  <p>Salt crystallized (g) $answerbox[2]</p>
</div>
```

Use `data-water` in grams and a positive whole `data-max` that fits every response and the added mass. For `cooling` give the two temperatures in descending order in °C. For these other modes replace `data-temperatures` with `data-added`, the stated mass of solute in grams.

| Mode | First mass | Second mass |
|---|---|---|
| `capacity` | Maximum mass that can dissolve | Additional mass that can still dissolve |
| `split` | Dissolved mass | Solid remaining |
| `seed` | Equilibrium capacity | New solid after seeding |

### Diluting a stock solution

Use `mix` when the student must work out **both** volumes. Include any assumption about additive volumes. A single answer can use `stock` for the aliquot, `water` for water added, or `final` for the final volume. Use `data-mark` for a given final volume and `data-stock` for a given aliquot. Include the printed units on those givens. Omit the unknown quantities.

```control dilution
$anstypes = array("number","number")
$answer = array(50,200)
$abstolerance = 0.05
```

```qtext dilution
<p>Prepare 250.0 mL of 0.160 M solution from 0.800 M stock. Assume volumes add. Give both volumes in mL to one decimal place.</p>
<div class="stem-chem" data-kind="dilution" data-mode="mix" data-mark="250.0 mL" data-unit="mL" data-precision="1" data-max="300">
  <p>Stock solution (mL) $answerbox[0]</p>
  <p>Water added (mL) $answerbox[1]</p>
</div>
```

For dilution use `data-unit="mL"` or `data-unit="L"` for the submitted volumes. For dilution and reagent volumes use `data-precision` from 0 to 6 for the scale's decimal places. Check that one step can reach a value accepted by your tolerance. Choose a positive `data-max` suited to the apparatus, never the keyed result. If a field already has a `stem-axis`, its maximum sets that field's range. Use a zero minimum and consistent units and steps. The student can expand the extra scale for finer control.

### Measuring a reagent

Use one volume in mL. Keep any mole calculations and the balanced reaction outside this control. The flask shows the student's proposed reagent volume. `data-sample` is the given sample volume in mL and `data-reagent` is its partner's short formula.

```control reagent
$anstypes = array("number")
$answer = array(15)
$abstolerance = 0.05
```

```qtext reagent
<p>HCl and NaOH react in a 1 to 1 mole ratio. What volume of 0.200 M NaOH neutralizes 25.00 mL of 0.120 M HCl?</p>
<div class="stem-chem" data-kind="reagent" data-reagent="NaOH" data-sample="25.00" data-precision="1" data-max="50">
  <p>NaOH solution in mL to one decimal place $answerbox[0]</p>
</div>
```

### Reading a buret

Use one through six pairs of readings in mL from the same version as the question. The two fixed scales increase downward from 0 to 50 mL. A separate scale records the student's delivered volume to 0.01 mL. Match each pair to one box in trial order. Keep averages, concentrations and decisions about which trials to use outside the wrapper.

```control buret
$anstypes = array("number","number")
$answer = array(12.54,12.52)
$abstolerance = 0.005
```

```qtext buret
<p>Trial 1 went from 1.34 to 13.88 mL. Trial 2 went from 2.03 to 14.55 mL. Find the volume delivered in each trial to two decimal places.</p>
<div class="stem-chem" data-kind="buret" data-initial="1.34|2.03" data-final="13.88|14.55">
  <p>Trial 1 delivered (mL) $answerbox[0]</p>
  <p>Trial 2 delivered (mL) $answerbox[1]</p>
</div>
```

### Choosing the first indicator end point

Give two through six chronological observations. Write out every observation in the prompt for students working without the drawing. Match `data-labels` exactly to distinct radio option labels, even if choices shuffle. Separate each list with vertical bars. Use `clear`, `pink-flash`, `pink`, `deep-pink`, `blue-flash` or `blue`. Include time or persistence in the text so color and animation are optional. Leave any explanation or teacher-graded response outside the model.

```control indicator
$anstypes = array("choices")
$questions[0] = array("A","B","C")
$answer = array(2)
```

```qtext indicator
<p>The end point requires blue to remain for 30 seconds after swirling. At A the liquid is clear. At B a blue streak disappears. At C the blue remains for 30 seconds.</p>
<div class="stem-chem" data-kind="indicator" data-labels="A|B|C" data-observations="Clear liquid|Blue disappears on swirling|Blue remains for 30 seconds" data-colors="clear|blue-flash|blue">
  <p>Choose the first end point. $answerbox[0]</p>
</div>
```

## App fields

For chemistry tasks draft ordinary numeric, choice and multipart fields. Keep a single submitted value for each measurement. Label the units, precision, chemical species and order explicitly. Balance whole coefficients in formula order, including ones. Use distinct fields for bond order, neighbors, central lone pairs and domain count when requested. For gas questions keep each prediction independent, including separate coefficient and exponent fields when required. Check charges, atom counts, central atoms, reciprocal-volume ordering and absolute temperatures. Keep all keys and intermediate results out of the prompt. Use the supplied draft schema. The interactive drawings are added in the HTML question editor or the book authoring workflow.

For moles and molar mass, preserve formula subscripts and group multipliers. Pair each atom count with its own mass contribution in u and ask for the total separately. Distinguish one particle in u, molar mass in g/mol, sample mass in g and amount in mol. Name the entities counted and supply the Avogadro constant when needed. State the intermediate rounding rule and final significant figures. Preserve independent answers and teacher-graded reasoning.

For reaction types, print each equation with its states and charges. For a precipitate, name both solutions and give a solubility guide, then ask for the exchanged salts, the solid and the spectator ions separately. For a weak acid, show the proton donor, the products and the equilibrium arrow in every choice. Ask for the oxidation state of one atom with a signed integer, digits alone for positive values, and 0 for a free element. Keep the states before and after, the oxidized and reduced elements, the oxidizing and reducing agents and the electron counts as separate answers. A reaction pattern alone does not establish electron transfer.

For isotopes, keep particle counts, mass number, atomic number and signed charge independent. In isotope notation put mass at upper left, atomic number at lower left and charge at upper right. Distinguish a blank from zero. For isotope abundance give measured masses in u, distinguish percentages from fractions and specify rounding. Never compute the other share for the student. In a periodic table question print only the reference data the student may use. Keep group number, family and classification distinct.

For phases of matter, keep phase and composition independent. Give every sample a distinct name and repeat it exactly across sorts, even if the order changes. Keep observations with their samples. Preserve all choices and leave any final comparison to the student. A paired choice needs all four combinations. Keep each phase count and mass separate, especially when some material remains undissolved.

For gas density comparisons, distinguish a quantity per unit volume from a total. Show only the measured readings. Ask for a factor separately, specifying which value goes on top. Use unrounded values for density ratios and give each mass fraction a scale from zero to one.

For physical and chemical properties, ask what a material can do. For changes, ask what happened and what the evidence says about the material's identity. Keep the original observations available and avoid cues that supply the classification.

For measured density, preserve final zeros in the mass and volume. Ask for the density and any identification separately. For conservation of mass, specify what the balance includes and whether matter can cross the boundary. Distinguish an amount lost from a signed mass change and state the order of subtraction.

For heat transfer, give the sample names, readings, masses, units and sign convention needed for each part. Distinguish a kelvin reading from a temperature change. Ask for each signed heat independently and use unrounded magnitudes for comparisons. In a heating curve use the actual elapsed minutes. Keep plotted zeros distinct from blanks and leave the determination of rates and interpretation to the student.

For chemical formulas, distinguish a molecular formula from an empirical formula and the total atoms in a sample. Ask for each count independently. Use the smallest neutral ratio of whole ions. Leave the grouping and parentheses to the student when the question asks for that rule. Keep a monatomic ion symbol and charge independent. For names and formulas preserve prefixes, Roman numerals, waters of hydration and the aqueous state. Retain complete choices unless both pieces vary independently in all four combinations. Keep written explanations available for teacher review.

For ionic and covalent bonding, give the group numbers or outer electrons and print any electronegativity values students need. Ask for each ion charge as a signed integer, with digits alone for positive values. Ask for each subscript separately and include 1. Keep the total positive and negative charge, the shared pairs, the shared electrons, each electronegativity difference, the rank, the bond type and the partial charges as separate answers. State how to rank ties. Describe any cutoff between bond types as approximate.

For reaction stoichiometry, print the balanced equation. Ask for a mole ratio in the requested direction with separate numerator and denominator fields. Compare amounts in moles divided by each coefficient before choosing a limiting reactant. For one-to-one pairs, keep product count, excess species and leftover count independent. Distinguish measured and theoretical yield. Allow percent yield above 100% when interpreting experimental results. Never calculate or preselect another graded answer from a student's prediction.

For gas stoichiometry, keep whole equation coefficients separate from the amounts and volume predictions. Print each gas's pressure and temperature. Use coefficient ratios for ideal gas volumes only under shared conditions. For scientific notation, request a normalized coefficient and signed exponent per quantity, preserving each unit and its own significant figures. For a molecular formula, give the measured volumes, request atom counts per molecule and leave any explanation for teacher review. For gas collected over water, print mixture and water vapor pressures in the same unit. The dry gas pressure is a separate prediction. Never fill one answer from another.

For solubility, separate capacity, dissolved mass, remaining solid and crystals as requested. Keep stock, water, final and reagent volumes independent. For a buret, print the initial and final readings in trial order and ask for delivered mL to two decimal places. Ask for a mean separately. For an indicator end point, describe every observation and its persistence in time order. Give each moment a unique label and keep the written justification separate. Include only the stated givens.
