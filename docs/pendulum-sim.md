# Pendulum simulation

An interactive, graded question. A simple pendulum (a bob on a light string) hangs on a named planet with a known g. The student chooses the **string length** so that the pendulum's **period** equals a target. A slider (or the answer box) sets the length, the picture redraws to scale, and a **Swing** button runs the pendulum at its true period while a stopwatch times 10 swings. Only the length left in the answer box is graded.

Library: `assessment/libs/pendulum.php`. Question type: **String**.

## The physics, and its one assumption

Everything, display and grading, uses the small-angle formula

> T = 2π √(L / g)

T is the period in seconds, L the string length in meters and g the gravitational acceleration in m/s². The real period grows slightly with amplitude. The sim swings through about 8° each side, where the formula and a real pendulum differ by about 0.1 percent, so what the student sees agrees with what is graded. The question text states the assumption. The sim never swings wider.

Hand-checked values (all asserted in `tests/pendulum.php`):

| L | g | T |
|---|---|---|
| 1.00 m | 9.8 (Earth) | 2.0071 s |
| 0.25 m | 9.8 | 1.0035 s |
| 1.00 m | 1.6 (Moon) | 4.9673 s |
| 1.00 m | 3.7 (Mars) | 3.2665 s |
| 1.00 m | 24.8 (Jupiter) | 1.2617 s |

## How it works

| Part | Where | Job |
|---|---|---|
| Canvas, slider, Swing, stopwatch | Browser (inline JS from `pendulumsetup`) | Display only. Never decides a score. |
| Length | The visible answer box (`#qn<N>`) | The slider and the box stay in sync both ways. Typing a length works with a keyboard or screen reader. |
| Grading | Server, `pendulumscore()` calling `pendulumperiod()` | Computes the period of the submitted length and compares it with the target. |

Grading is by **outcome**: any length whose period is within `$tol` seconds of the target scores, a whole window of lengths, not one stored answer. The correct length is never sent to the browser. The page only gets g, the target period, the tolerance and the slider range, which the student sees anyway.

**The picture.** The pendulum is drawn to scale at the chosen length, with a ruler in meters down the left edge. The scale is fixed per problem: it fits the longest string the slider allows, so a longer string is visibly longer, and the bob at full swing (±8°) stays on the canvas at both ends of the slider on every planet. The release position and the swing arc are drawn faintly.

**Swing.** Releases the bob from 8° and animates it in real time at its true period. The stopwatch runs and counts swings (one swing is one full back-and-forth). After 10 swings it shows `10 swings took 20.07 s, so the period is 2.007 s`. The measured period is deliberate: it is what a real student would time, and it makes trial and error easy (see Design note). With `prefers-reduced-motion` set, Swing skips the animation and shows the result at once. The **Show result now** button does the same on demand, which also saves waiting 10 periods (11 to 32 seconds). If the box does not already hold the length being swung, Swing writes it there. Moving the slider or typing a new length stops a swing in progress and resets the stopwatch.

**The answer box.** The slider and the box hold the length in meters as a plain number, such as `1.25`. Typing a number inside the slider range moves the slider and redraws; anything else (blank, text, a number with units, zero, negative, out of range) is ignored by the sim without an error. A typed length between slider positions is used exactly; the slider just shows the nearest position.

