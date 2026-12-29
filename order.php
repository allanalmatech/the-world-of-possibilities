<?php
/** Order page for customers and guests. Coming back from a provider only triggers a server-side check. */
require __DIR__ . '/app/bootstrap.php';
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
$o = row('SELECT * FROM orders WHERE number=?', [input('n', '', 20)]); $k = input('k', '', 100);
if (!$o || !order_allowed($o, $k)) { flash(t('order.link_expired'), 'error'); redirect(url('track')); }
$id = (int)$o['id']; $self = url('order', array_filter(['n' => $o['number'], 'k' => $k]));
if (is_post()) {
    csrf_check();
    try {
        if (input('do') === 'retry') redirect(start_payment($o));
        if (input('do') === 'return' && in_array($o['payment_status'], ['paid', 'partially_refunded'], true)) {
            $why = input('reason', '', 2000); if ($why === '') throw new UserError(t('checkout.fix'));
            if (val("SELECT 1 FROM returns WHERE order_id=? AND status IN ('requested','approved','received')", [$id])) throw new UserError(t('return.sent'));
            insert('returns', ['order_id' => $id, 'reason' => $why, 'created_at' => now(), 'updated_at' => now()]); flash(t('return.sent'));
        }
    } catch (UserError $x) { flash($x->getMessage(), 'error'); }
    redirect($self);
}
$pay = row('SELECT * FROM payments WHERE order_id=? ORDER BY id DESC LIMIT 1', [$id]);
if ($pay && $pay['status'] === 'started' && $pay['session_ref'] !== '' && $pay['provider'] !== 'test' && $pay['provider'] !== 'manual' && rate_ok("settle$id", 6, 60)) { try { settle_payment($pay); } catch (Throwable $x) { app_log('return check: ' . $x->getMessage(), 'payments'); } $o = order_get($id); $pay = row('SELECT * FROM payments WHERE id=?', [$pay['id']]); }
if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) json_out(['state' => $o['status'] . $o['payment_status']]);
render_page('order', ['title' => t('order.title', ['number' => $o['number']]), 'noindex' => true, 'o' => $o, 'pay' => $pay, 'lines' => order_lines($id), 'ship' => rows('SELECT * FROM fulfilments WHERE order_id=? AND kind<>\'digital\'', [$id]),
    'files' => rows('SELECT e.*, l.title, l.options, (SELECT COUNT(*) FROM digital_files f WHERE f.variant_id=e.variant_id AND f.current=1) has FROM entitlements e JOIN order_lines l ON l.id=e.order_line_id WHERE e.order_id=? AND e.revoked_at IS NULL', [$id]), 'ret' => row('SELECT * FROM returns WHERE order_id=? ORDER BY id DESC LIMIT 1', [$id])]);
