# Native teacher imports

Assessment Studio keeps question authoring, rubric review, and worksheet layout in MyOpenSTEM. These imports use the existing question editor, grading queue, and worksheet storage.

| Source | Where to use it | What comes in |
| --- | --- | --- |
| DAD | **Assessment studio → Build assignment → Open a DAD question file** | A marked-up DAD question file fills the native question editor with its type, description, Common Control, prompt, and solution. Review and save it from the editor. |
| OGRE | **Assessment studio → AI settings and grading** | Paste point-based rubric text into the assignment, question, or part rubric field. Criterion names and descriptions are preserved. Fractional points are converted to equivalent integer weights when the native rubric can represent the same ratio. Convert percentage-weighted rubrics to points before pasting. |
| verSHion | **Assessment studio → Worksheet → Open MyOpenSTEM or verSHion worksheet** | Open a JSON question bank or single-exam package. The editable worksheet keeps exam question order, supplied points, answer text, TeX equations, and embedded PNG or JPEG figures. Use MyOpenSTEM’s print view or DOCX download. **Download verSHion package** provides a portable copy. |

The verSHion import creates a worksheet layout. Use the native question editor for changes to online scoring. The worksheet starts with the package’s questions and uses MyOpenSTEM’s print layout.

## AI question composer

Open **Assessment studio → Build assignment**. Choose **New questions** to draft a set, or choose a draft question under **Work on** to revise it. For new questions, **Question type**, **Difficulty**, and **Graph or figure** default to **Let AI choose**. Choose **Radian trig graph** as the question type for a graph students plot on. Use **Graph or figure** to select a reference image such as the wave graph.

Ask follow-up questions or request changes before using **Add to draft** or **Use revision in draft**. The conversation stays in the open Studio page. **Save draft** saves the questions you accepted. **Check and preview** verifies the draft before you add questions to the assessment.

## Vendored source

- [DAD question parser](../includes/vendor/dad/momformat.php) comes from `engine/momformat.php` in D.A.D at `5a210ebf3b2030af1dc926609abde461ac4e9063`. The parser uses the engine’s GPL-2.0-only license. MyOpenSTEM adapts its parsed fields for the question editor in [dadquestionimport.php](../includes/dadquestionimport.php).
- [OGRE point rubric parser](../includes/vendor/ogre/rubric-text.php) adapts the point-based format from `ogre-desktop/src/lib/rubric-utils.ts` at `6a8c0853cee827c9aba66f34432ce6ffb6c1dd99`. MyOpenSTEM converts those points to its own rubric weights before saving.
- [verSHion worksheet package reader](../includes/vendor/vershion/worksheet-package.php) adapts the package, document, and media handling in `src/formats.rs` at `62265c89be5876162f9a3f2b6428035ca9e2375a` under the [MIT license](../includes/vendor/vershion/LICENSE).

Run `php tests/stemstudio_tests.php` against a configured install to check the import mappings and the existing Studio workflows.

The staging rehearsal saved a DAD question through the native editor and saved an OGRE rubric with fractional points at the exact equivalent 3:5 ratio. The pilot’s existing trig and science package opened as six worksheet questions with four source diagrams, survived reordering and reopening, and exported to DOCX and back to a verSHion package with figures embedded.

## Building an assignment

Choose **Create in assignment studio** on a new assessment or open Studio from an existing assessment. Use **Build assignment → Templates & figures** to search the scored starters, browse figures, or narrow bookSHelf results by course, chapter and section. Learning objectives open editable explanation prompts with two-point rubrics. A figure can start a question with graded fields or an explanation asking for evidence.

### Place answers on a figure

1. In **Templates & figures**, choose **Figures** under **Browse** and select a drawing. Use **Hide answer labels for students** when offered and check the student copy. Choose **Place answers on figure**. You can also start from a bookSHelf course image. The first course question fills in an empty library destination while preserving a selection you already made.
2. For your own artwork, use **Figures → Use my image…**. Remove names, solutions and private details before uploading a PNG, JPEG or WebP up to 4 MB and 16 megapixels. **Upload image** saves a student copy even if you cancel the question later. Studio places the fields on this saved image. The underlying pixels stay fixed.
3. Write the question and describe what students need to see. Give each field a correct answer, optional directions and points. Numbers start with zero absolute tolerance. For expressions, list the variables. For short text, choose whether capitalization must match. You can add alternative spellings after adding the question.
4. Select a position on the picture, drag the marker or enter percentages. Use the arrow keys to move a marker and hold Shift for larger steps. **Add field** supports up to eight mixed answers or 26 short text labels. Fractional points must add up to a whole question total.
5. Check for answers in the picture and description. Choose **Preview as student**, then **Back to editing → Add question**. Revisit the key if you change the diagram. For example, when a graph scale changes, the correct reading may change as well.

Students can choose **Move answer fields below the image** or **Move answer fields onto the image**. On a crowded picture Studio starts with numbered locations and a list of fields. On imports with two columns of blank boxes, compare each position with the original before approving. Where Studio offers **Review alternate microscope names**, check the pointer and the part name together. Accept only terms you would grade as equivalent. A retry on the same page keeps the chosen layout for that question.

### Edit and check the draft

- **Insert figure** attaches artwork to an existing question. Edit verSHion parameters or bookSHelf text and colors, apply the change, and update the description and answer key. Static images support overlaid answer fields. Check that the artwork and description do not reveal the answer.
- For a number, text or expression, click the artwork or enter percentages. Studio supports up to eight mixed parts, 12 text or written parts, or 26 short labels on one diagram. Place all the short responses or leave some below the image. Students can type, drag a label, or select a label and click the field. With a keyboard, select a label, focus the input and press Enter. Drawing questions grade points, lines, segments and vectors on a unit grid from −10 through 10.
- To remove answers from a verSHion figure, select **Hide answer labels for students** when offered. Inspect the picture and its description. If Studio cannot verify a saved student image, reopen the settings and use **Apply figure changes**. A teacher can also deliberately choose a labelled reference for a question about a different feature.
- For a reference picture without answer fields, students can choose **Enlarge figure**, pan with the arrow keys and press Escape to fit the picture again. **Show description** displays the same description available to screen readers. Check that the description explains what students need to see without supplying the answer.
- For fixed questions leave the variant list empty. For randomized numeric questions include `{{value}}` in the prompt and enter 2–40 distinct value,answer pairs, one per row. Online attempts use the native question seed. **Worksheet → Create versions with keys** creates 2–8 student sheets followed by keys. Pairs cycle in row order, so short lists repeat. Fixed questions stay the same.
- **Import worksheet** accepts PDF, DOCX, JPEG, WebP and PNG up to 20 MB, 20 pages per pass and 100 questions per draft. The configured drafting model receives page images. The importer requests missing keys and independently checks supported arithmetic, rational expressions, linear equations, polynomial expansions and derivatives, geometry, special angles, summary statistics, probability, unit conversions, selected physics and chemistry relationships and conservation of atoms in simple equations. Other imported answers need teacher approval. Review warnings for missing content, source crops, illustrated options, changed point totals and manual grading. Compare every prompt with the original because key checks cannot verify transcription.
- Look for **Use randomized number practice** or **Use randomized line practice** on an imported question. Compare the original with the example versions and check the grading rule. Students may receive the same version by chance. Turn off practice to edit the original. A line question then returns to teacher grading.
- When Studio proposes a grid from an image, compare the original grid, axis bounds and tick marks before approval. Only approve a blank grid with one unit per square on both axes. In **Check and preview**, try a correct answer and a near miss. For a line, check whether the directions require a point on the y-axis. If the grid differs, keep the original picture and review the question manually.
- If an image is missing or cut off, choose **Crop from worksheet** on the question. After reopening a draft, select the original PDF or an image again. For a Word document, use the converted preview while available or supply a PDF or screenshot. The server renders the selected PDF page without an AI call. Zoom and drag over the figure or enter pixel coordinates. Check the preview, add a description and choose **Use crop**. The static image replaces the figure. Reposition any answer fields and review the question again before assigning.
- After a timeout choose **Check latest import**. Append a completed result or use **Recover unfinished questions** to keep a partial result. If a list of pages is available, check the saved range and use **Select remaining** to fill in the next range. Verify the file and start the next import yourself. Check for duplicates and review recovered questions before assigning. Each new import replaces that teacher’s recovery copy for the assessment. The original upload is temporary. Converted question images remain in the site's question image store. Use materials appropriate for the configured provider and avoid student-identifying information.
- Save, check and preview, then add the checked draft. Use **Student preview** and **Set dates and availability** to finish. The existing restrictions on assessments with attempts still apply.

## Reproducing the checks

Run these from the project root against a configured disposable installation with the normal database and writable question images. The replay writes question images and requires a local copy of the verSHion Round 61 Sonnet full-corpus documents directory.

```sh
node tests/stemstudio_templates.mjs | php tests/stemstudio_builder.php
php tests/stemstudio_replay.php /path/to/sonnet-full-corpus/documents
```

The strict replay renders all 353 questions across 45 pages after simulated teacher approval. All 119 figure specifications reopen. One statistics question now gives each of the two percentage blanks in its shared prompt a separate written response. Review the point split before assigning it. The replay does not call a model or measure extraction accuracy. The upstream harness lives in the verSHion checkout under `tests/worksheet_banks` and `tests/page_rebuild`.

The original catalog uses verSHion revision `62265c89be5876162f9a3f2b6428035ca9e2375a`. To refresh with Python, Beautiful Soup and Playwright Chromium installed, run `python3 util/studio_catalog.py deploy/nas/vershion-runtime/vershion /path/to/bookSHelf/docs`. Then run `python3 util/studio_illustration_controls.py` to measure which labels and colors change the saved image. Keep the generated catalog, PNGs, editable sources and `img/studio/illustration-frames.json` together. Existing questions may still reference older images.

To verify the measurements without changing files, run `python3 util/studio_illustration_controls.py --check`. With PHP, Pillow and Playwright Chromium installed, run `python3 tests/stemstudio_illustration_catalog.py` to edit and reopen every source illustration and the three native science diagrams. This local browser test checks that each edit changes the PNG while preserving the answer fields and keys.

