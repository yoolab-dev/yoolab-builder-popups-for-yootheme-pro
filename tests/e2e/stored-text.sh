#!/usr/bin/env bash
# Text of restricted popups in the stored layout: what an anonymous visitor gets from every place that
# prints a page's text as it is stored. No browser: plain requests against the e2e fixtures.
#   WordPress: REST API, the page's own full-text feed and the page itself.
#   Joomla: the article itself, the category and featured feeds. The feeds need "Include in Feed: Full
#   Text" (com_content options, Integration) and featured fixtures; otherwise they are reported as SKIP.
# Run it again with YOOtheme off (another WordPress theme; on Joomla its system plugin disabled): the CMS
# then prints the stored text itself.
#
# Usage: tests/e2e/stored-text.sh <wordpress|joomla> <base url>
set -euo pipefail

cms="${1:?usage: stored-text.sh <wordpress|joomla> <base url>}"
base="${2:?usage: stored-text.sh <wordpress|joomla> <base url>}"
base="${base%/}"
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

case "$cms" in
    wordpress)
        clean "REST API" "$(get "$base/?rest_route=/wp/v2/pages&slug=popups-e2e-audience")" 'Popups e2e Audience'
        keeps "REST API" "$(get "$base/?rest_route=/wp/v2/pages&slug=popups-e2e-click")"
        clean "full-text feed" "$(get "$base/?pagename=popups-e2e-audience&feed=rss2&withoutcomments=1")" '<content:encoded>'
        keeps "full-text feed" "$(get "$base/?pagename=popups-e2e-click&feed=rss2&withoutcomments=1")"
        secret_of="$members" clean "page" "$(get "$base/?pagename=popups-e2e-audience")" 'Popups e2e'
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
    *) echo "stored-text: unknown CMS '$cms'" >&2; exit 2 ;;
esac

exit "$failed"
