#!/usr/bin/env bash
#
# mw-reload-module-all-sites.sh
# -----------------------------
# Enable a Microweber module (and reload the module/cache state) across every
# Microweber install on this server. Needed when a NEW module is dropped into the
# shared code tree (/usr/share/microweber/latest) that every site symlinks: the
# code is shared, but each site's storage/modules_statuses.json must opt the
# module in (absent == disabled), and its caches must be flushed.
#
# It does NOT boot the full app to toggle the module (that is slow and can hang on
# a broken site); it edits storage/modules_statuses.json directly, then runs the
# per-site cache clears with a hard timeout so one bad site can't stall the run.
#
# Usage:
#   scripts/mw-reload-module-all-sites.sh [ModuleName] [glob]
#     ModuleName  module to enable (default: ExternalIntegrations)
#     glob        install glob (default: /home/*/domains/*/microweber)
#
# Examples:
#   scripts/mw-reload-module-all-sites.sh
#   scripts/mw-reload-module-all-sites.sh ExternalIntegrations '/home/mwdev/domains/*/microweber'
#
set -uo pipefail

MODULE="${1:-ExternalIntegrations}"
GLOB="${2:-/home/*/domains/*/microweber}"
PHP="$(command -v php || echo php)"

ok=0; skip=0; fail=0
echo ">> Enabling module '${MODULE}' + reloading caches across installs matching: ${GLOB}"

for DIR in $GLOB; do
    [ -f "$DIR/artisan" ] || { continue; }
    STATUSES="$DIR/storage/modules_statuses.json"
    [ -f "$STATUSES" ] || { echo "  skip (no modules_statuses.json): $DIR"; skip=$((skip+1)); continue; }

    # 1) Enable the module in modules_statuses.json (idempotent, no app boot).
    if ! "$PHP" -r '
        $f=$argv[1]; $m=$argv[2];
        $j=json_decode(@file_get_contents($f),true);
        if(!is_array($j)){fwrite(STDERR,"bad json");exit(2);}
        if(($j[$m]??null)===true){exit(0);}            // already enabled
        $j[$m]=true;
        file_put_contents($f, json_encode($j, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
        exit(0);
    ' "$STATUSES" "$MODULE" 2>/dev/null; then
        echo "  FAIL (statuses write): $DIR"; fail=$((fail+1)); continue
    fi

    # 2) Flush caches so the newly enabled module is picked up.
    ( cd "$DIR" && timeout 90 "$PHP" artisan optimize:clear >/dev/null 2>&1 \
        && timeout 60 "$PHP" artisan filament:clear-cached-components >/dev/null 2>&1 )
    rc=$?
    if [ $rc -eq 0 ]; then
        echo "  ok:   $(basename "$(dirname "$DIR")")"
        ok=$((ok+1))
    else
        echo "  warn (cache clear rc=$rc, module still enabled): $(basename "$(dirname "$DIR")")"
        ok=$((ok+1))
    fi
done

echo ">> Done. enabled+reloaded: ${ok}, skipped: ${skip}, failed: ${fail}"
