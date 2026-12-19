# Free-fall drop simulation

An interactive, graded question. An object is dropped from rest on a named planet with a known gravitational acceleration. The student chooses the **release height** with a slider (or types it) so that the fall takes a target time. **Drop** animates the fall with a running clock and shows the measured fall time, so students can test as many heights as they like. Only the height left in the answer box is graded.

Library: `assessment/libs/freefall.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Tall scale, ground, object, clock, animation | Browser (inline JS from `freefallsetup`) | Display only. Never decides a score. Previous drops stay as faint markers with their height and time. |
| Height | The visible answer box (`#qn<N>`) | The slider and the box stay in sync both ways. A typed number above 0 and up to the slider top moves the sim. Anything else is ignored without an error. |
| Grading | Server, `freefallscore()` calling `freefalltime()` | Falls the object from the student's height and checks `t = sqrt(2h/g)` against the target time. |

Grading is by **outcome**: any height whose fall time is within `tol` seconds of the target scores, not one stored height. The hidden height is never sent to the browser. The page gets g, the target time, the tolerance and the slider range, which the student sees anyway.

A saved answer reopens the sim at that height. The sim restores from the box first, then the server's saved answer, else a neutral default (half the slider range). Restoring fires no `input` or `change` event, so reopening a question does not look like a new answer.

Blank, non-numeric (including `19.6 m`), zero, negative, above-range heights and the word `wrong` all score 0.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("freefall")
$names = array("Earth","the Moon","Mars","Jupiter")
$gs = array(9.8,1.6,3.7,24.8)
$pl = rand(0,3)
$g = $gs[$pl]
$name = $names[$pl]
$h0 = rand(round(1.2*$g,0),round(8*$g,0))
$T = round(freefalltime($h0,$g),1)
$tol = 0.1
$stua = $stuanswers[$thisq]
$sim = freefallsetup($stua,$thisq,null,array("planet"=>$name,"g"=>$g,"target"=>$T,"tol"=>$tol))
$answer = freefallscore($stua,$g,$T,$tol)
$w = freefallwindow($T,$tol,$g)
$showanswer = "Release height about ".round(freefallheight($T,$g),1)." m (any height from ".round($w[0],1)." to ".round($w[1],1)." m)"
```

Question Text:

```qtext
<p>An object is dropped from rest on $name, where the gravitational acceleration is $g m/s<sup>2</sup>. Set the release height so that it reaches the ground after $T s, give or take $tol s. Ignore air resistance.</p>
<p>Drop it as many times as you like. The height in the box is the one that is graded.</p>
$sim
<p>Release height (meters): $answerbox</p>
```

**Reachability.** `$h0` is a hidden random height, between 1.2 g and 8 g meters, so the fall takes about 1.5 to 4 s on every planet. The target `$T` is that fall time rounded to 0.1 s. Rounding moves the time by at most 0.05 s, which is inside `$tol = 0.1`, so `$h0` itself always scores and a solution exists on every seed. `$h0` is only used to pick `$T`.

**The step trap.** The height that scores spans `2 g T tol` meters (from `g(T - tol)^2 / 2` to `g(T + tol)^2 / 2`), because `dt/dh = 1/(g t)`. That is smallest at low g and short times: on the Moon at 1.5 s it is only about 0.5 m wide. A slider with a fixed step of 0.5 m could step right over it. `freefallsetup` therefore picks the step from the problem: the largest of 1, 0.5, 0.2, 0.1, 0.05, 0.02, 0.01 m that is at most a third of that window, so at least two slider positions score (the step is capped at 1 m, so large windows still get a fine slider). That holds whenever the window is at least 0.06 m wide, which covers every target and tolerance the sample question can produce (fewest scoring positions: 3, over 24 seeds and over a sweep of all four planets, targets 0.5 to 6 s and tolerances 0.05, 0.1 and 0.2 s). For a window narrower than that the step falls back to 0.01 m and the guarantee no longer holds, so keep `$tol` and `$T` out of that territory if you change the sample. The slider runs from one step to `freefallmaxheight(g, T, tol)`, which is room for a 5 s fall in whole meters (Moon 20 m, Earth 123 m, Mars 47 m, Jupiter 310 m). The scale is drawn for that maximum on every planet, so the object never leaves the canvas. The server uses the same two helpers, so the scorer and the sim cannot disagree about the range.

## Predict-first variant

The sample question above rewards reaching the target time, and a student can reach it by dropping from different heights until the clock matches, without calculating. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `freefallsetup` gets the part number as its third argument and the answer box is `#qn1001` (part 1 is `#qn1000`).

**What part 1 asks, and why.** The release height, in meters, from which the fall takes the target time. The sim has no drag and no initial speed (the object is dropped from rest and `freefalltime` is exactly `sqrt(2h/g)`), so the height is determined by the givens on the page: h = g t<sup>2</sup> / 2 with g and the target time t. It is unique (the fall time rises with the height, so one height gives one time), which makes it a checkable number. The target time is the rounded one the student sees; the hidden `$h0` only picks it and is never used in grading.

**The tolerance.** The sim accepts every height whose fall time is within `$tol` seconds of the target, which is the window from g (t - tol)<sup>2</sup> / 2 to g (t + tol)<sup>2</sup> / 2 meters. That window is not symmetric about g t<sup>2</sup> / 2 (it reaches g t tol + g tol<sup>2</sup> / 2 above and g t tol - g tol<sup>2</sup> / 2 below), so a plain plus or minus on the textbook value would leave part 1 and the sim disagreeing by g tol<sup>2</sup> / 2 (0.05 m on Earth) at one end. Part 1 therefore uses the window itself: `$answer[0]` is its midpoint and `$abstolerance` is its half width, g t tol. The band is then exactly the sim's band: a height scores in part 1 if and only if it scores in the sim, and the textbook height g t<sup>2</sup> / 2 is always inside it, so a student who calculates correctly and drops from that height scores both parts. Part 1 is graded as a plain number: `19.6 m` and `12abc` score 0.

