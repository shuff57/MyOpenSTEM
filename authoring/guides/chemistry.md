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

For solubility, separate capacity, dissolved mass, remaining solid and crystals as requested. Keep stock, water, final and reagent volumes independent. For a buret, print the initial and final readings in trial order and ask for delivered mL to two decimal places. Ask for a mean separately. For an indicator end point, describe every observation and its persistence in time order. Give each moment a unique label and keep the written justification separate. Include only the stated givens.
