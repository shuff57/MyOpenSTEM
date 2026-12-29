# 05 Review

The teacher sees a sample first, then the whole batch once.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Checked questions | `$W/q/` | the batch | what the teacher reviews |
| Writer notes | `NOTES` lines of those files | only | decisions the teacher should know |

## Process

1. Sample: 5 to 10 questions covering the types and figures the batch will use.
2. Load them with `REVIEW_APP=<container> sh authoring/tools/seed.sh $W`.
3. Give the teacher the link, the list, and the NOTES lines.

## Checkpoints

| After step | Agent presents | Human decides |
|---|---|---|
| 3 (sample) | the questions, running | style, difficulty, versions; write the rest or change the guides |
| batch done | the whole batch | changes before packing |

A change the teacher asks for that applies to more than one question goes into the guide, not only the file.

## Signed chapter samples

Keep the signed workspace, evidence, answers, packs and review credentials outside Git.
Use installed local Podman images for the application and MySQL 8.4. Set `CHECK_IMAGE` and,
if needed, `CHECK_DB_IMAGE`. Supply only the current revision directories from the guarded
split. These commands never approve questions or publish a course.

```sh
umask 077
export ENGINE=podman
# Headless check in a fresh disposable database, removed on completion
python3 authoring/tools/review_stack.py "$W"
# In a terminal, view two disjoint signed samples of the same chapter together
python3 authoring/tools/review_stack.py --port "$UNUSED_LOCAL_PORT" "$W" "$W2"
```

The second command prints a loopback address, the reviewer password file location and a
container ID. Use a unique unprivileged port. Only the app has a loopback port. Enter
closes the stack and discards all database edits. Keep a private record of teacher
decisions as you go. An interactive review checks the signed evidence every three seconds
and closes on a hold. Close it immediately if you learn of a change first.

The launcher creates a fresh database with an anonymous data volume on a private
network. Refresh checks the exact database container, volume, network, host and
address before writing. Never attach another service or point the tools at a shared
stack. A stack from an earlier launcher without a pinned database cannot be refreshed.
Save the teacher's decisions privately and start a new disposable review.

To refresh an open review after a question edit, supply the complete original directory
list in a second terminal. Set `APP` to the printed container ID.

```sh
REVIEW_APP="$APP" sh authoring/tools/seed.sh "$W" "$W2"
```

Each directory must have its own matching signed components and the same book title
and chapter. Each question keeps its own workspace's attribution and license. The
split directories remain separate. Supplying the list in a different order
has no effect. The seeder rejects overlaps, mismatched revisions, a different list and
any update that would hide previously visible items. Use a new disposable stack for a
different selection. A hold on one directory blocks that combined request. Current
unaffected directories can still be opened on their own in a fresh stack.

Every refresh checks all inputs, runs offline scoring and draft roundtrips, then checks
the evidence and all named files again before committing a single local transaction.
The wrappers use `--validate-only` during a signed seed. The pending reader packet,
check report and last explicit draft stay untouched, even during a full review of a
larger selection. Use stage 04 to generate a new packet and stage 06 for a new draft.
Teacher-edited questions stay in place and appear in `keptYourEdits`. A teacher
removal or a changed block structure stops the refresh and preserves the prior order.
Review the differences manually. A database edit never changes the draft pack. A successful
transaction establishes neither correctness nor independent review.
