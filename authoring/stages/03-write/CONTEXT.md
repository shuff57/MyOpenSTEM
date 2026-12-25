# 03 Write

Write the question files for a batch of about 20 items from one section. A writer costs about 48k tokens
before its first question, so small batches waste most of it.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Writer brief | `$W/briefs/<writer>.md` | full file | format, guides, definitions, plan and items |

The brief is built from `references/format.md`, `guides/writing.md`, the planned type and figure guides
(rules and question code only), `$W/concepts/` and `$W/items/`. Do not open those again.

## Process

1. Whoever starts the writer runs `python3 authoring/tools/brief.py write --work $W <writer> <ID>...`
2. Write `$W/q/<ID>.q` for each item.
3. Run the check command in the brief. Fix until `failed 0`.
4. Read each version's keyed answer in the dump against the item.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| Question files | `$W/q/<ID>.q` | `references/format.md` |
| Anything temporary | `$W/scratch/<writer>/` | any |

## Audit

| Check | Passes when |
|---|---|
| Engine | `failed 0` for the batch |
| Keys | every version read and matches the item |
| Options | no WARN left unexplained |
