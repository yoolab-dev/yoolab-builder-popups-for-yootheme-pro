#!/usr/bin/env bash
# Breaks the plugin on purpose and looks at the site as a visitor who is not logged in:
#   1. a method throws, or the site's own callback does;
#   2. each PHP file of the plugin is missing, then cut in half, as an interrupted update leaves it.
# The page always answers with its own content, and the text of a popup for other visitors never comes out: not on the
# page, not in the REST API, not in a feed. Not covered, because no code of ours runs then: the entry file itself
# (WordPress) or popups.php (Joomla) missing or cut short.
#
# PHP must report nothing about the plugin while it is whole, and no deprecation at any time: a damaged file explains a
# warning, never a deprecation.
#
# Usage: tests/e2e/faults.sh [all|"<site> <site>..."]   (several sites: at the same time; needs `bin/build.sh all 0.0.0-dev`, or VERSION=<x.y.z>)
#   Sites: wordpress joomla joomla54 wordpress-php86 joomla-php85 (all: these five)
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54 wordpress-php86 joomla-php85"
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    side_by_side "$here/faults.sh" $sites
    exit
fi
site="$sites"
secret='E2E-(MEMBERS|ADMINS|CUSTOMERS)'

get() { curl -sL -g -w '\n%{http_code}' --max-time 60 "$1"; } # body, then the status on the last line
status() { tail -n 1 <<<"$1"; }
# shellcheck disable=SC2329 # called through check
safe() { [[ "$(status "$1")" == 200 && "$1" == *"$2"* ]] && ! grep -qE "$secret" <<<"$1"; }
found() { grep -oE "$secret|Fatal error[^<]{0,80}" <<<"$1" | sort -u | tr '\n' ' '; }

# <address>|<text that proves it is the right answer>
doors() {
    if [[ "$1" == wordpress* ]]; then
        printf '%s\n' '/popups-e2e-audience/|Host page content' '/popups-e2e-site-a/|Host page content' \
            '/?rest_route=/wp/v2/pages&slug=popups-e2e-audience|Popups e2e Audience' \
            '/?pagename=popups-e2e-audience&feed=rss2&withoutcomments=1|<content:encoded>' '/wp-login.php|loginform'
    else
        local article='/index.php/component/content/article/popups-e2e'
        printf '%s\n' "$article-audience?catid=2|Host page content" "$article-site-a?catid=2|Host page content" \
            "$article-audience?catid=2&template=cassiopeia|Popups e2e" '/index.php?option=com_content&view=category&id=2&format=feed&type=rss|<rss' \
            '/administrator/index.php|mod-login'
    fi
}
hold() { # <site> <what is broken>
    local door out
    while IFS= read -r door; do
        out="$(get "${base[$1]}${door%|*}")"
        check "$1, $2: ${door%|*} gets $(status "$out") $(found "$out")" safe "$out" "${door##*|}"
    done <<<"$addresses"
}
works() { # <site> <when>: both kinds of popup are there
    local first second
    first="$(get "${base[$1]}$(sed -n 1p <<<"$addresses" | cut -d'|' -f1)")"
    second="$(get "${base[$1]}$(sed -n 2p <<<"$addresses" | cut -d'|' -f1)")"
    check "$1, $2: popup of the page" has "$first" E2E-GUESTS
    check "$1, $2: site-wide popup" has "$second" E2E-SITE-A
}

kind="$([[ $site == wordpress* ]] && echo wordpress || echo joomla)"
[[ "$kind" == wordpress ]] && folder="wp-content/plugins/$slug" top="$slug" || folder=plugins/system/popups top=popups
zip="$root/dist/$slug-$kind-${VERSION:-0.0.0-dev}.zip"
work="$(mktemp -d)"
trap 'look_at_files "$site" usual; rm -rf "${work:?}"' EXIT
look_at_files "$site" always
install_zip "$site" "$zip"
fixtures "$site" >/dev/null
addresses="$(doors "$site")"
start="$(log_mark "$site")"
hold "$site" "nothing broken"
works "$site" "nothing broken"
silent "$site" "nothing broken" "$start"

unzip -q "$zip" -d "$work/zip"
source="$work/zip/$top"
edit() { compose exec -T "$site" sh -c "touch -d '-10 seconds' '$folder/$1'; $2"; }
restore() { compose cp "$source/$1" "$site:/var/www/html/$folder/$1" >/dev/null 2>&1; compose exec -T "$site" chown www-data: "$folder/$1"; }
mapfile -t files < <(cd "$source" && find . -name '*.php' ! -name Updates.php ! -name uninstall.php ! -name script.php ! -name popups.php ! -name "$slug.php" -printf '%P\n' | sort)
check "$site: ${#files[@]} files to break" [ "${#files[@]}" -gt 30 ]

# 1. A fault while the page is built.
faults=('modules/popups/src/PopupSettings.php|public static function fromProps(' 'modules/popups/src/PopupSettings.php|public function renderableAt('
    'modules/popups/src/Visitor.php|public static function isLoggedIn(' 'modules/popups/src/StoredLayout.php|private static function holdsRestricted('
    'modules/popups/src/UniqueKeys.php|public static function assign(' 'modules/popups/src/SiteLayout.php|public static function popups('
    "modules/popups-$kind/src/RenderSitePopups.php|private function print(")
[[ "$kind" == wordpress ]] || faults+=('modules/popups/src/BodyEnd.php|public static function insert(')
for fault in "${faults[@]}"; do
    file="${fault%%|*}" method="${fault#*|}"
    python3 -I - "$source/$file" "$method" >"$work/broken.php" <<'PY'
import re, sys
code, method = open(sys.argv[1]).read(), sys.argv[2]
start = code.index(method)
body = re.compile(r"\n    \{\n").search(code, start).end()
print(code[:body] + "        throw new \\Error('injected fault');\n" + code[body:], end="")
PY
    compose cp "$work/broken.php" "$site:/var/www/html/$folder/$file" >/dev/null 2>&1
    since="$(log_mark "$site")"
    [[ "$kind" != wordpress ]] || compose exec -T "$site" sh -c ': >wp-content/debug.log'
    hold "$site" "fault in $method"
    log="$(log_since "$site" "$since")"
    check "$site, fault in $method: logged" has "$log" 'injected fault'
    restore "$file"
done
if [[ "$kind" == wordpress ]]; then # the site's own rule breaks: nobody can say that the popup may be shown
    hook=wp-content/mu-plugins/popups-e2e-broken.php
    compose exec -T "$site" sh -c "mkdir -p wp-content/mu-plugins && echo '<?php add_filter(\"builder_popups_show\", function () { throw new Error(\"injected fault\"); });' >$hook"
    hold "$site" "fault in the site's own hook"
    check "$site, fault in the site's own hook: no popup" lacks "$(get "${base[$site]}/popups-e2e-audience/")" E2E-GUESTS
    compose exec -T "$site" rm "$hook"
fi

# 2. A damaged installation.
for file in "${files[@]}"; do
    edit "$file" "rm '$folder/$file'"
    hold "$site" "without $file"
    restore "$file"
    edit "$file" "head -c $(($(stat -c %s "$source/$file") / 2)) '$folder/$file' >/tmp/half && cat /tmp/half >'$folder/$file'"
    hold "$site" "half of $file"
    restore "$file"
done
hold "$site" repaired
works "$site" repaired
silent "$site" "through all faults, deprecations" "$start" Deprecated
finish "$site faults"
