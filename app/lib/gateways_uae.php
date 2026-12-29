<?php
/**
 * Card gateways that operate in the UAE. All are off until an owner adds approved merchant details.
 * Telr: telr-api.readme.io (hosted page, check, webhook), docs.telr.com/reference/request-methods (refund).
 * PayTabs: docs.paytabs.com hosted payment page, query and refund. Checkout.com: api-reference.checkout.com hosted payments.
 * Read December 2026. Built from the published documents; none has been run against a live merchant account yet.
 */
/** Real address, or the local stand-in while automated tests run. */
function api_url(string $u): string { return defined('MOCK_API') ? MOCK_API . '/' . preg_replace('~^https?://~', '', $u) : $u; }
function gateway_takes(string $k, string $cur): bool { return in_array($cur, array_map('strtoupper', setting("payments.{$k}_currencies")), true); }
/** Our own reference carries the payment id, so a callback can only ever match the payment it was made for. */
function payment_reference(array $o, int $pid): string { return $o['number'] . '-' . $pid; }
function payment_from_reference(string $s): int { return preg_match('~^WP-[A-Z0-9]{8}-(\d{1,10})$~', $s, $m) ? (int)$m[1] : 0; }
function payment_country(array $o): string { return $o['country'] ?: 'AE'; }

class TelrGateway implements Gateway {
    public function ready(string $c): bool { return setting('payments.telr_enabled') && gateway_takes('telr', $c) && setting('payments.telr_store') !== '' && secret_hint('payments.telr_key'); }
    private function call(array $d): array {
        $r = http_request('POST', api_url('https://secure.telr.com/gateway/order.json'), ['Content-Type: application/json', 'Accept: application/json'], j($d + ['store' => (int)setting('payments.telr_store'), 'authkey' => secret('payments.telr_key')]), 20);
        if ($r['code'] >= 500 || !is_array($r['json'])) throw new RuntimeException("Telr: error {$r['code']}");
        if (isset($r['json']['error'])) throw new GatewayDeclined('Telr: ' . mb_substr($r['json']['error']['message'] . ' ' . ($r['json']['error']['note'] ?? ''), 0, 200));
        return $r['json'];
    }
    public function start(array $o, int $pid): array {
        $back = order_link($o); $hook = abs_url(url('webhook', ['p' => 'telr']));
        $r = $this->call(['method' => 'create', 'framed' => 0, 'order' => ['cartid' => payment_reference($o, $pid), 'test' => gateway_mode() === 'live' ? '0' : '1', 'amount' => from_minor((int)$o['total']), 'currency' => $o['currency'], 'description' => mb_substr('Order ' . $o['number'], 0, 63)],
            'return' => ['authorised' => $back, 'declined' => $back, 'cancelled' => $back], 'webhooks' => [['url' => $hook]]]);
        return ['ref' => $r['order']['ref'], 'url' => $r['order']['url']];
    }
    public function lookup(array $p): array {
        $o = $this->call(['method' => 'check', 'order' => ['ref' => $p['session_ref']]])['order']; $t = $o['transaction'] ?? []; $code = (int)($o['status']['code'] ?? 0);
        if (payment_from_reference((string)($o['cartid'] ?? '')) !== (int)$p['id'] || (bool)(int)($o['test'] ?? 0) !== (gateway_mode() !== 'live')) throw new RuntimeException('Telr answered about a different payment.');
        // Telr's guides give both 3 and 4 as the "Paid" code, so the wording and the transaction must agree too. "H" means held for review: not paid yet.
        if (in_array($code, [3, 4], true) && strcasecmp(trim((string)($o['status']['text'] ?? '')), 'paid') === 0 && ($t['status'] ?? '') === 'A') return ['state' => 'paid', 'ref' => (string)$t['ref'], 'amount' => (int)to_minor((string)$o['amount']), 'currency' => (string)$o['currency']];
        return ['state' => in_array($code, [-1, -2, -3, 6, 7], true) ? 'failed' : 'open'];
    }
    public function event(string $body, array $h): ?array {
        parse_str($body, $d); $sec = secret('payments.telr_hook'); if ($sec === '') return null;
        $f = fn($k) => is_string($d["tran_$k"] ?? null) ? $d["tran_$k"] : '';
        $want = sha1(implode(':', [$sec, ...array_map($f, ['store', 'type', 'class', 'test', 'ref', 'prevref', 'firstref', 'currency', 'amount', 'cartid', 'desc', 'status', 'authcode', 'authmessage'])]));
        if (!hash_equals($want, strtolower($f('check'))) || $f('ref') === '') return null;
        return ['id' => $f('ref') . '-' . $f('status'), 'type' => trim($f('type') . ' ' . $f('status')), 'session' => '', 'payment' => strtolower($f('type')) === 'refund' ? 0 : payment_from_reference($f('cartid'))];
    }
    public function refund(array $p, array $r): array {
        if (!secret_hint('payments.telr_remote_key')) throw new GatewayDeclined('Telr refunds need the Remote API key. Add it in Settings, or refund in the Telr dashboard.');
        $x = new SimpleXMLElement('<remote/>'); $x->store = setting('payments.telr_store'); $x->key = secret('payments.telr_remote_key'); $t = $x->addChild('tran');
        foreach (['type' => 'refund', 'class' => 'ecom', 'currency' => $p['currency'], 'amount' => from_minor((int)$r['amount']), 'ref' => $p['provider_ref'], 'test' => gateway_mode() === 'live' ? '0' : '1'] as $k => $v) $t->$k = $v;
        $res = http_request('POST', api_url('https://secure.telr.com/gateway/remote.xml'), ['Content-Type: application/xml'], $x->asXML(), 25);
        $a = @simplexml_load_string($res['body'], 'SimpleXMLElement', LIBXML_NONET); if ($res['code'] >= 400 || !$a || !isset($a->auth->status)) throw new RuntimeException("Telr gave no clear answer (error {$res['code']}).");
        if ((string)$a->auth->status !== 'A') throw new GatewayDeclined('Telr: ' . mb_substr((string)$a->auth->message, 0, 200));
        return ['ref' => (string)$a->auth->tranref, 'done' => true];
    }
    public function refund_state(array $p, array $r): string { return 'done'; }
    public function cancel(array $p): void {}   // Telr pages lapse by themselves; a late payment reopens the order or raises an alert
}

