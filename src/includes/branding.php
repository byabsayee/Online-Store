<?php
/**
 * Store identity, branding (logo / favicon / share banner) and page metadata.
 *
 * Everything a visitor sees about "who we are" — the name, phone, email,
 * address, social links, logo, description — is read from HERE, and here it
 * comes from the admin-editable `settings` table (with the .env values as the
 * fallback for a fresh install). Templates must never print SITE_NAME /
 * CONTACT_EMAIL / … directly: use store_info(), store_socials(),
 * brand_inner() etc. so that one edit in Admin changes the whole site.
 */

const DEFAULT_SITE_DESCRIPTION = 'Quality products, simple checkout and friendly service.';
const DEFAULT_TAGLINE = '';
/** Shown as "Last updated" on the legal pages. Change it when you actually edit their wording. */
const LEGAL_LAST_UPDATED = '2026-09-28';

function legal_updated_label(): string {
    return date('d F Y', (int) strtotime(LEGAL_LAST_UPDATED));
}

/* ==========================================================================
   Store identity
   ========================================================================== */

/**
 * The store's public details. Saved values win; .env is the fallback.
 * (An empty saved value falls back too, so the name/email are never blank.)
 */
function store_info(): array {
    return [
        'name' => trim((string) setting_or('store_name', SITE_NAME)) ?: SITE_NAME,
        'tagline' => trim((string) (get_setting('store_tagline') ?? DEFAULT_TAGLINE)),
        'description' => trim((string) setting_or('site_description', DEFAULT_SITE_DESCRIPTION)),
        'phone' => trim((string) setting_or('store_phone', CONTACT_PHONE)),
        'phone2' => trim((string) setting_or('store_phone2', CONTACT_PHONE_2)),
        'email' => trim((string) setting_or('store_email', CONTACT_EMAIL)),
        'address' => trim((string) setting_or('store_address', STORE_ADDRESS)),
    ];
}

function store_name(): string { return store_info()['name']; }

/** Extra contact rows saved by the owner (Admin → Addresses & contacts), decoded and cleaned. */
function contact_extras(string $key): array {
    $raw = json_decode((string) get_setting($key, ''), true);
    return is_array($raw) ? array_values(array_filter($raw, 'is_array')) : [];
}

/** A map link is kept only when it is a proper https:// address (Google Maps, maps.app.goo.gl, OpenStreetMap…). */
function map_link_clean(string $u): string {
    $u = trim($u);
    return (preg_match('~^https://[^\s<>"\']+$~i', $u) && filter_var($u, FILTER_VALIDATE_URL)) ? $u : '';
}

/** Every address to show: the main one first, then the extra ones. @return array<int, array{label:string,text:string,map:string}> */
function store_addresses(): array {
    $out = [];
    $main = store_info()['address'];
    if ($main !== '') $out[] = ['label' => (string) get_setting('store_address_label', ''), 'text' => $main, 'map' => map_link_clean((string) get_setting('store_address_map', ''))];
    foreach (contact_extras('contact_addresses') as $r) {
        $t = trim((string) ($r['text'] ?? ''));
        if ($t !== '') $out[] = ['label' => trim((string) ($r['label'] ?? '')), 'text' => $t, 'map' => map_link_clean((string) ($r['map'] ?? ''))];
    }
    return $out;
}

