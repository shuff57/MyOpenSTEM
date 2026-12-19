#!/bin/sh
# Run every sim's tests: unit, engine, and (unless LIVE=0) the live test in the real app and the phone-width layout check, plus the all-libraries-together
# check and the starter pack file check (tests/sim_pack.sh imports it through the real importer). Sims are discovered from docs/<name>-sim.md.
#
#   sh tests/sims_all.sh                     everything, 3 live stacks at a time
#   LIVE=0 sh tests/sims_all.sh              skip the live tests (about a minute)
#   JOBS=2 SIMS="spring incline" sh tests/sims_all.sh
#
# Needs podman (or DOCKER=docker), python3 playwright (live only), and an app image that matches the tree
# (APP_IMAGE, default localhost/studio-release-app:latest). PHP is run in containers; none is needed on the host.
# Per-sim logs are kept in $LOGS (default: a new temp directory, printed at the end).
set -u

here=$(cd "$(dirname "$0")" && pwd)
root=$(dirname "$here")
ctr=${DOCKER:-podman}
app_image=${APP_IMAGE:-localhost/studio-release-app:latest}
php_image=${PHP_IMAGE:-docker.io/library/php:8.4-apache-bookworm}
live=${LIVE:-1}
jobs=${JOBS:-3}

if [ "${1:-}" = "--one" ]; then
    # one sim: unit, engine, live, predict (if it has a variant), phone, phonepredict. Writes $LOGS/<sim>.{unit,engine,live,predict,phone,phonepredict}.log and a one-line $LOGS/<sim>.result
    sim=$2
    cd "$root"
    res=""
    run() { # run <stage> <command...>: log, count ok lines, record pass/fail by exit code
        stage=$1; shift
        "$@" > "$LOGS/$sim.$stage.log" 2>&1
        code=$?
        n=$(grep -c '^ok:' "$LOGS/$sim.$stage.log")
        f=$(grep -c '^FAIL' "$LOGS/$sim.$stage.log")
        if [ $code -eq 0 ] && [ "$f" -eq 0 ]; then res="$res $stage=$n"; else res="$res $stage=FAIL($f failed, exit $code)"; fi
    }
    run unit $ctr run --rm -v "$root":/app:z -w /app "$php_image" php "tests/$sim.php"
    run engine env SIM="$sim" $ctr run --rm -e SIM -v "$root":/app:z -w /app --entrypoint php "$app_image" "tests/${sim}_question.php"
    if [ "$live" = "1" ]; then
        run live env SIM="$sim" APP_IMAGE="$app_image" sh "$here/sim_live.sh"
        # the predict-first variant of the sim's question, when its doc has one
        if [ -f "$here/${sim}_predict_live.py" ]; then
            run predict env SIM="$sim" SIM_VARIANT=predict APP_IMAGE="$app_image" sh "$here/sim_live.sh"
        fi
        # the sim at a phone-sized window: it fits, and the Submit button stays where it is (see tests/sim_phone_layout.py)
        run phone env SIM="$sim" APP_IMAGE="$app_image" SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 sh "$here/sim_live.sh"
        if [ -f "$here/${sim}_predict_live.py" ]; then
            run phonepredict env SIM="$sim" SIM_VARIANT=predict APP_IMAGE="$app_image" SIM_LIVE_SCRIPT=tests/sim_phone_layout.py PROJV_VIEWPORT=390x844 sh "$here/sim_live.sh"
        fi
    fi
    echo "$sim$res" > "$LOGS/$sim.result"
    exit 0
fi

LOGS=${LOGS:-$(mktemp -d)}
mkdir -p "$LOGS"
export LOGS root here ctr app_image php_image live
sims=${SIMS:-$(for f in "$root"/docs/*-sim.md; do basename "$f" -sim.md; done | sort | tr '\n' ' ')}
for s in $sims; do
    [ -f "$root/assessment/libs/$s.php" ] || { echo "No library for $s (assessment/libs/$s.php)." >&2; exit 2; }
done

echo "Sims: $sims"
echo "Logs: $LOGS"
status=0

echo "== all libraries together"
$ctr run --rm -v "$root":/app:z -w /app --entrypoint php "$app_image" tests/sims_together.php > "$LOGS/together.log" 2>&1 || status=1
if [ $status -eq 0 ] && ! grep -q '^FAIL' "$LOGS/together.log"; then
    echo "together: $(grep -c '^ok:' "$LOGS/together.log") ok"
else
    echo "together: FAIL"; grep '^FAIL' "$LOGS/together.log" | head -5; status=1
fi

echo "== starter pack file (docs/sim-starter-pack.imas)"
if [ "$live" = "1" ]; then
    # imports it through the real importer in a throwaway stack; this also checks it is up to date with the docs
    APP_IMAGE="$app_image" sh "$here/sim_pack.sh" > "$LOGS/pack.log" 2>&1
    pack_code=$?
    pack_what="import test"
else
    $ctr run --rm -v "$root":/app:z -w /app "$php_image" php util/makesimpack.php --check > "$LOGS/pack.log" 2>&1
    pack_code=$?
    pack_what="up to date with the docs (LIVE=0 skips the import test)"
fi
if [ $pack_code -eq 0 ] && ! grep -q '^FAIL' "$LOGS/pack.log"; then
    echo "pack: $pack_what ok ($(grep -c '^ok:' "$LOGS/pack.log") checks)"
else
    echo "pack: FAIL"; grep -E '^FAIL|makesimpack' "$LOGS/pack.log" | head -5; status=1
fi

echo "== per sim (unit, engine$( [ "$live" = "1" ] && echo ', live, predict, phone' ), $jobs at a time)"
printf '%s\n' $sims | xargs -P "$jobs" -I{} sh "$0" --one {}
for s in $sims; do
    r=$(cat "$LOGS/$s.result" 2>/dev/null || echo "$s: NO RESULT")
    echo "$r"
    case "$r" in *FAIL*|*"NO RESULT"*) status=1 ;; esac
done

if [ $status -eq 0 ]; then echo "ALL PASSED"; else echo "FAILURES (see $LOGS)"; fi
exit $status