**Restore.** On open the sim takes the box's value first, then the saved answer from the server, else a neutral default slider position. The default is near the middle of the range and is chosen so that it does **not** already score. Restoring fires no `input` or `change` event, so reopening a question does not look like a new answer and does not autosave.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("pendulum")
$names = array("Earth","the Moon","Mars","Jupiter")
$gs = array(9.8,1.6,3.7,24.8)
$k = rand(0,3)
$planet = $names[$k]
$g = $gs[$k]
$L0 = round(rand(30,200)*$g/980,3)
$target = round(round(pendulumperiod($L0,$g)*20,0)/20,2)
$tol = 0.05
$lo = round(pendulumlength($target-$tol,$g),3)
$hi = round(pendulumlength($target+$tol,$g),3)
$stua = $stuanswers[$thisq]
$sim = pendulumsetup($stua,$thisq,null,array("g"=>$g,"target"=>$target,"tol"=>$tol,"planet"=>$planet))
$answer = pendulumscore($stua,$g,$target,$tol)
$showanswer = "A string length of about ".round(pendulumlength($target,$g),3)." m (anything from ".$lo." m to ".$hi." m works)"
```

Question Text:

```qtext
<p>A simple pendulum, a small bob on a light string, swings on $planet, where g = $g m/s<sup>2</sup>. Choose the string length so that its period is $target seconds, give or take $tol seconds.</p>
<p>Use the small-angle formula T = 2&pi;&radic;(<i>L</i>/<i>g</i>), with <i>T</i> in seconds, <i>L</i> in meters and <i>g</i> in m/s<sup>2</sup>. The pendulum in the picture swings through only about 8&deg; each side, so the formula applies.</p>
<p>Press Swing to time 10 swings as often as you like. The length in the box is the one that is graded.</p>
$sim
<p>String length (meters): $answerbox</p>
```

**Reachability.** `$L0` is a hidden random length, drawn from `rand(30,200)*g/980` so that the period range is the same (about 1.1 to 2.9 s) on every planet. `$target` is its period rounded to 0.05 s. The rounding moves the period by at most 0.025 s, which is inside `$tol = 0.05`, so `$L0` itself always scores and a solution always exists. `$L0` is never sent to the browser.

## The step trap and how the slider is sized

dT/dL = π/√(g·L) is largest for short strings on low-g planets, so there a small change in length is a large change in period and the scoring window in *length* is very narrow. Window width is g·T·tol/π²: about 0.099 m on Earth at T = 2.0 s, but 0.009 m on the Moon at T = 1.1 s. A fixed 0.1 m slider step cannot reach most Moon targets (`tests/pendulum.php` counts 138 of 171).

So `pendulumslider($g,$target,$tol)` picks the step from the problem: the largest of 1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01, 0.005, 0.002, 0.001, 0.0005, 0.0002, 0.0001 m that is at most **a third of the scoring window**, which puts at least three slider positions inside the window. The slider minimum is one step. The maximum is the length with a 3.2 s period on that planet (or 25 percent past the top of the window if that is longer), rounded up to a step. For the sample question that is about 2.6 m on Earth, 0.43 m on the Moon, 1 m on Mars and 6.7 m on Jupiter, so the same period range fits the same canvas on every planet. `pendulumsetup` and `pendulumscore` call the same helper, so the page and the grader never disagree about the range.

Proven, not assumed: `tests/pendulum.php` sweeps every problem the sample question can make (4 planets × 171 hidden lengths) and scans every slider position through the real scorer; the tightest problem still has 3 scoring positions. `tests/pendulum_question.php` repeats the scan through the real question engine for seeds spread over 1 to 9999.

## Predict-first variant

The sample question rewards reaching the target period, and a student can reach it by moving the slider until the stopwatch matches, without calculating. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `pendulumsetup` gets the part number as its third argument and the answer box is `#qn1001` (part 1 is `#qn1000`). `pendulumscore` takes the part number as its **sixth** argument (`$lmax` is the fifth, so pass `null` there; passing `1` fifth would silently cap the length at 1 m).

**What part 1 asks.** The string length, in meters, whose period is the target, from L = g T<sup>2</sup> / (4 &pi;<sup>2</sup>). The length is unique (the period only grows with length) and the physics is exact for what the sim grades: the library does not integrate the true large-angle period. It grades with the same small-angle formula the picture uses (`pendulumhit`: |2&pi;&radic;(L/g) - T| is at most `$tol`), and the question text states that assumption, so there is no approximation gap between the closed form and the grader.