### Working with longer assignments

The library has 774 starters across 19 subjects. In **Templates & figures**, search for a course or objective, then narrow the list by **Subject**, **Question format**, **Unit**, **Topic** or **Difficulty**. The searches **Algebra I**, **Integrated Math 1** and **IM1** find the same course. If the artwork catalog fails to load, you can still search the question starters. Retrying the catalog keeps the current search.

Every subject includes graded tables on at least two topics, answer fields on at least two different diagrams, a multipart question and a randomized question. Across the library, 103 starters use interactive figures. Of those, 51 have a total of 93 fields on the artwork. There are 49 tables with 301 response cells and 99 multipart questions. These groups overlap. Try **The missing input and output** for a function mapping, **Classify triangles by angle** for a table with calculations and choices, or **Read a titration curve** for an equivalence point and a calculation. Edit the prompt, figure and key in the draft. Selecting a starter again gives you a fresh copy.

The library includes 324 individually authored questions and 450 practice questions built from 50 quantitative relationships, each with three choices of unknown and three difficulty levels. Choose **Randomized numbers** to find 481 starters with four versions each. For example, **Layers of lake sediment** varies the number of years and the corresponding layer thickness. Check **Randomize values per student** on numeric questions to see which inputs and answers will vary.

The draft saves to the server as you work. Check for **Saved** before leaving. A concurrent edit in another tab blocks a stale save. Undo and redo apply within the current tab and reset after adding questions to the assignment. Drag the outline to reorder questions, or use the move buttons. Select a field to update the student view. Drag an answer marker to reposition it or enter exact percentages. Choose **Check and preview** before adding the full draft.

Use **Import specific pages** to bring in part of a long PDF or Word document. Enter the first page alone to retry a single page. Each pass appends questions. Remove duplicates and check numbering before assigning. Keep the original for comparison. Word files use a temporary PDF preview. After reopening a draft you can select a local PDF or image to compare again.

Open **Worksheet review** and choose **Review first issue**. Filter by missing keys, prompts, pictures, grading settings or manual grading. Use **Go to field** to reach a particular answer, **Next issue** to continue and **Back to list** to see what remains. Use **Ctrl+Enter** or **⌘+Enter** in a question to reach the review controls. Press **Escape** there to go back to your field. Each matching pair and each graded graph setting has its own entry. A single question may contain many fields. A populated key may still need review. The labels distinguish automatic checks of the answer from comparison with the original page. Verify the directions, labels, measurement units and point total yourself.

When several blanks appear in a shared prompt, choose **Review 2 shared blanks together** (the count varies). Compare the printed blanks with the parts already present. Link a blank to the part that asks for it, add a written response for additional work, or mark ungraded workspace. Each linked part can be used once. Adding written responses here requires confirmation that you will grade them manually and divide the current total evenly. Choose **Use reviewed responses** and check the result. To give different weights or enter new automatic keys, resolve the blanks individually.

Keep **Live preview** on. In the student view, try a correct response, then a mistake and a blank. Choose **Check trial score** to test automatic credit. **Reset response** clears the practice attempt. Manually graded work stays separate. Trial scoring does not submit a student attempt, change grades or ask a model to judge a word answer.

Try the student controls for matching, expressions, chemical equations and questions that count only the best results. For a best-of question, the trial shows the pooled grade. **Check and preview** tests typed keys, blank responses, incorrect responses and the listed alternatives. For a table it identifies the row and column of a failed grading check. You can still try your own examples before assigning.

If a replacement fails before saving any questions, choose **Check latest import**. Studio identifies the failed file and the previous file separately. Use **Append previous upload to this draft** or **Recover previous unfinished questions**. Once the new upload saves questions, its own checkpoint becomes the recovery copy. Selecting all pages and entering the equivalent page range refer to the same selection. Retrying missing keys keeps the earlier checkpoint if the retry fails.

### Editing a textbook figure

For a measurement, compare the student description with the picture. Studio updates a generated description when the readings change. If you supplied your own wording, edit it to match or choose **Use description from readings**. Include the units. A color change alone keeps your description. Check the meaning of any custom text yourself, especially when it combines several quantities.

Open the related CHEM 11 starter. Change a reading or a property and compare it with the student picture. Where the original starter and keys still match, Studio can show which answers would change. Review them before selecting **Update these answers with the picture**. If you keep your own answers, test them against the edited picture. A change that needs review stays flagged even after a successful preview or trial.

Review the description after each edit. Changing a compound name can require a formula change too. Check the atom counts and both spellings. **Revert edits** returns to your saved settings. **Reset to textbook** restores the published settings for comparison. Replacing the artwork or removing it can also require a new answer check. Students receive the saved picture and the question controls. Your editable settings and original crop stay in Studio.

### Checking printed points

Check the total and the shares against the paper when Studio flags the printed points. The two page readings may disagree, or a section rule may be unclear. The total for a question must be a whole number from 1 to 9,998. A table can be worth one point even when it contains several blanks.

For individually weighted parts, choose **Balance part points**. Enter the shares you want to keep, or check **Keep** beside existing shares. Choose **Split rest** to distribute the remaining points among unchecked parts. If the shares differ by 0.01, the earlier parts receive the extra hundredths. Check the total and choose **Apply**. Closing the dialog without applying leaves the original weights intact. **Undo** restores the previous distribution.

### Resolving missing answers and grading choices

For a balancing equation, open **Review coefficients**. Check the reaction, printed coefficients and the proposed changes by formula. If the worksheet gives 4 H₂ in place of 2 H₂, the missing coefficients in 4 H₂ + ___ O₂ → ___ H₂O are 2 and 4. **Use balanced coefficients** changes only the listed answers. The original worksheet reference stays available for comparison. Check the point shares, try the student fields and approve the revised question. **Undo** restores the previous answers. If the printed values disagree or the formulas have no unique whole-number balance, correct the prompt or use a written response.

After a student starts, **Copy to new draft** creates a separate, unapproved copy. Changing its answers leaves the assigned version, printable key and previous grades intact. Use a new assignment to give students the revised problem.

For a saved set of numbered diagram questions, choose **Restore printed labels** when offered. Compare the original page with the saved diagram, check the directions and describe the image without giving away an answer. Match each printed number to the suggested private reference and check both confirmations. Restore the labels, then check the student view. The questions retain their individual points and written grading. You can undo the change. Restoring a number leaves the answer for review.

When reviewing a label such as “Leaf (blade),” decide which names identify the part by themselves. Exact text grading accepts the full phrase. Use **Also accept** for each shorter name you want to allow. The two optional spellings start unchecked. Changing the text clears that choice. Leave a qualifier such as a location unchecked if students need the full name. Test a correct label and a label from a different position before assigning.

Text answers attached to a diagram keep their literal symbols when you place a box, move it or return to the list. If a previous diagram key relied on a multiplication sign being changed to an asterisk, enter both spellings explicitly. Algebraic expression boxes still accept multiplication notation. Previously assigned questions keep their saved grading settings.

For imported algebra, open **How this expression is graded**. If the format matters, read the proposed student directions before choosing **Require a reduced fraction** or **Require combined terms**. The latter requires powers and accepts the combined terms in any order. Try an equivalent answer in the wrong form as well as a correct answer. Choose **Free response** when you need to judge a step or notation the automatic check cannot distinguish. The reference stays private.

For example, when simplifying 3x + 2x − 3, try both “5x − 3” and “−3 + 5x”. Each should earn credit. A copy of the original sum should score zero. **Require combined terms** adds the grading direction to the student prompt. It works for supported integer polynomials in x and y with one variable per term. Use a single zero when all terms cancel.

For a supported linear equation that allows a fraction or decimal, an exact answer of 2.25 also accepts 9/4 and 18/8. A rounded answer cannot earn credit. A direction asking for a reduced fraction is stricter. When a question requires a specific approximation or a worked method, review the grading rule and try the answer before assigning.

For a function question, check what the student has to substitute. If `f(t) = t² + 1`, asking for `f(2)` calls for a number. Asking for `f(2x)` calls for an expression. On supported worksheet imports Studio accepts both `(2x)² + 1` and `4x² + 1` and checks the variable and every coefficient exactly. In **Live preview**, try the grouped form and choose **Check trial score**. Repeat with a nearby wrong answer. A different variable, a rounded coefficient or an expression with a variable in the denominator can change the answer or where it is defined.

This grading rule covers one variable and powers up to six. Use whole numbers or exact fractions for coefficients. Finite decimals up to six places are accepted. Very long answers and expressions with large intermediate values may exceed the checker’s limits. Use written review if your question requires a different form or a method.

Some previously imported answers return to review when an older check cannot establish the final result. Reopen the saved import to reuse its text and figures. This recheck runs locally. An explicit teacher approval is preserved. A check for missing keys is a separate action.

Studio can flag more than one request in a single field even without printed answer lines. Check numbered calculations and pairs of measurements such as area and perimeter. Give separate answers their own parts. A teacher can still approve a combined response when one answer covers the task.

Changing an imported written question to a text answer reuses its single writing space. Blank work grids and reference examples stay visible. When a quoted example contains an underline of its own, open **Keep an example for reference** in the printed blank review. Check where the graded question starts. Confirm that the example needs no answers, then choose **Keep one graded blank**. The last blank keeps the existing key and points. Review the result before approving, or choose **Undo**. Studio never makes this choice automatically.

Choose **Check the reference to another page** to find a missing diagram or fact in a question or part. Bring the required information into the question and check that students can answer it without the other page.

For percentage conversions that request an ordinary fraction, the student can enter an equivalent reduced or unreduced fraction with up to nine digits in each term. A decimal alone earns no credit for that format. Check any request for lowest terms or another special form before assigning. Check case-sensitive answers closely, especially when uppercase and lowercase alleles have different meanings.

