#!/usr/bin/env bash
# Every suite on the lab's sites, from freshly built zips: installs the plugin and its test pages, then uses them in a browser
# (run.sh popups, run.sh picker), then the keyboard and axe-core on one page with the plugin off and with it on (run.sh a11y).
# What needs no browser runs in Chrome's run only: the text of restricted popups (stored-text.sh;
# on Joomla once more with YOOtheme's own plugin off, when Joomla prints an article as it is stored) and the plugin's own faults
# (faults.sh). PHP must report nothing about the plugin meanwhile; on the two sites with the newest PHP that includes
# deprecations and notices. Start the lab first: tests/e2e/lab/setup.sh
#
# Usage: [BROWSER=chrome|firefox|webkit] tests/e2e/sites.sh [all|"<site> <site>..."]   (several sites: at the same time)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
# PLAYWRIGHT_CLI must drive that browser; for Firefox and WebKit "gate.sh record" sets it.
# VERSION=0.11.0 tests the zips of that version already in dist/ instead of building 0.0.0-dev.
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54 wordpress-php86 joomla-php85"
browser="${BROWSER:-chrome}"
if [[ "$browser" != chrome && -z "${PLAYWRIGHT_CLI:-}" ]]; then
    echo "sites: BROWSER=$browser needs PLAYWRIGHT_CLI, or this would test Chrome again" >&2
    exit 2
fi
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all 0.0.0-dev >/dev/null
export VERSION="${VERSION:-0.0.0-dev}"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/sites.sh" $sites
    exit
fi
site="$sites"
kind="$([[ $site == wordpress* ]] && echo wordpress || echo joomla)"
work="$(mktemp -d)"
stored= # set while YOOtheme's plugin is off
off=    # set while this plugin is off
trap '[[ -z "$stored" ]] || yootheme "$site" on; [[ -z "$off" ]] || plugin "$site" on; rm -rf "${work:?}"' EXIT

runs "$site"
since="$(log_mark "$site")"
install_zip "$site" "$root/dist/$slug-$kind-$VERSION.zip"
sleep 3 # OPcache looks at files again every 2 s
export POPUPS_E2E_BASE="${base[$site]}" POPUPS_E2E_LOGIN=admin:yootheme-local-123
for try in 1 2 3; do
    fixtures "$site" | tail -n 1 >"$work/pages.json"
    if [[ "$kind" == joomla ]]; then
        style="$(sql "$site" "SELECT id FROM #__template_styles WHERE template = 'yootheme' AND home = '1'")"
        export POPUPS_E2E_URLS="$work/pages.json" POPUPS_E2E_CUSTOMIZER="/administrator/index.php?option=com_ajax&templateStyle=$style&p=customizer&format=html"
        # Full text in the feeds, two of the test pages among it: stored-text.sh reads them. YOOtheme's plugin and this one on: a
        # run that was killed may have left one off.
        sql "$site" "UPDATE #__extensions SET enabled = 1 WHERE element IN ('yootheme', 'popups') AND folder = 'system';
            UPDATE #__extensions SET params = JSON_SET(params, '\$.feed_summary', '1') WHERE element = 'com_content' AND type = 'component';
            INSERT IGNORE INTO #__content_frontpage (content_id, ordering) SELECT id, id FROM #__content WHERE alias IN ('popups-e2e-audience', 'popups-e2e-click');
            UPDATE #__content SET featured = 1 WHERE alias IN ('popups-e2e-audience', 'popups-e2e-click')"
        # One request before the parts of the popups suite, which start together: after a cache clean (a new lab) Joomla 6 writes its
        # language cache again, and a request that reads a half-written file of it gets Joomla's error page (HTTP 500), with or
        # without the plugin.
        curl -s -o /dev/null "${base[$site]}$(sed -E 's/^\{"[^"]+":"([^"]+)".*/\1/' "$work/pages.json")"
    fi
    # Both browser suites at the same time: each has its own browser session, and the page the picker suite saves is in no other test.
    # On WordPress each logs in as another administrator (fixtures.php says why).
    popups=0 picker=0
    POPUPS_E2E_LOGIN="$([[ $kind == joomla ]] && echo admin || echo popups-e2e-admin):yootheme-local-123" "$here/run.sh" popups >"$work/popups.txt" 2>&1 &
    job=$!
    "$here/run.sh" picker >"$work/picker.txt" 2>&1 || picker=$?
    wait "$job" || popups=$?
    # 75: void, Chrome lost files of the site to a change in this machine's network (see run.sh). Both suites again, from the test pages.
    [[ $popups == 75 || $picker == 75 ]] || break
    echo "$site: void$([[ $try == 3 ]] || echo ", run again"). $(sed -n '/^void\. /{s///p;q}' "$work/popups.txt" "$work/picker.txt")"
done
[[ $popups != 75 && $picker != 75 ]] || echo "FAIL $site: void three times, too many containers start and stop on this machine"
[[ $popups == 0 && $picker == 0 ]] || failed=1
for suite in popups picker; do
    echo "== $browser $site $suite"
    cat "$work/$suite.txt"
done
# The keyboard and axe-core. The page with the plugin off is the measure: what is wrong there is the theme's or the content's.
# Then the same page with the plugin on, every popup closed and each one open (a11y.e2e.js). Void runs again, as above.
for try in 1 2 3; do
    a11y=0
    rm -f "$work/seen.json"
    for mode in without with; do
        off=1
        plugin "$site" "$([[ $mode == with ]] && echo on || echo off)"
        [[ $mode == without ]] || off=
        POPUPS_E2E_MODE="$mode" POPUPS_E2E_SEEN="$([[ $mode == with ]] || echo "$work/seen.json")" POPUPS_E2E_BEFORE="$([[ $mode == without ]] || echo "$work/seen.json")" \
            "$here/run.sh" a11y >"$work/a11y-$mode.txt" 2>&1 || a11y=$?
        # Without its measure the second run has nothing to compare with.
        [[ $a11y == 0 || ($a11y == 1 && -s "$work/seen.json") ]] || break
    done
    [[ -z "$off" ]] || plugin "$site" on
    off=
    [[ $a11y == 75 ]] || break
    echo "$site: void$([[ $try == 3 ]] || echo ", run again"). $(sed -n '/^void\. /{s///p;q}' "$work"/a11y-*.txt)"
done
[[ $a11y != 75 ]] || echo "FAIL $site: void three times, too many containers start and stop on this machine"
[[ $a11y == 0 ]] || failed=1
for mode in without with; do
    [[ -f "$work/a11y-$mode.txt" ]] || continue
    echo "== $browser $site a11y, $mode the plugin"
    cat "$work/a11y-$mode.txt"
done
silent "$site" "in the browser" "$since"
if [[ "$browser" == chrome ]]; then
    echo "== $site stored text"
    "$here/stored-text.sh" "$kind" "${base[$site]}" || failed=1
    if [[ "$kind" == joomla ]]; then
        # Joomla hands an article's text to the plugin only where it prints that text itself. With YOOtheme's plugin on, YOOtheme
        # draws the page from the database and nothing reaches that handler: no other check here would miss it.
        stored=1
        yootheme "$site" off
        "$here/stored-text.sh" joomla "${base[$site]}" as-stored || failed=1
        yootheme "$site" on
        stored=
    fi
    "$here/faults.sh" "$site" || failed=1
fi
exit "$failed"
