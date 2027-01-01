#!/usr/bin/env bash
# Upgrade test on the lab's sites, the way a site owner does it:
#   1. the published release FROM is installed and shows a popup of a page and a site-wide one; on Joomla the zip in dist/
#      is refused while the site says it is one patch older than the minimum of its line, and the installer says what is needed;
#   2. the zip in dist/ is installed over it: still active, both popups there, settings and layouts untouched;
#   3. a made-up later version is offered by the update file and installed by the CMS's own updater, and a
#      package that does not match its checksum is refused.
# GitHub is played by files on the site itself: WordPress through a must-use plugin that answers for
# github.com, Joomla through the update address in its database. Not covered: GitHub's own redirects.
#
# Usage: bin/build.sh all <version> && VERSION=<version> tests/e2e/upgrade.sh [wordpress|joomla|joomla54|all]
#   FROM=0.11.0 (default) · needs gh to download that release
set -euo pipefail
# shellcheck source=tests/e2e/lib.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
sites="${1:-all}"
[[ "$sites" != all ]] || sites="wordpress joomla joomla54"
version="${VERSION:-0.0.0-dev}"
from="${FROM:-0.11.0}"
declare -A below=([joomla]=6.2.1 [joomla54]=5.4.11) # one patch below the minimum of the site's own line
declare -A version_needed=([joomla]=6.2.2 [joomla54]=5.4.12)
later=9.9.9
repo=yoolab-dev/yoolab-builder-popups-for-yootheme-pro
work="$(mktemp -d)"
fake=wp-content/mu-plugins/popups-github.php
# shellcheck disable=SC2329 # called by the trap
cleanup() {
    compose exec -T wordpress sh -c "rm -rf release-test $fake" || true
    for site in joomla joomla54; do
        older "$site" 0 || true
        compose exec -T "$site" rm -rf release-test || true
    done
    rm -rf "${work:?}"
}
trap cleanup EXIT

[[ -n "${VERSION:-}" ]] || "$root/bin/build.sh" all "$version" >/dev/null
gh release download "v$from" --repo "$repo" --dir "$work/from" >/dev/null
(cd "$work/from" && sha256sum --quiet -c SHA256SUMS)
DIST="$work/later" "$root/bin/build.sh" all "$later" >/dev/null

