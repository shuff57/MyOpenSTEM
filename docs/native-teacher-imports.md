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

Choose **Create in assignment studio** on a new assessment or open Studio from an existing assessment. Use **Build assignment → Templates & figures** to search the 515 scored starters, browse figures, or narrow bookSHelf results by course, chapter and section. Learning objectives open editable explanation prompts with two-point rubrics. Figure-only starters ask for evidence. Change the response type and key to grade a specific answer.

- **Insert figure** attaches artwork to an existing question. Edit verSHion parameters or bookSHelf text and colors, apply the change, and update the description and answer key. Static images support overlaid answer fields. Check that the artwork and description do not reveal the answer.
- For a number, text or expression response, click the artwork or enter percentages. For multipart questions place every field, up to six. Students can type or place a label by dragging it or selecting it and clicking a field. With a keyboard, select a label, focus the input and press Enter. Drawing questions grade points, lines, segments and vectors on a unit grid from −10 through 10.
- For fixed questions leave the variant list empty. For randomized numeric questions include `{{value}}` in the prompt and enter 2–40 distinct value,answer pairs, one per row. Online attempts use the native question seed. **Worksheet → Create versions with keys** creates 2–8 student sheets followed by keys. Pairs cycle in row order, so short lists repeat. Fixed questions stay the same.
- **Import worksheet** accepts PDF, DOCX, JPEG, WebP and PNG up to 20 MB, 20 pages per pass and 100 questions per draft. The configured drafting model receives page images. The importer requests missing keys and independently checks supported arithmetic, rational expressions, linear equations, polynomial expansions and derivatives, geometry, special angles, summary statistics, probability, unit conversions, selected physics and chemistry relationships and conservation of atoms in simple equations. Other imported answers need teacher approval. Review warnings for missing content, source crops, illustrated options, changed point totals and manual grading. Compare every prompt with the original because key checks cannot verify transcription.
- After a timeout choose **Check latest import**. A completed result can be appended to the draft. Each new import replaces that teacher’s recovery copy for the assessment. The original upload is temporary. Converted question images remain in the site's question image store. Use materials appropriate for the configured provider and avoid student-identifying information.
- Save, check and preview, then add the checked draft. Use **Student preview** and **Set dates and availability** to finish. The existing restrictions on assessments with attempts still apply.

## Reproducing the checks

Run these from the project root against a configured disposable installation with the normal database and writable question images. The replay writes question images and requires a local copy of the verSHion Round 61 Sonnet full-corpus documents directory.

```sh
node tests/stemstudio_templates.mjs | php tests/stemstudio_builder.php
php tests/stemstudio_replay.php /path/to/sonnet-full-corpus/documents
```

The replay checks that 45 pages produce 353 renderable questions and 119 editable figure specifications. It simulates approval in memory to test rendering. It does not call a model or measure extraction accuracy. The upstream harness lives in the verSHion checkout under `tests/worksheet_banks` and `tests/page_rebuild`.

The packaged catalog uses verSHion revision `62265c89be5876162f9a3f2b6428035ca9e2375a` and bookSHelf revision `497e6a8d4d7920fb179cf4b66201bf817d9ed294`. To refresh with Python, Beautiful Soup and Playwright Chromium installed, run `python3 util/studio_catalog.py deploy/nas/vershion-runtime/vershion /path/to/bookSHelf/docs`. Keep the generated catalog, PNGs and editable sources together. Existing questions may still reference older images.

### Working with longer assignments

The 515 starters include 65 individual questions and 450 generated templates. The latter cover 50 relationships, with three choices of unknown and three levels of difficulty. Each of these 450 has four paired inputs and answers. Use the subject, unit, topic and difficulty filters or search by objective.

The draft saves to the server as you work. Check for **Saved** before leaving. A concurrent edit in another tab blocks a stale save. Undo and redo apply within the current tab and reset after adding questions to the assignment. Drag the outline to reorder questions, or use the move buttons. Select a field to update the student view. Drag an answer marker to reposition it or enter exact percentages. Choose **Check and preview** before adding the full draft.