When a blank appears in a shared prompt, decide which response belongs there. In **Resolve a shared blank**, link it to an existing part, add a separate field or mark it as ungraded workspace. If the blanks serve different purposes, choose **Review … shared blanks together**. Check the highlighted text, the destination of each answer and **Proposed part points**. Adding written responses here requires accepting the new shares and grading those answers manually. Choose **Use reviewed responses** when ready.

If several blanks all need the same kind of new field, choose the option for all of them. To keep a one-point question at one point, choose **Divide the current total evenly** and **Apply to all shared blanks**. Keeping existing part points can raise the total. Supply every new automatic key and review the student view.

When several printed blanks share one numeric, expression or short-text answer, choose **Separate the printed blanks**. Check the highlighted blanks, choose the one that owns the answer under **Keep the current key and settings for** and use **Split into separate answers**. The other fields start empty. Fill them and check the point split. For a blank inside a part, only that part’s points are divided. Studio supports up to eight mixed parts, 12 text or written parts, or 26 short labels on a shared diagram. For a question with pinned answers, randomized values or an ambiguous reference, edit the prompt or choose a multipart or written response yourself. Use **Undo** to restore the original.

If one part refers to its own printed question number, open **Check the other parts** and choose **Rewrite with context…**. Use **Source part** to pick the intended part, then select only the givens students need. Check the revised wording before choosing **Apply prompt**. The chooser shows public prompts and leaves out private keys. If Studio cannot identify which parts belong together, check the worksheet and edit the prompt directly.

An earlier question may appear elsewhere when the assignment is shuffled. Choose **Select reference in prompt** and replace the reference with the information students need. When the source page and exercise number identify one prompt, open **Check the related student prompt** and choose **Rewrite with context…**. Select just the givens in the earlier prompt and choose **Insert selected text**. For a native table, use **Select table facts** to choose a printed row or highlight the relevant details, then choose **Insert selected givens**. The choices exclude the answer cells. Edit the resulting sentence, keep the answer blanks and choose **Apply prompt**. Check the original page for any figures, then verify the answer and points before approving. **Cancel** leaves the draft unchanged. **Undo** restores the earlier wording after applying.

If a follow-up is attached to the last written blank, choose **Separate a follow-up in Part …** when offered. Select its first line, keeping any unit with the original blank. Compare the two prompts and their point values. Choose which one keeps the existing reference answer and press **Separate responses**. Only the last part’s points are divided. Check both written answers, resolve any references to another question and add a drawing space if the student needs one. **Undo** restores the previous layout.

For conflicting decay notation, use **Check the atomic number and symbol** to reach the teacher reference. Compare it with the source before correcting it.

For a mean, median, range or mode, check the number of observations, negative signs, repeated readings and any exclusions. Sort the values before finding a median. If two values tie for most frequent, a single choice might omit a correct answer. Check for equivalent options such as 0.5 m and 50 cm.

For standard deviation, tell students whether the readings are the population or a sample. A sample uses a divisor of n − 1 and a population uses n. Specify any rounding in the prompt. If an older saved answer fails these checks, Studio keeps the answer for review and removes the automatic check. Correct the question and try the answer before approving.

For a simple written question with a numeric reference, Studio may offer **Grade angle as a number** or **Grade a measurement**. For two or more eligible questions, open **Review numeric grading**. Check each prompt, picture, number, unit and accepted range. Choose **Use number and continue** or **Keep written and continue**. Under **Review choices**, apply the selected changes together. The new grading needs your approval. Undo reverses the group.

A field with **Required units** normally accepts equivalent measurements. When the spelling itself matters, select **Require this exact unit symbol** under **Units and precision**. For example, with `mL` selected, `65 mL` earns credit for a 65 mL answer, while `65 ml` and `0.065 L` do not. Clear that option to allow equivalent measurements again. There are 21 supported symbols. A compound unit uses the ordinary measurement rule.

A number-only field with units printed beside the blank takes just the number. For angles, check whether the degree sign is already printed. Check the final directions after changing a field. Studio flags conflicts with instructions added by its conversion tools. Read any instructions you wrote yourself.

When a question has both an absolute tolerance and a significant-figure rule, choose **Use tolerance only** or **Use significant figures only**. Older published questions can show an ignored tolerance. Try a value just inside the accepted range, one just outside it and a value in the wrong units.

### Rebuilding a worksheet drawing

If an imported crop offers **Check PDF drawing**, Studio found editable paths or labels in the original file. The question still shows the source crop. Open the comparison, check the scale, letters, dashed lines and vertical labels, then apply the drawing when it matches. If the comparison fails, keep the crop or select the area again. These checks run locally. They cannot determine whether the drawing makes sense for the question.

For an original PDF, choose **Crop from worksheet** and select the whole picture with a little room around its labels. Choose **Edit PDF drawing**. Studio reads the lines and printed words locally. For a scan, a cut edge or a drawing that uses unsupported effects, you can adjust the selection or choose **Use crop** to keep the picture.

Pick a line or label in the picture or use **Drawing object** with the keyboard. Drag the selection, enter a precise position, change a colour or open **Edit points and curves**. The blue highlight is only for editing. Use **Show original** to check the shape, labels and scale. A word near the edge can be omitted and the lettering can differ from the original. Look for any printed answers before assigning. **Undo edit**, **Redo edit** and **Reset drawing** work inside the editor.

Add an image description for students. Check **I checked the drawing and its labels** and choose **Apply drawing**. Replacing a crop clears old answer positions. If you selected several matching questions, check each one. You can now place response fields directly on the drawing. When you reopen an existing drawing to make a smaller change, the fields stay in place. Check them against the new artwork and try the question before approving it.

Students see the saved picture and their response fields. The original crop and object settings stay in your editable copy. To go back to the flat picture, choose **Compare with worksheet image**. Use the assignment’s **Undo** to recover the drawing and its previous answer positions.

With the verSHion renderer installed, choose **Rebuild drawing** on an imported worksheet image. Pick a drawing type and change the settings to match the original. Try **Parallel Lines and Transversal** for angle labels or **Coordinate Grid** for axis limits, tick spacing and equations. These controls use the figure renderer without calling an AI model.

Studio compares the visible crop with a library of examples in your browser. When you see **Similar drawing**, choose **Try** to start with that example. Compare every label, scale and answer position with the original. A resemblance alone cannot establish a correct match. You can ignore the suggestion or cancel without changing the question.

Choose **Compare with worksheet** and check the labels, scale and answer clues in both images. Use **Back to settings** to make corrections. Applying the redraw clears the old answer positions and approval. Check the key, place the answers again and review the new drawing. **Compare with worksheet image** lets you restore the saved original. Use **Undo** to return to the previous draft state.

When the importer rebuilt a figure from a known region, **Compare with worksheet image** also works on that first drawing. Each question keeps its own original, even if two drawings look identical. After restoring, choose **Review scanned blanks…** when available. Check each suggested position before using it. On the editable drawing, place answers by hand because the scale or labels may have moved. A native response table already replaces a duplicate image of its empty cells.

If an angle crop omits its heading, open **Review angle directions** and read the original page. Select only the questions that use the same printed direction. Check the actual marks in each drawing, especially the position of a right-angle square. Recheck the student view before approving.

A heading that mentions both straight lines and right angles may leave the rule for an individual question unclear. If you choose to write a new condition, select **Supply my own condition**. Check that the student prompt contains it and that the answer follows from it. A square between two inner rays identifies only the angle between those rays.

For a single unknown between adjacent rays, choose **Build editable angles**. Confirm the printed values and the relationship from a mark or a stated condition. **Match orientation** suggests a direction for the rays. A picture that looks perpendicular is insufficient evidence of a right angle. Changing a given can change the key.

If the saved answer is missing or conflicts with the angle measures, compare the calculation with the source. Check **Use calculated answer** only if the relationship and the numbers are correct. **Apply answer only** keeps the existing drawing and answer position. **Apply angle drawing** replaces the drawing, so check the answer position again. **Undo** restores the previous state in one step. Review the question again before assigning.

On a flower diagram with separate ruled blanks on the left and right, check the label positions in order from the top on each side. If **Make an editable flower copy** appears, compare the numbered drawing with the original and check every answer. **Add numbered copy** keeps the original and adds an independent question. Remove the unused version before assigning so students answer once.

For a single line graph, choose **Build editable line graph**. Enter the axis limits, intervals and units. Use **Trace worksheet line** or enter the vertices in **Point table**. Use **Segment labels** for capital letters printed along a line and **Point table** for names at the vertices. Check labels, dashed guides, endpoints and each bend in **Compare images**. **Use graph on related questions** lets you select which matching questions receive the replacement. Check every selected key again. When import has already built an editable version, choose **Edit angles** or **Edit line graph** and compare with the saved worksheet image.

An editable illustration can show up to 72 grid spaces across and 46 vertically. **Make a graphing question** supports up to 40 spaces per axis. To make a graded copy of a dense graph, reduce the subdivisions only if every vertex still lands on a tick and the scale stays faithful to the worksheet.

If a plotted value falls between the grid marks, **Add missing ticks** can offer a finer scale through the same values. Review the changes and use **Undo added ticks** to restore the original scale. If tracing cannot distinguish two lines, an off-grid bend or a damaged axis, enter the points yourself. Check the vertex table against the original even after a successful trace. For suitable coordinate questions, **Make a plotting copy** makes a new response grid. **Measure an angle…** creates an activity with a protractor. Review the original and the copy before assigning to avoid asking for the same work twice. The Biology starters **Interactive 3D flower** and **From flower to fruit** let students rotate the model and choose structures.

For **Find the first trough**, **Mark the nucleus** and **Read the liquid level**, choose **Edit target drawing** to change the artwork. **Review scoring areas** opens a fresh area at the center. Move or resize it, add any partial-credit areas, and try a response before confirming. Cancel to leave the original drawing and grading intact. **Edit target areas** changes the scoring on the current drawing.

For an eligible graph question that asks for a selection and a reason, choose **Grade a choice and explanation**. Check the options and points for each part. Use **Preview split** to see the student version before **Apply split**. Students earn automatic credit for the choice. Review the explanation separately.

