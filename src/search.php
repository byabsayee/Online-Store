<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$q = trim($_GET['q'] ?? '');
$featuredOnly = !empty($_GET['featured']);
$sorts = ($q !== '' ? ['relevance' => 'Best match'] : []) + BROWSE_SORTS;
$sort = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : ($q !== '' ? 'relevance' : 'newest');
$sortSql = browse_sort_sql($sort, $q !== '' ? 'relevance DESC' : 'p.created_at DESC');

$f = browse_params();
$perPage = $f['per'];
$page = $f['page'];
$offset = ($page - 1) * $perPage;

$where = ['p.is_active = 1'];
$params = [];
$rankSql = '0';
$rankParams = [];

if ($q !== '') {
    // Partial-word search: "tita" finds "Titanium" (see product_search_sql()).
    $srch = product_search_sql($q);
    $where[] = '(' . $srch['where'] . ')';
    $params = $srch['where_params'];
    $rankSql = $srch['rank'];
    $rankParams = $srch['rank_params'];
}
if ($featuredOnly) {
    $where[] = 'p.is_featured = 1';
}
[$fw, $fp] = browse_filter_sql($f);
$where = array_merge($where, $fw);
$params = array_merge($params, $fp);
$whereSql = implode(' AND ', $where);

$countStmt = db()->prepare("SELECT COUNT(*) FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE $whereSql");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));
if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }

$stmt = db()->prepare(
    "SELECT p.*, c.name AS category_name, ($rankSql) AS relevance" . PRODUCT_LIST_EXTRA . "
     FROM products p LEFT JOIN categories c ON c.id = p.category_id
     WHERE $whereSql ORDER BY $sortSql, p.name ASC LIMIT $perPage OFFSET $offset"
);
$stmt->execute(array_merge($rankParams, $params));
$products = $stmt->fetchAll();
$catChoices = array_values(array_filter(category_flat_for_select(), fn ($c) => !empty($c['is_active'])));

$__user = current_user();
$__favIds = $__user ? favorite_ids_for_user($__user['id']) : [];
$pageTitle = $q !== '' ? 'Search: ' . $q : ($featuredOnly ? 'Featured products' : 'All products');
require __DIR__ . '/includes/header.php';

$hiddenKeep = ['q' => $q] + ($featuredOnly ? ['featured' => 1] : []);
?>

<div class="page-header wrap">
  <span class="eyebrow"><?= $q !== '' ? 'Search results' : 'Browse' ?></span>
  <h1><?= $q !== '' ? 'Results for “' . e($q) . '”' : ($featuredOnly ? 'Featured products' : 'All products') ?></h1>
</div>

<div class="wrap">
  <?php browse_controls($f, $sort, $sorts, $hiddenKeep, $catChoices, $total, 'found'); ?>

  <?php if ($products): ?>
    <?= ad_slot('category_top') ?>
    <div class="product-grid">
      <?php foreach ($products as $p): include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-state">
      <div class="icon"><?= ui_icon('search', 40) ?></div>
      <h2>No matches found</h2>
      <p>Try a different search term or browse a category from the menu.</p>
    </div>
  <?php endif; ?>

  <?php browse_pager($page, $totalPages, fn ($i) => '?' . http_build_query($hiddenKeep + ['sort' => $sort]) . ($f ? '&' . browse_query($f, ['page' => $i]) : '')); ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
