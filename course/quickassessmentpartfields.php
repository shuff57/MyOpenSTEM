<div data-quick-types="number numfunc chemeqn string choices multans matching">
    <label for="<?php echo $quickFieldPrefix ?>question-prompt"><?php echo _('Question text'); ?></label><br>
    <textarea id="<?php echo $quickFieldPrefix ?>question-prompt" name="<?php echo $quickFieldName ?>[prompt]" rows="3" maxlength="2000" required></textarea>
    <p data-quick-types="string" hidden><?php echo _('Type ___ where the answer box should appear.'); ?></p>
</div>
<p data-quick-types="number">
    <label for="<?php echo $quickFieldPrefix ?>question-number"><?php echo _('Correct answer'); ?></label>
    <input id="<?php echo $quickFieldPrefix ?>question-number" type="number" step="any" name="<?php echo $quickFieldName ?>[number]" required>
</p>
<div data-quick-types="chemeqn" hidden>
    <p><label for="<?php echo $quickFieldPrefix ?>chemical-equation"><?php echo _('Correct chemical equation'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>chemical-equation" type="text" name="<?php echo $quickFieldName ?>[equation]" maxlength="350" size="35" style="max-width: 100%" placeholder="2H2 + O2 -> 2H2O" aria-describedby="<?php echo $quickFieldPrefix ?>chemical-help" required disabled></p>
    <p id="<?php echo $quickFieldPrefix ?>chemical-help"><?php echo Sanitize::encodeStringForDisplay(_('Use -> for a reaction or <-> for equilibrium. Enter the coefficients and any state symbols students should include.')); ?></p>
</div>
<div data-quick-types="numfunc" hidden>
    <p><label for="<?php echo $quickFieldPrefix ?>expression-answer"><?php echo _('Correct expression'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>expression-answer" type="text" name="<?php echo $quickFieldName ?>[expression]" maxlength="250" placeholder="2(x+3)" required disabled></p>
    <p><label for="<?php echo $quickFieldPrefix ?>expression-variables"><?php echo _('Variables (comma-separated)'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>expression-variables" type="text" name="<?php echo $quickFieldName ?>[variables]" value="x" maxlength="24" size="12" disabled></p>
    <details>
        <summary><?php echo _('Grading interval (optional)'); ?></summary>
        <p><?php echo _('IMathAS compares equivalent expressions using values in this interval. The default is −10 to 10 for each variable.'); ?></p>
        <p><label for="<?php echo $quickFieldPrefix ?>expression-min"><?php echo _('Lower bound'); ?></label>
            <input id="<?php echo $quickFieldPrefix ?>expression-min" type="number" step="any" name="<?php echo $quickFieldName ?>[domainmin]" disabled>
            <label for="<?php echo $quickFieldPrefix ?>expression-max"><?php echo _('Upper bound'); ?></label>
            <input id="<?php echo $quickFieldPrefix ?>expression-max" type="number" step="any" name="<?php echo $quickFieldName ?>[domainmax]" disabled></p>
    </details>
</div>
<div data-quick-types="string" hidden>
    <p><label for="<?php echo $quickFieldPrefix ?>blank-answer"><?php echo _('Accepted answer'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>blank-answer" type="text" name="<?php echo $quickFieldName ?>[blankanswer]" maxlength="120" required disabled></p>
    <p><label for="<?php echo $quickFieldPrefix ?>blank-alt1"><?php echo _('Alternate answer 1 (optional)'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>blank-alt1" type="text" name="<?php echo $quickFieldName ?>[blankalt1]" maxlength="120" disabled></p>
    <p><label for="<?php echo $quickFieldPrefix ?>blank-alt2"><?php echo _('Alternate answer 2 (optional)'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>blank-alt2" type="text" name="<?php echo $quickFieldName ?>[blankalt2]" maxlength="120" disabled></p>
    <p><label><input type="checkbox" name="<?php echo $quickFieldName ?>[casesensitive]" value="1" disabled>
        <?php echo _('Require matching capitalization'); ?></label></p>
</div>
<div data-quick-types="choices multans" hidden>
    <p><label for="<?php echo $quickFieldPrefix ?>choice-correct"><?php echo _('Correct answer'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>choice-correct" type="text" name="<?php echo $quickFieldName ?>[correct]" maxlength="250" required disabled></p>
    <div data-quick-types="multans" hidden>
        <p><label for="<?php echo $quickFieldPrefix ?>choice-correct2"><?php echo _('Correct answer 2'); ?></label>
            <input id="<?php echo $quickFieldPrefix ?>choice-correct2" type="text" name="<?php echo $quickFieldName ?>[correct2]" maxlength="250" required disabled></p>
        <p><label for="<?php echo $quickFieldPrefix ?>choice-correct3"><?php echo _('Correct answer 3 (optional)'); ?></label>
            <input id="<?php echo $quickFieldPrefix ?>choice-correct3" type="text" name="<?php echo $quickFieldName ?>[correct3]" maxlength="250" disabled></p>
        <p><?php echo _('Students earn full credit by selecting every correct answer and no distractors.'); ?></p>
    </div>
    <p><label for="<?php echo $quickFieldPrefix ?>choice-wrong1"><?php echo _('Distractor 1'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>choice-wrong1" type="text" name="<?php echo $quickFieldName ?>[wrong1]" maxlength="250" required disabled></p>
    <p><label for="<?php echo $quickFieldPrefix ?>choice-wrong2"><?php echo _('Distractor 2 (optional)'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>choice-wrong2" type="text" name="<?php echo $quickFieldName ?>[wrong2]" maxlength="250" disabled></p>
    <p><label for="<?php echo $quickFieldPrefix ?>choice-wrong3"><?php echo _('Distractor 3 (optional)'); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>choice-wrong3" type="text" name="<?php echo $quickFieldName ?>[wrong3]" maxlength="250" disabled></p>
</div>
<div data-quick-types="matching" hidden>
    <p><?php echo _('Enter two to four pairs. Each correct match is worth equal credit.'); ?></p>
    <?php for ($pair = 1; $pair <= 4; $pair++) { ?>
    <p>
        <label for="<?php echo $quickFieldPrefix ?>match-item<?php echo $pair ?>"><?php echo sprintf(_('Item %d'), $pair); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>match-item<?php echo $pair ?>" type="text" name="<?php echo $quickFieldName ?>[item<?php echo $pair ?>]" maxlength="250" <?php if ($pair <= 2) { echo 'required '; } ?>disabled>
        <label for="<?php echo $quickFieldPrefix ?>match-answer<?php echo $pair ?>"><?php echo sprintf(_('Match %d'), $pair); ?></label>
        <input id="<?php echo $quickFieldPrefix ?>match-answer<?php echo $pair ?>" type="text" name="<?php echo $quickFieldName ?>[match<?php echo $pair ?>]" maxlength="250" <?php if ($pair <= 2) { echo 'required '; } ?>disabled>
    </p>
    <?php } ?>
</div>
