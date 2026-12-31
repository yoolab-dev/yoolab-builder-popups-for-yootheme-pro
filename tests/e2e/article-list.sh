#!/usr/bin/env bash
# The "Site-wide popups" article on Joomla's own list (Content → Articles), on the lab's two Joomla sites:
#   1. made with the published release FROM, where the list does not show it (the defect), then updated;
#   2. made with the zip in dist/ on a site that never had the plugin;
#   3. in the trash after the plugin is removed, where the owner can get it back.
#
# Usage: bin/build.sh joomla <version> && VERSION=<version> tests/e2e/article-list.sh [joomla|joomla54|all]   (all: at the same time)
#   FROM=0.10.3 (default) · needs gh to download that release
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="joomla joomla54"
version="${VERSION:-0.0.0-dev}"
[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" joomla "$version" >/dev/null
if [[ "$sites" == *" "* ]]; then
    # shellcheck disable=SC2086 # one word per site
    VERSION="$version" side_by_side "$here/article-list.sh" $sites
    exit
fi
site="$sites"
from="${FROM:-0.10.3}"
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT

gh release download "v$from" --repo yoolab-dev/yoolab-builder-popups-for-yootheme-pro --dir "$work" --pattern '*joomla*.zip' --pattern SHA256SUMS >/dev/null
(cd "$work" && sha256sum --quiet --ignore-missing -c SHA256SUMS)

token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
admin() { curl -s -L -b "$work/$site.cookies" -c "$work/$site.cookies" "$@"; }
login() {
    local url="${base[$site]}/administrator/index.php"
    admin -o /dev/null --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 -d option=com_login -d task=login -d "$(admin "$url" | token)=1" "$url"
}
remove() { # the plugin, through Joomla's uninstaller
    local id
    id="$(sql "$site" "SELECT extension_id FROM #__extensions WHERE element = 'popups' AND folder = 'system'")"
    [[ -z "$id" ]] || compose exec -T -u www-data "$site" php cli/joomla.php extension:remove "$id" -n >/dev/null
    sleep 3 # OPcache
}
forget() { # the site never had the article
    sql "$site" "DELETE w FROM #__workflow_associations w JOIN #__content c ON c.id = w.item_id AND w.extension = 'com_content.article' WHERE c.alias LIKE 'popups-site-wide%'; DELETE FROM #__content WHERE alias LIKE 'popups-site-wide%'"
}
make() { # the button "Create and open in the builder"; prints the article's id
    local url="${base[$site]}/administrator/index.php?option=com_ajax&group=system&plugin=popups&format=html"
    curl -s -o /dev/null -b "$work/$site.cookies" -c "$work/$site.cookies" -d "$(admin "$url" | token)=1" "$url"
    sql "$site" "SELECT JSON_VALUE(params, '\$.site_article') FROM #__extensions WHERE element = 'popups' AND folder = 'system'"
}
listed() { # <id> <state>: how often Content → Articles shows the article; state * = all, -2 = trash
    admin -G --data-urlencode "filter[search]=id:$1" --data-urlencode "filter[published]=$2" -d option=com_content -d view=articles "${base[$site]}/administrator/index.php" \
        | grep -cE "name=\"cid\[\]\" value=\"$1\"" || true
}

remove
forget
login

install_zip "$site" "$work/yoolab-builder-popups-for-yootheme-pro-joomla-$from.zip"
sleep 3
id="$(make)"
check "$site $from made article $id" [ "${id:-0}" -gt 0 ]
check "$site $from: not on the list (the defect)" [ "$(listed "$id" '*')" = 0 ]
install_zip "$site" "$root/dist/$slug-joomla-$version.zip"
sleep 3
check "$site updated to $version: on the list once" [ "$(listed "$id" '*')" = 1 ]
install_zip "$site" "$root/dist/$slug-joomla-$version.zip"
check "$site installed again: still once" [ "$(listed "$id" '*')" = 1 ]
remove
check "$site plugin removed: the article is in the trash" [ "$(listed "$id" -2)" = 1 ]

forget
install_zip "$site" "$root/dist/$slug-joomla-$version.zip"
sleep 3
id="$(make)"
check "$site new site: article $id on the list" [ "$(listed "$id" '*')" = 1 ]
remove
check "$site new site, plugin removed: in the trash" [ "$(listed "$id" -2)" = 1 ]
finish "$site article list"
