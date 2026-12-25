#!/bin/sh
# Checks question files in the real engine, in a throwaway container with no network or database:
#   sh check.sh <work dir> [--dump] [--blind] [ID or prefix ...]
# CHECK_IMAGE is any image with the app's PHP extensions; ENGINE is podman or docker.
set -eu
repo=$(cd "$(dirname "$0")/../.." && pwd)
work=$(cd "$1" && pwd)
shift
engine=${ENGINE:-podman}
image=${CHECK_IMAGE:-localhost/studio-release-app:latest}
exec "$engine" run --rm --network none --security-opt label=disable -v "$repo":/app:ro -v "$work":/work \
    --entrypoint php "$image" /app/authoring/tools/check.php /work "$@"
