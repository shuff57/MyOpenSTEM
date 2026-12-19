# Writing a graded simulation

A sim is a macro library that gives a question an interactive widget. The student manipulates the widget, the widget writes the result into the visible answer box, and the **server** grades by recomputing the outcome from that answer. The reference implementation is `assessment/libs/projectile.php` with `docs/projectile-sim.md`. Read both first.

## The contract

1. **Browser draws, server grades.** The page JS only draws and animates. It never decides a score. The correct answer is never sent to the browser. The page may carry the problem (givens, target, tolerance), which the student can see anyway.
2. **Grade by outcome.** Recompute what the student's answer *does* and compare with the target. Do not compare strings to one stored answer. Every valid answer must pass, for example both launch angles for one projectile target.
3. **One visible answer box**, String question type unless the sim truly needs several parts. The sim writes the box and fires `input` and `change` events. It fires nothing when restoring. Typing a valid value in the box updates the sim. An invalid typed value is ignored without error.
4. **Restore:** on init, take the box's value first, then the server-supplied saved answer, else a neutral default. Reopening a question must not look like a new answer (no events, no autosave).
5. **Box index:** `$qn-1` for a single-part question, `1000*$qn+$part` for multipart. This is the same as `vmgetlistener` in `virtmanip.php`.
6. **Multipart answers:** never `reset()` an array answer. Use a part-aware unwrap like `projpickanswer` in `projectile.php`.
7. **Reachability:** the sample question picks the target from a hidden valid answer, so a solution always exists. State in the doc how.
8. **Score cannot be guessed.** A blank, junk, out-of-range or the literal word `wrong` must score 0. Use the `$answer = "wrong".$stua` pattern from `projscore`.
9. **No answer leaks:** the grading call, worked answer and correct values must not appear in the markup or the extracted scripts.

## Mechanics that cost time before

- **Macros:** register every callable in `$allowedmacros` (`array_push($allowedmacros, ...)`). Question code can call nothing else. Core functions like `floor`, `round`, `max`, `min` are allowed by default. For joining an array use `joinarray($a, " or ")`, not `implode`.
- **Names:** prefix **every** PHP function, helpers included, with the library name (`freefall_range`, not `range`). Two libraries loaded together fatal on a redeclared name. Library file names must match `^[A-Za-z0-9_]+$`. Grep `assessment/libs` and `assessment/macros` before choosing.
- **Emitted JS:** inline, no CDN. No `$`, no backticks, no `//` comments in what you emit, because question text goes through variable interpolation and AsciiMath processing. Defer setup with `initstack.push(function(){ ... })` (the client runs each script with `window.eval`, then drains `initstack`). Guard against double init with a `data-ready` attribute. Generate DOM ids with `uniqid()` so two sims on one page do not collide.
- **Cast every param** (`floatval`, `intval`). Escape any text you emit. JSON-encode config with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.
- **Accessibility:** an `sr-only` description with the problem, labelled controls, keyboard operable, `aria-live` status for results, `prefers-reduced-motion` skips animation. Drawing is `aria-hidden`; the box carries the answer.
- **Canvas:** size the scale for the **worst case across the full control range**, not a typical value. A projectile bug clipped every shot of 75 degrees and up because the scale fit a typical arc. Test the extremes.
- **Seeds:** real question seeds are `rand(1,9999)`, but the PRNG correlates tiny consecutive seeds, so test across the range. `engineSeeds()` in `tests/sim_engine.php` does this. Check that the control's step size can still score on every seed.
- **Help page:** `assessment/libs/<name>.html` is required, or `libhelp.php` will not list the library. Copy the structure of `projectile.html`.
- **PHP is not installed on this machine.** Use podman. Plain PHP: `podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/<name>.php`. Engine tests need the app image's extensions: `SIM=<name> podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/<name>_question.php`.

## Deliverables for sim `<name>` (all new files)

