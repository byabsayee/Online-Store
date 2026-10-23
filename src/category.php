<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$slug = $_GET['slug'] ?? '';
$stmt = db()->prepare('SELECT * FROM categories WHERE slug = ? AND is_active = 1');
$stmt->execute([$slug]);
$category = $stmt->fetch();
if (!$category) {
    http_response_code(404);
    $pageTitle = 'Category not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap section"><div class="empty-state"><h2>Category not found</h2><p>That category may have been removed.</p><a class="btn btn-primary" href="/">Back to shop</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$sorts = BROWSE_SORTS;
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'newest';
$sortSql = browse_sort_sql($sort, 'p.created_at DESC');

$f = browse_params();
$perPage = $f['per'];
$page = $f['page'];
$offset = ($page - 1) * $perPage;

// A parent category also shows products filed under its subcategories
// (e.g. viewing "Bags & Carry" includes what's filed under "Men" and "Women").
// A product can sit in several categories; it appears here if ANY of them is this one (or below it).
$catIds = category_descendant_ids((int) $category['id']);
$catPlaceholders = implode(',', array_fill(0, count($catIds), '?'));
[$fw, $fp] = browse_filter_sql($f);
$where = array_merge(['p.is_active = 1', "(p.category_id IN ($catPlaceholders) OR EXISTS (SELECT 1 FROM product_categories bpc WHERE bpc.product_id = p.id AND bpc.category_id IN ($catPlaceholders)))"], $fw);
$whereSql = implode(' AND ', $where);
$params = array_merge($catIds, $catIds, $fp);

$countStmt = db()->prepare("SELECT COUNT(*) FROM products p WHERE $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

$stmt = db()->prepare(
    "SELECT p.*, c.name AS category_name" . PRODUCT_LIST_EXTRA . " FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE $whereSql
     ORDER BY $sortSql LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Categories offered in the filter: this category's subcategories.
$catChoices = [];
foreach (category_flat_for_select() as $cc) {
    if ((int) $cc['id'] !== (int) $category['id'] && in_array((int) $cc['id'], $catIds, true) && !empty($cc['is_active'])) $catChoices[] = $cc;
}
if ($catChoices) { $d0 = min(array_column($catChoices, 'depth')); foreach ($catChoices as &$cc) $cc['depth'] -= $d0; unset($cc); }

// Subcategories (shown as chips) and the parent category (shown in the breadcrumb), if any.
$subcatStmt = db()->prepare('SELECT id, name, slug FROM categories WHERE parent_id = ? AND is_active = 1 ORDER BY sort_order, name');
$subcatStmt->execute([$category['id']]);
$subcategories = $subcatStmt->fetchAll();

$parentCategory = null;
if ($category['parent_id']) {
    $parentStmt = db()->prepare('SELECT name, slug FROM categories WHERE id = ? AND is_active = 1');
    $parentStmt->execute([$category['parent_id']]);
    $parentCategory = $parentStmt->fetch() ?: null;
}

$__user = current_user();
$__favIds = $__user ? favorite_ids_for_user($__user['id']) : [];
$pageTitle = $category['name'];
require __DIR__ . '/includes/header.php';
?>

<div class="wrap">
  <div class="breadcrumb"><a href="/">Home</a> / <?php if ($parentCategory): ?><a href="<?= e(category_url($parentCategory)) ?>"><?= e($parentCategory['name']) ?></a> / <?php endif; ?><?= e($category['name']) ?></div>
</div>

<div class="page-header wrap">
  <span class="eyebrow"><?= $parentCategory ? 'Category — ' . e($parentCategory['name']) : 'Category' ?></span>
  <h1><?= e($category['name']) ?></h1>
  <?php if ($category['description']): ?><p class="prose"><?= e($category['description']) ?></p><?php endif; ?>
  <?php if ($subcategories): ?>
    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:14px;">
      <?php foreach ($subcategories as $sc): ?>
        <a href="<?= e(category_url($sc)) ?>" style="flex-shrink:0;padding:7px 14px;border-radius:999px;font-size:.82rem;font-weight:600;color:var(--ink-soft);border:1px solid var(--line);background:var(--paper-raised);white-space:nowrap;"><?= e($sc['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="wrap">
  <?php browse_controls($f, $sort, $sorts, [], $catChoices, $total); ?>

  <?php if ($products): ?>
    <?= ad_slot('category_top') ?>
    <div class="product-grid">
      <?php foreach ($products as $p): include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-state">
      <div class="icon"><?= ui_icon('folder', 40) ?></div>
      <h2>No products here yet</h2>
      <p>Check back soon — we're stocking this category.</p>
    </div>
  <?php endif; ?>

  <?php browse_pager($page, $totalPages, fn ($i) => category_url($category) . '?' . browse_query($f, ['sort' => $sort, 'page' => $i])); ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