### Drawing a response

For written questions or individual written parts, choose **Offer a drawing instead…**. **Freehand sketch** gives students a blank canvas. **Straight lines on a grid** uses two points for each line. Set the axis limits, check the student view and add a rubric. The original diagram stays available for reference. You grade the drawing. Other fields in the same question can still earn automatic credit.

Students can draw by touch or pointer, enter coordinates with a keyboard and undo a stroke. Finish each line or clear the unfinished point before submitting. The timer can submit completed work when time expires. Check that a draft shows **Saved** before leaving. In a trial, **Reset response** also clears the drawing history.

### Answers on a shared diagram

When Studio finds possible response locations on a scan, open **Review scanned blanks…**. Use **Check position** to inspect each marker. Select **Use suggested pins** only after checking the part labels and positions. Unplaced fields stay below the image. Use **Figure applies to** to show a drawing to all parts or to a specific part.

You can place answers on a worksheet image or a rendered figure. For imported written parts, choose **Set answers by part** or **Convert written answers**. For separate questions referring to the same picture, use **Grade labels separately** when offered. Confirm each short text or number key. If a name includes text in parentheses, review what it means before selecting **Also accept** for the shorter form. The full name stays valid. Keep explanations and rubric-based responses below the figure. Check units, tolerance and accepted spellings before approving.

To keep an original question intact, choose **Make a diagram labeling copy…** when available. Check saved names or paste one name per line, then place the labels. For 3–26 distinct printed numbers from 1 to 99, **Suggest pins from printed numbers** looks for them in the image in your browser. Zoom in and compare each ring with its number, especially 6 and 9. Move incorrect pins by hand. A match does not verify a label, and the tool may decline unclear images.

Use **Place answer** to select a part. Tap the image, enter percentages, or move a marker with the arrow keys. Hold Shift to move five percent at a time. **Width (%)** accepts 12–60, with a minimum readable size on small screens. Clear it for automatic sizing. Select **Leave unplaced answers below** to keep only some answers on the image. **Move this answer below** removes one position and keeps the grading rule.

Try **Preview answer placement** before assigning. If two answer pins would print in exactly the same position, open **Check figures** and move the indicated pin. You can use the arrow keys or enter its horizontal and vertical percentages. Check that the image hides solutions and each field belongs to the correct part. On crowded diagrams students see numbered markers with the answer fields below. They can switch layouts without losing their work. A crop with answer fields still uses the original image, so changing the drawing itself requires editing or replacing the image.

### Grading a worksheet table

Review the headers, printed givens and worked examples first. Only answer cells earn credit. If a table came in as a written question, choose **Create answer cells** when available. Check the proposed positions, correct suggestions, and choose a total before selecting **Apply to draft**. Long tables split at row boundaries into cards of up to 80 answers. Each card needs at least one point. Studio keeps a supplied point total where possible, dividing it by answer count across the cards. It warns when the minimum per card raises the total. Without a supplied total, each answer starts at one point. Older imports may use a single point to mean the total was unspecified. Check the sum before approving.

Use **Edit grading** to specify a number and tolerance, accepted text or a written response. Review dropdown choices separately. **Review blank keys** or **Review unresolved keys** lists missing answers and placeholders by row and column. Enter the missing keys or deliberately assign selected cells to written review. Only use **Review rounded mass estimates** when the class uses that convention and the student directions explain it. Any change to the grading needs a new review.

A missing key or unresolved placeholder keeps the table in **Needs review**. For a word such as “unknown” that is the intended answer, choose an explicit text rule. Add alternate spellings under **Also accept**. In suggested numeric grading a listed word can be an alternative to a number. For example, “half” can count for 0.50. Number alternatives use the primary answer’s tolerance. Dropdowns allow one correct choice. A written response can have a blank reference.

When a table spans cards, **Review mass and neutron pairs** can apply your classroom convention to selected rows across the original blocks. Confirm the printed directions, read the student preview and check both cells. Keep unsupported estimates written. A rounded atomic mass is a classroom estimate. It cannot establish an exact isotope.

For an imported chemistry table, open **Review atomic values**. Compare the worksheet row, column and calculation with the original. **Use checked values** changes only the listed cells. The point shares stay the same. You can undo the change before approving the table. If the prompt asks for work, check that students can show the calculation.

If a saved key contradicts the printed data, Studio clears the approval box and explains what to check. **Saved** means the draft is stored. Choose **Check and preview** to confirm that the corrected question is ready. When a charge, isotope or rounding instruction is ambiguous, clarify the directions or use a written response.

For an imported table, the editor shows the suggested grading after Studio saves or checks the current table. While a change is pending you may see an estimate. A request for exactly two decimal places can distinguish `1.50` from `1.5`. A code such as `007` keeps the leading zeros. When a question asks for a particular unit, notation or explanation that an automatic field cannot check, the student gets a written response. Review that cell individually to choose a different rule. Approving the whole question keeps the written response.

For inferred numeric answers, check that the tolerance matches the printed precision. Formulas and charges accept standard spellings, and dropdowns come from headers that list the allowed values. For a word or name cell, the writing model proposes other correct wordings at import. The independent model must confirm each one before it joins the cell's **Also accept** list. When a student's word answer still does not match, the grading model judges whether it means the same as the verified key. The verdict is recorded and reused for every later student and every rescore. Preview, rescoring and failed calls never contact the model and keep the exact score. This needs the site setting that sends response text to the grading model (`stem_ai_response_text`). Set `$CFG['GEN']['stem_cell_meaning'] = false` to turn it off. Run `upgrade.php` to create the verdict table.

### Reusing and printing the assignment

**Reuse assigned questions** lists your saved Studio questions that are still in this assignment. Search by title or enter the displayed question number with a leading #. The copy starts in the editor with the original drawing settings. Check each key and approve the copy independently. Other teachers’ private drafts stay separate. Questions published before editable copies were stored may only be available as their native assessment versions. Later changes made in the native question editor do not update the saved Studio copy.

After adding questions, **Added questions** shows a read-only snapshot. **Copy to new draft** starts an editable copy of one question. Your edits leave the published question intact.

In **Worksheet**, use **Load assessment questions** to arrange the sheet. Review the printed title, directions, question headings and images for clues. The **Question shelf** lets you put a removed question back. Save before leaving. **Print and other exports** separates the student sheet and answer key. In the window for multiple versions, the browser print shortcut defaults to student copies. Use **Print answer keys** or **Print copies and keys** deliberately. Check the print preview for page breaks, dense tables and diagrams.

Use **Download student DOCX** for a Word handout. Check its layout in the program you use for printing. Interactive drawings become static illustrations on paper. Keep **Download editable worksheet** and **Download verSHion package** files private. Both contain the keys and can be reopened in **Open a saved worksheet file**. The file limit there is 2,500,000 bytes. Split large sheets if needed.

### Worksheet benchmark

The December 2026 run used the pinned verSHion document harness with the pilot's Claude Sonnet 5.5 drafting model, all 45 Math Round 61 pages and eight additional classroom pages from the science corpus. The sealed holdout was excluded. The first pass took 1,005 seconds across four workers. It finished 52 of 53 pages, finding 388 of 410 numbered exercises and recreating 112 of 120 required figures. The upstream 98% acceptance test failed. Fourteen pages included references. The exact math comparator supports only the seven with structured math expressions. It passed 86 of the 123 items checked. Manual comparison remains necessary for other formats, especially diagrams and tables.

Separate retries in the updated app imported all eight exercises with editable figures from the affected geometry page and the 20 numbered exercises plus five lettered blanks on the biology page. The biology diagram remained a source crop. Retries are separate from the first-pass results. The benchmark asks for transcription without generated answers. The app requests answers separately when needed. A fresh native upload of a 14-question fraction page took 6.9 seconds and verified all 14 keys. This sample does not establish a general conversion time or accuracy guarantee.

Two subsequent live runs used the same 31 documents, 53 pages, model and four workers. Each started with an empty output directory. First pass means one document import including verSHion’s built-in review steps. No separate page retries count toward these scores.

| Run | Numbered questions saved | Required editable figures | Elapsed |
| --- | --- | --- | --- |
| Baseline | 388/410 | 112/120 | 1,005 s |
| Page deadlines and coordinate correction | 410/410 | 116/120 | 937 s |
| Also accept Markdown-wrapped review JSON | 410/410 | 120/120 | 924 s |

All 410 questions in each new run rendered in a disposable MyOpenSTEM installation. The final run had no extra or duplicate question numbers. The upstream structural test passed 47 of 53 pages. Six pages included images outside the expected figure list, including a retained source crop of the biology diagram. Review these alongside the originals.

The full upstream acceptance test still failed. Of 143 referenced items on the final run, 86 had structured math references and all 86 matched the expression and directions. The remaining 57 used other reference formats that the comparator scores as failures. The other 267 exercises lacked item references. Neither numbered recovery nor figure recreation certifies complete transcription, visual fidelity or answer keys.

Run `python3 tests/stemstudio_first_pass.py BENCHMARK_DIRECTORY` to check the fixed source hashes, saved questions, trace indices and uncached report. Its exit status tests only the strict above-98% numbered recovery target (at least 402 of 410). It reports upstream acceptance separately.

For a new run use verSHion’s `tools/worksheet_banks.py` in document mode with the manifest and source references for the same pages. Use `python3 tests/stemstudio_compare.py CASES_JSON LIVE_DOCUMENTS REVIEWED_DOCUMENTS OUT_CSV` to flag prompt, label, figure and response differences for inspection. Use `php tests/stemstudio_corpus.php LIVE_DOCUMENTS` on a disposable installation to check native rendering and the approval barrier. The optional `--solve` flag calls the configured model and caches teacher-only draft keys in the input directories. Keep those directories private and outside the web root.

### Mathematical and scientific transcription

The content check uses the same fixed 53 pages. Run it locally with the private benchmark and the original council-round-61 directory. Keep the CSV private because it contains worksheet text.

