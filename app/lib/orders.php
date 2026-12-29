<?php
/** Order placement, payment confirmation, stock, refunds and fulfilment. Every state change goes through here. */

function order_get(int $id, bool $lock = false): array { $o = row('SELECT * FROM orders WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id]); if (!$o) throw new NotFound('order'); return $o; }
function order_lines(int $id): array { return rows('SELECT * FROM order_lines WHERE order_id=? ORDER BY id', [$id]); }
function stock_move(int $variant, int $delta, string $reason, ?int $order = null): void { insert('stock_moves', ['variant_id' => $variant, 'delta' => $delta, 'reason' => $reason, 'order_id' => $order, 'admin_id' => $_SESSION['admin_id'] ?? null, 'created_at' => now()]); }

/**
 * Creates the order and holds stock in one transaction. $d: key, provider, email, name, phone, country, address, rate_id, note, expect_total.
 * The key is a hash of the form and basket, so a double click returns the same order instead of making another.
 */
function place_order(array $cart, array $d): array {
    try {
        return tx(function () use ($cart, $d) {
            if ($o = row('SELECT * FROM orders WHERE checkout_key=?', [$d['key']])) return $o;
            $cur = $d['currency'];
            $ids = col('SELECT variant_id FROM cart_items WHERE cart_id=? AND saved=0 ORDER BY variant_id', [$cart['id']]);
            if ($ids) q('SELECT id FROM variants WHERE id IN (' . marks($ids) . ') ORDER BY id FOR UPDATE', $ids)->fetchAll();
            $lines = cart_lines($cart, $cur);
            if (!$lines) throw new UserError(t('cart.empty'));
            foreach ($lines as $l) if ($l['problem'] || $l['notice']) throw new UserError(t('checkout.stock', ['title' => $l['title']]));
            [$coupon, $bad] = coupon_check($cart['coupon_code'], $lines, $cur, $d['customer_id'], $d['email'], true);
            if ($bad) { throw new UserError($bad); }
            $rate = null;
            if (needs_shipping($lines)) {
                foreach (shipping_options($d['country'], $cur, $lines) as $r) if ((int)$r['id'] === $d['rate_id']) $rate = $r;
                if (!$rate) throw new UserError(t('checkout.no_methods'));
            }
            $pts = 0; if (!empty($d['use_points']) && $d['customer_id'] && loyalty_on()) { q('SELECT id FROM customers WHERE id=? FOR UPDATE', [$d['customer_id']])->fetchAll(); $pts = loyalty_balance((int)$d['customer_id'])[0]; }
            $t = price_order($lines, $cur, $coupon, $d['country'], $rate, $pts);
            if ($d['expect_total'] !== $t['total']) throw new UserError(t('checkout.price_changed', ['amount' => money($t['total'], $cur)]));
            $hold = $d['provider'] === 'manual' ? 86400 * (int)setting('payments.manual_days') : 60 * (int)setting('store.reserve_minutes');
            $id = insert('orders', ['number' => order_number(), 'checkout_key' => $d['key'], 'cart_id' => $cart['id'], 'customer_id' => $d['customer_id'], 'email' => $d['email'], 'name' => $d['name'], 'phone' => $d['phone'], 'provider' => $d['provider'], 'is_test' => (int)(setting('payments.mode') === 'test'),
                'currency' => $cur, 'prices_include_tax' => (int)$t['inclusive'], 'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'points_used' => $t['points_used'], 'points_discount' => $t['points_discount'], 'shipping' => $t['shipping'], 'shipping_tax' => $t['shipping_tax'], 'tax' => $t['tax'], 'total' => $t['total'], 'coupon_id' => $coupon['id'] ?? null, 'coupon_code' => $coupon['code'] ?? '',
                'shipping_name' => $rate['name'] ?? '', 'address' => $rate ? j($d['address']) : null, 'country' => $d['country'], 'customer_note' => $d['note'], 'reserve_until' => now($hold), 'created_at' => now()]);
            foreach ($t['lines'] as $l) insert('order_lines', ['order_id' => $id, 'variant_id' => $l['id'], 'product_id' => $l['product_id'], 'sku' => $l['sku'], 'title' => $l['title'], 'options' => $l['options_text'], 'fulfilment' => $l['fulfilment'], 'qty' => $l['qty'], 'unit_amount' => $l['amount'], 'discount' => $l['line_discount'], 'tax_name' => $l['tax_name'], 'tax_bp' => $l['tax_bp'], 'tax' => $l['line_tax'], 'total' => $l['line_total']]);
            hold_stock($id); $o = order_get($id); loyalty_spend($o);
            return $o;
        });
    } catch (PDOException $x) {
        if (is_duplicate($x) && ($o = row('SELECT * FROM orders WHERE checkout_key=?', [$d['key']]))) return $o;
        throw $x;
    }
}
function order_number(): string { $a = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; do { $n = 'WP-'; for ($i = 0; $i < 8; $i++) $n .= $a[random_int(0, 30)]; } while (val('SELECT id FROM orders WHERE number=?', [$n])); return $n; }

/** Holds stock for tracked lines. Returns titles that were short (nothing is held for those). */
function hold_stock(int $order): array {
    $short = [];
    foreach (rows("SELECT v.id, v.stock, v.reserved, l.title, SUM(l.qty) qty FROM order_lines l JOIN variants v ON v.id=l.variant_id WHERE l.order_id=? AND v.fulfilment='physical' AND v.track_stock=1 GROUP BY v.id, v.stock, v.reserved, l.title ORDER BY v.id", [$order]) as $l) {
        if (!q('UPDATE variants SET reserved=reserved+? WHERE id=? AND stock-reserved>=?', [$l['qty'], $l['id'], $l['qty']])->rowCount()) { $short[] = $l['title']; continue; }
        q("INSERT INTO reservations (order_id,variant_id,qty,state) VALUES (?,?,?,'held') ON DUPLICATE KEY UPDATE state='held', qty=VALUES(qty)", [$order, $l['id'], $l['qty']]);
    }
    return $short;
}
function release_stock(int $order): void {
    foreach (rows("SELECT * FROM reservations WHERE order_id=? AND state='held' ORDER BY variant_id FOR UPDATE", [$order]) as $r) {
        q('UPDATE variants SET reserved=reserved-? WHERE id=?', [$r['qty'], $r['variant_id']]);
        q("UPDATE reservations SET state='released' WHERE order_id=? AND variant_id=?", [$order, $r['variant_id']]);
    }
}
function close_order(int $id, string $as): bool {
    return tx(function () use ($id, $as) {
        $o = order_get($id, true);
        if ($o['status'] !== 'pending' || $o['payment_status'] === 'paid') return false;
        release_stock($id); loyalty_closed($o); update('orders', ['status' => $as, 'reserve_until' => null], 'id=?', [$id]);
        return true;
    });
}

/**
 * Called for every verified "money received" signal, however it arrives and however often.
 * Returns done, already, duplicate or mismatch.
 */
function confirm_payment(int $orderId, string $provider, string $sessionRef, string $ref, int $amount, string $currency): string {
    $result = tx(function () use ($orderId, $provider, $sessionRef, $ref, $amount, $currency) {
        $o = order_get($orderId, true);
        $p = row('SELECT * FROM payments WHERE provider=? AND provider_ref=?', [$provider, $ref]) ?? row("SELECT * FROM payments WHERE provider=? AND session_ref=? AND session_ref<>'' AND order_id=? AND provider_ref IS NULL ORDER BY id DESC LIMIT 1", [$provider, $sessionRef, $orderId]);
        if ($p && in_array($p['status'], ['succeeded', 'duplicate', 'mismatch'], true)) return 'already';
        $paid = in_array($o['payment_status'], ['paid', 'partially_refunded', 'refunded'], true);
        $state = $amount !== (int)$o['total'] || $currency !== $o['currency'] ? 'mismatch' : ($paid ? 'duplicate' : 'succeeded');
        $data = ['provider_ref' => $ref, 'amount' => $amount, 'currency' => $currency, 'status' => $state, 'updated_at' => now()];
        if ($p) update('payments', $data, 'id=?', [$p['id']]); else insert('payments', $data + ['order_id' => $orderId, 'provider' => $provider, 'session_ref' => $sessionRef, 'created_at' => now()]);
        if ($state === 'mismatch') { update('orders', ['attention' => 'Received ' . (isset(CURRENCIES[$currency]) ? money($amount, $currency) : "$amount $currency") . ' but the order total is ' . money((int)$o['total'], $o['currency']) . '. Nothing was sent. Check with ' . $provider . '.'], 'id=?', [$orderId]); return 'mismatch'; }
        if ($state === 'duplicate') { update('orders', ['attention' => 'Paid twice. Refund payment ' . $ref . ' in ' . $provider . '.'], 'id=?', [$orderId]); return 'duplicate'; }

        $note = '';
        if ($o['status'] !== 'pending') { $short = hold_stock($orderId); $note = $short ? 'Paid after the order had closed, and there is not enough stock for: ' . implode(', ', $short) . '. Restock or refund.' : 'Paid after the order had closed. Stock was available, so it was reopened.'; }
        foreach (rows("SELECT * FROM reservations WHERE order_id=? AND state='held' ORDER BY variant_id FOR UPDATE", [$orderId]) as $r) {
            q('UPDATE variants SET stock=stock-?, reserved=reserved-? WHERE id=?', [$r['qty'], $r['qty'], $r['variant_id']]);
            q("UPDATE reservations SET state='consumed' WHERE order_id=? AND variant_id=?", [$orderId, $r['variant_id']]);
            stock_move((int)$r['variant_id'], -(int)$r['qty'], 'sale', $orderId);
        }
        $kinds = [];
        foreach (order_lines($orderId) as $l) {
            $kinds[$l['fulfilment']] = 1;
            if ($l['fulfilment'] === 'digital' && $l['variant_id']) q('INSERT IGNORE INTO entitlements (order_line_id,order_id,customer_id,variant_id,max_downloads,created_at) VALUES (?,?,?,?,?,?)', [$l['id'], $orderId, $o['customer_id'], $l['variant_id'], (int)setting('store.max_downloads') * $l['qty'], now()]);
        }
        foreach ($kinds as $k => $_) q('INSERT IGNORE INTO fulfilments (order_id,kind,status,updated_at) VALUES (?,?,?,?)', [$orderId, $k, $k === 'digital' ? 'delivered' : 'to_do', now()]);
        update('orders', ['payment_status' => 'paid', 'status' => array_keys($kinds) === ['digital'] ? 'completed' : 'processing', 'provider' => $provider, 'paid_at' => now(), 'reserve_until' => null, 'attention' => $note], 'id=?', [$orderId]);
        clear_ordered($o); loyalty_paid($o, $o['status'] !== 'pending'); pod_queue($orderId);
        email_order('order_paid', order_get($orderId), 'paid-' . $orderId);
        if ($to = setting('site.contact_email')) email_order('staff_order', order_get($orderId), 'staff-' . $orderId, $to);
        return 'done';
    });
    if ($result === 'done') send_mail_after_response();
    return $result;
}
/** Takes the ordered items out of the shopper's cart. Runs on payment, or at once for bank transfers. */
function clear_ordered(array $o): void {
    if (!$o['cart_id']) return;
    q('DELETE i FROM cart_items i JOIN order_lines l ON l.variant_id=i.variant_id AND l.order_id=? WHERE i.cart_id=? AND i.saved=0', [$o['id'], $o['cart_id']]); q("UPDATE carts SET coupon_code='' WHERE id=?", [$o['cart_id']]);
}
function payment_failed(int $orderId): void { q("UPDATE orders SET payment_status='failed' WHERE id=? AND payment_status='unpaid'", [$orderId]); }

/** Guest link to an order; signed and time limited. */
function order_link(array $o): string { return abs_url(url('order', ['n' => $o['number'], 'k' => sign_ref('order' . $o['id'], time() + 86400 * (int)setting('store.guest_link_days'))])); }
function order_allowed(array $o, string $k): bool { $c = customer(); return ($c && (int)$o['customer_id'] === (int)$c['id']) || check_ref('order' . $o['id'], $k); }

/**
 * Refund. $qty maps order line id to units being refunded; $amount is what goes back in total.
 * The pending row and its key are saved first, so a retry after a timeout cannot refund twice.
 */
function refund_order(int $orderId, int $amount, array $qty, bool $restock, string $reason, string $key): array {
    $r = tx(function () use ($orderId, $amount, $qty, $restock, $reason, $key) {
        $o = order_get($orderId, true);
        if ($old = row('SELECT * FROM refunds WHERE idempotency_key=?', [$key])) return $old;
        if (!in_array($o['payment_status'], ['paid', 'partially_refunded'], true)) throw new UserError('Only a paid order can be refunded.');
        $open = (int)val("SELECT COALESCE(SUM(amount),0) FROM refunds WHERE order_id=? AND status IN ('pending','succeeded')", [$orderId]);
        if ($amount < 1 || $amount > $o['total'] - $open) throw new UserError('Enter an amount up to ' . money($o['total'] - $open, $o['currency']) . '.');
        $plan = [];
        foreach (order_lines($orderId) as $l) { $n = (int)($qty[$l['id']] ?? 0); if (!$n) continue; if ($n < 0 || $n > $l['qty'] - $l['refunded_qty']) throw new UserError('You can refund up to ' . ($l['qty'] - $l['refunded_qty']) . ' of ' . $l['title'] . '.'); $plan[$l['id']] = $n; }
        $pay = row("SELECT * FROM payments WHERE order_id=? AND status='succeeded' ORDER BY id LIMIT 1", [$orderId]);
        $id = insert('refunds', ['order_id' => $orderId, 'payment_id' => $pay['id'], 'amount' => $amount, 'reason' => $reason, 'idempotency_key' => $key, 'plan' => j(['qty' => (object)$plan, 'restock' => $restock]), 'admin_id' => $_SESSION['admin_id'] ?? null, 'created_at' => now()]);
        return row('SELECT * FROM refunds WHERE id=?', [$id]);
    });
    return $r['status'] === 'pending' ? refund_send((int)$r['id']) : $r;
}
/** Sends a pending refund. Safe to run again: the provider sees the same key each time. */
function refund_send(int $id): array {
    $r = row('SELECT * FROM refunds WHERE id=?', [$id]); $p = row('SELECT * FROM payments WHERE id=?', [$r['payment_id']]);
    if ($r['status'] !== 'pending') return $r;
    $again = fn() => row('SELECT * FROM refunds WHERE id=?', [$id]);
    if ($r['provider_ref'] !== '') {   // already accepted: only ask how it is going, never send it twice
        try { $s = gateway($p['provider'])->refund_state($p, $r); } catch (Throwable $x) { app_log("refund $id check: " . $x->getMessage(), 'payments'); return $r; }
        if ($s === 'done') refund_finish($id); elseif ($s === 'failed') update('refunds', ['status' => 'failed', 'error' => 'The provider could not complete this refund.'], "id=? AND status='pending'", [$id]);
        return $again();
    }
    if ($r['hold']) return $r;
    if (strtotime($r['created_at'] . ' UTC') < time() - 82800) { refund_hold($id); return $again(); }   // providers forget repeat keys after about a day
    if (!gateway_repeats_safely($p['provider']) && !q("UPDATE refunds SET hold=1, error='Sending' WHERE id=? AND hold=0", [$id])->rowCount()) return $again();
    try { $res = gateway($p['provider'])->refund($p, $r); }
    catch (GatewayDeclined $x) { update('refunds', ['status' => 'failed', 'hold' => 0, 'error' => mb_substr($x->getMessage(), 0, 300)], "id=? AND status='pending'", [$id]); return row('SELECT * FROM refunds WHERE id=?', [$id]); }
    catch (Throwable $x) { app_log("refund $id: " . $x->getMessage(), 'payments'); if (!gateway_repeats_safely($p['provider'])) refund_hold($id); else update('refunds', ['error' => 'No clear answer yet: ' . mb_substr($x->getMessage(), 0, 250)], 'id=?', [$id]); return row('SELECT * FROM refunds WHERE id=?', [$id]); }
    update('refunds', ['provider_ref' => $res['ref'], 'hold' => 0, 'error' => $res['done'] ? '' : 'The provider is still processing this refund.'], 'id=?', [$id]);
    if ($res['done']) refund_finish($id);
    return row('SELECT * FROM refunds WHERE id=?', [$id]);
}
/** Stops automatic sending until a person has looked in the provider's dashboard. */
function refund_hold(int $id): void {
    $r = row('SELECT * FROM refunds WHERE id=?', [$id]); update('refunds', ['hold' => 1, 'error' => 'The provider did not answer clearly. Look for this refund in its dashboard, then say below whether it went through.'], "id=? AND status='pending'", [$id]);
    q("UPDATE orders SET attention=? WHERE id=? AND attention=''", ['A refund needs checking in the provider dashboard before anything else is sent.', $r['order_id']]);
}
/** A person looked in the provider's dashboard and told us what happened. */
function refund_resolve(int $id, bool $went): void {
    $r = row("SELECT * FROM refunds WHERE id=? AND status='pending' AND hold=1", [$id]); if (!$r) throw new UserError('This refund is not waiting for an answer.');
    if ($went) { update('refunds', ['provider_ref' => 'checked by hand'], 'id=?', [$id]); refund_finish($id); } else update('refunds', ['status' => 'failed', 'hold' => 0, 'error' => 'Not received by the provider. You can refund again.'], 'id=?', [$id]);
    audit('refund_checked', 'order', $r['order_id'], $went ? 'It went through' : 'It did not go through');
}
function refund_finish(int $id): void {
    tx(function () use ($id) {
        $r = row('SELECT * FROM refunds WHERE id=?', [$id]); $o = order_get((int)$r['order_id'], true);
        if (!q("UPDATE refunds SET status='succeeded', error='' WHERE id=? AND status='pending'", [$id])->rowCount()) return;
        $plan = unj($r['plan']); $full = $o['refunded'] + $r['amount'] >= $o['total'];
        update('orders', ['refunded' => $o['refunded'] + $r['amount'], 'payment_status' => $full ? 'refunded' : 'partially_refunded'], 'id=?', [$o['id']]);
        foreach (order_lines((int)$o['id']) as $l) {
            $n = (int)($plan['qty'][$l['id']] ?? 0);
            if ($n) {
                q('UPDATE order_lines SET refunded_qty=refunded_qty+? WHERE id=?', [$n, $l['id']]);
                if (!empty($plan['restock']) && $l['variant_id'] && q("UPDATE variants SET stock=stock+? WHERE id=? AND fulfilment='physical' AND track_stock=1", [$n, $l['variant_id']])->rowCount()) stock_move((int)$l['variant_id'], $n, 'refund', (int)$o['id']);
            }
            if (setting('store.refund_revokes') && ($full || $l['refunded_qty'] + $n >= $l['qty'])) q('UPDATE entitlements SET revoked_at=? WHERE order_line_id=? AND revoked_at IS NULL', [now(), $l['id']]);
        }
        if ($full) { q("UPDATE fulfilments SET status='cancelled', updated_at=? WHERE order_id=? AND status IN ('to_do','packed')", [now(), $o['id']]); refresh_order_status((int)$o['id']); }
        loyalty_refunded(order_get((int)$o['id']), $id); if ($full) pod_refunded((int)$o['id']);
        audit('refund', 'order', $o['id'], money((int)$r['amount'], $o['currency']) . ' ' . $r['reason']);
        email_order('order_refunded', order_get((int)$o['id']), 'refund-' . $id, null, ['amount' => money((int)$r['amount'], $o['currency'])]);
    });
    send_mail_after_response();
}

function fulfilment_update(int $id, array $d): void {
    tx(function () use ($id, $d) {
        $f = row('SELECT * FROM fulfilments WHERE id=? FOR UPDATE', [$id]); if (!$f) throw new NotFound('fulfilment');
        $steps = ['to_do' => ['to_do', 'packed', 'shipped', 'cancelled'], 'packed' => ['to_do', 'packed', 'shipped', 'cancelled'], 'shipped' => ['shipped', 'delivered'], 'delivered' => ['delivered', 'shipped'], 'cancelled' => ['cancelled', 'to_do']];
        if (!in_array($d['status'], $steps[$f['status']], true)) throw new UserError('This parcel cannot go from ' . str_replace('_', ' ', $f['status']) . ' to ' . str_replace('_', ' ', $d['status']) . '.');
        update('fulfilments', ['status' => $d['status'], 'carrier' => $d['carrier'], 'tracking_number' => $d['tracking_number'], 'tracking_url' => $d['tracking_url'], 'shipped_at' => $d['status'] === 'shipped' ? ($f['shipped_at'] ?? now()) : $f['shipped_at'], 'updated_at' => now()], 'id=?', [$id]);
        $o = order_get((int)$f['order_id']);
        if ($d['status'] === 'shipped' && $f['status'] !== 'shipped') email_order('order_shipped', $o, "shipped-$id", null, ['tracking' => trim($d['carrier'] . ' ' . $d['tracking_number'] . ' ' . $d['tracking_url']) ?: 'No tracking number for this parcel.']);
        refresh_order_status((int)$o['id']); audit('fulfilment', 'order', $o['id'], $d['status']);
    });
    send_mail_after_response();
}
function refresh_order_status(int $id): void {
    $s = col('SELECT status FROM fulfilments WHERE order_id=?', [$id]);
    if (!$s) return;
    update('orders', ['status' => array_diff($s, ['cancelled']) === [] ? 'cancelled' : (array_diff($s, ['delivered', 'shipped', 'cancelled']) === [] ? 'completed' : 'processing')], 'id=?', [$id]);
}
function download_link(array $ent): string { return url('download', ['e' => $ent['id'], 'k' => sign_ref('dl' . $ent['id'], time() + 86400)]); }
/** Removes personal data but keeps order, payment and tax records with an anonymous profile. */
function customer_erase(int $id): void {
    tx(function () use ($id) {
        $c = row('SELECT * FROM customers WHERE id=? FOR UPDATE', [$id]);
        q('DELETE FROM addresses WHERE customer_id=?', [$id]); q('DELETE FROM wishlist WHERE customer_id=?', [$id]); q('DELETE FROM reviews WHERE customer_id=?', [$id]); q('DELETE FROM carts WHERE customer_id=?', [$id]); mailchimp_forget($c['email'], 'delete'); q('DELETE FROM subscribers WHERE email=?', [$c['email']]); q('DELETE FROM cart_reminders WHERE email=?', [$c['email']]); q('DELETE FROM loyalty_ledger WHERE customer_id=?', [$id]);
        q("DELETE FROM emails WHERE to_email=? AND status<>'queued'", [$c['email']]); q('DELETE FROM contact_messages WHERE email=?', [$c['email']]);
        update('customers', ['name' => 'Deleted customer', 'email' => "deleted-$id@invalid", 'phone' => '', 'password_hash' => '!', 'status' => 'erased', 'session_epoch' => $c['session_epoch'] + 1], 'id=?', [$id]);
        audit('erase', 'customer', $id);
    });
}
