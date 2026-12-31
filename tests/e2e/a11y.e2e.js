// What a visitor reaches with the keyboard and with assistive technology, on the test page "a11y" (fixtures.php).
// sites.sh runs this twice on that page: with the plugin off (mode "without": the measure; what is wrong there is the theme's or
// the content's, and is only told), then with it on (mode "with"). With it and every popup closed, the page must be for the Tab
// key and for axe-core what it was without the plugin. Then each popup is opened with the keyboard and compared with the closed
// page: the name of the dialog, where the focus goes and where it comes back to, what Tab reaches meanwhile, Escape, the close
// button, what is behind a modal popup, a bar under a modal popup, and one popup opened from inside another.
// run.sh fills base, urls, mode, wanted and what the first run saw; axe-core is node_modules/axe-core/axe.min.js (npm ci).
async (first) => {
  const base = 'http://localhost:8080'; // run.sh replaces this with $POPUPS_E2E_BASE
  const urls = null; // run.sh fills {scenario: path} from POPUPS_E2E_URLS (Joomla); null = WordPress slugs
  const mode = null; // run.sh: "without" or "with" the plugin
  const before = null; // run.sh: what the run without the plugin saw
  const wanted = null; // run.sh: the browser this run is recorded for
  const url = base + (urls ? urls.a11y : '/popups-e2e-a11y/');
  // Known defects: a selector for their elements. What is wrong with those is told in every run and not counted.
  // None today: `:not(*)` matches nothing. Take an element out of the list when the plugin has dealt with it.
  const known = ':not(*)';
  const offer = 'popups-a11y-offer', more = 'popups-a11y-more', notice = 'popups-a11y-notice'; // the keys of the page's popups
  const sizes = { desktop: { width: 1280, height: 800 }, mobile: { width: 390, height: 800 } };
  const results = [], notes = [], seen = {};
  const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: pass ? '' : typeof detail === 'string' ? detail : JSON.stringify(detail) });
  const browser = first.context().browser();
  // A runner that quietly falls back to Chrome would record a test that never ran.
  const agent = await first.evaluate(() => navigator.userAgent);
  check(`runs in ${wanted}`, (/Firefox\//.test(agent) ? 'firefox' : /Chrome\//.test(agent) ? 'chrome' : 'webkit') === wanted, agent);
  // What must happen is waited for this long: the sites are tested side by side, and a browser can take seconds on a busy machine.
  const LONG = 15000;
  const until = (page, timeout, test, value) => page.waitForFunction(test, value, { timeout, polling: 20 }).then(() => true, () => false);

  // UIkit sets its elements up over some frames: finished is the page that has not changed for a tenth of a second and for
  // six frames. The time alone would do on a machine that draws every frame in time; on a busy one a frame can take longer.
  async function finished(page) {
    await until(page, LONG, () => document.readyState === 'complete' && window.UIkit && window.UIkit._initialized !== false);
    await page.evaluate((limit) => new Promise((done) => {
      const start = performance.now();
      let changed = start, frames = 0;
      const observer = new MutationObserver(() => { changed = performance.now(); frames = 0; });
      observer.observe(document.documentElement, { subtree: true, childList: true, attributes: true });
      requestAnimationFrame(function look(now) {
        if ((frames++ < 6 || now - changed < 100) && now - start < limit) return void requestAnimationFrame(look);
        observer.disconnect();
        done();
      });
    }), LONG);
  }

  // A new visitor's page, with axe-core in it. Not as a script element: a Content-Security-Policy does not stop this.
  async function open(viewport) {
    const context = await browser.newContext({ viewport });
    await context.addInitScript({ path: 'node_modules/axe-core/axe.min.js' });
    await context.addInitScript(() => {
      window.e2eClosed = [];
      window.e2eBlurs = 0; // how often the window was told that it lost the focus
      addEventListener('blur', () => { window.e2eBlurs++; });
      document.addEventListener('popups:close', (event) => window.e2eClosed.push(event.detail.key));
    });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    await page.goto(url, { waitUntil: 'load' });
    await finished(page);
    if (mode === 'with') await until(page, LONG, () => window.BuilderPopups && !Array.isArray(window.BuilderPopups));
    return { context, page, errors };
  }

  // The element that has the focus: its number on this page, what it is, the popup it is in, how the focus shows on it.
  const focused = (page) => page.evaluate((known) => {
    const el = document.activeElement;
    if (!el || el === document.body || el === document.documentElement) return null;
    const stops = window.e2eStops ??= [];
    const n = stops.includes(el) ? stops.indexOf(el) : stops.push(el) - 1;
    const style = getComputedStyle(el), box = el.getBoundingClientRect();
    const name = (el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
    return {
      n, known: el.matches(known), tag: el.localName, name, href: el.getAttribute('href') ?? '', mark: el.className.match?.(/\ba11y-[\w-]+/)?.[0] ?? '',
      inside: el.closest('dialog[data-popups-dialog]')?.dataset.popupsDialog ?? '', closes: el.matches('[data-popups-close]'), dialog: el.localName === 'dialog',
      ring: [style.outlineStyle, style.outlineWidth, style.outlineColor, style.outlineOffset, style.boxShadow].join(' '),
      shown: box.width > 0 && box.height > 0 && el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) && style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0,
    };
  }, known);
  const what = (s) => `${s.tag} "${s.name}"${s.href && ` ${s.href}`}${s.inside && ` in ${s.inside}`}`;

  // Tab, until the focus leaves the page or is back where the walk began: at the top of a page that was just loaded, or at
  // the element that has the focus now (from: true). Once from the top per page: a second walk does not start there again in
  // every browser.
  async function walk(page, from = false) {
    const stops = from ? [await focused(page)].filter(Boolean) : [];
    let end = 'no end after 100 elements';
    while (stops.length < 100) {
      const blurs = await page.evaluate(() => window.e2eBlurs);
      await page.keyboard.press('Tab');
      // Firefox moves the focus a moment after the key. Past the last element of a modal popup it gives the focus to its own
      // controls: for the page the element keeps it, and the window is told that it lost the focus.
      if (stops.length) await until(page, LONG, ([n, blurs]) => (window.e2eStops ?? [])[n] !== document.activeElement || window.e2eBlurs > blurs, [stops.at(-1).n, blurs]);
      else await until(page, LONG, () => document.activeElement && document.activeElement !== document.body);
      const stop = await focused(page);
      if (!stop || stop.n === stops[0]?.n) { end = ''; break; }
      if (stops.some((s) => s.n === stop.n)) { end = `after ${what(stops.at(-1))} the focus is on ${what(stop)} again`; break; }
      stops.push(stop);
    }
    return { stops, end };
  }

  // axe-core, every rule. A finding is named by its rule and by the place of its element: tag names from the body down, each
  // with its number among the siblings of that tag. Scripts, styles and templates that the plugin adds do not move that place.
  const audit = (page) => page.evaluate(async (known) => {
    const place = (el) => {
      const steps = [];
      for (let node = el; node.parentElement && node !== document.body; node = node.parentElement) {
        steps.unshift(`${node.localName}:${[...node.parentElement.children].filter((c) => c.localName === node.localName).indexOf(node) + 1}`);
      }
      return steps.join(' ');
    };
    const found = await window.axe.run(document, { resultTypes: ['violations'], elementRef: true });
    return {
      rules: found.passes.length + found.violations.length,
      violations: found.violations.flatMap((v) => v.nodes.map((node) => ({
        rule: v.id, impact: v.impact, help: v.help, at: node.element ? place(node.element) : node.target.join(' '), html: node.html.replace(/\s+/g, ' ').slice(0, 120),
        known: !!node.element?.matches(known),
      }))),
    };
  }, known);
  // Every label on the page, in its order: the ones UIkit gave and the ones written in the HTML.
  const labels = (page) => page.evaluate(() => [...document.querySelectorAll('[aria-label]')].filter((el) => !el.closest('dialog[data-popups-dialog]')).map((el) => `${el.localName}: ${el.getAttribute('aria-label')}`));
  const alike = (now, was) => JSON.stringify(now) === JSON.stringify(was);
  const apart = (now, was) => ({ 'only without the plugin': was.filter((l) => !now.includes(l)), 'only with it': now.filter((l) => !was.includes(l)) });
  const added = (now, was) => now.filter((v) => !v.known && !was.some((w) => w.rule === v.rule && w.at === v.at));
  const told = (list) => list.map((v) => `${v.rule} (${v.impact}): ${v.html}`);

  // The popups of the page: which are open, which of them as a modal dialog.
  const state = (page) => page.evaluate(() => {
    const open = [...document.querySelectorAll('dialog[data-popups-dialog]')].filter((d) => d.open);
    return { open: open.map((d) => d.dataset.popupsDialog).sort(), modal: open.filter((d) => d.matches(':modal')).map((d) => d.dataset.popupsDialog) };
  });
  // Open, and drawn: a popup comes in over a third of a second, and what is still on its way does not count as shown.
  const isOpen = async (page, key, timeout = LONG) => {
    const open = await until(page, timeout, (key) => document.querySelector(`dialog[data-popups-dialog="${key}"]`)?.open === true, key);
    await page.evaluate((limit) => Promise.race([Promise.allSettled(document.getAnimations().map((a) => a.finished)), new Promise((done) => setTimeout(done, limit))]), LONG);
    return open;
  };
  // Closed, and the plugin has heard of it: the browser tells "close" a frame later, and only then does the plugin put the
  // focus on what opened the popup. A visitor's next key comes after that; this script would be faster.
  const heard = new Map();
  const isClosed = async (page, key, timeout = LONG) => {
    const times = heard.get(page) ?? heard.set(page, {}).get(page);
    const closed = await until(page, timeout, ([key, n]) => !document.querySelector(`dialog[data-popups-dialog="${key}"]`)?.open && window.e2eClosed.filter((k) => k === key).length > n, [key, times[key] ?? 0]);
    if (closed) times[key] = (times[key] ?? 0) + 1;
    return closed;
  };
  // As a visitor without a mouse does it: the focus on the link or button, then Enter.
  const press = async (page, selector) => {
    await page.focus(selector);
    await page.keyboard.press('Enter');
  };
  // The focus comes back a moment after the popup closed (the browser tells "close" later).
  const focusOn = (page, selector) => until(page, LONG, (selector) => document.activeElement?.matches(selector), selector);
  const focusIn = (page, key) => until(page, LONG, (key) => !!document.activeElement?.closest(`dialog[data-popups-dialog="${key}"]`), key);
  // What can take the focus outside that popup, asked of each link, button and field that shows. The focus goes back after.
  const outside = (page, key) => page.evaluate((key) => {
    const dialog = document.querySelector(`dialog[data-popups-dialog="${key}"]`), had = document.activeElement;
    const taken = [...document.querySelectorAll('a[href], button, input, select, textarea, [tabindex]')]
      .filter((el) => !dialog.contains(el) && el.checkVisibility({ visibilityProperty: true }))
      .filter((el) => { el.focus({ preventScroll: true }); return document.activeElement === el; })
      .map((el) => `${el.localName} "${(el.getAttribute('aria-label') || el.textContent).trim().replace(/\s+/g, ' ').slice(0, 40)}"`);
    had?.focus?.({ preventScroll: true });
    return taken;
  }, key);
  // The name assistive technology reads for the open dialog, and for its close button: asked by role, as a screen reader does.
  const named = async (page, key) => {
    const dialog = page.locator(`dialog[data-popups-dialog="${key}"]`);
    const label = (await dialog.getAttribute('aria-label') ?? '').trim();
    const close = (await dialog.locator('[data-popups-close]').first().getAttribute('aria-label') ?? '').trim();
    return {
      label, close,
      dialog: label !== '' && await page.getByRole('dialog', { name: label, exact: true }).count() === 1,
      button: close !== '' && await dialog.getByRole('button', { name: close, exact: true }).count() === 1,
    };
  };

  for (const [size, viewport] of Object.entries(sizes)) {
    const was = before?.[size];
    const name = `${mode} the plugin, ${size}`;
    if (mode === 'with' && !was) {
      check(`${name}: the run without the plugin left its measure`, false, 'nothing to compare with');
      continue;
    }

    // --- The page as it loads: every popup closed. -----------------------------------------------------------------------
    const { context, page, errors } = await open(viewport);
    const marks = await page.evaluate(() => ({ templates: document.querySelectorAll('template[data-popups]').length, dialogs: document.querySelectorAll('dialog').length }));
    const { stops, end } = await walk(page);
    const found = await audit(page);
    const labelled = await labels(page);
    check(`${name}: the page ${mode === 'with' ? 'carries its three popups, none of them opened' : 'carries nothing of the plugin'}`, marks.templates === (mode === 'with' ? 3 : 0) && marks.dialogs === 0, marks);
    check(`${name}: axe looked at the page`, found.rules > 0, found.rules);
    check(`${name}: the walk with Tab has an end, nothing holds the focus`, end === '' && stops.length > 0, end || 'no element takes the focus');
    check(`${name}: Tab reaches the links and buttons that open the popups`, ['a11y-open', 'a11y-link', 'a11y-notice'].every((mark) => stops.some((s) => s.mark === mark)), stops.map(what));
    if (mode === 'without') {
      const rules = {};
      for (const v of found.violations) rules[v.rule] = { ...v, times: (rules[v.rule]?.times ?? 0) + 1 };
      for (const v of Object.values(rules)) notes.push(`${name}: axe, ${v.rule} (${v.impact}), ${v.times} times: ${v.help}`);
      for (const s of stops.filter((s) => !s.shown)) notes.push(`${name}: the focus does not show on ${what(s)}`);
      check(`${name}: no script error`, errors.length === 0, errors);
      seen[size] = { stops: stops.map(({ tag, name, href, ring, shown }) => ({ tag, name, href, ring, shown })), violations: found.violations.map(({ rule, at }) => ({ rule, at })), labels: labelled };
      await context.close();
      continue;
    }
    const same = stops.length === was.stops.length && stops.every((s, n) => s.tag === was.stops[n].tag && s.href === was.stops[n].href && s.name === was.stops[n].name);
    const look = (s) => `${s.shown ? 'shown' : 'not shown'}, ${s.ring}`;
    const other = same ? stops.filter((s, n) => look(s) !== look(was.stops[n])) : [];
    check(`${name}, closed: Tab reaches the same elements in the same order as without the plugin`, same, { without: was.stops.map(what), with: stops.map(what) });
    check(`${name}, closed: the focus shows on each element as without the plugin`, other.length === 0, other.map((s) => `${what(s)}: ${look(s)}`));
    check(`${name}, closed: nothing more for axe than without the plugin`, added(found.violations, was.violations).length === 0, told(added(found.violations, was.violations)));
    check(`${name}, closed: every label is the one of the page without the plugin`, alike(labelled, was.labels), apart(labelled, was.labels));

    // --- A modal popup, opened with the keyboard. ------------------------------------------------------------------------
    await press(page, '.a11y-open');
    check(`${name}, modal: Enter on its button opens it, as a modal dialog`, await isOpen(page, offer) && alike(await state(page), { open: [offer], modal: [offer] }), await state(page));
    const names = await named(page, offer);
    check(`${name}, modal: the dialog has a name, the one given in the builder`, names.dialog && names.label === 'A11y offer', names);
    check(`${name}, modal: its close button is a button with a name`, names.button, names);
    check(`${name}, modal: the focus moved into it`, await focusIn(page, offer), await focused(page));
    const inside = await walk(page, true);
    const marksIn = inside.stops.filter((s) => !s.dialog);
    // After the last element Chrome and WebKit go to the first again, Firefox to its own controls: the walk ends either way.
    check(`${name}, modal: Tab stays inside, on the close button and the two links`, inside.stops.every((s) => s.inside === offer)
      && marksIn.length === 3 && marksIn.some((s) => s.closes) && ['a11y-swap', 'a11y-inside'].every((mark) => marksIn.some((s) => s.mark === mark)), { end: inside.end, stops: inside.stops.map(what) });
    check(`${name}, modal: the focus shows on each element inside`, marksIn.every((s) => s.shown || s.known), marksIn.filter((s) => !s.shown).map((s) => `${what(s)}: ${s.ring}`));
    // Backwards from its first element: to its last one, or to the browser's own controls, never to the page before it.
    await page.focus(`dialog[data-popups-dialog="${offer}"] [data-popups-close]`);
    await page.keyboard.press('Shift+Tab');
    await page.waitForTimeout(100);
    const back = await focused(page);
    check(`${name}, modal: Shift+Tab on its first element stays inside too`, !back || back.inside === offer, back && what(back));
    check(`${name}, modal: nothing behind it takes the focus`, alike(await outside(page, offer), []), await outside(page, offer));
    const opened = await audit(page);
    check(`${name}, modal: nothing more for axe than with the popup closed`, added(opened.violations, found.violations).length === 0, told(added(opened.violations, found.violations)));
    await page.keyboard.press('Escape');
    check(`${name}, modal: Escape closes it`, await isClosed(page, offer) && alike(await state(page), { open: [], modal: [] }), await state(page));
    check(`${name}, modal: the focus is back on the button that opened it`, await focusOn(page, '.a11y-open'), await focused(page));
    await press(page, '.a11y-link');
    check(`${name}, modal: Enter on a link to its key opens it`, await isOpen(page, offer) && await focusIn(page, offer), await state(page));
    await press(page, `dialog[data-popups-dialog="${offer}"] [data-popups-close]`);
    check(`${name}, modal: Enter on the close button closes it`, await isClosed(page, offer), await state(page));
    check(`${name}, modal: the focus is back on the link that opened it`, await focusOn(page, '.a11y-link'), await focused(page));

    // --- A bar: not modal, the page stays in use. ------------------------------------------------------------------------
    await press(page, '.a11y-notice');
    check(`${name}, bar: Enter on its button opens it, not as a modal dialog`, await isOpen(page, notice) && alike(await state(page), { open: [notice], modal: [] }), await state(page));
    const bar = await named(page, notice);
    check(`${name}, bar: the dialog has a name, and its close button too`, bar.dialog && bar.label === 'A11y notice' && bar.button, bar);
    check(`${name}, bar: the focus stays on the button that opened it`, await focusOn(page, '.a11y-notice'), await focused(page));
    const reach = await outside(page, notice);
    check(`${name}, bar: the page behind it still takes the focus`, reach.length >= was.stops.length, reach);
    await page.focus('.a11y-notice');
    const through = await walk(page, true);
    const inBar = through.stops.filter((s) => s.inside === notice);
    // The bar is the last thing in the page: after it the focus goes to the browser's own controls, and that ends the walk.
    check(`${name}, bar: Tab goes on through the page and into the bar`, inBar.length === 2 && inBar.some((s) => s.closes) && inBar.some((s) => s.mark === 'a11y-notice-link')
      && through.stops.findIndex((s) => s.mark === 'a11y-after') === 1 && through.stops.at(-1).inside === notice, { end: through.end, stops: through.stops.map(what) });
    // Out of it again, backwards from its first element: a modal dialog would keep the focus here.
    await page.focus(`dialog[data-popups-dialog="${notice}"] [data-popups-close]`);
    await page.keyboard.press('Shift+Tab');
    await until(page, LONG, (key) => !document.activeElement?.closest(`dialog[data-popups-dialog="${key}"]`), notice);
    const out = await focused(page);
    check(`${name}, bar: Shift+Tab on its first element goes back to the page`, out && out.inside === '', out && what(out));
    check(`${name}, bar: the focus shows on each element inside`, inBar.every((s) => s.shown || s.known), inBar.filter((s) => !s.shown).map((s) => `${what(s)}: ${s.ring}`));
    const barOpen = await audit(page);
    check(`${name}, bar: nothing more for axe than with the popup closed`, added(barOpen.violations, found.violations).length === 0, told(added(barOpen.violations, found.violations)));
    await page.focus('.a11y-after');
    await page.keyboard.press('Escape');
    await page.waitForTimeout(200);
    check(`${name}, bar: Escape on the page leaves it open`, alike((await state(page)).open, [notice]), await state(page));

    // --- A modal popup above the open bar. -------------------------------------------------------------------------------
    await press(page, '.a11y-open');
    check(`${name}, modal above the bar: both are open, one of them modal`, await isOpen(page, offer) && alike(await state(page), { open: [notice, offer], modal: [offer] }), await state(page));
    check(`${name}, modal above the bar: the focus moved into the modal one`, await focusIn(page, offer), await focused(page));
    const above = await walk(page, true);
    check(`${name}, modal above the bar: Tab stays inside the modal one`, above.stops.length > 0 && above.stops.every((s) => s.inside === offer), { end: above.end, stops: above.stops.map(what) });
    check(`${name}, modal above the bar: neither the page nor the bar takes the focus`, alike(await outside(page, offer), []), await outside(page, offer));
    await page.keyboard.press('Escape');
    check(`${name}, modal above the bar: Escape closes the modal one only`, await isClosed(page, offer) && alike(await state(page), { open: [notice], modal: [] }), await state(page));
    check(`${name}, modal above the bar: the focus is back on the button that opened it`, await focusOn(page, '.a11y-open'), await focused(page));
    await page.focus(`dialog[data-popups-dialog="${notice}"] .a11y-notice-link`);
    check(`${name}, bar: its link takes the focus again`, await focusOn(page, '.a11y-notice-link'), await focused(page));
    await page.keyboard.press('Escape');
    check(`${name}, bar: Escape inside it closes it`, await isClosed(page, notice) && alike(await state(page), { open: [], modal: [] }), await state(page));
    check(`${name}, bar: the focus is back on the button that opened it`, await focusOn(page, '.a11y-notice'), await focused(page));

    // --- One popup opened from inside another: they change places, never two modal dialogs. ---------------------------------
    await press(page, '.a11y-open');
    await isOpen(page, offer);
    await press(page, `dialog[data-popups-dialog="${offer}"] .a11y-swap`);
    check(`${name}, a popup from inside another: the second takes the place of the first`, await isOpen(page, more) && await isClosed(page, offer) && alike(await state(page), { open: [more], modal: [more] }), await state(page));
    const second = await named(page, more);
    check(`${name}, a popup from inside another: the second has its own name`, second.dialog && second.label === 'A11y more' && second.button, second);
    check(`${name}, a popup from inside another: the focus moved into the second`, await focusIn(page, more), await focused(page));
    check(`${name}, a popup from inside another: nothing behind it takes the focus`, alike(await outside(page, more), []), await outside(page, more));
    await page.keyboard.press('Escape');
    check(`${name}, a popup from inside another: Escape closes it, nothing stays open`, await isClosed(page, more) && alike(await state(page), { open: [], modal: [] }), await state(page));
    check(`${name}, a popup from inside another: the focus is back on the button that opened the first`, await focusOn(page, '.a11y-open'), await focused(page));

    // --- Closed again: the dialogs stay in the page, and are nothing to the keyboard or to axe. ---------------------------
    const left = await page.evaluate(() => {
      const had = document.activeElement;
      const taken = [...document.querySelectorAll('dialog[data-popups-dialog] :is(a[href], button, input, select, textarea, [tabindex])'), ...document.querySelectorAll('dialog[data-popups-dialog]')]
        .filter((el) => { el.focus({ preventScroll: true }); return document.activeElement === el; }).map((el) => el.localName + (el.className && `.${el.className}`));
      had?.focus?.({ preventScroll: true });
      return { dialogs: document.querySelectorAll('dialog[data-popups-dialog]').length, taken };
    });
    check(`${name}, closed again: the three dialogs are in the page and nothing in them takes the focus`, left.dialogs === 3 && left.taken.length === 0, left);
    const closed = await audit(page);
    check(`${name}, closed again: nothing more for axe than before a popup opened`, added(closed.violations, found.violations).length === 0, told(added(closed.violations, found.violations)));
    check(`${name}: no script error`, errors.length === 0, errors);
    await context.close();
  }
  return JSON.stringify({ results, notes, seen });
}
