# 01 Split

Turn a chapter of book pages into one small file per exercise.

## Signed sections

Use this path when the project requires verified reader text and explicit sign-off for
each component. The tools were tested on Linux with Python 3.13, GNU coreutils and
`flock`. Use a private root outside Git supplied by the coordinator. For checks and draft packs use
local Podman and an installed PHP application image via `CHECK_IMAGE`.

1. Select only the requested section and component names. For an ordinary section the
   choices are `problems`, `examples` and `tins`. A dedicated review needs its own
   `--section "$REVIEW:chapter_review"` with a numbered page ID or `review-N` for
   chapter N. Repeat `--section` for multiple selections. Omitted pages stay out.
2. Check the selection and prepare the exact built pages. Use the verified book ID,
   title and attribution. The default license is 0 (copyrighted). Set `--license` only
   with the rights holder's authorization.

```sh
umask 077
export ENGINE=podman
python3 authoring/tools/preflight.py --root "$ROOT" --book "$ID" --section "$SECTION:problems,tins"
python3 authoring/tools/batch.py prepare --root "$ROOT" --book "$ID" --section "$SECTION:problems,tins" \
  --title "$TITLE" --attribution "$CREDIT"
```

3. Use each printed chapter directory as `$W`. Inspect `inventory.json` for the source
   order, counts, missing context, references and figures. Resolve any issues before
   writing. Keep `book.json`, the inventory, manifest, items and concepts unchanged.
   An identical request resumes the same workspace. A new revision, selection or
   attribution gets a new directory. Never copy a held question into a new directory.
4. Continue with stage 02. Plan a chapter review using the section name `Review`.
   Immediately before writing, run the preflight in the writer brief and include its
   `SOURCE` header in each new file. A hold at any stage stops that selection. Ask the
   source coordinator to resolve it. Use the guarded local review and draft pack only.

The independent coordinator maintains `checks/text-gate/eligible.json` under `$ROOT`.
Its cleared rows pin the book, exact section, source, built page and build, check and
verification proof digests. Each signed component pins a worker, timestamp, positive
count and proof digest. The guard matches these against `checks/text-gate/<ID>.json`,
checks the current files, build, passing checks, verification and unresolved issues,
then reconciles the selected counts against the built page. No authoring command
grants clearance. A missing or stale entry stops work.

For metadata only, use `batch.py audit` with the same root, book and selections and
`--output "$PRIVATE_DIR"`. Choose a fresh private output directory when a report
changes. To compare multiple projects against a local Git revision,
use `batch.py survey --root "$ROOT" --catalog "$CATALOG" --repo "$REPO" --revision "$REV" --output "$PRIVATE_DIR"`.
The catalog is a JSON array with `id`, `title` (project directory) and `slug` (reader
directory) for each book. Survey needs PyYAML. Its reports distinguish missing and
ambiguous pages, current evidence and counts reported by workers. They never authorize
extraction or report a question as completed.

## Unmanaged chapters

The remaining instructions apply only to ordinary projects without a signed workspace.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Book project | the bookSHelf `projects/<Book>` folder | `html/<chapter>.*.html`, `Chapter_<n>_Review.md` | exercises and answers (read by the script only) |
| Lettered appendix | the same book folder | `appendix/html/A.*.html`, optional `appendix/Appendix_A_Review.md` | appendix exercises and answers |

## Process

1. `python3 authoring/tools/split.py "<book folder>" <chapter>`
   Use a number for a chapter or a single letter for an appendix. For example, `A` creates a separate
   `-appendix-a` workspace. The splitter also accepts a folder with the appendix pages directly under `html/`.
   For projects with `book_manifest.yaml`, use a Python environment with PyYAML from the bookSHelf requirements.
2. Inspect `inventory.json` in addition to the count and unresolved references. It lists the input hashes,
   page and line of each candidate, unresolved boundaries, absent answers, figure roles, and skipped
   sources. Duplicate IDs and competing reader files are ambiguous. They have no manifest row. A nonzero
   exit can mean that some items need attention even when the rest were extracted.
   Numeric sections sort before appendices. Review problems come last. Assembled chapter copies and
   companion HTML body fragments are not additional exercises.
3. Check the book title and fill in `attribution` in `$W/book.json`. A new bank uses `reader_title`,
   then `title`, then the project folder name. This title appears in the library, review course and
   import pack. The folder or explicit `--slug` still determines question IDs. Repeating the split
   preserves an existing `book.json`.
4. Check shared instructions, the referenced table or diagram, and each named activity against the source.
   Add missing context to the private item file by hand. An image's description may omit essential
   geometry. Keep the source location and ask for an accessible redraw where needed. Check the teacher's
   answer separately. Code in a fenced block is text for a writer to inspect. Never execute it.
5. A split of the same inputs can be repeated. A changed source or a conflicting edit needs a new
   workspace. Never mix two chapters or source revisions in one folder.

Problem rows include both numbered paragraphs and wrapped problems. Grouped solutions are paired by
problem number. Supplemental rows use `inv` for investigations, `co` for collaborative exercises,
`cp` for practice scenarios, `check` for inline checks, and `lab`, `project` and `challenge` for
activities. One activity can contain several tasks. Check that every required part is represented.
Some examples are demonstrations with no separate answer. Treat them as planning inputs.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| One exercise each | `$W/items/<ID>.md` | markdown |
| Definitions and rules per section | `$W/concepts/<section>.md` | markdown |
| Item list | `$W/manifest.tsv` | `ID<tab>section<tab>title` |
| Book settings | `$W/book.json` | JSON |
| Private extraction ledger | `$W/inventory.json` | JSON with source and output SHA-256 hashes |

The splitter reads bookSHelf page markup. For another source, write these same files.
