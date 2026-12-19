# Projectile launcher simulation

An interactive, graded question. The student sets a launch angle with a slider (or types it), presses **Launch**, watches the projectile fly, and tries to land it on a target. Students can test as many angles as they like. Only the angle left in the answer box is graded.

Library: `assessment/libs/projectile.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Canvas, slider, animation | Browser (inline JS from `projsetup`) | Display only. Never decides a score. |
| Angle | The visible answer box (`#qn<N>`) | The slider and the box stay in sync both ways. Typing an angle works with a keyboard or screen reader. |
| Grading | Server, `projscore()` calling `projrange()` | Lands the shot with the student's angle and checks it against the target zone. |

Grading is by **outcome**, not by matching one angle. Every reachable target has two angles that hit it (θ and 90° − θ when launching from the ground), and both score. The correct angle is never sent to the browser. The page only gets speed, target, tolerance, launcher height and g, which the student sees anyway.

A saved answer reopens the sim at that angle. Restoring fires no `change` event, so reopening a question does not look like a new answer.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("projectile")
$v0 = rand(15,25)
$th = rand(20,70)
$h = 0
$target = floor(projrange($v0,$th,$h))
$tol = max(1,round($target*0.03,1))
$stua = $stuanswers[$thisq]
$sim = projsetup($stua,$thisq,null,array("v0"=>$v0,"target"=>$target,"tol"=>$tol,"h"=>$h))
$answer = projscore($stua,$v0,$target,$tol,$h)
$showanswer = "Launch at ".joinarray(projangles($v0,$target,$h)," or ")." degrees"
```

Question Text:

```qtext
<p>A launcher fires a ball at $v0 m/s from ground level. Set the launch angle so the ball lands on the green target, $target m from the launcher (give or take $tol m). Ignore air resistance and use g = 9.8 m/s<sup>2</sup>.</p>
<p>Launch as many test shots as you like. The angle in the box is the one that is graded.</p>
$sim
<p>Launch angle (degrees): $answerbox</p>
```

`$th` is only used to pick a target that is always reachable. `floor` keeps the target at or below the true range, so rounding can never push it out of reach.

## Predict-first variant

The sample question above rewards landing the ball on the target, and a student can do that by launching test shots until one lands, without calculating. This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `projsetup` gets the part number as its third argument and `projscore` as its last, and the answer box is `#qn1001` (part 1 is `#qn1000`).

**What part 1 asks, and why.** Part 1 asks for the **smaller** of the two launch angles that land on the target, the one below 45 degrees. The angle is the quantity a student would otherwise tune with the slider, so it is the right thing to calculate. It is not unique by itself (theta and 90 minus theta both land on the target, and the sim scores both), so the question restricts it to the one below 45 degrees. That makes the answer determined, and it is also what a calculator gives: sin(2 theta) = g d / v0^2, so theta = (1/2) arcsin(g d / v0^2), and arcsin returns an angle of at most 90 degrees, so theta is at most 45. The time of flight is not a good alternative: the two angles that land on the target have different flight times, so it is not unique either unless it is also restricted, and it needs the angle first anyway. The range at a stated angle would be unique but does not connect to the target the sim asks for.

Part 1 is graded as a plain number. Part 2 still accepts either angle, so a student who finds the larger one in the sim scores part 2, and part 1 asks only for the smaller one.

**The part-1 tolerance.** The sim accepts any angle whose landing distance is within `$tol` meters of the target, which is a band of angles. Near the lower root the range rises with the angle (it is v0^2 sin(2 theta) / g), so the band is the interval from theta_lo = (1/2) arcsin((d - tol) g / v0^2) to theta_hi = (1/2) arcsin((d + tol) g / v0^2), except that when the top of the band, d + tol, is past the maximum range v0^2 / g the band runs on past 45 degrees up to 90 minus theta_lo. That interval is not symmetric around the exact angle, and a number question has one symmetric tolerance. So part 1 uses the smaller of the two half-widths, rounded down to 0.01 degree. Every angle part 1 accepts is therefore inside the band the sim accepts, and a student who calculates correctly and types the same angle into the sim scores both parts. Over every random problem (speeds 15 to 25, hidden angles 20 to 70) the smallest half-width is 0.67 degree, so an answer rounded to 0.1 degree always scores.

