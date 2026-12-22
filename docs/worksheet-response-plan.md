# Worksheet response plan

A teacher should be able to tell which blank earns each point before assigning a worksheet. The import starts with the student page. It records the response spaces and their relationship to the text, table and pictures before requesting an answer. The existing Assessment Studio draft, verSHion renderer and native scorers still own editing, rendering and scoring.

See [Building an assignment](native-teacher-imports.md#building-an-assignment) for the teacher workflow.

## From page to question

1. **Read the page.** The inventory contains numbered exercises, directions, part labels, response kinds and optional rectangles in page coordinates from 0 to 1,000. The figure owner is zero for a shared drawing or the one-based part that uses it. A response box describes the space where the student writes. A pointer to an object on a diagram has a different meaning. A response table uses the actual positions of empty cells. Printed data and worked examples stay fixed.
2. **Check what the student will see.** The source comparison sees the original page and the rendered cards. It independently recounts responses and checks signs, labels, scales, ownership and directions. A specific discrepancy can trigger one bounded correction and a second page comparison. Ambiguous inventory results fall back to the existing document routes. Full conversion remains available. A source check alone cannot approve a key.
3. **Draft the answers.** The writer receives the prompt, the ordered parts, only the requested fields and the corresponding student images. It never needs the editor's geometry, internal node names, teacher notes or old keys. Short numerical problems can use a local calculation. A supported balance problem can use one coefficient per species, with a separate atom count. A repeated summary of the same ratio earns no duplicate credit. Unsupported conventions and requests to show work stay available for teacher review.
4. **Verify each field.** An independent solver sees the student problem without proposed answers. The comparison stage matches field IDs and can consult the source for a visual task. A known numerical or symbol conflict prevents a positive verdict. Every requested position must pass. An incomplete or contradictory response stays in review. A teacher can approve a written response for manual grading. An empty automatic key still prevents publication.
5. **Compile and try it.** The review panel counts questions, answer positions, missing keys, grading modes and figures separately. A trial uses the same native scoring rules as the assessment, with no gradebook entry, student attempt or model request. Review changed point totals, printed units, tolerances, alternate spellings and the final layout before publishing.

The inventory and the independent page check each return `credit` for every exercise. Both use a string for `total` and an ordered array of decimal strings for `parts`. With no printed credit the value is `{"total":"","parts":[]}`. A complete set of shares can establish a whole total. Incomplete, contradictory or ambiguous instructions set `sourcePointsReview` and require teacher review. A printed one-point table retains that total even if it has many blanks. Shares use hundredths of a point through review, publication and native grading. The first-upload record counts invalid totals or shares as failures even if normalization also removed approval.

### Checking directions and numerical evidence

Shared worksheet directions follow the affected parts when a question is split. For an adjacent-angle question, the source reviewer must identify the same exercise and the applicable printed statement or mark. A restriction such as “even questions only” can invalidate the proposed scope. A square inside a fan cannot justify an outer right angle. An isolated request for a missing angle needs a drawing or sufficient written givens, even when it ends with a blank.

For a supported PDF right triangle, the local check uses a closed outline, an explicit square, the labelled vertices and a printed acute angle. It can reject a conflicting numeric answer or a written claim during import and after reopening. Historical checks did not retain the reviewer's explanation, so a contradiction in that explanation can only be tested during a new source review. A teacher can supply a separate condition for an ambiguous exercise. That intervention cannot count as an automatic reading.

Single-result statistics checks read every observation, preserve multiplicity, and compare exact values after conversion to a common scale. The request must distinguish a sample from a population for standard deviation. The local check uses integer arithmetic to prove an exact root or bound a rounded result. Ambiguous separators, unknown conventions, tied modes, unsupported edits and duplicate correct options require review. A local match alone cannot replace required evidence from the independent reader. These checks also apply to individual parts and to previously signed references. An intact saved import can reopen for correction without another provider request.

For a checked page with a single unqualified value field, the importer can compute an exact answer before contacting a writer. It reads the original math spans and stops at a conflicting sign, variable, label, answer format or given. Two reader votes cannot override that conflict. A missing answer, an incorrect supplied key and an explicit teacher decision follow different paths. Reopening repeats the checks without requesting another paid read.

For a bounded one-variable polynomial substitution, the importer composes the two coefficient lists. The V2 student scorer separately parses the submitted expression, keeps exact rational coefficients and compares the complete lists. The `studiopolynomial` score method applies only to matching, single-field worksheet imports. It accepts grouped products and powers up to six. Each response has a 512-byte limit, at most 24 nested groups and at most 127 syntax nodes. The reduced numerator and denominator of each intermediate must fit within one billion. The original student prompt remains the source for verification. Preview, HTML print and Word output use a separate copy with legible symbols.

## Editing and recovery

For an imported atomic table, Studio identifies each element from printed values and checks the charge, counts, mass and any stated rounding rule. A proposed answer cannot supply the given for its own check. A fully specified nuclear symbol differs from a shorthand mass label. An exception to neutrality or a rounding tie can require teacher review. Changing a plain key that contradicts the data requires explicit confirmation in **Review atomic values** or an edit by the teacher. A rejected approval appears beside the question after autosave. A delayed save cannot transfer a warning to another question after an edit or reorder.

For a balancing equation, each graded coefficient stays linked to its chemical formula through part reordering. Studio rechecks atom counts after edits, including the scale set by printed coefficients. A conflict clears approval and stops publication. The teacher can compare the proposed corrections, apply the changed answers together, undo them and try the new key. The student sees the current equation. The original worksheet reference stays private.

The classroom check used four scored coefficients with unequal weights and a two-field equation with one printed value. Across three browsers at 320 and 1,180 pixels, changing the given from 2 to 4 required new responses and approval. After grading, changing 4 to 6 in a copy left the assigned questions, printed answer key, attempts, timestamps and 5/5 grade unchanged. A stale save and an attempt to publish after a student started were both refused. A current save could update only the private draft.

An editable reconstruction keeps the image ID and description of the exact source region for comparison. Identical render settings can share a generated PNG without sharing their source images. A restored scan can recover suggested answer positions only when its image ID matches. Student questions display only the selected drawing. A temporary duplicate of a response grid becomes native cells. A reference chart, marked-up grid or drawing with additional data stays attached.

- Questions can combine up to eight mixed parts or 12 text and written parts. A shared diagram with short text labels supports up to 26. Students can type on the image, use the keyboard or answer below it. A teacher can link a shared blank to an existing part, add new fields individually or together, or explicitly designate ungraded workspace. Numbered label suggestions run in the browser and require a placement check. Raw source coordinates apply only to an unchanged crop with a valid owner and usable, separate spaces. A redraw changes the coordinate system and requires a placement check.
- A single line graph can reopen in the graph editor when the source specifies a single polyline, two labelled linear scales along the lower and left edges, and 2–20 readable vertices. The editor preserves the guides, markers, scale and units. An adjacent-angle diagram requires a named unknown, one to three printed values and evidence of a right angle, straight line or full turn. The key is checked against the directions of the saved rays. Both editors retain the original crop. An unsupported layout can still use a static image. Adding input boxes to that crop does not make the artwork editable.
- Table keys use one-based row and column addresses. Count rows below the header, including demonstration rows. Writer results can arrive out of order. A missing answer cannot move its neighbor, and an explicit unknown stays unresolved. Answer cards split only between rows and retain headers and examples. The limit is 80 answer cells per card and 100 questions per draft. Explicit source points are shared across cards by answer count. Each card needs at least one point. Without a supplied total the default is one point per answer. Check any change in points. If a split would drop data or exceed the limit, the teacher can review the original written task.
- Credit can use an explicit numeric tolerance, case-sensitive text, supported dropdown choices or written review. A suggested meaning, a possible rounding convention and a shorter parenthetical name each need the appropriate confirmation. The teacher's original answer and previously authored alternatives are preserved.
- Checkpoints discard verification and approval. The teacher can recover partial work, check the completed pages and select the remainder. A finished cached import can recover fields locally. Changes to the content invalidate the old evidence. A retry checks the original upload, page range, settings, retained image bytes and the recovered questions. Saving the same file again cannot rescue an invalid grading key.
- Within a page, repeated crops and identical render requests share their results. A repair starts a new page cache. Batches use at most four distinct question images. Short addressed answers can share a larger batch when ordinary grouping would exceed ten writer requests. The overall limits remain 12 writer calls and 32 verification calls, with at most two writer groups in progress during writing and two verification groups during checking. The groups in each stage share a deadline. A rate limit stops further dispatch while work already sent is accounted for. The private usage record counts attempts even if an answer or route is discarded. A failed checkpoint or a rate limit also stops fallback dispatch. Optional suggestions for equivalent table answers use at most one remaining writer and one remaining check for up to 40 cells and 60 proposals. Retrying missing keys skips this step and keeps existing fields intact.

A reference to another page in any part requires document-level review. A local picture for another part cannot establish that the referenced diagram is present. The editor selects the precise phrase even when the page number wraps across lines. Graded text, number and expression fields each represent one response. Mixed underline lengths and bracketed markers count separately inside each part. The teacher can map an existing key to one of those fields without redistributing unrelated scores.

The import revision belongs to the teacher and assessment. Inactivity starts at the last durable checkpoint. A replacement retains at most one earlier copy until its first saved questions. A full 2.5 MB record can use a private, revision-specific backup row under the same ownership, created and retired with the guarded update in one transaction. An oversized checkpoint stops further inference. A valid earlier cache entry still has to pass the original fingerprint and answer checks.

## Evidence and release decision

**Release is still blocked on an unseen validation.** The last frozen first upload was Confirm 32, before this change. It is a baseline. The original inputs, answer keys, provider responses and additional retries are excluded from this repository.

| Baseline task set | Strictly correct | Automatically ready |
| --- | ---: | ---: |
| Angles | 16 of 16 | 15 |
| Diagram labels | 1 of 10 | 1 |
| Graph questions | 10 of 10 | 10 |
| Table tasks | 1 of 22 | 0 |
| Balanced equations | 10 of 10 | 0 |
| Total | 38 of 68 | 26 |

The original review counted zero incorrect approvals and no excused tasks. Of the 36 required figures, 27 were usable and none passed the editable-figure test. A combined teacher reference did not earn separate credit for each printed blank. These numbers are unchanged by later repairs. This run recorded 97 calls, including two late returns. Usage was estimated at $0.74120255. The overhaul used local data, with no additional paid runs.

A stricter diagnostic of those same files finds one disputed approval. The first label question kept its label number in a private title, leaving the student unable to identify which structure to name. The current whole-draft check blocks it. Under this diagnostic the totals are 37 of 68 usable questions, 38 of 68 correct keys and 25 of 68 automatically ready. The two late responses have relay charges and no completed worker call. The old files lack the new native reports, full blind review packets and retained fingerprints. This is a diagnostic, with no adjustment to the frozen results.

The following offline checks cover specific parts of the workflow.

- **Angle directions.** The scope tests cover 65 synthetic exercises. The sixteen historical angle tasks with a mixed topic stayed in review when no per-item condition was established. In a separate teacher-assisted replay, supplying the condition retained each question, original crop and one graded field with the key hidden. The teacher action did not confer automatic approval.
- **Statistics.** Scripted reviewers agreed even with deliberately incorrect proposals. For standard deviation the local checks accepted 45 matching answers on three paths and held 51 wrong or ambiguous proposals. Thirty separate reviewer disagreements stayed in review. For mean, median, mode and range, 137 imports on four paths kept all 64 correct proposals, corrected ten wrong proposals locally and held the other 63 wrong or ambiguous proposals. Independent rational calculations covered 2,304 standard deviation cases and 720 other descriptive statistics cases. These tests start with transcribed questions.
- **Usable evidence in saved diagrams.** On isolated copies, 18 distinct source crops matched their page renders. Automatic label recovery produced ten unique numbered prompts, each with one private reference and the shared image. The ten prompts remained written responses pending review. The original label issue involved a missing student-visible target. Its compound reference included a permitted synonym. All ten graph prompts retained the necessary data. Of sixteen angle crops, seven showed a sufficient straight line or marked angle. Nine lost a condition from the page context. The mixed heading alone cannot assign a particular relationship to each drawing. The resulting 27 of 36 answerable prompts measure what a learner could infer after recovery. The 36 pictures shown with those questions were static. Private previews simulated approval to render the output. No prompt, key or saved file was replaced.
- **Local grading.** With every past model decision ignored, 158 questions across 293 saved versions now pass the native check. They comprise 69 linear equations, 48 polynomial function values, 30 whole-number exercises, six polynomial substitutions and five proportions. The last three groups add 41 results. Just one complete draft passes on local evidence alone.
- **Retired automatic checks.** A separate simulation with disposable older signatures leaves 1,683 of 2,934 questions ready and 62 entire versions ready. It previously left 1,660 questions and 60 versions ready. Versions overlap. Neither figure predicts the success rate on a new upload.
- **Disagreement and reused keys.** One fixed set of 169 synthetic cases included 103 wrong or ambiguous proposals. The current importer held 97 for review. It solved the remaining six before a writer could suggest the incorrect value. All six wrong values earned zero. All 45 positive controls passed and all five explicit teacher decisions were preserved. The remaining 16 cases covered other input forms. A separate set of 82 exercises included malformed expressions, added units, answer blanks, and a colon outside a bold heading. No wrong or ambiguous answer was released with grading enabled on either the supplied-key or blank-field path. These are checks on transcribed text.
- **Student submissions.** Chromium, Firefox and WebKit each exercised the angle repair and expression substitution flows at widths of 320 and 1,180 pixels in a disposable class. Changing an angle key required a fresh review. An unchanged drawing retained its pin. Equivalent polynomials earned full credit. Near misses and an incorrect variable earned zero. The students’ saved scores matched the gradebook.
- **Form and answer checks.** On 42 expression questions flagged for their directions, 38 could offer an explicit grading change for the teacher to inspect. No wording was automatically changed. A 606-exercise synthetic suite compared 6,917 teacher trials against 20,751 scores at three native seeds. The independent choice tests include rejected alternatives, conflicts between readers, numerical results and literal symbols. A reviewer mentioning a distractor or a reader giving only a tentative selection cannot by itself confirm a key.

- **Native catalog.** Each of 924 selectable images accepted a pinned input and scored a correct, incorrect and empty response. For 221 parameterized drawings a changed setting produced a different render and the saved settings regenerated it. Each of the 157 hide-answer presets rejected a labelled original with the blank settings, then reopened and graded a fresh student copy after the render cache was cleared. The 687 bookSHelf illustrations and three native science diagrams passed a visible label or color change, PNG export, save and reopen at 320 and 1,180 pixels in Chromium. Firefox and WebKit passed 65 selected phone-width cases each. A WebKit caption had a slight antialiasing difference on 49 pixels. These are different kinds of editing. The [13 CHEM 11 diagrams](worksheet-textbook-checks.md) use separate textbook settings. Only parameters exposed by each recipe are editable.
- **Grading on an image.** The figure picker constructed a pinned question from each of the 924 images. In a separate signed-in test the teacher placed three fields on a wave, one on a leaf with its answer labels hidden and one on an uploaded bar chart. All three questions reopened and published. The tests checked student and key printouts, mixed grades of 0, 3 and 4 out of 4, wrong and correct answers on each single field, and a final gradebook score of 6 out of 6. The class ran in Chromium, Firefox and WebKit at 320 and 1,180 pixels. This tests teacher authorship with known answers. It does not measure automatic extraction.
- **Templates.** There are 774 starters across 19 subject filters, including 324 individually authored questions and 450 applied practice starters. The 524 numeric questions include 481 randomized exercises. The library also offers 103 interactive starters, 51 with answers on the artwork, 49 tables and 99 multipart questions. These groups overlap. The 17,789 native checks cover 1,072 typed or interactive results, 100 shuffled scores, five drawing tests and 1,924 randomized versions. All 774 starters survived two save and reopen cycles in Chromium, Firefox and WebKit. Each run checked 150 images, 551 parts, and 35 scoring cases for the two molecular geometry drawings. A separate calculation checked the 1,800 practice versions. Across fixed and randomized starters there were 2,217 distinct student prompts. Near misses were also tested for exact quantities. Individual course standards still need curriculum review.
- **Older source traces.** The strict replay renders 352 of 353 questions on 45 pages. All 119 figure specifications reopen. The remaining question has two unassigned blanks in a shared prompt. Its publication check fails even with simulated approval. In a separate exercise on all three browsers at 320 and 1,180 pixels, a teacher added two written responses and divided the existing point across five parts. The question compiled with its original drawing and total. The strict replay continues to report the original failure.
- **Recovered examples.** Ten equations graded 41 distinct coefficients after review. Ten diagram labels accepted nine primary terms immediately and all ten after the teacher accepted a shorter spelling. The browser located all ten printed numbers in the saved crop. The artwork remained a crop. A table with 101 response cells had 87 populated keys and 14 missing estimates. Its two cards needed either written grading or an explicit rounding convention. A separate 24-cell table contained eight placeholders, eight real keys and eight written responses. Treating the placeholders as written responses preserved the full 24 points. The tests exercised these decisions on copies only.
- **Recovery across 293 earlier drafts.** These are distinct draft versions. They include repeated source pages, with 249 distinct one-page PDF digests. Under simulated prior checks the current code produces 2,934 questions, 4,922 response fields and 4,727 populated keys, including eight placeholders. That adds 131 fields and 172 populated keys. Native checks exercise 1,914 scored responses, up from 1,851. Forty of the newly counted checks cover choice controls that earlier versions did not exercise. Of 549 figure attachments, 158 had editable drawings and 391 were static. One duplicate drawing became a native table.
- **Approval and repair.** With valid current checks simulated, 1,969 questions are verified, zero have teacher approvals and 85 entire drafts pass native checks with their original siblings. The frozen code counted 2,139 ready questions and 105 entire drafts. Of the 170 additional holds, 67 concern the required form of a simplified answer, 30 involve numeric directions or precision, 24 involve visual references, 15 are angle crops, eight concern combined responses, eight concern other short or written answers, 15 require a further calculation check and three require review of atomic tables. A hold requests review and gives no verdict on the old answer.
- **Atomic tables.** A separate offline challenge supplied matching answers to both readers after transcription. All 35 deliberately unsafe cases were held. Of 26 positive controls, 24 proceeded automatically. An exception to a neutrality instruction and an exact rounding tie required review. One additional layout was refused and one response was teacher graded. In a disposable classroom, correcting four cells retained the weights and produced 0, 3 and 10 points in both the student and gradebook views. A 101-field table preserved seven missing pairs until the teacher accepted the estimation rule. These tests do not measure first-upload accuracy.
- **Blocked drafts.** Five questions depend on another exercise. Three table cards contain 14 missing keys and eight placeholders. All eight questions fail compilation even with attempted approval. Ignoring past model decisions leaves two more dependent exercises unresolved. A separate decay conflict is blocked in either case. Two cells asking for units and work retain their answers for teacher grading. The strict replay reports failures until the missing information is resolved. No stored assignment was edited.
- **Which figure supports the question?** A crop must belong to the exercise that needs it. A plain shape can be inconsistent with a requested data chart even if it has a valid image ID. A printed lookup needs an identifiable heading and row. In a synthetic test, all 23 unsafe layouts were held or declined. The inventory accepted 13 of 16 clear layouts. The other three relied on space-aligned columns. Eleven of the 13 passed the separate answer check. A unique address alone cannot establish that the proposed answer matches the cell.
- **Readings and calculations.** A separate test used 48 invented prompts with 54 fields and 349 scripted replies. All 41 clear tasks with matching bare answers passed the native grader and Trial. With units or worked explanations, 39 passed. Seven ambiguous tasks stayed out of automatic approval. A shared wrong result, a conflicting answer, a wrong source address or a missing answer never passed in the tested cases. These tests begin with transcribed data. They cannot estimate performance on unseen PDF uploads.
- **Whole-question numbers.** Across three orderings of 44 scripted cases, all 66 wrong and 21 ambiguous results stayed in review even when the comparison step reported agreement. The checks accepted 36 of 45 valid reports. Nine explanatory reports needed review. Repeated orderings exercise routing, so these are 44 examples.
- **Synthetic transcription tests.** Across 17 complete pages, 33 questions preserved 75 response positions. The tests exercised 67 machine-graded responses and eight written responses. One frozen response differed in how it represented a preprinted unit. The student's input expects only the number. A blind solution giving the same quantity with its unit agreed with the numeric key. In the student field, repeating the unit was rejected. A truncated page and conflicting or incomplete checks stayed in review. These offline provider fixtures explicitly represent the absence of printed points. These tests begin after transcription and cannot measure first-upload accuracy.
- **Teacher and student workflow.** An isolated class exercised publication, student and key print modes, a student DOCX, editable worksheet and verSHion package downloads, reopening, partial credit, retry, saved answers and a gradebook check. Chromium, Firefox and WebKit ran at 320 and 1,180 pixels. A near-perfect plot retained its retry even when the displayed points rounded up. A failed scorer cannot inherit the preceding answer or score. The student resumed a partially correct set of line segments and corrected the selection. The numeric check accepted a positive sign and a narrow space before the unit while still enforcing significant figures.
- **Throughput.** A test double handled 100 two-field questions in ten writer calls. The source audit checks the exact prompts and parts and sends shared artwork once with all its question indices. In a synthetic 12-question example this reduced six preview images totaling 414,760 bytes to one drawing of 35,478 bytes. Twenty text questions needed no duplicate preview images. These measurements cover the image inputs only. Long explanations can still exhaust the request limit. Synthetic replies and historical drafts cannot establish current provider speed, cost, transcription accuracy or automatic readiness.

For a release decision, freeze previously unseen pages, task boundaries, keys, required pictures and blind checks before upload. Count every first-pass failure. Score transcription, answers, automatic readiness and editable figures separately, each strictly above 98%, with zero incorrect approvals. Report the elapsed time, provider usage and held tasks. Keep any recovery or teacher-assisted result separate. A new provider run needs its own authorization and budget.

## Scoring and student controls

A number with the unit printed beside its blank expects the value alone. An ordinary measurement allows equivalent units. An explicit request to type a number followed by a particular symbol can use exact, case-sensitive grading. A new import needs a source check, a single valid quantity and an independent solution with the same value and spelling. Conflicting instructions, two possible destinations and a repeated typed and printed suffix stay in review. For direct readings Studio compares dimensions and values. This check does not solve general physics questions. Rounding to a specified place can be checked for an unambiguous literal decimal through thousandths. Halfway ties and required written formats need review.

For short references such as “Use the graph,” the question or corresponding part must have the picture or a preceding direction to construct it. The review tool can select the exact phrase and insert teacher-selected facts from an earlier prompt or printed table. A new figure, changed answer, edited grading rule or changed part ownership invalidates the original verification.

The pre-publish check tries each accepted spelling and a deliberately wrong response for typed fields. It tests every option in a table dropdown. It groups attempts across fields and restores the original student state. A teacher can try matching groups, equations, expressions and best-of credit with the same native scorer. Written explanations and drawings remain teacher-graded.

The compiled player passed 15 local SQLite sessions covering per-question and whole-assessment submission, resumed drawings and timed submission. A summary reload requested the score once even when the server withheld the total. A separate timed-header test reproduced a 52-pixel layout shift before the fix. After the fix all 225 rapid taps stayed within a quarter pixel in the three browser engines. These header measurements used the Vue components and test content.

Additional isolated classes used separate teacher and student accounts in all three engines at both widths. Twelve sessions exercised marking, release and hiding under both the hidden and total-only score policies. The browser checks include exact part weights, preserving selected shares, undo and reload.

## First-upload release check

For a new cohort follow the [private Phase 4 protocol](native-teacher-imports.md#phase-4-first-upload-validation) and use the current worker. Keep the answer key and the evaluation rules under independent custody before uploading. Include a `response_counts` list in each manifest row when a task needs more than one student input. The default is one per task. Count matching pairs separately. Count a select-all group once. Include two selections per graded axis or bounds setting as well as the graph. In a table count only student answers.

Retain the SHA-256 of the complete manifest lock outside the run before upload. After the first attempt, capture the fingerprint immediately, before reviewing or recovering anything. The local CLI below does not call a provider. Use fresh private directories for both outputs.

```sh
python3 -B tests/stemstudio_strict_acceptance.py "$COHORT" --fingerprint
python3 -B tests/stemstudio_strict_acceptance.py "$COHORT" --export "$PACKETS"
```

Use the PDFs and the exported JSON and images for the blind comparison. The JSON includes private keys and titles. A private title cannot distinguish two student prompts. A reviewer should check all answers, options, alternatives, units, locations and points. Write one review per page in `reviews/<id>.json` using the Phase 4 task mappings. Include the exported draft digest as `draft` and the SHA-256 of the corresponding exported JSON file as `packet_sha256`. For each mapped task record `accepts_correct` after testing valid answers and equivalent spellings. Record `rejects_wrong` for machine-graded tasks after trying blanks, plausible wrong answers and swapped responses. A deliberate written response still needs a usable reference and a valid response position. Map only real source positions. For a split task with an illustration on just one output, list the relevant output numbers in `figure_outputs`.

Run the edit audit in a disposable installation with the candidate renderer. Use separate single-page first uploads. Keep the original worker reports, meters and files intact. Supply both retained digests to the scorer.

```sh
PHP_BIN=php python3 -B tests/stemstudio_catalog_edits.py --audit-dir "$EDITS" "$COHORT"/*-primary/0/draft.json
python3 -B tests/stemstudio_strict_acceptance.py "$COHORT" --audit-dir "$EDITS" \
  --lock-sha256 "$FROZEN_LOCK" --attempt-sha256 "$FIRST_FINGERPRINT"
```

The worker tests automatic approvals using the original signing key and native preview. The report contains only indices, verdicts, counts, seeds and a draft digest. The gate reconciles worker dispatches with relay usage, checks the full draft for missing context, and compares decoded pixels after a drawing edit. Unresolved work, additional attempts, missing proofs and approvals that fail the student check cannot qualify. Exit codes are 0 for a pass, 1 for unmet conditions and 2 for invalid evidence. A retained digest cannot establish that a source was unseen or protect against changes made before capture.

## Reproduce the classroom artwork

The nine starter PNGs come from the same settings that open in the editor. A font substitution can move a label even with the same verSHion executable. The reference environment uses the packaged Linux x86-64 engine in the Debian 12 app container, with the six typefaces in `fonts-dejavu-core` 2.37-6. Adding a workstation’s fonts changed seven of the first eight reference files. The periodic table remained identical. Removing all the system fonts changed the sequences drawing.

Use an isolated local app container with the [packaged verSHion runtime](../deploy/nas/README.md#assignment-studio-runtime) mounted at `/opt/vershion`. Pass its container name or ID. The command uses the existing container and a temporary directory. It works with either Docker or Podman.

```sh
node util/studio_template_renders.mjs --check --container "$LOCAL_APP" --engine podman
```

Use `--engine docker` for Docker. Alternatively set `VERSHION_BIN` and run `node util/studio_template_renders.mjs --check` in a matching environment. The command compares all nine files byte for byte and verifies the saved settings and hashes for the named hidden-answer presets. Use it without `--check` only to deliberately regenerate the set, then check the changes in the student view. The reference engine SHA-256 is `bb718f18f21fcfff7c1cbdd52883de5d214d11265b1a848583b1bebb78caf961`. A second build with the same fonts also reproduced the first eight PNGs. A labelled master can have different pixels with different fonts. For a hidden-answer render, Studio checks the saved file hash and the exact source and settings. The server caches only successful render digests for the current session. When needed it regenerates the hidden view locally without saving a new image.

## Reproduce locally

Run from the repository root with the normal PHP extensions, Poppler, Node, Python with Pillow, Playwright and the packaged verSHion renderer. Use a disposable writable question-image directory. The tests below use synthetic fixtures, existing assets or explicitly supplied local files. No provider credentials are needed.

```sh
php tests/stemstudio_document_pipeline.php
php tests/stemstudio_balance_fields.php
node tests/stemstudio_balance_review.mjs
php tests/stemstudio_atomic_tables.php
node tests/stemstudio_atomic_review.mjs
node tests/stemstudio_autosave_approval.mjs
php tests/stemstudio_response_plan.php
php tests/stemstudio_field_safeguards.php
php tests/stemstudio_field_work.php
php tests/stemstudio_typed_checks.php
php tests/stemstudio_table_aliases.php
php tests/stemstudio_table_approval.php
node tests/stemstudio_table_approval.mjs
python3 -B tests/stemstudio_table_approval.py
python3 -B tests/stemstudio_diagram_positions.py
python3 -B tests/stemstudio_pins_browser.py
php tests/stemstudio_unkeyed_inventory_table.php
php tests/stemstudio_score_visibility.php
php tests/stemstudio_sketch.php
php tests/stemstudio_sketch_session.php
php tests/stemstudio_cached_field_checks.php
php tests/stemstudio_field_parallel.php
php tests/stemstudio_writer_groups.php
php tests/stemstudio_addressed_cells.php
php tests/stemstudio_table_blocks.php
php tests/stemstudio_case_fields.php
php tests/stemstudio_fraction_forms.php
php tests/stemstudio_reduced_fraction.php
php tests/stemstudio_expansion_forms.php
php tests/stemstudio_symbolic_forms.php
php tests/stemstudio_verdict_evidence.php
php tests/stemstudio_chart_readings.php
php tests/stemstudio_chart_labels.php
php tests/stemstudio_visual_collisions.php
php tests/stemstudio_saved_labels.php
node --test tests/stemstudio_chart_labels.mjs tests/stemstudio_saved_labels.mjs
PHP_BIN=php python3 -B tests/stemstudio_saved_labels.py
PHP_BIN=php python3 -B tests/stemstudio_symbolic_review.py
PHP_BIN=php python3 -B tests/stemstudio_paper_readings.py
php tests/stemstudio_import_selection.php
php tests/stemstudio_import_concurrency.php
php tests/stemstudio_page_reference.php
php tests/stemstudio_figure_paste.php
php tests/stemstudio_plot_payload.php
node tests/stemstudio_graph_scan_mixed.mjs
node tests/stemstudio_page_reference.mjs
node tests/stemstudio_template_reuse.mjs
python3 -B tests/stemstudio_template_reuse.py
python3 -B tests/stemstudio_import_concurrency.py
php tests/stemstudio_field_quantities.php
php tests/stemstudio_deviation_import.php
php tests/stemstudio_measure_import.php
php tests/stemstudio_statistics_separators.php
php tests/stemstudio_integer_expression.php
php tests/stemstudio_integer_display.php
php tests/stemstudio_fraction_boundaries.php
php tests/stemstudio_numeric_proof.php
php tests/stemstudio_function_value.php
php tests/stemstudio_poly_substitution.php
php tests/stemstudio_polynomial_score.php
php tests/stemstudio_proof_display.php
php tests/stemstudio_proof_import.php
python3 -B tests/test_stemstudio_deviation.py
python3 -B tests/test_stemstudio_measures.py
php tests/stemstudio_printed_credit.php
php tests/stemstudio_rounded_values.php
php tests/stemstudio_unit_symbols.php
php tests/stemstudio_holdout_shapes.php
node tests/stemstudio_trailing_parts.mjs
python3 -B tests/stemstudio_trailing_parts.py
python3 -B tests/stemstudio_teacher_pilot.py
python3 -B tests/stemstudio_precision.py
python3 -B tests/stemstudio_catalog_recovery.py
python3 -B tests/stemstudio_book_replacement.py
python3 -B tests/stemstudio_reference_reading.py
php tests/stemstudio_trace_points.php
php tests/stemstudio_table_points_review.php
php tests/stemstudio_import_dispatch.php
php tests/stemstudio_native_evidence.php
node tests/stemstudio_scan_positions.mjs
PHP_BIN=php node --experimental-default-type=module --test tests/stemstudio_credits.mjs
python3 -B tests/stemstudio_credits_browser.py
php tests/stemstudio_number_boundaries.php
php tests/stemstudio_score_isolation.php
php tests/stemstudio_inventory_guided.php
php tests/stemstudio_inventory_graph.php --integration
node tests/stemstudio_inventory_graph.mjs
node tests/stemstudio_angle_redraw.mjs
php tests/stemstudio_angle_scope.php
php tests/stemstudio_angle_scope_evidence.php
php tests/stemstudio_angle_triangle.php
node tests/stemstudio_angle_context.mjs
python3 -B tests/stemstudio_angle_directions.py
python3 -B tests/stemstudio_angle_redraw.py
node tests/stemstudio_question_reference.mjs
python3 -B tests/stemstudio_question_reference.py
node tests/stemstudio_numeric_blanks.mjs
node tests/stemstudio_decay_review.mjs
node tests/stemstudio_practice.mjs
PHP_BIN=php python3 -B tests/stemstudio_catalog_edits.py --catalog
python3 -B tests/stemstudio_sketch_v2.py
python3 -B tests/stemstudio_timer_layout.py
python3 -B tests/stemstudio_trial_bestof.py
python3 -B tests/stemstudio_trial_fields.py
php tests/stemstudio_catalog_roundtrip.php
node tests/stemstudio_renderer_edits.mjs | php tests/stemstudio_catalog_roundtrip.php --renderer
node tests/stemstudio_renderer_edits.mjs --student-copies | php tests/stemstudio_catalog_roundtrip.php --student-copies
node tests/stemstudio_templates.mjs | php tests/stemstudio_classroom_templates.php --full
python3 -B tests/stemstudio_worksheet_review.py
python3 -B tests/stemstudio_trial_preview.py
python3 -B tests/stemstudio_parenthetical_labels.py
python3 -B tests/stemstudio_table_transfer.py
python3 -B tests/stemstudio_shared_blank.py
python3 -B tests/stemstudio_shared_blank_preview.py
python3 -B tests/stemstudio_visual_library.py
python3 -B tests/stemstudio_measurement_answer.py
python3 -B tests/stemstudio_numeric_review.py
python3 -B tests/stemstudio_number_markers.py
python3 -B tests/stemstudio_page_recovery.py
python3 -B tests/stemstudio_paper_table.py
python3 -B tests/stemstudio_starter_packages.py
python3 -B tests/stemstudio_illustration_catalog.py
```

The document test covers a two-page PDF, a page selection, PNG, JPEG and WebP. With the configured document converter available as the local studio-documents service, use the --word option to also exercise DOCX through LibreOffice and Poppler. The model replies remain simulated.

On an isolated installation with a disposable database and models disabled, also run the authenticated teacher API test as described in [the test header](../tests/stemstudio_teacher_api.php). It deliberately creates temporary records and sessions. The [classroom exercise](../tests/stemstudio_player.py) requires a disposable application image with the instructor and student seed script available. Never run the fixture against a real class. The configured installation is unnecessary for the model double in the document test.

To check the student flow locally, run the following with a disposable classroom image that includes the paired verSHion renderer. Repeat at 1,180 pixels and with Firefox and WebKit. These checks create and remove their own classrooms.

```sh
python3 -B tests/stemstudio_angle_repair_classroom.py --image "$STUDIO_IMAGE" --browser chromium --width 320
python3 -B tests/stemstudio_substitution_classroom.py --image "$STUDIO_IMAGE" --browser chromium --width 320
python3 -B tests/stemstudio_balance_classroom.py --image "$STUDIO_IMAGE" --browser chromium --width 320
python3 -B tests/stemstudio_atomic_classroom.py --image "$STUDIO_IMAGE" --browser chromium --width 320
python3 -B tests/stemstudio_mass_classroom.py --image "$STUDIO_IMAGE" --browser chromium --width 320
```

For private local historical data, [the recovery replay](../tests/stemstudio_recovery_replay.py) compares a baseline checkout with this candidate. Its default mode distrusts previous model checks. The optional simulated mode signs historical checks in memory using a disposable secret. Neither mode rescans a page. Missing required cells produce a failing exit code even if the hold is expected. Use [the review exercise](../tests/stemstudio_reviewed_tables.py) to test both teaching decisions on an applicable saved draft without changing that draft.
