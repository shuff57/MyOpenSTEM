# 02 Plan

Choose a question type and a figure for each item, so a writer is given only the guides it needs.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Plan brief | `$W/briefs/plan-<section>.md` | full file | start of every item, guide index, these steps |

## Process

1. `python3 authoring/tools/brief.py plan --work $W <section>`
2. For each item pick the type: the most automatic grading that still asks what the item asks.
3. Name the chart or `table` if the student should read one. For interactive tasks, the figure column
   also accepts `build` for drawing a graph, `probability`, `distributions`, `simulations` and `scatter`.
   Use `answer-controls` for standalone scales, choice comparisons and worksheet navigation.
   Use `distributions` for linked statistical bounds and coverage, `simulations` for exploring sample means, and
   `scatter,simulations` for refitting a line or setting a residual band. Check the suggestions
   under `mentions` against what the student needs to do. For a guided practice request, add
   `guided-practice` to the figure column, alone or alongside the graded interaction. Record
   the likely mistake and any verified lesson links in the plan notes.
   For algebraic expressions use `numfunc`. Use `interval` or `calcinterval` for a set in
   interval notation. These are response types and need no figure. A formula and its
   domain can share one setup with `multipart:numfunc,calcinterval`.
4. Open an item file only when its first lines are not enough to decide.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| Plan | `$W/plan.tsv` (append) | `ID<tab>type<tab>figure<tab>note`; multipart as `multipart:choices,number`; no figure is `-` |
