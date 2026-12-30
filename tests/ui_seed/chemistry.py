"""Exercise optional chemistry models using original, ungraded browser fixtures."""
import shutil
from pathlib import Path
from tempfile import TemporaryDirectory

from playwright.sync_api import expect, sync_playwright

ROOT = Path(__file__).resolve().parents[2]


def number(index):
    return f'<input type="text" class="text" name="qn{index}" aria-label="Value {index}">'


def choices(index, options, kind='radio'):
    return ''.join(f'<input type="{kind}" name="qn{index}' + (f'[{j}]' if kind == 'checkbox' else '') +
                   f'" value="{j}" id="item{index}-{j}"><label for="item{index}-{j}">{text}</label>'
                   for j, text in enumerate(options))


def matching(index, rows, answers):
    letters = 'abcdefghijkl'[:len(answers)]
    options = ''.join(f'<option value="{j}">{letter}</option>' for j, letter in enumerate(letters))
    fields = ''.join(f'<li><select id="sel{index}-{j}" name="qn{index}-{j}"><option value="-">-</option>'
                     f'{options}</select><label for="sel{index}-{j}">{row}</label></li>' for j, row in enumerate(rows))
    labels = ''.join(f'<li><span class="matchletter">{letter}.</span> {answer}</li>'
                     for letter, answer in zip(letters, answers, strict=True))
    return (f'<div class="match"><ul>{fields}</ul></div>'
            f'<div class="match"><ul class="matchans">{labels}</ul></div>')


def heat_fixture():
    return f"""
      <div class="question">
        <div class="stem-chem" id="heat-compare" data-kind="thermal-contact" data-display="compare"
             data-samples="Ring|Stud" data-readings="7.0|7.0" data-labels="Capacity|Reading" data-options="Tie">
          {matching(410, ['Reading', 'Capacity'], ['Stud', 'Tie', 'Ring'])}
        </div>
        <div class="stem-chem" id="heat-flow" data-kind="thermal-contact" data-display="flow"
             data-samples="Disc|Pin" data-readings="8|-2" data-options="Disc to pin|Pin to disc|No exchange">
          {choices(411, ['Pin to disc', 'No exchange', 'Disc to pin'])}
        </div>
        <div class="stem-chem" id="heat-scale" data-kind="thermal-measure" data-labels="Cover|Core|Rise"
             data-units="kJ|J|K" data-min="-5|-800|0" data-max="5|800|200" data-precision="2|0|1">
          {number(412)} {number(413)} {number(414)}
        </div>
        <div class="stem-chem" data-kind="heating-curve" id="heat-plot" data-display="plot">
          <div class="stem-scatter" data-x="0|1|23|40" data-ymin="-16" data-ymax="16" data-step="1">
            {number(415)} {number(416)} {number(417)} {number(418)}
          </div>
        </div>
        <div id="heat-invalid">
          <div class="stem-chem" data-kind="thermal-measure" data-labels="Plate" data-units="J"
               data-min="0" data-max="10" data-precision="0">{number(419)}</div>
          <div class="stem-chem" data-kind="thermal-contact" data-display="flow" data-samples="Rivet|Flange"
               data-readings="5|9" data-options="Right|Left|None">{choices(420, ['Right', 'Left', 'Neither'])}</div>
          <div class="stem-chem" data-kind="heating-curve" data-display="interval" data-max="60">
            {number(421)} {number(422)} {number(423)}
          </div>
        </div>
      </div>
      <div class="question" id="heat-interval">
        <div class="stem-scatter" data-x="0|2|8|13" data-y="5|12|12|20"></div>
        <div class="stem-chem" data-kind="heating-curve" data-display="interval" data-max="60">
          {number(424)} {number(425)} {number(426)}
        </div>
      </div>
      <div class="question" id="heat-rates">
        <div class="stem-scatter" data-x="0|2|8|13" data-y="5|12|12|20"></div>
        <div class="stem-chem" data-kind="heating-curve" data-display="rates" data-max="60|12">
          {number(427)} {number(428)} {number(429)} {number(430)}
        </div>
      </div>"""


