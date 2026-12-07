<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$seo = ['home' => true];   // homepage: title = "Store — tagline", plus organization data for search engines
$__user = current_user();
$__favIds = $__user ? favorite_ids_for_user($__user['id']) : [];

$featured = db()->query(
    "SELECT p.*, c.name AS category_name" . PRODUCT_LIST_EXTRA . " FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.is_featured = 1 ORDER BY p.created_at DESC LIMIT 8"
)->fetchAll();

$newest = db()->query(
    "SELECT p.*, c.name AS category_name" . PRODUCT_LIST_EXTRA . " FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 ORDER BY p.created_at DESC LIMIT 8"
)->fetchAll();

// Top-level categories only (subcategories are reached from their parent's page). The count
// includes products filed directly under a subcategory too, so a parent tile is never shown as
// empty just because all its products actually live one level down.
$categoriesWithCount = db()->query(
    "SELECT c.id, c.name, c.slug, c.image
     FROM categories c WHERE c.is_active = 1 AND c.parent_id IS NULL ORDER BY c.sort_order, c.name"
)->fetchAll();
foreach ($categoriesWithCount as &$__c) {
    $__ids = category_descendant_ids((int) $__c['id']);
    $__in = implode(',', array_fill(0, count($__ids), '?'));
    $__cs = db()->prepare("SELECT COUNT(*) FROM products p WHERE p.is_active = 1 AND (p.category_id IN ($__in) OR EXISTS (SELECT 1 FROM product_categories hpc WHERE hpc.product_id = p.id AND hpc.category_id IN ($__in)))");
    $__cs->execute(array_merge($__ids, $__ids));
    $__c['product_count'] = (int) $__cs->fetchColumn();
}
unset($__c);

// Hero buttons point at the first two live categories, so renaming/removing a category can never leave a dead link.
$heroCats = array_slice($categoriesWithCount, 0, 2);
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="wrap">
    <div>
      <?php $__hc = home_content(); ?>
      <?php if ($__hc['eyebrow'] !== ''): ?><span class="hero-eyebrow"><?= e($__hc['eyebrow']) ?></span><?php endif; ?>
      <h1><?= e($__hc['headline']) ?></h1>
      <?php if ($__hc['lead'] !== ''): ?><p class="lead"><?= e($__hc['lead']) ?></p><?php endif; ?>
      <div class="hero-actions">
        <a href="/search?sort=newest" class="btn btn-primary"><?= e($__hc['cta']) ?></a>
      </div>
    </div>
    <?php if ($__hc['points']): ?>
    <div class="hero-card">
      <?php if ($__hc['stamp'] !== ''): ?><span class="stamp"><?= $__hc['stamp_html'] ?></span><?php endif; ?>
      <h3><?= e($__hc['card_title']) ?></h3>
      <ul>
        <?php foreach ($__hc['points'] as $__pt): ?><li><?= e($__pt) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</section>
<?= ad_slot('home_top') ?>

<section class="wrap">
  <div class="trust-strip">
    <div class="item">
      <span class="ico"><?= ui_icon('truck-fast', 20) ?></span>
      Fast delivery
    </div>
    <div class="item">
      <span class="ico"><?= ui_icon('banknote', 20) ?></span>
      Cash on delivery
    </div>
    <div class="item">
      <span class="ico"><?= ui_icon('package', 20) ?></span>
      Safe packaging
    </div>
    <div class="item">
      <span class="ico"><?= ui_icon('shield-check', 20) ?></span>
      Secure payment
    </div>
    <div class="item">
      <span class="ico"><?= ui_icon('award', 20) ?></span>
      Best quality
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div>
        <span class="tag">Browse by category</span>
        <h2>Shop the collection</h2>
      </div>
    </div>
    <div class="cat-grid">
      <?php foreach ($categoriesWithCount as $c): ?>
        <a class="cat-tile" href="<?= e(category_url($c)) ?>">
          <img src="<?= e(product_image_src($c['image'])) ?>" alt="<?= e($c['name']) ?>">
          <div class="label">
            <div class="name"><?= e($c['name']) ?></div>
            <div class="count"><?= (int)$c['product_count'] ?> items</div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?= ad_slot('home_mid') ?>

<section class="section section-alt">
  <div class="wrap">
    <div class="section-head">
      <div>
        <span class="tag"><?= e($__hc['why_tag']) ?></span>
        <h2><?= e($__hc['why_title']) ?></h2>
      </div>
    </div>
    <div class="why-grid">
      <div class="why-card">
        <span class="ico"><?= ui_icon('shield-check', 20) ?></span>
        <h3><?= e($__hc['cards'][0][0]) ?></h3>
        <p><?= e($__hc['cards'][0][1]) ?></p>
      </div>
      <div class="why-card">
        <span class="ico"><?= ui_icon('credit-card', 20) ?></span>
        <h3><?= e($__hc['cards'][1][0]) ?></h3>
        <p><?= e($__hc['cards'][1][1]) ?></p>
      </div>
      <div class="why-card">
        <span class="ico"><?= ui_icon('truck-fast', 20) ?></span>
        <h3><?= e($__hc['cards'][2][0]) ?></h3>
        <p><?= e($__hc['cards'][2][1]) ?></p>
      </div>
    </div>
  </div>
</section>

<?php if ($featured): ?>
<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div>
        <span class="tag">Staff picks</span>
        <h2>Featured products</h2>
      </div>
      <a class="view-all" href="/search?featured=1">View all <?= ui_icon('arrow-right', 15) ?></a>
    </div>
    <div class="product-grid">
      <?php foreach ($featured as $p): include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section section-alt">
  <div class="wrap">
    <div class="section-head">
      <div>
        <span class="tag">Just landed</span>
        <h2>New arrivals</h2>
      </div>
      <a class="view-all" href="/search?sort=newest">View all <?= ui_icon('arrow-right', 15) ?></a>
    </div>
    <div class="product-grid">
      <?php foreach ($newest as $p): include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