| File | Purpose |
|---|---|
| `assessment/libs/<name>.php` | the library |
| `assessment/libs/<name>.html` | help page (house format) |
| `docs/<name>-sim.md` | what it does, the sample question in fenced blocks ` ```control `, ` ```qtext ` and, if not String, ` ```qtype `, a "Design note" on trial and error, the test commands |
| `tests/<name>.php` | library unit tests: physics/chemistry/biology math against hand-computed values, scoring of every valid and invalid answer, markup, injection, box index, restore, no-answer-leak |
| `tests/<name>_question.php` | engine test using `tests/sim_engine.php`: the doc's sample question through the real engine and scorer across `engineSeeds()`, script survives `filter()` byte-identical, nothing leaks, every valid answer scores, junk scores 0, the control step can score on every seed, engine noise is clean |
| `tests/<name>_live.py` | live test using `tests/sim_live_lib.py`, run as `SIM=<name> sh tests/sim_live.sh` |

**Add it to the starter pack:** put an entry for your sim in `$meta` in `util/makesimpack.php` (its subject library and the one-line description teachers see), then regenerate `docs/sim-starter-pack.imas` with `php util/makesimpack.php` (see `docs/sim-starter-pack.md`) and commit it. The generator fails if a sim has a doc but no entry, and `tests/sim_pack.sh` fails if the pack is stale or doesn't import. Its `SUBJECTS` table in `tests/sim_pack_import.py` is a separate copy on purpose, so a mistake in `$meta` is caught; add your sim there too.

The live test is the one that matters most. It must cover: the sim renders in the real app; a wrong answer through the app's Submit scores 0; a right answer scores full marks and the gradebook record holds it; every valid alternative answer scores; reopening restores the answer; and a student who only uses the sim's control, never types and never submits, has the answer flushed by the app's autosave on unload and restored. Read the problem from the page and compute the expected answer **independently in Python**.

**Mutation check (required):** run the live test against a copy of the library whose grading is broken (`PROJV_LIB=/tmp/<copy>.php SIM=<name> sh tests/sim_live.sh`) and confirm it fails on the grading checks. Do the same with a copy that stops firing the answer-box events and confirm the autosave checks fail. Report both results. A test that cannot fail proves nothing.

## The predict-first variant of a sim's question

Besides the sample question, a sim can have a **predict-first variant**: a two-part question whose part 1 asks for the calculation (a number, graded by the server) and whose part 2 is the sim. Without it a student can reach the target by adjusting until the readout matches, without calculating. The variant grades the calculation. It does not lock the sim; the two parts are graded independently and are worth half each.

`docs/spring-sim.md` ("Predict-first variant") and `tests/spring_predict_live.py` are the worked example. A variant is:

- **Four fenced blocks in `docs/<name>-sim.md`**, in a section headed "Predict-first variant": ` ```predict-title ` (one line, the description teachers see in the question list), ` ```predict-qtype ` (`multipart`), ` ```predict-control ` and ` ```predict-qtext `. The pack builder, the live seed and the tests read these by name. The existing blocks of the doc (` ```control `, ` ```qtext `, ` ```qtype `) stay the single-part sample, untouched.
- **Part 1 is a unique, checkable number.** Ask for the quantity the student would otherwise tune, only when it is determined (a mass from x = m g / k, a length from the period, a height from the fall time). If the quantity is not unique (two launch angles land on the same spot), ask for a different one that is (the time of flight at the angle, a range, a pH). Use `$anstypes = array("number","string")`, `$answer[0]` the exact value and `$abstolerance[0]` (or `$reltolerance`) set so that the part-1 band equals the band the sim accepts, so a student who calculates correctly and then reproduces it in the sim scores both parts.
- **Part 2 is the sim with the part number**: `<name>setup($stua,$thisq,1,array(...))` with `$stua = $stuanswers[$thisq]`, and `<name>score($stua, ..., 1)` as `$answer[1]`. The sim's box is then `#qn1001` and part 1's is `#qn1000`.
- **`$showanswer` is an array**, one entry per part.
- **A test, `tests/<name>_predict_live.py`**, run as `SIM_VARIANT=predict SIM=<name> sh tests/sim_live.sh`. Import the problem parser and the independent formulas from `<name>_live.py` (guard that file's final `run([...])` with `if __name__ == "__main__":` so the import does not run its suite). Cover: both boxes exist and no `#qn0`; the sim's controls write to part 2's box only, and typing in part 1's box does not move the sim; both right scores 100%, calculation only 50%, sim only 50%, neither 0%, through the real Submit; part 1 accepts values inside the band and rejects values just outside it; part 1 junk (`abc`, `12abc`) scores 0 for that part; a tampered part 2 earns nothing; both answers survive Submit and a reload; no browser errors. Show the test fails with a broken `$answer` and with grading on the wrong part (mutation check, as for the sample).
- **The pack and the tests pick it up from the doc.** Run `php util/makesimpack.php` after adding the blocks. `tests/sim_pack.sh`, `tests/sim_pack_roles.sh` and `tests/sims_all.sh` expect one extra question per variant and run `<name>_predict_live.py` when it exists.

## Housekeeping

- **Trust the physics over the brief.** If a number in your brief disagrees with a hand calculation, do the calculation, follow it, say so in your report, and assert the correct values in the tests. (A brief once gave wrong pH values; the delegate caught it.)
- **Nothing above the Submit button may change height when the answer box loses focus.** Pressing Submit first takes focus from the box, which fires `change`, and a sim that answers with a sentence in a status line grows that line by a row on a phone-width window. The button moves under the finger, the click lands on the container, and the first press submits nothing (the second one works). Reserve the longest case in advance (`min-height:2.8em;line-height:1.4` for two lines) and test it at 320 and 390 px wide: type a value, note the Submit button's position, blur the box, and require the same position (`scenario_phone_submit` in `tests/titration_live.py`). A sim that writes its sentence later, such as the spring when its bounce ends, has the same problem on a timer rather than on blur, and its longest sentence can take three rows (`min-height:4.2em;line-height:1.4`): measure the button before and after the sentence lands (`scenario_phone_submit` in `tests/spring_live.py`; the incline's result sentence, written when the block stops, is the same case in `tests/incline_live.py`).
- Importing `sim_live_lib` or running Python tests leaves an untracked `tests/__pycache__/`. Delete it before you commit.
- `engineJsonConfig($disp)` in `tests/sim_engine.php` extracts a flat JSON config from a script that follows the projectile pattern. If yours does not, write your own extraction in your engine test.

