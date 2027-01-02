# Changelog

All notable changes to this project are documented here. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **The last texts that were still in English now appear in Brazilian Portuguese, Spanish and German.** On WordPress: the
  plugin's description and its notices (YOOtheme Pro is not the active theme, an older copy is still active, the plugin could
  not start). On Joomla: the installer's messages. On both: "Every day" in the popup's days of the week, and on WordPress the
  state of the page under Appearance → Site-wide popups. French has the same, except the WordPress description and notices.
- **Other regions of a language use the texts the plugin has**: a site in European Portuguese, in the Spanish of Mexico or in
  the German of Austria was in English until now.

### Changed

- The label *Hours* in the popup's rules is now *Hours of the day*, so it can be translated: YOOtheme's own word has no
  Portuguese or Spanish.

### Fixed

- Portuguese, Spanish and German: some texts named a button or a tab differently from what the screen shows (the builder is
  "construtor" in Portuguese), used the wrong gender (Spanish) or addressed you formally in one place (Spanish and German).
- A damaged translation file of the site's own can no longer stop the customizer: it is left out.

## [0.11.1] - 2026-12-31

### Changed

- **WordPress 7.2 or newer is required** (it was 6.7): only the newest WordPress version is supported from now on. A site
  below it keeps the version it has and gets no more updates of this plugin, security fixes included, until WordPress is
  updated.
- **Joomla: the minimum is now the latest patch of each line that Joomla still maintains, today 5.4.12 on Joomla 5 and 6.2.2
  on Joomla 6.** Until now the installer looked at PHP only, and the update file offered each release to every Joomla 5 and 6.
  Now the installer refuses a site below the minimum of its own line and says which version the site runs and which one it
  needs. A site on Joomla 5.4 or 6.2 below those patches keeps the plugin it has and gets no more updates, security fixes
  included, until it updates Joomla.
- **Joomla:** the update is no longer offered to a site on Joomla 5.0 to 5.3 or on Joomla 6.0 or 6.1, lines Joomla no longer
  maintains; the update file names Joomla 5.4 and Joomla 6.2 or newer only. Such a site keeps the plugin it has, too.
- The code is now checked against WordPress's and Joomla's own code, on both Joomla lines, and for functions they have
  deprecated; it was checked against signatures written by hand. Where Joomla promises less than those signatures did, the
  code now checks what it gets. Nothing changes on your site.
- Development: the unit tests are now tested themselves. `composer mutate` puts some 1700 small faults into the core and the
  update notice, one at a time, and fails when the tests notice fewer than 81 % of them. Nothing changes on your site.
- Development: the browser tests now use the keyboard and axe-core on a page without the plugin and with it, with every
  popup closed and each one open, in Chrome, Firefox and WebKit. They run on five sites, two of them on the newest PHP,
  where they fail when PHP reports anything about the plugin. A deprecation or a notice fails the unit tests on every PHP,
  and the images of the test lab get their updates like every other dependency. Nothing changes on your site.

### Fixed

- **A popup hidden from certain pages could show there when the plugin could not find out which page is shown** (a database
  error at that moment, for example). Without the page's type, category, tags and language, no "hide on" rule matched. Such
  a page now counts like one the CMS refuses to the visitor: popups chosen for certain places stay out of it, popups shown
  everywhere are not affected. The failure is written to the PHP error log, as before.
- **Firefox and Safari: a visitor who went on to the next page while their country was being looked up counted as "country
  unknown" for the rest of the visit.** A popup hidden in certain countries could then show there, and a popup for certain
  countries stayed closed. The next page now asks again. The same holds for a lookup that fails for another reason (offline,
  blocked): it is tried again on the next page, where it was remembered as unknown. An answer that names no country, and a
  lookup slower than 1.5 seconds, still count as unknown for the visit, as before.

## [0.11.0] - 2026-12-30

**This version needs PHP 8.4 or newer.** On Joomla, look under *System → System Information*; on WordPress, under
*Tools → Site Health → Info → Server*. With PHP 8.3, ask your host to switch the site to 8.4 first. Until then your site
stays on 0.10.3, which keeps working but gets no more updates, security fixes included.

