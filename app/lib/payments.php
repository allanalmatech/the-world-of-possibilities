<?php
/**
 * Payment providers. Each one opens a provider-hosted page, verifies callbacks, looks up a payment and refunds.
 * Card details never touch this site. Browser returns are navigation only; money is confirmed server to server.
 * Docs used: docs.stripe.com/api/checkout/sessions, docs.stripe.com/webhooks, developer.paypal.com Orders v2 and Webhooks v1 (checked December 2026).
 */
class GatewayDeclined extends RuntimeException {}   // the provider gave a definite "no"

interface Gateway {
    public function ready(string $currency): bool;
    /** @return array{ref:string,url:string} */
    public function start(array $order, int $paymentId): array;
    /** Ask the provider for the truth. @return array{state:string,ref?:string,amount?:int,currency?:string} state: paid, open, failed */
    public function lookup(array $payment): array;
    /** Verify a callback. @return array{id:string,type:string,session:string,refund?:string,ok?:bool}|null */
    public function event(string $body, array $headers): ?array;
    /** @return array{ref:string,done:bool} */
    public function refund(array $payment, array $refund): array;
    /** What became of a refund already accepted: done, failed or open. Never sends anything. */
    public function refund_state(array $payment, array $refund): string;
    public function cancel(array $payment): void;
}
function gateway(string $k): Gateway { return match ($k) { 'test' => new TestGateway, 'stripe' => new StripeGateway, 'paypal' => new PayPalGateway, 'manual' => new ManualGateway, 'telr' => new TelrGateway, 'paytabs' => new PayTabsGateway, 'checkout' => new CheckoutGateway }; }
const CARD_GATEWAYS = ['stripe' => 'Stripe', 'telr' => 'Telr', 'paytabs' => 'PayTabs', 'checkout' => 'Checkout.com', 'paypal' => 'PayPal'];
/** Telr and PayTabs have no idempotency key, so an unanswered refund is never sent again automatically. */
function gateway_repeats_safely(string $k): bool { return !in_array($k, ['telr', 'paytabs'], true); }
function gateway_mode(): string { return setting('payments.mode') === 'live' ? 'live' : 'test'; }
/** Providers that can take this currency right now. */
function payment_methods(string $cur): array { return array_values(array_filter([...array_keys(CARD_GATEWAYS), 'manual', 'test'], fn($k) => gateway($k)->ready($cur))); }

