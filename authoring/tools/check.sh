#!/bin/sh
# Run the real engine offline. Only a completed, current run can replace private review files.
#   sh check.sh <work dir> [--dump] [--blind] [--report] [ID or prefix ...]
set -eu
umask 077
unset SSLKEYLOGFILE
repo=$(CDPATH= cd -P -- "$(dirname "$0")/../.." && pwd)
work=$(CDPATH= cd -P -- "$1" && pwd)
shift
validate_only=0
if [ "$#" -eq 1 ] && [ "$1" = --validate-only ]; then
    # A seed recheck must not replace the packet a reader is still solving.
    validate_only=1
    set -- --blind
fi
case "$work" in "$repo"|"$repo"/*) echo 'Keep question data outside the repository' >&2; exit 1;; esac
preflight() {
    python3 "$repo/authoring/tools/preflight.py" --work "$work" --stage check --receipt
}
receipt=$(preflight) || exit 1
local_flag=
if [ "$receipt" != unmanaged ]; then
    [ "${ENGINE:-podman}" = podman ] || { echo 'HOLD: managed checks require local Podman' >&2; exit 1; }
    local_flag=--remote=false
fi
review=$work/review
[ ! -L "$review" ] || { echo 'review must be a local directory' >&2; exit 1; }
mkdir -p "$review"
exec 9< "$review"
flock -n 9 || { echo 'another check or pack is running' >&2; exit 1; }
stage=$(mktemp -d "$review/.check.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
trap 'exit 1' HUP INT TERM
status=0
stdin=
if [ -f "$review/packet.json" ] && [ ! -L "$review/packet.json" ]; then
    cp -- "$review/packet.json" "$stage/previous-packet.json"
fi
for arg in "$@"; do
    case "$arg" in
        --reader) stdin=-i ;;
        --blind)
            [ "$validate_only" = 0 ] || continue
            # An interrupted or failed attempt cannot leave an older packet current.
            printf '%s\n' '{"status":"incomplete"}' > "$stage/incomplete"
            mv -fT -- "$stage/incomplete" "$review/packet.json"
            ;;
    esac
done
"${ENGINE:-podman}" $local_flag run $stdin --rm --pull=never --network none --security-opt label=disable --log-driver=none \
    -v "$repo":/app:ro -v "$work":/work:ro -v "$stage":/work/review -e "STEM_PREFLIGHT_INPUT=$receipt" \
    --entrypoint php "${CHECK_IMAGE:-localhost/studio-release-app:latest}" /app/authoring/tools/check.php /work "$@" || status=$?
[ "$receipt" = "$(preflight)" ] || { echo 'HOLD: inputs changed during checking' >&2; exit 1; }
[ "$validate_only" = 0 ] || exit "$status"
for file in check.json keys.txt blind.txt packet.json; do
    if [ -f "$stage/$file" ] && { [ "$status" = 0 ] || [ "$file" = check.json ]; }; then
        mv -fT -- "$stage/$file" "$review/$file"
    fi
done
exit "$status"
