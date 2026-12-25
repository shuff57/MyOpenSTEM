# Question authoring workspace

Turns a book into graded question files, and holds the guides the in-app AI drafting also reads.
Read `CONTEXT.md` next. Open only the files your stage's table names.

    guides/INDEX.md      one line per guide
    guides/types/        one file per question type
    guides/figures/      one file per chart or table
    guides/writing.md    wording rules for every question
    stages/NN-name/      one CONTEXT.md per step
    tools/               split, brief, check, compare, pack, seed

## Work folder (outside this repo)

Book text, question files and answer keys never go in git: this repo is public and served by the web app.
They live in `$QUESTION_WORK/<book>/` (default `~/question-work/<book>/`), written `$W` below.

    $W/book.json  items/  concepts/  manifest.tsv  plan.tsv  briefs/  q/  scratch/<writer>/  review/

## Rules

- Do not read `$W/items/`, `$W/q/` or review files that are not yours. A brief holds what you need.
- Keep scripts and notes in your own `$W/scratch/<writer>/`. Writers running together share nothing else.
- One home per rule: change the guide, not a copy of it.