/** Opens (or reopens) a payment for a pending order and returns where to send the shopper. */
function start_payment(array $o): string {
    if ($o['status'] !== 'pending' || in_array($o['payment_status'], ['paid', 'refunded', 'partially_refunded'], true)) return order_link($o);
    if ((int)$o['total'] === 0) { confirm_payment((int)$o['id'], 'free', '', 'free-' . $o['id'], 0, $o['currency']); return order_link($o); }   // fully covered by a discount
    // One open payment page per order: a double click or a second tab gets the same page, so nobody can pay twice.
    val('SELECT GET_LOCK(?, 25)', ["wop_pay_{$o['id']}"]);
    try {
        $open = row("SELECT * FROM payments WHERE order_id=? AND provider=? AND status='started' AND session_url<>'' AND created_at>? ORDER BY id DESC LIMIT 1", [$o['id'], $o['provider'], now(-1500)]);
        if ($open) return $open['session_url'];
        $id = insert('payments', ['order_id' => $o['id'], 'provider' => $o['provider'], 'amount' => $o['total'], 'currency' => $o['currency'], 'created_at' => now(), 'updated_at' => now()]);
        try { $r = gateway($o['provider'])->start($o, $id); }
        catch (Throwable $x) { update('payments', ['status' => 'failed', 'updated_at' => now()], 'id=?', [$id]); app_log("start {$o['provider']} {$o['number']}: " . $x->getMessage(), 'payments'); throw new UserError(t('checkout.payment_failed')); }
        update('payments', ['session_ref' => $r['ref'], 'session_url' => $r['url']], 'id=?', [$id]);
        return $r['url'];
    } finally { val('SELECT RELEASE_LOCK(?)', ["wop_pay_{$o['id']}"]); }
}
/** Checks one payment with its provider and applies the answer. Used by the return page, callbacks and the scheduled check. */
function settle_payment(array $p): string {
    $r = gateway($p['provider'])->lookup($p);
    if ($r['state'] === 'paid') return confirm_payment((int)$p['order_id'], $p['provider'], $p['session_ref'], $r['ref'], $r['amount'], $r['currency']);
    if ($r['state'] === 'failed') { q("UPDATE payments SET status='failed', updated_at=? WHERE id=? AND status='started'", [now(), $p['id']]); payment_failed((int)$p['order_id']); }
    return $r['state'];
}
/** Verified callback entry point. Each provider event is recorded once and can be retried from the dashboard. */
function handle_callback(string $provider, string $body, array $headers): int {
    $e = gateway($provider)->event($body, $headers);
    if (!$e) { app_log("$provider callback refused: signature did not match", 'payments'); return 400; }
    $new = q("INSERT INTO provider_events (provider,event_id,type,created_at,updated_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE attempts=attempts+1, updated_at=VALUES(updated_at)", [$provider, $e['id'], mb_substr($e['type'], 0, 80), now(), now()]);
    $row = row('SELECT * FROM provider_events WHERE provider=? AND event_id=?', [$provider, $e['id']]);
    if ($row['status'] === 'done' || $row['status'] === 'ignored') return 200;
    try {
        $msg = '';
        if (!empty($e['refund'])) {
            $r = row("SELECT id FROM refunds WHERE provider_ref=? AND status='pending'", [$e['refund']]);
            if ($r) { if ($e['ok'] ?? false) refund_finish((int)$r['id']); else update('refunds', ['status' => 'failed', 'error' => 'The provider could not complete this refund.'], "id=? AND status='pending'", [$r['id']]); }
            else $msg = 'No waiting refund matches. If it was made in the provider dashboard, record it by hand.';
            $status = 'done';
        } else {
            $p = !empty($e['payment']) ? row('SELECT * FROM payments WHERE provider=? AND id=?', [$provider, $e['payment']]) : null; $p ??= $e['session'] !== '' ? row('SELECT * FROM payments WHERE provider=? AND session_ref=? ORDER BY id DESC LIMIT 1', [$provider, $e['session']]) : null;
            if ($p) { $msg = settle_payment($p); $status = 'done'; update('provider_events', ['order_id' => $p['order_id']], 'id=?', [$row['id']]); }
            else { $status = 'ignored'; $msg = 'Not linked to an order here.'; }
        }
        update('provider_events', ['status' => $status, 'message' => $msg, 'updated_at' => now()], 'id=?', [$row['id']]);
        return 200;
    } catch (Throwable $x) {
        update('provider_events', ['status' => 'failed', 'message' => mb_substr($x->getMessage(), 0, 500), 'updated_at' => now()], 'id=?', [$row['id']]);
        app_log("$provider event {$e['id']}: " . $x->getMessage(), 'payments');
        return 500;   // the provider will send it again
    }
}

