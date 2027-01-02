<?php

$init_csrfp_scope = 'question';
require_once '../init.php';
require_once '../includes/stemstudio.php';
require_once '../includes/stemstudioauthor.php';
require_once '../includes/stemstudioconversion.php';
require_once '../includes/stemstudiogradepresets.php';
$aid = Sanitize::onlyInt($_GET['aid'] ?? 0);
$cid = Sanitize::onlyInt($_GET['cid'] ?? 0);
$find = $DBH->prepare('SELECT name, gbcategory, submitby, displaymethod, isgroup FROM imas_assessments WHERE id=? AND courseid=? AND ver>=2');
$find->execute([$aid, $cid]);
$assessment = $find->fetch(PDO::FETCH_ASSOC);
if (!isset($teacherid) || !$assessment || !empty($_SESSION['stuview'])) {
    http_response_code(403);
    echoSimplePage(_('Teacher access to this assessment is required.'), _('Assessment studio'));
    exit;
}

$name = $assessment['name'];
$gradeCategories = stemStudioGradeCategories($DBH, $cid);
$pagetitle = _('Assessment studio');
$token = $_SESSION['stem_studio_token'] ??= bin2hex(random_bytes(32));
$draftReady = stemStudioModelReady('draft');
$composerOptions = stemStudioComposerOptions();
$pdfUploadReady = stemStudioPdfAvailable() && ini_get('file_uploads');
$figuresReady = stemStudioFigureReady();
$worksheetSourceReady = $figuresReady && StemStudioWorksheetModels::ready() && is_executable(STEM_STUDIO_ENGINE);
$rubricDraftLabel = $draftReady && stemStudioModelSettings()['document']['draft']['provider'] === 'claude'
    ? _('Draft rubrics with Claude') : _('Draft rubrics with AI');
$placeinhead = '<link rel="stylesheet" href="' . $staticroot . '/course/stemstudio.css?v=122909">';
$placeinhead .= '<link rel="stylesheet" href="' . $staticroot . '/course/stemstudio-draft.css?v=15">';
$placeinhead .= '<link rel="stylesheet" href="' . $staticroot . '/course/stemworksheet.css?v=3">';
if (($_SESSION['mathdisp'] ?? null) != 6) {
    $placeinhead .= '<link rel="stylesheet" href="' . $staticroot . '/katex/katex.min.css">';
    $placeinhead .= '<script defer src="' . $staticroot . '/katex/katex.min.js"></script>';
}
$placeinhead .= '<script defer src="' . $staticroot . '/katex/auto-render.js?v=121426"></script>';
$placeinfooter = '<script type="module" src="' . $staticroot . '/javascript/stemstudio.js?v=20270102-frq-settings"></script>';
require_once '../header.php';
?>
<div class="breadcrumb"><?= $breadcrumbbase ?> <a href="course.php?cid=<?= $cid ?>"><?= Sanitize::encodeStringForDisplay($coursename) ?></a>
    &gt; <a href="addquestions2.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>"><?= Sanitize::encodeStringForDisplay($name) ?></a>
    &gt; <?= _('Assessment studio') ?></div>
