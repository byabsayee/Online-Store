<?php
/**
 * Admin-side helpers for saving a product's colors, sizes and per-combination
 * stock, plus safe handling of uploaded files. Kept out of the admin folder
 * so nginx never serves it directly.
 */

/** Accepts only paths our own uploader could have produced. */
function valid_upload_path(?string $path): ?string {
    $path = trim((string) $path);
    return preg_match('~^' . preg_quote(UPLOAD_URL, '~') . '/[a-f0-9]{24}\.(jpg|png|webp|gif)$~', $path) ? $path : null;
}

/** Is this uploaded file still referenced anywhere in the database? */
function upload_in_use(string $path): bool {
    $checks = [
        'SELECT 1 FROM products WHERE image_main = ? LIMIT 1',
        'SELECT 1 FROM product_images WHERE image_path = ? LIMIT 1',
        'SELECT 1 FROM product_options WHERE image = ? LIMIT 1',
        'SELECT 1 FROM product_customizations WHERE image = ? LIMIT 1',
        'SELECT 1 FROM product_option_images WHERE image_path = ? LIMIT 1',
        'SELECT 1 FROM categories WHERE image = ? LIMIT 1',
    ];
    foreach ($checks as $sql) {
        $s = db()->prepare($sql);
        $s->execute([$path]);
        if ($s->fetchColumn()) return true;
    }
    return false;
}

/** Deletes an uploaded file once nothing points at it any more. */
function delete_upload_if_unused(?string $path): void {
    $path = valid_upload_path($path);
    if ($path && !upload_in_use($path)) delete_upload_file($path);
}

/** Like handle_product_image_upload(), for one slot of a `name[]` multi-input. */
function handle_indexed_image_upload(string $field, int $i): ?string {
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name']) || !isset($_FILES[$field]['error'][$i])) return null;
    if ($_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) return null;
    $_FILES['__slot'] = [
        'name' => $_FILES[$field]['name'][$i], 'type' => $_FILES[$field]['type'][$i], 'tmp_name' => $_FILES[$field]['tmp_name'][$i],
        'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i],
    ];
    return handle_product_image_upload('__slot');
}