```sh
python3 tests/test_stemstudio_transcription.py
python3 tests/stemstudio_transcription.py BENCHMARK_DIRECTORY ROUND_61_DIRECTORY OUTPUT_CSV
```

For a live teacher-prompt run, set the pinned worksheet harness module's `HINT` to the exact value of `STEM_STUDIO_TRANSCRIPTION_HINT` before calling its `main()`. Use an empty output directory, document mode, the same manifest, gold file, Sonnet 5.5, four workers and a 480-second page timeout. Preserve the hint alongside the report. Run the native corpus check on a disposable installation. It checks ordered prompts and subparts in the sanitized preview, grading safeguards and rendering with three seeds.

The comparator checks the persisted question text, directions, subparts, choice text and tables against 353 independently source-reviewed math items from Round 61 and 57 source transcriptions in the sealed cases file. The four supplemental statistics items count as math. The comparison preserves variable and unit case, precision, signs, grouping and cell order. It accepts equivalent math notation and whitespace. A diagram caption printed once can accompany the first exercise, provided the activity directions remain. Separate CSV statuses identify a source subtitle and a single terminal answer line rendered as a short-answer input. Missing or unresolved questions count as failures. Each subject and the overall result must exceed 98% without rounding.

| Live run | Math | Science | All |
| --- | --- | --- | --- |
| First archived import | 351/357 | 53/53 | 404/410 |
| Archived confirmation | 351/357 | 53/53 | 404/410 |
| Revised teacher instructions | 352/357 | 53/53 | 405/410 |

The teacher run took 914 seconds. It had 401 normalized matches, four additional statistics matches with the printed subtitle, and five unresolved differences. Algebra systems 13–14 included an extra heading, higher derivatives 9–10 repeated instructions and the confidence interval exercise differed in formatting, heading and choice labels. All 410 previews retained the imported prompts. The 120 required editable figures were present. The check verifies referenced media hashes but cannot establish every diagram's visual accuracy, correctness of generated answers or performance on unseen worksheets. The upstream acceptance result remains false. Its narrower content comparator and its structural rules are unchanged.

### Answer correctness and functional visual fidelity

The December 15 answer run used the saved 53-page teacher transcription and generated fresh answers with the configured Claude Sonnet 5.5 drafting model and local calculations. It did not rerun OCR. Supplied keys stay in place. Shared figures are sent once per batch with question indices and small geometry descriptions. An incomplete batch can be retried in smaller groups within a twelve-call limit. Reference answers for interest and vectors are suggestions. Only the existing independent checks can exempt a response from teacher approval.

| Review | Passed | Rate |
| --- | ---: | ---: |
| Proposed answer or rubric | 405/410 | 98.78% |
| Required editable figure | 118/120 | 98.33% |

These are assistant review results on the development set. They are not independent teacher certification or an estimate for unseen worksheets. The reviewer compared proposed results with worksheet keys where available, calculations and source diagrams. The figure review compared the saved images with the original scans for labels, markings, scale, relationships and usable blank areas. It allows cosmetic styling differences and excludes supplemental source crops. A present key or a renderable figure alone earns no credit.

The review withheld credit for cell-cycle label 4, relative dating 5 and 6, missing graph-family proof 2 and the explanation for similar triangles 8. That drawing shows four arcs instead of three at G. It and the dense slope field in differential equations 5 failed the visual review. All 410 questions rendered at three seeds after simulated approval in a disposable installation. The application independently verified 52 and required teacher approval for 358. Upstream acceptance remains false.

To repeat the review on a disposable installation, use an empty private directory outside the web root. The first command contacts the configured provider. The second replays saved drafts offline and checks the source prompts, figures, approval gate and native previews.

```sh
php tests/stemstudio_corpus.php "$BENCHMARK/live/documents" --solve-to="$SOLVED"
php tests/stemstudio_corpus.php "$BENCHMARK/live/documents" --answers="$SOLVED"
python3 tests/stemstudio_fidelity.py "$BENCHMARK" "$SOLVED" "$LEDGER"
# Review each row against the scan. Enter pass, wrong, uncertain or missing, and document the basis.
python3 tests/stemstudio_fidelity.py "$BENCHMARK" "$SOLVED" "$LEDGER" --score
```

Keep the solved drafts and ledger private. Scoring checks the source and candidate hashes and the fixed denominators. Only documented passes count. Both rates must exceed 98% before rounding. Run `python3 tests/test_stemstudio_fidelity.py` for mutation tests and `php tests/stemstudio_keys.php` for the offline model contract.

### Independent answer verification

The verifier first applies local arithmetic, algebra, chemistry and measurement rules. For example, it checks compound interest by accruing one period at a time independently of the closed-form key generator. For supported figures and statistics problems it computes facts from the drawing data or observations, then compares the proposed answer with those facts and the source.

For remaining questions, a separate model solves a student-facing copy without receiving the proposed answer. With the primary Terra route, Terra drafts and the configured independent model solves. Each addressed response must pass its own comparison. The solver receives the rendered student figure without hidden geometry names or private crop metadata. A separate comparison checks the two answers and, for figures, the original scan. Disputed cases can receive another blind solution using the source detail. More specific graph checks can resolve outstanding cases with calculated landmarks. The pilot used Claude Haiku 5.5 for the blind solution and Sonnet 5.5 for drafting and comparison. These are separate models from the same provider and can share mistakes. This check is neither a formal proof nor independent human validation.

Model verification requires the supported worksheet model pairing or two distinct configured Claude models, plus a server signing secret. It permits up to 32 additional requests per import, stopping new requests after 420 seconds or a throttle signal. This adds latency and model usage. Unresolved answers stay available for teacher review. The server signs the complete question, excluding UI status flags, and validates the signature again when saving or compiling. Editing a key, prompt, part or diagram invalidates the check. Separate source warnings still require approval.

The December 15 test reused the frozen 410 draft questions and proposed answers from the fidelity review. The first full verification run confirmed 400. A fresh run with the proportion check supplied the inputs to the final analytical graph stage. That stage checked every remaining eligible graph without changing any proposed key. The original source scans, ledger and answer hashes were held fixed. The final score gives credit only where the prior review passed the answer and the new independent check succeeded.

| Measure | Result |
| --- | ---: |
| Local checks | 73 |
| Computed facts with AI comparison | 18 |
| Blind solutions with AI comparison | 303 |
| Blind solutions requiring reconciliation | 11 |
| Total positive checks | 405 |
| Previously uncertain answers excluded | 3 |
| Confirmed independent verification | 402/410 (98.049%) |
| Cleared without any teacher review | 320/410 |

Model agreement on cell cycle 4 and relative dating 5 and 6 did not resolve the original source uncertainty. All three stayed blocked by source review. The other five misses were cell cycle 3 and 15, graph theory 2 (no key), similar triangles 8 and polar graphs 3. A single additional miss would put this benchmark below the target. The result does not establish the same rate on future imports. The earlier upstream acceptance result remains unchanged.

Use a disposable configured installation and private, absolute directories. The first and last commands make live model calls. The first command requires an empty output directory and regenerates checks on the saved answers. The Python scorer rechecks the original evidence, rejects changed questions and answers, and checks that unsupported cases were blocked. Authorization always depends on the server check.

```sh
php tests/stemstudio_corpus.php "$BENCHMARK/live/documents" --answers="$SOLVED" --verify-to="$CHECKED"
python3 tests/stemstudio_verification.py "$BENCHMARK" "$SOLVED" "$LEDGER" "$CHECKED"
php tests/stemstudio_independent.php
python3 -m unittest discover -s tests -p 'test_stemstudio*.py'
php tests/stemstudio_wrong_keys.php --live
```

## Automatic approval for worksheet imports

The editor counts answers checked and questions ready to assign separately. A teacher still chooses when to assign. Approved essay references do not convert essays to automatically graded questions.

New conversions can resolve specific source warnings after comparing the student prompt and actual rendered image against the original scan. This covers originally empty keys, shared images, numbered labels, source crops and figure-only exercises. The converter checks the trace, printed exercise number, figure identity, crop review and provenance of repeated directions. A blind reader separately traces numbered labels before a different model compares them with the key. A mathematical check can establish half-turn symmetry directly from reversed, negated cubic control points on two-lobed polar drawings.

The server retains the original warning and signs the scan digest together with the answer and question. A change to the prompt, key, diagram or proof invalidates that signature. A missing exercise, unmatched label, uncertain crop, exposed answer, missing evidence or provider failure leaves the affected warning unresolved. The extra source stage allows up to 24 model requests and stops starting requests after 210 seconds. A request already in progress can take another 70 seconds. Recovery preserves explicit teacher decisions and rechecks positive automatic results before displaying them. An incomplete checkpoint requires teacher review.

### December 15 pilot measurement

The staged test reused 31 documents, 53 saved pages and all 410 frozen prompts and proposed keys. It reran independent checks and source comparisons, including follow-up checks for inherited directions and polar symmetry. It did not rerun OCR. The earlier automatic count was 320. On this run 319 passed without a source warning and 83 passed with signed source evidence. The native compiler accepted **402/410 (98.049%)** without a teacher override. All 402 had passing answers in the prior assistant-reviewed ledger. Of 406 positive answer checks, 403 had ledger support. The gate held eight questions for review, including all five missing, uncertain or incorrect keys.

This measures approval against a fixed benchmark. It does not establish a 98% rate on new worksheets or across repeated model calls. One more hold would put this result below the target. The separate figure review still flags a dense direction field at reduced size on differential equations question 5, which cleared the answer gate. Full upstream acceptance remains false.

Run the verification command above with `--automatic` appended to require more than 98% automatic approvals. The scorer checks the prior answer verdict and scan hash and rejects teacher overrides. Run `php tests/stemstudio_approval.php` offline. On a disposable configured installation run `php tests/stemstudio_source_controls.php --live` and `php tests/stemstudio_wrong_keys.php --live` for provider controls. Replay signed drafts with the original test signing secret to exercise native compilation before any simulated approval.

## Testing first-time imports on new worksheets