/** Every email to show: the main one first, then the extra ones. @return array<int, array{label:string,email:string}> */
function store_emails(): array {
    $out = [];
    $seen = [];
    $add = function (string $label, string $email) use (&$out, &$seen) {
        $email = trim($email);
        if ($email === '' || isset($seen[strtolower($email)]) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
        $seen[strtolower($email)] = true;
        $out[] = ['label' => trim($label), 'email' => $email];
    };
    $add('', store_info()['email']);
    foreach (contact_extras('contact_emails') as $r) $add((string) ($r['label'] ?? ''), (string) ($r['email'] ?? ''));
    return $out;
}

/** Every phone number with its optional label. @return array<int, array{label:string,number:string}> */
function store_phone_entries(): array {
    $out = [];
    $i = store_info();
    foreach ([$i['phone'], $i['phone2']] as $p) if ($p !== '') $out[] = ['label' => '', 'number' => $p];
    foreach (contact_extras('contact_phones') as $r) {
        $n = trim((string) ($r['number'] ?? ''));
        if ($n !== '') $out[] = ['label' => trim((string) ($r['label'] ?? '')), 'number' => $n];
    }
    return $out;
}

/** The store's phone numbers that are set — main, optional second, then any extra ones. @return string[] */
function store_phones(): array {
    return array_values(array_map(fn ($p) => $p['number'], store_phone_entries()));
}

/** "Label" prefix for a contact row, or ''. */
function contact_label_html(string $label): string {
    return $label !== '' ? '<em class="c-label">' . e($label) . '</em> ' : '';
}

/** Small "Map ↗" link for an address. */
function map_link_html(string $url): string {
    return $url !== '' ? ' <a class="map-link" href="' . e($url) . '" target="_blank" rel="noopener">Map ' . ui_icon('external-link', 12) . '</a>' : '';
}

/**
 * Turns what an admin typed for the WhatsApp field into a clean https link, or null when it
 * isn't one. Accepts a wa.me / api.whatsapp.com / chat.whatsapp.com / whatsapp.com link, or just a
 * phone number (a Bangladeshi 01XXXXXXXXX is converted to the international form wa.me needs).
 * Empty input returns '' (= hide the icon).
 */
function whatsapp_link_normalize(string $input): ?string {
    $input = trim($input);
    if ($input === '') return '';
    if (preg_match('/^\+?[\d\s().-]{7,25}$/', $input)) {
        $d = preg_replace('/\D/', '', $input);
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif (strlen($d) === 11 && str_starts_with($d, '01')) $d = '880' . substr($d, 1);
        return (strlen($d) >= 8 && strlen($d) <= 15) ? 'https://wa.me/' . $d : null;
    }
    if (!preg_match('~^https?://~i', $input)) $input = 'https://' . $input;
    $parts = parse_url($input);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $host = preg_replace('/^www\./', '', $host);
    if (!in_array($host, ['wa.me', 'api.whatsapp.com', 'chat.whatsapp.com', 'whatsapp.com'], true)) return null;
    if (!filter_var($input, FILTER_VALIDATE_URL) || preg_match('/\s/', $input)) return null;
    return preg_replace('~^http://~i', 'https://', $input);
}

/**
 * Turns what an admin typed for the Signal field into a clean https link, or null when it isn't
 * one. Accepts a signal.me link, or just a phone number (a Bangladeshi 01XXXXXXXXX is converted to
 * the international form signal.me needs). Empty input returns '' (= hide the icon).
 */
function signal_link_normalize(string $input): ?string {
    $input = trim($input);
    if ($input === '') return '';
    if (preg_match('/^\+?[\d\s().-]{7,25}$/', $input)) {
        $d = preg_replace('/\D/', '', $input);
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        elseif (strlen($d) === 11 && str_starts_with($d, '01')) $d = '880' . substr($d, 1);
        return (strlen($d) >= 8 && strlen($d) <= 15) ? 'https://signal.me/#p/+' . $d : null;
    }
    if (!preg_match('~^https?://~i', $input)) $input = 'https://' . $input;
    $parts = parse_url($input);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $host = preg_replace('/^www\./', '', $host);
    if ($host !== 'signal.me') return null;
    if (!filter_var($input, FILTER_VALIDATE_URL) || preg_match('/\s/', $input)) return null;
    return preg_replace('~^http://~i', 'https://', $input);
}

/**
 * Social profile links, only the ones that are set. Here an empty saved value
 * means "hide it" (unlike the store name), so a link can be removed from Admin
 * even when the .env still has one.
 * @return array<string, array{label:string, url:string}>
 */
function store_socials(): array {
    $defs = [
        'facebook' => ['Facebook', 'social_facebook', SOCIAL_FACEBOOK],
        'messenger' => ['Messenger', 'social_messenger', SOCIAL_FACEBOOK_MESSENGER],
        'instagram' => ['Instagram', 'social_instagram', SOCIAL_INSTAGRAM],
        'youtube' => ['YouTube', 'social_youtube', SOCIAL_YOUTUBE],
        'tiktok' => ['TikTok', 'social_tiktok', SOCIAL_TIKTOK],
        'signal' => ['Signal', 'social_signal', SOCIAL_SIGNAL],
        'whatsapp' => ['WhatsApp', 'social_whatsapp', SOCIAL_WHATSAPP],
    ];
    $out = [];
    foreach ($defs as $k => [$label, $key, $env]) {
        $v = get_setting($key);
        $url = trim((string) ($v !== null ? $v : $env));
        if (preg_match('~^https?://~i', $url)) $out[$k] = ['label' => $label, 'url' => $url];
    }
    return $out;
}

/** A phone number reduced to what a tel: link needs. */
function tel_href(string $phone): string {
    return 'tel:' . preg_replace('/[^\d+]/', '', $phone);
}

/** The letter shown in the round mark when no logo is uploaded (the Arabic letter if the name has one). */
function brand_initial(): string {
    $name = store_name();
    if (preg_match('/\p{Arabic}/u', $name, $m)) return $m[0];
    $letters = preg_replace('/[^\p{L}\p{N}]/u', '', $name);
    return mb_strtoupper(mb_substr($letters, 0, 1)) ?: 'K';
}

/* ==========================================================================
   Small UI helpers shared by header, drawer, footer and pages
   ========================================================================== */

/**
 * Icons come from the TechZeeLand Icons service (https://icons.rayaz.org — docs: its "CSS classes" section).
 * Every page links the service's stylesheet once (icons_head_tag()) and draws an icon as <i class="zi zi-NAME">:
 * a CSS mask, so it takes the surrounding text colour and scales with font-size. Use the service's own icon names.
 * To serve icons from your own mirror, set ICONS_BASE_URL (see .env.example).
 */
function icons_base(): string {
    $b = rtrim((string) env_val('ICONS_BASE_URL', 'https://icons.rayaz.org'), '/');
    return preg_match('~^https?://~i', $b) ? $b : 'https://icons.rayaz.org';
}

/** The <link> tags that load the icon stylesheet — put once in every page <head>. */
function icons_head_tag(): string {
    $b = e(icons_base());
    return '<link rel="preconnect" href="' . $b . '" crossorigin>' . "\n" . '<link rel="stylesheet" href="' . $b . '/zi.css">';
}

/** One UI icon by service name (e.g. 'shopping-cart'). $size is in px. Decorative — hidden from screen readers. */
function ui_icon(string $name, int $size = 20, string $extraClass = ''): string {
    $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name));
    if ($name === '') return '';
    return '<i class="zi zi-' . $name . ' i' . ($extraClass !== '' ? ' ' . e($extraClass) : '') . '" style="font-size:' . $size . 'px" aria-hidden="true"></i>';
}

