# Interactive sim starter pack

Eight graded simulations for MyOpenSTEM questions. In each, the student manipulates a widget, the widget writes the result into the visible answer box, and the **server** grades by recomputing the outcome from that answer. The browser only draws and animates, and the correct answer is never sent to the page.

| Sim | Subject | The student manipulates | Answer box | Graded outcome | Guide |
|---|---|---|---|---|---|
| `projectile` | Physics | a launch angle slider, then Launch | angle in degrees | the shot lands within a tolerance of a target (both angles that reach it score) | [projectile-sim.md](projectile-sim.md) |
| `freefall` | Physics | a release height slider, then Drop | height in meters | the fall time on a named planet is within a tolerance of a target time | [freefall-sim.md](freefall-sim.md) |
| `incline` | Physics | a ramp angle slider, then Release | angle in degrees (0 to 60) | the block's acceleration with kinetic friction is within a tolerance of a target | [incline-sim.md](incline-sim.md) |
| `spring` | Physics | mass tokens (50, 100, 200 g) hung on a spring | total mass in grams (0 to 1000) | the stretch is within a tolerance of a marked line | [spring-sim.md](spring-sim.md) |
| `pendulum` | Physics | a string length slider, then Swing | length in meters | the small-angle period on a named planet is within a tolerance of a target | [pendulum-sim.md](pendulum-sim.md) |
| `circuit` | Physics | resistor buttons that toggle series or parallel | `S:10,22\|P:47,100` | the ammeter current is within a tolerance of a target; every resistor used exactly once | [circuit-sim.md](circuit-sim.md) |
| `titration` | Chemistry | a burette volume slider with a live pH meter and curve | base volume in mL | the volume is within a tolerance of the equivalence point | [titration-sim.md](titration-sim.md) |
| `punnett` | Biology | two parent genotype buttons and a live Punnett square | `Tt x tt` | the percentage of offspring showing the asked phenotype equals a target | [punnett-sim.md](punnett-sim.md) |

All eight use the String question type. Each guide has a ready-to-paste sample question (the `control` and `qtext` blocks), what the sim shows the student, and the test commands. A sim needs one line in the question code, `loadlibrary("<name>")`, plus the sample question's setup and scoring calls.

## Writing another

`docs/sim-authoring.md` is the contract and the mechanics, with the mistakes that cost time on these eight. A new sim is a library, a help page, a doc with a sample question, and three tests.

## Testing

```sh
sh tests/sims_all.sh          # every sim: unit, engine and live tests, three live stacks at a time
LIVE=0 sh tests/sims_all.sh   # skip the live tests (about 15 seconds)
```

`tests/sims_together.php` checks that all the libraries load in one process, share no function names, and never reuse a DOM id on one page. The live tests run as a student in the real assessment app against an isolated throwaway stack.

## Open design question

Students get unlimited tries and, in most sims, the exact result of each try (a landing distance, a measured period, a pH). They can reach the target by adjusting until it matches, without computing anything. The grade measures reaching the target, not calculating the answer. If you want the calculation graded, options are capping tries, hiding the readout, or requiring one committed try. None is built in; each sim's guide notes it.