class PayTabsGateway implements Gateway {
    const REGIONS = ['ARE' => ['UAE', 'secure.paytabs.com'], 'SAU' => ['Saudi Arabia', 'secure.paytabs.sa'], 'EGY' => ['Egypt', 'secure-egypt.paytabs.com'], 'OMN' => ['Oman', 'secure-oman.paytabs.com'], 'JOR' => ['Jordan', 'secure-jordan.paytabs.com'], 'KWT' => ['Kuwait', 'secure-kuwait.paytabs.com'], 'GLOBAL' => ['Global', 'secure-global.paytabs.com']];
    private function opt(string $k): string { return 'payments.paytabs_' . gateway_mode() . "_$k"; }
    public static function host(): string { return self::REGIONS[setting('payments.paytabs_region')][1]; }
    public function ready(string $c): bool { return setting('payments.paytabs_enabled') && gateway_takes('paytabs', $c) && setting($this->opt('profile')) !== '' && secret_hint($this->opt('key')); }
    private function call(string $path, array $d): array {
        $r = http_request('POST', api_url('https://' . self::host() . "/payment/$path"), ['Authorization: ' . secret($this->opt('key')), 'Content-Type: application/json'], j(['profile_id' => (int)setting($this->opt('profile'))] + $d), 20);
        if ($r['code'] >= 500 || !is_array($r['json'])) throw new RuntimeException("PayTabs: error {$r['code']}");
        if ($r['code'] >= 400) throw new GatewayDeclined('PayTabs: ' . mb_substr((string)($r['json']['message'] ?? "error {$r['code']}"), 0, 200));
        return $r['json'];
    }
    public function start(array $o, int $pid): array {
        $a = unj($o['address']); $back = abs_url(url('return', ['n' => $o['number'], 'k' => explode('k=', order_link($o))[1]]));
        $r = $this->call('request', ['tran_type' => 'sale', 'tran_class' => 'ecom', 'cart_id' => payment_reference($o, $pid), 'cart_description' => 'Order ' . $o['number'], 'cart_currency' => $o['currency'], 'cart_amount' => $o['total'] / 100, 'hide_shipping' => true,
            'callback' => abs_url(url('webhook', ['p' => 'paytabs'])), 'return' => $back, 'customer_details' => array_filter(['name' => $o['name'], 'email' => $o['email'], 'phone' => $o['phone'], 'street1' => $a['line1'] ?? '', 'city' => $a['city'] ?? '', 'state' => $a['region'] ?? '', 'zip' => $a['postcode'] ?? '', 'country' => payment_country($o)])]);
        if (empty($r['redirect_url'])) throw new RuntimeException('PayTabs did not return a payment page.');
        return ['ref' => $r['tran_ref'], 'url' => $r['redirect_url']];
    }
    public function lookup(array $p): array {
        $r = $this->call('query', ['tran_ref' => $p['session_ref']]); $s = $r['payment_result']['response_status'] ?? '';
        if (payment_from_reference((string)($r['cart_id'] ?? '')) !== (int)$p['id']) throw new RuntimeException('PayTabs answered about a different payment.');
        if ($s === 'A' && strcasecmp((string)($r['tran_type'] ?? ''), 'sale') === 0) return ['state' => 'paid', 'ref' => $r['tran_ref'], 'amount' => (int)round((float)$r['cart_amount'] * 100), 'currency' => (string)$r['cart_currency']];
        return ['state' => in_array($s, ['D', 'E', 'V', 'X', 'C'], true) ? 'failed' : 'open'];
    }
    public function event(string $body, array $h): ?array {
        $k = secret($this->opt('key')); if ($k === '' || !hash_equals(hash_hmac('sha256', $body, $k), strtolower($h['signature'] ?? ''))) return null;
        $e = json_decode($body, true); if (!is_array($e) || empty($e['tran_ref'])) return null;
        $s = (string)($e['payment_result']['response_status'] ?? ''); $sale = strcasecmp((string)($e['tran_type'] ?? ''), 'sale') === 0;
        return ['id' => $e['tran_ref'] . '-' . $s, 'type' => trim(($e['tran_type'] ?? '') . " $s"), 'session' => $sale ? (string)$e['tran_ref'] : ''];
    }
    public function refund(array $p, array $r): array {
        $x = $this->call('request', ['tran_type' => 'refund', 'tran_class' => 'ecom', 'cart_id' => 'refund-' . $r['id'], 'cart_description' => 'Refund', 'cart_currency' => $p['currency'], 'cart_amount' => $r['amount'] / 100, 'tran_ref' => $p['provider_ref']]);
        $s = $x['payment_result']['response_status'] ?? ''; if ($s === 'A') return ['ref' => $x['tran_ref'], 'done' => true];
        if (in_array($s, ['H', 'P'], true)) return ['ref' => $x['tran_ref'], 'done' => false];
        if ($s === '') throw new RuntimeException('PayTabs gave no clear answer.');
        throw new GatewayDeclined('PayTabs: ' . mb_substr((string)($x['payment_result']['response_message'] ?? 'refused'), 0, 200));
    }
    public function refund_state(array $p, array $r): string { $s = $this->call('query', ['tran_ref' => $r['provider_ref']])['payment_result']['response_status'] ?? ''; return $s === 'A' ? 'done' : (in_array($s, ['D', 'E', 'V', 'X', 'C'], true) ? 'failed' : 'open'); }
    public function cancel(array $p): void {}
}

