# MyOpenSTEM on a NAS

The Compose stack runs PHP/Apache and MySQL, with named volumes for the database and application files. The web port binds to loopback by default. Set `IMATHAS_BIND` to the NAS's Tailscale address for private remote access.

Keep a Compose environment file outside the checkout. Set `IMATHAS_URL` to the origin users will open, including the port, and generate distinct values with `openssl rand -hex 24` for `IMATHAS_DB_PASSWORD`, `IMATHAS_DB_ROOT_PASSWORD`, `IMATHAS_FILE_PRESECRET`, and `IMATHAS_FILE_SIGSECRET`. Keep these values with the corresponding volumes when rebuilding or restoring the stack.

From the repository root, start the stack and initialize its empty database:

```sh
docker compose --env-file /path/to/pilot.env -f deploy/nas/compose.yaml up -d --build --wait
docker compose --env-file /path/to/pilot.env -f deploy/nas/compose.yaml exec -T --user www-data app \
  php /opt/imathas/bootstrap.php < /path/to/admin-password
```

The bootstrap reads a password of at least 12 characters from the file and creates the `pilotadmin` account. Sign in and open `/installexamples.php` to load the optional sample question library. For a code update, rebuild the app, then run `php upgrade.php` in the app container or open `/upgrade.php` as an administrator. Preserve the database and file volumes across updates.

## Shared teacher question library

From the deployment host, stream a reviewed question-bank package into the app after applying its database migrations. Keep the package outside the web root and use the same library owner course for each release. The command uses that course's owner as the library owner. Replace `123` with the course ID.

```sh
docker compose --env-file /path/to/pilot.env -f deploy/nas/compose.yaml exec -T --user www-data app \
  php /var/www/html/util/seedstemlibrary.php 123 --stdin < /path/to/reviewed-package.json
```

The package format is `myopenstem/book-library-seed`, version `1`, with a `drafts` list of Assessment Studio drafts. Each draft specifies a book and chapter, and each question needs a section. Teachers can find the questions under **Add Questions → Change source → bookSHelf Question Libraries**. The import reports added and existing questions. Replaying the same package skips matching questions. Edited questions with different content are added as new entries so existing assignments can keep using the original question IDs.

For reviewed `.imas` chapter packages from the MyOpenSTEM book authoring tools, run `php util/publishstemlibrary.php 123 /path/to/chapter.imas` in a configured app container. The command accepts several chapter files and publishes them in one transaction. Mount them outside the web root. It retains the book, chapter, section, question code and license, and gives each published revision its own question ID. A rerun skips questions with matching content. Existing course or review records keep their original IDs and permissions.

## LeftHandDev sign-in

Create a dedicated confidential client in the LeftHandDev Rauthy admin console. Use the authorization code flow, require S256 PKCE, enable the `openid` scope, and select RS256 for ID tokens. Set the redirect URI to `IMATHAS_URL` followed by `/lefthanddevcallback.php`. Use the HTTPS public URL for a live deployment.

Apply the database migration, then set `IMATHAS_LHD_CLIENT_ID` and `IMATHAS_LHD_CLIENT_SECRET` in the private Compose environment file and recreate the app container. The sign-in option appears when both values are configured.

The LeftHandDev redirect takes users to MyOpenSTEM. On the first sign-in, MyOpenSTEM creates a student record using the display name from LeftHandDev. Users who already have a MyOpenSTEM account can choose **Link an existing MyOpenSTEM account** on the sign-in page and confirm with their current password and any configured two-factor code. The connection uses the LeftHandDev account identifier. Accounts with a local password can disconnect the link from Change User Info.

## bookSHelf tutor practice

Students sign in to both apps with the same LeftHandDev account. The bookSHelf tutor can then load recent wrong-attempt counts and outcomes for individual MyOpenSTEM practice on questions from the shared Integrated Math 1 bookSHelf library. The feedback includes the book and section so the tutor can look up the lesson title. Submitted answers, grades, and names stay in MyOpenSTEM.

Apply the database migration before enabling feedback. Generate a shared key with `openssl rand -hex 32`. Set it as `IMATHAS_BOOKSHELF_FEEDBACK_SECRET` in the private NAS Compose environment and as `MYOPENSTEM_FEEDBACK_SECRET` in the bookSHelf Pages production secrets. Recreate the MyOpenSTEM app after setting or rotating the key.

## Teacher and student access requests

On the NAS, the access request forms use the applicant’s linked LeftHandDev account. Share `/requestteacher.php` for teacher requests or `/requeststudent.php` for course enrollment. The old public signup links route to these forms when enabled. Existing accounts can sign in normally and link their LeftHandDev account.

Set `IMATHAS_INSTRUCTOR_REVIEWER_ID` to the reviewer’s MyOpenSTEM user ID. The configured Course Creator and site administrators can open **Educator requests**. Approval grants Course Creator access and can add the applicant as an instructor in a course the reviewer manages. Applicants continue to use their existing account while waiting for the decision.