installed() { # <site>: version as the CMS sees it, and whether it is on
    if [[ "$1" == wordpress ]]; then
        echo "$(wp plugin get "$slug" --field=version) $(wp plugin get "$slug" --field=status)"
    else
        sql "$1" "SELECT CONCAT(JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')), IF(enabled = 1, ' active', ' inactive')) FROM #__extensions WHERE element = 'popups' AND folder = 'system'"
    fi
}
older() { # <joomla site> <1|0>: Joomla says it runs the version below the plugin's minimum, or its own again
    if [[ "$2" == 1 ]]; then
        compose exec -T "$1" sh -c "cp -p libraries/src/Version.php /tmp/popups-version && sed -i 's/PATCH_VERSION = .*;/PATCH_VERSION = ${below[$1]##*.};/' libraries/src/Version.php"
    else
        compose exec -T "$1" sh -c '[ ! -f /tmp/popups-version ] || { cp -p /tmp/popups-version libraries/src/Version.php && rm /tmp/popups-version; }'
    fi
}
layouts() { # <site>: how many saved pages, and a fingerprint of them
    # shellcheck disable=SC2016 # PHP's variables
    if [[ "$1" == wordpress ]]; then wp eval 'global $wpdb; echo implode(" ", (array) $wpdb->get_row("SELECT COUNT(*), SUM(CRC32(post_content)) FROM {$wpdb->posts} WHERE post_status != \"auto-draft\"", ARRAY_N));'; else sql "$1" "SELECT COUNT(*), SUM(CRC32(\`fulltext\`)), SUM(CRC32(introtext)) FROM #__content"; fi
}
# shellcheck disable=SC2329 # called through check
works() { # <site>: a visitor gets the popup of the page and the site-wide one, not those for other visitors
    local page=/popups-e2e out tail=/
    [[ "$1" == wordpress ]] || page=/index.php/component/content/article/popups-e2e tail='?catid=2'
    out="$(curl -sL "${base[$1]}$page-audience$tail")"
    has "$out" E2E-GUESTS && lacks "$out" E2E-MEMBERS || return 1
    has "$(curl -sL "${base[$1]}$page-site-a$tail")" E2E-SITE-A
}
settings() { # <site>: which page holds the site-wide popups
    if [[ "$1" == wordpress ]]; then wp option get yoolab_popups_site_page; else sql "$1" "SELECT params FROM #__extensions WHERE element = 'popups' AND folder = 'system'"; fi
}
publish() { # <site>: puts the later release where the site will look for it
    compose exec -T "$1" rm -rf release-test
    compose cp "$work/later" "$1:/var/www/html/release-test" >/dev/null 2>&1
    compose exec -T "$1" chown -R www-data: release-test
}
joomla_update() { # <site>: Extensions → Update, as an administrator; prints the page's messages
    local admin="${base[$1]}/administrator/index.php" cookies="$work/$1.cookies" id
    token() { grep -oE 'name="[0-9a-f]{32}"' | head -1 | cut -d'"' -f2; }
    [[ -s "$cookies" ]] || curl -s -L -o /dev/null -b "$cookies" -c "$cookies" --data-urlencode username=admin --data-urlencode passwd=yootheme-local-123 \
        -d option=com_login -d task=login -d "$(curl -s -c "$cookies" "$admin" | token)=1" "$admin"
    compose exec -T -u www-data "$1" php cli/joomla.php update:extensions:check -n >/dev/null
    id="$(sql "$1" "SELECT update_id FROM #__updates WHERE element = 'popups' AND version = '$later'")"
    [[ -n "$id" ]] || { echo "no update offered"; return; }
    curl -s -L -b "$cookies" -c "$cookies" -d option=com_installer -d task=update.update -d "cid[]=$id" \
        -d "$(curl -s -b "$cookies" -c "$cookies" "$admin?option=com_installer&view=update" | token)=1" "$admin?option=com_installer&view=update"
}

for site in $sites; do
    kind="$([[ $site == wordpress ]] && echo wordpress || echo joomla)"
    # A clean start: uninstalled, so nothing of an earlier run counts as kept.
    if [[ "$site" == wordpress ]]; then
        wp plugin is-installed "$slug" && wp plugin uninstall "$slug" --deactivate >/dev/null
    else
        id="$(sql "$site" "SELECT extension_id FROM #__extensions WHERE element = 'popups' AND folder = 'system'")"
        [[ -z "$id" ]] || compose exec -T -u www-data "$site" php cli/joomla.php extension:remove "$id" -n >/dev/null
    fi
    sleep 3 # OPcache

    install_zip "$site" "$work/from/$slug-$kind-$from.zip"
    sleep 3
    check "$site $from installed" [ "$(installed "$site")" = "$from active" ]
    fixtures "$site" >/dev/null
    sleep 3
    check "$site $from: popups shown" works "$site"
    before="$(layouts "$site") $(settings "$site")"
    check "$site $from: saved pages to compare later ($(cut -d' ' -f1 <<<"${before%%$'\n'*}" | cut -f1))" grep -qE '^[1-9][0-9]*[[:space:]]+[0-9]' <<<"$before"

    if [[ "$site" != wordpress ]]; then
        # Refused on one patch below the minimum, accepted right after on the site's real version: same zip, same installer.
        older "$site" 1
        install_zip "$site" "$root/dist/$slug-$kind-$version.zip" || true
        older "$site" 0
        said="$(tr -s '[:space:]' ' ' <<<"$said")" # the Joomla CLI breaks its lines
        check "$site on ${below[$site]}, below the minimum: the installer says what it runs and what is needed (${said:0:300})" has "$said" "needs Joomla ${version_needed[$site]} or newer (this site runs ${below[$site]})"
        check "$site on ${below[$site]}: $version is refused, $from stays" [ "$(installed "$site")" = "$from active" ]
    fi

    since="$(log_mark "$site")"
    [[ "$site" != wordpress ]] || compose exec -T wordpress sh -c ': >wp-content/debug.log'
    install_zip "$site" "$root/dist/$slug-$kind-$version.zip"
    sleep 3
    check "$site $version installed over it, still on" [ "$(installed "$site")" = "$version active" ]
    check "$site settings and layouts untouched" [ "$(layouts "$site") $(settings "$site")" = "$before" ]
    check "$site popups shown" works "$site"

    publish "$site"
    if [[ "$site" == wordpress ]]; then
        compose exec -T wordpress sh -c "mkdir -p wp-content/mu-plugins && cat >$fake" <<'PHP'
