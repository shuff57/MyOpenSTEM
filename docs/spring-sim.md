# Hanging spring simulation

An interactive, graded question. A spring hangs from a support beside a ruler marked in centimeters. The student hangs mass tokens (50 g, 100 g or 200 g) on the hook until the spring stretches to a marked target line. The spring stretches to its equilibrium with a short damped bounce (no bounce when the browser asks for reduced motion), and the sim shows the total mass and the ruler reading. Only the total mass left in the answer box is graded.

Library: `assessment/libs/spring.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Canvas, token buttons, bounce | Browser (inline JS from `springsetup`) | Display only. Never decides a score. |
| Total mass | The visible answer box (`#qn<N>`) | The token buttons write the total in grams (for example `350`) and fire `input` and `change`. Typing a total from 0 to 1000 updates the sim. |
| Grading | Server, `springscore()` calling `springstretch()` | Computes the stretch x = m g / k for the submitted mass and checks it against the target zone. |

**Tokens.** `+50 g`, `+100 g` and `+200 g` hang a token on the hook, **Remove last** takes the last token off (or the extra mass, if only that is left) and **Clear** takes everything off. The total is capped at 1000 g: a button that would go over the cap is disabled.

**Typing.** A valid total (a plain number from 0 to 1000) typed into the box rebuilds the hanging masses greedily: 200 g tokens, then 100 g, then 50 g, with any remainder shown as a plain grey "extra" mass. So `350` hangs 200 + 100 + 50, and `123.4` hangs 100 g plus 23.4 g extra, which means typed totals that are not multiples of 50 still work. Anything else (blank, letters, a negative number, more than 1000) is ignored: the sim stays as it was and nothing is reported as an error.

**Restoring.** On init the sim takes the answer box's value first, then the server's saved answer, else 0 g. Restoring fires no events, so reopening a question does not look like a new answer. The same total comes back, shown as the greedy breakdown, so a student who hung 50 + 200 + 100 sees 200 + 100 + 50 after reopening (the same 350 g).

**Physics.** x = m g / k, with m in kg, k in N/m and x in m, shown in cm. For example 200 g on k = 20 N/m: x = 0.2 × 9.8 / 20 = 0.098 m = 9.8 cm. The ruler's zero is the hook's position with nothing hung. The reading is an equilibrium value and does not change during the bounce.

## Grading and reachability

Grading is by **outcome**: any total in the passing band scores, however it was made from tokens (four 50 g tokens equal one 200 g token, and a typed `351.5` scores if its stretch is inside the zone). The correct total is never sent to the browser. The page only gets k, g, the target line and the tolerance, which the student sees anyway.

- **The target is reachable.** The sample question picks a hidden total, a multiple of 50 g from 50 to 800, and rounds its stretch to 0.1 cm. The buttons can make any multiple of 50 g, so the hidden total is always exactly reachable, and the rounded target is within 0.05 cm of its stretch.
- **The step trap.** One 50 g step changes the stretch by 50 × 9.8 / k / 10 cm: 4.9 cm at k = 10, 2.45 at 20, 1.96 at 25, 1.225 at 40 and 0.98 at 50. A tolerance of 0.2 cm is well below half of even the smallest step (0.49 cm), so exactly one multiple of 50 g scores and its neighbours one step away do not. A larger tolerance at k = 50 would let two or three totals score and the question would stop distinguishing them. Keep `tol` below half the smallest step of the k values you use.
- **The default does not score.** The sim opens at 0 g (a reading of 0 cm). The smallest hidden total is 50 g, so the smallest target is 0.98 cm rounded to 1.0 cm, well outside the 0.2 cm zone.
- **Junk scores 0.** A blank, letters, `350abc`, `INF`, a negative number, a total above 1000 and the literal word `wrong` all score 0. `springscore` returns `"wrong".$stua` for those, so a student cannot make the string compare pass by typing "wrong".

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("spring")
$k = randfrom("10,20,25,40,50")
$g = 9.8
$hidden = 50*rand(1,16)
$target = round(springstretch($hidden,$k,$g),1)
$tol = 0.2
$band = springmassrange($target,$tol,$k,$g)
$stua = $stuanswers[$thisq]
$sim = springsetup($stua,$thisq,null,array("k"=>$k,"g"=>$g,"target"=>$target,"tol"=>$tol))
$answer = springscore($stua,$k,$target,$tol,$g)
$showanswer = "Hang ".$hidden." g (".springbreakdown($hidden)."), or any total from ".$band[0]." to ".$band[1]." g"
```

Question Text:

```qtext
<p>A spring with spring constant k = $k N/m hangs from a support beside a ruler marked in centimeters. Use g = 9.8 m/s<sup>2</sup>. Hang mass tokens on the hook so the spring stretches to the green target line, $target cm below its unstretched position (give or take $tol cm). The total mass can be at most 1000 g.</p>
<p>Add and remove tokens as often as you like. The total mass in the box is the one that is graded.</p>
$sim
<p>Total mass (grams): $answerbox</p>
```

`$hidden` is only used to pick a target that is always reachable.

## Predict-first variant

The sample question above rewards reaching the target, and a student can reach it by hanging masses until the ruler matches, without calculating. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `springsetup` gets the part number as its third argument and the answer box is `#qn1001` (part 1 is `#qn1000`).

