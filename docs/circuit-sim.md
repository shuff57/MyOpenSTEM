# Series and parallel circuit simulation

An interactive, graded question. The student has a battery and three or four resistors and has to wire all of them so an ammeter reads a target current. Each resistor is a button that moves it between the **series chain** and the **parallel bank**. The schematic redraws as they click: battery, series resistors in line, parallel resistors as branches, and an ammeter showing the current. The equivalent resistance is not shown.

Library: `assessment/libs/circuit.php`. Question type: **String**.

## How it works

| Part | Where | Job |
|---|---|---|
| Schematic, resistor buttons, ammeter | Browser (inline JS from `circuitsetup`) | Display only. Never decides a score. |
| Wiring | The visible answer box (`#qn<N>`) | Text such as `S:10,22\|P:47,100`. Clicking a button rewrites it. Typing a valid wiring updates the sim. |
| Grading | Server, `circuitscore()` calling `circuitcurrent()` | Checks every resistor is used exactly once, computes the current, compares with the target. |

The answer text lists the series resistor values after `S:` and the parallel ones after `P:`, as in `S:10,22|P:47,100`. Either list may be empty (`S:10,22,47|P:`). Order inside a list does not matter. Spaces and letter case are ignored. A single resistor in `P` behaves like a series one, which is fine.

Grading is by **outcome**, not by matching one arrangement. The server parses the text and checks that the values are exactly the given resistors (each used once, nothing invented, nothing dropped, no zero or negative values). Then `R = sum(series) + 1 / sum(1/r over the parallel bank)` (the bank term is 0 when it is empty), `I = V / R`, and the answer scores when `|I - target| <= tol`. Every wiring that reaches the current scores. A blank, malformed, wrong-multiset or negative answer, and the word `wrong`, score 0.

An invalid typed value is ignored by the sim without an error. The hidden wiring the target came from is never sent to the browser. The page only gets the battery voltage, the resistor values, the target and the tolerance, which the student sees anyway.

On reopening, the sim restores from the answer box first, then from the saved server value, else it starts with every resistor in series. Restoring fires no `change` event, so reopening a question does not look like a new answer.

## Sample question

Question type: **String**.

Common Control:

```control
loadlibrary("circuit")
$prob = circuitproblem(rand(1,1000000))
$V = $prob[0]
$R = $prob[1]
$target = $prob[2]
$tol = $prob[3]
$rlist = joinarray($R,", ")
$stua = $stuanswers[$thisq]
$sim = circuitsetup($stua,$thisq,null,array("V"=>$V,"R"=>$R,"target"=>$target,"tol"=>$tol))
$answer = circuitscore($stua,$V,$R,$target,$tol)
$showanswer = "Any wiring that reads $target A (give or take $tol A), for example ".circuitexample($V,$R,$target,$tol)
```

Question Text:

```qtext
<p>A battery of $V volts and resistors of $rlist ohms are available. Wire all of them, each one exactly once, so that the ammeter reads $target A, give or take $tol A. Each resistor is either in the series chain or in the parallel bank. Click a resistor to move it between the two.</p>
$sim
<p>Your wiring, written as S: the series resistor values, a bar, then P: the parallel resistor values (like S:r1,r2|P:r3, with the ohm values in place of r1, r2, r3): $answerbox</p>
```

`circuitproblem` draws everything from the one integer the engine gave it, so the control code gives the same problem again when the answer is scored. It picks a battery of 6, 9 or 12 V and 3 or 4 resistors from 10, 15, 22, 33, 47, 68 and 100 ohms (repeats allowed), splits them at random into a hidden series group and a hidden parallel group, and rounds the resulting current to 0.01 A to make the target. So a solution always exists. `tol` is the larger of 0.01 A and 2% of the target. The resistors are listed in ascending order, so the order gives nothing away.

The draw is repeated until the problem is a real puzzle: the resistors are not all equal, the starting all-series wiring does not already read the target, and no more than half of the wirings do. So at least one wrong arrangement always exists, and the sim never opens already solved.

## Predict-first variant

The sample question above rewards reaching the current, and a student can reach it by clicking resistors until the ammeter matches, without calculating (see the design note). This variant asks for the calculation first, as part 1 of a two-part question, and then the same sim as part 2. Each part is graded by the server on its own and is worth half the points. Nothing locks part 2 until part 1 is answered: the point is that the calculation is graded, not that the sim is hidden.

Question type: **Multipart**. The sim sits in part 2, so `circuitsetup` gets the part number as its third argument and its answer box is `#qn1001` (part 1 is `#qn1000`). The clicks on the resistor buttons write the wiring into part 2's box only.

**What part 1 asks.** The total resistance, in ohms, that the circuit has to have for the ammeter to read the target current: R = V / I. The wiring itself is not unique (several arrangements of the same resistors can read the target, and a single resistor in the parallel bank behaves like a series one), so part 1 does not ask for a wiring. The total resistance is the one quantity every passing wiring has in common, and the sim never shows it (it shows only the current), so it can only be found by calculating or by trying wirings. The question text gives the battery voltage and the target current and the label says ohms, so the unit is part of the question.