def fixture():
    bonds = ['≡ triple', '– single', '= double']
    return f"""
      <div class="question">
        <div class="stem-chem" data-kind="balance" id="balance"
             data-equation="Ca²⁺(aq) + OH⁻(aq) → Ca(OH)₂(s)">
          {number(1)} {number(2)} {number(3)}
        </div>
        <div class="stem-chem" data-kind="balance" data-display="compare" id="totals"
             data-equation="H₂ + O₂ → H₂O">{number(4)} {number(5)} {number(6)}</div>
        <div class="stem-chem" data-kind="trace" data-equation="Co + Cl₂ → CoCl₂"
             data-elements="Co|Cl" id="trace">{number(7)} {number(8)}</div>
        <div class="stem-chem" data-kind="ions" id="ions">
          {choices(9, ['Cl⁻', 'K⁺', 'Br⁻'], 'checkbox')}
        </div>
        <div class="stem-chem" data-kind="solution" data-solute="MgCl₂" id="solution">
          {choices(10, ['Neutral atoms', 'Mg²⁺(aq) + 2Cl⁻(aq)', 'An intact solid'])}
        </div>
        <div class="stem-chem" data-kind="lewis" data-atoms="C|O" data-species="CO₂"
             data-layout="symmetric" id="lewis">
          {number(11)}
          <select name="qn12" aria-label="Bond">
            <option value="NA">Choose one</option><option value="0">≡ triple</option>
            <option value="1">– single</option><option value="2">= double</option>
          </select>
          {number(13)} {number(14)}
        </div>
        <div class="stem-chem" data-kind="lewis" data-atoms="N|N" data-species="N₂" id="radio">
          {number(15)} {choices(16, bonds)} {number(17)} {number(18)}
        </div>
        <div class="stem-chem" data-kind="lewis" data-species="H₂O" data-atoms="O"
             data-layout="hydrogen" id="hydrogen">{number(19)} {number(20)} {number(21)}</div>
        <div class="stem-chem" data-kind="geometry" data-species="H₂O" data-centers="O"
             data-model="build" id="shape">{number(22)} {number(23)} {number(24)}</div>
        <div class="stem-chem" data-kind="geometry" data-species="CF₄|SF₆" data-centers="C|S"
             id="species">{number(25)} {number(26)}</div>
        <div class="stem-chem" data-kind="pressure" data-units="atm|torr" id="pressure">
          <span class="stem-entry" data-places="3">{number(27)}</span>
          <span class="stem-entry" data-places="0">{number(28)}</span>
        </div>
        <div class="stem-chem" data-kind="manometer" data-reference="750" id="column">
          <div class="stem-axis" data-min="600" data-max="900" data-step="1" data-precision="0">
            {number(29)}
          </div>
        </div>
        <div class="stem-chem" data-kind="balloon" data-format="scientific" data-unit="L"
             id="balloon">{number(30)} {number(31)}</div>
        <div class="stem-chem" data-kind="contact" data-areas="3|6" id="area">{number(32)}</div>
        <div class="stem-chem" data-kind="gauge" data-unit="kPa" data-initial="120" id="gauge">
          <div class="stem-axis" data-min="0" data-max="240" data-step="1" data-precision="0">
            {number(33)}
          </div>
        </div>
        <div class="stem-chem" data-kind="samples" data-volumes="40|20" data-unit="psi" id="samples">
          <div class="stem-scatter" data-x="0.025|0.050" data-ymin="0" data-ymax="24" data-step="0.25"
               data-xlabel="1/V" data-ylabel="P">{number(34)} {number(35)}</div>
        </div>
        <div class="stem-chem" data-kind="trace" data-equation="2Li + Cl₂ → 2LiCl" id="checklist">
          <fieldset class="stem-case"><legend>What is conserved?</legend>
            {choices(43, ['Atom count', 'Term count'], 'checkbox')}
          </fieldset>
        </div>
        <div class="stem-chem" data-kind="solubility" data-mode="cooling" data-temperatures="70|25"
             data-water="200" data-max="120" id="cooling">{number(44)} {number(45)} {number(46)}</div>
        <div class="stem-chem" data-kind="solubility" data-mode="split" id="split"
             data-added="20" data-water="125" data-max="30">{number(47)} {number(48)}</div>
        <div class="stem-chem" data-kind="dilution" data-mode="mix" data-unit="L" id="mix"
             data-mark="500 mL" data-precision="4" data-max="1">
          <div class="stem-axis" data-min="0" data-max="0.25" data-step="0.0001"
               data-precision="4">{number(49)}</div>
          {choices(50, ['Add slowly', 'Mix at once'])}
          {number(51)}
        </div>
        <div class="stem-chem" data-kind="reagent" data-sample="25.0" data-reagent="NaOH"
             data-precision="2" data-max="40" id="reagent">{number(52)}</div>
        <div class="stem-chem" data-kind="buret" data-initial="0.65|1.92" data-final="20.33|21.50"
             id="buret">{number(53)} {number(54)}</div>
        <div class="stem-chem" data-kind="indicator" data-labels="Start|Later|Last" id="moments"
             data-colors="clear|blue-flash|blue" data-observations="Clear|Blue fades|Blue stays">
          {choices(55, ['Last', 'Start', 'Later'])}
        </div>
        <div class="stem-chem" data-kind="gas-volumes" data-labels="A|B|C" id="products"
             data-conditions="1 atm · 300 K|2 atm · 300 K|1 atm · 310 K"
             data-initial="3.20" data-unit="L" data-max="12" data-precision="2">
          {number(59)} {number(60)}
        </div>
        <div class="stem-chem" data-kind="quantities" id="amounts" data-max="0.50"
             data-precision="5|5" data-labels="Used|Formed" data-units="mol|mol">
          {number(73)} {number(74)}
        </div>
        <div class="stem-chem" data-kind="quantities" data-format="scientific" id="powers"
             data-precision="3|1" data-labels="Amount|Volume" data-units="mol|mL">
          {number(61)} {number(62)} {number(63)} {number(64)}
        </div>
        <div class="stem-chem" data-kind="gas-formula" data-elements="C|H" id="counts"
             data-volumes="8.00|4.00|2.00" data-labels="A|B|C" data-unit="L">
          {number(65)} {number(66)}
        </div>
        <div class="stem-chem" data-kind="gas-collection" data-unit="kPa"
             data-mixture="95" data-vapor="2.0" id="collection">
          <div class="stem-axis" data-min="80" data-max="120" data-step="0.1" data-precision="1">
            {number(67)}
          </div>
        </div>
        <div class="stem-chem" id="swap" data-kind="ion-exchange" data-ions="NH₄⁺|CrO₄²⁻|Ba²⁺|F⁻">
          {choices(140, ['BaCrO₄', 'NH₄F', 'No solid'])}
        </div>
        <div class="stem-chem" id="salts" data-kind="ion-exchange" data-ions="NH₄⁺|CrO₄²⁻|Al³⁺|F⁻">
          {choices(141, ['AlF₃', '(NH₄)₂CrO₄', 'Al₂(CrO₄)₃', 'NH₄F'], 'checkbox')}
        </div>
        <div class="stem-chem" id="proton" data-kind="proton-transfer" data-acid="HClO₂">
          {choices(142, ['HClO₂(aq) + H₂O(l) → HClO₂(aq) + OH⁻(aq)', 'HClO₂(aq) + H₂O(l) ⇌ ClO₂⁻(aq) + H₃O⁺(aq)',
                         'HClO₂(aq) + H₂O(l) → ClO₂⁻(aq) + H₃O⁺(aq)', 'HClO₂(aq) + H₂O(l) ⇌ HClO₂(aq) + OH⁻(aq)'])}
        </div>
        <div class="stem-chem" id="chosen" data-kind="balance" data-equation="Bi³⁺(aq) + S²⁻(aq) → □">
          {choices(143, ['BiS', 'Bi₂S₃'])} {number(144)} {number(145)} {number(146)}
        </div>
        <div class="stem-chem" id="states" data-kind="oxidation" data-species="V₂O₇⁴⁻|K₂MoO₄" data-elements="V|Mo">
          {number(147)} {number(148)}
        </div>
        <div class="stem-chem" id="change" data-kind="oxidation" data-display="change"
             data-species="Li₂CO₃|H₂O + CO₂|HF|H₂O" data-elements="O|O|H|H">
          {number(149)} {number(150)} {number(151)} {number(152)}
        </div>
        <div class="stem-chem" id="electrons" data-kind="electrons" data-labels="Lost|Gained">
          {number(153)} {number(154)}
        </div>
        <div class="stem-chem" id="matching" data-kind="trace" data-equation="2Li + F₂ → 2LiF|2HgO → 2Hg + O₂">
          <select name="qn155-0" id="qn155-0"><option value="-">-</option><option value="0">a</option></select>
          <label for="qn155-0">A</label>
        </div>
        <div class="stem-chem" id="count-group" data-kind="formula-count" data-formula="Fe(NO₃)₃" data-group="NO₃">
          {number(101)}
        </div>
        <div class="stem-chem" id="count-symbol" data-kind="formula-count" data-formula="H₂O" data-element="H">
          {number(102)}
        </div>
        <div class="stem-chem" id="mass" data-kind="formula-mass" data-formula="Ca(OH)₂"
             data-labels="H|Ca|O" data-masses="1.008|40.08|16.00" data-max="100" data-precision="3">
          {number(103)} {number(104)} {number(105)} {number(106)} {number(107)} {number(108)}
        </div>
        <div class="stem-chem" id="chain" data-kind="formula-mass" data-element="C"
             data-labels="C₂H₆|CH₃CH₂CH₃" data-masses="12.01" data-max="100" data-precision="2">
          {number(109)} {number(110)} {number(111)} {number(112)}
        </div>
        <div class="stem-chem" id="convert" data-kind="mole-conversion" data-samples="O₂|Ne"
             data-order="columns" data-labels="O₂ molar mass|Ne molar mass|O₂ mass|Ne amount"
             data-units="g/mol|g/mol|g|mol" data-max="100|50|20|1" data-precision="2|2|2|4">
          {number(113)} {number(114)} {number(115)} {number(116)}
        </div>
        <div class="stem-chem" id="ratio" data-kind="mole-ratio" data-labels="B|A">
          {number(75)} {number(76)}
        </div>
        <div class="stem-chem" id="compare" data-kind="reactant-comparison"
             data-labels="A|B" data-precision="5" data-max="0.25">{number(77)} {number(78)}</div>
        <div class="stem-chem" id="recovery" data-kind="yield" data-labels="First|Second">
          <div class="stem-axis" data-min="0" data-max="125" data-step="0.1" data-precision="1">{number(79)}</div>
          <div class="stem-axis" data-min="0" data-max="125" data-step="1" data-precision="0">{number(80)}</div>
        </div>
        <div class="stem-chem" id="pairs" data-kind="particle-pairs" data-labels="A|B|AB" data-counts="3|2">
          <div class="stem-axis" data-min="0" data-max="3" data-step="1" data-precision="0">{number(81)}</div>
          {choices(82, ['B', 'A', 'Neither'])}
          <div class="stem-axis" data-min="0" data-max="3" data-step="1" data-precision="0">{number(83)}</div>
        </div>
        <div class="stem-chem" id="roles" data-kind="reactant-roles" data-labels="A|B" data-amounts="1.0|1.5">
          <div class="match"><ul>
            <li><select id="role-b" name="qn84-0"><option value="-">-</option>
              <option value="0">a</option><option value="1">b</option></select><label for="role-b">B</label></li>
            <li><select id="role-a" name="qn84-1"><option value="-">-</option>
              <option value="0">a</option><option value="1">b</option></select><label for="role-a">A</label></li>
          </ul></div>
          <div class="match"><ul class="matchans"><li><span class="matchletter">a.</span> Excess</li>
            <li><span class="matchletter">b.</span> Limiting</li></ul></div>
        </div>
        <div class="stem-chem" id="ionratio" data-kind="ion-ratio" data-display="charges" data-ions="Cs|Se">
          {number(170)} {number(171)} {number(172)} {number(173)} {number(174)}
        </div>
        <div class="stem-chem" id="formulas" data-kind="ion-ratio" data-ions="Cs|Se|Ga|S">
          {number(175)} {number(176)} {number(177)} {number(178)}
        </div>
        <div class="stem-chem" id="outer" data-kind="ion-charge" data-display="valence" data-labels="Ge|Te">
          {number(179)} {number(180)} {number(181)} {number(182)}
        </div>
        <div class="stem-chem" id="moves" data-kind="ion-charge" data-display="transfer" data-labels="Rb|Te">
          {number(183)} {number(184)}
        </div>
        <div class="stem-chem" id="shared" data-kind="shared-pairs" data-labels="S₂|H₂Te" data-atoms="S–S|Te"
             data-count="pairs|electrons">{number(185)} {number(186)} {number(187)} {number(188)}</div>
        <div class="stem-chem" id="sketch" data-kind="shared-pairs" data-labels="Bond" data-count="electrons">{number(189)}</div>
        <div class="stem-chem" id="gaps" data-kind="bond-gap" data-display="rank" data-bonds="Ge–Te|Te–Te|B–As"
             data-values="As 2.0|B 2.0|Ge 1.8|Te 2.1">
          {number(190)} {number(191)} {number(192)} {number(193)} {number(194)} {number(195)}
        </div>
        <div class="stem-chem" id="gapview" data-kind="bond-gap" data-bonds="Ge–Te|B–Te" data-values="B 2.0|Ge 1.8|Te 2.1">
          <div class="stem-axis" data-min="0" data-max="4" data-step="0.1" data-precision="1">{number(196)}</div>
        </div>
        <div class="stem-chem" id="counting" data-kind="particle-counts" data-labels="Zn-64|Zn-66"
             data-count="neutrons|electrons">{number(230)} {number(231)} {number(232)} {number(233)}</div>
        <div class="stem-chem" id="difference" data-kind="particle-counts" data-labels="Change"
             data-count="difference">{number(234)}</div>
        <div class="stem-chem" id="isotope" data-kind="isotope-symbol" data-labels="Sc">
          {number(235)} {number(236)} {number(237)}
        </div>
        <div class="stem-chem" id="unknown" data-kind="isotope-symbol" data-labels="X|Y" data-display="match">
          {number(238)} {number(239)} {number(240)} {number(241)} {number(242)} {number(243)}
          {matching(244, ['Y', 'X'], ['Y', 'Sc'])}
        </div>
        <div class="stem-chem" id="subscript" data-kind="isotope-symbol" data-labels="X|Y" data-display="match-atomic">
          {number(245)} {number(246)} {number(247)} {number(248)}
          {matching(249, ['Y', 'X'], ['₂₁Sc', '₃₉Y'])}
        </div>
        <div class="stem-chem" id="mean" data-kind="isotope-mass" data-labels="Low|High" data-masses="61.92|63.92"
             data-shares="25|75" data-precision="2">{number(250)}</div>
        <div class="stem-chem" id="samples-mean" data-kind="isotope-mass" data-labels="East|West" data-display="compare"
             data-masses="61.92|63.92" data-shares="40|80" data-precision="2">{number(251)} {number(252)}</div>
        <div class="stem-chem" id="shares" data-kind="isotope-mass" data-display="shares" data-labels="Low|High"
             data-masses="61.92|63.92" data-mean="63.42" data-precision="2">
          <div class="stem-axis" data-min="0" data-max="100" data-step="0.01" data-precision="2">{number(253)}</div>
          {number(254)}
        </div>
        <div class="stem-chem" id="place" data-kind="periodic-table" data-display="place" data-labels="In|Xe">
          {number(255)} {number(256)}
        </div>
        <div class="stem-chem" id="groups" data-kind="periodic-table" data-labels="Xe|In" data-groups="18|13">
          {matching(257, ['In', 'Xe'], ['Block two', 'Block one'])}
        </div>
        <div class="stem-chem" id="locate" data-kind="periodic-table" data-display="locate" data-groups="13|18"
             data-periods="4|5" data-symbols="Ga|Kr|In|Xe">
          {matching(258, ['East', 'West'], ['Indium', 'Xenon'])}
        </div>
        <div class="stem-chem" id="compare-formulas" data-kind="formula-builder" data-display="compare"
             data-elements="B|H" data-copies="4">
          {number(270)} {number(271)} {number(272)} {number(273)} {number(274)} {number(275)}
        </div>
        <div class="stem-chem" id="units" data-kind="formula-builder" data-display="units"
             data-elements="Sr|P" data-copies="3">{number(276)} {number(277)} {number(278)} {number(279)}</div>
        <div class="stem-chem" id="binary" data-kind="formula-builder" data-display="binary"
             data-elements="Xe|F|B|S" data-labels="Xenon tetrafluoride|Diboron trisulfide">
          {number(280)} {number(281)} {number(282)} {number(283)}
        </div>
        <div class="stem-chem" id="inventory" data-kind="formula-builder" data-display="inventory"
             data-elements="Pt|Cl">{number(284)} {number(285)}</div>
        <div class="stem-chem" id="ion-symbol" data-kind="ion-symbol">
          {choices(286, ['Y', 'Zr', 'Nb'])} {number(287)}
        </div>
        <div class="stem-chem" id="whole" data-kind="ion-ratio" data-display="counts" data-ions="Zn²⁺|AsO₄³⁻">
          {number(288)} {number(289)}
        </div>
        <div class="stem-chem" id="bins" data-kind="formula-sort" data-display="types">
          {matching(290, ['XeF₄', 'Rb₂O', 'SrI₂'], ['Ions', 'Molecules'])}
        </div>
        <div class="stem-chem" id="reduce" data-kind="formula-sort" data-display="reduce">
          {matching(291, ['B₂H₆', 'P₄S₁₀'], ['P₂S₅', 'BH₃'])}
        </div>
        <div class="stem-chem" id="diagrams" data-kind="formula-sort" data-display="models" data-labels="F|2 F|F₂"
             data-models="Single|Bonded|Apart">
          {matching(292, ['2 F', 'F₂', 'F'], ['Bonded', 'Apart', 'Single'])}
          {number(293)} {number(294)} {number(295)}
        </div>
        <div class="stem-chem" id="prefix" data-kind="name-builder" data-display="prefix" data-labels="XeF₄|B₂S₃">
          <fieldset>{choices(296, ['xenon difluoride', 'dixenon tetrafluoride', 'xenon tetrafluoride', 'dixenon difluoride'])}</fieldset>
          <fieldset>{choices(297, ['boron trisulfide', 'diboron trisulfide', 'diboron disulfide', 'boron disulfide'])}</fieldset>
        </div>
        <div class="stem-chem" id="hydrate" data-kind="name-builder" data-display="hydrate-name" data-labels="ZnSO₄·3H₂O">
          {choices(298, ['zinc sulfate dihydrate', 'zinc sulfide trihydrate', 'zinc sulfide dihydrate', 'zinc sulfate trihydrate'])}
        </div>
        <div class="stem-chem" id="water" data-kind="name-builder" data-display="hydrate-formula" data-labels="Zinc sulfate trihydrate">
          {choices(299, ['ZnSO₄·2H₂O', 'ZnS·3H₂O', 'ZnSO₄·3H₂O', 'ZnS·2H₂O'])}
        </div>
        <div class="stem-chem" id="aqueous-acid" data-kind="name-builder" data-display="acid-formula" data-labels="Iodic acid">
          {choices(300, ['HIO₃(aq)', 'H₂IO₃(aq)', 'H₂IO₄(aq)', 'HIO₄(aq)'])}
        </div>
        <div class="stem-chem" data-kind="sample-sort" id="specimens" data-display="sort"
             data-samples="Film R|Film T" data-labels="Texture|Color" data-observations="Fine ridges|No ridges">
          <div class="stem-work">{matching(310, ['Film T', 'Film R'], ['Even', 'Ribbed'])}</div>
          <div class="stem-work">{matching(311, ['Film R', 'Film T'], ['Moss', 'Pearl'])}</div>
        </div>
        <div class="stem-chem" data-kind="sample-sort" id="labels" data-display="paired" data-labels="Color|Finish"
             data-samples="Chip L|Chip J" data-pieces="Red|Blue|matte|shiny" data-pairs="RM|RS|BM|BS">
          <div class="stem-work">{matching(312, ['Chip J', 'Chip L'], ['BM', 'RS', 'BS', 'RM'])}</div>
        </div>
        <div class="stem-chem" data-kind="matter-measure" id="syringe" data-display="syringe" data-readings="34.0|8.5"
             data-labels="Multiplier" data-unit="mL" data-max="8" data-precision="2">{number(313)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="tank" data-display="tank" data-readings="4.6|11.5"
             data-labels="Factor" data-unit="L" data-max="9" data-precision="1">{number(314)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="phases" data-display="phases"
             data-labels="At noon|At dusk">{number(315)} {number(316)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="net-mass" data-display="mass"
             data-labels="Net mass" data-max="40" data-precision="1">{number(317)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="space" data-display="volume"
             data-labels="Volume used" data-max="600" data-precision="0" data-unit="mL">{number(318)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="density" data-display="density"
             data-labels="D|F|Ratio" data-readings="9|18|3" data-max="10|10|10" data-precision="5|2|0">
          {number(319)} {number(320)} {number(321)}
        </div>
        <div class="stem-chem" data-kind="matter-measure" id="mass-fractions" data-display="fractions"
             data-labels="Share J|Mass J|Share K|Mass K" data-max="1|80|1|80" data-precision="3|1|3|1">
          {number(322)} {number(323)} {number(324)} {number(325)}
        </div>
        <div class="stem-chem" data-kind="sample-sort" id="reports" data-display="evidence" data-labels="Type|Support"
             data-samples="Foil|Band" data-observations="Creased surface|Springy strip">
          <div class="stem-work">{matching(330, ['Band', 'Foil'], ['Flexible', 'Rigid'])}</div>
          <div class="stem-work">{matching(331, ['Foil', 'Band'], ['The sample changes shape and returns to the original shape when released.', 'A fold remains.'])}</div>
        </div>
        <div class="stem-chem" data-kind="density-reading" id="reading" data-readings="86.0|25.0">{number(332)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="mass-change" data-display="mass-change"
             data-labels="Gain or loss" data-max="8" data-precision="2">{number(333)}</div>
        <div class="stem-chem" data-kind="matter-measure" id="balances" data-display="mass"
             data-labels="Larger pan|Smaller pan" data-max="500|20" data-precision="2|2">{number(334)} {number(335)}</div>
        <div id="invalid">
          <div class="stem-chem" data-kind="sample-sort" data-display="evidence" data-labels="Type" data-samples="Strip|Band">
            <div class="stem-work">{matching(336, ['Band', 'Strip'], ['A', 'B', 'C'])}</div>
          </div>
          <div class="stem-chem" data-kind="density-reading" data-readings="14.5|0">{number(337)}</div>
          <div class="stem-chem" data-kind="density-reading" data-readings="14.5|3.0" data-precision="2">{number(338)}</div>
          <div class="stem-chem" data-kind="matter-measure" data-display="mass-change"
               data-labels="Offset" data-max="-2" data-precision="1">{number(339)}</div>
          <div class="stem-chem" data-kind="sample-sort" data-display="sort" data-samples="Cup J|Cup K" data-labels="Tint">
            <div class="stem-work">{matching(326, ['Cup K', 'Cup K'], ['Gold', 'Rust'])}</div>
          </div>
          <div class="stem-chem" data-kind="sample-sort" data-display="paired" data-labels="Color|Finish"
               data-samples="Chip L|Chip J" data-pieces="Red|Blue|matte|shiny" data-pairs="RM|RS|BM|BS">
            <div class="stem-work">{matching(327, ['Chip L', 'Chip J'], ['RM', 'RS', 'BM'])}</div>
          </div>
          <div class="stem-chem" data-kind="matter-measure" data-display="tank" data-readings="7|6"
               data-labels="Factor" data-unit="L" data-max="9" data-precision="1">{number(328)}</div>
          <div class="stem-chem" data-kind="matter-measure" data-display="mass"
               data-labels="Mass" data-max="40.12" data-precision="1">{number(329)}</div>
          <div class="stem-chem" data-kind="formula-builder" data-display="units" data-elements="Rb" data-copies="1">
            {number(301)} {number(302)}
          </div>
          <div class="stem-chem" data-kind="ion-symbol">{choices(303, ['Y', 'Zr²⁺'])} {number(304)}</div>
          <div class="stem-chem" data-kind="name-builder" data-display="acid-formula" data-labels="Iodic acid">
            {choices(305, ['HIO₃(aq)', 'H₂IO₃(aq)', 'H₃IO₄(aq)', 'HIO₄(aq)'])}
          </div>
          <div class="stem-chem" data-kind="formula-sort" data-display="types">
            {matching(306, ['XeF₄', 'XeF₄'], ['Ions', 'Molecules'])}
          </div>
          <div class="stem-chem" data-kind="particle-counts" data-labels="X" data-count="neutrons">{number(259)}</div>
          <div class="stem-chem" data-kind="isotope-symbol" data-labels="Sc">{number(260)} {number(261)}</div>
          <div class="stem-chem" data-kind="isotope-mass" data-masses="63.92|61.92" data-shares="50|50"
               data-labels="Low|High" data-precision="1">{number(262)}</div>
          <div class="stem-chem" data-kind="periodic-table" data-display="place" data-groups="1" data-labels="Na">
            {number(263)}
          </div>
          <div class="stem-chem" data-kind="periodic-table" data-labels="Xe|In" data-groups="18|13">
            {matching(264, ['In', 'Y'], ['Block one', 'Block two'])}
          </div>
          <div class="stem-chem" data-kind="periodic-table" data-display="locate" data-groups="13|18"
               data-periods="4|5" data-symbols="Ga|Kr|In">
            {matching(265, ['East', 'West'], ['Indium', 'Xenon'])}
          </div>
          <div class="stem-chem" data-kind="ion-ratio" data-ions="Cs⁺|Ga³⁺">{number(201)} {number(202)}</div>
          <div class="stem-chem" data-kind="ion-charge" data-labels="Ge|Ge">{number(203)} {number(204)}</div>
          <div class="stem-chem" data-kind="shared-pairs" data-labels="S₂" data-count="lines">{number(205)}</div>
          <div class="stem-chem" data-kind="bond-gap" data-bonds="Ge–Sb" data-values="Ge 1.8">{number(206)}</div>
          <div class="stem-chem" data-kind="oxidation" data-species="NO₂" data-elements="S">{number(160)}</div>
          <div class="stem-chem" data-kind="oxidation" data-display="change" data-species="NO|O₂" data-elements="B|H">
            {number(161)} {number(162)}</div>
          <div class="stem-chem" data-kind="electrons" data-labels="A|A">{number(163)} {number(164)}</div>
          <div class="stem-chem" data-kind="balance" data-equation="H₂ + O₂ → □">
            {number(165)} {number(166)} {number(167)}</div>
          <div class="stem-chem" data-kind="formula-count" data-formula="Ca(NO₃)₂" data-group="O₃">{number(117)}</div>
          <div class="stem-chem" data-kind="formula-count" data-formula="Cl₂" data-element="C">{number(118)}</div>
          <div class="stem-chem" data-kind="formula-mass" data-formula="C(OH" data-labels="C"
               data-masses="12" data-max="50" data-precision="1">{number(119)} {number(120)}</div>
          <div class="stem-chem" data-kind="mole-conversion" data-samples="A" data-labels="A|B"
               data-units="g|L" data-max="20|20" data-precision="2|2">{number(121)} {number(122)}</div>
          <div class="stem-chem" data-kind="mole-ratio" data-labels="A|A">{number(85)} {number(86)}</div>
          <div class="stem-chem" data-kind="reactant-comparison" data-labels="A|B"
               data-max="3.25" data-precision="1">{number(87)} {number(88)}</div>
          <div class="stem-chem" data-kind="yield" data-labels="A">{number(89)}</div>
          <div class="stem-chem" data-kind="particle-pairs" data-labels="A|B|AB" data-counts="2|3">
            {number(90)} {number(91)}
          </div>
          <div class="stem-chem" data-kind="reactant-roles" data-labels="A|B" data-amounts="1|2">{number(92)}</div>
          <div class="stem-chem" data-kind="balance" data-equation="Fe( → Fe">{number(36)} {number(37)}</div>
          <div class="stem-chem" data-kind="balance" data-equation="C + O₂ → CO₂">{number(38)}</div>
          <div class="stem-chem" data-kind="pressure" data-units="atm|km">{number(39)} {number(40)}</div>
          <div class="stem-chem" data-kind="constructor">{number(41)}</div>
          <div class="stem-chem" data-kind="lewis" data-atoms="C|O">{number(42)}</div>
          <div class="stem-chem" data-kind="buret" data-initial="12" data-final="4">{number(56)}</div>
          <div class="stem-chem" data-kind="indicator" data-labels="A|B" data-colors="clear|pink"
               data-observations="Clear|Pink">{choices(57, ['A', 'C'])}</div>
          <div class="stem-chem" data-kind="dilution" data-mode="final" data-stock="20 mL"
               data-unit="mL" data-precision="2">{number(58)}</div>
          <div class="stem-chem" data-kind="gas-volumes" data-labels="A|B" data-unit="L"
               data-max="6" data-initial="7" data-precision="1">{number(68)}</div>
          <div class="stem-chem" data-kind="gas-formula" data-elements="C|C" data-unit="L"
               data-labels="A|B|C" data-volumes="1|2|3">{number(69)} {number(70)}</div>
          <div class="stem-chem" data-kind="quantities" data-format="scientific" data-precision="2"
               data-labels="Amount" data-units="mol">{number(71)}</div>
          <div class="stem-chem" data-kind="gas-collection" data-mixture="96" data-vapor="3"
               data-unit="kPa">{number(72)}</div>
        </div>
      </div>"""


