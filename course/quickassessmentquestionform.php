<?php
$quickToken = $_SESSION['quick_question_token'] ??= bin2hex(random_bytes(24));
$quickPartTypes = [
    'number' => _('Number'),
    'numfunc' => _('Algebraic expression'),
    'chemeqn' => _('Chemical equation'),
    'string' => _('Fill in the blank'),
    'choices' => _('Multiple choice'),
    'multans' => _('Select all that apply'),
    'matching' => _('Matching'),
];
$scienceTemplateRoot = $imasroot . '/img/quickscience/';
$scienceTemplates = [
    'wavelength' => [
        'label' => _('Wave graph — read the wavelength'),
        'type' => 'number',
        'figure' => $scienceTemplateRoot . 'waves.png',
        'fields' => [
            'prompt' => _('Use the graph to find the wavelength. Enter your answer in meters.'),
            'number' => '4',
            'figurealt' => _('Displacement versus distance graph. Consecutive crests are at 1 m and 5 m. Consecutive troughs are at 3 m and 7 m.'),
        ],
    ],
    'heating' => [
        'label' => _('Water heating curve — write the phase-change equation'),
        'type' => 'chemeqn',
        'figure' => $scienceTemplateRoot . 'heating-curve.png',
        'fields' => [
            'prompt' => _('Write the equation for the phase change shown between B and C on the heating curve for water. Include state symbols.'),
            'equation' => 'H2O(s) -> H2O(l)',
            'figurealt' => _('Water heats from −20 °C at A to 0 °C at B, stays at 0 °C to C, heats to 100 °C at D, stays at 100 °C to E, then heats to 120 °C at F.'),
        ],
    ],
    'punnett' => [
        'label' => _('Punnett square — predict a recessive trait'),
        'type' => 'number',
        'figure' => $scienceTemplateRoot . 'punnett-square.png',
        'fields' => [
            'prompt' => _('Tall (T) is dominant and short (t) is recessive in these pea plants. What percentage of offspring in this cross are expected to be short? Enter a number from 0 to 100.'),
            'number' => '25',
            'figurealt' => _('Blank two-by-two Punnett square for Tt crossed with Tt. The columns are labeled T and t, and the rows are labeled T and t.'),
        ],
    ],
];
$scienceTemplates['wavelength-multipart'] = [
    'label' => _('Wave graph — multipart'),
    'type' => 'multipart',
    'figure' => $scienceTemplates['wavelength']['figure'],
    'fields' => [
        'multipartintro' => _('Use the wave graph to answer each part.'),
        'figurealt' => $scienceTemplates['wavelength']['fields']['figurealt'],
    ],
    'parts' => [
        ['type' => 'number', 'prompt' => $scienceTemplates['wavelength']['fields']['prompt'], 'number' => '4'],
        ['type' => 'number', 'prompt' => _('What is the amplitude in centimeters?'), 'number' => '3'],
        ['type' => 'choices', 'prompt' => _('Are the points at 1 m and 5 m in phase or out of phase?'),
            'correct' => _('In phase'), 'wrong1' => _('Out of phase')],
    ],
];
$scienceTemplates['heating-multipart'] = [
    'label' => _('Water heating curve — multipart'),
    'type' => 'multipart',
    'figure' => $scienceTemplates['heating']['figure'],
    'fields' => [
        'multipartintro' => _('Use the water heating curve to answer each part.'),
        'figurealt' => $scienceTemplates['heating']['fields']['figurealt'],
    ],
    'parts' => [
        ['type' => 'number', 'prompt' => _('What is the temperature in degrees Celsius from B to C?'), 'number' => '0'],
        ['type' => 'chemeqn', 'prompt' => $scienceTemplates['heating']['fields']['prompt'], 'equation' => 'H2O(s) -> H2O(l)'],
        ['type' => 'choices', 'prompt' => _('Which segment shows liquid water warming?'),
            'correct' => 'C–D', 'wrong1' => 'A–B', 'wrong2' => 'D–E'],
    ],
];
$scienceTemplates['punnett-multipart'] = [
    'label' => _('Punnett square — multipart'),
    'type' => 'multipart',
    'figure' => $scienceTemplates['punnett']['figure'],
    'fields' => [
        'multipartintro' => _('Tall (T) is dominant and short (t) is recessive in these pea plants. Use the Punnett square for this cross.'),
        'figurealt' => $scienceTemplates['punnett']['fields']['figurealt'],
    ],
    'parts' => [
        ['type' => 'number', 'prompt' => _('What percentage of offspring are expected to be short? Enter a number from 0 to 100.'), 'number' => '25'],
        ['type' => 'number', 'prompt' => _('What percentage of offspring are expected to be heterozygous? Enter a number from 0 to 100.'), 'number' => '50'],
        ['type' => 'string', 'prompt' => _('The genotype of a plant with two recessive alleles is ___.'), 'blankanswer' => 'tt', 'casesensitive' => '1'],
    ],
];
?>
<?php // out of the way until "Write your own question" is pressed ?>
<details id="quick-question" class="authoring-card quick-question-card" aria-labelledby="quick-question-heading" hidden>
    <summary>
        <h2 id="quick-question-heading"><?php echo _('Write your own question'); ?></h2>
    </summary>
    <form id="quick-question-form" class="quick-question-form nolimit" method="post" enctype="multipart/form-data" action="addquestionssave.php?cid=<?php echo $cid ?>&amp;aid=<?php echo $aid ?>">
        <input type="hidden" name="quicktoken" value="<?php echo $quickToken ?>">
        <div class="quick-start-grid">
            <div class="quick-type-panel">
                <label for="quick-question-type"><?php echo _('Question type'); ?></label>
                <select id="quick-question-type" name="quickquestion[type]">
                    <?php foreach ($quickPartTypes as $key => $label) { ?>
                    <option value="<?php echo $key ?>"><?php echo Sanitize::encodeStringForDisplay($label); ?></option>
                    <?php } ?>
                    <option value="multipart"><?php echo _('Multipart'); ?></option>
                    <option value="trig"><?php echo _('Sine or cosine graph'); ?></option>
                </select>
            </div>
            <fieldset class="quick-science-panel" id="quick-science-templates">
                <legend><?php echo _('Science templates'); ?></legend>
                <div class="quick-science-controls">
                    <label for="quick-science-template"><?php echo _('Template'); ?></label>
                    <select id="quick-science-template">
                        <option value=""><?php echo _('Choose a science template'); ?></option>
                        <?php foreach ($scienceTemplates as $key => $template) { ?>
                        <option value="<?php echo $key ?>"><?php echo Sanitize::encodeStringForDisplay($template['label']); ?></option>
                        <?php } ?>
                    </select>
                    <button type="button" id="quick-science-load" disabled><?php echo _('Load template'); ?></button>
                </div>
                <p class="quick-field-help"><?php echo _('Load a ready-made graph, heating curve, or Punnett square, including its figure and question parts.'); ?></p>
                <script id="quick-science-data" type="application/json"><?php echo json_encode($scienceTemplates, JSON_HEX_TAG); ?></script>
            </fieldset>
        </div>
        <div id="quick-question-fields" class="quick-fields">
            <?php
            $quickFieldPrefix = 'quick-';
            $quickFieldName = 'quickquestion';
            require 'quickassessmentpartfields.php';
            ?>
            <div data-quick-types="trig" hidden>
                <p><label for="quick-trig-wave"><?php echo _('Function'); ?></label>
                    <select id="quick-trig-wave" name="quickquestion[wave]" disabled>
                        <option value="sin"><?php echo _('Sine'); ?></option>
                        <option value="cos"><?php echo _('Cosine'); ?></option>
                    </select></p>
                <p><label for="quick-trig-amplitude"><?php echo _('Amplitude'); ?></label>
                    <input id="quick-trig-amplitude" type="number" name="quickquestion[amplitude]" value="1" min="1" max="5" required disabled></p>
                <p><label for="quick-trig-midline"><?php echo _('Midline'); ?></label>
                    <input id="quick-trig-midline" type="number" name="quickquestion[midline]" value="0" min="-5" max="5" required disabled></p>
                <?php if ($submitby === 'by_question' && $displaymethod !== 'drill') { ?>
                <p><label><input type="checkbox" name="quickquestion[gradebounds]" value="1" checked disabled>
                    <?php echo _('Grade axis bounds'); ?></label></p>
                <p><label><input type="checkbox" name="quickquestion[gradeaxes]" value="1" checked disabled>
                    <?php echo _('Grade axis spacing'); ?></label></p>
                <p><?php echo _('When graded, the axis settings share 30% of the score and the five plotted points are worth 70%.'); ?></p>
                <?php } ?>
            </div>
        </div>
        <fieldset id="quick-multipart-fields" hidden disabled>
            <legend><?php echo _('Multipart question'); ?></legend>
            <p><label for="quick-multipart-intro"><?php echo _('Shared instructions (optional)'); ?></label><br>
                <textarea id="quick-multipart-intro" name="quickquestion[multipartintro]" rows="3" maxlength="2000"></textarea></p>
            <p><?php echo _('Parts are shown together and share the question points equally by default.'); ?></p>
            <p><label class="quick-custom-points"><input id="quick-multipart-custom-points" type="checkbox" name="quickquestion[custompartpoints]" value="1">
                <?php echo _('Set points per part'); ?></label></p>
            <p id="quick-multipart-points-summary" hidden>
                <label for="quick-multipart-points-total"><?php echo _('Question total'); ?></label>
                <output id="quick-multipart-points-total"></output>
                <span class="quick-points-help"><?php echo _('Part points may have up to two decimal places. The total must be a whole number.'); ?></span>
                <span id="quick-multipart-points-warning" class="noticetext" role="alert" hidden><?php echo _('The part points must add up to a whole-number total from 1 to 9998.'); ?></span>
            </p>
            <div id="quick-multipart-parts"></div>
            <p><button id="quick-multipart-add" type="button"><?php echo _('Add part'); ?></button></p>
        </fieldset>
        <template id="quick-multipart-part-template">
            <fieldset class="quick-part-card">
                <legend class="sr-only" data-quick-part-title></legend>
                <div class="quick-part-header">
                    <span class="quick-part-heading" data-quick-part-title-display aria-hidden="true"></span>
                    <button type="button" class="linkbutton quick-part-remove" data-quick-remove-part><?php echo _('Remove part'); ?></button>
                </div>
                <p><label for="quick-part-__part__-type"><?php echo _('Answer type'); ?></label>
                    <select id="quick-part-__part__-type" name="quickquestion[parts][__part__][type]" data-quick-part-type>
                        <?php foreach ($quickPartTypes as $key => $label) { ?>
                        <option value="<?php echo $key ?>"><?php echo Sanitize::encodeStringForDisplay($label); ?></option>
                        <?php } ?>
                    </select></p>
                <p class="quick-part-points-row" data-quick-part-points-row hidden>
                    <label for="quick-part-__part__-points"><?php echo _('Points for this part'); ?></label>
                    <input id="quick-part-__part__-points" type="number" name="quickquestion[parts][__part__][points]"
                        value="1" min="0.01" max="9998" step="0.01" required disabled data-quick-part-points>
                </p>
                <?php
                $quickFieldPrefix = 'quick-part-__part__-';
                $quickFieldName = 'quickquestion[parts][__part__]';
                require 'quickassessmentpartfields.php';
                ?>
            </fieldset>
        </template>
        <details class="quick-figure-details">
            <summary><?php echo _('Attach a PNG figure'); ?></summary>
            <p><label for="quick-figure-file"><?php echo _('Student PNG'); ?></label>
                <input id="quick-figure-file" type="file" name="quickfigure" accept=".png,image/png" aria-describedby="quick-figure-help">
                <button id="quick-figure-remove" type="button" class="linkbutton" hidden><?php echo _('Remove figure'); ?></button><br>
                <span id="quick-figure-help"><?php echo _('Choose the image students should see with the question.'); ?></span></p>
            <p><label for="quick-figure-alt"><?php echo _('Figure description (alt text)'); ?></label>
                <input id="quick-figure-alt" type="text" name="quickquestion[figurealt]" maxlength="254"></p>
            <p><img id="quick-figure-preview" alt="" style="max-width: min(100%, 28rem); max-height: 16rem" hidden></p>
        </details>
        <div class="quick-submit-row">
            <button type="submit" class="primary"><?php echo _('Add to assignment'); ?></button>
            <p id="quick-question-status" role="status" aria-live="polite"></p>
        </div>
    </form>
</details>
