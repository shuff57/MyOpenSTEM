# 01 Split

Turn a chapter of book pages into one small file per exercise.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Book project | the bookSHelf `projects/<Book>` folder | `html/<chapter>.*.html`, `Chapter_<n>_Review.md` | exercises and answers (read by the script only) |

## Process

1. `python3 authoring/tools/split.py "<book folder>" <chapter>`
2. Look at what it reports: item count, largest item, unresolved references.
3. Fill in `attribution` in `$W/book.json`.
4. For each unresolved reference, add the missing table to that item file by hand.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| One exercise each | `$W/items/<ID>.md` | markdown |
| Definitions and rules per section | `$W/concepts/<section>.md` | markdown |
| Item list | `$W/manifest.tsv` | `ID<tab>section<tab>title` |
| Book settings | `$W/book.json` | JSON |

The splitter reads bookSHelf page markup. For another source, write these same files.
