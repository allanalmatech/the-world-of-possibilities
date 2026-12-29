<?php
/**
 * Print on demand. A paid order's print lines are sent once to Printful or Printify, then followed until they ship.
 * Docs: developers.printful.com (API v1), developers.printify.com (December 2026).
 */
abstract class PodConnector extends Connector {
    /** An order made earlier with our reference, or null. @return array{id:string,status:string}|null */
    abstract public function find(string $ref): ?array;
    /** @return array{id:string,status:string} */
    abstract public function create(array $order, array $lines, bool $confirm): array;
    abstract public function confirm(string $id): void;
    /** @return array{status:string,shipped:bool,problem:string,waiting:bool,carrier:string,number:string,url:string} */
    abstract public function status(string $id): array;
    public bool $canFind = true;
}
class Printful extends PodConnector {
    public string $p = 'printful';
    private function api(string $m, string $path, ?array $d = null, array $ok = []): array { $h = ['Authorization: Bearer ' . conn_secret('printful', 'token'), 'Content-Type: application/json']; if (conn('printful', 'store') !== '') $h[] = 'X-PF-Store-Id: ' . conn('printful', 'store'); return $this->call($m, "https://api.printful.com/$path", $h, $d === null ? null : j($d), $ok); }
    protected function problem(array $j): string { return (string)($j['error']['message'] ?? $j['result'] ?? ''); }
    public function ready(): bool { return conn_has('printful', [], ['token']); }
    public function test(): string { $r = $this->api('GET', 'store/products?limit=1'); return 'Connected. ' . (int)($r['json']['paging']['total'] ?? 0) . ' products in this store.'; }
    public function catalogue(): iterable {
        for ($off = 0; ; $off += 50) { $r = $this->api('GET', "store/products?limit=50&offset=$off")['json']; foreach ($r['result'] ?? [] as $x) foreach ($this->api('GET', "store/products/{$x['id']}")['json']['result']['sync_variants'] ?? [] as $v) yield ['id' => (string)$v['id'], 'sku' => (string)($v['sku'] ?? ''), 'title' => (string)$v['name'], 'extra' => [], 'url' => '']; if (count($r['result'] ?? []) < 50) return; }
    }
    public function find(string $ref): ?array { $r = $this->api('GET', 'orders/@' . rawurlencode($ref), null, [404]); return $r['code'] === 404 ? null : ['id' => (string)$r['json']['result']['id'], 'status' => $r['json']['result']['status']]; }
    public function create(array $o, array $lines, bool $confirm): array {
        $a = unj($o['address']); $r = $this->api('POST', 'orders?confirm=' . ($confirm ? 'true' : 'false'), ['external_id' => $o['number'], 'recipient' => array_filter(['name' => $a['name'], 'address1' => $a['line1'], 'address2' => $a['line2'], 'city' => $a['city'], 'state_code' => state_code($a['country'], $a['region']), 'country_code' => $a['country'], 'zip' => $a['postcode'], 'phone' => $a['phone'], 'email' => $o['email']], fn($x) => $x !== ''), 'items' => array_map(fn($l) => ['sync_variant_id' => (int)$l['remote_id'], 'quantity' => $l['n']], $lines)]);
        return ['id' => (string)$r['json']['result']['id'], 'status' => $r['json']['result']['status']];
    }
    public function confirm(string $id): void { if ($this->api('GET', 'orders/' . rawurlencode($id))['json']['result']['status'] === 'draft') $this->api('POST', 'orders/' . rawurlencode($id) . '/confirm'); }
    public function status(string $id): array {
        $o = $this->api('GET', 'orders/' . rawurlencode($id))['json']['result']; $s = $o['status']; $sh = $o['shipments'][0] ?? [];
        return ['status' => $s, 'shipped' => $s === 'fulfilled', 'waiting' => $s === 'draft', 'problem' => ['failed' => 'Printful could not accept this order.', 'canceled' => 'This order was cancelled in Printful.', 'onhold' => 'Printful has put this order on hold.'][$s] ?? '', 'carrier' => (string)($sh['carrier'] ?? ''), 'number' => (string)($sh['tracking_number'] ?? ''), 'url' => (string)($sh['tracking_url'] ?? '')];
    }
}
class Printify extends PodConnector {
    public string $p = 'printify'; public bool $canFind = false;   // orders cannot be looked up by our reference, so an unclear answer goes to a person
    private function api(string $m, string $path, ?array $d = null): array { return $this->call($m, 'https://api.printify.com/v1/' . $path, ['Authorization: Bearer ' . conn_secret('printify', 'token'), 'Content-Type: application/json;charset=utf-8'], $d === null ? null : ($d ? j($d) : '{}'))['json']; }
    private function shop(): string { return 'shops/' . rawurlencode(conn('printify', 'shop')); }
    public function ready(): bool { return conn_has('printify', ['shop'], ['token']); }
    public function test(): string { foreach ($this->api('GET', 'shops.json') as $s) if ((string)$s['id'] === conn('printify', 'shop')) return 'Connected to ' . $s['title'] . '.'; throw new ProviderRefused('The key works, but it has no shop with this ID.'); }
    public function catalogue(): iterable { for ($n = 1; ; $n++) { $r = $this->api('GET', $this->shop() . "/products.json?limit=50&page=$n"); foreach ($r['data'] ?? [] as $x) foreach ($x['variants'] as $v) if ($v['is_enabled'] ?? true) yield ['id' => "{$x['id']}:{$v['id']}", 'sku' => (string)($v['sku'] ?? ''), 'title' => $x['title'] . ' ' . ($v['title'] ?? ''), 'extra' => [], 'url' => '']; if ($n >= (int)($r['last_page'] ?? 1)) return; } }
    public function find(string $ref): ?array { return null; }
    public function create(array $o, array $lines, bool $confirm): array {
        $a = unj($o['address']); $n = explode(' ', trim($a['name']), 2); $items = []; foreach ($lines as $l) { [$pid, $vid] = explode(':', $l['remote_id']) + ['', '0']; $items[] = ['product_id' => $pid, 'variant_id' => (int)$vid, 'quantity' => $l['n']]; }
        $r = $this->api('POST', $this->shop() . '/orders.json', ['external_id' => $o['number'], 'label' => $o['number'], 'line_items' => $items, 'shipping_method' => 1, 'send_shipping_notification' => false, 'address_to' => ['first_name' => $n[0], 'last_name' => $n[1] ?? '-', 'email' => $o['email'], 'phone' => $a['phone'], 'country' => $a['country'], 'region' => state_code($a['country'], $a['region']), 'address1' => $a['line1'], 'address2' => $a['line2'], 'city' => $a['city'], 'zip' => $a['postcode']]]);
        return ['id' => (string)$r['id'], 'status' => 'on-hold'];
    }
    public function confirm(string $id): void { if (in_array($this->api('GET', $this->shop() . '/orders/' . rawurlencode($id) . '.json')['status'] ?? '', ['on-hold', 'pending'], true)) $this->api('POST', $this->shop() . '/orders/' . rawurlencode($id) . '/send_to_production.json', []); }
    public function status(string $id): array {
        $o = $this->api('GET', $this->shop() . '/orders/' . rawurlencode($id) . '.json'); $s = (string)$o['status']; $sh = $o['shipments'][0] ?? [];
        return ['status' => $s, 'shipped' => $s === 'fulfilled', 'waiting' => $s === 'on-hold', 'problem' => ['canceled' => 'This order was cancelled in Printify.', 'has-issues' => 'Printify reports a problem with this order.', 'payment-not-received' => 'Printify could not take its payment for this order.'][$s] ?? '', 'carrier' => (string)($sh['carrier'] ?? ''), 'number' => (string)($sh['number'] ?? ''), 'url' => (string)($sh['url'] ?? '')];
    }
}
/** Both services want the two-letter state for these countries. */
function state_code(string $country, string $r): string {
    static $m = ['US' => 'Alabama AL,Alaska AK,Arizona AZ,Arkansas AR,California CA,Colorado CO,Connecticut CT,Delaware DE,District of Columbia DC,Florida FL,Georgia GA,Hawaii HI,Idaho ID,Illinois IL,Indiana IN,Iowa IA,Kansas KS,Kentucky KY,Louisiana LA,Maine ME,Maryland MD,Massachusetts MA,Michigan MI,Minnesota MN,Mississippi MS,Missouri MO,Montana MT,Nebraska NE,Nevada NV,New Hampshire NH,New Jersey NJ,New Mexico NM,New York NY,North Carolina NC,North Dakota ND,Ohio OH,Oklahoma OK,Oregon OR,Pennsylvania PA,Rhode Island RI,South Carolina SC,South Dakota SD,Tennessee TN,Texas TX,Utah UT,Vermont VT,Virginia VA,Washington WA,West Virginia WV,Wisconsin WI,Wyoming WY',
        'CA' => 'Alberta AB,British Columbia BC,Manitoba MB,New Brunswick NB,Newfoundland and Labrador NL,Northwest Territories NT,Nova Scotia NS,Nunavut NU,Ontario ON,Prince Edward Island PE,Quebec QC,Saskatchewan SK,Yukon YT', 'AU' => 'Australian Capital Territory ACT,New South Wales NSW,Northern Territory NT,Queensland QLD,South Australia SA,Tasmania TAS,Victoria VIC,Western Australia WA'];
    foreach (explode(',', $m[$country] ?? '') as $x) { if ($x === '') continue; $at = strrpos($x, ' '); if (strcasecmp(trim($r), substr($x, 0, $at)) === 0 || strcasecmp(trim($r), substr($x, $at + 1)) === 0) return substr($x, $at + 1); }
    return trim($r);
}
/** Print lines still wanted, with the provider that makes each one. A product linked to both uses Printful. */
function pod_lines(int $order): array {
    $on = conn_on_list('pod'); $out = [];
    foreach (rows("SELECT l.id, l.title, l.variant_id, l.qty-l.refunded_qty n FROM order_lines l WHERE l.order_id=? AND l.fulfilment='pod' AND l.qty>l.refunded_qty", [$order]) as $l) {
        $k = $on ? row('SELECT provider, remote_id FROM provider_links WHERE variant_id=? AND remote_id<>\'\' AND provider IN (' . marks($on) . ') ORDER BY FIELD(provider,\'printful\',\'printify\') LIMIT 1', [$l['variant_id'], ...$on]) : null;
        $out[] = $l + ['provider' => $k['provider'] ?? '', 'remote_id' => $k['remote_id'] ?? '', 'n' => (int)$l['n']];
    }
    return $out;
}
function order_attention(int $order, string $msg): void { q("UPDATE orders SET attention=LEFT(TRIM(CONCAT(attention,' ',?)),300) WHERE id=? AND attention NOT LIKE ?", [$msg, $order, '%' . addcslashes(mb_substr($msg, 0, 80), '%_\\') . '%']); }
/** Runs inside payment confirmation, so an order is queued exactly when it is paid. */
function pod_queue(int $order): int {
    if (!conn_on_list('pod')) return 0; $by = []; $none = [];
    foreach (pod_lines($order) as $l) if ($l['provider']) $by[$l['provider']] = 1; else $none[] = $l['title'];
    foreach ($by as $p => $_) q('INSERT IGNORE INTO provider_orders (provider,order_id,next_at,created_at,updated_at) VALUES (?,?,?,?,?)', [$p, $order, now(), now(), now()]);
    if ($none) order_attention($order, 'Not linked to a print service, so nothing was sent for: ' . implode(', ', $none) . '.');
    return count($by);
}
function pod_send(int $id): void {
    if (!q("UPDATE provider_orders SET status='sending', attempts=attempts+1, updated_at=? WHERE id=? AND status='queued'", [now(), $id])->rowCount()) return;
    $x = row('SELECT * FROM provider_orders WHERE id=?', [$id]); $o = order_get((int)$x['order_id']); $c = connector($x['provider']); $name = conn_name($x['provider']);
    $to = fn(string $st, string $m, array $more = []) => update('provider_orders', ['status' => $st, 'message' => mb_substr(clean_message($m), 0, 500), 'updated_at' => now()] + $more, 'id=?', [$id]);
    $review = function (string $m) use ($to, $o, $name) { $to('review', $m); order_attention((int)$o['id'], "$name needs a look."); };
    if (!conn_on($x['provider'])) { $review("$name is turned off."); return; }
    if (!in_array($o['payment_status'], ['paid', 'partially_refunded'], true)) { $to('cancelled', 'The order is not paid any more.'); return; }
    $lines = array_values(array_filter(pod_lines((int)$o['id']), fn($l) => $l['provider'] === $x['provider'])); if (!$lines) { $to('cancelled', 'Nothing left to print.'); return; }
    $go = conn($x['provider'], 'confirm') === 'auto' && !$o['is_test'];   // practice orders only ever become drafts
    $asked = false;
    try {
        $r = $x['remote_id'] !== '' ? ['id' => $x['remote_id'], 'status' => $x['remote_status']] : ($x['attempts'] > 1 ? $c->find($o['number']) : null);
        if (!$r) { $asked = true; $r = $c->create($o, $lines, $go && $c->canFind); $asked = false; }
        update('provider_orders', ['remote_id' => $r['id'], 'remote_status' => $r['status']], 'id=?', [$id]);
        if ($go) $c->confirm($r['id']);
        $to('sent', $go ? '' : "Waiting as a draft. Approve it in $name.", ['confirmed' => (int)$go, 'next_at' => now(1800)]); sync_log($x['provider'], 'info', "Order {$o['number']} sent" . ($go ? '' : ' as a draft'));
    } catch (ProviderRefused $e) { $review($e->getMessage()); sync_log($x['provider'], 'error', "Order {$o['number']}: " . $e->getMessage()); }
    catch (Throwable $e) {
        sync_log($x['provider'], 'warn', "Order {$o['number']}: " . $e->getMessage());
        if ($asked && !$c->canFind) $review("$name did not answer clearly. Look for order {$o['number']} there before sending it again. " . $e->getMessage());
        elseif ($x['attempts'] >= 8) $review('Tried 8 times. ' . $e->getMessage());
        else $to('queued', $e->getMessage(), ['next_at' => now(backoff((int)$x['attempts']))]);
    }
}
function pod_follow(array $x): void {
    $s = connector($x['provider'])->status($x['remote_id']); $name = conn_name($x['provider']);
    update('provider_orders', ['remote_status' => $s['status'], 'carrier' => mb_substr($s['carrier'], 0, 80), 'tracking_number' => mb_substr($s['number'], 0, 120), 'tracking_url' => preg_match('~^https?://~', $s['url']) ? mb_substr($s['url'], 0, 500) : '', 'status' => $s['shipped'] ? 'shipped' : ($s['status'] === 'canceled' ? 'review' : 'sent'), 'message' => $s['problem'] ?: ($s['waiting'] ? "Waiting as a draft. Approve it in $name." : ''), 'next_at' => now(3600), 'attempts' => 1, 'updated_at' => now()], 'id=?', [$x['id']]);
    if ($s['problem'] && $s['status'] !== $x['remote_status']) order_attention((int)$x['order_id'], $s['problem']);
    if (!$s['shipped'] || val("SELECT 1 FROM provider_orders WHERE order_id=? AND status NOT IN ('shipped','cancelled')", [$x['order_id']]) || array_filter(pod_lines((int)$x['order_id']), fn($l) => !$l['provider'])) return;
    $f = row("SELECT id FROM fulfilments WHERE order_id=? AND kind='pod' AND status IN ('to_do','packed')", [$x['order_id']]);
    if ($f) { $t = row("SELECT * FROM provider_orders WHERE order_id=? AND status='shipped' ORDER BY tracking_number='' , id LIMIT 1", [$x['order_id']]); fulfilment_update((int)$f['id'], ['status' => 'shipped'] + array_intersect_key($t, array_flip(['carrier', 'tracking_number', 'tracking_url']))); }
}
/** After a full refund: stop what has not been sent, and tell staff about what has. */
function pod_refunded(int $order): void {
    q("UPDATE provider_orders SET status='cancelled', message='Refunded before it was sent', updated_at=? WHERE order_id=? AND status IN ('queued','review') AND remote_id=''", [now(), $order]);
    foreach (col("SELECT provider FROM provider_orders WHERE order_id=? AND status IN ('sending','sent','review')", [$order]) as $p) order_attention($order, 'Refunded, but already with ' . conn_name($p) . '. Cancel it there if it is not too late.');
}
function job_pod(): string {
    $end = time() + 90; $n = 0; $bad = 0;
    foreach (rows("SELECT x.*, o.number FROM provider_orders x JOIN orders o ON o.id=x.order_id WHERE x.status='sending' AND x.updated_at<?", [now(-900)]) as $x) {   // a run stopped half way
        if (connector($x['provider'])->canFind) q("UPDATE provider_orders SET status='queued' WHERE id=?", [$x['id']]); else { q("UPDATE provider_orders SET status='review', message=? WHERE id=?", ["Sending was interrupted. Look for order {$x['number']} in " . conn_name($x['provider']) . ' before sending it again.', $x['id']]); order_attention((int)$x['order_id'], conn_name($x['provider']) . ' needs a look.'); }
    }
    foreach (col("SELECT id FROM provider_orders WHERE status='queued' AND next_at<=? ORDER BY next_at LIMIT 15", [now()]) as $id) { if (time() > $end) break; pod_send((int)$id); $n++; }
    foreach (rows("SELECT * FROM provider_orders WHERE status='sent' AND next_at<=? AND created_at>? ORDER BY next_at LIMIT 25", [now(), now(-86400 * 90)]) as $x) {
        if (time() > $end) break; if (!conn_on($x['provider'])) continue;
        try { pod_follow($x); $n++; } catch (Throwable $e) { $bad++; update('provider_orders', ['attempts' => $x['attempts'] + 1, 'next_at' => now(backoff((int)$x['attempts'] + 3))], 'id=?', [$x['id']]); sync_log($x['provider'], 'warn', $e->getMessage()); }
    }
    return "$n handled" . ($bad ? ", $bad to try again" : '');
}
