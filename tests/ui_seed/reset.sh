#!/bin/sh
# Test data for UI work, on the local `moui` stack only. See README.md.
#
#   sh tests/ui_seed/reset.sh build   wipe the moui database, seed it, save a snapshot (a few minutes)
#   sh tests/ui_seed/reset.sh         restore the snapshot and move its dates up to today (seconds)
#
# The stack must already be running. Nothing here starts, stops or removes a container, image or volume.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$here/../.." && pwd)
cache="$HOME/.cache/moui"
dump="$cache/seed.sql"
anchor="$cache/seed.anchor"

# the project name is fixed on purpose: this drops a database
dc() { docker compose -p moui --env-file "$cache/pilot.env" -f "$root/deploy/nas/compose.yaml" "$@"; }
rootsql() { dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root --default-character-set=utf8mb4'; }
# dates.php is piped in: the app image holds a copy of the tree, not this working directory
dates() { SEED_MODE="$1" SEED_ANCHOR="${2:-}" dc exec -T -e SEED_MODE -e SEED_ANCHOR --user www-data app php < "$here/dates.php"; }

restore() {
    [ -s "$dump" ] && [ -s "$anchor" ] || { echo "No snapshot yet. Run: sh $0 build" >&2; exit 1; }
    start=$(date +%s)
    rootsql < "$dump"
    dates restore "$(cat "$anchor")" >/dev/null
    echo "Restored in $(($(date +%s) - start))s. Sign in at http://127.0.0.1:8276 (accounts: tests/ui_seed/README.md)."
}

build() {
    for f in pilot.env adminpw seedpw; do
        [ -s "$cache/$f" ] || { echo "Missing $cache/$f" >&2; exit 1; }
    done
    python3 -c "import playwright" 2>/dev/null || { echo "python3 playwright is required." >&2; exit 1; }
    work=$(mktemp -d)
    trap 'rm -rf "$work"' EXIT

    echo "Wiping the moui database and bootstrapping ..."
    echo 'DROP DATABASE IF EXISTS imathas; CREATE DATABASE imathas;' | rootsql
    dc exec -T --user www-data app php /opt/imathas/bootstrap.php < "$cache/adminpw" > "$work/bootstrap.log" 2>&1 || true
    grep -q "Database setup complete" "$work/bootstrap.log" || { echo "Bootstrap failed:" >&2; tail -5 "$work/bootstrap.log" >&2; exit 1; }

    ROLEPW=$(cat "$cache/seedpw")
    export ROLEPW
    echo "Seeding users, courses, questions and assignments ..."
    dc exec -T -e ROLEPW --user www-data app php < "$here/seed.php" > "$work/ids.json"
    echo "Doing the students' work and the grading in a headless browser ..."
    timeout 1800 python3 "$here/seed.py" "$work/ids.json"
    today=$(dates finalize)

    echo "Saving the snapshot to $dump ..."
    (umask 077; dc exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -u root --default-character-set=utf8mb4 \
        --hex-blob --single-transaction --no-tablespaces --add-drop-database --databases imathas' > "$dump.tmp")
    mv "$dump.tmp" "$dump"
    printf '%s\n' "$today" > "$anchor"
    cat "$work/ids.json"
    restore
}

case "${1:-}" in
    build) build ;;
    "") restore ;;
    *) echo "Usage: sh $0 [build]" >&2; exit 2 ;;
esac
