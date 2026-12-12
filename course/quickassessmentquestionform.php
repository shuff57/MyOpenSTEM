<?php
$quickToken = $_SESSION['quick_question_token'] ??= bin2hex(random_bytes(24));
?>
<details id="quick-question">
    <summary><?php echo _('Create a question'); ?></summary>
    <form id="quick-question-form" method="post" action="addquestionssave.php?cid=<?php echo $cid ?>&amp;aid=<?php echo $aid ?>">
        <input type="hidden" name="quicktoken" value="<?php echo $quickToken ?>">
        <p><label for="quick-question-type"><?php echo _('Question type'); ?></label>
            <select id="quick-question-type" name="quickquestion[type]">
                <option value="number"><?php echo _('Number'); ?></option>
                <option value="choices"><?php echo _('Multiple choice'); ?></option>
                <option value="trig"><?php echo _('Sine or cosine graph'); ?></option>
            </select>
        </p>
        <div data-quick-types="number choices">
            <label for="quick-question-prompt"><?php echo _('Question text'); ?></label><br>
            <textarea id="quick-question-prompt" name="quickquestion[prompt]" rows="3" maxlength="2000" required></textarea>
        </div>
        <p data-quick-types="number">
            <label for="quick-question-number"><?php echo _('Correct answer'); ?></label>
            <input id="quick-question-number" type="number" step="any" name="quickquestion[number]" required>
        </p>
        <div data-quick-types="choices" hidden>
            <p><label for="quick-choice-correct"><?php echo _('Correct answer'); ?></label>
                <input id="quick-choice-correct" type="text" name="quickquestion[correct]" maxlength="250" required disabled></p>
            <p><label for="quick-choice-wrong1"><?php echo _('Distractor 1'); ?></label>
                <input id="quick-choice-wrong1" type="text" name="quickquestion[wrong1]" maxlength="250" required disabled></p>
            <p><label for="quick-choice-wrong2"><?php echo _('Distractor 2 (optional)'); ?></label>
                <input id="quick-choice-wrong2" type="text" name="quickquestion[wrong2]" maxlength="250" disabled></p>
            <p><label for="quick-choice-wrong3"><?php echo _('Distractor 3 (optional)'); ?></label>
                <input id="quick-choice-wrong3" type="text" name="quickquestion[wrong3]" maxlength="250" disabled></p>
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
            <p><label><input type="checkbox" name="quickquestion[gradeaxes]" value="1" checked disabled>
                <?php echo _('Grade axis spacing'); ?></label><br>
                <?php echo _('Students select the horizontal and vertical tick spacing before plotting. Each axis is worth 15% of the question.'); ?></p>
            <?php } ?>
        </div>
        <p><button type="submit" class="primary"><?php echo _('Add to assessment'); ?></button></p>
        <p id="quick-question-status" role="status" aria-live="polite"></p>
    </form>
</details>
