#!/bin/sh
# Run the real engine offline. Only a completed, current run can replace private review files.
#   sh check.sh <work dir> [--dump] [--blind] [--report] [ID or prefix ...]
set -eu
umask 077
unset SSLKEYLOGFILE
repo=$(CDPATH= cd -P -- "$(dirname "$0")/../.." && pwd)
work=$(CDPATH= cd -P -- "$1" && pwd)
shift
case "$work" in "$repo"|"$repo"/*) echo 'Keep question data outside the repository' >&2; exit 1;; esac
preflight() {
    python3 "$repo/authoring/tools/preflight.py" --work "$work" --stage check --receipt
}
receipt=$(preflight) || exit 1
review=$work/review
[ ! -L "$review" ] || { echo 'review must be a local directory' >&2; exit 1; }
mkdir -p "$review"
exec 9< "$review"
flock -n 9 || { echo 'another check or pack is running' >&2; exit 1; }
stage=$(mktemp -d "$review/.check.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
trap 'exit 1' HUP INT TERM
status=0
"${ENGINE:-podman}" run --rm --pull=never --network none --security-opt label=disable --log-driver=none \
    -v "$repo":/app:ro -v "$work":/work:ro -v "$stage":/work/review -e "STEM_PREFLIGHT_INPUT=$receipt" \
    --entrypoint php "${CHECK_IMAGE:-localhost/studio-release-app:latest}" /app/authoring/tools/check.php /work "$@" || status=$?
[ "$receipt" = "$(preflight)" ] || { echo 'HOLD: inputs changed during checking' >&2; exit 1; }
for file in check.json keys.txt blind.txt; do
    if [ -f "$stage/$file" ] && { [ "$status" = 0 ] || [ "$file" = check.json ]; }; then
        mv -fT -- "$stage/$file" "$review/$file"
    fi
done
exit "$status"
