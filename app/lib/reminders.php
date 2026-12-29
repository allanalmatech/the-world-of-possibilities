<?php
/** Abandoned-cart emails. Only for people who ticked the reminder box, at most one series a week, with a stop link in every message. */
/** A sealed value for links, so an address never appears in a URL. */
function seal(string $s): string { $n = random_bytes(24); return rtrim(strtr(base64_encode($n . sodium_crypto_secretbox($s, $n, app_key())), '+/', '-_'), '='); }
function unseal(string $t): ?string { $r = base64_decode(strtr($t, '-_', '+/'), true); if ($r === false || strlen($r) < 41) return null; $p = sodium_crypto_secretbox_open(substr($r, 24), substr($r, 0, 24), app_key()); return $p === false ? null : $p; }
function reminders_on(): bool { return (bool)setting('reminders.enabled'); }
/** Records or withdraws the shopper's choice at checkout. */
function reminder_choice(array $cart, bool $yes, string $email, string $name, bool $signedIn): void {
    if (!reminders_on()) return;
    if (!$yes) { q('DELETE FROM cart_reminders WHERE cart_id=?', [$cart['id']]); return; }
    $email = strtolower($email); if (!valid_email($email)) return;
    if ($signedIn) q('DELETE FROM reminder_optouts WHERE email=?', [$email]); elseif (val('SELECT 1 FROM reminder_optouts WHERE email=?', [$email])) return;   // a guest box cannot undo someone's stop request
    $old = row('SELECT * FROM cart_reminders WHERE cart_id=?', [$cart['id']]); if ($old && $old['email'] === $email && $old['status'] === 'waiting') return;
    if (!rate_ok('remind' . client_ip(), 10, 86400)) return;
    q("INSERT INTO cart_reminders (cart_id,email,name,consent_text,consent_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE email=VALUES(email), name=VALUES(name), consent_text=VALUES(consent_text), consent_at=VALUES(consent_at), status='waiting', step=0, note=''", [$cart['id'], $email, mb_substr($name, 0, 120), t('reminder.consent'), now()]);
}
function job_cart_reminders(): string {
    if (!reminders_on()) return 'Turned off'; $n = 0; $done = fn(array $r, string $s, string $why) => update('cart_reminders', ['status' => $s, 'note' => $why], 'id=?', [$r['id']]);
    $first = 3600 * (int)setting('reminders.first_hours'); $second = 3600 * (int)setting('reminders.second_hours');
    foreach (rows("SELECT r.*, c.updated_at cart_at, c.currency FROM cart_reminders r JOIN carts c ON c.id=r.cart_id WHERE r.status='waiting' AND GREATEST(c.updated_at, r.consent_at, COALESCE(r.last_sent_at, r.consent_at))<=? ORDER BY r.id LIMIT 200", [now(-3600)]) as $r) {
        if (val("SELECT 1 FROM orders WHERE cart_id=? AND payment_status<>'unpaid' AND payment_status<>'failed' AND paid_at>=?", [$r['cart_id'], $r['consent_at']])) { $done($r, 'recovered', 'They bought'); continue; }
        if (val('SELECT 1 FROM reminder_optouts WHERE email=?', [$r['email']])) { $done($r, 'stopped', 'Asked to stop'); continue; }
        if ($r['consent_at'] < now(-86400 * 30)) { $done($r, 'finished', 'Too old'); continue; }
        if (val("SELECT 1 FROM orders WHERE cart_id=? AND status='pending' AND reserve_until>?", [$r['cart_id'], now()])) continue;   // still paying
        $since = strtotime(max($r['cart_at'], $r['consent_at'], $r['last_sent_at'] && $r['step'] ? $r['last_sent_at'] : '') . ' UTC');
        if ($r['step'] > 0 && !$second) { $done($r, 'finished', 'All sent'); continue; }
        if (time() - $since < ($r['step'] ? $second : $first)) continue;
        if (!$r['step'] && val('SELECT 1 FROM cart_reminders WHERE email=? AND last_sent_at>?', [$r['email'], now(-86400 * 7)])) { $done($r, 'stopped', 'Reminded this week already'); continue; }
        $lines = array_filter(cart_lines(['id' => $r['cart_id']], $r['currency']), fn($l) => !$l['problem']); if (!$lines) { $done($r, 'stopped', 'Nothing left to buy'); continue; }
        $h = '<ul>'; foreach (array_slice($lines, 0, 10) as $l) $h .= '<li><a href="' . e(abs_url(url('product', ['slug' => $l['slug']]))) . '">' . e($l['title']) . '</a>' . ($l['options_text'] ? ', ' . e($l['options_text']) : '') . ' × ' . $l['qty'] . '</li>'; $h .= '</ul>';
        $stop = abs_url(url('remind', ['off' => seal($r['email'])])); $step = $r['step'] + 1;
        tx(function () use ($r, $h, $stop, $step, $second) {
            if (!q("UPDATE cart_reminders SET step=?, last_sent_at=?, status=? WHERE id=? AND step=? AND status='waiting'", [$step, now(), $step >= 2 || !$second ? 'finished' : 'waiting', $r['id'], $r['step']])->rowCount()) return;
            queue_email('cart_reminder', $r['email'], ['name' => explode(' ', $r['name'])[0] ?: 'there', 'link' => abs_url(url('remind', ['r' => $r['id'], 'k' => sign_ref('cart' . $r['id'], time() + 86400 * 14)])), 'stop' => $stop], "cart-{$r['id']}-" . strtotime($r['consent_at']) . "-$step", $h, $stop);
        });
        $n++;
    }
    return "$n queued";
}
