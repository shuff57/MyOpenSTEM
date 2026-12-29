#!/bin/sh
# Loads the written questions into a local review stack and rebuilds the pack:
#   REVIEW_APP=<app container> sh seed.sh <work dir>
# The review teacher is "reviewer"; the password is in ~/.cache/question-review/password.
set -eu
umask 077
unset SSLKEYLOGFILE
here=$(cd "$(dirname "$0")" && pwd)
work=$(cd "$1" && pwd)
receipt=$(python3 "$here/preflight.py" --work "$work" --stage seed --receipt)
if [ "$receipt" != unmanaged ]; then
    exec python3 "$here/seed_review.py" "$@"
fi
[ "$#" = 1 ] || { echo 'Only signed chapter samples may be reviewed together.' >&2; exit 1; }
app=${REVIEW_APP:?set REVIEW_APP to the app container of your review stack}
pw="$HOME/.cache/question-review/password"
[ -s "$pw" ] || (umask 077; mkdir -p "$(dirname "$pw")"; openssl rand -hex 12 > "$pw")
dir=/tmp/seed-$$
docker exec "$app" mkdir -p "$dir/work/q"
docker cp "$here/." "$app:$dir/tools"
docker cp "$work/book.json" "$app:$dir/work/"
docker cp "$work/manifest.tsv" "$app:$dir/work/"
docker cp "$work/q/." "$app:$dir/work/q"
status=0
docker exec -i --user www-data "$app" php "$dir/tools/seed.php" "$dir/work" < "$pw" || status=$?
docker exec "$app" rm -rf "$dir"
[ "$status" = 0 ] && sh "$here/pack.sh" "$work"
exit "$status"
