<?php
$issueEsc = [Sanitize::class, 'encodeStringForDisplay'];
$issueHints = ['bug' => _('Something stopped working'), 'quirk' => _('Something feels confusing'), 'improve' => _('Something could work better')];
?>
<?php // the dialog sends without leaving the page, so the site's submit-only-once guard stays off it ?>
<form class="stem-issue-form<?= $stemIssueUseDialog ? ' nolimit' : '' ?>" method="post" action="<?= $issueEsc($imasroot . '/issues.php') ?>">
    <input type="hidden" name="action" value="submit">
    <input type="hidden" name="issue_token" value="<?= $issueEsc(stemIssueToken()) ?>">
    <input type="hidden" name="submission_key" value="<?= $issueEsc($stemIssueForm['key']) ?>">
    <input type="hidden" name="page" value="<?= $issueEsc($stemIssueForm['page']) ?>">
    <input type="hidden" name="course" value="<?= (int)$stemIssueForm['course'] ?>">
    <fieldset>
        <legend><?= _('What kind of issue is it?') ?></legend>
        <div class="stem-issue-kinds">
            <?php foreach (stemIssueKinds() as $kind => $label) { ?>
                <label class="stem-issue-kind" data-kind="<?= $kind ?>">
                    <input type="radio" name="kind" value="<?= $kind ?>"<?= $stemIssueForm['kind'] === $kind ? ' checked' : '' ?> required>
                    <span><strong><?= $label ?></strong><small><?= $issueHints[$kind] ?></small></span>
                </label>
            <?php } ?>
        </div>
    </fieldset>
    <label for="stem-issue-title"><?= _('Title') ?></label>
    <input id="stem-issue-title" name="title" minlength="3" maxlength="120" required value="<?= $issueEsc($stemIssueForm['title']) ?>">
    <label for="stem-issue-description"><?= _('Description') ?></label>
    <textarea id="stem-issue-description" name="description" rows="5" minlength="3" maxlength="4000" required placeholder="<?= $issueEsc(_('What happened, or what would you like to improve?')) ?>"><?= $issueEsc($stemIssueForm['description']) ?></textarea>
    <small class="stem-issue-note"><?= _('Your report is visible to you and the site reviewers. Leave student names and grades out of the description.') ?></small>
    <?php if ($stemIssueForm['page'] !== '') { ?>
        <small class="stem-issue-note"><?= _('Page attached') ?> <code><?= $issueEsc($stemIssueForm['page']) ?></code></small>
    <?php } ?>
    <?php if ($stemIssueUseDialog) { ?><p class="noticetext" role="alert" data-stem-issue-error hidden></p><?php } ?>
    <div class="stem-issue-actions">
        <?php if ($stemIssueUseDialog) { ?>
            <button type="button" data-stem-issue-close><?= _('Cancel') ?></button>
        <?php } else { ?>
            <a href="issues.php"><?= _('Cancel') ?></a>
        <?php } ?>
        <button class="stem-issue-primary" type="submit"><?= _('Send report') ?></button>
    </div>
</form>