Use question-only PDFs and keep the publisher keys outside the conversion job. Check for duplicates against earlier sets by hashing the original PDF and the whitespace-normalized first-page text. Freeze the manifest and its SHA-256 before conversion. For each document record a unique ID, original PDF hash in `original`, student PDF hash in `sha256`, and ordered source exercise labels in `labels`. Set `pages` to the exact student PDF length (1–20, default 1). Both the cost and accuracy tests check the entire batch before sending any documents. Qualify repeated numbers by page and section. A source exercise may require a table, several inputs or linked graphs.

On a disposable installation with the pilot models configured, use a separate signing secret. The live command sends the student pages to the configured provider, stores signed drafts and student images, and refuses to overwrite an earlier attempt. Each live attempt records its own private log under `$STUDENT_DIR/usage/`. Both commands include the corresponding `usage` summary, so measuring first-attempt cost does not require a second paid conversion. Missing usage or any entry in `issues` means the total is incomplete. The replay command runs without provider calls, using the same test signing secret.

```sh
php tests/stemstudio_holdout.php "$MANIFEST" "$STUDENT_DIR" --live > "$LIVE_LOG"
php tests/stemstudio_holdout.php "$MANIFEST" "$STUDENT_DIR" --replay > "$REPLAY_LOG"
python3 tests/stemstudio_holdout.py "$MANIFEST" "$FROZEN_SHA256" "$REPLAY_LOG" "$REVIEW_CSV"
```

Prepare the review CSV separately against the original task and publisher answer. Use columns `id,label,draft,index,verdict,basis`. Copy the draft digest from replay. Use one-based indices and list all relevant indices separated by spaces for a split task. Review each labeled row of a grouped question separately. Use `pass`, `wrong`, `uncertain` or `missing` and leave the index blank only for missing exercises. Keep the private PDFs, answers and student images out of Git.

The denominator includes every sealed source exercise, even if conversion failed. A split task only counts when all its items passed the native compiler without a teacher override. The stricter score also requires a passing content review. A worksheet counts once and passes only if every source exercise is confirmed and no extra output remains, even an extra held for review. Both the complete worksheet and confirmed exercise rates must exceed 98%. An approved wrong or uncertain answer or an unmatched approval fails the run regardless of the rates. Report draft counts separately from source exercise counts and keep repeat attempts out of the first-time score.

The December 2026 benchmark used Claude Sonnet 5.5 for conversion, drafting and comparison and Claude Haiku 5.5 for blind solving and secondary image checks, alongside local verification. Four successive sets of new first pages from Kuta Software and Physics Tribune yielded 173/176, 192/213, 183/188 and 229/230 approvals supported by answer and context review. The corresponding whole-worksheet counts were 15/19, 15/19, 18/20 and 20/22. These are retrospective scores on saved first imports. Changes between sets mean these are separate observations. The last set had 230 automatic approvals and one additional unnumbered task held for review. A missing density lookup table caused one unsupported approval, so the zero-unsafe check failed even though the percentage exceeded 98%. The subsequent reference-table fix is outside that first-run measurement.

Imported exercises now retain unambiguous earlier givens and shared data for matching plots. Density lookups can use complete student reference tables from later on the same page. Conflicts require review. True/false tasks requiring corrections use written responses. Shared crop review still requires source and key checks. These results describe clean one-page student PDFs from two publishers. They do not establish a minimum rate for future uploads, other subjects, photos, handwriting or multi-page context.

## Worksheet API usage

The pilot enables per-import tracking in the private file volume. Rebuild and install the matching verSHion runtime with the application. On other installations set $CFG['GEN']['stem_import_usage_dir'] to a persistent, private absolute path writable by PHP. The patched runtime appends to the same per-import log as PHP. Administrators can select a UTC month in AI models to see recorded cost, completion counts and recent imports.

Each log includes a random import ID in its filename, timestamps, pages, question count, call boundaries, response IDs, HTTP status, model and usage counters. Do not publish the logs. They omit prompts, files, answers, account IDs and API keys. Back up or rotate the directory under the site's retention rules. Use the following inside the application container for a monthly breakdown.

```sh
php util/studio_cost.php /var/www/html/privfilestore/worksheet-usage 202612
```

Each JSON line describes one import. The nano field is integer billionths of a US dollar. Stage and model amounts are two views of the same total. Conversion includes verSHion transcription, figure work and its internal reviews. The other stages are answer drafting, independent verification and final source checks. Local computations do not consume API tokens. The CLI exits 1 for incomplete usage and 2 when there are no logs or the invocation is invalid. Unknown pricing, missing responses and outdated runtimes make a record incomplete. Known usage on incomplete or failed imports remains in recorded spend and outside the successful worksheet average.

