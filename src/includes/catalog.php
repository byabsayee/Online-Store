<?php
/**
 * Catalog helpers added in migration 018: multi-category products, per-option photo galleries,
 * quantity discounts, cart-wide discount rules, sale badge, product-page info lines and the
 * shared filter / sort / paging logic of the product browsing pages.
 */

/* ------------------------------------------------------ categories --- */

/** Category ids a product is filed under (main category first). */
function product_category_ids(int $productId): array {
    $st = db()->prepare('SELECT pc.category_id FROM product_categories pc JOIN products p ON p.id = pc.product_id
                         WHERE pc.product_id = ? ORDER BY (pc.category_id = p.category_id) DESC, pc.sort_order, pc.category_id');
    $st->execute([$productId]);
    return array_map('intval', array_column($st->fetchAll(), 'category_id'));
}

/** Active categories of a product as rows (id, name, slug), main category first. */
function product_categories_for(int $productId): array {
    $st = db()->prepare('SELECT c.id, c.name, c.slug FROM product_categories pc
                         JOIN categories c ON c.id = pc.category_id AND c.is_active = 1
                         JOIN products p ON p.id = pc.product_id
                         WHERE pc.product_id = ? ORDER BY (pc.category_id = p.category_id) DESC, pc.sort_order, c.name');
    $st->execute([$productId]);
    return $st->fetchAll();
}

/** Makes a product's groups match $ids. The main category (products.category_id) is $mainId, or the first id. */
function save_product_categories(PDO $pdo, int $productId, array $ids, ?int $mainId): ?int {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id FROM categories WHERE id IN ($in)");
        $st->execute($ids);
        $valid = array_map('intval', array_column($st->fetchAll(), 'id'));
        $ids = array_values(array_filter($ids, fn ($i) => in_array($i, $valid, true)));
    }
    if ($mainId === null || !in_array($mainId, $ids, true)) $mainId = $ids[0] ?? null;
    $pdo->prepare('DELETE FROM product_categories WHERE product_id = ?')->execute([$productId]);
    $ins = $pdo->prepare('INSERT INTO product_categories (product_id, category_id, sort_order) VALUES (?,?,?)');
    foreach ($ids as $i => $cid) $ins->execute([$productId, $cid, $i]);
    $pdo->prepare('UPDATE products SET category_id = ? WHERE id = ?')->execute([$mainId, $productId]);
    return $mainId;
}

/** Keeps the group list in step when only the main category changed (accounting link, imports). */
function product_category_ensure(int $productId, ?int $categoryId): void {
    if (!$categoryId) return;
    db()->prepare('INSERT IGNORE INTO product_categories (product_id, category_id) VALUES (?,?)')->execute([$productId, $categoryId]);
}

/* ------------------------------------------- option (variant) photos --- */

/** Extra photos of each color / size / customization: ['color' => ['Red' => [paths…]], …]. */
function option_extra_images_for(int $productId): array {
    $st = db()->prepare('SELECT kind, owner_name, image_path FROM product_option_images WHERE product_id = ? ORDER BY sort_order, id');
    $st->execute([$productId]);
    $out = ['color' => [], 'size' => [], 'custom' => []];
    foreach ($st->fetchAll() as $r) $out[$r['kind']][$r['owner_name']][] = $r['image_path'];
    return $out;
}

/** Replaces one option's extra photos. Returns the paths that were dropped (to delete if unused). */
function save_option_extra_images(PDO $pdo, int $productId, string $kind, string $name, array $paths): array {
    $st = $pdo->prepare('SELECT image_path FROM product_option_images WHERE product_id = ? AND kind = ? AND owner_name = ?');
    $st->execute([$productId, $kind, $name]);
    $old = array_column($st->fetchAll(), 'image_path');
    $pdo->prepare('DELETE FROM product_option_images WHERE product_id = ? AND kind = ? AND owner_name = ?')->execute([$productId, $kind, $name]);
    $ins = $pdo->prepare('INSERT INTO product_option_images (product_id, kind, owner_name, image_path, sort_order) VALUES (?,?,?,?,?)');
    $paths = array_values(array_unique($paths));
    foreach ($paths as $i => $p) $ins->execute([$productId, $kind, $name, $p, $i]);
    return array_values(array_diff($old, $paths));
}

/** Removes the extra photos of options that no longer exist. Returns dropped paths. */
function prune_option_extra_images(PDO $pdo, int $productId, array $keepByKind): array {
    $st = $pdo->prepare('SELECT id, kind, owner_name, image_path FROM product_option_images WHERE product_id = ?');
    $st->execute([$productId]);
    $dropped = [];
    foreach ($st->fetchAll() as $r) {
        if (!isset($keepByKind[$r['kind']][mb_strtolower($r['owner_name'])])) {
            $pdo->prepare('DELETE FROM product_option_images WHERE id = ?')->execute([$r['id']]);
            $dropped[] = $r['image_path'];
        }
    }
    return $dropped;
}

/* -------------------------------------------------- sale badge etc. --- */

function shop_setting_int(string $key, int $default, int $min, int $max): int {
    $v = (int) get_setting($key, (string) $default);
    return max($min, min($max, $v ?: $default));
}

/** Percentage off for a product with a crossed-out price, or null. */
function sale_percent(array $p): ?int {
    $cmp = (float) ($p['compare_price'] ?? 0); $price = (float) ($p['price'] ?? 0);
    if ($cmp <= 0 || $cmp <= $price) return null;
    return max(1, (int) round(($cmp - $price) / $cmp * 100));
}

/** Text of the sale badge ("Sale" or "25% off", as chosen in Admin → Shop display); null when not on sale. */
function sale_badge_label(array $p): ?string {
    $pct = sale_percent($p);
    if ($pct === null) return null;
    if (get_setting('sale_badge_mode', 'text') === 'percent') return $pct . '% off';
    $t = trim((string) get_setting('sale_badge_text', ''));
    return $t !== '' ? $t : 'Sale';
}

/** Payment line of the product page: automatic from the active payment methods, custom text, or hidden (null). */
function product_payment_line(): ?string {
    $mode = get_setting('pp_payment_mode', 'auto');
    if ($mode === 'hide') return null;
    if ($mode === 'custom') { $t = trim((string) get_setting('pp_payment_text', '')); return $t !== '' ? $t : null; }
    try {
        $names = array_column(db()->query("SELECT name FROM payment_methods WHERE is_active = 1 ORDER BY (kind = 'cod') DESC, sort_order, id")->fetchAll(), 'name');
    } catch (Throwable $e) { $names = []; }
    return $names ? implode(', ', $names) : 'Cash on delivery';
}

/** Returns line of the product page, or null when hidden. */
function product_returns_line(): ?string {
    $mode = get_setting('pp_return_mode', 'days');
    if ($mode === 'hide') return null;
    if ($mode === 'none') return 'No returns';
    if ($mode === 'custom') { $t = trim((string) get_setting('pp_return_text', '')); return $t !== '' ? $t : null; }
    $d = shop_setting_int('pp_return_days', 7, 1, 365);
    return $d . '-day returns on unused items';
}

/* ------------------------------------------------ quantity discounts --- */

function product_qty_tiers(int $productId): array {
    $st = db()->prepare('SELECT min_qty, type, value FROM product_qty_discounts WHERE product_id = ? ORDER BY min_qty');
    $st->execute([$productId]);
    return array_map(fn ($r) => ['min_qty' => (int) $r['min_qty'], 'type' => $r['type'], 'value' => (float) $r['value']], $st->fetchAll());
}

function qty_tier_text(array $t): string {
    $off = $t['type'] === 'percent' ? rtrim(rtrim(number_format($t['value'], 2, '.', ''), '0'), '.') . '% off' : money($t['value']) . ' off';
    return 'Buy ' . $t['min_qty'] . '+ and get ' . $off . ' each';
}

/** Price of one unit after a tier's discount (never below 0.01). */
function qty_tier_unit_price(float $unit, array $t): float {
    $new = $t['type'] === 'percent' ? $unit * (1 - min(100, $t['value']) / 100) : $unit - $t['value'];
    return round(max(0.01, $new), 2);
}

/** The best tier a total quantity qualifies for, or null. $tiers must be sorted by min_qty. */
function qty_tier_for(array $tiers, int $qty): ?array {
    $best = null;
    foreach ($tiers as $t) if ($qty >= $t['min_qty']) $best = $t;
    return $best;
}

/** Tiers for several products at once: [productId => tiers]. */
function qty_tiers_for_products(array $productIds): array {
    $productIds = array_values(array_unique(array_map('intval', $productIds)));
    if (!$productIds) return [];
    $in = implode(',', array_fill(0, count($productIds), '?'));
    $st = db()->prepare("SELECT product_id, min_qty, type, value FROM product_qty_discounts WHERE product_id IN ($in) ORDER BY min_qty");
    $st->execute($productIds);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[(int) $r['product_id']][] = ['min_qty' => (int) $r['min_qty'], 'type' => $r['type'], 'value' => (float) $r['value']];
    return $out;
}

/** Applies quantity discounts to cart rows (same product across variants counts together). */
function apply_qty_discounts(array $rows): array {
    $byProduct = [];
    foreach ($rows as $r) $byProduct[(int) $r['product_id']] = ($byProduct[(int) $r['product_id']] ?? 0) + (int) $r['quantity'];
    $tiers = qty_tiers_for_products(array_keys($byProduct));
    foreach ($rows as &$r) {
        $r['list_price'] = $r['price'];
        $r['qty_discount_label'] = null;
        $t = isset($tiers[(int) $r['product_id']]) ? qty_tier_for($tiers[(int) $r['product_id']], $byProduct[(int) $r['product_id']]) : null;
        if ($t) {
            $r['price'] = qty_tier_unit_price((float) $r['price'], $t);
            $r['qty_discount_label'] = qty_tier_text($t);
        }
    }
    unset($r);
    return $rows;
}

/* ------------------------------------------- cart-wide discount rules --- */

function cart_rules_active(): array {
    static $rules = null;
    if ($rules === null) {
        try {
            $rules = db()->query('SELECT * FROM cart_discount_rules WHERE is_active = 1
                AND (starts_at IS NULL OR starts_at <= UTC_TIMESTAMP()) AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())
                ORDER BY min_qty, min_subtotal, id')->fetchAll();
        } catch (Throwable $e) { $rules = []; }
    }
    return $rules;
}

function cart_rule_reward_text(array $r): string {
    if ($r['reward'] === 'free_shipping') return 'free delivery';
    $v = rtrim(rtrim(number_format((float) $r['value'], 2, '.', ''), '0'), '.');
    return $r['reward'] === 'percent' ? $v . '% off your order' : money((float) $r['value']) . ' off your order';
}

function cart_rule_met(array $r, int $qty, float $subtotal): bool {
    return $qty >= (int) $r['min_qty'] && $subtotal + 0.0001 >= (float) $r['min_subtotal'];
}

/**
 * What the cart-wide rules give for this cart: ['discount' => amount off the goods, 'free_shipping' => bool,
 * 'label' => text for the order, 'next' => hint about the closest reward not yet reached (or null)].
 */
function cart_rules_result(int $qty, float $subtotal): array {
    $res = ['discount' => 0.0, 'free_shipping' => false, 'label' => null, 'next' => null];
    $freeNames = []; $bestName = null; $bestD = 0.0; $next = null;
    foreach (cart_rules_active() as $r) {
        if (cart_rule_met($r, $qty, $subtotal)) {
            if ($r['reward'] === 'free_shipping') { $res['free_shipping'] = true; $freeNames[] = $r['name']; continue; }
            $d = $r['reward'] === 'percent' ? round($subtotal * min(100, (float) $r['value']) / 100, 2) : min($subtotal, (float) $r['value']);
            if ($d > $bestD) { $bestD = $d; $bestName = $r['name']; }
        } else {
            $needQty = max(0, (int) $r['min_qty'] - $qty); $needMoney = max(0.0, (float) $r['min_subtotal'] - $subtotal);
            $score = $needQty + ($needMoney > 0 ? 1 : 0);
            if ($next === null || $score < $next['score']) {
                $parts = [];
                if ($needQty > 0) $parts[] = 'add ' . $needQty . ' more item' . ($needQty === 1 ? '' : 's');
                if ($needMoney > 0) $parts[] = ($needQty > 0 ? 'spend ' : 'add ') . money($needMoney) . ' more';
                $next = ['score' => $score, 'text' => ucfirst(implode(' and ', $parts)) . ' to get ' . cart_rule_reward_text($r) . '.'];
            }
        }
    }
    $res['discount'] = round($bestD, 2);
    $names = array_values(array_unique(array_filter(array_merge([$bestName], $freeNames))));
    $res['label'] = $names ? mb_substr(implode(' + ', $names), 0, 190) : null;
    $res['next'] = $next['text'] ?? null;
    return $res;
}

/* ------------------------------------------ browsing: filter / sort ---- */

const BROWSE_SORTS = [
    'newest' => 'Newest', 'oldest' => 'Oldest', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low',
    'name' => 'Name: A–Z', 'name_desc' => 'Name: Z–A', 'rating' => 'Rating: high to low',
];

function browse_sort_sql(string $sort, string $fallback): string {
    return match ($sort) {
        'newest' => 'p.created_at DESC, p.id DESC',
        'oldest' => 'p.created_at ASC, p.id ASC',
        // Every choice ends in p.id so products with equal prices / names keep a stable order from page to page.
        'price_asc' => 'p.price ASC, p.id DESC',
        'price_desc' => 'p.price DESC, p.id DESC',
        'name' => 'p.name ASC, p.id DESC',
        'name_desc' => 'p.name DESC, p.id DESC',
        'rating' => '(review_avg IS NULL) ASC, review_avg DESC, review_count DESC, p.id DESC',
        default => $fallback,
    };
}

function browse_per_page_default(): int { return shop_setting_int('shop_per_page', 24, 6, 120); }

/** Choices offered in the "Show" menu (always includes the store default). */
function browse_per_page_options(): array {
    $o = array_unique(array_merge([12, 24, 48, 96], [browse_per_page_default()]));
    sort($o);
    return $o;
}

/** Reads the shopper's filter choices from the query string. */
function browse_params(): array {
    $per = (int) ($_GET['per'] ?? 0);
    if (!in_array($per, browse_per_page_options(), true)) $per = browse_per_page_default();
    $num = fn ($k) => (isset($_GET[$k]) && $_GET[$k] !== '' && is_numeric($_GET[$k]) && (float) $_GET[$k] >= 0) ? round((float) $_GET[$k], 2) : null;
    $cats = array_values(array_unique(array_filter(array_map('intval', (array) ($_GET['cat'] ?? [])), fn ($i) => $i > 0)));
    $min = $num('min'); $max = $num('max');
    if ($min !== null && $max !== null && $min > $max) [$min, $max] = [$max, $min];
    return ['per' => $per, 'page' => max(1, (int) ($_GET['page'] ?? 1)), 'cats' => $cats, 'min' => $min, 'max' => $max,
        'stock' => (($_GET['stock'] ?? '') === 'in') ? 'in' : '', 'sale' => !empty($_GET['sale'])];
}

/** Extra WHERE pieces for the filters. Categories match any group the product belongs to. */
function browse_filter_sql(array $f): array {
    $w = []; $params = [];
    if ($f['cats']) {
        $ids = [];
        foreach ($f['cats'] as $c) $ids = array_merge($ids, category_descendant_ids($c));
        $ids = array_values(array_unique($ids));
        $w[] = 'EXISTS (SELECT 1 FROM product_categories fpc WHERE fpc.product_id = p.id AND fpc.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . '))';
        $params = array_merge($params, $ids);
    }
    if ($f['min'] !== null) { $w[] = 'p.price >= ?'; $params[] = $f['min']; }
    if ($f['max'] !== null) { $w[] = 'p.price <= ?'; $params[] = $f['max']; }
    if ($f['stock'] === 'in') {
        $w[] = '(p.allow_backorder = 1 OR IF(EXISTS (SELECT 1 FROM product_variants fv WHERE fv.product_id = p.id AND fv.is_active = 1),
                 (SELECT COALESCE(SUM(fv2.stock), 0) FROM product_variants fv2 WHERE fv2.product_id = p.id AND fv2.is_active = 1), p.stock) > 0)';
    }
    if ($f['sale']) $w[] = '(p.compare_price IS NOT NULL AND p.compare_price > p.price)';
    return [$w, $params];
}

