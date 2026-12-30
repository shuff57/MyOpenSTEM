# Maintaining the Studio figure library

Studio builds a small local program from the [MIT-licensed verSHion figures crate](https://github.com/LeftHandDev57/verSHion/tree/c03f86cfa41dc8dc62e41ed9062ecb75f8cd5b49/crates/figures). The same program supplies the picker images, control definitions, edited previews and saved diagrams. No model, credential, running verSHion app or bookSHelf checkout is needed.

The [worksheet importer](../deploy/nas/prepare-vershion.sh) still uses the older document engine at `62265c89be5876162f9a3f2b6428035ca9e2375a` and its existing patches. See the [two NAS mounts](../deploy/nas/README.md#assignment-studio-runtime). Keep their checkouts and output directories separate.

## Check a checkout without writing to it

Run these commands from the MyOpenSTEM root. The first works with just Python and the tracked files.

```sh
python3 -B util/studio_figures.py check
node tests/stemstudio_figure_controls.mjs
node tests/stemstudio_figure_preview.mjs
python3 -B tests/test_stemstudio_figures.py
```

The fast check verifies the pin, adapter, patches, generator, ordered editable rows and PNG digests against [the snapshot](../img/studio/vershion.lock.json). It also checks the picker map and retained public images. It ignores the independent bookSHelf and native catalogs. The snapshot detects drift in a reviewed checkout. It cannot authenticate an untrusted source or package. The preview test runs this check too.

## Build the matching package

Use a trusted Linux x86-64 glibc build machine with Python 3.12 or newer, Git, binutils including `readelf`, and a private, dedicated cache outside any web root. The current target is `x86_64-unknown-linux-gnu` with glibc at most 2.36. Use Rust 1.101.0 (4fe83d837) and Cargo 1.101.0 (6b5fa4792) with a linker and native build tools. A local rootless Podman image containing that toolchain can supply the build tools. Add `--image LOCAL_IMAGE` to every command that invokes Cargo. The image must already exist. The build mounts only its temporary source archive, private Cargo home and target directory. It uses a single build job. Use separate caches for concurrent builds.

Set `source_dir` to a trusted local checkout at the [full revision](../deploy/nas/figures/revision), currently `c03f86cfa41dc8dc62e41ed9062ecb75f8cd5b49`. Set `package` to a **new** directory under an existing private parent. Commands accept `--cache PATH` to override `~/.cache/studio-figures`. Cargo configuration can silently change the compiler. Native builds reject `.cargo/config` and `.cargo/config.toml` in or above the staged workspace, including the cache and its parents. Use a different private cache or a clean build image if your home directory has such a file. Leave the dedicated Cargo home at `CACHE/cargo` free of configuration overrides in either mode.

```sh
source_dir=/path/to/verSHion
package=/path/to/packages/figures-c03f86cf
test "$(git -C "$source_dir" rev-parse HEAD)" = "$(cat deploy/nas/figures/revision)"
python3 -B util/studio_figures.py fetch --source "$source_dir"
python3 -B util/studio_figures.py build --source "$source_dir" --runtime "$package"
python3 -B util/studio_figures.py check --runtime "$package"
node tests/stemstudio_figure_runtime.mjs "$package"
```

Only the explicit `fetch` step can download locked Cargo dependencies. Skip it if the cache is populated. It never fetches a verSHion branch. The other commands use the committed tree and frozen dependencies. Podman builds run with networking disabled. A missing object, wrong commit, changed license or lockfile, unsupported toolchain, stale generated file or existing package destination stops the operation. The tools never switch, clean or patch the supplied checkout.

- `build` compiles the archived figure crate in the independent `crates/figures-wasm` workspace using its own [reviewed lock digest](../deploy/nas/figures/cargo-lock.sha256). The native target uses bundled fonts at 1.5× scale. The builder checks the executable reported by Cargo, its platform and its required glibc version. It regenerates the catalog projection and every default PNG in scratch space and compares them to the checkout before packaging.
- `check --runtime PATH` takes an existing trusted package, checks its manifests, license, lock, executable, notices and embedded contract, then compares its actual output with the tracked files. `check --source PATH` builds from the pinned tree and does the same comparison without publishing a package. These checks use temporary cache space and leave the catalog, sources and supplied package unchanged.
- Keep `figures`, `source.json`, `build.json`, `Cargo.lock`, `LICENSE` and the entire `licenses/` directory together. The latter contains dependency metadata, bundled font attribution, font licenses and available dependency notices. The [verSHion MIT text](../includes/vendor/vershion/LICENSE) must match the pinned source. Review redistribution terms before changing dependencies.
- In a disposable instance of the target PHP image, mount the package read-only at `/opt/vershion-figures`. Run the app tests below before deployment. Studio checks the embedded contract and requires an explicit matching browser contract when previewing or applying. If the package is missing or out of sync, existing images stay available and new worksheet conversion and redraw requests stop before inference. A complete cached import can still be reopened.

## Update to a reviewed revision

1. Review the candidate on the upstream main branch, including the registry, `param_schema`, opening overrides, answer rules, fonts and dependencies. Verify the full commit independently. A feature branch can be tested in a separate private staging copy. Never make a moving branch the installation pin.
2. In a clean MyOpenSTEM development checkout edit `deploy/nas/figures/revision`. Compare `sha256sum "$source_dir/crates/figures-wasm/Cargo.lock"` with `deploy/nas/figures/cargo-lock.sha256`. Only replace that digest after reviewing dependency changes. Keep the upstream lockfile intact. Reconcile changes to licenses and any obsolete patch hunks. Fetch missing locked dependencies explicitly if needed.
3. To regenerate the editable library and build its matching package in one operation, run the following. The runtime destination must be new. To rehearse privately, add `--studio-dir PATH` pointing to a copy of the whole existing `img/studio` directory to both Python commands.

```sh
python3 -B util/studio_figures.py update --source "$source_dir" --runtime "$package"
python3 -B util/studio_figures.py check --runtime "$package"
git status --short -- deploy/nas/figures util img/studio
```

4. Inspect the added, changed and missing IDs for both the catalog and rendered images. Review any new figures and student copies. Run the tests below. Commit the input pins, adapters, generated catalog, snapshot and new public images together. Keep the built package out of Git. A deployment uses `build` against those committed files. Use a development checkout for `update`, since installing a set of files uses individual renames.
5. Preserve the complete historical image set and writable question-image volume. Roll back the app and matching runtime together, keeping image files referenced by work saved after the upgrade. Avoid deleting a PNG based on current picker use alone.

The generator keeps other top-level properties, independent `shelf-` and `native-` rows, sections and editable source files. It never crawls books or writes questions. Refresh that content separately and retain the entire verSHion subset, including key order. The old combined `studio_catalog.py BINARY BOOK_DOCS` command is retired.

### What a new generator needs

[The adapter](../deploy/nas/figures/renderer.rs) walks the registry and calls the public v2 schema. [The projection](../util/studio_catalog.py) derives a new figure's name, description, subject and ordered fields. Existing Studio subject filters remain stable. Existing forms still receive `[label, editorKind, rangeText, openingValue]` followed by a fifth metadata object. That object carries the exact type, bounds, step, ordered choices, palette, data columns, hint, contextual caption and conditional student edit as applicable. A slider step describes the slider. Teachers can still type in-range decimal values between steps.

A compatible new ID needs no hardcoded control list. To support a new field type or schema version, update the projection, JavaScript form and import checks, PHP validation, native adapter and tests together. Removed IDs or settings, changed types, narrower ranges, removed choices, changed data column counts and changed opening values for sparse v2 diagrams need an explicit migration. Unknown saved settings preserve the old artwork and can be downloaded for recovery. They cannot be silently applied. The internal dot-plot marker `dot_layout: true` is redundant and accepted.

The `figureImages` map takes a generator slug to a `vs-<PNG SHA256>` image ID. A new unedited diagram uses that ID and keeps the generator slug in `source`. Older bare IDs still name the exact original image. Existing templates with answer coordinates keep that art too. Applying an edit saves a `studio-<SHA256>` PNG in the question-image directory. A teacher file contains the generator `id` and sparse `params`. The student receives only the chosen image and its description. Never put a teacher JSON export or marked answer key into the student copy.

## What matches at this pin

Compared with the previous Studio pin (`aa2c97e3`), `c03f86cf` keeps all 222 figures and 4,952 settings in the same order. Only the `buffer-curves` opening image changed. The previous PNG remains available to saved worksheets. All 182 student PNGs are byte-for-byte identical.

The coordinate grid supports independent horizontal and vertical tick marks. Turn on `x_tick_marks` or `y_tick_marks` to mark an axis even when gridlines and numbers are hidden. Both default to off.

| Comparison | Result |
| --- | --- |
| Registry IDs and order | 222 of 222 |
| Upstream v2 fields, including opening values, options, bounds and hints | 4,941 of 4,941 |
| Additional compatible Studio settings | 11, for 4,952 total |
| Opening PNGs reproduced from omitted and fully explicit controls | 222 of 222 |
| Browser student edits reproduced against the native student render at opening | 182 of 182 |
| Unmodified upstream census versus Studio SVG bytes | 10,372 of 10,398 equal, 7 extra local cases, none missing |
| Additional student SVGs against pristine upstream | 181 of 182 equal |

The 27 differences across 10,580 shared SVG cases comprise 25 neutral periodic-table captions, one ammonia spatial model and one burette. The periodic table accounts for both the opening and student drawing differences. The census covers upstream examples, setups and control probes. It does not establish correctness for every combination of teacher input.

### Studio adaptations and limits

- The builder selects rendering-only hunks from the old figures, holdout and science patches. It keeps `unloaded_length`, `loaded_length`, `no_load_label` on spring, `polygons`, `shape_shade`, `shape_fill` on coordinate-grid, and `circle_point`, `clock_hours`, `connect_points`, `break_x`, `break_y` on scatterplot. It also preserves manual text-axis aliases and a neutral periodic-table caption.
- [Worksheet adjustments](../deploy/nas/figures/worksheet.patch) keep the first tick beside a positive axis break, improve polygon labels, distinguish the three ammonia bonds, match burette scales and trim excess space around measured spring pairs. For a burette, turning off apparatus labels also removes the reading guides. The [diagnostic hooks](../deploy/nas/figures/diagnostics.patch) distinguish an editor instruction from an actual drawing without parsing localized text. The renderer rejects malformed or clipped scatterplot pairs, residuals without a valid fit, and malformed bar data. Clear the scatterplot data for blank axes. Manual worksheet-axis repairs with no supplied points stay blank.
- The schema is a flat form. It omits desktop layout, draggable handles and general control relevance rules. Studio uses contextual captions from the renderer, adds standalone names for 34 blank labels, distinguishes duplicates and hides selected inactive controls. At opening, 100 contextual captions occur in 17 figures. The 96 existing local subject overrides preserve course filters. Static worksheet images do not replay animations.
- There are 40 generators without a native answer pair. To enumerate them, run the snippet below. A few explicit answer checkboxes can still be turned off independently. A student copy can include givens, construction marks, guides or labels that reveal what a particular task asks. Review the actual student image, description, printable worksheet and answer key before use. For titrations, **Hide marked points** also clears the old half-equivalence switch.
- Limits include 500 characters for single-line fields, 24,000 for long text, lists and data, 60,000 bytes per settings object and 16 megapixels per PNG. The previous importer could store longer single-line text even though its renderer truncated it at 500 characters. Studio now reports the excess before rendering. The drawing library validates selected formats. It cannot infer a teacher's intent or judge every formula or data set. New molecular drawings require the matching offline RDKit preparation. The Studio server never executes the teacher's JSON as code.

```sh
python3 -B - <<'PY'
import json
with open('img/studio/catalog.json', encoding='utf-8') as source:
    library = json.load(source)
for slug in library['figureImages']:
    controls = library['figures'][slug][3]
    if not any('student' in field[4] for field in controls.values()):
        print(slug)
PY
```

## Release checks

Use the same cache and optional image flags for the offline upstream comparison. It builds the native upstream and adapted registries in temporary directories, calls the upstream SVG census, and checks that only reviewed exceptions differ. Review a change to the exception list before accepting a new baseline.

```sh
python3 -B tests/stemstudio_figure_upstream.py --source "$source_dir"
node tests/stemstudio_figure_runtime.mjs "$package"
php tests/stemstudio_figure_render.php
php tests/stemstudio_converter_render.php
php tests/stemstudio_pipeline.php
python3 -B tests/stemstudio_figure_browser.py
python3 -B tests/stemstudio_activity_browser.py
python3 -B tests/stemstudio_target_editor.py
python3 -B tests/stemstudio_figure_roundtrip.py --output /path/to/new-private-output -- php tests/stemstudio_figure_bridge.php
```

Run the PHP tests only in a disposable application with the matching read-only figures mount, PHP GD, PDO SQLite, mbstring, `timeout`, `prlimit` and temporary writable `assessment/qimages`. The browser tests need Python Playwright and Chromium. The activity and location editors use a local API fixture. Set `PHP_BIN` to a PHP executable or wrapper for their template. Use the same catalog in the PHP and browser test directories.

The last command accepts a container command after `--`. It intercepts requests locally and uses the real renderer, the revision-checked update and reload of a synthetic SQLite draft, student HTML and worksheet conversion. It writes ten numbered PNGs for blind review. The last one checks independent axis ticks without gridlines or numbers. When edits hide labels or guides, the test checks that the old description remains a teacher hint and that only the new description reaches students. It also exercises bare IDs, legacy titration guides, unsupported settings and invalid results. It does not test database creation or make provider calls.

For authenticated checks, set `STUDIO_TEST_TEACHER` and `STUDIO_TEST_PASSWORD` for a synthetic teacher in a disposable local installation with no configured providers. Use its numeric course and assessment IDs. Run `python3 -B tests/stemstudio_figure_endpoint.py --port PORT --course COURSE --assessment ASSESSMENT` against the loopback service. Repeat with `--no-figures` in a disposable instance without a package, and with the manifest and executable deliberately mismatched. Keep the original package intact. Confirm stored images, links and grading positions still refer to the same artwork after upgrading a populated fixture.
