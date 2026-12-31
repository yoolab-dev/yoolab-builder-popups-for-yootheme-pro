#!/usr/bin/env bash
# Builds the installable packages into dist/: yoolab-builder-popups-for-yootheme-pro-{wordpress,joomla}-
# <version>.zip. The WordPress zip installs into its wordpress.org slug folder ("popups" up to 0.9.1), the
# Joomla one into plugins/system/popups.
#
# Next to them, what a release needs (attach every file; the two update files never change their names, or
# installed sites do not hear about it):
#   <name>-wordpress-update.json, <name>-joomla-update.xml   what installed sites ask for a new version
#   <name>-<cms>-<version>.cdx.json                          SBOM: the list of what is inside (CycloneDX)
#   SHA256SUMS
#
# Usage: bin/build.sh [wordpress|joomla|all|wordpress-org] [version]   (default: all, 0.0.0-dev; DIST: other output folder)
#   wordpress-org: the WordPress package without the update checker, which WordPress.org forbids.
#
# Reproducible: dates and file times come from the last commit and entries are sorted, so the
# same commit gives the same zip bytes.
set -euo pipefail
# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

name=yoolab-builder-popups-for-yootheme-pro
repo=https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
# File times come from the last commit (SOURCE_DATE_EPOCH convention): the same commit gives the
# same bytes, and each release gets new times, so PHP's opcache (which compares mtimes) never keeps
# running the previous version after an update. A tree with uncommitted changes uses "now".
if epoch="$(git -C "$root" log -1 --format=%ct 2>/dev/null)" && [[ -z "$(git -C "$root" status --porcelain 2>/dev/null)" ]]; then
    :
else
    epoch="$(date -u +%s)"
fi
epoch="${SOURCE_DATE_EPOCH:-$epoch}"
date="$(date -u -d "@$epoch" +%Y-%m-%d)"
dist="${DIST:-$root/dist}"
wp_tested="7.2" # newest WordPress the release was tested on
severity=0      # of the vulnerability this version fixes: 0 none, 1 low, 2 medium, 3 high, 4 critical (Joomla's <security>)

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

header() { sed -n "s/^ \* $1: *//p" "$root/build/wordpress/$name.php"; } # a WordPress plugin header

