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