<?php
add_filter('pre_http_request', function ($reply, $args, $url) {
    if (!str_starts_with($url, 'https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/')) {
        return $reply;
    }
    $file = ABSPATH . 'release-test/' . basename($url);
    if (!empty($args['stream'])) {
        copy($file, $args['filename']);
    }
    return ['headers' => [], 'body' => empty($args['stream']) ? file_get_contents($file) : '', 'response' => ['code' => is_file($file) ? 200 : 404, 'message' => ''], 'cookies' => [], 'filename' => $args['filename']];
}, 10, 3);
PHP
        wp transient delete update_plugins --network >/dev/null
        check "$site offers $later" [ "$(wp plugin list --name="$slug" --field=update_version)" = "$later" ]
        # shellcheck disable=SC2016 # PHP code
        row="$(wp --user=admin eval 'require_once ABSPATH . "wp-admin/includes/admin.php"; set_current_screen("plugins"); $file = "yoolab-builder-popups-for-yootheme-pro/yoolab-builder-popups-for-yootheme-pro.php"; wp_plugin_update_row($file, get_plugins()[$file]);')"
        check "$site shows the notice on the plugins screen" grep -qE 'There is a new version of Yoolab Builder Popups' <<<"$row"
        compose exec -T wordpress sh -c "echo changed >> release-test/$slug-wordpress-$later.zip"
        compose exec -T wp-cli wp plugin update "$slug" >"$work/out.txt" 2>&1 || true
        check "$site refuses a zip that does not match" has "$(cat "$work/out.txt")" 'does not match the checksum'
        check "$site keeps $version then" [ "$(installed "$site")" = "$version active" ]
        publish "$site"
        wp plugin update "$slug" >/dev/null || true
    else
        # Only the addresses change; the file is the one a release would carry.
        compose exec -T "$site" sed -i "s|https://github.com/$repo/releases/download/v$later/|http://localhost/release-test/|" release-test/yoolab-builder-popups-for-yootheme-pro-joomla-update.xml
        check "$site update address registered" [ "$(sql "$site" "SELECT COUNT(*) FROM #__update_sites WHERE location LIKE 'https://github.com/$repo/%/yoolab-builder-popups-for-yootheme-pro-joomla-update.xml' AND enabled = 1")" = 1 ]
        sql "$site" "UPDATE #__update_sites SET location = 'http://localhost/release-test/yoolab-builder-popups-for-yootheme-pro-joomla-update.xml' WHERE location LIKE '%yoolab-builder-popups-for-yootheme-pro-joomla-update.xml'"
        compose exec -T "$site" sh -c "echo changed >> release-test/$slug-joomla-$later.zip"
        joomla_update "$site" >"$work/out.txt"
        check "$site refuses a zip that does not match" [ "$(installed "$site")" = "$version active" ]
        check "$site had offered $later" lacks "$(cat "$work/out.txt")" 'no update offered'
        compose cp "$work/later/$slug-joomla-$later.zip" "$site:/var/www/html/release-test/" >/dev/null 2>&1
        joomla_update "$site" >"$work/out.txt"
    fi
    sleep 3
    check "$site updated to $later by the CMS, still on" [ "$(installed "$site")" = "$later active" ]
    check "$site settings and layouts untouched by the update" [ "$(layouts "$site") $(settings "$site")" = "$before" ]
    check "$site popups shown after the update" works "$site"
    # A "failed" event is the plugin's own; the rest is PHP's.
    logged="$(log_since "$site" "$since")"
    errors="$(grep -E 'PHP (Fatal|Warning|Parse|Deprecated|Notice)|"event":"failed"' <<<"$logged" | grep -i popups || true)"
    check "$site no PHP errors from the plugin ${errors:0:600}" [ -z "$errors" ]
done
finish upgrade
