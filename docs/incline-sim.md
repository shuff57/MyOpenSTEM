# Inclined plane simulation

An interactive, graded question. A block rests on an adjustable ramp. The student tilts the ramp with a slider (or types the angle), presses **Release**, watches the block slide with a running clock, and reads the measured acceleration. The goal is a ramp angle at which the block accelerates down the ramp at a target value. Students can release as many times as they like. Only the angle left in the answer box is graded.

Library: `assessment/libs/incline.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Canvas, slider, animation, clock | Browser (inline JS from `inclinesetup`) | Display only. Never decides a score. |
| Angle | The visible answer box (`#qn<N>`) | The slider and the box stay in sync both ways. Typing a valid angle (0 to 60) moves the ramp; anything else is ignored without error. |
| Grading | Server, `inclinescore()` calling `inclineaccel()` | Recomputes the block's acceleration at the student's angle and compares it with the target. |

Physics: with kinetic friction coefficient μ and g = 9.8 m/s², the block slides at a = g(sin θ − μ cos θ) when that is positive. When tan θ ≤ μ the block does not move and a = 0. On 0° to 90° the acceleration rises steadily with θ, so exactly one band of angles reaches any target. Grading is by **outcome**: every angle in the band scores, not one stored angle. The correct angle is never sent to the browser. The page only gets μ, g, target, tolerance and the angle range, which the student sees anyway.

A saved answer reopens the sim at that angle. Restoring fires no `change` event, so reopening a question does not look like a new answer. If there is nothing to restore the ramp starts flat (0°), where the block does not move, so the opening position can never already be the right answer.

Releasing at an angle too shallow to overcome friction does not animate; the sim says the block does not move and shows 0 m/s². Previous releases stay on the canvas as faint trails (the last five).

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("incline")
$mu = round(rand(2,9)/20,2)
$g = 9.8
$lo = max(15,ceil(inclineangle(1,$mu,$g)))
$th = rand($lo,50)
$target = round(inclineaccel($th,$mu,$g),1)
$tol = 0.1
$stua = $stuanswers[$thisq]
$sim = inclinesetup($stua,$thisq,null,array("mu"=>$mu,"g"=>$g,"target"=>$target,"tol"=>$tol))
$answer = inclinescore($stua,$mu,$target,$tol,$g)
$band = inclineband($target,$tol,$mu,$g)
$showanswer = "Any ramp angle from ".$band[0]." to ".$band[1]." degrees"
```

Question Text:

```qtext
<p>A block rests on a ramp whose surface has a coefficient of kinetic friction of $mu. Use g = $g m/s<sup>2</sup>. Set the ramp angle so that the block accelerates down the ramp at $target m/s<sup>2</sup> (give or take $tol m/s<sup>2</sup>).</p>
<p>Release the block as many times as you like. The angle in the box is the one that is graded.</p>
$sim
<p>Ramp angle (degrees): $answerbox</p>
```

**Reachability.** `$th` is a hidden angle from 15° up to 50°, never below `inclineangle(1,$mu,$g)`, the angle that gives 1 m/s². The target is that angle's acceleration rounded to 0.1, so the target is always at least 1 m/s² (never the "does not move" 0), and the hidden angle itself always scores because the rounding error is at most 0.05, under the tolerance of 0.1.

**The step trap.** `da/dθ = g(cos θ + μ sin θ)` per radian, at most about 0.19 m/s² per degree. The slider moves 0.1° at a time, so one step changes a by at most 0.02 and the tolerance of 0.1 gives a continuous passing band of at least 1° (so at least nine slider positions once rounded to the 0.1° grid; the tests see 10 to 17) on every seed. A coarser step with this tolerance would risk a band that falls between two slider positions. `tests/incline_question.php` scans every slider position through the real scorer on every test seed.

## Predict-first variant

The sample question rewards reaching the target, and a student can reach it by releasing the block at different angles until the measured acceleration matches, without calculating. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `inclinesetup` gets the part number as its third argument and the answer box is `#qn1001` (part 1 is `#qn1000`).

**What part 1 asks, and why.** Part 1 asks for the ramp angle, in degrees, at which the block accelerates down the ramp at the target. That is the quantity the student would otherwise tune, and it is determined here: the acceleration a = g (sin θ − μ cos θ) rises steadily with θ from the sliding threshold atan μ to 90°, and the sim only accepts 0° to 60°, so exactly one angle in the range gives any target a student is asked for. The target is at least 1 m/s² (the hidden angle is never below the angle that gives 1), so it is never the "does not move" 0 where every angle below the threshold would tie. The calculation is θ = atan(μ) + asin(a / (g sqrt(1 + μ²))), which follows from a = g sqrt(1 + μ²) sin(θ − atan μ). No other quantity needed to be chosen instead.

