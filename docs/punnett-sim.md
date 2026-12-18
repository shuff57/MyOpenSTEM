# Punnett square simulation

An interactive, graded question about a monohybrid cross: one gene with a dominant and a recessive allele. The student chooses the genotype of each of the two parents (homozygous dominant, heterozygous or homozygous recessive) and a live Punnett square shows the gametes, the four offspring genotypes, the genotype tally and the phenotype percentages. The goal is to pick parents so that a named phenotype, dominant or recessive, shows up in a target percentage of the offspring. Only the cross left in the answer box is graded.

Library: `assessment/libs/punnett.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Genotype buttons, Punnett square, tally, percentages | Browser (inline JS from `punnettsetup`) | Display only. Never decides a score. |
| The cross | The visible answer box (`#qn<N>`) | Written as text such as `Tt x tt`. Clicking the buttons updates the box. Typing a valid cross updates the buttons and square. Anything else typed is ignored without error. |
| Grading | Server, `punnettscore()` calling `punnettquarters()` | Parses the two genotypes with the question's letter, counts the offspring squares that show the phenotype, and compares `count * 25` with the target. All integers. |

The answer box format: two genotypes with an `x` or `X` between them, spaces optional, for example `Tt x tt`, `TtXtt` or `tt x Tt`. The letters are case sensitive and must be the question's letter (`T`, `R`, `B`...). Each genotype is two letters from that one letter, either case. `tT` is the heterozygote. A blank box, the wrong letter, three-letter genotypes (`TTt`), or any other text scores 0 and is ignored by the sim.

Grading is by **outcome**, not by matching one answer. Every cross that gives the target scores, and the two parent orders are the same cross. The hidden cross is never sent to the browser. The page only gets the allele letter, the two phenotype names, which phenotype is asked and the target percentage, which the student reads in the question anyway.

When the sim opens it restores, in this order: the answer box's value, the server's saved answer, then a neutral default (no parent chosen, the square shows `?`). Restoring fires no `input` or `change` event, so reopening a question does not look like a new answer. The sim writes the box only after the student has chosen **both** parents.

## Reachability: the trap

For one gene the percentages that can happen are few:

| Phenotype asked | Achievable |
|---|---|
| dominant | 0, 50, 75, 100 |
| recessive | 0, 25, 50, 100 |

**25 percent dominant is impossible**, and so is 75 percent recessive. A question that picks a percentage at random would often be unsolvable. The sample question avoids that by drawing a **hidden random cross** (`$p1`, `$p2`) and a phenotype, then computing the target from that cross with `punnettpercent`. A solution therefore always exists. `punnettreachable("dominant")` lists the achievable set if you would rather pick from it.

Many targets have several answers. 100 percent dominant is any cross with a homozygous dominant parent (`TT x TT`, `TT x Tt`, `TT x tt`, and the reversed orders); 50 percent is `Tt x tt` for either phenotype. All of them score. `$showanswer` lists each cross once with `punnettcrosses`.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("punnett")
$tr = punnetttrait(rand(0,5))
$trait = $tr[0]
$dom = $tr[1]
$rec = $tr[2]
$L = $tr[3]
$l = strtolower($L)
$p1 = rand(0,2)
$p2 = rand(0,2)
$asks = array("dominant","recessive")
$ask = $asks[rand(0,1)]
$names = array("dominant"=>$dom,"recessive"=>$rec)
$askname = $names[$ask]
$target = punnettpercent($p1,$p2,$ask)
$stua = $stuanswers[$thisq]
$sim = punnettsetup($stua,$thisq,null,array("letter"=>$L,"dom"=>$dom,"rec"=>$rec,"trait"=>$trait,"ask"=>$ask,"target"=>$target))
$answer = punnettscore($stua,$L,$ask,$target)
$showanswer = "Any of: ".joinarray(punnettcrosses($L,$ask,$target)," or ")
```

Question Text:

```qtext
<p>For the gene that controls $trait, the allele $L ($dom) is dominant over the allele $l ($rec). Choose the genotype of each parent so that exactly $target percent of their offspring show $askname.</p>
$sim
<p>Write the cross as two genotypes with an x between them, parent 1 first. Cross: $answerbox</p>
```

`$p1` and `$p2` only pick a target that is always reachable. They are never sent to the browser.

## Functions

| Function | Returns |
|---|---|
| `punnettsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `punnettscore($stua, $letter, $phenotype, $target, [$part])` | Use as `$answer`. Returns the student's answer if its cross gives the target percentage of the phenotype, otherwise a value that can never equal it. |
| `punnettquarters($i, $j, $phenotype)` | How many of the 4 offspring squares show the phenotype (0 to 4). `$i` and `$j` count the recessive alleles in each parent: 0 is `TT`, 1 is `Tt`, 2 is `tt`. |
| `punnettpercent($i, $j, $phenotype)` | `punnettquarters * 25`, an integer. Use it to draw the hidden target. |
| `punnettparse($text, $letter)` | `array(i, j)` for a legal cross, or `null`. |
| `punnettgeno($i, $letter)` | The genotype name: `TT`, `Tt` or `tt`. |
| `punnettcrosses($letter, $phenotype, $target)` | Every cross that gives the target, each once. For `$showanswer`. |
| `punnettreachable($phenotype)` | The achievable percentages for that phenotype. |
| `punnetttrait($k)` | A sample trait: `array(trait, dominant name, recessive name, letter)`. Six traits, none uses X. |

