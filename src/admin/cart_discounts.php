<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_owner(); // must run before any POST handling below
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($action === 'delete' && $id) {
            db()->prepare('DELETE FROM cart_discount_rules WHERE id = ?')->execute([$id]);
            admin_log('cart_rule.delete', 'Deleted cart discount rule #' . $id, 'cart_rule', $id);
            flash_set('success', 'Rule deleted.');
            redirect('/admin/cart_discounts.php');
        }
        if ($action === 'toggle' && $id) {
            db()->prepare('UPDATE cart_discount_rules SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
            admin_log('cart_rule.toggle', 'Switched cart discount rule #' . $id, 'cart_rule', $id);
            redirect('/admin/cart_discounts.php');
        }
        if ($action === 'save') {
            $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 120);
            $minQty = max(0, (int) ($_POST['min_qty'] ?? 0));
            $minSub = max(0.0, round((float) str_replace(',', '', (string) ($_POST['min_subtotal'] ?? '0')), 2));
            $reward = in_array($_POST['reward'] ?? '', ['free_shipping', 'percent', 'fixed'], true) ? $_POST['reward'] : 'free_shipping';
            $value = $reward === 'free_shipping' ? 0.0 : round((float) str_replace(',', '', (string) ($_POST['value'] ?? '0')), 2);
            $starts = coupon_local_to_utc(trim((string) ($_POST['starts_at'] ?? '')));
            $ends = coupon_local_to_utc(trim((string) ($_POST['expires_at'] ?? '')));
            if ($name === '') $errors[] = 'Give the rule a short name — customers see it on their order (e.g. “Buy 3, save 10%”).';
            if ($minQty < 1 && $minSub <= 0) $errors[] = 'Set a minimum number of items, a minimum amount, or both.';
            if ($reward === 'percent' && ($value <= 0 || $value > 100)) $errors[] = 'A percentage must be between 0 and 100.';
            if ($reward === 'fixed' && $value <= 0) $errors[] = 'Enter the amount to take off.';
            if ($starts && $ends && $ends <= $starts) $errors[] = 'The end date must be after the start date.';
            if (!$errors) {
                if ($id) {
                    db()->prepare('UPDATE cart_discount_rules SET name=?, min_qty=?, min_subtotal=?, reward=?, value=?, starts_at=?, expires_at=? WHERE id=?')->execute([$name, $minQty, $minSub, $reward, $value, $starts, $ends, $id]);
                    admin_log('cart_rule.update', 'Edited cart discount rule "' . $name . '"', 'cart_rule', $id);
                } else {
                    db()->prepare('INSERT INTO cart_discount_rules (name, min_qty, min_subtotal, reward, value, starts_at, expires_at) VALUES (?,?,?,?,?,?,?)')->execute([$name, $minQty, $minSub, $reward, $value, $starts, $ends]);
                    admin_log('cart_rule.create', 'Added cart discount rule "' . $name . '"', 'cart_rule', (int) db()->lastInsertId());
                }
                flash_set('success', 'Rule saved. It applies to carts straight away.');
                redirect('/admin/cart_discounts.php');
            }
        }
    } catch (Throwable $e) { $errors[] = 'Could not save. Please try again.'; error_log('[cart_discounts] ' . $e->getMessage()); }
}

