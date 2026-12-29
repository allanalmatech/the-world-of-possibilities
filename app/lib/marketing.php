<?php
/**
 * Mailchimp. This site is where people agree; Mailchimp sends the campaigns. Only confirmed subscribers are sent there,
 * and an unsubscribe on either side is copied to the other. Docs: mailchimp.com/developer/marketing/api/list-members (December 2026).
 */
function mailchimp_ready(): bool { return setting('marketing.enabled') && setting('marketing.list') !== '' && secret_hint('marketing.key'); }
function mailchimp(string $method, string $path, ?array $d = null, array $okCodes = []): array {
    $k = secret('marketing.key'); if (!preg_match('~-([a-z]{2}\d{1,3})$~', $k, $m)) throw new UserError('A Mailchimp API key ends with a data centre, such as -us21.');
    $r = http_request($method, api_url("https://{$m[1]}.api.mailchimp.com/3.0/$path"), ['Authorization: Basic ' . base64_encode("key:$k"), 'Content-Type: application/json'], $d === null ? null : j($d), 20);
    if ($r['code'] >= 400 && !in_array($r['code'], $okCodes, true)) throw new RuntimeException('Mailchimp: ' . mb_substr((string)($r['json']['detail'] ?? $r['json']['title'] ?? "error {$r['code']}"), 0, 200));
    return ['code' => $r['code']] + ($r['json'] ?? []);
}
function mailchimp_list(): string { return 'lists/' . rawurlencode(setting('marketing.list')); }
function mailchimp_forget(?string $email, string $mode): void {   // only a fingerprint of the address is kept until Mailchimp confirms
    if (!setting('marketing.enabled') || !$email || !val("SELECT 1 FROM subscribers WHERE email=? AND synced_as<>''", [$email])) return;
    q("INSERT INTO marketing_removals (email_md5,mode,next_at,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE mode=IF(mode='delete','delete',VALUES(mode)), next_at=VALUES(next_at)", [md5(strtolower($email)), $mode, now(), now()]);
}
function mailchimp_push(array $s): void {
    $at = mailchimp_list() . '/members/' . md5(strtolower($s['email'])); $r = mailchimp('GET', "$at?fields=status,last_changed", null, [404]); $there = $r['code'] === 404 ? '' : (string)$r['status'];
    if ($s['status'] === 'unsubscribed') { if (in_array($there, ['subscribed', 'pending'], true)) mailchimp('PATCH', $at, ['status' => 'unsubscribed']); }
    elseif (in_array($there, ['unsubscribed', 'cleaned'], true)) {
        if ($there === 'cleaned' || strtotime($r['last_changed']) > strtotime(($s['confirmed_at'] ?? $s['consent_at']) . ' UTC')) { q("UPDATE subscribers SET status='unsubscribed', unsubscribed_at=?, synced_as='unsubscribed', synced_at=?, sync_error='' WHERE id=?", [now(), now(), $s['id']]); return; }
        mailchimp('PATCH', $at, ['status' => 'pending']);   // agreed again after leaving: Mailchimp asks them to confirm
    }
    else mailchimp('PUT', $at, ['email_address' => $s['email'], 'status_if_new' => 'subscribed', 'status' => 'subscribed'] + ($there === '' && setting('marketing.tag') !== '' ? ['tags' => [setting('marketing.tag')]] : []));
    q("UPDATE subscribers SET synced_as=?, synced_at=?, sync_error='', sync_next=NULL WHERE id=?", [$s['status'], now(), $s['id']]);
}
function job_marketing(): string {
    if (!mailchimp_ready()) return 'Not connected'; $end = time() + 60; $sent = 0; $left = 0; $bad = 0;
    // People who left in Mailchimp first, so nobody is added back by mistake.
    $since = settings_db()['system.mailchimp_since'] ?? gmdate('c', time() - 86400 * 30); $start = gmdate('c', time() - 300);
    foreach (['unsubscribed', 'cleaned'] as $st) for ($off = 0; ; $off += 200) {
        $r = mailchimp('GET', mailchimp_list() . '/members?' . http_build_query(['status' => $st, 'since_last_changed' => $since, 'count' => 200, 'offset' => $off, 'fields' => 'members.email_address,members.last_changed,total_items']));
        foreach ($r['members'] ?? [] as $m) $left += q("UPDATE subscribers SET status='unsubscribed', unsubscribed_at=?, synced_as='unsubscribed', synced_at=? WHERE email=? AND status='active' AND COALESCE(confirmed_at,consent_at)<?", [now(), now(), strtolower($m['email_address']), gmdate('Y-m-d H:i:s', strtotime($m['last_changed']))])->rowCount();
        if (count($r['members'] ?? []) < 200) break; if (time() > $end) return "$left left; more to read next time";
    }
    setting_save('system.mailchimp_since', $start);
    foreach (rows('SELECT * FROM marketing_removals WHERE next_at<=? AND attempts<8 ORDER BY id LIMIT 20', [now()]) as $x) {
        try { $p = mailchimp_list() . '/members/' . $x['email_md5']; $x['mode'] === 'delete' ? mailchimp('POST', "$p/actions/delete-permanent", null, [404]) : mailchimp('DELETE', $p, null, [404, 405]); q('DELETE FROM marketing_removals WHERE id=?', [$x['id']]); }
        catch (Throwable $e) { $bad++; update('marketing_removals', ['attempts' => $x['attempts'] + 1, 'next_at' => now(backoff($x['attempts'])), 'error' => mb_substr($e->getMessage(), 0, 300)], 'id=?', [$x['id']]); }
    }
    foreach (rows("SELECT * FROM subscribers WHERE status IN ('active','unsubscribed') AND synced_as<>status AND NOT (status='unsubscribed' AND synced_as='') AND (sync_next IS NULL OR sync_next<=?) ORDER BY id LIMIT 60", [now()]) as $s) {
        if (time() > $end) break;
        try { mailchimp_push($s); $sent++; } catch (Throwable $e) { $bad++; update('subscribers', ['sync_error' => mb_substr($e->getMessage(), 0, 300), 'sync_next' => now(3600)], 'id=?', [$s['id']]); if ($bad > 4) break; }
    }
    return "$sent updated, $left left" . ($bad ? ", $bad to try again" : '');
}