<div class="stem-studio" id="stem-studio" data-engine="<?= $figuresReady ? 1 : 0 ?>"
    data-figure-contract="<?= Sanitize::encodeStringForDisplay(stemStudioFigureCatalog()['vershion']['contract'] ?? '') ?>"
    data-catalog-version="<?= stemStudioFigureLibrary()['version'] ?>" data-api="stemstudio-api.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>" data-token="<?= $token ?>" data-root="<?= Sanitize::encodeStringForDisplay($staticroot) ?>"
    data-rubric-draft-label="<?= Sanitize::encodeStringForDisplay($rubricDraftLabel) ?>" data-draft-ready="<?= $draftReady ? '1' : '0' ?>"
    data-pdf-max-range="<?= STEM_STUDIO_PDF_MAX_RANGE ?>" data-pdf-max-bytes="<?= STEM_STUDIO_PDF_MAX_BYTES ?>"
    data-redraw="<?= $worksheetSourceReady && StemStudioWorksheetModels::enabled() && !empty($CFG['GEN']['stem_import_usage_dir']) ? 1 : 0 ?>"
    data-worksheet-part-label="<?= Sanitize::encodeStringForDisplay(_('Part %d')) ?>">
    <div class="studio-cost-heading">
        <h1><?= Sanitize::encodeStringForDisplay($name) ?></h1>
        <div id="studio-import-cost" role="status" aria-atomic="true" hidden>
            <span>Your imports for this assignment</span>
            <strong id="studio-cost-total"></strong> USD
            <small id="studio-cost-latest"></small>
        </div>
    </div>
    <nav aria-label="Assessment studio">
        <button type="button" data-tab="draft" aria-controls="studio-draft">Build assignment<span id="studio-draft-alert" hidden> · Not saved</span></button>
        <button type="button" data-tab="worksheet" aria-controls="studio-worksheet">Worksheet</button>
        <button type="button" data-tab="ai" aria-controls="studio-ai">AI settings and grading</button>
    </nav>
    <p id="studio-message" role="status" aria-live="polite"></p>
    <span id="studio-sheet-update" role="status" aria-atomic="true" class="ws-sr-only"></span>
    <section id="studio-draft" class="studio-panel">
        <div id="studio-load-issue" role="alert" hidden>
            Your draft could not be opened. Check your connection and reload to try again.
            <button type="button" id="studio-reload">Reload draft</button>
        </div>
        <button type="button" id="studio-jump" hidden>Skip to the current question</button>
        <div class="studio-start studio-actions">
            <button type="button" id="studio-new" class="studio-primary">Write a question</button>
            <button type="button" id="studio-browse">Templates &amp; figures</button>
            <button type="button" id="studio-activity">Import figure activity</button>
            <input hidden type="file" id="studio-activity-file" accept=".json,application/json">
            <details id="studio-more-tools">
                <summary>More</summary>
                <div class="studio-actions">
                    <button type="button" id="studio-upload">Import worksheet</button>
                    <button type="button" id="studio-ask">Create with AI</button>
                    <a href="addquestions2.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>" target="_blank" rel="noopener">Question library</a>
                </div>
            </details>
        </div>
        <dialog id="studio-picker" aria-labelledby="studio-picker-title">
            <div class="studio-section-heading"><h2 id="studio-picker-title">Templates &amp; figures</h2>
            <button type="button" id="studio-close-picker">Close</button></div>
            <div id="studio-filter" class="studio-fields"></div>
            <p id="studio-matches" role="status"></p>
            <div id="studio-results"></div>
            <button type="button" id="studio-more">Show more</button>
        </dialog>
        <div class="studio-authoring-layout">
        <aside id="studio-outline" aria-label="Assignment outline">
            <div id="studio-question-index">
                <div class="studio-section-heading">
                    <h2>Questions <span id="studio-question-count"></span></h2>
                    <span id="studio-totals"></span>
                </div>
                <input type="search" id="studio-find" aria-label="Find a question" placeholder="Find by number or words" aria-controls="studio-order">
                <p id="studio-found" role="status" hidden></p>
                <div id="studio-order" role="toolbar" aria-label="Question list" aria-orientation="vertical"></div>
                <div class="studio-order-actions">
                    <label class="studio-inline" id="studio-show-all-label">
                        <input type="checkbox" id="studio-show-all"> Edit all on one page
                    </label>
                    <button type="button" id="studio-move-to" aria-haspopup="dialog" hidden></button>
                </div>
            </div>
            <label class="studio-inline"><input type="checkbox" id="studio-live-toggle" checked> Live preview</label>
            <section id="studio-live" hidden></section>
        </aside>
        <aside hidden id="studio-source-panel" aria-label="Source comparison">
            <button type="button" id="studio-close-compare">Back to outline</button>
            <h3>Original worksheet</h3>
            <div id="studio-original"></div>
            <label>Reopen a PDF or image for comparison
                <input type="file" accept=".pdf,.png,.webp,.jpg,.jpeg" id="studio-compare-file">
            </label>
        </aside>
        <section hidden class="studio-compose-column" aria-labelledby="studio-composer-heading">
        <button type="button" id="studio-hide-tools">Back to outline</button>
        <h2 id="studio-composer-heading">AI question composer</h2>
        <div class="studio-composer">
            <ol id="studio-conversation" class="studio-conversation" role="log" aria-label="Composer conversation" hidden></ol>
            <form id="studio-compose">
                <div class="studio-compose-scope">
                    <label>Work on
                        <select name="target" <?= $draftReady ? '' : 'disabled' ?>><option value="">New questions</option></select>
                    </label>
                    <label id="studio-compose-count">Question count
                        <input type="number" name="count" value="3" min="1" max="10" required <?= $draftReady ? '' : 'disabled' ?>>
                    </label>
                </div>
                <button type="button" id="studio-find-sources" aria-controls="studio-source-materials"><?= _('Add a book or source worksheet') ?></button>
                <div id="studio-compose-reference" hidden>
                    <label><?= _('Reference book') ?>
                        <select name="referenceBook" <?= $draftReady ? '' : 'disabled' ?>>
                            <option value=""><?= _('No book reference') ?></option>
                        </select>
                    </label>
                    <div id="studio-compose-reference-location" hidden>
                        <label><?= _('Chapter or section') ?>
                            <select name="reference" disabled>
                                <option value=""><?= _('Choose a chapter or section') ?></option>
                            </select>
                        </label>
                    </div>
                    <div id="studio-compose-pdf-location" hidden>
                        <div id="studio-compose-pdf-chapters" hidden>
                            <label><?= _('PDF chapter') ?>
                                <select name="pdfChapter" disabled>
                                    <option value=""><?= _('Choose a chapter') ?></option>
                                    <option value="pages"><?= _('Enter a page range') ?></option>
                                </select>
                            </label>
                        </div>
                        <p id="studio-compose-pdf-chapter-status" role="status" aria-live="polite" hidden></p>
                        <div id="studio-compose-pdf-pages" hidden>
                            <div class="studio-fields">
                                <label><?= _('First PDF page') ?>
                                    <input type="number" name="firstPage" min="1" disabled>
                                </label>
                                <label><?= _('Last PDF page') ?>
                                    <input type="number" name="lastPage" min="1" disabled>
                                </label>
                            </div>
                            <p id="studio-compose-pdf-page-count"></p>
                            <p><?= sprintf(_('Use the PDF page numbers. Leave the last page blank to use one page. Choose up to %d pages.'), STEM_STUDIO_PDF_MAX_RANGE) ?></p>
                        </div>
                    </div>
                </div>
                <details id="studio-compose-options" class="studio-source" open>
                    <summary>Question setup</summary>
                <div class="studio-fields" id="studio-compose-setup">
                    <?php foreach (['type' => _('Question type'), 'difficulty' => _('Difficulty'), 'figure' => _('Graph or figure')] as $field => $label) { ?>
                        <label>
                            <span id="studio-compose-<?= $field ?>-label"><?= Sanitize::encodeStringForDisplay($label) ?></span>
                            <select name="<?= $field ?>" aria-labelledby="studio-compose-<?= $field ?>-label" <?= $draftReady ? '' : 'disabled' ?>>
                                <option value=""><?= _('Let AI choose') ?></option>
                                <?php foreach ($composerOptions[$field] as $value => $option) { ?>
                                    <option value="<?= $value ?>"><?= Sanitize::encodeStringForDisplay($option) ?></option>
                                <?php } ?>
                            </select>
                        </label>
                    <?php } ?>
                </div>
                </details>
                <label>Message
                    <textarea name="brief" rows="3" maxlength="4000" placeholder="Make a question about reading a graph." required <?= $draftReady ? '' : 'disabled' ?>></textarea>
                </label>
                <div class="studio-actions">
                    <button type="submit" class="studio-primary" <?= $draftReady ? '' : 'disabled' ?>>Send to AI</button>
                    <button type="button" id="studio-compose-reset" hidden>New conversation</button>
                </div>
                <?php if (!$draftReady) { ?><p>The site administrator can connect an AI model.</p><?php } ?>
            </form>
            <p id="studio-compose-message" role="status" aria-live="polite"></p>
            <section id="studio-compose-proposal" aria-label="Proposed changes" hidden></section>
        </div>
        <details class="studio-source" id="studio-source-materials">
            <summary id="studio-source-heading"><?= _('Books and worksheets for drafting') ?></summary>
            <p>Source material goes to the configured model. Review the draft before adding questions.</p>
            <h3><?= _('Class books') ?></h3>
            <p><?= _('Saved references are available to teachers in the AI composer for every assessment in this course.') ?></p>
            <ul id="studio-course-books" hidden></ul>
            <div class="studio-source-options">
                <form id="studio-course-book">
                    <h4><?= _('Save a linked book') ?></h4>
                    <label><?= _('bookSHelf contents link') ?>
                        <input type="url" name="bookUrl" required maxlength="512" placeholder="https://oerbookshelf.app/shelf/…/">
                    </label>
                    <div class="studio-actions">
                        <button type="submit"><?= _('Add course book') ?></button>
                    </div>
                </form>
                <form id="studio-course-pdf" method="post" enctype="multipart/form-data">
                    <h4><?= _('Save a PDF book') ?></h4>
                    <label><?= _('PDF title') ?>
                        <input type="text" name="pdfTitle" maxlength="160" required <?= $pdfUploadReady ? '' : 'disabled' ?>>
                    </label>
                    <label><?= _('PDF with selectable text') ?>
                        <input type="file" name="bookPdf" accept=".pdf,application/pdf" required <?= $pdfUploadReady ? '' : 'disabled' ?>>
                    </label>
                    <p><?= _('Up to 20 MB. Only the selected pages are sent to the drafting model.') ?></p>
                    <button type="submit" <?= $pdfUploadReady ? '' : 'disabled' ?>><?= _('Upload PDF') ?></button>
                    <?php if (!$pdfUploadReady) { ?><p><?= _('The site administrator needs to enable PDF uploads.') ?></p><?php } ?>
                </form>
            </div>
            <p id="studio-course-book-message" role="status" aria-live="polite"></p>
            <div class="studio-source-options">
                <form id="studio-chapter-source">
                    <h3>Draft from a book chapter</h3>
                    <label>bookSHelf contents link
                        <input type="url" name="url" required maxlength="512" placeholder="https://oerbookshelf.app/shelf/…/">
                    </label>
                    <div class="studio-fields">
                        <label>Chapter number <input type="number" name="chapter" min="0" max="999" required></label>
                        <label>Question count <input type="number" name="count" min="1" max="10" value="7" required></label>
                    </div>
                    <button type="submit" <?= $draftReady ? '' : 'disabled' ?>>Draft chapter practice</button>
                </form>
                <form id="studio-worksheet-source">
                    <h3>Turn a worksheet into questions</h3>
                    <label>Worksheet document or image
                        <input type="file" name="file" accept=".docx,.pdf,.jpg,.jpeg,.png,.webp" required>
                    </label>

                    <p>DOCX, PDF, JPEG, PNG or WebP · 20 MB and up to 20 pages per import. Uses your configured drafting model.</p>
                    <details><summary>Import specific pages</summary>
                        <p>For a long document or a page that needs a second pass, choose a PDF or Word page range. Questions are appended to the draft. Remove duplicates before assigning.</p>
                        <div class="studio-fields">
                            <label>First page <input name="firstPage" type="number" min="1" max="9999"></label>
                            <label>Last page <input name="lastPage" type="number" min="1" max="9999"></label>
                        </div>
                        <p>Enter only the first page to import one page.</p>
                    </details>
                    <label class="studio-inline"><input type="checkbox" name="reuse" value="1" checked>
                        Use cost-saving worksheet import</label>
                    <p>Reuse matching verified imports and figures. Simple arithmetic PDFs can use a lighter transcription check. Clear for a fresh full conversion.</p>
                    <div id="studio-progress" hidden><progress aria-label="Worksheet import"></progress>
                        <span id="studio-progress-label" role="status"></span></div>
                    <div id="studio-cost-inline" hidden></div>
                    <button type="submit" <?= $worksheetSourceReady ? '' : 'disabled' ?>>Draft questions from worksheet</button>
                    <button type="button" id="studio-last-import">Check latest import</button>
                    <div id="studio-import-status" role="status"></div>
                    <?php if (!$worksheetSourceReady) { ?><p>An administrator must configure the drafting model and install both the worksheet and figure runtimes.</p><?php } ?>
                </form>

            </div>
        </details>
        <details class="studio-source" id="studio-book-bank" hidden>
            <summary><?= _('Draft a whole-book question bank') ?></summary>
            <form id="studio-book-bank-form">
                <div class="studio-fields">
                    <label><?= _('Saved reference book') ?>
                        <select name="book" required><option value=""><?= _('Choose a saved book') ?></option></select>
                    </label>
                    <label><?= _('Questions per chapter') ?>
                        <input type="number" name="count" min="1" max="10" value="3" required>
                    </label>
                </div>
                <p><?= _('Draft chapters in this tab. Completed drafts are saved as you go and can be reopened from another assessment in this course.') ?></p>
                <div class="studio-actions">
                    <button type="submit" <?= $draftReady ? '' : 'disabled' ?>><?= _('Draft question bank') ?></button>
                    <button type="button" id="studio-pause-book-bank" hidden><?= _('Pause after this chapter') ?></button>
                </div>
            </form>
            <p id="studio-book-bank-message" role="status" aria-live="polite"></p>
            <ol id="studio-book-bank-chapters" hidden></ol>
            <button type="button" id="studio-save-book-bank" hidden><?= _('Save checked chapters to My Book Libraries') ?></button>
            <section id="studio-book-bank-review" aria-label="<?= _('Chapter draft review') ?>" hidden></section>
        </details>
        <p><a href="moddataset.php?cid=<?= $cid ?>&amp;aid=<?= $aid ?>&amp;from=addq2&amp;dad=1">Open a DAD question file</a></p>
        </section>
        <section class="studio-draft-column" aria-labelledby="studio-your-draft">
        <div class="studio-draft-name">
            <h2 id="studio-your-draft">Your draft</h2>
            <input type="text" aria-label="Draft title" id="studio-draft-title" maxlength="254" placeholder="Draft title">
        </div>
        <p id="studio-draft-empty">Write a question or choose a template to start. Your draft saves automatically. Students see it only after you add the questions to the assignment and make it available.</p>
        <div id="studio-draft-content" hidden>
        <div class="studio-actions" id="studio-review-tools">
            <button type="button" id="studio-filter-review" aria-pressed="false" hidden>Unapproved only</button>
            <button type="button" id="studio-compare" hidden>Compare source</button>
            <span id="studio-review-count" role="status"></span>
            <button type="button" id="studio-next-review" hidden>Next unapproved question</button>
        </div>
        <p id="studio-draft-source-note" hidden></p>
        <div class="studio-current-editor">
            <div id="studio-question-nav" role="group" aria-label="Question navigation">
                <button type="button" id="studio-questions-toggle" aria-haspopup="dialog">Questions</button>
                <button type="button" id="studio-previous-question" aria-label="Previous question" title="Previous question">‹</button>
                <span id="studio-position" role="status" aria-atomic="true"></span>
                <button type="button" id="studio-next-question" aria-label="Next question" title="Next question">›</button>
                <button type="button" id="studio-preview-question" aria-label="Preview as student" aria-haspopup="dialog">Preview<span> as student</span></button>
            </div>
            <div id="studio-draft-questions"></div>
        </div>
        <div class="studio-actions" id="studio-finish" hidden>
            <a href="../assess2/?cid=<?= $cid ?>&amp;aid=<?= $aid ?>" target="_blank" rel="noopener">Student preview ↗</a>
            <a href="addassessment2.php?cid=<?= $cid ?>&amp;id=<?= $aid ?>">Set dates and availability</a>
        </div>
        <details class="studio-source">
            <summary>Save to a book library</summary>
            <form id="studio-library-form">
                <div class="studio-fields">
                    <label>Book <input name="book" maxlength="160" required></label>
                    <label>Chapter <input name="chapter" maxlength="160" required></label>
                    <label>Default section <input name="section" maxlength="160"></label>
                </div>
                <p>Check the draft first. A question’s library section overrides the default. Your book libraries are private.</p>
                <button type="submit" id="studio-save-library" disabled>Save checked questions to library</button>
                <p id="studio-library-message" role="status" aria-live="polite"></p>
            </form>
        </details>
        </div>
        </section>
        </div>
        <div id="studio-checked-actions" class="studio-actions">
            <button type="button" id="studio-repair" disabled>Repair flagged questions with AI</button>
            <button type="button" id="studio-publish" disabled>Add checked draft to assignment</button>
        </div>
        <div id="studio-preview"></div>
        <div id="studio-draft-actions">
            <div id="studio-save-warning" hidden>
                <span id="studio-save-reason" role="alert"></span>
                <button type="button" id="studio-retry-draft">Try again</button>
                <button type="button" id="studio-review-draft" class="studio-primary" hidden>Review changes</button>
            </div>
            <div id="studio-check-feedback">
                <span id="studio-check-progress" role="status"></span>
                <span id="studio-check-note" role="status"></span>
                <button type="button" id="studio-next-issue" hidden>Next issue</button>
                <button type="button" id="studio-review-all" hidden>Review questions</button>
            </div>
            <div class="studio-draft-bar">
                <button type="button" id="studio-save-draft" aria-keyshortcuts="Control+S Meta+S" class="studio-primary" disabled>Save draft</button>
                <button type="button" id="studio-undo-draft" aria-keyshortcuts="Control+Z Meta+Z" disabled>Undo</button>
                <button type="button" id="studio-redo-draft" aria-keyshortcuts="Control+Y Control+Shift+Z Meta+Shift+Z" disabled>Redo</button>
                <button type="button" id="studio-check" disabled>Check draft</button>
                <span id="studio-sync" role="status" aria-atomic="true"></span>
            </div>
        </div>
        <dialog id="studio-questions-picker" aria-label="Choose a question">
            <button type="button" id="studio-close-questions">Close</button>
        </dialog>
        <dialog id="studio-move" aria-labelledby="studio-move-heading">
            <h2 id="studio-move-heading"></h2>
            <form id="studio-move-form">
                <label><span id="studio-move-range"></span>
                    <input type="number" id="studio-move-position" required min="1" step="1" inputmode="numeric" aria-describedby="studio-move-context" autofocus>
                </label>
                <p id="studio-move-context" role="status"></p>
                <div class="studio-actions">
                    <button type="submit" id="studio-confirm-move" class="studio-primary" disabled>Move question</button>
                    <button type="button" id="studio-cancel-move">Cancel</button>
                </div>
            </form>
        </dialog>
        <dialog id="studio-student" aria-label="Student preview">
            <button type="button" id="studio-preview-back" autofocus>Back to editing</button>
            <div id="studio-preview-body"></div>
            <p>This preview does not save answers.</p>
        </dialog>
        <dialog id="studio-conflict" aria-labelledby="studio-conflict-title" aria-describedby="studio-conflict-note">
            <h2 id="studio-conflict-title">Two versions of this draft</h2>
            <p id="studio-conflict-note" role="status"></p>
            <fieldset id="studio-wording" class="skipmathrender" hidden>
                <legend id="studio-wording-title"></legend>
                <label>
                    <input type="radio" name="studio-wording" value="mine">
                    <span>My wording<span id="studio-wording-mine"></span></span>
                </label>
                <label>
                    <input type="radio" name="studio-wording" value="saved">
                    <span>Saved wording<span id="studio-wording-saved"></span></span>
                </label>
            </fieldset>
            <div class="studio-actions">
                <button type="button" id="studio-save-wording" class="studio-primary" hidden disabled>Save selected wording</button>
                <button type="button" id="studio-keep-editing" autofocus>Keep editing here</button>
                <button type="button" id="studio-combine" class="studio-primary" hidden>Save both changes</button>
                <a id="studio-open-saved" target="_blank" rel="noopener" hidden>Open saved draft in a new tab</a>
            </div>
        </dialog>
    </section>
    <section id="studio-worksheet" class="studio-panel" hidden aria-labelledby="studio-sheet-heading">
        <h2 id="studio-sheet-heading">Worksheet</h2>
        <details id="studio-sheet-start" open>
            <summary>Load questions or open a file</summary>
            <div class="ws-source">
                <label>Start from
                    <select id="studio-sheet-source">
                        <option value="assessment">Assessment questions</option>
                        <option value="draft">Current draft</option>
                    </select>
                </label>
                <label>Versions
                    <select id="studio-version-count">
                        <?php for ($i = 1; $i <= 8; $i++) { ?><option value="<?= $i ?>"><?= $i === 1 ? '1' : $i . ' (A–' . chr(64 + $i) . ')' ?></option><?php } ?>
                    </select>
                </label>
                <button type="button" id="studio-load-sheet" class="studio-primary">Load questions</button>
                <button type="button" id="studio-open-sheet">Open worksheet file</button>
                <input hidden type="file" id="studio-import" accept=".json,application/json" aria-label="Open MyOpenSTEM or verSHion worksheet">
            </div>
        </details>
        <p id="studio-sheet-empty">Choose questions from the assessment or your draft, or open a MyOpenSTEM or verSHion JSON file. Worksheet edits leave the online assignment unchanged.</p>
        <div id="studio-sheet-bar" hidden>
            <div class="ws-switch" role="group" aria-label="Worksheet view">
                <button type="button" id="studio-show-editor" aria-pressed="true" aria-controls="studio-sheet-editor">Edit</button>
                <button type="button" id="studio-show-preview" aria-pressed="false" aria-controls="studio-sheet-preview">Preview</button>
            </div>
            <div class="ws-history">
                <button type="button" id="studio-undo" disabled>Undo</button>
                <button type="button" id="studio-redo" disabled>Redo</button>
            </div>
            <span id="studio-sheet-status" role="status"></span>
            <button type="button" id="studio-save-sheet">Save worksheet</button>
            <button type="button" id="studio-sheet-files" aria-expanded="false" aria-controls="studio-sheet-exports">Print &amp; export</button>
            <div id="studio-sheet-feedback"></div>
        </div>
        <div id="studio-worksheet-tools" hidden>
            <div id="studio-sheet-exports" class="ws-actions" role="group" aria-label="Print and export" hidden>
                <button type="button" id="studio-print" class="studio-primary">Print student sheet / PDF</button>
                <button type="button" id="studio-docx">Student DOCX</button>
                <details id="studio-sheet-private">
                    <summary>Teacher files</summary>
                    <p>Keep these files private. They include answers. Editable JSON keeps all versions and unselected items.</p>
                    <button type="button" id="studio-review-key" hidden></button>
                    <div class="ws-actions">
                        <button type="button" id="studio-key">Print teacher key / PDF</button>
                        <button type="button" id="studio-key-docx">Teacher key DOCX</button>
                        <button type="button" id="studio-download">Editable worksheet JSON</button>
                        <button type="button" id="studio-vershion">verSHion package</button>
                    </div>
                </details>
            </div>
            <div id="studio-sheet-versions" class="ws-actions" hidden>
                <label>View and edit <select id="studio-sheet-version"></select></label>
                <label class="studio-inline"><input type="checkbox" id="studio-sheet-all-versions" checked> Print all versions</label>
                <small>Word and verSHion use the version shown. Short lists of values repeat.</small>
            </div>
        </div>
        <div id="studio-desk" class="ws-desk" data-view="edit" hidden>
            <div id="studio-sheet-editor" class="ws-edit">
                <label>Worksheet title <input type="text" id="studio-sheet-title" maxlength="254" required></label>
                <label>Directions <textarea id="studio-sheet-directions" rows="2" maxlength="10000"></textarea></label>
                <h3>Questions</h3>
                <div class="ws-selection">
                    <label class="studio-inline"><input type="checkbox" id="studio-all-items"> Select all</label>
                    <span id="studio-sheet-count" role="status"></span>
                </div>
                <details class="ws-bulk">
                    <summary>Set space for selected questions</summary>
                    <div id="studio-sheet-spacing" class="ws-fields"></div>
                </details>
                <p id="studio-sheet-issues" role="status" hidden></p>
                <ol id="studio-sheet-items" role="list"></ol>
            </div>
            <section id="studio-sheet-preview" aria-labelledby="studio-preview-title">
                <div class="ws-heading">
                    <h3 id="studio-preview-title" tabindex="-1">Student preview</h3>
                    <select id="studio-zoom-sheet" aria-label="Preview zoom">
                        <option value="page">Fit page</option>
                        <option value="width">Fit width</option>
                        <option value="actual">Actual size</option>
                    </select>
                </div>
                <div class="ws-pages" hidden id="studio-sheet-pages">
                    <button type="button" id="studio-prev-page">Previous</button>
                    <select id="studio-page-position" aria-label="Preview page"></select>
                    <button type="button" id="studio-next-page">Next</button>
                </div>
                <div id="studio-preview-state" role="status"></div>
                <div id="studio-sheet-viewport" role="region" tabindex="0" aria-label="Student worksheet pages"></div>
                <div id="studio-edit-on-page" class="ws-actions" hidden role="group" aria-label="Edit a question on this page"></div>
            </section>
        </div>
    </section>
    <section id="studio-ai" class="studio-panel" hidden>
        <div class="studio-section-heading">
            <h2 id="studio-grade-review">Free-response review</h2>
            <a href="#studio-ai-settings">Hints and rubric settings</a>
        </div>
        <p>Generate suggestions for the whole class using the saved rubric. Each eligible written response is sent to the configured AI model. MyOpenSTEM sends you a message when the class run finishes, even if you close this page.</p>
        <p id="studio-grade-message" role="status"></p>
        <p id="studio-grade-progress" role="status"></p>
        <div id="studio-grade-controls">
            <div class="studio-actions">
                <button type="button" id="studio-load-grades">Load ungraded responses</button>
                <button type="button" id="studio-suggest-grades" disabled>Suggest all grades</button>
                <button type="button" id="studio-stop-grades" hidden>Pause generation</button>
                <button type="button" id="studio-apply-grades" disabled>Apply selected scores</button>
            </div>
            <div id="studio-grade-select" hidden>
                <label class="studio-inline"><input type="checkbox" id="studio-select-grades"> Select all suggestions</label>
            </div>
            <div id="studio-grade-items"></div>
        </div>
        <h2 id="studio-ai-settings">AI settings</h2>
        <details>
            <summary><?= _('Course grading presets') ?></summary>
            <p><?= _('Set defaults for new assignments by gradebook category. For an existing assignment, load its category preset, make any changes, and save AI settings.') ?></p>
            <form id="studio-grade-presets" data-category="<?= (int)$assessment['gbcategory'] ?>">
                <label><?= _('Gradebook category') ?>
                    <select name="category">
                        <?php foreach ($gradeCategories as $categoryId => $categoryName) { ?>
                            <option value="<?= (int)$categoryId ?>"><?= Sanitize::encodeStringForDisplay($categoryName) ?></option>
                        <?php } ?>
                    </select>
                </label>
                <label><?= _('AI grading mode') ?>
                    <select name="mode">
                        <option value="none"><?= _('No preset') ?></option>
                        <option value="off"><?= _('Off') ?></option>
                        <option value="on-request"><?= _('Suggestions on request') ?></option>
                        <option value="automatic"><?= _('Automatic suggestions for written reports') ?></option>
                    </select>
                </label>
                <p><?= _('Automatic suggestions require individual reports submitted one question at a time. Other assignments use suggestions on request where eligible.') ?></p>
                <label><?= _('Preset rubric') ?>
                    <textarea name="rubric" rows="3" maxlength="3000" placeholder="<?= _('Evidence | 3') ?>"></textarea>
                </label>
                <label class="studio-inline"><input type="checkbox" name="attemptFloor"> <?= _('Give a substantive attempt at least 60% in grade suggestions') ?></label>
                <button type="submit" disabled><?= _('Save course preset') ?></button>
                <button type="button" id="studio-use-grade-preset" disabled
                    data-auto="<?= (int)stemStudioSupportsAutomaticReports($assessment) ?>"><?= _('Load this assignment’s category preset') ?></button>
                <p id="studio-grade-preset-message" role="status"></p>
            </form>
        </details>
        <form id="studio-settings">
            <label>Student hints
                <select name="hints">
                    <option value="off">Off</option>
                    <option value="after-try">Homework, after the first submission</option>
                    <option value="homework">Homework, during the attempt</option>
                </select>
            </label>
            <label>Teacher guidance for hints <textarea name="hintNotes" rows="3" maxlength="4000" placeholder="Ask students to locate the minimum and maximum."></textarea></label>
            <label class="studio-inline"><input type="checkbox" name="grading" <?= stemStudioCanGradeWithAi() ? '' : 'disabled' ?>> Suggest grades for ungraded free responses</label>
            <label class="studio-inline"><input type="checkbox" name="autoGradeLabReports" <?= stemStudioCanGradeWithAi() ? '' : 'disabled' ?>> Prepare grade suggestions automatically for submitted written reports</label>
            <p>The configured AI grader receives submitted report text when this is enabled. A teacher reviews each suggestion and chooses whether to apply the grade.</p>
            <label class="studio-inline"><input type="checkbox" name="attemptFloor"> Give a substantive attempt at least 60% in grade suggestions</label>
            <?php if (!stemStudioCanGradeWithAi()) { ?><p>The site administrator can enable the model for response text.</p><?php } ?>
            <label>Assignment rubric
                <textarea name="rubric" rows="5" maxlength="3000" placeholder="Correct reasoning | 3&#10;Clear explanation | 2"></textarea>
            </label>
            <p>AI grading uses this rubric for written responses without a question or part rubric. Enter one criterion per line as Criterion | points, or paste a point-based OGRE rubric. To divide a category's points among checklist items, indent each item by two spaces and start it with a hyphen.</p>
            <label>Scoring examples for the grader
                <textarea name="gradingExamples" rows="4" maxlength="6000" placeholder="Question or part, sample response, awarded points, and why."></textarea>
            </label>
            <p>Use examples you have approved and remove student names. The grader uses them as guidance for similar answers.</p>
            <details id="studio-rubric-overrides" class="studio-rubric-settings">
                <summary>Rubrics and student checklists by question and part</summary>
                <p>Leave a part rubric blank to use the question rubric. Leave both blank to use the assignment rubric. Criterion points are scaled to the part’s maximum score.</p>
                <p>Students see the checklist before they answer. Enter one item per line and leave out solutions. A blank part checklist uses the question checklist or the default writing guidance.</p>
                <div id="studio-rubric-questions"></div>
            </details>
            <p>When you request a suggestion, the response text and rubric are sent to the configured model. You choose which suggestions to apply.</p>
            <button type="submit">Save AI settings</button>
        </form>
    </section>
</div>
<?php require_once '../footer.php'; ?>