**The target is kept below the maximum range.** The sample question takes `floor` of the range, and when v0^2 / g is a whole number (21 m/s gives 45 m) a hidden angle of 45 degrees would put the target exactly at the maximum range, where the two angles are the same single angle of 45 degrees. The variant takes the floor of the range minus 0.01 m, so the target is always strictly below the maximum range, the two angles are distinct, and "the smaller one" is well defined. It is still reachable, because it is below the range of the hidden angle.

**When the two angles are close.** If the target is near the maximum range, the two angles are close to 45 degrees and to each other, and the larger one can fall inside the part-1 band. Part 1 then accepts it, because it is within the stated tolerance of the exact answer (about 1.4 percent of the random problems).

```predict-title
Projectile, predict first: calculate the smaller launch angle, then launch at it to land on the target
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("projectile")
$v0 = rand(15,25)
$th = rand(20,70)
$h = 0
$g = 9.8
$target = floor(projrange($v0,$th,$h)-0.01)
$tol = max(1,round($target*0.03,1))
$ang = 90/pi*arcsin($g*$target/($v0*$v0))
$anglo = 90/pi*arcsin(($target-$tol)*$g/($v0*$v0))
$ratiohi = ($target+$tol)*$g/($v0*$v0)
$anghi = 90-$anglo
if ($ratiohi<1) { $anghi = 90/pi*arcsin($ratiohi) }
$angtol = floor(100*min($ang-$anglo,$anghi-$ang))/100
$anstypes = array("number","string")
$abstolerance = array($angtol)
$stua = $stuanswers[$thisq]
$sim = projsetup($stua,$thisq,1,array("v0"=>$v0,"target"=>$target,"tol"=>$tol,"h"=>$h,"g"=>$g))
$answer = array($ang, projscore($stua,$v0,$target,$tol,$h,$g,1))
$showanswer = array("sin(2 theta) = g d / v0^2 = ".$g." times ".$target." divided by ".($v0*$v0)." = ".round($g*$target/($v0*$v0),4).", so theta = (1/2) arcsin of that = ".round($ang,1)." degrees, the smaller angle (the other one is ".round(90-$ang,1)."; any angle within ".$angtol." degrees of the smaller one scores)", "Launch at ".joinarray(projangles($v0,$target,$h)," or ")." degrees")
```

```predict-qtext
<p>A launcher fires a ball at $v0 m/s from ground level. The green target is $target m from the launcher (give or take $tol m). Ignore air resistance and use g = 9.8 m/s<sup>2</sup>. For a launch from the ground, the range is R = v<sub>0</sub><sup>2</sup> sin(2&theta;) / g.</p>
<p><strong>Part 1.</strong> Calculate the launch angle that makes the ball land on the target. Two angles do this, and they add up to 90 degrees. Give the smaller one, the angle below 45 degrees, to the nearest 0.1 degree.</p>
<p>Launch angle (degrees): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now launch the ball in the simulation so that it lands on the target. Launch as many test shots as you like. Either of the two angles scores. The angle in the box is the one that is graded.</p>
$sim
<p>Launch angle (degrees): $answerbox[1]</p>
```

## Functions