def values(root):
    return root.locator('input.text').evaluate_all('els => els.map(e => e.value)')


def equations(page):
    balance = page.locator('#balance')
    assert values(balance) == ['', '', '']
    expect(balance.locator('.sc-coefficient')).to_have_text(['□'] * 3)
    expect(balance.locator('.sc-counter button').first).to_be_disabled()
    for n in (0, 1, 2):
        balance.locator('.sc-term').nth(n).tap()
        balance.get_by_role('button', name='Increase').press('Enter')
    expect(balance.locator('.sc-note')).to_contain_text('differ')
    balance.locator('.sc-term').nth(1).tap()
    balance.get_by_role('button', name='Increase').tap()
    assert values(balance) == ['1', '2', '1']
    expect(balance.locator('.sc-even')).to_have_count(4)
    expect(balance.locator('.sc-row').last.locator('.sc-n')).to_have_text(['=', '='])
    balance.locator('.sc-clear').tap()
    assert values(balance) == ['1', '', '1']
    balance.locator('input').nth(1).fill('0')
    expect(balance.locator('.sc-note')).to_contain_text('positive whole')
    balance.locator('input').nth(1).fill('2')
    expect(balance.locator('.sc-note')).to_contain_text('Both sides agree')
    balance.locator('input').nth(1).evaluate('el => el.readOnly = true')
    expect(balance.locator('.sc-counter button:enabled')).to_have_count(0)
    totals = page.locator('#totals')
    # The real player may set values without dispatching any DOM events.
    totals.locator('input').evaluate_all("""els => {
        els.forEach((e, j) => { e.value = [2, 1, 2][j]; });
        window.imathasAssess.init();
    }""")
    expect(totals.locator('.sc-n')).to_have_text(['='] * 4)
    trace = page.locator('#trace')
    trace.locator('.sc-symbol').last.tap()
    expect(trace.locator('mark')).to_have_text(['Cl₂', 'Cl₂'])
    trace.locator('.sc-counter button').first.tap()
    assert values(trace) == ['', '0']
    checklist = page.locator('#checklist')
    checklist.locator('label').first.click()
    checklist.locator('.sc-symbol').last.tap()
    expect(checklist.locator('.sc-caption')).to_have_text('Cl · 1 selected')
    expect(checklist.locator('input').first).to_be_checked()
    chip = page.locator('#ions .sc-particle').first
    chip.tap()
    expect(page.locator('#ions input').first).to_be_checked()
    page.locator('#ions label').first.click()
    expect(chip).to_have_attribute('aria-pressed', 'false')
    salt = page.locator('#solution .sc-particle').nth(1)
    expect(salt.locator('.sc-sign')).to_have_text(['2+', '−', '−'] * 2)
    salt.tap()
    expect(page.locator('#solution input').nth(1)).to_be_checked()
    expect(page.locator('#solution input:checked')).to_have_count(1)


