#!/bin/sh
# sh pack.sh <work dir>  -> <work dir>/review/pack.imas
set -eu
repo=$(cd "$(dirname "$0")/../.." && pwd)
work=$(cd "$1" && pwd)
mkdir -p "$work/review"
"${ENGINE:-podman}" run --rm --network none --security-opt label=disable -v "$repo":/app:ro -v "$work":/work \
    --entrypoint php "${CHECK_IMAGE:-localhost/studio-release-app:latest}" /app/authoring/tools/pack.php /work > "$work/review/pack.imas.tmp"
mv "$work/review/pack.imas.tmp" "$work/review/pack.imas"
wc -c "$work/review/pack.imas"