| Function | Returns |
|---|---|
| `projsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `projscore($stua, $v0, $target, $tol, [$h], [$g])` | Use as `$answer`. Returns the student's answer if it lands within `$tol` of `$target`, otherwise a value that can never equal it. |
| `projrange($v0, $angle, [$h], [$g])` | Landing distance in meters. Angle in degrees. |
| `projangles($v0, $distance, [$h], [$g])` | The angles (0 to 90, to 0.1) that reach `$distance`. Empty if out of reach. Good for `$showanswer`. |

`projsetup` options: `v0`, `target`, `tol`, `h` (launcher height, default 0), `g` (default 9.8), `title` (screen reader description).

For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Writing the next sim the same way

1. Draw and animate in the browser, with no CDN dependency and no answer data.
2. Write the student's final state into the visible answer box and fire `input` and `change` events. Do not fire them when restoring.
3. Reopen from the saved answer.
4. Grade in PHP by recomputing the outcome from what the student submitted.
5. Keep the emitted JS free of `$`, backticks and `//` comments. Question text goes through variable interpolation and AsciiMath processing, and they will mangle those.

## Tests

```sh
# lib functions, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/projectile.php

# the sample question through the real engine and scorer (needs the app image's extensions)
podman run --rm -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/projectile_question.php

# canvas, slider, answer box, restore, multipart, reduced motion (python3 playwright)
python3 tests/projectile_browser.py [screenshot.png]

# engine renders -> browser replays it like the assessment client and a "student" plays ->
# the answer left in the box goes back through the real scorer (python3 playwright + podman)
python3 tests/projectile_e2e.py [screenshot.png]

# no shot at 65 to 90 degrees leaves the canvas (python3 playwright; needs php or podman)
python3 tests/projectile_steep.py [outdir]

# the real app, as a student, in a real browser (about 45 seconds; see below)
sh tests/projectile_live.sh
```

`projectile_live.sh` builds an isolated stack (its own network, its own MySQL, its own app container on a free local port), applies all migrations, seeds a course with the sample question from this file, and drives a student through the real assess2 client: render, Submit with a wrong and a right angle, both roots, the gradebook record, reopening, and slider-only autosave. It always removes what it created and never touches other containers. It needs podman (or `DOCKER=docker`), python3 playwright, and an app image that matches your tree.

| Variable | Default | Use |
|---|---|---|
| `APP_IMAGE` | `localhost/studio-release-app:latest` | The app image to run |
| `PROJV_LIB` | `assessment/libs/projectile.php` | Test a different copy of the library |
| `PROJV_SHOTS` | unset | A directory to save screenshots into |
| `DB_IMAGE` | `docker.io/library/mysql:8.4` | The database image |

## What is and isn't verified

Verified by the tests above: the library, the sample question through the real question engine and scorer, the browser behaviour, and a browser-to-scorer round trip that replays the scripts the way the assessment client does (`window.eval`, then draining `initstack`).

**Verified in a live app session** (2026-12-19): the app image with `projectile.php` mounted in, a fresh MySQL with all migrations applied, a seeded course and assessment, and a student driven in Chromium. In the real assess2 client: the sim renders inside the question; Submit posts to `assess2/scorequestion.php`; a wrong angle scores 0 and a correct one 10 of 10; the gradebook record holds the 10 points; reopening the page restores the angle; and a student who only moves the slider and never submits has the angle flushed by the app's own autosave (`assess2/autosave.php`, sent on unload) and restored, without being scored.

That is now a repeatable test: `tests/projectile_live.sh` (see Tests). It checks the library under test, since the app image has only `projectile.php` and `projectile.html` mounted over its own copies. It was also run against two deliberately broken copies of the library (one that never awards credit, one that stops firing the answer-box events), and each failed on exactly the checks it should.

**Not verified:** the teacher-side gradebook view, a multipart question in the live app (the box index is covered by the unit and browser tests), other browsers, and phone-width layout. After Submit the app redraws the question, so the sim reopens at the submitted angle with the earlier trajectories cleared.

## Design note: trial and error

Students get unlimited launches and an exact landing distance, so they can reach the target by adjusting until it hits, without computing anything. The grade measures hitting the target, not calculating the angle. If you want to grade the calculation, options are to cap the number of launches, hide the landing distance, or require a committed single shot. Those are product decisions, so none is built in.