### Changed

- **WordPress 6.7 or newer is required** (it was 6.4).
- **PHP 8.4 or newer is required** (it was 8.3). Neither CMS installs this version on an older PHP.
- After a fault a popup is left out. This includes a fault in the site's own code behind `builder_popups_show` /
  `onBuilderPopupsShow`: when nobody can tell whether a popup may be shown, it is not.
- **Author:** Yoolab (https://yoolab.dev, hello@yoolab.dev) in the plugin headers and the licence. Nothing changes on your site.

### Added

- **Notice of new versions on WordPress.** The plugins screen shows new releases, with WordPress's own "update now" and
  automatic updates (off until you turn them on). The downloaded file must match the checksum of the release, or nothing
  is installed. Versions up to 0.10.3 do not look for updates on WordPress: install this one by hand, once. Joomla already
  shows new releases under *System → Update → Extensions*.
- Each release comes with a list of what is inside it (SBOM, CycloneDX format).

### Fixed

- **A fault in the plugin no longer takes the page down.** After an interrupted update, or when a popup breaks, the page is
  shown without the popup, and the text of popups for some visitors only stays out of the page, feeds and the REST API.
  Administrators of WordPress see a notice when the plugin could not start, and the PHP error log names the reason. Running
  out of memory or time cannot be caught this way.
- **Joomla: the "Site-wide popups" article is now listed under Content → Articles**, and in the trash after the plugin is
  removed, so it can be found and restored there. Until now it worked but was missing from the list. Installing this version
  adds the article of an existing site; it stays unpublished.
- **Joomla shows when an update fixes a vulnerability**, also to a site that skipped the release with the fix.

## [0.10.3] - 2026-12-29

### Security

- The text of a **site-wide** popup chosen for certain places (pages, addresses, menu items, content types,
  categories or tags) was also sent when the site refused that place to the visitor: on the password form of a
  password-protected WordPress page, at the address of a private or draft one, and on Joomla's "not
  authorised" and offline pages. Such a popup now waits until the visitor may read the page. Popups for every
  page still show there. **What to do:** purge the page cache after updating. If you used such a popup to help
  visitors with the password, put that text on the page's own form or in a popup for every page.

### Fixed

- A modal popup hidden by CSS (a visibility class such as `uk-hidden@m` on the popup, the site's own style or
  an ad blocker) still opened without being seen: the page no longer took clicks or scrolled until Esc was
  pressed, which a phone has not. It now closes at once, also when it gets hidden later, and does not count as
  shown.

## [0.10.2] - 2026-12-28

### Security

- WordPress: a popup shown only on a private or draft page (**Show on pages**) also appeared on the
  "not found" answer at that page's address, so its text could be read before the page was public. It
  now shows only on the page itself. Purge the page cache after updating.
- The text of a popup placed inside a page and limited to logged-in users, to roles, to visitors who
  are not logged in or by an end date could be read by anyone, in two ways:
  - it was written into the page's plain text, which feeds, excerpts, search and the REST API show. New
    saves leave it out. **What to do:** open each page with such a popup in the builder and save it again;
  - the layout YOOtheme stores with the page went out as an HTML comment through the WordPress REST API,
    WooCommerce's product API, full-text feeds (WordPress and Joomla) and, with YOOtheme Pro off, the page
    itself. The plugin now leaves that layout out when it holds such a popup. Nothing to save again; purge
    the page and feed caches.

  WordPress's search still finds the page by the popup's words, without showing them. Text that must stay
  private belongs in **Site-wide popups**; the README explains why.

## [0.10.1] - 2026-12-24

### Changed

- Joomla: the extension is now listed as **System - Yoolab Builder Popups for YOOtheme Pro**, the same
  name as on WordPress. It updates in place. No change for WordPress.

## [0.10.0] - 2026-12-24

### Changed

- The plugin is now called **Yoolab Builder Popups for YOOtheme Pro** (WordPress.org asks for a
  distinctive first word). WordPress: folder and text domain `yoolab-builder-popups-for-yootheme-pro`,
  so an earlier copy (folder `popups`) shows as a second plugin: activate the new one, then deactivate
  and delete the older one. The new copy waits and says so while both are active, and your popups are
  kept. Joomla updates in place, and the extension list keeps the name System - Builder Popups for
  YOOtheme Pro (the Joomla directory allows no company name there).
- The Joomla package is distributed under the GPL (version 2 or later), as the Joomla Extensions
  Directory requires. The source code and the WordPress package stay MIT.
- The repository is now `yoolab-dev/yoolab-builder-popups-for-yootheme-pro`; the old links redirect.
- Release files are named `yoolab-builder-popups-for-yootheme-pro-<cms>-<version>.zip`.
- PHP classes moved from the namespace `Popups` to `YoolabPopups`. Not a public API: the hooks, the
  events and `window.BuilderPopups` are unchanged.

### Added

- Joomla: new versions show in System → Update → Extensions.
- WordPress: `readme.txt` for the plugin directory, and a notice on the Plugins and Themes screens when
  YOOtheme Pro is not the active theme.
- Every PHP file in the packages refuses direct access. The packages have their own small autoloader
  instead of Composer's.

### Fixed

- The help text of the Analytics field named only YOOtheme's consent banner; any supported one
  counts (YOOtheme, Complianz, CookieYes or the site's own). Translations updated.

## [0.9.1] - 2026-12-24

### Changed

- **YOOtheme Pro 5.0.60 or newer** is now the declared minimum: older versions have a critical
  security hole of their own (CVE-2026-154967). The plugin does not block them, but it is no longer
  tested on them.

### Fixed

- A `popups:beforeopen` listener that opened another modal popup without `preventDefault()` left two
  modals on top of each other. The first one now waits until the other closes.
- Closing and reopening the same popup at the same moment from code (`close()` then `open()`) made
  the plugin lose track of it, so another modal could open on top.
- README: `BuilderPopups.open()` also returns `true` when a `popups:beforeopen` listener stops the
  opening. SECURITY.md: storage and analytics follow any supported consent tool, not only YOOtheme's.
- Links point to the project's new address, `yoolab-dev` (the old ones redirect).

## [0.9.0] - 2026-12-13

### Added

- JavaScript API: `BuilderPopups.isCapped(key)` (is the popup's automatic trigger stopped by its
  frequency cap or a past conversion?) and `BuilderPopups.resetCap(key)` (forget them).
- Event `popups:beforeopen` (cancelable): `preventDefault()` stops an opening; the next popup in
  the queue gets its turn.
- `popups:close` tells why it closed (`detail.reason`: `button`, `escape`, `backdrop`, `auto`,
  `continue`, `api`, `swap`, `other`), with the opening `trigger` and `converted`.
- Site translations that survive updates: `wp-content/languages/popups/<locale>.json` (WordPress)
  or `media/popups/languages/<locale>.json` (Joomla), read after the plugin's own file.
- README: events table, Google Tag Manager recipe, Content-Security-Policy notes, translations.

## [0.8.0] - 2026-12-13

### Added

- **Opens: "When a link to another site is clicked"** — an external link warning: the popup asks
  before the visitor leaves through a link to another domain. "Continue to example.com" and "Stay
  on this site" are added under the content (texts can be changed), or the author uses their own
  button with `data-popups-continue`; `data-popups-destination` shows the site the link goes to.
  The site's own subdomains, mailto/tel links, Ctrl/Cmd+clicks and the domains in "Sites that
  never ask" (subdomains included) never ask; an optional selector limits it to some links. A link
  with `target="_blank"` continues in a new tab without access to the page (`noopener`). Frequency
  applies; a link is never blocked when the popup cannot show (cap, consent banner, another popup).

## [0.7.0] - 2026-12-13

### Added

- **JavaScript API** `window.BuilderPopups`: `open(key)`, `close(key?)`, `isOpen(key)`, `keys()`,
  plus the event `popups:ready`. Keys work with or without `popups-` and `#`. Code that runs
  earlier can queue functions in `window.BuilderPopups`. An opening by the API counts like a click
  (no caps), keeps the dates and days, and reports `trigger: 'api'`.
- **Server-side hook** to hide a popup after its builder rules: the WordPress filter
  `builder_popups_show` and the Joomla event `onBuilderPopupsShow` (argument `show`).
- **Consent banners from Complianz and CookieYes** (WordPress): automatic modals wait while their
  banner is on screen, and storage and analytics follow the visitor's choice. Checked live with
  Complianz 7.5.9 and CookieYes 3.6.0.
- **Any other consent tool** (e.g. on Joomla): `window.BuilderPopupsConsent` with
  `hasConsent(category)`, optional `bannerVisible()` and `pending()`, and the events
  `popups:consent-init` / `popups:consent-change`.

### Changed

- Pausing YouTube and Vimeo on close sends the message to the player's own origin instead of
  `*`, and only to real player URLs (checked live again with both players).

## [0.6.0] - 2026-12-13

### Added

- **Days of the week and hours** (Rules tab, next to the dates): open only on some days
  (Monday to Friday, weekends or chosen days) and between two times, in the site's time zone. A
  start later than the end spans midnight ("Friday 22:00–02:00" includes Saturday 01:00). Read in
  the browser, so cached pages follow it; links and buttons follow it too, like the dates.
- **"Then open"** (Settings): when this popup closes, open another popup on the page (its link, as
  shown on its card), or only after a conversion (a click on `data-popups-convert` inside it). The
  next popup opens at once, ahead of the queue, also on phones and even if its frequency would
  skip it; its dates and days still apply.
- **"Close by itself after N seconds"** (Settings): the countdown pauses while the pointer is over
  the popup and stops once the visitor clicks or types inside it.
- **Opens: "When the pointer rests on an element"**: a selector, a moment of rest (300 ms) so a
  pointer only passing does not count; never on touch screens; frequency applies.
- **`?popup=key` in the URL** opens the popup on arrival, like `#key`, for mail and ad tools that
  drop the `#`. The key works with or without its `popups-` prefix.

### Fixed

- **YOOtheme's own labels keep YOOtheme's translations.** The plugin's translations used some
  labels YOOtheme translates too ("Layout", "Small", "Large", "Days"…), and in the customizer ours
  replaced YOOtheme's everywhere (e.g. its "Layout" in Spanish and French). The Popup element now
  uses its own labels: "Popup layout", "Centered window", "Narrow", "Wide", "Full width",
  "Number of days". Saved popups are unchanged (only the labels changed).

### Changed

- **Closing a popup stops its sound and video**: `<video>` and `<audio>` pause, YouTube and Vimeo
  players get a pause command, and a YouTube embed without the player API is reloaded. Other
  iframes (forms, maps) are left alone.

## [0.5.1] - 2026-12-13

### Fixed

- **Two popups with the same name on one page both work.** They shared one key, and the site kept
  only the first: the second never opened, with no message on the site. The second now gets a
  numbered link and its own frequency counters (`#popups-newsletter-2`); the page's own popups
  keep the plain link before the site-wide ones. The customizer card still warns and now says so:
  give each popup its own name or "Popup key" to choose its link.

## [0.5.0] - 2026-12-13

Upgrading from 0.4.x keeps every popup, its settings and its frequency counters: popup keys stay
the same (checked page by page on the WordPress and Joomla demo sites), rules typed in older
versions keep working next to the new pick lists, and on Joomla the existing Site-wide popups
article is adopted on the first page view. One exception: a custom "Popup key" with accented
letters gets a new link (see Fixed).

### Security

- **Joomla: the Site-wide popups article is found by the id the plugin saved, not by its alias
  alone.** An alias is unique only per category, so a user allowed to write articles (Joomla's
  Author group) could create one with the alias `popups-site-wide` on a site that had none yet
  and get popups shown on every page without review. The plugin now saves the article's id in
  its own params when it creates it; an article from an older version is adopted once, only when
  its author may edit templates. Uninstall trashes only that article, and creating it also needs
  the create right on articles.

### Fixed

- **URL rules match pasted URLs with accented characters** (`/caf%C3%A9/` as copied from the
  browser); before, "Show/Hide on URLs" never matched those pages.
- **WordPress: the posts page ("Blog") works in "Show/Hide on pages".** It is not a single view,
  so the page was never recognised.
- **A link or button inside an open popup that opens another popup swaps them at once**; it
  waited until the first popup was closed, so it looked broken.
- **The close button stays visible while a long popup scrolls** (it scrolled away; on a phone,
  with no Escape key, the visitor could be stuck).
- **Bars and slide-ins no longer cover UIkit's offcanvas menu or modals** (z-index 990: above
  sticky headers, below the menu).
- **Dark styles: the popup takes the theme's background** (`uk-background-default`) instead of a
  fixed white, so light text stays readable.
- **Links and buttons respect the Start/End dates**: an old newsletter link to `page#popup` no
  longer opens an ended (or not yet started) campaign, also from a cached page. They still ignore
  devices, traffic sources and countries: a click is the visitor's choice.
- **A popup opened by its own `popups:close` event no longer reopens at once** (it could not be
  dismissed with frequency "every page view").
- **Bars and slide-ins close with Escape** when focus is inside them; focus goes back to where it
  was only when it was inside the popup; **the page behind a modal popup no longer scrolls**.
- **One rule for keys:** a custom "Popup key" keeps its accented letters like a name does
  (`Promoção` → `popups-promocao`; before, `popups-promo-o`), and common Latin letters are
  transliterated by a fixed table, so moving to a server with another iconv keeps every key. A
  custom key with accented letters gets a new link.
- **Pick lists:** a badly encoded title in the database no longer breaks the whole list (HTTP
  500); Joomla menu and category paths are read level by level instead of loading most of a big
  table on every keystroke; screen readers hear each option's group and no longer hear every
  highlighted option as "selected".
- **Diagnostics:** when the page context cannot be read (content type, category, language
  rules), one structured line goes to the PHP error log instead of nothing.
- **Start date and countries say that the popup's content is in the page's HTML** before that
  date and in every country: no secrets such as coupon codes there.

### Added

- **Pick lists instead of typing:** "Show/Hide on content types", "Show/Hide for categories and
  tags", "Languages" and "Roles" (Joomla: "User groups") are now searchable lists of what the site
  has — type a few letters and pick, instead of typing slugs. The choices are loaded while you
  type, so a page, category or language created after the customizer opened shows up without a
  reload; pages, categories and tags are searched in the database, so sites with thousands of them
  stay fast. Keyboard: arrows, Enter, Escape, Backspace removes the last pick. To remove many at
  once, click picks to mark them (they turn red) and press **Remove selected**, or **Clear all**
  (asks first).
  Nothing is loaded up front: each search is asked when you use the field and then kept for 5
  minutes, shared by all the rule fields, so repeating a search or reopening the Rules tab asks the
  server only for what it has not seen recently (reload the customizer to drop it). WordPress also gets **"Show on pages" /
  "Hide on pages"**: a picked page or a "Show on URLs" pattern is enough, and both hide lists
  always win. "Show on URLs" stays for whole sections (`/blog/*`).
  **Upgrading:** text typed in older versions keeps working. It shows in a "(typed)" field under
  the list until you clear it, and counts together with what you pick.
- **"Copy link"** on each popup's card in the customizer preview copies the popup's link
  (`#popups-…`) to paste into a button, image or menu item. On a site without https (other than
  localhost) the browser refuses the clipboard; the link is then selected, ready for Ctrl/Cmd+C.
- **Site-wide popups ahead in the queue:** in the customizer, the card of a popup that opens by
  itself as a modal says how many site-wide popups can also open by themselves on that page
  ("1 site-wide popup can also open by itself on this page… this one waits its turn"). Worked out
  on the server from the site-wide popups' own rules, as a visitor who is not logged in.
- **Start/End dates show their time zone:** the popup's card in the customizer preview shows the
  schedule in the site's time zone ("Schedule: from 2026-12-01 09:00 until … (Europe/Berlin)"),
  and the date fields say which time zone they use.
- **WordPress: a start after activation:** a one-time notice says where to add a popup (or that
  YOOtheme Pro must be the active theme), and the plugin row links to "Site-wide popups" and to
  the plugin's site.
- **Telling items apart:** every result and pick shows its id in faded text before the name
  (`#42 About`), and nested pages, categories, tags and Joomla user groups show their path
  (`Company › About`), so two pages with the same title are no longer indistinguishable.
- **Long lists:** a search lists at most 50 matches and then says "More results: type to narrow
  the search"; a field with more than 20 picks shows the first 20 with **Show all (N)** and a
  **Filter picked** box. The names of the picks are asked by POST in batches of 200, so a rule
  with 1,000 picks no longer fails with HTTP 414 (URL too long).
- **Accessibility:** the number of results is announced to screen readers.
- **Diagnostics:** a failed option search is logged as one line
  (`popups event=options.failed source=… search_length=… picked=… error="…"`) to the PHP error log
  (WordPress) or `administrator/logs/popups.php` (Joomla), without the search text.

### Changed

- **Requires PHP 8.3 or newer** (was 8.1). PHP 8.1 is out of support and 8.2 ends on 2026-12-31. WordPress refuses to activate the plugin on older PHP (`Requires PHP`); on Joomla the installer now refuses to install or update it there.
- **"Trigger" is now "Opens"**, and the first choice is **"When someone clicks a link or
  button"**: a popup that never opens by itself (any link to its key opens it). The other choices
  read "By itself: after a delay", "By itself: when the visitor is about to leave", and so on.
  Saved popups keep their trigger.
- **Rules tab:** a sentence on top says how rules combine (every rule you set must allow the
  popup; one match inside a rule is enough; "Hide" wins). Content types, categories and tags,
  traffic sources and countries moved behind **"Show advanced targeting"**; a rule that holds
  something stays visible with the box unticked, so no filter in use is ever out of sight.
- **"Popup name" replaces "Accessible name"** and is the builder's own element name, so the
  builder tree shows "Newsletter offer" instead of "Popup". It is still what screen readers
  announce and what the popup's link is made from. A name typed in an older version keeps
  working: it shows as "Accessible name (older version)" and wins until it is cleared.
- **Settings show only what the chosen opening uses:** the delay, scroll depth, selector,
  inactivity and event fields are hidden instead of greyed out, and each choice gets its own help
  text (the exit-intent explanation no longer shows for every trigger). **Devices** moved from
  Rules to Settings, next to "Opens", and says that a click opens the popup on any device;
  Devices and Frequency are hidden for click-only popups, where they never applied.
- **"Once every N days" is now "Don't show again for N days"**, which says what it does.
- **The Site-wide popups admin page lists every kind of rule**, not only URLs and dates (devices
  moved to the Settings tab in this release).
- **Joomla: "Show/Hide on menu items" are pick lists too:** searchable, grouped by menu, each item
  with its parents' path and id; no more Ctrl/Cmd-click in a long list. Saved choices keep
  working (same values).
- **Joomla: the plugin is enabled when first installed.** Joomla installs plugins disabled and
  nothing said so; updates keep whatever the site chose.
- **Joomla: "Manage site-wide popups" no longer leaves the plugin locked** (checked out) when the
  button is used from the plugin's settings.
- **The Site-wide popups page/article opens ready to add a popup** (one empty section, row and
  column) instead of asking for "New Layout" first. One created empty by an older version gets
  the same start the next time it is opened from the plugin's page.
- **Categories and tags are picked as unique values:** WordPress `taxonomy:slug`
  (`category:news`, `post_tag:news`), Joomla `category:<id>` / `tag:<id>`. Before, a category and a
  tag with the same slug (or id) were the same pick and both matched. Values typed in older versions
  (a plain slug, alias or id) keep matching any taxonomy, as before.
- If the customizer lacks something the field needs (a future YOOtheme version), the field says so
  in the browser console, naming the missing piece, instead of failing silently.

- **Element picker:** the Popup element moved from "Basic" to its own **Yoolab** section, where
  all of our elements are grouped, with a blue icon (#4f5bf0) to tell it apart from YOOtheme's.
- **Author:** now stated in the WordPress plugin header and the
  Joomla manifest, which showed no author before.

## [0.4.1] - 2026-12-12

### Fixed

- **WordPress: site-wide popups saved in the builder never appeared on the site.** When YOOtheme's
  builder saves a page it stores the rendered HTML before the layout, and the plugin only looked
  for the layout at the very start. Popups whose layout was saved by the builder now render again;
  nothing has to be re-saved. Joomla was not affected.
- **A popup's link no longer changes while you edit it.** Without a "Popup key", the
  `#popups-…` link was a hash of the popup's name and settings: it changed with every edit, every
  new popup started with the same one and a duplicated popup kept its original's. It now comes
  from the popup's name (`#popups-we-are-hiring`), so it is readable, shown at once and kept while
  the settings change; the customizer card warns when two popups on a page share a link.
  **Upgrading:** popups without a key get their new link once (update buttons that used the old
  `#popups-<hash>`), and visitors who already saw them see them once more. Editing a popup's
  settings no longer shows it again to those visitors: change its name or key for that.
- **Customizer: "Preview" works for a popup added after the preview loaded.** It did nothing until
  the customizer was reloaded when the page had no popup before.

## [0.4.0] - 2026-12-11

### Added

- **Translations:** German, Spanish and French, for the builder's labels, the site's strings and
  the admin pages, plus the Joomla plugin name and options (`de-DE`, `es-ES`, `fr-FR`). Terms
  follow YOOtheme Pro's own translations. Checked on screen with the official WordPress and
  Joomla language packs: the builder follows the admin language, the customizer card and the
  site follow the site language.

No setting or stored key changes: upgrading keeps every popup and frequency cap.

## [0.3.0] - 2026-12-11

### Added

- **Links to popups:** any link to `#key` opens the popup: a Button, Image or Panel link, a menu
  item (handled before the `uk-scroll` YOOtheme adds to menu links, so the page does not
  jump), or the full URL of the same page. `page#key` opens the popup when that page loads (from a
  newsletter, for example). The customizer card shows each popup's link to copy.
- **Google-safe on phones** (modal and fullscreen layouts): an automatic opening on a phone shows
  as a non-modal bar at the bottom instead of covering the page; a popup opened by a click or a
  link keeps its layout.
- **A/B tests:** popups with the same test name (Advanced tab) are variations. Each visitor gets
  one, by weight, and keeps it; analytics events carry the test name (`popup_test`).
- **Traffic source rules** (Rules tab): show or hide for campaign parameters (`utm_*`, `gclid`,
  `fbclid`, `msclkid`, `ttclid`, `ref`) or the referring site, with `*` wildcards. Decided in the
  browser and remembered for the visit, so they work behind a page cache.

None of the new settings changes a popup's key: existing frequency caps are kept.

### Fixed

- Joomla 6.2: a visitor who is not logged in and opens the Site-wide popups admin page now gets
  Joomla's "not authorised" message instead of the PHP error "Cannot use object of type Closure as
  array". The page is now an event of the plugin class, which Joomla 6.2's new check for guest
  requests can read.

Tested with YOOtheme Pro 5.0.56 on WordPress 7.1 and Joomla 6.2, PHP 8.4.

## [0.2.0] - 2026-12-11

### Added

- **Translations:** the builder's labels, the site's strings (the close button's accessible name)
  and the admin pages follow the admin's or site's language. Brazilian Portuguese ships; another
  language is one JSON file in `modules/popups/languages/`, in the same format as YOOtheme's own.
  On Joomla the plugin name and options come from `language/*.ini` (en-GB, pt-BR).
- **Content rules** (Rules tab): show or hide on content types (WordPress post types; Joomla
  `article`, `category`, `featured` or another component), show or hide for categories and tags
  (any WordPress taxonomy; Joomla category and tag aliases or ids), and show only in some languages
  (Polylang, WPML or the site language on WordPress; the active language on Joomla; `pt` matches
  every Portuguese). Decided on the server for the page being viewed, site-wide popups included,
  so they stay correct behind a page cache. When the page has no such value (a search page has no
  content type), a "show" list keeps the popup out.
- **Priority** for modal popups: when several want to open on the same page, the highest
  priority opens first and the rest wait their turn in priority order (equal priorities keep
  their order). **Skip if another modal popup already opened on this page** limits a page view to
  one modal popup when ticked on all of them. Neither setting changes a popup's key, so existing
  frequency caps are kept.

### Changed

- **Uninstall** moves the Site-wide popups page (WordPress) or article (Joomla) to the trash, where
  it can still be restored, and deletes the WordPress option that points to it.
- The Rules tab's "Start" and "End" are now "Start date" and "End date".

Tested with YOOtheme Pro 5.0.56 on WordPress 7.1 and Joomla 6.2, PHP 8.4.

### Tested

- With plugins that rewrite HTML and JavaScript: Autoptimize 3.1.17, LiteSpeed Cache 7.9.4
  (including "delay JS") and W3 Total Cache 2.11.1, all e2e checks passing with each.
- Form Bridge on Joomla: a real Convert Forms form sent through the Forms plugin opens the popup
  listening for `bfforms:sent`.

## [0.1.0] - 2026-12-11

First release, for WordPress and Joomla.

### Added

- **Popup element** for the YOOtheme Pro builder: the popup's content is a nested builder layout,
  shown in a native `<dialog>` with accessible defaults (focus handling, Escape, close button).
- **Layouts:** modal (small, default, large, expand), fullscreen, bar at the top or bottom, and
  slide-in at the bottom right or left. Bars and slide-ins are non-modal and keep focus on the page.
- **Triggers:** on load, after a delay (counted while the tab is visible), scroll depth, click on a
  selector, `#key` links and `[data-popups-open]`, exit intent (also on touch), an element becoming
  visible, inactivity, and a page event (e.g. `wpcf7mailsent`, Form Bridge `bfforms:sent`).
- **Frequency:** every view, once per session, every N days, or never again after a conversion
  (`[data-popups-convert]`).
- **Rules:** show or hide on URL patterns, Joomla menu items (picked from a list), devices, start
  and end dates (read in the site timezone), audience (everyone, guests, logged-in users, optionally
  limited to WordPress roles or Joomla groups) and visitor country (Cloudflare `/cdn-cgi/trace` or an
  edge-injected `<meta name="popups-country">`). URL, menu, audience and end-date rules are decided
  on the server and stay correct behind a page cache.
- **Site-wide popups:** WordPress: Appearance → Site-wide popups; Joomla: plugin options → *Manage
  site-wide popups*. Both open the builder on a private page or article whose popups render on
  every page.
- **Consent:** storage follows YOOtheme's consent categories; automatic popups wait for the consent
  banner.
- **Analytics (opt-in per popup):** open, close and convert events sent to the site's own GTM/gtag,
  Matomo, Plausible or Umami, only after "statistics" consent when the banner is on.
- **Customizer:** an inline card per popup and a Preview button that opens the real dialog.
- Events `popups:open`, `popups:close` and `popups:convert` on `document`.
- Assets load only on pages that render a popup, versioned by content hash.

### Known limitations

- Uninstalling does not remove the site-wide popups page (WordPress) or article (Joomla).
- UI strings ("Close", "Preview") are not translated yet.
- Not tested: Form Bridge on Joomla, Joomla static export, cache plugins that rewrite HTML or
  delay JavaScript (WP Rocket, LiteSpeed, W3TC minify).

Tested with YOOtheme Pro 5.0.56 on WordPress 7.1 and Joomla 6.2, PHP 8.4.

[0.10.1]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.10.1
[0.10.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.10.0
[0.9.1]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.9.1
[0.9.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.9.0
[0.8.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.8.0
[0.7.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.7.0
[0.6.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.6.0
[0.5.1]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.5.1
[0.5.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.5.0
[0.4.1]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.4.1
[0.4.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.4.0
[0.3.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.3.0
[0.2.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.2.0
[0.1.0]: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro/releases/tag/v0.1.0
