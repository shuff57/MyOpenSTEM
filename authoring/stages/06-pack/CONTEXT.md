# 06 Pack

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Approved questions | `$W/q/`, `$W/manifest.tsv`, `$W/book.json` | all | read by the scripts |

## Process

1. `sh authoring/tools/check.sh $W` (everything written).
2. `sh authoring/tools/pack.sh $W`

## Outputs

| Artifact | Location | Format |
|---|---|---|
| Import pack | `$W/review/pack.imas` | Import Libraries or Import Questions |

The pack holds answer keys: share it with teachers, never commit it.

The pack carries hints, detailed solutions and lesson links with the questions. The assignment
controls when students see them. For new review assignments, the seeder enables the kinds of
help used by their questions and releases solutions with the answers. Seeding an existing
assignment keeps its help settings. Check those settings after importing or updating a course.