class CheckoutGateway implements Gateway {
    private function opt(string $k): string { return 'payments.checkout_' . gateway_mode() . "_$k"; }
    public function ready(string $c): bool { return setting('payments.checkout_enabled') && gateway_takes('checkout', $c) && setting($this->opt('prefix')) !== '' && secret_hint($this->opt('key')) && secret_hint($this->opt('hook')); }
    private function call(string $method, string $path, ?array $d = null, string $idem = ''): array {
        $h = ['Authorization: Bearer ' . secret($this->opt('key')), 'Content-Type: application/json']; if ($idem) $h[] = "Cko-Idempotency-Key: $idem";
        $r = http_request($method, api_url('https://' . setting($this->opt('prefix')) . (gateway_mode() === 'live' ? '.api.checkout.com/' : '.api.sandbox.checkout.com/') . $path), $h, $d === null ? null : j($d), 20);
        if ($r['code'] >= 400) { $m = 'Checkout.com: ' . mb_substr(implode(', ', (array)($r['json']['error_codes'] ?? [])) ?: "error {$r['code']}", 0, 200); throw $r['code'] < 500 && !in_array($r['code'], [409, 429], true) ? new GatewayDeclined($m) : new RuntimeException($m); }
        return $r['json'] ?? [];
    }
    public function start(array $o, int $pid): array {
        $back = order_link($o); $ch = setting($this->opt('channel'));
        $r = $this->call('POST', 'hosted-payments', ['amount' => (int)$o['total'], 'currency' => $o['currency'], 'reference' => payment_reference($o, $pid), 'description' => 'Order ' . $o['number'], 'billing' => ['address' => ['country' => payment_country($o)]], 'customer' => ['name' => $o['name'], 'email' => $o['email']],
            'success_url' => $back, 'failure_url' => $back, 'cancel_url' => $back] + ($ch !== '' ? ['processing_channel_id' => $ch] : []), "wop-session-$pid");
        return ['ref' => $r['id'], 'url' => $r['_links']['redirect']['href']];
    }
    public function lookup(array $p): array {
        $s = $this->call('GET', 'hosted-payments/' . rawurlencode($p['session_ref'])); $id = (string)($s['payment_id'] ?? '');
        if (str_starts_with($id, 'pay_')) {
            $x = $this->call('GET', 'payments/' . rawurlencode($id));
            if (payment_from_reference((string)($x['reference'] ?? '')) !== (int)$p['id']) throw new RuntimeException('Checkout.com answered about a different payment.');
            if (in_array($x['status'] ?? '', ['Captured', 'Partially Refunded', 'Refunded'], true)) return ['state' => 'paid', 'ref' => $id, 'amount' => (int)$x['amount'], 'currency' => (string)$x['currency']];   // "Authorized" is still waiting for the money to be captured
        }
        return ['state' => ($s['status'] ?? '') === 'Expired' ? 'failed' : 'open'];
    }
    public function event(string $body, array $h): ?array {
        $k = secret($this->opt('hook')); if ($k === '' || !hash_equals(hash_hmac('sha256', $body, $k), strtolower($h['cko-signature'] ?? ''))) return null;
        $e = json_decode($body, true); if (!is_array($e) || empty($e['id'])) return null; $t = (string)($e['type'] ?? ''); $d = $e['data'] ?? [];
        if (in_array($t, ['payment_refunded', 'payment_refund_declined'], true)) return ['id' => $e['id'], 'type' => $t, 'session' => '', 'refund' => (string)($d['action_id'] ?? '?'), 'ok' => $t === 'payment_refunded'];
        return ['id' => $e['id'], 'type' => $t, 'session' => '', 'payment' => payment_from_reference((string)($d['reference'] ?? ''))];
    }
    public function refund(array $p, array $r): array { $x = $this->call('POST', 'payments/' . rawurlencode($p['provider_ref']) . '/refunds', ['amount' => (int)$r['amount'], 'reference' => 'refund-' . $r['id']], 'wop-refund-' . $r['id']); return ['ref' => $x['action_id'], 'done' => false]; }
    public function refund_state(array $p, array $r): string { foreach ($this->call('GET', 'payments/' . rawurlencode($p['provider_ref']) . '/actions') as $a) if (($a['id'] ?? '') === $r['provider_ref']) return !array_key_exists('approved', $a) ? 'open' : ($a['approved'] ? 'done' : 'failed'); return 'open'; }
    public function cancel(array $p): void {}
}