/** Practice provider. Refuses to work in live mode. */
class TestGateway implements Gateway {
    public function ready(string $c): bool { return gateway_mode() === 'test' && setting('payments.test_enabled'); }
    public function start(array $o, int $pid): array { $ref = 'test_' . bin2hex(random_bytes(12)); return ['ref' => $ref, 'url' => url('pay', ['s' => $ref])]; }
    private function file(string $s): string { if (!preg_match('~^test_[a-f0-9]{24}$~', $s)) throw new UserError('Unknown practice payment.'); $d = storage_path('testpay'); if (!is_dir($d)) mkdir($d, 0700, true); return "$d/$s"; }
    /** What the pretend bank decided: paid, failed. */
    public function decide(string $s, string $state): void { file_put_contents($this->file($s), $state); }
    public function lookup(array $p): array {
        $f = $this->file($p['session_ref']); $s = is_file($f) ? file_get_contents($f) : 'open';
        return $s === 'paid' ? ['state' => 'paid', 'ref' => 'pay_' . substr($p['session_ref'], 5), 'amount' => (int)$p['amount'], 'currency' => $p['currency']] : ['state' => $s === 'failed' ? 'failed' : 'open'];
    }
    public static function sign(string $body): string { return hash_hmac('sha256', $body, app_key()); }
    public function event(string $body, array $h): ?array { if (gateway_mode() !== 'test' || !hash_equals(self::sign($body), $h['x-test-signature'] ?? '')) return null; $e = json_decode($body, true); return ['id' => $e['id'], 'type' => $e['type'], 'session' => $e['session']]; }
    public function refund(array $p, array $r): array { return ['ref' => 'ref_' . substr($r['idempotency_key'], 0, 16), 'done' => true]; }
    public function refund_state(array $p, array $r): string { return 'done'; }
    public function cancel(array $p): void { if (!is_file($this->file($p['session_ref']))) $this->decide($p['session_ref'], 'failed'); }
}
/** Bank transfer: staff mark the order as paid. */
class ManualGateway implements Gateway {
    public function ready(string $c): bool { return (bool)setting('payments.manual_enabled') && setting('payments.manual_text') !== ''; }
    public function start(array $o, int $pid): array { clear_ordered($o); email_order('order_manual', $o, 'manual-' . $o['id'], null, ['instructions' => setting('payments.manual_text')]); send_mail_after_response(); return ['ref' => 'manual_' . $pid, 'url' => order_link($o)]; }
    public function lookup(array $p): array { return ['state' => 'open']; }
    public function event(string $b, array $h): ?array { return null; }
    public function refund(array $p, array $r): array { return ['ref' => 'bank transfer', 'done' => true]; }
    public function refund_state(array $p, array $r): string { return 'done'; }
    public function cancel(array $p): void {}
}
class StripeGateway implements Gateway {
    private const VERSION = '2026-12-16.endive';
    private function key(): string { return secret('payments.stripe_' . gateway_mode() . '_key'); }
    public function ready(string $c): bool { return setting('payments.stripe_enabled') && secret_hint('payments.stripe_' . gateway_mode() . '_key') && secret_hint('payments.stripe_' . gateway_mode() . '_hook'); }
    private function call(string $method, string $path, array $d = [], string $idem = ''): array {
        $h = ['Authorization: Bearer ' . $this->key(), 'Stripe-Version: ' . self::VERSION, 'Content-Type: application/x-www-form-urlencoded'];
        if ($idem) $h[] = "Idempotency-Key: $idem";
        $base = defined('STRIPE_API') ? STRIPE_API : 'https://api.stripe.com';
        $r = http_request($method, "$base/v1/$path", $h, $method === 'POST' ? http_build_query($d) : null, 20);
        if ($r['code'] >= 400) { $m = 'Stripe: ' . ($r['json']['error']['message'] ?? "error {$r['code']}"); throw $r['code'] < 500 && !in_array($r['code'], [409, 429], true) ? new GatewayDeclined($m) : new RuntimeException($m); }
        return $r['json'];
    }
    public function start(array $o, int $pid): array {
        // One line for the exact order total, so discounts and tax can never be recalculated differently.
        $s = $this->call('POST', 'checkout/sessions', ['mode' => 'payment', 'client_reference_id' => $o['number'], 'customer_email' => $o['email'], 'metadata' => ['order' => $o['number']], 'payment_intent_data' => ['metadata' => ['order' => $o['number']]],
            'adaptive_pricing' => ['enabled' => 'false'], 'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($o['currency']), 'unit_amount' => $o['total'], 'product_data' => ['name' => theme()['site_name'] . ' order ' . $o['number']]]]],
            'success_url' => order_link($o), 'cancel_url' => order_link($o), 'expires_at' => max(time() + 1860, strtotime($o['reserve_until'] . ' UTC') - 120)], "wop-session-$pid");
        return ['ref' => $s['id'], 'url' => $s['url']];
    }
    public function lookup(array $p): array {
        $s = $this->call('GET', 'checkout/sessions/' . rawurlencode($p['session_ref']));
        if ($s['payment_status'] === 'paid') return ['state' => 'paid', 'ref' => $s['payment_intent'], 'amount' => (int)$s['amount_total'], 'currency' => strtoupper($s['currency'])];
        return ['state' => $s['status'] === 'expired' ? 'failed' : 'open'];
    }
    public function event(string $body, array $h): ?array {
        $t = null; $sigs = [];
        foreach (explode(',', $h['stripe-signature'] ?? '') as $part) { [$k, $v] = explode('=', trim($part), 2) + ['', '']; if ($k === 't') $t = $v; if ($k === 'v1') $sigs[] = $v; }
        $sec = secret('payments.stripe_' . gateway_mode() . '_hook');
        if ($sec === '' || !ctype_digit((string)$t) || abs(time() - (int)$t) > 300) return null;
        $want = hash_hmac('sha256', "$t.$body", $sec); $ok = false;
        foreach ($sigs as $s) $ok = hash_equals($want, $s) || $ok;
        if (!$ok || !($e = json_decode($body, true)) || empty($e['id'])) return null;
        $obj = $e['data']['object'] ?? [];
        if (in_array($e['type'], ['refund.updated', 'refund.failed'], true) && in_array($obj['status'] ?? '', ['succeeded', 'failed', 'canceled'], true)) return ['id' => $e['id'], 'type' => $e['type'], 'session' => '', 'refund' => $obj['id'], 'ok' => $obj['status'] === 'succeeded'];
        return ['id' => $e['id'], 'type' => $e['type'], 'session' => str_starts_with($e['type'], 'checkout.session.') ? (string)($obj['id'] ?? '') : ''];
    }
    public function refund(array $p, array $r): array { $x = $this->call('POST', 'refunds', ['payment_intent' => $p['provider_ref'], 'amount' => $r['amount']], 'wop-refund-' . $r['idempotency_key']); if ($x['status'] === 'failed') throw new GatewayDeclined('Stripe could not complete this refund.'); return ['ref' => $x['id'], 'done' => $x['status'] === 'succeeded']; }
    public function refund_state(array $p, array $r): string { $s = $this->call('GET', 'refunds/' . rawurlencode($r['provider_ref']))['status']; return $s === 'succeeded' ? 'done' : (in_array($s, ['failed', 'canceled'], true) ? 'failed' : 'open'); }
    public function cancel(array $p): void { $this->call('POST', 'checkout/sessions/' . rawurlencode($p['session_ref']) . '/expire'); }
}
class PayPalGateway implements Gateway {
    public function ready(string $c): bool { $m = gateway_mode(); return in_array($c, ['USD', 'GBP'], true) && setting('payments.paypal_enabled') && setting("payments.paypal_{$m}_id") && setting("payments.paypal_{$m}_hook") && secret_hint("payments.paypal_{$m}_secret"); }
    private function base(): string { return defined('PAYPAL_API') ? PAYPAL_API : (gateway_mode() === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com'); }
    private function token(): string {
        static $t; if ($t) return $t;
        $m = gateway_mode();
        $r = http_request('POST', $this->base() . '/v1/oauth2/token', ['Authorization: Basic ' . base64_encode(setting("payments.paypal_{$m}_id") . ':' . secret("payments.paypal_{$m}_secret")), 'Content-Type: application/x-www-form-urlencoded'], 'grant_type=client_credentials');
        if ($r['code'] !== 200) throw new RuntimeException('PayPal sign-in failed. Check the client ID and secret.');
        return $t = $r['json']['access_token'];
    }
    private function call(string $method, string $path, ?array $d = null, string $idem = ''): array {
        $h = ['Authorization: Bearer ' . $this->token(), 'Content-Type: application/json', 'Prefer: return=representation']; if ($idem) $h[] = "PayPal-Request-Id: $idem";
        $r = http_request($method, $this->base() . $path, $h, $d === null ? null : ($d ? j($d) : '{}'), 20);
        if ($r['code'] >= 400) { $m = 'PayPal: ' . ($r['json']['details'][0]['issue'] ?? $r['json']['name'] ?? "error {$r['code']}"); throw $r['code'] < 500 && $r['code'] !== 429 ? new GatewayDeclined($m) : new RuntimeException($m); }
        return $r['json'] ?? [];
    }
    private static function dec(int $m): string { return number_format($m / 100, 2, '.', ''); }
    public function start(array $o, int $pid): array {
        $r = $this->call('POST', '/v2/checkout/orders', ['intent' => 'CAPTURE', 'purchase_units' => [['custom_id' => $o['number'], 'invoice_id' => $o['number'] . '-' . $pid, 'amount' => ['currency_code' => $o['currency'], 'value' => self::dec((int)$o['total'])]]],
            'payment_source' => ['paypal' => ['experience_context' => ['return_url' => order_link($o), 'cancel_url' => order_link($o), 'shipping_preference' => 'NO_SHIPPING', 'user_action' => 'PAY_NOW', 'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED']]]], "wop-order-$pid");
        foreach ($r['links'] as $l) if (in_array($l['rel'], ['payer-action', 'approve'], true)) return ['ref' => $r['id'], 'url' => $l['href']];
        throw new RuntimeException('PayPal did not return a payment page.');
    }
    public function lookup(array $p): array {
        $id = rawurlencode($p['session_ref']); $o = $this->call('GET', "/v2/checkout/orders/$id");
        if ($o['status'] === 'APPROVED') {   // capture only while the order can still be fulfilled
            $ord = order_get((int)$p['order_id']);
            if ($ord['status'] !== 'pending' || in_array($ord['payment_status'], ['paid', 'refunded', 'partially_refunded'], true)) return ['state' => 'failed'];
            $o = $this->call('POST', "/v2/checkout/orders/$id/capture", [], "wop-capture-{$p['id']}");
        }
        $c = $o['purchase_units'][0]['payments']['captures'][0] ?? null;
        if ($c && in_array($c['status'], ['COMPLETED', 'PARTIALLY_REFUNDED', 'REFUNDED'], true)) return ['state' => 'paid', 'ref' => $c['id'], 'amount' => (int)to_minor($c['amount']['value']), 'currency' => $c['amount']['currency_code']];
        return ['state' => in_array($o['status'], ['VOIDED'], true) || in_array($c['status'] ?? '', ['DECLINED', 'FAILED'], true) ? 'failed' : 'open'];
    }
    public function event(string $body, array $h): ?array {
        $e = json_decode($body, true); if (!$e || empty($e['id'])) return null;
        $r = $this->call('POST', '/v1/notifications/verify-webhook-signature', ['auth_algo' => $h['paypal-auth-algo'] ?? '', 'cert_url' => $h['paypal-cert-url'] ?? '', 'transmission_id' => $h['paypal-transmission-id'] ?? '', 'transmission_sig' => $h['paypal-transmission-sig'] ?? '', 'transmission_time' => $h['paypal-transmission-time'] ?? '', 'webhook_id' => setting('payments.paypal_' . gateway_mode() . '_hook'), 'webhook_event' => $e]);
        if (($r['verification_status'] ?? '') !== 'SUCCESS') return null;
        $s = $e['event_type'] === 'CHECKOUT.ORDER.APPROVED' ? ($e['resource']['id'] ?? '') : (str_starts_with($e['event_type'], 'PAYMENT.CAPTURE.') ? ($e['resource']['supplementary_data']['related_ids']['order_id'] ?? '') : '');
        return ['id' => $e['id'], 'type' => $e['event_type'], 'session' => (string)$s];
    }
    public function refund(array $p, array $r): array { $x = $this->call('POST', '/v2/payments/captures/' . rawurlencode($p['provider_ref']) . '/refund', ['amount' => ['value' => self::dec((int)$r['amount']), 'currency_code' => $p['currency']]], 'wop-refund-' . $r['id']); return ['ref' => $x['id'], 'done' => $x['status'] === 'COMPLETED']; }
    public function refund_state(array $p, array $r): string { $s = $this->call('GET', '/v2/payments/refunds/' . rawurlencode($r['provider_ref']))['status']; return $s === 'COMPLETED' ? 'done' : (in_array($s, ['FAILED', 'CANCELLED'], true) ? 'failed' : 'open'); }
    public function cancel(array $p): void {}   // an unapproved PayPal order simply lapses; lookup() never captures a closed order
}