/** Social / brand glyph. Single-colour brands take the text colour; Google's multi-colour "G" is an image. */
function social_icon(string $key, int $size = 18): string {
    $key = preg_replace('/[^a-z0-9-]/', '', strtolower($key));
    if ($key === 'google') {
        return '<img class="i i-google" src="' . e(icons_base()) . '/i/social/google.svg?size=' . $size . '" width="' . $size . '" height="' . $size . '" alt="" aria-hidden="true">';
    }
    return ui_icon($key, $size);
}

/** The round social-link buttons (facebook / instagram / youtube / whatsapp / signal). Empty string if none are set. */
function social_row_html(string $class = 'social-row'): string {
    $links = array_intersect_key(store_socials(), array_flip(['facebook', 'instagram', 'youtube', 'tiktok', 'signal', 'whatsapp']));
    if (!$links) return '';
    $h = '<div class="' . e($class) . '">';
    foreach ($links as $k => $l) {
        $h .= '<a href="' . e($l['url']) . '" target="_blank" rel="noopener" aria-label="' . e($l['label']) . '" title="' . e($l['label']) . '">' . social_icon($k) . '</a>';
    }
    return $h . '</div>';
}

/* ==========================================================================
   Absolute URLs (link previews, sitemap and emails need full addresses)
   ========================================================================== */

function abs_url(string $path): string {
    if (preg_match('~^https?://~i', $path)) return $path;
    return rtrim(base_url(), '/') . '/' . ltrim($path, '/');
}

/** Public address the site is being served from — for the admin "is this right?" hint. */
function public_url_status(): array {
    $url = base_url();
    $host = (string) parse_url($url, PHP_URL_HOST);
    $local = in_array($host, ['', 'localhost', '127.0.0.1', '0.0.0.0'], true) || preg_match('~^(10|192\.168|172\.(1[6-9]|2\d|3[01]))\.~', $host) === 1;
    return ['url' => $url, 'https' => str_starts_with($url, 'https://'), 'local' => $local, 'from_env' => SITE_URL !== ''];
}

/* ==========================================================================
   Uploaded branding files
   ========================================================================== */

/** [absolute folder, url prefix] for logo/favicon/banner files. Falls back to the products folder if /uploads isn't writable. */
function brand_dir(): array {
    static $r = null;
    if ($r !== null) return $r;
    $sub = dirname(UPLOAD_DIR) . '/branding';
    if ((is_dir($sub) && is_writable($sub)) || (!is_dir($sub) && @mkdir($sub, 0775, true))) {
        return $r = [$sub, dirname(UPLOAD_URL) . '/branding'];
    }
    return $r = [UPLOAD_DIR, UPLOAD_URL];
}

/** Maps one of our upload URLs (/uploads/branding/x.png) to its file on disk, or null. */
function upload_local_path(?string $url): ?string {
    if (!preg_match('~^/uploads/(products|branding)/([A-Za-z0-9._-]+)$~', (string) $url, $m)) return null;
    return ($m[1] === 'products' ? UPLOAD_DIR : dirname(UPLOAD_DIR) . '/branding') . '/' . $m[2];
}

/** Deletes a branding file — and only ever a file whose name we generated (brand-*). */
function brand_delete_file(?string $url): void {
    $local = upload_local_path($url);
    if ($local && str_starts_with(basename($local), 'brand-') && is_file($local)) @unlink($local);
}

