# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Use the repository's private vulnerability reporting ("Security" tab → "Report a
  vulnerability").
- No GitHub account? Write to security@yoolab.dev.
- Include the affected version, the CMS (WordPress / Joomla) and YOOtheme Pro version, and steps
  to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Supported versions

Only the latest release gets security fixes. Update before you report, if you can.

## Scope notes

- **Cookies and storage:** the plugin sets no cookies. Frequency caps use Web Storage, and only
  persistent storage when the site's consent tool (YOOtheme, Complianz, CookieYes or the site's own)
  allows the "functional" category.
- **Fail closed:** after a fault, or with a file missing or damaged, popups are left out, and so is every stored layout that
  holds a popup. Not covered: the plugin switched off, or its main file lost.
- **Updates:** version, checksum and zip all come from this repository's releases over HTTPS. The checksum catches a
  damaged or swapped file, not a takeover of the repository itself. On WordPress the update file can only name a version:
  the plugin builds the download address, and it always points here. The WordPress.org build has no update checker.
- **Requests:** apart from the update check, the plugin calls no third party. Two browser-side exceptions, both opt-in per popup:
  - a country rule fetches the site's own `/cdn-cgi/trace` (same origin, Cloudflare), once per
    session, unless an edge-injected `<meta name="popups-country">` is present;
  - the "Analytics" option forwards open/close/convert (popup key and trigger only, no visitor
    data) to analytics tools the site already loads, and only after the "statistics" consent when
    a consent tool is active.
- **Server-side rules** (URLs, audience, roles, Joomla menu items) read only the request path and
  the CMS's own session; they never echo request input. YOOtheme stores the text of a popup placed
  inside a page with that page; the plugin leaves it out of the REST API, feeds and other public output
  when the popup is restricted, but other software may read the stored text directly. Private text
  belongs in a site-wide popup (README, "Text that must stay private").
- **Site-wide popups admin:** WordPress requires `edit_theme_options` and a nonce; Joomla runs in
  the administrator through `com_ajax` and requires `core.edit` on `com_content` and
  `com_templates` plus Joomla's form token.
- Popup settings are rendered as JSON escaped against `</script>` break-out (`JSON_HEX_*`).
