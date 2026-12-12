<?php
$quickToken = $_SESSION['quick_question_token'] ??= bin2hex(random_bytes(24));
?>
<details id="quick-question">
    <summary><?php echo _('Create a question'); ?></summary>
    <form id="quick-question-form" method="post" enctype="multipart/form-data" action="addquestionssave.php?cid=<?php echo $cid ?>&amp;aid=<?php echo $aid ?>">
        <input type="hidden" name="quicktoken" value="<?php echo $quickToken ?>">
        <p><label for="quick-question-type"><?php echo _('Question type'); ?></label>
            <select id="quick-question-type" name="quickquestion[type]">
                <option value="number"><?php echo _('Number'); ?></option>
                <option value="numfunc"><?php echo _('Algebraic expression'); ?></option>
                <option value="string"><?php echo _('Fill in the blank'); ?></option>
                <option value="choices"><?php echo _('Multiple choice'); ?></option>
                <option value="multans"><?php echo _('Select all that apply'); ?></option>
                <option value="matching"><?php echo _('Matching'); ?></option>
                <option value="trig"><?php echo _('Sine or cosine graph'); ?></option>
            </select>
        </p>
        <div data-quick-types="number numfunc string choices multans matching">
            <label for="quick-question-prompt"><?php echo _('Question text'); ?></label><br>
            <textarea id="quick-question-prompt" name="quickquestion[prompt]" rows="3" maxlength="2000" required></textarea>
            <p data-quick-types="string" hidden><?php echo _('Type ___ where the answer box should appear.'); ?></p>
        </div>
        <p data-quick-types="number">
            <label for="quick-question-number"><?php echo _('Correct answer'); ?></label>
            <input id="quick-question-number" type="number" step="any" name="quickquestion[number]" required>
        </p>
        <div data-quick-types="numfunc" hidden>
            <p><label for="quick-expression-answer"><?php echo _('Correct expression'); ?></label>
                <input id="quick-expression-answer" type="text" name="quickquestion[expression]" maxlength="250" placeholder="2(x+3)" required disabled></p>
            <p><label for="quick-expression-variables"><?php echo _('Variables (comma-separated)'); ?></label>
                <input id="quick-expression-variables" type="text" name="quickquestion[variables]" value="x" maxlength="24" size="12" disabled></p>
            <details>
                <summary><?php echo _('Grading interval (optional)'); ?></summary>
                <p><?php echo _('IMathAS compares equivalent expressions using values in this interval. The default is −10 to 10 for each variable.'); ?></p>
                <p><label for="quick-expression-min"><?php echo _('Lower bound'); ?></label>
                    <input id="quick-expression-min" type="number" step="any" name="quickquestion[domainmin]" disabled>
                    <label for="quick-expression-max"><?php echo _('Upper bound'); ?></label>
                    <input id="quick-expression-max" type="number" step="any" name="quickquestion[domainmax]" disabled></p>
            </details>
        </div>
        <div data-quick-types="string" hidden>
            <p><label for="quick-blank-answer"><?php echo _('Accepted answer'); ?></label>
                <input id="quick-blank-answer" type="text" name="quickquestion[blankanswer]" maxlength="120" required disabled></p>
            <p><label for="quick-blank-alt1"><?php echo _('Alternate answer 1 (optional)'); ?></label>
                <input id="quick-blank-alt1" type="text" name="quickquestion[blankalt1]" maxlength="120" disabled></p>
            <p><label for="quick-blank-alt2"><?php echo _('Alternate answer 2 (optional)'); ?></label>
                <input id="quick-blank-alt2" type="text" name="quickquestion[blankalt2]" maxlength="120" disabled></p>
            <p><label><input type="checkbox" name="quickquestion[casesensitive]" value="1" disabled>
                <?php echo _('Require matching capitalization'); ?></label></p>
        </div>
        <div data-quick-types="choices multans" hidden>
            <p><label for="quick-choice-correct"><?php echo _('Correct answer'); ?></label>
                <input id="quick-choice-correct" type="text" name="quickquestion[correct]" maxlength="250" required disabled></p>
            <div data-quick-types="multans" hidden>
                <p><label for="quick-choice-correct2"><?php echo _('Correct answer 2'); ?></label>
                    <input id="quick-choice-correct2" type="text" name="quickquestion[correct2]" maxlength="250" required disabled></p>
                <p><label for="quick-choice-correct3"><?php echo _('Correct answer 3 (optional)'); ?></label>
                    <input id="quick-choice-correct3" type="text" name="quickquestion[correct3]" maxlength="250" disabled></p>
                <p><?php echo _('Students earn full credit by selecting every correct answer and no distractors.'); ?></p>
            </div>
            <p><label for="quick-choice-wrong1"><?php echo _('Distractor 1'); ?></label>
                <input id="quick-choice-wrong1" type="text" name="quickquestion[wrong1]" maxlength="250" required disabled></p>
            <p><label for="quick-choice-wrong2"><?php echo _('Distractor 2 (optional)'); ?></label>
                <input id="quick-choice-wrong2" type="text" name="quickquestion[wrong2]" maxlength="250" disabled></p>
            <p><label for="quick-choice-wrong3"><?php echo _('Distractor 3 (optional)'); ?></label>
                <input id="quick-choice-wrong3" type="text" name="quickquestion[wrong3]" maxlength="250" disabled></p>
        </div>
        <div data-quick-types="matching" hidden>
            <p><?php echo _('Enter two to four pairs. Each correct match is worth equal credit.'); ?></p>
            <?php for ($pair = 1; $pair <= 4; $pair++) { ?>
            <p>
                <label for="quick-match-item<?php echo $pair ?>"><?php echo sprintf(_('Item %d'), $pair); ?></label>
                <input id="quick-match-item<?php echo $pair ?>" type="text" name="quickquestion[item<?php echo $pair ?>]" maxlength="250" <?php if ($pair <= 2) { echo 'required '; } ?>disabled>
                <label for="quick-match-answer<?php echo $pair ?>"><?php echo sprintf(_('Match %d'), $pair); ?></label>
                <input id="quick-match-answer<?php echo $pair ?>" type="text" name="quickquestion[match<?php echo $pair ?>]" maxlength="250" <?php if ($pair <= 2) { echo 'required '; } ?>disabled>
            </p>
            <?php } ?>
        </div>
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
        <details>
            <summary><?php echo _('Import a verSHion figure'); ?></summary>
            <p><label for="quick-figure-file"><?php echo _('Student PNG'); ?></label>
                <input id="quick-figure-file" type="file" name="quickfigure" accept=".png,image/png" aria-describedby="quick-figure-help">
                <button id="quick-figure-remove" type="button" class="linkbutton" hidden><?php echo _('Remove figure'); ?></button><br>
                <span id="quick-figure-help"><?php echo _('In verSHion, use Export PNG or choose the student file from Student + key.'); ?></span></p>
            <p><label for="quick-figure-alt"><?php echo _('Figure description (alt text)'); ?></label>
                <input id="quick-figure-alt" type="text" name="quickquestion[figurealt]" maxlength="254"></p>
            <p><img id="quick-figure-preview" alt="" style="max-width: min(100%, 28rem); max-height: 16rem" hidden></p>
        </details>
        <p><button type="submit" class="primary"><?php echo _('Add to assessment'); ?></button></p>
        <p id="quick-question-status" role="status" aria-live="polite"></p>
    </form>
</details>