/** URL of a saved branding image if its file still exists. */
function brand_asset_url(string $key): ?string {
    $u = trim((string) get_setting($key, ''));
    if ($u === '') return null;
    $local = upload_local_path($u);
    return ($local && is_file($local)) ? $u : null;
}

function brand_logo(): ?string { return brand_asset_url('brand_logo'); }
/** The light-on-dark variant. Ignored when there is no main logo. */
function brand_logo_dark(): ?string { return brand_logo() ? brand_asset_url('brand_logo_dark') : null; }
function brand_favicon(): ?string { return brand_asset_url('brand_favicon'); }
function brand_banner(): ?string { return brand_asset_url('brand_banner'); }

function is_svg_url(?string $u): bool { return $u !== null && strtolower(pathinfo($u, PATHINFO_EXTENSION)) === 'svg'; }

/** [w, h] of a raster file we host, else null. */
function image_dims(?string $url): ?array {
    $local = upload_local_path($url) ?? ($url && str_starts_with($url, '/assets/') ? dirname(__DIR__) . $url : null);
    if (!$local || !is_file($local) || is_svg_url($url)) return null;
    $i = @getimagesize($local);
    return $i ? [(int) $i[0], (int) $i[1]] : null;
}

/** Generated files (app icons, share card): ['i32' => url, …] as saved by brand_rebuild_derived(). */
function brand_generated(string $key): ?string {
    $all = json_decode((string) get_setting('brand_generated', ''), true);
    $u = is_array($all) ? ($all[$key] ?? null) : null;
    $local = $u ? upload_local_path($u) : null;
    return ($local && is_file($local)) ? $u : null;
}

/* ---- SVG safety --------------------------------------------------------- */

/** Why an SVG upload must be refused, or null if it looks safe. SVGs are only ever used through <img>, but we refuse anything active anyway. */
function svg_unsafe_reason(string $svg): ?string {
    if (strlen($svg) > 2 * 1024 * 1024) return 'The SVG file is too large (max 2 MB).';
    $bad = [
        '~<\s*script~i', '~<\s*foreignObject~i', '~<\s*(iframe|embed|object|audio|video|canvas)\b~i', '~<!ENTITY~i',
        '~[\s"\']on[a-z]+\s*=~i', '~javascript\s*:~i', '~data\s*:\s*(text|application)/~i',
        '~(xlink:)?href\s*=\s*["\']\s*(?!#|data:image/)~i', '~@import~i', '~url\(\s*["\']?\s*(https?:)?//~i',
    ];
    foreach ($bad as $re) {
        if (preg_match($re, $svg)) return 'That SVG contains scripts or external links, which are not allowed. Export a plain SVG, or use a PNG.';
    }
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($svg, 'SimpleXMLElement', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$xml || strtolower($xml->getName()) !== 'svg') return 'That file is not a valid SVG image.';
    return null;
}

/* ---- upload handling ---------------------------------------------------- */

/**
 * Validates and stores one branding image from $_FILES[$field].
 *
 * @param string   $kind      short label used in the file name (logo, favicon, banner…)
 * @param string[] $formats   allowed types: jpg png gif webp svg
 * @param int      $maxSide   if > 0, JPG/PNG larger than this (longest side, px) are scaled down
 * @return string|null URL of the stored file, or null when nothing was uploaded
 * @throws RuntimeException with a message that is fine to show the admin
 */