def structures(page):
    lewis = page.locator('#lewis')
    lewis.locator('.sc-bond').first.tap()
    lewis.locator('.sc-bond').last.press('Space')
    expect(lewis.locator('select')).to_have_value('2')
    expect(lewis.locator('.sc-line:visible')).to_have_count(4)
    lewis.locator('.sc-atom').last.tap()
    lewis.locator('.sc-pair-control').first.tap()
    assert values(lewis) == ['', '0', '1']
    expect(lewis.locator('.sc-pair:visible')).to_have_count(2)
    lewis.locator('.sc-clear').tap()
    expect(lewis.locator('select')).to_have_value('NA')
    assert values(lewis) == ['', '0', '1']
    radio = page.locator('#radio')
    for value in ['1', '2', '0', '1']:
        radio.locator('.sc-bond').tap()
        expect(radio.locator('input:checked')).to_have_value(value)
    h = page.locator('#hydrogen')
    for site in (3, 0, 3):
        h.locator(f'.sc-h.sc-slot-{site}').tap()
    expect(h.locator('.sc-h.sc-slot-0')).to_have_attribute('aria-pressed', 'true')
    assert values(h) == ['', '1', '']
    shape = page.locator('#shape')
    for f in shape.locator('input').all()[:2]:
        f.fill('2')
    expect(shape.locator('.sc-lobe')).to_have_count(2)
    expect(shape.locator('.sc-stick')).to_have_count(2)
    orbit = shape.locator('.sc-orbit')
    start = orbit.inner_html()
    orbit.press('ArrowLeft')
    assert orbit.inner_html() != start
    shape.locator('.sc-rotate button').first.tap()
    assert orbit.inner_html() == start
    shape.locator('.sc-rotate button').last.tap()
    expect(shape.locator('.sc-lobe')).to_have_count(0)
    assert values(shape) == ['2', '2', '']
    species = page.locator('#species')
    species.locator('.sc-domains button').nth(2).tap()
    species.get_by_role('button', name='SF₆').tap()
    species.locator('.sc-domains button').last.tap()
    assert values(species) == ['4', '6']
    expect(species.locator('.sc-stick')).to_have_count(6)
    expect(species.locator('.sc-center-label')).to_have_text('S')

def gases(page):
    pressure = page.locator('#pressure')
    slider = pressure.get_by_role('slider')
    slider.press('ArrowRight')
    assert values(pressure) == ['0.001', '']
    pressure.locator('.sc-units button').last.tap()
    slider.press('End')
    assert values(pressure) == ['0.001', '1200']
    slider.press('Delete')
    assert values(pressure) == ['0.001', '']
    pressure.locator('input').last.fill('1700')
    expect(pressure.locator('.sc-note')).to_contain_text('Outside')
    expect(pressure.locator('input').last).to_have_value('1700')
    column = page.locator('#column')
    column.locator('input').fill('800')
    surfaces = column.locator('.sc-meniscus')
    assert float(surfaces.first.get_attribute('y1')) > float(surfaces.last.get_attribute('y1'))
    column.locator('input').fill('700')
    assert float(surfaces.first.get_attribute('y1')) < float(surfaces.last.get_attribute('y1'))
    balloon = page.locator('#balloon')
    balloon.locator('.sc-counter button').first.tap()
    balloon.locator('.sc-surface').press('Home')
    assert values(balloon) == ['1.00', '-1']
    expect(balloon.locator('.sc-note')).to_contain_text('10^(-1)')
    area = page.locator('#area')
    area.get_by_role('slider').press('PageUp')
    assert values(area) == ['10']

    gauge = page.locator('#gauge')
    gauge.scroll_into_view_if_needed()
    surface = gauge.locator('.sc-surface')
    rect = surface.bounding_box()
    x, y = rect['x'] + rect['width'] / 2, rect['y'] + rect['height'] / 3
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(x - 25, y)
    assert values(gauge) == ['']
    page.keyboard.press('Escape')
    page.mouse.up()
    assert values(gauge) == ['']
    page.touchscreen.tap(x, y)
    assert values(gauge) == ['120']
    gauge.locator('input').evaluate('el => el.disabled = true')
    expect(surface).to_have_attribute('aria-disabled', 'true')
    page.touchscreen.tap(x + 40, y)
    assert values(gauge) == ['120']
    # A locked dial leaves End to the browser, which scrolls to the bottom.
    # Wait for that scroll, or the next tap can land on a different model.
    surface.press('End')
    page.wait_for_function('scrollY + innerHeight >= document.documentElement.scrollHeight - 2')
    assert values(gauge) == ['120']
    samples = page.locator('#samples')
    samples.locator('.sc-units button').last.tap()
    samples.locator('.sc-surface').press('ArrowRight')
    assert values(samples) == ['', '0.25']
    samples.locator('input').first.fill('5.5')
    expect(samples.locator('.sc-surface')).to_have_attribute('aria-valuetext', '5.5 psi')


def stoichiometry(page):
    gases = page.locator('#products')
    sliders = gases.get_by_role('slider')
    expect(sliders).to_have_count(2)
    expect(gases.locator('.sc-vessel-head .sc-small')).to_have_text(['1 atm · 300 K', '2 atm · 300 K', '1 atm · 310 K'])
    gases.locator('.sc-fixed').tap()
    assert values(gases) == ['', '']
    sliders.first.tap()
    assert abs(float(values(gases)[0]) - 6) < 0.1 and values(gases)[1] == ''
    gases.locator('input').first.fill('6.00')
    sliders.last.press('Home')
    gases.get_by_role('button', name='Increase B').tap()
    assert values(gases) == ['6.01', '0.00']
    gases.locator('input').last.fill('12.55')
    expect(gases.locator('.sc-vessel-value').last).to_contain_text('Outside')
    expect(gases.locator('.sc-vessel-value').first).to_contain_text('3.20 L')
    sliders.last.press('Delete')
    assert values(gases) == ['6.01', '']
    # Silent form restoration comes from the player, with no input event.
    gases.locator('input').last.evaluate('e => {e.value = "4.50"; e.readOnly = true}')
    page.evaluate('window.imathasAssess.init()')
    expect(sliders.last).to_have_attribute('aria-valuetext', '4.50 L')
    expect(sliders.last).to_have_attribute('aria-disabled', 'true')
    sliders.last.press('End')
    sliders.first.press('Home')
    assert values(gases) == ['0.00', '4.50']

    amounts = page.locator('#amounts')
    amount = amounts.locator('input').first
    warning = amounts.locator('.sc-note').first
    amount.fill('2')
    expect(warning).to_contain_text('Outside')
    assert values(amounts) == ['2', '']
    amount.fill('0.13000')
    expect(warning).to_have_text('')
    amounts.get_by_role('slider').first.press('ArrowRight')
    assert values(amounts) == ['0.13001', '']
    amount.fill('-1')
    expect(warning).to_contain_text('Outside')
    amounts.get_by_role('slider').first.press('Delete')
    expect(warning).to_have_text('')
    assert values(amounts) == ['', '']

    powers = page.locator('#powers')
    powers.get_by_role('slider').first.press('End')
    powers.get_by_role('slider').last.press('ArrowUp')
    powers.get_by_role('button', name='Decrease Amount · Exponent').tap()
    powers.get_by_role('button', name='Set to zero · Volume').tap()
    assert values(powers) == ['9.999', '-1', '1.1', '0']
    expect(powers.locator('.sc-note sup')).to_have_text(['-1', '0'])
    powers.get_by_role('button', name='Clear Volume · Exponent').tap()
    powers.locator('input').first.fill('1.234')
    powers.get_by_role('button', name='Increase Amount · Coefficient').click()
    assert values(powers) == ['1.235', '-1', '1.1', '']
    powers.locator('input').first.evaluate('e => e.disabled = true')
    expect(powers.get_by_role('button', name='Increase Amount · Coefficient')).to_be_disabled()
    powers.get_by_role('button', name='Increase Amount · Exponent').click()
    assert values(powers) == ['1.235', '0', '1.1', '']

    counts = page.locator('#counts')
    expect(counts.locator('.sc-fixed')).to_have_count(3)
    counts.get_by_role('button', name='Increase H atoms').tap()
    assert values(counts) == ['', '1']
    counts.locator('input').first.fill('2')
    expect(counts.locator('.sc-readout')).to_have_text(['2', '1'])

    wet = page.locator('#collection')
    wet.locator('.sc-wet-gas').tap()
    assert values(wet) == ['']
    wet.locator('.sc-surface').tap()
    assert abs(float(values(wet)[0]) - 100) < 0.5
    wet.locator('.sc-surface').press('Home')
    assert values(wet) == ['80.0']
    wet.locator('.sc-precision summary').click()
    wet.locator('input').fill('105.3')
    expect(wet.locator('.sc-surface')).to_have_attribute('aria-valuetext', '105.3 kPa')
    expect(wet.locator('.sc-wet-gas strong')).to_have_text(['95 kPa', '2.0 kPa'])


def moles(page):
    group = page.locator('#count-group')
    group.locator('.sc-formula button').tap()
    assert values(group) == ['1']
    group.get_by_role('button', name='Clear').click()
    assert values(group) == ['']
    hydrogen = page.locator('#count-symbol')
    hydrogen.locator('.sc-formula button').press('Enter')
    assert values(hydrogen) == ['1']
    hydrogen.locator('input').evaluate('e => e.disabled = true')
    expect(hydrogen.locator('.sc-formula button')).to_be_disabled()

    mass = page.locator('#mass')
    mass.locator('.sc-scope button').first.tap()
    expect(mass.locator('.sc-caption')).to_have_text('O · 16.00 u per atom')
    mass.get_by_role('button', name='Increase O · Atoms').press('Enter')
    mass.get_by_role('slider').press('ArrowUp')
    mass.locator('.sc-formula button').first.tap()
    assert values(mass) == ['', '', '', '', '1', '0.001']
    mass.locator('input').nth(1).fill('2.016')
    expect(mass.get_by_role('slider')).to_have_attribute('aria-valuetext', '2.016 u')
    expect(mass.locator('.sc-scope button').last).to_have_attribute('aria-pressed', 'true')
    mass.get_by_role('button', name='Set to zero').click()
    assert values(mass) == ['0', '2.016', '', '', '1', '0.001']

    chain = page.locator('#chain')
    chain.locator('.sc-samples button').last.tap()
    marks = chain.locator('.sc-formula button:visible')
    marks.last.tap()
    marks.first.tap()
    expect(marks.last).to_have_attribute('aria-pressed', 'true')
    expect(marks.nth(1)).to_have_attribute('aria-pressed', 'false')
    marks.last.tap()
    chain.get_by_role('slider').press('End')
    chain.locator('.sc-samples button').first.tap()
    assert values(chain) == ['', '', '1', '100.00']
    expect(chain.locator('.sc-readout')).to_have_text('—')

    convert = page.locator('#convert')
    sliders = convert.get_by_role('slider')
    sliders.last.press('End')
    convert.locator('.sc-samples button').last.tap()
    sliders.last.press('ArrowRight')
    sliders.first.press('End')
    assert values(convert) == ['', '50.00', '20.00', '0.0001']
    convert.locator('input').last.fill('2.001')
    expect(convert.locator('.sc-note').last).to_contain_text('Outside')
    convert.locator('input').first.fill('32.00')
    expect(sliders.last).to_have_attribute('aria-valuetext', '20.00 g')
    expect(convert.locator('.sc-note').last).to_have_text('')
    convert.locator('input').last.evaluate('e => { e.value = "0.2500"; e.readOnly = true; }')
    page.evaluate('window.imathasAssess.init()')
    convert.locator('.sc-samples button').last.click()
    expect(sliders.last).to_have_attribute('aria-valuetext', '0.2500 mol')
    expect(sliders.last).to_have_attribute('aria-disabled', 'true')
    sliders.last.press('Delete')
    sliders.first.press('Delete')
    assert values(convert) == ['32.00', '', '20.00', '0.2500']


