#!/usr/bin/env bash
# Text of restricted popups in the stored layout: what an anonymous visitor gets from every place that
# prints a page's text as it is stored. No browser: plain requests against the e2e fixtures.
#   WordPress: REST API, the page's own full-text feed and the page itself.
#   Joomla: the article itself, the category and featured feeds. The feeds need "Include in Feed: Full
#   Text" (com_content options, Integration) and featured fixtures; otherwise they are reported as SKIP.
#   Joomla, as-stored: YOOtheme's system plugin is off on that site (sites.sh switches it), so Joomla prints
#   the article's text as it is stored and hands it to the plugin's content handler. With YOOtheme on,
#   nothing above reaches that handler.
# WordPress has one filter for all three places; with another theme active the page prints the stored text too.
#
# Usage: tests/e2e/stored-text.sh <wordpress|joomla> <base url> [as-stored]
set -euo pipefail

cms="${1:?usage: stored-text.sh <wordpress|joomla> <base url> [as-stored]}"
base="${2:?usage: stored-text.sh <wordpress|joomla> <base url> [as-stored]}"
base="${base%/}"
mode="${3:-}"
failed=0
# Popups of the "audience" fixture that are not for everyone. The page itself shows the guests' one.
secret='E2E-(GUESTS|MEMBERS|ADMINS|CUSTOMERS)'
members='E2E-(MEMBERS|ADMINS|CUSTOMERS)'

get() { curl -sS -L --max-time 60 "$1"; }

report() { # <PASS|FAIL|SKIP> <name>
    echo "$1  $2"
    if [[ "$1" == FAIL ]]; then failed=1; fi
}

clean() { # <name> <text> <what proves that this is the right answer>
    local secret="${secret_of:-$secret}"
    if ! grep -qiF -- "$3" <<<"$2"; then
        report FAIL "$1: unexpected answer (no \"$3\")"
    elif grep -qE "$secret" <<<"$2"; then
        report FAIL "$1: holds $(grep -oE "$secret" <<<"$2" | sort -u | tr '\n' ' ')"
    else
        report PASS "$1: no text of a restricted popup"
    fi
}

keeps() { # <name> <text>: a layout with popups for everyone only is not touched
    if grep -q 'E2E-CLICK' <<<"$2" && grep -q 'popups_popup' <<<"$2"; then
        report PASS "$1: a layout without restricted popups stays"
    else
        report FAIL "$1: a layout without restricted popups is gone"
    fi
}

case "$cms${mode:+-$mode}" in
    wordpress)
        clean "REST API" "$(get "$base/?rest_route=/wp/v2/pages&slug=popups-e2e-audience")" 'Popups e2e Audience'
        keeps "REST API" "$(get "$base/?rest_route=/wp/v2/pages&slug=popups-e2e-click")"
        clean "full-text feed" "$(get "$base/?pagename=popups-e2e-audience&feed=rss2&withoutcomments=1")" '<content:encoded>'
        keeps "full-text feed" "$(get "$base/?pagename=popups-e2e-click&feed=rss2&withoutcomments=1")"
        secret_of="$members" clean "page" "$(get "$base/?pagename=popups-e2e-audience")" 'Popups e2e'
        ;;
    joomla-as-stored)
        # Cassiopeia: YOOtheme's template draws no page without YOOtheme's plugin. The first check proves that this
        # page prints the stored text at all: the layout of a page whose popups are for everyone is in it.
        page="$base/index.php/component/content/article/popups-e2e"
        keeps "article as stored" "$(get "$page-click?catid=2&template=cassiopeia")"
        clean "article as stored" "$(get "$page-audience?catid=2&template=cassiopeia")" 'Popups e2e'
        ;;
    joomla)
        page="$base/index.php/component/content/article/popups-e2e-audience?catid=2"
        secret_of="$members" clean "page" "$(get "$page")" 'Popups e2e'
        secret_of="$members" clean "page, another template" "$(get "$page&template=cassiopeia")" 'Popups e2e'
        for feed in category featured; do
            url="$base/index.php?option=com_content&view=$feed&format=feed&type=rss"
            if [[ "$feed" == category ]]; then url="$url&id=2"; fi
            text=''
            for ((start = 0; start < 200; )); do # a feed shows a few items; walk through all of them
                part="$(get "$url&limitstart=$start")"
                items="$(grep -c '<item>' <<<"$part" || true)"
                if [[ "$items" == 0 ]]; then break; fi
                text+="$part"
                start=$((start + items))
            done
            if grep -q 'popups_popup' <<<"$text" && grep -q 'Popups e2e audience' <<<"$text"; then
                clean "$feed feed" "$text" 'Popups e2e audience'
                keeps "$feed feed" "$text"
            else
                report SKIP "$feed feed: no full text, or the fixtures are not in it"
            fi
        done
        ;;
    *) echo "stored-text: unknown CMS '$cms' or mode '$mode'" >&2; exit 2 ;;
esac

exit "$failed"
