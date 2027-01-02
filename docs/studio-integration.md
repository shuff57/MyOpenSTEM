# Check a combined Studio installation

Use a disposable local app with the matching schema, a **new** database and a unique loopback port. The full exercise writes a personal draft and a worksheet in the fictional class from [the UI fixtures](../tests/ui_seed/README.md). Do not point it at a shared site. The reset script in that directory targets its own fixed Compose project and erases that database. Use the fixture inputs in your isolated stack instead.

## Keep saved pictures stable

1. Work outside the checkout. Copy the complete current `img/studio` directory, including the lock file, historical images and illustration sources. Keep a clean backup. Leave the site's question image storage in place. Applied edits and uploads refer to that separate storage.
2. Check the verSHion revision in [the pin](../deploy/nas/figures/revision). Follow the [figure package instructions](studio-figures.md) to build or verify a matching package. The Studio editor uses the native executable under `/opt/vershion-figures`. The optional document converter has its own runtime. Ordinary editing, checking and paper export need no model provider.
3. If testing a [private reader overlay](studio-bookshelf.md), verify it against the exact base and revision that created it. Only copy its complete `studio` directory into an isolated app. Keep the manifest, reports, curriculum, teacher materials and staging directories out of source control. You can test this integration with the synthetic fixture in `tests/test_studio_bookshelf.py`.
4. Run the following in the app source directory, with `STUDIO_TREE` set to the private copy and `FIGURE_RUNTIME` to the unpacked package. The second check regenerates the catalog in temporary storage and compares it to the copy. The web process must be able to read all of the files and execute the renderer.

```sh
umask 077
python3 -B util/studio_figures.py check --studio-dir "$STUDIO_TREE"
python3 -B util/studio_figures.py check --studio-dir "$STUDIO_TREE" --runtime "$FIGURE_RUNTIME"
node tests/stemstudio_figure_runtime.mjs "$FIGURE_RUNTIME"
```

A figure refresh replaces the editable generator descriptions and adds new image IDs in `figureImages`. A reader refresh replaces the section index and selectable shelf entries. Both must retain old pixels and source files. Do not reconstruct a library by copying just the visible picker entries. Verify unchanged original PNGs and historical `sources/` files, try an older saved draft, then check that a new selection can be edited, applied and reopened. In particular, verify any positioned answers against the original image. If validation fails, restore the complete prior tree and its matching runtime together.

## Run the synthetic checks

Use PHP 8.4 with the app extensions, GD and PDO SQLite, Python with Playwright Chromium, Node, and Poppler. Run the PHP commands in the disposable app with a writable local `assessment/qimages`. Set `PRIVATE` to an existing private directory outside Git and use new output paths for each run. Set `ROLEPW` in the environment to the local fixture password and `STUDIO_ORIGIN` to the exact `http://127.0.0.1:PORT` origin. Enable the app's local JavaScript assets. Keep browser requests local. The full-path test requires untouched draft and worksheet revisions on the fixture assignment. For the intercepted browser tests, run PHP and Python against the same source tree and catalog. The full-path test can use a private overlay on the site.

```sh
umask 077
php tests/stemstudio_worksheet_figures.php
php tests/stemworksheet_export.php
node tests/stemstudio_templates.mjs | php tests/stemworksheet_starters.php
php tests/stemstudio_figure_render.php
python3 -B tests/stemworksheet_browser.py
python3 -B tests/stemstudio_editing.py
python3 -B tests/stemstudio_draft_integrity.py
python3 -B tests/stemstudio_activity_preview.py
python3 -B tests/figureviews_browser.py
python3 -B tests/stemstudio_figure_roundtrip.py --output "$PRIVATE/figures" -- php tests/stemstudio_figure_bridge.php
python3 -B tests/stemstudio_integration.py "$STUDIO_ORIGIN" "$PRIVATE/worksheet"
pdfinfo "$PRIVATE/worksheet/student.pdf"
pdftotext -layout "$PRIVATE/worksheet/student.pdf" "$PRIVATE/worksheet/student.txt"
```

## Checklist grading for free responses

Written responses in the assessment player show a short response checklist. In **Assignment studio → AI settings → Rubrics and student checklists by question and part**, enter one student-facing item per line. A blank part uses the question checklist. If neither is set, the player shows default guidance. Review student checklist drafts separately from scoring rubrics and keep solutions in the rubric.

The configured grading model returns a verdict and response-specific feedback for each requirement. MyOpenSTEM totals the points using the rubric weights and Ogre's verdict rules. A small omission or isolated slip earns 85% of a requirement, incomplete work earns 60%, and follow-through from an invalid premise earns 50% where there is evidence for the requirement. An invalid method, missing work, or incorrect work without meaningful evidence earns zero for that requirement. A second check confirms whether weak responses contain a substantive attempt. [Ogre checklist source](https://github.com/shuff57/O.G.R.E-OllamaGradingRubricEvaluator/blob/3fbf221d265ca39032233c0fa5c7da48a8912656/rust/crates/ogre-core/src/grading/checklist.rs)