def matter(page):
    samples = page.locator('#specimens')
    cards = samples.locator('.sc-sample-card')
    groups = samples.locator('.sc-atom-options')
    fields = samples.locator('select')
    groups.first.locator('button').last.tap()
    groups.last.locator('button').first.press('Space')
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['-', '1', '0', '-']
    cards.last.tap()
    expect(samples.locator('.sc-evidence')).to_have_text('Film T · No ridges')
    groups.first.locator('button').last.tap()
    groups.last.locator('button').last.tap()
    groups.first.locator('button').last.tap()
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['-', '1', '0', '1']
    fields.nth(2).select_option('1')
    expect(cards.first).to_have_attribute('aria-pressed', 'true')
    expect(cards.first).to_contain_text('Pearl')
    fields.nth(2).evaluate('e => e.disabled = true')
    expect(groups.last.locator('button:enabled')).to_have_count(0)
    expect(groups.first.locator('button:enabled')).to_have_count(2)

    pair = page.locator('#labels')
    sides = pair.locator('.sc-pieces')
    left, right = (side.locator('button') for side in sides.all())
    cards = pair.locator('.sc-sample-card')
    right.last.tap()
    cards.last.tap()
    left.last.tap()
    expect(pair.locator('select').last).to_have_value('-')
    expect(pair.locator('select').first).to_have_value('-')
    cards.first.tap()
    left.first.press('Enter')
    expect(pair.locator('select').last).to_have_value('1')
    left.last.tap()
    expect(pair.locator('select').last).to_have_value('2')
    right.last.tap()
    expect(pair.locator('select').last).to_have_value('-')
    pair.locator('select').first.evaluate("e => e.value = '3'")
    page.evaluate('window.imathasAssess.init()')
    expect(cards.last).to_contain_text('Red')
    expect(cards.last).to_contain_text('matte')

    for name, unit, initial, final, step in [('syringe', 'mL', '34.0', '8.5', '0.01'), ('tank', 'L', '4.6', '11.5', '0.1')]:
        model = page.locator('#' + name)
        trial = model.locator('.sc-trial')
        trial.locator('button').last.tap()
        expect(trial.locator('output')).to_have_text(f'{final} {unit}')
        expect(trial.locator('circle')).to_have_count(0)
        trial.get_by_role('slider').press('Delete')
        expect(trial.locator('output')).to_have_text(f'{initial} {unit}')
        assert values(model) == ['']
        model.locator('.sc-beam .sc-surface').press('ArrowRight')
        assert values(model) == [step]
        trial.get_by_role('slider').press('End')
        assert values(model) == [step]
        model.locator('input').evaluate('e => e.readOnly = true')
        expect(trial.locator('button:enabled')).to_have_count(0)
        expect(model.locator('[aria-disabled=true][role=slider]')).to_have_count(2)

    phases = page.locator('#phases')
    phases.get_by_role('button', name='Set to zero · At noon').tap()
    phases.get_by_role('button', name='Increase At dusk').tap()
    assert values(phases) == ['0', '1']
    expect(phases.locator('.sc-phase-marks span')).to_have_count(1)
    phases.get_by_role('button', name='Clear At dusk').tap()
    assert values(phases) == ['0', '']
    for name, step in [('net-mass', '0.1'), ('space', '1')]:
        model = page.locator('#' + name)
        model.get_by_role('slider').press('ArrowRight')
        assert values(model) == [step]
    density = page.locator('#density')
    density.locator('input').first.fill('0.00139')
    density.get_by_role('slider').first.press('ArrowRight')
    assert values(density) == ['0.00140', '', '']
    density.locator('input').last.fill('111')
    expect(density.locator('.sc-note').last).to_contain_text('Outside')
    shares = page.locator('#mass-fractions')
    shares.get_by_role('slider').nth(1).press('End')
    shares.get_by_role('slider').nth(2).press('ArrowRight')
    assert values(shares) == ['', '0.1', '1.000', '']
    expect(shares.locator('.sc-fill').last).to_have_attribute('width', '284')


def properties(page):
    reports = page.locator('#reports')
    cards = reports.locator('.sc-sample-card')
    types, support = (row.locator('button') for row in reports.locator('.sc-atom-options').all())
    fields = reports.locator('select')
    members = types.first.locator('.sc-sorted-names')
    expect(members).to_have_text('—')
    types.first.tap()
    support.last.press('Space')
    cards.last.tap()
    expect(reports.locator('.sc-evidence')).to_have_text('Band · Springy strip')
    types.first.tap()
    support.first.tap()
    expect(cards.last).to_contain_text('original shape when released.')
    expect(reports.locator('.sc-caption')).to_have_text('2 / 2')
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['0', '0', '1', '0']
    assert members.text_content() == 'Foil\nBand'
    types.last.tap()
    expect(members).to_have_text('Foil')
    types.last.tap()
    expect(reports.locator('.sc-caption')).to_have_text('1 / 2')
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['-', '0', '1', '0']
    fields.first.select_option('0')
    expect(types.first).to_have_attribute('aria-pressed', 'true')
    fields.first.evaluate('e => e.disabled = true')
    expect(types.first).to_be_disabled()
    support.first.tap()
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['0', '0', '1', '-']

    reading = page.locator('#reading')
    field, out = reading.locator('input'), reading.locator('output')
    keypad = reading.locator('.sc-keypad')
    dot = keypad.get_by_role('button', name='Decimal point')
    erase = keypad.get_by_role('button', name='Delete last character')
    assert reading.locator('.sc-record strong').all_text_contents() == ['86.0 g', '25.0 mL']
    expect(erase).to_be_disabled()
    keypad.get_by_text('3', exact=True).tap()
    dot.press('Space')
    expect(field).to_have_value('3.')
    expect(dot).to_be_disabled()
    for digit in '400':
        keypad.get_by_text(digit, exact=True).tap()
    expect(field).to_have_value('3.400')
    erase.tap()
    expect(out).to_have_text('3.40')
    field.fill('2.00')
    expect(out).to_have_text('2.00')
    field.fill('2.1e')
    expect(out).to_have_text('2.1e')
    expect(keypad.locator('button:enabled')).to_have_count(1)
    erase.press('Enter')
    expect(field).to_have_value('2.1')
    reading.locator('.sc-clear').tap()
    expect(field).to_have_value('')
    expect(out).to_have_text('—')
    field.evaluate('e => e.maxLength = 3')
    field.fill('.80')
    expect(keypad.locator('button:enabled')).to_have_count(1)
    field.evaluate('e => e.readOnly = true')
    expect(reading.locator('button:enabled')).to_have_count(0)
    expect(out).to_have_text('.80')

    change = page.locator('#mass-change')
    scale = change.get_by_role('slider')
    scale.press('ArrowLeft')
    assert values(change) == ['-0.01']
    scale.press('Home')
    assert values(change) == ['-8.00']
    scale.press('End')
    assert values(change) == ['8.00']
    change.get_by_role('button', name='Set to zero').tap()
    assert values(change) == ['0.00']
    change.locator('.sc-clear').tap()
    assert values(change) == ['']

    balances = page.locator('#balances')
    left, right = balances.locator('.sc-beam').all()
    left.locator('.sc-steps button').last.tap()
    assert values(balances) == ['', '']
    left.get_by_role('button', name='Increase').tap()
    right.get_by_role('button', name='Increase').tap()
    assert values(balances) == ['10.00', '0.01']
    left.get_by_role('slider').press('ArrowLeft')
    right.locator('.sc-steps button').nth(1).press('Space')
    assert values(balances) == ['9.99', '0.01']
    right.get_by_role('button', name='Increase').tap()
    assert values(balances) == ['9.99', '0.11']
    balances.locator('input').first.evaluate('e => e.disabled = true')
    expect(left.locator('button:enabled')).to_have_count(0)
    right.locator('.sc-clear').tap()
    assert values(balances) == ['9.99', '']


def heat(page):
    expect(page.locator('#heat-invalid .sc-model')).to_have_count(0)
    expect(page.locator('#heat-invalid input:visible')).to_have_count(7)
    compare = page.locator('#heat-compare')
    rows = compare.locator('.sc-compare-row')
    fields = compare.locator('select')
    expect(compare.locator('.sc-material span')).to_have_text(['7.0 °C', '7.0 °C'])
    rows.first.get_by_text('Ring').tap()
    rows.last.get_by_text('Tie').press('Space')
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['1', '2']
    rows.first.get_by_text('Ring').tap()
    assert fields.evaluate_all('els => els.map(e => e.value)') == ['1', '-']
    fields.last.select_option('0')
    expect(rows.first.get_by_text('Stud')).to_have_attribute('aria-pressed', 'true')

    flow = page.locator('#heat-flow')
    expect(flow.locator('input:checked')).to_have_count(0)
    expect(flow.locator('.sc-direction')).to_have_text('·')
    for i, (direction, value) in enumerate([('→', '2'), ('←', '0'), ('∅', '1')]):
        flow.locator('.sc-flow button').nth(i).tap()
        expect(flow.locator('input:checked')).to_have_value(value)
        expect(flow.locator('.sc-direction')).to_have_text(direction)
    flow.locator('input').first.check()
    expect(flow.locator('.sc-direction')).to_have_text('←')
    flow.locator('input').evaluate_all('els => els.forEach(e => e.disabled = true)')
    expect(flow.locator('button:enabled')).to_have_count(0)

    box = page.locator('#heat-scale')
    tabs = box.locator('.sc-reading')
    slider = box.get_by_role('slider')
    slider.press('ArrowLeft')
    assert values(box) == ['-0.01', '', '']
    box.locator('input').first.fill('2.0050')
    box.get_by_role('button', name='Change sign').tap()
    assert values(box) == ['-2.0050', '', '']
    box.locator('input').first.fill('(-3)/2')
    box.get_by_role('button', name='Change sign').tap()
    assert values(box) == ['(3)/2', '', '']
    expect(slider).to_have_attribute('aria-valuenow', '1.5')
    box.locator('.sc-steps button').nth(1).tap()
    box.get_by_role('button', name='Set to zero').tap()
    tabs.nth(1).tap()
    box.get_by_role('button', name='Increase').tap()
    tabs.first.tap()
    box.get_by_role('button', name='Decrease').tap()
    assert values(box) == ['-0.10', '1', '']
    tabs.last.tap()
    expect(box.get_by_role('button', name='Change sign')).to_have_count(0)
    slider.press('ArrowLeft')
    assert values(box) == ['-0.10', '1', '0.0']
    slider.press('Delete')
    box.locator('input').first.evaluate("el => el.value = '-3.70'")
    page.evaluate('window.imathasAssess.init()')
    expect(tabs.first).to_contain_text('−3.70 kJ')
    box.locator('input').first.evaluate('e => e.readOnly = true')
    tabs.first.tap()
    expect(slider).to_have_attribute('aria-disabled', 'true')
    expect(box.locator('.sc-fine button:enabled')).to_have_count(0)

    plot = page.locator('#heat-plot')
    tabs = plot.locator('.sc-reading')
    slider = plot.get_by_role('slider')
    line = plot.locator('.sc-heating-line')
    expect(line).to_have_attribute('d', '')
    for tab in tabs.all()[:3]:
        tab.tap()
        plot.get_by_role('button', name='Set to zero').tap()
    assert values(plot) == ['0', '0', '0', '']
    assert line.get_attribute('d').count('L') == 2
    tabs.nth(1).press('Space')
    slider.press('Delete')
    assert values(plot) == ['0', '', '0', '']
    assert 'L' not in line.get_attribute('d')
    slider.scroll_into_view_if_needed()
    rect = slider.bounding_box()
    x, y = rect['x'] + rect['width'] / 2, rect['y'] + rect['height'] / 2
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(x + 30, y)
    page.keyboard.press('Escape')
    page.mouse.up()
    assert values(plot) == ['0', '', '0', '']
    page.touchscreen.tap(x, y)
    assert values(plot) == ['0', '0', '0', '']
    expect(plot.locator('circle.sc-selected-time')).to_have_count(1)
    expect(plot.locator('.sc-heating-line')).to_have_count(1)
    # Direct placement and typing still operate on their original time slots.
    guide = plot.locator('.stem-point-guide').last
    guide.scroll_into_view_if_needed()
    rect = guide.bounding_box()
    page.touchscreen.tap(rect['x'], rect['y'] + rect['height'] / 4)
    assert values(plot) == ['0', '0', '0', '8']
    expect(tabs.last).to_have_attribute('aria-pressed', 'true')
    plot.locator('input').first.fill('-4')
    expect(tabs.first).to_have_attribute('aria-pressed', 'true')
    assert line.get_attribute('d').count('L') == 3
    point = plot.locator('circle.sc-selected-time')
    height = point.get_attribute('cy')
    plot.locator('input').first.fill('(-8)/2')
    expect(point).to_be_visible()
    expect(point).to_have_attribute('cy', height)
    plot.get_by_role('button', name='Change sign').tap()
    assert values(plot)[0] == '(8)/2'
    assert float(point.get_attribute('cy')) < float(height)
    assert line.get_attribute('d').count('L') == 3

    interval = page.locator('#heat-interval')
    interval.get_by_role('slider').press('End')
    expect(interval.locator('.sc-note')).to_contain_text('outside the plot')
    expect(interval.locator('.sc-heating-guide')).to_have_attribute('d', '')
    assert values(interval) == ['60', '', '']
    interval.get_by_role('slider').press('Delete')
    expect(interval.locator('.sc-note')).to_have_text('')
    interval.locator('.sc-reading').last.tap()
    interval.get_by_role('slider').press('End')
    assert values(interval) == ['', '', '13']
    points = interval.locator('.stem-scatter circle')
    x = points.last.get_attribute('cx')
    assert interval.locator('.sc-heating-guide').get_attribute('d').startswith('M' + x + ' ')
    rates = page.locator('#heat-rates')
    rates.locator('input').nth(2).fill('3')
    a = rates.locator('.sc-heating-guide').get_attribute('d')
    rates.locator('input').last.fill('5')
    b = rates.locator('.sc-heating-guide').get_attribute('d')
    assert a and b and a != b and values(rates) == ['', '', '3', '5']
    rates.locator('.sc-clear').tap()
    expect(rates.locator('.sc-heating-guide')).to_have_attribute('d', '')


