# 01 Split

Turn a chapter of book pages into one small file per exercise.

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