# stage <package> <folder> <module...>: copies the plugin files, then applies what only the package needs
# (access guards; for Joomla the GPL). No runtime dependencies: build/shared/autoload.php loads the classes.
stage() {
    local package="$1" folder="$2"
    local cms="${package%-org}"
    shift 2
    local dir="$dist/$package/$folder"

    rm -rf "${dist:?}/$package"
    mkdir -p "$dir/modules"
    for module in "$@"; do
        cp -R "$root/modules/$module" "$dir/modules/"
    done
    cp "$root/LICENSE" "$root/NOTICE" "$dir/"
    cp -R "$root/build/shared/." "$root/build/$cms/." "$dir/"
    while IFS= read -r -d '' file; do
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' --include='*.txt')

    if [[ "$package" == wordpress-org ]]; then
        rm "$dir/modules/popups-wordpress/src/Updates.php"
        sed -i '/^ \* Update URI:/d' "$dir/$name.php"
    fi

    if [[ "$cms" == joomla ]]; then
        guard "$dir" _JEXEC
        relabel_gpl "$dir"
    else
        guard "$dir" ABSPATH
    fi

    local zip="$dist/$name-$package-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d "@$epoch" {} +
    (cd "$dist/$package" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    echo "build: $zip"
}

# guard <dir> <constant>: both directories want direct access refused in every PHP file (JED rule PH2:
# class files too). The modules are shared, so the source has no guard and the package gets the one of its
# CMS, after the namespace or declare line: both must stay the file's first statements.
guard() {
    local dir="$1" constant="$2" file after
    local present="^defined\('($constant|WP_UNINSTALL_PLUGIN)'\) (\|\||or) (exit|die)"
    while IFS= read -r -d '' file; do
        grep -qE "$present" "$file" && continue
        after='^<?php$'
        if grep -q '^namespace [^;]*;$' "$file"; then
            after='^namespace [^;]*;$'
        elif grep -q '^declare(strict_types=1);$' "$file"; then
            after='^declare(strict_types=1);$'
        fi
        sed -i "0,\\|$after|s||&\n\ndefined('$constant') \|\| exit;|" "$file"
        grep -qE "$present" "$file" || { echo "build: no $constant guard in $file" >&2; exit 1; }
    done < <(find "$dir" -name '*.php' -print0)
}

# relabel_gpl <dir>: the Joomla package is distributed under GPL-2.0-or-later, because the Joomla
# Extensions Directory lists GPL extensions only (error codes LC1, LC4, PH1). The source stays MIT, which
# allows it. GPL text (LICENSE.txt, from build/joomla/) instead of the MIT LICENSE, a notice in every
# PHP file, the manifest <license> tag, and a NOTICE that says so.
relabel_gpl() {
    local dir="$1" file
    local notice='/**\n * Yoolab Builder Popups for YOOtheme Pro\n *\n * @copyright (C) 2026 Yoolab\n * @license   GNU General Public License version 2 or later; see LICENSE.txt\n */'
    rm "$dir/LICENSE"
    while IFS= read -r -d '' file; do
        sed -i "1s|^<?php\$|<?php\n\n$notice|" "$file"
        grep -q '@license   GNU General Public License' "$file" || { echo "build: no GPL notice in $file" >&2; exit 1; }
    done < <(find "$dir" -name '*.php' -print0)
    sed -i 's|<license>MIT</license>|<license>GNU General Public License version 2 or later; see LICENSE.txt</license>|' "$dir/popups.xml"
    grep -q '<license>GNU General Public License' "$dir/popups.xml" || { echo "build: manifest licence not relabelled" >&2; exit 1; }
    {
        echo 'Yoolab Builder Popups for YOOtheme Pro (Joomla package)'
        echo 'This package is distributed under the GNU General Public License, version 2 or later (see'
        echo 'LICENSE.txt). Its source code is also available under the MIT License at'
        echo "$repo."
        echo
        sed -n '/^Third-party material/,$p' "$root/NOTICE"
    } >"$dir/NOTICE"
}

# The WordPress update file, read by Updates.php.
update_json() {
    jq -n --arg version "$version" --arg sha256 "$(sha256sum "$dist/$name-wordpress-$version.zip" | cut -d' ' -f1)" \
        --arg requires "$(header 'Requires at least')" --arg php "$(header 'Requires PHP')" --arg tested "$wp_tested" \
        '{version: $version, sha256: $sha256, requires: $requires, requires_php: $php, tested: $tested}' \
        >"$dist/$name-wordpress-update.json"
    echo "build: $dist/$name-wordpress-update.json"
}

# sbom <cms>: the runtime packages of composer.lock (none today: the plugin has no third-party code).
sbom() {
    local license=MIT
    [[ "$1" == wordpress ]] || license=GPL-2.0-or-later # see relabel_gpl
    jq --arg name "$name-$1" --arg version "$version" --arg repo "$repo" --arg license "$license" \
        --arg sha256 "$(sha256sum "$dist/$name-$1-$version.zip" | cut -d' ' -f1)" --arg time "$(date -u -d "@$epoch" +%FT%TZ)" '
        [.packages[] | {type: "library", "bom-ref": "pkg:composer/\(.name)@\(.version)", name, version,
            purl: "pkg:composer/\(.name)@\(.version)", licenses: [(.license // [])[] | {license: {name: .}}]}] as $libraries
        | {bomFormat: "CycloneDX", specVersion: "1.6", version: 1,
            metadata: {timestamp: $time, component: {type: "application", "bom-ref": "plugin", name: $name, version: $version,
                licenses: [{license: {id: $license}}], hashes: [{alg: "SHA-256", content: $sha256}],
                externalReferences: [{type: "vcs", url: $repo}]}},
            components: $libraries,
            dependencies: [{ref: "plugin", dependsOn: [$libraries[]["bom-ref"]]}]}' \
        "$root/composer.lock" >"$dist/$name-$1-$version.cdx.json"
    echo "build: $dist/$name-$1-$version.cdx.json"
}

# update_xml: the Joomla update feed for this version (manifest <updateservers>). Attach it to the GitHub
# release, so ".../releases/latest/download/<feed>" always names the newest.
# The last security release (bin/last-security-release.xml, if there was one) stays listed after this one: Joomla then marks
# the update as a security fix for sites that skipped it, and still offers it to a site whose PHP is too old for this one.
# <targetplatform> is a pattern for the start of the site's version: it names the lines Joomla still maintains, 5.4 and 6
# from 6.2 on, and no other. The exact patch of each line is the installer's check (build/joomla/script.php).
update_xml() {
    local zip="$name-joomla-$version.zip" sha
    sha="$(sha512sum "$dist/$zip" | cut -d' ' -f1)"
    cat >"$dist/$name-joomla-update.xml" <<XML
<?xml version="1.0" encoding="utf-8"?>
<updates>
    <update>
        <name>System - Yoolab Builder Popups for YOOtheme Pro</name>
        <description>Yoolab Builder Popups for YOOtheme Pro $version</description>
        <element>popups</element>
        <type>plugin</type>
        <folder>system</folder>
        <client>site</client>
        <version>$version</version>
        <infourl title="Release notes">$repo/releases/tag/v$version</infourl>
        <downloads>
            <downloadurl type="full" format="zip">$repo/releases/download/v$version/$zip</downloadurl>
        </downloads>
        <sha512>$sha</sha512>
        <targetplatform name="joomla" version="(5\.4|6\.[2-9])\."/>
        <php_minimum>$(header 'Requires PHP')</php_minimum>
        <security>$severity</security>
    </update>
$(cat "$root/bin/last-security-release.xml" 2>/dev/null || true)
</updates>
XML
    echo "build: $dist/$name-joomla-update.xml"
}

# One command per line: joined with &&, bash would ignore errors inside them (set -e).
wordpress() {
    stage wordpress "$name" popups popups-wordpress
    update_json
    sbom wordpress
}
joomla() {
    stage joomla popups popups popups-joomla
    update_xml
    sbom joomla
}

mkdir -p "$dist"
case "$target" in
    wordpress | joomla) "$target" ;;
    all)
        wordpress
        joomla
        ;;
    wordpress-org) # for their form, never for a GitHub release: no checksums, no feed
        stage wordpress-org "$name" popups popups-wordpress
        exit 0
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all|wordpress-org)" >&2
        exit 2
        ;;
esac

# Checksums of this version's files, for whoever downloads them.
files=()
[[ "$target" == joomla ]] || files+=("$name-wordpress-$version.zip" "$name-wordpress-$version.cdx.json" "$name-wordpress-update.json")
[[ "$target" == wordpress ]] || files+=("$name-joomla-$version.zip" "$name-joomla-$version.cdx.json" "$name-joomla-update.xml")
(cd "$dist" && sha256sum "${files[@]}" >SHA256SUMS)
echo "build: $dist/SHA256SUMS"