**Tolerance.** The sim accepts every angle whose acceleration is within `$tol` of the target. Between the two angles where a = target − tol and a = target + tol the passing band is 1.07 to 1.63 degrees wide on every seed. Part 1 is a plain number with a symmetric tolerance, so it is centred on the middle of that band (`$mid`) with half the band's width as its absolute tolerance (`$half`). Its band then equals the band the sim accepts: a student who calculates the angle (to the nearest tenth of a degree is fine) and sets it in the sim scores both parts, and an angle that scores in the sim scores in part 1. The middle of the band differs from the exact angle for the target by less than 0.01 degree. The edges are the real-valued ones the grader uses, not the 0.1 degree rounded `inclineband` values, which are only for `$showanswer`.

```predict-title
Inclined plane, predict first: calculate the ramp angle, then set it to make the block accelerate at the target
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("incline")
$mu = round(rand(2,9)/20,2)
$g = 9.8
$lo = max(15,ceil(inclineangle(1,$mu,$g)))
$th = rand($lo,50)
$target = round(inclineaccel($th,$mu,$g),1)
$tol = 0.1
$band = inclineband($target,$tol,$mu,$g)
$low = inclineangle($target-$tol,$mu,$g)
$high = inclineangle($target+$tol,$mu,$g)
$mid = ($low+$high)/2
$half = ($high-$low)/2
$exact = inclineangle($target,$mu,$g)
$anstypes = array("number","string")
$abstolerance = array($half)
$stua = $stuanswers[$thisq]
$sim = inclinesetup($stua,$thisq,1,array("mu"=>$mu,"g"=>$g,"target"=>$target,"tol"=>$tol))
$answer = array($mid, inclinescore($stua,$mu,$target,$tol,$g,1))
$showanswer = array("theta = atan(mu) + asin(a / (g sqrt(1 + mu^2))) = atan(".$mu.") + asin(".$target." / (".$g." times sqrt(1 + ".$mu."^2))) = ".round($exact,2)." degrees (any angle from ".$band[0]." to ".$band[1]." degrees scores)", "Any ramp angle from ".$band[0]." to ".$band[1]." degrees")
```

```predict-qtext
<p>A block rests on a ramp whose surface has a coefficient of kinetic friction of $mu. Use g = $g m/s<sup>2</sup>. The block should accelerate down the ramp at $target m/s<sup>2</sup> (give or take $tol m/s<sup>2</sup>).</p>
<p><strong>Part 1.</strong> Calculate the ramp angle, in degrees, at which the block accelerates down the ramp at $target m/s<sup>2</sup>. Use a = g (sin &theta; &minus; &mu; cos &theta;). To the nearest tenth of a degree is fine.</p>
<p>Ramp angle (degrees): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now set the ramp to that angle in the simulation, so that the block accelerates down the ramp at $target m/s<sup>2</sup>. Release the block as many times as you like. The angle in the box is the one that is graded.</p>
$sim
<p>Ramp angle (degrees): $answerbox[1]</p>
```

`$showanswer` has one entry per part. Part 1 is graded as a plain number, so the typed value `abc` or `12abc` scores nothing for that part. Part 2 is graded by `inclinescore` with the part number 1, so it reads the second box and nothing else.

## Functions

| Function | Returns |
|---|---|
| `inclinesetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `inclinescore($stua, $mu, $target, $tol, [$g], [$part])` | Use as `$answer`. Returns the student's answer if the acceleration at that angle is within `$tol` of `$target`, otherwise a value that can never equal it. |
| `inclineaccel($theta, $mu, [$g])` | Acceleration down the ramp in m/s². 0 when the block does not move. Angle in degrees. |
| `inclineangle($a, $mu, [$g])` | The angle (degrees, unrounded) at which the acceleration is `$a`. At or below 0 it gives the sliding threshold, atan μ. |
| `inclineband($target, $tol, $mu, [$g])` | `array(low, high)`, the angles to 0.1° that score. Good for `$showanswer`. |

`inclinesetup` options: `mu`, `g` (default 9.8), `target`, `tol` (all in m/s² where relevant), `title` (screen reader description).

For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Tests

```sh
# lib functions, hand-computed physics, scoring, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/incline.php

# the sample question through the real engine and scorer, across engineSeeds(), including the slider-step proof
SIM=incline podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/incline_question.php

# the real app, as a student, in a real browser (see docs/sim-authoring.md and tests/sim_live.sh)
SIM=incline sh tests/sim_live.sh
```

`sim_live.py` for this sim is `tests/incline_live.py`. It covers: render, the canvas at 0°, 60° and just above the sliding threshold (nothing touches the canvas edge), wrong and right answers through Submit, the gradebook record, both ends of the passing band, a value just outside the band, reopening, and a student who only moves the slider and never types or submits (autosaved on unload and restored).

## Design note: trial and error

Students get unlimited releases and an exact measured acceleration, so they can reach the target by adjusting until the number matches, without computing anything. The grade measures reaching the target, not calculating the angle. If you want to grade the calculation, options are to cap the number of releases, hide the measured acceleration, or require a committed single release. Those are product decisions, so none is built in.