## Testing input limits

- **A limit needs a test whose input would pass without it.** The random sample question cannot reach a cap (its hidden answer sits well inside the range), and an input that merely misses the target proves nothing. Build a fixed question whose target is the value just past the cap, assert as a precondition that the capped value *would* hit it, and then assert it scores 0. `circuitFixedRow` in `tests/circuit_question.php`, `springFixedRow` and `inclineFixedRow` do exactly this. Reviews found that a library which dropped the resistor check, the 1000 g cap, or the 60 degree cap still passed every other test.
- **The live test cannot choose the random problem**, so it cannot test a limit by itself. Cover limits in the engine test through the real scorer, and keep the unit test as well.
- **One live attempt allows 3 submits** (`defattempts` is 3 in `tests/sim_live_seed.php`). Plan each scenario within that, and call `fresh_attempt()` to start another.
- **`engineJsonConfig` needs a flat JSON config** (no nested objects). If yours nests, write your own extraction.

## Running everything

`sh tests/sims_all.sh` runs the all-libraries-together check (`tests/sims_together.php`), then each sim's unit, engine and live tests and its phone-width check (`tests/sim_phone_layout.py` at 390 by 844: the sim fits, no control sticks out, and the Submit button does not move after a control is used or when the answer box loses focus), also for its predict-first variant (`SIM_VARIANT=predict`; the sim's box is then `#qn1001`), three live stacks at a time (`LIVE=0` skips the live tests; `JOBS`, `SIMS` and `LOGS` are described in the script). Sims are discovered from `docs/<name>-sim.md`, so a new sim is picked up when its doc exists. `tests/sims_together.php` fails if a library defines a function that does not start with its own name, registers a macro twice, or reuses a DOM id.

The live tests run in Chromium at 1000 by 1300 by default. To run any of them in another browser or window size, set `PROJV_BROWSER=firefox` (or `chromium`), `PROJV_VIEWPORT=390x844`, and, when the installed Playwright expects a different Firefox revision than the one on disk, `PROJV_BROWSER_PATH=/path/to/firefox`. For example `PROJV_BROWSER=firefox PROJV_VIEWPORT=390x844 SIM=circuit sh tests/sim_live.sh`. Each run prints the browser and window it used on its first line. Every live test also honors `DOCKER` (default `podman`) for its own database and app-container calls, so `DOCKER=docker` works, and so does the path of a script that forwards to a container engine elsewhere. Scenarios that set their own window size (freefall, pendulum, spring, punnett) keep it.

**WebKit (Safari's engine) and phone emulation.** The WebKit that Playwright downloads needs Ubuntu libraries this Fedora machine lacks, so run it in the official Playwright image and connect to it: `podman run -d --name pw-server --network host --ipc=host --init mcr.microsoft.com/playwright:v1.63.0-noble sh -c 'cd /tmp && npx -y playwright@1.63.0 run-server --port 3010 --host 127.0.0.1'`, then `PROJV_BROWSER=webkit PROJV_BROWSER_WS=ws://127.0.0.1:3010/ SIM=circuit sh tests/sim_live.sh`. The version in the image tag and in `npx playwright@...` must be the installed Python `playwright` version (`python3 -c "import importlib.metadata as m; print(m.version('playwright'))"`). The browser runs in the container with the host's network, and the database calls still go through `DOCKER` on the host. Stop it with `podman rm -f pw-server`. `PROJV_DEVICE="iPhone 13"` (any name from Playwright's device list, such as `Pixel 7`) emulates that phone's window, pixel ratio, user agent and touch, and presses the app's Submit button with a tap instead of a click; with the old titration library, the first Submit tap of an emulated iPhone posted nothing, which is the phone bug the layout checks look for. It is an emulation in a desktop browser engine, not a real device; the sim controls are still driven with clicks.

`tests/sim_phone_layout.py` checks any sim's layout at the window size you give it: the sim's box fits, no control sticks out past an edge, and the sim does not make the page scroll sideways. Run it through the harness, for example `SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 SIM=circuit sh tests/sim_live.sh`. It also lists controls under 24 by 24 px as notes, which are not failures.

When running containers in parallel on one directory, mount it with `:z` (shared SELinux label), not `:Z`. With `:Z` each container takes the label from the others and loses access to the files.

## What not to do

- Do not edit `tests/sim_*`, `tests/projectile*`, `assessment/libs/projectile.*` or `docs/projectile-sim.md`. If the shared kit has a bug, report it and work around it.
- Do not touch containers you did not create. `sim_live.sh` creates and removes its own.
- Do not push, open a PR or switch the remote. Make **one local commit** on your own branch.
