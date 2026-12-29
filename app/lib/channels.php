<?php
/**
 * Shops and marketplaces: Shopify, WooCommerce, Etsy, Amazon.
 * This site owns the stock number (and the price, when that is turned on). The other side owns its own titles, pictures, payments and delivery.
 * Their sales lower the stock here once; the new number then goes to the others. Nothing they report as a stock number is ever copied here
 * unless a person chooses it, so two systems can never keep correcting each other.
 * Docs: shopify.dev Admin GraphQL 2026-10, developer.woocommerce.com REST v3, developer.etsy.com Open API v3, developer-docs.amazon.com Listings Items 2021-08-01 and Orders 2026-01-01.
 */
abstract class Channel extends Connector {
    /** Their current stock for a linked item, or null when the item is gone. */
    abstract public function read(array $link): ?int;
    /** Sets stock and, when given, the price. Returns a note for staff, or ''. */
    abstract public function write(array $link, ?int $qty, ?int $price, ?int $current): string;
    /** Orders changed since a time. @return iterable<array{id:string,number:string,placed:int,cancelled:bool,lines:array}> lines: id, sku, qty */
    abstract public function orders(int $since): iterable;
    public bool $prices = true;
}
class Shopify extends Channel {
    public string $p = 'shopify'; const V = '2026-10';
    private function host(): string { return 'https://' . conn('shopify', 'shop') . '.myshopify.com/admin'; }
    public function ready(): bool { return conn_has('shopify', ['shop', 'client_id'], ['secret']); }
    private function gql(string $q, array $v = []): array {
        $t = conn_token('shopify', function () { $r = $this->call('POST', $this->host() . '/oauth/access_token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'client_credentials', 'client_id' => conn('shopify', 'client_id'), 'client_secret' => conn_secret('shopify', 'secret')]))['json']; return [$r['access_token'], (int)$r['expires_in']]; });
        $r = $this->call('POST', $this->host() . '/api/' . self::V . '/graphql.json', ['Content-Type: application/json', "X-Shopify-Access-Token: $t"], j(['query' => $q, 'variables' => (object)$v]))['json'];
        if (!empty($r['errors'])) { $c = $r['errors'][0]['extensions']['code'] ?? ''; $m = 'Shopify: ' . clean_message((string)($r['errors'][0]['message'] ?? 'error')); throw $c === 'THROTTLED' ? new RuntimeException($m) : new ProviderRefused($m); }
        foreach ($r['data'] ?? [] as $x) if (!empty($x['userErrors'])) throw ($x['userErrors'][0]['code'] ?? '') === 'CHANGE_FROM_QUANTITY_STALE' ? new RuntimeException('Shopify: stock changed there at the same moment') : new ProviderRefused('Shopify: ' . clean_message($x['userErrors'][0]['message']));
        return $r['data'];
    }
    private function location(): string {
        static $id; if ($id) return $id; if (conn('shopify', 'location') !== '') return $id = 'gid://shopify/Location/' . conn('shopify', 'location');
        $l = $this->gql('{ locations(first: 2) { nodes { id name } } }')['locations']['nodes']; if (count($l) !== 1) throw new ProviderRefused('This Shopify store has more than one location. Add the location ID in Settings.'); return $id = $l[0]['id'];
    }
    public function test(): string { $s = $this->gql('{ shop { name currencyCode } }')['shop']; $this->location(); return "Connected to {$s['name']}. Its prices are in {$s['currencyCode']}."; }
    public function catalogue(): iterable {
        $after = null; do { $r = $this->gql('query($a: String) { productVariants(first: 100, after: $a) { pageInfo { hasNextPage endCursor } nodes { id sku title inventoryItem { id tracked } product { id title onlineStoreUrl } } } }', ['a' => $after])['productVariants'];
            foreach ($r['nodes'] as $v) yield ['id' => $v['id'], 'sku' => (string)$v['sku'], 'title' => $v['product']['title'], 'extra' => ['item' => $v['inventoryItem']['id'], 'product' => $v['product']['id'], 'tracked' => $v['inventoryItem']['tracked']], 'url' => (string)$v['product']['onlineStoreUrl']]; $after = $r['pageInfo']['endCursor']; } while ($r['pageInfo']['hasNextPage']);
    }
    public function read(array $l): ?int {
        $r = $this->gql('query($i: ID!, $l: ID!) { inventoryItem(id: $i) { tracked inventoryLevel(locationId: $l) { quantities(names: ["available"]) { quantity } } } }', ['i' => $l['extra']['item'] ?? '', 'l' => $this->location()])['inventoryItem']; if (!$r) return null;
        if (!$r['tracked']) throw new ProviderRefused('Turn on "Track quantity" for this product in Shopify.'); if (!$r['inventoryLevel']) throw new ProviderRefused('This product is not stocked at the chosen Shopify location.');
        return (int)$r['inventoryLevel']['quantities'][0]['quantity'];
    }
    public function write(array $l, ?int $qty, ?int $price, ?int $cur): string {
        if ($qty !== null && $qty !== $cur) $this->gql('mutation($input: InventorySetQuantitiesInput!, $idempotencyKey: String!) { inventorySetQuantities(input: $input) @idempotent(key: $idempotencyKey) { userErrors { code field message } } }', ['idempotencyKey' => bin2hex(random_bytes(16)), 'input' => ['name' => 'available', 'reason' => 'correction', 'quantities' => [['inventoryItemId' => $l['extra']['item'], 'locationId' => $this->location(), 'quantity' => $qty, 'changeFromQuantity' => $cur]]]]);
        if ($price !== null) $this->gql('mutation($p: ID!, $v: [ProductVariantsBulkInput!]!) { productVariantsBulkUpdate(productId: $p, variants: $v) { userErrors { field message } } }', ['p' => $l['extra']['product'], 'v' => [['id' => $l['remote_id'], 'price' => from_minor($price)]]]);
        return '';
    }
    public function orders(int $since): iterable {
        $after = null; do { $r = $this->gql('query($a: String, $q: String) { orders(first: 50, after: $a, query: $q, sortKey: UPDATED_AT) { pageInfo { hasNextPage endCursor } nodes { id name createdAt cancelledAt lineItems(first: 100) { nodes { sku quantity variant { id } } } } } }', ['a' => $after, 'q' => "updated_at:>='" . gmdate('Y-m-d\TH:i:s\Z', $since) . "'"])['orders'];
            foreach ($r['nodes'] as $o) yield ['id' => $o['id'], 'number' => $o['name'], 'placed' => strtotime($o['createdAt']), 'cancelled' => (bool)$o['cancelledAt'], 'lines' => array_map(fn($x) => ['id' => (string)($x['variant']['id'] ?? ''), 'sku' => (string)$x['sku'], 'qty' => (int)$x['quantity']], $o['lineItems']['nodes'])]; $after = $r['pageInfo']['endCursor']; } while ($r['pageInfo']['hasNextPage']);
    }
}
class WooCommerce extends Channel {
    public string $p = 'woo';
    public function ready(): bool { return conn_has('woo', ['url'], ['key', 'secret']) && str_starts_with(conn('woo', 'url'), 'https://'); }
    private function api(string $m, string $path, array $d = []): array { return $this->call($m, rtrim(conn('woo', 'url'), '/') . "/wp-json/wc/v3/$path" . ($m === 'GET' && $d ? '?' . http_build_query($d) : ''), ['Authorization: Basic ' . base64_encode(conn_secret('woo', 'key') . ':' . conn_secret('woo', 'secret')), 'Content-Type: application/json'], $m === 'GET' ? null : j($d), $m === 'GET' ? [404] : []); }
    public function test(): string { $r = $this->api('GET', 'products', ['per_page' => 1]); if ($r['code'] === 404 || !array_is_list($r['json'])) throw new ProviderRefused('WooCommerce did not answer at this address. Check that friendly permalinks are on in WordPress.'); return 'Connected.'; }
    public function catalogue(): iterable {
        for ($n = 1; ; $n++) { $r = $this->api('GET', 'products', ['per_page' => 100, 'page' => $n, 'orderby' => 'id', 'order' => 'asc'])['json']; foreach ($r as $x) {
            if ($x['type'] === 'variable') { for ($k = 1; ; $k++) { $vs = $this->api('GET', "products/{$x['id']}/variations", ['per_page' => 100, 'page' => $k])['json']; foreach ($vs as $v) yield ['id' => (string)$v['id'], 'sku' => (string)$v['sku'], 'title' => $x['name'], 'extra' => ['parent' => (int)$x['id']], 'url' => (string)($v['permalink'] ?? $x['permalink'])]; if (count($vs) < 100) break; } }
            elseif ($x['type'] === 'simple') yield ['id' => (string)$x['id'], 'sku' => (string)$x['sku'], 'title' => $x['name'], 'extra' => ['parent' => 0], 'url' => (string)$x['permalink']]; } if (count($r) < 100) return; }
    }
    private function path(array $l): string { return !empty($l['extra']['parent']) ? 'products/' . (int)$l['extra']['parent'] . '/variations/' . (int)$l['remote_id'] : 'products/' . (int)$l['remote_id']; }
    public function read(array $l): ?int { $r = $this->api('GET', $this->path($l)); return $r['code'] === 404 ? null : (int)($r['json']['stock_quantity'] ?? 0); }
    public function write(array $l, ?int $qty, ?int $price, ?int $cur): string { $d = []; if ($qty !== null) $d += ['manage_stock' => true, 'stock_quantity' => $qty]; if ($price !== null) $d['regular_price'] = from_minor($price); if ($d) $this->api('PUT', $this->path($l), $d); return ''; }
    public function orders(int $since): iterable {
        for ($n = 1; $n <= 40; $n++) { $r = $this->api('GET', 'orders', ['modified_after' => gmdate('Y-m-d\TH:i:s', $since), 'dates_are_gmt' => 'true', 'per_page' => 50, 'page' => $n, 'orderby' => 'id', 'order' => 'asc'])['json'];
            foreach ($r as $o) { $sold = in_array($o['status'], ['processing', 'completed', 'on-hold'], true); $off = in_array($o['status'], ['cancelled', 'refunded', 'failed'], true); if ($sold || $off) yield ['id' => (string)$o['id'], 'number' => (string)$o['number'], 'placed' => strtotime($o['date_created_gmt'] . ' UTC'), 'cancelled' => $off, 'lines' => array_map(fn($x) => ['id' => (string)($x['variation_id'] ?: $x['product_id']), 'sku' => (string)$x['sku'], 'qty' => (int)$x['quantity']], $o['line_items'])]; }
            if (count($r) < 50) return; }
    }
}
class Etsy extends Channel {
    public string $p = 'etsy'; const API = 'https://api.etsy.com/v3/'; const SCOPES = 'listings_r listings_w transactions_r shops_r';
    public function ready(): bool { return conn_has('etsy', ['key'], ['secret', 'refresh']) && (int)(settings_db()['system.etsy_shop'] ?? 0) > 0; }
    public function redirectUri(): string { return abs_url(admin_url('etsy')); }
    /** Swaps a sign-in code or refresh token for tokens. Etsy replaces the refresh token each time. @return array{0:string,1:int} */
    public function signIn(array $d): array { $r = $this->call('POST', self::API . 'public/oauth/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query($d + ['client_id' => conn('etsy', 'key')]))['json']; secret_save('channels.etsy_refresh', $r['refresh_token']); return [$r['access_token'], (int)$r['expires_in']]; }
    private function api(string $m, string $path, ?array $d = null, array $ok = []): array {
        $t = conn_token('etsy', fn() => $this->signIn(['grant_type' => 'refresh_token', 'refresh_token' => conn_secret('etsy', 'refresh')]));
        return $this->call($m, self::API . "application/$path", ["Authorization: Bearer $t", 'x-api-key: ' . conn('etsy', 'key') . ':' . conn_secret('etsy', 'secret'), 'Content-Type: application/json'], $d === null ? null : j($d), $ok);
    }
    public function findShop(int $user): array { return $this->api('GET', "users/$user/shops")['json']; }
    private function shop(): string { return 'shops/' . (int)settings_db()['system.etsy_shop']; }
    public function test(): string { $s = $this->api('GET', $this->shop())['json']; return "Connected to {$s['shop_name']}. Its prices are in {$s['currency_code']}."; }
    public function catalogue(): iterable {
        for ($off = 0; ; $off += 50) { $r = $this->api('GET', $this->shop() . "/listings?state=active&limit=50&offset=$off&includes=Inventory")['json']['results'] ?? [];
            foreach ($r as $x) { $seen = []; foreach ($x['inventory']['products'] ?? [] as $v) { $s = (string)($v['sku'] ?? ''); if ($s === '' || isset($seen[$s])) continue; $seen[$s] = 1; yield ['id' => $x['listing_id'] . ':' . $s, 'sku' => $s, 'title' => $x['title'], 'extra' => [], 'url' => (string)$x['url']]; } } if (count($r) < 50) return; }
    }
    private function listing(array $l): ?array { $r = $this->api('GET', 'listings/' . (int)$l['remote_id'] . '?includes=Inventory', null, [404]); return $r['code'] === 404 ? null : $r['json']; }
    private static function sku(array $l): string { return explode(':', $l['remote_id'], 2)[1] ?? ''; }
    public function read(array $l): ?int { $x = $this->listing($l); if (!$x) return null; foreach ($x['inventory']['products'] ?? [] as $v) if (($v['sku'] ?? '') === self::sku($l)) return $x['state'] === 'active' ? (int)($v['offerings'][0]['quantity'] ?? 0) : 0; return null; }
    public function write(array $l, ?int $qty, ?int $price, ?int $cur): string {
        $x = $this->listing($l); $inv = $x['inventory']; $total = 0;
        if (count($inv['products']) > 1 && empty($inv['quantity_on_property']) && $qty !== null) throw new ProviderRefused('Its variations share one quantity in Etsy. Turn on "Quantities vary" for this listing.');
        if (count($inv['products']) > 1 && empty($inv['price_on_property'])) $price = null;   // one shared price: leave it to Etsy
        foreach ($inv['products'] as &$v) {
            foreach ($v['offerings'] as &$f) { $f = array_filter(['quantity' => (int)$f['quantity'], 'is_enabled' => (bool)$f['is_enabled'], 'price' => $f['price']['amount'] / $f['price']['divisor'], 'readiness_state_id' => $f['readiness_state_id'] ?? null], fn($y) => $y !== null);
                if (($v['sku'] ?? '') === self::sku($l)) { if ($qty !== null) $f['quantity'] = $qty; if ($price !== null) $f['price'] = $price / 100; } $total += $f['is_enabled'] ? $f['quantity'] : 0; } unset($f);
            $v = ['sku' => $v['sku'] ?? '', 'property_values' => array_map(fn($y) => array_diff_key($y, ['scale_name' => 1]), $v['property_values'] ?? []), 'offerings' => $v['offerings']];
        } unset($v);
        if ($total === 0) { if ($x['state'] === 'active') $this->api('PATCH', $this->shop() . '/listings/' . (int)$l['remote_id'], ['state' => 'inactive']); return 'Sold out, so the listing was hidden in Etsy.'; }   // Etsy does not accept a live listing with nothing to sell
        $this->api('PUT', 'listings/' . (int)$l['remote_id'] . '/inventory', ['products' => $inv['products']] + array_intersect_key($inv, array_flip(['price_on_property', 'quantity_on_property', 'sku_on_property', 'readiness_state_on_property'])));
        return $x['state'] === 'active' ? '' : 'Back in stock. Turn the listing on again in Etsy.';
    }
    public function orders(int $since): iterable {
        for ($off = 0; $off < 2000; $off += 50) { $r = $this->api('GET', $this->shop() . "/receipts?min_last_modified=$since&limit=50&offset=$off&sort_on=updated&sort_order=asc")['json']['results'] ?? [];
            foreach ($r as $o) yield ['id' => (string)$o['receipt_id'], 'number' => (string)$o['receipt_id'], 'placed' => (int)($o['created_timestamp'] ?? $o['create_timestamp']), 'cancelled' => in_array(strtolower((string)$o['status']), ['canceled', 'fully refunded'], true), 'lines' => array_map(fn($x) => ['id' => $x['listing_id'] . ':' . $x['sku'], 'sku' => (string)$x['sku'], 'qty' => (int)$x['quantity']], $o['transactions'])];
            if (count($r) < 50) return; }
    }
}
class AmazonSeller extends Channel {
    public string $p = 'amazon'; public bool $prices = false;
    const PLACES = ['A2VIGQ35RCS4UG' => ['United Arab Emirates', 'eu', 'amazon.ae'], 'A17E79C6D8DWNP' => ['Saudi Arabia', 'eu', 'amazon.sa'], 'ARBP9OOSHTCHU' => ['Egypt', 'eu', 'amazon.eg'], 'A1F83G8C2ARO7P' => ['United Kingdom', 'eu', 'amazon.co.uk'], 'ATVPDKIKX0DER' => ['United States', 'na', 'amazon.com']];
    public function ready(): bool { return conn_has('amazon', ['client_id', 'seller'], ['secret', 'refresh']); }
    private function api(string $m, string $path, array $q = [], ?array $d = null, array $ok = []): array {
        $t = conn_token('amazon', function () { $r = $this->call('POST', 'https://api.amazon.com/auth/o2/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'refresh_token', 'refresh_token' => conn_secret('amazon', 'refresh'), 'client_id' => conn('amazon', 'client_id'), 'client_secret' => conn_secret('amazon', 'secret')]))['json']; return [$r['access_token'], (int)$r['expires_in']]; });
        return $this->call($m, 'https://sellingpartnerapi-' . self::PLACES[conn('amazon', 'place')][1] . ".amazon.com/$path" . ($q ? '?' . http_build_query($q) : ''), ["x-amz-access-token: $t", 'Content-Type: application/json'], $d === null ? null : j($d), $ok);
    }
    private function items(): string { return 'listings/2021-08-01/items/' . rawurlencode(conn('amazon', 'seller')); }
    private function q(array $more = []): array { return ['marketplaceIds' => conn('amazon', 'place')] + $more; }
    public function test(): string { $r = $this->api('GET', $this->items(), $this->q(['pageSize' => 1]))['json']; return 'Connected. ' . (int)($r['numberOfResults'] ?? 0) . ' listings in ' . self::PLACES[conn('amazon', 'place')][0] . '.'; }
    public function catalogue(): iterable {
        $next = null; do { $r = $this->api('GET', $this->items(), $this->q(['pageSize' => 20, 'includedData' => 'summaries,fulfillmentAvailability'] + ($next ? ['pageToken' => $next] : [])))['json'];
            foreach ($r['items'] ?? [] as $x) { $s = $x['summaries'][0] ?? []; yield ['id' => (string)$x['sku'], 'sku' => (string)$x['sku'], 'title' => (string)($s['itemName'] ?? ''), 'extra' => ['type' => $s['productType'] ?? 'PRODUCT'], 'url' => isset($s['asin']) ? 'https://www.' . self::PLACES[conn('amazon', 'place')][2] . '/dp/' . rawurlencode($s['asin']) : '']; } $next = $r['pagination']['nextToken'] ?? null; if ($next) usleep(250000); } while ($next);
    }
    public function read(array $l): ?int {
        $r = $this->api('GET', $this->items() . '/' . rawurlencode($l['remote_id']), $this->q(['includedData' => 'fulfillmentAvailability']), null, [404]); if ($r['code'] === 404) return null; $a = $r['json']['fulfillmentAvailability'] ?? [];
        foreach ($a as $f) if ($f['fulfillmentChannelCode'] === 'DEFAULT') return (int)($f['quantity'] ?? 0); if ($a) throw new ProviderRefused('Amazon ships this one from its own warehouse, so its stock is counted there.'); return 0;
    }
    public function write(array $l, ?int $qty, ?int $price, ?int $cur): string {
        if ($qty === null) return ''; $r = $this->api('PATCH', $this->items() . '/' . rawurlencode($l['remote_id']), $this->q(), ['productType' => $l['extra']['type'] ?? 'PRODUCT', 'patches' => [['op' => 'replace', 'path' => '/attributes/fulfillment_availability', 'value' => [['fulfillment_channel_code' => 'DEFAULT', 'quantity' => $qty]]]]])['json'];
        if (($r['status'] ?? '') !== 'ACCEPTED') throw new ProviderRefused('Amazon: ' . clean_message((string)($r['issues'][0]['message'] ?? 'it did not accept the change'))); return 'Sent. Amazon can take a few minutes to show it.';
    }
    public function orders(int $since): iterable {
        $next = null; for ($n = 0; $n < 20; $n++) { $r = $this->api('GET', 'orders/2026-01-01/orders', $this->q(['lastUpdatedAfter' => gmdate('Y-m-d\TH:i:s\Z', $since), 'fulfilledBy' => 'MERCHANT', 'maxResultsPerPage' => 100] + ($next ? ['paginationToken' => $next] : [])))['json'];
            foreach ($r['orders'] ?? [] as $o) { $s = $o['fulfillment']['fulfillmentStatus'] ?? ''; if ($s === 'PENDING_AVAILABILITY') continue; yield ['id' => $o['orderId'], 'number' => $o['orderId'], 'placed' => strtotime($o['createdTime']), 'cancelled' => in_array($s, ['CANCELLED', 'UNFULFILLABLE'], true), 'lines' => array_map(fn($x) => ['id' => (string)($x['product']['sellerSku'] ?? ''), 'sku' => (string)($x['product']['sellerSku'] ?? ''), 'qty' => (int)$x['quantityOrdered']], $o['orderItems'])]; }
            $next = $r['pagination']['nextToken'] ?? null; if (!$next) return; }
    }
}

/** Counts a sale made elsewhere, once. A later cancellation gives the stock back, once. */
function channel_order(string $p, array $o): string {
    return tx(function () use ($p, $o) {
        $x = row('SELECT * FROM channel_orders WHERE provider=? AND remote_id=? FOR UPDATE', [$p, $o['id']]); $name = conn_name($p);
        if ($x && ($x['status'] === 'cancelled' || !$o['cancelled'])) return ''; if (!$x && $o['cancelled']) return '';
        if ($x) {
            foreach (rows('SELECT * FROM channel_order_lines WHERE channel_order_id=? AND stock_taken=1 AND variant_id IS NOT NULL ORDER BY variant_id', [$x['id']]) as $l) { q('UPDATE variants SET stock=stock+? WHERE id=?', [$l['qty'], $l['variant_id']]); stock_move((int)$l['variant_id'], (int)$l['qty'], "$name cancelled"); }
            q("UPDATE channel_orders SET status='cancelled', message='Cancelled there, so the stock was put back', updated_at=? WHERE id=?", [now(), $x['id']]); return 'cancelled';
        }
        $id = insert('channel_orders', ['provider' => $p, 'remote_id' => $o['id'], 'number' => mb_substr($o['number'], 0, 60), 'placed_at' => gmdate('Y-m-d H:i:s', $o['placed']), 'created_at' => now(), 'updated_at' => now()]); $odd = [];
        foreach (array_values($o['lines']) as $i => $l) {
            $k = $l['id'] !== '' ? row('SELECT l.variant_id, v.track_stock, v.fulfilment FROM provider_links l JOIN variants v ON v.id=l.variant_id WHERE l.provider=? AND l.remote_id=? LIMIT 1', [$p, $l['id']]) : null; $take = $k && $k['track_stock'] && $k['fulfilment'] === 'physical' && $l['qty'] > 0;
            insert('channel_order_lines', ['channel_order_id' => $id, 'line_no' => $i + 1, 'variant_id' => $k['variant_id'] ?? null, 'sku' => mb_substr($l['sku'], 0, 120), 'qty' => max(0, $l['qty']), 'stock_taken' => (int)$take]);
            if (!$k) { $odd[] = 'not linked here: ' . ($l['sku'] ?: 'an item without a SKU'); continue; } if (!$take) continue;
            q('UPDATE variants SET stock=stock-? WHERE id=?', [$l['qty'], $k['variant_id']]); stock_move((int)$k['variant_id'], -$l['qty'], "$name sale");
            q('UPDATE provider_links SET last_qty=GREATEST(0,last_qty-?) WHERE provider=? AND variant_id=? AND last_qty IS NOT NULL', [$l['qty'], $p, $k['variant_id']]);   // their own count already went down
            if ((int)val('SELECT stock-reserved FROM variants WHERE id=?', [$k['variant_id']]) < 0) $odd[] = 'oversold: ' . $l['sku'];
        }
        if ($odd) { update('channel_orders', ['message' => mb_substr(ucfirst(implode('; ', $odd)), 0, 500)], 'id=?', [$id]); sync_log($p, 'warn', "Order {$o['number']}: " . implode('; ', $odd)); }
        return 'sold';
    });
}
function channel_wants(string $p, array $l): array {
    $q = $l['track_stock'] ? max(0, (int)$l['stock'] - (int)$l['reserved'] - (int)conn($p, 'buffer')) : null;
    $price = connector($p) instanceof Channel && connector($p)->prices && conn($p, 'push_prices') ? val('SELECT amount FROM variant_prices WHERE variant_id=? AND currency=?', [$l['variant_id'], conn($p, 'currency')]) : null;
    return [$q, $price === null ? null : (int)$price];
}
/** One linked item. $force: a person chose this site's number. */
function channel_push(string $p, array $l, bool $force = false): string {
    $c = connector($p); $l['extra'] = unj($l['extra']); [$q, $price] = channel_wants($p, $l); $name = conn_name($p);
    $save = fn(string $st, string $m, array $more = []) => update('provider_links', ['state' => $st, 'message' => mb_substr(clean_message($m), 0, 300)] + $more, 'id=?', [$l['id']]);
    try {
        $cur = $c->read($l); if ($cur === null) throw new ProviderRefused("No longer found in $name. Match it again.");
        if ($q !== null && $l['last_qty'] === null && $cur !== $q && !$force) { $save('conflict', "$name says $cur, this site says $q. Choose which is right.", ['synced_at' => now(), 'next_at' => null]); return 'conflict'; }   // never overwrite a number nobody has checked
        $drift = $q !== null && $l['last_qty'] !== null && $cur !== (int)$l['last_qty'] && $cur !== $q && !($p === 'etsy' && $cur === 0);
        $newPrice = $price !== null && $price !== ($l['last_price'] === null ? null : (int)$l['last_price']) ? $price : null; $note = '';
        if (($q !== null && $cur !== $q) || $newPrice !== null) $note = $c->write($l, $q !== null && $cur !== $q ? $q : null, $newPrice, $cur);
        if ($drift) { $was = "Someone changed it in $name to $cur. It was set to $q."; sync_log($p, 'warn', "{$l['sku']}: $was"); $note = trim("$note $was"); }
        $save('ok', $note, ['last_qty' => $q, 'last_price' => $price ?? $l['last_price'], 'attempts' => 0, 'next_at' => null, 'synced_at' => now()]); return 'ok';
    } catch (Throwable $e) {
        $n = $l['attempts'] + 1; $stop = $e instanceof ProviderRefused || $n >= 8; $save($stop ? 'failed' : $l['state'], $e->getMessage(), ['attempts' => $n, 'next_at' => $stop ? now(86400) : now(backoff($n))]);
        sync_log($p, $stop ? 'error' : 'warn', "{$l['sku']}: " . $e->getMessage()); return 'failed';
    }
}
const LINK_SQL = 'SELECT l.*, v.sku, v.stock, v.reserved, v.track_stock FROM provider_links l JOIN variants v ON v.id=l.variant_id';
/** Counts new sales and cancellations from one shop. */
function channel_pull(string $p): int {
    $k = "system.sync_$p"; $s = settings_db()[$k] ?? null; $start = time(); $n = 0;
    if (!$s) { $s = ['began' => $start, 'since' => $start]; setting_save($k, $s); sync_log($p, 'info', 'First run. Only orders placed from now on change the stock here.'); }
    foreach (connector($p)->orders($s['since'] - 600) as $o) if ($o['placed'] >= $s['began'] && channel_order($p, $o)) $n++;
    setting_save($k, ['began' => $s['began'], 'since' => $start]); return $n;
}
/** Sends stock, and prices when turned on, for items that changed. Everything is looked at once a day. */
function channel_send(string $p, int $end): array {
    $n = ['ok' => 0, 'conflict' => 0, 'failed' => 0];
    foreach (rows(LINK_SQL . " WHERE l.provider=? AND l.remote_id<>'' AND v.active=1 AND l.state<>'conflict' AND (l.next_at IS NULL OR l.next_at<=?) ORDER BY l.synced_at IS NOT NULL, l.synced_at LIMIT 2000", [$p, now()]) as $l) {
        if (time() > $end || array_sum($n) >= 60) break; [$q, $price] = channel_wants($p, $l);
        if ($l['state'] === 'ok' && ($q === null || (int)$l['last_qty'] === $q) && ($price === null || (int)$l['last_price'] === $price) && $l['synced_at'] > now(-86400)) continue;
        $n[channel_push($p, $l)]++;
    }
    return $n;
}
/** Every shop's sales are counted before any stock number goes out. A shop whose orders could not be read is sent nothing. */
function channels_run(array $list): string {
    if (!val("SELECT GET_LOCK('wop_channels', 0)")) return 'Already running'; $sales = []; $out = [];
    try {
        foreach ($list as $p) try { $sales[$p] = channel_pull($p); } catch (Throwable $x) { sync_log($p, 'error', $x->getMessage()); $out[] = conn_name($p) . ': ' . clean_message($x->getMessage()); }
        foreach ($sales as $p => $k) try {
            $n = channel_send($p, time() + max(20, intdiv(200, count($list)))); $m = "$k orders, {$n['ok']} items updated" . ($n['conflict'] ? ", {$n['conflict']} to choose" : '') . ($n['failed'] ? ", {$n['failed']} failed" : '');
            if ($k || array_sum($n)) sync_log($p, $n['failed'] ? 'warn' : 'info', $m); $out[] = conn_name($p) . ": $m";
        } catch (Throwable $x) { sync_log($p, 'error', $x->getMessage()); $out[] = conn_name($p) . ': ' . clean_message($x->getMessage()); }
    } finally { val("SELECT RELEASE_LOCK('wop_channels')"); }
    return implode('. ', $out);
}
/** A person decided which number is right. */
function channel_choose(string $p, int $link, bool $theirs): void {
    $l = row(LINK_SQL . " WHERE l.id=? AND l.provider=? AND l.state='conflict'", [$link, $p]); if (!$l) throw new UserError('This item is no longer waiting for a choice.');
    if (!$theirs) { channel_push($p, $l, true); return; }
    $cur = connector($p)->read(['extra' => unj($l['extra'])] + $l); if ($cur === null) throw new UserError('It is no longer there.');
    tx(function () use ($p, $l, $cur) { $v = row('SELECT stock, reserved FROM variants WHERE id=? FOR UPDATE', [$l['variant_id']]); $new = $cur + (int)$v['reserved'] + (int)conn($p, 'buffer'); update('variants', ['stock' => $new], 'id=?', [$l['variant_id']]); if ($new !== (int)$v['stock']) stock_move((int)$l['variant_id'], $new - (int)$v['stock'], 'set from ' . conn_name($p)); update('provider_links', ['last_qty' => $cur, 'state' => 'ok', 'message' => '', 'synced_at' => now()], 'id=?', [$l['id']]); });
    audit('stock_from_channel', 'variant', $l['variant_id'], conn_name($p) . " $cur");
}
function job_channels(): string { $l = conn_on_list('channels'); return $l ? channels_run($l) : 'Nothing connected'; }
/** Links to approved listings elsewhere, shown on the product page when the owner turns them on. */
function market_links(int $product): array {
    $on = array_values(array_filter(['etsy', 'amazon'], fn($p) => conn($p, 'show_links'))); if (!$on) return [];
    return rows('SELECT l.provider, MIN(l.public_url) url FROM provider_links l JOIN variants v ON v.id=l.variant_id WHERE v.product_id=? AND v.active=1 AND l.public_url<>\'\' AND l.provider IN (' . marks($on) . ') GROUP BY l.provider', [$product, ...$on]);
}