def formulas(page):
    compare = page.locator('#compare-formulas')
    compare.locator('.sc-samples button').nth(1).press('Enter')
    compare.get_by_role('button', name='Increase H').tap()
    expect(compare.locator('.sc-constructed')).to_have_text('B□H')
    compare.locator('input').nth(2).fill('12')
    expect(compare.locator('.sc-constructed')).to_have_text('B × 12 · H × □')
    expect(compare.locator('.sc-inventory span')).to_have_count(12)
    assert values(compare) == ['', '', '12', '', '1', '']
    compare.locator('input').nth(2).fill('201')
    expect(compare.locator('.sc-inventory span')).to_have_count(0)
    expect(compare.locator('.sc-note')).to_contain_text('Outside')
    assert values(compare)[2] == '201'
    compare.get_by_role('button', name='Clear B').tap()
    compare.get_by_role('button', name='Decrease B').tap()
    assert values(compare)[2] == '0'
    units = page.locator('#units')
    units.locator('.sc-samples button').last.tap()
    units.get_by_role('button', name='Increase P').press('Space')
    assert values(units) == ['', '', '', '1']
    binary = page.locator('#binary')
    binary.locator('.sc-samples button').last.tap()
    binary.get_by_role('button', name='Increase B').tap()
    expect(binary.locator('.sc-constructed')).to_have_text('BS□')
    assert values(binary) == ['', '', '1', '']
    inventory = page.locator('#inventory')
    inventory.locator('input').last.fill('6')
    expect(inventory.locator('.sc-constructed')).to_have_text('Pt × □ · Cl × 6')

    ion = page.locator('#ion-symbol')
    ion.get_by_role('slider').press('ArrowLeft')
    expect(ion.locator('.sc-ion-symbol')).to_have_text('□⁻')
    ion.get_by_role('button', name='Zr', exact=True).press('Space')
    expect(ion.locator('.sc-ion-symbol')).to_have_text('Zr⁻')
    assert ion.locator('input:checked').input_value() == '1'
    ion.locator('input.text').fill('0')
    expect(ion.locator('.sc-ion-symbol')).to_have_text('Zr⁰')
    ion.get_by_role('slider').press('Delete')
    expect(ion.locator('.sc-ion-symbol')).to_have_text('Zr□')
    whole = page.locator('#whole')
    whole.locator('input').last.fill('2')
    expect(whole.locator('.sc-anion span')).to_have_text(['AsO₄³⁻', 'AsO₄³⁻'])
    expect(whole.locator('.sc-built')).to_have_count(0)

    bins = page.locator('#bins')
    groups = bins.locator('.sc-sort-bins button')
    groups.first.tap()
    bins.locator('.sc-samples button').last.tap()
    groups.first.tap()
    expect(groups.first.locator('span')).to_have_text('XeF₄ · SrI₂')
    groups.last.tap()
    expect(groups.first.locator('span')).to_have_text('XeF₄')
    expect(groups.last.locator('span')).to_have_text('SrI₂')
    groups.last.tap()
    assert bins.locator('select').last.input_value() == '-'
    reduce = page.locator('#reduce')
    reduce.locator('.sc-atom-options button').first.press('Enter')
    expect(reduce.locator('.sc-compare-formulas strong')).to_have_text(['B₂H₆', 'P₂S₅'])
    diagrams = page.locator('#diagrams')
    drawings = diagrams.locator('.sc-pictogram')
    assert [e.locator('circle').count() for e in drawings.all()] == [2, 2, 1]
    expect(drawings.first.locator('line')).to_have_count(1)
    expect(drawings.nth(1).locator('line')).to_have_count(0)
    diagrams.locator('.sc-model-options button').last.tap()
    diagrams.get_by_role('button', name='Increase Atoms').tap()
    assert diagrams.locator('select').evaluate_all('els => els.map(e => e.value)') == ['-', '-', '2']
    assert values(diagrams) == ['1', '', '']
    diagrams.locator('select').first.select_option('1')
    expect(diagrams.locator('.sc-samples button').nth(1)).to_have_attribute('aria-pressed', 'true')

    prefix = page.locator('#prefix')
    tabs = prefix.locator('.sc-samples button')
    pieces = prefix.locator('.sc-pieces')
    pieces.last.locator('button').first.tap()
    expect(prefix.locator('input:checked')).to_have_count(0)
    tabs.last.tap()
    pieces.first.locator('button').last.tap()
    pieces.last.locator('button').first.tap()
    expect(tabs.last).to_have_attribute('aria-label', 'B₂S₃ · answered')
    expect(tabs.first).to_have_attribute('aria-label', 'XeF₄')
    expect(prefix.locator('.sc-constructed')).to_have_text('diboron trisulfide')
    tabs.first.tap()
    expect(prefix.locator('.sc-constructed')).to_have_text('□ difluoride')
    pieces.first.locator('button').first.press('Enter')
    expect(prefix.locator('input:checked')).to_have_count(2)
    for selector, join in [('#hydrate', ' '), ('#water', '·'), ('#aqueous-acid', '')]:
        row = page.locator(selector)
        halves = row.locator('.sc-pieces')
        for a in halves.first.locator('button').all():
            for b in halves.last.locator('button').all():
                a.tap()
                b.tap()
                result = a.inner_text() + join + b.inner_text()
                expect(row.locator('.sc-constructed')).to_have_text(result)
                assert row.locator('input:checked').evaluate('e => e.labels[0].textContent') == result
        row.locator('input').evaluate_all('els => els.forEach((e, i) => { e.checked = i === 0; e.disabled = true; })')
        page.evaluate('window.imathasAssess.init()')
        expect(row.locator('.sc-constructed')).to_have_text(row.locator('label').first.inner_text())
        expect(row.locator('.sc-pieces button:enabled')).to_have_count(0)


def atoms(page):
    counting = page.locator('#counting')
    scale = counting.get_by_role('slider')
    scale.press('PageUp')
    expect(counting.locator('.sc-counted')).to_have_count(10)
    counting.locator('.sc-tally').last.tap()
    scale.press('End')
    expect(counting.locator('.sc-counted')).to_have_count(200)
    counting.locator('.sc-samples button').last.press('Enter')
    expect(scale).to_have_attribute('aria-valuetext', 'Unset')
    scale.press('Home')
    assert values(counting) == ['10', '200', '', '0']
    counting.locator('input').nth(2).fill('117')
    expect(counting.locator('.sc-counted')).to_have_count(117)
    counting.locator('input').nth(2).evaluate('el => el.readOnly = true')
    expect(scale).to_have_attribute('aria-disabled', 'true')
    scale.press('Delete')
    counting.locator('.sc-tally').last.tap()
    scale.press('ArrowUp')
    assert values(counting) == ['10', '200', '117', '1']
    difference = page.locator('#difference')
    difference.get_by_role('slider').press('End')
    expect(difference.locator('.sc-counted')).to_have_count(20)
    difference.locator('.sc-clear').tap()
    assert values(difference) == ['']

    isotope = page.locator('#isotope')
    expect(isotope.locator('.sc-symbol')).to_have_text('Sc')
    isotope.locator('.sc-charge').tap()
    isotope.get_by_role('slider').press('ArrowLeft')
    expect(isotope.locator('.sc-charge')).to_have_text('−')
    isotope.locator('input').last.fill('3')
    expect(isotope.locator('.sc-charge')).to_have_text('3+')
    isotope.locator('.sc-atomic').press('Enter')
    isotope.get_by_role('slider').press('PageUp')
    assert values(isotope) == ['', '10', '3']

    unknown = page.locator('#unknown')
    options = unknown.locator('.sc-atom-options button')
    expect(unknown.locator('.sc-symbol')).to_have_text('□')
    options.last.press('Enter')
    expect(unknown.locator('select').last).to_have_value('1')
    expect(unknown.locator('select').first).to_have_value('-')
    expect(unknown.locator('.sc-symbol')).to_have_text('Sc')
    assert values(unknown) == [''] * 6
    unknown.locator('select').last.evaluate('e => e.disabled = true')
    expect(options.last).to_be_disabled()
    unknown.get_by_role('slider').press('Home')
    assert values(unknown) == ['0'] + [''] * 5
    unknown.locator('.sc-samples button').last.tap()
    options.first.tap()
    expect(unknown.locator('select').first).to_have_value('0')
    options.first.tap()
    expect(unknown.locator('select').first).to_have_value('-')
    partial = page.locator('#subscript')
    partial.locator('select').first.select_option('1')
    expect(partial.locator('.sc-symbol')).to_have_text('Y')
    expect(partial.locator('.sc-atomic')).to_have_text('39')
    expect(partial.locator('button.sc-atomic')).to_have_count(0)
    partial.locator('.sc-atom-options button').last.tap()
    expect(partial.locator('.sc-atomic')).to_have_text('□')

    mean = page.locator('#mean')
    expect(mean.locator('.sc-isotope-tick')).to_have_count(2)
    assert mean.locator('.sc-share span').evaluate_all('els => els.map(e => e.style.width)') == ['25%', '75%']
    mean.get_by_role('slider').press('Home')
    mean.get_by_role('slider').press('ArrowRight')
    assert values(mean) == ['60.01']
    samples = page.locator('#samples-mean')
    samples.get_by_role('slider').last.press('End')
    assert values(samples) == ['', '65.00']
    shares = page.locator('#shares')
    expect(shares.locator('.sc-given-mean')).to_contain_text('63.42')
    expect(shares.locator('.sc-share')).to_have_count(0)
    shares.locator('.sc-atom-scale [role=slider]').first.press('PageUp')
    assert values(shares) == ['0.10', '']
    shares.locator('.sc-atom-scale [aria-label^="Set to zero"]').last.tap()
    assert values(shares) == ['0.10', '0.00']
    shares.locator('.sc-atom-scale .sc-clear').first.tap()
    assert values(shares) == ['', '0.00']

    place = page.locator('#place')
    pick = place.locator('.sc-group-grid button').last
    pick.tap()
    assert values(place) == ['18', '']
    pick.press('Enter')
    assert values(place) == ['', '']
    place.locator('input').last.fill('7')
    expect(place.locator('.sc-group-grid button').nth(6)).to_have_attribute('aria-pressed', 'true')
    groups = page.locator('#groups')
    expect(groups.locator('.sc-element strong')).to_have_text(['In', 'Xe'])
    groups.locator('.sc-element').first.press('Enter')
    groups.locator('.sc-atom-options button').last.tap()
    expect(groups.locator('select').first).to_have_value('1')
    expect(groups.locator('select').last).to_have_value('-')
    expect(groups.locator('.sc-category')).to_have_text(['Block one', '—'])
    groups.locator('select').last.select_option('0')
    expect(groups.locator('.sc-atom-options button').first).to_have_attribute('aria-pressed', 'true')
    locate = page.locator('#locate')
    locate.locator('select').last.select_option('1')
    cell = locate.get_by_role('button', name='Kr · Period 4 · Group 18')
    cell.press('Enter')
    expect(locate.locator('button.sc-guide')).to_have_text(['Ga', 'Kr', 'Xe'])
    expect(locate.locator('th.sc-guide')).to_have_text(['18', '4'])
    cell.tap()
    expect(locate.locator('.sc-guide')).to_have_count(0)
    expect(locate.locator('select').first).to_have_value('-')
    expect(locate.locator('select').last).to_have_value('1')


