# Third-party notices

Online Store is released under the **GNU GPL-3.0-or-later** (see `LICENSE`). It uses the following components,
installed with Composer (see `composer.json`) and baked into the Docker image. Each keeps its own licence.

| Component | Use | Licence | Compatible with GPL-3.0? |
|---|---|---|---|
| [Dompdf](https://github.com/dompdf/dompdf) (and its dependencies: dompdf/php-font-lib, dompdf/php-svg-lib, masterminds/html5, sabberworm/php-css-parser) | PDF invoices | LGPL-2.1 (php-font-lib / php-svg-lib: LGPL-3.0; html5: MIT; css-parser: MIT) | Yes — see below |
| [PHPMailer](https://github.com/PHPMailer/PHPMailer) | Outgoing email | LGPL-2.1-or-later | Yes (an LGPL library may be used by a program under another licence, LGPL §6) |
| DejaVu Sans (bundled inside Dompdf) | Invoice PDF text | Bitstream Vera licence (free to use, embed and redistribute) | Yes |
| [TechZeeLand Icons](https://icons.rayaz.org) | Every icon in the storefront and admin, loaded from the icon service at run time (not bundled) | AGPL-3.0-or-later (brand logos in the `social` set belong to their owners) | Yes — GPL-3.0 §13 allows combining with AGPL-3.0 work; see below |
| MariaDB, nginx, PHP, phpMyAdmin | Run as separate containers/processes | GPL-2.0 / BSD-2 / PHP-3.01 / GPL-2.0 | Separate programs, not linked into this code |

## PDF invoices (Dompdf)

Earlier drafts used mPDF, which is GPL-2.0-only and cannot be combined with GPL-3.0 code. It has been replaced by
Dompdf. Dompdf and PHPMailer are LGPL libraries that this program only *uses* (they are installed unmodified by
Composer into `vendor/` and can be replaced by the person running the store), which LGPL §6 allows under any licence
that lets the user modify the combined work and debug it — the GPL does. If the library is ever missing or fails,
the invoice page falls back to a printable HTML page, so the store keeps working without it.

This file is a technical note, not legal advice.

## Icons (TechZeeLand Icons)

The storefront and admin draw their icons from the TechZeeLand Icons service. The pages link its stylesheet
(`/zi.css`) and the browser downloads each icon file from the service — the icons are **not** copied into this
repository. Point `ICONS_BASE_URL` (see `.env.example`) at your own mirror if you would rather not depend on the
public service. The service is AGPL-3.0-or-later; if you ever copy its icon files into a build of this program, GPL-3.0 §13
lets the two be combined, and the AGPL's source-offer rule then applies to the icon service part. Brand logos
(Facebook, Instagram, YouTube, WhatsApp, Signal, TikTok, Messenger, Google) belong to their owners and are shown only to link to
the store's own pages or to offer "Continue with Google".

## Fonts and images

The template ships no third-party fonts or photographs. The header/footer fonts (Fraunces, Inter, IBM Plex Mono)
are loaded from Google Fonts at run time under the SIL Open Font License.
Fonts or images that you upload remain under their own licences — make sure you have the right to use them.