function brand_upload(string $field, string $kind, array $formats, int $maxSide = 0): ?string {
    if (empty($_FILES[$field]) || is_array($_FILES[$field]['error'] ?? null)) return null;
    $f = $_FILES[$field];
    if ($f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('That file is too large (max ' . (int) (BRAND_MAX_UPLOAD_BYTES / 1048576) . ' MB).');
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('The upload did not finish (error ' . (int) $f['error'] . '). Please try again.');
    // Branding images are resized down to $maxSide right below, so the raw file (often a
    // straight-from-camera/phone photo) is allowed to be considerably bigger than the product-photo
    // cap (MAX_UPLOAD_BYTES) — it never ends up that large once it's actually saved.
    if ($f['size'] > BRAND_MAX_UPLOAD_BYTES) throw new RuntimeException('That file is too large (max ' . (int) (BRAND_MAX_UPLOAD_BYTES / 1048576) . ' MB — try a smaller photo or crop/compress it first).');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('The upload could not be verified. Please try again.');

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = (string) finfo_file($finfo, $f['tmp_name']);
    finfo_close($finfo);

    $raster = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext = null; $info = null; $labels = strtoupper(implode(', ', $formats));
    if (isset($raster[$mime]) && in_array($raster[$mime], $formats, true)) {
        $ext = $raster[$mime];
        $info = @getimagesize($f['tmp_name']);
        if (!$info) throw new RuntimeException('That image could not be read. Try saving it again as ' . $labels . '.');
        if ($info[0] * $info[1] > 30000000) throw new RuntimeException('That image has too many pixels (' . $info[0] . '×' . $info[1] . '). Please resize it below 5000 px wide.');
    } elseif (in_array('svg', $formats, true) && in_array($mime, ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true)
              && preg_match('~<svg[\s>]~i', (string) file_get_contents($f['tmp_name'], false, null, 0, 8192))) {
        $svg = (string) file_get_contents($f['tmp_name']);
        if ($why = svg_unsafe_reason($svg)) throw new RuntimeException($why);
        $ext = 'svg';
    } else {
        throw new RuntimeException('Unsupported file type. Please upload ' . $labels . '.');
    }

    [$dir, $prefix] = brand_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException('The uploads folder is not writable.');
    $name = 'brand-' . $kind . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . '/' . $name;

    $done = false;
    if ($maxSide > 0 && $info && in_array($ext, ['jpg', 'png'], true) && max($info[0], $info[1]) > $maxSide && function_exists('imagecreatefromstring')) {
        $img = gd_load($f['tmp_name']);
        if ($img) {
            $scale = $maxSide / max($info[0], $info[1]);
            $out = gd_canvas((int) round($info[0] * $scale), (int) round($info[1] * $scale), $ext === 'png' ? null : [255, 255, 255]);
            imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), imagesx($img), imagesy($img));
            $done = $ext === 'png' ? imagepng($out, $dest, 6) : imagejpeg($out, $dest, 88);
        }
    }
    if (!$done && !move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('Could not save the uploaded file.');
    @chmod($dest, 0644);
    return $prefix . '/' . $name;
}

/* ---- image drawing (GD) ------------------------------------------------- */

function gd_available(): bool { return function_exists('imagecreatetruecolor') && function_exists('imagecreatefromstring'); }

/** Loads a JPG/PNG/GIF/WebP as a true-colour image (alpha kept), or null. */
function gd_load(string $path): ?GdImage {
    $data = @file_get_contents($path);
    $img = $data !== false ? @imagecreatefromstring($data) : false;
    if (!$img) return null;
    if (!imageistruecolor($img)) imagepalettetotruecolor($img);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    return $img;
}

/** New blank canvas: filled with $bg [r,g,b], or fully transparent when $bg is null. */
function gd_canvas(int $w, int $h, ?array $bg): GdImage {
    $c = imagecreatetruecolor($w, $h);
    if ($bg === null) {
        imagealphablending($c, false);
        imagesavealpha($c, true);
        imagefill($c, 0, 0, imagecolorallocatealpha($c, 0, 0, 0, 127));
    } else {
        imagefill($c, 0, 0, imagecolorallocate($c, $bg[0], $bg[1], $bg[2]));
    }
    return $c;
}

