#!/usr/bin/env bash
# Run from the repository root. Existing upload directories are never overwritten.
# Usage: bash tests/stemstudio_fallback_run.sh RUNTIME RUN KEY_FILE BUDGET_USD PRIOR_RUN...
set -euo pipefail
if (( $# < 4 )); then exit 2; fi
runtime=$(realpath -e "$1")
run=$(realpath -e "$2")
key=$(realpath -e "$3")
budget=$4
shift 4
test -s "$key"
test -d "$run"
test -s "$run/candidate.sha256"
test -s "$run/manifest.sha256"
sha256sum --quiet -c "$run/candidate.sha256"
(cd "$run" && sha256sum --quiet -c manifest.sha256)
python3 -B tests/stemstudio_screen.py "$run"
pages=$(python3 -B -c 'import json,sys;print(len(json.load(open(sys.argv[1]))))' "$run/manifest.json")
args=()
for dir in "$@"; do
    prior=$(realpath -e "$dir")
    test "$prior" != "$run"
    args+=(--prior "$prior")
done
# Never put a credential in an argument, the service environment or the journal.
# Hold one lock across all runs charged to this key, including prior-ledger reads.
systemd-run --user --collect --working-directory="$PWD" --property=UMask=0077 \
    --property="StandardInput=file:$key" --property="StandardOutput=append:$run/live.log" \
    --property=StandardError=inherit \
    /usr/bin/flock -n "$key" /usr/bin/python3 -B tests/stemstudio_paired.py "$runtime" "$run" \
    --fallback --primary-terra --sol-review --budget "$budget" --pages "$pages" "${args[@]}"
