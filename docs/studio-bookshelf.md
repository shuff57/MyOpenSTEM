# Refresh the Studio reader index offline

This tool builds a **private review copy** of Assessment Studio's curriculum and illustrations. It reads a specific local bookSHelf commit and a trusted, complete Studio asset directory. It does not fetch books, run reader scripts, author questions, grant approvals, infer licenses or publish content.

The catalog contains instructional text. Keep the entire output outside Git and outside every public web root. Use an authorized reader revision and an isolated app with synthetic data. A listed page or successful check says nothing about text verification, reuse rights or eligibility to write questions.

## Run

Use Python 3.11 or later, Git with `--no-lazy-fetch`, Beautiful Soup 4, tinycss2 1.4 or later, Pillow, Playwright and a local Chromium installation. Run the synthetic tests with the same versions as the build. If necessary set `STUDIO_CHROMIUM` to the absolute path of a compatible local Chromium executable. Keep the fonts, OS, Python packages and browser build fixed when checking render reproducibility.

From MyOpenSTEM, set these paths to private local directories. The base can be an old Studio tree, a complete newer verSHion Studio tree with its lock file or a previous private stage's `studio` directory. To carry historical IDs forward, use the latest complete tree that contains the previously used illustrations.

```bash
umask 077
unset SSLKEYLOGFILE
book=/absolute/path/to/bookSHelf
base=/absolute/path/to/private-app/img/studio
private=/absolute/path/outside/git
mkdir -p "$private/work"
export TMPDIR="$private/work"
revision=$(git --no-lazy-fetch -C "$book" rev-parse --verify 'origin/desktop^{commit}')
printf '%s\n' "$revision"  # Confirm the exact authorized revision before proceeding.
out="$private/stage-$revision"
args=(--bookshelf "$book" --revision "$revision" --base "$base" --output "$out")

python tests/test_studio_bookshelf.py -v
nice -n 10 python util/studio_bookshelf.py "${args[@]}" --dry-run
nice -n 10 python util/studio_bookshelf.py "${args[@]}" --write
nice -n 10 python util/studio_bookshelf.py "${args[@]}" --check
```

* A dry run is the default. It performs the same parsing and one-worker offline rendering with no stage writes. Chromium uses temporary files.
* `--write` creates a fresh directory only. The two inputs stay intact. Choose a new output for another build. A partial build lacks a verified manifest and must be discarded.
* `--check` recomputes from the **same input base** and pinned commit, verifies every expected file and reports missing, changed and unexpected files. It never repairs the stage. Exit 0 means a match or successful build, 1 means drift, and 2 means an input, validation or rendering failure. A clean check can include documented skips.

## Inspect before opening Studio

Read the private `report.json`. Its `pages` list records the shelf position, section number, source path and Git blob where available, status, objective count, graphics and skips. Each page’s `illustrations` list records the one-based position of each `role=img` among all top-level SVGs and its ID or skip reason. `courses` summarizes the results. `controls` records the number of editable SVG text nodes and six-digit hex paint values, the source of the default alt text and the treatment of motion. `added`, `reused`, `retired` and `history_only` distinguish searchable art from compatibility files. `manifest.json` identifies the commit, indexes, base digest and renderer and lists SHA-256 digests of the report and staged assets. Keep both files outside the app. Check the provenance of every source before reuse.

Only a built local reading link in the JSON `UNITS` array can supply a page. The tool accepts the shelf's two-level relative path or a site-root path under the same course. It looks up only regular committed HTML files and never uses local checkout changes, alternate branches, network requests, draft project trees, teacher pages, solution files or standalone source banks. For a private preview of a different authorized revision, choose a separate destination. Never combine it with a stable stage or represent a draft-only project as a built shelf.

Numbered sections, chapter reviews and lettered appendices are counted separately. Numbered appendix topics inside ordinary chapters retain their local numbers. Attributions, assembled chapters, tools and other unnumbered references stay in the report. A numbered reader with no safe objective or illustration also stays there, since the current picker would otherwise manufacture an objective from its title. Duplicate objectives and identical artwork in a section are collapsed. Multiple relevant sections can point to the same artwork. Reconciliation uses the committed reader order, including chapter zero, dotted string IDs, nonconsecutive numbers and multi-digit section numbers.

