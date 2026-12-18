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