/** Query string that keeps the current filters (used by links and the pager). */
function browse_query(array $f, array $extra = []): string {
    $q = [];
    foreach ($f['cats'] as $c) $q['cat'][] = $c;
    if ($f['min'] !== null) $q['min'] = $f['min'];
    if ($f['max'] !== null) $q['max'] = $f['max'];
    if ($f['stock'] === 'in') $q['stock'] = 'in';
    if ($f['sale']) $q['sale'] = 1;
    if ($f['per'] !== browse_per_page_default()) $q['per'] = $f['per'];
    return http_build_query(array_merge($q, $extra));
}

/**
 * Renders the sort / show / filter controls. $hidden = fixed query values to keep (search text…),
 * $catChoices = categories offered as filter checkboxes (flat rows with 'depth').
 */
function browse_controls(array $f, string $sort, array $sorts, array $hidden, array $catChoices, int $total, string $noun = 'found'): void {
    $act = ($f['cats'] ? 1 : 0) + ($f['min'] !== null || $f['max'] !== null ? 1 : 0) + ($f['stock'] ? 1 : 0) + ($f['sale'] ? 1 : 0);
    ?>
    <form method="get" class="browse-form" id="browseForm">
      <?php foreach ($hidden as $hk => $hv): ?><input type="hidden" name="<?= e($hk) ?>" value="<?= e((string) $hv) ?>"><?php endforeach; ?>
      <div class="filter-bar">
        <span class="count"><?= (int) $total ?> product<?= $total === 1 ? '' : 's' ?> <?= e($noun) ?></span>
        <div class="browse-tools">
          <button type="button" class="btn btn-outline btn-sm" id="filterToggle" aria-expanded="<?= $act ? 'true' : 'false' ?>" aria-controls="filterPanel">Filters<?= $act ? ' (' . $act . ')' : '' ?></button>
          <label class="browse-select"><span>Sort</span>
            <select name="sort" onchange="this.form.submit()">
              <?php foreach ($sorts as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="browse-select"><span>Show</span>
            <select name="per" onchange="this.form.submit()">
              <?php foreach (browse_per_page_options() as $n): ?><option value="<?= (int) $n ?>" <?= $f['per'] === $n ? 'selected' : '' ?>><?= (int) $n ?> per page</option><?php endforeach; ?>
            </select>
          </label>
        </div>
      </div>
      <div class="filter-panel" id="filterPanel"<?= $act ? '' : ' hidden' ?>>
        <?php if ($catChoices): ?>
        <fieldset class="fp-group"><legend>Categories</legend>
          <div class="fp-cats">
            <?php foreach ($catChoices as $c): ?>
              <label class="fp-check" style="padding-left:<?= (int) ($c['depth'] ?? 0) * 14 ?>px"><input type="checkbox" name="cat[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $f['cats'], true) ? 'checked' : '' ?>> <?= e($c['name']) ?></label>
            <?php endforeach; ?>
          </div>
        </fieldset>
        <?php endif; ?>
        <fieldset class="fp-group"><legend>Price</legend>
          <div class="fp-price">
            <input type="number" name="min" min="0" step="1" inputmode="decimal" placeholder="Min" value="<?= $f['min'] !== null ? e((string) $f['min']) : '' ?>" aria-label="Minimum price">
            <span>–</span>
            <input type="number" name="max" min="0" step="1" inputmode="decimal" placeholder="Max" value="<?= $f['max'] !== null ? e((string) $f['max']) : '' ?>" aria-label="Maximum price">
          </div>
        </fieldset>
        <fieldset class="fp-group"><legend>Availability</legend>
          <label class="fp-check"><input type="checkbox" name="stock" value="in" <?= $f['stock'] === 'in' ? 'checked' : '' ?>> In stock only</label>
          <label class="fp-check"><input type="checkbox" name="sale" value="1" <?= $f['sale'] ? 'checked' : '' ?>> On sale only</label>
        </fieldset>
        <div class="fp-actions">
          <button type="submit" class="btn btn-primary btn-sm">Apply filters</button>
          <?php if ($act): ?><a class="btn btn-ghost btn-sm" href="?<?= e(http_build_query(array_merge($hidden, ['sort' => $sort]))) ?>">Clear all</a><?php endif; ?>
        </div>
      </div>
    </form>
    <script>(function(){var b=document.getElementById('filterToggle'),p=document.getElementById('filterPanel');if(!b||!p)return;b.addEventListener('click',function(){var o=p.hidden;p.hidden=!o;b.setAttribute('aria-expanded',o?'true':'false');});})();</script>
    <?php
}

/** Pager that keeps the filters; shows a window of pages instead of every page number. */
function browse_pager(int $page, int $totalPages, callable $url): void {
    if ($totalPages <= 1) return;
    $show = array_unique(array_filter(array_merge([1, $totalPages], range(max(1, $page - 2), min($totalPages, $page + 2))), fn ($i) => $i >= 1 && $i <= $totalPages));
    sort($show);
    echo '<div class="pagination">';
    if ($page > 1) echo '<a href="' . e($url($page - 1)) . '" rel="prev">&lsaquo; Prev</a>';
    $prev = 0;
    foreach ($show as $i) {
        if ($i - $prev > 1) echo '<span class="gap">…</span>';
        echo $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="' . e($url($i)) . '">' . $i . '</a>';
        $prev = $i;
    }
    if ($page < $totalPages) echo '<a href="' . e($url($page + 1)) . '" rel="next">Next &rsaquo;</a>';
    echo '</div>';
}

/** Short text naming what the order's discount came from: coupon code and/or cart reward ("SAVE10 + Buy 3 save 5%"). */
function order_discount_note(array $order): string {
    $parts = [];
    if (!empty($order['coupon_code'])) $parts[] = (string) $order['coupon_code'];
    if (!empty($order['cart_discount_label'])) $parts[] = (string) $order['cart_discount_label'];
    return implode(' + ', $parts);
}
