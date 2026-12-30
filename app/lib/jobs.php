<?php
/** Scheduled work. Run by cPanel cron (cron.php) or from the dashboard. Each job is locked, bounded and reports its result. */
function job_list(): array {
    return [
        'expire_orders' => ['Close unpaid orders and free their stock', 300, 'job_expire_orders'],
        'check_payments' => ['Ask providers about payments still open, and retry waiting refunds', 600, 'job_check_payments'],
        'email' => ['Send queued email', 60, 'send_mail_batch'],
        'print' => ['Send print on demand orders and follow their delivery', 300, 'job_pod'],
        'channels' => ['Take sales from other shops and send them stock', 60 * (int)setting('channels.every'), 'job_channels'],
        'reminders' => ['Send cart reminders', 900, 'job_cart_reminders'],
        'marketing' => ['Keep Mailchimp up to date', 1800, 'job_marketing'],
        'loyalty' => ['Let unused points lapse', 86400, 'job_loyalty_expire'],
        'youtube' => ['Bring in YouTube videos', 3600 * (int)setting('youtube.sync_hours'), 'youtube_sync'],
        'server' => ['Check that private files are closed to the web', 86400, 'job_server_check'],
        'tidy' => ['Remove old sessions, carts, tokens and logs', 86400, 'job_tidy'],
    ];
}
function run_job(string $name, bool $force = false): string {
    [$_, $every, $fn] = job_list()[$name];
    q('INSERT IGNORE INTO jobs (name) VALUES (?)', [$name]);
    if (!q('UPDATE jobs SET locked_until=? WHERE name=? AND (locked_until IS NULL OR locked_until<?)' . ($force ? '' : ' AND (last_run IS NULL OR last_run<=?)'), $force ? [now(600), $name, now()] : [now(600), $name, now(), now(-$every + 5)])->rowCount()) return 'Not due, or already running';
    try { $msg = (string)$fn(); $ok = 1; } catch (Throwable $x) { $msg = mb_substr($x->getMessage(), 0, 400); $ok = 0; app_log("job $name: $msg"); }
    update('jobs', ['locked_until' => null, 'last_run' => now(), 'last_ok' => $ok, 'last_message' => $msg], 'name=?', [$name]);
    return $msg;
}
function job_check_payments(): string {
    $n = 0; $bad = 0;
    foreach (rows("SELECT p.* FROM payments p JOIN orders o ON o.id=p.order_id WHERE p.status='started' AND p.provider<>'manual' AND p.session_ref<>'' AND p.created_at BETWEEN ? AND ? ORDER BY p.updated_at LIMIT 25", [now(-86400 * 3), now(-300)]) as $p) {
        try { settle_payment($p); $n++; } catch (Throwable $x) { $bad++; app_log("check payment {$p['id']}: " . $x->getMessage(), 'payments'); }
        q('UPDATE payments SET updated_at=? WHERE id=?', [now(), $p['id']]);
    }
    foreach (rows("SELECT id FROM refunds WHERE status='pending' AND hold=0 AND created_at<? ORDER BY id LIMIT 10", [now(-120)]) as $r) refund_send((int)$r['id']);
    return "$n checked" . ($bad ? ", $bad could not be reached" : '');
}
function job_expire_orders(): string {
    $n = 0;
    foreach (rows("SELECT id FROM orders WHERE status='pending' AND reserve_until<? ORDER BY reserve_until LIMIT 50", [now()]) as $o) {
        $p = row("SELECT * FROM payments WHERE order_id=? AND status='started' AND provider<>'manual' ORDER BY id DESC LIMIT 1", [$o['id']]);
        try { if ($p && $p['session_ref'] !== '' && in_array(settle_payment($p), ['done', 'already'], true)) continue; } catch (Throwable $x) { app_log('expire check: ' . $x->getMessage(), 'payments'); }
        if (close_order((int)$o['id'], 'expired')) $n++;
    }
    return "$n closed";
}
function job_tidy(): string {
    q('DELETE FROM rate_limits WHERE window_start<?', [time() - 86400]); q('DELETE FROM auth_tokens WHERE expires_at<?', [now(-86400 * 7)]);
    q('DELETE FROM carts WHERE customer_id IS NULL AND updated_at<?', [now(-86400 * 60)]); q("DELETE FROM emails WHERE status='sent' AND sent_at<?", [now(-86400 * 90)]);
    q('DELETE FROM sync_log WHERE created_at<?', [now(-86400 * 60)]); q("DELETE FROM cart_reminders WHERE status<>'waiting' AND consent_at<?", [now(-86400 * 60)]);
    foreach ([['sessions/sess_*', 86400], ['logs/mail/*.html', 86400 * 14], ['logs/*.log', 86400 * 180], ['testpay/*', 86400 * 14], ['tmp/*', 86400]] as [$g, $age]) foreach (glob(storage_path($g)) ?: [] as $f) if (is_file($f) && filemtime($f) < time() - $age) @unlink($f);
    return 'Done';
}