Students can join with a course ID and valid key or request the course teacher’s approval. Teachers open **Student access requests** from the roster or the inbox notice. Decisions appear in the applicant’s Messages.

The worker in `deploy/nas/educator-mail` uses Cloudflare Email Sending for new-request alerts from `noreply@oerbookshelf.app`. Set the `EDUCATOR_MAIL_RECIPIENT` secret to the owner mailbox and use that address as `destination_address` in a private copy of the Wrangler config. Set the worker's `REQUEST_MAIL_TOKEN` secret and set `IMATHAS_INSTRUCTOR_MAIL_URL` and the matching `IMATHAS_INSTRUCTOR_MAIL_TOKEN` in the private NAS environment file. The application saves the request and inbox notification before attempting email delivery.

## Assessment studio

Open an assessment's question editor and choose **Assessment studio**. Existing assessments use their standard scoring and hints until an educator enables a studio option. Worksheets and manually written drafts work with the model settings empty.

Set `IMATHAS_AI_OLLAMA_URL` to an Ollama server that the app container can reach. When Ollama is listening on the NAS host, use `http://host.docker.internal:11434` from the app container. `IMATHAS_AI_MODEL` and `IMATHAS_AI_GRADING_MODEL` provide defaults until the site administrator saves model choices.

To connect Claude, store the Anthropic API key in a file outside the checkout in a private directory and set `IMATHAS_AI_CLAUDE_KEY_FILE` to its absolute path. Docker Compose mounts the file read-only in the app container. The file needs to be readable by the app process inside the container. Recreate the app after connecting or rotating the key.

To use OpenAI for hints, drafting and rubric grading, store a project-scoped OpenAI key in a private file outside the checkout and set `IMATHAS_AI_OPENAI_KEY_FILE` to its absolute path. Compose mounts it read-only in both `app` and `grade-worker`, so recreate both after connecting or rotating it. Then choose an OpenAI model per task under **AI model settings**. Source and PDF worksheet drafting still requires Claude. The key's project should have its own spending limit.

Full site administrators can open **AI model settings** from the home page. Set `IMATHAS_AI_ADMIN_ID` to give a designated Course Creator access to this page. Choose a model separately for question drafting and repair, student hints, and rubric grading. The saved selections apply to every account.

Set `IMATHAS_AI_ALLOW_RESPONSE_TEXT=1` to let teachers request rubric suggestions. Select a local Ollama grading model to keep response text on the NAS. Each teacher enables grading for an assessment, enters the rubric, and reviews the suggested scores before applying selected grades.

Compose runs `grade-worker` alongside the web app. It generates class-wide suggestions in the background and stores them in MySQL for the requesting teacher to review. For an existing install, run `php upgrade.php` in the app container to create the queue, then run `docker compose up -d --wait grade-worker` with the same Compose file and environment. Recreate the worker alongside the app after rotating the Claude key.

## Assignment studio runtime

Studio uses two independent local packages. Install both for worksheet upload and redraw. Figure editing alone needs only the second package. Keep both outside the public site, preserve executable permissions and recreate the app with read-only mounts after changing packages. Existing question images and saved drafts must remain available.

### Worksheet conversion

Use a trusted Linux x86-64 glibc build host with Git, Rust/Cargo, patch, binutils, build tools and the document converter's pinned verSHion checkout. Run from the MyOpenSTEM root with a new output directory.

```sh
sh deploy/nas/prepare-vershion.sh /path/to/verSHion deploy/nas/vershion-runtime
```

The script checks revision `62265c89be5876162f9a3f2b6428035ca9e2375a`, builds an archived copy with the Claude compatibility patch and configurable page deadline and tests the converter's own catalog. It leaves the upstream checkout unchanged. The generated runtime is ignored by Git. Transfer the directory with its executable bits to the deployment host or set `IMATHAS_VERSHION_DIR` to its absolute path there. Compose mounts it read-only at `/opt/vershion`.

### Editable figures

Use a separate trusted checkout at the full commit in [figures/revision](figures/revision). The [build guide](../../docs/studio-figures.md) lists the exact compiler, target, optional local Podman image flags and cache requirements. Run from the repository root. Skip the first command if the private Cargo cache is ready. Only `fetch` requests network access for locked dependencies.

```sh
python3 -B util/studio_figures.py fetch --source /path/to/figure-checkout
python3 -B util/studio_figures.py build --source /path/to/figure-checkout --runtime deploy/nas/vershion-figures-runtime
python3 -B util/studio_figures.py check --runtime deploy/nas/vershion-figures-runtime
```