Version 1 uses [Anthropic standard global rates](https://platform.claude.com/docs/en/about-claude/pricing) checked December 2026 for Sonnet 5.5 and Haiku 5.5, including cache buckets and Haiku's long prompt price. Thinking tokens are already in output totals. The [compatibility API](https://platform.claude.com/docs/en/cli-sdks-libraries/libraries/openai-sdk) reports prompt and completion totals for the uncached conversion requests. Update the rate card with a new log version when prices change. Amounts exclude account discounts, taxes, credits, hosting, and any usage the provider never returned. Reconcile with the provider invoice for accounting.

Run the offline checks and, on a disposable configured installation only, a paid first-page benchmark with a fresh output directory. Keep the student PDFs separate from publisher keys. The manifest format is the same as the first-import review above. The benchmark records failures, refuses existing destinations and returns a nonzero exit code for incomplete results.

```sh
php tests/stemstudio_cost.php
php tests/stemstudio_benchmark_cost.php --live "$MANIFEST" "$STUDENT_DIR" "$NEW_RESULTS_DIR" > "$REPORT"
```

### Teacher cost counter and repeat uploads

Assessment Studio shows each teacher their recorded worksheet upload spend for the current assessment since the counter was enabled. Both the upload form and the older JSON worksheet endpoint share this meter and the same import slot. Earlier unlinked calls are outside the teacher total. The administrator report covers all metered imports. Known amounts carry forward, including charges on failed attempts. Partial usage is flagged.

While the tab is visible, the counter normally refreshes every four seconds. A temporary connection error can trigger two more status checks. These checks never submit the file again. When progress is unavailable, choose **Check latest import** before trying again. A full draft or an outdated tab can prevent submission. If another tab saves or publishes while you wait, open the current draft and choose **Check latest import** there. A completed conversion is still available until replaced.

After an interrupted repair, Studio may resume with only the missing answers if the original evidence, draft, settings, file and selected pages are still valid. The unfinished copy still requires review. A changed checkpoint or a fresh conversion cannot inherit that earlier verification.

The worksheet form defaults to reusing the latest verified upload for the same teacher and assessment. The file bytes, Word conversion mode, selected pages and drafting and hint model settings must match. Each eligible question must have valid prior evidence, with no teacher override or outstanding page issues. A locally recovered group can still require review of newly separated parts. Images and retained originals must match their content hashes. A match appends a copy without a model call. Clear the checkbox for a fresh conversion. Changing the page selection or file starts a separate import. Use **Check latest import** after a timeout to avoid paying twice.

Run `php tests/stemstudio_import_status.php`, `php tests/stemstudio_import_request.php`, `php tests/stemstudio_import_interrupted.php` and `node tests/stemstudio_cost.mjs` for the teacher counter and duplicate handling.

### Cost-saving import mode

**Use cost-saving worksheet import** is selected by default in Assessment Studio. Clear it to request fresh full transcription and redraws. Whole-draft reuse still requires matching source, settings and verified answers. When only simple written keys are missing on an otherwise verified matching upload, only those items return to answer generation and verification. A source warning on a missing item, a rejected answer or a missing figure rules out this shortcut. Within a new upload the first key request is batched, then only unanswered indices are eligible for one individual retry each within the 12-call limit. Questions left over still need review.

For a single selected digital PDF page, local text extraction looks for 2–30 consecutive numbered binary integer operations with supported directions. Only the configured Sonnet 5.5 draft and Haiku 5.5 hint pairing activates the image check. Haiku sees the page without extracted text or answers. A fast import requires exact agreement on labels, directions and arithmetic, an inverse calculation and the normal arithmetic verifier. Ambiguous pages, mismatches or unavailable image checks take the full conversion path. Native table calculations propose unit-bearing reference answers for momentum, work, power and mass. These are still subject to independent verification.

The pilot provides a private cache root in stem_redraw_cache_dir. Each teacher and renderer build has its own namespace. Only successful, reviewed editable redraws with no reported issues are saved. The lookup includes crop bytes, prompt, label, choice, model, provider and redraw settings. A hit must render the same specification and PNG again. This saves figure generation, never the answer or source checks. Entries over 30 days old are ignored and removed on the next use of the namespace. Retire old build directories under the site's private storage policy. Before-and-after springs now have separate unloaded and loaded length brackets, an unloaded caption and a weight label. Incomplete comparisons retain the original crop for review.

The cost CLI distinguishes inventory, inventory-document, vershion, verified-text, verified-template, redraw and missing-keys in the route field. Unsuccessful transcription attempts remain in usage. A matching whole-draft reuse makes no provider calls and adds no charge.

Run `php tests/stemstudio_economy.php` for offline checks. Optionally supply the 22-page student PDF folder as the first argument for the fixture-based image-read test. Set STUDIO_TERRA to the private Terra High evidence directory when running the runtime test script to replay the two coordinate grids and the spring negative control. The live model route requires separate provider evaluation before making claims about dollar savings or accuracy.

### Worksheet figure reviews

With private usage storage enabled, open **Admin → AI models → Worksheet figure reviews** and choose a UTC month. Match the six-character suffix to the recent import list. Each flag shows the source page, item position, optional part and choice, known generator, reason and image outcome. The item position can differ from a printed exercise label.

Compare the source with the draft. Use **Conversion mistake** for incorrect parameters, **Template limitation** for a generator that cannot express the required detail, and **Confirmed catalog gap** only after checking alternatives. For example, an omitted load caption can be a conversion mistake even when the spring generator supports it. New flags start unclassified. Changing a decision affects only the review log.

The importer enables the verSHion clipping check and warns when text ranges conflict with numeric Manual scatterplot controls. A successful render can still omit information. The log depends on the conversion trace and cannot detect every silent omission, identify an intended scale by itself, or inspect a job that failed before a trace was written. Text-only shortcuts and answer-only retries do not run a figure inspection.

Review records live under `stem_import_usage_dir/figure-reviews/` with the import identifier. They contain positions, status codes and public generator IDs, without worksheet text, student names, files, model responses or answers. Keep this directory private and expire its files along with the corresponding usage logs. The records do not contribute to API cost.

### Testing editable worksheet figures

The MyOpenSTEM build applies `deploy/nas/vershion-figures.patch` and then `deploy/nas/vershion-holdout.patch` to the pinned verSHion source. Package the launcher and engine together with `deploy/nas/prepare-vershion.sh`. Deploy the generated runtime alongside the matching teacher catalog. Run `sh tests/stemstudio_runtime.sh VERSHION_CHECKOUT RUNTIME_DIRECTORY`, `node tests/stemstudio_figure_controls.mjs` and `php tests/stemstudio_figurereview.php` to check parsing, editability, caching, clipping and review handling.

- In Spring, choose **Before and after**. Enter the two measured lengths with their units and the no-load caption. Enter the weight under **Object label**. The percentage controls the drawing independently from the labels. For a 12 cm spring stretched to 15 cm set 25%. Use **none** as the shared spring label to omit the default k.
- For manual scatterplots set the grid steps to the smallest subdivision, then select a numbering interval or set explicit tick positions with automatic numbering. Select clock hours for horizontal times. Connecting points follows input order. The answer-key circle uses one-based point numbering and is hidden with answers off. A student exercise asking for a graph needs an empty points field. Supplying points displays them even when answers are hidden.
- In coordinate grids, either parenthesized points or rows of comma-separated numeric pairs are accepted. Keep equations to be graphed in the prompt, leaving the student grid empty.

- To supply a shape on a coordinate grid, leave the equation field empty and enter a row like `A: -4,1 -2,1 -4,4` under **Closed shapes**. Enter vertices in boundary order. Use one row per polygon, with 3–64 vertices per row and up to 32 rows. The optional label appears at the average vertex position. Check its placement on concave shapes. Shading keeps the grid visible and overrides white fill. Shapes remain visible with answers off.
- Count small intervals between adjacent major ticks separately in each direction. Four interior lines divide a block into five intervals. Set the subdivision overrides on coordinate grids, or choose **5 per block** on scatterplots. On a truncated positive axis, a break mark replaces the first tick label. Use it only for a source showing that break.
- For an instrument that needs a different scale, use the general geometry diagram with explicit scale endpoints, intervals and units. Keep related panels together. If a reading cannot be confirmed, retain the scan for teacher review.
- For editable redraws, source review compares instrument components in reading order. The model reports original and student readings separately, including coincident marks. A missing, ambiguous or changed reading prevents this check from clearing the review warning. The reviewer also compares table dimensions, the number of marks at each height and the first and last tick types. A table moved into prose or a changed graduation keeps the warning open when reported. For compared images, the reviewer must also describe what differs in each version. Lost or uncertain distinctions prevent clearance. Both sets of readings come from one model call, so verify low-resolution scales against the original.

For a scored replay keep a frozen JSON list of case IDs and separate student specs, references, PNGs and verdicts. Use a disposable installation and empty output directory. Supply a JSON array with `id`, student `prompt`, editable `figure` containing `id` and `params`, and `png` equal to the case ID with the .png extension. Run `php tests/stemstudio_figure_replay.php attempts.json ATTEMPT_DIRECTORY`, then copy the identical attempts.json into that directory. The replay saves student HTML, image hashes and errors after conversion and reload. Have a separate reviewer compare each student render with the source and record `id`, boolean `figure` and a specific `note` in an array. Run `python3 tests/stemstudio_figure_score.py --require-replay CASE_IDS.json ATTEMPT_DIRECTORY REVIEW.json` on each round separately. A PNG alone cannot establish accuracy. Review the question with its student image and separately verify the solved graph. A repair must never overwrite a first attempt.

Run `php tests/stemstudio_figure_render.php` on a disposable installation with the packaged runtime and a temporary question-image directory. This exercises sixteen edits through the app renderer and compares the saved and reopened images. The scoring utility requires Pillow.

### Optional hybrid worksheet imports

The NAS app can use a separate route for worksheet uploads. Set `IMATHAS_WORKSHEET_INFERENCE_KEY_FILE` to the path of a private key file outside the repository, rebuild the pinned verSHion runtime with `deploy/nas/prepare-vershion.sh`, and recreate the app with its new secret. Leave the variable unset to keep using the existing model configuration. Enabling this sends worksheet data to Cheaper Inference with request-level ZDR off. Confirm that retention is appropriate for the uploaded content. A provider account policy can still enforce ZDR. No credentials are published to the browser.

With GPT-6.1 Terra selected, Terra High reads worksheets and drafts answers. DeepSeek V4.1 Flash 1214 solves independently without seeing the proposed answers. Set `IMATHAS_WORKSHEET_SONNET=1` to enable bounded Sonnet exception checks. Other AI tasks keep their site settings. Set `IMATHAS_WORKSHEET_TERRA_PRIMARY=0` to restore the earlier writer assignment or `IMATHAS_WORKSHEET_PARALLEL=0` to serialize independent checks. The default allows two groups at once, with the solve and comparison ordered within each group. The capped CLI relay always runs serially.

A single page can mix blank numbered unit grids, unmarked straight lines with arrows at both ends and text-only line exercises. Two visible lattice intersections determine each printed line. A separate comparison checks the rendered images and prompts against the page. A failed comparison returns the page to the full converter.

During import, the latest import record saves progress after extraction and key batches. An interrupted draft is available for manual recovery after failure or expiry. All recovered questions require review. Only a completed, verified matching import with intact images is eligible for free reuse.

In the editor, use **Needs review only** and **Next flagged question** while comparing with the original. **Redraw crop with AI** uses metered inference for an original crop belonging to the latest completed import. An independent comparison must accept the render before replacement. Use **Edit illustration** to change labels and colors on bookSHelf drawings and the three native science figures. Wave amplitude, wavelength and heating plateaus are adjustable. Existing PNGs stay unchanged until you apply an edit. Generators expose their own parameter controls. Use **Undo** to reverse replacement or **Crop from worksheet** to select the original region by hand. Reopen the source file after reloading the editor.

For a single PDF page of up to eight numbered line-graphing exercises on identical blank unit grids or plain right triangles with two known legs, the vision model reads the original image. The printed exercise numbers must agree with the PDF text. DeepSeek compares every actual template render and prompt against the page. For measured unnumbered grids, the app checks the interval counts against the source raster. When the first comparison fails, Sonnet can independently compare a Qwen proposal against that page. Sonnet cannot validate its own redraw. A failed comparison without a successful specialist retry sends the entire page through the full converter. Answer verification still runs separately.

On a single selected digital PDF page, if the converter returns an empty question list with no extracted items, the Cheaper Inference route can recover up to twelve consecutive numbered text exercises. DeepSeek drafts prompts from the PDF text. The vision model independently checks every exercise against the page image before answer generation. A missing, ambiguous or unsupported item rejects the recovery. Partial conversions stay on the original review path. An interrupted upstream request may still be billed.

For numbered slope worksheets, the importer measures a single blue line on each symmetric, unnumbered square grid. It checks grid spacing, fits the line, locates marked points and derives a reduced slope from two grid intersections. The vision reader identifies arrowheads separately from dots. With specialist review enabled, Sonnet compares the redraws and prompts against the source when another model read the page. Otherwise DeepSeek compares them. An incomplete match returns the page to general conversion. The independent answer check still applies.

Set `IMATHAS_WORKSHEET_SONNET=1` to allow up to two Claude Sonnet 5.5 calls per upload through the same Cheaper Inference account. This setting defaults to off. If the first supported template attempt fails, Sonnet can read the original image afresh. The separate DeepSeek render comparison still applies. For unresolved key comparisons Sonnet can supply an independent solution using only student-facing text and renders. DeepSeek must reconcile it with the first solution and proposed key. Missing evidence, a failed source check or unresolved disagreement keeps the question in review. The site’s direct Claude credentials are never used in this mode.

The counter uses each [settled API charge](https://api.cheaperinference.com/docs) in `usage.cost`, including zero. Missing charges, timeouts and unfinished calls make totals partial. The CLI spending guard below applies only to the benchmark. Set billing limits independently for a deployed service.

### Isolated Cheaper Inference test

Run from the repository root on a test host with the pinned verSHion runtime and the local PHP test image. Use only approved public or synthetic student PDFs. The command sends worksheet images and question data to Cheaper Inference. Use a restricted key and a fresh private output directory.

```sh
python3 -B tests/stemstudio_endpoint.py "$RUNTIME" "$NEW_OUTPUT" "$STUDENT_PDF" < "$PRIVATE_KEY_FILE"
```

The disposable worker runs the application converter. Only the loopback relay receives the upstream credential. Use `STUDIO_VISION=gpt-6.1-terra STUDIO_HYBRID=1` for hybrid validation. The test relay defaults to Qwen3.5 Flash without Sonnet. The app defaults to Terra High when the worksheet override is configured. To retain Qwen, set `IMATHAS_WORKSHEET_VISION` to `qwen3.8-omni-flash` or `qwen3.5-flash`. Rebuild the pinned runtime alongside the PHP changes. The relay allows only DeepSeek V4.1 Flash 1214, the selected vision model and, if enabled, Sonnet 5.5. The local ledger includes request duration in milliseconds and the settled charge when returned. It reserves the list cost of the full context plus a capped response before each request. Once the provider supplies a settled charge, the relay replaces the reservation with that amount. Requests without reliable token usage retain their full reservation. For Terra receipts with validated token counts but no charge, reserve the undiscounted cache-write rate for every input token and the full output rate. These reservations are excluded from settled totals. No redirects are followed.

The cap defaults to $1 per invocation. Set `STUDIO_CAP_USD` to an authorized whole-dollar cap up to $5. A Sonnet request needs over $2 of headroom for a full-context reservation. To carry a budget across sequential runs, set `STUDIO_PREVIOUS_PICO` to the sum of previous `reserved_pico` fields in all run ledgers. After an interruption also include the full reservation in any remaining `pending.json` until reconciled. Recheck list prices before running. Each row of `usage.jsonl` identifies its worksheet by SHA-256. Divide `settled_pico` by 10^12 for the charge in USD. `estimate_pico` is a separate catalog estimate. Compare the drafts with frozen student tasks and separate keys. This test does not modify pilot settings or create an assignment.

### Comparing vision readers

For single-page public or synthetic worksheets, the optional comparison script rotates model order across pages. Each model receives one student PNG and the same extraction and answer instructions. GPT-6.1 Terra uses high reasoning effort. Sonnet 5.5 and Qwen3.8 Omni Flash use their normal provider settings. The comparison never sends the answer manifest. It shares the endpoint relay's reservation and credential rules. Include the previous runs' reservations before starting another paid run.

```sh
python3 -B tests/stemstudio_vision_compare.py "$NEW_OUTPUT" "$STUDENT_PDF" < "$PRIVATE_KEY_FILE"
```

This diagnostic saves structured responses for independent scoring. Count missing responses as misses. Compare diagrams and solutions with the original worksheet and a separate key. Do not include this diagnostic in the automatic import score, which also requires editable rendering, checked answers and a save/reload through MyOpenSTEM.

### Phase 4 first-upload validation

The following steps describe the historical report. Use the [additional evidence required for a new release](worksheet-response-plan.md#first-upload-release-check) when preparing a new cohort. It requires a frozen response count for each task, a complete review packet and an independent first-attempt record.

Use a new private directory for each cohort. Select public student pages without solutions and screen for reuse against previous runs. Freeze the task inventory before conversion. Keep the source PDFs, model artifacts and credentials out of Git.

* Save each single student page as `<id>.pdf`. In `manifest.json`, use an array of records with integer `id`, original PDF SHA-256 `source`, student file SHA-256 `student`, integer task `count`, and one-based `figure_tasks`. Keep source URLs and page locators alongside them.
* Write grading criteria and task boundaries in `protocol.md`. In the cohort directory run `sha256sum manifest.json protocol.md [0-9]*.pdf > manifest.sha256`. Keep an independent copy of the lock and a record of the tested revision.
* Validate the inputs using the offline scorer before authorizing live calls. The paid command reads direct OpenAI and Cheaper Inference credentials on separate lines from private stdin. Use an approved budget, one runner at a time, and repeat `--prior DIRECTORY` for every earlier cohort sharing the cap. Existing output directories are skipped, including interrupted uploads. Preserve retries in new directories.

```sh
python3 -B tests/stemstudio_phase4.py "$COHORT"
python3 -B tests/stemstudio_paired.py "$RUNTIME" "$COHORT" --primary-terra --count-inputs \
  --pages "$PAGE_COUNT" --budget "$AUTHORIZED_USD" < "$PRIVATE_CREDENTIALS"
python3 -B tests/stemstudio_phase4.py "$COHORT" --export "$NEW_REVIEW_DIRECTORY"
python3 -B tests/stemstudio_phase4.py "$COHORT" > "$COHORT/results.json"
```

Compare the exported prompts, keys and images against the PDFs without seeing readiness flags. Recalculate answers, check all shared directions, subparts and source markings, and inspect graph solutions. Save one review in `reviews/<id>.json` using the exported draft hash. Each task in source order needs a distinct list of one-based output indices, a boolean verdict and specific evidence. Use an empty list and false for an omission. Include a boolean `figure` for every required figure. For example, a two-task review could contain

```json
{"draft":"<sha256>","tasks":[
  {"outputs":[1],"correct":true,"figure":true,"notes":"Rise 2 over run 3, both points and the grid match."},
  {"outputs":[],"correct":false,"notes":"The final equation is missing."}
]}
```

The gate requires over 98% correct and automatically verified tasks, zero erroneous automatic approvals, complete reviews, and priced receipts with evidence of the configured route. Unmatched questions increase the denominator. A legible original crop can preserve a task while earning zero editable credit. The scorer checks file consistency and relies on the reviewer for semantic judgments. An estimate based on token usage is separate from provider settlement. Pending amounts are budget reservations. A rerun measures regression recovery and never replaces a first attempt.

#### Testing an alternative exception reviewer

For a separate public cohort, set `review_model` to `gpt-6.2-sol` on each manifest row before hashing it. Add `--sol-review` to the Terra-primary command. The test relay routes only requests for the Sonnet exception slot to the OpenAI Responses API with high reasoning. It records the requested role and the actual model separately. Terra remains the reader and key writer. DeepSeek remains the independent solver. Without this switch the original routing remains in place. A page with no escalations provides no direct evidence about the specialist. Compare specialist costs on identical requests separately from overall import performance.

Use the relay ledger for these diagnostics. Application telemetry identifies the configured slot and does not measure OpenAI billing. The direct adapter estimates standard charges from input, cache and output token counts, counting reasoning tokens within output. The budget reserves the long-context rate until a valid receipt arrives. Missing usage, interrupted requests and provider errors can leave holds that are separate from reported charges.

#### Editable worksheet figures

Build the renderer and catalog together. The science patch in the NAS preparation script adapts the local verSHion science branch through e2bf140a to the pinned build. It adds molecular structures, Lewis/VSEPR models, lab apparatus, science comparisons, annotated diagrams, DNA feature maps, linear pathways and Feynman diagrams. These generators support specific layouts. A new molecular structure needs a prepared drawing from the verSHion RDKit toolchain. Preserve both the chemical source and the matching drawing JSON when moving a figure.

The worksheet reader uses editable geometry for variable scales and grouped forces. The teacher can adjust liquid levels and diagram labels in the figure editor. The source comparison must check the rendered marks, direction, units, contacts and panel membership. If a page cannot be represented safely, keep the original and offer crop review. A saved crop earns no editable credit.

For a frozen primary run, review the blinded prompts and renders against each source, record the verdicts with the draft digest, then run the following in a disposable test installation with the exact renderer and writable temporary question image directory. Use one replay file per page.

```sh
php tests/stemstudio_editable_replay.php "$run/$page-primary/0/draft.json" > "$run/edit-$page.jsonl"
python3 -B tests/stemstudio_editable_score.py "$run"
```

The replay reconstructs each saved render, changes a parameter and checks that the changed render survives JSON serialization. Unsupported mutations fail closed. The score counts a grouped exercise once and requires all mapped figures to pass. Report individual panel checks separately. This checks draft storage and rendering. Test database persistence and student/key separation with the Studio suite as well.

#### Resumable public fallback tests

Run `python3 -B tests/stemstudio_screen.py RUN --render` after freezing the input manifest. Inspect every page in the resulting screen directory for handwritten answers, annotations, personal information and keys. PDF text extraction alone misses annotations. For each eligible public document record its filename and SHA-256 digest as a property of the JSON object in `RUN/student-screen.json`. A missing entry or a changed file prevents the fallback launcher from starting. Retain rejected batches as preflight records.

Run `bash tests/stemstudio_fallback_run.sh RUNTIME RUN KEY_FILE BUDGET_USD PRIOR_RUN...` from the repository root on a systemd user host. Include every earlier ledger sharing that cap. The key is supplied on stdin. The launcher checks candidate and input digests, serializes runs using the same key file and writes to the run's live log. Reusing a directory skips previously started uploads, including interrupted ones. Keep unresolved reservations. A separate rerun needs its own directory and the earlier ledgers. A checkpoint is recoverable work with approval flags cleared. It cannot stand in for a completed draft or independent acceptance.

For imported tables, compare the source and rendered cells including blanks before replacing an audited crop. For simple physics schematics, check arrow directions, labels, orbit geometry and any shaded areas. Test save, reload, rerender and a parameter edit. Report crop preservation separately from editable conversion.

### Worksheet inventory and visual checks

For automatic Terra imports, the inventory reader associates each numbered exercise with its directions, labeled subparts, expected response spaces, and visual owner. It keeps shared visuals on the question and preserves the printed part labels when one response covers several visual subparts. The current editor supports one primary drawing per question. Composite content that cannot be separated safely may use a source crop or continue through the document engine. An explicit full conversion still uses the document engine.

The converter accepts bounded table, grid, triangle, circle, adjacent-angle, line-graph and schematic parameters. Model output cannot supply a stored image ID, approval or key during source reading. A separate comparison receives the source, student text and rendered previews before key generation. The comparison sheets use a fixed font and the saved figure pixels. When font support or sheet capacity is unavailable the reviewer receives the actual figures and text separately. Check final typography in the student preview.

A local mismatch can trigger one repair of up to four entries. When the two readers count different numbers of responses, the second reader must flag a specific mismatch on a clean, supported page. The repair keeps the indices and printed labels fixed. The complete page is checked again, including the corrected count. An incomplete inventory falls through to the existing import routes. Multi-page sets use the independent reader for initial comparisons to preserve the specialist allowance. Cross-page dependencies need document context. A source check never signs an answer.

See the [worksheet response plan](worksheet-response-plan.md) for the order of operations, verification boundaries, recovery behavior, offline checks and release evidence.

For a frozen public validation directory, run the phase 4 blind export and record task judgments against the source and draft digest. Run the offline editable replay on each saved draft, saving its JSON lines as `edit-PAGE.jsonl`. Run `python3 -B tests/stemstudio_acceptance.py DIRECTORY` to require strictly over 98% in transcription, answers, automatic readiness and replayed editable figures. Optional per-task booleans `prompt_correct` and `answer_correct` separate partial failures. Otherwise both use the combined verdict. A run without figures cannot establish an editable rate. Report prior failed uploads separately. Never merge a retry into a frozen run.