/** Draws $src centred on a new $w×$h canvas, scaled to fit inside a box of ($boxW × $boxH) px. */
function gd_place(GdImage $src, int $w, int $h, ?array $bg, float $boxW, float $boxH): GdImage {
    $canvas = gd_canvas($w, $h, $bg);
    $sw = imagesx($src); $sh = imagesy($src);
    $scale = min($boxW / $sw, $boxH / $sh);
    $dw = max(1, (int) round($sw * $scale)); $dh = max(1, (int) round($sh * $scale));
    if ($bg !== null) imagealphablending($canvas, true);
    else imagealphablending($canvas, false);
    imagecopyresampled($canvas, $src, (int) (($w - $dw) / 2), (int) (($h - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
    return $canvas;
}

/** First existing raster file among the given setting keys (as a local path), or null. */
function brand_raster_source(array $keys): ?string {
    foreach ($keys as $k) {
        $u = brand_asset_url($k);
        if ($u && !is_svg_url($u)) return upload_local_path($u);
    }
    return null;
}

/**
 * Rebuilds everything derived from the uploaded images: square app icons
 * (browser tab, iPhone/Android home screen) and, when no banner was uploaded,
 * a 1200×630 link-preview card made from the logo. Old generated files are
 * removed. Safe to call any time; does nothing useful (and breaks nothing)
 * when there is no raster image or PHP has no GD.
 */
function brand_rebuild_derived(): void {
    $old = json_decode((string) get_setting('brand_generated', ''), true);
    if (is_array($old)) foreach ($old as $u) brand_delete_file($u);
    $new = [];

    if (gd_available()) {
        [$dir, $prefix] = brand_dir();
        $save = function (GdImage $img, string $key, string $label) use (&$new, $dir, $prefix): void {
            $name = 'brand-' . $label . '-' . bin2hex(random_bytes(4)) . '.png';
            if (@imagepng($img, $dir . '/' . $name, 6)) $new[$key] = $prefix . '/' . $name;
        };

        // Square icons from the favicon, else the logo. iOS/Android fill transparency with black, so those get a solid backdrop.
        if ($src = brand_raster_source(['brand_favicon', 'brand_logo'])) {
            if ($img = gd_load($src)) {
                $save(gd_place($img, 32, 32, null, 32, 32), 'i32', 'icon-32');
                foreach ([180 => 'i180', 192 => 'i192', 512 => 'i512'] as $px => $key) {
                    $save(gd_place($img, $px, $px, [255, 255, 255], $px * 0.72, $px * 0.72), $key, 'icon-' . $px);
                }
            }
        }

        // Link-preview card, only needed when there's no banner: the logo centred on a clean 1200×630 field.
        if (!brand_banner()) {
            $dark = brand_raster_source(['brand_logo_dark']);
            $srcPath = $dark ?: brand_raster_source(['brand_logo']);
            if ($srcPath && ($img = gd_load($srcPath))) {
                $bg = $dark ? [32, 41, 59] : [246, 243, 234];
                $save(gd_place($img, 1200, 630, $bg, 620, 300), 'share', 'share');
            }
        }
    }
    set_setting('brand_generated', json_encode($new));
}

/* ==========================================================================
   What the browser / link previews / phones pick up
   ========================================================================== */

/** Icon for a size, generated from the logo/favicon when there is one, else the built-in default. */
function brand_icon_url(int $size): string {
    if ($g = brand_generated('i' . $size)) return $g;
    return match ($size) { 32 => '/assets/img/favicon-32.png', 180 => '/assets/img/apple-touch-icon.png', default => '/assets/img/icon-' . $size . '.png' };
}

/** <link> tags: favicon, iPhone icon, web-app manifest. */
function brand_head_icons(): string {
    $fav = brand_favicon() ?: brand_logo();
    $h = '';
    if ($fav && is_svg_url($fav)) {
        $h .= '<link rel="icon" type="image/svg+xml" href="' . e($fav) . '">' . "\n";
        $h .= '<link rel="icon" type="image/png" sizes="32x32" href="' . e(brand_icon_url(32)) . '">' . "\n";
    } elseif ($fav) {
        $h .= '<link rel="icon" type="image/png" sizes="32x32" href="' . e(brand_generated('i32') ?: $fav) . '">' . "\n";
    } else {
        $h .= '<link rel="icon" type="image/svg+xml" href="/assets/img/favicon.svg">' . "\n";
        $h .= '<link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png">' . "\n";
    }
    $h .= '<link rel="apple-touch-icon" href="' . e(brand_icon_url(180)) . '">' . "\n";
    $h .= '<link rel="manifest" href="/manifest.webmanifest">' . "\n";
    return $h;
}

/**
 * The image used when a link is shared: the uploaded banner, else a card made
 * from the logo, else the logo itself, else the built-in default.
 * @return array{url:string, w:?int, h:?int, alt:string}
 */
function share_image(): array {
    $u = brand_banner() ?: brand_generated('share');
    if (!$u) { $logo = brand_logo(); $u = ($logo && !is_svg_url($logo)) ? $logo : '/assets/img/og-default.png'; }
    $d = image_dims($u);
    return ['url' => abs_url($u), 'w' => $d[0] ?? null, 'h' => $d[1] ?? null, 'alt' => store_name()];
}

/** Logo (raster only — mail apps don't draw SVG) as an absolute URL for emails, or null. Also null on a private/local address. */
function brand_logo_email_url(): ?string {
    $l = brand_logo();
    if (!$l || is_svg_url($l) || public_url_status()['local']) return null;
    return abs_url($l);
}

/** Cuts text to $n characters at a word boundary, for meta descriptions. */
function meta_trim(string $s, int $n = 200): string {
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)));
    if (mb_strlen($s) <= $n) return $s;
    $cut = mb_substr($s, 0, $n - 1);
    $sp = mb_strrpos($cut, ' ');
    return rtrim($sp !== false && $sp > $n * 0.6 ? mb_substr($cut, 0, $sp) : $cut, " ,;:-—") . '…';
}

/**
 * Inner markup of the brand link: the uploaded logo (or the round mark + name).
 * $ctx: 'header' sits on the page colour (adapts to day/night); 'footer',
 * 'drawer' and 'admin' sit on the dark theme colour.
 */
