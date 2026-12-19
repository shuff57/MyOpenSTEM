# Acid-base titration simulation

An interactive, graded question. A strong acid (HCl) of known concentration and volume sits in a flask. The student adds a strong base (NaOH) from a burette with a slider (or by typing the volume), watching a live pH meter, an indicator color in the flask and a titration curve that traces as they add. The goal is to stop at the equivalence point, within a tolerance. Only the volume left in the answer box is graded.

Library: `assessment/libs/titration.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Burette, flask, pH meter, indicator color, curve | Browser (inline JS from `titrationsetup`) | Display only. Never decides a score. |
| Volume of base added (mL) | The visible answer box (`#qn<N>`) | The slider and the box stay in sync both ways. Typing a number from 0 to the maximum volume updates the sim. Anything else typed is ignored without error. |
| Grading | Server, `titrationscore()` calling `titrationeq()` | Computes the equivalence volume Veq = Ca·Va/Cb and checks the student's volume against it. |

Grading is by **outcome**: the answer is correct when |Vb − Veq| ≤ tol mL, so every volume inside the band scores, not one stored string. The equivalence volume is never sent to the browser. The page only gets the concentrations, the acid volume, the tolerance and the burette size, which the student sees anyway.

The pH shown is the exact strong-acid/strong-base value, including water autoionization (Kw = 1e-14). The same formula, `titrationph()`, is in PHP and is reimplemented in the sim's JS for display. The tests check that they agree.

The slider moves in 0.05 mL steps. `titrationscore` and `titrationsetup` never use a tolerance below 0.1 mL (they raise a smaller one to 0.1), so a slider step can always land in the scoring band.

A saved answer reopens the sim at that volume. Restoring fires no `input` or `change` event, so reopening a question does not look like a new answer. The order is the box's own value, then the server's saved value, else 0.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("titration")
$cas = array(0.05,0.10,0.20)
$vas = array(20,25,30)
$cbs = array(0.05,0.10,0.20)
$eq = 0
while ($eq < 10 || $eq > 45) {
  $ca = $cas[rand(0,2)]
  $va = $vas[rand(0,2)]
  $cb = $cbs[rand(0,2)]
  $eq = titrationeq($ca,$va,$cb)
}
$vmax = 60
$tol = 0.1
$stua = $stuanswers[$thisq]
$sim = titrationsetup($stua,$thisq,null,array("ca"=>$ca,"va"=>$va,"cb"=>$cb,"tol"=>$tol,"vmax"=>$vmax))
$answer = titrationscore($stua,$ca,$va,$cb,$tol,$vmax)
$showanswer = "About $eq mL of NaOH (any volume within $tol mL of that)"
```

Question Text:

```qtext
<p>A flask holds $va mL of $ca M hydrochloric acid (HCl). It is titrated with $cb M sodium hydroxide (NaOH) from a burette. Add base until you reach the equivalence point, to within $tol mL.</p>
<p>Add as much base as you like and watch the pH meter, the indicator and the curve. The volume in the box is the one that is graded.</p>
$sim
<p>Volume of NaOH added (mL): $answerbox</p>
```

**Reachability:** the question draws Ca from 0.05, 0.10, 0.20 M, Va from 20, 25, 30 mL and Cb from 0.05, 0.10, 0.20 M, and re-draws until Veq lies between 10 and 45 mL, so it always falls inside the 60 mL burette. Every possible Veq (10, 12.5, 15, 20, 25, 30, 40 mL) is a multiple of 0.05 mL, so a slider step lands exactly on it. The tests prove, for every seed they use, that some slider step scores.

## Predict-first variant

The sample question above rewards stopping at the endpoint, and a student can do that by watching the pH meter and the curve, without calculating anything. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `titrationsetup` gets the part number as its third argument and the answer box is `#qn1001` (part 1 is `#qn1000`).

**What part 1 asks, and why.** The volume of NaOH, in mL, that reaches the equivalence point: V<sub>b</sub> = C<sub>a</sub> V<sub>a</sub> / C<sub>b</sub>. The library models a strong monoprotic acid (HCl) with a strong monoprotic base (NaOH), which react 1 to 1, so at equivalence the moles of base added equal the moles of acid in the flask, and the volume is determined by the three givens. It is the same quantity the sim grades (`titrationeq`), so it is unique and the sim cannot give a different answer. The unit is mL, the sim's unit, and the question says so. No significant-figure rule is imposed: the sample question has none, and every possible value (10, 12.5, 15, 20, 25, 30 and 40 mL) is exact.

**Tolerance.** Part 1 is graded as a plain number with `$abstolerance = array(max($tol,0.1))`, which is the band the sim accepts (`titrationscore` raises a tolerance below 0.1 mL to 0.1). With `$tol = 0.1` the band is Veq plus or minus 0.1 mL for both parts, so a student who calculates correctly and runs the titration to that volume scores both parts, and so does one who types any volume inside the band into either part. The number grader treats the edge as inside (it allows 1e-12 of rounding noise) and the sim allows 1e-9, so the two bands agree at the edge too. The slider moves in 0.05 mL steps, so it can always land in the band.

