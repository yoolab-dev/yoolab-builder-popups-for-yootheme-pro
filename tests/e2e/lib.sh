# shellcheck shell=bash disable=SC2034,SC2016
# Shared by the lab's scripts. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-builder-popups-for-yootheme-pro
lab=popups-hardening-lab
declare -A base=([wordpress]=http://localhost:8880 [joomla]=http://localhost:8881 [joomla54]=http://localhost:8882)
declare -A database=([joomla]=joomla6 [joomla54]=joomla54)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { docker exec -i "$lab-wp-cli-1" wp "$@" 2>/dev/null; } # stays on: a new container per command takes a second
prefix() { compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N -e "${2//#__/$(prefix "$1")}"; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); echo "PASS $name"; else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "$1: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

install_zip() { # <site> <zip on this machine>, through the CMS's own installer; $said is what the installer answered
    said=
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/popups-test.zip >/dev/null 2>&1
        said="$(docker exec -i "$lab-wp-cli-1" wp plugin install /var/www/html/popups-test.zip --force --activate 2>&1)"
        compose exec -T wordpress rm -f popups-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        said="$(compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n 2>&1)"
    fi
}

fixtures() { # <site>: writes the test pages, prints {scenario: path} for Joomla
    if [[ "$1" == wordpress ]]; then
        wp rewrite structure '/%postname%/' >/dev/null
        compose cp "$here/fixtures.php" wordpress:/var/www/html/popups-fixtures.php >/dev/null 2>&1
        wp eval-file /var/www/html/popups-fixtures.php
        compose exec -T wordpress rm -f popups-fixtures.php
    else
        compose cp "$here/joomla-fixtures.php" "$1:/tmp/popups-joomla-fixtures.php" >/dev/null 2>&1
        compose exec -T -u www-data "$1" php /tmp/popups-joomla-fixtures.php reset
    fi
}
log_mark() { # <site>: writes a line of its own into the site's log, and prints it
    local line="e2e-$EPOCHSECONDS-$RANDOM$RANDOM$RANDOM"
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c 'echo "$1" >/proc/1/fd/2' sh "$line"
    echo "$line"
}
log_since() { # <site> <that line>: what the web server and PHP logged after it. Docker collects the output with a delay: a second line, written now, shows that nothing is missing
    local end from="${2#e2e-}" text
    end="$(log_mark "$1")"
    for _ in $(seq 200); do
        if text="$(docker logs --since "${from%%-*}" "$lab-$1-1" 2>&1 | awk -v from="$2" -v to="$end" \
            'index($0, to) { end = 1 } start && !end { print } index($0, from) { start = 1 } END { exit !(start && end) }')"; then
            echo "$text"
            [[ "$1" != wordpress ]] || docker exec "$lab-wordpress-1" sh -c 'cat wp-content/debug.log 2>/dev/null || true' # a file of its own: empty it first
            return
        fi
        sleep 0.05
    done
    echo "FAIL $1: the log does not show the lines written into it" >&2
    return 1
}
look_at_files() { # <site> <always|usual>: PHP looks at changed files every 2 s; a script that changes them all the time lets it look at every request.
    # Everything else runs with that default, as real sites do: it counts in the load test and in an update.
    # shellcheck disable=SC2016 # sh expands it
    docker exec "$lab-$1-1" sh -c '
        old="$(cat /proc/1/task/1/children)" ini=/usr/local/etc/php/conf.d/zz-e2e.ini
        if [ "$1" = always ]; then echo opcache.revalidate_freq=0 >"$ini"; else rm -f "$ini"; fi
        apache2ctl graceful 2>/dev/null
        for process in $old; do # done when the last process with the old setting is gone
            n=0
            while [ -d "/proc/$process" ] && [ "$n" -lt 200 ]; do n=$((n + 1)); sleep 0.05; done
        done' sh "$2"
}
side_by_side() { # <script> <sites...>: one job per site, each with its own container, database and browser; the output comes site by site
    local script="$1" out site status=0
    local -A jobs=()
    shift
    out="$(mktemp -d)"
    # Cut off: stops every process of each job, then waits until the site is cleaned up.
    trap 'kill -- "${jobs[@]/#/-}" 2>/dev/null; while kill -0 -- "${jobs[@]/#/-}" 2>/dev/null; do sleep 0.2; done; exit 1' INT TERM
    for site in "$@"; do
        setsid "$script" "$site" </dev/null >"$out/$site" 2>&1 &
        jobs[$site]=$!
    done
    for site in "$@"; do
        wait "${jobs[$site]}" || status=1
        cat "$out/$site"
    done
    rm -rf "${out:?}"
    return "$status"
}