The import is deliberately narrow. Only plain text in `.learning-objectives li` and eligible inline `svg[role=img]` enter search. The tool checks ancestor and descendant markup, local committed stylesheets and the visible text of each filtered still. It never navigates to a reader page. A sandboxed, script-disabled frame checks label visibility, paint and bounds at the same viewport with the SVG as the document root. Unresolvable or imported stylesheets, recognized solution and exercise contexts, embedded HTML and images, unsafe CSS, nested hiding rules, styles tied to removed metadata, ambiguous color references, hidden labels and uneditable graphics are excluded. Reader `img` elements are counted separately and never loaded.

The filters reduce accidental inclusion. Diagrams with identifiable submission markers or embedded diagram source notes stay out of discovery. The filters cannot detect every visual disguise, decide whether a visible teaching diagram gives away the answer to a particular task or establish whether its meaning survives a still frame. Inspect the PNG, description, size and colors before using it.

The student field allows 500 UTF-16 code units. A shorter alternative can use complete opening sentences from the source. For stills, the importer favors wording before playback instructions. Where a caption is brief, it can include compact visible labels in document order. It does not reconstruct chart values, arrow directions or spatial relationships from the drawing. The original description stays in the SVG. Check that all information needed for the task is available to a student using a screen reader. A teacher should review a changed illustration and its description together.

### Correct a default description privately

To edit a single assignment, use **Image description for students** in Studio. To retain a better default for future selections across private refreshes, inspect the actual PNG and put a JSON file outside Git, the inputs, the stage and the app. Use the exact reader commit and IDs from the private report. This example uses synthetic identifiers.

```json
{
  "revision": "1111111111111111111111111111111111111111",
  "descriptions": {
    "shelf-22222222222222222222": "Two panels show the same shapes. The right panel reverses their order."
  }
}
```

Add `--descriptions "$private/descriptions.json"` to the dry run, write and check commands. Keep using the same file for subsequent builds from that revision. The importer rejects mismatched revisions, unavailable or retired IDs, blank or oversized values, markup, links and recognized sensitive text. The private description changes only the picker default. It cannot reinstate an excluded diagram or alter pixels, SVG source, descriptions in earlier assignments or approval records. The report records the original label source and marks each correction as `private-description`. The manifest includes the input file digest. Review the picture again before using the correction on another reader revision.

## Try a private app copy

Use a fresh disposable app copy and keep its original asset tree for rollback. For example, with `app` pointing to that offline copy and `backup` pointing to a fresh path outside its web root, stop the copy, then run

```bash
test -f "$out/manifest.json" && test ! -e "$backup" &&
    mv "$app/img/studio" "$backup" &&
    cp -R "$out/studio" "$app/img/studio"
```

Give only the private app's service user read access to the copied files. Keep the generated stage unmodified. Reopen the app with a fresh browser cache. Preserve the app's existing `assessment/qimages`, draft documents and saved diagram fields across switches. To roll back, move the copied tree aside and move the backup back. Never replace a live tree.

The format is unchanged. `sections` contains `[course, chapter, section, objectives, ids]`. A shelf entry in `figures` contains `[defaultAlt, course, section, {}]`. Corresponding PNGs are named by ID. Each `sources/<id>.json` holds an XML string for Studio's label and color editor. Non-shelf rows, their parameter order, optional metadata and the verSHion lock file are preserved. The refresh checks mapped `figureImages` against their `vs-<sha256>.png` bytes and retains both those images and the older bare filenames. Run the matching verSHion package check separately to verify the generator contract. Studio can reopen an older shelf illustration directly by file even when it no longer belongs in search. The original PNG and XML are retained together. If an unchanged ID points to conflicting source, stop and reconcile the input history.

Images use the original 900-pixel width and SVG ID convention. Old IDs remain usable through their files. Sanitized copies that remove annotations or metadata, and new still variants of loops without an authored reduced-motion layout, have distinct IDs. A final frame may omit earlier steps. Verify the student image on a white background and zoom at phone width. Review the student description after changing labels or colors. A visible answer or worked conclusion may be appropriate for teaching but inappropriate for an assessment.

A shelf illustration offers text and color changes only. It cannot regenerate geometry or reproduce a book-specific composition. A verSHion generator has a separate settings schema. Only validated `{id, params}` values belong in its JSON exchange. A book recipe can add composing code, overlays, tied labels or its own controls. Keep the original recipe, parameters, generator revision and source together privately. Never pass empty recipe parameters as a replacement generator drawing or claim a visually identical round trip.
