<?php
/**
 * Loyalty points. Off by default. The ledger is only ever added to; a balance is the sum of its lines.
 * Practice orders keep their own balance, so test points can never be spent on a real order.
 */
function loyalty_on(): bool { return (bool)setting('loyalty.enabled'); }
function loyalty_test(): int { return (int)(setting('payments.mode') === 'test'); }
function loyalty_add(int $customer, string $kind, int $points, string $key, array $more = []): void {
    if ($points === 0) return;
    $d = $more + ['order_id' => null, 'is_test' => loyalty_test(), 'available_at' => now(), 'note' => '', 'admin_id' => null];
    q('INSERT IGNORE INTO loyalty_ledger (customer_id,order_id,kind,points,is_test,available_at,note,dedupe_key,admin_id,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [$customer, $d['order_id'], $kind, $points, $d['is_test'], $d['available_at'], $d['note'], $key, $d['admin_id'], now()]);
}
/** @return array{0:int,1:int} points ready to spend, and points still in their waiting period */
function loyalty_balance(int $customer, ?int $test = null): array {
    $r = row('SELECT COALESCE(SUM(IF(available_at<=?,points,0)),0) ready, COALESCE(SUM(IF(available_at>?,points,0)),0) waiting FROM loyalty_ledger WHERE customer_id=? AND is_test=?', [now(), now(), $customer, $test ?? loyalty_test()]);
    return [(int)$r['ready'], (int)$r['waiting']];
}
/** What 100 points are worth, in minor units. */
function loyalty_worth(string $cur): int { return (int)setting('loyalty.worth_' . strtolower($cur)); }
/** Points and money that can come off goods worth $net. @return array{0:int,1:int} */
function loyalty_offer(int $balance, int $net, string $cur): array {
    $w = loyalty_worth($cur); if (!loyalty_on() || $w < 1 || $balance < max(1, (int)setting('loyalty.min_points')) || $net < 1) return [0, 0];
    $amount = min(intdiv($balance * $w, 100), intdiv($net * (int)setting('loyalty.max_percent'), 100));
    return $amount > 0 ? [(int)ceil($amount * 100 / $w), $amount] : [0, 0];
}
/** Points earned on goods actually paid for, without delivery. */
function loyalty_earned(array $o): int {
    $goods = (int)$o['total'] - (int)$o['shipping'] - ($o['prices_include_tax'] ? 0 : (int)$o['shipping_tax']);
    return intdiv(max(0, $goods) * (int)setting('loyalty.earn_' . strtolower($o['currency'])), 100);
}
/* Hooks called from the order code, inside its transactions. */
function loyalty_spend(array $o): void { if ($o['customer_id'] && $o['points_used']) loyalty_add((int)$o['customer_id'], 'spend', -(int)$o['points_used'], "spend-{$o['id']}", ['order_id' => $o['id'], 'is_test' => $o['is_test'], 'note' => $o['number']]); }
function loyalty_closed(array $o): void { if ($o['customer_id'] && $o['points_used']) loyalty_add((int)$o['customer_id'], 'return', (int)$o['points_used'], "back-{$o['id']}", ['order_id' => $o['id'], 'is_test' => $o['is_test'], 'note' => $o['number']]); }
function loyalty_paid(array $o, bool $reopened): void {
    if (!$o['customer_id']) return; $m = ['order_id' => $o['id'], 'is_test' => $o['is_test'], 'note' => $o['number']];
    if ($reopened && $o['points_used']) loyalty_add((int)$o['customer_id'], 'spend', -(int)$o['points_used'], "respend-{$o['id']}", $m);   // the points went back when the order closed
    if (loyalty_on()) loyalty_add((int)$o['customer_id'], 'earn', loyalty_earned($o), "earn-{$o['id']}", ['available_at' => now(86400 * (int)setting('loyalty.wait_days'))] + $m);
}
/** Takes back a fair share of earned points; a full refund also gives back the points that were spent. $o is the order after the refund. */
function loyalty_refunded(array $o, int $refund): void {
    if (!$o['customer_id']) return; $m = ['order_id' => $o['id'], 'is_test' => $o['is_test'], 'note' => $o['number']];
    $e = row("SELECT points, available_at FROM loyalty_ledger WHERE dedupe_key=?", ["earn-{$o['id']}"]);
    if ($e && $o['total'] > 0) {
        $gone = -(int)val("SELECT COALESCE(SUM(points),0) FROM loyalty_ledger WHERE order_id=? AND kind='reverse'", [$o['id']]);
        $want = min((int)$e['points'], (int)round($e['points'] * $o['refunded'] / $o['total']));
        loyalty_add((int)$o['customer_id'], 'reverse', -($want - $gone), "reverse-$refund", ['available_at' => $e['available_at']] + $m);
    }
    if ($o['refunded'] >= $o['total'] && $o['points_used']) loyalty_add((int)$o['customer_id'], 'return', (int)$o['points_used'], "refund-back-{$o['id']}", $m);
}
/** Points lapse after a long time without any activity, when the owner has set a limit. */
function job_loyalty_expire(): string {
    $m = (int)setting('loyalty.expire_months'); if (!loyalty_on() || $m < 1) return 'Points do not expire'; $n = 0;
    foreach (rows('SELECT customer_id, is_test, SUM(points) p, MAX(id) last_id FROM loyalty_ledger GROUP BY customer_id, is_test HAVING p>0 AND MAX(created_at)<? AND MAX(available_at)<? LIMIT 200', [gmdate('Y-m-d H:i:s', strtotime("-$m months")), now()]) as $r) { loyalty_add((int)$r['customer_id'], 'expire', -(int)$r['p'], "expire-{$r['customer_id']}-{$r['last_id']}", ['is_test' => $r['is_test']]); $n++; }
    return "$n balances lapsed";
}