function brand_inner(string $ctx = 'header'): string {
    $name = store_name();
    $light = brand_logo();
    if (!$light) {
        return '<span class="mark" aria-hidden="true">' . e(brand_initial()) . '</span><span class="brand-name">' . e($name) . '</span>';
    }
    $dark = brand_logo_dark();
    $showName = get_setting('brand_logo_show_name', '0') === '1';
    $alt = $showName ? '' : $name;
    $img = function (string $src, string $cls) use ($alt): string {
        $d = image_dims($src);
        return '<img class="brand-logo ' . $cls . '" src="' . e($src) . '" alt="' . e($alt) . '"' . ($d ? ' width="' . $d[0] . '" height="' . $d[1] . '"' : '') . ' decoding="async">';
    };
    if ($ctx === 'header') {
        $h = $dark ? $img($light, 'logo-l') . $img($dark, 'logo-d') : $img($light, 'logo-l plate-in-dark');
    } else {
        $h = $img($dark ?: $light, $dark ? 'logo-d' : 'logo-l on-plate');
    }
    return $h . ($showName ? '<span class="brand-name">' . e($name) . '</span>' : '');
}

/* ==========================================================================
   <head> metadata: title, description, canonical, robots, Open Graph, Twitter,
   structured data. Pages set $pageTitle; product.php also sets $seo (see there).
   ========================================================================== */

const NOINDEX_PAGES = ['cart.php', 'checkout.php', 'login.php', 'register.php', 'account.php', 'addresses.php', 'orders.php', 'order-detail.php',
    'order-success.php', 'wishlist.php', 'verify-email.php', 'resend-verification.php', 'invoice.php', '404.php'];

/** The page's own address without tracking junk (only the params that change what the page shows). */
function canonical_url(): string {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($path === '/index.php') $path = '/';
    // Product/category slugs are part of the pretty path itself (see product_url()/category_url()) —
    // $_GET['slug'] is still set internally (nginx passes it to the script as a query string), but it
    // must NOT be re-appended here or the canonical URL would show both, e.g. /product/x?slug=x.
    $keep = [];
    if ((int) ($_GET['page'] ?? 1) > 1) $keep['page'] = (int) $_GET['page'];
    return abs_url($path . ($keep ? '?' . http_build_query($keep) : ''));
}

