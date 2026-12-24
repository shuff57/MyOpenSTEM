<?php

/**
 * Display a short, optional tour with the same directions available without JavaScript.
 * With an $id, any link to #$id (one in the Menu) opens it and its own button shows only without JavaScript.
 */
function stemOnboarding(string $label, string $title, array $steps, string $staticRoot, string $id = ''): void {
    $escape = [Sanitize::class, 'encodeStringForDisplay'];
    ?>
    <details<?= $id === '' ? '' : ' id="' . $escape($id) . '"' ?> class="stem-onboarding stem-menu-button noborder">
        <summary><?= $escape($label) ?></summary>
        <section class="stem-onboarding-content">
            <h2 class="stem-onboarding-title" tabindex="-1"><?= $escape($title) ?></h2>
            <div class="stem-onboarding-steps">
                <?php foreach ($steps as $step) { ?>
                    <section class="stem-onboarding-step">
                        <h3 tabindex="-1"><?= $escape($step['title']) ?></h3>
                        <?php if (isset($step['media'])) {
                            $media = $escape($staticRoot . '/onboarding/' . $step['media']);
                            ?>
                            <video controls playsinline preload="none" width="1280" height="720" poster="<?= $media ?>.jpg"
                                aria-label="<?= $escape($step['title']) ?>">
                                <source src="<?= $media ?>.mp4" type="video/mp4">
                            </video>
                            <p class="stem-onboarding-media-error" hidden><?= _('Video unavailable. Follow the steps below.') ?></p>
                        <?php } ?>
                        <p><?= $escape($step['body']) ?></p>
                        <?php if (isset($step['action'])) { ?>
                            <a class="abutton" href="<?= $escape($step['action'][1]) ?>"><?= $escape($step['action'][0]) ?></a>
                        <?php } ?>
                    </section>
                <?php } ?>
            </div>
            <div class="stem-onboarding-controls" hidden>
                <span class="stem-onboarding-progress" role="status" data-format="<?= $escape(_('Step {current} of {total}')) ?>"></span>
                <button type="button" data-tour-action="close"><?= _('Close tour') ?></button>
                <button type="button" data-tour-action="back"><?= _('Back') ?></button>
                <button type="button" class="primary" data-tour-action="next"><?= _('Next') ?></button>
                <button type="button" class="primary" data-tour-action="done"><?= _('Done') ?></button>
            </div>
        </section>
    </details>
    <?php if ($id !== '') { ?>
        <script>if (window.HTMLDialogElement) { document.currentScript.previousElementSibling.hidden = true; }</script>
    <?php }
}
