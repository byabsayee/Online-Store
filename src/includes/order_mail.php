<?php
/**
 * Order-related emails: confirmation when an order is placed, and the status
 * update sent when the shop moves an order along. Both work for guests too,
 * as long as they gave an email at checkout. Never throws.
 */
require_once __DIR__ . '/mail.php';

const ORDER_STATUS_LABELS = ['pending' => 'Pending', 'processing' => 'Processing', 'shipped' => 'Shipped', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

/** The email to reach the customer on: what they typed at checkout, else their account's. */
function order_customer_email(array $order): ?string {
    if (!empty($order['customer_email'])) return $order['customer_email'];
    if (!empty($order['user_id'])) {
        $s = db()->prepare('SELECT email FROM users WHERE id = ?');
        $s->execute([$order['user_id']]);
        $e = $s->fetchColumn();
        if ($e) return $e;
    }
    return null;
}

/** Full https link for use inside an email (a relative "/order/…" does not work in a mail client). */
function mail_url(string $path): string {
    return preg_match('~^https?://~i', $path) ? $path : mail_base_url() . '/' . ltrim($path, '/');
}

/** For a guest order: a nudge to create an account (or log in) with the same email, which pulls this order into it. */
function order_guest_cta(array $order, string $email): string {
    if (!empty($order['user_id'])) return '';
    $q = db()->prepare('SELECT 1 FROM users WHERE email = ?');
    $q->execute([strtolower($email)]);
    $hasAccount = (bool) $q->fetchColumn();
    return '<p style="color:#4a5670;font-size:14px;margin-top:18px;">You checked out as a guest. '
        . ($hasAccount ? 'Log in' : 'Create an account') . ' with <strong>' . e($email)
        . '</strong> and this order is added to your account automatically, so you can track it. Or track it any time without an account at <a href="' . e(mail_url('/orders')) . '">' . e(mail_url('/orders')) . '</a> with your order number and this email.</p>'
        . order_email_button($hasAccount ? mail_url('/login') : mail_url('/register?email=' . rawurlencode($email)), $hasAccount ? 'Log in' : 'Create your account');
}

function order_email_button(string $href, string $label): string {
    $bg = theme_settings()['primary'];
    return '<p style="margin:20px 0;"><a href="' . e($href) . '" style="background:' . e($bg) . ';color:' . e(contrast_text($bg))
        . ';padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:bold;">' . e($label) . '</a></p>';
}

function send_order_confirmation(int $orderId): void {
    try {
        $stmt = db()->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        if (!$order) return;
        $to = order_customer_email($order);
        if (!$to) return;

        $itemsStmt = db()->prepare('SELECT * FROM order_items WHERE order_id = ?');
        $itemsStmt->execute([$orderId]);
        $rows = '';
        foreach ($itemsStmt->fetchAll() as $it) {
            $rows .= '<tr><td style="padding:6px 0;border-bottom:1px solid #eee;">' . e($it['product_name'])
                . ($it['variant_label'] ? '<br><span style="color:#8791a6;font-size:12px;">' . e($it['variant_label']) . '</span>' : '')
                . '</td><td style="padding:6px 8px;border-bottom:1px solid #eee;text-align:center;">× ' . (int) $it['quantity']
                . '</td><td style="padding:6px 0;border-bottom:1px solid #eee;text-align:right;">' . e(money((float) $it['subtotal'])) . '</td></tr>';
        }
        $isCod = ($order['payment_method'] ?? 'cod') === 'cod';
        $proof = order_payment_proof($order);
        $totals = '<p style="text-align:right;margin:10px 0 0;">'
            . (((float) ($order['discount'] ?? 0)) > 0 ? 'Discount' . (order_discount_note($order) !== '' ? ' (' . e(order_discount_note($order)) . ')' : '') . ': &minus;' . e(money((float) $order['discount'])) . '<br>' : '')
            . 'Shipping (' . e(delivery_area_label($order['delivery_area'])) . '): ' . e(money((float) $order['shipping_fee'])) . '<br>'
            . '<strong>Total: ' . e(money((float) $order['total'])) . '</strong></p>';
        $payNote = '<p>Payment: ' . e(order_payment_name($order))
            . ($isCod ? ' — please have ' . e(money((float) $order['total'])) . ' ready when your order arrives.' : '')
            . ($proof !== '' ? '<br><span style="color:#8791a6;font-size:13px;">' . e($proof) . '</span>' : '') . '</p>';
        $vars = [
            'first_name' => email_first_name((string) $order['shipping_name']), 'order_number' => e($order['order_number']),
            'invoice_note' => order_invoice_differs($order) ? ' and your invoice ID is <strong>' . e(order_invoice_id($order)) . '</strong>' : '',
            'items_table' => '<table style="width:100%;border-collapse:collapse;font-size:14px;">' . $rows . '</table>',
            'totals' => $totals, 'payment_note' => $payNote,
            'delivery_to' => e($order['shipping_name']) . ', ' . e($order['shipping_line1']) . ', ' . e($order['shipping_city']),
            'billing_line' => empty($order['billing_same_as_shipping']) ? '<p>Billing to: ' . e($order['billing_name']) . ', ' . e($order['billing_line1']) . ', ' . e($order['billing_city']) . '</p>' : '',
            'button' => !empty($order['user_id']) ? ['href' => mail_url(order_url($order['order_number']))] : order_guest_cta($order, $to),
        ];
        [$subject, $html] = email_render('order_confirmation', $vars);
        send_email($to, $order['shipping_name'], $subject, $html, null, null, 'order');
    } catch (Throwable $e) {
        error_log('[order_mail] confirmation failed: ' . $e->getMessage());
    }
}

/**
 * Checkout entry point: sends the confirmation email, but when customers are shown the Byabsayee invoice it first gives the
 * book a few seconds to number the order, so the email can carry the invoice ID. Never waits longer than ~10 s, never
 * throws: if the book is slow, unreachable or paused, the email goes out with the order number exactly as before.
 */
function send_order_confirmation_synced(int $orderId): void {
    try {
        if (function_exists('invoice_source') && invoice_source() === 'book' && function_exists('erp_active') && erp_active()) {
            $deadline = microtime(true) + 10;
            $has = function () use ($orderId): bool {
                $q = db()->prepare('SELECT book_invoice_no FROM orders WHERE id = ?');
                $q->execute([$orderId]);
                return trim((string) $q->fetchColumn()) !== '';
            };
            $tries = 0;
            while (!$has() && microtime(true) < $deadline && $tries < 6) {
                $tries++;
                erp_flush(1);                  // sends the queued order event (another flush may hold the lock: then we just wait)
                if ($has()) break;
                usleep(1200000);
            }
            if (!$has() && microtime(true) < $deadline + 4) {
                // Last resort: ask the book directly (covers a lost answer).
                $link = erp_link_by_local('order', $orderId);
                if ($link && !empty($link['last_payload'])) {
                    [$info, $state] = erp_fetch_book_invoice_info($link['entity_uuid']);
                    if ($state === 'ok') erp_order_save_invoice($link['entity_uuid'], $info);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[order_mail] invoice wait failed: ' . $e->getMessage());
    }
    send_order_confirmation($orderId);
}

function send_order_status_email(array $order, string $newStatus, ?string $note): void {
    try {
        $to = order_customer_email($order);
        if (!$to) return;
        $label = ORDER_STATUS_LABELS[$newStatus] ?? ucfirst($newStatus);
        [$subject, $html] = email_render('order_status', [
            'first_name' => email_first_name((string) $order['shipping_name']), 'order_number' => e($order['order_number']),
            'invoice_note' => order_invoice_differs($order) ? ' (invoice <strong>' . e(order_invoice_id($order)) . '</strong>)' : '',
            'status' => e($label), 'note' => $note ? '<p>' . e($note) . '</p>' : '',
            'button' => !empty($order['user_id']) ? ['href' => mail_url(order_url($order['order_number']))] : order_guest_cta($order, $to),
        ]);
        send_email($to, $order['shipping_name'], $subject, $html, null, null, 'order-status');
    } catch (Throwable $e) {
        error_log('[order_mail] status email failed: ' . $e->getMessage());
    }
}