$rules = db()->query('SELECT * FROM cart_discount_rules ORDER BY is_active DESC, min_qty, min_subtotal, id')->fetchAll();
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
foreach ($rules as $r) if ((int) $r['id'] === $editId) $edit = $r;
$f = $_SERVER['REQUEST_METHOD'] === 'POST' && $errors ? array_merge(['id' => $id ?? 0], $_POST) : ($edit ?: ['id' => 0, 'name' => '', 'min_qty' => '', 'min_subtotal' => '', 'reward' => 'free_shipping', 'value' => '', 'starts_at' => null, 'expires_at' => null]);
$__redo = $_SERVER['REQUEST_METHOD'] === 'POST' && $errors;
$startsIn = $__redo ? (string) ($_POST['starts_at'] ?? '') : coupon_utc_to_local_input($f['starts_at'] ?? null);
$endsIn = $__redo ? (string) ($_POST['expires_at'] ?? '') : coupon_utc_to_local_input($f['expires_at'] ?? null);
$pageTitle = 'Cart discounts';
require __DIR__ . '/includes/header.php';
$sym = e(store_currency_symbol());
?>
<?php foreach ($errors as $er): ?><div class="alert alert-error"><?= e($er) ?></div><?php endforeach; ?>
<section class="panel">
  <div class="panel-head"><h2>Rewards for bigger carts</h2></div>
  <div class="panel-body">
    <p class="help">Give shoppers free delivery or a discount once their cart reaches a number of items and/or an amount. The reward is applied automatically at checkout, together with any coupon. If several discount rules are reached, the biggest one applies; free delivery is added on top. Shoppers see a hint in their cart (“Add 2 more items to get free delivery”).</p>
    <?php if (!$rules): ?><p class="muted">No rules yet — add one below.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Rule</th><th>When the cart has</th><th>Reward</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rules as $r): ?>
        <tr>
          <td><strong><?= e($r['name']) ?></strong></td>
          <td><?php $w = []; if ((int) $r['min_qty'] > 0) $w[] = (int) $r['min_qty'] . '+ items'; if ((float) $r['min_subtotal'] > 0) $w[] = money((float) $r['min_subtotal']) . '+'; echo e(implode(' and ', $w)); ?></td>
          <td><?= e(ucfirst(cart_rule_reward_text($r))) ?></td>
          <td><?= (int) $r['is_active'] ? '<span class="pill pill-sage">On</span>' : '<span class="pill pill-ink">Off</span>' ?></td>
          <td style="white-space:nowrap;">
            <a class="btn btn-outline btn-sm" href="/admin/cart_discounts.php?edit=<?= (int) $r['id'] ?>#ruleForm">Edit</a>
            <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-outline btn-sm" name="action" value="toggle"><?= (int) $r['is_active'] ? 'Turn off' : 'Turn on' ?></button></form>
            <form method="post" style="display:inline" onsubmit="return confirm('Delete this rule?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-ghost btn-sm" name="action" value="delete">Delete</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<section class="panel" id="ruleForm">
  <div class="panel-head"><h2><?= !empty($f['id']) ? 'Edit rule' : 'Add a rule' ?></h2></div>
  <div class="panel-body">
    <form method="post"><?= csrf_field() ?>
      <input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int) ($f['id'] ?? 0) ?>">
      <div class="field"><label for="cr_name">Name <span class="opt">shown to customers</span></label><input id="cr_name" name="name" maxlength="120" required value="<?= e($f['name'] ?? '') ?>" placeholder="e.g. Free delivery on 3+ items"></div>
      <div class="field-row">
        <div class="field"><label for="cr_qty">Minimum items in cart</label><input type="number" id="cr_qty" name="min_qty" min="0" value="<?= e((string) ($f['min_qty'] ?? '')) ?>" placeholder="e.g. 3"></div>
        <div class="field"><label for="cr_sub">…and/or minimum amount</label><div class="input-affix"><span class="affix"><?= $sym ?></span><input type="number" id="cr_sub" name="min_subtotal" min="0" step="0.01" value="<?= e((string) ((float) ($f['min_subtotal'] ?? 0) > 0 ? $f['min_subtotal'] : '')) ?>" placeholder="optional"></div></div>
      </div>
      <div class="field-row">
        <div class="field"><label for="cr_reward">Reward</label>
          <select id="cr_reward" name="reward">
            <option value="free_shipping" <?= ($f['reward'] ?? '') === 'free_shipping' ? 'selected' : '' ?>>Free delivery</option>
            <option value="percent" <?= ($f['reward'] ?? '') === 'percent' ? 'selected' : '' ?>>Percent off the order</option>
            <option value="fixed" <?= ($f['reward'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed amount off the order</option>
          </select></div>
        <div class="field"><label for="cr_value">Amount / percent <span class="opt">not needed for free delivery</span></label><input type="number" id="cr_value" name="value" min="0" step="0.01" value="<?= e((string) ((float) ($f['value'] ?? 0) > 0 ? $f['value'] : '')) ?>"></div>
      </div>
      <div class="field-row">
        <div class="field"><label for="cr_start">Starts <span class="opt">optional</span></label><input type="datetime-local" id="cr_start" name="starts_at" value="<?= e($startsIn) ?>"></div>
        <div class="field"><label for="cr_end">Ends <span class="opt">optional</span></label><input type="datetime-local" id="cr_end" name="expires_at" value="<?= e($endsIn) ?>"></div>
      </div>
      <button class="btn btn-primary"><?= !empty($f['id']) ? 'Save changes' : 'Add rule' ?></button>
      <?php if (!empty($f['id'])): ?><a class="btn btn-outline" href="/admin/cart_discounts.php">Cancel</a><?php endif; ?>
    </form>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
