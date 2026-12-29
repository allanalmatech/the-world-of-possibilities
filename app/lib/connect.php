<?php
/** Shared parts of the store, marketplace and print on demand connections: status, safe logging, matching and retries. */
class ProviderRefused extends RuntimeException {}   // a definite "no": sending the same thing again will not help

const CONNECTIONS = [
    'printful' => ['Printful', 'pod'], 'printify' => ['Printify', 'pod'],
    'shopify' => ['Shopify', 'channels'], 'woo' => ['WooCommerce', 'channels'], 'etsy' => ['Etsy', 'channels'], 'amazon' => ['Amazon', 'channels'],
];
function conn_name(string $p): string { return CONNECTIONS[$p][0]; }
function conn(string $p, string $k) { return setting(CONNECTIONS[$p][1] . ".{$p}_$k"); }
function conn_secret(string $p, string $k): string { return secret(CONNECTIONS[$p][1] . ".{$p}_$k"); }
function conn_has(string $p, array $settings, array $secrets): bool { foreach ($settings as $k) if ((string)conn($p, $k) === '') return false; foreach ($secrets as $k) if (!secret_hint(CONNECTIONS[$p][1] . ".{$p}_$k")) return false; return true; }
function connector(string $p): Connector { return match ($p) { 'printful' => new Printful, 'printify' => new Printify, 'shopify' => new Shopify, 'woo' => new WooCommerce, 'etsy' => new Etsy, 'amazon' => new AmazonSeller }; }
function conn_on(string $p): bool { return (bool)conn($p, 'enabled') && connector($p)->ready(); }
function conn_on_list(string $kind): array { return array_values(array_filter(array_keys(CONNECTIONS), fn($p) => CONNECTIONS[$p][1] === $kind && conn_on($p))); }

abstract class Connector {
    public string $p;
    /** All details present. */
    abstract public function ready(): bool;
    /** Reads something harmless and says what it found. */
    abstract public function test(): string;
    /** Items on the other side. @return iterable<array{id:string,sku:string,title:string,extra:array,url:string}> */
    abstract public function catalogue(): iterable;
    protected function call(string $method, string $url, array $headers, ?string $body = null, array $okCodes = []): array {
        $r = http_request($method, api_url($url), [...$headers, 'Accept: application/json', 'User-Agent: WOP-Store/1.1 (Language=PHP)'], $body, 25);
        if ($r['code'] < 400 || in_array($r['code'], $okCodes, true)) return ['code' => $r['code'], 'json' => $r['json'] ?? []];
        $m = conn_name($this->p) . ": error {$r['code']} " . clean_message($this->problem($r['json'] ?? []));
        throw $r['code'] >= 500 || in_array($r['code'], [408, 409, 425, 429], true) ? new RuntimeException($m) : new ProviderRefused($m);
    }
    protected function problem(array $j): string { $e = $j['message'] ?? $j['error_description'] ?? $j['error'] ?? $j['errors'] ?? $j['result'] ?? ''; return is_string($e) ? $e : j($e); }
}
/** Removes anything that looks like a key, token or email address before it is shown or stored. */
function clean_message(string $s): string { return mb_substr(trim(preg_replace(['~[\w.+-]+@[\w-]+\.[\w.]+~', '~\b(Bearer|Basic)\s+\S+~i', '~[A-Za-z0-9_\-|]{32,}~', '~\s+~'], ['(email)', '$1 (hidden)', '(hidden)', ' '], $s)), 0, 300); }
function sync_log(string $p, string $level, string $msg): void { insert('sync_log', ['provider' => $p, 'level' => $level, 'message' => mb_substr(clean_message($msg), 0, 500), 'created_at' => now()]); }
function backoff(int $attempts): int { return min(86400, 300 * 2 ** min($attempts, 9)); }

/** Which products each connection can use. */
function conn_variants(string $p): array {
    return rows("SELECT v.id, v.sku, v.options, v.stock, v.reserved, v.track_stock, p.id product_id, p.title, p.option_names, l.id link, l.remote_id, l.remote_sku, l.extra, l.public_url, l.last_qty, l.state, l.message, l.synced_at FROM variants v JOIN products p ON p.id=v.product_id LEFT JOIN provider_links l ON l.variant_id=v.id AND l.provider=?
        WHERE v.active=1 AND p.status<>'archived' AND v.fulfilment=? ORDER BY p.title, v.sort, v.id LIMIT 1000", [$p, CONNECTIONS[$p][1] === 'pod' ? 'pod' : 'physical']);
}
function link_save(string $p, int $variant, array $it): void {
    q("INSERT INTO provider_links (provider,variant_id,remote_id,remote_sku,extra,public_url) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE last_qty=IF(remote_id=VALUES(remote_id),last_qty,NULL), last_price=IF(remote_id=VALUES(remote_id),last_price,NULL), state=IF(remote_id=VALUES(remote_id),state,'new'), message=IF(remote_id=VALUES(remote_id),message,''), remote_id=VALUES(remote_id), remote_sku=VALUES(remote_sku), extra=VALUES(extra), public_url=VALUES(public_url)",
        [$p, $variant, $it['id'], mb_substr($it['sku'], 0, 120), j((object)$it['extra']), preg_match('~^https://~', $it['url']) ? mb_substr($it['url'], 0, 500) : '']);
}
/** Links our products to theirs where the SKU is the same and appears once on their side. */
function conn_match(string $p): string {
    $mine = []; foreach (conn_variants($p) as $v) $mine[strtolower($v['sku'])] = (int)$v['id'];
    $seen = []; $twice = []; $n = 0; $end = time() + 90; $all = true;
    foreach (connector($p)->catalogue() as $it) { $n++; $k = strtolower(trim($it['sku'])); if ($k !== '' && isset($mine[$k])) { if (isset($seen[$k])) $twice[$k] = 1; $seen[$k] = $it; } if (time() > $end) { $all = false; break; } }
    foreach (array_diff_key($seen, $twice) as $k => $it) link_save($p, $mine[$k], $it);
    $m = count($seen) - count($twice) . ' of ' . count($mine) . " products matched by SKU, from $n items there" . ($twice ? '. Used more than once there, so not matched: ' . implode(', ', array_slice(array_map('strtoupper', array_keys($twice)), 0, 10)) : '') . ($all ? '' : '. Stopped early because there are many items; run it again or fill in the rest by hand');
    sync_log($p, $twice ? 'warn' : 'info', $m); return $m;
}
/** One saved, sealed access token per connection, renewed shortly before it runs out. */
function conn_token(string $p, callable $renew): string {
    $k = "token.$p"; $read = fn() => json_decode(secret($k), true); $t = $read(); if ($t && $t['until'] > time() + 120) return $t['token'];
    if (!val('SELECT GET_LOCK(?, 20)', ["wop_tok_$p"])) throw new RuntimeException('Another task is signing in. Try again in a minute.');
    try { $t = $read(); if ($t && $t['until'] > time() + 120) return $t['token']; [$tok, $ttl] = $renew(); secret_save($k, j(['token' => $tok, 'until' => time() + $ttl])); return $tok; } finally { val('SELECT RELEASE_LOCK(?)', ["wop_tok_$p"]); }
}
