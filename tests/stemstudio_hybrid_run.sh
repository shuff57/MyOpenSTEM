#!/usr/bin/env bash
# Production-style worksheet benchmark: Terra and Sol go direct to OpenAI,
# DeepSeek goes through Cheaper Inference. Run from the repository root.
# Existing upload directories are never overwritten.
# Usage: bash tests/stemstudio_hybrid_run.sh RUNTIME RUN OPENAI_KEY_FILE CHEAPER_KEY_FILE BUDGET_USD PRIOR_RUN...
set -euo pipefail
if (( $# < 5 )); then exit 2; fi
runtime=$(realpath -e "$1")
run=$(realpath -e "$2")
openai=$(realpath -e "$3")
cheaper=$(realpath -e "$4")
budget=$5
shift 5
test -s "$openai"
test -s "$cheaper"
test "$openai" != "$cheaper"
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
# The worker reads both keys from stdin at start; the private file is removed
# as soon as the unit is running.
keys=$(mktemp -p "${XDG_RUNTIME_DIR:-/tmp}" studio-keys.XXXXXX)
chmod 600 "$keys"
trap 'rm -f "$keys"' EXIT
{ head -n1 "$openai" | tr -d '\r\n'; echo; head -n1 "$cheaper" | tr -d '\r\n'; echo; } > "$keys"
unit=$(systemd-run --user --collect --working-directory="$PWD" --property=UMask=0077 \
    --property="StandardInput=file:$keys" --property="StandardOutput=append:$run/live.log" \
    --property=StandardError=inherit \
    /usr/bin/flock -n "$cheaper" /usr/bin/python3 -B tests/stemstudio_paired.py "$runtime" "$run" \
    --primary-terra --sol-review --budget "$budget" --pages "$pages" "${args[@]}" 2>&1 | grep -o 'run-[^ ]*\.service' || true)
echo "Running as unit: $unit"
# Keep the key file only until the worker has opened and read its stdin.
for _ in $(seq 1 20); do
    sleep 1
    grep -q 'Starting' "$run/live.log" 2>/dev/null && break
done
