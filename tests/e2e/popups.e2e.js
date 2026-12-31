// Browser checks for Builder Popups, run by tests/e2e/run.sh through `playwright-cli run-code`.
// Needs the fixture pages from tests/e2e/fixtures.php. Returns [{name, pass, detail}].
async (first) => {
  const base = 'http://localhost:8080'; // run.sh replaces this with $POPUPS_E2E_BASE
  const isStatic = false; // run.sh sets true with POPUPS_E2E_STATIC=1 (Bifrost export: ?ver= stripped, rule R6)
  const urls = null; // run.sh fills {scenario: path} from POPUPS_E2E_URLS (Joomla); null = WordPress slugs
  const login = null; // run.sh fills "user:password" from POPUPS_E2E_LOGIN; null = skip the logged-in check
  const url = (slug) => base + (urls ? urls[slug] : `/popups-e2e-${slug}/`);

  // A check must not depend on how fast this machine is. The sites are tested side by side and the parts of a site at the same
  // time, so a look from this script can come seconds after the moment it was meant for. Three rules:
  // - What must happen is waited for, up to LONG. A wait that ends there is a failure, never a pass.
  // - What must not happen before a moment (a delay, a pause) is measured by the page itself, on its own clock (window.e2e,
  //   below), and compared with that moment. A try in which the test's own part came late says nothing about the plugin: it
  //   is repeated, three times at most, and three late tries fail with a message that says so.
  // - What must stay closed is looked at after a pause. A late look cannot fail it, so these pauses stay.
  const LONG = 15000;
  const EARLY = 50; // milliseconds a moment may be ahead of its time: the clocks of a page are coarse on purpose

  // Each part has its own context (own storage, own init scripts), so the parts run at the same time.
  const parts = [];
  const part = (name, steps) => parts.push((async () => {
    const context = await first.context().browser().newContext({ viewport: first.viewportSize() });
    // What every page of this part saw, in milliseconds on its own clock: when the plugin was ready (it arms its triggers
    // right after that), when the dialog of a popup entered the document and when a picture did (by its file name), when a
    // popup opened and closed (by its name).
    await context.addInitScript(() => {
      const seen = window.e2e = { ready: 0, dialogs: {}, pictures: {}, opened: {}, closed: {} };
      const named = (key) => document.querySelector(`dialog[data-popups-dialog="${key}"]`)?.getAttribute('aria-label') ?? key;
      document.addEventListener('popups:ready', () => { seen.ready ||= performance.now(); });
      document.addEventListener('popups:open', (event) => { seen.opened[named(event.detail.key)] ??= performance.now(); });
      document.addEventListener('popups:close', (event) => { seen.closed[named(event.detail.key)] = { at: performance.now(), reason: event.detail.reason }; });
      new MutationObserver((records) => {
        for (const record of records) for (const node of record.addedNodes) {
          if (node.nodeType !== Node.ELEMENT_NODE) continue;
          for (const dialog of node.matches('dialog') ? [node] : node.querySelectorAll('dialog')) seen.dialogs[dialog.getAttribute('aria-label') ?? ''] ??= performance.now();
          for (const picture of node.matches('img') ? [node] : node.querySelectorAll('img')) seen.pictures[(picture.getAttribute('src') ?? '').split('?')[0].split('/').pop()] ??= performance.now();
        }
      }).observe(document, { childList: true, subtree: true });
    });
    const page = await context.newPage();
    const results = [];
    const check = (name, pass, detail = '') => results.push({ name, pass: !!pass, detail: String(detail) });
    const openDialogs = () =>
      page.evaluate(() => [...document.querySelectorAll('dialog[data-popups-dialog]')].filter((d) => d.open).map((d) => d.getAttribute('aria-label')));
    const waitOpen = (label) =>
      page.waitForFunction((l) => [...document.querySelectorAll('dialog[open]')].some((d) => d.getAttribute('aria-label') === l), label, { timeout: LONG }).then(() => true, () => false);
    const allClosed = () => page.waitForFunction(() => !document.querySelector('dialog[open]'), null, { timeout: LONG }).catch(() => {}); // the check after it decides
    const ready = () => page.waitForFunction(() => window.BuilderPopups && !Array.isArray(window.BuilderPopups), null, { timeout: LONG }).catch(() => {});
    // The page is that many milliseconds past the moment the plugin was ready, by its own clock: a popup that was due until
    // then has opened. False: the plugin never got ready on this page.
    const after = (ms) => page.waitForFunction((ms) => window.e2e?.ready > 0 && performance.now() - window.e2e.ready >= ms, ms, { timeout: LONG + ms }).then(() => true, () => false);
    // What the page saw of one popup, in milliseconds after the plugin was ready; null: not seen. A page that never heard
    // "ready" has nothing to count from: every moment is then before all others, and fails.
    const moments = (label) => page.evaluate((l) => {
      const { ready, dialogs, opened, closed } = window.e2e, since = (at) => at === undefined ? null : Math.round(at - (ready || Infinity));
      return { dialog: since(dialogs[l]), opened: since(opened[l]), closed: since(closed[l]?.at), reason: closed[l]?.reason ?? null };
    }, label);
    const fresh = async (slug) => {
      await page.goto(url(slug));
      await page.evaluate(() => { localStorage.clear(); sessionStorage.clear(); });
      await page.goto(url(slug));
    };
    const closeOpen = () => page.click('dialog[open] [data-popups-close]');
    const api = (code) => page.evaluate(code);
    const templates = () => page.evaluate(() => [...document.querySelectorAll('template[data-popups]')].map((t) => t.dataset.popups).sort());
    try {
      await steps(page, check, { openDialogs, waitOpen, allClosed, ready, after, moments, fresh, closeOpen, api, templates });
    } catch (error) {
      // The first line says what gave up; the last lines of Playwright's log say what it was waiting for.
      const lines = error.message.split('\n').map((line) => line.trim()).filter(Boolean);
      check(`${name}: ran to its end`, false, [lines[0], ...lines.slice(1).slice(-3)].join(' | ').slice(0, 600));
    } finally {
      await context.close();
    }
    return results;
  })());

  part('dialog', async (page, check, { openDialogs, waitOpen, allClosed, ready, after, moments, fresh }) => {
    // --- delay: inert template, modal, focus, ESC, session cap -------------------------------
    // Firefox's parser asks for a picture inside a <template> while it reads the page, with or without the plugin. A page of
    // this test's own, with nothing of the plugin in it, shows whether this browser does. Where it does, the requests for the
    // popup's picture prove nothing about the plugin: the one made while the page was read is the browser's own, and the
    // popup that opens gets no second one while the first is on its way.
    const pictures = [];
    const ownPage = (route) => {
      const file = route.request().url().split('/').pop();
      if (file.endsWith('.png')) pictures.push(file);
      return file.endsWith('.png') ? route.fulfill({ status: 404, contentType: 'text/plain', body: 'none' })
        : route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><title>e2e</title><template><img src="/e2e-template-inside.png" alt=""></template><img src="/e2e-template-outside.png" alt="">' });
    };
    await page.route('**/e2e-template-*', ownPage);
    await page.goto(`${base}/e2e-template-page.html`);
    await page.unroute('**/e2e-template-*', ownPage);
    const parserAsks = pictures.includes('e2e-template-inside.png');

    // The popup opens a second after the plugin armed it. The page says when: a look from here at "the start" came after
    // that second on a busy machine, and found the popup open.
    await fresh('delay');
    const opens = await waitOpen('Newsletter offer');
    const delay = await moments('Newsletter offer');
    const told = (at, what) => at === null ? `${what}: never` : `${what} ${at} ms after the plugin was ready, the delay is 1000 ms`;
    check('delay: closed at start', delay.opened === null || delay.opened >= 1000 - EARLY, told(delay.opened, 'opened'));
    check('delay: content inert before open (no dialog in DOM)', delay.dialog === null || delay.dialog >= 1000 - EARLY, told(delay.dialog, 'its dialog entered the document'));
    check('delay: opens after delay', opens);
    check('delay: is modal', await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal')));
    check('delay: nested builder content rendered', await page.evaluate(() => document.querySelector('dialog[open]').textContent.includes('E2E-DELAY-CONTENT')));
    // The picture inside: the page saw it enter the document once the delay was over, not before. And by the browser's own
    // record (Resource Timing) it was asked for then, and not before: that record counts where the browser's parser leaves the
    // pictures of a <template> alone, and is only told where it does not.
    if (!parserAsks) await page.waitForFunction(() => performance.getEntriesByType('resource').some((entry) => entry.name.includes('e2e-lazy-probe')), null, { timeout: LONG }).catch(() => {});
    const picture = await page.evaluate(() => ({
      entered: window.e2e.pictures['e2e-lazy-probe.png'] === undefined ? null : Math.round(window.e2e.pictures['e2e-lazy-probe.png'] - window.e2e.ready),
      asked: performance.getEntriesByType('resource').filter((entry) => entry.name.includes('e2e-lazy-probe')).map((entry) => Math.round(entry.startTime - window.e2e.ready)),
    }));
    check('delay: image inside loads only after open', picture.entered !== null && picture.entered >= 1000 - EARLY && (parserAsks || (picture.asked.length > 0 && picture.asked.every((at) => at >= 1000 - EARLY))),
      `${told(picture.entered, 'it entered the document')}; asked for at ${picture.asked.join(' and ') || 'no time'} ms${parserAsks ? ', which proves nothing here: this browser asks for the pictures of a <template> while it reads the page' : ''}`);
    check('delay: focus moved inside the dialog', await page.evaluate(() => document.querySelector('dialog[open]').contains(document.activeElement)));
    await page.keyboard.press('Escape');
    await allClosed();
    check('delay: Esc closes', (await openDialogs()).length === 0);
    await page.reload();
    check('delay: not shown again in the same session', (await after(2000)) && (await openDialogs()).length === 0);

    // --- click: selector, #key link, data-popups-open, focus return, backdrop ------------------
    await fresh('click');
    await ready();
    // The browser tells "close" a task after the popup closed, and only then does the plugin give the focus back.
    const focusOn = (name) => page.waitForFunction((n) => document.activeElement?.classList.contains(n), name, { timeout: LONG }).then(() => true, () => false);
    check('click: closed at start', (await openDialogs()).length === 0);
    await page.click('.open-offer');
    check('click: selector opens', await waitOpen('Click offer'));
    await page.keyboard.press('Escape');
    check('click: focus returns to the opener', await focusOn('open-offer'));
    await page.click('.key-link');
    check('click: #key link opens', await waitOpen('Click offer'));
    check('click: #key link does not change the URL', !page.url().includes('#'));
    await page.click('dialog[open] [data-popups-close]');
    await allClosed();
    check('click: close button closes', (await openDialogs()).length === 0);
    check('click: focus returns to the #key link', await focusOn('key-link'));
    await page.click('.data-open');
    check('click: data-popups-open opens', await waitOpen('Click offer'));
    await page.mouse.click(5, 5);
    await allClosed();
    check('click: backdrop click closes', (await openDialogs()).length === 0);
    const openText = () => page.evaluate(() => document.querySelector('dialog[open]')?.textContent ?? '');
    await page.click('.same-1');
    await waitOpen('Same name');
    check('click: same name, first popup keeps the plain link', (await openText()).includes('E2E-SAME-ONE'));
    await page.click('dialog[open] [data-popups-close]');
    await page.click('.same-2');
    await waitOpen('Same name');
    check('click: same name, second popup opens with -2', (await openText()).includes('E2E-SAME-TWO'));
    await page.click('dialog[open] [data-popups-close]');
  });

  part('hover and chains', async (page, check, { openDialogs, waitOpen, allClosed, moments, fresh, closeOpen }) => {
    // --- 0.6: weekly schedule, hover, auto-close, chains, ?popup= -------------------------------
    await fresh('v06');
    await page.click('.w-yes');
    check('week: a popup for today opens from its link', await waitOpen('Week yes'));
    await closeOpen();
    await page.click('.w-no');
    await page.waitForTimeout(500);
    check('week: a popup for other days stays closed', (await openDialogs()).length === 0);
    await page.click('.h-no');
    await page.waitForTimeout(500);
    check('week: a popup outside its hours stays closed', (await openDialogs()).length === 0);
    await page.hover('.hover-me');
    check('hover: opens when the pointer rests on the element', await waitOpen('Hover popup'));
    await closeOpen();
    await page.mouse.move(5, 5);
    await page.hover('.hover-me');
    await page.waitForTimeout(800);
    check('hover: once per session, not again', (await openDialogs()).length === 0);
    await page.mouse.move(5, 5);
    // This popup is open for two seconds only, and a look from here can come after them: the page's own record says that it
    // opened, and when it closed.
    const recorded = (what) => page.waitForFunction((what) => window.e2e[what]['Auto close'] !== undefined, what, { timeout: LONG }).then(() => true, () => false);
    await page.click('.auto');
    check('auto-close: opens', await recorded('opened'));
    await page.mouse.move(5, 5);
    await recorded('closed');
    const auto = await moments('Auto close');
    check('auto-close: closes by itself after 2 s', auto.closed !== null && auto.reason === 'auto' && auto.closed - auto.opened >= 2000 - EARLY && (await openDialogs()).length === 0,
      auto.closed === null ? 'it never closed' : `closed ${auto.closed - auto.opened} ms after it opened, reason "${auto.reason}"`);
    // The countdown starts when the popup opens, so the pointer has 2 s to get over it. With five sites side by side the
    // browser can take longer, or lose the move. The page measures both moments: a try in which the pointer was late or
    // never seen says nothing about the plugin and is repeated; a popup that closes under a pointer that was in time fails.
    await page.evaluate(() => {
      window.e2eAuto = null;
      document.addEventListener('popups:open', () => { window.e2eAuto = { opened: performance.now(), over: 0 }; });
      document.addEventListener('pointermove', (event) => {
        const r = document.querySelector('dialog[open]')?.getBoundingClientRect();
        const over = r && event.clientX >= r.left && event.clientX <= r.right && event.clientY >= r.top && event.clientY <= r.bottom;
        if (over && window.e2eAuto && !window.e2eAuto.over) window.e2eAuto.over = performance.now();
      }, { capture: true, passive: true });
    });
    let paused = null;
    for (let attempt = 0; attempt < 3 && paused === null; attempt++) {
      await page.evaluate(() => { window.e2eAuto = null; });
      await page.click('.auto');
      await page.waitForFunction(() => window.e2eAuto !== null, null, { timeout: LONG }).catch(() => {});
      const box = await page.evaluate(() => { const r = document.querySelector('dialog[open]')?.getBoundingClientRect(); return r ? { x: r.x + r.width / 2, y: r.y + r.height / 2 } : null; });
      if (!box) continue; // closed again before this script got here
      await page.mouse.move(box.x, box.y);
      // Past the two seconds by the page's clock, or closed: a popup still open before them would prove nothing.
      await page.waitForFunction(() => performance.now() - window.e2eAuto.opened >= 2600 || !document.querySelector('dialog[open]'), null, { timeout: LONG }).catch(() => {});
      const open = (await openDialogs()).includes('Auto close');
      const { opened, over } = await page.evaluate(() => window.e2eAuto);
      if (open || (over > 0 && over - opened < 1500)) paused = open;
      else {
        await page.mouse.move(5, 5);
        await allClosed();
      }
    }
    check('auto-close: paused while the pointer is over it', paused === true, paused === null ? 'the pointer was late or not seen, three times' : paused ? '' : 'it closed under the pointer');
    await page.mouse.move(5, 5);
    await allClosed();
    check('auto-close: resumes when the pointer leaves', (await openDialogs()).length === 0);
    await page.click('.chain');
    await waitOpen('Chain A');
    await closeOpen();
    check('chain: closing A opens B', await waitOpen('Chain B'));
    await closeOpen();
    await page.click('.conv');
    await waitOpen('Conv A');
    await closeOpen();
    await page.waitForTimeout(500);
    check('chain on conversion: closing without converting opens nothing', (await openDialogs()).length === 0);
    await page.click('.conv');
    await waitOpen('Conv A');
    await page.click('dialog[open] .conv-yes');
    await closeOpen();
    check('chain on conversion: after converting, B opens', await waitOpen('Conv B'));
    await closeOpen();
    const v06 = url('v06');
    await page.goto(v06 + (v06.includes('?') ? '&' : '?') + 'popup=week-yes');
    check('?popup=key opens the popup on arrival', await waitOpen('Week yes'));
    await closeOpen();
  });

  part('api and consent manager', async (page, check, { openDialogs, waitOpen, allClosed, ready, after, fresh, closeOpen, api }) => {
    // --- 0.7: JS API, server-side hook, site consent manager -------------------------------------
    await fresh('v07');
    await ready();
    const keys07 = await api(() => window.BuilderPopups.keys());
    check('api: keys() lists the popups on the page', ['popups-api-a', 'popups-api-b', 'popups-api-bar'].every((k) => keys07.includes(k)), keys07.join(' '));
    check('api: a function queued before the script ran gets the API', JSON.stringify(await api(() => window.popupsE2eQueued)) === JSON.stringify(keys07));
    check('api: popups:ready carries the keys', JSON.stringify(await api(() => window.popupsE2eReady)) === JSON.stringify(keys07));
    check('hook: a popup hidden by the site hook is not rendered', !keys07.includes('popups-gated')
      && (await api(() => !document.documentElement.innerHTML.includes('E2E-GATED'))));
    check('api: open() of a hidden popup returns false', (await api(() => window.BuilderPopups.open('gated'))) === false);
    check('api: open("api-a") opens it and returns true', (await api(() => window.BuilderPopups.open('api-a'))) === true && (await waitOpen('API A')));
    check('api: isOpen accepts #key and popups-key', await api(() => window.BuilderPopups.isOpen('#api-a') && window.BuilderPopups.isOpen('popups-api-a') && !window.BuilderPopups.isOpen('api-b')));
    const openedVia = await api(() => new Promise((resolve) => {
      document.addEventListener('popups:open', (e) => resolve(e.detail.trigger ?? ''), { once: true });
      window.BuilderPopups.open('api-bar');
    }));
    check('api: open events report trigger "api"', openedVia === 'api', openedVia);
    check('api: close(key) closes only that one', (await api(() => window.BuilderPopups.close('api-a'))) === true
      && (await api(() => !window.BuilderPopups.isOpen('api-a') && window.BuilderPopups.isOpen('api-bar'))));
    await api(() => window.BuilderPopups.open('api-a'));
    await waitOpen('API A');
    check('api: close() closes every open popup', (await api(() => window.BuilderPopups.close())) === true && (await openDialogs()).length === 0);
    check('api: close() with nothing open returns false', (await api(() => window.BuilderPopups.close())) === false);
    check('api: open() outside the weekly schedule returns false', (await api(() => window.BuilderPopups.open('api-off'))) === false && (await openDialogs()).length === 0);
    check('api: unknown key returns false', (await api(() => window.BuilderPopups.open('nope') || window.BuilderPopups.isOpen(42))) === false);
    check('api: the API object cannot be replaced piecemeal', await api(() => Object.isFrozen(window.BuilderPopups)));

    // 0.9: why it closed, veto before opening.
    const closeDetail = (action) => page.evaluate((a) => new Promise((resolve) => {
      document.addEventListener('popups:close', (e) => resolve(e.detail), { once: true });
      setTimeout(() => resolve({ timeout: true }), 15000);
      if (a === 'api') window.BuilderPopups.close('api-a');
      if (a === 'button') document.querySelector('dialog[open] [data-popups-close]')?.click();
    }), action);
    await api(() => window.BuilderPopups.open('api-a'));
    await waitOpen('API A');
    const byApi = await closeDetail('api');
    check('close reason: api, with the trigger that opened it', byApi.reason === 'api' && byApi.trigger === 'api' && byApi.converted === false, JSON.stringify(byApi));
    await api(() => window.BuilderPopups.open('api-a'));
    await waitOpen('API A');
    const byButton = await closeDetail('button');
    check('close reason: button', byButton.reason === 'button', JSON.stringify(byButton));
    const reasonOf = async (act) => {
      await api(() => { window.popupsE2eReason = null; document.addEventListener('popups:close', (e) => { window.popupsE2eReason = e.detail.reason; }, { once: true }); });
      await api(() => window.BuilderPopups.open('api-a'));
      await waitOpen('API A');
      await act();
      await page.waitForFunction(() => window.popupsE2eReason !== null, null, { timeout: LONG }).catch(() => {});
      return api(() => window.popupsE2eReason);
    };
    check('close reason: escape', (await reasonOf(() => page.keyboard.press('Escape'))) === 'escape');
    check('close reason: backdrop', (await reasonOf(() => page.mouse.click(5, 5))) === 'backdrop');
    const vetoed = await api(() => {
      let seen = null;
      document.addEventListener('popups:beforeopen', (e) => { seen = e.detail; e.preventDefault(); }, { once: true });
      const returned = window.BuilderPopups.open('api-a');
      return { returned, seen, open: window.BuilderPopups.isOpen('api-a') };
    });
    check('beforeopen: preventDefault stops the opening', vetoed.returned === true && vetoed.open === false
      && vetoed.seen?.key === 'popups-api-a' && vetoed.seen?.trigger === 'api', JSON.stringify(vetoed));
    check('beforeopen: the next opening is not vetoed', (await api(() => window.BuilderPopups.open('api-a'))) === true && (await waitOpen('API A')));
    await api(() => window.BuilderPopups.close());
    // 0.9.1: closed and reopened in the same tick (the browser's close event comes later).
    await page.evaluate(() => {
      const log = window.popupsE2eLog = [];
      const note = window.popupsE2eNote = (e) => log.push(`${e.type.slice(7)} ${e.detail.key.slice(7)}`);
      for (const name of ['popups:open', 'popups:close']) document.addEventListener(name, note);
      window.BuilderPopups.open('api-a');
      window.BuilderPopups.close('api-a');
      window.BuilderPopups.open('api-a');
      window.BuilderPopups.open('api-b'); // must wait its turn
    });
    // One of them opens once the browser has told that "close"; then a pause in which a second one would show.
    const anyOpen = () => page.waitForFunction(() => document.querySelector('dialog[open]'), null, { timeout: LONG }).catch(() => {});
    await anyOpen();
    const reopened = await page.evaluate(async () => {
      await new Promise((resolve) => setTimeout(resolve, 400));
      for (const name of ['popups:open', 'popups:close']) document.removeEventListener(name, window.popupsE2eNote);
      return window.popupsE2eLog.join(', ');
    });
    const afterReopen = await openDialogs();
    check('api: close() and open() in the same tick keep one modal at a time', afterReopen.length === 1, `${reopened} → ${afterReopen.join(', ')}`);
    await api(() => window.BuilderPopups.close());
    await anyOpen(); // the other one, its turn
    await api(() => window.BuilderPopups.close());
    await allClosed();
    // 0.9.1: a listener that opens another modal without a veto: one at a time, then the first one.
    await api(() => {
      window.popupsE2eAnnounced = 0;
      window.popupsE2eFirst = (e) => {
        if (e.detail.key !== 'popups-api-a') return;
        window.popupsE2eAnnounced++;
        window.BuilderPopups.open('api-b');
      };
      document.addEventListener('popups:beforeopen', window.popupsE2eFirst);
      window.BuilderPopups.open('api-a');
    });
    await waitOpen('API B');
    const firstOnly = await openDialogs();
    check('beforeopen: a listener opening another modal never stacks two', firstOnly.length === 1 && firstOnly[0] === 'API B', firstOnly.join(', '));
    await api(() => window.BuilderPopups.close('api-b'));
    await waitOpen('API A');
    const thenFirst = await openDialogs();
    const announced = await api(() => window.popupsE2eAnnounced);
    check('beforeopen: the first popup opens when the other closes, announced once', thenFirst.length === 1 && thenFirst[0] === 'API A' && announced === 1, `${thenFirst.join(', ')}; announced ${announced}`);
    await api(() => { document.removeEventListener('popups:beforeopen', window.popupsE2eFirst); window.BuilderPopups.close(); });
    check('api: isCapped is false for click popups and unknown keys', await api(() =>
      window.BuilderPopups.isCapped('api-a') === false && window.BuilderPopups.isCapped('nope') === false));
    check('api: resetCap rejects an empty key', await api(() => window.BuilderPopups.resetCap('') === false && window.BuilderPopups.resetCap(null) === false));

    // A strict Content-Security-Policy (no inline scripts, no eval): the runtime still works and
    // causes no violation of its own. YOOtheme's inline scripts may be blocked; that is not ours.
    const v07 = url('v07');
    const cspRoute = (u) => u.href === v07;
    await page.route(cspRoute, async (route) => {
      const response = await route.fetch();
      await route.fulfill({ response, headers: { ...response.headers(), 'content-security-policy': "script-src 'self'; object-src 'none'; base-uri 'none'" } });
    });
    await page.addInitScript(() => {
      window.popupsE2eCsp = [];
      document.addEventListener('securitypolicyviolation', (e) => window.popupsE2eCsp.push(`${e.violatedDirective} ${e.blockedURI} ${e.sourceFile}`));
    });
    await page.goto(v07);
    await ready();
    check('csp: under script-src \'self\' the API opens a popup', (await api(() => window.BuilderPopups?.open?.('api-a') === true)) && (await waitOpen('API A')));
    // Inline scripts of the page (the fixtures' own, YOOtheme's) are reported with the page URL; the
    // plugin's runtime is popups.js and its configs are JSON blocks, which CSP never reports.
    const ownViolations = await api(() => window.popupsE2eCsp.filter((v) => /popups\.(js|css)/.test(v)));
    const allViolations = await api(() => window.popupsE2eCsp.length);
    check('csp: no violation caused by the plugin', ownViolations.length === 0, `${ownViolations.join(' | ')} (page total ${allViolations})`);
    await page.unroute(cspRoute);
    await closeOpen();

    await fresh('consent');
    check('consent (site manager): an automatic modal waits while its banner shows', (await after(1500)) && (await openDialogs()).length === 0);
    await api(() => { window.popupsE2eBanner = false; document.dispatchEvent(new Event('popups:consent-change')); });
    check('consent (site manager): opens once the banner is gone', await waitOpen('Consent wait'));
    await closeOpen();
    await page.waitForFunction(() => sessionStorage.getItem('popups-consent-wait') !== null, null, { timeout: LONG }).catch(() => {}); // remembered in the dialog's close event, a later task
    check('consent (site manager): no functional consent → remembered for the session only', await api(() =>
      sessionStorage.getItem('popups-consent-wait') === '1' && localStorage.getItem('popups-consent-wait') === null));
    check('api: isCapped is true once an automatic popup was shown', await api(() => window.BuilderPopups.isCapped('consent-wait') === true));
    check('api: resetCap clears it', await api(() => window.BuilderPopups.resetCap('#consent-wait') === true
      && window.BuilderPopups.isCapped('consent-wait') === false && sessionStorage.getItem('popups-consent-wait') === null));
  });

  part('external links', async (page, check, { openDialogs, waitOpen, allClosed, ready, fresh }) => {
    // --- external link warning ---------------------------------------------------------------------
    // Leaving the sandbox is answered by Playwright itself: nothing goes to the internet.
    await page.context().route(/^https?:\/\/([^/]*\.)?(example\.org|example\.net|partner\.test)\//, (route) =>
      route.fulfill({ status: 200, contentType: 'text/html', body: '<title>away</title><p>away</p>' }));
    const external = url('external');
    await fresh('external');
    await ready();
    await page.click('.x-out');
    check('external: a link to another site asks first', await waitOpen('Leaving'));
    check('external: … and the page stays', page.url() === external, page.url());
    check('external: the destination is shown', await page.evaluate(() =>
      document.querySelector('dialog[open] [data-popups-destination]')?.textContent === 'example.org'));
    check('external: default buttons with the host', await page.evaluate(() => {
      const d = document.querySelector('dialog[open]');
      return d.querySelector('[data-popups-continue]')?.textContent === 'Continue to example.org'
        && d.querySelector('.popups-dialog__actions [data-popups-close]')?.textContent === 'Stay on this site';
    }));
    await page.click('dialog[open] .popups-dialog__actions [data-popups-close]');
    await allClosed();
    check('external: "Stay" closes and keeps the visitor here', (await openDialogs()).length === 0 && page.url() === external);
    await page.click('.x-out');
    await waitOpen('Leaving');
    await Promise.all([page.waitForURL('https://example.org/leave', { timeout: LONG }).catch(() => {}), page.click('dialog[open] [data-popups-continue]')]);
    check('external: "Continue" follows the link', page.url() === 'https://example.org/leave', page.url());
    await page.goto(external);
    await ready();
    await page.click('.x-blank');
    await waitOpen('Leaving');
    const [tab] = await Promise.all([
      page.context().waitForEvent('page', { timeout: LONG }).catch(() => null),
      page.click('dialog[open] [data-popups-continue]'),
    ]);
    await tab?.waitForURL('https://example.net/new**', { timeout: LONG }).catch(() => {});
    check('external: a target=_blank link continues in a new tab', tab !== null && tab.url().startsWith('https://example.net/new'), tab?.url() ?? 'no tab');
    check('external: … the site stays open in this one', page.url() === external);
    check('external: … opened without access to this page (noopener)', tab ? await tab.evaluate(() => window.opener === null) : false);
    await tab?.close();
    const partnerNav = page.waitForURL(/partner\.test/, { timeout: LONG }).then(() => true, () => false);
    await page.click('.x-partner');
    check('external: a site in "never ask" is followed at once', await partnerNav);
    await page.goto(external);
    await ready();
    await page.evaluate(() => document.querySelector('.x-mail').addEventListener('click', (e) => e.preventDefault()));
    await page.click('.x-mail');
    check('external: mailto links never ask', (await openDialogs()).length === 0);
    const [ctrlTab] = await Promise.all([
      page.context().waitForEvent('page', { timeout: 3000 }).catch(() => null),
      page.click('.x-out', { modifiers: ['ControlOrMeta'] }),
    ]);
    check('external: Ctrl/Cmd+click is left to the browser', (await openDialogs()).length === 0 && page.url() === external);
    await ctrlTab?.close();
    await page.context().unroute(/^https?:\/\/([^/]*\.)?(example\.org|example\.net|partner\.test)\//);
  });

  part('bar, queue and content rules', async (page, check, { openDialogs, waitOpen, allClosed, after, fresh }) => {
    // --- bar: non-modal, page stays usable -----------------------------------------------------
    await fresh('bar');
    check('bar: opens on load', await waitOpen('Cookie-free notice'));
    check('bar: not modal', await page.evaluate(() => !document.querySelector('dialog[open]').matches(':modal')));
    check('bar: does not steal focus', await page.evaluate(() => !document.querySelector('dialog[open]').contains(document.activeElement)));
    await page.click('.page-button');
    check('bar: page behind stays clickable', await page.evaluate(() => document.activeElement?.classList.contains('page-button')));
    check('bar: still open after page click', (await openDialogs()).length === 1);

    // --- convert: stops an "always" popup for good ---------------------------------------------
    await fresh('convert');
    check('convert: opens on load', await waitOpen('Convert offer'));
    await page.click('dialog[open] .convert');
    await allClosed();
    check('convert: convert button closes', (await openDialogs()).length === 0);
    await page.reload();
    check('convert: not shown again after conversion', (await after(1500)) && (await openDialogs()).length === 0);

    // --- queue + nesting ---------------------------------------------------------------------------
    await fresh('queue');
    check('queue: first opens', await waitOpen('First'));
    check('queue: only one modal at a time', (await openDialogs()).length === 1);
    check('queue: nested popup never rendered', await page.evaluate(() => !document.documentElement.innerHTML.includes('E2E-NESTED')));
    await page.keyboard.press('Escape');
    check('queue: second opens after first closes', await waitOpen('Second'));

    // --- priority + skip if another opened ---------------------------------------------------------
    await fresh('priority');
    check('priority: highest priority opens first', await waitOpen('High'));
    await page.keyboard.press('Escape');
    check('priority: lower priority opens next', await waitOpen('Low'));
    await page.keyboard.press('Escape');
    await page.waitForTimeout(500);
    check('priority: "skip if another opened" never opens', (await openDialogs()).length === 0
      && (await page.evaluate(() => ![...document.querySelectorAll('dialog')].some((d) => d.getAttribute('aria-label') === 'Skipped'))));

    // --- content rules (server): content type, categories/tags, language --------------------------
    await page.goto(url('content'));
    const rendered = await page.evaluate(() => [...document.querySelectorAll('template[data-popups]')].map((t) => t.dataset.popups));
    const has = (key) => rendered.includes(`popups-${key}`);
    check('content: own content type in the show list renders', has('ct-type-yes'), rendered.join(' '));
    check('content: other content type only → not rendered', !has('ct-type-no'));
    check('content: own content type hidden → not rendered', !has('ct-type-hide'));
    check('content: own category in the show list renders', has('ct-term-yes'));
    check('content: own category hidden → not rendered', !has('ct-term-hide'));
    check('content: picked category (taxonomy:slug / category:<id>) renders', has('ct-pick-cat'));
    check('content: a tag with the same slug / id is a different term → not rendered', !has('ct-pick-tag'));
    check('content: site language (en) renders', has('ct-lang-yes'));
    check('content: other languages only → not rendered', !has('ct-lang-no'));

    // --- none: zero cost ---------------------------------------------------------------------------
    await page.goto(url('none'));
    const assets = await page.evaluate(() => performance.getEntriesByType('resource').map((e) => e.name).filter((n) => /\/popups\.(js|css)/.test(n)));
    check('none: no popup assets on pages without popups', assets.length === 0, assets.join(', '));

    // --- assets are versioned by content hash, not by the YOOtheme version -----------------------
    await page.goto(url('delay'));
    const src = await page.evaluate(() => document.querySelector('script[src*="/popups.js"]')?.src ?? '');
    if (isStatic) {
      check('assets: static export serves the runtime without a query string (exporter R6)', /\/popups\.js$/.test(src), src);
    } else {
      // WordPress: ?ver=<hash>; Joomla's WebAssetManager: ?<hash>.
      check('assets: cache-busting version is a content hash', /\?(ver=)?[0-9a-f]{8}\b/.test(src), src);
    }
  });

  part('triggers', async (page, check, { openDialogs, waitOpen, after, moments, fresh }) => {
    // --- M3: exit intent, visible, idle, page event, slide-in, fullscreen -------------------------
    // The plugin ignores the pointer leaving through the top for two seconds after it armed the trigger. Sent from here, that
    // event came after the two seconds on a busy machine and opened the popup, rightly. So the page itself leaves, a tenth of
    // a second after the plugin was ready, and notes when. A page view whose own event came late is void and loaded again.
    // The same for the page "idle": its popup opens 2 s after the last activity. The page moves a pointer one second after the
    // plugin was ready, and notes the last move it saw before the popup opened, and when it opened.
    await page.addInitScript(() => {
      document.addEventListener('popups:ready', (event) => {
        if (event.detail.keys.includes('popups-exit-offer')) {
          setTimeout(() => {
            window.e2e.left = performance.now();
            document.dispatchEvent(new MouseEvent('mouseout', { clientY: -1, relatedTarget: null }));
          }, 100);
        }
        if (event.detail.keys.includes('popups-idle-offer')) {
          const seen = window.e2eIdle = { own: 0, moved: 0, opened: 0 };
          addEventListener('pointermove', () => { if (!seen.opened) seen.moved = performance.now(); }, { capture: true, passive: true });
          document.addEventListener('popups:open', () => { seen.opened ||= performance.now(); });
          setTimeout(() => {
            if (seen.opened) return;
            seen.own = performance.now();
            document.body.dispatchEvent(new PointerEvent('pointermove', { bubbles: true, clientX: 200, clientY: 200 }));
          }, 1000);
        }
      });
    });
    let left = null; // when the page sent that event, in milliseconds after the plugin was ready
    for (let attempt = 0; attempt < 3 && left === null; attempt++) {
      await fresh('exit');
      await after(2500); // the two seconds are over, by the page's clock
      const at = await page.evaluate(() => Math.round(window.e2e.left - window.e2e.ready));
      if (at < 2000 - EARLY) left = at;
    }
    const exit = await moments('Exit offer');
    check('exit: ignored in the first seconds on the page', left !== null && exit.opened === null,
      left === null ? 'the event of the page came late or never, three times' : `the page left through the top ${left} ms after the plugin was ready; the popup ${exit.opened === null ? 'stayed closed' : `opened at ${exit.opened} ms`}`);
    await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientX: 300, clientY: 400, relatedTarget: null })));
    await page.waitForTimeout(300);
    check('exit: leaving through a side does not count', (await openDialogs()).length === 0);
    await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientY: -1, relatedTarget: null })));
    check('exit: pointer leaving through the top opens', await waitOpen('Exit offer'));

    await fresh('visible');
    await page.waitForTimeout(800);
    check('visible: closed while the element is off screen', (await openDialogs()).length === 0);
    await page.evaluate(() => document.getElementById('offer-anchor').scrollIntoView());
    check('visible: opens when the element is visible', await waitOpen('Visible offer'));

    // The popup opens 2 s after the last activity. A pointer moved by this script a second after the page loaded came after
    // those 2 s on a busy machine, or the look after it did, and then an open popup said nothing about the plugin. The page
    // measures (above): its own move comes in time on any machine, and a popup that opens less than 2 s after the last move
    // the page saw fails at once. A page view whose own move came late all the same is void and loaded again.
    let idle = null; // milliseconds between the last move and the opening; -1: it never opened
    for (let attempt = 0; attempt < 3 && idle === null; attempt++) {
      await fresh('idle');
      await page.mouse.move(200 + attempt, 200); // the real pointer too: it counts when it gets there before the popup opens
      const opened = await waitOpen('Idle offer');
      const seen = await page.evaluate(() => ({ ...window.e2eIdle, ready: window.e2e.ready }));
      if (!opened) idle = -1;
      else if (seen.own > 0 && seen.own - seen.ready < 2000 - EARLY) idle = seen.opened - seen.moved;
    }
    check('idle: activity resets the timer', idle !== null && idle >= 2000 - EARLY,
      idle === null ? 'the move of the page came late, three times' : idle === -1 ? 'the popup never opened' : `opened ${Math.round(idle)} ms after the last move`);
    check('idle: opens after inactivity', idle !== null && idle !== -1);

    await fresh('event');
    await page.evaluate(() => document.querySelector('.other-form').dispatchEvent(new CustomEvent('wpcf7mailsent', { bubbles: true })));
    await page.waitForTimeout(300);
    check('event: events from non-matching elements are ignored', (await openDialogs()).length === 0);
    await page.evaluate(() => document.querySelector('.wpcf7-form').dispatchEvent(new CustomEvent('wpcf7mailsent', { bubbles: true })));
    check('event: Contact Form 7 "mail sent" event opens', await waitOpen('Thanks'));

    await fresh('bfforms');
    await page.evaluate(() => document.dispatchEvent(new CustomEvent('bfforms:sent', { bubbles: true, detail: { key: 'x' } })));
    await page.waitForTimeout(300);
    check('event: Form Bridge event outside a bridged form is ignored', (await openDialogs()).length === 0);
    // Same dispatch as bfforms.js emit(): bubbles from the <form>, detail.key only.
    await page.evaluate(() => {
      const form = document.querySelector('form[data-bfforms-key]');
      form.dispatchEvent(new CustomEvent('bfforms:sent', { bubbles: true, detail: { key: form.dataset.bfformsKey } }));
    });
    check('event: Form Bridge "bfforms:sent" opens', await waitOpen('Form thanks'));

    await fresh('scroll');
    await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.3));
    await page.waitForTimeout(500);
    check('scroll: closed before the scroll depth', (await openDialogs()).length === 0);
    await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.6));
    check('scroll: opens past 50 % of the page', await waitOpen('Scroll offer'));

    await fresh('layouts');
    check('slide-in: opens on load', await waitOpen('Slide offer'));
    const slide = await page.evaluate(async () => {
      const d = document.querySelector('dialog[open]');
      await Promise.all(d.getAnimations().map((a) => a.finished)); // measure the resting position
      const r = d.getBoundingClientRect();
      return { modal: d.matches(':modal'), rightGap: innerWidth - r.right, bottomGap: innerHeight - r.bottom, focusInside: d.contains(document.activeElement) };
    });
    check('slide-in: non-modal card in the bottom-right corner', !slide.modal && slide.rightGap > 0 && slide.rightGap < 60 && slide.bottomGap > 0 && slide.bottomGap < 60, JSON.stringify(slide));
    check('slide-in: does not steal focus', !slide.focusInside);
    await page.click('.open-full');
    check('fullscreen: opens on click', await waitOpen('Full offer'));
    const full = await page.evaluate(() => {
      const d = [...document.querySelectorAll('dialog[open]')].find((x) => x.getAttribute('aria-label') === 'Full offer');
      const r = d.getBoundingClientRect();
      return { modal: d.matches(':modal'), w: Math.round(r.width), h: Math.round(r.height), vw: document.documentElement.clientWidth, vh: innerHeight };
    });
    check('fullscreen: modal covering the viewport', full.modal && full.w >= full.vw - 1 && full.h >= full.vh - 1, JSON.stringify(full));
    await page.keyboard.press('Escape');
  });

  part('site-wide', async (page, check, { openDialogs, waitOpen, allClosed, after, fresh, templates }) => {
    // --- site-wide popups (M2): URL rules on the server, device and schedule in the browser ---------
    // A page the visitor is refused: a popup chosen for it must not be in the answer.
    if (!isStatic) {
      const slug = urls ? 'denied' : 'locked';
      const answer = await page.goto(url(slug));
      const text = await answer.text();
      const found = text.match(/E2E-(LOCKED|DENIED)-\w+/g) ?? [];
      check(`site: a ${slug} page holds no popup chosen for it`, answer.status() === (urls ? 403 : 200) && (urls || text.includes('post-password-form')) && !found.length, `HTTP ${answer.status()}, ${found.join(',') || 'absent'}`);
      if (!urls) {
        await page.fill('.post-password-form input[name="post_password"]', 'e2e');
        await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('.post-password-form [type="submit"]')]);
        await page.goto(url(slug));
        check('site: with the password, the page shows its popups', JSON.stringify((await templates()).filter((k) => k.startsWith('popups-locked'))) === JSON.stringify(['popups-locked-address', 'popups-locked-page']), (await templates()).join(','));
      }
    }

    // --- a modal hidden by CSS must not block the page ---------------------------------------------
    await fresh('unseen');
    await after(800);
    await allClosed(); // the plugin opens it, finds it hidden and closes it again
    const state = () => page.evaluate(() => ({ open: document.querySelectorAll('dialog[open]').length, overflow: getComputedStyle(document.documentElement).overflowY, cap: sessionStorage.getItem('popups-unseen') }));
    let seen = await state();
    check('unseen: a popup hidden by a class does not stay open', seen.open === 0 && seen.overflow !== 'hidden', JSON.stringify(seen));
    check('unseen: it is not counted as shown', seen.cap === null, String(seen.cap));
    await page.click('.page-button', { timeout: LONG }).catch(() => {});
    check('unseen: the page behind takes clicks', await page.evaluate(() => document.querySelector('.page-button').textContent === 'pressed'));
    const viewport = page.viewportSize();
    await page.setViewportSize({ width: 800, height: 700 });
    await page.evaluate(() => BuilderPopups.open('resized'));
    check('unseen: a popup hidden from 960px on opens below it', await waitOpen('Resized'));
    await page.setViewportSize({ width: 1200, height: 700 });
    await allClosed();
    seen = await state();
    check('unseen: it closes when the window grows past that', seen.open === 0 && seen.overflow !== 'hidden', JSON.stringify(seen));
    if (viewport) await page.setViewportSize(viewport);

    // A popup picked for a private or scheduled page: its address answers 404, without the popup's text.
    for (const slug of urls || isStatic ? [] : ['private', 'scheduled']) {
      const answer = await page.goto(url(slug));
      const leak = (await answer.text()).includes('E2E-NOT-PUBLIC');
      check(`site: the 404 of a ${slug} page holds no popup picked for it`, answer.status() === 404 && !leak, `HTTP ${answer.status()}, text ${leak ? 'found' : 'absent'}`);
    }
    await fresh('site-a');
    check('site: popups from the Site-wide page render on matching URLs', JSON.stringify(await templates()) === JSON.stringify(['popups-site-a', 'popups-site-hidden', 'popups-site-type']), (await templates()).join(','));
    check('site: content rules use the page being viewed (own type renders, other type does not)', (await templates()).includes('popups-site-type') && !(await templates()).includes('popups-site-type-no'));
    check('site: other elements of the Site-wide page are ignored', await page.evaluate(() => !document.body.textContent.includes('Ignored: not a popup')));
    check('site: popup opens on load', await waitOpen('Site promo'));
    await fresh('site-b');
    check('site: URL hide rule, end date in the past → not rendered', JSON.stringify(await templates()) === JSON.stringify(['popups-site-future', 'popups-site-mobile']), (await templates()).join(','));
    check('site: mobile-only and future popups stay closed on desktop', (await after(1500)) && (await openDialogs()).length === 0, (await openDialogs()).join(','));
    await page.setViewportSize({ width: 400, height: 800 });
    await page.reload();
    check('site: mobile-only popup opens on a mobile viewport', await waitOpen('Site mobile only'));
    check('site: future popup still closed', !(await openDialogs()).includes('Site future'));
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto(url('delay'));
    check('site: no site-wide popup on non-matching pages', (await templates()).every((k) => !k.startsWith('popups-site')), (await templates()).join(','));
  });

  part('country, analytics and audience', async (page, check, { openDialogs, waitOpen, fresh, templates }) => {
    // --- M5: country (Cloudflare trace mocked), analytics, audience ---------------------------------
    // The plugin gives the lookup of the country 1.5 s. An answer made by this script travels to the browser and back, and
    // came later than that on a busy machine: "unknown country", and a popup for the visitor's country stayed closed. So the
    // page answers the lookup itself, at once, with what the last answerWith() said, and counts the lookups of each page view.
    // Only the lookup that a visitor leaves behind goes to the network (`leave`, below).
    await page.addInitScript(() => {
      const lookups = window.e2eLookups = [];
      const network = window.fetch;
      window.fetch = function (input, init) {
        if (!String(input?.url ?? input).includes('/cdn-cgi/trace')) return network.apply(this, arguments);
        const answer = window.e2eTrace;
        if (!answer.leave || sessionStorage.getItem('e2e-left') !== null) {
          lookups.push(answer.status);
          return Promise.resolve(new Response(answer.body, { status: answer.status, headers: { 'content-type': 'text/plain' } }));
        }
        // The visitor goes on while this lookup is on its way: it is sent, no answer comes (this test holds it back), and
        // the page is left at once, for a file of the site that is there in no time (to about:blank WebKit tells the page
        // nothing). How the lookup ended for the page, if it was told, is kept for the next page.
        lookups.push('left');
        sessionStorage.setItem('e2e-left', 'never told');
        setTimeout(() => location.assign(document.querySelector('script[src*="/popups.js"]').src));
        return network.apply(this, arguments).then(
          (response) => { sessionStorage.setItem('e2e-left', 'an answer'); return response; },
          (error) => { sessionStorage.setItem('e2e-left', error.name); throw error; },
        );
      };
    });
    const answerWith = (answer) => page.addInitScript((a) => { window.e2eTrace = a; }, answer); // from the next page view on
    const lookups = () => page.evaluate(() => window.e2eLookups.length);
    const inBrazil = { status: 200, body: 'fl=1\nip=203.0.113.9\nloc=BR\n' };
    await answerWith(inBrazil);
    await fresh('geo');
    check('geo: show list opens for a listed country', await waitOpen('Geo BR'));
    check('geo: hide list lets other countries through', await waitOpen('Geo not US'));
    await page.waitForTimeout(300);
    check('geo: country outside the show list stays closed', !(await openDialogs()).includes('Geo PT'), (await openDialogs()).join(','));
    await page.reload();
    await waitOpen('Geo BR');
    check('geo: country remembered for the session (no second lookup)', (await lookups()) === 0, await lookups());

    await answerWith({ status: 404, body: 'Not Found' }); // site not behind Cloudflare
    await fresh('geo');
    await waitOpen('Geo not US');
    await page.waitForTimeout(500);
    check('geo: unknown country → show-list popups stay closed', !(await openDialogs()).includes('Geo BR'), (await openDialogs()).join(','));
    check('geo: unknown country → hide-list popups still open', (await openDialogs()).includes('Geo not US'));

    // A visitor who goes on to the next page while the lookup is on its way. Firefox and Safari end that lookup with an error,
    // and "unknown country" kept for the visit would open a popup where it is hidden: the next page asks again. The page
    // leaves by itself as soon as it has asked, so the plugin's own limit of 1.5 s, whose "unknown" may be kept, cannot come
    // first; a page that says it did (AbortError) is void and the visit starts again.
    const held = [];
    const hold = (route) => { held.push(route); };
    await page.route('**/cdn-cgi/trace', hold);
    await answerWith({ ...inBrazil, leave: true });
    let left = null; // how the lookup ended for the page that was left
    for (let attempt = 0; attempt < 3 && left === null; attempt++) {
      await page.evaluate(() => sessionStorage.clear());
      page.goto(url('geo')).catch(() => {}); // not awaited: the page leaves while it loads, and this navigation is given up
      await page.waitForURL(/\/popups\.js/, { timeout: LONG }).catch(() => {});
      await page.goto(url('geo'));
      const ended = await page.evaluate(() => sessionStorage.getItem('e2e-left'));
      if (ended === 'never told' || ended === 'TypeError') left = ended;
    }
    // The next page has asked and shows the popup, or it found "unknown" kept and will never ask.
    await page.waitForFunction(() => sessionStorage.getItem('popups:country') === '-' || [...document.querySelectorAll('dialog[open]')].some((d) => d.getAttribute('aria-label') === 'Geo BR'), null, { timeout: LONG }).catch(() => {});
    check('geo: a lookup the visitor left behind is not kept as "unknown", the next page asks again', left !== null && (await openDialogs()).includes('Geo BR') && (await lookups()) === 1,
      left === null ? 'the page did not leave before the 1.5 s the plugin gives a lookup, three times' : `for the page that was left the lookup ended as: ${left}; the next page: ${await lookups()} lookups, kept ${await page.evaluate(() => sessionStorage.getItem('popups:country'))}`);
    await page.unroute('**/cdn-cgi/trace', hold);
    for (const route of held) route.abort().catch(() => {});

    // An edge worker can inject the country into the HTML: it wins, no lookup.
    const geoPage = (u) => u.pathname.includes('popups-e2e-geo');
    const withMeta = async (route) => {
      const response = await route.fetch();
      const body = (await response.text()).replace(/<head[^>]*>/, (m) => `${m}<meta name="popups-country" content="PT">`);
      return route.fulfill({ response, body });
    };
    await answerWith(inBrazil);
    await page.route(geoPage, withMeta);
    await fresh('geo');
    await page.reload();
    check('geo: <meta name="popups-country"> from the edge is used', await waitOpen('Geo PT'));
    check('geo: no trace lookup when the meta tag is present', (await lookups()) === 0, await lookups());
    await page.unroute(geoPage, withMeta);

    await page.addInitScript(() => { window.dataLayer = window.dataLayer || []; });
    const reported = () => page.evaluate(() => (window.dataLayer || [])
      .filter((e) => e && String(e.event).startsWith('popups_'))
      .map((e) => `${e.event}:${e.popup_key}:${e.popup_trigger}`));
    await fresh('analytics');
    await waitOpen('Tracked');
    check('analytics: open reported to the dataLayer', (await reported()).includes('popups_open:popups-tracked:load'), (await reported()).join(','));
    check('analytics: popups without the option report nothing', (await reported()).every((e) => !e.includes('untracked')), (await reported()).join(','));
    await page.click('dialog[open] .convert');
    await page.waitForFunction(() => (window.dataLayer || []).some((e) => e?.event === 'popups_close'), null, { timeout: LONG }).catch(() => {});
    const after = await reported();
    check('analytics: convert and close reported with the opening trigger', after.includes('popups_convert:popups-tracked:load') && after.includes('popups_close:popups-tracked:load'), after.join(','));

    await fresh('audience');
    check('audience: visitor gets the guests-only popup, not the members-only one', JSON.stringify(await templates()) === JSON.stringify(['popups-guests']), (await templates()).join(','));

    // Joomla only: menu item rules (the fixtures add a menu item for the "menu" article).
    if (urls?.['menu-item']) {
      await page.goto(base + urls['menu-item']);
      check('menu: on the menu item, the menu-only popup renders and the menu-hidden one does not', JSON.stringify(await templates()) === JSON.stringify(['popups-menu-only']), (await templates()).join(','));
      await page.goto(url('menu-other'));
      check('menu: the same popups on a page outside that menu item → the opposite', JSON.stringify(await templates()) === JSON.stringify(['popups-menu-hidden']), (await templates()).join(','));
    }

    // Joomla only (a static export has no admin): a guest on the admin page gets Joomla's "not
    // authorised", not a PHP error.
    if (urls && !isStatic) {
      const res = await page.goto(`${base}/administrator/index.php?option=com_ajax&group=system&plugin=popups&format=html`);
      const text = await page.evaluate(() => document.body.innerText);
      check('admin page: a guest is refused with Joomla\'s "not authorised"', res.status() >= 400 && text.includes("You don't have permission") && !text.includes('Closure'), `${res.status()} ${text.slice(0, 120)}`);
    }
  });

  part('links and safe mode', async (page, check, { openDialogs, waitOpen, ready, fresh }) => {
    // --- 0.3: links to #key, Google-safe mode, A/B tests, traffic source ---------------------------
    await fresh('links');
    await ready();
    await page.getByText('Open via button').click();
    check('links: a YOOtheme Button element linking to #key opens the popup', await waitOpen('Linked popup'));
    await page.keyboard.press('Escape');
    await page.locator('a.el-link[href="#popups-link-a"]').first().click();
    check('links: an Image element link opens it', await waitOpen('Linked popup'));
    await page.keyboard.press('Escape');
    const panelLink = page.locator('a[href="#popups-link-a"]', { hasText: 'Open via panel' }).first();
    check('links: the Panel link carries uk-scroll (as YOOtheme renders it)', await panelLink.evaluate((a) => a.hasAttribute('uk-scroll')));
    await panelLink.click();
    check('links: a Panel element link (whole card) opens it', await waitOpen('Linked popup'));
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.keyboard.press('Escape');
    await page.locator('.scroll-link').scrollIntoViewIfNeeded();
    const scrolledTo = await page.evaluate(() => window.scrollY);
    await page.click('.scroll-link');
    check('links: a uk-scroll link (YOOtheme menu style) opens it', await waitOpen('Linked popup'));
    check('links: … without UIkit scrolling the page to the top', scrolledTo > 0 && Math.abs((await page.evaluate(() => window.scrollY)) - scrolledTo) < 5, `${scrolledTo} → ${await page.evaluate(() => window.scrollY)}`);
    await page.keyboard.press('Escape');
    await page.evaluate(() => { document.querySelector('.self-link').href = `${location.origin}${location.pathname}${location.search}#popups-link-a`; });
    await page.click('.self-link');
    check('links: the full URL of this page with #key opens it', await waitOpen('Linked popup'));
    check('links: … and the URL keeps no hash', !page.url().includes('#'), page.url());
    await page.keyboard.press('Escape');
    await page.click('.plain-anchor');
    await page.waitForTimeout(300);
    check('links: other #anchors are left alone', (await openDialogs()).length === 0 && page.url().endsWith('#popups-e2e-nothing'), page.url());
    await page.goto(url('none'));
    await page.goto(`${url('links')}#popups-link-a`);
    check('links: page#key opens the popup on arrival', await waitOpen('Linked popup'));

    await fresh('safe');
    check('safe: desktop keeps the modal', await waitOpen('Safe offer') && await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal')));
    await page.keyboard.press('Escape');
    await page.setViewportSize({ width: 390, height: 800 });
    await page.reload();
    check('safe: opens on a phone', await waitOpen('Safe offer'));
    await page.evaluate(() => Promise.all(document.querySelector('dialog[open]').getAnimations().map((a) => a.finished))); // measure the resting position
    const safeBox = await page.evaluate(() => {
      const d = document.querySelector('dialog[open]');
      const r = d.getBoundingClientRect();
      return { modal: d.matches(':modal'), safe: d.classList.contains('popups-dialog--safe'), bottom: Math.round(innerHeight - r.bottom), share: r.height / innerHeight };
    });
    check('safe: … as a non-modal bar at the bottom, at most 35% of the screen', !safeBox.modal && safeBox.safe && safeBox.bottom === 0 && safeBox.share <= 0.36, JSON.stringify(safeBox));
    await page.click('dialog[open] [data-popups-close]');
    await page.click('.data-open');
    check('safe: opened by the visitor it stays a modal', await waitOpen('Safe offer')
      && await page.evaluate(() => document.querySelector('dialog[open]').matches(':modal') && !document.querySelector('dialog[open]').classList.contains('popups-dialog--safe')));
    await page.keyboard.press('Escape');
    await page.setViewportSize({ width: 1280, height: 800 });
  });

  part('tests and traffic source', async (page, check, { openDialogs, after }) => {
    await page.addInitScript(() => { window.dataLayer = window.dataLayer || []; });
    // These popups open when the page loads. Which ones did is looked at 1.2 s after the plugin was ready, by the page's clock:
    // a look after a pause of this script found none yet on a busy machine, or could come before a second one showed.
    const variant = async (r) => {
      await page.goto(url('ab'));
      await page.evaluate((v) => { localStorage.clear(); sessionStorage.clear(); if (v != null) localStorage.setItem('popups:ab:e2e-ab', String(v)); }, r);
      await page.reload();
      await after(1200);
      return openDialogs();
    };
    const firstPick = await variant(null);
    check('ab: exactly one variation opens', firstPick.length === 1, firstPick.join(','));
    await page.reload();
    await after(1200);
    check('ab: the visitor keeps the same variation', JSON.stringify(await openDialogs()) === JSON.stringify(firstPick), (await openDialogs()).join(','));
    check('ab: the open event carries the test name', await page.evaluate(() => (window.dataLayer || []).some((e) => e?.event === 'popups_open' && e.popup_test === 'e2e-ab')));
    check('ab: weight 3:1, number 0.7 → variation A', JSON.stringify(await variant(0.7)) === JSON.stringify(['Variant A']));
    check('ab: number 0.8 → variation B', JSON.stringify(await variant(0.8)) === JSON.stringify(['Variant B']));

    const sourceAt = async (query, referer) => {
      await page.goto(url('source') + query, referer ? { referer } : {});
      await after(1200);
      return (await openDialogs()).sort();
    };
    await page.goto(url('source'));
    await page.evaluate(() => sessionStorage.clear());
    check('source: direct visit → only the not-for-ads popup', JSON.stringify(await sourceAt('')) === JSON.stringify(['Not for ads']), (await openDialogs()).join(','));
    const sep = url('source').includes('?') ? '&' : '?';
    check('source: utm_source matching the rule → both', JSON.stringify(await sourceAt(`${sep}utm_source=E2E-News-Dec`)) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));
    check('source: remembered on the next page of the session', JSON.stringify(await sourceAt('')) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));
    check('source: a new campaign (cpc) replaces it and the hide rule wins', JSON.stringify(await sourceAt(`${sep}utm_source=google&utm_medium=cpc`)) === JSON.stringify([]), (await openDialogs()).join(','));
    check('source: referrer rule matches a subdomain', JSON.stringify(await sourceAt('', 'https://news.example.org/issue-1')) === JSON.stringify(['Newsletter readers', 'Not for ads']), (await openDialogs()).join(','));
  });

  part('consent banner', async (page, check, { openDialogs, waitOpen, after, fresh }) => {
    // --- consent banner: an automatic modal waits for the visitor's choice -----------------------
    // Fake banner with the same contract as YOOtheme's consent.js (consent.element +
    // "yootheme:consent.change"). Last scenario: the init script stays for the rest of the session.
    await page.addInitScript(() => {
      document.addEventListener('DOMContentLoaded', () => {
        const banner = document.createElement('div');
        banner.id = 'fake-consent-banner';
        banner.textContent = 'We use cookies';
        document.body.append(banner);
        window.yootheme = Object.assign(window.yootheme || {}, { consent: { hasConsent: () => true, element: banner } });
      });
    });
    await fresh('delay');
    check('consent: modal waits while the banner is visible', (await after(2500)) && (await openDialogs()).length === 0);
    await page.evaluate(() => {
      document.getElementById('fake-consent-banner').remove();
      document.dispatchEvent(new CustomEvent('yootheme:consent.change', { detail: {} }));
    });
    check('consent: modal opens after the banner is gone', await waitOpen('Newsletter offer'));
  });

  part('signed in', async (page, check, { templates }) => {
    // --- audience, logged in (last: the session stays logged in) ----------------------------------
    if (login) {
      const at = login.indexOf(':');
      const [user, password] = [login.slice(0, at), login.slice(at + 1)];
      if (!urls) {
        await page.goto(`${base}/wp-login.php`);
        // WordPress puts the focus into the name field 200 ms after it printed the form. In Firefox and WebKit a focus that moves
        // between the two steps of a fill sends the password into the name field: the password field stays empty, the browser
        // asks for it and sends nothing. So the form is filled after that moment, and it must hold what was typed.
        await page.waitForFunction(() => document.activeElement?.id === 'user_login', null, { timeout: LONG }).catch(() => {});
        let typed = false;
        for (let attempt = 0; attempt < 3 && !typed; attempt++) {
          await page.fill('#user_login', user);
          await page.fill('#user_pass', password);
          typed = await page.evaluate(([name, word]) => document.querySelector('#user_login').value === name && document.querySelector('#user_pass').value === word, [user, password]);
        }
        if (!typed) throw new Error('the login form does not hold what was typed');
        // waitForNavigation: the page is loaded already, so waitForLoadState('load') would not wait for the answer to the login.
        await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('#wp-submit')]);
      } else {
        await page.goto(`${base}/index.php?option=com_users&view=login`);
        await page.fill('input[name="username"]', user);
        await page.fill('input[name="password"]', password);
        await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.click('form.com-users-login__form button[type="submit"], form#com-users-login__form button[type="submit"]')]);
      }
      await page.goto(url('audience'));
      check('audience: logged-in admin gets members-only and admins-only popups, not guests-only or customers-only', JSON.stringify(await templates()) === JSON.stringify(['popups-admins', 'popups-members']), (await templates()).join(','));
      if (!urls && !isStatic) {
        const answer = await page.goto(url('private'));
        check('site: an administrator gets the popup on the private page itself', answer.status() === 200 && (await templates()).includes('popups-not-public'), `HTTP ${answer.status()}, ${(await templates()).join(',')}`);
      }
    }
  });

  return (await Promise.all(parts)).flat();
}