Use **Import specific pages** to bring in part of a long PDF or Word document. Enter the first page alone to retry a single page. Each pass appends questions. Remove duplicates and check numbering before assigning. Keep the original for comparison. Word files use a temporary PDF preview. After reopening a draft you can select a local PDF or image to compare again. **Next answer to review** jumps to outstanding items. Verification labels describe a deterministic check of the imported prompt and key. They cannot detect a misread source value.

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

For remaining questions, the site’s configured hint model solves a student-facing copy without receiving the proposed answer. A separate comparison checks the two answers and, for figures, the original scan. Disputed cases can receive another blind solution using the source detail. More specific graph checks can resolve outstanding cases with calculated landmarks. The pilot used Claude Haiku 5.5 for the blind solution and Sonnet 5.5 for drafting and comparison. These are separate models from the same provider and can share mistakes. This check is neither a formal proof nor independent human validation.

Model verification requires two distinct configured Claude models and a server signing secret. It permits up to 32 additional requests per import, stopping new requests after 420 seconds or a throttle signal. This adds latency and model usage. Unresolved answers stay available for teacher review. The server signs the complete question, excluding UI status flags, and validates the signature again when saving or compiling. Editing a key, prompt, part or diagram invalidates the check. Separate source warnings still require approval.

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

The server retains the original warning and signs the scan digest together with the answer and question. A change to the prompt, key, diagram or proof invalidates that signature. A missing exercise, unmatched label, uncertain crop, exposed answer, missing evidence or provider failure leaves the affected warning unresolved. The extra source stage allows up to 24 model requests and stops starting requests after 210 seconds. A request already in progress can take another 70 seconds. Existing drafts keep their prior review state.

### December 15 pilot measurement

The staged test reused 31 documents, 53 saved pages and all 410 frozen prompts and proposed keys. It reran independent checks and source comparisons, including follow-up checks for inherited directions and polar symmetry. It did not rerun OCR. The earlier automatic count was 320. On this run 319 passed without a source warning and 83 passed with signed source evidence. The native compiler accepted **402/410 (98.049%)** without a teacher override. All 402 had passing answers in the prior assistant-reviewed ledger. Of 406 positive answer checks, 403 had ledger support. The gate held eight questions for review, including all five missing, uncertain or incorrect keys.

This measures approval against a fixed benchmark. It does not establish a 98% rate on new worksheets or across repeated model calls. One more hold would put this result below the target. The separate figure review still flags a dense direction field at reduced size on differential equations question 5, which cleared the answer gate. Full upstream acceptance remains false.

Run the verification command above with `--automatic` appended to require more than 98% automatic approvals. The scorer checks the prior answer verdict and scan hash and rejects teacher overrides. Run `php tests/stemstudio_approval.php` offline. On a disposable configured installation run `php tests/stemstudio_source_controls.php --live` and `php tests/stemstudio_wrong_keys.php --live` for provider controls. Replay signed drafts with the original test signing secret to exercise native compilation before any simulated approval.

## Testing first-time imports on new worksheets

Use question-only PDFs and keep the publisher keys outside the conversion job. Check for duplicates against earlier sets by hashing the original PDF and the whitespace-normalized first-page text. Freeze the manifest and its SHA-256 before conversion. For each document record a unique ID, original PDF hash in `original`, student PDF hash in `sha256`, and ordered source exercise labels in `labels`. Qualify repeated numbers by section. A source exercise may require a table, several inputs or linked graphs.

On a disposable installation with the pilot models configured, use a separate signing secret. The live command sends the student pages to the configured provider, stores signed drafts and student images, and refuses to overwrite an earlier attempt. The replay command runs without provider calls, using the same test signing secret.

```sh
php tests/stemstudio_holdout.php "$MANIFEST" "$STUDENT_DIR" --live > "$LIVE_LOG"
php tests/stemstudio_holdout.php "$MANIFEST" "$STUDENT_DIR" --replay > "$REPLAY_LOG"
python3 tests/stemstudio_holdout.py "$MANIFEST" "$FROZEN_SHA256" "$REPLAY_LOG" "$REVIEW_CSV"
```

