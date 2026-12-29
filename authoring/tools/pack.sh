#!/bin/sh
# sh pack.sh <work dir> [--draft]
set -eu
umask 077
unset SSLKEYLOGFILE
fail() { printf 'pack: %s\n' "$1" >&2; exit 1; }
validate_only=0
if [ "$#" -eq 2 ] && [ "$2" = --validate-only ]; then
    # A disposable review needs a fresh import check, not a new draft artifact.
    validate_only=1
    set -- "$1" --draft
fi
if [ "$#" -ne 1 ] && { [ "$#" -ne 2 ] || [ "$2" != --draft ]; }; then
    fail 'usage: sh pack.sh <work dir> [--draft]'
fi
repo=$(CDPATH= cd -P -- "$(dirname "$0")/../.." && pwd)
work=$(CDPATH= cd -P -- "$1" && pwd)
shift
case "$work" in "$repo"|"$repo"/*) fail 'keep the work directory outside the checkout' ;; esac
preflight() {
    python3 "$repo/authoring/tools/preflight.py" --work "$work" --stage pack --receipt
}
receipt=$(preflight) || exit 1
local_flag=
if [ "$receipt" != unmanaged ]; then
    [ "${ENGINE:-podman}" = podman ] || fail 'managed packs require local Podman'
    local_flag=--remote=false
fi
if [ "$receipt" != unmanaged ] && [ "$#" -ne 1 ]; then
    fail 'managed book conversions produce local --draft packs only'
fi
review=$work/review
[ ! -L "$review" ] || fail 'review must not be a symlink'
mkdir -p -- "$review"
[ "$(stat -c %u "$review")" = "$(id -u)" ] || fail 'review must be owned by the current user'
mode=$(stat -c %a "$review")
case "$mode" in [0-7][0145][0145]) ;; *) fail 'review must not be writable by others' ;; esac
if [ "$#" -eq 1 ]; then
    [ "$mode" = 700 ] || fail 'draft requires a private review directory (mode 0700)'
    pack=$review/draft.imas
    report=$review/draft-report.json
else
    pack=$review/pack.imas
fi

# Serialize publishers without leaving a lock file in the workspace.
exec 9< "$review"
flock -n 9 || fail 'another pack is running'
check_target() {
    if [ -L "$1" ] || { [ -e "$1" ] && [ ! -f "$1" ]; }; then
        fail 'unsafe output path'
    fi
}
check_target "$pack"
if [ "$#" -eq 1 ]; then check_target "$report"; fi

stage=$(mktemp -d "$review/.pack.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
trap 'exit 1' HUP INT TERM
run_php() {
    script=$1
    shift
    "${ENGINE:-podman}" $local_flag run --rm --pull=never --network none --read-only --log-driver=none --security-opt label=disable \
        -v "$repo":/app:ro -v "$work":/work:ro -e "STEM_PREFLIGHT_INPUT=$receipt" \
        --entrypoint php "${CHECK_IMAGE:-localhost/studio-release-app:latest}" \
        -d display_errors=stderr -d log_errors=0 "/app/authoring/tools/$script" "$@"
}
run_php pack.php /work > "$stage/candidate.imas"
run_php roundtrip.php /work "/work/review/${stage##*/}/candidate.imas" "$@" > "$stage/report.json"
[ -s "$stage/candidate.imas" ] && [ "$(tail -n 1 "$stage/report.json")" = '}' ] || fail 'incomplete pack or report'
[ "$receipt" = "$(preflight)" ] || fail 'source, evidence or question files changed during packing'
[ "$validate_only" = 0 ] || exit 0

chmod 600 "$stage/candidate.imas" "$stage/report.json"

# Each rename is atomic on the review filesystem. Publish the pack last, and
# restore the old report if that rename fails. Its digest binds the two files.
trap '' HUP INT TERM
if [ "$#" -eq 1 ]; then
    if [ -f "$report" ]; then ln -- "$report" "$stage/previous.json"; fi
    mv -fT -- "$stage/report.json" "$report"
fi
if ! mv -fT -- "$stage/candidate.imas" "$pack"; then
    if [ "$#" -eq 1 ]; then
        if [ -f "$stage/previous.json" ]; then
            mv -fT -- "$stage/previous.json" "$report"
        else
            rm -f -- "$report"
        fi
    fi
    fail 'could not publish pack'
fi
wc -c "$pack"
