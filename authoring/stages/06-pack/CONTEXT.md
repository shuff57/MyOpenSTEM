# 06 Pack

Keep the workspace outside the checkout. Both packs contain keys. Keep them private and never
commit them. Use a locally installed PHP image with the app's extensions, as for `check.sh`.
The wrapper uses `ENGINE` and `CHECK_IMAGE`, disables networking and mounts inputs read-only.

## Inputs

| Source | File | Scope |
|---|---|---|
| Book | `$W/book.json` | Slug, book title, chapter and a plain, single-line attribution with source and licence |
| Inventory | `$W/manifest.tsv` | Every row in book order, with a unique ID, section and title |
| Questions | `$W/q/<ID>.q` | All written files, including any grouped question under its first ID |

## Local draft

Run `sh authoring/tools/pack.sh "$W" --draft` with at least one question. The wrapper creates
`review/` if absent. An existing draft output directory must belong to you and have mode
`0700`. The two outputs have mode `0600`.

| Artifact | Location | Contents |
|---|---|---|
| Draft | `$W/review/draft.imas` | Written questions in manifest order |
| Report | `$W/review/draft-report.json` | `mode` is `draft`, `roundtrip` is true, plus `included_ids`, `missing_ids`, `counts` and `pack_sha256` |

Both lists contain string IDs in manifest order. Every row without its own file appears in
`missing_ids`, even a companion in `groups.tsv`. Counts cover `manifest`, `included`, `missing`,
`sections` and `libraries`. Only sections with files are packed. The book and chapter add two
libraries. Drafting leaves `pack.imas` alone. It establishes file coverage and import fidelity
only. Scoring, source review and teacher approval are separate steps.

## Reviewed pack

Signed conversions stop at the private draft. The wrapper refuses a reviewed pack for them.
For an unmanaged project, only the owner can authorize release after independent and teacher review.

1. After authorization, run `sh authoring/tools/check.sh "$W"` on everything written.
2. Run `sh authoring/tools/pack.sh "$W"` to produce `$W/review/pack.imas` for Import Libraries.

## Offline validation

Both commands reject unlisted question files, ambiguous IDs or library names, missing or
placeholder credit, and fields the importer would change. Avoid standalone import headers,
trailing spaces on internal lines and lines over 4094 bytes. Local question numbers begin at
1 because Import Libraries skips a section whose only item is `0`. Stable question and
library UIDs still come from the book slug and original ID or name.

`roundtrip.php` rereads the source and runs `parselibs` and `parseqs` from `admin/importlib.php`
on the candidate. It isolates the readers from web initialization and replaces the database
writer with an in-memory capture. It checks all fields, options, attribution, resources,
solution release, library hierarchy, memberships and order, then checks the exact bytes.
It never executes question code, writes a database, uploads or seeds. Database merges and
assignment settings are outside this check.

The wrapper stages privately and replaces each output by rename after validation. On failure,
a previous draft may still be present. Use the exit status and match the report's SHA-256 to
the pack before consuming the pair, especially if a run was interrupted between renames.

The pack carries hints, detailed solutions and lesson links with the questions. The assignment
controls when students see them. For new review assignments, the seeder enables the kinds of
help used by their questions and releases solutions with the answers. Seeding an existing
assignment keeps its help settings. Check those settings after importing or updating a course.