Prepare the review CSV separately against the original task and publisher answer. Use columns `id,label,draft,index,verdict,basis`. Copy the draft digest from replay. Use one-based indices and list all relevant indices separated by spaces for a split task. Review each labeled row of a grouped question separately. Use `pass`, `wrong`, `uncertain` or `missing` and leave the index blank only for missing exercises. Keep the private PDFs, answers and student images out of Git.

The denominator includes every sealed source exercise, even if conversion failed. A split task only counts when all its items passed the native compiler without a teacher override. The stricter score also requires a passing content review. The scorer exits unsuccessfully for an approved wrong or uncertain answer, an unmatched approval or a confirmed rate at or below 98%. Report draft counts separately from source exercise counts and keep repeat attempts out of the first-time score.

The December 2026 benchmark used Claude Sonnet 5.5 for conversion, drafting and comparison and Claude Haiku 5.5 for blind solving and secondary image checks, alongside local verification. Four successive sets of new first pages from Kuta Software and Physics Tribune yielded 173/176, 192/213, 183/188 and 229/230 approvals supported by answer and context review. Changes between sets mean these are separate observations. The last set had 230 automatic approvals and one additional unnumbered task held for review. A missing density lookup table caused one unsupported approval, so the zero-unsafe check failed even though the percentage exceeded 98%. The subsequent reference-table fix is outside that first-run measurement.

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

Assessment Studio shows each teacher their recorded worksheet upload spend for the current assessment since the counter was enabled. While an import runs it refreshes every four seconds as provider responses arrive. Known amounts carry forward, including charges on failed attempts. Partial usage is flagged. Standalone API calls and earlier unlinked imports are outside this teacher total. The administrator report covers all metered imports.

The worksheet form defaults to reusing the latest verified upload for the same teacher and assessment. The file bytes, Word conversion mode, selected pages and drafting and hint model settings must match. Each question must still pass verification, with no teacher override or page review notes. Image assets must match their content hashes. A match appends a copy without a model call. Clear the checkbox for a fresh conversion. Changing the page selection or file starts a separate import. Use **Check latest import** after a timeout to avoid paying twice.

Run `php tests/stemstudio_import_status.php` and `node tests/stemstudio_cost.mjs` for the teacher counter and duplicate handling.

### Cost-saving import mode

**Use cost-saving worksheet import** is selected by default in Assessment Studio. Clear it to request fresh full transcription and redraws. Whole-draft reuse still requires matching source, settings and verified answers. When only simple written keys are missing on an otherwise verified matching upload, only those items return to answer generation and verification. Any source warning on a missing item, rejected answer or missing figure rules out this shortcut. Within a new upload the first key request is batched, then only unanswered indices are eligible for one individual retry each within the 12-call limit. Questions left over still need review.

For a single selected digital PDF page, local text extraction looks for 2–30 consecutive numbered binary integer operations with supported directions. Only the configured Sonnet 5.5 draft and Haiku 5.5 hint pairing activates the image check. Haiku sees the page without extracted text or answers. A fast import requires exact agreement on labels, directions and arithmetic, an inverse calculation and the normal arithmetic verifier. Ambiguous pages, mismatches or unavailable image checks take the full conversion path. Native table calculations propose unit-bearing reference answers for momentum, work, power and mass. These are still subject to independent verification.

The pilot provides a private cache root in stem_redraw_cache_dir. Each teacher and renderer build has its own namespace. Only successful, reviewed editable redraws with no reported issues are saved. The lookup includes crop bytes, prompt, label, choice, model, provider and redraw settings. A hit must render the same specification and PNG again. This saves figure generation, never the answer or source checks. Entries over 30 days old are ignored and removed on the next use of the namespace. Retire old build directories under the site's private storage policy. Before-and-after springs now have separate unloaded and loaded length brackets, an unloaded caption and a weight label. Incomplete comparisons retain the original crop for review.

The cost CLI reports vershion, verified-text or missing-keys in the route field. Unsuccessful transcription attempts remain in usage. A matching whole-draft reuse makes no provider calls and adds no charge.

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