```predict-title
Hooke law, predict first: calculate the mass, then hang it to stretch the spring to the marked line
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("spring")
$k = randfrom("10,20,25,40,50")
$g = 9.8
$hidden = 50*rand(1,16)
$target = round(springstretch($hidden,$k,$g),1)
$tol = 0.2
$band = springmassrange($target,$tol,$k,$g)
$m = springmass($target,$k,$g)
$anstypes = array("number","string")
$abstolerance = array($tol*10*$k/$g)
$stua = $stuanswers[$thisq]
$sim = springsetup($stua,$thisq,1,array("k"=>$k,"g"=>$g,"target"=>$target,"tol"=>$tol))
$answer = array($m, springscore($stua,$k,$target,$tol,$g,1))
$showanswer = array("m = k x / g = ".$k." N/m times ".($target/100)." m divided by ".$g." m/s^2 = ".round($m,1)." g (any total within ".round($tol*10*$k/$g,1)." g scores)", "Hang ".$hidden." g (".springbreakdown($hidden)."), or any total from ".$band[0]." to ".$band[1]." g")
```

```predict-qtext
<p>A spring with spring constant k = $k N/m hangs from a support beside a ruler marked in centimeters. Use g = 9.8 m/s<sup>2</sup>. The green target line is at a stretch of $target cm.</p>
<p><strong>Part 1.</strong> Calculate the mass, in grams, that stretches this spring to the target line. Use x = m g / k.</p>
<p>Mass (grams): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now hang masses on the spring so that it stretches to the target line. Add and remove tokens as often as you like. The total mass in the box is the one that is graded.</p>
$sim
<p>Total mass (grams): $answerbox[1]</p>
```

Part 1 accepts any mass within the same band the sim accepts, so a student who calculates correctly and hangs that mass scores both parts. Part 1 is graded as a plain number: rounding the mass to the nearest gram is fine, and so is a value that is not a multiple of 50 g (the tokens only make multiples of 50 g and a typed total, so the sim part is satisfied by the nearest total inside the band).

## Functions

| Function | Returns |
|---|---|
| `springsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `springscore($stua, $k, $target, $tol, [$g], [$part])` | Use as `$answer`. Returns the student's answer if its stretch is within `$tol` cm of `$target`, otherwise a value that can never equal it. |
| `springstretch($m_grams, $k, [$g])` | Equilibrium stretch in cm. |
| `springmass($x_cm, $k, [$g])` | The mass in grams for a stretch in cm (the inverse). |
| `springmassrange($target, $tol, $k, [$g])` | `array(lo, hi)`: the totals in grams (0 to 1000) that score. Good for `$showanswer`. |
| `springbreakdown($m_grams)` | The greedy token text for a total, for example `200 g + 100 g + 50 g`. |

`springsetup` options: `k` (N/m), `g` (default 9.8), `target` (cm), `tol` (cm), `title` (screen reader description). For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Tests

```sh
# lib functions, hand-computed physics, scoring, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/spring.php

# the sample question through the real engine and scorer, over many seeds
SIM=spring podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/spring_question.php

# the real app, as a student, in a real browser (see docs/sim-authoring.md)
SIM=spring sh tests/sim_live.sh
```

`sim_live.sh` builds an isolated stack (its own network, MySQL and app container), seeds a course with the sample question from this file, and drives a student through the real assess2 client. `tests/spring_live.py` covers: the sim renders; a wrong total through Submit scores 0; a junk answer whose numeric prefix would pass scores 0; the right total scores full marks and the gradebook record holds it; the same total built from 50 g tokens, and a typed non-multiple inside the band, also score; reopening restores the total and the breakdown; a student who only clicks token buttons, never typing and never submitting, has the total flushed by the app's autosave and restored; the cap and Remove last and Clear; and the canvas at 0 g and 1000 g for k = 10, 25 and 50 (spring, masses and ruler all inside the canvas, also while bouncing), plus the reduced-motion path.

## Design note: trial and error

Students get unlimited token changes and an exact ruler reading, so they can reach the target by adding and removing tokens until the reading is inside the zone, without computing anything. The grade measures hitting the target, not calculating m = k x / g. If you want to grade the calculation, options are to hide the ruler reading, to cap the number of tokens, or to give the target as a stretch and ask for a mass in a separate part. Those are product decisions, so none is built in. Note also that a student who knows x = m g / k can just type the total in the box.

## What is and isn't verified

Verified by the tests above: the library and its hand-computed physics; the sample question through the real question engine and scorer over 40 spread seeds (every spring constant turns up, exactly one multiple of 50 g scores on each, its neighbours one step away and the 0 g default do not); and a live app session (2026-12-19): the app image with `spring.php` mounted in, a fresh MySQL with all migrations applied, a seeded course and assessment, and a student driven in Chromium through the real assess2 client. Submit posts to `assess2/scorequestion.php`; a wrong total and a tampered answer score 0, the right total scores 10 of 10 however it is built (mixed tokens, only 50 g tokens, a typed non-multiple), and the gradebook record holds the 10 points; reopening restores the total with its breakdown; and a student who only clicks token buttons, never typing and never submitting, has the total flushed by the app's own autosave (`assess2/autosave.php`, sent on unload) and restored, without being scored.

The live test was also run against two deliberately broken copies of the library (one whose grading never awards credit, one that stops firing the answer-box events); each failed on the checks it should and on no others.

The canvas scale is set from the worst case for the spring in the question: the stretch of the full 1000 g (98 cm at k = 10), or the target zone if that is larger, plus 12% for the bounce overshoot. The live test checks that at 0 g and at 1000 g for k = 10, 25 and 50, in every sampled frame of the bounce down and back up, nothing is drawn within 2 px of the canvas edge.

**Not verified:** the teacher-side gradebook view, a multipart question in the live app (the box index is covered by the unit tests), other browsers, and phone-width layout. After Submit the app redraws the question, so the sim reopens at the submitted total shown as the greedy breakdown.