**Part 1 tolerance.** The sim accepts a wiring when |I - target| is at most `$tol`, so the resistances it accepts run from V / (target + tol) to V / (target - tol). That band is not symmetric around V / target, and a number answer only takes a symmetric band, so part 1 uses the narrower (lower) half-width, `$abstolerance = V tol / (target (target + tol))` ohms. Every resistance part 1 accepts then reads a current the sim accepts. A student who calculates R = V / target and builds a circuit with that resistance reads the target current exactly, so scores both parts. Part 1 asks for V / target, with the target as printed (rounded to 0.01 A), so the answer is exact for the problem the student sees. Over about 27,000 seeds spread across the range the narrowest part 1 band was 0.26 ohm (12 V, resistors 10, 10, 10 and 15 ohms, target 0.87 A), so rounding the answer to the nearest tenth of an ohm always scores. The sim's own band is wider than part 1's, most of all where the target current is small (its upper edge, V / (target - tol), runs away as the tolerance approaches the target), and part 1 deliberately does not widen to match.

```predict-title
Series and parallel circuits, predict first: calculate the total resistance, then wire the resistors to read the target current
```

```predict-qtype
multipart
```

Common Control:

```predict-control
loadlibrary("circuit")
$prob = circuitproblem(rand(1,1000000))
$V = $prob[0]
$R = $prob[1]
$target = $prob[2]
$tol = $prob[3]
$rlist = joinarray($R,", ")
$rtot = $V/$target
$rtol = $V*$tol/($target*($target+$tol))
$anstypes = array("number","string")
$abstolerance = array($rtol)
$stua = $stuanswers[$thisq]
$sim = circuitsetup($stua,$thisq,1,array("V"=>$V,"R"=>$R,"target"=>$target,"tol"=>$tol))
$answer = array($rtot, circuitscore($stua,$V,$R,$target,$tol,1))
$showanswer = array("R = V / I = ".$V." V divided by ".$target." A = ".round($rtot,2)." ohms (any value within ".round($rtol,2)." ohms scores)", "Any wiring that reads ".$target." A (give or take ".$tol." A), for example ".circuitexample($V,$R,$target,$tol))
```

```predict-qtext
<p>A battery of $V volts and resistors of $rlist ohms are available. All of the resistors are used, each exactly once, and each one is either in the series chain or in the parallel bank. The ammeter has to read $target A, give or take $tol A.</p>
<p><strong>Part 1.</strong> Calculate the total resistance, in ohms, that the circuit has to have for the ammeter to read $target A. Use R = V / I.</p>
<p>Total resistance (ohms): $answerbox[0]</p>
<p><strong>Part 2.</strong> Now wire the resistors so that the ammeter reads $target A. Click a resistor to move it between the series chain and the parallel bank, as often as you like. The wiring in the box is the one that is graded.</p>
$sim
<p>Your wiring, written as S: the series resistor values, a bar, then P: the parallel resistor values (like S:r1,r2|P:r3, with the ohm values in place of r1, r2, r3): $answerbox[1]</p>
```

Part 1 is graded as a plain number, so `75`, `75.0` and a value within the tolerance of it all score. Part 2 is the same outcome grading as the sample question, with the part number passed to `circuitscore` so it reads `$stuanswers[$thisq][1]`; a tampered wiring (a resistor dropped or invented, extra text) scores 0 for part 2 and leaves part 1 alone.

## Functions

| Function | Returns |
|---|---|
| `circuitsetup($stua, $thisq, [$part], [$options])` | The simulation HTML. Put it in the question text beside `$answerbox`. |
| `circuitscore($stua, $V, $R, $target, $tol, [$part])` | Use as `$answer`. Returns the student's answer if it is a valid wiring of exactly the resistors in `$R` and reads `$target` within `$tol`, otherwise a value that can never equal it. |
| `circuitcurrent($V, $series, $parallel)` | The current in amps for arrays of series and parallel ohm values. |
| `circuitproblem($seed)` | `array(volts, resistors, target, tol)` as described above. |
| `circuitparse($text, [$R])` | `array('S' => ..., 'P' => ...)` for a well-formed wiring (and, given `$R`, an exact use of those resistors), else null. |
| `circuitexample($V, $R, $target, $tol)` | One passing wiring as answer text. Good for `$showanswer`. |

`circuitsetup` options: `V`, `R` (array of ohm values), `target`, `tol`, `title` (screen reader description). For a multipart question pass the part number as the third argument and use `$stuanswers[$thisq][$part]`.

## Tests

```sh
# lib functions, parsing, scoring, markup, injection (needs only php)
podman run --rm -v "$PWD":/app:Z -w /app docker.io/library/php:8.4-apache-bookworm php tests/circuit.php

# the sample question through the real engine and scorer, every wiring on many seeds
SIM=circuit podman run --rm -e SIM -v "$PWD":/app:Z -w /app --entrypoint php localhost/studio-release-app:latest tests/circuit_question.php

# the real app, as a student, in a real browser (about a minute)
SIM=circuit sh tests/sim_live.sh
```

`sim_live.sh` builds an isolated stack (its own network, MySQL and app container), seeds a course with the sample question from this file, and `tests/circuit_live.py` drives a student through the real assess2 client. It always removes what it created. `PROJV_LIB=/path/to/copy.php` tests a different copy of the library; `PROJV_SHOTS=dir` saves screenshots.

## Design note: trial and error

The ammeter is shown, so a student can click until the reading matches the target without computing anything. With at most four resistors there are at most 16 wirings, so this is quick. The grade measures reaching the current, not calculating the combination. To grade the calculation, options are to hide the ammeter, cap the number of changes, or ask for the equivalent resistance as well. Those are product decisions, so none is built in. A single resistor in the parallel bank behaves like a series one, and several different wirings can give the same current, so more than one answer scores.
