# UI test data

Fictional data for UI work on the local `moui` stack (http://127.0.0.1:8276). Everyone here is invented.

```sh
sh tests/ui_seed/reset.sh build   # wipe the moui database, seed it, save a snapshot (several minutes)
sh tests/ui_seed/reset.sh         # restore the snapshot and bring its dates up to today (seconds)
```

The stack must already be running on port 8276 (`IMATHAS_PORT` and `IMATHAS_URL` in `pilot.env`), and `python3`
needs Playwright for `build`. The scripts act on compose project
`moui` only. They read `pilot.env`, `adminpw` and `seedpw` from `~/.cache/moui/`, and keep the snapshot there
(`seed.sql`, `seed.anchor`). A restore throws away everything done since the build, sign-ins included.

Run `build` again after changing the database schema or these scripts, or after rebuilding the app image with a new
migration. The dates are right for the day of the last restore, so restore again if the stack has sat overnight.

## Accounts

All passwords are the one in `~/.cache/moui/seedpw`. The site admin is `pilotadmin` (`~/.cache/moui/adminpw`).

| Username | Name | Role |
| --- | --- | --- |
| `rrivera` | Rosa Rivera | Teacher of Algebra 1 - Period 3 (populated) |
| `nalvarez` | Nico Alvarez | Teacher of Algebra 1 - Period 5 (empty: no students, no assignments) |
| `jprice` `mchen` `dbrooks` `pnair` `swhitfield` `lortega` `abello` `nkim` | see below | Students in Period 3 |
| `kmorgan` | Kai Morgan | Student in no course |

| Course | ID | Enrollment key |
| --- | --- | --- |
| Algebra 1 - Period 3 | 1 | `river42` |
| Algebra 1 - Period 5 | 2 | `maple57` |

Question library: **Algebra 1 - Starter Questions** (library ID 1, owned by Rosa, open to all teachers), 15
questions: 8 numeric, 6 multiple choice, 1 written.

## Assignments in Period 3

Times are America/Los_Angeles, counted from the day of the last restore.

| ID | Name | Due | Points | How it is taken |
| --- | --- | --- | --- | --- |
| 1 | Linear equations practice | 4 days ago | 50 | Homework, 5 questions, 3 tries each, scored as you go |
| 2 | Explain your reasoning | yesterday | 10 | One written answer, turned in once, teacher scores it |
| 3 | Slope and intercept quiz | in 2 days | 40 | 4 questions, turned in once, scores shown at the end |
| 4 | Inequalities homework | in 5 days | 30 | Homework, 3 questions, 3 tries each; nobody has started it |
| 5 | Graphing lines | opens in 7 days | 20 | Homework, 2 questions; students cannot see it yet |

The review date is "Always", so students still see past-due assignments on the course page, marked "Past Due Date
of ... Showing as Practice ... no scores will be saved". The course page link opens practice mode. Graded work and
teacher feedback are under Gradebook > View Feedback. Nobody has LatePasses.

## Where each student is

| Student | Linear (50) | Explain (10) | Slope quiz (40) | What they show |
| --- | --- | --- | --- | --- |
| Maya Chen `mchen` | 50 | 10, graded with feedback | 40 | Finished everything |
| Jordan Price `jprice` | 40, with feedback | missed (overdue) | not started (due soon) | Graded + overdue + due soon |
| Devon Brooks `dbrooks` | 10 | missed (overdue) | 0 | Struggling |
| Priya Nair `pnair` | 40 | **waiting to be graded** | in progress: 2 of 4 saved | Assignment in progress |
| Sam Whitfield `swhitfield` | - | missed | - | Signed in once, started nothing |
| Lucas Ortega `lortega` | 30 | **waiting to be graded** | 30 | Mixed |
| Aisha Bello `abello` | 40 | **waiting to be graded** | not started | Mixed |
| Noah Kim `nkim` | 20 (3 of 5 answered) | **waiting to be graded** | 30 | Left homework unfinished |

Jordan's feedback on Linear equations practice is a note on question 4 (the one missed) and one on the whole
assignment. An ungraded written answer counts as 0 until it is scored; it is listed under
Gradebook > Grade work.

## URLs

- Sign in: http://127.0.0.1:8276/index.php
- Period 3: `/course/course.php?cid=1`, gradebook `/course/gradebook.php?cid=1`
- Period 5: `/course/course.php?cid=2`, gradebook `/course/gradebook.php?cid=2`
- An assignment (student): `/assess2/?cid=1&aid=1` (aid 1 to 5)
- A student's work (teacher): `/assess2/gbviewassess.php?cid=1&aid=1&uid=4`
- User IDs: rrivera 2, nalvarez 3, jprice 4, mchen 5, dbrooks 6, pnair 7, swhitfield 8, lortega 9, abello 10,
  nkim 11, kmorgan 12

## Files

- `seed.php`: users, courses, library, questions, assignments (runs in the app container)
- `seed.py`: the students' attempts and the teacher's grading, through the real app in a headless browser
- `dates.php`: keeps assignment dates and record times relative to today
- `capture.py`: screenshots every scene of the UX ledger (needs Playwright and Pillow)
- `check.py`: browser checks of the interface (`reset.sh`, then `python3 tests/ui_seed/check.py`)
- `reset.sh`: build and restore

## Standalone question checks

Run these from the repository root with Python Playwright and Chrome or its bundled Chromium.
They use synthetic questions and do not require a running app or a database reset.

```sh
python3 tests/ui_seed/probability.py
python3 tests/ui_seed/distributions.py
python3 tests/ui_seed/worksheets.py
python3 tests/ui_seed/intervals.py
python3 tests/ui_seed/simulations.py
python3 tests/ui_seed/chemistry.py
```

The second check covers curve shading, test tails, number lines, intervals, scatter plots, residuals
and narrow layouts. The third checks hypothesis statements, grouped inputs and box plot labels
in both the student and preview layouts. The interval check covers dragging and keyboard entry,
fine steps and zoom, linked curves, restoring a response and comparing repeated samples.
The simulations check covers student-selected distributions, linked fields, sample size,
predictions and experimental runs, probability tables, overlapping marks, relabeled outcomes,
observations, histograms, and refitting a line. It checks that exploration leaves graded fields intact.
The chemistry check exercises lazy loading, atom and charge counts, shuffled options, molecular rotation,
gas and liquid measurements, independent gas cylinders, scientific notation, atom counts from fixed
volumes, exchanged ions, proton moves, a chosen product, oxidation states, electron counts, matching beside an
equation, ionic formulas, ion charges, shared pairs, electronegativity differences and ranks, subatomic
particle counts, isotope notation, weighted masses and abundances, periodic groups, sample cards
with independently shuffled sorts, paired observations, ungraded volume changes, phase counts,
density ratios, mass fractions, evidence matching, exact decimal entry, independent balances,
signed mass changes, sample comparisons, heat flow, independent thermal measurements,
heating curves, molecular and empirical formulas, particle models,
ion symbols, compound names, hydrates, aqueous acid formulas, formula groups and mass
contributions, condensed chains, conversions between grams and moles,
dry gas pressure, mole ratios, reactant comparisons, role assignment, molecule pairing,
percent yields above 100%, independent solubility and dilution entries, fixed buret readings,
chronological indicator choices, locked and restored responses and ordinary-field fallback. The
[chemistry examples](../../authoring/guides/chemistry.md) also run in the authoring example tests.

Run `python3 tests/authoring_tools.py` to check splitting and brief generation.
Add `--engine` with the same `ENGINE` and `CHECK_IMAGE` used by `authoring/tools/check.sh` to
test the PHP grader and the library export.

Run `python3 tests/authoring_examples.py` to check the teacher manual and the named examples
in the statistics writing guides. This uses only the Python standard library. Run
`python3 tests/authoring_examples.py --engine` to render and grade the same examples with
`check.sh` in a temporary directory. It uses the same `ENGINE` and `CHECK_IMAGE` settings.
Run `python3 tests/authoring_examples.py --browser` with that image, Python Playwright and
Chrome or the bundled Chromium to follow the Help link and check that Tab and a click each
select the complete teacher code blocks for copying. It opens the PHP-rendered student and
preview layouts at 1280 and 320 pixels, checks the plain fields and tries the interactive
controls. It uses local files and needs no running site or database reset.

Run `python3 tests/authoring_guides.py` and `php tests/stemstudio_guides.php` to check which
guides reach the question writer and Assessment studio. Neither calls a model provider.
Run `php tests/multans_autosave.php` to check that deselecting the last outcome removes it
from both the saved response and the scoring data while preserving other parts.
