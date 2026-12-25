# Where do I go?

| Task | Open |
|---|---|
| Turn book pages into one file per item | `stages/01-split/CONTEXT.md` |
| Choose a type and figure for each item | `stages/02-plan/CONTEXT.md` |
| Write question files | `stages/03-write/CONTEXT.md` |
| Test files and check the answer keys | `stages/04-check/CONTEXT.md` |
| Show the teacher a sample, then the batch | `stages/05-review/CONTEXT.md` |
| Build the import pack or load a review course | `stages/06-pack/CONTEXT.md` |
| Change how a question type or chart is written | the one file in `guides/` (see `guides/INDEX.md`) |
| Change what the in-app AI is sent | `includes/stemstudioguides.php` |

Stages run in order. Each one reads the previous stage's files in `$W` and writes its own there;
a person may edit any of them between stages. Outputs sit in `$W` instead of inside the stage
folders because they hold answer keys.