```predict-title
Titration, predict first: calculate the volume of base at the equivalence point, then run the titration to it
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("titration")
$cas = array(0.05,0.10,0.20)
$vas = array(20,25,30)
$cbs = array(0.05,0.10,0.20)
$eq = 0
while ($eq < 10 || $eq > 45) {
  $ca = $cas[rand(0,2)]
  $va = $vas[rand(0,2)]
  $cb = $cbs[rand(0,2)]
  $eq = titrationeq($ca,$va,$cb)
}
$vmax = 60
$tol = 0.1
$anstypes = array("number","string")
$abstolerance = array(max($tol,0.1))
$stua = $stuanswers[$thisq]
$sim = titrationsetup($stua,$thisq,1,array("ca"=>$ca,"va"=>$va,"cb"=>$cb,"tol"=>$tol,"vmax"=>$vmax))
$answer = array($eq, titrationscore($stua,$ca,$va,$cb,$tol,$vmax,1))
$showanswer = array("V = Ca Va / Cb = ".$ca." M times ".$va." mL divided by ".$cb." M = ".$eq." mL (any volume within ".max($tol,0.1)." mL scores)", "About ".$eq." mL of NaOH (any volume within ".max($tol,0.1)." mL of that)")
```

```predict-qtext
<p>A flask holds $va mL of $ca M hydrochloric acid (HCl). It is titrated with $cb M sodium hydroxide (NaOH) from a burette. HCl and NaOH react in a 1 to 1 ratio.</p>
<p><strong>Part 1.</strong> Calculate the volume of NaOH, in mL, that must be added to reach the equivalence point (the point where the moles of base added equal the moles of acid in the flask). An answer within $tol mL of the exact value is accepted.</p>
<p>Volume of NaOH (mL): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now run the titration. Add base until you reach the equivalence point, to within $tol mL. Add as much base as you like and watch the pH meter, the indicator and the curve. The volume in the box is the one that is graded.</p>
$sim
<p>Volume of NaOH added (mL): $answerbox[1]</p>
```

## Functions

| Function | Returns |
|---|---|
| `titrationsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `titrationscore($stua, $ca, $va, $cb, $tol, [$vmax], [$part])` | Use as `$answer`. Returns the student's answer if its volume is a number from 0 to `$vmax` within `$tol` (at least 0.1) of Veq, otherwise a value that can never equal it. |
| `titrationeq($ca, $va, $cb)` | Equivalence volume of base in mL, Ca·Va/Cb. |
| `titrationph($ca, $va, $cb, $vb)` | Exact pH after `$vb` mL of base, including water autoionization. |

`titrationsetup` options: `ca`, `va`, `cb`, `tol`, `vmax` (burette size, default 60), `title` (screen reader description).

Hand-computed values (25.00 mL of 0.100 M HCl, 0.100 M NaOH): Vb = 0 gives pH 1.00, 24.90 gives 3.70, 24.975 gives 4.30, 25.00 gives 7.00, 25.025 gives 9.70, 25.10 gives 10.30 and 50.00 gives 12.52.

For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Tests

```sh
# lib functions, pH math, scoring, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/titration.php

# the sample question through the real engine and scorer (needs the app image's extensions)
SIM=titration podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/titration_question.php

# the real app, as a student, in a real browser (about a minute)
SIM=titration sh tests/sim_live.sh
```

`sim_live.sh` builds an isolated stack (its own network, MySQL and app container on a free local port), seeds a course with the sample question from this file, and drives a student through the real assess2 client. It checks: render, a wrong volume through Submit, a right volume, the gradebook record, alternative volumes inside and outside the band, the pH meter agreeing with PHP and an independent Python formula, reopening, and slider-only autosave. Variables it accepts (set in the environment): `APP_IMAGE` (the app image), `PROJV_LIB` (test a different copy of the library), `PROJV_SHOTS` (a directory to save screenshots into) and `DB_IMAGE`; see the header of `tests/sim_live.sh`. `docs/sim-authoring.md` describes the mutation check that uses `PROJV_LIB`.

## Design note: reading the curve

The graded outcome is **finding the equivalence volume**, and a student can read it straight off the curve. The pH meter and the curve are shown on purpose: the steep jump of the curve is how a student finds the endpoint, and the indicator turns pink just after it. A student can also reach the score by adding base until the meter reads about 7, without calculating Ca·Va/Cb. The grade measures stopping at the endpoint, not computing the volume. If you want to grade the calculation, options are to hide the pH meter and the curve, show only the indicator, or ask for the volume before a titration is run. Those are product decisions, so none is built in.