function render_head_meta(): string {
    $s = store_info();
    $seo = $GLOBALS['seo'] ?? [];
    $pageTitle = (string) ($GLOBALS['pageTitle'] ?? '');
    $isProduct = ($seo['type'] ?? '') === 'product';
    $isHome = !empty($seo['home']);
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');

    // Browser tab / search-result title.
    if ($isHome) $title = $s['tagline'] !== '' ? $s['name'] . ' — ' . $s['tagline'] : $s['name'];
    elseif ($pageTitle !== '') $title = $pageTitle . ' — ' . $s['name'];
    else $title = $s['name'];

    // What a shared link shows: product pages describe the product, every other page describes the site.
    $share = share_image();
    if ($isProduct) {
        $ogTitle = (string) $seo['title'];
        $desc = (string) $seo['description'];
        if (!empty($seo['image'])) {
            $d = image_dims($seo['image']);
            $share = ['url' => abs_url($seo['image']), 'w' => $d[0] ?? null, 'h' => $d[1] ?? null, 'alt' => $ogTitle];
        }
    } else {
        $ogTitle = $s['name'];
        $desc = $s['description'];
    }
    // Owner-written title / description for an editable page (Admin → Pages).
    $pm = $GLOBALS['page_meta'] ?? [];
    if (!$isProduct && !$isHome) {
        if (!empty($pm['title'])) { $title = $pm['title']; $ogTitle = $pm['title']; }
        if (!empty($pm['description'])) $desc = $pm['description'];
    }
    $desc = meta_trim($desc, 300);
    $url = canonical_url();

    $status = http_response_code();
    $robots = null;
    if (($status !== false && $status >= 400) || in_array($script, NOINDEX_PAGES, true) || !empty($seo['noindex'])) $robots = 'noindex, nofollow';
    elseif ($script === 'search.php') $robots = 'noindex, follow';

    $m = fn (string $attr, string $name, string $content) => '<meta ' . $attr . '="' . e($name) . '" content="' . e($content) . '">' . "\n";
    $h = '<title>' . e($title) . "</title>\n";
    $h .= $m('name', 'description', $desc);
    if ($robots) $h .= $m('name', 'robots', $robots);
    $__ads = ads_settings();
    if ($__ads['client'] !== '' && preg_match('/^ca-pub-\d{8,20}$/', $__ads['client'])) $h .= $m('name', 'google-adsense-account', $__ads['client']);
    $h .= '<link rel="canonical" href="' . e($url) . '">' . "\n";

    // Open Graph (Facebook, WhatsApp, Messenger, LinkedIn, Telegram…)
    $h .= $m('property', 'og:type', $isProduct ? 'product' : 'website');
    $h .= $m('property', 'og:site_name', $s['name']);
    $h .= $m('property', 'og:locale', 'en_US');
    $h .= $m('property', 'og:title', $ogTitle);
    $h .= $m('property', 'og:description', $desc);
    $h .= $m('property', 'og:url', $url);
    $h .= $m('property', 'og:image', $share['url']);
    if (str_starts_with($share['url'], 'https://')) $h .= $m('property', 'og:image:secure_url', $share['url']);
    if ($share['w'] && $share['h']) { $h .= $m('property', 'og:image:width', (string) $share['w']) . $m('property', 'og:image:height', (string) $share['h']); }
    $h .= $m('property', 'og:image:alt', $share['alt']);
    if ($isProduct) {
        $h .= $m('property', 'product:price:amount', number_format((float) $seo['price'], 2, '.', ''));
        $h .= $m('property', 'product:price:currency', store_currency_code());
        $h .= $m('property', 'product:availability', !empty($seo['in_stock']) ? 'in stock' : 'out of stock');
    }

    // Twitter / X card
    $h .= $m('name', 'twitter:card', 'summary_large_image');
    $h .= $m('name', 'twitter:title', $ogTitle);
    $h .= $m('name', 'twitter:description', $desc);
    $h .= $m('name', 'twitter:image', $share['url']);
    $h .= $m('name', 'twitter:image:alt', $share['alt']);

    // Structured data for search engines
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
    $ld = [];
    if ($isProduct) {
        $imgs = array_map('abs_url', array_values(array_filter((array) ($seo['images'] ?? []))));
        $ld[] = array_filter([
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $seo['title'], 'description' => $desc,
            'image' => $imgs ?: [$share['url']], 'sku' => $seo['sku'] ?? null, 'category' => $seo['category'] ?? null,
            'brand' => ['@type' => 'Brand', 'name' => $s['name']],
            'aggregateRating' => (!empty($seo['review_count']) && !empty($seo['rating']))
                ? ['@type' => 'AggregateRating', 'ratingValue' => number_format((float) $seo['rating'], 1, '.', ''), 'reviewCount' => (int) $seo['review_count'], 'bestRating' => 5, 'worstRating' => 1] : null,
            'offers' => ['@type' => 'Offer', 'url' => $url, 'priceCurrency' => store_currency_code(), 'price' => number_format((float) $seo['price'], 2, '.', ''),
                'availability' => 'https://schema.org/' . (!empty($seo['in_stock']) ? 'InStock' : 'OutOfStock'), 'itemCondition' => 'https://schema.org/NewCondition'],
        ], fn ($v) => $v !== null && $v !== '');
    }
    if ($isHome) {
        $logo = brand_logo();
        $org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $s['name'], 'url' => abs_url('/'), 'description' => $desc];
        if ($logo && !is_svg_url($logo)) $org['logo'] = abs_url($logo);
        if ($s['email'] !== '') $org['email'] = $s['email'];
        if ($ph = store_phones()) $org['telephone'] = count($ph) === 1 ? $ph[0] : $ph;
        if ($s['address'] !== '') $org['address'] = str_replace("\n", ', ', $s['address']);
        if ($same = array_values(array_map(fn ($x) => $x['url'], array_diff_key(store_socials(), ['messenger' => 1, 'whatsapp' => 1, 'signal' => 1])))) $org['sameAs'] = $same;
        $ld[] = $org;
        $ld[] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $s['name'], 'url' => abs_url('/'),
            'potentialAction' => ['@type' => 'SearchAction', 'target' => abs_url('/search?q={search_term_string}'), 'query-input' => 'required name=search_term_string']];
    }
    foreach ($ld as $obj) $h .= '<script type="application/ld+json">' . json_encode($obj, $flags) . "</script>\n";
    return $h;
}

/** "Phone: … · Address: …" for the Contact section of legal pages. Empty when neither is set. */
function store_contact_extra_html(): string {
    $s = store_info();
    $bits = [];
    if ($ph = store_phones()) $bits[] = 'Phone: ' . implode(' / ', array_map(fn ($p) => '<a href="' . e(tel_href($p)) . '">' . e($p) . '</a>', $ph));
    if ($ad = store_addresses()) $bits[] = (count($ad) > 1 ? 'Addresses: ' : 'Address: ') . implode(' | ', array_map(fn ($a) => contact_label_html($a['label']) . e(str_replace("\n", ', ', $a['text'])) . map_link_html($a['map']), $ad));
    if (count($em = store_emails()) > 1) $bits[] = 'Email: ' . implode(' / ', array_map(fn ($m) => '<a href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>', $em));
    return $bits ? '<p>' . implode(' · ', $bits) . '</p>' : '';
}

/** What a shared product link says: its short description, else the start of the long one, else its name. */
function product_share_description(array $p): string {
    foreach (['short_desc', 'description'] as $k) {
        $d = meta_trim((string) ($p[$k] ?? ''), 200);
        if ($d !== '') return $d;
    }
    return (string) $p['name'];
}
