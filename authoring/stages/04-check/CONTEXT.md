# 04 Check

Passing the engine only shows a key is consistent. A second reader who never sees the keys shows it is right.

## Inputs

| Source | File | Scope | Why |
|---|---|---|---|
| Blind questions | `$W/review/blind.txt` | full file | the reader's only input |
| Key list | `$W/review/keys.txt` | used by the script, never by the reader | comparison |

## Process

1. `sh authoring/tools/check.sh $W --blind <ID>...`
2. Start a reader that did not write the batch. It reads only `blind.txt` and writes
   `$W/review/answers-<reader>.txt`, one `ID|version|part|answer` line each, plus a list of options that
   give the answer away.
3. `python3 authoring/tools/compare.py $W $W/review/answers-<reader>.txt`
4. For each disagreement decide who is right from the item file. Fix the question, or note why it stands.

## Outputs

| Artifact | Location | Format |
|---|---|---|
| Reader's answers | `$W/review/answers-<reader>.txt` | lines |
| Fixed files | `$W/q/<ID>.q` | question file |
