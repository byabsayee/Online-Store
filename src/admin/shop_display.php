<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_owner(); // must run before any POST handling below
$errors = [];

$keys = ['sale_badge_mode' => 'text', 'sale_badge_text' => 'Sale', 'shop_per_page' => '24',
    'pp_payment_mode' => 'auto', 'pp_payment_text' => '', 'pp_return_mode' => 'days', 'pp_return_days' => '7', 'pp_return_text' => ''];
$cur = [];
foreach ($keys as $k => $d) $cur[$k] = (string) get_setting($k, $d);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $in = [
        'sale_badge_mode' => ($_POST['sale_badge_mode'] ?? '') === 'percent' ? 'percent' : 'text',
        'sale_badge_text' => mb_substr(trim((string) ($_POST['sale_badge_text'] ?? '')), 0, 20) ?: 'Sale',
        'shop_per_page' => (string) (int) ($_POST['shop_per_page'] ?? 24),
        'pp_payment_mode' => in_array($_POST['pp_payment_mode'] ?? '', ['auto', 'custom', 'hide'], true) ? $_POST['pp_payment_mode'] : 'auto',
        'pp_payment_text' => mb_substr(trim((string) ($_POST['pp_payment_text'] ?? '')), 0, 200),
        'pp_return_mode' => in_array($_POST['pp_return_mode'] ?? '', ['days', 'none', 'custom', 'hide'], true) ? $_POST['pp_return_mode'] : 'days',
        'pp_return_days' => (string) (int) ($_POST['pp_return_days'] ?? 7),
        'pp_return_text' => mb_substr(trim((string) ($_POST['pp_return_text'] ?? '')), 0, 200),
    ];
    if ((int) $in['shop_per_page'] < 6 || (int) $in['shop_per_page'] > 120) $errors[] = 'Products per page must be between 6 and 120.';
    if ($in['pp_return_mode'] === 'days' && ((int) $in['pp_return_days'] < 1 || (int) $in['pp_return_days'] > 365)) $errors[] = 'Return window must be between 1 and 365 days.';
    if ($in['pp_payment_mode'] === 'custom' && $in['pp_payment_text'] === '') $errors[] = 'Type the payment text to show, or choose another option.';
    if ($in['pp_return_mode'] === 'custom' && $in['pp_return_text'] === '') $errors[] = 'Type the returns text to show, or choose another option.';
    $cur = $in;
    if (!$errors) {
        try {
            foreach ($in as $k => $v) set_setting($k, $v);
            admin_log('settings.shop_display', 'Shop display settings updated');
            flash_set('success', 'Saved.');
            redirect('/admin/shop_display.php');
        } catch (Throwable $e) { $errors[] = 'Could not save. Please try again.'; error_log('[shop_display] ' . $e->getMessage()); }
    }
}

$pageTitle = 'Shop display';
require __DIR__ . '/includes/header.php';
$names = array_column(db()->query("SELECT name FROM payment_methods WHERE is_active = 1 ORDER BY (kind = 'cod') DESC, sort_order, id")->fetchAll(), 'name');
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post"><?= csrf_field() ?>
<section class="panel">
  <div class="panel-head"><h2>Sale badge</h2></div>
  <div class="panel-body">
    <p class="help">A product shows a badge when its “Compare at” price is higher than its selling price. Choose what the badge says.</p>
    <label class="radio-option"><input type="radio" name="sale_badge_mode" value="text" <?= $cur['sale_badge_mode'] !== 'percent' ? 'checked' : '' ?>><span class="radio-option-label">A word — <input name="sale_badge_text" maxlength="20" value="<?= e($cur['sale_badge_text']) ?>" style="width:120px;display:inline-block;" aria-label="Badge word"> (e.g. Sale, Deal, Offer)</span></label>
    <label class="radio-option"><input type="radio" name="sale_badge_mode" value="percent" <?= $cur['sale_badge_mode'] === 'percent' ? 'checked' : '' ?>><span class="radio-option-label">The discount percentage — e.g. “25% off”, worked out from the two prices</span></label>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><h2>Browsing pages</h2></div>
  <div class="panel-body">
    <div class="field" style="max-width:260px;"><label for="shop_per_page">Products per page (default)</label><input type="number" id="shop_per_page" name="shop_per_page" min="6" max="120" value="<?= e($cur['shop_per_page']) ?>"></div>
    <p class="help">Shoppers can still switch to 12, 24, 48 or 96 per page from the “Show” menu on category and search pages. 24 is a good starting point; raise it if you have many small products.</p>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><h2>Product page: payment line</h2></div>
  <div class="panel-body">
    <label class="radio-option"><input type="radio" name="pp_payment_mode" value="auto" <?= $cur['pp_payment_mode'] === 'auto' ? 'checked' : '' ?>><span class="radio-option-label">Automatic — list the payment methods switched on under Payments<?= $names ? ' (now: ' . e(implode(', ', $names)) . ')' : '' ?></span></label>
    <label class="radio-option"><input type="radio" name="pp_payment_mode" value="custom" <?= $cur['pp_payment_mode'] === 'custom' ? 'checked' : '' ?>><span class="radio-option-label">My own text</span></label>
    <div class="field" style="margin:6px 0 10px 26px;"><input name="pp_payment_text" maxlength="200" value="<?= e($cur['pp_payment_text']) ?>" placeholder="e.g. Cash on delivery, bKash or Nagad"></div>
    <label class="radio-option"><input type="radio" name="pp_payment_mode" value="hide" <?= $cur['pp_payment_mode'] === 'hide' ? 'checked' : '' ?>><span class="radio-option-label">Don’t show a payment line</span></label>
  </div>
</section>
<section class="panel">
  <div class="panel-head"><h2>Product page: returns line</h2></div>
  <div class="panel-body">
    <label class="radio-option"><input type="radio" name="pp_return_mode" value="days" <?= $cur['pp_return_mode'] === 'days' ? 'checked' : '' ?>><span class="radio-option-label">Returns accepted for <input type="number" name="pp_return_days" min="1" max="365" value="<?= e($cur['pp_return_days']) ?>" style="width:80px;display:inline-block;" aria-label="Return days"> days (“7-day returns on unused items”)</span></label>
    <label class="radio-option"><input type="radio" name="pp_return_mode" value="none" <?= $cur['pp_return_mode'] === 'none' ? 'checked' : '' ?>><span class="radio-option-label">No returns — shows “No returns”</span></label>
    <label class="radio-option"><input type="radio" name="pp_return_mode" value="custom" <?= $cur['pp_return_mode'] === 'custom' ? 'checked' : '' ?>><span class="radio-option-label">My own text</span></label>
    <div class="field" style="margin:6px 0 10px 26px;"><input name="pp_return_text" maxlength="200" value="<?= e($cur['pp_return_text']) ?>" placeholder="e.g. Exchange within 3 days, no refunds"></div>
    <label class="radio-option"><input type="radio" name="pp_return_mode" value="hide" <?= $cur['pp_return_mode'] === 'hide' ? 'checked' : '' ?>><span class="radio-option-label">Don’t show a returns line</span></label>
    <p class="help">Keep this in step with your Refund &amp; Return Policy page (Content → Pages). That page can use <code>{return_days}</code> to show the number of days set here.</p>
  </div>
</section>
<button class="btn btn-primary">Save</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