**Part 1's tolerance.** The sim accepts every length whose period is within `$tol` of the target, a window in length from `$lo` = g((T - tol)/2&pi;)<sup>2</sup> to `$hi` = g((T + tol)/2&pi;)<sup>2</sup>. That window is not symmetric about the exact length L = g T<sup>2</sup> / (4 &pi;<sup>2</sup>) (it sits nearer `$lo` by g tol<sup>2</sup> / (4 &pi;<sup>2</sup>), under a millimeter here), but the number type's tolerance is symmetric. So part 1's `$answer[0]` is the **middle of the window**, (`$lo` + `$hi`) / 2, and `$abstolerance[0]` is its half-width, (`$hi` - `$lo`) / 2. Part 1's band is then exactly the sim's band, and a student who calculates L, rounds it to three decimals and hangs that length on the sim scores both parts. The half-width is g T tol / (2 &pi;<sup>2</sup>), about 0.0045 m on the Moon at T = 1.1 s, so the question text asks for at least three decimal places (two can miss on the Moon).

```predict-title
Pendulum, predict first: calculate the string length for a period, then set it in the sim
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("pendulum")
$names = array("Earth","the Moon","Mars","Jupiter")
$gs = array(9.8,1.6,3.7,24.8)
$k = rand(0,3)
$planet = $names[$k]
$g = $gs[$k]
$L0 = round(rand(30,200)*$g/980,3)
$target = round(round(pendulumperiod($L0,$g)*20,0)/20,2)
$tol = 0.05
$lo = pendulumlength($target-$tol,$g)
$hi = pendulumlength($target+$tol,$g)
$mid = ($lo+$hi)/2
$anstypes = array("number","string")
$abstolerance = array(($hi-$lo)/2)
$stua = $stuanswers[$thisq]
$sim = pendulumsetup($stua,$thisq,1,array("g"=>$g,"target"=>$target,"tol"=>$tol,"planet"=>$planet))
$answer = array($mid, pendulumscore($stua,$g,$target,$tol,null,1))
$showanswer = array("L = g T^2 / (4 pi^2) = ".$g." times ".$target."^2 / (4 pi^2) = ".round(pendulumlength($target,$g),4)." m (anything from ".round($lo,4)." m to ".round($hi,4)." m scores)", "A string length of about ".round(pendulumlength($target,$g),3)." m (anything from ".round($lo,3)." m to ".round($hi,3)." m works)")
```

```predict-qtext
<p>A simple pendulum, a small bob on a light string, swings on $planet, where g = $g m/s<sup>2</sup>. Its period is to be $target seconds, give or take $tol seconds.</p>
<p>Use the small-angle formula T = 2&pi;&radic;(<i>L</i>/<i>g</i>), with <i>T</i> in seconds, <i>L</i> in meters and <i>g</i> in m/s<sup>2</sup>. The pendulum in the picture swings through only about 8&deg; each side, so the formula applies.</p>
<p><strong>Part 1.</strong> Calculate the string length, in meters, that gives a period of $target seconds. Give at least three decimal places.</p>
<p>String length (meters): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now set that length in the simulation. Press Swing to time 10 swings as often as you like. The length in the box is the one that is graded.</p>
$sim
<p>String length (meters): $answerbox[1]</p>
```

`$L0` is only used to pick a target that is always reachable, exactly as in the sample question. Part 1 is graded as a plain number against the window above. The sim part is graded as in the sample question, by outcome, so any slider position or typed length inside the window scores.

## Functions

