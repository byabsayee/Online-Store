# Changelog

## Round 6

### Licence
* Relicensed from AGPL-3.0 to **GPL-3.0-or-later**: new `LICENSE`, `composer.json`, README badge and licence section,
  CONTRIBUTING, THIRD-PARTY-NOTICES (now also covers the icon service).
* The footer "Source code" link is now optional (GPL has no network-use rule). Removed the "AGPL requirement" item from the
  dashboard checklist and reworded the Footer admin help text.

### Icons — everything now comes from the TechZeeLand Icons service (https://icons.rayaz.org)
* One helper, `ui_icon('name', size)` → `<i class="zi zi-name">` (CSS mask: takes the text colour, scales with font-size).
  `icons_head_tag()` links `zi.css` in the storefront, admin, admin login and maintenance page.
* Removed every hand-written inline SVG (admin sidebar, home trust strip, hearts, play badge, day/night and animation
  switches, maintenance wrench, social icons) and the star glyph. Stars are now the service's `star-filled` icon, drawn with a mask.
* The multi-colour Google "G" is an `<img>` from the service (`/i/social/google.svg`).
* Text glyphs (→ ← ↗ × ↳ ✓ • and the 🎉 emoji) became icons: arrow-right/left, external-link, x, corner-down-right,
  check, list/list-ordered, party-popper.
* The heart toggle swaps `heart` ↔ `heart-filled`; the animation switch swaps `snowflake` ↔ `snowflake-off`.
* `ICONS_BASE_URL` (env / compose) lets you point at your own mirror. `tools/check-icons.py` verifies every icon name
  against the service's docs file: **every icon name the store uses exists in the service — nothing needs uploading.**

### Fixes
* Double-clicking "Place order" could create two orders: the button now locks, and a repeated POST after success goes to the confirmation page.
* Checkout no longer errors if `delivery_area` is posted as an array.
* Sorting by price / name / rating gave unstable pages (products repeated or skipped between pages when values tie): every sort now ends with the product id.
* `README` pointed at missing docs: added `docs/INSTALL.md`, fixed the integration pointer.

### Hardening
* `Permissions-Policy` header (camera, microphone, geolocation, payment off).

### Build fix
* `composer.json`: PHPMailer constraint widened to `^6.9 || ^7.0`. Composer blocked every 6.9–6.12 release because of published security advisories, so the Docker build failed; it now resolves to a release without advisories.