/** Several photos for one option row: reads `$field[<rid>][]` from $_FILES. Returns the stored paths. */
function handle_nested_image_uploads(string $field, string $rid): array {
    $out = [];
    if ($rid === '' || empty($_FILES[$field]['name'][$rid]) || !is_array($_FILES[$field]['name'][$rid])) return $out;
    foreach (array_keys($_FILES[$field]['name'][$rid]) as $j) {
        if (($_FILES[$field]['error'][$rid][$j] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $_FILES['__slot'] = [
            'name' => $_FILES[$field]['name'][$rid][$j], 'type' => $_FILES[$field]['type'][$rid][$j], 'tmp_name' => $_FILES[$field]['tmp_name'][$rid][$j],
            'error' => $_FILES[$field]['error'][$rid][$j], 'size' => $_FILES[$field]['size'][$rid][$j],
        ];
        $p = handle_product_image_upload('__slot');
        if ($p) $out[] = $p;
    }
    return $out;
}

/** The extra photos of one option row: the ones kept (hidden inputs) plus any newly chosen files. */
function parse_option_extra_photos(string $kind, $index): array {
    $rid = preg_replace('/[^a-z0-9]/i', '', (string) ($_POST[$kind . '_rid'][$index] ?? ''));
    $keep = [];
    foreach ((array) ($_POST[$kind . '_extra_existing'][$rid] ?? []) as $path) { $v = valid_upload_path($path); if ($v) $keep[] = $v; }
    return array_values(array_unique(array_merge($keep, handle_nested_image_uploads($kind . '_extra', $rid))));
}

/** Quantity-discount tiers: qd_min[] / qd_type[] / qd_val[]. */
function parse_qty_tiers(array &$errors): array {
    $out = []; $seen = [];
    foreach ((array) ($_POST['qd_min'] ?? []) as $i => $min) {
        $min = (int) $min; $val = round((float) ($_POST['qd_val'][$i] ?? 0), 2);
        $type = (($_POST['qd_type'][$i] ?? '') === 'fixed') ? 'fixed' : 'percent';
        if ($min === 0 && $val == 0) continue; // an untouched row
        if ($min < 2) { $errors[] = 'Bulk discount: the quantity must be 2 or more.'; continue; }
        if ($val <= 0) { $errors[] = 'Bulk discount for ' . $min . '+ items: enter an amount above zero.'; continue; }
        if ($type === 'percent' && $val > 90) { $errors[] = 'Bulk discount for ' . $min . '+ items: a percentage can be at most 90.'; continue; }
        if (isset($seen[$min])) { $errors[] = 'Bulk discount: ' . $min . ' items is listed twice.'; continue; }
        $seen[$min] = true;
        $out[] = ['min_qty' => $min, 'type' => $type, 'value' => $val];
    }
    usort($out, fn ($a, $b) => $a['min_qty'] <=> $b['min_qty']);
    return $out;
}

function save_product_qty_tiers(PDO $pdo, int $productId, array $tiers): void {
    $pdo->prepare('DELETE FROM product_qty_discounts WHERE product_id = ?')->execute([$productId]);
    $ins = $pdo->prepare('INSERT INTO product_qty_discounts (product_id, min_qty, type, value) VALUES (?,?,?,?)');
    foreach ($tiers as $t) $ins->execute([$productId, $t['min_qty'], $t['type'], $t['value']]);
}

/** Saves every option's extra photos and drops the ones of removed options. */
function save_all_option_extras(PDO $pdo, int $productId, array $parsed): void {
    $dropped = []; $keep = ['color' => [], 'size' => [], 'custom' => []];
    foreach (['color' => 'colors', 'size' => 'sizes', 'custom' => 'customs'] as $kind => $key) {
        foreach ($parsed[$key] as $o) {
            $keep[$kind][mb_strtolower($o['name'])] = true;
            $dropped = array_merge($dropped, save_option_extra_images($pdo, $productId, $kind, $o['name'], $o['extra'] ?? []));
        }
    }
    $dropped = array_merge($dropped, prune_option_extra_images($pdo, $productId, $keep));
    foreach (array_unique($dropped) as $img) delete_upload_if_unused($img);
}

function int_or_null($v): ?int {
    $v = trim((string) $v);
    return $v !== '' && is_numeric($v) && (int) $v >= 0 ? (int) $v : null;
}

/**
 * Reads the color[] / size[] option rows from the submitted form (and stores
 * any newly chosen photos). Returns ['colors' => [...], 'sizes' => [...]].
 */
function parse_option_posts(array &$errors): array {
    $out = ['colors' => [], 'sizes' => [], 'customs' => []];
    $money = fn ($v) => max(-999999.99, min(999999.99, round((float) $v, 2)));

    $seen = [];
    foreach (($_POST['color_name'] ?? []) as $i => $name) {
        $name = mb_substr(trim((string) $name), 0, 60);
        if ($name === '') continue;
        if (isset($seen[mb_strtolower($name)])) { $errors[] = 'Color "' . $name . '" is listed twice.'; continue; }
        $seen[mb_strtolower($name)] = true;
        $swatch = trim((string) ($_POST['color_swatch'][$i] ?? ''));
        $image = handle_indexed_image_upload('color_image', (int) $i) ?? valid_upload_path($_POST['color_image_existing'][$i] ?? '');
        $out['colors'][] = ['name' => $name, 'swatch' => preg_match('/^#[0-9a-fA-F]{6}$/', $swatch) ? strtolower($swatch) : null, 'image' => $image,
            'price_delta' => $money($_POST['color_delta'][$i] ?? 0), 'extra' => parse_option_extra_photos('color', $i)];
    }

    $seen = [];
    foreach (($_POST['size_name'] ?? []) as $i => $name) {
        $name = mb_substr(trim((string) $name), 0, 60);
        if ($name === '') continue;
        if (isset($seen[mb_strtolower($name)])) { $errors[] = 'Size "' . $name . '" is listed twice.'; continue; }
        $seen[mb_strtolower($name)] = true;
        $image = handle_indexed_image_upload('size_image', (int) $i) ?? valid_upload_path($_POST['size_image_existing'][$i] ?? '');
        $weight = int_or_null($_POST['size_weight'][$i] ?? '');
        $out['sizes'][] = [
            'name' => $name, 'image' => $image, 'weight_grams' => $weight && $weight > 0 ? $weight : null,
            'height_mm' => int_or_null($_POST['size_h'][$i] ?? ''), 'width_mm' => int_or_null($_POST['size_w'][$i] ?? ''), 'depth_mm' => int_or_null($_POST['size_d'][$i] ?? ''),
            'price_delta' => $money($_POST['size_delta'][$i] ?? 0), 'extra' => parse_option_extra_photos('size', $i),
        ];
    }

    // Customization choices (engraving, stitching…): a name, an optional note, an optional extra price and photo.
    $seen = [];
    foreach (($_POST['custom_name'] ?? []) as $i => $name) {
        $name = mb_substr(trim((string) $name), 0, 80);
        if ($name === '') continue;
        if (isset($seen[mb_strtolower($name)])) { $errors[] = 'Customization "' . $name . '" is listed twice.'; continue; }
        $seen[mb_strtolower($name)] = true;
        $delta = $money($_POST['custom_delta'][$i] ?? 0);
        if ($delta < 0) { $errors[] = 'Customization "' . $name . '": the added amount cannot be negative.'; $delta = 0; }
        $image = handle_indexed_image_upload('custom_image', (int) $i) ?? valid_upload_path($_POST['custom_image_existing'][$i] ?? '');
        $out['customs'][] = ['name' => $name, 'note' => mb_substr(trim((string) ($_POST['custom_note'][$i] ?? '')), 0, 255), 'price_delta' => $delta, 'image' => $image, 'extra' => parse_option_extra_photos('custom', $i)];
    }
    return $out;
}

/**
 * Turns the submitted per-combination rows into the full expected list:
 * every color × size that should exist, with the entered SKU/price/stock (or
 * zero-stock defaults for anything not submitted).
 */
function expected_combos(array $colors, array $sizes, array $submitted): array {
    $cNames = array_column($colors, 'name');
    $sNames = array_column($sizes, 'name');
    $canon = function (array $names, string $v): ?string {
        foreach ($names as $n) if (mb_strtolower($n) === mb_strtolower(trim($v))) return $n;
        return null;
    };
    $bySubmitted = [];
    foreach ($submitted as $row) {
        $c = $cNames ? $canon($cNames, $row['color'] ?? '') : '';
        $s = $sNames ? $canon($sNames, $row['size'] ?? '') : '';
        if (($cNames && $c === null) || ($sNames && $s === null)) continue;
        $bySubmitted[($c ?? '') . "\0" . ($s ?? '')] ??= $row;
    }
    $list = [];
    foreach ($cNames ?: [''] as $c) {
        foreach ($sNames ?: [''] as $s) {
            if ($c === '' && $s === '') continue;
            $row = $bySubmitted[$c . "\0" . $s] ?? [];
            $list[] = [
                'id' => (int) ($row['id'] ?? 0), 'color' => $c !== '' ? $c : null, 'size' => $s !== '' ? $s : null,
                'sku' => trim((string) ($row['sku'] ?? '')) ?: null,
                'price_delta' => round((float) ($row['delta'] ?? 0), 2),
                'stock' => max(0, (int) ($row['stock'] ?? 0)),
                'is_active' => array_key_exists('active', $row) ? (int) !empty($row['active']) : 1,
            ];
        }
    }
    return $list;
}

/**
 * Makes the database match the submitted options and combinations.
 * Returns the total stock across active combinations (or null if the product
 * has no variants, in which case the product's own stock applies).
 */
function save_product_variants(PDO $pdo, int $productId, array $colors, array $sizes, array $combos): ?int {
    // --- options: upsert by name, drop the rest
    $existing = [];
    $stmt = $pdo->prepare('SELECT id, kind, name, image FROM product_options WHERE product_id = ?');
    $stmt->execute([$productId]);
    foreach ($stmt->fetchAll() as $o) $existing[$o['kind']][mb_strtolower($o['name'])] = $o;

    $oldImages = []; $keep = [];
    $upsert = $pdo->prepare(
        'INSERT INTO product_options (product_id, kind, name, swatch, image, weight_grams, height_mm, width_mm, depth_mm, price_delta, sort_order)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE swatch = VALUES(swatch), image = VALUES(image), weight_grams = VALUES(weight_grams),
           height_mm = VALUES(height_mm), width_mm = VALUES(width_mm), depth_mm = VALUES(depth_mm), price_delta = VALUES(price_delta), sort_order = VALUES(sort_order)'
    );
    foreach (['color' => $colors, 'size' => $sizes] as $kind => $list) {
        foreach ($list as $i => $o) {
            $prev = $existing[$kind][mb_strtolower($o['name'])] ?? null;
            if ($prev && $prev['image'] && $prev['image'] !== ($o['image'] ?? null)) $oldImages[] = $prev['image'];
            $upsert->execute([$productId, $kind, $o['name'], $o['swatch'] ?? null, $o['image'] ?? null,
                $o['weight_grams'] ?? null, $o['height_mm'] ?? null, $o['width_mm'] ?? null, $o['depth_mm'] ?? null, (float) ($o['price_delta'] ?? 0), $i]);
            $keep[$kind][mb_strtolower($o['name'])] = true;
        }
    }
    foreach ($existing as $kind => $rows) {
        foreach ($rows as $key => $o) {
            if (!isset($keep[$kind][$key])) {
                $pdo->prepare('DELETE FROM product_options WHERE id = ?')->execute([$o['id']]);
                if ($o['image']) $oldImages[] = $o['image'];
            }
        }
    }

    // --- combinations
    $existingVariants = $pdo->prepare('SELECT id FROM product_variants WHERE product_id = ?');
    $existingVariants->execute([$productId]);
    $existingIds = array_map('intval', array_column($existingVariants->fetchAll(), 'id'));
    $keptIds = [];
    $upd = $pdo->prepare('UPDATE product_variants SET color=?, size=?, sku=?, price_delta=?, stock=?, is_active=?, sort_order=? WHERE id=? AND product_id=?');
    $ins = $pdo->prepare('INSERT INTO product_variants (product_id, color, size, sku, price_delta, stock, is_active, sort_order) VALUES (?,?,?,?,?,?,?,?)');
    $total = 0;
    foreach ($combos as $i => $c) {
        if ($c['id'] && in_array($c['id'], $existingIds, true) && !isset($keptIds[$c['id']])) {
            $upd->execute([$c['color'], $c['size'], $c['sku'], $c['price_delta'], $c['stock'], $c['is_active'], $i, $c['id'], $productId]);
            $keptIds[$c['id']] = true;
        } else {
            // Same color/size as an unclaimed existing row? Reuse it (keeps order history links).
            $match = $pdo->prepare('SELECT id FROM product_variants WHERE product_id = ? AND color <=> ? AND size <=> ?');
            $match->execute([$productId, $c['color'], $c['size']]);
            $mid = 0;
            foreach ($match->fetchAll() as $m) { if (!isset($keptIds[(int) $m['id']])) { $mid = (int) $m['id']; break; } }
            if ($mid) {
                $upd->execute([$c['color'], $c['size'], $c['sku'], $c['price_delta'], $c['stock'], $c['is_active'], $i, $mid, $productId]);
                $keptIds[$mid] = true;
            } else {
                $ins->execute([$productId, $c['color'], $c['size'], $c['sku'], $c['price_delta'], $c['stock'], $c['is_active'], $i]);
                $keptIds[(int) $pdo->lastInsertId()] = true;
            }
        }
        if ($c['is_active']) $total += $c['stock'];
    }
    foreach ($existingIds as $id) {
        if (!isset($keptIds[$id])) $pdo->prepare('DELETE FROM product_variants WHERE id = ? AND product_id = ?')->execute([$id, $productId]);
    }

    foreach (array_unique($oldImages) as $img) delete_upload_if_unused($img);
    return $combos ? $total : null;
}

/** Shape the variant editor's JS needs, from the database. */
function variant_editor_data(int $productId): array {
    $opts = product_options_for($productId);
    $ex = option_extra_images_for($productId);
    return [
        'colors' => array_map(fn ($o) => ['name' => $o['name'], 'swatch' => $o['swatch'] ?? null, 'image' => $o['image'] ?? null, 'delta' => (float) ($o['price_delta'] ?? 0), 'extra' => $ex['color'][$o['name']] ?? []], $opts['color']),
        'sizes' => array_map(fn ($o) => ['name' => $o['name'], 'image' => $o['image'] ?? null, 'extra' => $ex['size'][$o['name']] ?? [], 'delta' => (float) ($o['price_delta'] ?? 0), 'weight' => $o['weight_grams'] ?? null,
            'h' => $o['height_mm'] ?? null, 'w' => $o['width_mm'] ?? null, 'd' => $o['depth_mm'] ?? null], $opts['size']),
        'combos' => array_map(fn ($v) => ['id' => (int) $v['id'], 'color' => $v['color'], 'size' => $v['size'], 'sku' => $v['sku'],
            'delta' => (float) $v['price_delta'], 'stock' => (int) $v['stock'], 'active' => (int) $v['is_active']], product_variants_for($productId, false)),
        'customs' => array_map(fn ($c) => ['name' => $c['name'], 'note' => $c['note'] ?? '', 'delta' => (float) $c['price_delta'], 'image' => $c['image'] ?? null, 'extra' => $ex['custom'][$c['name']] ?? []], product_customizations_for($productId, false)),
    ];
}

/** Same shape, rebuilt from a failed form submission so nothing the admin typed is lost. */
function variant_editor_data_from_post(array $parsed, array $submittedCombos): array {
    return [
        'colors' => array_map(fn ($o) => ['name' => $o['name'], 'swatch' => $o['swatch'], 'image' => $o['image'], 'delta' => $o['price_delta'], 'extra' => $o['extra'] ?? []], $parsed['colors']),
        'customs' => array_map(fn ($c) => ['name' => $c['name'], 'note' => $c['note'], 'delta' => $c['price_delta'], 'image' => $c['image'], 'extra' => $c['extra'] ?? []], $parsed['customs'] ?? []),
        'sizes' => array_map(fn ($o) => ['name' => $o['name'], 'image' => $o['image'], 'extra' => $o['extra'] ?? [], 'delta' => $o['price_delta'], 'weight' => $o['weight_grams'], 'h' => $o['height_mm'], 'w' => $o['width_mm'], 'd' => $o['depth_mm']], $parsed['sizes']),
        'combos' => array_map(fn ($r) => ['id' => (int) ($r['id'] ?? 0), 'color' => ($r['color'] ?? '') !== '' ? $r['color'] : null, 'size' => ($r['size'] ?? '') !== '' ? $r['size'] : null,
            'sku' => $r['sku'] ?? '', 'delta' => (float) ($r['delta'] ?? 0), 'stock' => (int) ($r['stock'] ?? 0), 'active' => !empty($r['active']) ? 1 : 0], array_values($submittedCombos)),
    ];
}

/**
 * Makes the product's customization choices match the submitted list (upsert by name, drop the rest),
 * and removes photos nothing uses any more.
 */
function save_product_customizations(PDO $pdo, int $productId, array $customs): void {
    $stmt = $pdo->prepare('SELECT id, name, image FROM product_customizations WHERE product_id = ?');
    $stmt->execute([$productId]);
    $existing = [];
    foreach ($stmt->fetchAll() as $r) $existing[mb_strtolower($r['name'])] = $r;

    $oldImages = []; $keep = [];
    $upsert = $pdo->prepare(
        'INSERT INTO product_customizations (product_id, name, note, price_delta, image, is_active, sort_order) VALUES (?,?,?,?,?,1,?)
         ON DUPLICATE KEY UPDATE note = VALUES(note), price_delta = VALUES(price_delta), image = VALUES(image), is_active = 1, sort_order = VALUES(sort_order)'
    );
    foreach ($customs as $i => $c) {
        $prev = $existing[mb_strtolower($c['name'])] ?? null;
        if ($prev && $prev['image'] && $prev['image'] !== ($c['image'] ?? null)) $oldImages[] = $prev['image'];
        $upsert->execute([$productId, $c['name'], $c['note'] !== '' ? $c['note'] : null, (float) $c['price_delta'], $c['image'] ?? null, $i]);
        $keep[mb_strtolower($c['name'])] = true;
    }
    foreach ($existing as $key => $r) {
        if (isset($keep[$key])) continue;
        $pdo->prepare('DELETE FROM product_customizations WHERE id = ?')->execute([$r['id']]);
        if ($r['image']) $oldImages[] = $r['image'];
    }
    foreach (array_unique($oldImages) as $img) delete_upload_if_unused($img);
}

/** How many files the browser really delivered in this request (counts every slot with a file in it). */
function count_uploaded_files(): int {
    $n = 0;
    $walk = function ($err) use (&$walk, &$n): void {
        if (is_array($err)) { foreach ($err as $e) $walk($e); return; }
        if ((int) $err !== UPLOAD_ERR_NO_FILE) $n++;
    };
    foreach ($_FILES as $f) if (isset($f['error'])) $walk($f['error']);
    return $n;
}

/** Friendly message when the whole request was dropped for being bigger than the server allows. */
function upload_limit_message(): string {
    $lim = ini_get('post_max_size') ?: 'the server limit';
    return 'The photos were too large to send in one go (the server accepts up to ' . $lim . ' per save). Nothing was saved. Try fewer or smaller photos, then save again — you can add more photos in a second save.';
}

/** "256M" → bytes (for php.ini size values). */
function ini_bytes(string $v): int {
    $v = trim($v); $n = (int) $v;
    return match (strtoupper(substr($v, -1))) { 'G' => $n * 1073741824, 'M' => $n * 1048576, 'K' => $n * 1024, default => $n };
}