| Function | Returns |
|---|---|
| `pendulumsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `pendulumscore($stua, $g, $target, $tol, [$lmax], [$part])` | Use as `$answer`. Returns the student's answer if its period is within `$tol` of `$target`, otherwise a value that can never equal it. |
| `pendulumperiod($L, [$g])` | Period in seconds, `2π√(L/g)`. Returns 0 for a length or g that is zero or negative. |
| `pendulumlength($T, [$g])` | The length whose period is T. Good for `$showanswer`. |
| `pendulumslider($g, $target, $tol, [$tmax])` | `array("min","max","step","dec","default")`: the slider for this problem. |

`pendulumsetup` options: `g` (default 9.8), `target` (period, s), `tol` (s, must match the `tol` given to `pendulumscore`), `planet` (name drawn on the picture), `title` (screen reader description).

**What scores 0.** Blank, text (including the word `wrong`), a number with units or trailing junk (`1.2 m`, `1.2abc`), a decimal comma, hex, `nan`/`INF`, a number too large to be finite (`1e400`), a **zero or negative length**, and a length above `lmax`. Length 0 is **rejected as a length**; it is not graded as a period of 0. `lmax` defaults to the slider maximum. Because the period only grows with length, the default cap can never change a result (a length above the slider maximum is already past the scoring window); pass a smaller `$lmax` if you want to cap what you accept.

For a multipart question pass the part number as the third argument of `pendulumsetup` and use `$stuanswers[$thisq][$part]`; or give `pendulumscore` the whole array and the part number.

## Tests

```sh
# lib functions, hand-computed physics, scoring, the slider sweep, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/pendulum.php

# the sample question through the real engine and scorer, seeds spread over 1..9999 (needs the app image's extensions)
SIM=pendulum podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/pendulum_question.php

# the real app, as a student, in a real browser (python3 playwright + podman; see docs/projectile-sim.md for the variables)
SIM=pendulum sh tests/sim_live.sh
```

`tests/pendulum_live.py` builds on `tests/sim_live_lib.py` and drives a student through the real assess2 client: render, a wrong answer and a right answer through Submit, the gradebook record, both ends of the scoring window, reopening, and slider-only autosave. The sim's behaviour (Swing in real time and with reduced motion, the stopwatch, typing a bad length) is checked in the same run, and the canvas extremes are checked for all four planets.

## Design note: trial and error

Students get unlimited swings and an exact measured period, so they can reach the target by adjusting the length until the stopwatch reads the target, without using the formula. The grade measures hitting the target period, not calculating the length. If you want to grade the calculation, options are to hide the period readout, cap the number of swings, or require a committed single answer. Those are product decisions, so none is built in. The tolerance of ±0.05 s is wide enough that a student who does the calculation and rounds the length to two decimals scores.

## What is and isn't verified

**Verified by the tests above.** The library functions against hand-computed values; scoring of every valid and invalid answer; the slider sweep over every problem the sample question can make; the sample question through the real question engine and scorer (script byte-identical after `filter()`, nothing leaks, every slider position scored through the real scorer); and, in the live app as a student (app image with `pendulum.php` and `pendulum.html` mounted in, fresh MySQL, seeded course): the sim renders; a wrong length scores 0 and a right one 10 of 10 through Submit; the gradebook record holds the 10; both ends of the scoring window and the slider's first and last scoring positions score, just-outside lengths, the word `wrong`, a scoring length with junk or units after it all score 0; reopening restores the answer; a student who only moves the slider has the length flushed by the app's own autosave on unload and restored, unscored; the stopwatch result matches 2π√(L/g); Swing runs in real time; typing bad lengths is ignored by the sim.

**Verified in a plain page, not in the assess2 client.** The canvas extremes (shortest and longest string, bob at both ends of its swing, all four planets, a short and a long target) and the restore order (box, then saved answer, then default; no events fired). These render the library's own output inside the app container's PHP, because the app draws one random planet per attempt.

**Not verified.** Real-time pace was checked over the first two seconds of a swing and over a whole 10-swing run at the shortest string (about 3 s), not over a whole 10-swing run at a 2 to 3 s period (20 to 32 s). The claim that 8° keeps the small-angle formula within about 0.1 percent is the textbook amplitude correction (1 + θ²/16), not something the sim measures. Other browsers, phone-width layout, a multipart question in the live app (the box index is covered by the unit tests), and the teacher-side gradebook view were not tested. At the shortest slider length the string is a couple of pixels long, so the bob is drawn on top of the support: that is the true scale, not a bug.
