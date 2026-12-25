# 05 Review

The teacher sees a sample first, then the whole batch once.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Checked questions | `$W/q/` | the batch | what the teacher reviews |
| Writer notes | `NOTES` lines of those files | only | decisions the teacher should know |

## Process

1. Sample: 5 to 10 questions covering the types and figures the batch will use.
2. Load them with `REVIEW_APP=<container> sh authoring/tools/seed.sh $W`.
3. Give the teacher the link, the list, and the NOTES lines.

## Checkpoints

| After step | Agent presents | Human decides |
|---|---|---|
| 3 (sample) | the questions, running | style, difficulty, versions; write the rest or change the guides |
| batch done | the whole batch | changes before packing |

A change the teacher asks for that applies to more than one question goes into the guide, not only the file.