`punnettsetup` options: `letter` (A to Z except X, because X is the cross sign), `dom`, `rec` (phenotype names), `trait`, `ask` (`dominant` or `recessive`), `target` (percent), `title` (screen reader description).

For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Layout and accessibility

The square, the tally and the percentage bars are a plain DOM grid with shrinking columns and wrapping text, not a canvas, so the content cannot clip at any width. The content is fixed: one-character gametes and two-character genotypes, in a 3 by 3 grid. The same layout serves all nine ordered parent pairs. The drawing is `aria-hidden`; a polite `role="status"` line reads the result ("Tt crossed with tt: 0 TT, 2 Tt, 2 tt. 50 percent tall, 50 percent short."). The buttons are real `<button>`s with `aria-pressed` and a spoken label ("Parent 1: Tt, heterozygous"), and a screen reader description gives the goal. The percentage bars animate their width unless `prefers-reduced-motion` is set.

The sim shows the percentages the cross produces and does not say whether that is the goal. The browser draws, the server grades.

## Design note: trial and error

The sim shows the exact phenotype percentages for every cross, and a student can try all nine pairs in seconds. So the grade measures finding a cross that gives the target, not working it out from the rules of dominance. With only nine pairs, guessing always succeeds. If you want to grade the reasoning, options are to hide the percentage and tally until the student commits, to ask for a cross given constraints (for example "one parent is homozygous"), or to ask for the probability instead. Those are product decisions, so none is built in.

## Tests

```sh
# lib functions, genetics, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/punnett.php

# the sample question through the real engine and scorer (needs the app image's extensions)
SIM=punnett podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/punnett_question.php

# the real app, as a student, in a real browser (builds an isolated podman stack; about a minute)
SIM=punnett sh tests/sim_live.sh
```

`PROJV_LIB=/path/to/copy.php SIM=punnett sh tests/sim_live.sh` runs the live test against a different copy of the library, which is how the mutation checks work (a copy whose grading always fails must fail the scoring checks; a copy that stops firing the answer-box events must fail the autosave checks).

The live test drives a student through the real assess2 client: the sim renders; a wrong cross through Submit scores 0 and a right one full marks, with the gradebook record holding it; every alternative form of a right answer scores (reversed order, `X` and no spaces, another cross with the same percentage when one exists); reopening restores the answer, the buttons and the square; and a student who only clicks the genotype buttons, never types and never submits, has the cross flushed by the app's autosave on unload and restored. It also clicks all nine ordered parent pairs at a 320 pixel wide viewport and checks that nothing overflows.

## What is and isn't verified

Verified by the tests above (2026-12-19): the library unit tests (154 checks); the sample question through the real engine and scorer over 24 spread seeds (111 checks), including all nine ordered pairs against an independent count, every target reachable, and some targets with several passing crosses; and the live app with a fresh MySQL, a seeded course and a student driven in Chromium (51 checks): render; a wrong cross through Submit scores 0 and a right one 10 of 10 with the gradebook record holding it; reversed order, `X` with no spaces, the `tT` spelling and a different cross with the same percentage all score; wrong-letter, three-letter and `wrong` answers score 0; reopening restores the box, the buttons and the square; a student who only clicks the genotype buttons has the cross flushed by `assess2/autosave.php` on unload and restored without being scored; reopening an untouched question autosaves nothing; and all nine pairs at 320 px fit with correct squares.

The live test was run against three deliberately broken copies of the library, and each failed on the checks it should: grading that never awards credit (the full-marks, gradebook and every-alternative checks), grading that always awards credit (the wrong, wrong-letter, three-letter and `wrong` checks), and a script that stops firing the answer-box events (the autosave, restore and server-record checks).

**Not verified:** the teacher-side gradebook view, a multipart question in the live app (the box index and part handling are covered by the unit tests), other browsers, a screen reader, and widths between 320 and 1000 px. After Submit the app redraws the question, so the sim reopens at the submitted cross.