Use `Category | points` and indent its checklist items by two spaces. For example, a four-point category with `  - Interpret the spread` and `  - Compare consistency using the data` gives two points to each item. To divide the category unevenly, add a relative weight to every item, such as `  - Interpret the spread | 3` and `  - Compare consistency using the data | 1`. Plain rubrics with one scored criterion per line still work. Add teacher-approved, de-identified answers and scoring explanations under **Scoring examples for the grader**.

The grading queue sends up to five responses for the same question part and rubric together. Each response includes its own rendered version and worked answer, when available. When at least five suggestions using the same rubric are ready, **Check consistency for this part** compares how similar evidence was scored and requests a second opinion on flagged responses. The grade review shows a second opinion alongside the first suggestion. Choose which one to use before applying the grade.

The **Give a substantive attempt at least 60% in grade suggestions** option applies Ogre's attempt minimum to that assignment. It starts off for existing and new assignments. Teachers can edit both the proposed score and feedback before applying the suggestion. Grading uses the existing response-text permission and sends the rendered question, written answer, scoring rubric, and worked answer when available to the selected grading provider.

Open an individual assignment question's **Question Settings → Free-response grading** to set its rubric, student checklist, grading guidance, and strictness. Standard awards 85% for a small slip and 60% for meaningful incomplete work. Stricter uses 75% and 45%. More forgiving uses 95% and 75%. These rates apply to the written parts of that question, including parts with separate rubric overrides. MyOpenSTEM keeps the rubric weights, full credit, invalid-method rules, and assignment attempt minimum when scaling suggestions.

## Move between editing and preview

Open **Worksheet** and choose **Load questions or open a file** to start or replace a copy. Open a question to edit it. The preview follows its printed number and page, including when an earlier item is excluded. The move buttons use the position in the full list. **Undo** and **Redo** are available during the current editing session. Use **Save worksheet** to keep a private copy with the assessment.

On a phone or tablet, switch between **Edit** and **Preview**. **Show on page** opens the selected question. Choose a page above the preview or a question number below it to return to editing. Use **Fit page** for pagination, **Fit width** for reading, or **Actual size** to inspect details.

Open **Print & export** for student copies. **Teacher files** contains the key and editable files. If a picture answer needs review, choose the review button to open the flagged question and version. Check each flagged version before printing all keys. The letter on the Word and verSHion buttons identifies the single version they export.

## Inspect the result

- Use **Preview as student** on a location, comparison or plant cell activity. Check keyboard selection, clearing the response and returning to the draft. Preview responses are temporary. If the local activity script cannot load, Studio labels the preview as static and points to the practice controls. The assignment link opens the assigned version. Include `assessment/libs/figureviews.js` with its PHP library when updating the app.
- After **Check draft**, choose **Review questions**. For location and comparison activities, inspect each picture at full size, including descriptions and small print. Studio checks for known answer labels before converting PNGs from either the ordinary image picker or an activity file. It also checks activity pictures before adding the draft to an assignment or library. Other pictures need your confirmation. An edited or re-encoded picture can still contain answers. This check resets when you edit or check the draft again.
- To repair a flagged picture, make a student copy with answers hidden. Reimport the comparison or place the target again on the new image. Studio keeps the original picture and target positions together, since a new rendering can move features. Review any previously assigned copies separately.
- From the assignment menu, open **Assignment studio**. Edit a figure in **Build assignment**. Compare the proposal with the current picture, apply it, and update **Image description for students**. A color change can also make the old description inaccurate. Check the prompt and grading settings yourself. Studio does not infer new answers from artwork.
- In **Worksheet**, compare the source, selected rows, order, versions, response space and point totals. A missing image or unsupported interaction needs a paper replacement or an explicit exclusion. Check each version in the preview. Use **Edit figure** on one version, check its description and key, then confirm the other version and saved draft are unchanged. Try **Cancel** and **Undo**.
- Review descriptions from a learner's perspective. Include labels and spatial information without interpreting a graph or identifying the answer. The test uses measured positions to check description fidelity across formats. Exact coordinates can turn estimation into a different task. Have an instructor review the equivalent activity before using a measurement item with learners.
- **Print student sheet / PDF** can print every version. Keep browser headers and footers off. Check the actual output for tags, reading order and image descriptions. The test requests tagged PDF from Chromium. Plain extracted text omits the pictures and their descriptions. **Student DOCX** uses the version shown. Reopen it in a word processor to inspect equations, artwork and page flow.
- Download **Teacher key DOCX** with a different version selected. Check the version, point totals, headings, equations and manual review flags. Confirm that unselected questions and other versions are absent and that the student file contains no answers.
- Treat every file under **Teacher files** as private, including the editable JSON and verSHion package. The key should be labeled on each page and match the selected order. Use **Editable worksheet JSON** to retain every version, excluded row, layout and embedded image. The verSHion package exchanges only selected rows in the current version. Open the test in a verSHion build with [MyOpenSTEM worksheet support](worksheet-export.md#open-the-package-in-vershion). Check the writing rows, space style, matching order and page breaks. Older readers can reset those settings. The figure renderer pin is independent of the desktop reader version.
- Reopen the editable worksheet in a new session, download it again and compare the parsed JSON. Check that assignment questions, attempts and grades have not changed. Dispose of the test stack and private outputs when review is finished.