def bonding(page):
    ratio = page.locator('#ionratio')
    trays = ratio.locator('.sc-charge-row')
    trays.last.get_by_role('button', name='Increase').tap()
    expect(ratio.locator('.sc-built')).to_have_text('Cs□Se')
    expect(ratio.locator('.sc-ions span')).to_have_text(['Se'])
    ratio.get_by_role('slider').last.press('ArrowLeft')
    ratio.get_by_role('slider').last.press('ArrowLeft')
    expect(ratio.locator('.sc-ions span')).to_have_text(['Se²⁻'])
    ratio.locator('input').nth(3).fill('2')
    expect(ratio.locator('.sc-built')).to_have_text('Cs₂Se')
    assert values(ratio) == ['', '-2', '', '2', '1']
    # A charge sum would grade the formula, so the model never mentions one.
    assert not any(word in ratio.locator('.sc-model').inner_text() for word in ('neutral', 'total', 'Total'))
    ratio.locator('input').nth(3).fill('13')
    expect(trays.first.locator('.sc-note')).to_contain_text('Outside')
    ratio.locator('input').nth(1).evaluate('e => e.disabled = true')
    expect(ratio.get_by_role('slider').last).to_have_attribute('aria-disabled', 'true')
    expect(trays.last.get_by_role('button', name='Increase')).to_be_enabled()

    formulas = page.locator('#formulas')
    formulas.locator('.sc-samples button').last.tap()
    for _ in range(3):
        formulas.locator('.sc-charge-row').last.get_by_role('button', name='Increase').tap()
    formulas.locator('.sc-samples button').first.tap()
    expect(formulas.locator('.sc-built')).to_have_text('Cs□Se□')
    assert values(formulas) == ['', '', '', '3']

    outer = page.locator('#outer')
    outer.locator('.sc-samples button').last.tap()
    outer.get_by_role('button', name='Set to zero · Te · Outer electrons').tap()
    outer.get_by_role('slider').press('ArrowRight')
    assert values(outer) == ['', '', '0', '1']
    outer.locator('input').first.fill('4')
    expect(outer.locator('.sc-electrons span')).to_have_count(4)
    expect(outer.locator('.sc-samples button').first).to_have_attribute('aria-pressed', 'true')

    moves = page.locator('#moves')
    moves.get_by_role('button', name='Remove an electron from Rb').tap()
    expect(moves.locator('output').first).to_contain_text('1 e⁻ removed')
    assert values(moves) == ['', '']
    moves.get_by_role('slider').first.press('ArrowRight')
    assert values(moves) == ['1', '']

    shared = page.locator('#shared')
    shared.locator('.sc-counter').first.get_by_role('button', name='Increase').tap()
    expect(shared.locator('.sc-pair-line')).to_have_count(1)
    expect(shared.locator('.sc-bond-art .sc-warm')).to_have_count(0)
    shared.locator('.sc-bond-tile').last.tap()
    shared.locator('.sc-counter').last.get_by_role('button', name='Increase').tap()
    expect(shared.locator('.sc-bond-art .sc-warm')).to_have_count(1)
    assert values(shared) == ['1', '', '', '1']
    sketch = page.locator('#sketch')
    sketch.get_by_role('button', name='Set to zero').tap()
    assert values(sketch) == ['0']
    sketch.locator('input').fill('17')
    expect(sketch.locator('.sc-note')).to_contain_text('Outside')

    gaps = page.locator('#gaps')
    line = gaps.get_by_role('slider')
    line.press('ArrowRight')
    gaps.locator('.sc-samples button').nth(1).tap()
    gaps.get_by_role('button', name='Set to zero').tap()
    assert values(gaps) == ['0.1', '', '0.0', '', '', '']
    for index, rank in ((1, '2'), (3, '1'), (5, '1')):
        gaps.locator('input').nth(index).fill(rank)
    expect(gaps.locator('.sc-order li')).to_have_text(['1Te–TeB–As', '2Ge–Te'])
    gaps.locator('input').nth(5).fill('3')
    expect(gaps.locator('.sc-order li')).to_have_text(['1Te–Te', '2Ge–Te', '3B–As'])
    view = page.locator('#gapview')
    expect(view.locator('.sc-gap')).to_have_attribute('aria-label', 'Ge–Te · Ge 1.8 · Te 2.1')
    view.locator('.sc-samples button').last.tap()
    expect(view.locator('.sc-gap')).to_have_attribute('aria-label', 'B–Te · B 2.0 · Te 2.1')
    assert values(view) == ['']


def classification(page):
    chosen = "els => els.filter(e => e.checked).map(e => e.labels[0].textContent)"
    swap = page.locator('#swap')
    picks = swap.locator('.sc-ion-pick')
    picks.nth(0).tap()
    expect(swap.locator('.sc-built')).to_have_text('Now pick an ion with the opposite charge.')
    picks.nth(1).tap()
    expect(swap.locator('.sc-built')).to_have_text('NH₄CrO₄')
    swap.get_by_role('button', name='Increase NH₄⁺').press('Enter')
    expect(swap.locator('.sc-built')).to_have_text('(NH₄)₂CrO₄')
    expect(swap.locator('.sc-charges.sc-cation span')).to_have_count(2)
    picks.nth(2).tap()
    expect(swap.locator('.sc-built')).to_have_text('BaCrO₄')
    picks.nth(0).tap()
    expect(swap.locator('.sc-built')).to_have_text('(NH₄)₂CrO₄')
    # The sketch never touches the submitted choice or comments on it.
    assert swap.locator('input[name]').evaluate_all(chosen) == []
    expect(swap.locator('.sc-note')).to_contain_text('not submitted')

    salts = page.locator('#salts')
    boxes = salts.locator('input[name]')
    for pair, expected in [((2, 1), ['Al₂(CrO₄)₃']), ((3, 0), ['Al₂(CrO₄)₃', 'NH₄F']), ((1, 2), ['NH₄F'])]:
        for index in pair:
            salts.locator('.sc-ion-pick').nth(index).tap()
        assert boxes.evaluate_all(chosen) == expected
    boxes.evaluate_all('els => els.forEach(e => { e.disabled = true; })')
    expect(salts.locator('.sc-ion-pick').first).to_be_disabled()

    proton = page.locator('#proton')
    options = proton.locator('input[name]')
    proton.get_by_role('button', name='Both ways').tap()
    expect(proton.locator('.sc-caption')).to_have_text('Choose both')
    assert options.evaluate_all(chosen) == []
    proton.get_by_role('button', name='Take H⁺ from HClO₂').press('Enter')
    assert options.evaluate_all(chosen) == ['HClO₂(aq) + H₂O(l) ⇌ ClO₂⁻(aq) + H₃O⁺(aq)']
    proton.get_by_role('button', name='Take H⁺ from H₂O').tap()
    assert options.evaluate_all(chosen) == ['HClO₂(aq) + H₂O(l) ⇌ HClO₂(aq) + OH⁻(aq)']
    options.nth(2).check()
    expect(proton.get_by_role('button', name='One way')).to_have_attribute('aria-pressed', 'true')
    expect(proton.get_by_role('button', name='Take H⁺ from HClO₂')).to_have_attribute('aria-pressed', 'true')
    options.evaluate_all('els => els.forEach(e => { e.disabled = true; })')
    expect(proton.get_by_role('button', name='Both ways')).to_be_disabled()

    open_product = page.locator('#chosen')
    for index, count in enumerate(('2', '3', '1')):
        open_product.locator('input.text').nth(index).fill(count)
    expect(open_product.locator('.sc-note')).to_have_text('Choose the product below to compare atoms.')
    open_product.get_by_label('BiS').check()
    expect(open_product.locator('.sc-note')).to_have_text('The two sides still differ.')
    open_product.get_by_label('Bi₂S₃').check()
    expect(open_product.locator('.sc-term').last).to_contain_text('Bi₂S₃')
    expect(open_product.locator('.sc-note')).to_contain_text('Both sides agree')
    assert open_product.locator('input.text').evaluate_all('els => els.map(e => e.value)') == ['2', '3', '1']

    states = page.locator('#states')
    line = states.get_by_role('slider')
    states.get_by_role('button', name='Decrease').tap()
    assert values(states) == ['-1', '']
    expect(states.locator('.sc-state-value')).to_have_text(['−1', '−1'])
    states.get_by_role('button', name='Set to zero').tap()
    assert values(states) == ['0', '']
    line.press('End')
    states.locator('.sc-samples button').last.tap()
    expect(line).to_have_attribute('aria-valuetext', 'Unset')
    expect(states.locator('.sc-state-value')).to_have_text('□')
    states.locator('input').last.fill('12')
    expect(states.locator('.sc-note')).to_contain_text('Outside')
    states.locator('input').last.fill('6')
    assert values(states) == ['8', '6']
    line.press('Delete')
    assert values(states) == ['8', '']

    change = page.locator('#change')
    expect(change.locator('.sc-state').last.locator('.sc-state-atom')).to_have_count(3)
    change.get_by_role('slider').last.press('ArrowDown')
    change.locator('.sc-samples button').last.tap()
    change.get_by_role('slider').first.press('ArrowUp')
    assert values(change) == ['', '-1', '1', '']
    change.locator('input').nth(3).evaluate('e => e.disabled = true')
    expect(change.get_by_role('slider').last).to_have_attribute('aria-disabled', 'true')

    electrons = page.locator('#electrons')
    electrons.get_by_role('button', name='Increase Gained').tap()
    electrons.locator('input').last.fill('12')
    expect(electrons.locator('.sc-electrons').last.locator('span')).to_have_count(12)
    electrons.get_by_role('button', name='Set to zero · Lost').tap()
    assert values(electrons) == ['0', '12']

    matching = page.locator('#matching')
    matching.locator('.sc-tools button', has_text='B').first.tap()
    matching.get_by_role('button', name='Hg', exact=True).tap()
    expect(matching.locator('mark')).to_have_text(['Hg', 'Hg'])
    expect(matching.locator('select')).to_have_value('-')


