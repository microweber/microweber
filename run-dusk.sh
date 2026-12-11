#!/bin/bash
#
# Run the Dusk browser suites, each in its OWN `php artisan dusk` process.
#
# Why per-suite isolation (same spirit as run-tests.sh):
#  - The suites do not all share one DuskTestCase base. The microweber-dusk
#    "Package Dusk Suite" (MicroweberSmokeTest) extends
#    MicroweberPackages\Dusk\Tests\DuskTestCase, which manages Chrome
#    differently (its own profile/recycle + --headless=new). Laravel's Dusk
#    keeps the Chrome process and the browser list in STATIC properties shared
#    across every test class in a single process, so mixing that base with the
#    main Tests\DuskTestCase base in one `php artisan dusk` run leaves Chrome in
#    a state the next base cannot drive — every later admin test then fails
#    fast on a dead/duplicated session (a false cascade).
#  - Running each testsuite in its own process gives each base a clean Chrome,
#    and a crash (SIGKILL) in one suite can no longer abort the others.
#
# Environment:
#  - Requires a server on http://127.0.0.1:8000 using the SAME env the tests
#    use. Start one with:  APP_ENV=testing php artisan serve --port=8000
#  - APP_ENV=testing is forced so the app resolves .env.testing (the canonical
#    test DB) for both server and tests — keep them on the same DB.
#  - DUSK_CHROME_PORT lets Chromedriver use a non-default port so the suite can
#    run on a shared host where 9515 is already taken (default 9515).
#  - Headless is forced here (GITHUB_RUN_NUMBER) so it runs without a display.
#
# Usage:
#   ./run-dusk.sh                       # Run all Dusk suites (each isolated)
#   ./run-dusk.sh "Browser-01"           # Run specific suite(s) by name
#   ./run-dusk.sh --list                # List available Dusk suites
#
set -uo pipefail

export APP_ENV="${APP_ENV:-testing}"
export DUSK_CHROME_PORT="${DUSK_CHROME_PORT:-9515}"
# Force headless unless a display run is explicitly requested.
if [ -z "${DUSK_HEADLESS_DISABLED:-}" ]; then
    export GITHUB_RUN_NUMBER="${GITHUB_RUN_NUMBER:-1}"
fi

ALL_SUITES=(
    "PackageLoader Dusk Suite"
    "Package Dusk Suite"
    "AiTools Dusk Suite"
    "Fortify Dusk Suite"
    "Notification Dusk Suite"
    "Queue Dusk Suite"
    "Minifier Dusk Suite"
    "ImageOptimization Dusk Suite"
    "ModuleRegistry Dusk Suite"
    "Browser-01"
    "Browser-02"
    "Browser-03"
    "Browser-04"
    "Browser-05"
    "Browser-06"
    "Browser-07"
    "Browser-08"
    "Browser-09"
    "Browser-10"
    "Browser-11"
    "Browser-12"
    "Browser-13"
    "Browser-14"
    "Browser-15"
    "Browser-16"
    "Browser-17"
    "Browser-18"
    "Browser-19"
    "Browser-20"
    "Browser-21"
    "Browser-22"
)
FAILED=0
RESULTS=()

if [ "${1:-}" = "--list" ]; then
    echo "Available Dusk suites:"
    for suite in "${ALL_SUITES[@]}"; do
        echo "  - $suite"
    done
    exit 0
fi

