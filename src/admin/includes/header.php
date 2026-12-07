<?php
require_once __DIR__ . '/../../includes/admin_auth.php';
require_admin();
$__admin = current_admin();
$__path = basename($_SERVER['SCRIPT_NAME']);
/** Nav item: highlighted when the current admin script is any of $files. */
function nav_link(string $href, string $label, array $files, string $current, string $icon = ''): string {
    $cls = in_array($current, $files, true) ? ' class="active"' : '';
    return '<a href="' . $href . '"' . $cls . '><span class="ico">' . $icon . '</span>' . e($label) . '</a>';
}
/** Store-settings screens, grouped for the tab bar: group => [file => label]. */
function admin_settings_groups(): array {
    return [
        'Store' => ['settings.php' => 'Details & email', 'regional.php' => 'Region & invoices', 'contacts.php' => 'Addresses & contacts', 'notifications.php' => 'Order alerts', 'maintenance.php' => 'Maintenance'],
        'Look' => ['branding.php' => 'Branding', 'theme_settings.php' => 'Theme', 'fonts.php' => 'Fonts'],
        'Content' => ['pages.php' => 'Pages', 'email_templates.php' => 'Emails', 'footer_links.php' => 'Footer', 'partners.php' => 'Partners', 'ads.php' => 'Ads'],
        'Checkout' => ['payment_methods.php' => 'Payments', 'delivery_tax.php' => 'Delivery & tax', 'cart_discounts.php' => 'Cart discounts'],
        'Shop' => ['shop_display.php' => 'Shop display'],
        'Connect' => ['erp.php' => 'Accounting link', 'preset.php' => 'Backup & presets'],
    ];
}
function admin_settings_files(): array { $f = ['settings_hub.php', 'setup.php']; foreach (admin_settings_groups() as $g) foreach ($g as $k => $_) $f[] = $k; return $f; }
function admin_settings_tabs(string $current): string {
    if (!in_array($current, admin_settings_files(), true) || $current === 'setup.php') return '';
    $h = '<div class="settings-tabs"><a href="/admin/settings_hub.php" class="hub' . ($current === 'settings_hub.php' ? ' active' : '') . '">All settings</a>';
    foreach (admin_settings_groups() as $g => $items) {
        $h .= '<span class="grp"><i>' . e($g) . '</i>';
        foreach ($items as $f => $l) $h .= '<a href="/admin/' . $f . '"' . ($f === $current ? ' class="active"' : '') . '>' . e($l) . '</a>';
        $h .= '</span>';
    }
    return $h . '</div>';
}
// Brand-new store: the owner lands in the setup wizard first.
if (!setup_done() && admin_is_owner() && $__path !== 'setup.php' && !in_array($__path, ['account.php', 'logout.php'], true)) { redirect('/admin/setup.php'); }
$__ico = [
    'dash' => '<i class="zi zi-layout-dashboard" aria-hidden="true"></i>',
    'box' => '<i class="zi zi-package" aria-hidden="true"></i>',
    'tag' => '<i class="zi zi-tag" aria-hidden="true"></i>',
    'cart' => '<i class="zi zi-shopping-cart" aria-hidden="true"></i>',
    'users' => '<i class="zi zi-users" aria-hidden="true"></i>',
    'brush' => '<i class="zi zi-paintbrush" aria-hidden="true"></i>',
    'gear' => '<i class="zi zi-settings" aria-hidden="true"></i>',
    'image' => '<i class="zi zi-image" aria-hidden="true"></i>',
    'badge' => '<i class="zi zi-id-card" aria-hidden="true"></i>',
    'star' => '<i class="zi zi-star-filled" aria-hidden="true"></i>',
    'ticket' => '<i class="zi zi-ticket" aria-hidden="true"></i>',
    'log' => '<i class="zi zi-file-log" aria-hidden="true"></i>',
    'mail' => '<i class="zi zi-mail" aria-hidden="true"></i>',
    'key' => '<i class="zi zi-key" aria-hidden="true"></i>',
];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#20293b">
<title><?= isset($pageTitle) ? e($pageTitle) . ' — Admin' : 'Admin' ?> · <?= e(store_name()) ?></title>
<?= brand_head_icons() ?>
<?= icons_head_tag() ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= (int) @filemtime(__DIR__ . '/../../assets/css/admin.css') ?>">
<style><?= theme_css() ?></style>
</head>
<body>
<div class="admin-shell">
  <aside class="admin-sidebar">
    <a href="/admin/index.php" class="brand"><?= brand_inner('admin') ?></a>
    <nav>
      <?= nav_link('/admin/index.php', 'Dashboard', ['index.php'], $__path, $__ico['dash']) ?>
      <div class="section-label">Sell</div>
      <?= nav_link('/admin/orders.php', 'Orders', ['orders.php', 'order_detail.php'], $__path, $__ico['cart']) ?>
      <?= nav_link('/admin/products.php', 'Products', ['products.php', 'product_form.php'], $__path, $__ico['box']) ?>
      <?= nav_link('/admin/categories.php', 'Categories', ['categories.php', 'category_form.php'], $__path, $__ico['tag']) ?>
      <?= nav_link('/admin/reviews.php', 'Reviews', ['reviews.php'], $__path, $__ico['star']) ?>
      <div class="section-label">Grow</div>
      <?= nav_link('/admin/coupons.php', 'Coupons', ['coupons.php', 'coupon_form.php'], $__path, $__ico['ticket']) ?>
      <?php if (admin_is_owner()): ?><?= nav_link('/admin/promotions.php', 'Promotions', ['promotions.php'], $__path, $__ico['mail']) ?><?php endif; ?>
      <?= nav_link('/admin/users.php', 'Customers', ['users.php'], $__path, $__ico['users']) ?>
      <?php if (admin_is_owner()): ?>
      <div class="section-label">Store</div>
      <?= nav_link('/admin/settings_hub.php', 'Store settings', admin_settings_files(), $__path, $__ico['gear']) ?>
      <?= nav_link('/admin/staff.php', 'Staff', ['staff.php', 'staff_form.php'], $__path, $__ico['badge']) ?>
      <?= nav_link('/admin/logs.php', 'Activity log', ['logs.php'], $__path, $__ico['log']) ?>
      <?php endif; ?>
      <?= nav_link('/admin/account.php', 'My account', ['account.php'], $__path, $__ico['key']) ?>
    </nav>
  </aside>

  <div class="admin-main">
    <div class="admin-topbar">
      <h1><?= e($pageTitle ?? 'Admin') ?><?php if (function_exists('maintenance_enabled') && maintenance_enabled()): ?> <a href="/admin/maintenance.php" class="pill pill-rust" style="vertical-align:middle;margin-left:8px;" title="Visitors currently see the Under Maintenance page">Maintenance ON</a><?php endif; ?></h1>
      <div class="admin-user">
        <span class="who"><?= staff_avatar_html((int) $__admin['id'], (string) $__admin['name'], $__admin['photo_v'] ?? null, 28) ?><span>Signed in as <strong><?= e($__admin['name']) ?></strong></span></span>
        <a href="/" target="_blank" class="link">View store <?= ui_icon('external-link', 14) ?></a>
        <a href="/admin/logout.php?csrf_token=<?= e(csrf_token()) ?>" class="logout">Log out</a>
      </div>
    </div>
    <div class="admin-content">
      <?= admin_settings_tabs($__path) ?>
      <?php if (!empty($GLOBALS['__migration_error'])): ?>
        <div class="alert alert-error"><strong>Database upgrade failed:</strong> <?= e($GLOBALS['__migration_error']) ?> — run the newest file in <code>sql/migrations/</code> manually (phpMyAdmin) and reload.</div>
      <?php endif; ?>
      <?php $__flashes = flash_get(); foreach ($__flashes as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
