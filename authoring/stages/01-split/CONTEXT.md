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
2. Look at what it reports: item count, largest item, unresolved references.
3. Check the book title and fill in `attribution` in `$W/book.json`. A new bank uses `reader_title`,
   then `title`, then the project folder name. This title appears in the library, review course and
   import pack. The folder or explicit `--slug` still determines question IDs. Repeating the split
   preserves an existing `book.json`.
4. For each unresolved reference, add the missing table to that item file by hand.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| One exercise each | `$W/items/<ID>.md` | markdown |
| Definitions and rules per section | `$W/concepts/<section>.md` | markdown |
| Item list | `$W/manifest.tsv` | `ID<tab>section<tab>title` |
| Book settings | `$W/book.json` | JSON |

The splitter reads bookSHelf page markup. For another source, write these same files.
