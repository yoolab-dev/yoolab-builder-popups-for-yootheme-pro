#!/usr/bin/env bash
# Runs the browser checks against the local sandbox (WordPress :8080 by default; see tests/e2e/README.md).
# Prerequisites: plugin built and active, fixtures loaded (see tests/e2e/README.md).
# Uses its own headless playwright-cli session and closes only that session.
#
# Usage: tests/e2e/run.sh [suite]    (suite: popups (default) | form-bridge | picker | a11y;
#                                     POPUPS_E2E_BASE overrides http://localhost:8080;
#                                     POPUPS_E2E_STATIC=1 when the base is a static export;
#                                     POPUPS_E2E_URLS=<file> with the {scenario: path} JSON printed
#                                     by joomla-fixtures.php, for Joomla;
#                                     POPUPS_E2E_LOGIN=user:password adds the logged-in check;
#                                     picker needs it, and on Joomla POPUPS_E2E_CUSTOMIZER=<path>;
#                                     a11y (the keyboard and axe-core, see a11y.e2e.js) runs twice, sites.sh does it:
#                                     POPUPS_E2E_MODE=without with the plugin off, which writes what it saw to the
#                                     file POPUPS_E2E_SEEN, then POPUPS_E2E_MODE=with and POPUPS_E2E_BEFORE=<that file>;
#                                     BROWSER names the browser the run is recorded for; axe-core comes with `npm ci`)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="popups-e2e-$$" # its own, so the sites can be tested at the same time
out="$(mktemp)"
code="$(mktemp --suffix=.js)"
base="${POPUPS_E2E_BASE:-http://localhost:8080}"
suite="${1:-popups}"
case "$suite" in popups | form-bridge | picker | a11y) ;; *) echo "e2e: unknown suite '$suite' (popups|form-bridge|picker|a11y)" >&2; exit 2 ;; esac
if [[ "$suite" == a11y && ! -f "$root/node_modules/axe-core/axe.min.js" ]]; then
    echo "e2e: node_modules/axe-core/axe.min.js is missing, run: npm ci" >&2
    exit 2
fi
trap 'rm -f "$out" "$code"; (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)' EXIT

# The nearest .playwright/ scopes the session to this repository (never shared with other projects).
mkdir -p "$root/.playwright"
cd "$root"

# Chrome gives up every request that still waits for a connection (net::ERR_NETWORK_CHANGED) when a network address appears or
# disappears on this machine, and one does whenever any Docker container starts or stops. A page that lost a file of the site
# this way proves nothing, pass or fail: that run is void (status 75), and sites.sh runs it again. No other failure is repeated.
# shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
watched='async (page) => {
  const dropped = [], browser = page.context().browser();
  const watch = (context) => {
    context.on("requestfailed", (request) => {
      if (request.failure()?.errorText === "net::ERR_NETWORK_CHANGED" && request.url().startsWith(SITE)) dropped.push(request.url());
    });
    return context;
  };
  watch(page.context());
  browser.newContext = async (options) => watch(await Object.getPrototypeOf(browser).newContext.call(browser, options)); // the parts open contexts of their own
  const test =
/*TEST*/
  ;
  let result, error;
  try { result = await test(page); } catch (thrown) { error = thrown; } finally { delete browser.newContext; }
  if (dropped.length) throw new Error(`NETWORK CHANGED: Chrome dropped ${dropped.length} requests, the first ${dropped[0]}`);
  if (error) throw error;
  return result;
}'

# run-code has no process.env: write a copy of the checks with the settings filled in (done in
# node, so URLs with & or # need no sed escaping).
# shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
POPUPS_E2E_BASE="$base" WATCHED="$watched" node -e '
  const fs = require("fs");
  const [src, dst] = process.argv.slice(1);
  const env = process.env;
  const urls = env.POPUPS_E2E_URLS ? JSON.parse(fs.readFileSync(env.POPUPS_E2E_URLS, "utf8")) : null;
  const out = fs.readFileSync(src, "utf8")
    .replace("\x27http://localhost:8080\x27", () => JSON.stringify(env.POPUPS_E2E_BASE))
    .replace("const isStatic = false;", () => `const isStatic = ${env.POPUPS_E2E_STATIC === "1"};`)
    .replace("const urls = null;", () => `const urls = ${JSON.stringify(urls)};`)
    .replace("const login = null;", () => `const login = ${JSON.stringify(env.POPUPS_E2E_LOGIN || null)};`)
    .replace("const customizer = null;", () => `const customizer = ${JSON.stringify(env.POPUPS_E2E_CUSTOMIZER || null)};`)
    .replace("const mode = null;", () => `const mode = ${JSON.stringify(env.POPUPS_E2E_MODE || null)};`)
    .replace("const before = null;", () => `const before = ${env.POPUPS_E2E_BEFORE ? fs.readFileSync(env.POPUPS_E2E_BEFORE, "utf8") : "null"};`)
    .replace("const wanted = null;", () => `const wanted = ${JSON.stringify(env.BROWSER || "chrome")};`);
  fs.writeFileSync(dst, env.WATCHED.replace("SITE", () => JSON.stringify(new URL(env.POPUPS_E2E_BASE).origin)).replace("/*TEST*/", () => out));
' "$root/tests/e2e/$suite.e2e.js" "$code"

"$cli" -s="$session" open about:blank >/dev/null
# A suite that throws: playwright-cli says it in its output and ends with 0, the stand-in that drives Firefox and WebKit ends
# with 1. Either way the output is read below, so the error is told ("unexpected output") instead of an empty report.
"$cli" -s="$session" --raw run-code --filename="$code" >"$out" || true
if void="$(grep -m1 -oE 'NETWORK CHANGED: Chrome dropped [0-9]+ .*' "$out")"; then
    echo "void. ${void:17:200}"
    exit 75
fi

# shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
node -e '
  const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
  let results;
  try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
  catch { console.error("e2e: unexpected output:\n" + raw); process.exit(2); }
  // a11y: the checks, notes that are told and not counted, and what the run saw, for the run that compares with it.
  if (!Array.isArray(results)) {
    for (const note of results.notes) console.log(`note  ${note}`);
    if (process.env.POPUPS_E2E_SEEN) require("fs").writeFileSync(process.env.POPUPS_E2E_SEEN, JSON.stringify(results.seen));
    results = results.results;
  }
  let failed = 0;
  // A result with skip: true could not run here (missing fixture): shown, but not counted.
  const skipped = results.filter((r) => r.skip);
  const counted = results.filter((r) => !r.skip);
  for (const r of results) {
    if (!r.skip && !r.pass) failed++;
    console.log(`${r.skip ? "SKIP" : r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
  }
  console.log(`\n${counted.length - failed}/${counted.length} passed${skipped.length ? `, ${skipped.length} skipped` : ""}`);
  process.exit(failed ? 1 : 0);
' "$out"