```predict-title
Free fall, predict first: calculate the release height for the target fall time, then set it in the sim
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("freefall")
$names = array("Earth","the Moon","Mars","Jupiter")
$gs = array(9.8,1.6,3.7,24.8)
$pl = rand(0,3)
$g = $gs[$pl]
$name = $names[$pl]
$h0 = rand(round(1.2*$g,0),round(8*$g,0))
$T = round(freefalltime($h0,$g),1)
$tol = 0.1
$w = freefallwindow($T,$tol,$g)
$mid = ($w[0]+$w[1])/2
$anstypes = array("number","string")
$abstolerance = array(($w[1]-$w[0])/2)
$stua = $stuanswers[$thisq]
$sim = freefallsetup($stua,$thisq,1,array("planet"=>$name,"g"=>$g,"target"=>$T,"tol"=>$tol))
$answer = array($mid, freefallscore($stua,$g,$T,$tol,1))
$showanswer = array("h = g t^2 / 2 = ".$g." m/s^2 times (".$T." s)^2 divided by 2 = ".round(freefallheight($T,$g),2)." m (any height from ".round($w[0],2)." to ".round($w[1],2)." m scores)", "Release height about ".round(freefallheight($T,$g),1)." m (any height from ".round($w[0],1)." to ".round($w[1],1)." m)")
```

```predict-qtext
<p>An object is dropped from rest on $name, where the gravitational acceleration is $g m/s<sup>2</sup>. It must reach the ground after $T s, give or take $tol s. Ignore air resistance.</p>
<p><strong>Part 1.</strong> Calculate the release height, in meters, from which the fall takes $T s. Use h = g t<sup>2</sup> / 2. Any height whose fall time is within $tol s of $T s is accepted.</p>
<p>Release height (meters): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now set the release height in the sim so that the object reaches the ground after $T s, give or take $tol s. Drop it as many times as you like. The height in the box is the one that is graded.</p>
$sim
<p>Release height (meters): $answerbox[1]</p>
```

Run it with `SIM_VARIANT=predict SIM=freefall sh tests/sim_live.sh`; `tests/freefall_predict_live.py` covers the two boxes, each of the four score combinations, the band edges (the same height typed in both boxes scores both parts just inside either end of the window and neither just outside), junk and a tampered part 2, and the reload.

## Functions

| Function | Returns |
|---|---|
| `freefallsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `freefallscore($stua, $g, $T, $tol, [$part])` | Use as `$answer`. Returns the student's answer if the fall time from that height is within `$tol` of `$T`, otherwise a value that can never equal it. |
| `freefalltime($h, [$g])` | Fall time in seconds, `sqrt(2h/g)`. 0 for a zero or negative height. |
| `freefallheight($t, [$g])` | The height whose fall takes `$t` seconds, `g t^2 / 2`. |
| `freefallwindow($T, $tol, [$g])` | `array(lowest, highest)` heights that score. Good for `$showanswer`. |
| `freefallmaxheight($g, $T, $tol)` | The top of the slider range and of the accepted answers, whole meters. |
| `freefallstep($g, $T, $tol)` | The slider step in meters. |

`freefallsetup` options: `planet` (name shown in the status line), `g` (default 9.8), `target` (seconds), `tol` (seconds), `title` (screen reader description).

For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Tests

```sh
# lib functions, hand-checked physics, scoring, step sweep, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/freefall.php

# the sample question above through the real engine and scorer across engineSeeds()
# (needs the app image's extensions)
podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/freefall_question.php

# the real app, as a student, in a real browser (see below)
SIM=freefall sh tests/sim_live.sh
```

`SIM=freefall sh tests/sim_live.sh` builds an isolated stack, seeds a course with the sample question from this file, and drives a student through the real assess2 client (scenarios 1 to 6: render, typing, Drop, Submit right and wrong, both ends of the window, the gradebook record, reopening, and slider-only and Drop-only autosave). Scenarios 7 and 8 do not go through assess2: they load a standalone page built by the library under test inside the app container, to check the canvas at the minimum and maximum height on all four planets (at a 2.5 s target; the slider top is the 5 s height whenever the target plus tolerance is at most 5 s), the restore order, the box events and reduced motion. See the variables in `tests/sim_live.sh` (`APP_IMAGE`, `PROJV_LIB` to test a different copy of the library, `PROJV_SHOTS`, `DOCKER`).

`tests/freefall_live.py` checks: the sim renders; the sr-only description and the page hold the givens but no answer; typing valid and invalid heights in the box; Drop shows a fall time that matches an independent calculation; a wrong height through Submit scores 0 and a right one scores full marks and the gradebook record holds it; reopening restores the height; a height just outside either end of the window scores 0 and one just inside scores; a slider-only student (never types, never submits) has the height flushed by the app's autosave and restored without being scored; and the object stays on the canvas at the minimum and maximum height on all four planets.

## Design note: trial and error

Students get unlimited drops and an exact measured fall time, so they can reach the target by adjusting until the time matches, without computing anything. The grade measures reaching the target time, not calculating the height. If you want to grade the calculation, options are to cap the number of drops, hide the measured time, or require a committed single drop. Those are product decisions, so none is built in. Showing the time is intended here, as the projectile sim shows its landing distance.

The main design question was the slider step: a fixed coarse step can leave the Moon problems at short times with no scoring slider position at all. Deriving the step from `g`, `T` and `tol`, and proving it by scanning every slider step through the real scorer on every seed (and over a sweep of planets, targets and tolerances), fixed that.
