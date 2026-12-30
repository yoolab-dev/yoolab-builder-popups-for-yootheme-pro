# shellcheck shell=bash disable=SC2034,SC2016
# Shared by the lab's scripts. Start the lab first: tests/e2e/lab/setup.sh
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "$here/../.." && pwd)"
slug=yoolab-builder-popups-for-yootheme-pro
declare -A base=([wordpress]=http://localhost:8880 [joomla]=http://localhost:8881 [joomla54]=http://localhost:8882)
declare -A database=([joomla]=joomla6 [joomla54]=joomla54)
failed=0
passed=0

compose() { "$here/lab/compose.sh" "$@"; }
wp() { compose run --rm -T wp-cli wp "$@" 2>/dev/null; }
prefix() { compose exec -T "$1" php -r 'include "configuration.php"; echo (new JConfig)->dbprefix;'; }
sql() { compose exec -T db mariadb -uroot -plab-local "${database[$1]}" -N -e "${2//#__/$(prefix "$1")}"; }
check() { # <name> <command...>: one line per check
    local name="$1"
    shift
    if "$@"; then passed=$((passed + 1)); echo "PASS $name"; else echo "FAIL $name"; failed=1; fi
}
has() { [[ "$1" == *"$2"* ]]; }
lacks() { [[ "$1" != *"$2"* ]]; }
finish() { echo "checks: $passed passed, $([[ $failed == 0 ]] && echo "none failed" || echo "with failures")"; exit "$failed"; }

install_zip() { # <site> <zip on this machine>, through the CMS's own installer
    if [[ "$1" == wordpress ]]; then
        compose cp "$2" wordpress:/var/www/html/popups-test.zip >/dev/null 2>&1
        wp plugin install /var/www/html/popups-test.zip --force --activate >/dev/null
        compose exec -T wordpress rm -f popups-test.zip
    else
        compose cp "$2" "$1:/var/www/html/tmp/plugin.zip" >/dev/null 2>&1
        compose exec -T "$1" chown -R www-data: tmp
        compose exec -T -u www-data "$1" php cli/joomla.php extension:install --path=tmp/plugin.zip -n >/dev/null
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
log_since() { compose logs --since "$2" "$1" 2>&1; } # <site> <time>
now() { date -u +%FT%TZ; }