def reactions(page):
    ratio = page.locator('#ratio')
    ratio.get_by_role('button', name='Increase mol B').tap()
    ratio.get_by_role('button', name='Increase mol A').press('Enter')
    ratio.locator('input').first.fill('3')
    expect(ratio.locator('.sc-readout')).to_have_text(['3', '1'])
    ratio.get_by_role('button', name='Clear mol A').tap()
    assert values(ratio) == ['3', '']

    compare = page.locator('#compare')
    compare.locator('input').first.fill('0.12500')
    compare.get_by_role('slider').last.press('End')
    compare.get_by_role('slider').first.press('ArrowDown')
    assert values(compare) == ['0.12499', '0.25000']
    compare.locator('input').last.fill('0.30')
    expect(compare.locator('.sc-note').last).to_contain_text('Outside')
    compare.get_by_role('slider').last.press('Delete')
    expect(compare.locator('.sc-note').last).to_have_text('')

    yields = page.locator('#recovery')
    markers = yields.locator('.sc-surface')
    markers.first.press('End')
    markers.first.press('ArrowLeft')
    markers.last.press('End')
    assert values(yields) == ['124.9', '125']
    yields.locator('input.text').first.evaluate('e => {e.value = "99.0"; e.readOnly = true}')
    page.evaluate('window.imathasAssess.init()')
    expect(markers.first).to_have_attribute('aria-valuetext', '99.0 %')
    markers.first.press('Delete')
    markers.last.press('ArrowDown')
    assert values(yields) == ['99.0', '124']

    pairs = page.locator('#pairs')
    trays = pairs.locator('.sc-tray')
    trays.first.tap()
    trays.first.tap()
    assert values(pairs) == ['', '']
    pairs.get_by_role('button', name='Set to zero · Molecules left').tap()
    pairs.locator('input[type=radio]').first.check()
    for n in range(1, 4):
        trays.last.tap()
        trays.first.press('Enter')
        assert values(pairs) == [str(n), '0']
        expect(pairs.locator('.sc-couple')).to_have_count(n)
    expect(pairs.locator('.sc-couple .sc-used')).to_have_count(1)
    pairs.get_by_role('button', name='Decrease AB').tap()
    assert values(pairs) == ['2', '0']
    pairs.get_by_role('button', name='Clear AB').tap()
    assert values(pairs) == ['', '0']
    expect(pairs.locator('input[type=radio]').first).to_be_checked()
    trays.first.tap()
    pairs.locator('input.text').first.evaluate('e => e.disabled = true')
    expect(trays.last).to_be_disabled()
    expect(trays.first).to_have_attribute('aria-pressed', 'false')

    roles = page.locator('#roles')
    pick = roles.get_by_role('button', name='A · Limiting')
    pick.tap()
    expect(page.locator('#role-a')).to_have_value('1')
    expect(page.locator('#role-b')).to_have_value('-')
    # Chrome resets the pressed look shortly after a tap. A Space key inside
    # those few milliseconds is dropped, which no person could type.
    page.wait_for_timeout(300)
    pick.press('Space')
    expect(page.locator('#role-a')).to_have_value('-')
    page.locator('#role-b').evaluate('s => {s.value = "0"; s.disabled = true}')
    page.evaluate('window.imathasAssess.init()')
    restored = roles.get_by_role('button', name='B · Excess')
    expect(restored).to_have_attribute('aria-pressed', 'true')
    expect(restored).to_be_disabled()


def aqueous(page):
    cooling = page.locator('#cooling')
    scale = cooling.get_by_role('slider')
    expect(scale).to_have_attribute('aria-valuetext', 'Unset')
    cooling.locator('.sc-stage').last.press('Enter')
    scale.press('Home')
    assert values(cooling) == ['', '', '0']
    scale.press('ArrowRight')
    expect(cooling.locator('.sc-warm')).to_have_count(1)
    cooling.locator('input').first.fill('13')
    expect(scale).to_have_attribute('aria-valuetext', '13 g')
    scale.press('Delete')
    assert values(cooling) == ['', '', '1']
    split = page.locator('#split')
    split.locator('input').last.fill('7')
    expect(split.locator('.sc-stage').last).to_have_attribute('aria-pressed', 'true')
    assert values(split) == ['', '7']

    mix = page.locator('#mix')
    scale = mix.locator('.sc-surface')
    expect(mix.locator('.sc-precision')).to_have_count(1)
    scale.press('End')
    mix.locator('.sc-stage').last.tap()
    scale.press('ArrowUp')
    assert values(mix) == ['0.2500', '0.0001']
    expect(mix.locator('input:checked')).to_have_count(0)
    scale.press('End')
    assert values(mix) == ['0.2500', '1.0000']
    mix.locator('input.text').last.fill('1/3')
    expect(scale).to_have_attribute('aria-valuetext', '1/3 L')
    assert abs(float(scale.get_attribute('aria-valuenow')) - 1/3) < 1e-6
    assert values(mix) == ['0.2500', '1/3']
    mix.locator('input.text').last.fill('1.50')
    expect(mix.locator('.sc-note')).to_contain_text('Outside')
    assert values(mix) == ['0.2500', '1.50']

    reagent = page.locator('#reagent')
    reagent.locator('.sc-fine button').nth(1).tap()
    assert values(reagent) == ['0.01']
    reagent.locator('.sc-clear').tap()
    assert values(reagent) == ['']

    buret = page.locator('#buret')
    buret.locator('.sc-stage').last.tap()
    expect(buret.locator('svg')).to_contain_text('1.92 mL')
    expect(buret.locator('svg')).to_contain_text('21.50 mL')
    svg = buret.locator('svg')
    svg.scroll_into_view_if_needed()
    box = svg.bounding_box()
    y = box['y'] + box['height'] / 2
    x = box['x'] + box['width'] * .75
    # The fixed readings cannot set an answer. A drag commits once on release.
    page.touchscreen.tap(box['x'] + box['width'] * .2, y)
    assert values(buret) == ['', '']
    buret.evaluate("""el => {
        el.dataset.changes = 0;
        el.addEventListener('change', () => el.dataset.changes++);
    }""")
    page.mouse.move(x, y)
    page.mouse.down()
    page.mouse.move(x, y + 18)
    assert values(buret) == ['', '']
    page.keyboard.press('Escape')
    page.mouse.up()
    expect(buret).to_have_attribute('data-changes', '0')
    # A real moving touch can start scrolling even when a simple tap works.
    # Exercise both cancellation and release while the SVG is being redrawn.
    session = page.context.new_cdp_session(page)
    try:
        for end in ('touchCancel', 'touchEnd'):
            for offset in (0, 15, 30, 45):
                session.send('Input.dispatchTouchEvent', {
                    'type': 'touchMove' if offset else 'touchStart',
                    'touchPoints': [{'x': x, 'y': y - offset}],
                })
            assert values(buret) == ['', '']
            assert float(buret.get_by_role('slider').get_attribute('aria-valuenow')) > 25
            session.send('Input.dispatchTouchEvent', {'type': end, 'touchPoints': []})
            if end == 'touchCancel':
                expect(buret).to_have_attribute('data-changes', '0')
                expect(buret.get_by_role('slider')).to_have_attribute('aria-valuetext', 'Unset')
    finally:
        session.detach()
    expect(buret).to_have_attribute('data-changes', '1')
    assert values(buret)[0] == '' and float(values(buret)[1]) > 0
    buret.locator('input').last.evaluate('e => e.readOnly = true')
    expect(buret.get_by_role('slider')).to_have_attribute('aria-disabled', 'true')
    buret.get_by_role('slider').press('Delete')
    expect(buret).to_have_attribute('data-changes', '1')

    moments = page.locator('#moments')
    tiles = moments.locator('.sc-moment')
    tiles.last.tap()
    expect(moments.locator('input').first).to_be_checked()
    moments.locator('input').last.check()
    expect(tiles.nth(1)).to_have_attribute('aria-pressed', 'true')
    expect(tiles.last).to_have_attribute('aria-pressed', 'false')
    moments.locator('input').first.evaluate('e => e.disabled = true')
    expect(tiles.last).to_be_disabled()


def run(page, path, student):
    layout = 'id="app" class="assess-player"' if student else 'class="questionwrap"'
    css = ('imascore.css', 'myopenstem-theme.css', 'myopenstem-paper.css', 'myopenstem-frame.css',
           'assess2/stemwidgets.css', 'assess2/vue-src/src/player.css')
    styles = ''.join(f'<link rel="stylesheet" href="{(ROOT / f).as_uri()}">' for f in css)
    path.write_text(f"""<!doctype html><meta charset="utf-8">{styles}
        <body class="stem-paper-shell"><form {layout}></form>
        <script>window.imathasAssess = {{init() {{}}}}</script>
        <script src="{(ROOT / 'javascript/stemwidgets.js').as_uri()}"
            data-chem-js="{(ROOT / 'javascript/stemchemistry.js').as_uri()}"
            data-chem-css="{(ROOT / 'assess2/stemchemistry.css').as_uri()}"></script>""", encoding='utf-8')
    page.goto(path.as_uri())
    assert not page.evaluate('Boolean(window.stemChemistry)')
    initial = page.evaluate("""html => {
        const form = document.querySelector('form');
        form.onsubmit = e => { e.preventDefault(); throw Error('Unexpected submit'); };
        form.innerHTML = html;
        const ids = [...form.querySelectorAll('[id]')].map(el => el.id);
        if (new Set(ids).size !== ids.length) throw Error('Duplicate fixture ID');
        return [...new FormData(form)];
    }""", fixture() + heat_fixture())
    expect(page.locator('.sc-model')).to_have_count(97)
    expect(page.locator('#invalid .sc-model')).to_have_count(0)
    expect(page.locator('#invalid input:visible')).to_have_count(63)
    expect(page.locator('#invalid select:visible')).to_have_count(12)
    page.evaluate('window.imathasAssess.init()')
    assert page.evaluate("[...new FormData(document.querySelector('form'))]") == initial
    expect(page.locator('script[src*="stemchemistry"]')).to_have_count(1)
    expect(page.locator('link[href*="stemchemistry"]')).to_have_count(1)
    expect(page.locator('.sc-model [name], .sc-model button:not([type=button])')).to_have_count(0)
    equations(page)
    structures(page)
    gases(page)
    stoichiometry(page)
    moles(page)
    classification(page)
    atoms(page)
    formulas(page)
    matter(page)
    properties(page)
    heat(page)
    bonding(page)
    reactions(page)
    aqueous(page)
    for width in (1280, 320):
        page.set_viewport_size({'width': width, 'height': 960})
        assert page.evaluate('document.documentElement.scrollWidth') <= width
        # Each fraction and density must fit in its own grid cell, including
        # when the two cells stack above the next measurement on a phone.
        columns = page.locator('.sc-matter-row')
        expect(columns).to_have_count(4)
        assert columns.evaluate_all('els => els.every(e => e.scrollHeight <= e.clientHeight + 1)')
        clipped = page.locator('.sc-model button:visible, .sc-pair:visible').evaluate_all("""els =>
            els.filter(e => {
                const b = e.getBoundingClientRect();
                return b.left < 0 || b.right > innerWidth ||
                    (e.tagName === 'BUTTON' && (b.width < 43 || b.height < 43));
            }).map(e => e.className)""")
        assert not clipped, clipped


if __name__ == '__main__':
    with TemporaryDirectory() as tmp, sync_playwright() as p:
        browser = p.chromium.launch(executable_path=shutil.which('google-chrome') or shutil.which('chromium'))
        page = browser.new_page(has_touch=True)
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        page.set_default_timeout(5000)
        for student in (True, False):
            run(page, Path(tmp) / 'examples.html', student)
            assert not errors, errors
        browser.close()
    print('Chemistry inputs, selection, restore, motion, keyboard, touch and fallback passed')
