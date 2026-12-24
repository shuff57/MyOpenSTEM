# Offline worksheet practice replay

Run from the checkout with Python 3.9+ and PHP CLI with GD, mbstring, and PDO SQLite. Graph recovery uses the local verSHion renderer at `/opt/vershion/vershion`. Supply each frozen first-output directory and its independently prepared key.

```sh
python3 tests/stemstudio_practice_replay.py \
  --page "$GRAPH_FIRST_DIR" "$GRAPH_KEY_JSON" \
  --page "$INTEGER_FIRST_DIR" "$INTEGER_KEY_JSON"
```

`--php-command` accepts a PHP executable or a container command. A container command must accept stdin, run in the checkout and accept PHP arguments. The inputs go over stdin. A read-only checkout and renderer mount with networking disabled work for Podman.

```sh
runner="podman run --rm --pull=never --network=none --security-opt label=disable -i -v $PWD:/app:ro -v $RENDERER_DIR:/opt/vershion:ro -w /app --entrypoint php $PHP_IMAGE"
python3 tests/stemstudio_practice_replay.py --php-command "$runner" \
  --page "$FIRST_DIR" "$KEY_JSON"
```

## Inputs

- Each first-output directory contains the original `draft.json`, its digest-bound `native.json` report from the first-output worker, and its content-addressed `studio-*.png` crops. Reuse the untouched export. PHP uses disposable storage and never writes to these inputs or the checkout.
- The independent key contains ordered `tasks` with distinct printed `number` values. An integer task has `prompt` containing the printed equation and `answer` containing its exact integer solution. The imported problem must include the matching variable and a printed answer line.
- A graph task has `equation`, slope numerator `m`, denominator `d`, intercept `b`, Boolean `requireIntercept`, and a valid two-point `answer` such as `"0,1;1,3"`. It can also provide `expected_equation` and the independently identified original `crop_sha256`.
- Read grid bounds, unit spacing, and numbered tick intervals from the worksheet. Supply `grid` on the task or key with integer fields `xmin`, `xmax`, `ymin`, `ymax`, `xstep`, `ystep`, `xlabels`, and `ylabels`. Use label interval zero for an unnumbered axis. For older keys with no structured grid, use `--grid PAGE XMIN XMAX YMIN YMAX XSTEP YSTEP XLABELS YLABELS`. `PAGE` is the 1-based position of the corresponding `--page`. Keys may also give `heading` and `directions` for independent text checks.

## Results

The JSON reports the archived first output and current replay separately. Each stage breaks `auto_ready` into `fixed_ready` and `randomized_ready`. The first stage uses the archived grading report and the draft’s recorded practice settings. For an active line board it also compares the original grid, label intervals and required intercept against the independent key. Only the replay exercises every generated version. Divide the first stage’s `randomized_ready` count by all reference tasks for first-upload coverage. Report replay recovery separately. Keep missing and failed exercises in the denominator. A page error with a readable key records one failure per reference task. An unreadable key requires resolving the denominator before reporting a rate. The replay checks original prompt, key and crop preservation, saves and reloads the activity draft, and checks each distinct offered version with a real native seed. It solves the displayed equations independently and checks the graph setup against the supplied grid. Correct, wrong, and blank responses go through the native scorer. Where possible, the graph test submits two points away from the y-axis and checks whether the directions require the intercept. Held versions can be exercised through the private teacher preview, while assignment readiness comes from the reopened draft without teacher approval.

Exit `0` means all replayed tasks qualify automatically and the first output had no correctness failures. Exit `1` includes unresolved teacher holds, unsupported replay tasks, and correctness failures. Exit `2` indicates unreadable input or a worker failure. The harness requires no particular hold or version count.

The archived native report binds the exact first draft bytes. The isolated replay reissues the already recorded ready receipts under a temporary test secret for local recovery. Coverage is limited to slope-intercept graphing (including horizontal lines and exact half-unit points) and additive integer equations with a printed variable answer line. For a grid with unnumbered arrow tips, record the last selectable intersections in `grid` and the extra squares per side in `grid_stroke_extent.units_past_outermost_intersections`. It checks source-crop identity and grid parameters against an independently read key. Fresh model extraction, raster recognition accuracy, browser drawing, and publishing are outside this replay.
