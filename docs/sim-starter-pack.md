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

Each sample question is a single-part String question. Each guide has a ready-to-paste sample question (the `control` and `qtext` blocks), what the sim shows the student, and the test commands, and a **predict-first variant** of the same question: a two-part Multipart question whose part 1 asks for the calculation and whose part 2 is the sim (see below). A sim needs one line in the question code, `loadlibrary("<name>")`, plus the sample question's setup and scoring calls.

## Importing the pack

`docs/sim-starter-pack.imas` is an importable question library with one sample question per sim and one predict-first variant per sim: 16 questions in a library called **Interactive sims starter pack**, with **Physics**, **Chemistry** and **Biology** sub-libraries. The libraries are open to all and the questions can be used and copied as a template.

1. The server needs the sim libraries (`assessment/libs/<name>.php`), so deploy first. A question that loads a library the server doesn't have shows an error.
2. Sign in as an administrator, open `/admin/importlib.php` (Admin, then Import Question Libraries) and upload the file. Only administrators can import libraries.
3. Leave the defaults: all four libraries selected, "Use rights in import", and "Update existing if not edited locally". Press **Import Libraries**. A first import reports 4 new libraries, 16 new questions and 16 new library items. The variants are filed in the same subject library as their sim and have a description that contains "predict first", so a teacher can tell them from the sample.
4. The libraries are stored as open to all (library use rights 8, the importer's own "Open to all" option), so any teacher can browse them in the question library when adding questions to an assessment.

Importing the file again creates nothing new. If a sim's sample question has been improved and the pack regenerated, importing updates that question in place.

To regenerate the pack after changing a sim's sample question (PHP runs in a container on this machine):

```sh
podman run --rm -v "$PWD":/app:z -w /app docker.io/library/php:8.4-apache-bookworm php util/makesimpack.php
```

It reads the `control` and `qtext` blocks from `docs/<name>-sim.md`, so the pack and the guides cannot drift. `php util/makesimpack.php --check` fails if the committed file is stale, and it refuses any line the importer would mangle (a line that is exactly `CONTROL` or `QTEXT`, or one over 4000 bytes). A question's `LASTMOD` is kept unless that question's content changed, because the importer only updates a question that is newer than the one it already has.

## Writing another

`docs/sim-authoring.md` is the contract and the mechanics, with the mistakes that cost time on these eight. A new sim is a library, a help page, a doc with a sample question, and three tests.

## Testing

```sh
sh tests/sims_all.sh          # every sim: unit, engine and live tests, three live stacks at a time
LIVE=0 sh tests/sims_all.sh   # skip the live tests (about 15 seconds)
```

`tests/sims_together.php` checks that all the libraries load in one process, share no function names, and never reuse a DOM id on one page. `tests/sim_pack.sh` imports the pack through the real importer in a throwaway stack and checks what it stored. `tests/sim_pack_roles.sh` checks the pack the way people meet it: an administrator imports it, a teacher finds the questions in the library picker and adds them to assessments in the browser (one per sim, plus one holding the whole pack), and a student plays them, running each sim's own live test against the question the teacher added. It takes about 15 minutes and is not part of `tests/sims_all.sh`. `tests/pilot_roles.sh` runs the same teacher and student steps against a site that is already running and already has the pack, such as the pilot: `PILOT_CONFIRM=yes PILOT_BASE=https://hw.oerbookshelf.app PILOT_SSH=<ssh host with docker> sh tests/pilot_roles.sh`. It writes to that site's database (a throwaway teacher, student and course, removed afterwards), so it takes a snapshot of every table's row count and checksum first, removes only what the three new ids made, puts the pack questions' statistics back, and fails if any table other than `php_sessions` differs afterwards. It refuses to run if `projteach` or `projstu` already exist, and needs no administrator password. The live tests run as a student in the real assessment app against an isolated throwaway stack.

## Trial and error, and the predict-first variants

In the sample questions students get unlimited tries and, in most sims, the exact result of each try (a landing distance, a measured period, a pH). They can reach the target by adjusting until it matches, without computing anything: the grade measures reaching the target, not calculating the answer.

Each sim therefore also has a **predict-first variant** of its question (a section in its guide, with the question code to paste). It is a two-part question: part 1 asks the student to calculate a number (the mass that stretches the spring to the line, the release height for the fall time, the equivalence volume, ...), graded by the server with a tolerance matched to the sim's own band, and part 2 is the same sim. The parts are graded independently and are worth half each. Nothing locks the sim: a student can still tune part 2 without calculating, and then scores half. What the variant grades is the calculation.

Other options remain open and are not built: capping tries in the assessment settings (an assessment setting, no code), hiding or rounding the readout, or locking the sim until part 1 is answered. Each sim's guide notes them.