Use a new output directory. `build` verifies the checked-in catalog and images before writing the package. Transfer the entire directory, including licenses and metadata, to the Compose host. Set `IMATHAS_FIGURES_DIR` to the absolute package path there or use the default `deploy/nas/vershion-figures-runtime`. Compose mounts it at `/opt/vershion-figures`. A missing or mismatched renderer disables editing and blocks new worksheet imports before model work. Existing art stays readable. Test the new app and package together on a disposable instance first. Preserve all older `img/studio` files and the question-image volume when rolling forward or back.

### App and document service

Rebuild the app and start the full stack including `studio-documents`. That service converts Word files on an internal network. It needs no published port or credentials. Keep MyOpenSTEM's drafting model configured for image input. Check the proxy upload limit allows 20 MB plus form overhead. Conversion can run for several minutes. A proxy timeout can be recovered through **Check latest import** if the PHP process continued. Test with a non-sensitive worksheet before opening access. See [teacher workflow and regression tests](../../docs/native-teacher-imports.md).

The packaged launcher divides 840 seconds among document pages, capped at 330 seconds per page. The teacher importer allows another minute to save results. Rebuild the runtime whenever the launcher or patch changes. Run `sh tests/stemstudio_runtime.sh /path/to/verSHion deploy/nas/vershion-runtime` from the project root to test the launcher and coordinate handling offline. Optionally append the private baseline benchmark directory to replay the original geometry failure. At the model-call deadline, the engine can retain a source crop for teacher review. A separate process timeout limits the entire run. Use smaller page ranges for complex graphics. Original file previews stay in the current tab. Server-side import recovery retains only the most recent converted draft for that teacher and assessment.

### Checking a worksheet release

Build the document converter and the editable figure renderer from the inputs above. The converter also needs the import and reference patches, the worksheet Rust files and the licensed font under `deploy/nas/fonts`. Keep the two runtime directories separate. Run the launcher tests and the figure package check before testing a disposable assignment.

Import a worksheet with a shared prompt, illustrated choices and a labeled diagram. Check the question count, the blanks in the student preview and the answers after saving and reopening. Verify that the library and assignment reject any unapproved question. Change a label, confirm that the previous check disappears, then review and approve it again. Preserve stored question images when updating either runtime.

Recorded model responses apply only to an identical request, including the exact image bytes. When changing the renderer, compare the new output with the source and repeat affected checks before relying on a prior benchmark. Keep scans, answer keys, model replies and private evidence outside the repository and runtime packages.

Some saved student diagrams came from the document renderer. When the current renderer validates the settings but produces different pixels, Studio can reopen an intact signed import if the document renderer reproduces the exact stored image. New and edited figures use the current renderer. Exercise this upgrade path with `php tests/stemstudio_imported_render.php` on a disposable instance with both runtimes and an empty question-image directory.

### Optional worksheet routing

Use the worksheet overlay only for the teacher importer. It sends Terra High and Sol High to OpenAI directly and the independent DeepSeek check to Cheaper Inference. On an explicit OpenAI quota or billing-limit response it tries the same OpenAI model once through Cheaper Inference with ZDR off. An ordinary rate limit, authentication failure, timeout or server error does not trigger that handoff. Alternate model availability depends on the account. Verify both model IDs with public samples before enabling real uploads.

Keep three different, single-line secrets outside the checkout. Set these variables in the private Compose environment to absolute file paths.

- `STUDIO_OPENAI_FILE` points to a project-scoped OpenAI key.
- `STUDIO_CHEAPER_FILE` points to a Cheaper Inference key with its own spending limit. This is required even when direct billing has headroom.
- `STUDIO_GATEWAY_TOKEN_FILE` points to a random private token generated with `openssl rand -hex 32`. This is the only worksheet credential mounted in PHP.

Make the provider files readable by container UID 65534 and the token readable by both that UID and the web worker. Use protected host directories and file ACLs. Do not publish port 8080. From the NAS deployment directory validate with `docker compose -f compose.yaml -f worksheet.yaml config -q`, then use the same files with `up -d --build` on staging. Check router health, test a public worksheet through import, verification, crop recovery, save, reopen and print, and check a correct and incorrect student response. Check the worksheet cost counter against both providers. Direct usage is an estimate. Monitor router logs for `quota_fallback`, unexpected errors and repeated charges. Set provider spending limits independently of the displayed counter.

Before production, record the previous image digests, runtime and configuration. Pause writes and back up MySQL and all six file volumes together. Verify a restore in isolation. Require a fresh, fully reviewed first-upload benchmark above 98% correct and ready with no incorrect approvals. Keep failed and missing cases in the denominator. Do not infer a passing result from repaired cases.

To revert, pause imports and restore the previous images, runtime, Compose files and secret mappings. Remove the overlay and recreate the app and workers. Never put the router token in the direct provider key setting. Reconcile in-flight calls before retrying. If a database rollback is needed, reconcile writes since the backup before restoring the matched database and file snapshots. Verify saved grades, an existing assignment and the import status before reopening.
