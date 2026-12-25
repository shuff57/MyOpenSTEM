# 02 Plan

Choose a question type and a figure for each item, so a writer is given only the guides it needs.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Plan brief | `$W/briefs/plan-<section>.md` | full file | start of every item, guide index, these steps |

## Process

1. `python3 authoring/tools/brief.py plan --work $W <section>`
2. For each item pick the type: the most automatic grading that still asks what the item asks.
3. Name the figure only if the student should read one (or `table`). `mentions:` is a keyword guess, not a decision.
4. Open an item file only when its first lines are not enough to decide.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| Plan | `$W/plan.tsv` (append) | `ID<tab>type<tab>figure<tab>note`; multipart as `multipart:choices,number`; no figure is `-` |