# --chunk INDEX TOTAL — run the INDEX-th of TOTAL balanced chunks of ALL_SUITES
# (round-robin, so chunks stay balanced and adding suites auto-distributes).
# Used by the Dusk workflow matrix to run the suites in parallel jobs.
if [ "${1:-}" = "--chunk" ]; then
    IDX="${2:?--chunk needs INDEX}"
    TOTAL="${3:?--chunk needs TOTAL}"
    SUITES=()
    i=0
    for suite in "${ALL_SUITES[@]}"; do
        if [ $(( i % TOTAL + 1 )) -eq "$IDX" ]; then
            SUITES+=("$suite")
        fi
        i=$(( i + 1 ))
    done
    if [ ${#SUITES[@]} -eq 0 ]; then
        echo "chunk $IDX/$TOTAL has no suites — nothing to do"
        exit 0
    fi
elif [ $# -gt 0 ]; then
    SUITES=("$@")
else
    SUITES=("${ALL_SUITES[@]}")
fi

# Kill only OUR leftover Chrome/Chromedriver (never other users' on a shared
# host). Process-name match avoids matching this script's own command line.
cleanup_chrome() {
    pgrep -u "$(id -u)" chromedriver-li 2>/dev/null | xargs -r kill -9 2>/dev/null
    pgrep -u "$(id -u)" chrome-headless 2>/dev/null | xargs -r kill -9 2>/dev/null
    pgrep -u "$(id -u)" chrome_crashpad 2>/dev/null | xargs -r kill -9 2>/dev/null
    pgrep -u "$(id -u)" -x chrome 2>/dev/null | xargs -r kill -9 2>/dev/null
    sleep 1
}

# Verify the server is reachable before spending time on a browser run.
if ! curl -s -o /dev/null --max-time 10 http://127.0.0.1:8000/ ; then
    echo "ERROR: no server on http://127.0.0.1:8000 — start one first:"
    echo "       APP_ENV=testing php artisan serve --port=8000 --host=127.0.0.1 &"
    exit 2
fi

chmod -R 0755 vendor/laravel/dusk/bin/ 2>/dev/null || true

# Suite selection has to happen by TRIMMING phpunit.dusk.xml, not via a flag or
# a path argument: in this Laravel 13 / Symfony 7 setup `php artisan dusk` honors
# NEITHER unknown options (--testsuite/--group → "option does not exist") NOR a
# positional path (→ "There is no command '<path>' under 'dusk'" — it parses the
# path as a sub-command). Only a bare `php artisan dusk` works, and it reads
# phpunit.dusk.xml. So for each suite we write a one-suite phpunit.dusk.xml (via
# scripts/dusk-suite-config.php), run a bare `php artisan dusk`, and restore the
# original. Back up once and restore on ANY exit so a crash can't leave the repo
# with a trimmed config checked out.
DUSK_CFG="phpunit.dusk.xml"
DUSK_CFG_BAK="$(mktemp)"
cp "$DUSK_CFG" "$DUSK_CFG_BAK"
restore_dusk_cfg() { cp -f "$DUSK_CFG_BAK" "$DUSK_CFG" 2>/dev/null || true; rm -f "$DUSK_CFG_BAK" 2>/dev/null || true; }
trap restore_dusk_cfg EXIT

echo "Running Dusk suites (APP_ENV=$APP_ENV, DUSK_CHROME_PORT=$DUSK_CHROME_PORT): ${SUITES[*]}"
echo "============================================"

for suite in "${SUITES[@]}"; do
    echo ""
    echo "--- Running Dusk suite: $suite ---"
    cleanup_chrome

    # Write a phpunit.dusk.xml that contains ONLY this suite, then run it with a
    # bare `php artisan dusk` (see the block comment above for why no flag/path).
    # Read from the backup, not $DUSK_CFG: the `> "$DUSK_CFG"` redirect truncates
    # that file before PHP runs, so reading it live would see an empty config.
    if ! php scripts/dusk-suite-config.php "$suite" "$DUSK_CFG_BAK" > "$DUSK_CFG" 2>/tmp/dusk-cfg.err; then
        cp -f "$DUSK_CFG_BAK" "$DUSK_CFG"
        RESULTS+=("SKIP: $suite ($(cat /tmp/dusk-cfg.err 2>/dev/null))")
        echo "--- Dusk suite $suite: config generation failed, skipped ---"
        continue
    fi

    # Cap each suite's wall-clock with `timeout` so ONE hung test (a Dusk
    # waitFor that never resolves) can't stall the whole chunk until GitHub's
    # 6-hour job limit — it also withholds the screenshot/console artifacts we
    # need to diagnose, since those upload only after the step ends. On timeout,
    # SIGTERM the run, then SIGKILL 30s later if it ignores TERM; exit 124 marks
    # it. DUSK_SUITE_TIMEOUT (default 2400s/40m) must clear the SLOWEST legit
    # suite, not just the median: Browser-09 is ~25-35m (it bundles ~25
    # LiveEditColorPalette* tests at 20-30s each PLUS LayoutMatrixTest at ~11m),
    # and 25m killed it mid-run (TIMED OUT). 40m lets it finish while still
    # killing a true infinite-wait hang far below the 6h ceiling. Overridable.
    SUITE_TIMEOUT="${DUSK_SUITE_TIMEOUT:-2400}"
    if timeout --signal=TERM --kill-after=30 "$SUITE_TIMEOUT" php artisan dusk; then
        RESULTS+=("PASS: $suite")
    else
        EXIT_CODE=$?
        if [ "$EXIT_CODE" -eq 124 ] || [ "$EXIT_CODE" -eq 137 ]; then
            RESULTS+=("FAIL: $suite (TIMED OUT after ${SUITE_TIMEOUT}s, exit $EXIT_CODE)")
            echo "::error::Dusk suite '$suite' timed out after ${SUITE_TIMEOUT}s and was killed"
        else
            RESULTS+=("FAIL: $suite (exit code: $EXIT_CODE)")
        fi
        FAILED=1
    fi

    # Restore the full config between suites so a resolve failure mid-run can't
    # cascade, and the final state is always the committed config.
    cp -f "$DUSK_CFG_BAK" "$DUSK_CFG"

    echo "--- Dusk suite $suite complete ---"
done

cleanup_chrome

echo ""
echo "============================================"
echo "Dusk summary:"
for result in "${RESULTS[@]}"; do
    echo "  $result"
done
echo "============================================"

exit $FAILED
